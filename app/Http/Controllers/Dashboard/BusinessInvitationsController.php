<?php

namespace App\Http\Controllers\Dashboard;

use App\Exceptions\CashierLoginCodeException;
use App\Http\Controllers\Concerns\ResolvesActiveBusiness;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\ManageBusinessInvitationRequest;
use App\Http\Requests\Dashboard\StoreBusinessInvitationRequest;
use App\Models\BusinessInvitation;
use App\Models\CashierLoginCode;
use App\Models\User;
use App\Services\Devices\CashierLoginCodeService;
use App\Services\Membership\BusinessInvitationService;
use Illuminate\Http\RedirectResponse;

/**
 * Owner-only member invitation endpoints (DASH-10B1).
 */
class BusinessInvitationsController extends Controller
{
    use ResolvesActiveBusiness;

    public function store(
        StoreBusinessInvitationRequest $request,
        BusinessInvitationService $invitations,
        CashierLoginCodeService $cashierLoginCodes,
    ): RedirectResponse {
        $business = $this->activeBusiness($request);

        /** @var User $actor */
        $actor = $request->user();

        $email = (string) ($request->validated('email') ?? '');
        $role = (string) $request->validated('role');
        $mode = (string) ($request->validated('mode') ?? 'invite');
        $outletId = $request->validated('outlet_id') ? (int) $request->validated('outlet_id') : null;

        if (($role === BusinessInvitation::ROLE_CASHIER || $mode === 'cashier_code') && $outletId === null) {
            $outletId = $business->outlets()->where('status', 'active')->where('is_primary', true)->value('id')
                ?? $business->outlets()->where('status', 'active')->value('id');
        }

        if ($mode === 'cashier_code') {
            $name = (string) $request->validated('name');

            if ($outletId === null) {
                return redirect()
                    ->route('users.index')
                    ->withErrors(['outlet_id' => 'Outlet aktif belum tersedia pada bisnis ini.']);
            }

            $newUser = $invitations->createCashierWithoutEmail($actor, $business, $name, $outletId);

            try {
                $issued = $cashierLoginCodes->issue($business, $newUser, $outletId, $actor);

                return redirect()
                    ->route('users.index')
                    ->with('status', 'Kasir '.$newUser->name.' berhasil ditambahkan. Berikan kode login 6 karakter kepada kasir.')
                    ->with('cashier_login_code', [
                        'code' => $issued['code'],
                        'user_id' => $newUser->id,
                        'user_name' => $newUser->name,
                        'outlet_id' => $outletId,
                        'outlet_name' => $issued['loginCode']->outlet?->name ?? 'Outlet',
                        'expires_at' => $issued['loginCode']->expires_at->toIso8601String(),
                        'ttl_minutes' => CashierLoginCode::TTL_MINUTES,
                        'code_url' => route('users.members.device-code', $newUser->id),
                    ]);
            } catch (CashierLoginCodeException $exception) {
                return redirect()
                    ->route('users.index')
                    ->with('status', 'Kasir '.$newUser->name.' berhasil ditambahkan. ('.$exception->getMessage().')');
            }
        }

        if ($mode === 'direct') {
            $name = (string) $request->validated('name');
            $password = (string) $request->validated('password');

            $newUser = $invitations->registerDirectly($actor, $business, $name, $email, $password, $role, $outletId);
            $roleLabel = $role === BusinessInvitation::ROLE_CASHIER ? 'Kasir' : 'Anggota';

            return redirect()
                ->route('users.index')
                ->with('status', 'Pengguna '.$newUser->name.' ('.$email.') berhasil didaftarkan langsung sebagai '.$roleLabel.'.');
        }

        $invitations->invite($actor, $business, $email, $role, $outletId);

        return redirect()
            ->route('users.index')
            ->with('status', 'Undangan untuk '.$email.' dijadwalkan dan akan dikirim melalui email.');
    }

    public function resend(
        ManageBusinessInvitationRequest $request,
        BusinessInvitation $invitation,
        BusinessInvitationService $invitations,
    ): RedirectResponse {
        $business = $this->activeBusiness($request);
        $this->ensureBelongsToBusiness($invitation, $business->id);

        /** @var User $actor */
        $actor = $request->user();

        $invitations->resend($actor, $invitation);

        return redirect()
            ->route('users.index')
            ->with('status', 'Undangan untuk '.$invitation->email.' dijadwalkan ulang dan akan dikirim melalui email.');
    }

    public function revoke(
        ManageBusinessInvitationRequest $request,
        BusinessInvitation $invitation,
        BusinessInvitationService $invitations,
    ): RedirectResponse {
        $business = $this->activeBusiness($request);
        $this->ensureBelongsToBusiness($invitation, $business->id);

        /** @var User $actor */
        $actor = $request->user();

        $invitations->revoke($actor, $invitation);

        return redirect()
            ->route('users.index')
            ->with('status', 'Undangan untuk '.$invitation->email.' dibatalkan.');
    }

    /**
     * Never act on an invitation that belongs to another tenant: behave as if
     * it does not exist so its existence is not leaked.
     */
    private function ensureBelongsToBusiness(BusinessInvitation $invitation, int $businessId): void
    {
        if ((int) $invitation->business_id !== $businessId) {
            abort(404);
        }
    }
}
