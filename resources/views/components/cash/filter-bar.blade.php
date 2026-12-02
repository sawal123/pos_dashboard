@props([
    'activeTab' => 'ledgers',
    'categories' => [],
    'outlets' => [],
    'currentFilters' => [],
])

@php
    $selectedDate = $currentFilters['date'] ?? 'all';
    $isCustomDate = $selectedDate === 'custom';
    $todayYmd = \Carbon\Carbon::now(config('app.timezone', 'Asia/Jakarta'))->format('Y-m-d');
@endphp

<form
    method="GET"
    action="{{ route('cash.index') }}"
    id="cashFilterForm"
    class="p-4 sm:p-5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 shadow-xs space-y-3.5"
>
    <input type="hidden" name="tab" value="{{ $activeTab }}">

    {{-- Top Row: Search Input & Action Buttons --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        {{-- Search Input --}}
        <div class="relative flex-1 max-w-md">
            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
            <input
                type="text"
                name="q"
                id="searchCashInput"
                value="{{ $currentFilters['q'] ?? '' }}"
                placeholder="{{ $activeTab === 'expenses' ? 'Cari pengeluaran, kategori, atau catatan...' : 'Cari referensi, kategori, atau catatan...' }}"
                class="w-full pl-10 pr-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/50 text-xs sm:text-sm text-slate-800 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                aria-label="{{ $activeTab === 'expenses' ? 'Cari pengeluaran' : 'Cari transaksi kas' }}"
            >
        </div>

        {{-- Filter & Reset Actions --}}
        <div class="flex items-center gap-2 shrink-0 self-end sm:self-auto">
            <button
                type="submit"
                id="applyCashFilterBtn"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs shadow-xs transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            >
                <i data-lucide="filter" class="w-3.5 h-3.5"></i>
                <span>Filter</span>
            </button>
            <a
                href="{{ route('cash.index', ['tab' => $activeTab]) }}"
                id="resetCashFilterBtn"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 font-semibold text-xs transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                title="Reset Filter"
            >
                <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                <span>Reset</span>
            </a>
        </div>
    </div>

    {{-- Bottom Row: Select Filters & Flatpickr Date Picker --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5 pt-3 border-t border-slate-100 dark:border-slate-800/80">
        {{-- 1. Date Preset Filter --}}
        <div>
            <label for="filterCashDate" class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Periode</label>
            <select
                name="date"
                id="filterCashDate"
                class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/50 text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                aria-label="Filter berdasarkan rentang waktu"
            >
                <option value="all" {{ $selectedDate === 'all' ? 'selected' : '' }}>Semua Tanggal</option>
                <option value="today" {{ $selectedDate === 'today' ? 'selected' : '' }}>Hari Ini</option>
                <option value="7d" {{ ($selectedDate === '7d' || $selectedDate === '7days') ? 'selected' : '' }}>7 Hari Terakhir</option>
                <option value="30d" {{ ($selectedDate === '30d' || $selectedDate === '30days') ? 'selected' : '' }}>30 Hari Terakhir</option>
                <option value="custom" {{ $isCustomDate ? 'selected' : '' }}>Periode Kustom</option>
            </select>
        </div>

        {{-- 2. Flatpickr Date / Range Picker --}}
        <div id="cashCustomDateContainer">
            <label for="cashFlatpickrDateRange" class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Pilih Tanggal</label>
            <div class="relative">
                <i data-lucide="calendar-days" class="w-3.5 h-3.5 text-indigo-500 dark:text-indigo-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input
                    type="text"
                    id="cashFlatpickrDateRange"
                    data-today="{{ $todayYmd }}"
                    placeholder="Pilih tanggal / rentang..."
                    readonly
                    class="w-full pl-8 pr-7 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/50 text-xs text-slate-700 dark:text-slate-200 placeholder:text-slate-400 dark:placeholder:text-slate-500 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                    aria-label="Pilih rentang tanggal kas"
                />
                <button
                    type="button"
                    id="clearCashFlatpickrBtn"
                    title="Reset ke Semua Tanggal"
                    class="{{ $isCustomDate ? '' : 'hidden' }} absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors cursor-pointer"
                >
                    <i data-lucide="x" class="w-3.5 h-3.5"></i>
                </button>
            </div>
            <input type="hidden" name="start_date" id="cashStartDate" value="{{ $currentFilters['start_date'] ?? '' }}" />
            <input type="hidden" name="end_date" id="cashEndDate" value="{{ $currentFilters['end_date'] ?? '' }}" />
        </div>

        {{-- 3. Outlet Filter --}}
        <div>
            <label for="filterCashOutlet" class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Outlet</label>
            <select
                name="outlet_id"
                id="filterCashOutlet"
                class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/50 text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                aria-label="Filter berdasarkan outlet"
            >
                <option value="all">Semua Outlet</option>
                @foreach($outlets as $outlet)
                    <option value="{{ $outlet['id'] }}" {{ (string)($currentFilters['outlet_id'] ?? '') === (string)$outlet['id'] ? 'selected' : '' }}>
                        {{ $outlet['name'] }}
                    </option>
                @endforeach
            </select>
        </div>

        {{-- 4. Jenis Kas / Kategori Pengeluaran Filter --}}
        @if($activeTab === 'ledgers')
            <div id="wrapperFilterCashType">
                <label for="filterCashType" class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Jenis</label>
                <select
                    name="type"
                    id="filterCashType"
                    class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/50 text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                    aria-label="Filter jenis kas"
                >
                    <option value="all">Semua Jenis</option>
                    <option value="in" {{ ($currentFilters['type'] ?? '') === 'in' ? 'selected' : '' }}>Kas Masuk</option>
                    <option value="out" {{ ($currentFilters['type'] ?? '') === 'out' ? 'selected' : '' }}>Kas Keluar</option>
                </select>
            </div>
        @else
            <div id="wrapperFilterExpenseCategory">
                <label for="filterExpenseCategory" class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Kategori</label>
                <select
                    name="category"
                    id="filterExpenseCategory"
                    class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/50 text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                    aria-label="Filter kategori pengeluaran"
                >
                    <option value="all">Semua Kategori</option>
                    @foreach($categories as $category)
                        <option value="{{ $category }}" {{ ($currentFilters['category'] ?? '') === $category ? 'selected' : '' }}>
                            {{ $category }}
                        </option>
                    @endforeach
                </select>
            </div>
        @endif
    </div>
</form>
