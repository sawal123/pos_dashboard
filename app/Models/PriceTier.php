<?php

namespace App\Models;

use App\Models\Concerns\HasSyncMetadata;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Business-level pricing tier / sales channel (e.g. GrabFood, GoFood, ShopeeFood, Grosir).
 *
 * The Outlet (master) price is represented by a null price_tier_id.
 *
 * @property int $id
 * @property int $business_id
 * @property string $name
 * @property string|null $code
 * @property string $markup_type
 * @property string $markup_value
 * @property int $rounding_unit
 * @property bool $is_active
 * @property int $sort_order
 * @property string $status
 * @property string $sync_id
 * @property int $sync_version
 * @property int|null $sync_sequence
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Business|null $business
 * @property-read Collection<int, ProductPriceTier> $productPrices
 * @property-read Collection<int, Sale> $sales
 */
#[Fillable(['business_id', 'name', 'code', 'markup_type', 'markup_value', 'rounding_unit', 'is_active', 'sort_order', 'status'])]
class PriceTier extends Model
{
    use HasSyncMetadata;

    public const MARKUP_NONE = 'none';

    public const MARKUP_PERCENT = 'percent';

    public const MARKUP_FIXED = 'fixed';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DELETED = 'deleted';

    /**
     * Allowed rounding units in IDR.
     *
     * @var list<int>
     */
    public const ALLOWED_ROUNDING_UNITS = [0, 100, 500, 1000];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'markup_type' => self::MARKUP_NONE,
        'markup_value' => 0,
        'rounding_unit' => 0,
        'is_active' => true,
        'sort_order' => 0,
        'status' => self::STATUS_ACTIVE,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'markup_value' => 'decimal:2',
            'rounding_unit' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * @return HasMany<ProductPriceTier, $this>
     */
    public function productPrices(): HasMany
    {
        return $this->hasMany(ProductPriceTier::class);
    }

    /**
     * @return HasMany<Sale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /**
     * Human-readable summary of the automatic markup rule.
     */
    public function markupLabel(): string
    {
        $val = (float) $this->markup_value;
        if ($this->markup_type === self::MARKUP_PERCENT && $val != 0.0) {
            $sign = $val > 0 ? '+' : '';
            $formatted = rtrim(rtrim(number_format($val, 2, ',', '.'), '0'), ',');

            return "{$sign}{$formatted}%";
        }

        if ($this->markup_type === self::MARKUP_FIXED && $val != 0.0) {
            $sign = $val > 0 ? '+' : '-';

            return $sign.'Rp '.number_format((int) round(abs($val)), 0, ',', '.');
        }

        return 'Ikut Harga Outlet';
    }

    /**
     * Return a human-readable reason if this tier cannot be deleted because it
     * is still referenced by product overrides or historical sales; null if safe.
     */
    public function deletionBlockReason(): ?string
    {
        $productsCount = (int) $this->productPrices()->count();
        $salesCount = (int) $this->sales()->count();

        if ($productsCount > 0 && $salesCount > 0) {
            return "Tingkatan harga \"{$this->name}\" tidak dapat dihapus karena masih digunakan pada {$productsCount} produk/menu dan {$salesCount} transaksi. Silakan nonaktifkan saja jika tidak ingin ditampilkan di POS.";
        }

        if ($productsCount > 0) {
            return "Tingkatan harga \"{$this->name}\" tidak dapat dihapus karena masih digunakan pada {$productsCount} produk/menu. Hapus override harga pada produk terkait terlebih dahulu atau nonaktifkan tingkatan ini.";
        }

        if ($salesCount > 0) {
            return "Tingkatan harga \"{$this->name}\" tidak dapat dihapus karena sudah memiliki {$salesCount} riwayat transaksi. Silakan nonaktifkan saja jika tidak ingin ditampilkan di POS.";
        }

        return null;
    }

    public function canBeDeleted(): bool
    {
        return $this->deletionBlockReason() === null;
    }
}
