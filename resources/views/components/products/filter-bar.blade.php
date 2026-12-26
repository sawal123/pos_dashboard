@props([
    'categories' => [],
    'statuses' => [],
    'currentFilters' => [],
    'activeTab' => 'products',
    'canManage' => false,
    'hasCloudAccess' => true,
])

@php
    $cf = $currentFilters;
    $catalogKind = match($activeTab) {
        'services' => 'service',
        'categories' => 'category',
        'variants' => 'variant',
        default => 'product',
    };
    $btnLabel = match($activeTab) {
        'services' => 'Tambah Layanan',
        'categories' => 'Tambah Kategori',
        'variants' => 'Tambah Template Varian',
        'supplies' => 'Tambah Bahan',
        default => 'Tambah Produk',
    };
    $placeholder = match($activeTab) {
        'services' => 'Cari layanan atau SKU...',
        'categories' => 'Cari nama kategori...',
        'variants' => 'Cari nama template varian...',
        'supplies' => 'Cari bahan, SKU, atau barcode...',
        default => 'Cari produk, SKU, atau barcode...',
    };
@endphp

<form
    method="GET"
    action="{{ route('products.index') }}"
    id="productsFilterForm"
    class="p-4 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 shadow-xs space-y-3"
>
    <input type="hidden" name="tab" value="{{ $activeTab }}">

    {{-- Row 1: Search Bar + Primary Action Buttons --}}
    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
        {{-- Search Bar --}}
        <div class="relative flex-1 min-w-0">
            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-slate-400 dark:text-slate-500">
                <i data-lucide="search" class="w-4 h-4"></i>
            </span>
            <input
                type="text"
                id="searchCatalogInput"
                name="q"
                value="{{ $cf['q'] ?? '' }}"
                placeholder="{{ $placeholder }}"
                class="w-full h-10 pl-10 pr-10 text-xs sm:text-sm rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/60 text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                autocomplete="off"
            >
            <span id="searchCatalogSpinner" class="hidden absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-indigo-500">
                <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3.5"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3.5a4.5 4.5 0 00-4.5 4.5H4z"></path>
                </svg>
            </span>
            <button
                type="button"
                id="clearCatalogSearchBtn"
                class="{{ empty($cf['q']) ? 'hidden' : '' }} absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer"
                aria-label="Hapus pencarian"
                title="Hapus pencarian"
            >
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        {{-- DASH-15 — owner-only "add" action opens the catalog modal or variant group modal. --}}
        @if($canManage)
            <div class="flex items-center gap-2 shrink-0">
                @if($activeTab === 'variants')
                    @if($hasCloudAccess)
                        <button
                            type="button"
                            id="addVariantGroupBtn"
                            data-open-variant-group-modal
                            data-variant-group-mode="create"
                            class="w-full sm:w-auto h-10 px-4 text-xs font-semibold rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white shadow-xs transition-colors inline-flex items-center justify-center gap-1.5 whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 cursor-pointer"
                        >
                            <i data-lucide="plus" class="w-4 h-4"></i>
                            <span>{{ $btnLabel }}</span>
                        </button>
                    @else
                        <a
                            href="{{ route('subscriptions.index') }}"
                            class="w-full sm:w-auto h-10 px-4 text-xs font-semibold rounded-xl bg-amber-500 hover:bg-amber-600 text-white shadow-xs transition-colors inline-flex items-center justify-center gap-1.5 whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500"
                        >
                            <i data-lucide="crown" class="w-4 h-4"></i>
                            <span>Upgrade Cloud</span>
                        </a>
                    @endif
                @else
                    @if($activeTab === 'supplies')
                        <a
                            href="{{ route('stock.history', ['action' => 'receipt']) }}"
                            id="recordStockReceiptBtn"
                            class="flex-1 sm:flex-initial h-10 px-3.5 text-xs font-semibold rounded-xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 transition-colors inline-flex items-center justify-center gap-1.5 whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            title="Catat penerimaan stok bahan masuk dari pembelian/supplier"
                        >
                            <i data-lucide="package-plus" class="w-4 h-4"></i>
                            <span>Catat Stok Masuk</span>
                        </a>
                    @endif
                    <button
                        type="button"
                        id="addCatalogBtn"
                        data-open-catalog-modal
                        data-catalog-mode="create"
                        data-catalog-kind="{{ $catalogKind }}"
                        data-catalog-target="{{ $activeTab === 'supplies' ? 'supply' : '' }}"
                        class="flex-1 sm:flex-initial h-10 px-4 text-xs font-semibold rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white shadow-xs transition-colors inline-flex items-center justify-center gap-1.5 whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 cursor-pointer"
                    >
                        <i data-lucide="plus" class="w-4 h-4"></i>
                        <span id="addCatalogBtnText">{{ $btnLabel }}</span>
                    </button>
                @endif
            </div>
        @endif
    </div>

    {{-- Row 2: Filter Dropdowns + Reset --}}
    <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-100 dark:border-slate-800/80">
        <div class="flex flex-wrap items-center gap-2 flex-1 min-w-0">
            {{-- Kategori Filter (Hanya untuk Products, Supplies & Services) --}}
            @if($activeTab !== 'categories' && $activeTab !== 'variants')
                <div class="min-w-[145px] flex-1 sm:flex-initial">
                    <select
                        id="filterCategory"
                        name="category_id"
                        class="w-full h-9 px-3 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer"
                    >
                        <option value="all">Semua Kategori</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat['id'] }}" @selected((string)($cf['category_id'] ?? '') === (string)$cat['id'])>
                                {{ $cat['name'] }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            {{-- Status Filter --}}
            <div class="min-w-[130px] flex-1 sm:flex-initial">
                <select
                    id="filterStatus"
                    name="status"
                    class="w-full h-9 px-3 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer"
                >
                    <option value="all">Semua Status</option>
                    @foreach($statuses as $st)
                        <option value="{{ $st['value'] }}" @selected(($cf['status'] ?? '') === $st['value'])>
                            {{ $st['label'] }}
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- Status Stok Filter (Hanya relevan di tab produk & persediaan) --}}
            @if($activeTab === 'products' || $activeTab === 'supplies')
                <div id="stockStatusFilterWrapper" class="min-w-[130px] flex-1 sm:flex-initial">
                    <select
                        id="filterStockStatus"
                        name="stock_status"
                        class="w-full h-9 px-3 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer"
                    >
                        <option value="all" @selected(($cf['stock_status'] ?? 'all') === 'all')>Semua Stok</option>
                        <option value="safe" @selected(($cf['stock_status'] ?? '') === 'safe')>Aman</option>
                        <option value="low" @selected(($cf['stock_status'] ?? '') === 'low')>Menipis</option>
                        <option value="empty" @selected(($cf['stock_status'] ?? '') === 'empty')>Habis</option>
                        <option value="negative" @selected(($cf['stock_status'] ?? '') === 'negative')>Minus</option>
                    </select>
                </div>
            @endif
        </div>

        {{-- Reset Filter Button (Direct GET link) --}}
        <a
            href="{{ route('products.index', ['tab' => $activeTab]) }}"
            id="resetFilterBtn"
            class="h-9 px-3 text-xs font-semibold rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors inline-flex items-center justify-center gap-1.5 shrink-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            title="Reset semua filter"
        >
            <i data-lucide="rotate-ccw" class="w-3.5 h-3.5 text-slate-400"></i>
            <span>Reset</span>
        </a>
    </div>
</form>
