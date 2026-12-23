<?php

namespace App\Services\Devices;

use App\Exceptions\CashierLoginCodeException;
use App\Models\Business;
use App\Models\CashierLoginCode;
use App\Models\Device;
use App\Models\Outlet;
use App\Models\User;
use App\Services\Authorization\BusinessAuthorizer;
use App\Services\Subscription\CloudDeviceLimit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Passwordless cashier login + automatic device pairing via 6-character code.
 *
 * Flow:
 *  1. Owner generates a 6-character code in Dashboard for a specific cashier
 *     and outlet (TTL 30 minutes, single-use, previous active code revoked).
 *  2. Cashier opens POS Mobile, chooses "Masuk sebagai Kasir", and enters the code.
 *  3. Server atomically verifies the code, binds/registers the cashier's device
 *     to the outlet, marks the code as used, and issues a Sanctum mobile token.
 */
class CashierLoginCodeService
{
    /** Max wrong-code attempts per IP inside the window. */
    public const MAX_ATTEMPTS = 10;

    /** Attempt window, in seconds. */
    public const ATTEMPT_DECAY_SECONDS = 900;

    private const ATTEMPT_KEY_PREFIX = 'cashier-login-code:';

    public function __construct(
        private readonly CloudDeviceLimit $deviceLimit,
        private readonly BusinessAuthorizer $authorizer,
    ) {}

    /**
     * Issue a new 6-character login code for a cashier in an outlet.
     *
     * @return array{code: string, loginCode: CashierLoginCode}
     *
     * @throws CashierLoginCodeException
     */
    public function issue(Business $business, User $cashier, int $outletId, User $actor): array
    {
        $cashierRole = $business->users()
            ->where('users.id', $cashier->id)
            ->first()
            ?->pivot
            ?->getAttribute('role');

        if ($cashierRole !== Business::ROLE_CASHIER) {
            throw new CashierLoginCodeException(
                'CASHIER_ROLE_REQUIRED',
                'Kode login kasir hanya dapat dibuat untuk pengguna dengan peran Kasir.',
                422,
            );
        }

        $outlet = Outlet::query()
            ->where('business_id', $business->id)
            ->whereKey($outletId)
            ->first();

        if (! $outlet instanceof Outlet) {
            throw new CashierLoginCodeException(
                'CASHIER_OUTLET_INVALID',
                'Outlet tidak ditemukan pada bisnis ini.',
                422,
            );
        }

        if ($outlet->status !== 'active') {
            throw new CashierLoginCodeException(
                'CASHIER_OUTLET_INACTIVE',
                'Outlet tidak aktif. Aktifkan outlet terlebih dahulu.',
                422,
            );
        }

        if (! $business->hasCloudAccess() || ! $outlet->hasCloudAccess()) {
            throw new CashierLoginCodeException(
                'CLOUD_SUBSCRIPTION_REQUIRED',
                'Kode login kasir hanya tersedia untuk paket Cloud aktif.',
                403,
            );
        }

        return DB::transaction(function () use ($business, $cashier, $outlet, $actor): array {
            // Keep cashier's assigned outlet in sync if owner chose a specific outlet.
            $business->users()->updateExistingPivot($cashier->id, [
                'outlet_id' => $outlet->id,
            ]);

            // Revoke any previous unused code for this cashier in this business.
            CashierLoginCode::query()
                ->where('business_id', $business->id)
                ->where('user_id', $cashier->id)
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $code = $this->generateUniqueCode();

            $loginCode = CashierLoginCode::create([
                'business_id' => $business->id,
                'outlet_id' => $outlet->id,
                'user_id' => $cashier->id,
                'code_hash' => CashierLoginCode::hash($code),
                'created_by' => $actor->id,
                'expires_at' => now()->addMinutes(CashierLoginCode::TTL_MINUTES),
            ]);

            $loginCode->load('outlet', 'cashier');

            return [
                'code' => $code,
                'loginCode' => $loginCode,
            ];
        });
    }

