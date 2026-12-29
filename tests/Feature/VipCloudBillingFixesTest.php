<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Outlet;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use App\Services\Subscription\Midtrans\MidtransGateway;
use App\Services\Subscription\Midtrans\MidtransNotificationResult;
use App\Services\Subscription\Midtrans\MidtransSnapResponse;
use App\Services\Subscription\MidtransWebhookService;
use App\Services\Subscription\SubscriptionCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VipCloudBillingFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_rejects_gross_amount_mismatch_without_activating(): void
    {
        $business = Business::factory()->create();
        $user = User::factory()->create();
        $payment = SubscriptionPayment::factory()->create([
            'business_id' => $business->id,
            'user_id' => $user->id,
            'provider' => SubscriptionPayment::PROVIDER_MIDTRANS,
            'provider_order_id' => 'ORDER-AMOUNT-MISMATCH',
            'amount' => 149000,
            'currency' => 'IDR',
            'status' => SubscriptionPayment::STATUS_PENDING,
        ]);

        app(MidtransWebhookService::class)->applyVerifiedNotification(new MidtransNotificationResult(
            orderId: 'ORDER-AMOUNT-MISMATCH',
            transactionStatus: 'settlement',
            fraudStatus: 'accept',
            transactionId: 'TX-1',
            paymentType: 'qris',
            payload: [
                'order_id' => 'ORDER-AMOUNT-MISMATCH',
                'transaction_status' => 'settlement',
                'gross_amount' => '1000.00',
                'currency' => 'IDR',
            ],
        ));

        $payment->refresh();
        $this->assertSame(SubscriptionPayment::STATUS_PENDING, $payment->status);
        $this->assertNull($payment->activated_at);
    }

    public function test_reusing_idempotency_key_after_cancelled_payment_succeeds(): void
    {
        $business = Business::factory()->create();
        $user = User::factory()->create();
        $business->users()->attach($user->id, ['role' => Business::ROLE_OWNER]);

        SubscriptionPayment::factory()->create([
            'business_id' => $business->id,
            'user_id' => $user->id,
            'idempotency_key' => 'idem-retry-1',
            'status' => SubscriptionPayment::STATUS_CANCELLED,
        ]);

        $gateway = $this->createMock(MidtransGateway::class);
        $gateway->method('isConfigured')->willReturn(true);
        $gateway->method('createSnapTransaction')->willReturn(new MidtransSnapResponse('snap-tok-2', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-tok-2'));
        $this->app->instance(MidtransGateway::class, $gateway);

        $plan = SubscriptionPlan::factory()->create([
            'code' => Subscription::PLAN_CLOUD,
            'is_active' => true,
        ]);
        SubscriptionPlanPrice::factory()->create([
            'subscription_plan_id' => $plan->id,
            'billing_period' => 'monthly',
            'currency' => 'IDR',
            'price_minor' => 149000,
            'is_active' => true,
        ]);

        $newPayment = app(SubscriptionCheckoutService::class)->createCheckout(
            business: $business,
            user: $user,
            plan: Subscription::PLAN_CLOUD,
            period: 'monthly',
            idempotencyKey: 'idem-retry-1',
        );

        $this->assertSame(SubscriptionPayment::STATUS_PENDING, $newPayment->status);
        $this->assertSame('snap-tok-2', $newPayment->snap_token);
    }

    public function test_mobile_payments_includes_outlet_id_and_branch_subscription(): void
    {
        $business = Business::factory()->create();
        $user = User::factory()->create();
        $business->users()->attach($user->id, ['role' => Business::ROLE_OWNER]);
        $branch = Outlet::factory()->create(['business_id' => $business->id, 'is_primary' => false]);

        Subscription::create([
            'business_id' => $business->id,
            'outlet_id' => $branch->id,
            'scope_key' => Subscription::scopeKeyFor($branch->id),
            'plan' => Subscription::PLAN_CLOUD,
            'status' => Subscription::STATUS_ACTIVE,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addMonth(),
        ]);

        SubscriptionPayment::factory()->create([
            'business_id' => $business->id,
            'outlet_id' => $branch->id,
            'user_id' => $user->id,
            'provider' => SubscriptionPayment::PROVIDER_MIDTRANS,
            'provider_order_id' => 'ORDER-BRANCH-HIST',
            'status' => SubscriptionPayment::STATUS_PAID,
        ]);

        $token = $user->createToken('mobile', ['mobile'])->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/mobile/subscription/payments?business_id='.$business->id)
            ->assertOk()
            ->assertJsonPath('data.0.outlet_id', $branch->id)
            ->assertJsonPath('data.0.subscription.plan', Subscription::PLAN_CLOUD)
            ->assertJsonPath('data.0.subscription.status', Subscription::STATUS_ACTIVE);
    }
}
