<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\CashierLoginCodeException;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\CashierLoginCode;
use App\Models\Outlet;
use App\Models\User;
use App\Services\Authorization\BusinessAuthorizer;
use App\Services\Devices\CashierLoginCodeService;
use App\Services\Membership\BusinessInvitationService;
use App\Services\Membership\BusinessMembershipService;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class MobileBusinessMembersController extends Controller
{
    public function __construct(
        private readonly BusinessAuthorizer $authorizer,
        private readonly CashierLoginCodeService $cashierLoginCodes,
        private readonly BusinessInvitationService $invitations,
        private readonly BusinessMembershipService $memberships,
    ) {}

    /**
     * GET /api/mobile/businesses/{business}/members
     * List business members, pending invitations, and active outlets (Owner-only).
     */
    public function index(Request $request, Business $business): JsonResponse
    {
        if ($denied = $this->authorizeOwner($request, $business)) {
            return $denied;
        }

        $outlets = $business->outlets()
            ->where('status', 'active')
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'is_primary']);

        $outletNamesById = $business->outlets()->pluck('name', 'id');

        $members = $business->users()
            ->orderByRaw("CASE WHEN business_user.role = 'owner' THEN 0 WHEN business_user.role = 'member' THEN 1 ELSE 2 END")
            ->orderBy('users.name')
            ->get()
            ->map(function (User $member) use ($outletNamesById): array {
                $pivot = $member->getRelationValue('pivot');
                $rawOutletId = $pivot instanceof Pivot
                    ? $pivot->getAttribute('outlet_id')
                    : null;
                $outletId = $rawOutletId !== null ? (int) $rawOutletId : null;
                $joinedAt = $pivot instanceof Pivot
                    ? $pivot->getAttribute('created_at')
                    : null;
                $memberRole = $pivot instanceof Pivot
                    ? (string) ($pivot->getAttribute('role') ?? Business::ROLE_MEMBER)
                    : Business::ROLE_MEMBER;

                return [
                    'id' => (int) $member->id,
                    'name' => (string) $member->name,
                    'email' => (string) $member->email,
                    'role' => $memberRole,
                    'outlet_id' => $outletId,
                    'outlet_name' => $outletId !== null ? ($outletNamesById[$outletId] ?? null) : null,
                    'email_verified' => $member->email_verified_at !== null,
                    'joined_at' => $joinedAt instanceof Carbon
                        ? $joinedAt->toIso8601String()
                        : ($joinedAt !== null ? Carbon::parse((string) $joinedAt)->toIso8601String() : null),
                ];
            })
            ->values()
            ->all();

        $invitations = BusinessInvitation::query()
            ->where('business_id', $business->id)
            ->where('status', BusinessInvitation::STATUS_PENDING)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('id')
            ->get()
            ->map(function (BusinessInvitation $inv) use ($outletNamesById): array {
                $outletId = $inv->outlet_id !== null ? (int) $inv->outlet_id : null;

                return [
                    'id' => (int) $inv->id,
                    'email' => (string) $inv->email,
                    'role' => (string) $inv->role,
                    'outlet_id' => $outletId,
                    'outlet_name' => $outletId !== null ? ($outletNamesById[$outletId] ?? null) : null,
                    'status' => (string) $inv->status,
                    'expires_at' => $inv->expires_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'members' => $members,
                'invitations' => $invitations,
                'outlets' => $outlets->map(fn (Outlet $o) => [
                    'id' => (int) $o->id,
                    'name' => (string) $o->name,
                    'is_primary' => (bool) $o->is_primary,
                ])->values()->all(),
            ],
        ]);
    }

    /**
     * POST /api/mobile/businesses/{business}/members/{user}/login-code
     * Issue a 6-character passwordless cashier login code (Owner-only).
     */
    public function issueLoginCode(Request $request, Business $business, User $user): JsonResponse
    {
        if ($denied = $this->authorizeOwner($request, $business)) {
            return $denied;
        }

        /** @var User $actor */
        $actor = $request->user();

        $member = $business->users()->where('users.id', $user->id)->first();
        if (! $member instanceof User) {
            return response()->json([
                'message' => 'Anggota tidak ditemukan pada bisnis ini.',
            ], 404);
        }

        $validated = $request->validate([
            'outlet_id' => [
                'nullable',
                'integer',
                Rule::exists('outlets', 'id')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
        ]);

        $pivotOutletId = $member->pivot->getAttribute('outlet_id');
        $outletId = $validated['outlet_id'] ?? ($pivotOutletId !== null ? (int) $pivotOutletId : null);

        if (! $outletId) {
            $outletId = $business->outlets()
                ->where('status', 'active')
                ->orderByDesc('is_primary')
                ->orderBy('id')
                ->value('id');
        }

        if (! $outletId) {
            return response()->json([
                'message' => 'Outlet aktif belum tersedia pada bisnis ini.',
            ], 422);
        }

        try {
            $result = $this->cashierLoginCodes->issue($business, $member, (int) $outletId, $actor);
            $outletName = $result['loginCode']->outlet->name ?? 'Outlet';

            return response()->json([
                'success' => true,
                'message' => 'Kode login kasir berhasil dibuat.',
                'code' => $result['code'],
                'user_id' => (int) $member->id,
                'user_name' => (string) $member->name,
                'outlet_id' => (int) $outletId,
                'outlet_name' => (string) $outletName,
                'expires_at' => $result['loginCode']->expires_at->toIso8601String(),
                'ttl_minutes' => CashierLoginCode::TTL_MINUTES,
            ]);
        } catch (CashierLoginCodeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->status);
        }
    }

    /**
     * POST /api/mobile/businesses/{business}/invitations
     * Invite a new member or cashier by email (Owner-only).
     */
    public function invite(Request $request, Business $business): JsonResponse
    {
        if ($denied = $this->authorizeOwner($request, $business)) {
            return $denied;
        }

        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', 'string', Rule::in(Business::MANAGED_ROLES)],
            'outlet_id' => [
                'nullable',
                'integer',
                Rule::exists('outlets', 'id')->where(fn ($q) => $q->where('business_id', $business->id)->where('status', 'active')),
            ],
        ]);

        $role = (string) $validated['role'];
        $outletId = isset($validated['outlet_id']) ? (int) $validated['outlet_id'] : null;

        if ($role === BusinessInvitation::ROLE_CASHIER && $outletId === null) {
            $primaryId = $business->outlets()
                ->where('status', 'active')
                ->orderByDesc('is_primary')
                ->orderBy('id')
                ->value('id');
            $outletId = $primaryId !== null ? (int) $primaryId : null;
        }

        $result = $this->invitations->invite($actor, $business, (string) $validated['email'], $role, $outletId);
        $invitation = $result['invitation'];

        return response()->json([
            'success' => true,
            'message' => 'Undangan berhasil dikirim.',
            'data' => [
                'id' => (int) $invitation->id,
                'email' => (string) $invitation->email,
                'role' => (string) $invitation->role,
                'outlet_id' => $invitation->outlet_id !== null ? (int) $invitation->outlet_id : null,
                'status' => (string) $invitation->status,
            ],
        ], 201);
    }

    /**
     * PATCH /api/mobile/businesses/{business}/members/{user}/role
     * Change member role between cashier and member (Owner-only).
     */
    public function updateRole(Request $request, Business $business, User $user): JsonResponse
    {
        if ($denied = $this->authorizeOwner($request, $business)) {
            return $denied;
        }

        /** @var User $actor */
        $actor = $request->user();

        if (! $business->users()->where('users.id', $user->id)->exists()) {
            return response()->json([
                'message' => 'Anggota tidak ditemukan pada bisnis ini.',
            ], 404);
        }

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in(Business::MANAGED_ROLES)],
            'outlet_id' => [
                'nullable',
                'integer',
                Rule::exists('outlets', 'id')->where(fn ($q) => $q->where('business_id', $business->id)->where('status', 'active')),
            ],
        ]);

        $role = (string) $validated['role'];
        $outletId = isset($validated['outlet_id']) ? (int) $validated['outlet_id'] : null;

        if ($role === Business::ROLE_CASHIER && $outletId === null) {
            $primaryId = $business->outlets()
                ->where('status', 'active')
                ->orderByDesc('is_primary')
                ->orderBy('id')
                ->value('id');
            $outletId = $primaryId !== null ? (int) $primaryId : null;
        }

        $this->memberships->changeRole($actor, $business, $user, $role, $outletId);

        return response()->json([
            'success' => true,
            'message' => 'Peran anggota diperbarui.',
        ]);
    }

    /**
     * DELETE /api/mobile/businesses/{business}/members/{user}
     * Remove a member/cashier from the business (Owner-only).
     */
    public function destroy(Request $request, Business $business, User $user): JsonResponse
    {
        if ($denied = $this->authorizeOwner($request, $business)) {
            return $denied;
        }

        /** @var User $actor */
        $actor = $request->user();

        if (! $business->users()->where('users.id', $user->id)->exists()) {
            return response()->json([
                'message' => 'Anggota tidak ditemukan pada bisnis ini.',
            ], 404);
        }

        $this->memberships->removeMember($actor, $business, $user);

        return response()->json([
            'success' => true,
            'message' => 'Anggota berhasil dihapus.',
        ]);
    }

    /**
     * Require authenticated mobile token + Owner role for the target business.
     */
    private function authorizeOwner(Request $request, Business $business): ?JsonResponse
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

        if ($role !== Business::ROLE_OWNER) {
            return response()->json([
                'message' => 'Hanya Pemilik (Owner) yang dapat mengelola pengguna & kasir.',
                'code' => $role === Business::ROLE_CASHIER ? 'FORBIDDEN_CASHIER' : 'FORBIDDEN',
            ], 403);
        }

        return null;
    }
}
