<?php

namespace App\Models;

use App\Models\Concerns\HasSyncMetadata;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $business_id
 * @property int|null $category_id
 * @property string $name
 * @property string $sku
 * @property string|null $barcode
 * @property string|null $image_path
 * @property-read string|null $image_url
 * @property int $price
 * @property int|null $promo_price
 * @property string $kind
 * @property bool $is_sellable
 * @property string $cost
 * @property string|null $hpp
 * @property string $hpp_method
 * @property string $cost_source
 * @property string $hpp_overhead_fixed
 * @property string $hpp_overhead_percent
 * @property Carbon|null $hpp_calculated_at
 * @property string $stock
 * @property string $unit
 * @property string $min_stock
 * @property string $pricing_unit
 * @property string $min_quantity
 * @property string|null $estimated_duration
 * @property string $status
 * @property string $sync_id
 * @property int $sync_version
 * @property int $sync_sequence
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Business|null $business
 * @property-read Category|null $category
 * @property-read Collection<int, SaleItem> $saleItems
 * @property-read Collection<int, StockMovement> $stockMovements
 * @property-read Collection<int, ProductRecipeItem> $recipeItems
 * @property-read Collection<int, ProductRecipeItem> $usedInRecipes
 * @property-read Collection<int, ProductCostHistory> $costHistories
 */
#[Fillable(['business_id', 'category_id', 'name', 'sku', 'barcode', 'image_path', 'price', 'promo_price', 'kind', 'is_sellable', 'cost', 'hpp', 'hpp_method', 'cost_source', 'hpp_overhead_fixed', 'hpp_overhead_percent', 'hpp_calculated_at', 'stock', 'unit', 'min_stock', 'pricing_unit', 'min_quantity', 'estimated_duration', 'status'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasSyncMetadata;

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'image_url',
        'discount_percent',
        'effective_price',
    ];

    /**
     * Get discount percentage if promo price is active.
     */
    public function getDiscountPercentAttribute(): int
    {
        if ($this->promo_price !== null && $this->promo_price > 0 && $this->price > 0 && $this->promo_price < $this->price) {
            return (int) round((($this->price - $this->promo_price) / $this->price) * 100);
        }

        return 0;
    }

    /**
     * Get effective selling price (promo price if active, otherwise regular price).
     */
    public function getEffectivePriceAttribute(): int
    {
        if ($this->promo_price !== null && $this->promo_price > 0 && $this->promo_price < $this->price) {
            return (int) $this->promo_price;
        }

        return (int) $this->price;
    }

    /**
     * Get the full URL to the product's image.
     */
    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        if (str_starts_with($this->image_path, 'http://') || str_starts_with($this->image_path, 'https://')) {
            return $this->image_path;
        }

        return asset('storage/'.$this->image_path);
    }

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'kind' => 'product',
        'is_sellable' => true,
        'cost' => 0,
        'hpp_method' => 'average',
        'cost_source' => 'hpp',
        'hpp_overhead_fixed' => 0,
        'hpp_overhead_percent' => 0,
        'stock' => 0,
        'unit' => 'pcs',
        'min_stock' => 0,
        'pricing_unit' => 'pcs',
        'min_quantity' => 0,
        'status' => 'active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'promo_price' => 'integer',
            'is_sellable' => 'boolean',
            'cost' => 'decimal:2',
            'hpp' => 'decimal:2',
            'hpp_overhead_fixed' => 'decimal:2',
            'hpp_overhead_percent' => 'decimal:2',
            'hpp_calculated_at' => 'datetime',
            'stock' => 'decimal:3',
            'min_stock' => 'decimal:3',
            'min_quantity' => 'decimal:3',
        ];
    }

    /**
     * The business that owns the product.
     *
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * The category that the product belongs to.
     *
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * The sale items referencing the product.
     *
     * @return HasMany<SaleItem, $this>
     */
    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /**
     * Every stock movement recorded for this product.
     *
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Recipe components required to produce this product.
     *
     * @return HasMany<ProductRecipeItem, $this>
     */
    public function recipeItems(): HasMany
    {
        return $this->hasMany(ProductRecipeItem::class, 'product_id');
    }

    /**
     * Products that use this item as a component.
     *
     * @return HasMany<ProductRecipeItem, $this>
     */
    public function usedInRecipes(): HasMany
    {
        return $this->hasMany(ProductRecipeItem::class, 'component_product_id');
    }

    /**
     * History of cost and HPP changes for this product.
     *
     * @return HasMany<ProductCostHistory, $this>
     */
    public function costHistories(): HasMany
    {
        return $this->hasMany(ProductCostHistory::class, 'product_id')->orderByDesc('id');
    }

    /**
     * Variant groups assigned to this product.
     *
     * @return BelongsToMany<VariantGroup, $this>
     */
    public function variantGroups(): BelongsToMany
    {
        return $this->belongsToMany(VariantGroup::class, 'product_variant_group')
            ->withPivot('sort_order')
            ->orderByPivot('sort_order')
            ->withTimestamps();
    }

    /**
     * MULTI-OUTLET — per-branch price / availability overrides.
     *
     * @return HasMany<OutletProduct, $this>
     */
    public function outletOverrides(): HasMany
    {
        return $this->hasMany(OutletProduct::class);
    }

    /**
     * Manual per-tier price overrides (e.g. GrabFood, GoFood).
     *
     * @return HasMany<ProductPriceTier, $this>
     */
    public function tierPrices(): HasMany
    {
        return $this->hasMany(ProductPriceTier::class);
    }
}