    /**
     * Redeem a 6-character login code, auto-pair the device, and issue a mobile Bearer token.
     *
     * @param  array{identifier: string, name: string, platform?: string|null, notes?: string|null, app_version?: string|null}  $device
     * @param  array{ip?: string|null, user_agent?: string|null}  $security
     * @return array{user: User, token: string, expires_at: string, business_id: int, outlet_id: int, device: Device}
     *
     * @throws CashierLoginCodeException
     */
    public function redeemAndAuthenticate(
        string $rawCode,
        array $device,
        array $security = [],
    ): array {
        $normalized = CashierLoginCode::normalize($rawCode);
        $ip = (string) ($security['ip'] ?? 'unknown');
        $attemptKey = self::ATTEMPT_KEY_PREFIX.$ip;

        if (RateLimiter::tooManyAttempts($attemptKey, self::MAX_ATTEMPTS)) {
            throw new CashierLoginCodeException(
                'CASHIER_CODE_RATE_LIMITED',
                'Terlalu banyak percobaan kode. Tunggu '.$this->retryAfterMinutes($attemptKey).' menit lalu coba lagi.',
                429,
            );
        }

        if (preg_match('/^[A-Z0-9]{'.CashierLoginCode::CODE_LENGTH.'}$/', $normalized) !== 1) {
            RateLimiter::hit($attemptKey, self::ATTEMPT_DECAY_SECONDS);

            throw new CashierLoginCodeException(
                'CASHIER_CODE_INVALID',
                'Kode login kasir harus '.CashierLoginCode::CODE_LENGTH.' karakter huruf/angka.',
                422,
            );
        }

        try {
            /** @var array{user: User, business: Business, outlet: Outlet, device: Device} $redeemed */
            $redeemed = DB::transaction(function () use ($normalized, $device, $security): array {
                /** @var CashierLoginCode|null $loginCode */
                $loginCode = CashierLoginCode::query()
                    ->where('code_hash', CashierLoginCode::hash($normalized))
                    ->lockForUpdate()
                    ->first();

                if (! $loginCode instanceof CashierLoginCode) {
                    throw new CashierLoginCodeException(
                        'CASHIER_CODE_INVALID',
                        'Kode login kasir tidak valid atau tidak ditemukan.',
                        422,
                    );
                }

                if ($loginCode->used_at !== null) {
                    throw new CashierLoginCodeException(
                        'CASHIER_CODE_ALREADY_USED',
                        'Kode login ini sudah digunakan. Minta kode baru dari pemilik.',
                        409,
                    );
                }

                if ($loginCode->revoked_at !== null) {
                    throw new CashierLoginCodeException(
                        'CASHIER_CODE_REVOKED',
                        'Kode login sudah dibatalkan oleh pemilik. Minta kode baru.',
                        410,
                    );
                }

                if ($loginCode->isExpired()) {
                    throw new CashierLoginCodeException(
                        'CASHIER_CODE_EXPIRED',
                        'Kode login sudah kedaluwarsa (berlaku '.CashierLoginCode::TTL_MINUTES.' menit). Minta kode baru dari pemilik.',
                        410,
                    );
                }

                /** @var Business $lockedBusiness */
                $lockedBusiness = Business::query()
                    ->whereKey($loginCode->business_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedBusiness->hasCloudAccess()) {
                    throw new CashierLoginCodeException(
                        'CLOUD_SUBSCRIPTION_REQUIRED',
                        'Paket Cloud bisnis tidak aktif. Login kasir tidak tersedia.',
                        403,
                    );
                }

                /** @var Outlet|null $outlet */
                $outlet = Outlet::query()
                    ->where('business_id', $lockedBusiness->id)
                    ->whereKey($loginCode->outlet_id)
                    ->first();

                if (! $outlet instanceof Outlet || $outlet->status !== 'active' || ! $outlet->hasCloudAccess()) {
                    throw new CashierLoginCodeException(
                        'CLOUD_SUBSCRIPTION_REQUIRED',
                        'Cabang tidak aktif atau paket Cloud cabang tidak aktif.',
                        403,
                    );
                }

                /** @var User|null $cashier */
                $cashier = User::query()->whereKey($loginCode->user_id)->first();
                if (! $cashier instanceof User) {
                    throw new CashierLoginCodeException(
                        'CASHIER_ACCESS_REVOKED',
                        'Akun kasir tidak ditemukan atau sudah dihapus.',
                        403,
                    );
                }

                $role = $this->authorizer->roleIn($cashier, $lockedBusiness);
                if ($role !== Business::ROLE_CASHIER) {
                    throw new CashierLoginCodeException(
                        'CASHIER_ACCESS_REVOKED',
                        'Akses kasir sudah dicabut oleh pemilik.',
                        403,
                    );
                }

                $identifier = trim((string) $device['identifier']);

                /** @var Device|null $existing */
                $existing = Device::query()
                    ->where('business_id', $lockedBusiness->id)
                    ->where('identifier', $identifier)
                    ->lockForUpdate()
                    ->first();

                if ($existing instanceof Device && $existing->status !== Device::STATUS_ACTIVE) {
                    throw new CashierLoginCodeException(
                        'DEVICE_INACTIVE',
                        'Perangkat ini dinonaktifkan. Minta pemilik mengaktifkannya kembali di Dashboard.',
                        403,
                    );
                }

                if ($existing instanceof Device && (int) $existing->outlet_id !== (int) $outlet->id) {
                    throw new CashierLoginCodeException(
                        'DEVICE_OUTLET_MISMATCH',
                        'Perangkat ini sudah terdaftar pada outlet lain. Minta pemilik memindahkannya lewat Dashboard.',
                        409,
                    );
                }

                if (! $existing instanceof Device) {
                    if ($this->deviceLimit->isReached($lockedBusiness)) {
                        throw new CashierLoginCodeException(
                            'CLOUD_DEVICE_LIMIT_REACHED',
                            'Batas perangkat Cloud tercapai (maksimal '.$this->deviceLimit->limit().' perangkat aktif). Nonaktifkan perangkat lain terlebih dahulu.',
                            403,
                        );
                    }

                    try {
                        $existing = Device::create([
                            'business_id' => $lockedBusiness->id,
                            'outlet_id' => $outlet->id,
                            'name' => trim((string) ($device['name'] ?? '')) ?: 'Kasir Mobile',
                            'identifier' => $identifier,
                            'platform' => $device['platform'] ?? null,
                            'status' => Device::STATUS_ACTIVE,
                            'registered_at' => now(),
                            'last_seen_at' => now(),
                            'notes' => $device['notes'] ?? null,
                        ]);
                    } catch (UniqueConstraintViolationException) {
                        $existing = Device::query()
                            ->where('business_id', $lockedBusiness->id)
                            ->where('identifier', $identifier)
                            ->firstOrFail();
                    }
                }

                $existing->forceFill([
                    'paired_user_id' => $cashier->id,
                    'paired_at' => now(),
                    'last_ip' => $security['ip'] ?? null,
                    'user_agent' => $security['user_agent'] ?? null,
                    'app_version' => $device['app_version'] ?? null,
                    'last_seen_at' => now(),
                ])->save();

                $loginCode->forceFill([
                    'used_at' => now(),
                    'used_device_id' => $existing->id,
                ])->save();

                $existing->setRelation('outlet', $outlet);

                return [
                    'user' => $cashier,
                    'business' => $lockedBusiness,
                    'outlet' => $outlet,
                    'device' => $existing,
                ];
            });
        } catch (CashierLoginCodeException $exception) {
            if ($exception->errorCode === 'CASHIER_CODE_INVALID') {
                RateLimiter::hit($attemptKey, self::ATTEMPT_DECAY_SECONDS);
            }

            throw $exception;
        }

        RateLimiter::clear($attemptKey);

        $cashier = $redeemed['user'];
        $expiresAt = now()->addDays(max(1, (int) config('auth_mobile.token_ttl_days', 30)));
        $accessToken = $cashier->createToken('mobile-api', ['mobile'], $expiresAt);

        return [
            'user' => $cashier,
            'token' => $accessToken->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'business_id' => (int) $redeemed['business']->id,
            'outlet_id' => (int) $redeemed['outlet']->id,
            'device' => $redeemed['device'],
        ];
    }

    /**
     * @throws CashierLoginCodeException
     */
    private function generateUniqueCode(): string
    {
        $alphabet = CashierLoginCode::ALPHABET;
        $maxIndex = strlen($alphabet) - 1;

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $code = '';
            for ($i = 0; $i < CashierLoginCode::CODE_LENGTH; $i++) {
                $code .= $alphabet[random_int(0, $maxIndex)];
            }

            $taken = CashierLoginCode::query()
                ->where('code_hash', CashierLoginCode::hash($code))
                ->exists();

            if (! $taken) {
                return $code;
            }
        }

        throw new CashierLoginCodeException(
            'CASHIER_CODE_UNAVAILABLE',
            'Kode login kasir tidak dapat dibuat saat ini. Coba lagi.',
            503,
        );
    }

    private function retryAfterMinutes(string $key): int
    {
        return max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
    }
}
