@props([
    'businessType' => null, // canonical: 'cafe' | 'laundry' | 'grosir' | null (unknown)
    'subscription' => 'unknown', // 'subscriber', 'free', 'unknown'
])

@php
    // DASH-10B2 — mirror the server-enforced permission matrix. Hiding an item
    // here is never the only protection: every route is guarded server-side.
    $permissions = $dashboardPermissions ?? [];
    $can = fn (string $permission): bool => in_array('*', $permissions, true)
        || in_array($permission, $permissions, true);
    $P = \App\Services\Authorization\BusinessPermission::class;

    // DASH-14 — persisted business type of the active business (null = unknown).
    // It only shapes which menus are *relevant*; the permission matrix below
    // still governs authorization and every route is enforced server-side.
    $activeBusinessType = $businessType ?? ($dashboardBusinessType ?? null);
    $isLaundryBusiness = $activeBusinessType === 'laundry';
    $isCashier = ($dashboardBusinessRole ?? null) === \App\Models\Business::ROLE_CASHIER;

    $subConfig = match($subscription) {
        'subscriber' => [
            'badgeClass' => 'bg-emerald-50 dark:bg-emerald-950/60 border-emerald-200/60 dark:border-emerald-800/60 text-emerald-700 dark:text-emerald-400',
            'dotClass' => 'bg-emerald-500',
            'badgeText' => 'Aktif',
            'description' => 'Akses sinkronisasi Cloud aktif',
            'buttonText' => 'Kelola Paket',
            'miniDotClass' => 'bg-emerald-500 ring-1 ring-white dark:ring-slate-900',
            'miniTooltip' => 'Paket Cloud: Subscriber Aktif',
            'miniAria' => 'Status Paket Cloud: Subscriber Aktif',
        ],
        'free' => [
            'badgeClass' => 'bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400',
            'dotClass' => 'bg-slate-400',
            'badgeText' => 'Gratis',
            'description' => 'Mode lokal tanpa sinkronisasi Cloud',
            'buttonText' => 'Tingkatkan Paket',
            'miniDotClass' => 'bg-slate-400 ring-1 ring-white dark:ring-slate-900',
            'miniTooltip' => 'Paket Cloud: Versi Gratis',
            'miniAria' => 'Status Paket Cloud: Versi Gratis',
        ],
        default => [ // 'unknown'
            'badgeClass' => 'bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400',
            'dotClass' => 'bg-slate-400 dark:bg-slate-500',
            'badgeText' => 'Standar',
            'description' => 'Status belum terhubung',
            'buttonText' => 'Kelola Paket',
            'miniDotClass' => 'bg-slate-400 ring-1 ring-white dark:ring-slate-900',
            'miniTooltip' => 'Paket Cloud: Belum Terhubung',
            'miniAria' => 'Status Paket Cloud: Belum Terhubung',
        ],
    };
@endphp

{{-- ==================== SIDEBAR COMPONENT ==================== --}}
<aside
    id="sidebar"
    class="fixed top-0 left-0 z-50 h-full w-72 bg-white dark:bg-slate-900 border-r border-slate-200/90 dark:border-slate-800 sidebar-transition flex flex-col -translate-x-full md:translate-x-0 select-none"
    aria-label="Navigasi Utama"
    data-business-context="{{ $activeBusinessType ?? 'unknown' }}"
