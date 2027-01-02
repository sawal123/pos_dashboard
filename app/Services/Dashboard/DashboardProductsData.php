<?php

namespace App\Services\Dashboard;

use App\Models\Business;
use App\Models\Category;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\SaleItem;
use App\Models\Unit;
use App\Models\VariantGroup;
use App\Models\VariantOption;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class DashboardProductsData
{
    private const PER_PAGE = 25;

    /**
     * Determine stock status consistently across products and stock modules.
     */
    public static function determineStockStatus(float|int|string $stock, float|int|string $minStock): string
    {
        $s = (float) $stock;
        $ms = (float) $minStock;

        if ($s < 0) {
            return 'negative';
        }
        if ($s == 0) {
            return 'empty';
        }
        if ($s <= $ms) {
            return 'low';
        }

        return 'safe';
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function get(?Business $business, array $filters): array
    {
        if ($business === null) {
            return $this->emptyResult($filters);
        }

        $activeTab = isset($filters['tab']) && in_array($filters['tab'], ['products', 'supplies', 'services', 'categories', 'variants'], true)
            ? (string) $filters['tab']
            : 'products';

        // Summary metrics from current full non-deleted catalog of current business
        $sellableProducts = Product::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', 'deleted')
            ->where('kind', 'product')
            ->where('is_sellable', true)
            ->count();

        $supplyProducts = Product::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', 'deleted')
            ->where(function ($q) {
                $q->where('kind', 'raw_material')
                    ->orWhere(function ($sub) {
                        $sub->where('kind', 'product')->where('is_sellable', false);
                    });
            })
            ->count();

        $totalProducts = $sellableProducts + $supplyProducts;

        $totalServices = Product::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', 'deleted')
            ->where('kind', 'service')
            ->count();

        $activeCategories = Category::query()
            ->where('business_id', $business->id)
            ->where('status', 'active')
            ->count();

        $activeItems = Product::query()
            ->where('business_id', $business->id)
            ->where('status', 'active')
            ->whereIn('kind', ['product', 'service'])
            ->count();

        $totalCategories = Category::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', 'deleted')
            ->count();

        $totalVariantGroups = VariantGroup::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', 'deleted')
            ->count();

        $summary = [
            'total_products' => $totalProducts,
            'total_services' => $totalServices,
            'active_categories' => $activeCategories,
            'active_items' => $activeItems,
        ];

        $tabCounts = [
            'products' => $sellableProducts,
            'supplies' => $supplyProducts,
            'services' => $totalServices,
            'categories' => $totalCategories,
            'variants' => $totalVariantGroups,
        ];

        // Process active tab dataset
        if ($activeTab === 'services') {
            $data = $this->getServicesData($business, $filters);
        } elseif ($activeTab === 'categories') {
            $data = $this->getCategoriesData($business, $filters);
        } elseif ($activeTab === 'supplies') {
            $data = $this->getSuppliesData($business, $filters);
        } elseif ($activeTab === 'variants') {
            $data = $this->getVariantsData($business, $filters);
        } else {
            $data = $this->getProductsData($business, $filters);
        }

        $filterOptions = $this->buildFilterOptions($business, $activeTab);

        $rawMaterialOptions = Product::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', 'deleted')
            ->where(function ($q) {
                $q->where('kind', 'raw_material')
                    ->orWhere(function ($sub) {
                        $sub->where('kind', 'product')->where('is_sellable', false);
                    });
            })
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'cost', 'unit', 'is_sellable', 'image_path'])
            ->map(fn ($p) => [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
                'sku' => (string) $p->sku,
                'cost' => (float) $p->cost,
                'unit' => (string) ($p->unit ?? 'pcs'),
                'is_sellable' => (bool) $p->is_sellable,
                'image_url' => $p->image_url,
            ])
            ->values()
            ->all();

        $variantGroupOptions = VariantGroup::query()
            ->where('business_id', $business->id)
            ->where('status', 'active')
            ->with(['options' => fn ($q) => $q->where('status', 'active')->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (VariantGroup $g) => [
                'id' => (int) $g->id,
                'name' => (string) $g->name,
                'selection_type' => (string) $g->selection_type,
                'is_required' => (bool) $g->is_required,
                'options_count' => $g->options->count(),
                'options_summary' => $g->options->pluck('name')->join(', '),
            ])
            ->values()
            ->all();

        $unitOptions = Unit::forBusiness($business)->pluck('name')->values()->all();

        $outlets = $business->outlets()
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'is_primary', 'status'])
            ->map(fn ($o) => [
                'id' => (int) $o->id,
                'name' => (string) $o->name,
                'code' => (string) $o->code,
                'is_primary' => (bool) $o->is_primary,
                'status' => (string) $o->status,
            ])
            ->values()
            ->all();

        $priceTiers = PriceTier::query()
            ->where('business_id', $business->id)
            ->where('status', PriceTier::STATUS_ACTIVE)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (PriceTier $t) => [
                'id' => (int) $t->id,
                'name' => (string) $t->name,
                'code' => $t->code,
                'markup_type' => (string) $t->markup_type,
                'markup_value' => (float) $t->markup_value,
                'rounding_unit' => (int) $t->rounding_unit,
                'markup_label' => $t->markupLabel(),
                'is_active' => (bool) $t->is_active,
            ])
            ->values()
            ->all();

        return [
            'summary' => $summary,
            'tabCounts' => $tabCounts,
            'activeTab' => $activeTab,
            'items' => $data['items'],
            'hasAnyData' => $data['hasAnyData'],
            'categories' => $filterOptions['categories'],
            'statuses' => $filterOptions['statuses'],
            'rawMaterialOptions' => $rawMaterialOptions,
            'variantGroupOptions' => $variantGroupOptions,
            'unitOptions' => $unitOptions,
            'outlets' => $outlets,
            'priceTiers' => $priceTiers,
            'hasCloudAccess' => $business->hasCloudAccess(),
            'isGrosir' => $business->normalizedBusinessType() === 'grosir',
            'is_grosir' => $business->normalizedBusinessType() === 'grosir',
            'filters' => $this->sanitizeFilters($filters, $activeTab),
            'filterOptions' => $filterOptions,
            'currentFilters' => $this->sanitizeFilters($filters, $activeTab),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{items: LengthAwarePaginator<int, array<string, mixed>>, hasAnyData: bool}
     */
    private function getProductsData(Business $business, array $filters): array
    {
        $baseQuery = Product::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', 'deleted')
            ->where('kind', 'product')
            ->where('is_sellable', true)
            ->with(['category', 'recipeItems.componentProduct', 'variantGroups', 'outletOverrides', 'tierPrices']);

        $hasAnyData = (clone $baseQuery)->exists();

        $query = clone $baseQuery;

        // Search: name, sku, barcode
        $q = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($q !== '') {
            $query->where(function (Builder $sub) use ($q): void {
                $sub->where('name', 'like', '%'.$q.'%')
                    ->orWhere('sku', 'like', '%'.$q.'%')
                    ->orWhere('barcode', 'like', '%'.$q.'%');
            });
        }

        // Category filter
        $categoryId = isset($filters['category_id']) && $filters['category_id'] !== '' && $filters['category_id'] !== 'all'
            ? (int) $filters['category_id']
            : null;
        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }

        // Status filter
        $status = isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== 'all'
            ? (string) $filters['status']
            : null;
        if ($status !== null) {
            $query->where('status', $status);
        }

        // Stock status filter
        $stockStatus = isset($filters['stock_status']) && in_array($filters['stock_status'], ['safe', 'low', 'empty', 'negative'], true)
            ? (string) $filters['stock_status']
            : null;
        if ($stockStatus !== null) {
            match ($stockStatus) {
                'negative' => $query->where('stock', '<', 0),
                'empty' => $query->where('stock', '=', 0),
                'low' => $query->where('stock', '>', 0)->where('stock', '<=', DB::raw('min_stock')),
                'safe' => $query->where('stock', '>', DB::raw('min_stock')),
            };
        }

        /** @var LengthAwarePaginator<int, Product> $paginator */
        $paginator = $query->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();

        $productIds = $paginator->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $soldQuantities = $this->soldQuantitiesByProduct($business, $productIds);

        $mapped = $paginator->through(fn (Product $p) => $this->presentProduct($p, (float) ($soldQuantities[$p->id] ?? 0)));

        return [
            'items' => $mapped,
            'hasAnyData' => $hasAnyData,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{items: LengthAwarePaginator<int, array<string, mixed>>, hasAnyData: bool}
     */
    private function getSuppliesData(Business $business, array $filters): array
    {
        $baseQuery = Product::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', 'deleted')
            ->where(function ($q) {
                $q->where('kind', 'raw_material')
                    ->orWhere(function ($sub) {
                        $sub->where('kind', 'product')->where('is_sellable', false);
                    });
            })
            ->with(['category', 'recipeItems.componentProduct']);

        $hasAnyData = (clone $baseQuery)->exists();

        $query = clone $baseQuery;

        $q = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($q !== '') {
            $query->where(function (Builder $sub) use ($q): void {
                $sub->where('name', 'like', '%'.$q.'%')
                    ->orWhere('sku', 'like', '%'.$q.'%')
                    ->orWhere('barcode', 'like', '%'.$q.'%');
            });
        }

        $categoryId = isset($filters['category_id']) && $filters['category_id'] !== '' && $filters['category_id'] !== 'all'
            ? (int) $filters['category_id']
            : null;
        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }

        $status = isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== 'all'
            ? (string) $filters['status']
            : null;
        if ($status !== null) {
            $query->where('status', $status);
        }

        // Stock status filter
        $stockStatus = isset($filters['stock_status']) && in_array($filters['stock_status'], ['safe', 'low', 'empty', 'negative'], true)
            ? (string) $filters['stock_status']
            : null;
        if ($stockStatus !== null) {
            match ($stockStatus) {
                'negative' => $query->where('stock', '<', 0),
                'empty' => $query->where('stock', '=', 0),
                'low' => $query->where('stock', '>', 0)->where('stock', '<=', DB::raw('min_stock')),
                'safe' => $query->where('stock', '>', DB::raw('min_stock')),
            };
        }

        /** @var LengthAwarePaginator<int, Product> $paginator */
        $paginator = $query->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();

        return [
            'items' => $paginator->through(fn (Product $p) => $this->presentProduct($p)),
            'hasAnyData' => $hasAnyData,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{items: LengthAwarePaginator<int, array<string, mixed>>, hasAnyData: bool}
     */
    private function getServicesData(Business $business, array $filters): array
    {
        $baseQuery = Product::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', 'deleted')
            ->where('kind', 'service')
            ->with(['category', 'outletOverrides', 'tierPrices']);

        $hasAnyData = (clone $baseQuery)->exists();

        $query = clone $baseQuery;

        // Search: name, sku
        $q = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($q !== '') {
            $query->where(function (Builder $sub) use ($q): void {
                $sub->where('name', 'like', '%'.$q.'%')
                    ->orWhere('sku', 'like', '%'.$q.'%');
            });
        }

        // Category filter
        $categoryId = isset($filters['category_id']) && $filters['category_id'] !== '' && $filters['category_id'] !== 'all'
            ? (int) $filters['category_id']
            : null;
        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }

        // Status filter
        $status = isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== 'all'
            ? (string) $filters['status']
            : null;
        if ($status !== null) {
            $query->where('status', $status);
        }

        /** @var LengthAwarePaginator<int, Product> $paginator */
        $paginator = $query->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();

        $mapped = $paginator->through(fn (Product $p) => $this->presentService($p));

        return [
            'items' => $mapped,
            'hasAnyData' => $hasAnyData,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{items: LengthAwarePaginator<int, array<string, mixed>>, hasAnyData: bool}
     */
    private function getCategoriesData(Business $business, array $filters): array
    {
        $baseQuery = Category::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', 'deleted')
            ->withCount(['products' => function (Builder $q): void {
                $q->where('status', '!=', 'deleted');
            }]);

        $hasAnyData = (clone $baseQuery)->exists();

        $query = clone $baseQuery;

        // Search: name
        $q = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($q !== '') {
            $query->where('name', 'like', '%'.$q.'%');
        }

        // Status filter
        $status = isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== 'all'
            ? (string) $filters['status']
            : null;
        if ($status !== null) {
            $query->where('status', $status);
        }

        /** @var LengthAwarePaginator<int, Category> $paginator */
        $paginator = $query->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();

        $mapped = $paginator->through(fn (Category $c) => $this->presentCategory($c));

        return [
            'items' => $mapped,
            'hasAnyData' => $hasAnyData,
        ];
    }

    /**
     * @param  array<int, int>  $productIds
     * @return array<int, float>
     */
    private function soldQuantitiesByProduct(Business $business, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return SaleItem::query()
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sale_items.business_id', $business->id)
            ->where('sales.business_id', $business->id)
            ->whereIn('sale_items.product_id', $productIds)
            ->whereIn(DB::raw('LOWER(sales.status)'), ['completed', 'paid', 'siap'])
            ->where(function ($q): void {
                $q->whereNull('sales.order_status')
                    ->orWhereNotIn(DB::raw('LOWER(sales.order_status)'), ['batal', 'cancelled', 'canceled', 'dibatalkan']);
            })
            ->whereIn(DB::raw('LOWER(sales.payment_status)'), ['paid', 'lunas'])
            ->groupBy('sale_items.product_id')
            ->selectRaw('sale_items.product_id, COALESCE(SUM(sale_items.quantity), 0) as total_sold')
            ->pluck('total_sold', 'sale_items.product_id')
            ->map(fn ($qty) => (float) $qty)
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentProduct(Product $product, float $soldQuantity = 0.0): array
    {
        $categoryName = ($product->category && $product->category->status !== 'deleted')
            ? $product->category->name
            : 'Tanpa Kategori';

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'image_path' => $product->image_path,
            'image_url' => $product->image_url,

            'category_id' => $product->category_id,
            'category_name' => $categoryName,

            'price' => (int) $product->price,
            'promo_price' => $product->promo_price !== null ? (int) $product->promo_price : null,
            'discount_percent' => $product->discount_percent,
            'effective_price' => $product->effective_price,
            'cost' => (string) $product->cost,
            'hpp' => $product->hpp !== null ? (string) $product->hpp : (string) $product->cost,
            'hpp_method' => (string) ($product->hpp_method ?? 'average'),
            'cost_source' => (string) ($product->cost_source ?? 'manual'),
            'hpp_overhead_fixed' => (string) ($product->hpp_overhead_fixed ?? '0.00'),
            'hpp_overhead_percent' => (string) ($product->hpp_overhead_percent ?? '0.00'),
            'margin_amount' => (int) ($product->price - (float) $product->cost),
            'margin_percent' => $product->price > 0 ? round((($product->price - (float) $product->cost) / $product->price) * 100, 1) : 0,
            'recipe_items' => $product->relationLoaded('recipeItems') ? $product->recipeItems->map(function ($r) {
                $component = $r->componentProduct;
                $cost = $component instanceof Product ? (float) $component->cost : 0.0;
                $unit = $component instanceof Product ? (string) $component->unit : 'pcs';
                $name = $component instanceof Product ? (string) $component->name : ('Item #'.$r->component_product_id);

                return [
                    'id' => (int) $r->id,
                    'component_product_id' => (int) $r->component_product_id,
                    'component_name' => $name,
                    'component_cost' => $cost,
                    'component_unit' => $unit,
                    'quantity' => (float) $r->quantity,
                    'subtotal' => (float) $r->quantity * $cost,
                    'note' => $r->note,
                ];
            })->values()->all() : [],
            'variant_group_ids' => $product->relationLoaded('variantGroups')
                ? $product->variantGroups->pluck('id')->all()
                : [],
            'variant_groups_count' => $product->relationLoaded('variantGroups')
                ? $product->variantGroups->count()
                : 0,
            'variant_groups_summary' => $product->relationLoaded('variantGroups')
                ? $product->variantGroups->pluck('name')->join(', ')
                : '',
            'is_sellable' => (bool) $product->is_sellable,
            'outlet_prices' => $product->relationLoaded('outletOverrides')
                ? $product->outletOverrides->mapWithKeys(fn ($o) => [
                    $o->outlet_id => [
                        'price' => $o->price !== null ? (int) $o->price : null,
                        'promo_price' => $o->promo_price !== null ? (int) $o->promo_price : null,
                        'is_available' => (bool) $o->is_available,
                    ],
                ])->all()
                : [],
            'tier_prices' => $product->relationLoaded('tierPrices')
                ? $product->tierPrices->mapWithKeys(fn ($tp) => [
                    $tp->price_tier_id => (int) $tp->price,
                ])->all()
                : [],

            'stock' => (string) $product->stock,
            'sold_quantity' => $soldQuantity,
            'unit' => $product->unit ?? 'pcs',
            'min_stock' => (string) $product->min_stock,
            'stock_status' => self::determineStockStatus($product->stock, $product->min_stock),

            'status_raw' => $product->status,
            'status' => $this->presentStatus($product->status),

            'kind' => 'product',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentService(Product $service): array
    {
        $categoryName = ($service->category && $service->category->status !== 'deleted')
            ? $service->category->name
            : 'Tanpa Kategori';

        return [
            'id' => $service->id,
            'name' => $service->name,
            'sku' => $service->sku,
            'image_path' => $service->image_path,
            'image_url' => $service->image_url,

            'category_id' => $service->category_id,
            'category_name' => $categoryName,

            'price' => (int) $service->price,
            'promo_price' => $service->promo_price !== null ? (int) $service->promo_price : null,
            'discount_percent' => $service->discount_percent,
            'effective_price' => $service->effective_price,

            'pricing_unit' => $service->pricing_unit,
            'min_quantity' => (string) $service->min_quantity,
            'unit' => $service->unit,
            'estimated_duration' => $service->estimated_duration,
            'outlet_prices' => $service->relationLoaded('outletOverrides')
                ? $service->outletOverrides->mapWithKeys(fn ($o) => [
                    $o->outlet_id => [
                        'price' => $o->price !== null ? (int) $o->price : null,
                        'promo_price' => $o->promo_price !== null ? (int) $o->promo_price : null,
                        'is_available' => (bool) $o->is_available,
                    ],
                ])->all()
                : [],
            'tier_prices' => $service->relationLoaded('tierPrices')
                ? $service->tierPrices->mapWithKeys(fn ($tp) => [
                    $tp->price_tier_id => (int) $tp->price,
                ])->all()
                : [],

            'status_raw' => $service->status,
            'status' => $this->presentStatus($service->status),

            'kind' => 'service',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentCategory(Category $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'status_raw' => $category->status,
            'status' => $this->presentStatus($category->status),
            'items_count' => (int) ($category->products_count ?? 0),
        ];
    }

    /**
     * Present raw DB status to human-readable label.
     */
    public function presentStatus(string $raw): string
    {
        return match (strtolower($raw)) {
            'active' => 'Aktif',
            'inactive' => 'Nonaktif',
            default => ucwords(str_replace('_', ' ', $raw)),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFilterOptions(Business $business, string $activeTab): array
    {
        // Category options: current business non-deleted categories only
        $categories = Category::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', 'deleted')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name])
            ->values()
            ->toArray();

        // Status options: distinct from current business non-deleted records of active tab
        if ($activeTab === 'categories') {
            $rawStatuses = Category::query()
                ->where('business_id', $business->id)
                ->where('status', '!=', 'deleted')
                ->distinct()
                ->orderBy('status')
                ->pluck('status');
        } else {
            $kind = $activeTab === 'services' ? 'service' : 'product';
            $rawStatuses = Product::query()
                ->where('business_id', $business->id)
                ->where('status', '!=', 'deleted')
                ->where('kind', $kind)
                ->distinct()
                ->orderBy('status')
                ->pluck('status');
        }

        $statuses = $rawStatuses->map(fn (string $s) => [
            'value' => $s,
            'label' => $this->presentStatus($s),
        ])->values()->toArray();

        return [
            'categories' => $categories,
            'statuses' => $statuses,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function sanitizeFilters(array $filters, string $activeTab): array
    {
        return [
            'tab' => $activeTab,
            'q' => isset($filters['q']) ? (string) $filters['q'] : '',
            'category_id' => isset($filters['category_id']) ? (string) $filters['category_id'] : '',
            'status' => isset($filters['status']) ? (string) $filters['status'] : '',
            'stock_status' => isset($filters['stock_status']) ? (string) $filters['stock_status'] : '',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{items: LengthAwarePaginator<int, array<string, mixed>>, hasAnyData: bool}
     */
    private function getVariantsData(Business $business, array $filters): array
    {
        $baseQuery = VariantGroup::query()
            ->where('business_id', $business->id)
            ->where('status', '!=', 'deleted')
            ->with([
                'options' => fn ($q) => $q->where('status', '!=', 'deleted')->with('ingredientProduct')->orderBy('sort_order'),
                'products',
            ])
            ->withCount('products');

        $hasAnyData = (clone $baseQuery)->exists();
        $query = clone $baseQuery;

        $q = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($q !== '') {
            $query->where('name', 'like', '%'.$q.'%');
        }

        $status = isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== 'all'
            ? (string) $filters['status']
            : null;
        if ($status !== null) {
            $query->where('status', $status);
        }

        /** @var LengthAwarePaginator<int, VariantGroup> $paginator */
        $paginator = $query->orderBy('sort_order')->orderBy('name')->paginate(self::PER_PAGE)->withQueryString();

        $mapped = $paginator->through(fn (VariantGroup $g) => $this->presentVariantGroup($g));

        return [
            'items' => $mapped,
            'hasAnyData' => $hasAnyData,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentVariantGroup(VariantGroup $group): array
    {
        $productNames = $group->products->pluck('name')->slice(0, 3)->all();
        $productsSummary = implode(', ', $productNames);
        if ($group->products_count > 3) {
            $productsSummary .= ' +'.($group->products_count - 3).' lainnya';
        }

        return [
            'id' => $group->id,
            'name' => $group->name,
            'selection_type' => $group->selection_type,
            'selection_type_label' => $group->selection_type === 'multiple' ? 'Pilihan Ganda (Checkbox)' : 'Pilihan Tunggal (Radio)',
            'is_required' => (bool) $group->is_required,
            'min_selection' => (int) $group->min_selection,
            'max_selection' => $group->max_selection,
            'sort_order' => (int) $group->sort_order,
            'status' => $this->presentStatus($group->status),
            'status_raw' => $group->status,
            'products_count' => (int) $group->products_count,
            'products_summary' => $productsSummary ?: 'Belum ada produk',
            'options_count' => $group->options->count(),
            'options' => $group->options->map(function (VariantOption $opt) {
                $ingredient = $opt->ingredientProduct;

                return [
                    'id' => $opt->id,
                    'name' => $opt->name,
                    'price_adjustment' => (int) $opt->price_adjustment,
                    'cost_adjustment' => (int) $opt->cost_adjustment,
                    'ingredient_product_id' => $opt->ingredient_product_id,
                    'ingredient_name' => $ingredient instanceof Product ? (string) $ingredient->name : null,
                    'ingredient_unit' => $ingredient instanceof Product ? (string) $ingredient->unit : 'gr',
                    'ingredient_quantity' => (float) $opt->ingredient_quantity,
                    'is_default' => (bool) $opt->is_default,
                    'sort_order' => (int) $opt->sort_order,
                    'status' => $opt->status,
                ];
            })->values()->all(),
            'options_summary' => $group->options->map(fn ($o) => $o->name.($o->price_adjustment > 0 ? ' (+Rp '.number_format($o->price_adjustment, 0, ',', '.').')' : ''))->join(', '),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function emptyResult(array $filters): array
    {
        $activeTab = isset($filters['tab']) && in_array($filters['tab'], ['products', 'supplies', 'services', 'categories', 'variants'], true)
            ? (string) $filters['tab']
            : 'products';

        $page = LengthAwarePaginator::resolveCurrentPage();
        /** @var LengthAwarePaginator<int, array<string, mixed>> $empty */
        $empty = new LengthAwarePaginator(
            items: [],
            total: 0,
            perPage: self::PER_PAGE,
            currentPage: $page,
            options: [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => request()->query(),
            ]
        );

        return [
            'summary' => [
                'total_products' => 0,
                'total_services' => 0,
                'active_categories' => 0,
                'active_items' => 0,
            ],
            'tabCounts' => [
                'products' => 0,
                'supplies' => 0,
                'services' => 0,
                'categories' => 0,
            ],
            'activeTab' => $activeTab,
            'items' => $empty,
            'hasAnyData' => false,
            'categories' => [],
            'statuses' => [],
            'variantGroupOptions' => [],
            'unitOptions' => Unit::DEFAULT_UNITS,
            'outlets' => [],
            'hasCloudAccess' => false,
            'isGrosir' => false,
            'is_grosir' => false,
            'filters' => $this->sanitizeFilters($filters, $activeTab),
            'filterOptions' => [
                'categories' => [],
                'statuses' => [],
            ],
            'currentFilters' => $this->sanitizeFilters($filters, $activeTab),
        ];
    }
}
