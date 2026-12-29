<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Subscription;
use App\Models\User;
use App\Models\VariantGroup;
use App\Models\VariantOption;
use App\Services\Devices\DevicePairingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SystemicRoleSecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_transactions_index_works_when_active_outlet_session_is_all(): void
    {
        [$business, $owner, $outletA] = $this->setupMultiOutletOwner();

        Sale::create([
            'business_id' => $business->id,
            'outlet_id' => $outletA->id,
            'transaction_number' => 'TRX-ALL-BRANCH-1',
            'status' => 'completed',
            'payment_status' => 'paid',
            'subtotal' => 25000,
            'total_amount' => 25000,
            'sold_at' => now(),
        ]);

        $response = $this->actingAs($owner)
            ->withSession([
                'dashboard.current_business_id' => $business->id,
                'dashboard.active_outlet_id' => 'all',
            ])
            ->get(route('transactions.index'));

        $response->assertOk();
        $response->assertSee('TRX-ALL-BRANCH-1');
    }

    public function test_cashier_cannot_access_other_outlet_in_pos_or_dashboard_query(): void
    {
        [$business, , $outletA, $outletB] = $this->setupMultiOutletOwner();

        $cashier = User::factory()->create(['email_verified_at' => now()]);
        $business->users()->attach($cashier->id, [
            'role' => Business::ROLE_CASHIER,
            'outlet_id' => $outletA->id,
        ]);

        $saleInB = Sale::create([
            'business_id' => $business->id,
            'outlet_id' => $outletB->id,
            'transaction_number' => 'TRX-OUTLET-B',
            'status' => 'completed',
            'payment_status' => 'paid',
            'subtotal' => 15000,
            'total_amount' => 15000,
            'sold_at' => now(),
        ]);

        $this->actingAs($cashier)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->postJson(route('pos.shifts.open'), [
                'outlet_id' => $outletB->id,
                'opening_cash' => 100000,
            ])
            ->assertForbidden();

        $this->actingAs($cashier)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->get(route('pos.receipt', ['saleId' => $saleInB->id]))
            ->assertForbidden();

        $dashboardRes = $this->actingAs($cashier)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->get(route('dashboard', ['outlet_id' => $outletB->id]));

        $dashboardRes->assertOk();
        $dashboardRes->assertViewHas('selectedOutletId', $outletA->id);
    }

    public function test_mobile_settings_and_units_enforce_permissions(): void
    {
        [$business, $owner] = $this->setupMultiOutletOwner();
        $member = User::factory()->create(['email_verified_at' => now()]);
        $business->users()->attach($member->id, ['role' => Business::ROLE_MEMBER]);
        $memberToken = $member->createToken('mobile', ['mobile'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$memberToken)
            ->patchJson('/api/mobile/businesses/'.$business->id.'/tax-settings', [
                'tax_enabled' => true,
                'tax_rate' => 11,
            ])
            ->assertForbidden();

        $this->withHeader('Authorization', 'Bearer '.$memberToken)
            ->postJson('/api/mobile/units', [
                'business_id' => $business->id,
                'name' => 'dus',
            ])
            ->assertForbidden();

        $ownerToken = $owner->createToken('mobile', ['mobile'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->postJson('/api/mobile/units', [
                'business_id' => $business->id,
                'name' => 'dus',
            ])
            ->assertOk();
    }

    public function test_cashier_cannot_redeem_pairing_code_for_another_outlet(): void
    {
        [$business, $owner, $outletA, $outletB] = $this->setupMultiOutletOwner();
        $cashier = User::factory()->create(['email_verified_at' => now()]);
        $business->users()->attach($cashier->id, [
            'role' => Business::ROLE_CASHIER,
            'outlet_id' => $outletA->id,
        ]);

        Subscription::factory()->cloud()->create([
            'business_id' => $business->id,
            'outlet_id' => $outletB->id,
        ]);

        /** @var DevicePairingService $pairingService */
        $pairingService = app(DevicePairingService::class);
        $issued = $pairingService->issue($business, $outletB->id, $owner);
        $cashierToken = $cashier->createToken('mobile', ['mobile'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$cashierToken)
            ->postJson('/api/mobile/devices/pair', [
                'business_id' => $business->id,
                'code' => $issued['code'],
                'device_identifier' => 'POS-CASHIER-A',
                'name' => 'Tablet Kasir A',
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'PAIRING_OUTLET_MISMATCH');
    }

    public function test_non_primary_outlet_price_override_and_variant_option_sync_work_cleanly(): void
    {
        [$business, $owner, , $outletB] = $this->setupMultiOutletOwner();
        $token = $owner->createToken('mobile', ['mobile'])->plainTextToken;

        $product = Product::factory()->create([
            'business_id' => $business->id,
            'name' => 'Kopi Awal',
            'price' => 20000,
            'kind' => 'product',
            'is_sellable' => true,
        ]);

        $group = VariantGroup::create([
            'business_id' => $business->id,
            'name' => 'Ukuran',
            'selection_type' => 'single',
            'status' => 'active',
        ]);
        $option = VariantOption::create([
            'business_id' => $business->id,
            'variant_group_id' => $group->id,
            'name' => 'Regular',
            'price_adjustment' => 0,
            'status' => 'active',
        ]);
        $initialSeq = (int) $group->sync_sequence;

        $pushRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/sync/push', [
                'business_id' => $business->id,
                'outlet_id' => $outletB->id,
                'device_identifier' => 'POS-OUTLET-B',
                'request_id' => (string) Str::uuid(),
                'changes' => [
                    'products' => [
                        [
                            'sync_id' => $product->sync_id,
                            'base_sync_version' => (int) $product->sync_version,
                            'name' => 'Kopi Baru',
                            'sku' => $product->sku,
                            'price' => 22000,
                            'status' => 'active',
                        ],
                    ],
                    'variant_groups' => [
                        [
                            'sync_id' => $group->sync_id,
                            'base_sync_version' => (int) $group->sync_version,
                            'name' => 'Ukuran',
                            'selection_type' => 'single',
                            'status' => 'active',
                            'options' => [
                                [
                                    'sync_id' => $option->sync_id,
                                    'name' => 'Large',
                                    'price_adjustment' => 5000,
                                    'status' => 'active',
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

        $pushRes->assertOk();
        $group->refresh();
        $this->assertGreaterThan($initialSeq, (int) $group->sync_sequence);
    }

    /**
     * @return array{0: Business, 1: User, 2: Outlet, 3: Outlet}
     */
    private function setupMultiOutletOwner(): array
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $business = Business::factory()->create();
        $business->users()->attach($owner->id, ['role' => Business::ROLE_OWNER]);
        Subscription::factory()->cloud()->create(['business_id' => $business->id]);

        $outletA = Outlet::factory()->create(['business_id' => $business->id, 'is_primary' => true]);
        $outletB = Outlet::factory()->create(['business_id' => $business->id, 'is_primary' => false]);

        return [$business, $owner, $outletA, $outletB];
    }
}
