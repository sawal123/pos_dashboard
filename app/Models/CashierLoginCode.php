<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Short-lived (30 menit), single-use passwordless login code for a cashier.
 *
 * @property int $id
 * @property int $business_id
 * @property int $outlet_id
 * @property int $user_id
 * @property string $code_hash
 * @property int $created_by
 * @property Carbon $expires_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $used_at
 * @property int|null $used_device_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Business|null $business
 * @property-read Outlet|null $outlet
 * @property-read User|null $cashier
 * @property-read User|null $creator
 * @property-read Device|null $device
 */
#[Fillable([
    'business_id',
    'outlet_id',
    'user_id',
    'code_hash',
    'created_by',
    'expires_at',
    'revoked_at',
    'used_at',
    'used_device_id',
])]
class CashierLoginCode extends Model
{
    /** Number of characters in a cashier login code. */
    public const CODE_LENGTH = 6;

    /** Unambiguous uppercase alphanumeric alphabet (no 0/O, 1/I/L). */
    public const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /** Lifetime of a generated code, in minutes. */
    public const TTL_MINUTES = 30;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * Normalize user input: uppercase and strip spaces/hyphens.
     */
    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s\-]+/', '', trim($code)));
    }

    /**
     * Keyed global hash of a normalized plaintext code.
     */
    public static function hash(string $code): string
    {
        return hash_hmac('sha256', 'cashier-login|'.self::normalize($code), (string) config('app.key'));
    }

    public function isExpired(?Carbon $now = null): bool
    {
        return $this->expires_at === null || $this->expires_at->lessThanOrEqualTo($now ?? now());
    }

    public function isRedeemable(?Carbon $now = null): bool
    {
        $now ??= now();

        return $this->used_at === null
            && $this->revoked_at === null
            && $this->expires_at !== null
            && $this->expires_at->greaterThan($now);
    }

    /**
     * @param  Builder<CashierLoginCode>  $query
     * @return Builder<CashierLoginCode>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('used_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now());
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'used_device_id');
    }
}
