<?php

namespace App\Services\Catalog;

use App\Models\Outlet;
use App\Models\OutletProduct;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\ProductPriceTier;
use App\Services\Sync\SyncSequence;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Resolves effective product pricing across Outlet (master) and business PriceTiers
 * (e.g. GrabFood, GoFood, ShopeeFood, Grosir).
 *
 * Rules:
 * 1. Outlet (priceTier === null) uses OutletPricing (including product promo_price).
 * 2. Non-outlet tiers ignore product promo_price (promos apply to Outlet only).
 * 3. Non-outlet tiers check manual override (`product_price_tiers.price`) first;
 *    otherwise compute from the outlet's regular base price + tier markup + rounding.
 */
final class TieredPricing
{
    public function __construct(
        private readonly OutletPricing $outletPricing = new OutletPricing,
    ) {}

    /**
     * Active, non-deleted price tiers for a business ordered for display.
     *
     * @return EloquentCollection<int, PriceTier>
     */
    public function activeTiersForBusiness(int $businessId): EloquentCollection
    {
        return PriceTier::query()
            ->where('business_id', $businessId)
            ->where('status', PriceTier::STATUS_ACTIVE)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Calculate automatic price for a given base price and tier formula.
     */
    public function calculateMarkupPrice(int $basePrice, PriceTier $tier): int
    {
        $raw = (float) $basePrice;
        $value = (float) $tier->markup_value;

        if ($tier->markup_type === PriceTier::MARKUP_PERCENT) {
            $raw = $basePrice * (1 + ($value / 100));
        } elseif ($tier->markup_type === PriceTier::MARKUP_FIXED) {
            $raw = $basePrice + $value;
        }

        $rounded = (int) round($raw);

        $roundingUnit = (int) $tier->rounding_unit;
        if ($roundingUnit > 0) {
            $rounded = (int) (round($rounded / $roundingUnit) * $roundingUnit);
        }

        return max(0, $rounded);
    }

    /**
     * Resolve effective price details for one product at one outlet and optional price tier.
     *
     * @return array{
     *     base_price: int,
     *     price: int,
     *     promo_price: int|null,
     *     effective_price: int,
     *     is_available: bool,
     *     is_override: bool,
     *     override_price: int|null
     * }
     */
    public function forProduct(
        Product $product,
        int|Outlet|null $outlet,
        ?PriceTier $tier = null,
        ?OutletProduct $preloadedOutletOverride = null,
        ?ProductPriceTier $preloadedTierOverride = null,
    ): array {
        $outletResolved = $this->outletPricing->forProduct($product, $outlet, $preloadedOutletOverride);
        $basePrice = (int) $outletResolved['price'];
        $outletPromo = $outletResolved['promo_price'];

        if ($tier === null) {
            $effectivePrice = ($outletPromo !== null && $outletPromo > 0 && $outletPromo < $basePrice)
                ? $outletPromo
                : $basePrice;

            return [
                'base_price' => $basePrice,
                'price' => $basePrice,
                'promo_price' => $outletPromo,
                'effective_price' => $effectivePrice,
                'is_available' => $outletResolved['is_available'],
                'is_override' => false,
                'override_price' => null,
            ];
        }

        $tierOverride = $preloadedTierOverride;

        if ($tierOverride === null) {
            if ($product->relationLoaded('tierPrices')) {
                /** @var ProductPriceTier|null $tierOverride */
                $tierOverride = $product->tierPrices->firstWhere('price_tier_id', $tier->id);
            } else {
                /** @var ProductPriceTier|null $tierOverride */
                $tierOverride = ProductPriceTier::query()
                    ->where('product_id', $product->id)
                    ->where('price_tier_id', $tier->id)
                    ->first();
            }
        }

        $overridePrice = $tierOverride !== null ? (int) $tierOverride->price : null;
        $resolvedPrice = $overridePrice ?? $this->calculateMarkupPrice($basePrice, $tier);

        // Product promo_price applies to Outlet only, never to non-outlet tiers.
        return [
            'base_price' => $basePrice,
            'price' => $resolvedPrice,
            'promo_price' => null,
            'effective_price' => $resolvedPrice,
            'is_available' => $outletResolved['is_available'],
            'is_override' => $overridePrice !== null,
            'override_price' => $overridePrice,
        ];
    }

    /**
     * Resolve effective prices for all supplied tiers for a single product.
     *
     * @param  EloquentCollection<int, PriceTier>|Collection<int, PriceTier>  $tiers
     * @return list<array{
     *     price_tier_id: int,
     *     price_tier_sync_id: string,
     *     price_tier_name: string,
     *     price: int,
     *     auto_price: int,
     *     override_price: int|null,
     *     is_override: bool
     * }>
     */
    public function allTiersForProduct(
        Product $product,
        int|Outlet|null $outlet,
        EloquentCollection|Collection $tiers,
        ?OutletProduct $preloadedOutletOverride = null,
    ): array {
        if ($tiers->isEmpty()) {
            return [];
        }

        $outletResolved = $this->outletPricing->forProduct($product, $outlet, $preloadedOutletOverride);
        $basePrice = (int) $outletResolved['price'];

        /** @var Collection<int, ProductPriceTier> $overridesByTier */
        $overridesByTier = $product->relationLoaded('tierPrices')
            ? $product->tierPrices->keyBy('price_tier_id')
            : ProductPriceTier::query()
                ->where('product_id', $product->id)
                ->whereIn('price_tier_id', $tiers->pluck('id')->all())
                ->get()
                ->keyBy('price_tier_id');

        $result = [];
        foreach ($tiers as $tier) {
            $autoPrice = $this->calculateMarkupPrice($basePrice, $tier);
            $override = $overridesByTier->get($tier->id);
            $overridePrice = $override !== null ? (int) $override->price : null;

            $result[] = [
                'price_tier_id' => (int) $tier->id,
                'price_tier_sync_id' => (string) $tier->sync_id,
                'price_tier_name' => (string) $tier->name,
                'price' => $overridePrice ?? $autoPrice,
                'auto_price' => $autoPrice,
                'override_price' => $overridePrice,
                'is_override' => $overridePrice !== null,
            ];
        }

        return $result;
    }

    /**
     * Save manual per-tier price overrides for a product and bump its sync metadata
     * when anything changes so connected mobile devices pull the updated prices.
     *
     * @param  array<int|string, int|string|null>  $byTierId  map of price_tier_id => price (null/empty removes override)
     */
    public function syncProductTierPrices(Product $product, array $byTierId): bool
    {
        if ($byTierId === []) {
            return false;
        }

        $validTierIds = PriceTier::query()
            ->where('business_id', $product->business_id)
            ->where('status', PriceTier::STATUS_ACTIVE)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $validLookup = array_flip($validTierIds);

        $changed = false;

        foreach ($byTierId as $rawTierId => $rawPrice) {
            $tierId = (int) $rawTierId;
            if (! isset($validLookup[$tierId])) {
                continue;
            }

            $price = ($rawPrice !== '' && $rawPrice !== null)
                ? max(0, (int) $rawPrice)
                : null;

            /** @var ProductPriceTier|null $existing */
            $existing = ProductPriceTier::query()
                ->where('product_id', $product->id)
                ->where('price_tier_id', $tierId)
                ->first();

            if ($price === null) {
                if ($existing !== null) {
                    $existing->delete();
                    $changed = true;
                }

                continue;
            }

            if ($existing === null) {
                ProductPriceTier::query()->create([
                    'business_id' => $product->business_id,
                    'product_id' => $product->id,
                    'price_tier_id' => $tierId,
                    'price' => $price,
                ]);
                $changed = true;
            } elseif ((int) $existing->price !== $price) {
                $existing->forceFill(['price' => $price])->save();
                $changed = true;
            }
        }

        if ($changed) {
            $product->forceFill([
                'sync_version' => ((int) $product->sync_version) + 1,
                'sync_sequence' => SyncSequence::next((int) $product->business_id),
            ])->saveQuietly();
        }

        return $changed;
    }
}
