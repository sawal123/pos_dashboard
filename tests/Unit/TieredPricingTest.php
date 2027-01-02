<?php

namespace Tests\Unit;

use App\Models\Business;
use App\Models\Outlet;
use App\Models\OutletProduct;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\ProductPriceTier;
use App\Services\Catalog\TieredPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TieredPricingTest extends TestCase
{
    use RefreshDatabase;

    public function test_outlet_master_uses_promo_price_while_non_outlet_tier_ignores_promo(): void
    {
        $business = Business::factory()->create();
        $outlet = Outlet::factory()->create(['business_id' => $business->id]);

        $product = Product::factory()->create([
            'business_id' => $business->id,
            'price' => 20000,
            'promo_price' => 15000,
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

        $service = new TieredPricing;

        // Outlet (master) applies promo_price
        $outletRes = $service->forProduct($product, $outlet, null);
        $this->assertSame(20000, $outletRes['price']);
        $this->assertSame(15000, $outletRes['promo_price']);
        $this->assertSame(15000, $outletRes['effective_price']);

        // GrabFood ignores promo_price and calculates +20% on base 20,000 = 24,000
        $grabRes = $service->forProduct($product, $outlet, $grabFood);
        $this->assertSame(24000, $grabRes['price']);
        $this->assertNull($grabRes['promo_price']);
        $this->assertSame(24000, $grabRes['effective_price']);
        $this->assertFalse($grabRes['is_override']);
    }

    public function test_markup_uses_branch_override_base_price_and_rounding(): void
    {
        $business = Business::factory()->create();
        $branch = Outlet::factory()->create(['business_id' => $business->id]);

        $product = Product::factory()->create([
            'business_id' => $business->id,
            'price' => 20000,
        ]);

        // Branch has its own master price of 22,000
        OutletProduct::create([
            'business_id' => $business->id,
            'outlet_id' => $branch->id,
            'product_id' => $product->id,
            'price' => 22000,
            'is_available' => true,
        ]);

        // +15% of 22,000 = 25,300 -> rounded to nearest 500 = 25,500
        $goFood = PriceTier::create([
            'business_id' => $business->id,
            'name' => 'GoFood',
            'code' => 'gofood',
            'markup_type' => PriceTier::MARKUP_PERCENT,
            'markup_value' => '15.00',
            'rounding_unit' => 500,
        ]);

        $service = new TieredPricing;
        $res = $service->forProduct($product, $branch, $goFood);

        $this->assertSame(22000, $res['base_price']);
        $this->assertSame(25500, $res['effective_price']);
    }

    public function test_manual_override_beats_auto_markup_and_sync_bumps_version(): void
    {
        $business = Business::factory()->create();
        $outlet = Outlet::factory()->create(['business_id' => $business->id]);

        $product = Product::factory()->create([
            'business_id' => $business->id,
            'price' => 20000,
        ]);
        $initialVersion = (int) $product->sync_version;

        $grabFood = PriceTier::create([
            'business_id' => $business->id,
            'name' => 'GrabFood',
            'code' => 'grabfood',
            'markup_type' => PriceTier::MARKUP_FIXED,
            'markup_value' => '5000.00',
            'rounding_unit' => 0,
        ]);

        $service = new TieredPricing;
        $changed = $service->syncProductTierPrices($product, [
            $grabFood->id => 27900,
        ]);

        $this->assertTrue($changed);
        $product->refresh();
        $this->assertGreaterThan($initialVersion, (int) $product->sync_version);

        $res = $service->forProduct($product, $outlet, $grabFood);
        $this->assertTrue($res['is_override']);
        $this->assertSame(27900, $res['effective_price']);

        // Clearing override restores automatic markup (20,000 + 5,000 = 25,000)
        $service->syncProductTierPrices($product, [
            $grabFood->id => null,
        ]);
        $this->assertSame(0, ProductPriceTier::where('product_id', $product->id)->count());

        $product->unsetRelation('tierPrices');
        $resAfterClear = $service->forProduct($product, $outlet, $grabFood);
        $this->assertFalse($resAfterClear['is_override']);
        $this->assertSame(25000, $resAfterClear['effective_price']);
    }
}
