<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\ResolvesActiveBusiness;
use App\Http\Controllers\Controller;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\ProductPriceTier;
use App\Services\Sync\SyncSequence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PriceTiersController extends Controller
{
    use ResolvesActiveBusiness;

    public function index(Request $request): View
    {
        $business = $this->activeBusiness($request);

        $tiers = PriceTier::query()
            ->where('business_id', $business->id)
            ->where('status', PriceTier::STATUS_ACTIVE)
            ->withCount(['productPrices', 'sales'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $presets = [
            ['name' => 'GrabFood', 'code' => 'grabfood', 'markup_type' => 'percent', 'markup_value' => 20, 'rounding_unit' => 500],
            ['name' => 'GoFood', 'code' => 'gofood', 'markup_type' => 'percent', 'markup_value' => 20, 'rounding_unit' => 500],
            ['name' => 'ShopeeFood', 'code' => 'shopeefood', 'markup_type' => 'percent', 'markup_value' => 20, 'rounding_unit' => 500],
            ['name' => 'Grosir', 'code' => 'grosir', 'markup_type' => 'percent', 'markup_value' => -10, 'rounding_unit' => 100],
        ];

        return view('price-tiers.index', [
            'business' => $business,
            'tiers' => $tiers,
            'presets' => $presets,
            'roundingUnits' => PriceTier::ALLOWED_ROUNDING_UNITS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $business = $this->activeBusiness($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:50'],
            'markup_type' => ['required', 'string', Rule::in([PriceTier::MARKUP_NONE, PriceTier::MARKUP_PERCENT, PriceTier::MARKUP_FIXED])],
            'markup_value' => ['nullable', 'numeric', 'min:-100000000', 'max:100000000'],
            'rounding_unit' => ['nullable', 'integer', Rule::in(PriceTier::ALLOWED_ROUNDING_UNITS)],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'name.required' => 'Nama tingkatan harga wajib diisi.',
        ]);

        $markupType = (string) $validated['markup_type'];
        $markupValue = $markupType === PriceTier::MARKUP_NONE
            ? 0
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
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'sort_order' => isset($validated['sort_order'])
                ? (int) $validated['sort_order']
                : ($maxOrder + 1),
            'status' => PriceTier::STATUS_ACTIVE,
        ]);

        return redirect()
            ->route('price-tiers.index')
            ->with('status', "Tingkatan harga \"{$tier->name}\" berhasil ditambahkan.");
    }

    public function update(Request $request, PriceTier $priceTier): RedirectResponse
    {
        $business = $this->activeBusiness($request);
        if ((int) $priceTier->business_id !== (int) $business->id || $priceTier->status !== PriceTier::STATUS_ACTIVE) {
            abort(404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:50'],
            'markup_type' => ['required', 'string', Rule::in([PriceTier::MARKUP_NONE, PriceTier::MARKUP_PERCENT, PriceTier::MARKUP_FIXED])],
            'markup_value' => ['nullable', 'numeric', 'min:-100000000', 'max:100000000'],
            'rounding_unit' => ['nullable', 'integer', Rule::in(PriceTier::ALLOWED_ROUNDING_UNITS)],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'name.required' => 'Nama tingkatan harga wajib diisi.',
        ]);

        $markupType = (string) $validated['markup_type'];
        $markupValue = $markupType === PriceTier::MARKUP_NONE
            ? 0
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
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $priceTier->is_active,
            'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : $priceTier->sort_order,
        ]);

        return redirect()
            ->route('price-tiers.index')
            ->with('status', "Tingkatan harga \"{$priceTier->name}\" berhasil diperbarui.");
    }

    public function toggleActive(Request $request, PriceTier $priceTier): RedirectResponse
    {
        $business = $this->activeBusiness($request);
        if ((int) $priceTier->business_id !== (int) $business->id || $priceTier->status !== PriceTier::STATUS_ACTIVE) {
            abort(404);
        }

        $priceTier->update([
            'is_active' => ! $priceTier->is_active,
        ]);

        $label = $priceTier->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('price-tiers.index')
            ->with('status', "Tingkatan harga \"{$priceTier->name}\" berhasil {$label}.");
    }

    public function destroy(Request $request, PriceTier $priceTier): RedirectResponse
    {
        $business = $this->activeBusiness($request);
        if ((int) $priceTier->business_id !== (int) $business->id || $priceTier->status !== PriceTier::STATUS_ACTIVE) {
            abort(404);
        }

        if ($blockReason = $priceTier->deletionBlockReason()) {
            return redirect()
                ->route('price-tiers.index')
                ->withErrors(['price_tier' => $blockReason]);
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

        return redirect()
            ->route('price-tiers.index')
            ->with('status', "Tingkatan harga \"{$name}\" berhasil dihapus.");
    }
}
