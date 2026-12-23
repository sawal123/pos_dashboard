<x-layouts::app :title="'Pengguna & Kasir'">
    <main id="mainContent" data-users-page="true" class="p-4 md:p-6 lg:p-8 space-y-6 max-w-7xl mx-auto">
        <section class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
            <div class="space-y-1">
                <p class="text-xs font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">
                    Bisnis
                </p>
                <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">
                    Pengguna &amp; Kasir
                </h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 max-w-2xl">
                    Kelola anggota bisnis aktif: undang anggota baru, pantau status undangan, ubah peran, dan hapus anggota.
                    Halaman ini hanya dapat diakses pemilik bisnis.
                </p>
            </div>
            <button
                type="button"
                data-open-invite-modal
                class="inline-flex items-center justify-center gap-2 h-10 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold self-start focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            >
                <i data-lucide="user-plus" class="w-4 h-4"></i>
                Tambah Pengguna
            </button>
        </section>

        @if(session('status'))
            <div class="rounded-2xl border border-emerald-200/80 dark:border-emerald-900/60 bg-emerald-50 dark:bg-emerald-950/20 p-4 flex items-start gap-3" role="status">
                <i data-lucide="check-circle-2" class="w-5 h-5 shrink-0 text-emerald-600 dark:text-emerald-400"></i>
                <p class="text-sm text-emerald-800 dark:text-emerald-200">{{ session('status') }}</p>
            </div>
        @endif

        @if($errors->any())
            <div class="rounded-2xl border border-rose-200/80 dark:border-rose-900/60 bg-rose-50 dark:bg-rose-950/20 p-4 space-y-1" role="alert">
                <div class="flex items-start gap-3">
                    <i data-lucide="alert-circle" class="w-5 h-5 shrink-0 text-rose-600 dark:text-rose-400"></i>
                    <p class="text-sm font-semibold text-rose-800 dark:text-rose-200">Tindakan tidak dapat diproses.</p>
                </div>
                <ul class="pl-8 list-disc text-xs text-rose-700 dark:text-rose-300 space-y-0.5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="rounded-2xl border border-amber-200/80 dark:border-amber-900/60 bg-amber-50 dark:bg-amber-950/20 p-4 flex items-start gap-3">
            <i data-lucide="info" class="w-5 h-5 shrink-0 text-amber-600 dark:text-amber-400"></i>
            <p class="text-xs text-amber-800 dark:text-amber-200 leading-relaxed">
                Peran yang ditampilkan berasal langsung dari data keanggotaan.
                <span class="font-semibold">Pemilik</span> mengelola akun, peran, undangan, perangkat, dan langganan.
                <span class="font-semibold">Anggota</span> memiliki akses operasional penuh, termasuk laporan, tanpa hak administrasi.
                <span class="font-semibold">Kasir</span> hanya memiliki akses operasional terbatas dan tidak dapat mengakses laporan,
                pengaturan bisnis, perangkat, atau sinkronisasi.
            </p>
        </div>

        <x-users.summary-cards :summary="$summary" />

        <x-users.invitations-panel :invitations="$invitations" :invitationSummary="$invitationSummary" />

        <x-users.filter-bar :filterOptions="$filterOptions" :currentFilters="$currentFilters" />

        @if(! $hasAnyMembers)
            <x-users.empty-state mode="no-data" />
        @elseif($users->isEmpty())
            <x-users.empty-state mode="no-results" />
        @else
            <section class="space-y-4">
                <x-users.table :users="$users" />
                <x-users.mobile-cards :users="$users" />

                @if($users->hasPages())
                    <div class="pt-2">
                        {{ $users->links() }}
                    </div>
                @endif
            </section>
        @endif

        <x-users.invite-member-modal :outlets="$outlets ?? collect()" />
        <x-users.change-role-modal :role-options="$roleOptions" :outlets="$outlets ?? collect()" />
        <x-users.remove-member-modal />
        <x-users.device-code-modal :outlets="$outlets ?? collect()" />
        <x-users.detail-drawer />

        <script>
            function initUsersPage() {
                const root = document.querySelector('main[data-users-page="true"]');
                if (!root || root.dataset.usersInitialized === 'true') {
                    return;
                }
                root.dataset.usersInitialized = 'true';

                if (typeof window.__usersDrawerCleanup === 'function') {
                    window.__usersDrawerCleanup();
                    window.__usersDrawerCleanup = null;
                }

                const drawerWrapper = document.getElementById('userDrawerWrapper');
                const drawerBackdrop = document.getElementById('userDrawerBackdrop');
                const drawerPanel = document.getElementById('userDrawerPanel');
                const closeButtons = document.querySelectorAll('[data-close-user-drawer]');
                const detailButtons = document.querySelectorAll('.view-user-detail-btn');
                const loadingEl = document.getElementById('userDrawerLoading');
                const contentEl = document.getElementById('userDrawerContent');
                const errorEl = document.getElementById('userDrawerError');

                const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

                // Drawer lifecycle state is scoped per initialization so wire:navigate
                // always starts from a clean slate and never reuses stale closures.
                let isOpen = false;
                let closeTimer = null;
                let activeController = null;
                let requestToken = 0;
                let lastTriggerButton = null;

                const setText = (id, value) => {
                    const el = document.getElementById(id);
                    if (el) {
                        el.textContent = value ?? '-';
                    }
                };

                const roleBadgeClasses = (category) => {
                    if (category === 'owner') {
                        return 'bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800';
                    }
                    if (category === 'cashier') {
                        return 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800';
                    }
                    if (category === 'member') {
                        return 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700';
                    }
                    return 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800';
                };

                const verificationBadgeClasses = (verified) => verified
                    ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800'
                    : 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800';

                // Abort the in-flight request and invalidate its response token so a
                // slower response can never paint over a newer selection.
                const abortActiveRequest = () => {
                    requestToken += 1;
                    if (activeController !== null) {
                        activeController.abort();
                        activeController = null;
                    }
                };

                const focusDrawer = () => {
                    if (!drawerPanel) {
                        return;
                    }
                    const focusables = Array.from(drawerPanel.querySelectorAll(focusableSelector));
                    if (focusables.length > 0) {
                        focusables[0].focus({ preventScroll: true });
                    } else {
                        drawerPanel.focus({ preventScroll: true });
                    }
                };

                const restoreTriggerFocus = () => {
                    const target = lastTriggerButton;
                    lastTriggerButton = null;
                    if (target && typeof target.focus === 'function' && document.contains(target)) {
                        target.focus({ preventScroll: true });
                    }
                };

                const openDrawer = (triggerButton) => {
                    if (!drawerWrapper || !drawerBackdrop || !drawerPanel) {
                        return;
                    }

                    // Cancel a pending close so a quick reopen cannot be undone by
                    // the previous close animation timer.
                    if (closeTimer !== null) {
                        window.clearTimeout(closeTimer);
                        closeTimer = null;
                    }

                    isOpen = true;
                    if (triggerButton) {
                        lastTriggerButton = triggerButton;
                    }

                    drawerWrapper.classList.remove('hidden');
                    document.body.classList.add('overflow-hidden');

                    requestAnimationFrame(() => {
                        drawerBackdrop.classList.remove('opacity-0');
                        drawerPanel.classList.remove('translate-x-full');
                        focusDrawer();
                    });
                };

                const closeDrawer = () => {
                    if (!drawerWrapper || !drawerBackdrop || !drawerPanel) {
                        return;
                    }
                    if (!isOpen) {
                        return;
                    }

                    isOpen = false;

                    // Closing cancels any pending detail request so its response
                    // cannot mutate the DOM after the drawer is gone.
                    abortActiveRequest();

                    drawerBackdrop.classList.add('opacity-0');
                    drawerPanel.classList.add('translate-x-full');
                    document.body.classList.remove('overflow-hidden');

                    if (closeTimer !== null) {
                        window.clearTimeout(closeTimer);
                    }
                    closeTimer = window.setTimeout(() => {
                        closeTimer = null;
                        drawerWrapper.classList.add('hidden');
                        restoreTriggerFocus();
                    }, 300);
                };

                const setLoading = () => {
                    loadingEl?.classList.remove('hidden');
                    contentEl?.classList.add('hidden');
                    errorEl?.classList.add('hidden');
                };

                const setError = () => {
                    loadingEl?.classList.add('hidden');
                    contentEl?.classList.add('hidden');
                    errorEl?.classList.remove('hidden');
                };

                const renderDetail = (data) => {
                    setText('userDrawerTitle', data.name);
                    setText('userDrawerSubtitle', data.email);
                    setText('userDrawerName', data.name);
                    setText('userDrawerEmail', data.email);
                    setText('userDrawerJoinedAt', data.joined_at || 'Belum tercatat');
                    setText('userDrawerAccountCreatedAt', data.account_created_at || '-');

                    const roleBadge = document.getElementById('userDrawerRole');
                    if (roleBadge) {
                        roleBadge.textContent = data.role || '-';
                        roleBadge.className = `inline-flex items-center px-2.5 py-1 rounded-md border text-[11px] font-bold ${roleBadgeClasses(data.role_category)}`;
                    }

                    const verificationBadge = document.getElementById('userDrawerVerification');
                    if (verificationBadge) {
                        verificationBadge.textContent = data.is_verified ? 'Terverifikasi' : 'Belum Terverifikasi';
                        verificationBadge.className = `inline-flex items-center px-2.5 py-1 rounded-md border text-[11px] font-bold ${verificationBadgeClasses(data.is_verified)}`;
                    }

                    const outletRow = document.getElementById('userDrawerOutletRow');
                    if (outletRow) {
                        if (data.role_category === 'cashier') {
                            setText('userDrawerOutlet', data.outlet_name ? `📍 ${data.outlet_name} (Khusus Cabang Ini)` : (data.outlet_label || 'Cabang Utama'));
                        } else {
                            setText('userDrawerOutlet', 'Semua Cabang (Akses Pemilik)');
                        }
                    }

                    const deviceCodeDrawerBtn = document.getElementById('userDrawerDeviceCodeBtn');
                    if (deviceCodeDrawerBtn) {
                        if (data.role_category === 'cashier') {
                            deviceCodeDrawerBtn.classList.remove('hidden');
                            deviceCodeDrawerBtn.classList.add('inline-flex');
                            deviceCodeDrawerBtn.onclick = () => {
                                closeDrawer();
                                if (typeof window.__openDeviceCodeModal === 'function') {
                                    window.__openDeviceCodeModal({
                                        userId: data.id,
                                        userName: data.name,
                                        outletId: data.outlet_id,
                                        outletName: data.outlet_name || data.outlet_label,
                                        codeUrl: `/users/members/${data.id}/device-code`,
                                        trigger: deviceCodeDrawerBtn,
                                    });
                                }
                            };
                        } else {
                            deviceCodeDrawerBtn.classList.add('hidden');
                            deviceCodeDrawerBtn.classList.remove('inline-flex');
                            deviceCodeDrawerBtn.onclick = null;
                        }
                    }

                    loadingEl?.classList.add('hidden');
                    errorEl?.classList.add('hidden');
                    contentEl?.classList.remove('hidden');
                };

                const onDetailClick = async (event) => {
                    const button = event.currentTarget;
                    const url = button?.dataset.detailUrl;
                    if (!url) {
                        return;
                    }

                    abortActiveRequest();
                    const token = requestToken;

                    const controller = new AbortController();
                    activeController = controller;

                    openDrawer(button);
                    setLoading();

                    try {
                        const response = await fetch(url, {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            signal: controller.signal,
                        });

                        if (!response.ok) {
                            throw new Error('Failed to load user detail');
                        }

                        const data = await response.json();

                        // Ignore a response that lost the race (superseded or aborted).
                        if (token !== requestToken || controller.signal.aborted) {
                            return;
                        }

                        renderDetail(data);
                    } catch (error) {
                        if (error && error.name === 'AbortError') {
                            return;
                        }
                        if (token !== requestToken) {
                            return;
                        }
                        setError();
                    } finally {
                        if (activeController === controller) {
                            activeController = null;
                        }
                    }
                };

                const onKeydown = (event) => {
                    if (!isOpen) {
                        return;
                    }

                    if (event.key === 'Escape') {
                        event.preventDefault();
                        closeDrawer();
                        return;
                    }

                    if (event.key !== 'Tab' || !drawerPanel) {
                        return;
                    }

                    const focusables = Array.from(drawerPanel.querySelectorAll(focusableSelector));
                    if (focusables.length === 0) {
                        event.preventDefault();
                        drawerPanel.focus({ preventScroll: true });
                        return;
                    }

                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    const activeIndex = focusables.indexOf(document.activeElement);

                    if (event.shiftKey) {
                        if (activeIndex <= 0) {
                            event.preventDefault();
                            last.focus({ preventScroll: true });
                        }
                        return;
                    }

                    if (activeIndex === -1 || activeIndex === focusables.length - 1) {
                        event.preventDefault();
                        first.focus({ preventScroll: true });
                    }
                };

                detailButtons.forEach((button) => button.addEventListener('click', onDetailClick));
                closeButtons.forEach((button) => button.addEventListener('click', closeDrawer));
                drawerBackdrop?.addEventListener('click', closeDrawer);
                document.addEventListener('keydown', onKeydown);

                window.__usersDrawerCleanup = () => {
                    abortActiveRequest();

                    if (closeTimer !== null) {
                        window.clearTimeout(closeTimer);
                        closeTimer = null;
                    }

                    isOpen = false;
                    lastTriggerButton = null;

                    detailButtons.forEach((button) => button.removeEventListener('click', onDetailClick));
                    closeButtons.forEach((button) => button.removeEventListener('click', closeDrawer));
                    drawerBackdrop?.removeEventListener('click', closeDrawer);
                    document.removeEventListener('keydown', onKeydown);
                    document.body.classList.remove('overflow-hidden');
                    root.dataset.usersInitialized = 'false';
                };
            }

            if (!window.__usersListenersBound) {
                window.__usersListenersBound = true;
                document.addEventListener('livewire:navigated', initUsersPage);
                document.addEventListener('livewire:navigating', () => {
                    if (typeof window.__usersDrawerCleanup === 'function') {
                        window.__usersDrawerCleanup();
                        window.__usersDrawerCleanup = null;
                    }
                });
            }

            initUsersPage();
        </script>

        {{-- DASH-10B1 — modal open/close + remove-member wiring via event delegation. --}}
        <script>
            (function () {
                if (window.__usersModalsBound) {
                    return;
                }
                window.__usersModalsBound = true;

                const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

                // Open modals are tracked as a stack so focus can be restored to
                // the exact control that opened the topmost panel.
                const openStack = [];

                const isOpen = (modal) => modal !== null && !modal.classList.contains('hidden');

                const activeModal = () => (openStack.length > 0 ? openStack[openStack.length - 1].modal : null);

                const focusFirst = (modal) => {
                    const focusables = Array.from(modal.querySelectorAll(focusableSelector));
                    if (focusables.length > 0) {
                        focusables[0].focus({ preventScroll: true });
                    } else {
                        modal.focus({ preventScroll: true });
                    }
                };

                const openModal = (modal, trigger) => {
                    if (!modal || isOpen(modal)) {
                        return;
                    }
                    openStack.push({ modal, trigger: trigger instanceof HTMLElement ? trigger : null });
                    modal.classList.remove('hidden');
                    document.body.classList.add('overflow-hidden');
                    requestAnimationFrame(() => focusFirst(modal));
                };

                const closeModal = (modal) => {
                    if (!modal || !isOpen(modal)) {
                        return;
                    }

                    const index = openStack.findIndex((entry) => entry.modal === modal);
                    const entry = index >= 0 ? openStack.splice(index, 1)[0] : { modal, trigger: null };

                    modal.classList.add('hidden');
                    if (openStack.length === 0) {
                        document.body.classList.remove('overflow-hidden');
                    }

                    const trigger = entry.trigger;
                    if (trigger && document.contains(trigger) && typeof trigger.focus === 'function') {
                        trigger.focus({ preventScroll: true });
                    }
                };

                // ========== DEVICE CODE MODAL LOGIC ==========
                let deviceCodeCountdownTimer = null;
                let activeCodeUrl = '';
                let activeCashierUserId = '';

                const openDeviceCodeModal = ({ userId, userName, outletId, outletName, codeUrl, trigger }) => {
                    const modal = document.getElementById('userDeviceCodeModal');
                    if (!modal) return;

                    activeCodeUrl = codeUrl;
                    activeCashierUserId = userId;

                    const userNameEl = document.getElementById('deviceCodeModalUserName');
                    const outletNameEl = document.getElementById('deviceCodeModalOutletName');
                    if (userNameEl) userNameEl.textContent = userName || 'Kasir';
                    if (outletNameEl) outletNameEl.textContent = outletName || 'Semua Cabang';

                    const outletSelect = document.getElementById('deviceCodeOutletSelect');
                    if (outletSelect && outletId) {
                        outletSelect.value = outletId;
                    }

                    document.getElementById('deviceCodeErrorBanner')?.classList.add('hidden');
                    document.getElementById('deviceCodeResultSection')?.classList.add('hidden');
                    const genBtn = document.getElementById('btnGenerateDeviceCodeAction');
                    if (genBtn) genBtn.disabled = false;
                    const genTxt = document.getElementById('generateBtnText');
                    if (genTxt) genTxt.textContent = 'Buat Kode Login';

                    openModal(modal, trigger);

                    // Automatically generate fresh code
                    executeGenerateDeviceCode();
                };
                window.__openDeviceCodeModal = openDeviceCodeModal;

                const renderDeviceCodeResult = (data) => {
                    const resultSec = document.getElementById('deviceCodeResultSection');
                    const genTxt = document.getElementById('generateBtnText');
                    const codeStr = String(data.code || '').toUpperCase().padEnd(6, '-');
                    for (let i = 0; i < 6; i++) {
                        const el = document.getElementById('digit' + i);
                        if (el) el.textContent = codeStr[i] || '-';
                    }
                    window.__activeDeviceCodeValue = codeStr.replace(/-+$/, '');

                    if (data.outlet_name) {
                        const outletNameEl = document.getElementById('deviceCodeModalOutletName');
                        if (outletNameEl) outletNameEl.textContent = data.outlet_name;
                    }

                    const expiresMs = Date.parse(data.expires_at);
                    if (deviceCodeCountdownTimer) clearInterval(deviceCodeCountdownTimer);

                    const updateTimer = () => {
                        const remainingMs = expiresMs - Date.now();
                        const timerEl = document.getElementById('deviceCodeCountdownText');
                        if (!timerEl) return;
                        if (remainingMs <= 0) {
                            timerEl.textContent = 'Kedaluwarsa (Silakan buat baru)';
                            timerEl.className = 'text-rose-500 font-bold';
                            if (deviceCodeCountdownTimer) clearInterval(deviceCodeCountdownTimer);
                            return;
                        }
                        const mins = Math.floor(remainingMs / 60000);
                        const secs = Math.floor((remainingMs % 60000) / 1000);
                        timerEl.textContent = mins + 'm ' + String(secs).padStart(2, '0') + 's';
                    };
                    updateTimer();
                    deviceCodeCountdownTimer = setInterval(updateTimer, 1000);

                    if (resultSec) resultSec.classList.remove('hidden');
                    if (genTxt) genTxt.textContent = 'Buat Kode Baru';
                    if (typeof lucide !== 'undefined') lucide.createIcons();
                };

                const executeGenerateDeviceCode = async () => {
                    if (!activeCodeUrl) return;

                    const genBtn = document.getElementById('btnGenerateDeviceCodeAction');
                    const errBanner = document.getElementById('deviceCodeErrorBanner');
                    const outletSelect = document.getElementById('deviceCodeOutletSelect');
                    const selectedOutletId = outletSelect ? outletSelect.value : '';
                    const genTxt = document.getElementById('generateBtnText');

                    if (errBanner) {
                        errBanner.classList.add('hidden');
                        errBanner.textContent = '';
                    }
                    if (genBtn) genBtn.disabled = true;
                    if (genTxt) genTxt.textContent = 'Membuat Kode...';

                    try {
                        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                        const res = await fetch(activeCodeUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken || '',
                            },
                            body: JSON.stringify({
                                outlet_id: selectedOutletId ? Number(selectedOutletId) : null,
                            }),
                        });

                        const data = await res.json();
                        if (!res.ok) {
                            throw new Error(data.message || 'Gagal membuat kode login kasir.');
                        }

                        renderDeviceCodeResult(data);
                    } catch (err) {
                        if (errBanner) {
                            errBanner.textContent = err.message || 'Terjadi kesalahan saat membuat kode.';
                            errBanner.classList.remove('hidden');
                        }
                        if (genTxt) genTxt.textContent = 'Coba Lagi';
                    } finally {
                        if (genBtn) genBtn.disabled = false;
                    }
                };

                @if(session('cashier_login_code'))
                    (() => {
                        const flashed = @json(session('cashier_login_code'));
                        const modal = document.getElementById('userDeviceCodeModal');
                        if (!modal || !flashed || !flashed.code) return;
                        activeCodeUrl = flashed.code_url || '';
                        activeCashierUserId = flashed.user_id || '';
                        const userNameEl = document.getElementById('deviceCodeModalUserName');
                        const outletNameEl = document.getElementById('deviceCodeModalOutletName');
                        if (userNameEl) userNameEl.textContent = flashed.user_name || 'Kasir';
                        if (outletNameEl) outletNameEl.textContent = flashed.outlet_name || 'Outlet';
                        const outletSelect = document.getElementById('deviceCodeOutletSelect');
                        if (outletSelect && flashed.outlet_id) {
                            outletSelect.value = String(flashed.outlet_id);
                        }
                        document.getElementById('deviceCodeErrorBanner')?.classList.add('hidden');
                        openModal(modal, null);
                        renderDeviceCodeResult(flashed);
                    })();
                @endif

                document.getElementById('btnGenerateDeviceCodeAction')?.addEventListener('click', executeGenerateDeviceCode);
                document.getElementById('btnCopyDeviceCode')?.addEventListener('click', async () => {
                    const code = window.__activeDeviceCodeValue || '';
                    if (!code) return;
                    try {
                        await navigator.clipboard.writeText(code);
                        const txt = document.getElementById('copyBtnText');
                        if (txt) {
                            const orig = txt.textContent;
                            txt.textContent = '✓ Kode ' + code + ' Tersalin!';
                            setTimeout(() => { txt.textContent = orig; }, 2000);
                        }
                        if (typeof window.showToast === 'function') {
                            window.showToast('success', 'Kode verifikasi perangkat ' + code + ' disalin.');
                        }
                    } catch (e) {
                        // ignore
                    }
                });

                document.addEventListener('click', (event) => {
                    const target = event.target;
                    if (!(target instanceof Element)) {
                        return;
                    }

                    const inviteTrigger = target.closest('[data-open-invite-modal]');
                    if (inviteTrigger) {
                        openModal(document.getElementById('inviteMemberModal'), inviteTrigger);
                        return;
                    }

                    if (target.closest('[data-close-invite-modal]')) {
                        closeModal(document.getElementById('inviteMemberModal'));
                        return;
                    }

                    if (target.closest('[data-close-remove-member-modal]')) {
                        closeModal(document.getElementById('removeMemberModal'));
                        return;
                    }

                    if (target.closest('[data-close-change-role-modal]')) {
                        closeModal(document.getElementById('changeRoleModal'));
                        return;
                    }

                    if (target.closest('[data-close-device-code-modal]')) {
                        closeModal(document.getElementById('userDeviceCodeModal'));
                        return;
                    }

                    const deviceCodeTrigger = target.closest('[data-device-code-btn]');
                    if (deviceCodeTrigger) {
                        const userId = deviceCodeTrigger.getAttribute('data-user-id');
                        const userName = deviceCodeTrigger.getAttribute('data-user-name');
                        const outletId = deviceCodeTrigger.getAttribute('data-outlet-id');
                        const outletName = deviceCodeTrigger.getAttribute('data-outlet-name');
                        const codeUrl = deviceCodeTrigger.getAttribute('data-code-url');

                        openDeviceCodeModal({ userId, userName, outletId, outletName, codeUrl, trigger: deviceCodeTrigger });
                        return;
                    }

                    const changeRoleTrigger = target.closest('[data-change-role]');
                    if (changeRoleTrigger) {
                        const form = document.getElementById('changeRoleForm');
                        const nameEl = document.getElementById('changeRoleName');
                        const url = changeRoleTrigger.getAttribute('data-role-url');
                        const name = changeRoleTrigger.getAttribute('data-member-name');
                        const currentRole = changeRoleTrigger.getAttribute('data-current-role');
                        const currentOutlet = changeRoleTrigger.getAttribute('data-current-outlet');
                        const outletContainer = document.getElementById('changeRoleOutletContainer');
                        const outletSelect = document.getElementById('changeRoleOutlet');

                        if (form && url) {
                            form.setAttribute('action', url);
                        }
                        if (nameEl) {
                            nameEl.textContent = name || 'anggota ini';
                        }
                        if (form && currentRole) {
                            form.querySelectorAll('input[name="role"]').forEach((input) => {
                                input.checked = input.value === currentRole;
                            });
                        }
                        if (outletSelect && currentOutlet) {
                            outletSelect.value = currentOutlet;
                        }
                        if (outletContainer) {
                            outletContainer.classList.toggle('hidden', currentRole !== 'cashier');
                        }

                        openModal(document.getElementById('changeRoleModal'), changeRoleTrigger);
                        return;
                    }

                    const removeTrigger = target.closest('[data-remove-member]');
                    if (removeTrigger) {
                        const form = document.getElementById('removeMemberForm');
                        const nameEl = document.getElementById('removeMemberName');
                        const url = removeTrigger.getAttribute('data-remove-url');
                        const name = removeTrigger.getAttribute('data-member-name');

                        if (form && url) {
                            form.setAttribute('action', url);
                        }
                        if (nameEl) {
                            nameEl.textContent = name || 'anggota ini';
                        }

                        openModal(document.getElementById('removeMemberModal'), removeTrigger);
                    }
                });

                document.addEventListener('change', (event) => {
                    const target = event.target;
                    if (!(target instanceof HTMLInputElement)) {
                        return;
                    }
                    if (target.name === 'role' && target.closest('#changeRoleForm')) {
                        const outletContainer = document.getElementById('changeRoleOutletContainer');
                        if (outletContainer) {
                            outletContainer.classList.toggle('hidden', target.value !== 'cashier');
                        }
                    }
                });

                document.addEventListener('keydown', (event) => {
                    const modal = activeModal();
                    if (!modal) {
                        return;
                    }

                    if (event.key === 'Escape') {
                        event.preventDefault();
                        closeModal(modal);
                        return;
                    }

                    if (event.key !== 'Tab') {
                        return;
                    }

                    const focusables = Array.from(modal.querySelectorAll(focusableSelector));
                    if (focusables.length === 0) {
                        event.preventDefault();
                        modal.focus({ preventScroll: true });
                        return;
                    }

                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    const activeIndex = focusables.indexOf(document.activeElement);

                    if (event.shiftKey) {
                        if (activeIndex <= 0) {
                            event.preventDefault();
                            last.focus({ preventScroll: true });
                        }
                        return;
                    }

                    if (activeIndex === -1 || activeIndex === focusables.length - 1) {
                        event.preventDefault();
                        first.focus({ preventScroll: true });
                    }
                });

                document.addEventListener('livewire:navigating', () => {
                    openStack.length = 0;
                    document.body.classList.remove('overflow-hidden');
                });

                @if($errors->any())
                    const inviteModal = document.getElementById('inviteMemberModal');
                    if (inviteModal) {
                        openModal(inviteModal);
                    }
                @endif
            })();
        </script>
    </main>
</x-layouts::app>
