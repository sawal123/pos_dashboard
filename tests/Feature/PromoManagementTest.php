<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Category;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\Promo;
use App\Models\PromoTarget;
use App\Models\Sale;
use App\Models\SalePromotion;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromoManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_01_owner_can_create_a_promo(): void
    {
        [$business, $owner] = $this->actingAsRole('owner');

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('promos.store'), $this->payload())
            ->assertRedirect(route('promos.index'));

        $promo = Promo::query()->where('business_id', $business->id)->firstOrFail();
        $this->assertSame('Diskon Akhir Pekan', $promo->name);
        $this->assertSame(1000, (int) $promo->discount_value);
    }

    public function test_02_member_can_view_but_not_mutate(): void
    {
        [$business, $member] = $this->actingAsRole('member');

        $this->actingAs($member)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->get(route('promos.index'))
            ->assertOk();

        $this->actingAs($member)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('promos.store'), $this->payload())
            ->assertForbidden();
    }

    public function test_03_cashier_cannot_open_promos(): void
    {
        [$business, $cashier] = $this->actingAsRole('cashier');

        $this->actingAs($cashier)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->get(route('promos.index'))
            ->assertForbidden();
    }

    public function test_04_percent_out_of_range_is_rejected(): void
    {
        [$business, $owner] = $this->actingAsRole('owner');

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('promos.store'), $this->payload(['discount_value' => 101]))
            ->assertSessionHasErrors('discount_value');

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('promos.store'), $this->payload(['discount_value' => 0]))
            ->assertSessionHasErrors('discount_value');

        $this->assertSame(0, Promo::query()->count());
    }

    public function test_05_end_before_start_is_rejected(): void
    {
        [$business, $owner] = $this->actingAsRole('owner');

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('promos.store'), $this->payload([
                'starts_at' => '2026-10-10',
                'ends_at' => '2026-10-01',
            ]))
            ->assertSessionHasErrors('ends_at');
    }

    public function test_06_code_is_unique_per_business(): void
    {
        [$business, $owner] = $this->actingAsRole('owner');

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('promos.store'), $this->payload(['code' => 'WEEKEND']));

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('promos.store'), $this->payload(['code' => 'WEEKEND']))
            ->assertSessionHasErrors('code');
    }

    public function test_07_foreign_tenant_promo_returns_404(): void
    {
        $foreignBusiness = Business::factory()->create();
        $foreignPromo = Promo::create([
            'business_id' => $foreignBusiness->id,
            'name' => 'Promo Tenant Lain',
            'discount_type' => 'fixed',
            'discount_value' => 1000,
            'scope' => 'all',
            'status' => 'draft',
        ]);

        [$business, $owner] = $this->actingAsRole('owner');

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->patch(route('promos.update', ['promoId' => $foreignPromo->id]), $this->payload())
            ->assertNotFound();
    }

    public function test_08_conflicting_active_promo_is_rejected(): void
    {
        [$business, $owner] = $this->actingAsRole('owner');

        Promo::create([
            'business_id' => $business->id,
            'name' => 'Promo Lama',
            'discount_type' => 'fixed',
            'discount_value' => 1000,
            'scope' => 'all',
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('promos.store'), $this->payload(['status' => 'active']))
            ->assertSessionHasErrors('name');
    }

    public function test_09_can_create_promo_with_product_scope_and_target_ids(): void
    {
        [$business, $owner] = $this->actingAsRole('owner');
        $product1 = Product::factory()->create(['business_id' => $business->id]);
        $product2 = Product::factory()->create(['business_id' => $business->id]);

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('promos.store'), $this->payload([
                'name' => 'Promo Produk Khusus',
                'scope' => 'product',
                'target_ids' => [$product1->id, $product2->id],
            ]))
            ->assertRedirect(route('promos.index'));

        $promo = Promo::query()->where('business_id', $business->id)->where('name', 'Promo Produk Khusus')->firstOrFail();
        $this->assertSame('product', $promo->scope);
        $this->assertCount(2, $promo->targets);
        $this->assertTrue($promo->targets->contains(fn ($t) => $t->target_type === 'product' && $t->target_id === $product1->id));
        $this->assertTrue($promo->targets->contains(fn ($t) => $t->target_type === 'product' && $t->target_id === $product2->id));
    }

    public function test_10_can_create_promo_with_category_scope_and_target_ids(): void
    {
        [$business, $owner] = $this->actingAsRole('owner');
        $category = Category::factory()->create(['business_id' => $business->id]);

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('promos.store'), $this->payload([
                'name' => 'Promo Kategori Minuman',
                'scope' => 'category',
                'target_ids' => [$category->id],
            ]))
            ->assertRedirect(route('promos.index'));

        $promo = Promo::query()->where('business_id', $business->id)->where('name', 'Promo Kategori Minuman')->firstOrFail();
        $this->assertSame('category', $promo->scope);
        $this->assertCount(1, $promo->targets);
        $this->assertSame('category', $promo->targets->first()->target_type);
        $this->assertSame($category->id, $promo->targets->first()->target_id);
    }

    public function test_11_switching_scope_to_all_removes_targets(): void
    {
        [$business, $owner] = $this->actingAsRole('owner');
        $product = Product::factory()->create(['business_id' => $business->id]);

        $promo = Promo::create([
            'business_id' => $business->id,
            'name' => 'Promo Target Awal',
            'discount_type' => 'fixed',
            'discount_value' => 1000,
            'scope' => 'product',
            'status' => 'draft',
        ]);
        PromoTarget::create([
            'business_id' => $business->id,
            'promo_id' => $promo->id,
            'target_type' => 'product',
            'target_id' => $product->id,
        ]);

        $this->assertCount(1, $promo->targets()->get());

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->patch(route('promos.update', ['promoId' => $promo->id]), $this->payload([
                'name' => 'Promo Berubah Ke Semua',
                'scope' => 'all',
                'target_ids' => [],
            ]))
            ->assertRedirect(route('promos.index'));

        $promo->refresh();
        $this->assertSame('all', $promo->scope);
        $this->assertCount(0, $promo->targets()->get());
    }

    public function test_12_promo_table_displays_usage_count(): void
    {
        [$business, $owner] = $this->actingAsRole('owner');
        $outlet = Outlet::factory()->create(['business_id' => $business->id]);

        $promo = Promo::create([
            'business_id' => $business->id,
            'name' => 'Promo Terpakai',
            'discount_type' => 'fixed',
            'discount_value' => 5000,
            'scope' => 'all',
            'usage_limit_total' => 100,
            'status' => 'active',
        ]);

        foreach (['TRX-PROMO-1', 'TRX-PROMO-2'] as $trxNumber) {
            $sale = Sale::create([
                'business_id' => $business->id,
                'outlet_id' => $outlet->id,
                'transaction_number' => $trxNumber,
                'status' => 'completed',
                'payment_status' => 'paid',
                'subtotal' => 50000,
                'discount_amount' => 5000,
                'total_amount' => 45000,
                'sold_at' => now(),
            ]);

            SalePromotion::create([
                'business_id' => $business->id,
                'sale_id' => $sale->id,
                'promo_id' => $promo->id,
                'promo_sync_id' => $promo->sync_id,
                'discount_amount' => 5000,
                'created_at' => now(),
            ]);
        }

        $response = $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->get(route('promos.index'));

        $response->assertOk();
        $response->assertSee('Terpakai');
        $response->assertSeeInOrder(['Promo Terpakai', '2', '/ 100']);
    }

    public function test_13_all_scope_promo_does_not_conflict_with_product_promo_and_ends_at_is_end_of_day(): void
    {
        [$business, $owner] = $this->actingAsRole('owner');
        $product = Product::factory()->create(['business_id' => $business->id]);

        Promo::create([
            'business_id' => $business->id,
            'name' => 'Khusus Member',
            'code' => 'MEMBER',
            'discount_type' => 'percent',
            'discount_value' => 500,
            'scope' => 'all',
            'starts_at' => '2026-12-01 00:00:00',
            'ends_at' => '2026-12-31 23:59:59',
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('promos.store'), $this->payload([
                'name' => 'Flash Sale 12.12',
                'code' => '1212',
                'scope' => 'product',
                'target_ids' => [$product->id],
                'starts_at' => '2026-12-10',
                'ends_at' => '2026-12-13',
                'status' => 'active',
            ]))
            ->assertRedirect(route('promos.index'));

        $flashSale = Promo::query()->where('business_id', $business->id)->where('name', 'Flash Sale 12.12')->firstOrFail();
        $this->assertSame('2026-12-13 23:59:59', $flashSale->ends_at?->format('Y-m-d H:i:s'));
    }

    public function test_14_non_overlapping_time_windows_do_not_conflict(): void
    {
        [$business, $owner] = $this->actingAsRole('owner');
        $product = Product::factory()->create(['business_id' => $business->id]);

        $morning = Promo::create([
            'business_id' => $business->id,
            'name' => 'Promo Pagi',
            'discount_type' => 'fixed',
            'discount_value' => 2000,
            'scope' => 'product',
            'start_time' => '07:00',
            'end_time' => '10:00',
            'status' => 'active',
        ]);
        PromoTarget::create([
            'business_id' => $business->id,
            'promo_id' => $morning->id,
            'target_type' => 'product',
            'target_id' => $product->id,
        ]);

        $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('promos.store'), $this->payload([
                'name' => 'Promo Sore',
                'code' => null,
                'discount_type' => 'fixed',
                'discount_value' => 3000,
                'scope' => 'product',
                'target_ids' => [$product->id],
                'start_time' => '15:00',
                'end_time' => '18:00',
                'status' => 'active',
            ]))
            ->assertRedirect(route('promos.index'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Diskon Akhir Pekan',
            'code' => 'WEEKEND',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'scope' => 'all',
            'min_purchase' => 0,
            'status' => 'draft',
        ], $overrides);
    }

    /**
     * @return array{0: Business, 1: User}
     */
    private function actingAsRole(string $role): array
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $business = Business::factory()->create();

        $business->users()->attach($user->id, ['role' => $role]);

        if (! Subscription::query()->where('business_id', $business->id)->exists()) {
            Subscription::factory()->cloud()->create(['business_id' => $business->id]);
        }

        $this->actingAs($user)->withSession(['dashboard.current_business_id' => $business->id]);

        return [$business, $user];
    }
}
