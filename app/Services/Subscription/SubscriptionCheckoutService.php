<?php

namespace App\Services\Subscription;

use App\Models\Business;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\Subscription\Midtrans\MidtransGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SubscriptionCheckoutService
{
    public function __construct(
        private readonly PremiumPricing $pricing,
        private readonly PremiumPolicy $policy,
        private readonly MidtransGateway $midtrans,
    ) {}

    public function isCheckoutConfigured(): bool
    {
        return $this->readiness()['ready'];
    }

    /**
     * ADMIN-06 — factual checkout readiness for the canonical Premium plan.
     *
     * Single source of truth for "is checkout ready?": the same rule that gates
     * `checkout_available`. The reasons are descriptive only and never include
     * credentials.
     *
     * @return array{ready: bool, reasons: list<string>}
     */
    public function readiness(): array
    {
        $reasons = [];
        $planCode = $this->policy->planCode();

        if (! $this->pricing->planExists($planCode)) {
            $reasons[] = 'Paket Cloud belum tersedia.';
        } elseif (! $this->pricing->planIsActive($planCode)) {
            $reasons[] = 'Paket Cloud sedang nonaktif.';
        } else {
            foreach ($this->policy->billingPeriods() as $period) {
                if ($this->pricing->priceFor($planCode, $period) === null) {
                    $reasons[] = $this->periodLabel($period).' belum tersedia atau nonaktif.';
                }
            }
        }

        if (! $this->midtrans->isConfigured()) {
            $reasons[] = 'Midtrans belum dikonfigurasi.';
        }

        return [
            'ready' => $reasons === [],
            'reasons' => $reasons,
        ];
    }

    private function periodLabel(string $period): string
    {
        return match ($period) {
            'monthly' => 'Harga Bulanan',
            'yearly' => 'Harga Tahunan',
            default => 'Harga '.$period,
        };
    }

    public function createCheckout(
        Business $business,
        User $user,
        string $plan,
        string $period,
        ?string $idempotencyKey = null,
        ?int $outletId = null,
    ): SubscriptionPayment {
        $price = $this->pricing->priceFor($plan, $period);

        if ($price === null || ! $this->midtrans->isConfigured()) {
            throw new PricingUnavailableException;
        }

        // Normalize primary outlet to NULL so primary-outlet checkouts reuse
        // the canonical business-level subscription scope.
        if ($outletId !== null) {
            $isPrimary = $business->outlets()->whereKey($outletId)->value('is_primary');
            if ($isPrimary) {
                $outletId = null;
            }
        }

        $payment = DB::transaction(function () use ($business, $user, $plan, $period, $idempotencyKey, $price, $outletId): SubscriptionPayment {
            if ($idempotencyKey !== null) {
                /** @var SubscriptionPayment|null $keyMatch */
                $keyMatch = SubscriptionPayment::query()
                    ->where('business_id', $business->id)
                    ->where('user_id', $user->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($keyMatch !== null) {
                    if ($keyMatch->status === SubscriptionPayment::STATUS_PAID
                        || ($keyMatch->status === SubscriptionPayment::STATUS_PENDING && $keyMatch->snap_token !== null && $keyMatch->redirect_url !== null)) {
                        return $keyMatch;
                    }

                    if ($keyMatch->status === SubscriptionPayment::STATUS_PENDING) {
                        return $keyMatch;
                    }

                    // Terminal payment (cancelled/expired/failed): release key so retry creates a clean checkout.
                    $keyMatch->forceFill(['idempotency_key' => null])->save();
                }
            }

            $existing = $this->existingPendingPayment($business, $plan, $period, $price['currency'], $price['price_minor'], $idempotencyKey, $outletId);

            if ($existing !== null) {
                return $existing;
            }

            return SubscriptionPayment::query()->create([
                'business_id' => $business->id,
                'outlet_id' => $outletId,
                'user_id' => $user->id,
                'provider' => SubscriptionPayment::PROVIDER_MIDTRANS,
                'provider_order_id' => $this->newProviderOrderId($business),
                'idempotency_key' => $idempotencyKey,
                'plan' => $plan,
                'billing_period' => $period,
                'currency' => $price['currency'],
                'amount' => $price['price_minor'],
                'status' => SubscriptionPayment::STATUS_PENDING,
                'expires_at' => now()->addMinutes(30),
            ]);
        });

        if ($payment->status !== SubscriptionPayment::STATUS_PENDING || ($payment->snap_token !== null && $payment->redirect_url !== null)) {
            return $payment;
        }

        $snap = $this->midtrans->createSnapTransaction($payment, $business, $user);

        $payment->forceFill([
            'snap_token' => $snap->token,
            'redirect_url' => $snap->redirectUrl,
        ])->save();

        return $payment;
    }

    private function existingPendingPayment(
        Business $business,
        string $plan,
        string $period,
        string $currency,
        int $amount,
        ?string $idempotencyKey,
        ?int $outletId = null,
    ): ?SubscriptionPayment {
        $query = SubscriptionPayment::query()
            ->where('business_id', $business->id)
            ->where('plan', $plan)
            ->where('billing_period', $period)
            ->where('currency', $currency)
            ->where('amount', $amount)
            ->where('status', SubscriptionPayment::STATUS_PENDING)
            ->lockForUpdate();

        if ($outletId === null) {
            $query->whereNull('outlet_id');
        } else {
            $query->where('outlet_id', $outletId);
        }

        if ($idempotencyKey !== null) {
            $query->where('idempotency_key', $idempotencyKey);
        } else {
            $query->whereNull('idempotency_key')
                ->where('created_at', '>=', now()->subMinutes(30));
        }

        /** @var SubscriptionPayment|null $payment */
        $payment = $query->latest('id')->first();

        return $payment;
    }

    private function newProviderOrderId(Business $business): string
    {
        return 'pdash-'.$business->id.'-'.Str::ulid();
    }
}
