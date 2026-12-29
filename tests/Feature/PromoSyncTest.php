<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Device;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\Promo;
use App\Models\SalePromotion;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PromoSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_01_pull_includes_non_draft_promos_only(): void
    {
        $env = $this->setupSyncEnvironment();
        $this->createPromo($env['business'], ['name' => 'Aktif', 'status' => 'active']);
        $this->createPromo($env['business'], ['name' => 'Draft', 'status' => 'draft']);

        $response = $this->withHeader('Authorization', 'Bearer '.$env['token'])
            ->getJson('/api/sync/pull?business_id='.$env['business']->id.'&device_identifier=POS-01');

        $response->assertOk();

        $promos = collect($response->json('data.records'))->where('entity', 'promos');

        $this->assertCount(1, $promos);
        $this->assertSame('Aktif', $promos->first()['data']['name']);
    }

    public function test_02_valid_promo_sale_is_accepted_and_traced(): void
    {
        $env = $this->setupSyncEnvironment();
        $promo = $this->createPromo($env['business']);
        $product = $this->createProduct($env['business']);

        $response = $this->pushSale($env, $product, [
            'promo_sync_id' => $promo->sync_id,
            'discount_amount' => 1000,
            'total_amount' => 9000,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseCount('sale_promotions', 1);
        $this->assertSame(1000, (int) SalePromotion::query()->firstOrFail()->discount_amount);
    }

    public function test_03_discount_mismatch_is_rejected(): void
    {
        $env = $this->setupSyncEnvironment();
        $promo = $this->createPromo($env['business']);
        $product = $this->createProduct($env['business']);

        $response = $this->pushSale($env, $product, [
            'promo_sync_id' => $promo->sync_id,
            'discount_amount' => 500,
            'total_amount' => 9500,
        ]);

        $response->assertStatus(403);
        $this->assertContains('promo_discount_mismatch', $this->reasons($response));
        $this->assertDatabaseCount('sale_promotions', 0);
    }

    public function test_04_total_mismatch_is_rejected(): void
    {
        $env = $this->setupSyncEnvironment();
        $product = $this->createProduct($env['business']);

        $response = $this->pushSale($env, $product, [
            'discount_amount' => 0,
            'total_amount' => 9500,
        ]);

        $response->assertStatus(403);
        $this->assertContains('sale_total_mismatch', $this->reasons($response));
    }

    public function test_05_usage_limit_is_enforced(): void
    {
        $env = $this->setupSyncEnvironment();
        $promo = $this->createPromo($env['business'], ['usage_limit_total' => 1]);
        $product = $this->createProduct($env['business']);

        $this->pushSale($env, $product, [
            'promo_sync_id' => $promo->sync_id,
            'discount_amount' => 1000,
            'total_amount' => 9000,
        ])->assertStatus(200);

        $second = $this->pushSale($env, $product, [
            'promo_sync_id' => $promo->sync_id,
            'discount_amount' => 1000,
            'total_amount' => 9000,
        ]);

        $second->assertStatus(403);
        $this->assertContains('promo_usage_limit_exceeded', $this->reasons($second));
    }

    public function test_06_manual_discount_without_promo_still_works(): void
    {
        $env = $this->setupSyncEnvironment();
        $product = $this->createProduct($env['business']);

        $response = $this->pushSale($env, $product, [
            'discount_amount' => 1000,
            'total_amount' => 9000,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseCount('sale_promotions', 0);
    }

    public function test_07_push_promo_from_mobile_creates_promo_and_targets(): void
    {
        $env = $this->setupSyncEnvironment();
        $product = $this->createProduct($env['business']);
        $promoSyncId = (string) Str::uuid();

        $response = $this->withHeader('Authorization', 'Bearer '.$env['token'])
            ->postJson('/api/sync/push', [
                'business_id' => $env['business']->id,
                'device_identifier' => 'POS-01',
                'request_id' => (string) Str::uuid(),
                'changes' => [
                    'promos' => [
                        [
                            'sync_id' => $promoSyncId,
                            'name' => 'Promo Mobile Kopi',
                            'code' => 'KOPI20',
                            'discount_type' => 'percent',
                            'discount_value' => 20, // 20% in mobile converts to 2000 basis points
                            'scope' => 'product',
                            'min_purchase' => 10000,
                            'max_discount' => 50000,
                            'usage_limit_total' => 100,
                            'status' => 'active',
                            'targets' => [
                                [
                                    'target_type' => 'product',
                                    'target_sync_id' => $product->sync_id,
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('promos', [
            'business_id' => $env['business']->id,
            'sync_id' => $promoSyncId,
            'name' => 'Promo Mobile Kopi',
            'code' => 'KOPI20',
            'discount_type' => 'percent',
            'discount_value' => 2000,
            'scope' => 'product',
            'usage_limit_total' => 100,
        ]);

        $this->assertDatabaseHas('promo_targets', [
            'business_id' => $env['business']->id,
            'target_type' => 'product',
            'target_id' => $product->id,
        ]);
    }

    public function test_08_pull_includes_usage_count_from_redemptions(): void
    {
        $env = $this->setupSyncEnvironment();
        $promo = $this->createPromo($env['business'], [
            'name' => 'Promo Kuota',
            'usage_limit_total' => 50,
        ]);
        $product = $this->createProduct($env['business']);

        // First redemption
        $this->pushSale($env, $product, [
            'promo_sync_id' => $promo->sync_id,
            'discount_amount' => 1000,
            'total_amount' => 9000,
        ])->assertStatus(200);

        // Pull promos
        $response = $this->withHeader('Authorization', 'Bearer '.$env['token'])
            ->getJson('/api/sync/pull?business_id='.$env['business']->id.'&device_identifier=POS-01');

        $response->assertOk();
        $records = collect($response->json('data.records'))->where('entity', 'promos');
        $pulledPromo = $records->firstWhere('data.sync_id', $promo->sync_id);

        $this->assertNotNull($pulledPromo);
        $this->assertSame(1, (int) $pulledPromo['data']['usage_count']);
        $this->assertSame(50, (int) $pulledPromo['data']['usage_limit_total']);
    }

    public function test_09_offline_sale_with_inactive_promo_or_end_date_midnight_is_accepted(): void
    {
        $env = $this->setupSyncEnvironment();
        $promo = $this->createPromo($env['business'], [
            'status' => 'inactive',
            'ends_at' => '2026-12-13 00:00:00',
        ]);
        $product = $this->createProduct($env['business']);

        $response = $this->pushSale($env, $product, [
            'promo_sync_id' => $promo->sync_id,
            'discount_amount' => 1000,
            'total_amount' => 9000,
            'sold_at' => '2026-12-13T18:00:00+07:00',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseCount('sale_promotions', 1);
    }

    /**
     * @return array{business: Business, outlet: Outlet, token: string}
     */
    private function setupSyncEnvironment(): array
    {
        $user = User::factory()->create();
        $business = Business::factory()->create();
        $user->businesses()->attach($business->id, ['role' => 'owner']);
        Subscription::factory()->cloud()->create(['business_id' => $business->id]);
        $outlet = Outlet::factory()->create(['business_id' => $business->id]);

        Device::create([
            'business_id' => $business->id,
            'outlet_id' => $outlet->id,
            'name' => 'Main POS',
            'identifier' => 'POS-01',
            'status' => 'active',
            'registered_at' => now(),
        ]);

        return [
            'business' => $business,
            'outlet' => $outlet,
            'token' => $user->createToken('mobile-api', ['mobile'])->plainTextToken,
        ];
    }

    public function test_08_max_discount_zero_does_not_force_discount_mismatch(): void
    {
        $env = $this->setupSyncEnvironment();
        $promo = $this->createPromo($env['business'], [
            'discount_type' => 'percent',
            'discount_value' => 1000, // 10%
            'max_discount' => 0,
        ]);
        $product = $this->createProduct($env['business']);

        $response = $this->pushSale($env, $product, [
            'promo_sync_id' => $promo->sync_id,
            'discount_amount' => 1000,
            'total_amount' => 9000,
        ]);

        $response->assertStatus(200);
    }

    public function test_09_offline_sale_accepted_when_promo_was_edited_after_sold_at(): void
    {
        $env = $this->setupSyncEnvironment();
        $createdAt = now()->subHours(2);
        $soldAt = now()->subHour();
        $editedAt = now()->subMinutes(10);

        $promo = $this->createPromo($env['business'], [
            'discount_type' => 'percent',
            'discount_value' => 2000, // edited from 10% to 20% after the offline sale
        ]);
        $promo->forceFill([
            'created_at' => $createdAt,
            'updated_at' => $editedAt,
        ])->saveQuietly();

        $product = $this->createProduct($env['business']);

        // Sale happened offline when promo was still 10% (1000 discount)
        $response = $this->pushSale($env, $product, [
            'promo_sync_id' => $promo->sync_id,
            'discount_amount' => 1000,
            'total_amount' => 9000,
            'sold_at' => $soldAt->toDateTimeString(),
        ]);

        $response->assertStatus(200);
    }

    public function test_10_same_batch_new_promo_and_sale_succeeds_and_links_sale_promotion(): void
    {
        $env = $this->setupSyncEnvironment();
        $product = $this->createProduct($env['business']);
        $promoSyncId = (string) Str::uuid();
        $saleSyncId = (string) Str::uuid();

        $response = $this->withHeader('Authorization', 'Bearer '.$env['token'])
            ->postJson('/api/sync/push', [
                'business_id' => $env['business']->id,
                'device_identifier' => 'POS-01',
                'request_id' => (string) Str::uuid(),
                'changes' => [
                    'promos' => [
                        [
                            'sync_id' => $promoSyncId,
                            'name' => 'Promo Offline Baru',
                            'discount_type' => 'fixed',
                            'discount_value' => 5000,
                            'scope' => 'all',
                            'status' => 'active',
                        ],
                    ],
                    'sales' => [
                        [
                            'sync_id' => $saleSyncId,
                            'transaction_number' => 'INV-SAME-BATCH-01',
                            'status' => 'completed',
                            'subtotal' => 20000,
                            'discount_amount' => 5000,
                            'tax_amount' => 0,
                            'total_amount' => 15000,
                            'promo_sync_id' => $promoSyncId,
                            'payment_method' => 'cash',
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
                            'unit_price' => 20000,
                            'quantity' => 1,
                            'line_total' => 20000,
                            'unit' => 'pcs',
                            'kind' => 'product',
                            'pricing_unit' => 'pcs',
                        ],
                    ],
                ],
            ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('promos', ['sync_id' => $promoSyncId]);
        $this->assertDatabaseCount('sale_promotions', 1);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createPromo(Business $business, array $attributes = []): Promo
    {
        return Promo::create(array_merge([
            'business_id' => $business->id,
            'name' => 'Promo Uji',
            'discount_type' => 'percent',
            'discount_value' => 1000,
            'scope' => 'all',
            'status' => 'active',
        ], $attributes));
    }

    private function createProduct(Business $business): Product
    {
        return Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Kopi Susu',
            'kind' => 'product',
            'is_sellable' => true,
        ]);
    }

    /**
     * @param  array{business: Business, outlet: Outlet, token: string}  $env
     * @param  array<string, mixed>  $saleOverrides
     */
    private function pushSale(array $env, Product $product, array $saleOverrides = []): TestResponse
    {
        $saleSyncId = (string) Str::uuid();

        return $this->withHeader('Authorization', 'Bearer '.$env['token'])
            ->postJson('/api/sync/push', [
                'business_id' => $env['business']->id,
                'device_identifier' => 'POS-01',
                'request_id' => (string) Str::uuid(),
                'changes' => [
                    'sales' => [
                        array_merge([
                            'sync_id' => $saleSyncId,
                            'transaction_number' => 'TRX-'.Str::upper(Str::random(6)),
                            'status' => 'completed',
                            'subtotal' => 10000,
                            'discount_amount' => 0,
                            'tax_amount' => 0,
                            'total_amount' => 10000,
                            'payment_method' => 'cash',
                            'payment_status' => 'paid',
                            'sold_at' => now()->toDateTimeString(),
                        ], $saleOverrides),
                    ],
                    'sale_items' => [
                        [
                            'sync_id' => (string) Str::uuid(),
                            'sale_sync_id' => $saleSyncId,
                            'product_sync_id' => $product->sync_id,
                            'product_name' => $product->name,
                            'product_sku' => $product->sku,
                            'unit_price' => 10000,
                            'quantity' => 1,
                            'line_total' => 10000,
                            'unit' => 'pcs',
                            'kind' => 'product',
                            'pricing_unit' => 'pcs',
                        ],
                    ],
                ],
            ]);
    }

    /**
     * @return list<string>
     */
    private function reasons(TestResponse $response): array
    {
        /** @var list<array<string, mixed>> $violations */
        $violations = $response->json('violations') ?? [];

        return array_values(array_map(
            static fn (array $violation): string => (string) ($violation['reason'] ?? ''),
            $violations,
        ));
    }
}
