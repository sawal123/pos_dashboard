<?php

namespace Tests\Feature\Api;

use App\Models\Business;
use App\Models\Device;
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
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SyncPriceTierTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Business, 1: User, 2: Outlet, 3: Device}
     */
    private function setupSyncActor(string $role = Business::ROLE_OWNER): array
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $business = Business::factory()->create(['tax_enabled' => false]);
        Subscription::factory()->cloud()->create(['business_id' => $business->id]);
        $outlet = Outlet::factory()->create([
            'business_id' => $business->id,
            'is_primary' => true,
            'status' => 'active',
        ]);
        $business->users()->attach($user->id, [
            'role' => $role,
            'outlet_id' => $role === Business::ROLE_CASHIER ? $outlet->id : null,
        ]);

        $device = Device::create([
            'business_id' => $business->id,
            'outlet_id' => $outlet->id,
            'identifier' => 'DEV-'.Str::random(8),
            'name' => 'Android POS',
            'status' => 'active',
            'registered_at' => now(),
            'last_seen_at' => now(),
        ]);

        return [$business, $user, $outlet, $device];
    }

    public function test_sync_pull_includes_price_tiers_product_tier_prices_and_sale_channel(): void
    {
        [$business, $owner, $outlet, $device] = $this->setupSyncActor(Business::ROLE_OWNER);

        $grabFood = PriceTier::create([
            'business_id' => $business->id,
            'name' => 'GrabFood',
            'code' => 'grabfood',
            'markup_type' => PriceTier::MARKUP_PERCENT,
            'markup_value' => '20.00',
            'rounding_unit' => 500,
            'is_active' => true,
        ]);

        $product = Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Mie Ayam',
            'sku' => 'MA-01',
            'price' => 20000,
            'promo_price' => 16000,
            'status' => 'active',
        ]);

        $sale = Sale::create([
            'business_id' => $business->id,
            'outlet_id' => $outlet->id,
            'price_tier_id' => $grabFood->id,
            'price_tier_name' => 'GrabFood',
            'transaction_number' => 'TRX-SYNC-1',
            'status' => 'completed',
            'subtotal' => 24000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 24000,
            'payment_method' => 'qris',
            'payment_status' => 'paid',
            'sold_at' => now(),
        ]);

        Sanctum::actingAs($owner, ['mobile']);

        $response = $this->getJson("/api/sync/pull?business_id={$business->id}&device_identifier={$device->identifier}&after=0&limit=100")
            ->assertOk();

        $records = collect($response->json('data.records'));

        $tierRecord = $records->first(fn ($r) => $r['entity'] === 'price_tiers' && $r['data']['sync_id'] === $grabFood->sync_id);
        $this->assertNotNull($tierRecord);
        $this->assertSame('GrabFood', $tierRecord['data']['name']);
        $this->assertSame('percent', $tierRecord['data']['markup_type']);
        $this->assertEquals(20.0, $tierRecord['data']['markup_value']);

        $prodRecord = $records->first(fn ($r) => $r['entity'] === 'products' && $r['data']['sync_id'] === $product->sync_id);
        $this->assertNotNull($prodRecord);
        $this->assertCount(1, $prodRecord['data']['tier_prices']);
        $this->assertSame($grabFood->sync_id, $prodRecord['data']['tier_prices'][0]['price_tier_sync_id']);
        $this->assertSame(24000, $prodRecord['data']['tier_prices'][0]['price']);
        $this->assertFalse($prodRecord['data']['tier_prices'][0]['is_override']);

        $saleRecord = $records->first(fn ($r) => $r['entity'] === 'sales' && $r['data']['sync_id'] === $sale->sync_id);
        $this->assertNotNull($saleRecord);
        $this->assertSame($grabFood->sync_id, $saleRecord['data']['price_tier_sync_id']);
        $this->assertSame('GrabFood', $saleRecord['data']['price_tier_name']);
    }

    public function test_owner_can_push_price_tier_and_product_tier_override(): void
    {
        [$business, $owner, $outlet, $device] = $this->setupSyncActor(Business::ROLE_OWNER);

        $tierSyncId = (string) Str::uuid();
        $productSyncId = (string) Str::uuid();

        Sanctum::actingAs($owner, ['mobile']);

        $this->postJson('/api/sync/push', [
            'business_id' => $business->id,
            'device_identifier' => $device->identifier,
            'request_id' => (string) Str::uuid(),
            'changes' => [
                'price_tiers' => [
                    [
                        'sync_id' => $tierSyncId,
                        'name' => 'GoFood',
                        'code' => 'gofood',
                        'markup_type' => 'percent',
                        'markup_value' => 25,
                        'rounding_unit' => 1000,
                        'is_active' => true,
                    ],
                ],
                'products' => [
                    [
                        'sync_id' => $productSyncId,
                        'name' => 'Bakso Spesial',
                        'sku' => 'BS-01',
                        'price' => 20000,
                        'tier_prices' => [
                            [
                                'price_tier_sync_id' => $tierSyncId,
                                'price' => 26000,
                            ],
                        ],
                    ],
                ],
            ],
        ])->assertOk();

        $tier = PriceTier::where('business_id', $business->id)->where('sync_id', $tierSyncId)->first();
        $this->assertNotNull($tier);
        $this->assertSame('GoFood', $tier->name);

        $product = Product::where('business_id', $business->id)->where('sync_id', $productSyncId)->first();
        $this->assertNotNull($product);
        $override = ProductPriceTier::where('product_id', $product->id)->where('price_tier_id', $tier->id)->first();
        $this->assertNotNull($override);
        $this->assertSame(26000, (int) $override->price);
    }

    public function test_cashier_safe_push_rejects_price_tiers_but_allows_sale_with_price_tier_sync_id(): void
    {
        [$business, $cashier, $outlet, $device] = $this->setupSyncActor(Business::ROLE_CASHIER);

        $grabFood = PriceTier::create([
            'business_id' => $business->id,
            'name' => 'GrabFood',
            'code' => 'grabfood',
            'markup_type' => PriceTier::MARKUP_PERCENT,
            'markup_value' => '20.00',
            'rounding_unit' => 500,
        ]);

        $product = Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Es Teh',
            'sku' => 'ET-01',
            'price' => 10000,
            'stock' => 50,
        ]);

        $shift = Shift::create([
            'business_id' => $business->id,
            'outlet_id' => $outlet->id,
            'shift_number' => 'SHF-CS-1',
            'status' => 'open',
            'opening_cash' => 50000,
            'opened_at' => now(),
            'sync_id' => (string) Str::uuid(),
        ]);

        Sanctum::actingAs($cashier, ['mobile']);

        // Cashier cannot push price_tiers
        $this->postJson('/api/sync/push', [
            'business_id' => $business->id,
            'device_identifier' => $device->identifier,
            'request_id' => (string) Str::uuid(),
            'changes' => [
                'price_tiers' => [
                    [
                        'sync_id' => (string) Str::uuid(),
                        'name' => 'Unauthorized Tier',
                    ],
                ],
            ],
        ])->assertStatus(403);

        // Cashier CAN push a sale using GrabFood price_tier_sync_id
        $saleSyncId = (string) Str::uuid();
        $this->postJson('/api/sync/push', [
            'business_id' => $business->id,
            'device_identifier' => $device->identifier,
            'request_id' => (string) Str::uuid(),
            'changes' => [
                'sales' => [
                    [
                        'sync_id' => $saleSyncId,
                        'shift_sync_id' => $shift->sync_id,
                        'price_tier_sync_id' => $grabFood->sync_id,
                        'transaction_number' => 'TRX-CS-GRAB-1',
                        'status' => 'completed',
                        'subtotal' => 24000,
                        'discount_amount' => 0,
                        'tax_amount' => 0,
                        'total_amount' => 24000,
                        'payment_method' => 'qris',
                        'payment_status' => 'paid',
                        'sold_at' => now()->toDateTimeString(),
                    ],
                ],
                'sale_items' => [
                    [
                        'sync_id' => (string) Str::uuid(),
                        'sale_sync_id' => $saleSyncId,
                        'product_sync_id' => $product->sync_id,
                        'product_name' => $product->name,
                        'product_sku' => $product->sku,
                        'unit_price' => 12000,
                        'quantity' => 2,
                        'line_total' => 24000,
                    ],
                ],
            ],
        ])->assertOk();

        $sale = Sale::where('business_id', $business->id)->where('sync_id', $saleSyncId)->first();
        $this->assertNotNull($sale);
        $this->assertSame($grabFood->id, $sale->price_tier_id);
        $this->assertSame('GrabFood', $sale->price_tier_name);
    }
}
