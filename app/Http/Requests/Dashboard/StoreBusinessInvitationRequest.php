<?php

namespace App\Http\Requests\Dashboard;

use App\Models\BusinessInvitation;
use App\Services\Dashboard\DashboardBusinessContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation + authorization for creating a member invitation.
 *
 * The business is resolved from the shared, session-backed active-business
 * context — never from a request parameter — so a caller cannot target another
 * tenant by forging a business id.
 */
class StoreBusinessInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        $business = app(DashboardBusinessContext::class)->current($user);

        return $business !== null && $user->can('manageInvitations', $business);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $mode = (string) $this->input('mode', 'invite');
        $isDirect = $mode === 'direct';
        $isCashierCode = $mode === 'cashier_code';

        return [
            'mode' => ['nullable', 'string', 'in:invite,direct,cashier_code'],
            'email' => [$isCashierCode ? 'nullable' : 'required', 'string', 'email', 'max:255'],
            'role' => [$isCashierCode ? 'nullable' : 'required', 'string', Rule::in(BusinessInvitation::ROLES)],
            'outlet_id' => [
                $isCashierCode ? 'required' : 'nullable',
                'integer',
                Rule::exists('outlets', 'id')->where(function ($q) {
                    $business = app(DashboardBusinessContext::class)->current($this->user());
                    if ($business) {
                        $q->where('business_id', $business->id)->where('status', 'active');
                    }
                }),
            ],
            'name' => [($isDirect || $isCashierCode) ? 'required' : 'nullable', 'string', 'max:255'],
            'password' => [$isDirect ? 'required' : 'nullable', 'string', 'min:8', 'confirmed'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $mode = $this->input('mode', 'invite');
        $email = $this->input('email');
        $defaultRole = $mode === 'cashier_code'
            ? BusinessInvitation::ROLE_CASHIER
            : BusinessInvitation::ROLE_MEMBER;

        $this->merge([
            'mode' => $mode,
            'email' => is_string($email) && trim($email) !== '' ? mb_strtolower(trim($email)) : null,
            'role' => $mode === 'cashier_code'
                ? BusinessInvitation::ROLE_CASHIER
                : $this->input('role', $defaultRole),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama pengguna/kasir wajib diisi.',
            'outlet_id.required' => 'Pilih cabang/outlet untuk kasir.',
            'password.required' => 'Kata sandi wajib diisi untuk pendaftaran langsung.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'role.in' => 'Peran undangan yang didukung adalah Anggota atau Kasir.',
        ];
    }
}
