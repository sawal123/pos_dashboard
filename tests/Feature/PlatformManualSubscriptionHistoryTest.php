<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\PlatformAuditLog;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Support\PlatformAuditAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformManualSubscriptionHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_platform_activation_and_renewal_appear_in_user_and_platform_history(): void
    {
        $admin = User::factory()->create([
            'name' => 'Platform Owner',
            'is_platform_admin' => true,
            'email_verified_at' => now(),
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_confirmed_at' => now(),
        ]);

        $owner = User::factory()->create(['email_verified_at' => now()]);
        $business = Business::factory()->create(['name' => 'Kedai Kopi Maju']);
        $business->users()->attach($owner->id, ['role' => Business::ROLE_OWNER]);

        $subscription = Subscription::create([
            'business_id' => $business->id,
            'plan' => Subscription::PLAN_FREE,
            'status' => Subscription::STATUS_ACTIVE,
        ]);

        // 1. Platform Admin manually activates Cloud yearly with custom amount + note
        $this->actingAs($admin)
            ->patch(route('platform.subscriptions.activate', $subscription), [
                'billing_period' => 'yearly',
                'amount' => 490000,
                'note' => 'Transfer BCA Manual',
            ])
            ->assertRedirect(route('platform.subscriptions.show', $subscription));

        /** @var SubscriptionPayment|null $activatePayment */
        $activatePayment = SubscriptionPayment::query()
            ->where('business_id', $business->id)
            ->where('provider', SubscriptionPayment::PROVIDER_MANUAL)
            ->first();

        $this->assertNotNull($activatePayment);
        $this->assertSame(SubscriptionPayment::STATUS_PAID, $activatePayment->status);
        $this->assertSame(490000, (int) $activatePayment->amount);
        $this->assertSame('yearly', $activatePayment->billing_period);
        $this->assertSame('Transfer BCA Manual', $activatePayment->manualNote());

        // 2. Platform Admin manually renews Cloud monthly
        $this->actingAs($admin)
            ->post(route('platform.subscriptions.renew', $subscription), [
                'billing_period' => 'monthly',
                'amount' => 50000,
                'note' => 'Perpanjangan Tunai',
            ])
            ->assertRedirect(route('platform.subscriptions.show', $subscription));

        $this->assertSame(2, SubscriptionPayment::where('business_id', $business->id)->where('provider', SubscriptionPayment::PROVIDER_MANUAL)->count());

        // 3. Visible on Platform Admin subscription detail & payments index
        $this->actingAs($admin)
            ->get(route('platform.subscriptions.show', $subscription))
            ->assertOk()
            ->assertSee('Riwayat Transaksi Langganan')
            ->assertSee('Manual Admin')
            ->assertSee('Transfer BCA Manual')
            ->assertSee('Perpanjangan Tunai');

        $this->actingAs($admin)
            ->get(route('platform.payments.index'))
            ->assertOk()
            ->assertSee('Manual Admin')
            ->assertSee($activatePayment->provider_order_id);

        // 4. Visible on User Dashboard subscription page
        $this->actingAs($owner)
            ->get(route('subscriptions.index'))
            ->assertOk()
            ->assertSee('Riwayat Transaksi Langganan')
            ->assertSee('Manual Admin')
            ->assertSee('Transfer BCA Manual')
            ->assertSee('490.000');
    }

    public function test_backfill_migration_imports_historical_manual_audit_logs_idempotently(): void
    {
        $admin = User::factory()->create([
            'name' => 'Platform Owner',
            'email' => 'owner@platform.test',
            'is_platform_admin' => true,
        ]);
        $business = Business::factory()->create(['name' => 'Toko Lama']);

        $log = PlatformAuditLog::create([
            'actor_user_id' => $admin->id,
            'actor_name' => $admin->name,
            'actor_email' => $admin->email,
            'action' => PlatformAuditAction::SUBSCRIPTION_CLOUD_ACTIVATED,
            'target_type' => PlatformAuditAction::TARGET_SUBSCRIPTION,
            'target_id' => '99',
            'target_label' => $business->name,
            'business_id' => $business->id,
            'before_state' => ['plan' => 'free'],
            'after_state' => ['plan' => 'cloud', 'expires_at' => now()->addYear()->toIso8601String()],
            'metadata' => ['billing_period' => 'yearly', 'administrative_override' => true],
            'created_at' => now()->subDays(3),
        ]);

        $migration = require database_path('migrations/2027_01_02_000001_backfill_manual_subscription_payments_from_audit_logs.php');
        $migration->up();
        // Re-running must be idempotent (no duplicate row)
        $migration->up();

        $payments = SubscriptionPayment::where('business_id', $business->id)->get();
        $this->assertCount(1, $payments);
        $this->assertSame('manual-audit-'.$log->id, $payments[0]->provider_order_id);
        $this->assertSame(SubscriptionPayment::PROVIDER_MANUAL, $payments[0]->provider);
        $this->assertSame(SubscriptionPayment::STATUS_PAID, $payments[0]->status);
        $this->assertSame('yearly', $payments[0]->billing_period);
    }
}
