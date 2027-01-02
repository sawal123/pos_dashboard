<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SyncPushRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     * Sanitizes non-UUID promo_sync_id by unsetting it so valid sales are never rejected.
     */
    protected function prepareForValidation(): void
    {
        $changes = $this->input('changes');
        if (is_array($changes) && isset($changes['sales']) && is_array($changes['sales'])) {
            $uuidRegex = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';
            foreach ($changes['sales'] as $index => $sale) {
                if (is_array($sale) && array_key_exists('promo_sync_id', $sale)) {
                    $promoSyncId = $sale['promo_sync_id'];
                    if (empty($promoSyncId) || ! is_string($promoSyncId) || ! preg_match($uuidRegex, $promoSyncId)) {
                        unset($changes['sales'][$index]['promo_sync_id']);
                    }
                }
                if (is_array($sale) && array_key_exists('price_tier_sync_id', $sale)) {
                    $tierSyncId = $sale['price_tier_sync_id'];
                    if (empty($tierSyncId) || ! is_string($tierSyncId) || ! preg_match($uuidRegex, $tierSyncId)) {
                        unset($changes['sales'][$index]['price_tier_sync_id']);
                    }
                }
            }
            $this->merge(['changes' => $changes]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'business_id' => ['required', 'integer'],
            'device_identifier' => ['required', 'string'],
            'request_id' => ['required', 'uuid'],
            'changes' => ['present', 'array'],

            // Categories
            'changes.categories' => ['sometimes', 'array', 'max:100'],
            'changes.categories.*' => ['array'],
            'changes.categories.*.sync_id' => ['required', 'uuid'],
            'changes.categories.*.base_sync_version' => ['nullable', 'integer', 'min:1'],
            'changes.categories.*.name' => ['required', 'string', 'max:255'],
            'changes.categories.*.status' => ['sometimes', 'string'],

            // Products
            'changes.products' => ['sometimes', 'array', 'max:100'],
            'changes.products.*' => ['array'],
            'changes.products.*.sync_id' => ['required', 'uuid'],
            'changes.products.*.base_sync_version' => ['nullable', 'integer', 'min:1'],
            'changes.products.*.category_sync_id' => ['nullable', 'uuid'],
            'changes.products.*.name' => ['required', 'string', 'max:255'],
            'changes.products.*.sku' => ['required', 'string', 'max:255'],
            'changes.products.*.barcode' => ['nullable', 'string', 'max:255'],
            'changes.products.*.barcode_action' => ['sometimes', 'nullable', 'string', 'in:set,clear'],
            'changes.products.*.price' => ['required', 'integer', 'min:0'],
            'changes.products.*.promo_price' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'changes.products.*.kind' => ['sometimes', 'string', 'in:product,service'],
            'changes.products.*.cost' => ['sometimes', 'numeric', 'min:0'],
            'changes.products.*.stock' => ['sometimes', 'numeric'],
            'changes.products.*.unit' => ['sometimes', 'string', 'max:50'],
            'changes.products.*.min_stock' => ['sometimes', 'numeric', 'min:0'],
            'changes.products.*.pricing_unit' => ['sometimes', 'string', 'max:50'],
            'changes.products.*.min_quantity' => ['sometimes', 'numeric', 'min:0'],
            'changes.products.*.estimated_duration' => ['nullable', 'string', 'max:255'],
            'changes.products.*.status' => ['sometimes', 'string'],
            'changes.products.*.variant_group_sync_ids' => ['sometimes', 'nullable', 'array'],
            'changes.products.*.variant_group_sync_ids.*' => ['required', 'uuid'],
            'changes.products.*.tier_prices' => ['sometimes', 'nullable', 'array'],
            'changes.products.*.tier_prices.*' => ['array'],
            'changes.products.*.tier_prices.*.price_tier_sync_id' => ['required', 'uuid'],
            'changes.products.*.tier_prices.*.price' => ['nullable', 'integer', 'min:0'],

            // Customers
            'changes.customers' => ['sometimes', 'array', 'max:100'],
            'changes.customers.*' => ['array'],
            'changes.customers.*.sync_id' => ['required', 'uuid'],
            'changes.customers.*.base_sync_version' => ['nullable', 'integer', 'min:1'],
            'changes.customers.*.name' => ['required', 'string', 'max:255'],
            'changes.customers.*.phone' => ['nullable', 'string', 'max:255'],
            'changes.customers.*.email' => ['nullable', 'email', 'max:255'],
            'changes.customers.*.address' => ['nullable', 'string'],
            'changes.customers.*.notes' => ['nullable', 'string'],
            'changes.customers.*.status' => ['sometimes', 'string'],

            // Shifts
            'changes.shifts' => ['sometimes', 'array', 'max:100'],
            'changes.shifts.*' => ['array'],
            'changes.shifts.*.sync_id' => ['required', 'uuid'],
            'changes.shifts.*.base_sync_version' => ['nullable', 'integer', 'min:1'],
            'changes.shifts.*.shift_number' => ['required', 'string', 'max:255'],
            'changes.shifts.*.status' => ['sometimes', 'string'],
            'changes.shifts.*.opening_cash' => ['sometimes', 'integer', 'min:0'],
            'changes.shifts.*.closing_cash' => ['nullable', 'integer', 'min:0'],
            'changes.shifts.*.opened_at' => ['required', 'date'],
            'changes.shifts.*.closed_at' => ['nullable', 'date'],
            'changes.shifts.*.notes' => ['nullable', 'string'],

            // Sales
            'changes.sales' => ['sometimes', 'array', 'max:100'],
            'changes.sales.*' => ['array'],
            'changes.sales.*.sync_id' => ['required', 'uuid'],
            'changes.sales.*.base_sync_version' => ['nullable', 'integer', 'min:1'],
            'changes.sales.*.customer_sync_id' => ['nullable', 'uuid'],
            'changes.sales.*.shift_sync_id' => ['nullable', 'uuid'],
            'changes.sales.*.price_tier_sync_id' => ['sometimes', 'nullable', 'uuid'],
            'changes.sales.*.price_tier_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'changes.sales.*.transaction_number' => ['required', 'string', 'max:255'],
            'changes.sales.*.status' => ['sometimes', 'string'],
            'changes.sales.*.subtotal' => ['required', 'integer', 'min:0'],
            'changes.sales.*.discount_amount' => ['sometimes', 'integer', 'min:0'],
            'changes.sales.*.promo_sync_id' => ['sometimes', 'nullable', 'uuid'],
            'changes.sales.*.tax_amount' => ['sometimes', 'integer', 'min:0'],
            'changes.sales.*.total_amount' => ['required', 'integer', 'min:0'],
            'changes.sales.*.payment_method' => ['nullable', 'string', 'max:50'],
            'changes.sales.*.payment_status' => ['sometimes', 'string', 'in:paid,unpaid,refund,refunded'],
            'changes.sales.*.paid_at' => ['nullable', 'date'],
            'changes.sales.*.cash_received' => ['nullable', 'integer', 'min:0'],
            'changes.sales.*.change_amount' => ['nullable', 'integer', 'min:0'],
            'changes.sales.*.gross_profit' => ['sometimes', 'numeric'],
            'changes.sales.*.order_status' => ['nullable', 'string', 'in:Masuk,Diproses,Siap Diambil,Selesai,Batal,Proses,Siap'],
            'changes.sales.*.estimated_completed_at' => ['nullable', 'date'],
            'changes.sales.*.note' => ['nullable', 'string'],
            'changes.sales.*.customer_snapshot' => ['nullable', 'array'],
            'changes.sales.*.customer_snapshot.id' => ['nullable'],
            'changes.sales.*.customer_snapshot.name' => ['nullable', 'string', 'max:255'],
            'changes.sales.*.customer_snapshot.phone' => ['nullable', 'string', 'max:255'],
            'changes.sales.*.customer_snapshot.email' => ['nullable', 'string', 'max:255'],
            'changes.sales.*.business_snapshot' => ['nullable', 'array'],
            'changes.sales.*.business_snapshot.name' => ['nullable', 'string', 'max:255'],
            'changes.sales.*.business_snapshot.outlet' => ['nullable', 'string', 'max:255'],
            'changes.sales.*.business_snapshot.phone' => ['nullable', 'string', 'max:255'],
            'changes.sales.*.sold_at' => ['required', 'date'],

            // Sale Items
            'changes.sale_items' => ['sometimes', 'array', 'max:100'],
            'changes.sale_items.*' => ['array'],
            'changes.sale_items.*.sync_id' => ['required', 'uuid'],
            'changes.sale_items.*.base_sync_version' => ['nullable', 'integer', 'min:1'],
            'changes.sale_items.*.sale_sync_id' => ['required', 'uuid'],
            'changes.sale_items.*.product_sync_id' => ['required', 'uuid'],
            'changes.sale_items.*.product_name' => ['required', 'string', 'max:255'],
            'changes.sale_items.*.product_sku' => ['required', 'string', 'max:255'],
            'changes.sale_items.*.unit_price' => ['required', 'integer', 'min:0'],
            'changes.sale_items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'changes.sale_items.*.line_total' => ['required', 'integer', 'min:0'],
            'changes.sale_items.*.cost_snapshot' => ['sometimes', 'numeric', 'min:0'],
            'changes.sale_items.*.unit' => ['sometimes', 'string', 'max:50'],
            'changes.sale_items.*.kind' => ['sometimes', 'string', 'in:product,service'],
            'changes.sale_items.*.pricing_unit' => ['sometimes', 'string', 'max:50'],
            'changes.sale_items.*.line_cost' => ['sometimes', 'numeric', 'min:0'],
            'changes.sale_items.*.variant_summary' => ['sometimes', 'nullable', 'string', 'max:500'],
            'changes.sale_items.*.variants_snapshot' => ['sometimes', 'nullable'],

            // Expenses
            'changes.expenses' => ['sometimes', 'array', 'max:100'],
            'changes.expenses.*' => ['array'],
            'changes.expenses.*.sync_id' => ['required', 'uuid'],
            'changes.expenses.*.base_sync_version' => ['nullable', 'integer', 'min:1'],
            'changes.expenses.*.shift_sync_id' => ['nullable', 'uuid'],
            'changes.expenses.*.description' => ['required', 'string', 'max:255'],
            'changes.expenses.*.category' => ['nullable', 'string', 'max:255'],
            'changes.expenses.*.amount' => ['required', 'integer', 'min:0'],
            'changes.expenses.*.status' => ['sometimes', 'string'],
            'changes.expenses.*.occurred_at' => ['required', 'date'],
            'changes.expenses.*.notes' => ['nullable', 'string'],

            // Cash ledger
            'changes.cash_ledger' => ['sometimes', 'array', 'max:100'],
            'changes.cash_ledger.*' => ['array'],
            'changes.cash_ledger.*.sync_id' => ['required', 'uuid'],
            'changes.cash_ledger.*.base_sync_version' => ['nullable', 'integer', 'min:1'],
            'changes.cash_ledger.*.shift_sync_id' => ['nullable', 'uuid'],
            'changes.cash_ledger.*.type' => ['required', 'string', 'in:in,out'],
            'changes.cash_ledger.*.amount' => ['required', 'integer', 'min:1'],
            'changes.cash_ledger.*.category' => ['nullable', 'string', 'max:255'],
            'changes.cash_ledger.*.note' => ['nullable', 'string'],
            'changes.cash_ledger.*.reference_id' => ['nullable', 'string', 'max:255'],
            'changes.cash_ledger.*.sale_sync_id' => ['nullable', 'uuid'],
            'changes.cash_ledger.*.occurred_at' => ['required', 'date'],

            // Stock movements
            'changes.stock_movements' => ['sometimes', 'array', 'max:100'],
            'changes.stock_movements.*' => ['array'],
            'changes.stock_movements.*.sync_id' => ['required', 'uuid'],
            'changes.stock_movements.*.base_sync_version' => ['nullable', 'integer', 'min:1'],
            'changes.stock_movements.*.product_sync_id' => ['required', 'uuid'],
            'changes.stock_movements.*.movement_type' => ['required', 'string', 'max:50'],
            'changes.stock_movements.*.quantity_change' => ['required', 'numeric'],
            'changes.stock_movements.*.stock_before' => ['sometimes', 'numeric'],
            'changes.stock_movements.*.stock_after' => ['sometimes', 'numeric'],
            'changes.stock_movements.*.reference_id' => ['nullable', 'string', 'max:255'],
            'changes.stock_movements.*.category' => ['nullable', 'string', 'max:255'],
            'changes.stock_movements.*.note' => ['nullable', 'string'],
            'changes.stock_movements.*.sale_sync_id' => ['nullable', 'uuid'],
            'changes.stock_movements.*.occurred_at' => ['required', 'date'],

            // Tombstone deletions (non-destructive deactivation)
            'changes.deletions' => ['sometimes', 'array', 'max:100'],
            'changes.deletions.*' => ['array'],
            'changes.deletions.*.entity' => ['required', 'string', 'in:categories,products,customers,expenses,promos,variant_groups,price_tiers'],
            'changes.deletions.*.sync_id' => ['required', 'uuid'],
            'changes.deletions.*.base_sync_version' => ['nullable', 'integer', 'min:1'],

            // Variant Groups
            'changes.variant_groups' => ['sometimes', 'array', 'max:100'],
            'changes.variant_groups.*' => ['array'],
            'changes.variant_groups.*.sync_id' => ['required', 'uuid'],
            'changes.variant_groups.*.base_sync_version' => ['nullable', 'integer', 'min:1'],
            'changes.variant_groups.*.name' => ['required', 'string', 'max:255'],
            'changes.variant_groups.*.selection_type' => ['sometimes', 'string', 'in:single,multiple'],
            'changes.variant_groups.*.is_required' => ['sometimes', 'boolean'],
            'changes.variant_groups.*.min_selection' => ['sometimes', 'integer', 'min:0'],
            'changes.variant_groups.*.max_selection' => ['nullable', 'integer', 'min:1'],
            'changes.variant_groups.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'changes.variant_groups.*.status' => ['sometimes', 'string', 'in:active,inactive,deleted'],
            'changes.variant_groups.*.options' => ['sometimes', 'array'],
            'changes.variant_groups.*.options.*' => ['array'],
            'changes.variant_groups.*.options.*.sync_id' => ['required', 'uuid'],
            'changes.variant_groups.*.options.*.name' => ['required', 'string', 'max:255'],
            'changes.variant_groups.*.options.*.price_adjustment' => ['sometimes', 'integer', 'min:0'],
            'changes.variant_groups.*.options.*.cost_adjustment' => ['sometimes', 'integer', 'min:0'],
            'changes.variant_groups.*.options.*.is_default' => ['sometimes', 'boolean'],
            'changes.variant_groups.*.options.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'changes.variant_groups.*.options.*.status' => ['sometimes', 'string', 'in:active,inactive,deleted'],

            // Promos (PROMO-D01)
            'changes.promos' => ['sometimes', 'array', 'max:100'],
            'changes.promos.*' => ['array'],
            'changes.promos.*.sync_id' => ['required', 'uuid'],
            'changes.promos.*.name' => ['required', 'string', 'max:120'],
            'changes.promos.*.code' => ['nullable', 'string', 'max:40'],
            'changes.promos.*.discount_type' => ['required', 'string', 'in:percent,fixed,price_override'],
            'changes.promos.*.discount_value' => ['required', 'numeric', 'min:0'],
            'changes.promos.*.scope' => ['nullable', 'string', 'in:all,product,category,customer'],
            'changes.promos.*.min_purchase' => ['nullable', 'numeric', 'min:0'],
            'changes.promos.*.max_discount' => ['nullable', 'numeric', 'min:0'],
            'changes.promos.*.weekdays' => ['nullable'],
            'changes.promos.*.starts_at' => ['nullable', 'date'],
            'changes.promos.*.ends_at' => ['nullable', 'date'],
            'changes.promos.*.start_time' => ['nullable', 'string', 'max:5'],
            'changes.promos.*.end_time' => ['nullable', 'string', 'max:5'],
            'changes.promos.*.usage_limit_total' => ['nullable', 'integer', 'min:1'],
            'changes.promos.*.usage_limit_per_customer' => ['nullable', 'integer', 'min:1'],
            'changes.promos.*.is_stackable' => ['nullable', 'boolean'],
            'changes.promos.*.status' => ['nullable', 'string', 'in:active,inactive,draft,deleted'],
            'changes.promos.*.targets' => ['nullable', 'array'],
            'changes.promos.*.base_sync_version' => ['nullable', 'integer', 'min:1'],

            // Price Tiers
            'changes.price_tiers' => ['sometimes', 'array', 'max:100'],
            'changes.price_tiers.*' => ['array'],
            'changes.price_tiers.*.sync_id' => ['required', 'uuid'],
            'changes.price_tiers.*.base_sync_version' => ['nullable', 'integer', 'min:1'],
            'changes.price_tiers.*.name' => ['required', 'string', 'max:100'],
            'changes.price_tiers.*.code' => ['nullable', 'string', 'max:50'],
            'changes.price_tiers.*.markup_type' => ['sometimes', 'string', 'in:none,percent,fixed'],
            'changes.price_tiers.*.markup_value' => ['sometimes', 'numeric', 'min:-100000000', 'max:100000000'],
            'changes.price_tiers.*.rounding_unit' => ['sometimes', 'integer', 'in:0,100,500,1000'],
            'changes.price_tiers.*.is_active' => ['sometimes', 'boolean'],
            'changes.price_tiers.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'changes.price_tiers.*.status' => ['sometimes', 'string', 'in:active,deleted'],
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $changes = $this->input('changes');
            if (is_array($changes)) {
                $allowedKeys = ['categories', 'products', 'customers', 'shifts', 'sales', 'sale_items', 'expenses', 'cash_ledger', 'stock_movements', 'promos', 'variant_groups', 'price_tiers', 'deletions'];
                $unknownKeys = array_diff(array_keys($changes), $allowedKeys);
                if (! empty($unknownKeys)) {
                    $v->errors()->add('changes', 'The changes payload contains unsupported entity types.');
                }

                if (isset($changes['products']) && is_array($changes['products'])) {
                    foreach ($changes['products'] as $idx => $prod) {
                        if (! is_array($prod)) {
                            continue;
                        }

                        $action = $prod['barcode_action'] ?? null;
                        $hasBarcode = array_key_exists('barcode', $prod);
                        $barcodeVal = $prod['barcode'] ?? null;
                        $barcodeStr = is_string($barcodeVal) ? trim($barcodeVal) : null;

                        if ($action === 'clear') {
                            if ($barcodeStr !== null && $barcodeStr !== '') {
                                $v->errors()->add("changes.products.{$idx}.barcode", "The changes.products.{$idx}.barcode field must be null when barcode_action is clear.");
                            }
                        } elseif ($action === 'set') {
                            if ($barcodeStr === null || $barcodeStr === '') {
                                $v->errors()->add("changes.products.{$idx}.barcode", "The changes.products.{$idx}.barcode field is required when barcode_action is set.");
                            } elseif (mb_strlen($barcodeVal) > 255) {
                                $v->errors()->add("changes.products.{$idx}.barcode", "The changes.products.{$idx}.barcode field must not exceed 255 characters.");
                            } elseif (preg_match('/[\x00-\x1F\x7F]/', (string) $barcodeVal)) {
                                $v->errors()->add("changes.products.{$idx}.barcode", "The changes.products.{$idx}.barcode field contains invalid control characters.");
                            }
                        } else {
                            if ($barcodeVal !== null) {
                                if (mb_strlen((string) $barcodeVal) > 255) {
                                    $v->errors()->add("changes.products.{$idx}.barcode", "The changes.products.{$idx}.barcode field must not exceed 255 characters.");
                                } elseif (preg_match('/[\x00-\x1F\x7F]/', (string) $barcodeVal)) {
                                    $v->errors()->add("changes.products.{$idx}.barcode", "The changes.products.{$idx}.barcode field contains invalid control characters.");
                                }
                            }
                        }
                    }
                }
            }
        });
    }
}
