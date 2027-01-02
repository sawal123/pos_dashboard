<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\BusinessType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\UpdateBusinessTaxRequest;
use App\Http\Requests\Dashboard\UpdateBusinessTypeRequest;
use App\Http\Requests\Dashboard\UpdateCashierPinShiftRequest;
use App\Models\Business;
use App\Models\DiningTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * DASH-14 — owner-only business profile / business type setup.
 *
 * Strictly scoped to the active business from the shared dashboard context
 * (never a request parameter) and limited to the `business_type` column: no
 * product, sale, stock, laundry, subscription or other-tenant data is touched.
 * Route access is enforced by the `business.settings.manage` permission
 * (owner-only today).
 */
class BusinessSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        $business = $this->activeBusiness($request);

        return view('business-settings.index', [
            'business' => $business,
            'currentType' => $business->normalizedBusinessType(),
            'currentTypeLabel' => $business->businessTypeLabel(),
            'hasType' => $business->business_type !== null,
            'isTypeLocked' => $business->isBusinessTypeLocked(),
            'typeOptions' => BusinessType::options(),
            'taxEnabled' => (bool) $business->tax_enabled,
            'taxRate' => (float) $business->tax_rate,
            'cashierPin' => (string) ($business->cashier_pin ?? '123456'),
            'defaultOpeningCash' => (int) ($business->default_opening_cash ?? 0),
            'autoOpenShift' => (bool) ($business->auto_open_shift ?? true),
            'receiptLogoUrl' => $business->receiptLogoUrl(),
            'receiptAddress' => (string) ($business->receipt_address ?? ''),
            'receiptFooter' => (string) ($business->receipt_footer ?? ''),
            'maxDevices' => $business->maxDevices(),
            'tableManagementEnabled' => (bool) $business->table_management_enabled,
            'diningTables' => $business->diningTables()->with('outlet')->get(),
            'outlets' => $business->outlets()->orderBy('is_primary', 'desc')->orderBy('name')->get(),
        ]);
    }

    public function updateName(Request $request): RedirectResponse
    {
        $business = $this->activeBusiness($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
        ], [
            'name.required' => 'Nama bisnis / toko wajib diisi.',
            'name.min' => 'Nama bisnis / toko minimal 2 karakter.',
            'name.max' => 'Nama bisnis / toko maksimal 120 karakter.',
        ]);

        $newName = trim((string) $validated['name']);
        $business->update(['name' => $newName]);

        return redirect()
            ->route('business-settings.edit')
            ->with('status', "Nama bisnis berhasil diperbarui menjadi \"{$newName}\".");
    }

    public function update(UpdateBusinessTypeRequest $request): RedirectResponse
    {
        $business = $this->activeBusiness($request);

        // Lock business type only once the business already has menus/products or transactions.
        if ($business->isBusinessTypeLocked()) {
            return redirect()
                ->route('business-settings.edit')
                ->withErrors([
                    'business_type' => 'Tipe bisnis sudah terkunci permanen sebagai '.$business->businessTypeLabel().' karena bisnis sudah memiliki data produk/menu atau transaksi.',
                ]);
        }

        $type = BusinessType::from((string) $request->validated('business_type'));

        // Only the active business row is updated, and only its `business_type`.
        $business->update(['business_type' => $type->value]);

        return redirect()
            ->route('business-settings.edit')
            ->with('status', 'Tipe bisnis berhasil disimpan sebagai '.$type->label().'.');
    }

    public function updateTax(UpdateBusinessTaxRequest $request): RedirectResponse
    {
        $business = $this->activeBusiness($request);

        $validated = $request->validated();

        $business->update([
            'tax_enabled' => (bool) $validated['tax_enabled'],
            'tax_rate' => round((float) $validated['tax_rate'], 2),
        ]);

        return redirect()
            ->route('business-settings.edit')
            ->with('status', 'Pengaturan pajak bisnis berhasil disimpan.');
    }

    public function updateCashierPinShift(UpdateCashierPinShiftRequest $request): RedirectResponse
    {
        $business = $this->activeBusiness($request);

        $validated = $request->validated();

        $business->update([
            'cashier_pin' => (string) $validated['cashier_pin'],
            'default_opening_cash' => (int) $validated['default_opening_cash'],
            'auto_open_shift' => (bool) $validated['auto_open_shift'],
        ]);

        return redirect()
            ->route('business-settings.edit')
            ->with('status', 'Pengaturan PIN kasir dan Shift berhasil disimpan.');
    }

    public function updateReceiptSettings(Request $request): RedirectResponse
    {
        $business = $this->activeBusiness($request);

        $validated = $request->validate([
            'receipt_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,svg,webp', 'max:2048'],
            'remove_logo' => ['nullable'],
            'receipt_address' => ['nullable', 'string', 'max:300'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
        ]);

        $logoPath = $business->receipt_logo;

        if ($request->boolean('remove_logo')) {
            if ($logoPath && ! str_starts_with($logoPath, '{') && ! str_starts_with($logoPath, 'data:')) {
                Storage::disk('public')->delete($logoPath);
            }
            $logoPath = null;
        } elseif ($request->hasFile('receipt_logo')) {
            if ($logoPath && ! str_starts_with($logoPath, '{') && ! str_starts_with($logoPath, 'data:')) {
                Storage::disk('public')->delete($logoPath);
            }
            $file = $request->file('receipt_logo');
            $logoPath = $file->store('receipt_logos', 'public');
        }

        $business->update([
            'receipt_logo' => $logoPath,
            'receipt_address' => $validated['receipt_address'] ?? null,
            'receipt_footer' => $validated['receipt_footer'] ?? null,
        ]);

        return redirect()
            ->route('business-settings.edit')
            ->with('status', 'Pengaturan struk berhasil disimpan.');
    }

    public function updateDeviceLimit(Request $request): RedirectResponse
    {
        $business = $this->activeBusiness($request);

        $validated = $request->validate([
            'max_devices' => ['required', 'integer', 'min:5', 'max:500'],
        ], [
            'max_devices.required' => 'Jumlah batas perangkat harus diisi.',
            'max_devices.min' => 'Batas perangkat minimal 5 perangkat terhubung.',
            'max_devices.integer' => 'Batas perangkat harus berupa angka bulat.',
        ]);

        $business->max_devices = (int) $validated['max_devices'];
        $business->save();

        return redirect()
            ->route('business-settings.edit')
            ->with('status', "Batas perangkat berhasil disimpan ({$business->max_devices} perangkat).");
    }

    public function updateTableSettings(Request $request): RedirectResponse
    {
        $business = $this->activeBusiness($request);

        $validated = $request->validate([
            'table_management_enabled' => ['required', 'boolean'],
        ]);

        $business->table_management_enabled = (bool) $validated['table_management_enabled'];
        $business->save();

        $statusText = $business->table_management_enabled
            ? 'Fitur nomor meja diaktifkan untuk POS.'
            : 'Fitur nomor meja dinonaktifkan dari POS.';

        return redirect()
            ->route('business-settings.edit')
            ->with('status', $statusText);
    }

    public function storeTable(Request $request): RedirectResponse
    {
        $business = $this->activeBusiness($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'outlet_id' => ['nullable', 'integer', 'exists:outlets,id'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], [
            'name.required' => 'Nama / nomor meja harus diisi.',
            'name.max' => 'Nama nomor meja maksimal 100 karakter.',
        ]);

        DiningTable::create([
            'business_id' => $business->id,
            'outlet_id' => ! empty($validated['outlet_id']) ? (int) $validated['outlet_id'] : null,
            'name' => trim($validated['name']),
            'capacity' => ! empty($validated['capacity']) ? (int) $validated['capacity'] : 4,
            'status' => 'available',
        ]);

        return redirect()
            ->route('business-settings.edit')
            ->with('status', 'Nomor meja "'.trim($validated['name']).'" berhasil ditambahkan.');
    }

    public function destroyTable(Request $request, int $tableId): RedirectResponse
    {
        $business = $this->activeBusiness($request);

        $table = DiningTable::where('business_id', $business->id)
            ->where('id', $tableId)
            ->firstOrFail();

        $name = $table->name;
        $table->delete();

        return redirect()
            ->route('business-settings.edit')
            ->with('status', 'Nomor meja "'.$name.'" berhasil dihapus.');
    }

    /**
     * Resolve the active business from the shared context; a user without an
     * active business must never reach this owner-only surface.
     */
    private function activeBusiness(Request $request): Business
    {
        $business = $request->attributes->get('dashboard_business');

        if (! $business instanceof Business) {
            abort(403);
        }

        return $business;
    }
}
