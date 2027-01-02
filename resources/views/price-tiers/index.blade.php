<x-layouts::app :title="'Tingkatan Harga'">
    <main
        id="mainContent"
        data-price-tiers-page="true"
        class="p-4 md:p-6 lg:p-8 space-y-6 max-w-6xl mx-auto"
    >
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-2 border-b border-slate-200/80 dark:border-slate-800">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">
                    Bisnis &bull; Master Harga
                </p>
                <h1 class="text-2xl md:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                    Tingkatan Harga
                </h1>
                <p class="text-xs md:text-sm text-slate-500 dark:text-slate-400 mt-1">
                    Atur harga berbeda untuk setiap channel penjualan seperti GrabFood, GoFood, ShopeeFood, atau Grosir dengan harga <strong>Outlet</strong> sebagai harga master.
                </p>
            </div>
            <button
                type="button"
                id="openCreatePriceTierBtn"
                class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs shadow-sm transition-colors cursor-pointer shrink-0"
            >
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Tingkatan Harga</span>
            </button>
        </div>

        {{-- Alerts --}}
        @if(session('status'))
            <div role="status" class="rounded-2xl border border-emerald-200/80 dark:border-emerald-900/60 bg-emerald-50 dark:bg-emerald-950/20 p-4 flex items-start gap-3">
                <i data-lucide="check-circle-2" class="w-5 h-5 shrink-0 text-emerald-600 dark:text-emerald-400"></i>
                <p class="text-sm text-emerald-800 dark:text-emerald-200">{{ session('status') }}</p>
            </div>
        @endif

        @if($errors->any())
            <div role="alert" class="rounded-2xl border border-rose-200/80 dark:border-rose-900/60 bg-rose-50 dark:bg-rose-950/20 p-4 space-y-1">
                <ul class="list-disc pl-5 text-xs text-rose-700 dark:text-rose-300 space-y-0.5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Info Banner --}}
        <div class="rounded-2xl border border-indigo-200/70 dark:border-indigo-900/50 bg-indigo-50/60 dark:bg-indigo-950/20 p-4 flex items-start gap-3 text-xs text-indigo-900 dark:text-indigo-200">
            <i data-lucide="info" class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0 mt-0.5"></i>
            <div class="leading-relaxed space-y-1">
                <p><strong>Outlet adalah Harga Master:</strong> Harga jual dan harga promo produk selalu berlaku untuk transaksi <strong>Outlet</strong>. Pada tingkatan lain (misal GrabFood / GoFood), harga dihitung otomatis dari harga dasar outlet + aturan markup di bawah ini, dan promo produk tidak ikut diterapkan.</p>
                <p>Jika ingin mengatur harga khusus untuk produk tertentu, Anda dapat mengisi override manual di menu <strong>Produk &rarr; Edit Produk</strong>.</p>
            </div>
        </div>

        {{-- Quick Presets --}}
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Template Cepat:</span>
            @foreach($presets as $preset)
                <button
                    type="button"
                    data-preset-tier='@json($preset)'
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 hover:border-indigo-300 dark:hover:border-indigo-700 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/30 text-xs font-semibold text-slate-700 dark:text-slate-200 transition-colors cursor-pointer"
                >
                    <i data-lucide="sparkles" class="w-3.5 h-3.5 text-indigo-500"></i>
                    <span>{{ $preset['name'] }} ({{ $preset['markup_value'] > 0 ? '+' : '' }}{{ $preset['markup_value'] }}%)</span>
                </button>
            @endforeach
        </div>

        {{-- Table --}}
        <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50/80 dark:bg-slate-800/50 border-b border-slate-200/80 dark:border-slate-800 text-slate-500 dark:text-slate-400 font-bold uppercase tracking-wider text-[11px]">
                        <tr>
                            <th scope="col" class="py-3.5 px-4">Tingkatan Harga</th>
                            <th scope="col" class="py-3.5 px-4">Aturan Markup</th>
                            <th scope="col" class="py-3.5 px-4">Pembulatan</th>
                            <th scope="col" class="py-3.5 px-4 text-center">Override Produk</th>
                            <th scope="col" class="py-3.5 px-4 text-center">Status</th>
                            <th scope="col" class="py-3.5 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 font-medium">
                        {{-- Always show Outlet (Master) row --}}
                        <tr class="bg-slate-50/50 dark:bg-slate-800/30">
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                                        <i data-lucide="store" class="w-4 h-4"></i>
                                    </div>
                                    <div>
                                        <p class="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                                            <span>Outlet</span>
                                            <span class="px-1.5 py-0.5 rounded bg-emerald-100 dark:bg-emerald-900/60 text-[10px] font-semibold text-emerald-700 dark:text-emerald-300">Master</span>
                                        </p>
                                        <p class="text-[11px] text-slate-400">Harga dasar &amp; promo produk berlaku di sini</p>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 text-slate-500 dark:text-slate-400">Harga Master (0%)</td>
                            <td class="py-3.5 px-4 text-slate-400">-</td>
                            <td class="py-3.5 px-4 text-center text-slate-400">-</td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300">
                                    Aktif
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-right text-[11px] text-slate-400">Default</td>
                        </tr>

                        @forelse($tiers as $tier)
                            @php
                                $editPayload = [
                                    'id' => $tier->id,
                                    'name' => $tier->name,
                                    'code' => $tier->code,
                                    'markup_type' => $tier->markup_type,
                                    'markup_value' => (float) $tier->markup_value,
                                    'rounding_unit' => (int) $tier->rounding_unit,
                                    'is_active' => (bool) $tier->is_active,
                                    'sort_order' => (int) $tier->sort_order,
                                    'updateUrl' => route('price-tiers.update', $tier),
                                ];
                            @endphp
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                                <td class="py-3.5 px-4">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                                            <i data-lucide="layers" class="w-4 h-4"></i>
                                        </div>
                                        <div>
                                            <p class="font-bold text-slate-900 dark:text-white">{{ $tier->name }}</p>
                                            @if($tier->code)
                                                <p class="text-[11px] font-mono text-slate-400">{{ $tier->code }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-bold {{ (float) $tier->markup_value > 0 ? 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300' : ((float) $tier->markup_value < 0 ? 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300') }}">
                                        {{ $tier->markupLabel() }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-slate-600 dark:text-slate-300">
                                    {{ $tier->rounding_unit > 0 ? 'Ke Rp '.number_format($tier->rounding_unit, 0, ',', '.') : 'Tanpa pembulatan' }}
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 font-semibold text-[11px]">
                                        {{ $tier->product_prices_count }} produk
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <form method="POST" action="{{ route('price-tiers.toggle', $tier) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button
                                            type="submit"
                                            class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold cursor-pointer transition-colors {{ $tier->is_active ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 hover:bg-slate-200' }}"
                                        >
                                            {{ $tier->is_active ? 'Aktif' : 'Nonaktif' }}
                                        </button>
                                    </form>
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            data-edit-tier='@json($editPayload)'
                                            class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 text-[11px] font-semibold cursor-pointer"
                                        >
                                            Edit
                                        </button>
                                        @php
                                            $isTierInUse = ((int) ($tier->product_prices_count ?? 0)) > 0 || ((int) ($tier->sales_count ?? 0)) > 0;
                                        @endphp
                                        @if($isTierInUse)
                                            <button
                                                type="button"
                                                disabled
                                                title="Tidak dapat dihapus karena masih digunakan oleh produk/menu atau sudah memiliki riwayat transaksi. Nonaktifkan saja jika tidak ingin dipakai."
                                                class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-400 dark:text-slate-500 bg-slate-50 dark:bg-slate-800/40 text-[11px] font-semibold cursor-not-allowed opacity-70"
                                            >
                                                Hapus
                                            </button>
                                        @else
                                            <form method="POST" action="{{ route('price-tiers.destroy', $tier) }}" onsubmit="return confirm('Hapus tingkatan harga {{ addslashes($tier->name) }}?');" class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button
                                                    type="submit"
                                                    class="px-2.5 py-1.5 rounded-lg border border-rose-200 dark:border-rose-900/60 text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 text-[11px] font-semibold cursor-pointer"
                                                >
                                                    Hapus
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-8 px-4 text-center text-slate-400 dark:text-slate-500">
                                    Belum ada tingkatan harga tambahan. Klik <strong>Tambah Tingkatan Harga</strong> atau pilih salah satu <strong>Template Cepat</strong> di atas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Create / Edit Modal --}}
        <div
            id="priceTierModal"
            class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="priceTierModalTitle"
        >
            <div class="w-full max-w-lg rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4 border-b border-slate-200/80 dark:border-slate-800">
                    <h2 id="priceTierModalTitle" class="text-base font-bold text-slate-900 dark:text-white">
                        Tambah Tingkatan Harga
                    </h2>
                    <button type="button" data-close-tier-modal class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>

                <form id="priceTierForm" method="POST" action="{{ route('price-tiers.store') }}" class="p-5 space-y-4">
                    @csrf
                    <input type="hidden" name="_method" id="priceTierMethod" value="POST">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="tierName" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Nama Tingkatan *</label>
                            <input
                                type="text"
                                id="tierName"
                                name="name"
                                required
                                maxlength="100"
                                placeholder="Contoh: GrabFood"
                                class="w-full h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            >
                        </div>
                        <div>
                            <label for="tierCode" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Kode (Opsional)</label>
                            <input
                                type="text"
                                id="tierCode"
                                name="code"
                                maxlength="50"
                                placeholder="Otomatis dari nama"
                                class="w-full h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm font-mono text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            >
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="tierMarkupType" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Jenis Markup Otomatis</label>
                            <select
                                id="tierMarkupType"
                                name="markup_type"
                                class="w-full h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            >
                                <option value="none">Tanpa Markup (Ikut Outlet / Manual)</option>
                                <option value="percent">Persentase (%)</option>
                                <option value="fixed">Nominal Tetap (Rp)</option>
                            </select>
                        </div>
                        <div>
                            <label for="tierMarkupValue" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Nilai Markup</label>
                            <input
                                type="number"
                                step="0.01"
                                id="tierMarkupValue"
                                name="markup_value"
                                value="0"
                                placeholder="Contoh: 20 atau -10"
                                class="w-full h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            >
                            <p class="mt-1 text-[10px] text-slate-400">Gunakan angka negatif (misal -10) untuk diskon grosir/member.</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="tierRoundingUnit" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Pembulatan Harga</label>
                            <select
                                id="tierRoundingUnit"
                                name="rounding_unit"
                                class="w-full h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            >
                                <option value="0">Tanpa pembulatan</option>
                                <option value="100">Bulatkan ke Rp 100</option>
                                <option value="500">Bulatkan ke Rp 500</option>
                                <option value="1000">Bulatkan ke Rp 1.000</option>
                            </select>
                        </div>
                        <div>
                            <label for="tierSortOrder" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Urutan Tampil</label>
                            <input
                                type="number"
                                min="0"
                                max="9999"
                                id="tierSortOrder"
                                name="sort_order"
                                value="0"
                                class="w-full h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            >
                        </div>
                    </div>

                    {{-- Live Formula Preview --}}
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/60 p-3 text-xs text-slate-600 dark:text-slate-300 flex items-center justify-between">
                        <span>Simulasi harga Outlet <strong>Rp 20.000</strong>:</span>
                        <span id="tierPricePreview" class="font-extrabold text-indigo-600 dark:text-indigo-400">Rp 20.000</span>
                    </div>

                    <div class="flex items-center gap-2">
                        <input type="hidden" name="is_active" value="0">
                        <input
                            type="checkbox"
                            id="tierIsActive"
                            name="is_active"
                            value="1"
                            checked
                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                        >
                        <label for="tierIsActive" class="text-xs font-semibold text-slate-700 dark:text-slate-200 cursor-pointer">
                            Aktifkan tingkatan harga ini di POS
                        </label>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" data-close-tier-modal class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 cursor-pointer">
                            Batal
                        </button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold shadow-xs cursor-pointer">
                            Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <script>
        (function () {
            const modal = document.getElementById('priceTierModal');
            const form = document.getElementById('priceTierForm');
            const methodInput = document.getElementById('priceTierMethod');
            const titleEl = document.getElementById('priceTierModalTitle');
            const nameInput = document.getElementById('tierName');
            const codeInput = document.getElementById('tierCode');
            const typeSelect = document.getElementById('tierMarkupType');
            const valueInput = document.getElementById('tierMarkupValue');
            const roundingSelect = document.getElementById('tierRoundingUnit');
            const sortInput = document.getElementById('tierSortOrder');
            const activeCheckbox = document.getElementById('tierIsActive');
            const previewEl = document.getElementById('tierPricePreview');

            const storeUrl = @json(route('price-tiers.store'));

            function formatRp(num) {
                return 'Rp ' + Math.max(0, Math.round(num)).toLocaleString('id-ID');
            }

            function updatePreview() {
                const base = 20000;
                const type = typeSelect.value;
                const val = parseFloat(valueInput.value || '0') || 0;
                const roundUnit = parseInt(roundingSelect.value || '0', 10) || 0;

                let result = base;
                if (type === 'percent') {
                    result = base * (1 + val / 100);
                } else if (type === 'fixed') {
                    result = base + val;
                }
                result = Math.round(result);
                if (roundUnit > 0) {
                    result = Math.round(result / roundUnit) * roundUnit;
                }
                previewEl.textContent = formatRp(Math.max(0, result));
                valueInput.disabled = type === 'none';
            }

            function openModal(mode, data) {
                if (mode === 'edit' && data) {
                    titleEl.textContent = 'Edit Tingkatan Harga';
                    form.action = data.updateUrl;
                    methodInput.value = 'PATCH';
                    nameInput.value = data.name || '';
                    codeInput.value = data.code || '';
                    typeSelect.value = data.markup_type || 'none';
                    valueInput.value = data.markup_value ?? 0;
                    roundingSelect.value = String(data.rounding_unit ?? 0);
                    sortInput.value = data.sort_order ?? 0;
                    activeCheckbox.checked = data.is_active !== false;
                } else {
                    titleEl.textContent = 'Tambah Tingkatan Harga';
                    form.action = storeUrl;
                    methodInput.value = 'POST';
                    nameInput.value = (data && data.name) || '';
                    codeInput.value = (data && data.code) || '';
                    typeSelect.value = (data && data.markup_type) || 'percent';
                    valueInput.value = (data && data.markup_value !== undefined) ? data.markup_value : 20;
                    roundingSelect.value = String((data && data.rounding_unit !== undefined) ? data.rounding_unit : 500);
                    sortInput.value = 0;
                    activeCheckbox.checked = true;
                }
                updatePreview();
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                nameInput.focus();
            }

            function closeModal() {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }

            document.getElementById('openCreatePriceTierBtn')?.addEventListener('click', () => openModal('create'));

            document.querySelectorAll('[data-preset-tier]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    try {
                        openModal('create', JSON.parse(btn.getAttribute('data-preset-tier') || '{}'));
                    } catch (e) {}
                });
            });

            document.querySelectorAll('[data-edit-tier]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    try {
                        openModal('edit', JSON.parse(btn.getAttribute('data-edit-tier') || '{}'));
                    } catch (e) {}
                });
            });

            document.querySelectorAll('[data-close-tier-modal]').forEach((btn) => {
                btn.addEventListener('click', closeModal);
            });

            modal?.addEventListener('click', (e) => {
                if (e.target === modal) closeModal();
            });

            typeSelect?.addEventListener('change', updatePreview);
            valueInput?.addEventListener('input', updatePreview);
            roundingSelect?.addEventListener('change', updatePreview);
        })();
    </script>
</x-layouts::app>
