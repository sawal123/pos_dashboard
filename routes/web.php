<?php

use App\Http\Controllers\Api\MidtransRedirectController;
use App\Http\Controllers\Auth\GoogleLoginController;
use App\Http\Controllers\Dashboard\BusinessContextController;
use App\Http\Controllers\Dashboard\BusinessInvitationsController;
use App\Http\Controllers\Dashboard\BusinessMembersController;
use App\Http\Controllers\Dashboard\BusinessSettingsController;
use App\Http\Controllers\Dashboard\CashController;
use App\Http\Controllers\Dashboard\CustomersController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\DevicesController;
use App\Http\Controllers\Dashboard\DiningTablesController;
use App\Http\Controllers\Dashboard\GuideChatController;
use App\Http\Controllers\Dashboard\LaundryOrdersController;
use App\Http\Controllers\Dashboard\OutletsController;
use App\Http\Controllers\Dashboard\PaymentMethodsController;
use App\Http\Controllers\Dashboard\PosController;
use App\Http\Controllers\Dashboard\PriceTiersController;
use App\Http\Controllers\Dashboard\ProductsController;
use App\Http\Controllers\Dashboard\PromosController;
use App\Http\Controllers\Dashboard\ReportExportController;
use App\Http\Controllers\Dashboard\ReportsController;
use App\Http\Controllers\Dashboard\ShiftsController;
use App\Http\Controllers\Dashboard\StockController;
use App\Http\Controllers\Dashboard\StockLedgerController;
use App\Http\Controllers\Dashboard\StockOpnameController;
use App\Http\Controllers\Dashboard\SubscriptionsController;
use App\Http\Controllers\Dashboard\SyncMonitoringController;
use App\Http\Controllers\Dashboard\TransactionsController;
use App\Http\Controllers\Dashboard\UsersController;
use App\Http\Controllers\Dashboard\VariantGroupController;
use App\Http\Controllers\Invitations\InvitationAcceptanceController;
use App\Http\Controllers\Platform\AuditLogsController as PlatformAuditLogsController;
use App\Http\Controllers\Platform\BusinessesController as PlatformBusinessesController;
use App\Http\Controllers\Platform\CloudBackupMonitoringController as PlatformCloudBackupMonitoringController;
use App\Http\Controllers\Platform\DashboardController as PlatformDashboardController;
use App\Http\Controllers\Platform\DevicesController as PlatformDevicesController;
use App\Http\Controllers\Platform\OperationalAlertsController as PlatformOperationalAlertsController;
use App\Http\Controllers\Platform\PaymentsController as PlatformPaymentsController;
use App\Http\Controllers\Platform\RevenueReportsController as PlatformRevenueReportsController;
use App\Http\Controllers\Platform\SettingsController as PlatformSettingsController;
use App\Http\Controllers\Platform\SubscriptionPlansController as PlatformSubscriptionPlansController;
use App\Http\Controllers\Platform\SubscriptionsController as PlatformSubscriptionsController;
use App\Http\Controllers\Platform\SyncMonitoringController as PlatformSyncMonitoringController;
use App\Http\Controllers\Platform\UsageAnalyticsController as PlatformUsageAnalyticsController;
use App\Http\Controllers\Platform\UsersController as PlatformUsersController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\SeoController;
use App\Http\Middleware\ShareDashboardBusinessContext;
use App\Models\Subscription;
use App\Services\Authorization\BusinessPermission;
use App\Services\Dashboard\DashboardBusinessContext;
use App\Services\Subscription\LandingPricingService;
use App\Services\Subscription\PremiumPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| PREM-D02A — Premium (Cloud) entitlement gates
|--------------------------------------------------------------------------
|
| The server is the authoritative source of entitlement. RBAC
| (`business.permission:*`) is evaluated FIRST and entitlement
| (`premium.access:*`) second, so an unauthorized role still receives 403 and a
| non-entitled business receives the entitlement denial.
|
| Gated: the Premium dashboard surface (monitoring/data modules, cloud sync
| monitoring and the cloud device fleet).
|
| Deliberately NOT gated — the account/billing path an expired business still
| needs: `dashboard` (subscription state + upsell shell), `subscription`
| (status, and renewal once PREM-D02B ships), `business-settings`,
| `dashboard/business-context`, and the auth/profile routes in settings.php.
| A denied browser request is redirected back to `dashboard`, so an expired
| owner is never locked out of seeing their status or renewing.
*/
Route::get('/', function (Request $request, LandingPricingService $landingPricing, DashboardBusinessContext $businessContext) {
    $user = $request->user();
    $currentBusiness = null;
    $hasCloudAccess = false;
    $activePlan = null;

    if ($user !== null) {
        $currentBusiness = $businessContext->current($user);
        if ($currentBusiness !== null) {
            $hasCloudAccess = $businessContext->hasCloudAccess($currentBusiness);
            $subscription = $currentBusiness->subscription;
            $activePlan = $hasCloudAccess ? Subscription::PLAN_CLOUD : ($subscription?->isFree() ? Subscription::PLAN_FREE : null);
        }
    }

    return view('welcome', [
        'pricingCards' => $landingPricing->cards(),
        'currentBusiness' => $currentBusiness,
        'hasCloudAccess' => $hasCloudAccess,
        'activePlan' => $activePlan,
    ]);
})->name('home');
Route::get('robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');

