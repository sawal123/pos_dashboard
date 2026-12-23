<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\CashierLoginCodeException;
use App\Http\Controllers\Controller;
use App\Services\Auth\AuthSecurityAuditService;
use App\Services\Devices\CashierLoginCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v2/auth/cashier-code
 *
 * Passwordless cashier login + automatic device pairing using a 6-character
 * single-use code issued by the business owner in the Dashboard.
 */
final class MobileCashierCodeAuthController extends Controller
{
    public function __construct(
        private readonly CashierLoginCodeService $cashierLoginCodes,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'device_identifier' => ['required', 'string', 'min:8', 'max:100'],
            'device_name' => ['nullable', 'string', 'max:255'],
            'platform' => ['nullable', 'string', 'max:50'],
            'app_version' => ['nullable', 'string', 'max:40'],
            'device_model' => ['nullable', 'string', 'max:120'],
        ]);

        $deviceName = trim((string) ($validated['device_name'] ?? ''));
        $model = trim((string) ($validated['device_model'] ?? ''));

        try {
            $result = $this->cashierLoginCodes->redeemAndAuthenticate(
                (string) $validated['code'],
                [
                    'identifier' => (string) $validated['device_identifier'],
                    'name' => $deviceName !== '' ? $deviceName : 'Kasir Mobile',
                    'platform' => $validated['platform'] ?? null,
                    'app_version' => $validated['app_version'] ?? null,
                    'notes' => $model !== '' ? 'Model perangkat: '.$model : null,
                ],
                [
                    'ip' => $request->ip(),
                    'user_agent' => $this->truncateUserAgent($request->userAgent()),
                ],
            );
        } catch (CashierLoginCodeException $exception) {
            app(AuthSecurityAuditService::class)->record('auth.login.failed', [
                'status' => 'rejected',
                'error_category' => $exception->errorCode,
                'provider' => 'cashier_code',
                'client_platform' => 'mobile',
                'account_identifier' => 'cashier-code:'.$request->ip(),
            ]);

            return response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->errorCode,
            ], $exception->status);
        }

        $user = $result['user'];
        $device = $result['device'];

        app(AuthSecurityAuditService::class)->record('auth.login.succeeded', [
            'status' => 'authenticated',
            'provider' => 'cashier_code',
            'client_platform' => 'mobile',
            'account_identifier' => (string) $user->getAuthIdentifier(),
        ]);

        return response()->json([
            'data' => [
                'token_type' => 'Bearer',
                'token' => $result['token'],
                'expires_at' => $result['expires_at'],
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
                'business_id' => $result['business_id'],
                'outlet_id' => $result['outlet_id'],
                'device' => [
                    'id' => $device->id,
                    'identifier' => $device->identifier,
                    'business_id' => $device->business_id,
                    'outlet_id' => $device->outlet_id,
                    'status' => $device->status,
                    'name' => $device->name,
                    'platform' => $device->platform,
                    'paired_at' => $device->paired_at?->toJSON(),
                    'outlet' => [
                        'id' => $device->outlet_id,
                        'name' => $device->outlet?->name,
                    ],
                ],
            ],
        ]);
    }

    private function truncateUserAgent(?string $userAgent): ?string
    {
        if ($userAgent === null) {
            return null;
        }

        $trimmed = trim($userAgent);

        return $trimmed === '' ? null : mb_substr($trimmed, 0, 1024);
    }
}
