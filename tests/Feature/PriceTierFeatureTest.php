<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Outlet;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\ProductPriceTier;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PriceTierFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Business, 1: User, 2: Outlet, 3: Shift}
     */
    private function setupContext(): array
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $business = Business::factory()->create([
            'name' => 'Kopi Nusantara',
            'business_type' => 'cafe',
            'tax_enabled' => false,
        ]);
        $business->users()->attach($owner->id, ['role' => Business::ROLE_OWNER]);
        Subscription::factory()->cloud()->create(['business_id' => $business->id]);

        $outlet = Outlet::factory()->create([
            'business_id' => $business->id,
            'name' => 'Outlet Pusat',
            'code' => 'MAIN',
            'status' => 'active',
        ]);

        $shift = Shift::create([
            'business_id' => $business->id,
            'outlet_id' => $outlet->id,
            'shift_number' => 'SHF-'.strtoupper(Str::random(6)),
            'opened_by' => $owner->id,
            'status' => 'open',
            'opening_cash' => 100000,
            'opened_at' => now(),
            'sync_id' => (string) Str::uuid(),
        ]);

        return [$business, $owner, $outlet, $shift];
    }

    public function test_owner_can_crud_price_tiers_and_save_product_override(): void
    {
        [$business, $owner] = $this->setupContext();

        $this->actingAs($owner)
            ->get(route('price-tiers.index'))
            ->assertOk()
            ->assertSee('Tingkatan Harga');

        // Create GrabFood tier (+20%, round 500)
        $this->actingAs($owner)
            ->post(route('price-tiers.store'), [
                'name' => 'GrabFood',
                'markup_type' => 'percent',
                'markup_value' => 20,
                'rounding_unit' => 500,
                'is_active' => 1,
            ])
            ->assertRedirect(route('price-tiers.index'));

        /** @var PriceTier $tier */
        $tier = PriceTier::where('business_id', $business->id)->where('name', 'GrabFood')->firstOrFail();
        $this->assertSame('grabfood', $tier->code);
        $this->assertSame('percent', $tier->markup_type);

        // Save product with manual override for GrabFood
        $this->actingAs($owner)
            ->post(route('products.store'), [
                'kind' => 'product',
                'name' => 'Es Kopi Susu',
                'sku' => 'EKS-001',
                'price' => 20000,
                'promo_price' => 17000,
                'is_sellable' => 1,
                'stock' => 50,
                'tier_prices' => [
                    $tier->id => 26000,
                ],
            ])
            ->assertRedirect();

        /** @var Product $product */
        $product = Product::where('business_id', $business->id)->where('sku', 'EKS-001')->firstOrFail();
        $override = ProductPriceTier::where('product_id', $product->id)->where('price_tier_id', $tier->id)->first();
        $this->assertNotNull($override);
        $this->assertSame(26000, (int) $override->price);

        // Deleting a tier that still has a product override is blocked
        $this->actingAs($owner)
            ->delete(route('price-tiers.destroy', $tier))
            ->assertRedirect(route('price-tiers.index'))
            ->assertSessionHasErrors('price_tier');

        $tier->refresh();
        $this->assertSame(PriceTier::STATUS_ACTIVE, $tier->status);

        // Once product override is removed (and no sales exist), deletion succeeds
        ProductPriceTier::where('price_tier_id', $tier->id)->delete();

        $this->actingAs($owner)
            ->delete(route('price-tiers.destroy', $tier))
            ->assertRedirect(route('price-tiers.index'))
            ->assertSessionHasNoErrors();

        $tier->refresh();
        $this->assertSame(PriceTier::STATUS_DELETED, $tier->status);
        $this->assertFalse($tier->is_active);
    }

    public function test_web_pos_checkout_applies_tier_pricing_and_outlet_only_promo(): void
    {
        [$business, $owner, $outlet, $shift] = $this->setupContext();

        $product = Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Nasi Goreng',
            'sku' => 'NG-01',
            'price' => 25000,
            'promo_price' => 20000,
            'stock' => 100,
            'is_sellable' => true,
            'status' => 'active',
        ]);

        $grabFood = PriceTier::create([
            'business_id' => $business->id,
            'name' => 'GrabFood',
            'code' => 'grabfood',
            'markup_type' => PriceTier::MARKUP_PERCENT,
            'markup_value' => '20.00',
            'rounding_unit' => 500,
            'is_active' => true,
        ]);

        // 1. Outlet checkout (price_tier_id = null) uses promo_price = 20,000
        $outletResponse = $this->actingAs($owner)
            ->postJson(route('pos.checkout'), [
                'client_sale_id' => (string) Str::uuid(),
                'outlet_id' => $outlet->id,
                'shift_id' => $shift->id,
                'payment_method' => 'cash',
                'cash_received' => 50000,
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 2],
                ],
            ])
            ->assertOk();

        $outletResponse->assertJsonPath('sale.subtotal', 40000);
        $outletResponse->assertJsonPath('sale.price_tier_id', null);
        $outletResponse->assertJsonPath('sale.price_tier_name', null);

        // 2. GrabFood checkout ignores promo_price and charges 25,000 * 1.2 = 30,000 per item
        $grabResponse = $this->actingAs($owner)
            ->postJson(route('pos.checkout'), [
                'client_sale_id' => (string) Str::uuid(),
                'outlet_id' => $outlet->id,
                'shift_id' => $shift->id,
                'price_tier_id' => $grabFood->id,
                'payment_method' => 'qris',
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 2],
                ],
            ])
            ->assertOk();

        $grabResponse->assertJsonPath('sale.subtotal', 60000);
        $grabResponse->assertJsonPath('sale.price_tier_id', $grabFood->id);
        $grabResponse->assertJsonPath('sale.price_tier_name', 'GrabFood');

        /** @var Sale $grabSale */
        $grabSale = Sale::findOrFail($grabResponse->json('sale.id'));
        $this->assertSame($grabFood->id, $grabSale->price_tier_id);
        $this->assertSame('GrabFood', $grabSale->price_tier_name);
        $this->assertSame(30000, (int) $grabSale->items()->firstOrFail()->unit_price);
    }
}