// Public Legal & Compliance Pages (Google Play Store requirements)
Route::view('privacy-policy', 'privacy-policy')->name('legal.privacy');
Route::view('delete-account', 'delete-account')->name('legal.delete-account');

// PWA — Progressive Web App manifest, offline fallback, and service worker routes
Route::get('manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('manifest.json', [PwaController::class, 'manifest']);
Route::get('offline', [PwaController::class, 'offline'])->name('pwa.offline');
Route::get('sw.js', [PwaController::class, 'serviceWorker'])->name('pwa.sw');

// AUTH-D04 — web session login from a Google Identity Services credential.
Route::post('auth/google', [GoogleLoginController::class, 'store'])
    ->middleware(['guest', 'throttle:10,1'])
    ->name('auth.google.login');

// Midtrans Snap browser redirects. Payment truth remains the server-to-server
// webhook at POST /api/webhooks/midtrans.
Route::get('dashboard/midtrans/finish', [MidtransRedirectController::class, 'finish'])
    ->middleware('throttle:30,1')
    ->name('midtrans.finish');
Route::get('dashboard/midtrans/failed', [MidtransRedirectController::class, 'failed'])
    ->middleware('throttle:30,1')
    ->name('midtrans.failed');

Route::middleware(['auth', 'verified', ShareDashboardBusinessContext::class])->group(function () {
    // DASH-10B2 — every dashboard route carries an explicit, server-enforced
    // permission for the *active* business. Hiding a sidebar item is never the
    // only protection. See docs/dashboard/DASH10B2_CASHIER_RBAC.md.
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->middleware('business.permission:'.BusinessPermission::DASHBOARD_VIEW)
        ->name('dashboard');
    Route::get('dashboard/recent-transactions', [DashboardController::class, 'recentTransactions'])
        ->middleware('business.permission:'.BusinessPermission::DASHBOARD_VIEW)
        ->name('dashboard.recent-transactions');

    // POS-W01 — Web Cashier Zone (Zona Kasir)
    Route::get('pos', [PosController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::POS_SELL, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('pos.index');
    Route::post('pos/switch-outlet', [PosController::class, 'switchOutlet'])
        ->middleware(['business.permission:'.BusinessPermission::POS_SELL, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('pos.switch-outlet');
    Route::post('pos/shifts/open', [PosController::class, 'openShift'])
        ->middleware(['business.permission:'.BusinessPermission::POS_SELL, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:pos-shift'])
        ->name('pos.shifts.open');
    Route::post('pos/shifts/close', [PosController::class, 'closeShift'])
        ->middleware(['business.permission:'.BusinessPermission::POS_SELL, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:pos-shift'])
        ->name('pos.shifts.close');
    Route::get('pos/shifts/{shiftId}/summary', [PosController::class, 'shiftSummary'])
        ->whereNumber('shiftId')
        ->middleware(['business.permission:'.BusinessPermission::POS_SELL, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('pos.shifts.summary');
    Route::post('pos/promo-preview', [PosController::class, 'previewPromo'])
        ->middleware(['business.permission:'.BusinessPermission::POS_SELL, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('pos.promo-preview');
    Route::post('pos/checkout', [PosController::class, 'checkout'])
        ->middleware(['business.permission:'.BusinessPermission::POS_SELL, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:pos-checkout'])
        ->name('pos.checkout');
    Route::get('pos/queue', [PosController::class, 'queue'])
        ->middleware(['business.permission:'.BusinessPermission::POS_SELL, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('pos.queue');
    Route::patch('pos/queue/{saleId}', [PosController::class, 'updateQueueOrder'])
        ->whereNumber('saleId')
        ->middleware(['business.permission:'.BusinessPermission::POS_SELL, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('pos.queue.update');
    Route::get('pos/receipt/{saleId}', [PosController::class, 'receipt'])
        ->whereNumber('saleId')
        ->middleware(['business.permission:'.BusinessPermission::POS_SELL, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('pos.receipt');

    Route::get('transactions', [TransactionsController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::TRANSACTIONS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('transactions.index');
    Route::patch('transactions/{sale}', [TransactionsController::class, 'update'])
        ->whereNumber('sale')
        ->middleware(['business.permission:'.BusinessPermission::TRANSACTIONS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('transactions.update');
    Route::get('transactions/{sale}/addable-products', [TransactionsController::class, 'addableProducts'])
        ->whereNumber('sale')
        ->middleware(['business.permission:'.BusinessPermission::POS_SELL, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('transactions.addable-products');
    Route::post('transactions/{sale}/items', [TransactionsController::class, 'addItems'])
        ->whereNumber('sale')
        ->middleware(['business.permission:'.BusinessPermission::POS_SELL, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('transactions.add-items');

    Route::get('products', [ProductsController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.index');

    // DASH-15 — owner-only catalog management (products, services, categories).
    // Reading stays on products.view; every mutation requires products.manage.
    // Specific routes are registered before the generic {productId} route.
    Route::patch('products/{productId}/status', [ProductsController::class, 'updateStatus'])
        ->whereNumber('productId')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.status.update');
    Route::patch('products/categories/{categoryId}/status', [ProductsController::class, 'updateCategoryStatus'])
        ->whereNumber('categoryId')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.categories.status.update');
    Route::post('products/categories', [ProductsController::class, 'storeCategory'])
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.categories.store');
    Route::post('products/units', [ProductsController::class, 'storeUnit'])
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.units.store');
    Route::patch('products/categories/{categoryId}', [ProductsController::class, 'updateCategory'])
        ->whereNumber('categoryId')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.categories.update');
    Route::post('products', [ProductsController::class, 'store'])
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.store');
    Route::post('products/{productId}/generate-qr', [ProductsController::class, 'generateQr'])
        ->whereNumber('productId')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.generate-qr');
    Route::post('products/{productId}/generate-barcode', [ProductsController::class, 'generateQr'])
        ->whereNumber('productId')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.generate-barcode');
    Route::get('products/{productId}/qr-preview', [ProductsController::class, 'qrPreview'])
        ->whereNumber('productId')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.qr-preview');
    Route::get('products/{productId}/qr-data', [ProductsController::class, 'qrPreview'])
        ->whereNumber('productId')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.qr-data');
    Route::get('products/{productId}/qr-download', [ProductsController::class, 'qrDownload'])
        ->whereNumber('productId')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.qr-download');
    Route::patch('products/{productId}', [ProductsController::class, 'update'])
        ->whereNumber('productId')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.update');
    Route::post('products/{productId}/apply-hpp', [ProductsController::class, 'applyHpp'])
        ->whereNumber('productId')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.apply-hpp');
    Route::post('products/variant-groups', [VariantGroupController::class, 'store'])
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.variant-groups.store');
    Route::patch('products/variant-groups/{groupId}', [VariantGroupController::class, 'update'])
        ->whereNumber('groupId')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.variant-groups.update');
    Route::delete('products/variant-groups/{groupId}', [VariantGroupController::class, 'destroy'])
        ->whereNumber('groupId')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('products.variant-groups.destroy');

    Route::get('stock', [StockController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::STOCK_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('stock.index');
    Route::get('stock/{productId}/movements', [StockController::class, 'movements'])
        ->whereNumber('productId')
        ->middleware(['business.permission:'.BusinessPermission::STOCK_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('stock.movements');

    // INV-D01 — stock ledger history and dashboard stock mutations. Reading
    // stays on stock.view; every mutation requires stock.manage. The literal
    // history routes are registered before the {productId} wildcard above.
    Route::get('stock/history', [StockLedgerController::class, 'history'])
        ->middleware(['business.permission:'.BusinessPermission::STOCK_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('stock.history');
    Route::get('stock/history/data', [StockLedgerController::class, 'historyData'])
        ->middleware(['business.permission:'.BusinessPermission::STOCK_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('stock.history.data');
    Route::post('stock/adjustments', [StockLedgerController::class, 'storeAdjustment'])
        ->middleware(['business.permission:'.BusinessPermission::STOCK_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:stock-write'])
        ->name('stock.adjustments.store');
    Route::post('stock/receipts', [StockLedgerController::class, 'storeReceipt'])
        ->middleware(['business.permission:'.BusinessPermission::STOCK_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:stock-write'])
        ->name('stock.receipts.store');

    // INV-D02 — stock opname sessions. Reading stays on stock.view; opening,
    // counting, posting and cancelling require stock.manage.
    Route::get('stock/opname', [StockOpnameController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::STOCK_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('stock.opname.index');
    Route::post('stock/opname', [StockOpnameController::class, 'store'])
        ->middleware(['business.permission:'.BusinessPermission::STOCK_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:stock-write'])
        ->name('stock.opname.store');
    Route::get('stock/opname/{opnameId}', [StockOpnameController::class, 'show'])
        ->whereNumber('opnameId')
        ->middleware(['business.permission:'.BusinessPermission::STOCK_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('stock.opname.show');
    Route::patch('stock/opname/{opnameId}/counts', [StockOpnameController::class, 'updateCounts'])
        ->whereNumber('opnameId')
        ->middleware(['business.permission:'.BusinessPermission::STOCK_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:stock-write'])
        ->name('stock.opname.counts.update');
    Route::post('stock/opname/{opnameId}/post', [StockOpnameController::class, 'post'])
        ->whereNumber('opnameId')
        ->middleware(['business.permission:'.BusinessPermission::STOCK_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:stock-write'])
        ->name('stock.opname.post');
    Route::post('stock/opname/{opnameId}/cancel', [StockOpnameController::class, 'cancel'])
        ->whereNumber('opnameId')
        ->middleware(['business.permission:'.BusinessPermission::STOCK_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:stock-write'])
        ->name('stock.opname.cancel');

    // PROMO-D01 — server-defined promos. Reading for owner + member; mutations
    // are owner-only because they change effective prices.
    Route::get('promos', [PromosController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::PROMO_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('promos.index');
    Route::post('promos', [PromosController::class, 'store'])
        ->middleware(['business.permission:'.BusinessPermission::PROMO_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:stock-write'])
        ->name('promos.store');
    Route::patch('promos/{promoId}/status', [PromosController::class, 'updateStatus'])
        ->whereNumber('promoId')
        ->middleware(['business.permission:'.BusinessPermission::PROMO_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:stock-write'])
        ->name('promos.status.update');
    Route::patch('promos/{promoId}', [PromosController::class, 'update'])
        ->whereNumber('promoId')
        ->middleware(['business.permission:'.BusinessPermission::PROMO_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:stock-write'])
        ->name('promos.update');

    Route::get('cash', [CashController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::CASH_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('cash.index');
    Route::post('cash/ledger', [CashController::class, 'storeLedger'])
        ->middleware(['business.permission:'.BusinessPermission::CASH_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('cash.ledger.store');
    Route::post('cash/ledger/{cashLedger}/reverse', [CashController::class, 'reverseLedger'])
        ->whereNumber('cashLedger')
        ->middleware(['business.permission:'.BusinessPermission::CASH_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('cash.ledger.reverse');
    Route::post('cash/expenses', [CashController::class, 'storeExpense'])
        ->middleware(['business.permission:'.BusinessPermission::CASH_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('cash.expenses.store');
    Route::post('cash/expenses/{expense}/void', [CashController::class, 'voidExpense'])
        ->whereNumber('expense')
        ->middleware(['business.permission:'.BusinessPermission::CASH_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('cash.expenses.void');

    Route::get('shifts', [ShiftsController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::SHIFTS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('shifts.index');
    Route::get('shifts/{shiftId}/detail', [ShiftsController::class, 'detail'])
        ->whereNumber('shiftId')
        ->middleware(['business.permission:'.BusinessPermission::SHIFTS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('shifts.detail');

    Route::get('customers', [CustomersController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::CUSTOMERS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('customers.index');
    Route::get('customers/{customerId}/detail', [CustomersController::class, 'detail'])
        ->whereNumber('customerId')
        ->middleware(['business.permission:'.BusinessPermission::CUSTOMERS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('customers.detail');

    Route::get('laundry-orders', [LaundryOrdersController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::LAUNDRY_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('laundry-orders.index');
    Route::get('laundry-orders/{saleId}/detail', [LaundryOrdersController::class, 'detail'])
        ->whereNumber('saleId')
        ->middleware(['business.permission:'.BusinessPermission::LAUNDRY_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('laundry-orders.detail');

    Route::get('outlets', [OutletsController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::OUTLETS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('outlets.index');
    Route::post('outlets', [OutletsController::class, 'store'])
        ->middleware(['business.permission:'.BusinessPermission::OUTLETS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('outlets.store');
    Route::get('outlets/{outletId}/detail', [OutletsController::class, 'detail'])
        ->whereNumber('outletId')
        ->middleware(['business.permission:'.BusinessPermission::OUTLETS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('outlets.detail');
    Route::patch('outlets/{outletId}', [OutletsController::class, 'update'])
        ->whereNumber('outletId')
        ->middleware(['business.permission:'.BusinessPermission::OUTLETS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('outlets.update');
    Route::patch('outlets/{outletId}/status', [OutletsController::class, 'updateStatus'])
        ->whereNumber('outletId')
        ->middleware(['business.permission:'.BusinessPermission::OUTLETS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('outlets.status');

    // Owner-only member administration.
    Route::get('users', [UsersController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::USERS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('users.index');
    Route::get('users/{userId}/detail', [UsersController::class, 'detail'])
        ->whereNumber('userId')
        ->middleware(['business.permission:'.BusinessPermission::USERS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('users.detail');

    Route::post('users/invitations', [BusinessInvitationsController::class, 'store'])
        ->middleware(['business.permission:'.BusinessPermission::INVITATIONS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:member-invitations'])
        ->name('users.invitations.store');
    Route::post('users/invitations/{invitation}/resend', [BusinessInvitationsController::class, 'resend'])
        ->middleware(['business.permission:'.BusinessPermission::INVITATIONS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:member-invitation-resend'])
        ->name('users.invitations.resend');
    Route::post('users/invitations/{invitation}/revoke', [BusinessInvitationsController::class, 'revoke'])
        ->middleware(['business.permission:'.BusinessPermission::INVITATIONS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:member-invitation-revoke'])
        ->name('users.invitations.revoke');
    Route::delete('users/members/{userId}', [BusinessMembersController::class, 'destroy'])
        ->whereNumber('userId')
        ->middleware(['business.permission:'.BusinessPermission::MEMBERS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:member-removal'])
        ->name('users.members.destroy');

    // DASH-10B2 — owner-only role change (member <-> cashier).
    Route::patch('users/members/{userId}/role', [BusinessMembersController::class, 'updateRole'])
        ->whereNumber('userId')
        ->middleware(['business.permission:'.BusinessPermission::ROLES_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD, 'throttle:member-role-update'])
        ->name('users.members.role.update');

    // PAIR-02 — generate 4-digit device verification code directly for a cashier
    Route::post('users/members/{userId}/device-code', [UsersController::class, 'generateDeviceCode'])
        ->whereNumber('userId')
        ->middleware(['business.permission:'.BusinessPermission::MEMBERS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('users.members.device-code');

    Route::get('reports', [ReportsController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::REPORTS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('reports.index');

    // DASH-13 — report exports. Same reports.view permission as the page, so a
    // cashier (which has no reports.view) cannot download reports.
    Route::get('reports/export/csv', [ReportExportController::class, 'csv'])
        ->middleware(['business.permission:'.BusinessPermission::REPORTS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('reports.export.csv');
    Route::get('reports/export/xlsx', [ReportExportController::class, 'xlsx'])
        ->middleware(['business.permission:'.BusinessPermission::REPORTS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('reports.export.xlsx');
    Route::get('reports/export/pdf', [ReportExportController::class, 'pdf'])
        ->middleware(['business.permission:'.BusinessPermission::REPORTS_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('reports.export.pdf');

    Route::get('devices', [DevicesController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::DEVICES_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_CLOUD_DEVICES])
        ->name('devices.index');

    // DASH-17 — owner-only device registration & management. Reading stays on
    // devices.view; every mutation requires devices.manage. The status route is
    // registered before the generic {deviceId} route.
    Route::patch('devices/{deviceId}/status', [DevicesController::class, 'updateStatus'])
        ->whereNumber('deviceId')
        ->middleware(['business.permission:'.BusinessPermission::DEVICES_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_CLOUD_DEVICES])
        ->name('devices.status.update');
    Route::post('devices', [DevicesController::class, 'store'])
        ->middleware(['business.permission:'.BusinessPermission::DEVICES_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_CLOUD_DEVICES])
        ->name('devices.store');
    // PAIR-01 — kode pairing kasir (4 digit, berlaku 30 menit). Owner-only;
    // kasir memakainya dari aplikasi lewat POST /api/mobile/devices/pair.
    Route::post('devices/pairing-code', [DevicesController::class, 'storePairingCode'])
        ->middleware(['business.permission:'.BusinessPermission::DEVICES_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_CLOUD_DEVICES])
        ->name('devices.pairing-code');
    Route::delete('devices/pairing-code/{codeId}', [DevicesController::class, 'destroyPairingCode'])
        ->whereNumber('codeId')
        ->middleware(['business.permission:'.BusinessPermission::DEVICES_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_CLOUD_DEVICES])
        ->name('devices.pairing-code.revoke');
    Route::patch('devices/{deviceId}', [DevicesController::class, 'update'])
        ->whereNumber('deviceId')
        ->middleware(['business.permission:'.BusinessPermission::DEVICES_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_CLOUD_DEVICES])
        ->name('devices.update');
    Route::patch('devices/limit', [DevicesController::class, 'updateDeviceLimit'])
        ->middleware(['business.permission:'.BusinessPermission::DEVICES_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_CLOUD_DEVICES])
        ->name('devices.limit.update');

    Route::get('sync', [SyncMonitoringController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::SYNC_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_CLOUD_SYNC])
        ->name('sync.index');
    Route::get('sync/{syncRequest}', [SyncMonitoringController::class, 'show'])
        ->whereNumber('syncRequest')
        ->middleware(['business.permission:'.BusinessPermission::SYNC_VIEW, 'premium.access:'.PremiumPolicy::CAPABILITY_CLOUD_SYNC])
        ->name('sync.show');

    // DASH-12A — subscription overview. Owner-only, aligned with the controller
    // authorization via the shared SUBSCRIPTION_MANAGE permission (DASH-10B2).
    // PREM-D02A — intentionally NOT entitlement-gated: this is the billing/status
    // page an expired business must still reach in order to renew.
    Route::get('subscription', [SubscriptionsController::class, 'index'])
        ->middleware('business.permission:'.BusinessPermission::SUBSCRIPTION_MANAGE)
        ->name('subscriptions.index');

    // Owner-only Midtrans checkout for the active business. Prices are resolved
    // server-side; the request never carries an amount or business id.
    Route::post('subscription/checkout', [SubscriptionsController::class, 'checkout'])
        ->middleware([
            'business.permission:'.BusinessPermission::SUBSCRIPTION_MANAGE,
            'throttle:subscription-checkout',
        ])
        ->name('subscriptions.checkout');

    Route::post('subscription/payments/{paymentId}/cancel', [SubscriptionsController::class, 'cancelPayment'])
        ->whereNumber('paymentId')
        ->middleware('business.permission:'.BusinessPermission::SUBSCRIPTION_MANAGE)
        ->name('subscriptions.payments.cancel');

    Route::post('subscription/payments/{paymentId}/sync', [SubscriptionsController::class, 'syncPayment'])
        ->whereNumber('paymentId')
        ->middleware('business.permission:'.BusinessPermission::SUBSCRIPTION_MANAGE)
        ->name('subscriptions.payments.sync');

    // DASH-14 — owner-only business profile / business type setup.
    Route::get('business-settings', [BusinessSettingsController::class, 'edit'])
        ->middleware('business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE)
        ->name('business-settings.edit');
    Route::patch('business-settings/name', [BusinessSettingsController::class, 'updateName'])
        ->middleware('business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE)
        ->name('business-settings.name.update');
    Route::patch('business-settings/business-type', [BusinessSettingsController::class, 'update'])
        ->middleware('business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE)
        ->name('business-settings.business-type.update');
    Route::patch('business-settings/tax', [BusinessSettingsController::class, 'updateTax'])
        ->middleware('business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE)
        ->name('business-settings.tax.update');
    Route::patch('business-settings/cashier-pin-shift', [BusinessSettingsController::class, 'updateCashierPinShift'])
        ->middleware('business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE)
        ->name('business-settings.cashier-pin-shift.update');
    Route::post('business-settings/receipt', [BusinessSettingsController::class, 'updateReceiptSettings'])
        ->middleware('business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE)
        ->name('business-settings.receipt.update');
    Route::patch('business-settings/device-limit', [BusinessSettingsController::class, 'updateDeviceLimit'])
        ->middleware('business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE)
        ->name('business-settings.device-limit.update');

    // DASH-TABLES — dedicated dining tables & POS table toggle management
    Route::get('tables', [DiningTablesController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('tables.index');
    Route::patch('tables/toggle', [DiningTablesController::class, 'updateToggle'])
        ->middleware(['business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('tables.toggle');
    Route::post('tables', [DiningTablesController::class, 'store'])
        ->middleware(['business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('tables.store');
    Route::post('tables/bulk', [DiningTablesController::class, 'storeBulk'])
        ->middleware(['business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('tables.bulk');
    Route::patch('tables/{tableId}', [DiningTablesController::class, 'update'])
        ->whereNumber('tableId')
        ->middleware(['business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('tables.update');
    Route::delete('tables/{tableId}', [DiningTablesController::class, 'destroy'])
        ->whereNumber('tableId')
        ->middleware(['business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('tables.destroy');

    // DASH-PAYMENTS — master payment methods & per-outlet activation matrix
    Route::get('payment-methods', [PaymentMethodsController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('payment-methods.index');
    Route::post('payment-methods', [PaymentMethodsController::class, 'store'])
        ->middleware(['business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('payment-methods.store');
    Route::patch('payment-methods/{paymentMethod}', [PaymentMethodsController::class, 'update'])
        ->whereNumber('paymentMethod')
        ->middleware(['business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('payment-methods.update');
    Route::patch('payment-methods/{paymentMethod}/outlets/{outlet}/toggle', [PaymentMethodsController::class, 'toggleOutlet'])
        ->whereNumber('paymentMethod')
        ->whereNumber('outlet')
        ->middleware(['business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('payment-methods.toggle-outlet');
    Route::delete('payment-methods/{paymentMethod}', [PaymentMethodsController::class, 'destroy'])
        ->whereNumber('paymentMethod')
        ->middleware(['business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('payment-methods.destroy');

    // PRICE-TIERS — business-level tiered pricing / sales channels (GrabFood, GoFood, Grosir, etc.)
    Route::get('price-tiers', [PriceTiersController::class, 'index'])
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('price-tiers.index');
    Route::post('price-tiers', [PriceTiersController::class, 'store'])
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('price-tiers.store');
    Route::patch('price-tiers/{priceTier}', [PriceTiersController::class, 'update'])
        ->whereNumber('priceTier')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('price-tiers.update');
    Route::patch('price-tiers/{priceTier}/toggle', [PriceTiersController::class, 'toggleActive'])
        ->whereNumber('priceTier')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('price-tiers.toggle');
    Route::delete('price-tiers/{priceTier}', [PriceTiersController::class, 'destroy'])
        ->whereNumber('priceTier')
        ->middleware(['business.permission:'.BusinessPermission::PRODUCTS_MANAGE, 'premium.access:'.PremiumPolicy::CAPABILITY_WEB_DASHBOARD])
        ->name('price-tiers.destroy');

    // Legacy / alias table routes for backward compatibility
    Route::patch('business-settings/tables-toggle', [DiningTablesController::class, 'updateToggle'])
        ->middleware('business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE)
        ->name('business-settings.tables.toggle');
    Route::post('business-settings/tables', [DiningTablesController::class, 'store'])
        ->middleware('business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE)
        ->name('business-settings.tables.store');
    Route::delete('business-settings/tables/{tableId}', [DiningTablesController::class, 'destroy'])
        ->whereNumber('tableId')
        ->middleware('business.permission:'.BusinessPermission::BUSINESS_SETTINGS_MANAGE)
        ->name('business-settings.tables.destroy');

    Route::post('dashboard/business-context', [BusinessContextController::class, 'update'])
        ->name('dashboard.business-context.update');
    Route::post('dashboard/outlet-context', [BusinessContextController::class, 'updateOutlet'])
        ->name('dashboard.outlet-context.update');

    // CHATBOT-01 — NexaBot AI Application Guide
    Route::post('guide-chat/message', [GuideChatController::class, 'message'])
        ->middleware('throttle:guide-chat')
        ->name('guide-chat.message');
});

// DASH-10B1 — invitation acceptance. GET is public so a brand-new user can be
// routed into Fortify registration; acceptance itself requires auth + verified.
Route::get('invitations/{token}', [InvitationAcceptanceController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->name('invitations.show');

Route::post('invitations/{token}/accept', [InvitationAcceptanceController::class, 'accept'])
    ->middleware(['auth', 'verified', 'throttle:member-invitation-accept'])
    ->where('token', '[A-Za-z0-9]+')
    ->name('invitations.accept');

// ADMIN-01 & ADMIN-16 — Platform Admin foundation and Security Hardening.
// Completely decoupled from business context (ShareDashboardBusinessContext).
// Deny-by-default via EnsurePlatformAdmin (platform.admin) and EnsurePlatformAdminTwoFactor (platform.admin.2fa).
// Security and cache-control headers applied via PlatformSecurityHeaders (platform.security.headers).
Route::prefix('platform')
    ->middleware(['auth', 'verified', 'platform.admin', 'platform.admin.2fa', 'platform.security.headers'])
    ->name('platform.')
    ->group(function () {
        Route::get('/', [PlatformDashboardController::class, 'index'])->name('dashboard');
        Route::get('dashboard', [PlatformDashboardController::class, 'index'])->name('dashboard.alias');

        // ADMIN-03 — Business / Merchant Management
        Route::get('businesses', [PlatformBusinessesController::class, 'index'])->name('businesses.index');
        Route::get('businesses/{business}', [PlatformBusinessesController::class, 'show'])->name('businesses.show');
        Route::patch('businesses/{business}', [PlatformBusinessesController::class, 'update'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('businesses.update');
        Route::delete('businesses/{business}', [PlatformBusinessesController::class, 'destroy'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('businesses.destroy');
        Route::patch('businesses/{business}/status', [PlatformBusinessesController::class, 'updateStatus'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('businesses.status.update');

        // ADMIN-04 — Platform User Management
        Route::get('users', [PlatformUsersController::class, 'index'])->name('users.index');
        Route::post('users', [PlatformUsersController::class, 'store'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('users.store');
        Route::get('users/{user}/detail', [PlatformUsersController::class, 'detail'])->name('users.detail');
        Route::get('users/{user}', [PlatformUsersController::class, 'show'])->name('users.show');
        Route::patch('users/{user}', [PlatformUsersController::class, 'update'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('users.update');
        Route::post('users/{user}/verify-email', [PlatformUsersController::class, 'verifyEmail'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('users.verify-email');
        Route::delete('users/{user}', [PlatformUsersController::class, 'destroy'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('users.destroy');

        // ADMIN-05 — Subscription & Plan Management
        Route::get('subscriptions', [PlatformSubscriptionsController::class, 'index'])->name('subscriptions.index');
        Route::get('subscriptions/{subscription}', [PlatformSubscriptionsController::class, 'show'])->name('subscriptions.show');
        Route::patch('subscriptions/{subscription}', [PlatformSubscriptionsController::class, 'update'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('subscriptions.update');
        Route::delete('subscriptions/{subscription}', [PlatformSubscriptionsController::class, 'destroy'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('subscriptions.destroy');
        Route::patch('subscriptions/{subscription}/activate', [PlatformSubscriptionsController::class, 'activate'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('subscriptions.activate');
        Route::post('subscriptions/{subscription}/renew', [PlatformSubscriptionsController::class, 'renew'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('subscriptions.renew');
        Route::patch('subscriptions/{subscription}/downgrade', [PlatformSubscriptionsController::class, 'downgrade'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('subscriptions.downgrade');
        Route::patch('subscriptions/{subscription}/inactivate', [PlatformSubscriptionsController::class, 'inactivate'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('subscriptions.inactivate');

        // ADMIN-06 — Subscription Plan & Pricing Management.
        Route::get('subscription-plans', [PlatformSubscriptionPlansController::class, 'index'])->name('subscription-plans.index');
        Route::post('subscription-plans', [PlatformSubscriptionPlansController::class, 'store'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('subscription-plans.store');
        Route::get('subscription-plans/{plan}', [PlatformSubscriptionPlansController::class, 'show'])->name('subscription-plans.show');
        Route::patch('subscription-plans/{plan}', [PlatformSubscriptionPlansController::class, 'update'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('subscription-plans.update');
        Route::post('subscription-plans/{plan}/prices', [PlatformSubscriptionPlansController::class, 'storePrice'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('subscription-plans.prices.store');
        Route::patch('subscription-plans/{plan}/prices/{price}', [PlatformSubscriptionPlansController::class, 'updatePrice'])
            ->scopeBindings()
            ->middleware('throttle:platform-admin-mutations')
            ->name('subscription-plans.prices.update');

        // ADMIN-06 — Midtrans Payment Management (Operator Console)
        Route::get('payments', [PlatformPaymentsController::class, 'index'])->name('payments.index');
        Route::get('payments/{payment}', [PlatformPaymentsController::class, 'show'])->name('payments.show');
        Route::patch('payments/{payment}/status', [PlatformPaymentsController::class, 'updateStatus'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('payments.status.update');
        Route::delete('payments/{payment}', [PlatformPaymentsController::class, 'destroy'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('payments.destroy');

        // ADMIN-08 — Devices Management (Platform Device Inventory & Quota)
        Route::get('devices', [PlatformDevicesController::class, 'index'])->name('devices.index');
        Route::get('devices/{device}', [PlatformDevicesController::class, 'show'])->name('devices.show');
        Route::patch('devices/{device}', [PlatformDevicesController::class, 'update'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('devices.update');
        Route::delete('devices/{device}', [PlatformDevicesController::class, 'destroy'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('devices.destroy');
        Route::patch('devices/{device}/deactivate', [PlatformDevicesController::class, 'deactivate'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('devices.deactivate');
        Route::patch('devices/{device}/activate', [PlatformDevicesController::class, 'activate'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('devices.activate');

        // ADMIN-09 — Sync Monitoring (Global Platform Sync Observability)
        Route::get('sync', [PlatformSyncMonitoringController::class, 'index'])->name('sync.index');
        Route::get('sync/{syncRequest}', [PlatformSyncMonitoringController::class, 'show'])->name('sync.show');
        Route::patch('sync/{syncRequest}', [PlatformSyncMonitoringController::class, 'update'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('sync.update');
        Route::delete('sync/{syncRequest}', [PlatformSyncMonitoringController::class, 'destroy'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('sync.destroy');

        // ADMIN-10 — Cloud Backup Monitoring (Readiness & Observability)
        Route::get('backups', [PlatformCloudBackupMonitoringController::class, 'index'])->name('backups.index');

        // ADMIN-11 — Transactions & Usage Analytics (Global Operational Observability)
        Route::get('analytics', [PlatformUsageAnalyticsController::class, 'index'])->name('analytics.index');

        // ADMIN-12 — Revenue & Billing Reports (Platform SaaS Subscription Billing)
        Route::get('revenue', [PlatformRevenueReportsController::class, 'index'])->name('revenue.index');

        // ADMIN-13 — Platform Audit Log (Append-Only Administrative Audit Trail)
        Route::get('audit-logs', [PlatformAuditLogsController::class, 'index'])->name('audit-logs.index');
        Route::get('audit-logs/{auditLog}', [PlatformAuditLogsController::class, 'show'])->name('audit-logs.show');

        // ADMIN-14 — Notifications & Operational Alerts (Derived Read-Only Alerts)
        Route::get('alerts', [PlatformOperationalAlertsController::class, 'index'])->name('alerts.index');

        // ADMIN-15 — Platform Settings (Global Whitelisted Runtime Settings)
        Route::get('settings', [PlatformSettingsController::class, 'index'])->name('settings.index');
        Route::patch('settings/{setting}', [PlatformSettingsController::class, 'update'])
            ->middleware('throttle:platform-admin-mutations')
            ->name('settings.update');
    });

require __DIR__.'/settings.php';