>
    {{-- Sidebar Header / Brand Logo --}}
    <div class="flex items-center justify-between h-16 px-4 sm:px-5 border-b border-slate-200/80 dark:border-slate-800 shrink-0">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded-xl" aria-label="NetKasir Dashboard">
            <x-app-logo-icon class="w-9 h-9" />
            <span class="sidebar-logo-text font-extrabold text-lg tracking-tight text-slate-900 dark:text-white">
                Net<span class="text-indigo-600 dark:text-indigo-400">Kasir</span>
            </span>
        </a>

        {{-- Mobile Drawer Close Button (X) --}}
        <button
            type="button"
            id="closeSidebarBtn"
            class="md:hidden p-2 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-500 dark:text-slate-400 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            aria-label="Tutup navigasi"
        >
            <i data-lucide="x" class="w-5 h-5"></i>
        </button>
    </div>

    {{-- Active Business Switcher / Context --}}
    <x-dashboard.business-switcher />

    {{-- Navigation Menu Container --}}
    <nav id="sidebarNav" class="flex-1 overflow-y-auto py-3 px-3 space-y-4" aria-label="Menu Utama">

        {{-- DASH-14 — an owner of a business without a type gets a clear prompt
             instead of a guessed Cafe navigation. --}}
        @if($activeBusinessType === null && $can($P::BUSINESS_SETTINGS_MANAGE))
            <div class="rounded-xl border border-amber-200/80 dark:border-amber-900/60 bg-amber-50 dark:bg-amber-950/20 p-3 space-y-1.5">
                <p class="text-[11px] font-semibold text-amber-800 dark:text-amber-200">Tipe bisnis belum ditentukan</p>
                <p class="text-[11px] text-amber-700/90 dark:text-amber-200/80 leading-snug">
                    Menu menyesuaikan tipe bisnis. Pilih tipe agar navigasi relevan.
                </p>
                <a
                    href="{{ route('business-settings.edit') }}"
                    wire:navigate
                    class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-amber-900 dark:text-amber-100 underline underline-offset-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 rounded-md"
                >
                    <i data-lucide="settings-2" class="w-3.5 h-3.5"></i>
                    Pilih Tipe Bisnis
                </a>
            </div>
        @endif

        {{-- 1. RINGKASAN --}}
        @if($can($P::DASHBOARD_VIEW) || $isCashier)
            <x-ui.sidebar-section title="Ringkasan">
                <x-ui.sidebar-item
                    icon="layout-dashboard"
                    label="Dashboard"
                    route="dashboard"
                />
            </x-ui.sidebar-section>
        @endif

        {{-- 2. OPERASIONAL --}}
        @if($isCashier || $can($P::LAUNDRY_VIEW) || $can($P::TRANSACTIONS_VIEW) || $can($P::PRODUCTS_VIEW) || $can($P::STOCK_VIEW) || $can($P::CASH_VIEW) || $can($P::SHIFTS_VIEW) || $can($P::CUSTOMERS_VIEW) || $can($P::POS_SELL))
            <x-ui.sidebar-section title="Operasional">
                @if($can($P::POS_SELL) || $isCashier)
                    <x-ui.sidebar-item
                        icon="shopping-bag"
                        label="Kasir (POS)"
                        route="pos.index"
                        :badge="isset($dashboardActiveOutlet) && $dashboardActiveOutlet ? $dashboardActiveOutlet->name : null"
                        :locked="$isCashier && !$can($P::POS_SELL)"
                    />
                @endif
                {{--
                    DASH-14: "Pesanan Laundry" is relevant only for a laundry
                    business, so it requires business_type = laundry.
                --}}
                @if($isLaundryBusiness && ($can($P::LAUNDRY_VIEW) || $isCashier))
                    <x-ui.sidebar-item
                        icon="washing-machine"
                        label="Pesanan Laundry"
                        route="laundry-orders.index"
                        :locked="$isCashier && !$can($P::LAUNDRY_VIEW)"
                    />
                @endif
                @if($can($P::TRANSACTIONS_VIEW) || $isCashier)
                    <x-ui.sidebar-item
                        icon="receipt"
                        label="Transaksi"
                        route="transactions.index"
                        :navigate="false"
                        :locked="$isCashier && !$can($P::TRANSACTIONS_VIEW)"
                    />
                @endif
                @if($can($P::PRODUCTS_VIEW) || $isCashier)
                    <x-ui.sidebar-item
                        icon="package"
                        label="Produk & Layanan"
                        route="products.index"
                        :locked="$isCashier && !$can($P::PRODUCTS_VIEW)"
                    />
                @endif
                @if($can($P::STOCK_VIEW) || $isCashier)
                    <x-ui.sidebar-item
                        icon="boxes"
                        label="Stok"
                        route="stock.index"
                        :locked="$isCashier && !$can($P::STOCK_VIEW)"
                    />
                    <x-ui.sidebar-item
                        icon="history"
                        label="Riwayat Stok"
                        route="stock.history"
                        :locked="$isCashier && !$can($P::STOCK_VIEW)"
                    />
                    <x-ui.sidebar-item
                        icon="clipboard-check"
                        label="Stock Opname"
                        route="stock.opname.index"
                        :locked="$isCashier && !$can($P::STOCK_VIEW)"
                    />
                @endif
                @if($can($P::PROMO_VIEW) || $isCashier)
                    <x-ui.sidebar-item
                        icon="badge-percent"
                        label="Promo"
                        route="promos.index"
                        :locked="$isCashier && !$can($P::PROMO_VIEW)"
                    />
                @endif
                @if($can($P::CASH_VIEW) || $isCashier)
                    <x-ui.sidebar-item
                        icon="wallet-cards"
                        label="Kas & Pengeluaran"
                        route="cash.index"
                        :locked="$isCashier && !$can($P::CASH_VIEW)"
                    />
                @endif
                @if($can($P::SHIFTS_VIEW) || $isCashier)
                    <x-ui.sidebar-item
                        icon="clock"
                        label="Shift"
                        route="shifts.index"
                        :locked="$isCashier && !$can($P::SHIFTS_VIEW)"
                    />
                @endif
                @if($can($P::CUSTOMERS_VIEW) || $isCashier)
                    <x-ui.sidebar-item
                        icon="users"
                        label="Pelanggan"
                        route="customers.index"
                        :locked="$isCashier && !$can($P::CUSTOMERS_VIEW)"
                    />
                @endif
            </x-ui.sidebar-section>
        @endif

        {{-- 3. ANALISIS --}}
        @if($can($P::REPORTS_VIEW) || $isCashier)
            <x-ui.sidebar-section title="Analisis">
                <x-ui.sidebar-item
                    icon="chart-column"
                    label="Laporan"
                    route="reports.index"
                    :locked="$isCashier && !$can($P::REPORTS_VIEW)"
                />
            </x-ui.sidebar-section>
        @endif

        {{-- 4. BISNIS --}}
        @if($isCashier || $can($P::OUTLETS_VIEW) || $can($P::USERS_VIEW) || $can($P::DEVICES_VIEW) || $can($P::BUSINESS_SETTINGS_MANAGE))
            <x-ui.sidebar-section title="Bisnis">
                @if($can($P::OUTLETS_VIEW) || $isCashier)
                    <x-ui.sidebar-item
                        icon="store"
                        label="Outlet"
                        route="outlets.index"
                        :locked="$isCashier && !$can($P::OUTLETS_VIEW)"
                    />
                @endif
                {{-- DASH-14 — owner-only business profile / type setup. --}}
                @if($can($P::BUSINESS_SETTINGS_MANAGE) || $isCashier)
                    <x-ui.sidebar-item
                        icon="briefcase-business"
                        label="Pengaturan Bisnis"
                        route="business-settings.edit"
                        :locked="$isCashier && !$can($P::BUSINESS_SETTINGS_MANAGE)"
                    />
                @endif
                @if($can($P::BUSINESS_SETTINGS_MANAGE) || $isCashier)
                    <x-ui.sidebar-item
                        icon="layout-grid"
                        label="Nomor Meja"
                        route="tables.index"
                        :locked="$isCashier && !$can($P::BUSINESS_SETTINGS_MANAGE)"
                    />
                    <x-ui.sidebar-item
                        icon="wallet"
                        label="Metode Pembayaran"
                        route="payment-methods.index"
                        :locked="$isCashier && !$can($P::BUSINESS_SETTINGS_MANAGE)"
                    />
                @endif
                @if($can($P::PRODUCTS_MANAGE) || $isCashier)
                    <x-ui.sidebar-item
                        icon="layers"
                        label="Tingkatan Harga"
                        route="price-tiers.index"
                        :locked="$isCashier && !$can($P::PRODUCTS_MANAGE)"
                    />
                @endif
                @if($can($P::USERS_VIEW) || $isCashier)
                    <x-ui.sidebar-item
                        icon="user-cog"
                        label="Pengguna / Kasir"
                        route="users.index"
                        :locked="$isCashier && !$can($P::USERS_VIEW)"
                    />
                @endif
                @if($can($P::DEVICES_VIEW) || $isCashier)
                    <x-ui.sidebar-item
                        icon="monitor-smartphone"
                        label="Perangkat"
                        route="devices.index"
                        :locked="$isCashier && !$can($P::DEVICES_VIEW)"
                    />
                @endif
            </x-ui.sidebar-section>
        @endif

        {{-- 5. CLOUD & SISTEM --}}
        <x-ui.sidebar-section title="Cloud & Sistem">
            @if($can($P::SYNC_VIEW) || $isCashier)
                <x-ui.sidebar-item
                    icon="refresh-cw"
                    label="Sinkronisasi"
                    route="sync.index"
                    :locked="$isCashier && !$can($P::SYNC_VIEW)"
                />
            @endif
            {{-- DASH-12A — subscription overview, owner-only (SUBSCRIPTION_MANAGE). Never shown for cashiers --}}
            @if(!$isCashier && $can($P::SUBSCRIPTION_MANAGE))
                <x-ui.sidebar-item
                    icon="credit-card"
                    label="Langganan"
                    route="subscriptions.index"
                />
            @endif
            <x-ui.sidebar-item
                icon="settings"
                label="Pengaturan"
                route="profile.edit"
            />
        </x-ui.sidebar-section>

        {{-- Compact Redesigned Cloud Plan Card inside menu flow at bottom of sidebar --}}
        @if(!$isCashier && ($can($P::SUBSCRIPTION_MANAGE) || empty($dashboardCurrentBusiness)))
        <div class="pt-2">
            {{-- Expanded State Card --}}
            <div class="sidebar-cloud-card rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-800 p-3">
                <div class="flex items-center justify-between gap-2 mb-1.5">
                    <div class="flex items-center gap-1.5">
                        <i data-lucide="cloud" class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400"></i>
                        <span class="text-xs font-semibold text-slate-800 dark:text-slate-200">Paket Cloud</span>
                    </div>
                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md border text-[10px] font-bold {{ $subConfig['badgeClass'] }}">
                        <span class="w-1 h-1 rounded-full {{ $subConfig['dotClass'] }}"></span>
                        {{ $subConfig['badgeText'] }}
                    </span>
                </div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-tight">
                    {{ $subConfig['description'] }}
                </p>
                {{-- Owner-only action: mirrors the subscriptions.index authorization. --}}
                <a
                    href="{{ route('subscriptions.index') }}"
                    wire:navigate
                    id="managePlanBtn"
                    class="mt-2 block w-full py-1.5 px-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700/60 text-slate-700 dark:text-slate-200 text-xs font-medium text-center transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                >
                    {{ $subConfig['buttonText'] }}
                </a>
            </div>

            {{-- Collapsed State Mini Icon (owner-only action) --}}
            <div class="sidebar-cloud-mini hidden justify-center py-1">
                <a
                    href="{{ route('subscriptions.index') }}"
                    wire:navigate
                    id="managePlanMiniBtn"
                    class="w-10 h-10 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-800 flex items-center justify-center text-indigo-600 dark:text-indigo-400 hover:bg-slate-100 dark:hover:bg-slate-700/60 transition-colors relative focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    data-tooltip-right="{{ $subConfig['miniTooltip'] }}"
                    aria-label="{{ $subConfig['miniAria'] }}"
                >
                    <i data-lucide="cloud" class="w-4 h-4"></i>
                    <span class="absolute top-2 right-2 w-1.5 h-1.5 rounded-full {{ $subConfig['miniDotClass'] }}"></span>
                </a>
            </div>
        </div>
        @endif

    </nav>

    {{-- PWA Install Action --}}
    <div id="sidebarPwaInstallRow" class="px-3 py-1.5 border-t border-slate-200/60 dark:border-slate-800/60">
        <button
            type="button"
            onclick="if (typeof window.triggerPwaInstall === 'function') window.triggerPwaInstall()"
            class="w-full flex items-center gap-2.5 py-1.5 px-2 rounded-xl text-slate-600 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors text-xs font-semibold group focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            data-tooltip-right="Install Aplikasi NetKasir"
            aria-label="Install Aplikasi NetKasir ke Perangkat"
        >
            <div class="w-7 h-7 rounded-lg bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 border border-indigo-200/60 dark:border-indigo-800/60 flex items-center justify-center shrink-0 group-hover:bg-indigo-600 group-hover:text-white transition-colors">
                <i data-lucide="download" class="w-3.5 h-3.5"></i>
            </div>
            <span class="sidebar-label truncate">Install Aplikasi</span>
        </button>
    </div>

    {{-- Collapse Desktop Toggle Button at bottom --}}
    <button
        type="button"
        id="collapseSidebarBtn"
        class="hidden md:flex items-center justify-center gap-2 py-3 px-3 border-t border-slate-200/80 dark:border-slate-800 text-slate-500 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800/50 hover:text-slate-800 dark:hover:text-slate-200 transition-colors shrink-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
        aria-label="Ciutkan navigasi sidebar"
        data-tooltip-right="Ciutkan Sidebar"
    >
        <i data-lucide="chevrons-left" class="w-4 h-4 transition-transform duration-200" id="collapseIcon"></i>
        <span class="sidebar-label text-xs font-medium" id="collapseLabel">Ciutkan</span>
    </button>
</aside>
