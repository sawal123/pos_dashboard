<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecalculateSalesGrossProfitCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_recalculates_gross_profit_from_current_product_cost_within_date_range(): void
    {
        $business = Business::factory()->create();
        $outlet = Outlet::factory()->create(['business_id' => $business->id]);
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'price' => 25000,
            'cost' => 0,
        ]);

        $todaySale = Sale::create([
            'business_id' => $business->id,
            'outlet_id' => $outlet->id,
            'transaction_number' => 'TRX-RECALC-1',
            'status' => 'completed',
            'payment_status' => 'paid',
            'subtotal' => 50000,
            'discount_amount' => 5000,
            'total_amount' => 45000,
            'gross_profit' => -4755000,
            'sold_at' => '2026-12-22 10:00:00',
        ]);

        $todayItem = SaleItem::create([
            'business_id' => $business->id,
            'sale_id' => $todaySale->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_sku' => $product->sku,
            'unit_price' => 25000,
            'quantity' => 2,
            'line_total' => 50000,
            'cost_snapshot' => 2400000,
            'unit' => 'pcs',
            'kind' => 'product',
            'pricing_unit' => 'unit',
            'line_cost' => 4800000,
        ]);

        $yesterdaySale = Sale::create([
            'business_id' => $business->id,
            'outlet_id' => $outlet->id,
            'transaction_number' => 'TRX-RECALC-OLD',
            'status' => 'completed',
            'payment_status' => 'paid',
            'subtotal' => 25000,
            'discount_amount' => 0,
            'total_amount' => 25000,
            'gross_profit' => -100000,
            'sold_at' => '2026-12-21 10:00:00',
        ]);

        // Dry run should not persist changes
        $this->artisan('sales:recalculate-gross-profit', [
            '--business_id' => $business->id,
            '--from' => '2026-12-22',
            '--to' => '2026-12-22',
            '--dry-run' => true,
        ])->assertSuccessful();

        $this->assertSame(-4755000.0, (float) $todaySale->fresh()->gross_profit);

        // Actual run updates only the date-filtered sale
        $this->artisan('sales:recalculate-gross-profit', [
            '--business_id' => $business->id,
            '--from' => '2026-12-22',
            '--to' => '2026-12-22',
        ])->assertSuccessful();

        $this->assertSame(45000.0, (float) $todaySale->fresh()->gross_profit);
        $this->assertSame(0.0, (float) $todayItem->fresh()->cost_snapshot);
        $this->assertSame(0.0, (float) $todayItem->fresh()->line_cost);
        $this->assertSame(-100000.0, (float) $yesterdaySale->fresh()->gross_profit);
    }
}
