<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CloudBackupController;
use App\Http\Controllers\Api\EmailChangeController;
use App\Http\Controllers\Api\GoogleAccountLinkController;
use App\Http\Controllers\Api\GoogleAuthController;
use App\Http\Controllers\Api\ManualRegistrationController;
use App\Http\Controllers\Api\MidtransWebhookController;
use App\Http\Controllers\Api\MobileAuthController;
use App\Http\Controllers\Api\MobileBusinessMembersController;
use App\Http\Controllers\Api\MobileBusinessReceiptController;
use App\Http\Controllers\Api\MobileBusinessTaxController;
use App\Http\Controllers\Api\MobileCashierCodeAuthController;
use App\Http\Controllers\Api\MobileContextController;
use App\Http\Controllers\Api\MobileDeviceController;
use App\Http\Controllers\Api\MobileDevicePairingController;
use App\Http\Controllers\Api\MobilePriceTiersController;
use App\Http\Controllers\Api\MobileSubscriptionCheckoutController;
use App\Http\Controllers\Api\MobileSubscriptionPaymentsController;
use App\Http\Controllers\Api\MobileSubscriptionPlansController;
use App\Http\Controllers\Api\MobileUnitsController;
use App\Http\Controllers\Api\MobileVersionController;
use App\Http\Controllers\Api\PasswordRecoveryController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Middleware\EnsureMobileSanctumToken;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register'])
    ->middleware('throttle:6,1');

Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:6,1');

Route::post('/v2/auth/google', [GoogleAuthController::class, 'authenticate'])
    ->middleware('throttle:10,1');
Route::post('/v2/auth/login', [MobileAuthController::class, 'login'])
    ->middleware('throttle:6,1');
Route::post('/v2/auth/cashier-code', [MobileCashierCodeAuthController::class, 'login'])
    ->middleware('throttle:10,1');
Route::post('/v2/auth/2fa/verify', [MobileAuthController::class, 'verifyTwoFactor'])
    ->middleware('throttle:10,1');
Route::post('/v2/auth/password/forgot', [PasswordRecoveryController::class, 'forgot'])
    ->middleware('throttle:6,1');
Route::post('/v2/auth/password/reset', [PasswordRecoveryController::class, 'reset'])
    ->middleware('throttle:10,1');

Route::post('/v2/auth/register', [ManualRegistrationController::class, 'register'])
    ->middleware('throttle:6,1');
Route::post('/v2/auth/otp/verify', [ManualRegistrationController::class, 'verify'])
    ->middleware('throttle:30,1');
Route::post('/v2/auth/otp/resend', [ManualRegistrationController::class, 'resend'])
    ->middleware('throttle:10,1');

Route::post('/webhooks/midtrans', MidtransWebhookController::class)
    ->middleware('throttle:60,1');

// Public mobile version / force-update check (no auth required)
Route::get('/mobile/version', [MobileVersionController::class, 'show'])
    ->middleware('throttle:60,1');

Route::middleware(['auth:sanctum', EnsureMobileSanctumToken::class])->group(function () {
    Route::get('/v2/auth/me', [MobileAuthController::class, 'me']);
    Route::delete('/v2/auth/logout', [MobileAuthController::class, 'logout']);
    Route::post('/v2/auth/email/change/request', [EmailChangeController::class, 'request'])
        ->middleware('throttle:10,1');
    Route::post('/v2/auth/email/change/verify', [EmailChangeController::class, 'verify'])
        ->middleware('throttle:30,1');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/v2/auth/reauthenticate', [GoogleAccountLinkController::class, 'reauthenticate'])
        ->middleware('throttle:5,1');
    Route::post('/v2/auth/google/link', [GoogleAccountLinkController::class, 'link'])
        ->middleware('throttle:10,1');

    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::delete('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/mobile/context', [MobileContextController::class, 'context']);
    Route::patch('/mobile/businesses/{business}/tax-settings', [MobileBusinessTaxController::class, 'update']);
    Route::patch('/mobile/businesses/{business}/receipt-settings', [MobileBusinessReceiptController::class, 'update']);
    Route::get('/mobile/businesses/{business}/members', [MobileBusinessMembersController::class, 'index']);
    Route::post('/mobile/businesses/{business}/members/{user}/login-code', [MobileBusinessMembersController::class, 'issueLoginCode'])
        ->middleware('throttle:20,1');
    Route::post('/mobile/businesses/{business}/invitations', [MobileBusinessMembersController::class, 'invite'])
        ->middleware('throttle:20,1');
    Route::patch('/mobile/businesses/{business}/members/{user}/role', [MobileBusinessMembersController::class, 'updateRole']);
    Route::delete('/mobile/businesses/{business}/members/{user}', [MobileBusinessMembersController::class, 'destroy']);

    // Mobile Price Tiers CRUD & per-product overrides
    Route::get('/mobile/businesses/{business}/price-tiers', [MobilePriceTiersController::class, 'index']);
    Route::post('/mobile/businesses/{business}/price-tiers', [MobilePriceTiersController::class, 'store']);
    Route::patch('/mobile/businesses/{business}/price-tiers/{priceTier}', [MobilePriceTiersController::class, 'update'])
        ->whereNumber('priceTier');
    Route::patch('/mobile/businesses/{business}/price-tiers/{priceTier}/toggle', [MobilePriceTiersController::class, 'toggle'])
        ->whereNumber('priceTier');
    Route::delete('/mobile/businesses/{business}/price-tiers/{priceTier}', [MobilePriceTiersController::class, 'destroy'])
        ->whereNumber('priceTier');
    Route::put('/mobile/businesses/{business}/products/{product}/tier-prices', [MobilePriceTiersController::class, 'syncProductTierPrices'])
        ->whereNumber('product');
    Route::post('/mobile/devices', [MobileDeviceController::class, 'store']);
    // Kasir pairing: kode verifikasi 4 digit dari dashboard (berlaku 30 menit).
    Route::post('/mobile/devices/pair', [MobileDevicePairingController::class, 'pair'])
        ->middleware('throttle:10,1');
    Route::get('/mobile/subscription/plans', [MobileSubscriptionPlansController::class, 'index']);
    Route::post('/mobile/subscription/checkout', [MobileSubscriptionCheckoutController::class, 'store'])
        ->middleware('throttle:subscription-checkout');
    Route::get('/mobile/subscription/payments', [MobileSubscriptionPaymentsController::class, 'index']);
    Route::get('/mobile/subscription/payments/{payment}', [MobileSubscriptionPaymentsController::class, 'show']);
    Route::post('/mobile/subscription/payments/{payment}/cancel', [MobileSubscriptionPaymentsController::class, 'cancel'])->middleware('throttle:subscription-checkout');

    // PREM-D03 — private cloud backup snapshots (upload/list/detail/download).
    Route::post('/mobile/backups', [CloudBackupController::class, 'store']);
    Route::get('/mobile/backups', [CloudBackupController::class, 'index']);
    Route::get('/mobile/backups/{backup}', [CloudBackupController::class, 'show']);
    Route::get('/mobile/backups/{backup}/download', [CloudBackupController::class, 'download']);

    Route::post('/sync/push', [SyncController::class, 'push']);
    Route::get('/sync/pull', [SyncController::class, 'pull']);

    Route::get('/mobile/units', [MobileUnitsController::class, 'index']);
    Route::post('/mobile/units', [MobileUnitsController::class, 'store']);

    // INT-03 — read-only status of a previously pushed request.
    Route::get('/sync/requests/{request_id}/status', [SyncController::class, 'requestStatus'])
        ->name('api.sync.requests.status');
});
