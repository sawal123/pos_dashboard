<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('platform_audit_logs') || ! Schema::hasTable('subscription_payments')) {
            return;
        }

        // Preload active Cloud prices keyed by billing_period (if configured in DB).
        $pricesByPeriod = [];
        if (Schema::hasTable('subscription_plans') && Schema::hasTable('subscription_plan_prices')) {
            $cloudPlanId = DB::table('subscription_plans')->where('code', 'cloud')->value('id');
            if ($cloudPlanId !== null) {
                $rows = DB::table('subscription_plan_prices')
                    ->where('subscription_plan_id', $cloudPlanId)
                    ->where('is_active', true)
                    ->get(['billing_period', 'currency', 'price_minor']);

                foreach ($rows as $row) {
                    $pricesByPeriod[(string) $row->billing_period] = [
                        'amount' => (int) $row->price_minor,
                        'currency' => (string) ($row->currency ?: 'IDR'),
                    ];
                }
            }
        }

        $logs = DB::table('platform_audit_logs')
            ->whereIn('action', ['subscription.cloud_activated', 'subscription.cloud_renewed'])
            ->whereNotNull('business_id')
            ->orderBy('id')
            ->get();

        foreach ($logs as $log) {
            $metadata = is_string($log->metadata) ? json_decode($log->metadata, true) : (array) $log->metadata;
            if (! is_array($metadata)) {
                $metadata = [];
            }

            // Skip entries that already recorded a manual SubscriptionPayment.
            if (! empty($metadata['manual_payment_id'])) {
                continue;
            }

            $orderId = 'manual-audit-'.$log->id;
            if (DB::table('subscription_payments')->where('provider_order_id', $orderId)->exists()) {
                continue;
            }

            $businessId = (int) $log->business_id;
            if (! DB::table('businesses')->where('id', $businessId)->exists()) {
                continue;
            }

            $billingPeriod = isset($metadata['billing_period']) && in_array($metadata['billing_period'], ['monthly', 'yearly'], true)
                ? (string) $metadata['billing_period']
                : 'monthly';

            $priceInfo = $pricesByPeriod[$billingPeriod] ?? ['amount' => 0, 'currency' => 'IDR'];
            $amount = isset($metadata['amount']) && is_numeric($metadata['amount'])
                ? max(0, (int) $metadata['amount'])
                : (int) $priceInfo['amount'];

            $afterState = is_string($log->after_state) ? json_decode($log->after_state, true) : (array) $log->after_state;
            $expiresAt = null;
            if (is_array($afterState) && ! empty($afterState['expires_at'])) {
                try {
                    $expiresAt = Carbon::parse((string) $afterState['expires_at'])->toDateTimeString();
                } catch (Throwable) {
                    $expiresAt = null;
                }
            }

            $action = $log->action === 'subscription.cloud_renewed' ? 'renew' : 'activate';
            $actorUserId = $log->actor_user_id !== null && DB::table('users')->where('id', (int) $log->actor_user_id)->exists()
                ? (int) $log->actor_user_id
                : null;

            $timestamp = $log->created_at ?? now()->toDateTimeString();

            DB::table('subscription_payments')->insert([
                'business_id' => $businessId,
                'outlet_id' => null,
                'user_id' => $actorUserId,
                'provider' => 'manual',
                'provider_order_id' => $orderId,
                'plan' => 'cloud',
                'billing_period' => $billingPeriod,
                'currency' => (string) $priceInfo['currency'],
                'amount' => $amount,
                'status' => 'paid',
                'provider_payment_type' => 'manual_admin',
                'provider_transaction_status' => 'settlement',
                'provider_payload' => json_encode([
                    'action' => $action,
                    'actor_id' => $actorUserId,
                    'actor_name' => (string) ($log->actor_name ?? 'Platform Admin'),
                    'actor_email' => (string) ($log->actor_email ?? ''),
                    'note' => $action === 'renew' ? 'Perpanjangan manual oleh Admin' : 'Aktivasi manual oleh Admin',
                    'backfilled_from_audit_log_id' => (int) $log->id,
                ]),
                'paid_at' => $timestamp,
                'activated_at' => $timestamp,
                'expires_at' => $expiresAt,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }
    }

    public function down(): void
    {
        // Additive data backfill — intentionally non-destructive on rollback.
    }
};
