<x-layouts::app :title="'Produk & Layanan'">
    <main id="mainContent" data-products-page="true" class="p-4 md:p-6 lg:p-8 space-y-6 max-w-7xl mx-auto">

        {{-- ==================== PRODUCTS HEADER ==================== --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-2 border-b border-slate-200/80 dark:border-slate-800">
            <div>
                <h1 class="text-2xl md:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                    Produk & Layanan
                </h1>
                <p class="text-xs md:text-sm text-slate-500 dark:text-slate-400 mt-1">
                    Kelola katalog produk, layanan, harga, dan kategori bisnis.
                </p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 border border-indigo-200/60 dark:border-indigo-800/60 text-indigo-700 dark:text-indigo-300 text-xs font-semibold">
                    <i data-lucide="package" class="w-3.5 h-3.5"></i>
                    <span>Katalog Bisnis</span>
                </span>
            </div>
        </div>

        {{-- ==================== 1. SUMMARY METRICS ==================== --}}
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
                    <p class="text-sm font-semibold text-rose-800 dark:text-rose-200">Perubahan tidak dapat disimpan.</p>
                </div>
                <ul class="pl-8 list-disc text-xs text-rose-700 dark:text-rose-300 space-y-0.5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-products.summary-cards :summary="$summary" />

        {{-- ==================== 2. TABS NAVIGATOR ==================== --}}
        <div class="flex items-center gap-2 border-b border-slate-200 dark:border-slate-800" role="tablist" aria-label="Navigasi Katalog">
            <a
                href="{{ route('products.index', ['tab' => 'products']) }}"
                wire:navigate
                id="tabProducts"
                role="tab"
                aria-selected="{{ $activeTab === 'products' ? 'true' : 'false' }}"
                aria-controls="panelProducts"
                tabindex="{{ $activeTab === 'products' ? '0' : '-1' }}"
                class="catalog-tab-btn flex items-center gap-2 px-4 py-2.5 text-xs sm:text-sm font-bold border-b-2 {{ $activeTab === 'products' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200' }} transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded-t-lg"
            >
                <i data-lucide="package" class="w-4 h-4"></i>
                <span>Produk</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'products' ? 'bg-indigo-50 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }} tabular-nums">
                    {{ $tabCounts['products'] ?? 0 }}
                </span>
            </a>
            <a
                href="{{ route('products.index', ['tab' => 'supplies']) }}"
                wire:navigate
                id="tabSupplies"
                role="tab"
                aria-selected="{{ $activeTab === 'supplies' ? 'true' : 'false' }}"
                aria-controls="panelSupplies"
                tabindex="{{ $activeTab === 'supplies' ? '0' : '-1' }}"
                class="catalog-tab-btn flex items-center gap-2 px-4 py-2.5 text-xs sm:text-sm font-bold border-b-2 {{ $activeTab === 'supplies' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200' }} transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded-t-lg"
            >
                <i data-lucide="warehouse" class="w-4 h-4"></i>
                <span>Persediaan</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'supplies' ? 'bg-indigo-50 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }} tabular-nums">
                    {{ $tabCounts['supplies'] ?? 0 }}
                </span>
            </a>
            <a
                href="{{ route('products.index', ['tab' => 'services']) }}"
                wire:navigate
                id="tabServices"
                role="tab"
                aria-selected="{{ $activeTab === 'services' ? 'true' : 'false' }}"
                aria-controls="panelServices"
                tabindex="{{ $activeTab === 'services' ? '0' : '-1' }}"
                class="catalog-tab-btn flex items-center gap-2 px-4 py-2.5 text-xs sm:text-sm font-bold border-b-2 {{ $activeTab === 'services' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200' }} transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded-t-lg"
            >
                <i data-lucide="sparkles" class="w-4 h-4"></i>
                <span>Layanan</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'services' ? 'bg-indigo-50 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }} tabular-nums">
                    {{ $tabCounts['services'] ?? 0 }}
                </span>
            </a>
            <a
                href="{{ route('products.index', ['tab' => 'categories']) }}"
                wire:navigate
                id="tabCategories"
                role="tab"
                aria-selected="{{ $activeTab === 'categories' ? 'true' : 'false' }}"
                aria-controls="panelCategories"
                tabindex="{{ $activeTab === 'categories' ? '0' : '-1' }}"
                class="catalog-tab-btn flex items-center gap-2 px-4 py-2.5 text-xs sm:text-sm font-bold border-b-2 {{ $activeTab === 'categories' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200' }} transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded-t-lg"
            >
                <i data-lucide="tags" class="w-4 h-4"></i>
                <span>Kategori</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'categories' ? 'bg-indigo-50 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }} tabular-nums">
                    {{ $tabCounts['categories'] ?? 0 }}
                </span>
            </a>
            <a
                href="{{ route('products.index', ['tab' => 'variants']) }}"
                wire:navigate
                id="tabVariants"
                role="tab"
                aria-selected="{{ $activeTab === 'variants' ? 'true' : 'false' }}"
                aria-controls="panelVariants"
                tabindex="{{ $activeTab === 'variants' ? '0' : '-1' }}"
                class="catalog-tab-btn flex items-center gap-2 px-4 py-2.5 text-xs sm:text-sm font-bold border-b-2 {{ $activeTab === 'variants' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200' }} transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded-t-lg"
            >
                <i data-lucide="sliders-horizontal" class="w-4 h-4"></i>
                <span>Template Varian</span>
                @unless($hasCloudAccess ?? false)
                    <span class="px-1.5 py-0.5 rounded-full text-[9px] bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-400 font-extrabold uppercase tracking-wide">
                        Cloud
                    </span>
                @else
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'variants' ? 'bg-indigo-50 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }} tabular-nums">
                        {{ $tabCounts['variants'] ?? 0 }}
                    </span>
                @endunless
            </a>
        </div>

        {{-- ==================== 3. FILTER BAR ==================== --}}
        <x-products.filter-bar
            :categories="$categories"
            :statuses="$statuses"
            :active-tab="$activeTab"
            :current-filters="$filters"
            :can-manage="$canManageCatalog"
            :has-cloud-access="$hasCloudAccess ?? false"
        />

        {{-- ==================== 4. DATA LIST / EMPTY STATE ==================== --}}
        <div id="catalogResultsContainer" class="space-y-4 transition-opacity duration-150">
        @if($activeTab === 'variants' && !($hasCloudAccess ?? false))
            <div id="panelVariants" role="tabpanel" aria-labelledby="tabVariants" class="catalog-panel space-y-4">
                <div class="rounded-2xl border border-amber-200/80 dark:border-amber-900/60 bg-gradient-to-br from-amber-50/60 via-white to-indigo-50/40 dark:from-slate-900 dark:via-slate-900/90 dark:to-indigo-950/30 p-6 md:p-8 text-center max-w-2xl mx-auto shadow-xs space-y-5">
                    <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-amber-100 dark:bg-amber-950 text-amber-600 dark:text-amber-400 mx-auto shadow-inner">
                        <i data-lucide="crown" class="w-7 h-7"></i>
                    </div>
                    <div class="space-y-2">
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800 dark:bg-amber-900/80 dark:text-amber-300">
                            Khusus Pelanggan Paket Cloud
                        </span>
                        <h3 class="text-xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                            Template Varian Menu (Khusus Paket Cloud)
                        </h3>
                        <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-400 max-w-lg mx-auto">
                            Fitur varian memungkinkan kasir memilih opsi kustomisasi produk (seperti ukuran Regular/Large, level gula, topping tambahan, dan suhu) dengan penyesuaian harga otomatis saat transaksi di POS.
                        </p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-left pt-2">
                        <div class="p-3 rounded-xl bg-white/80 dark:bg-slate-800/80 border border-slate-200/60 dark:border-slate-700/60">
                            <div class="flex items-center gap-1.5 text-xs font-bold text-slate-900 dark:text-white mb-1">
                                <i data-lucide="layers" class="w-3.5 h-3.5 text-indigo-500"></i>
                                <span>Multi Topping</span>
                            </div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Pilihan tunggal (radio) atau pilihan ganda (checkbox).</p>
                        </div>
                        <div class="p-3 rounded-xl bg-white/80 dark:bg-slate-800/80 border border-slate-200/60 dark:border-slate-700/60">
                            <div class="flex items-center gap-1.5 text-xs font-bold text-slate-900 dark:text-white mb-1">
                                <i data-lucide="tag" class="w-3.5 h-3.5 text-emerald-500"></i>
                                <span>Harga Dinamis</span>
                            </div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Penambahan biaya otomatis per opsi varian yang dipilih.</p>
                        </div>
                        <div class="p-3 rounded-xl bg-white/80 dark:bg-slate-800/80 border border-slate-200/60 dark:border-slate-700/60">
                            <div class="flex items-center gap-1.5 text-xs font-bold text-slate-900 dark:text-white mb-1">
                                <i data-lucide="smartphone" class="w-3.5 h-3.5 text-purple-500"></i>
                                <span>Popup di POS</span>
                            </div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Kasir langsung disuguhkan popup varian saat klik menu.</p>
                        </div>
                    </div>
                    <div class="pt-2">
                        <a
                            href="{{ route('subscriptions.index') }}"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs sm:text-sm shadow-md transition-all active:scale-95"
                        >
                            <i data-lucide="sparkles" class="w-4 h-4"></i>
                            <span>Berlangganan Paket Cloud Sekarang</span>
                        </a>
                    </div>
                </div>
            </div>
        @elseif($items->total() > 0)
            @if($activeTab === 'products')
                <div id="panelProducts" role="tabpanel" aria-labelledby="tabProducts" class="catalog-panel space-y-4">
                    <x-products.product-table :products="$items" :can-manage="$canManageCatalog" :is-grosir="$isGrosir ?? false" />
                </div>
            @elseif($activeTab === 'supplies')
                <div id="panelSupplies" role="tabpanel" aria-labelledby="tabSupplies" class="catalog-panel space-y-4">
                    <x-products.product-table :products="$items" :can-manage="$canManageCatalog" :is-grosir="$isGrosir ?? false" />
                </div>
            @elseif($activeTab === 'services')
                <div id="panelServices" role="tabpanel" aria-labelledby="tabServices" class="catalog-panel space-y-4">
                    <x-products.service-table :services="$items" :can-manage="$canManageCatalog" />
                </div>
            @elseif($activeTab === 'categories')
                <div id="panelCategories" role="tabpanel" aria-labelledby="tabCategories" class="catalog-panel space-y-4">
                    <x-products.category-table :categories="$items" :can-manage="$canManageCatalog" />
                </div>
            @elseif($activeTab === 'variants')
                <div id="panelVariants" role="tabpanel" aria-labelledby="tabVariants" class="catalog-panel space-y-4">
                    <x-products.variant-group-table :variant-groups="$items" :can-manage="$canManageCatalog" />
                </div>
            @endif

            {{-- Mobile Cards (Unified Container) --}}
            @if($activeTab !== 'variants')
                <div id="mobileCardsWrapper">
                    <x-products.mobile-cards
                        :items="$items"
                        :active-tab="$activeTab === 'supplies' ? 'products' : $activeTab"
                        :can-manage="$canManageCatalog"
                        :is-grosir="$isGrosir ?? false"
                    />
                </div>
            @endif

            {{-- ==================== 5. PAGINATION ==================== --}}
            <div id="catalogPagination" class="flex flex-col sm:flex-row items-center justify-between gap-3 p-3 sm:p-4 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 shadow-xs text-xs">
                <div class="text-slate-500 dark:text-slate-400 font-medium">
                    Menampilkan
                    <span class="font-bold text-slate-800 dark:text-slate-200 tabular-nums">{{ $items->firstItem() ?? 0 }}</span>
                    –
                    <span class="font-bold text-slate-800 dark:text-slate-200 tabular-nums">{{ $items->lastItem() ?? 0 }}</span>
                    dari
                    <span class="font-bold text-slate-800 dark:text-slate-200 tabular-nums">{{ $items->total() }}</span>
                    item
                </div>
                <nav class="flex items-center gap-1" aria-label="Navigasi Halaman Katalog">
                    {{-- Previous --}}
                    @if($items->onFirstPage())
                        <span class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-400 dark:text-slate-500 font-medium cursor-not-allowed text-xs">
                            Sebelumnya
                        </span>
                    @else
                        <a href="{{ $items->previousPageUrl() }}"
                           class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 font-medium text-xs hover:bg-slate-50 dark:hover:bg-slate-700/60 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                            Sebelumnya
                        </a>
                    @endif

                    {{-- Page numbers (up to 7 windows) --}}
                    @foreach($items->getUrlRange(max(1, $items->currentPage() - 3), min($items->lastPage(), $items->currentPage() + 3)) as $page => $url)
                        @if($page === $items->currentPage())
                            <span
                                class="w-8 h-8 rounded-xl bg-indigo-600 text-white font-bold text-xs flex items-center justify-center"
                                aria-current="page"
                            >{{ $page }}</span>
                        @else
                            <a href="{{ $url }}"
                               class="w-8 h-8 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 font-semibold text-xs flex items-center justify-center hover:bg-slate-50 dark:hover:bg-slate-700/60 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                                {{ $page }}
                            </a>
                        @endif
                    @endforeach

                    {{-- Next --}}
                    @if($items->hasMorePages())
                        <a href="{{ $items->nextPageUrl() }}"
                           class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 font-medium text-xs hover:bg-slate-50 dark:hover:bg-slate-700/60 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                            Berikutnya
                        </a>
                    @else
                        <span class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-400 dark:text-slate-500 font-medium cursor-not-allowed text-xs">
                            Berikutnya
                        </span>
                    @endif
                </nav>
            </div>
        @else
            {{-- Empty State (Filtered or Truly Empty) --}}
            <x-products.empty-state
                :mode="($hasAnyData ?? false) ? 'no-results' : 'no-data'"
                :active-tab="$activeTab"
            />
        @endif
        </div>

        {{-- ==================== 6. DETAIL DRAWER ==================== --}}
        <x-products.detail-drawer :can-manage="$canManageCatalog" />

        @if($canManageCatalog)
            {{-- ==================== 7. CATALOG MODAL (DASH-15) ==================== --}}
            <x-products.catalog-modal
                :categories="$categories"
                :business-type="$dashboardBusinessType ?? null"
                :raw-material-options="$rawMaterialOptions ?? []"
                :variant-group-options="$variantGroupOptions ?? []"
                :unit-options="$unitOptions ?? []"
                :outlets="$outlets ?? []"
                :price-tiers="$priceTiers ?? []"
                :has-cloud-access="$hasCloudAccess ?? false"
            />

            {{-- ==================== 8. VARIANT GROUP MODAL ==================== --}}
            <x-products.variant-group-modal
                :raw-materials="$rawMaterialOptions ?? []"
            />
        @endif

        {{-- ==================== 9. QR PREVIEW & SCANNER MODALS ==================== --}}
        <x-products.qr-preview-modal />
        <x-ui.camera-scanner-modal />

    </main>

    {{-- ==================== CLIENT-SIDE SCRIPTS ==================== --}}
    <script>
        window.__RAW_MATERIALS__ = @json($rawMaterialOptions ?? []);
    </script>
    <script>
        function initProductsPage() {
            const root = document.querySelector('main[data-products-page="true"]');
            if (!root || root.dataset.productsInitialized === 'true') {
                return;
            }
            root.dataset.productsInitialized = 'true';

            // Drawer Elements
            const drawerWrapper = document.getElementById('productDrawerWrapper');
            const drawerBackdrop = document.getElementById('productDrawerBackdrop');
            const drawerPanel = document.getElementById('productDrawerPanel');
            const closeDrawerBtn = document.getElementById('closeProductDrawerBtn');
            const closeDrawerFooterBtn = document.getElementById('closeProductDrawerFooterBtn');
            const drawerEditCatalogBtn = document.getElementById('drawerEditCatalogBtn');

            let lastTriggerElement = null;
            let currentItemData = null;

            function formatRupiah(num) {
                const val = Number(num || 0);
                const hasFraction = Math.abs(val % 1) > 0.0001;
                const formatted = new Intl.NumberFormat('id-ID', {
                    minimumFractionDigits: hasFraction ? 2 : 0,
                    maximumFractionDigits: 2,
                }).format(val);
                return 'Rp ' + formatted;
            }

            // Basic Focus Trap for Detail Drawer
            function handleProductDrawerTrap(e) {
                if (!drawerWrapper || drawerWrapper.classList.contains('hidden')) return;

                if (e.key === 'Escape') {
                    e.preventDefault();
                    closeDrawer();
                    return;
                }

                if (e.key === 'Tab') {
                    const focusables = drawerPanel.querySelectorAll(
                        'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
                    );
                    if (focusables.length === 0) return;

                    const firstEl = focusables[0];
                    const lastEl = focusables[focusables.length - 1];

                    if (e.shiftKey) {
                        if (document.activeElement === firstEl || !drawerPanel.contains(document.activeElement)) {
                            e.preventDefault();
                            lastEl.focus();
                        }
                    } else {
                        if (document.activeElement === lastEl || !drawerPanel.contains(document.activeElement)) {
                            e.preventDefault();
                            firstEl.focus();
                        }
                    }
                }
            }

            // Safe DOM Rendering for Drawer
            function openDrawer(itemData) {
                if (!drawerWrapper || !itemData) return;
                currentItemData = itemData;

                const isService = itemData.kind === 'service';

                // Hand the row data to the DASH-15 edit modal through the drawer
                // button so the two features share one source without coupling.
                if (drawerEditCatalogBtn) {
                    drawerEditCatalogBtn.dataset.catalogKind = isService ? 'service' : 'product';
                    drawerEditCatalogBtn.dataset.catalogRaw = JSON.stringify(itemData);
                }

                // Subheading & Title
                document.getElementById('productDrawerSubheading').textContent = isService ? 'Detail Layanan' : 'Detail Produk';
                document.getElementById('productDrawerTitle').textContent = itemData.name || '-';
                document.getElementById('detailItemKind').textContent = isService ? 'Layanan' : 'Produk';

                // Image Banner
                const detailImg = document.getElementById('detailItemImage');
                const detailImgCont = document.getElementById('detailImageContainer');
                if (detailImg && detailImgCont) {
                    if (itemData.image_url) {
                        detailImg.src = itemData.image_url;
                        detailImgCont.classList.remove('hidden');
                    } else {
                        detailImg.src = '';
                        detailImgCont.classList.add('hidden');
                    }
                }

                // Status Badge (DOM Safe, non-deleted items)
                const statusBadge = document.getElementById('detailItemStatusBadge');
                statusBadge.textContent = '';
                const statusDot = document.createElement('span');
                const statusText = document.createElement('span');

                const rawStatus = itemData.status_raw || itemData.status;
                if (rawStatus === 'active') {
                    statusBadge.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[11px] font-bold bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200/60 dark:border-emerald-800/60 text-emerald-700 dark:text-emerald-400';
                    statusDot.className = 'w-1.5 h-1.5 rounded-full bg-emerald-500';
                    statusText.textContent = 'Aktif';
                } else if (rawStatus === 'inactive') {
                    statusBadge.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[11px] font-bold bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400';
                    statusDot.className = 'w-1.5 h-1.5 rounded-full bg-slate-400';
                    statusText.textContent = 'Nonaktif';
                } else {
                    statusBadge.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[11px] font-bold bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300';
                    statusDot.className = 'w-1.5 h-1.5 rounded-full bg-slate-400';
                    statusText.textContent = itemData.status || rawStatus || '-';
                }
                statusBadge.appendChild(statusDot);
                statusBadge.appendChild(statusText);

                // SKU, Barcode, Kategori
                document.getElementById('detailItemSku').textContent = itemData.sku || '-';

                const barcodeContainer = document.getElementById('detailBarcodeContainer');
                const viewQrBtn = document.getElementById('detailItemViewQrBtn');
                const isGrosirMode = @json($isGrosir ?? false);
                const canManageMode = @json($canManageCatalog ?? false);
                if (!isService && (itemData.barcode || isGrosirMode)) {
                    barcodeContainer.classList.remove('hidden');
                    document.getElementById('detailItemBarcode').textContent = itemData.barcode || 'Belum ada';
                    if (viewQrBtn) {
                        if (itemData.barcode) {
                            viewQrBtn.classList.remove('hidden');
                            viewQrBtn.innerHTML = '<i data-lucide="qr-code" class="w-3 h-3"></i><span>Lihat & Cetak QR</span>';
                            viewQrBtn.onclick = () => window.openQrModal?.(itemData.id);
                        } else if (isGrosirMode && canManageMode) {
                            viewQrBtn.classList.remove('hidden');
                            viewQrBtn.innerHTML = '<i data-lucide="plus" class="w-3 h-3"></i><span>Buat Kode & QR</span>';
                            viewQrBtn.onclick = () => window.generateQrCode?.(itemData.id, viewQrBtn);
                        } else {
                            viewQrBtn.classList.add('hidden');
                        }
                    }
                } else {
                    barcodeContainer.classList.add('hidden');
                    if (viewQrBtn) viewQrBtn.classList.add('hidden');
                }
                document.getElementById('detailItemCategory').textContent = itemData.category_name || '-';

                // Price Section
                document.getElementById('detailItemPrice').textContent = formatRupiah(itemData.price);

                const costRow = document.getElementById('detailItemCostRow');
                const pricingUnitRow = document.getElementById('detailPricingUnitRow');
                const productInventorySec = document.getElementById('detailProductInventorySection');
                const serviceOperationalSec = document.getElementById('detailServiceOperationalSection');

                const detailRecipeSec = document.getElementById('detailItemRecipeSection');

                if (isService) {
                    costRow.classList.add('hidden');
                    if (detailRecipeSec) detailRecipeSec.classList.add('hidden');
                    pricingUnitRow.classList.remove('hidden');
                    const unitStr = itemData.pricing_unit || itemData.unit || '';
                    document.getElementById('detailPricingUnit').textContent = unitStr ? `Per ${unitStr}` : '-';

                    productInventorySec.classList.add('hidden');
                    serviceOperationalSec.classList.remove('hidden');

                    let minQtyText = '-';
                    if (itemData.min_quantity !== null && itemData.min_quantity !== undefined && itemData.min_quantity !== '') {
                        const unitPart = itemData.unit ? ` ${itemData.unit}` : '';
                        const mqNum = Number(itemData.min_quantity);
                        const mqFmt = Number.isFinite(mqNum)
                            ? new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 }).format(Math.abs(mqNum) < 1e-7 ? 0 : mqNum)
                            : itemData.min_quantity;
                        minQtyText = `${mqFmt}${unitPart}`;
                    }
                    document.getElementById('detailServiceMinQty').textContent = minQtyText;
                    document.getElementById('detailServiceDuration').textContent = itemData.estimated_duration || '-';
                } else {
                    costRow.classList.remove('hidden');
                    document.getElementById('detailItemCost').textContent = formatRupiah(itemData.cost);

                    // Cost Source Badge
                    const costSourceBadge = document.getElementById('detailCostSourceBadge');
                    if (costSourceBadge) {
                        const isAutoHpp = itemData.cost_source === 'hpp';
                        costSourceBadge.textContent = isAutoHpp ? 'Otomatis HPP' : 'Manual';
                        costSourceBadge.className = isAutoHpp
                            ? 'inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300'
                            : 'inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400';
                    }

                    // HPP Row & Method Badge
                    const hppEl = document.getElementById('detailItemHpp');
                    const hppMethodBadge = document.getElementById('detailHppMethodBadge');
                    if (hppEl) {
                        hppEl.textContent = formatRupiah(itemData.hpp ?? 0);
                    }
                    if (hppMethodBadge) {
                        const methodLabels = {
                            'average': 'Rata-rata',
                            'last_purchase': 'Beli Terakhir',
                            'recipe': 'Resep (BOM)',
                            'none': 'None'
                        };
                        hppMethodBadge.textContent = methodLabels[itemData.hpp_method] || 'Rata-rata';
                    }

                    // Margin Row
                    const marginEl = document.getElementById('detailItemMargin');
                    if (marginEl) {
                        if (itemData.margin_percent !== undefined && itemData.margin_percent !== null) {
                            const pct = Number(itemData.margin_percent).toFixed(1);
                            const amt = formatRupiah(itemData.margin_amount ?? 0);
                            marginEl.textContent = `${amt} (${pct}%)`;
                            marginEl.className = Number(itemData.margin_percent) >= 0
                                ? 'font-bold tabular-nums text-emerald-600 dark:text-emerald-400'
                                : 'font-bold tabular-nums text-rose-600 dark:text-rose-400';
                        } else {
                            marginEl.textContent = '-';
                            marginEl.className = 'font-bold tabular-nums text-slate-500';
                        }
                    }

                    // Recipe Composition Section
                    const recipeItemsList = document.getElementById('detailRecipeItemsList');
                    const recipeCount = document.getElementById('detailRecipeItemCount');
                    const recipeOverheadText = document.getElementById('detailRecipeOverheadText');

                    if (detailRecipeSec && recipeItemsList) {
                        const items = itemData.recipe_items || [];
                        if (items.length > 0) {
                            detailRecipeSec.classList.remove('hidden');
                            if (recipeCount) recipeCount.textContent = `${items.length} bahan`;
                            recipeItemsList.innerHTML = items.map(ri => {
                                const subtotal = (Number(ri.quantity) * Number(ri.component_cost || 0));
                                return `
                                    <div class="flex items-center justify-between p-2 rounded-lg bg-white dark:bg-slate-900 border border-slate-200/60 dark:border-slate-800 text-[11px]">
                                        <div class="min-w-0 pr-2">
                                            <span class="font-bold text-slate-800 dark:text-slate-200 block truncate">${ri.component_name || 'Bahan'}</span>
                                            <span class="text-slate-400 dark:text-slate-500">${ri.quantity} ${ri.component_unit || 'pcs'} @ ${formatRupiah(ri.component_cost || 0)}</span>
                                        </div>
                                        <span class="font-semibold text-slate-700 dark:text-slate-300 tabular-nums shrink-0">${formatRupiah(subtotal)}</span>
                                    </div>
                                `;
                            }).join('');

                            if (recipeOverheadText) {
                                const fixed = Number(itemData.hpp_overhead_fixed || 0);
                                const pct = Number(itemData.hpp_overhead_percent || 0);
                                const parts = [];
                                if (fixed > 0) parts.push(formatRupiah(fixed));
                                if (pct > 0) parts.push(`${pct}%`);
                                recipeOverheadText.textContent = parts.length > 0 ? parts.join(' + ') : 'Rp 0';
                            }
                        } else {
                            detailRecipeSec.classList.add('hidden');
                        }
                    }

                    pricingUnitRow.classList.add('hidden');

                    productInventorySec.classList.remove('hidden');
                    serviceOperationalSec.classList.add('hidden');

                    const stockNum = parseFloat(itemData.stock || 0);
                    const minStockNum = parseFloat(itemData.min_stock || 0);
                    const unit = itemData.unit || 'pcs';
                    const fmtQty = (v) => {
                        const n = Number(v);
                        return Number.isFinite(n) ? new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 }).format(Math.abs(n) < 1e-7 ? 0 : n) : '0';
                    };

                    document.getElementById('detailItemStock').textContent = `${fmtQty(itemData.stock)} ${unit}`;
                    document.getElementById('detailItemMinStock').textContent = `${fmtQty(itemData.min_stock)} ${unit}`;
                    document.getElementById('detailItemUnit').textContent = unit;

                    // Deterministic stock status badge
                    const stockBadge = document.getElementById('detailStockBadge');
                    stockBadge.textContent = '';
                    const stockStatus = itemData.stock_status || (stockNum < 0 ? 'negative' : (stockNum === 0 ? 'empty' : (stockNum <= minStockNum ? 'low' : 'safe')));

                    if (stockStatus === 'negative') {
                        stockBadge.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 dark:bg-rose-950/80 border border-rose-300 dark:border-rose-800 text-rose-800 dark:text-rose-300';
                        stockBadge.textContent = 'Minus';
                    } else if (stockStatus === 'empty') {
                        stockBadge.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 dark:bg-rose-950/60 border border-rose-200/70 dark:border-rose-800/60 text-rose-700 dark:text-rose-400';
                        stockBadge.textContent = 'Habis';
                    } else if (stockStatus === 'low') {
                        stockBadge.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 dark:bg-amber-950/60 border border-amber-200/70 dark:border-amber-800/60 text-amber-700 dark:text-amber-400';
                        stockBadge.textContent = 'Menipis';
                    } else {
                        stockBadge.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200/70 dark:border-emerald-800/60 text-emerald-700 dark:text-emerald-400';
                        stockBadge.textContent = 'Aman';
                    }
                }

                // Show Drawer with Smooth Animation & Focus Management
                drawerWrapper.classList.remove('hidden');
                document.body.style.overflow = 'hidden';
                requestAnimationFrame(() => {
                    drawerBackdrop.classList.remove('opacity-0');
                    drawerBackdrop.classList.add('opacity-100');
                    drawerPanel.classList.remove('translate-x-full');
                    drawerPanel.classList.add('translate-x-0');
                    closeDrawerBtn?.focus();
                });

                document.addEventListener('keydown', handleProductDrawerTrap);

                if (typeof lucide !== 'undefined') lucide.createIcons();
            }

            function closeDrawer() {
                if (!drawerWrapper || drawerWrapper.classList.contains('hidden')) return;

                document.removeEventListener('keydown', handleProductDrawerTrap);

                drawerBackdrop.classList.remove('opacity-100');
                drawerBackdrop.classList.add('opacity-0');
                drawerPanel.classList.remove('translate-x-0');
                drawerPanel.classList.add('translate-x-full');

                setTimeout(() => {
                    drawerWrapper.classList.add('hidden');
                    document.body.style.overflow = '';
                    if (lastTriggerElement && typeof lastTriggerElement.focus === 'function') {
                        lastTriggerElement.focus();
                    }
                }, 300);
            }

            // Event Delegation for Opening Product / Service Drawer (works across realtime search swaps)
            root.addEventListener('click', (event) => {
                const btn = event.target instanceof Element
                    ? event.target.closest('.view-product-detail-btn, .view-service-detail-btn')
                    : null;
                if (!btn) return;
                lastTriggerElement = btn;
                const rowOrCard = btn.closest('.product-row, .product-card, .service-row, .service-card');
                if (rowOrCard) {
                    const raw = rowOrCard.getAttribute('data-raw');
                    if (raw) {
                        try {
                            const data = JSON.parse(raw);
                            openDrawer(data);
                        } catch (e) {
                            console.error('Failed to parse item data', e);
                        }
                    }
                }
            });

            // ========== REALTIME SEARCH, FILTER & PAGINATION (NO PAGE REFRESH) ==========
            (() => {
                const filterForm = document.getElementById('productsFilterForm');
                const resultsContainer = document.getElementById('catalogResultsContainer');
                const searchInput = document.getElementById('searchCatalogInput');
                const searchSpinner = document.getElementById('searchCatalogSpinner');
                const clearSearchBtn = document.getElementById('clearCatalogSearchBtn');
                const resetBtn = document.getElementById('resetFilterBtn');
                const selectIds = ['filterCategory', 'filterStatus', 'filterStockStatus'];

                if (!filterForm || !resultsContainer) return;

                let debounceTimer = null;
                let activeController = null;

                const syncClearButton = () => {
                    if (!clearSearchBtn || !searchInput) return;
                    const hasValue = searchInput.value.trim().length > 0;
                    const isLoading = searchSpinner && !searchSpinner.classList.contains('hidden');
                    clearSearchBtn.classList.toggle('hidden', !hasValue || Boolean(isLoading));
                };

                const setLoading = (loading) => {
                    if (searchSpinner) searchSpinner.classList.toggle('hidden', !loading);
                    resultsContainer.classList.toggle('opacity-60', loading);
                    syncClearButton();
                };

                const buildFilterUrl = (overrideUrl = null) => {
                    if (overrideUrl) return overrideUrl;
                    const url = new URL(filterForm.action, window.location.origin);
                    const formData = new FormData(filterForm);
                    for (const [key, rawVal] of formData.entries()) {
                        const val = String(rawVal).trim();
                        if (val === '' || val === 'all') continue;
                        url.searchParams.set(key, val);
                    }
                    return url.toString();
                };

                const fetchCatalogResults = async (overrideUrl = null) => {
                    const targetUrl = buildFilterUrl(overrideUrl);

                    if (activeController) {
                        activeController.abort();
                    }
                    activeController = new AbortController();
                    setLoading(true);

                    try {
                        const res = await fetch(targetUrl, {
                            method: 'GET',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'text/html',
                            },
                            signal: activeController.signal,
                        });

                        if (!res.ok) {
                            throw new Error('Gagal memuat data katalog.');
                        }

                        const html = await res.text();
                        const doc = new DOMParser().parseFromString(html, 'text/html');
                        const nextResults = doc.getElementById('catalogResultsContainer');

                        if (nextResults) {
                            resultsContainer.innerHTML = nextResults.innerHTML;
                            window.history.replaceState({}, '', targetUrl);
                            if (typeof lucide !== 'undefined') {
                                lucide.createIcons();
                            } else if (typeof window.initIcons === 'function') {
                                window.initIcons();
                            }
                        }
                    } catch (err) {
                        if (err?.name !== 'AbortError') {
                            console.error('Realtime catalog search error:', err);
                        }
                    } finally {
                        setLoading(false);
                    }
                };

                filterForm.addEventListener('submit', (event) => {
                    event.preventDefault();
                    if (debounceTimer) clearTimeout(debounceTimer);
                    void fetchCatalogResults();
                });

                searchInput?.addEventListener('input', () => {
                    syncClearButton();
                    if (debounceTimer) clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(() => {
                        void fetchCatalogResults();
                    }, 250);
                });

                clearSearchBtn?.addEventListener('click', () => {
                    if (!searchInput) return;
                    searchInput.value = '';
                    syncClearButton();
                    searchInput.focus();
                    if (debounceTimer) clearTimeout(debounceTimer);
                    void fetchCatalogResults();
                });

                selectIds.forEach((id) => {
                    document.getElementById(id)?.addEventListener('change', () => {
                        if (debounceTimer) clearTimeout(debounceTimer);
                        void fetchCatalogResults();
                    });
                });

                resetBtn?.addEventListener('click', (event) => {
                    event.preventDefault();
                    if (searchInput) searchInput.value = '';
                    selectIds.forEach((id) => {
                        const el = document.getElementById(id);
                        if (el) el.value = 'all';
                    });
                    syncClearButton();
                    if (debounceTimer) clearTimeout(debounceTimer);
                    void fetchCatalogResults(resetBtn.href);
                });

                resultsContainer.addEventListener('click', (event) => {
                    const link = event.target instanceof Element
                        ? event.target.closest('#catalogPagination a[href]')
                        : null;
                    if (!link) return;
                    event.preventDefault();
                    if (debounceTimer) clearTimeout(debounceTimer);
                    void fetchCatalogResults(link.href);
                });
            })();

            if (closeDrawerBtn) closeDrawerBtn.onclick = closeDrawer;
            if (closeDrawerFooterBtn) closeDrawerFooterBtn.onclick = closeDrawer;
            if (drawerBackdrop) drawerBackdrop.onclick = closeDrawer;
        }

        initProductsPage();

        if (!window.__productsListenersBound) {
            window.__productsListenersBound = true;
            document.addEventListener('DOMContentLoaded', initProductsPage);
            document.addEventListener('livewire:navigated', initProductsPage);
        }
    </script>

    @if($canManageCatalog)
        @if($errors->any())
            <script>
                window.__catalogModalOpenOnError = @json(old('kind', $activeTab === 'services' ? 'service' : ($activeTab === 'categories' ? 'category' : 'product')));
            </script>
        @endif

        {{-- DASH-15 — catalog modal: open/close, kind switching, edit prefill. --}}
        <script>
            (function () {
                if (window.__catalogModalBound) {
                    return;
                }
                window.__catalogModalBound = true;

                const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

                let lastTrigger = null;
                let currentEditingProductId = null;
                let currentHppCalculated = 0;
                let hideNewUnitBox = () => {};

                const modalEl = () => document.getElementById('catalogModal');
                const productForm = () => document.getElementById('catalogProductForm');
                const categoryForm = () => document.getElementById('catalogCategoryForm');
                const recipeContainer = () => document.getElementById('catalogRecipeItemsContainer');
                const recipeSection = () => document.getElementById('catalogRecipeSection');
                const emptyHint = () => document.getElementById('catalogRecipeEmptyHint');

                const getRawMaterials = () => {
                    let all = window.__RAW_MATERIALS__;
                    if (!all || !Array.isArray(all) || all.length === 0) {
                        const modal = modalEl();
                        let text = modal?.getAttribute('data-raw-materials') || '';
                        if (!text) {
                            const scriptEl = document.getElementById('catalogRawMaterialsData');
                            if (scriptEl) {
                                text = scriptEl.textContent ? scriptEl.textContent.trim() : '';
                                if (text.startsWith('"') && text.endsWith('"')) {
                                    text = text.slice(1, -1);
                                }
                            }
                        }
                        if (text) {
                            try {
                                const decoded = atob(text);
                                all = JSON.parse(decoded || '[]');
                            } catch (e) {
                                all = [];
                            }
                        }
                    }
                    if (!Array.isArray(all)) {
                        all = [];
                    }
                    if (currentEditingProductId) {
                        return all.filter(m => Number(m.id) !== Number(currentEditingProductId));
                    }
                    return all;
                };

                const formatRupiahVal = (val) => {
                    const num = Number(val) || 0;
                    return 'Rp ' + Math.round(num).toLocaleString('id-ID');
                };

                const updateTierAutoPreviews = () => {
                    const form = productForm();
                    if (!form) return;
                    const priceInput = form.elements.namedItem('price');
                    const basePrice = Math.max(0, parseInt(priceInput?.value || '0', 10) || 0);
                    document.querySelectorAll('[data-tier-price-input]').forEach((inp) => {
                        const tid = inp.getAttribute('data-tier-price-input');
                        const type = inp.getAttribute('data-tier-markup-type') || 'none';
                        const val = parseFloat(inp.getAttribute('data-tier-markup-value') || '0') || 0;
                        const roundUnit = parseInt(inp.getAttribute('data-tier-rounding-unit') || '0', 10) || 0;
                        let autoPrice = basePrice;
                        if (type === 'percent') {
                            autoPrice = basePrice * (1 + val / 100);
                        } else if (type === 'fixed') {
                            autoPrice = basePrice + val;
                        }
                        autoPrice = Math.round(autoPrice);
                        if (roundUnit > 0) {
                            autoPrice = Math.round(autoPrice / roundUnit) * roundUnit;
                        }
                        autoPrice = Math.max(0, autoPrice);
                        const formatted = 'Rp ' + autoPrice.toLocaleString('id-ID');
                        inp.placeholder = 'Auto: ' + formatted;
                        const badge = document.querySelector('[data-tier-auto-preview="' + tid + '"]');
                        if (badge) {
                            badge.textContent = '(Auto: ' + formatted + ')';
                        }
                    });
                };

                const updateLiveCalculations = () => {
                    const form = productForm();
                    if (!form) return;
                    updateTierAutoPreviews();

                    const priceInput = form.elements.namedItem('price');
                    const costInput = form.elements.namedItem('cost');
                    const costSourceSelect = form.elements.namedItem('cost_source');
                    const hppMethodSelect = form.elements.namedItem('hpp_method');
                    const overheadFixedInput = form.elements.namedItem('hpp_overhead_fixed');
                    const overheadPercentInput = form.elements.namedItem('hpp_overhead_percent');

                    const hppMethod = hppMethodSelect ? hppMethodSelect.value : 'average';
                    const costSource = costSourceSelect ? costSourceSelect.value : 'manual';
                    const sellingPrice = parseFloat(priceInput?.value) || 0;

                    // If recipe method: calculate recipe total
                    let recipeMaterialsSubtotal = 0;
                    const container = recipeContainer();
                    if (container) {
                        const rows = container.querySelectorAll('.recipe-row');
                        rows.forEach(row => {
                            const select = row.querySelector('.recipe-component-select');
                            const qtyInput = row.querySelector('.recipe-qty-input');
                            const subtotalEl = row.querySelector('.recipe-row-subtotal');
                            const unitEl = row.querySelector('.recipe-row-unit');

                            const selectedOption = select?.selectedOptions?.[0];
                            const hasSelection = Boolean(select?.value);
                            const componentCost = hasSelection ? (parseFloat(selectedOption?.dataset?.cost) || 0) : 0;
                            const componentUnit = hasSelection ? (selectedOption?.dataset?.unit || '-') : '-';
                            const qty = parseFloat(qtyInput?.value) || 0;

                            if (unitEl) unitEl.textContent = componentUnit;
                            const rowSubtotal = componentCost * qty;
                            if (subtotalEl) subtotalEl.textContent = formatRupiahVal(rowSubtotal);

                            recipeMaterialsSubtotal += rowSubtotal;
                        });
                    }

                    const overheadFixed = parseFloat(overheadFixedInput?.value) || 0;
                    const overheadPercent = parseFloat(overheadPercentInput?.value) || 0;
                    const overheadFromPercent = (recipeMaterialsSubtotal * overheadPercent) / 100;
                    const totalOverhead = overheadFixed + overheadFromPercent;
                    const totalRecipeHpp = recipeMaterialsSubtotal + totalOverhead;

                    // Update recipe preview elements
                    const matSubtotalEl = document.getElementById('catalogRecipeMaterialsSubtotal');
                    const ovhSubtotalEl = document.getElementById('catalogRecipeOverheadSubtotal');
                    const totalEstEl = document.getElementById('catalogRecipeTotalEstimate');
                    if (matSubtotalEl) matSubtotalEl.textContent = formatRupiahVal(recipeMaterialsSubtotal);
                    if (ovhSubtotalEl) ovhSubtotalEl.textContent = formatRupiahVal(totalOverhead);
                    if (totalEstEl) totalEstEl.textContent = formatRupiahVal(totalRecipeHpp);

                    // Calculated HPP display
                    const hppDisplayEl = document.getElementById('catalogHppCalculatedDisplay');
                    let effectiveHpp = currentHppCalculated;
                    if (hppMethod === 'recipe' || recipeMaterialsSubtotal > 0) {
                        effectiveHpp = totalRecipeHpp;
                    }
                    if (hppDisplayEl) {
                        hppDisplayEl.textContent = formatRupiahVal(effectiveHpp);
                    }

                    // If cost_source is 'hpp' or recipe has materials, auto-sync cost input with effective HPP!
                    if ((costSource === 'hpp' || recipeMaterialsSubtotal > 0) && costInput) {
                        costInput.value = effectiveHpp > 0 ? (effectiveHpp % 1 === 0 ? effectiveHpp : effectiveHpp.toFixed(2)) : '0';
                    }

                    // Promo discount badge calculation
                    const promoInput = form.elements.namedItem('promo_price');
                    const promoPrice = parseFloat(promoInput?.value) || 0;
                    const promoBadge = document.getElementById('catalogPromoDiscountBadge');
                    if (promoBadge) {
                        if (promoPrice > 0 && sellingPrice > 0 && promoPrice < sellingPrice) {
                            const discountPct = Math.round(((sellingPrice - promoPrice) / sellingPrice) * 100);
                            promoBadge.textContent = `-${discountPct}% (Hemat ${formatRupiahVal(sellingPrice - promoPrice)})`;
                            promoBadge.classList.remove('hidden');
                        } else {
                            promoBadge.classList.add('hidden');
                        }
                    }

                    // Margin badge calculation
                    const activeCost = parseFloat(costInput?.value) || 0;
                    const marginBadge = document.getElementById('catalogMarginBadge');
                    if (marginBadge) {
                        if (sellingPrice > 0) {
                            const marginAmt = sellingPrice - activeCost;
                            const marginPct = (marginAmt / sellingPrice) * 100;
                            const sign = marginPct >= 0 ? '+' : '';
                            marginBadge.textContent = `Margin: ${formatRupiahVal(marginAmt)} (${sign}${marginPct.toFixed(1)}%)`;
                            marginBadge.className = marginPct >= 0
                                ? 'inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300'
                                : 'inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300';
                        } else {
                            marginBadge.textContent = 'Margin: --';
                            marginBadge.className = 'inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400';
                        }
                    }
                };

                const reindexRecipeRows = () => {
                    const container = recipeContainer();
                    if (!container) return;
                    const rows = container.querySelectorAll('.recipe-row');
                    if (rows.length === 0) {
                        if (emptyHint()) emptyHint().classList.remove('hidden');
                    } else {
                        if (emptyHint()) emptyHint().classList.add('hidden');
                    }
                    rows.forEach((r, idx) => {
                        const sel = r.querySelector('.recipe-component-select');
                        const qty = r.querySelector('.recipe-qty-input');
                        if (sel) sel.name = `recipe_items[${idx}][component_product_id]`;
                        if (qty) qty.name = `recipe_items[${idx}][quantity]`;
                    });
                };

                const clearRecipeRows = () => {
                    const container = recipeContainer();
                    if (!container) return;
                    container.innerHTML = '';
                };

                const addRecipeRow = (item = null) => {
                    const container = recipeContainer();
                    if (!container) return;

                    const hppMethodSelect = document.getElementById('catalogHppMethod');
                    if (hppMethodSelect && hppMethodSelect.value !== 'recipe') {
                        hppMethodSelect.value = 'recipe';
                    }
                    const costSourceSelect = document.getElementById('catalogCostSource');
                    if (costSourceSelect && !item) {
                        costSourceSelect.value = 'hpp';
                    }

                    const rowIndex = container.querySelectorAll('.recipe-row').length;
                    const rawMaterials = getRawMaterials();

                    const row = document.createElement('div');
                    row.className = 'recipe-row flex flex-col sm:flex-row items-stretch sm:items-center gap-2 p-2.5 rounded-xl border border-slate-200/90 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs shadow-xs';

                    const selectedCompId = item ? (item.component_product_id || item.id) : '';
                    const initialQty = item ? (item.quantity ?? 1) : 1;

                    let optionsHtml = '<option value="">-- Pilih Bahan Baku --</option>';
                    if (rawMaterials.length === 0) {
                        optionsHtml = '<option value="">(Belum ada data bahan baku di tab Persediaan)</option>';
                    }
                    rawMaterials.forEach(mat => {
                        const isSel = String(mat.id) === String(selectedCompId) ? 'selected' : '';
                        optionsHtml += `<option value="${mat.id}" data-cost="${mat.cost}" data-unit="${mat.unit}" ${isSel}>${mat.name} (${mat.sku}) — Rp ${Math.round(mat.cost).toLocaleString('id-ID')}/${mat.unit}</option>`;
                    });

                    row.innerHTML = `
                        <div class="flex-1 min-w-0">
                            <select name="recipe_items[${rowIndex}][component_product_id]" class="recipe-component-select w-full h-9 px-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-xs font-semibold text-slate-900 dark:text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                                ${optionsHtml}
                            </select>
                        </div>
                        <div class="flex items-center gap-1.5 w-full sm:w-36">
                            <input type="number" name="recipe_items[${rowIndex}][quantity]" step="any" min="0.0001" value="${initialQty}" placeholder="Takaran" class="recipe-qty-input w-20 h-9 px-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 text-xs text-right text-slate-900 dark:text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                            <span class="recipe-row-unit text-[11px] font-semibold text-slate-500 dark:text-slate-400 w-12 truncate">-</span>
                        </div>
                        <div class="flex items-center justify-between sm:justify-end gap-2 w-full sm:w-32">
                            <span class="recipe-row-subtotal font-bold text-slate-800 dark:text-slate-200 text-xs tabular-nums text-right">Rp 0</span>
                            <button type="button" class="recipe-remove-btn p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors" title="Hapus Bahan">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                            </button>
                        </div>
                    `;

                    container.appendChild(row);

                    const sel = row.querySelector('.recipe-component-select');
                    const qty = row.querySelector('.recipe-qty-input');
                    const removeBtn = row.querySelector('.recipe-remove-btn');

                    sel?.addEventListener('change', updateLiveCalculations);
                    qty?.addEventListener('input', updateLiveCalculations);
                    removeBtn?.addEventListener('click', () => {
                        row.remove();
                        reindexRecipeRows();
                        updateLiveCalculations();
                    });

                    if (emptyHint()) emptyHint().classList.add('hidden');
                    updateLiveCalculations();
                };

                const setValue = (form, name, value) => {
                    const field = form.elements.namedItem(name);
                    if (field) {
                        const val = value === null || value === undefined ? '' : value;
                        if (name === 'unit' && field.tagName === 'SELECT') {
                            if (val) {
                                const lowerVal = String(val).toLowerCase().trim();
                                let option = Array.from(field.options).find(o => o.value.toLowerCase() === lowerVal);
                                if (!option) {
                                    option = document.createElement('option');
                                    option.value = lowerVal;
                                    option.textContent = lowerVal;
                                    const newOpt = field.querySelector('option[value="__new__"]');
                                    if (newOpt) {
                                        field.insertBefore(option, newOpt);
                                    } else {
                                        field.appendChild(option);
                                    }
                                }
                                field.value = option.value;
                            } else {
                                field.value = '';
                            }
                            return;
                        }
                        field.value = val;
                    }
                };

                const applyKind = (form, kind, editing) => {
                    form.querySelectorAll('[data-catalog-field="product"], [data-catalog-field="service"]').forEach((group) => {
                        group.classList.toggle('hidden', group.getAttribute('data-catalog-field') !== kind);
                    });

                    const skuHint = document.getElementById('catalogProductSkuHint');
                    if (skuHint) {
                        skuHint.textContent = kind === 'service' ? '(opsional)' : '(wajib)';
                    }
                };

                const setHeading = (subtitle, title) => {
                    const subEl = document.getElementById('catalogModalSubtitle');
                    const titleEl = document.getElementById('catalogModalTitle');
                    if (subEl) subEl.textContent = subtitle;
                    if (titleEl) titleEl.textContent = title;
                };

                const generateRandomSku = (overrideKind = null, overrideSellable = null) => {
                    const chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
                    let code = '';
                    for (let i = 0; i < 6; i++) {
                        code += chars.charAt(Math.floor(Math.random() * chars.length));
                    }
                    const form = productForm();
                    const kind = overrideKind !== null ? overrideKind : (form?.elements.namedItem('kind')?.value || 'product');
                    const sellableCheckbox = document.getElementById('catalogProductIsSellable');
                    const isSellable = overrideSellable !== null ? overrideSellable : (sellableCheckbox ? sellableCheckbox.checked : true);

                    let prefix = 'SKU';
                    if (kind === 'service') {
                        prefix = 'SRV';
                    } else if (!isSellable) {
                        prefix = 'RAW';
                    }

                    return `${prefix}-${code}`;
                };

                const handleGenerateSku = () => {
                    const skuInput = document.getElementById('catalogProductSku');
                    if (!skuInput) return;
                    skuInput.value = generateRandomSku();
                    skuInput.dispatchEvent(new Event('input', { bubbles: true }));
                    skuInput.dispatchEvent(new Event('change', { bubbles: true }));
                };

                const generateRandomBarcode = () => {
                    const chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
                    let code = '';
                    for (let i = 0; i < 8; i++) {
                        code += chars.charAt(Math.floor(Math.random() * chars.length));
                    }
                    return `NXP-${code}`;
                };

                const handleGenerateBarcode = () => {
                    const barcodeInput = document.getElementById('catalogProductBarcode');
                    if (!barcodeInput) return;
                    barcodeInput.value = generateRandomBarcode();
                    barcodeInput.dispatchEvent(new Event('input', { bubbles: true }));
                    barcodeInput.dispatchEvent(new Event('change', { bubbles: true }));
                    barcodeInput.focus();
                };

                const handleScanBarcodeForm = () => {
                    if (!window.CameraScanner || typeof window.CameraScanner.open !== 'function') {
                        return;
                    }
                    window.CameraScanner.open((code) => {
                        const barcodeInput = document.getElementById('catalogProductBarcode');
                        if (barcodeInput && code) {
                            barcodeInput.value = String(code).trim();
                            barcodeInput.dispatchEvent(new Event('input', { bubbles: true }));
                            barcodeInput.dispatchEvent(new Event('change', { bubbles: true }));
                            barcodeInput.focus();
                        }
                    });
                };

                const applySupplyMode = (isSupply, isExplicitSupplyModal = false) => {
                    const priceContainer = document.getElementById('catalogProductPriceContainer');
                    const promoPriceContainer = document.getElementById('catalogProductPromoPriceContainer');
                    const supplyCostContainer = document.getElementById('catalogSupplyCostContainer');
                    const supplyCostInput = document.getElementById('catalogSupplyCostInput');
                    const priceInput = document.getElementById('catalogProductPrice');
                    const costInput = document.getElementById('catalogProductCost');
                    const nameLabel = document.getElementById('catalogProductNameLabel');
                    const nameInput = document.getElementById('catalogProductName');
                    const sellableCheck = document.getElementById('catalogProductIsSellable');
                    const sellableHidden = document.getElementById('catalogProductIsSellableHidden');
                    const sellableWrapper = document.getElementById('catalogProductSellableCheckboxContainer');
                    const supplyNotice = document.getElementById('catalogSupplyNotice');
                    const hppCard = document.getElementById('catalogHppCard');
                    const variantSec = document.getElementById('catalogVariantGroupsSection');
                    const recipeSec = recipeSection();
                    const unitContainer = document.getElementById('catalogProductUnitContainer');
                    const skuContainer = document.getElementById('catalogSkuContainer');
                    const imageContainer = document.getElementById('catalogProductImageContainer');

                    if (isSupply) {
                        if (imageContainer) imageContainer.classList.add('hidden');
                        if (unitContainer) unitContainer.classList.remove('hidden');
                        if (skuContainer) {
                            skuContainer.classList.remove('sm:col-span-2');
                            skuContainer.classList.add('sm:col-span-1');
                        }
                        if (priceContainer) priceContainer.classList.add('hidden');
                        if (promoPriceContainer) promoPriceContainer.classList.add('hidden');
                        if (supplyCostContainer) supplyCostContainer.classList.remove('hidden');
                        if (priceInput) {
                            priceInput.required = false;
                            priceInput.value = '0';
                        }
                        if (supplyCostInput && costInput) {
                            supplyCostInput.value = costInput.value || '0';
                        }
                        if (nameLabel) nameLabel.textContent = 'Nama Bahan Baku';
                        if (nameInput) nameInput.placeholder = 'Contoh: Biji Kopi, Susu UHT, Gula Cair, Paper Cup...';
                        if (hppCard) hppCard.classList.add('hidden');
                        if (variantSec) variantSec.classList.add('hidden');
                        if (recipeSec) recipeSec.classList.add('hidden');

                        if (sellableCheck) sellableCheck.checked = false;
                        if (sellableHidden) sellableHidden.value = '0';

                        if (isExplicitSupplyModal) {
                            if (sellableWrapper) sellableWrapper.classList.add('hidden');
                            if (supplyNotice) supplyNotice.classList.remove('hidden');
                        } else {
                            if (sellableWrapper) sellableWrapper.classList.remove('hidden');
                            if (supplyNotice) supplyNotice.classList.add('hidden');
                        }
                    } else {
                        if (imageContainer) imageContainer.classList.remove('hidden');
                        if (unitContainer) unitContainer.classList.remove('hidden');
                        if (skuContainer) {
                            skuContainer.classList.remove('sm:col-span-2');
                            skuContainer.classList.add('sm:col-span-1');
                        }
                        const unitSelect = document.getElementById('catalogProductUnit');
                        if (unitSelect && (!unitSelect.value || unitSelect.value === '__new__')) {
                            unitSelect.value = 'pcs';
                        }
                        if (priceContainer) priceContainer.classList.remove('hidden');
                        if (promoPriceContainer) promoPriceContainer.classList.remove('hidden');
                        if (supplyCostContainer) supplyCostContainer.classList.add('hidden');
                        if (priceInput) {
                            priceInput.required = true;
                            if (priceInput.value === '0') priceInput.value = '';
                        }
                        if (nameLabel) nameLabel.textContent = 'Nama Produk';
                        if (nameInput) nameInput.placeholder = 'Nama produk...';
                        if (hppCard) hppCard.classList.remove('hidden');
                        if (variantSec) variantSec.classList.remove('hidden');
                        if (recipeSec) recipeSec.classList.remove('hidden');
                        if (sellableWrapper) sellableWrapper.classList.remove('hidden');
                        if (supplyNotice) supplyNotice.classList.add('hidden');
                        if (sellableCheck) sellableCheck.checked = true;
                        if (sellableHidden) sellableHidden.value = '1';
                    }
                };

                const showProductForm = (form) => {
                    form.classList.remove('hidden');
                    form.classList.add('flex');
                    const catF = categoryForm();
                    if (catF) {
                        catF.classList.add('hidden');
                        catF.classList.remove('flex');
                    }
                };

                const showCategoryForm = (form) => {
                    form.classList.remove('hidden');
                    form.classList.add('flex');
                    const prodF = productForm();
                    if (prodF) {
                        prodF.classList.add('hidden');
                        prodF.classList.remove('flex');
                    }
                };

                const open = (trigger) => {
                    const el = modalEl();
                    if (!el) return;

                    lastTrigger = trigger || null;
                    el.classList.remove('hidden');
                    document.body.style.overflow = 'hidden';

                    // Reset scroll to top so user always sees the beginning of the form
                    const activeForm = productForm()?.classList.contains('hidden') ? categoryForm() : productForm();
                    const formBody = activeForm?.querySelector('.overflow-y-auto');
                    if (formBody) {
                        formBody.scrollTop = 0;
                    }

                    requestAnimationFrame(() => {
                        const focusables = Array.from(el.querySelectorAll(focusableSelector));
                        if (focusables.length > 0) {
                            focusables[0].focus({ preventScroll: true });
                        } else {
                            el.focus({ preventScroll: true });
                        }
                    });
                };

                const close = () => {
                    const scannerModal = document.getElementById('cameraScannerModal');
                    if (scannerModal && !scannerModal.classList.contains('hidden')) return;

                    const qrModal = document.getElementById('productQrModal');
                    if (qrModal && !qrModal.classList.contains('hidden')) return;

                    const el = modalEl();
                    if (!el || el.classList.contains('hidden')) return;

                    el.classList.add('hidden');
                    document.body.style.overflow = '';
                    hideNewUnitBox();

                    if (lastTrigger && document.contains(lastTrigger) && typeof lastTrigger.focus === 'function') {
                        lastTrigger.focus({ preventScroll: true });
                    }
                    lastTrigger = null;
                };

                // Product Image Handlers
                const imageInput = () => document.getElementById('catalogProductImageInput');
                const imagePreview = () => document.getElementById('catalogProductImagePreview');
                const imagePlaceholder = () => document.getElementById('catalogProductImagePlaceholder');
                const btnChooseImageText = () => document.getElementById('btnChooseProductImageText');
                const btnRemoveImage = () => document.getElementById('btnRemoveProductImage');
                const removeImageHidden = () => document.getElementById('catalogProductRemoveImage');

                const resetProductImagePreview = () => {
                    const input = imageInput();
                    const prev = imagePreview();
                    const ph = imagePlaceholder();
                    const btnRem = btnRemoveImage();
                    const txt = btnChooseImageText();
                    const hidden = removeImageHidden();

                    if (input) input.value = '';
                    if (prev) {
                        prev.src = '';
                        prev.classList.add('hidden');
                    }
                    if (ph) ph.classList.remove('hidden');
                    if (btnRem) btnRem.classList.add('hidden');
                    if (txt) txt.textContent = 'Pilih Foto';
                    if (hidden) hidden.value = '0';
                };

                const setProductImagePreview = (url) => {
                    const prev = imagePreview();
                    const ph = imagePlaceholder();
                    const btnRem = btnRemoveImage();
                    const txt = btnChooseImageText();
                    const hidden = removeImageHidden();

                    if (url && prev) {
                        prev.src = url;
                        prev.classList.remove('hidden');
                        if (ph) ph.classList.add('hidden');
                        if (btnRem) btnRem.classList.remove('hidden');
                        if (txt) txt.textContent = 'Ganti Foto';
                        if (hidden) hidden.value = '0';
                    } else {
                        resetProductImagePreview();
                    }
                };

                const openCreate = (kind, trigger) => {
                    const form = productForm();
                    const catForm = categoryForm();
                    const el = modalEl();
                    if (!form || !catForm || !el) return;

                    resetProductImagePreview();

                    if (kind === 'category') {
                        catForm.reset();
                        catForm.setAttribute('action', catForm.dataset.storeUrl);
                        setValue(catForm, '_method', 'POST');
                        setValue(catForm, 'status', 'active');
                        showCategoryForm(catForm);
                        setHeading('Tambah', 'Kategori');
                    } else {
                        form.reset();
                        form.setAttribute('action', form.dataset.storeUrl);
                        setValue(form, '_method', 'POST');
                        setValue(form, 'kind', kind);
                        setValue(form, 'status', 'active');
                        setValue(form, 'stock', '0');
                        setValue(form, 'min_stock', '0');
                        setValue(form, 'min_quantity', '0');

                        currentEditingProductId = null;
                        currentHppCalculated = 0;
                        clearRecipeRows();
                        if (emptyHint()) emptyHint().classList.remove('hidden');

                        const isSupply = trigger?.getAttribute('data-catalog-target') === 'supply'
                            || trigger?.getAttribute('data-catalog-kind') === 'supply'
                            || (!trigger && new URLSearchParams(window.location.search).get('tab') === 'supplies')
                            || (new URLSearchParams(window.location.search).get('tab') === 'supplies' && trigger?.id === 'addCatalogBtn');

                        setValue(form, 'cost', '0');
                        setValue(form, 'cost_source', isSupply ? 'manual' : 'hpp');
                        setValue(form, 'hpp_method', isSupply ? 'average' : 'recipe');
                        setValue(form, 'hpp_overhead_fixed', '0');
                        setValue(form, 'hpp_overhead_percent', '0');
                        if (recipeSection()) recipeSection().classList.toggle('hidden', isSupply);
                        const calcAtCreate = document.getElementById('catalogHppCalculatedAt');
                        if (calcAtCreate) calcAtCreate.textContent = '';

                        // Reset variant group checkboxes
                        document.querySelectorAll('.product-variant-group-checkbox').forEach(cb => {
                            cb.checked = false;
                        });

                        if (isSupply) {
                            setValue(form, 'price', '0');
                            setValue(form, 'promo_price', '');
                            const supplyCostInput = document.getElementById('catalogSupplyCostInput');
                            if (supplyCostInput) supplyCostInput.value = '0';
                        } else {
                            setValue(form, 'promo_price', '');
                            // Produk (menu): sediakan 1 baris input bahan agar user langsung bisa input komposisi
                            const rawMaterials = getRawMaterials();
                            if (rawMaterials.length > 0) {
                                addRecipeRow();
                            }
                        }

                        updateLiveCalculations();

                        const defaultUnit = isSupply ? 'gram' : (el.dataset.defaultUnit || 'pcs');
                        if (!form.elements.namedItem('unit').value) {
                            setValue(form, 'unit', defaultUnit);
                        }
                        if (kind === 'service' && !form.elements.namedItem('pricing_unit').value) {
                            setValue(form, 'pricing_unit', defaultUnit);
                        }

                        // Auto-fill fresh generated SKU on create
                        const skuInput = document.getElementById('catalogProductSku');
                        if (skuInput) {
                            skuInput.value = generateRandomSku(kind, !isSupply);
                        }

                        const stockLabel = document.getElementById('catalogProductStockLabel');
                        const stockHint = document.getElementById('catalogProductStockHint');
                        if (stockLabel) {
                            stockLabel.textContent = isSupply ? 'Stok Awal Bahan' : 'Stok Awal';
                        }
                        if (stockHint) {
                            stockHint.textContent = 'Stok awal barang (dapat berupa pecahan atau negatif).';
                        }

                        applyKind(form, kind, false);
                        applySupplyMode(isSupply, isSupply);
                        const outletSection = document.getElementById('catalogOutletPricesSection');
                        if (outletSection) outletSection.classList.toggle('hidden', isSupply);
                        const tierSection = document.getElementById('catalogTierPricesSection');
                        if (tierSection) tierSection.classList.toggle('hidden', isSupply);
                        document.querySelectorAll('[data-outlet-price-input]').forEach((inp) => { inp.value = ''; });
                        document.querySelectorAll('[data-outlet-promo-price-input]').forEach((inp) => { inp.value = ''; });
                        document.querySelectorAll('[data-outlet-available-input]').forEach((cb) => { cb.checked = true; });
                        document.querySelectorAll('[data-tier-price-input]').forEach((inp) => { inp.value = ''; });
                        updateTierAutoPreviews();
                        showProductForm(form);
                        if (kind === 'service') {
                            setHeading('Tambah', 'Layanan');
                        } else if (isSupply) {
                            setHeading('Tambah', 'Bahan Baku');
                        } else {
                            setHeading('Tambah', 'Produk');
                        }
                    }

                    open(trigger);
                };

                const openEdit = (kind, raw, trigger) => {
                    if (!raw) return;

                    resetProductImagePreview();

                    if (kind === 'category') {
                        const catForm = categoryForm();
                        if (!catForm) return;
                        showCategoryForm(catForm);
                        catForm.reset();
                        catForm.setAttribute('action', catForm.dataset.updateUrlTemplate.replace('__ID__', raw.id));
                        setValue(catForm, '_method', 'PATCH');
                        setValue(catForm, 'name', raw.name || '');
                        setValue(catForm, 'status', raw.status_raw || raw.status || 'active');
                        setHeading('Edit', 'Kategori');
                        open(trigger);

                        return;
                    }

                    const form = productForm();
                    if (!form) return;
                    showProductForm(form);
                    form.reset();
                    form.setAttribute('action', form.dataset.updateUrlTemplate.replace('__ID__', raw.id));
                    setValue(form, '_method', 'PATCH');
                    setValue(form, 'kind', kind);
                    setValue(form, 'name', raw.name || '');
                    setValue(form, 'category_id', raw.category_id === null || raw.category_id === undefined ? '' : raw.category_id);
                    setValue(form, 'price', raw.price ?? '');
                    setValue(form, 'promo_price', raw.promo_price ?? '');
                    setValue(form, 'sku', raw.sku || '');
                    setValue(form, 'unit', raw.unit || '');
                    setValue(form, 'status', raw.status_raw || raw.status || 'active');

                    if (raw.image_url) {
                        setProductImagePreview(raw.image_url);
                    }

                    const outletPrices = raw.outlet_prices || {};
                    document.querySelectorAll('[data-outlet-price-input]').forEach((inp) => {
                        const oid = inp.getAttribute('data-outlet-price-input');
                        const row = outletPrices[oid] || {};
                        inp.value = row.price !== null && row.price !== undefined ? row.price : '';
                    });
                    document.querySelectorAll('[data-outlet-promo-price-input]').forEach((inp) => {
                        const oid = inp.getAttribute('data-outlet-promo-price-input');
                        const row = outletPrices[oid] || {};
                        inp.value = row.promo_price !== null && row.promo_price !== undefined ? row.promo_price : '';
                    });
                    document.querySelectorAll('[data-outlet-available-input]').forEach((cb) => {
                        const oid = cb.getAttribute('data-outlet-available-input');
                        const row = outletPrices[oid];
                        cb.checked = !row || row.is_available !== false;
                    });

                    const tierPrices = raw.tier_prices || {};
                    const tierSection = document.getElementById('catalogTierPricesSection');
                    const isSupplyItem = kind !== 'service' && (raw.is_sellable === false || raw.is_sellable === 0);
                    if (tierSection) tierSection.classList.toggle('hidden', isSupplyItem);
                    document.querySelectorAll('[data-tier-price-input]').forEach((inp) => {
                        const tid = inp.getAttribute('data-tier-price-input');
                        const val = tierPrices[tid];
                        inp.value = val !== null && val !== undefined ? val : '';
                    });
                    updateTierAutoPreviews();

                    if (kind === 'service') {
                        setValue(form, 'pricing_unit', raw.pricing_unit || '');
                        setValue(form, 'min_quantity', raw.min_quantity !== null && raw.min_quantity !== undefined ? (parseFloat(raw.min_quantity) || 0) : '0');
                        setValue(form, 'estimated_duration', raw.estimated_duration || '');
                        applyKind(form, kind, true);
                        applySupplyMode(false, false);
                        setHeading('Edit', 'Layanan');
                        open(trigger);
                    } else {
                        currentEditingProductId = raw.id || null;
                        currentHppCalculated = parseFloat(raw.hpp) || 0;
                        setValue(form, 'barcode', raw.barcode || '');
                        setValue(form, 'cost', raw.cost !== null && raw.cost !== undefined ? (parseFloat(raw.cost) || 0) : '0');
                        setValue(form, 'stock', raw.stock !== null && raw.stock !== undefined ? (parseFloat(raw.stock) || 0) : '0');
                        setValue(form, 'min_stock', raw.min_stock !== null && raw.min_stock !== undefined ? (parseFloat(raw.min_stock) || 0) : '0');
                        setValue(form, 'cost_source', raw.cost_source || 'manual');
                        setValue(form, 'hpp_method', raw.hpp_method || 'average');
                        setValue(form, 'hpp_overhead_fixed', raw.hpp_overhead_fixed ?? '0');
                        setValue(form, 'hpp_overhead_percent', raw.hpp_overhead_percent ?? '0');

                        const isSellable = raw.is_sellable !== false && raw.is_sellable !== 0;
                        const isSupply = !isSellable;

                        const stockLabel = document.getElementById('catalogProductStockLabel');
                        const stockHint = document.getElementById('catalogProductStockHint');
                        if (stockLabel) {
                            stockLabel.textContent = isSupply ? 'Stok Bahan Baku' : 'Stok Produk';
                        }
                        if (stockHint) {
                            stockHint.textContent = 'Jumlah stok saat ini. Ubah nilai untuk menambah atau menyesuaikan stok.';
                        }

                        const calcAtEdit = document.getElementById('catalogHppCalculatedAt');
                        if (calcAtEdit) {
                            calcAtEdit.textContent = raw.hpp_calculated_at ? `(${raw.hpp_calculated_at})` : '';
                        }

                        clearRecipeRows();
                        if (raw.recipe_items && raw.recipe_items.length > 0) {
                            raw.recipe_items.forEach(ri => addRecipeRow(ri));
                        } else {
                            if (emptyHint()) emptyHint().classList.remove('hidden');
                        }

                        if (recipeSection()) recipeSection().classList.toggle('hidden', isSupply);

                        // Pre-check variant groups
                        const selectedGroupIds = (raw.variant_group_ids || []).map(String);
                        document.querySelectorAll('.product-variant-group-checkbox').forEach(cb => {
                            cb.checked = selectedGroupIds.includes(String(cb.value));
                        });

                        updateLiveCalculations();

                        applyKind(form, kind, true);
                        applySupplyMode(isSupply, isSupply);
                        const supplyCostInput = document.getElementById('catalogSupplyCostInput');
                        if (supplyCostInput) {
                            supplyCostInput.value = raw.cost ?? '0';
                        }
                        setHeading('Edit', kind === 'service' ? 'Layanan' : (isSupply ? 'Bahan Baku' : 'Produk'));
                        open(trigger);
                    }
                };

                const parseRaw = (el) => {
                    const raw = el.getAttribute('data-catalog-raw');
                    if (!raw) return null;
                    try {
                        return JSON.parse(raw);
                    } catch (error) {
                        return null;
                    }
                };

                // Dynamic Unit Helpers
                let lastValidUnit = 'pcs';

                const showNewUnitBox = () => {
                    const inlineNewUnitBox = document.getElementById('inlineNewUnitBox');
                    const newUnitError = document.getElementById('newUnitError');
                    const newUnitInput = document.getElementById('newUnitInput');
                    if (!inlineNewUnitBox) return;
                    inlineNewUnitBox.classList.remove('hidden');
                    if (newUnitError) newUnitError.classList.add('hidden');
                    if (newUnitInput) {
                        newUnitInput.value = '';
                        newUnitInput.focus();
                    }
                };

                hideNewUnitBox = () => {
                    const inlineNewUnitBox = document.getElementById('inlineNewUnitBox');
                    const newUnitError = document.getElementById('newUnitError');
                    const unitSelect = document.getElementById('catalogProductUnit');
                    if (!inlineNewUnitBox) return;
                    inlineNewUnitBox.classList.add('hidden');
                    if (newUnitError) newUnitError.classList.add('hidden');
                    if (unitSelect && unitSelect.value === '__new__') {
                        unitSelect.value = lastValidUnit || 'pcs';
                    }
                };

                const toggleNewUnitBox = () => {
                    const inlineNewUnitBox = document.getElementById('inlineNewUnitBox');
                    if (inlineNewUnitBox && !inlineNewUnitBox.classList.contains('hidden')) {
                        hideNewUnitBox();
                    } else {
                        showNewUnitBox();
                    }
                };

                const submitNewUnit = async () => {
                    const newUnitInput = document.getElementById('newUnitInput');
                    const unitSelect = document.getElementById('catalogProductUnit');
                    const newUnitError = document.getElementById('newUnitError');
                    const btnSaveNewUnit = document.getElementById('btnSaveNewUnit');
                    if (!newUnitInput || !unitSelect) return;
                    const val = newUnitInput.value.trim().toLowerCase();
                    if (!val) {
                        if (newUnitError) {
                            newUnitError.textContent = 'Nama satuan tidak boleh kosong.';
                            newUnitError.classList.remove('hidden');
                        }
                        return;
                    }

                    if (btnSaveNewUnit) btnSaveNewUnit.disabled = true;

                    try {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
                        const res = await fetch('{{ route('products.units.store') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({ name: val }),
                        });

                        const data = await res.json();
                        if (res.ok && data.success) {
                            const unitName = data.unit.name;
                            let opt = Array.from(unitSelect.options).find(o => o.value.toLowerCase() === unitName.toLowerCase());
                            if (!opt) {
                                opt = document.createElement('option');
                                opt.value = unitName;
                                opt.textContent = unitName;
                                const newOpt = unitSelect.querySelector('option[value="__new__"]');
                                if (newOpt) {
                                    unitSelect.insertBefore(opt, newOpt);
                                } else {
                                    unitSelect.appendChild(opt);
                                }
                            }
                            unitSelect.value = opt.value;
                            lastValidUnit = opt.value;
                            hideNewUnitBox();
                        } else {
                            if (newUnitError) {
                                newUnitError.textContent = data.message || 'Gagal menyimpan satuan.';
                                newUnitError.classList.remove('hidden');
                            }
                        }
                    } catch (err) {
                        if (newUnitError) {
                            newUnitError.textContent = 'Terjadi kesalahan jaringan saat menyimpan satuan.';
                            newUnitError.classList.remove('hidden');
                        }
                    } finally {
                        if (btnSaveNewUnit) btnSaveNewUnit.disabled = false;
                    }
                };

                // Delegated Click Listener (Works across Livewire wire:navigate swaps)
                document.addEventListener('click', (event) => {
                    const target = event.target;
                    if (!(target instanceof Element)) return;

                    if (target.closest('[data-close-catalog-modal]')) {
                        close();
                        return;
                    }

                    const trigger = target.closest('[data-open-catalog-modal]');
                    if (trigger) {
                        event.preventDefault();
                        const mode = trigger.getAttribute('data-catalog-mode') || 'create';
                        const kind = trigger.getAttribute('data-catalog-kind') || 'product';

                        if (mode === 'edit') {
                            openEdit(kind, parseRaw(trigger), trigger);
                        } else {
                            openCreate(kind, trigger);
                        }
                        return;
                    }

                    if (target.closest('#catalogAddRecipeItemBtn')) {
                        event.preventDefault();
                        addRecipeRow();
                        return;
                    }

                    const removeBtn = target.closest('.recipe-remove-btn');
                    if (removeBtn) {
                        event.preventDefault();
                        const row = removeBtn.closest('.recipe-row');
                        if (row) {
                            row.remove();
                            reindexRecipeRows();
                            updateLiveCalculations();
                        }
                        return;
                    }

                    if (target.closest('#btnChooseProductImage')) {
                        event.preventDefault();
                        imageInput()?.click();
                        return;
                    }

                    if (target.closest('#btnRemoveProductImage')) {
                        event.preventDefault();
                        resetProductImagePreview();
                        const hidden = removeImageHidden();
                        if (hidden) hidden.value = '1';
                        return;
                    }

                    if (target.closest('#catalogApplyHppBtn')) {
                        event.preventDefault();
                        const form = productForm();
                        const costInput = form?.elements.namedItem('cost');
                        if (costInput) {
                            const totalEstEl = document.getElementById('catalogRecipeTotalEstimate');
                            const cleanText = totalEstEl?.textContent?.replace(/[^0-9]/g, '') || '0';
                            const targetHpp = parseFloat(cleanText) || currentHppCalculated;
                            costInput.value = targetHpp > 0 ? (targetHpp % 1 === 0 ? targetHpp : targetHpp.toFixed(2)) : '0';
                            updateLiveCalculations();
                        }
                        return;
                    }

                    if (target.closest('#btnGenerateSkuLink') || target.closest('#btnGenerateSkuInline')) {
                        event.preventDefault();
                        handleGenerateSku();
                        return;
                    }

                    if (target.closest('#btnGenerateBarcodeLink') || target.closest('#btnGenerateBarcodeForm')) {
                        event.preventDefault();
                        handleGenerateBarcode();
                        return;
                    }

                    if (target.closest('#btnScanBarcodeForm')) {
                        event.preventDefault();
                        handleScanBarcodeForm();
                        return;
                    }

                    if (target.closest('#btnToggleNewUnitBox')) {
                        event.preventDefault();
                        toggleNewUnitBox();
                        return;
                    }

                    if (target.closest('#btnSaveNewUnit')) {
                        event.preventDefault();
                        submitNewUnit();
                        return;
                    }

                    if (target.closest('#btnCancelNewUnit')) {
                        event.preventDefault();
                        hideNewUnitBox();
                        return;
                    }
                });

                // Delegated Change Listener (Works across Livewire wire:navigate swaps)
                document.addEventListener('change', (event) => {
                    const target = event.target;
                    if (!(target instanceof Element)) return;

                    if (target.id === 'catalogProductImageInput' && (target instanceof HTMLInputElement)) {
                        const file = target.files?.[0];
                        if (file) {
                            const reader = new FileReader();
                            reader.onload = (e) => {
                                setProductImagePreview(e.target?.result);
                            };
                            reader.readAsDataURL(file);
                        }
                        return;
                    }

                    if (target.id === 'catalogProductIsSellable') {
                        const isEdit = Boolean(currentEditingProductId);
                        const prefix = isEdit ? 'Edit' : 'Tambah';
                        const isService = productForm()?.elements.namedItem('kind')?.value === 'service';
                        if (!isService) {
                            const isSellable = (target instanceof HTMLInputElement) ? target.checked : true;
                            const sellableHidden = document.getElementById('catalogProductIsSellableHidden');
                            if (sellableHidden) sellableHidden.value = isSellable ? '1' : '0';
                            applySupplyMode(!isSellable, false);
                            setHeading(prefix, isSellable ? 'Produk' : 'Bahan Baku');
                            const skuInput = document.getElementById('catalogProductSku');
                            if (!isEdit && skuInput && (!skuInput.value || skuInput.value.startsWith('SKU-') || skuInput.value.startsWith('RAW-'))) {
                                skuInput.value = generateRandomSku('product', isSellable);
                            }
                        }
                        return;
                    }

                    if (target.id === 'catalogProductUnit') {
                        if ((target instanceof HTMLSelectElement) && target.value === '__new__') {
                            showNewUnitBox();
                        } else if (target instanceof HTMLSelectElement) {
                            lastValidUnit = target.value;
                        }
                        return;
                    }

                    if (target.id === 'catalogHppMethod') {
                        const sec = recipeSection();
                        const isSupply = document.getElementById('catalogSupplyCostContainer') && !document.getElementById('catalogSupplyCostContainer').classList.contains('hidden');
                        if (sec && !isSupply) {
                            sec.classList.remove('hidden');
                        }
                        updateLiveCalculations();
                        return;
                    }

                    if (target.id === 'catalogCostSource' || target.classList.contains('recipe-component-select')) {
                        updateLiveCalculations();
                        return;
                    }
                });

                // Delegated Input Listener (Works across Livewire wire:navigate swaps)
                document.addEventListener('input', (event) => {
                    const target = event.target;
                    if (!(target instanceof Element)) return;

                    if (target.id === 'catalogSupplyCostInput') {
                        const costInput = document.getElementById('catalogProductCost');
                        if (costInput && (target instanceof HTMLInputElement)) {
                            costInput.value = target.value || '0';
                            costInput.dispatchEvent(new Event('input', { bubbles: true }));
                        }
                        return;
                    }

                    if (['catalogProductPrice', 'catalogProductPromoPrice', 'catalogProductCost', 'catalogHppOverheadFixed', 'catalogHppOverheadPercent'].includes(target.id) || target.classList.contains('recipe-qty-input')) {
                        updateLiveCalculations();
                        return;
                    }
                });

                document.addEventListener('keydown', (event) => {
                    if (event.target && (event.target instanceof HTMLElement) && event.target.id === 'newUnitInput') {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            submitNewUnit();
                        } else if (event.key === 'Escape') {
                            event.preventDefault();
                            hideNewUnitBox();
                        }
                        return;
                    }

                    const scannerModal = document.getElementById('cameraScannerModal');
                    if (scannerModal && !scannerModal.classList.contains('hidden')) return;

                    const qrModal = document.getElementById('productQrModal');
                    if (qrModal && !qrModal.classList.contains('hidden')) return;

                    const el = modalEl();
                    if (!el || el.classList.contains('hidden')) return;

                    if (event.key === 'Escape') {
                        event.preventDefault();
                        close();
                        return;
                    }

                    if (event.key !== 'Tab') return;

                    const focusables = Array.from(el.querySelectorAll(focusableSelector));
                    if (focusables.length === 0) return;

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

                // Prevent double submits: disable the button once a catalog form
                // is submitted. Unique constraints also reject duplicates server-side.
                document.addEventListener('submit', (event) => {
                    const form = event.target;
                    if (!(form instanceof HTMLFormElement)) return;
                    if (form.id !== 'catalogProductForm' && form.id !== 'catalogCategoryForm') return;

                    if (form.id === 'catalogProductForm') {
                        const supplyCostContainer = document.getElementById('catalogSupplyCostContainer');
                        const isSupply = supplyCostContainer && !supplyCostContainer.classList.contains('hidden');
                        const isSellableHidden = document.getElementById('catalogProductIsSellableHidden');
                        const isSellableCheck = document.getElementById('catalogProductIsSellable');
                        const priceInput = form.elements.namedItem('price');
                        const costInput = form.elements.namedItem('cost');
                        const supplyCostInput = document.getElementById('catalogSupplyCostInput');

                        if (isSupply) {
                            if (isSellableHidden) isSellableHidden.value = '0';
                            if (priceInput) priceInput.value = '0';
                            if (costInput && supplyCostInput) {
                                costInput.value = supplyCostInput.value || '0';
                            }
                        } else {
                            if (isSellableHidden) {
                                isSellableHidden.value = (isSellableCheck && isSellableCheck.checked) ? '1' : '0';
                            }
                            // Clean up unselected recipe rows before submitting
                            const emptyRows = form.querySelectorAll('.recipe-row');
                            emptyRows.forEach(row => {
                                const sel = row.querySelector('.recipe-component-select');
                                if (!sel || !sel.value) {
                                    row.remove();
                                }
                            });
                            reindexRecipeRows();
                        }
                    }

                    form.querySelectorAll('button[type="submit"]').forEach((button) => {
                        button.disabled = true;
                        const label = button.querySelector('[data-submit-label]');
                        if (label) label.textContent = 'Menyimpan…';
                    });
                });

                document.addEventListener('livewire:navigated', () => {
                    if (window.__catalogModalOpenOnError) {
                        const kind = window.__catalogModalOpenOnError;
                        window.__catalogModalOpenOnError = null;
                        requestAnimationFrame(() => openCreate(kind, null));
                    }
                });

                if (window.__catalogModalOpenOnError) {
                    const kind = window.__catalogModalOpenOnError;
                    window.__catalogModalOpenOnError = null;
                    requestAnimationFrame(() => openCreate(kind, null));
                }

                // If restored from browser Back-Forward Cache (bfcache), reload to get fresh data
                window.addEventListener('pageshow', (event) => {
                    if (event.persisted) {
                        window.location.reload();
                    }
                });
            })();
        </script>
    @endif
</x-layouts::app>
