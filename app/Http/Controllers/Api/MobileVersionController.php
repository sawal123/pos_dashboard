<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileVersionController extends Controller
{
    /**
     * GET /api/mobile/version?platform=android
     * Public version / force-update metadata for POS Mobile.
     */
    public function show(Request $request): JsonResponse
    {
        $platform = strtolower(trim((string) $request->query('platform', 'android')));
        if (! in_array($platform, ['android', 'ios'], true)) {
            $platform = 'android';
        }

        /** @var array{
         *     latest_version?: string,
         *     latest_version_code?: int,
         *     min_version_code?: int,
         *     force_update?: bool,
         *     download_url?: string,
         *     release_notes?: string
         * } $cfg
         */
        $cfg = (array) config("mobile.{$platform}", config('mobile.android', []));

        return response()->json([
            'latest_version' => (string) ($cfg['latest_version'] ?? '0.0.17'),
            'latest_version_code' => (int) ($cfg['latest_version_code'] ?? 10019),
            'min_version_code' => (int) ($cfg['min_version_code'] ?? 10018),
            'force_update' => (bool) ($cfg['force_update'] ?? false),
            'download_url' => (string) ($cfg['download_url'] ?? 'https://play.google.com/store/apps/details?id=com.netkasir.app'),
            'release_notes' => (string) ($cfg['release_notes'] ?? ''),
        ]);
    }
}
