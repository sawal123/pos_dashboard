<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\ProductPriceTier;
use App\Models\User;
use App\Services\Authorization\BusinessAuthorizer;
use App\Services\Authorization\BusinessPermission;
use App\Services\Catalog\TieredPricing;
use App\Services\Sync\SyncSequence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MobilePriceTiersController extends Controller
{
    public function __construct(
        private readonly BusinessAuthorizer $authorizer,
        private readonly TieredPricing $tieredPricing,
    ) {}

    /**
     * GET /api/mobile/businesses/{business}/price-tiers
     * List all non-deleted price tiers for the business.
     */
    public function index(Request $request, Business $business): JsonResponse
    {
        if ($denied = $this->authorizeAccess($request, $business, requireManage: false)) {
            return $denied;
        }

        $tiers = PriceTier::query()
            ->where('business_id', $business->id)
            ->where('status', PriceTier::STATUS_ACTIVE)
            ->withCount(['productPrices', 'sales'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (PriceTier $tier): array => $this->presentTier($tier))
            ->values()
            ->all();

        return response()->json([
            'data' => $tiers,
            'presets' => [
                ['name' => 'GrabFood', 'code' => 'grabfood', 'markup_type' => 'percent', 'markup_value' => 20, 'rounding_unit' => 500],
                ['name' => 'GoFood', 'code' => 'gofood', 'markup_type' => 'percent', 'markup_value' => 20, 'rounding_unit' => 500],
                ['name' => 'ShopeeFood', 'code' => 'shopeefood', 'markup_type' => 'percent', 'markup_value' => 20, 'rounding_unit' => 500],
                ['name' => 'Grosir', 'code' => 'grosir', 'markup_type' => 'percent', 'markup_value' => -10, 'rounding_unit' => 100],
            ],
        ]);
    }

    /**
     * POST /api/mobile/businesses/{business}/price-tiers
     * Create a new business-level price tier (Owner / PRODUCTS_MANAGE).
     */
    public function store(Request $request, Business $business): JsonResponse
    {
        if ($denied = $this->authorizeAccess($request, $business, requireManage: true)) {
            return $denied;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:50'],
            'markup_type' => ['required', 'string', Rule::in([PriceTier::MARKUP_NONE, PriceTier::MARKUP_PERCENT, PriceTier::MARKUP_FIXED])],
            'markup_value' => ['nullable', 'numeric', 'min:-100000000', 'max:100000000'],
            'rounding_unit' => ['nullable', 'integer', Rule::in(PriceTier::ALLOWED_ROUNDING_UNITS)],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $markupType = (string) $validated['markup_type'];
        $markupValue = $markupType === PriceTier::MARKUP_NONE
            ? 0.0
            : (float) ($validated['markup_value'] ?? 0);

        $maxOrder = (int) PriceTier::query()
            ->where('business_id', $business->id)
            ->where('status', PriceTier::STATUS_ACTIVE)
            ->max('sort_order');

        $code = ! empty($validated['code'])
            ? Str::slug((string) $validated['code'], '_')
            : Str::slug((string) $validated['name'], '_');

        $tier = PriceTier::create([
            'business_id' => $business->id,
            'name' => trim((string) $validated['name']),
            'code' => $code !== '' ? Str::limit($code, 50, '') : null,
            'markup_type' => $markupType,
            'markup_value' => number_format($markupValue, 2, '.', ''),
            'rounding_unit' => (int) ($validated['rounding_unit'] ?? 0),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : ($maxOrder + 1),
            'status' => PriceTier::STATUS_ACTIVE,
        ]);

        $tier->loadCount('productPrices');

        return response()->json([
            'success' => true,
            'message' => "Tingkatan harga \"{$tier->name}\" berhasil ditambahkan.",
            'data' => $this->presentTier($tier),
        ], 201);
    }

    /**
     * PATCH /api/mobile/businesses/{business}/price-tiers/{priceTier}
     * Update an existing price tier (Owner / PRODUCTS_MANAGE).
     */
    public function update(Request $request, Business $business, PriceTier $priceTier): JsonResponse
    {
        if ($denied = $this->authorizeAccess($request, $business, requireManage: true)) {
            return $denied;
        }

        if ((int) $priceTier->business_id !== (int) $business->id || $priceTier->status !== PriceTier::STATUS_ACTIVE) {
            return response()->json(['message' => 'Tingkatan harga tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:50'],
            'markup_type' => ['required', 'string', Rule::in([PriceTier::MARKUP_NONE, PriceTier::MARKUP_PERCENT, PriceTier::MARKUP_FIXED])],
            'markup_value' => ['nullable', 'numeric', 'min:-100000000', 'max:100000000'],
            'rounding_unit' => ['nullable', 'integer', Rule::in(PriceTier::ALLOWED_ROUNDING_UNITS)],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $markupType = (string) $validated['markup_type'];
        $markupValue = $markupType === PriceTier::MARKUP_NONE
            ? 0.0
            : (float) ($validated['markup_value'] ?? 0);

        $code = ! empty($validated['code'])
            ? Str::slug((string) $validated['code'], '_')
            : Str::slug((string) $validated['name'], '_');

        $priceTier->update([
            'name' => trim((string) $validated['name']),
            'code' => $code !== '' ? Str::limit($code, 50, '') : null,
            'markup_type' => $markupType,
            'markup_value' => number_format($markupValue, 2, '.', ''),
            'rounding_unit' => (int) ($validated['rounding_unit'] ?? 0),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $priceTier->is_active,
            'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : $priceTier->sort_order,
        ]);

        $priceTier->loadCount('productPrices');

        return response()->json([
            'success' => true,
            'message' => "Tingkatan harga \"{$priceTier->name}\" berhasil diperbarui.",
            'data' => $this->presentTier($priceTier),
        ]);
    }

    /**
     * PATCH /api/mobile/businesses/{business}/price-tiers/{priceTier}/toggle
     * Toggle active status of a price tier (Owner / PRODUCTS_MANAGE).
     */
    public function toggle(Request $request, Business $business, PriceTier $priceTier): JsonResponse
    {
        if ($denied = $this->authorizeAccess($request, $business, requireManage: true)) {
            return $denied;
        }

        if ((int) $priceTier->business_id !== (int) $business->id || $priceTier->status !== PriceTier::STATUS_ACTIVE) {
            return response()->json(['message' => 'Tingkatan harga tidak ditemukan.'], 404);
        }

        $priceTier->update([
            'is_active' => ! $priceTier->is_active,
        ]);

        $priceTier->loadCount('productPrices');
        $label = $priceTier->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return response()->json([
            'success' => true,
            'message' => "Tingkatan harga \"{$priceTier->name}\" berhasil {$label}.",
            'data' => $this->presentTier($priceTier),
        ]);
    }

    /**
     * DELETE /api/mobile/businesses/{business}/price-tiers/{priceTier}
     * Soft-delete a price tier and clean up its product overrides (Owner / PRODUCTS_MANAGE).
     */
    public function destroy(Request $request, Business $business, PriceTier $priceTier): JsonResponse
    {
        if ($denied = $this->authorizeAccess($request, $business, requireManage: true)) {
            return $denied;
        }

        if ((int) $priceTier->business_id !== (int) $business->id || $priceTier->status !== PriceTier::STATUS_ACTIVE) {
            return response()->json(['message' => 'Tingkatan harga tidak ditemukan.'], 404);
        }

        if ($blockReason = $priceTier->deletionBlockReason()) {
            return response()->json([
                'message' => $blockReason,
                'code' => 'PRICE_TIER_IN_USE',
            ], 422);
        }

        $name = $priceTier->name;

        $affectedProductIds = ProductPriceTier::query()
            ->where('price_tier_id', $priceTier->id)
            ->pluck('product_id')
            ->all();

        ProductPriceTier::query()
            ->where('price_tier_id', $priceTier->id)
            ->delete();

        $priceTier->update([
            'status' => PriceTier::STATUS_DELETED,
            'is_active' => false,
        ]);

        if ($affectedProductIds !== []) {
            $products = Product::query()
                ->where('business_id', $business->id)
                ->whereIn('id', $affectedProductIds)
                ->get();

            foreach ($products as $product) {
                $product->forceFill([
                    'sync_version' => ((int) $product->sync_version) + 1,
                    'sync_sequence' => SyncSequence::next((int) $business->id),
                ])->saveQuietly();
            }
        }

        return response()->json([
            'success' => true,
            'message' => "Tingkatan harga \"{$name}\" berhasil dihapus.",
        ]);
    }

    /**
     * PUT /api/mobile/businesses/{business}/products/{product}/tier-prices
     * Save manual per-tier price overrides for a product (Owner / PRODUCTS_MANAGE).
     *
     * Accepts either:
     * - `{ "tier_prices": { "1": 26000, "2": null } }`
     * - `{ "tier_prices": [{ "price_tier_id": 1, "price": 26000 }] }`
     */
    public function syncProductTierPrices(Request $request, Business $business, Product $product): JsonResponse
    {
        if ($denied = $this->authorizeAccess($request, $business, requireManage: true)) {
            return $denied;
        }

        if ((int) $product->business_id !== (int) $business->id) {
            return response()->json(['message' => 'Produk tidak ditemukan pada bisnis ini.'], 404);
        }

        $validated = $request->validate([
            'tier_prices' => ['required', 'array'],
            'outlet_id' => [
                'nullable',
                'integer',
                Rule::exists('outlets', 'id')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
        ]);

        $byTierId = [];
        foreach ($validated['tier_prices'] as $key => $val) {
            if (is_array($val) && array_key_exists('price_tier_id', $val)) {
                $tierId = (int) $val['price_tier_id'];
                $rawPrice = $val['price'] ?? null;
                $byTierId[$tierId] = ($rawPrice !== null && $rawPrice !== '') ? max(0, (int) $rawPrice) : null;
            } elseif (is_numeric($key)) {
                $byTierId[(int) $key] = ($val !== null && $val !== '') ? max(0, (int) $val) : null;
            }
        }

        $this->tieredPricing->syncProductTierPrices($product, $byTierId);
        $product->refresh();
        $product->load('tierPrices');

        $outletId = isset($validated['outlet_id']) ? (int) $validated['outlet_id'] : null;
        $activeTiers = $this->tieredPricing->activeTiersForBusiness($business->id);

        return response()->json([
            'success' => true,
            'message' => 'Override harga tingkatan produk berhasil disimpan.',
            'data' => [
                'product_id' => (int) $product->id,
                'product_sync_id' => (string) $product->sync_id,
                'sync_version' => (int) $product->sync_version,
                'tier_prices' => $this->tieredPricing->allTiersForProduct($product, $outletId, $activeTiers),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentTier(PriceTier $tier): array
    {
        return [
            'id' => (int) $tier->id,
            'sync_id' => (string) $tier->sync_id,
            'sync_version' => (int) $tier->sync_version,
            'name' => (string) $tier->name,
            'code' => $tier->code,
            'markup_type' => (string) $tier->markup_type,
            'markup_value' => (float) $tier->markup_value,
            'rounding_unit' => (int) $tier->rounding_unit,
            'markup_label' => $tier->markupLabel(),
            'is_active' => (bool) $tier->is_active,
            'sort_order' => (int) $tier->sort_order,
            'status' => (string) $tier->status,
            'overrides_count' => (int) ($tier->product_prices_count ?? 0),
            'sales_count' => (int) ($tier->sales_count ?? 0),
            'can_delete' => ((int) ($tier->product_prices_count ?? 0)) === 0 && ((int) ($tier->sales_count ?? 0)) === 0,
        ];
    }

    private function authorizeAccess(Request $request, Business $business, bool $requireManage): ?JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->tokenCan('mobile')) {
            return response()->json([
                'message' => 'Mobile API token is required.',
                'code' => 'MOBILE_TOKEN_REQUIRED',
            ], 403);
        }

        $role = $this->authorizer->roleIn($user, $business);
        if ($role === null) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses ke bisnis ini.',
                'code' => 'FORBIDDEN',
            ], 403);
        }

        if ($requireManage && ! $this->authorizer->allows($user, $business, BusinessPermission::PRODUCTS_MANAGE)) {
            return response()->json([
                'message' => 'Hanya Pemilik (Owner) yang dapat mengelola tingkatan harga.',
                'code' => $role === Business::ROLE_CASHIER ? 'FORBIDDEN_CASHIER' : 'FORBIDDEN',
            ], 403);
        }

        return null;
    }
}
