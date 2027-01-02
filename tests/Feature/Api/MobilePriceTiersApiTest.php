<?php

namespace Tests\Feature\Api;

use App\Models\Business;
use App\Models\Outlet;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\ProductPriceTier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobilePriceTiersApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Business, 1: User, 2: User, 3: Outlet}
     */
    private function setupContext(): array
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $cashier = User::factory()->create(['email_verified_at' => now()]);
        $business = Business::factory()->create();
        $outlet = Outlet::factory()->create(['business_id' => $business->id, 'is_primary' => true]);

        $business->users()->attach($owner->id, ['role' => Business::ROLE_OWNER]);
        $business->users()->attach($cashier->id, ['role' => Business::ROLE_CASHIER, 'outlet_id' => $outlet->id]);

        return [$business, $owner, $cashier, $outlet];
    }

    public function test_owner_can_crud_price_tiers_and_sync_product_overrides_via_mobile_api(): void
    {
        [$business, $owner, $cashier] = $this->setupContext();

        $product = Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Kopi Susu',
            'price' => 20000,
        ]);

        // Cashier can read list, but cannot create/update/delete
        Sanctum::actingAs($cashier, ['mobile']);
        $this->getJson("/api/mobile/businesses/{$business->id}/price-tiers")
            ->assertOk()
            ->assertJsonStructure(['data', 'presets']);

        $this->postJson("/api/mobile/businesses/{$business->id}/price-tiers", [
            'name' => 'GrabFood',
            'markup_type' => 'percent',
            'markup_value' => 20,
        ])->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN_CASHIER');

        // Owner creates GrabFood
        Sanctum::actingAs($owner, ['mobile']);
        $created = $this->postJson("/api/mobile/businesses/{$business->id}/price-tiers", [
            'name' => 'GrabFood',
            'markup_type' => 'percent',
            'markup_value' => 20,
            'rounding_unit' => 500,
            'is_active' => true,
        ])->assertStatus(201);

        $tierId = (int) $created->json('data.id');
        $created->assertJsonPath('data.code', 'grabfood')
            ->assertJsonPath('data.markup_label', '+20%');

        // Owner updates GrabFood -> +25%
        $this->patchJson("/api/mobile/businesses/{$business->id}/price-tiers/{$tierId}", [
            'name' => 'GrabFood',
            'markup_type' => 'percent',
            'markup_value' => 25,
            'rounding_unit' => 1000,
        ])->assertOk()
            ->assertJsonPath('data.markup_label', '+25%');

        // Owner sets manual override on product
        $overrideRes = $this->putJson("/api/mobile/businesses/{$business->id}/products/{$product->id}/tier-prices", [
            'tier_prices' => [
                ['price_tier_id' => $tierId, 'price' => 27500],
            ],
        ])->assertOk();

        $overrideRes->assertJsonPath('data.tier_prices.0.price', 27500)
            ->assertJsonPath('data.tier_prices.0.is_override', true);

        $this->assertSame(27500, (int) ProductPriceTier::where('product_id', $product->id)->where('price_tier_id', $tierId)->value('price'));

        // Owner toggles active -> false
        $this->patchJson("/api/mobile/businesses/{$business->id}/price-tiers/{$tierId}/toggle")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // Deleting while a product override exists is blocked with 422
        $this->deleteJson("/api/mobile/businesses/{$business->id}/price-tiers/{$tierId}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'PRICE_TIER_IN_USE');

        // Clear product override, then soft-delete succeeds
        $this->putJson("/api/mobile/businesses/{$business->id}/products/{$product->id}/tier-prices", [
            'tier_prices' => [
                ['price_tier_id' => $tierId, 'price' => null],
            ],
        ])->assertOk();

        $this->deleteJson("/api/mobile/businesses/{$business->id}/price-tiers/{$tierId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(PriceTier::STATUS_DELETED, PriceTier::findOrFail($tierId)->status);
        $this->assertSame(0, ProductPriceTier::where('price_tier_id', $tierId)->count());
    }
}
