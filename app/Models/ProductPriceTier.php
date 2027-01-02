<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Manual per-product price override for a specific business PriceTier.
 *
 * When a row exists, its `price` overrides the automatic markup formula of the tier.
 *
 * @property int $id
 * @property int $business_id
 * @property int $product_id
 * @property int $price_tier_id
 * @property int $price
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Business|null $business
 * @property-read Product|null $product
 * @property-read PriceTier|null $priceTier
 */
#[Fillable(['business_id', 'product_id', 'price_tier_id', 'price'])]
class ProductPriceTier extends Model
{
    protected $table = 'product_price_tiers';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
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
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<PriceTier, $this>
     */
    public function priceTier(): BelongsTo
    {
        return $this->belongsTo(PriceTier::class);
    }
}
