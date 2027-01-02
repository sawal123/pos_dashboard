<?php

namespace App\Services\Platform;

use App\Models\Business;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\Subscription\PremiumPolicy;
use App\Services\Subscription\PremiumPricing;
use App\Services\Subscription\SubscriptionPeriodCalculator;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SubscriptionAdministrationService
{
    public function __construct(
        private readonly PremiumPolicy $policy,
        private readonly SubscriptionPeriodCalculator $calculator = new SubscriptionPeriodCalculator,
        private readonly ?PremiumPricing $pricing = null,
    ) {}

    /**
     * Manually activate Cloud plan for a subscription with official duration.
     */
    public function activateCloud(Subscription $subscription, string $billingPeriod): Subscription
    {
        $this->ensureValidBillingPeriod($billingPeriod);

        $now = Carbon::now();
        $expiresAt = $this->calculateExpiry($now, $billingPeriod);

        $subscription->forceFill([
            'plan' => Subscription::PLAN_CLOUD,
            'status' => Subscription::STATUS_ACTIVE,
            'starts_at' => $now,
            'expires_at' => $expiresAt,
        ])->save();

        return $subscription;
    }

    /**
     * Manually activate Cloud plan for a business (creates subscription row if missing).
     */
    public function activateCloudForBusiness(Business $business, string $billingPeriod): Subscription
    {
        $this->ensureValidBillingPeriod($billingPeriod);

        $now = Carbon::now();
        $expiresAt = $this->calculateExpiry($now, $billingPeriod);

        /** @var Subscription $subscription */
        $subscription = Subscription::query()->updateOrCreate(
            [
                'business_id' => $business->id,
                'scope_key' => Subscription::SCOPE_PRIMARY,
            ],
            [
                'outlet_id' => null,
                'plan' => Subscription::PLAN_CLOUD,
                'status' => Subscription::STATUS_ACTIVE,
                'starts_at' => $now,
                'expires_at' => $expiresAt,
            ],
        );

        return $subscription;
    }

    /**
     * Manually renew Cloud subscription.
     * - If active and expires_at is future: extends from expires_at.
     * - If expired, inactive, or past expiry: extends from now().
     */
    public function renewCloud(Subscription $subscription, string $billingPeriod): Subscription
    {
        $this->ensureValidBillingPeriod($billingPeriod);

        $now = Carbon::now();

        // If currently active Cloud with a future expiry, preserve remaining time
        if (
            $subscription->isCloud()
            && $subscription->status === Subscription::STATUS_ACTIVE
            && $subscription->expires_at !== null
            && $subscription->expires_at->gt($now)
        ) {
            $base = $subscription->expires_at;
            $startsAt = $subscription->starts_at ?? $now;
        } else {
            $base = $now;
            $startsAt = $subscription->starts_at ?? $now;
        }

        $expiresAt = $this->calculateExpiry($base, $billingPeriod);

        $subscription->forceFill([
            'plan' => Subscription::PLAN_CLOUD,
            'status' => Subscription::STATUS_ACTIVE,
            'starts_at' => $startsAt,
            'expires_at' => $expiresAt,
        ])->save();

        return $subscription;
    }

    /**
     * Administratively downgrade subscription to Free tier.
     * Does NOT delete business, devices, sync, or backup data.
     */
    public function downgradeToFree(Subscription $subscription): Subscription
    {
        $subscription->forceFill([
            'plan' => Subscription::PLAN_FREE,
            'status' => Subscription::STATUS_ACTIVE,
        ])->save();

        return $subscription;
    }

    /**
     * Administratively set subscription to Inactive.
     * Immediately revokes cloud entitlement.
     */
    public function setInactive(Subscription $subscription): Subscription
    {
        $subscription->forceFill([
            'status' => Subscription::STATUS_INACTIVE,
        ])->save();

        return $subscription;
    }

    /**
     * Record a manual subscription payment created by a Platform Admin so it
     * appears in both the business owner's and platform's transaction history.
     */
    public function recordManualPayment(
        Subscription $subscription,
        string $billingPeriod,
        User $actor,
        string $action,
        ?int $amount = null,
        ?string $note = null,
    ): SubscriptionPayment {
        $pricing = $this->pricing ?? new PremiumPricing($this->policy);
        $resolvedPrice = $pricing->priceFor(Subscription::PLAN_CLOUD, $billingPeriod);

        $finalAmount = $amount !== null
            ? max(0, $amount)
            : (int) ($resolvedPrice['price_minor'] ?? 0);
        $currency = (string) ($resolvedPrice['currency'] ?? 'IDR');
        $now = Carbon::now();

        return SubscriptionPayment::create([
            'business_id' => $subscription->business_id,
            'outlet_id' => $subscription->outlet_id,
            'user_id' => $actor->id,
            'provider' => SubscriptionPayment::PROVIDER_MANUAL,
            'provider_order_id' => 'manual-'.$subscription->business_id.'-'.strtoupper((string) Str::ulid()),
            'plan' => Subscription::PLAN_CLOUD,
            'billing_period' => $billingPeriod,
            'currency' => $currency,
            'amount' => $finalAmount,
            'status' => SubscriptionPayment::STATUS_PAID,
            'provider_payment_type' => 'manual_admin',
            'provider_transaction_status' => 'settlement',
            'provider_payload' => array_filter([
                'action' => $action,
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'actor_email' => $actor->email,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ], static fn ($v) => $v !== null),
            'paid_at' => $now,
            'activated_at' => $now,
            'expires_at' => $subscription->expires_at,
        ]);
    }

    /**
     * Calculate expiry timestamp from base date using canonical billing period.
     */
    private function calculateExpiry(\DateTimeInterface|CarbonInterface $base, string $billingPeriod): Carbon
    {
        return $this->calculator->calculateExpiry($base, $billingPeriod);
    }

    /**
     * Ensure billing period is officially supported by policy.
     */
    private function ensureValidBillingPeriod(string $billingPeriod): void
    {
        if (! $this->policy->supportsBillingPeriod($billingPeriod)) {
            throw new InvalidArgumentException("Billing period '{$billingPeriod}' is not supported by policy.");
        }
    }
}
