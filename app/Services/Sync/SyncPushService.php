<?php

namespace App\Services\Sync;

use App\Models\Business;
use App\Models\CashLedger;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Expense;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\Promo;
use App\Models\PromoTarget;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePromotion;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\SyncRequest;
use App\Models\User;
use App\Models\VariantGroup;
use App\Models\VariantOption;
use App\Services\Catalog\OutletPricing;
use App\Services\Catalog\ProductCodeService;
use App\Services\Catalog\TieredPricing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SyncPushService
{
    public function __construct(
        private readonly SyncAuthorizationPolicy $authorizationPolicy,
        private readonly ProductCodeService $productCodeService = new ProductCodeService,
    ) {}

    /**
     * Process a push sync payload from mobile device.
     *
     * @param  array{user: User, business: Business, device: Device, outlet_id: int, role: string}  $context
     * @param  array<string, mixed>  $payload
     */
    public function process(array $context, array $payload): JsonResponse
    {
        $business = $context['business'];
        $device = $context['device'];
        $outletId = $context['outlet_id'];
        $requestId = (string) $payload['request_id'];
        /** @var array<string, list<array<string, mixed>>> $changes */
        $changes = $payload['changes'] ?? [];

        $violations = $this->authorizationPolicy->pushViolations($context, $payload);
        if ($violations !== []) {
            return response()->json([
                'message' => 'Sync operation is not allowed for this role.',
                'code' => 'SYNC_OPERATION_NOT_ALLOWED',
                'violations' => $violations,
            ], 403);
        }

        // The cashier-safe contract additionally re-checks stock deductions
        // inside the write transaction, after row locks, so two concurrent
        // requests can never both deduct beyond the quantity sold.
        $cashierSafe = $this->authorizationPolicy->pushMode($context['user'], $context['business'])
            === SyncAuthorizationPolicy::PUSH_MODE_CASHIER_SAFE;

        // 1. Idempotency Check
        $existingRequest = SyncRequest::where('business_id', $business->id)
            ->where('device_id', $device->id)
            ->where('request_id', $requestId)
            ->first();

        if ($existingRequest) {
            $device->update(['last_seen_at' => now()]);

            return response()->json([
                'data' => [
                    'request_id' => $requestId,
                    'duplicate' => true,
                ],
            ]);
        }

        // 2. Transactional processing of changes
        try {
            DB::transaction(function () use ($business, $outletId, $device, $requestId, $changes, $cashierSafe): void {
                $this->processCategories($business, $changes['categories'] ?? []);
                $this->processPriceTiers($business, $changes['price_tiers'] ?? []);
                $this->processVariantGroups($business, $changes['variant_groups'] ?? []);
                $this->processProducts($business, $outletId, $changes['products'] ?? []);
                $this->processCustomers($business, $changes['customers'] ?? []);
                $this->processPromos($business, $changes['promos'] ?? []);
                $this->processShifts($business, $outletId, $changes['shifts'] ?? []);
                $this->processSales($business, $outletId, $changes['sales'] ?? []);
                $this->processSaleItems($business, $outletId, $changes['sale_items'] ?? []);
                $this->processExpenses($business, $outletId, $changes['expenses'] ?? []);
                $this->processCashLedger($business, $outletId, $changes['cash_ledger'] ?? []);
                $this->processStockMovements($business, $outletId, $changes['stock_movements'] ?? [], $cashierSafe);
                $this->processDeletions($business, $outletId, $changes['deletions'] ?? []);

                SyncRequest::create([
                    'business_id' => $business->id,
                    'device_id' => $device->id,
                    'request_id' => $requestId,
                    'processed_at' => now(),
                    'payload' => $changes,
                ]);
            });
        } catch (SyncConflictException $e) {
            return response()->json([
                'message' => 'Sync conflict.',
                'code' => 'SYNC_CONFLICT',
                'conflicts' => [
                    [
                        'entity' => $e->entity,
                        'sync_id' => $e->syncId,
                        'server_sync_version' => $e->serverVersion,
                    ],
                ],
            ], 409);
        } catch (SyncDataConflictException $e) {
            return response()->json([
                'message' => 'Sync data conflict.',
                'code' => 'SYNC_DATA_CONFLICT',
            ], 409);
        } catch (SyncStateRequiredException $e) {
            return response()->json([
                'message' => 'Sync requires explicit recovery.',
                'code' => $e->stateCode,
                'state' => $e->stateCode,
                'details' => array_merge([
                    'entity' => $e->entity,
                    'sync_id' => $e->syncId,
                ], $e->details),
            ], 409);
        } catch (SyncIntegrityViolationException $e) {
            // Authoritative cashier integrity guard tripped inside the
            // transaction (for example a concurrent movement that would
            // double-deduct). Nothing was applied: the transaction rolled back.
            return response()->json([
                'message' => 'Sync operation is not allowed for this role.',
                'code' => 'SYNC_OPERATION_NOT_ALLOWED',
                'violations' => [
                    [
                        'entity' => $e->entity,
                        'operation' => 'upsert',
                        'reason' => $e->reason,
                    ],
                ],
            ], 403);
        } catch (QueryException $e) {
            // Check if duplicate request_id race occurred and was committed by concurrent request
            $duplicate = SyncRequest::where('business_id', $business->id)
                ->where('device_id', $device->id)
                ->where('request_id', $requestId)
                ->exists();

            if ($duplicate) {
                $device->update(['last_seen_at' => now()]);

                return response()->json([
                    'data' => [
                        'request_id' => $requestId,
                        'duplicate' => true,
                    ],
                ]);
            }

            $sqlState = (string) ($e->errorInfo[0] ?? '');
            $driverCode = (int) ($e->errorInfo[1] ?? 0);

            // Pure concurrency contention (deadlock, lock wait timeout, or a
            // row that changed between a snapshot read and the locking read).
            // Nothing was applied and nothing is lost: the device keeps its
            // durable outbox and retries the same request for convergence.
            if ($sqlState === '40001' || in_array($driverCode, [1213, 1205, 1020], true)) {
                return response()->json([
                    'message' => 'Transient concurrency contention; retry the same request.',
                    'code' => 'SYNC_RETRYABLE_CONFLICT',
                    'retryable' => true,
                    'request_id' => $requestId,
                ], 409);
            }

            return response()->json([
                'message' => 'Sync data conflict.',
                'code' => 'SYNC_DATA_CONFLICT',
            ], 409);
        }

        $device->update(['last_seen_at' => now()]);

        return response()->json([
            'data' => [
                'request_id' => $requestId,
                'duplicate' => false,
            ],
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function processCategories(Business $business, array $items): void
    {
        foreach ($items as $item) {
            $syncId = (string) $item['sync_id'];
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            $record = Category::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            $attributes = [
                'name' => (string) $item['name'],
                'status' => (string) ($item['status'] ?? 'active'),
            ];

            if ($record) {
                // Idempotent auto-resolution: the server already holds exactly
                // this mutation, so no version conflict needs to be raised.
                if ($this->attributesMatch($record, $attributes)) {
                    continue;
                }

                $this->validateConcurrency('categories', $record, $syncId, $baseVersion);

                $record->fill($attributes);
                $record->save();
            } else {
                $this->validateConcurrency('categories', null, $syncId, $baseVersion);

                $category = new Category($attributes);
                $category->business_id = $business->id;
                $category->sync_id = $syncId;
                $category->save();
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function processPriceTiers(Business $business, array $items): void
    {
        foreach ($items as $item) {
            $syncId = (string) $item['sync_id'];
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            $record = PriceTier::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            $markupType = (string) ($item['markup_type'] ?? PriceTier::MARKUP_NONE);
            $markupValue = $markupType === PriceTier::MARKUP_NONE
                ? '0.00'
                : number_format((float) ($item['markup_value'] ?? 0), 2, '.', '');

            $attributes = [
                'name' => trim((string) $item['name']),
                'code' => isset($item['code']) && $item['code'] !== '' ? (string) $item['code'] : null,
                'markup_type' => $markupType,
                'markup_value' => $markupValue,
                'rounding_unit' => (int) ($item['rounding_unit'] ?? 0),
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
                'sort_order' => (int) ($item['sort_order'] ?? 0),
                'status' => (string) ($item['status'] ?? PriceTier::STATUS_ACTIVE),
            ];

            if ($record instanceof PriceTier) {
                if ($this->attributesMatch($record, $attributes)) {
                    continue;
                }

                $this->validateConcurrency('price_tiers', $record, $syncId, $baseVersion);

                $record->fill($attributes);
                $record->save();
            } else {
                $this->validateConcurrency('price_tiers', null, $syncId, $baseVersion);

                $tier = new PriceTier($attributes);
                $tier->business_id = $business->id;
                $tier->sync_id = $syncId;
                $tier->save();
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function processVariantGroups(Business $business, array $items): void
    {
        foreach ($items as $item) {
            $syncId = (string) $item['sync_id'];
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            $record = VariantGroup::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            $attributes = [
                'name' => (string) $item['name'],
                'selection_type' => (string) ($item['selection_type'] ?? 'single'),
                'is_required' => (bool) ($item['is_required'] ?? true),
                'min_selection' => isset($item['min_selection']) ? (int) $item['min_selection'] : ((bool) ($item['is_required'] ?? true) ? 1 : 0),
                'max_selection' => isset($item['max_selection']) && $item['max_selection'] !== null ? (int) $item['max_selection'] : null,
                'sort_order' => isset($item['sort_order']) ? (int) $item['sort_order'] : 0,
                'status' => (string) ($item['status'] ?? 'active'),
            ];

            if ($record instanceof VariantGroup) {
                $this->validateConcurrency('variant_groups', $record, $syncId, $baseVersion);
                $record->fill($attributes);
                $record->save();
                $group = $record;
            } else {
                $this->validateConcurrency('variant_groups', null, $syncId, $baseVersion);
                $group = new VariantGroup($attributes);
                $group->business_id = $business->id;
                $group->sync_id = $syncId;
                $group->save();
            }

            // Process nested options if provided
            if (isset($item['options']) && is_array($item['options'])) {
                $optionsChanged = false;

                foreach ($item['options'] as $idx => $opt) {
                    $optSyncId = (string) $opt['sync_id'];
                    $optRecord = VariantOption::where('variant_group_id', $group->id)
                        ->where('sync_id', $optSyncId)
                        ->lockForUpdate()
                        ->first();

                    $optAttributes = [
                        'business_id' => $business->id,
                        'variant_group_id' => $group->id,
                        'name' => (string) $opt['name'],
                        'price_adjustment' => isset($opt['price_adjustment']) ? (int) $opt['price_adjustment'] : 0,
                        'cost_adjustment' => isset($opt['cost_adjustment']) ? (int) $opt['cost_adjustment'] : 0,
                        'is_default' => (bool) ($opt['is_default'] ?? false),
                        'sort_order' => isset($opt['sort_order']) ? (int) $opt['sort_order'] : ($idx + 1),
                        'status' => (string) ($opt['status'] ?? 'active'),
                    ];

                    if ($optRecord instanceof VariantOption) {
                        $optRecord->fill($optAttributes);
                        $optRecord->save();
                        if ($optRecord->wasChanged()) {
                            $optionsChanged = true;
                        }
                    } else {
                        $newOpt = new VariantOption($optAttributes);
                        $newOpt->sync_id = $optSyncId;
                        $newOpt->save();
                        $optionsChanged = true;
                    }
                }

                if ($optionsChanged && ! $group->wasRecentlyCreated && ! $group->wasChanged()) {
                    $group->sync_sequence = SyncSequence::next($business->id);
                    $group->saveQuietly();
                }
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function processProducts(Business $business, int $outletId, array $items): void
    {
        $isPrimaryOutlet = (bool) $business->outlets()->whereKey($outletId)->value('is_primary');

        foreach ($items as $item) {
            $syncId = (string) $item['sync_id'];
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            $record = Product::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            $categoryId = null;
            if (! empty($item['category_sync_id'])) {
                $categoryId = Category::where('business_id', $business->id)
                    ->where('sync_id', (string) $item['category_sync_id'])
                    ->value('id');

                if (! $categoryId) {
                    throw new SyncConflictException('products', $syncId, $record instanceof Product ? (int) $record->sync_version : 0);
                }
            }

            $semantic = $this->productSemanticFields($item);

            if ($record instanceof Product) {
                // Server delta authority: current stock is derived from accepted
                // stock movements, never from a client absolute snapshot. A
                // concurrent multi-device snapshot would otherwise be a lost
                // update (10 -> 7 -> 6 instead of 10 - 3 - 4 = 3).
                unset($semantic['stock']);
            }

            $barcodeAction = $item['barcode_action'] ?? null;
            $hasBarcode = array_key_exists('barcode', $item);
            $rawBarcode = $hasBarcode && is_string($item['barcode']) ? trim((string) $item['barcode']) : null;
            $rawBarcode = ($rawBarcode === '') ? null : $rawBarcode;

            if ($record instanceof Product) {
                if ($barcodeAction === 'clear') {
                    $finalBarcode = null;
                } elseif ($barcodeAction === 'set') {
                    $finalBarcode = $rawBarcode;
                } else {
                    // Legacy payload (no barcode_action)
                    if ($rawBarcode !== null) {
                        $finalBarcode = $rawBarcode;
                    } else {
                        // Crucial: preserve existing barcode on server for legacy mobile clients!
                        $finalBarcode = $record->barcode;
                    }
                }
            } else {
                // New product creation
                if ($barcodeAction === 'clear') {
                    throw new SyncIntegrityViolationException('products', $syncId, 'clear_on_create_not_allowed');
                } elseif ($barcodeAction === 'set' || $rawBarcode !== null) {
                    $finalBarcode = $rawBarcode;
                } else {
                    $finalBarcode = null;
                }
            }

            $sku = trim((string) $item['sku']);
            $ignoreId = $record instanceof Product ? $record->id : null;

            // Check SKU cross-conflict with other products
            $skuConflict = $this->productCodeService->checkSkuConflict($business->id, $sku, $ignoreId);
            if ($skuConflict !== null) {
                throw new SyncDataConflictException($skuConflict);
            }

            // Check barcode conflict if barcode is set
            if ($finalBarcode !== null && $finalBarcode !== '') {
                $barcodeConflict = $this->productCodeService->checkBarcodeConflict($business->id, $finalBarcode, $ignoreId);
                if ($barcodeConflict !== null) {
                    throw new SyncDataConflictException($barcodeConflict);
                }
            }

            $attributes = array_merge([
                'category_id' => $categoryId,
                'name' => (string) $item['name'],
                'sku' => $sku,
                'barcode' => $finalBarcode,
                'price' => (int) $item['price'],
                'status' => (string) ($item['status'] ?? 'active'),
            ], $semantic);

            if ($record instanceof Product) {
                $incomingPrice = (int) $item['price'];
                $incomingPromo = array_key_exists('promo_price', $semantic) ? $semantic['promo_price'] : $record->promo_price;
                $hasBranchPriceOverride = ! $isPrimaryOutlet && ($incomingPrice !== (int) $record->price || $incomingPromo !== $record->promo_price);

                // MULTI-OUTLET: a non-primary branch editing a product price from
                // POS mobile writes a branch override on `outlet_product` so the
                // master catalog price of other outlets is never overwritten.
                if ($hasBranchPriceOverride) {
                    $attributes['price'] = (int) $record->price;
                    $attributes['promo_price'] = $record->promo_price;
                }

                $masterAttributesChanged = ! $this->attributesMatch($record, $attributes);

                if ($hasBranchPriceOverride || $masterAttributesChanged) {
                    $this->validateConcurrency('products', $record, $syncId, $baseVersion);
                }

                if ($hasBranchPriceOverride) {
                    app(OutletPricing::class)->syncProductOverrides($record, [
                        $outletId => [
                            'price' => $incomingPrice === (int) $record->price ? null : $incomingPrice,
                            'promo_price' => $incomingPromo,
                            'is_available' => ($attributes['status'] ?? 'active') === 'active',
                        ],
                    ]);
                }

                if ($masterAttributesChanged) {
                    $record->fill($attributes);
                    $record->save();
                }

                $targetProduct = $record;
            } else {
                $this->validateConcurrency('products', null, $syncId, $baseVersion);

                $product = new Product($attributes);
                $product->business_id = $business->id;
                $product->sync_id = $syncId;
                $product->save();

                $targetProduct = $product;
            }

            if (array_key_exists('variant_group_sync_ids', $item) && is_array($item['variant_group_sync_ids']) && $targetProduct instanceof Product) {
                $vgIds = VariantGroup::where('business_id', $business->id)
                    ->whereIn('sync_id', $item['variant_group_sync_ids'])
                    ->pluck('id')
                    ->all();
                $targetProduct->variantGroups()->sync($vgIds);
            }

            if (array_key_exists('tier_prices', $item) && is_array($item['tier_prices'])) {
                $syncIds = array_values(array_unique(array_filter(array_map(
                    static fn ($tp) => is_array($tp) ? (string) ($tp['price_tier_sync_id'] ?? '') : '',
                    $item['tier_prices']
                ))));
                if ($syncIds !== []) {
                    $tierMap = PriceTier::where('business_id', $business->id)
                        ->whereIn('sync_id', $syncIds)
                        ->pluck('id', 'sync_id');
                    $byTierId = [];
                    foreach ($item['tier_prices'] as $tp) {
                        if (! is_array($tp)) {
                            continue;
                        }
                        $tSyncId = (string) ($tp['price_tier_sync_id'] ?? '');
                        if (isset($tierMap[$tSyncId])) {
                            $byTierId[(int) $tierMap[$tSyncId]] = $tp['price'] ?? null;
                        }
                    }
                    if ($byTierId !== []) {
                        app(TieredPricing::class)->syncProductTierPrices($targetProduct, $byTierId);
                    }
                }
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function processCustomers(Business $business, array $items): void
    {
        foreach ($items as $item) {
            $syncId = (string) $item['sync_id'];
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            $record = Customer::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            $attributes = [
                'name' => (string) $item['name'],
                'phone' => isset($item['phone']) ? (string) $item['phone'] : null,
                'email' => isset($item['email']) ? (string) $item['email'] : null,
                'address' => isset($item['address']) ? (string) $item['address'] : null,
                'notes' => isset($item['notes']) ? (string) $item['notes'] : null,
                'status' => (string) ($item['status'] ?? 'active'),
            ];

            if ($record) {
                if ($this->attributesMatch($record, $attributes)) {
                    continue;
                }

                $this->validateConcurrency('customers', $record, $syncId, $baseVersion);

                $record->fill($attributes);
                $record->save();
            } else {
                $this->validateConcurrency('customers', null, $syncId, $baseVersion);

                $customer = new Customer($attributes);
                $customer->business_id = $business->id;
                $customer->sync_id = $syncId;
                $customer->save();
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function processShifts(Business $business, int $outletId, array $items): void
    {
        foreach ($items as $item) {
            $syncId = (string) $item['sync_id'];
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            $record = Shift::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            $attributes = [
                'shift_number' => (string) $item['shift_number'],
                'status' => (string) ($item['status'] ?? 'open'),
                'opening_cash' => (int) ($item['opening_cash'] ?? 0),
                'closing_cash' => isset($item['closing_cash']) ? (int) $item['closing_cash'] : null,
                'opened_at' => $this->parseSyncTimestamp($item['opened_at']),
                'closed_at' => isset($item['closed_at']) ? $this->parseSyncTimestamp($item['closed_at']) : null,
                'notes' => isset($item['notes']) ? (string) $item['notes'] : null,
            ];

            if ($record) {
                if ($this->attributesMatch($record, $attributes)) {
                    continue;
                }

                $this->validateConcurrency('shifts', $record, $syncId, $baseVersion, $outletId);

                $record->fill($attributes);
                $record->save();
            } else {
                $this->validateConcurrency('shifts', null, $syncId, $baseVersion, $outletId);

                $shift = new Shift($attributes);
                $shift->business_id = $business->id;
                $shift->outlet_id = $outletId;
                $shift->sync_id = $syncId;
                $shift->save();
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function processSales(Business $business, int $outletId, array $items): void
    {
        foreach ($items as $item) {
            $syncId = (string) $item['sync_id'];
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            $record = Sale::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            $customerId = null;
            if (! empty($item['customer_sync_id'])) {
                $customerId = Customer::where('business_id', $business->id)
                    ->where('sync_id', (string) $item['customer_sync_id'])
                    ->value('id');

                if (! $customerId) {
                    throw new SyncConflictException('sales', $syncId, $record instanceof Sale ? (int) $record->sync_version : 0);
                }
            }

            $shiftId = null;
            if (! empty($item['shift_sync_id'])) {
                $shiftId = Shift::where('business_id', $business->id)
                    ->where('outlet_id', $outletId)
                    ->where('sync_id', (string) $item['shift_sync_id'])
                    ->value('id');

                if (! $shiftId) {
                    // Fallback to active open shift for this outlet
                    $shiftId = Shift::where('business_id', $business->id)
                        ->where('outlet_id', $outletId)
                        ->where('status', 'open')
                        ->latest('opened_at')
                        ->value('id');
                }
            }

            $payment = $this->salePaymentFields($item);
            $snapshots = $this->saleSnapshotFields($item, $customerId);

            $rawStatus = (string) ($item['status'] ?? 'completed');
            $saleStatus = in_array(strtolower($rawStatus), ['paid', 'lunas', 'completed', 'siap', 'selesai'], true)
                ? 'completed'
                : (in_array(strtolower($rawStatus), ['cancelled', 'canceled', 'batal', 'dibatalkan'], true) ? 'cancelled' : $rawStatus);

            $priceTierId = null;
            $priceTierName = isset($item['price_tier_name']) && trim((string) $item['price_tier_name']) !== ''
                ? trim((string) $item['price_tier_name'])
                : null;
            if (! empty($item['price_tier_sync_id'])) {
                /** @var PriceTier|null $resolvedTier */
                $resolvedTier = PriceTier::where('business_id', $business->id)
                    ->where('sync_id', (string) $item['price_tier_sync_id'])
                    ->first();
                if ($resolvedTier instanceof PriceTier) {
                    $priceTierId = (int) $resolvedTier->id;
                    $priceTierName = $priceTierName ?? (string) $resolvedTier->name;
                }
            }

            $attributes = array_merge([
                'customer_id' => $customerId,
                'shift_id' => $shiftId,
                'price_tier_id' => $priceTierId,
                'price_tier_name' => $priceTierName,
                'transaction_number' => (string) $item['transaction_number'],
                'status' => $saleStatus,
                'subtotal' => (int) $item['subtotal'],
                'discount_amount' => (int) ($item['discount_amount'] ?? 0),
                'promo_sync_id' => isset($item['promo_sync_id']) && $item['promo_sync_id'] !== ''
                    ? (string) $item['promo_sync_id']
                    : null,
                'tax_amount' => (int) ($item['tax_amount'] ?? 0),
                'total_amount' => (int) $item['total_amount'],
                'sold_at' => $this->parseSyncTimestamp($item['sold_at']),
            ], $payment, $snapshots);

            $sale = null;

            if ($record instanceof Sale) {
                if ($this->attributesMatch($record, $attributes)) {
                    continue;
                }
                // Laundry lifecycle regression guard: a stale device must never
                // move an order backwards (Selesai -> Siap Diambil, and so on).
                if (array_key_exists('order_status', $attributes)) {
                    $incomingRank = $this->lifecycleRank($attributes['order_status']);
                    $serverRank = $this->lifecycleRank($record->order_status);

                    if ($incomingRank !== null && $serverRank !== null && $incomingRank < $serverRank) {
                        throw new SyncConflictException('sales', $syncId, (int) $record->sync_version);
                    }
                }

                $this->validateConcurrency('sales', $record, $syncId, $baseVersion, $outletId);

                $record->fill($attributes);
                $record->save();
            } else {
                $this->validateConcurrency('sales', null, $syncId, $baseVersion, $outletId);

                $sale = new Sale($attributes);
                $sale->business_id = $business->id;
                $sale->outlet_id = $outletId;
                $sale->sync_id = $syncId;
                $sale->save();
            }

            $savedSale = $sale instanceof Sale ? $sale : $record;

            $this->syncSalePromotion($business, $savedSale, $item);
        }
    }

    /**
     * Record promo traceability for a sale (PROMO-D01). Idempotent across
     * retries because the unique key is (business, sale, promo).
     *
     * @param  array<string, mixed>  $item
     */
    protected function syncSalePromotion(Business $business, Sale $sale, array $item): void
    {
        $promoSyncId = isset($item['promo_sync_id']) ? (string) $item['promo_sync_id'] : '';
        $discount = (int) ($item['discount_amount'] ?? 0);

        if ($promoSyncId === '' || $discount <= 0) {
            return;
        }

        $promo = Promo::where('business_id', $business->id)
            ->where('sync_id', $promoSyncId)
            ->first();

        if (! $promo instanceof Promo) {
            return;
        }

        SalePromotion::firstOrCreate(
            [
                'business_id' => $business->id,
                'sale_id' => $sale->id,
                'promo_id' => $promo->id,
            ],
            [
                'promo_sync_id' => $promoSyncId,
                'discount_amount' => $discount,
                'created_at' => now(),
            ],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function processSaleItems(Business $business, int $outletId, array $items): void
    {
        foreach ($items as $item) {
            $syncId = (string) $item['sync_id'];
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            $record = SaleItem::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            if ($record) {
                // Ensure sale belongs to device outlet
                $saleOutletId = Sale::where('id', $record->sale_id)->value('outlet_id');
                if ((int) $saleOutletId !== $outletId) {
                    throw new SyncConflictException('sale_items', $syncId, (int) $record->sync_version);
                }
            }

            $saleId = Sale::where('business_id', $business->id)
                ->where('outlet_id', $outletId)
                ->where('sync_id', (string) $item['sale_sync_id'])
                ->value('id');

            if (! $saleId) {
                throw new SyncConflictException('sale_items', $syncId, $record instanceof SaleItem ? (int) $record->sync_version : 0);
            }

            $productId = Product::where('business_id', $business->id)
                ->where('sync_id', (string) $item['product_sync_id'])
                ->value('id');

            if (! $productId && ! empty($item['product_sku'])) {
                $productId = Product::where('business_id', $business->id)
                    ->where('sku', (string) $item['product_sku'])
                    ->value('id');
            }

            if (! $productId && ! empty($item['product_name'])) {
                $productId = Product::where('business_id', $business->id)
                    ->where('name', (string) $item['product_name'])
                    ->value('id');
            }

            if (! $productId) {
                throw new SyncConflictException('sale_items', $syncId, $record instanceof SaleItem ? (int) $record->sync_version : 0);
            }

            $snapshots = $this->saleItemSnapshotFields($item);

            $attributes = array_merge([
                'sale_id' => $saleId,
                'product_id' => $productId,
                'product_name' => (string) $item['product_name'],
                'product_sku' => (string) $item['product_sku'],
                'unit_price' => (int) $item['unit_price'],
                'quantity' => $item['quantity'],
                'line_total' => (int) $item['line_total'],
            ], $snapshots);

            if ($record instanceof SaleItem) {
                if ($this->attributesMatch($record, $attributes)) {
                    continue;
                }

                $this->validateConcurrency('sale_items', $record, $syncId, $baseVersion);

                $record->fill($attributes);
                $record->save();
            } else {
                $this->validateConcurrency('sale_items', null, $syncId, $baseVersion);

                $saleItem = new SaleItem($attributes);
                $saleItem->business_id = $business->id;
                $saleItem->sync_id = $syncId;
                $saleItem->save();
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function processExpenses(Business $business, int $outletId, array $items): void
    {
        foreach ($items as $item) {
            $syncId = (string) $item['sync_id'];
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            $record = Expense::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            $shiftId = null;
            if (! empty($item['shift_sync_id'])) {
                $shiftId = Shift::where('business_id', $business->id)
                    ->where('outlet_id', $outletId)
                    ->where('sync_id', (string) $item['shift_sync_id'])
                    ->value('id');

                if (! $shiftId) {
                    throw new SyncConflictException('expenses', $syncId, $record instanceof Expense ? (int) $record->sync_version : 0);
                }
            }

            $category = isset($item['category']) && $item['category'] !== ''
                ? (string) $item['category']
                : null;

            $attributes = [
                'shift_id' => $shiftId,
                'description' => (string) $item['description'],
                'amount' => (int) $item['amount'],
                'status' => (string) ($item['status'] ?? 'recorded'),
                'occurred_at' => $this->parseSyncTimestamp($item['occurred_at']),
                'notes' => isset($item['notes']) ? (string) $item['notes'] : null,
            ];

            // An absent/empty category is not a real edit: it must not clear
            // the stored value on update.
            if ($category !== null) {
                $attributes['category'] = $category;
            }

            if ($record instanceof Expense) {
                if ($this->attributesMatch($record, $attributes)) {
                    continue;
                }

                $this->validateConcurrency('expenses', $record, $syncId, $baseVersion, $outletId);

                $record->fill($attributes);
                $record->save();
            } else {
                $this->validateConcurrency('expenses', null, $syncId, $baseVersion, $outletId);

                $expense = new Expense($attributes);
                $expense->business_id = $business->id;
                $expense->outlet_id = $outletId;
                $expense->sync_id = $syncId;
                $expense->save();
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function processPromos(Business $business, array $items): void
    {
        foreach ($items as $item) {
            $syncId = (string) $item['sync_id'];
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            $record = Promo::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            $discountType = (string) ($item['discount_type'] ?? 'fixed');
            $discountValue = (int) ($item['discount_value'] ?? 0);
            if ($discountType === 'percent' && $discountValue > 0 && $discountValue <= 100) {
                $discountValue = $discountValue * 100;
            }

            $attributes = [
                'name' => trim((string) ($item['name'] ?? '')),
                'code' => ! empty($item['code']) ? trim((string) $item['code']) : null,
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'scope' => (string) ($item['scope'] ?? 'all'),
                'min_purchase' => (int) ($item['min_purchase'] ?? 0),
                'max_discount' => isset($item['max_discount']) && $item['max_discount'] !== '' ? (int) $item['max_discount'] : null,
                'weekdays' => is_array($item['weekdays'] ?? null) ? $item['weekdays'] : (is_string($item['weekdays'] ?? null) ? json_decode($item['weekdays'], true) : null),
                'starts_at' => ! empty($item['starts_at']) ? $this->parseSyncTimestamp($item['starts_at']) : null,
                'ends_at' => ! empty($item['ends_at'])
                    ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $item['ends_at'])) === 1
                        ? $this->parseSyncTimestamp($item['ends_at'])?->endOfDay()
                        : $this->parseSyncTimestamp($item['ends_at']))
                    : null,
                'start_time' => ! empty($item['start_time']) ? (string) $item['start_time'] : null,
                'end_time' => ! empty($item['end_time']) ? (string) $item['end_time'] : null,
                'usage_limit_total' => isset($item['usage_limit_total']) && $item['usage_limit_total'] !== '' ? (int) $item['usage_limit_total'] : null,
                'usage_limit_per_customer' => isset($item['usage_limit_per_customer']) && $item['usage_limit_per_customer'] !== '' ? (int) $item['usage_limit_per_customer'] : null,
                'is_stackable' => ! empty($item['is_stackable']),
                'status' => (string) ($item['status'] ?? 'active'),
            ];

            if ($record instanceof Promo) {
                $this->validateConcurrency('promos', $record, $syncId, $baseVersion);
                $record->fill($attributes);
                $record->save();
                $promo = $record;
            } else {
                $this->validateConcurrency('promos', null, $syncId, $baseVersion);
                $promo = new Promo($attributes);
                $promo->business_id = $business->id;
                $promo->sync_id = $syncId;
                $promo->save();
            }

            if (isset($item['targets']) && is_array($item['targets'])) {
                $promo->targets()->delete();
                foreach ($item['targets'] as $target) {
                    $targetType = (string) ($target['target_type'] ?? 'product');
                    $targetSyncId = (string) ($target['target_sync_id'] ?? $target['target_id'] ?? '');
                    if ($targetSyncId === '') {
                        continue;
                    }

                    $targetId = null;
                    if ($targetType === 'product') {
                        $targetId = Product::where('business_id', $business->id)
                            ->where(function ($q) use ($targetSyncId) {
                                $q->where('sync_id', $targetSyncId)->orWhere('id', $targetSyncId);
                            })->value('id');
                    } elseif ($targetType === 'category') {
                        $targetId = Category::where('business_id', $business->id)
                            ->where(function ($q) use ($targetSyncId) {
                                $q->where('sync_id', $targetSyncId)->orWhere('name', $targetSyncId);
                            })->value('id');
                    } elseif ($targetType === 'customer') {
                        $targetId = Customer::where('business_id', $business->id)
                            ->where('sync_id', $targetSyncId)->value('id');
                    }

                    if ($targetId) {
                        PromoTarget::firstOrCreate([
                            'business_id' => $business->id,
                            'promo_id' => $promo->id,
                            'target_type' => $targetType,
                            'target_id' => $targetId,
                        ]);
                    }
                }
            }
        }
    }

    /**
     * Extract optional product semantic fields present in the payload.
     * Fields absent from the payload are left untouched on update.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function productSemanticFields(array $item): array
    {
        $fields = [];
        $semanticKeys = ['kind', 'cost', 'stock', 'unit', 'min_stock', 'pricing_unit', 'min_quantity', 'estimated_duration', 'promo_price'];

        foreach ($semanticKeys as $key) {
            if (array_key_exists($key, $item)) {
                if ($key === 'promo_price') {
                    $fields[$key] = ($item[$key] !== null && $item[$key] !== '') ? (int) $item[$key] : null;
                } elseif ($item[$key] !== null) {
                    $fields[$key] = $item[$key];
                }
            }
        }

        return $fields;
    }

    /**
     * Extract optional sale payment snapshot fields present in the payload.
     * Fields absent from the payload are left untouched on update.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function salePaymentFields(array $item): array
    {
        $fields = [];

        if (array_key_exists('payment_method', $item)) {
            $fields['payment_method'] = $item['payment_method'] !== null ? (string) $item['payment_method'] : null;
        }

        if (array_key_exists('payment_status', $item)) {
            $fields['payment_status'] = (string) $item['payment_status'];
        }

        if (array_key_exists('paid_at', $item) && $item['paid_at'] !== null) {
            $fields['paid_at'] = $this->parseSyncTimestamp($item['paid_at']);
        }

        foreach (['cash_received', 'change_amount'] as $key) {
            if (array_key_exists($key, $item) && $item[$key] !== null) {
                $fields[$key] = $item[$key];
            }
        }

        return $fields;
    }

    /**
     * Extract the immutable historical sale snapshot fields.
     * Fields absent from the payload are left untouched on update; the
     * customer/business snapshots are stored as-is and never recomputed.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function saleSnapshotFields(array $item, ?int $resolvedCustomerId): array
    {
        $fields = [];

        if (array_key_exists('gross_profit', $item) && $item['gross_profit'] !== null) {
            $fields['gross_profit'] = $item['gross_profit'];
        }

        if (array_key_exists('estimated_completed_at', $item)) {
            $fields['estimated_completed_at'] = $this->parseSyncTimestamp($item['estimated_completed_at']);
        }

        foreach (['order_status', 'note', 'table_number'] as $key) {
            if (array_key_exists($key, $item)) {
                $fields[$key] = $item[$key] !== null ? (string) $item[$key] : null;
            }
        }

        if (array_key_exists('customer_snapshot', $item)) {
            $fields['customer_snapshot'] = $this->normalizeCustomerSnapshot($item['customer_snapshot'], $resolvedCustomerId);
        }

        if (array_key_exists('business_snapshot', $item)) {
            $fields['business_snapshot'] = $this->normalizeBusinessSnapshot($item['business_snapshot']);
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function normalizeCustomerSnapshot(mixed $snapshot, ?int $resolvedCustomerId): ?array
    {
        if ($snapshot === null) {
            return null;
        }

        if (! is_array($snapshot)) {
            return null;
        }

        return [
            'id' => $snapshot['id'] ?? $resolvedCustomerId,
            'name' => isset($snapshot['name']) ? (string) $snapshot['name'] : '',
            'phone' => isset($snapshot['phone']) ? (string) $snapshot['phone'] : '',
            'email' => isset($snapshot['email']) ? (string) $snapshot['email'] : '',
        ];
    }

    /**
     * @return array<string, string>|null
     */
    protected function normalizeBusinessSnapshot(mixed $snapshot): ?array
    {
        if ($snapshot === null) {
            return null;
        }

        if (! is_array($snapshot)) {
            return null;
        }

        return [
            'name' => isset($snapshot['name']) ? (string) $snapshot['name'] : '',
            'outlet' => isset($snapshot['outlet']) ? (string) $snapshot['outlet'] : '',
            'phone' => isset($snapshot['phone']) ? (string) $snapshot['phone'] : '',
        ];
    }

    /**
     * Extract the historical per-item snapshot fields.
     * Fields absent from the payload are left untouched on update; historical
     * HPP is always the pushed snapshot, never recomputed from Product.cost.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function saleItemSnapshotFields(array $item): array
    {
        $fields = [];

        foreach (['cost_snapshot', 'line_cost'] as $key) {
            if (array_key_exists($key, $item) && $item[$key] !== null) {
                $fields[$key] = $item[$key];
            }
        }

        foreach (['unit', 'pricing_unit'] as $key) {
            if (array_key_exists($key, $item) && $item[$key] !== null && $item[$key] !== '') {
                $fields[$key] = (string) $item[$key];
            }
        }

        if (array_key_exists('kind', $item) && in_array($item['kind'], ['product', 'service'], true)) {
            $fields['kind'] = $item['kind'];
        }

        if (array_key_exists('variant_summary', $item) && $item['variant_summary'] !== null) {
            $fields['variant_summary'] = (string) $item['variant_summary'];
        }

        if (array_key_exists('variants_snapshot', $item) && $item['variants_snapshot'] !== null) {
            $snapshot = $item['variants_snapshot'];
            if (is_string($snapshot)) {
                $decoded = json_decode($snapshot, true);
                $snapshot = is_array($decoded) ? $decoded : null;
            }
            if (is_array($snapshot)) {
                $fields['variants_snapshot'] = $snapshot;
            }
        }

        return $fields;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function processCashLedger(Business $business, int $outletId, array $items): void
    {
        foreach ($items as $item) {
            $syncId = (string) $item['sync_id'];
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            $itemSaleSyncId = isset($item['sale_sync_id']) && $item['sale_sync_id'] !== ''
                ? (string) $item['sale_sync_id']
                : null;

            if ($itemSaleSyncId !== null) {
                // Serialize concurrent settlements of one logical order on the
                // order row itself, before any cash_ledger row lock is taken.
                Sale::where('business_id', $business->id)
                    ->where('sync_id', $itemSaleSyncId)
                    ->lockForUpdate()
                    ->first();
            }

            // Stable idempotency is the sync_id: a retry of the same request
            // replays the same sync_id through request_id dedupe or the update
            // path below, and is applied exactly once.
            $record = CashLedger::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            $shiftId = null;
            if (! empty($item['shift_sync_id'])) {
                $shiftId = Shift::where('business_id', $business->id)
                    ->where('outlet_id', $outletId)
                    ->where('sync_id', (string) $item['shift_sync_id'])
                    ->value('id');

                if (! $shiftId) {
                    throw new SyncConflictException('cash_ledger', $syncId, $record instanceof CashLedger ? (int) $record->sync_version : 0);
                }
            }

            $attributes = [
                'type' => (string) $item['type'],
                'amount' => (int) $item['amount'],
                'category' => isset($item['category']) ? (string) $item['category'] : null,
                'note' => isset($item['note']) ? (string) $item['note'] : null,
                'reference_id' => isset($item['reference_id']) ? (string) $item['reference_id'] : null,
                'sale_sync_id' => isset($item['sale_sync_id']) ? (string) $item['sale_sync_id'] : null,
                'occurred_at' => $this->parseSyncTimestamp($item['occurred_at']),
                'shift_id' => $shiftId,
            ];

            if (! empty($attributes['sale_sync_id'])) {
                $linkedSaleOutletId = Sale::where('business_id', $business->id)
                    ->where('sync_id', $attributes['sale_sync_id'])
                    ->value('outlet_id');
                if ($linkedSaleOutletId !== null && (int) $linkedSaleOutletId !== $outletId) {
                    throw new SyncConflictException('cash_ledger', $syncId, $record instanceof CashLedger ? (int) $record->sync_version : 0);
                }
            }

            if ($record instanceof CashLedger) {
                if ($this->attributesMatch($record, $attributes)) {
                    continue;
                }

                $this->validateConcurrency('cash_ledger', $record, $syncId, $baseVersion, $outletId);

                $record->fill($attributes);
                $record->save();

                continue;
            }

            // Cash exactly-once: a sale payment is deduped by its logical
            // sale/payment identity (sale_sync_id + direction), never by note,
            // reference string or timestamp. Two devices that settled the same
            // offline order therefore produce exactly one logical settlement.
            if (! empty($attributes['sale_sync_id'])) {
                $logical = CashLedger::where('business_id', $business->id)
                    ->where('sale_sync_id', $attributes['sale_sync_id'])
                    ->where('type', $attributes['type'])
                    ->lockForUpdate()
                    ->first();

                if ($logical instanceof CashLedger) {
                    // Identical logical settlement: idempotent equivalent, no
                    // new row. Note, reference string and timestamp are
                    // device-local and never part of the payment identity.
                    $sameSettlement = $this->attributesMatch($logical, [
                        'type' => $attributes['type'],
                        'amount' => $attributes['amount'],
                        'category' => $attributes['category'],
                    ]);

                    if ($sameSettlement) {
                        continue;
                    }

                    // Different amount/method for the same logical payment:
                    // a deterministic conflict, never a silent second cash row.
                    throw new SyncConflictException('cash_ledger', $syncId, (int) $logical->sync_version);
                }
            }

            $this->validateConcurrency('cash_ledger', null, $syncId, $baseVersion, $outletId);

            $entry = new CashLedger($attributes);
            $entry->business_id = $business->id;
            $entry->outlet_id = $outletId;
            $entry->sync_id = $syncId;
            $entry->save();
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  bool  $cashierSafe  enforce the cashier-safe stock contract inside
     *                             the transaction (immutable historical values
     *                             and a locked cumulative-deduction check)
     */
    protected function processStockMovements(Business $business, int $outletId, array $items, bool $cashierSafe = false): void
    {
        foreach ($items as $item) {
            $syncId = (string) $item['sync_id'];
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            // Lock the product row FIRST, as a single locking read: the
            // authoritative delta is computed from this locked stock, and no
            // snapshot read of the row may precede the lock (that would trip
            // MariaDB's "record has changed since last read" under contention).
            // Holding the lock before the movement dedupe also keeps
            // concurrent pushes for one product strictly serialized.
            $lockedProduct = Product::where('business_id', $business->id)
                ->where('sync_id', (string) $item['product_sync_id'])
                ->lockForUpdate()
                ->first();

            if (! $lockedProduct instanceof Product) {
                throw new SyncConflictException('stock_movements', $syncId, 0);
            }

            $productId = (int) $lockedProduct->id;

            // Stable idempotency is the sync_id: one sale may emit several
            // movements sharing the same business reference (one per product),
            // so the reference alone is never a uniqueness key. A retry keeps
            // the same sync_id and resolves to the same record below.
            $record = StockMovement::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            $attributes = [
                'product_id' => $productId,
                'movement_type' => (string) $item['movement_type'],
                'quantity_change' => $item['quantity_change'],
                'stock_before' => $item['stock_before'] ?? 0,
                'stock_after' => $item['stock_after'] ?? 0,
                'reference_id' => isset($item['reference_id']) ? (string) $item['reference_id'] : null,
                'category' => isset($item['category']) ? (string) $item['category'] : null,
                'note' => isset($item['note']) ? (string) $item['note'] : null,
                'sale_sync_id' => isset($item['sale_sync_id']) ? (string) $item['sale_sync_id'] : null,
                'occurred_at' => $this->parseSyncTimestamp($item['occurred_at']),
            ];

            if ($record instanceof StockMovement) {
                // Same sync_id => the delta was already applied exactly once.
                if ($this->attributesMatch($record, $attributes)) {
                    continue;
                }

                // Cashier-safe: the identity, kind and recorded stock effect of
                // an accepted movement are immutable. Only a fully identical
                // retry is acknowledged, and it never re-applies the delta.
                if ($cashierSafe && $this->cashierMovementImmutableFieldChanged($record, $attributes)) {
                    throw new SyncIntegrityViolationException('stock_movements', $syncId, 'stock_movement_immutable');
                }

                // Only the historical evidence may be updated; the current
                // stock effect is never re-applied on a retry.
                $this->validateConcurrency('stock_movements', $record, $syncId, $baseVersion);

                $record->fill($attributes);
                $record->save();

                continue;
            }

            // Cashier-safe: authoritative cumulative-deduction guard. It runs
            // AFTER the product row lock, so concurrent pushes for the same
            // product serialize here and the locking read below observes the
            // winner's committed movement. The total deduction for a
            // (sale, product) pair can never exceed the quantity actually sold,
            // even across two parallel requests using different sync_ids.
            if ($cashierSafe) {
                $this->assertCashierMovementWithinSoldQuantity(
                    $business,
                    (string) ($attributes['sale_sync_id'] ?? ''),
                    $productId,
                    (float) $attributes['quantity_change'],
                    $syncId,
                );
            }

            $this->validateConcurrency('stock_movements', null, $syncId, $baseVersion);

            // Server delta authority: the accepted mutation is quantity_change,
            // and the authoritative current stock is the locked server stock
            // plus that delta. The device stock_before/stock_after values are
            // kept as historical evidence only. A negative resulting stock is a
            // valid offline outcome (an oversold item) and is persisted as-is.
            $delta = (float) $attributes['quantity_change'];
            $serverStockBefore = (float) $lockedProduct->stock;
            $serverStockAfter = $serverStockBefore + $delta;

            $movement = new StockMovement($attributes);
            $movement->business_id = $business->id;
            $movement->outlet_id = $outletId;
            $movement->sync_id = $syncId;
            $movement->save();

            $lockedProduct->stock = (string) $serverStockAfter;
            $lockedProduct->save();
        }
    }

    /**
     * Cashier-safe: whether an existing movement would have its immutable
     * identity or recorded stock effect rewritten (product, sale, type or
     * delta). Changing any of them is rejected; only an identical retry — which
     * never re-applies the delta — is accepted.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function cashierMovementImmutableFieldChanged(StockMovement $record, array $attributes): bool
    {
        if ((int) $record->product_id !== (int) $attributes['product_id']
            || (string) $record->movement_type !== (string) $attributes['movement_type']
            || (string) ($record->sale_sync_id ?? '') !== (string) ($attributes['sale_sync_id'] ?? '')) {
            return true;
        }

        return abs((float) $record->quantity_change - (float) $attributes['quantity_change']) > 0.0001;
    }

    /**
     * Cashier-safe: reject a new movement whose accepted deduction would push
     * the total for its (sale, product) pair beyond the quantity sold.
     *
     * Must be called while the product row is locked (it is, inside
     * {@see self::processStockMovements}), so parallel pushes for the same
     * product are serialized and the locking read sees the winner's movement.
     * The sold quantity is read without a lock on purpose: sale items are
     * immutable and locking them here (after the product lock) would reverse
     * the lock order and risk a deadlock with a concurrent sale-item phase.
     */
    protected function assertCashierMovementWithinSoldQuantity(
        Business $business,
        string $saleSyncId,
        int $productId,
        float $delta,
        string $syncId
    ): void {
        if ($saleSyncId === '') {
            throw new SyncIntegrityViolationException('stock_movements', $syncId, 'stock_movement_without_sale_item');
        }

        $sold = $this->cashierSoldQuantity($business, $saleSyncId, $productId);

        if ($sold === null || $sold <= 0.0) {
            throw new SyncIntegrityViolationException('stock_movements', $syncId, 'stock_movement_without_sale_item');
        }

        $accepted = $this->cashierAcceptedMovementMagnitude($business, $saleSyncId, $productId);

        if ($accepted + abs($delta) > $sold + 0.0001) {
            throw new SyncIntegrityViolationException('stock_movements', $syncId, 'stock_movement_exceeds_sold_quantity');
        }
    }

    /**
     * Quantity sold for one (sale, product) pair, straight from the immutable
     * sale items. Null when no sale item exists.
     */
    protected function cashierSoldQuantity(Business $business, string $saleSyncId, int $productId): ?float
    {
        $saleId = Sale::where('business_id', $business->id)
            ->where('sync_id', $saleSyncId)
            ->value('id');

        if ($saleId === null) {
            return null;
        }

        $items = SaleItem::where('business_id', $business->id)
            ->where('sale_id', $saleId)
            ->where('product_id', $productId)
            ->get(['quantity']);

        if ($items->isEmpty()) {
            return null;
        }

        return (float) $items->sum('quantity');
    }

    /**
     * Total stock magnitude already committed for one (sale, product) pair.
     * Uses a locking read so it observes the latest committed movements even
     * under REPEATABLE READ. Lock order stays Product -> StockMovement, matching
     * the movement dedupe lock above.
     */
    protected function cashierAcceptedMovementMagnitude(Business $business, string $saleSyncId, int $productId): float
    {
        $movements = StockMovement::where('business_id', $business->id)
            ->where('sale_sync_id', $saleSyncId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->get(['quantity_change']);

        return (float) $movements->sum(fn (StockMovement $movement): float => abs((float) $movement->quantity_change));
    }

    /**
     * Apply non-destructive tombstone deletions for mutable master entities.
     * Rows are marked deleted/inactive, never hard-deleted, so historical
     * sales, items, cash and stock rows keep their references intact.
     * Immutable history entities are always rejected.
     *
     * @param  list<array<string, mixed>>  $items
     */
    protected function processDeletions(Business $business, int $outletId, array $items): void
    {
        $tombstoneTargets = [
            'categories' => Category::class,
            'products' => Product::class,
            'customers' => Customer::class,
            'expenses' => Expense::class,
            'promos' => Promo::class,
            'variant_groups' => VariantGroup::class,
            'price_tiers' => PriceTier::class,
        ];

        foreach ($items as $item) {
            $entity = (string) ($item['entity'] ?? '');
            $syncId = (string) ($item['sync_id'] ?? '');
            $baseVersion = isset($item['base_sync_version']) ? (int) $item['base_sync_version'] : null;

            if (! isset($tombstoneTargets[$entity])) {
                throw new SyncConflictException('deletions', $syncId !== '' ? $syncId : 'unknown', 0);
            }

            $modelClass = $tombstoneTargets[$entity];

            /** @var ?Model $record */
            $record = $modelClass::where('business_id', $business->id)
                ->where('sync_id', $syncId)
                ->lockForUpdate()
                ->first();

            // Missing record: idempotent success, nothing to tombstone.
            if (! $record) {
                continue;
            }

            // Categories, products and customers are business-wide; only
            // expenses are outlet-scoped and need the outlet isolation check.
            $expectedOutlet = $entity === 'expenses' ? $outletId : null;
            $targetStatus = $entity === 'expenses' ? 'void' : 'deleted';

            // Already tombstoned: the mutation is already fully reflected on
            // the server, so it auto-resolves instead of raising a conflict.
            if ((string) $record->getAttribute('status') === $targetStatus) {
                continue;
            }

            $this->validateConcurrency($entity, $record, $syncId, $baseVersion, $expectedOutlet);

            $record->setAttribute('status', $targetStatus);
            $record->save();
        }
    }

    /**
     * Validate optimistic concurrency version and outlet isolation.
     */
    protected function validateConcurrency(string $entity, ?Model $record, string $syncId, ?int $baseVersion, ?int $expectedOutletId = null): void
    {
        if ($record) {
            $outletId = $record->getAttribute('outlet_id');
            if ($expectedOutletId !== null && $outletId !== null && (int) $outletId !== $expectedOutletId) {
                throw new SyncConflictException($entity, $syncId, (int) $record->getAttribute('sync_version'));
            }

            $serverVersion = (int) $record->getAttribute('sync_version');
            if ($baseVersion === null || $baseVersion !== $serverVersion) {
                throw new SyncConflictException($entity, $syncId, $serverVersion);
            }
        } else {
            if ($baseVersion !== null) {
                throw new SyncConflictException($entity, $syncId, 0);
            }
        }
    }

    /**
     * Deterministic equivalent-mutation check used for safe auto-resolution.
     *
     * Returns true only when every field carried by the incoming mutation is
     * already identical on the server record: the local mutation is fully
     * reflected on the server, so it can be acknowledged without a version
     * conflict and without any further write. Genuinely different user edits
     * always return false and stay unresolved.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function attributesMatch(Model $record, array $attributes): bool
    {
        foreach ($attributes as $key => $value) {
            $current = $record->getAttribute($key);

            if ($current instanceof \DateTimeInterface && $value instanceof \DateTimeInterface) {
                if ($current->getTimestamp() !== $value->getTimestamp()) {
                    return false;
                }

                continue;
            }

            if (is_numeric($current) && is_numeric($value)) {
                if (abs((float) $current - (float) $value) > 0.0001) {
                    return false;
                }

                continue;
            }

            if (is_array($current) || is_array($value)) {
                if ($current != $value) {
                    return false;
                }

                continue;
            }

            if ((string) $current !== (string) $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * Rank a laundry order lifecycle status so a stale device can never move
     * an order backwards. Null for non-laundry sales (order_status null).
     */
    protected function lifecycleRank(mixed $status): ?int
    {
        $ranks = [
            'Masuk' => 0,
            'Diproses' => 1,
            'Siap Diambil' => 2,
            'Selesai' => 3,
        ];

        if (! is_string($status) || ! array_key_exists($status, $ranks)) {
            return null;
        }

        return $ranks[$status];
    }

    /**
     * Parse an incoming sync timestamp and align it with the application timezone.
     */
    protected function parseSyncTimestamp(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        $tz = config('app.timezone', 'Asia/Jakarta');

        return Carbon::parse((string) $value)->setTimezone($tz);
    }
}
