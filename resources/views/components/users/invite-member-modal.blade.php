@props(['outlets' => collect()])

{{-- DASH-10B1 — owner-only member invitation / direct registration modal. --}}
<div
    id="inviteMemberModal"
    class="fixed inset-0 z-50 hidden"
    role="dialog"
    aria-modal="true"
    aria-labelledby="inviteMemberModalTitle"
    tabindex="-1"
>
    <div class="fixed inset-0 bg-slate-900/50 dark:bg-slate-950/70" data-close-invite-modal></div>

    <div class="fixed inset-0 flex items-center justify-center p-4">
        <div class="w-full max-w-lg rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 shadow-2xl max-h-[92vh] flex flex-col overflow-hidden animate-scale-in">
            <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-200/80 dark:border-slate-800 shrink-0">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                        <i data-lucide="user-plus" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <h2 id="inviteMemberModalTitle" class="text-base font-extrabold text-slate-900 dark:text-white">
                            Tambah Pengguna / Kasir
                        </h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Pilih metode pendaftaran langsung atau undang via email.
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    data-close-invite-modal
                    class="p-2 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-500 dark:text-slate-400 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    aria-label="Tutup formulir pendaftaran pengguna"
                >
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('users.invitations.store') }}" id="inviteMemberForm" class="p-5 space-y-4 overflow-y-auto flex-1">
                @csrf
                <input type="hidden" name="mode" id="inviteModeInput" value="{{ old('mode', 'cashier_code') }}">

                {{-- Mode Switcher Tabs --}}
                <div class="p-1 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200/80 dark:border-slate-700/80 grid grid-cols-3 gap-1 text-xs font-bold">
                    <button
                        type="button"
                        id="tabCashierCodeBtn"
                        onclick="setInviteModalMode('cashier_code')"
                        class="py-2 px-2 rounded-lg text-center transition-all flex items-center justify-center gap-1 focus:outline-none"
                    >
                        <i data-lucide="key-round" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Kasir (Kode)</span>
                    </button>
                    <button
                        type="button"
                        id="tabDirectRegisterBtn"
                        onclick="setInviteModalMode('direct')"
                        class="py-2 px-2 rounded-lg text-center transition-all flex items-center justify-center gap-1 focus:outline-none"
                    >
                        <i data-lucide="user-check" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Akun Email</span>
                    </button>
                    <button
                        type="button"
                        id="tabEmailInviteBtn"
                        onclick="setInviteModalMode('invite')"
                        class="py-2 px-2 rounded-lg text-center transition-all flex items-center justify-center gap-1 focus:outline-none"
                    >
                        <i data-lucide="mail" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Undangan</span>
                    </button>
                </div>

                {{-- Name Field (Cashier Code & Direct mode) --}}
                <div id="directNameContainer" class="space-y-1.5">
                    <label for="inviteMemberName" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Nama Lengkap / Nama Kasir
                    </label>
                    <input
                        id="inviteMemberName"
                        name="name"
                        type="text"
                        maxlength="255"
                        value="{{ old('name') }}"
                        placeholder="Contoh: Budi Santoso / Kasir 1"
                        class="w-full h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                    @error('name')
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Email Field (Direct & Invite modes only) --}}
                <div id="inviteEmailContainer" class="space-y-1.5">
                    <label for="inviteMemberEmail" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Alamat Email
                    </label>
                    <input
                        id="inviteMemberEmail"
                        name="email"
                        type="email"
                        maxlength="255"
                        value="{{ old('email') }}"
                        placeholder="nama@example.com"
                        class="w-full h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                    @error('email')
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Password & Confirmation Fields (Direct mode only) --}}
                <div id="directPasswordContainer" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <label for="inviteMemberPassword" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Kata Sandi
                        </label>
                        <input
                            id="inviteMemberPassword"
                            name="password"
                            type="password"
                            minlength="8"
                            autocomplete="new-password"
                            placeholder="Minimal 8 karakter"
                            class="w-full h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                        @error('password')
                            <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="space-y-1.5">
                        <label for="inviteMemberPasswordConfirmation" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Konfirmasi Kata Sandi
                        </label>
                        <input
                            id="inviteMemberPasswordConfirmation"
                            name="password_confirmation"
                            type="password"
                            minlength="8"
                            autocomplete="new-password"
                            placeholder="Ulangi kata sandi"
                            class="w-full h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                    </div>
                </div>

                {{-- Role Selection --}}
                <div id="inviteRoleContainer">
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">
                        Pilih Peran
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <label class="flex items-start gap-3 p-3 rounded-xl border border-slate-200 dark:border-slate-700 hover:border-indigo-500/50 dark:hover:border-indigo-500/50 cursor-pointer bg-white dark:bg-slate-950 transition-colors">
                            <input type="radio" name="role" value="member" {{ old('role', 'member') === 'member' ? 'checked' : '' }} class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                            <div>
                                <span class="block text-xs font-bold text-slate-900 dark:text-white">Anggota</span>
                                <span class="block text-[11px] text-slate-500 dark:text-slate-400 leading-tight mt-0.5">Operasional & laporan dashboard</span>
                            </div>
                        </label>
                        <label class="flex items-start gap-3 p-3 rounded-xl border border-slate-200 dark:border-slate-700 hover:border-indigo-500/50 dark:hover:border-indigo-500/50 cursor-pointer bg-white dark:bg-slate-950 transition-colors">
                            <input type="radio" name="role" value="cashier" {{ old('role') === 'cashier' ? 'checked' : '' }} class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                            <div>
                                <span class="block text-xs font-bold text-slate-900 dark:text-white">Kasir</span>
                                <span class="block text-[11px] text-slate-500 dark:text-slate-400 leading-tight mt-0.5">Akses khusus POS kasir & sinkronisasi</span>
                            </div>
                        </label>
                    </div>
                    @error('role')
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Outlet Assignment for Cashier --}}
                <div id="cashierOutletSelectContainer" class="space-y-1.5 {{ old('role') === 'cashier' ? '' : 'hidden' }}">
                    <label for="inviteMemberOutlet" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Tugaskan ke Cabang Toko <span class="text-rose-500">*</span>
                    </label>
                    <select
                        id="inviteMemberOutlet"
                        name="outlet_id"
                        class="w-full h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        @foreach($outlets as $out)
                            <option value="{{ $out->id }}" @selected(old('outlet_id') == $out->id)>
                                📍 {{ $out->name }} {{ $out->is_primary ? '(Utama)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                        Kasir hanya dapat login dan bertransaksi di cabang yang ditugaskan (tidak dapat masuk ke cabang lain).
                    </p>
                    @error('outlet_id')
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Contextual Explanation Card --}}
                <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/40 p-3">
                    <p id="inviteModalExplText" class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                        Akun langsung aktif dengan kata sandi yang Anda tentukan. Pengguna dapat langsung login ke POS Web atau POS Mobile tanpa perlu konfirmasi email.
                    </p>
                </div>

                {{-- Action Buttons --}}
                <div class="flex flex-col sm:flex-row sm:justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        data-close-invite-modal
                        class="inline-flex items-center justify-center h-10 px-4 rounded-xl border border-slate-200 dark:border-slate-700 text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        id="submitInviteBtn"
                        class="inline-flex items-center justify-center gap-2 h-10 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shadow-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 transition-colors"
                    >
                        <i data-lucide="user-check" id="submitInviteIcon" class="w-4 h-4"></i>
                        <span id="submitInviteText">Daftarkan Pengguna</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function setInviteModalMode(mode) {
        const modeInput = document.getElementById('inviteModeInput');
        const tabCashierCode = document.getElementById('tabCashierCodeBtn');
        const tabDirect = document.getElementById('tabDirectRegisterBtn');
        const tabInvite = document.getElementById('tabEmailInviteBtn');
        const directNameContainer = document.getElementById('directNameContainer');
        const emailContainer = document.getElementById('inviteEmailContainer');
        const directPasswordContainer = document.getElementById('directPasswordContainer');
        const roleContainer = document.getElementById('inviteRoleContainer');
        const outletContainer = document.getElementById('cashierOutletSelectContainer');
        const nameInput = document.getElementById('inviteMemberName');
        const emailInput = document.getElementById('inviteMemberEmail');
        const passInput = document.getElementById('inviteMemberPassword');
        const passConfInput = document.getElementById('inviteMemberPasswordConfirmation');
        const explText = document.getElementById('inviteModalExplText');
        const submitText = document.getElementById('submitInviteText');
        const submitIcon = document.getElementById('submitInviteIcon');

        if (!modeInput) return;

        modeInput.value = mode;

        const activeClasses = ['bg-white', 'dark:bg-slate-900', 'text-indigo-600', 'dark:text-indigo-400', 'shadow-xs'];
        const inactiveClasses = ['text-slate-600', 'dark:text-slate-400'];

        [
            [tabCashierCode, mode === 'cashier_code'],
            [tabDirect, mode === 'direct'],
            [tabInvite, mode === 'invite'],
        ].forEach(([el, active]) => {
            if (!el) return;
            if (active) {
                el.classList.add(...activeClasses);
                el.classList.remove(...inactiveClasses);
            } else {
                el.classList.remove(...activeClasses);
                el.classList.add(...inactiveClasses);
            }
        });

        if (mode === 'cashier_code') {
            directNameContainer?.classList.remove('hidden');
            emailContainer?.classList.add('hidden');
            directPasswordContainer?.classList.add('hidden');
            roleContainer?.classList.add('hidden');
            outletContainer?.classList.remove('hidden');

            if (nameInput) { nameInput.required = true; nameInput.disabled = false; }
            if (emailInput) { emailInput.required = false; emailInput.disabled = true; }
            if (passInput) { passInput.required = false; passInput.disabled = true; }
            if (passConfInput) { passConfInput.required = false; passConfInput.disabled = true; }

            if (explText) {
                explText.textContent = 'Kasir tidak memerlukan email atau kata sandi. Setelah dibuat, Anda langsung mendapatkan kode login 6 karakter untuk diberikan ke kasir di POS Mobile.';
            }
            if (submitText) submitText.textContent = 'Buat Kasir & Kode Login';
            if (submitIcon) submitIcon.setAttribute('data-lucide', 'key-round');
        } else if (mode === 'direct') {
            directNameContainer?.classList.remove('hidden');
            emailContainer?.classList.remove('hidden');
            directPasswordContainer?.classList.remove('hidden');
            roleContainer?.classList.remove('hidden');

            if (nameInput) { nameInput.required = true; nameInput.disabled = false; }
            if (emailInput) { emailInput.required = true; emailInput.disabled = false; }
            if (passInput) { passInput.required = true; passInput.disabled = false; }
            if (passConfInput) { passConfInput.required = true; passConfInput.disabled = false; }

            const selectedRole = document.querySelector('#inviteMemberForm input[name="role"]:checked')?.value;
            if (outletContainer) {
                outletContainer.classList.toggle('hidden', selectedRole !== 'cashier');
            }

            if (explText) {
                explText.textContent = 'Akun langsung aktif dengan email & kata sandi yang Anda tentukan. Pengguna dapat langsung login tanpa konfirmasi email.';
            }
            if (submitText) submitText.textContent = 'Daftarkan Pengguna';
            if (submitIcon) submitIcon.setAttribute('data-lucide', 'user-check');
        } else {
            directNameContainer?.classList.add('hidden');
            emailContainer?.classList.remove('hidden');
            directPasswordContainer?.classList.add('hidden');
            roleContainer?.classList.remove('hidden');

            if (nameInput) { nameInput.required = false; nameInput.disabled = true; }
            if (emailInput) { emailInput.required = true; emailInput.disabled = false; }
            if (passInput) { passInput.required = false; passInput.disabled = true; }
            if (passConfInput) { passConfInput.required = false; passConfInput.disabled = true; }

            const selectedRole = document.querySelector('#inviteMemberForm input[name="role"]:checked')?.value;
            if (outletContainer) {
                outletContainer.classList.toggle('hidden', selectedRole !== 'cashier');
            }

            if (explText) {
                explText.textContent = 'Email berisi tautan undangan akan dikirim ke calon anggota agar mereka menentukan kata sandi sendiri.';
            }
            if (submitText) submitText.textContent = 'Kirim Undangan';
            if (submitIcon) submitIcon.setAttribute('data-lucide', 'send');
        }

        if (typeof window.initIcons === 'function') {
            window.initIcons();
        }
    }

    (function() {
        const initialMode = "{{ old('mode', 'cashier_code') }}";
        setTimeout(function() {
            setInviteModalMode(initialMode);

            document.querySelectorAll('#inviteMemberForm input[name="role"]').forEach((radio) => {
                radio.addEventListener('change', (e) => {
                    const modeInput = document.getElementById('inviteModeInput');
                    if (modeInput && modeInput.value === 'cashier_code') return;
                    const outletContainer = document.getElementById('cashierOutletSelectContainer');
                    if (outletContainer) {
                        if (e.target.value === 'cashier') {
                            outletContainer.classList.remove('hidden');
                        } else {
                            outletContainer.classList.add('hidden');
                        }
                    }
                });
            });
        }, 10);
    })();
</script>
