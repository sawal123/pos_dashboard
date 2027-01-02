<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\ResolvesActiveBusiness;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\Promo;
use App\Models\Sale;
use App\Models\Shift;
use App\Services\Pos\PosCatalogData;
use App\Services\Pos\PosCheckoutService;
use App\Services\Pos\PosShiftService;
use App\Services\Promo\PromoEvaluator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PosController extends Controller
{
    use ResolvesActiveBusiness;

    public function __construct(
        protected PosCatalogData $catalogData,
        protected PosCheckoutService $checkoutService,
        protected PosShiftService $shiftService,
        protected PromoEvaluator $promoEvaluator
    ) {}

    /**
     * Display the full-screen Cashier Zone (Zona Kasir).
     */
    public function index(Request $request): View
    {
        $business = $this->activeBusiness($request);
        $role = $request->attributes->get('dashboard_business_role');
        $cashierOutletId = $request->attributes->get('dashboard_cashier_outlet_id');

        if ($role === Business::ROLE_CASHIER && $cashierOutletId !== null) {
            session([
                'pos.active_outlet_id' => (int) $cashierOutletId,
                'dashboard.active_outlet_id' => (int) $cashierOutletId,
                'pos.outlet_confirmed' => true,
            ]);
        } elseif ($request->has('outlet_id')) {
            $reqOutletId = (int) $request->query('outlet_id');
            if ($business->outlets()->where('id', $reqOutletId)->where('status', 'active')->exists()) {
                session([
                    'pos.active_outlet_id' => $reqOutletId,
                    'dashboard.active_outlet_id' => $reqOutletId,
                    'pos.outlet_confirmed' => true,
                ]);
            }
        }

        $selectedOutletId = session('pos.active_outlet_id');
        $data = $this->catalogData->get($business, $selectedOutletId ? (int) $selectedOutletId : null);

        // If cashier, restrict catalog outlets to their assigned branch
        if ($role === Business::ROLE_CASHIER && $cashierOutletId !== null && isset($data['outlets'])) {
            $data['outlets'] = $data['outlets']->where('id', (int) $cashierOutletId)->values();
        }

        // Update session with resolved active outlet ID
        if (isset($data['activeOutlet']) && $data['activeOutlet'] instanceof Outlet) {
            session([
                'pos.active_outlet_id' => $data['activeOutlet']->id,
                'dashboard.active_outlet_id' => $data['activeOutlet']->id,
            ]);
        }

        // Determine if outlet selection prompt should be shown:
        // Cashiers with an assigned outlet never see the modal; owners with >1 outlets see it until confirmed
        $outletsCount = isset($data['outlets']) ? $data['outlets']->count() : 0;
        $isCashierLocked = ($role === Business::ROLE_CASHIER && $cashierOutletId !== null);
        $needsOutletSelection = ! $isCashierLocked && ($outletsCount > 1) && (! session('pos.outlet_confirmed') || $request->has('choose_outlet'));

        $data['needsOutletSelection'] = $needsOutletSelection;

        $activeOutletId = isset($data['activeOutlet']) && $data['activeOutlet'] instanceof Outlet
            ? (int) $data['activeOutlet']->id
            : null;
        $data['activeQueueCount'] = $this->activeQueueQuery($business->id, $activeOutletId)->count();

        return view('pos.index', $data);
    }

    /**
     * Switch current active POS outlet.
     */
    public function switchOutlet(Request $request): RedirectResponse
    {
        $business = $this->activeBusiness($request);
        $role = $request->attributes->get('dashboard_business_role');
        $cashierOutletId = $request->attributes->get('dashboard_cashier_outlet_id');

        if ($role === Business::ROLE_CASHIER && $cashierOutletId !== null && (int) $request->input('outlet_id') !== (int) $cashierOutletId) {
            abort(403, 'Kasir hanya dapat mengakses cabang yang ditugaskan.');
        }

        $validated = $request->validate([
            'outlet_id' => [
                'required',
                'integer',
                Rule::exists('outlets', 'id')->where(fn ($q) => $q->where('business_id', $business->id)->where('status', 'active')),
            ],
        ]);

        $outletId = (int) $validated['outlet_id'];

        session([
            'pos.active_outlet_id' => $outletId,
            'dashboard.active_outlet_id' => $outletId,
            'pos.outlet_confirmed' => true,
        ]);

        return redirect()->route('pos.index');
    }

    /**
     * Open a new shift for the active outlet.
     */
    public function openShift(Request $request): JsonResponse|RedirectResponse
    {
        $business = $this->activeBusiness($request);

        $validated = $request->validate([
            'outlet_id' => [
                'required',
                'integer',
                Rule::exists('outlets', 'id')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
            'opening_cash' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $outlet = Outlet::query()
            ->where('business_id', $business->id)
            ->where('id', (int) $validated['outlet_id'])
            ->firstOrFail();

        $this->assertCashierOutletAccess($request, (int) $outlet->id);

        $shift = $this->shiftService->openShift(
            business: $business,
            outlet: $outlet,
            openingCash: (int) $validated['opening_cash'],
            notes: $validated['notes'] ?? null,
            user: $request->user()
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Shift #{$shift->shift_number} berhasil dibuka.",
                'shift' => [
                    'id' => $shift->id,
                    'shift_number' => $shift->shift_number,
                    'status' => $shift->status,
                    'opening_cash' => (int) $shift->opening_cash,
                    'opened_at' => $shift->opened_at->format('d/m/Y H:i'),
                ],
            ]);
        }

        return redirect()->route('pos.index')->with('success', "Shift #{$shift->shift_number} berhasil dibuka.");
    }

    /**
     * Close an active shift.
     */
    public function closeShift(Request $request): JsonResponse|RedirectResponse
    {
        $business = $this->activeBusiness($request);

        $validated = $request->validate([
            'shift_id' => [
                'required',
                'integer',
                Rule::exists('shifts', 'id')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
            'closing_cash' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $shift = Shift::query()
            ->where('business_id', $business->id)
            ->where('id', (int) $validated['shift_id'])
            ->firstOrFail();

        $this->assertCashierOutletAccess($request, (int) $shift->outlet_id);

        $closed = $this->shiftService->closeShift(
            business: $business,
            shift: $shift,
            closingCash: (int) $validated['closing_cash'],
            notes: $validated['notes'] ?? null
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Shift #{$closed->shift_number} telah berhasil ditutup.",
                'shift' => [
                    'id' => $closed->id,
                    'shift_number' => $closed->shift_number,
                    'status' => $closed->status,
                    'closing_cash' => (int) $closed->closing_cash,
                    'closed_at' => $closed->closed_at?->format('d/m/Y H:i'),
                ],
            ]);
        }

        return redirect()->route('pos.index')->with('success', "Shift #{$closed->shift_number} telah ditutup.");
    }

    /**
     * Get shift financial summary.
     */
    public function shiftSummary(Request $request, int $shiftId): JsonResponse
    {
        $business = $this->activeBusiness($request);

        $shift = Shift::query()
            ->where('business_id', $business->id)
            ->where('id', $shiftId)
            ->firstOrFail();

        $this->assertCashierOutletAccess($request, (int) $shift->outlet_id);

        $summary = $this->shiftService->shiftSummary($business, $shift);

        return response()->json([
            'success' => true,
            'shift' => [
                'id' => $shift->id,
                'shift_number' => $shift->shift_number,
                'status' => $shift->status,
                'opening_cash' => (int) $shift->opening_cash,
                'opened_at' => $shift->opened_at->format('d/m/Y H:i'),
            ],
            'summary' => $summary,
        ]);
    }

    /**
     * Preview discount for current cart before checkout.
     */
    public function previewPromo(Request $request): JsonResponse
    {
        $business = $this->activeBusiness($request);

        $validated = $request->validate([
            'promo_id' => [
                'required',
                'integer',
                Rule::exists('promos', 'id')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
            'customer_id' => [
                'nullable',
                'integer',
                Rule::exists('customers', 'id')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
            'price_tier_id' => [
                'nullable',
                'integer',
                Rule::exists('price_tiers', 'id')->where(fn ($q) => $q->where('business_id', $business->id)->where('status', 'active')->where('is_active', true)),
            ],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'table_number' => ['nullable', 'string', 'max:50'],
            'subtotal' => ['required', 'integer', 'min:0'],
            'lines' => ['required', 'array'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'lines.*.unit_price' => ['required', 'integer', 'min:0'],
            'lines.*.line_total' => ['required', 'integer', 'min:0'],
        ]);

        /** @var Promo $promo */
        $promo = Promo::query()
            ->where('business_id', $business->id)
            ->where('id', (int) $validated['promo_id'])
            ->with('targets')
            ->firstOrFail();

        $lines = $validated['lines'];
        // Enhance lines with category_id if missing
        $productIds = array_column($lines, 'product_id');
        $productCats = Product::query()
            ->where('business_id', $business->id)
            ->whereIn('id', $productIds)
            ->pluck('category_id', 'id');

        foreach ($lines as &$line) {
            $line['category_id'] = $productCats[$line['product_id']] ?? null;
        }
        unset($line);

        $customerId = ! empty($validated['customer_id']) ? (int) $validated['customer_id'] : null;
        $result = $this->promoEvaluator->evaluate($promo, (int) $validated['subtotal'], $lines, Carbon::now(), $customerId);

        return response()->json($result);
    }

    /**
     * Process checkout for the POS sale.
     */
    public function checkout(Request $request): JsonResponse
    {
        $business = $this->activeBusiness($request);

        $validated = $request->validate([
            'client_sale_id' => ['required', 'uuid'],
            'outlet_id' => [
                'required',
                'integer',
                Rule::exists('outlets', 'id')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
            'shift_id' => [
                'nullable',
                'integer',
                Rule::exists('shifts', 'id')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
            'customer_id' => [
                'nullable',
                'integer',
                Rule::exists('customers', 'id')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
            'price_tier_id' => [
                'nullable',
                'integer',
                Rule::exists('price_tiers', 'id')->where(fn ($q) => $q->where('business_id', $business->id)->where('status', 'active')->where('is_active', true)),
            ],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'table_number' => ['nullable', 'string', 'max:50'],
            'payment_method' => ['required', 'string', 'max:50'],
            'pay_later' => ['nullable', 'boolean'],
            'cash_received' => ['nullable', 'integer', 'min:0'],
            'promo_id' => [
                'nullable',
                'integer',
                Rule::exists('promos', 'id')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.variant_option_ids' => ['nullable', 'array'],
            'items.*.variant_option_ids.*' => ['integer'],
            'items.*.variants' => ['nullable', 'array'],
        ]);

        $this->assertCashierOutletAccess($request, (int) $validated['outlet_id']);

        if (! empty($validated['shift_id'])) {
            $shiftOutletId = Shift::query()
                ->where('business_id', $business->id)
                ->where('id', (int) $validated['shift_id'])
                ->value('outlet_id');
            if ($shiftOutletId !== null && (int) $shiftOutletId !== (int) $validated['outlet_id']) {
                abort(422, 'Shift tidak sesuai dengan cabang yang dipilih.');
            }
        }

        $sale = $this->checkoutService->checkout(
            business: $business,
            payload: $validated,
            user: $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => 'Transaksi berhasil diproses.',
            'sale' => [
                'id' => $sale->id,
                'sync_id' => $sale->sync_id,
                'price_tier_id' => $sale->price_tier_id,
                'price_tier_name' => $sale->price_tier_name,
                'transaction_number' => $sale->transaction_number,
                'sold_at' => $sale->sold_at->copy()->setTimezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i:s'),
                'subtotal' => (int) $sale->subtotal,
                'discount_amount' => (int) $sale->discount_amount,
                'tax_amount' => (int) $sale->tax_amount,
                'total_amount' => (int) $sale->total_amount,
                'payment_method' => $sale->payment_method,
                'payment_status' => $sale->payment_status,
                'order_status' => $sale->order_status,
                'status' => $sale->status,
                'cash_received' => (int) $sale->cash_received,
                'change_amount' => (int) $sale->change_amount,
                'gross_profit' => (float) $sale->gross_profit,
                'customer_name' => $sale->customer instanceof Customer ? $sale->customer->name : ($sale->customer_snapshot['name'] ?? null),
                'table_number' => $sale->table_number,
                'outlet_name' => $sale->outlet instanceof Outlet ? $sale->outlet->name : 'Outlet',
                'shift_number' => $sale->shift?->shift_number,
                'items_count' => $sale->items->count(),
                'items' => $sale->items->map(fn ($item) => [
                    'name' => $item->product_name,
                    'sku' => $item->product_sku,
                    'variant_summary' => $item->variant_summary,
                    'quantity' => (float) $item->quantity,
                    'unit' => $item->unit,
                    'unit_price' => (int) $item->unit_price,
                    'line_total' => (int) $item->line_total,
                ]),
            ],
        ]);
    }

    /**
     * Active orders queue (orders still Proses or Belum Lunas) for the current POS outlet.
     */
    public function queue(Request $request): JsonResponse
    {
        $business = $this->activeBusiness($request);
        $role = $request->attributes->get('dashboard_business_role');
        $cashierOutletId = $request->attributes->get('dashboard_cashier_outlet_id');

        $outletId = ($role === Business::ROLE_CASHIER && $cashierOutletId !== null)
            ? (int) $cashierOutletId
            : (session('pos.active_outlet_id') ? (int) session('pos.active_outlet_id') : null);

        $sales = $this->activeQueueQuery($business->id, $outletId)
            ->with(['customer', 'outlet', 'items'])
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $prosesCount = 0;
        $unpaidCount = 0;

        $orders = $sales->map(function (Sale $sale) use ($tz, &$prosesCount, &$unpaidCount) {
            $customerName = 'Pelanggan Umum';
            if (is_array($sale->customer_snapshot) && ! empty($sale->customer_snapshot['name'])) {
                $customerName = (string) $sale->customer_snapshot['name'];
            } elseif ($sale->customer?->name !== null && trim($sale->customer->name) !== '') {
                $customerName = $sale->customer->name;
            }

            $soldAtCarbon = Carbon::parse($sale->sold_at)->setTimezone($tz);
            $statusLower = strtolower(trim((string) ($sale->status ?? '')));
            $orderStatusLower = strtolower(trim((string) ($sale->order_status ?? '')));
            $paymentStatusLower = strtolower(trim((string) ($sale->payment_status ?? '')));

            $isProses = in_array($orderStatusLower, ['proses', 'diproses', 'masuk', 'processing'], true)
                || in_array($statusLower, ['processing', 'proses'], true);
            $isUnpaid = in_array($paymentStatusLower, ['unpaid', 'belum lunas'], true);

            if ($isProses) {
                $prosesCount++;
            }
            if ($isUnpaid) {
                $unpaidCount++;
            }

            return [
                'id' => $sale->id,
                'transaction_number' => $sale->transaction_number,
                'sold_at' => $soldAtCarbon->format('d M Y, H:i'),
                'sold_at_time' => $soldAtCarbon->format('H:i').' WIB',
                'customer_name' => $customerName,
                'table_number' => $sale->table_number,
                'outlet_name' => $sale->outlet?->name ?? '-',
                'payment_method' => $sale->payment_method,
                'payment_status' => $isUnpaid ? 'Belum Lunas' : ($paymentStatusLower === 'refund' ? 'Refund' : 'Lunas'),
                'payment_status_raw' => $sale->payment_status,
                'order_status' => $isProses ? 'Proses' : 'Siap',
                'is_proses' => $isProses,
                'is_unpaid' => $isUnpaid,
                'total_amount' => (int) $sale->total_amount,
                'note' => $sale->note,
                'receipt_url' => route('pos.receipt', ['saleId' => $sale->id]),
                'transaction_url' => route('transactions.index', ['q' => $sale->transaction_number]),
                'items' => $sale->items->map(fn ($item) => [
                    'product_name' => $item->product_name,
                    'variant_summary' => $item->variant_summary,
                    'quantity' => (float) $item->quantity,
                    'unit' => $item->unit,
                    'line_total' => (int) $item->line_total,
                ])->values()->toArray(),
            ];
        })->values()->toArray();

        return response()->json([
            'success' => true,
            'counts' => [
                'all' => count($orders),
                'proses' => $prosesCount,
                'unpaid' => $unpaidCount,
            ],
            'orders' => $orders,
        ]);
    }

    /**
     * Quick status/payment action for an order directly from the POS Queue modal.
     */
    public function updateQueueOrder(Request $request, int $saleId): JsonResponse
    {
        $business = $this->activeBusiness($request);

        $sale = Sale::query()
            ->where('business_id', $business->id)
            ->where('id', $saleId)
            ->firstOrFail();

        $this->assertCashierOutletAccess($request, (int) $sale->outlet_id);

        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(['mark_ready', 'mark_paid'])],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'cash_received' => ['nullable', 'numeric', 'min:0'],
        ]);

        if ($validated['action'] === 'mark_ready') {
            $sale->update([
                'status' => 'completed',
                'order_status' => 'Siap',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Pesanan '.$sale->transaction_number.' ditandai Siap.',
            ]);
        }

        // mark_paid
        $rawMethod = trim((string) ($validated['payment_method'] ?? 'Tunai'));
        $canonicalMethod = match (strtolower($rawMethod)) {
            'cash', 'tunai' => 'Tunai',
            'qris' => 'QRIS',
            'transfer' => 'Transfer',
            'card', 'kartu' => 'Kartu',
            'debit' => 'Debit',
            default => $rawMethod !== '' ? ucwords($rawMethod) : 'Tunai',
        };

        $cashReceived = null;
        $changeAmount = null;
        if (strtolower($canonicalMethod) === 'tunai') {
            $cashReceived = isset($validated['cash_received']) && $validated['cash_received'] !== ''
                ? (int) round((float) $validated['cash_received'])
                : (int) $sale->total_amount;
            $changeAmount = max(0, $cashReceived - (int) $sale->total_amount);
        }

        $sale->update([
            'payment_method' => $canonicalMethod,
            'payment_status' => 'paid',
            'paid_at' => $sale->paid_at ?? now(),
            'cash_received' => $cashReceived,
            'change_amount' => $changeAmount,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pembayaran '.$sale->transaction_number.' berhasil dilunasi ('.$canonicalMethod.').',
        ]);
    }

    /**
     * Base query for active orders queue (not cancelled/batal, and either Proses or Belum Lunas).
     */
    private function activeQueueQuery(int $businessId, ?int $outletId = null)
    {
        $query = Sale::query()
            ->where('business_id', $businessId)
            ->whereNotIn(DB::raw('LOWER(COALESCE(status, ""))'), ['cancelled', 'canceled', 'batal', 'dibatalkan'])
            ->where(function ($q) {
                $q->whereNull('order_status')
                    ->orWhereNotIn(DB::raw('LOWER(order_status)'), ['batal', 'cancelled', 'canceled', 'dibatalkan']);
            })
            ->whereNotIn(DB::raw('LOWER(COALESCE(payment_status, ""))'), ['refund', 'refunded'])
            ->where(function ($q) {
                $q->whereIn(DB::raw('LOWER(COALESCE(order_status, ""))'), ['proses', 'diproses', 'masuk', 'processing'])
                    ->orWhereIn(DB::raw('LOWER(COALESCE(status, ""))'), ['processing', 'proses'])
                    ->orWhereIn(DB::raw('LOWER(COALESCE(payment_status, ""))'), ['unpaid', 'belum lunas']);
            });

        if ($outletId !== null) {
            $query->where('outlet_id', $outletId);
        }

        return $query;
    }

    /**
     * Printable thermal receipt view.
     */
    public function receipt(Request $request, int $saleId): View
    {
        $business = $this->activeBusiness($request);

        $sale = Sale::query()
            ->where('business_id', $business->id)
            ->where('id', $saleId)
            ->with(['items', 'promotions.promo', 'customer', 'shift', 'outlet'])
            ->firstOrFail();

        $this->assertCashierOutletAccess($request, (int) $sale->outlet_id);

        return view('pos.receipt', [
            'business' => $business,
            'sale' => $sale,
        ]);
    }

    private function assertCashierOutletAccess(Request $request, int $targetOutletId): void
    {
        $role = $request->attributes->get('dashboard_business_role');
        $cashierOutletId = $request->attributes->get('dashboard_cashier_outlet_id');

        if ($role === Business::ROLE_CASHIER && $cashierOutletId !== null && (int) $cashierOutletId !== $targetOutletId) {
            abort(403, 'Kasir tidak memiliki akses ke cabang toko ini.');
        }
    }
}
