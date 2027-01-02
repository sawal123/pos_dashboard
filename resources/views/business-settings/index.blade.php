<x-layouts::app :title="'Pengaturan Bisnis'">
    <main id="mainContent" data-business-settings-page="true" class="p-4 md:p-6 lg:p-8 space-y-6 max-w-4xl mx-auto">
        <section class="space-y-1">
            <p class="text-xs font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">
                Bisnis
            </p>
            <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">
                Pengaturan Bisnis
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 max-w-2xl">
                Tetapkan tipe bisnis aktif. Tipe bisnis menentukan menu operasional yang relevan; hak akses
                tetap ditentukan oleh peran pengguna (RBAC), bukan oleh tipe bisnis.
            </p>
        </section>

        @if(session('status'))
            <div role="status" class="rounded-2xl border border-emerald-200/80 dark:border-emerald-900/60 bg-emerald-50 dark:bg-emerald-950/20 p-4 flex items-start gap-3">
                <i data-lucide="check-circle-2" class="w-5 h-5 shrink-0 text-emerald-600 dark:text-emerald-400"></i>
                <p class="text-sm text-emerald-800 dark:text-emerald-200">{{ session('status') }}</p>
            </div>
        @endif

        @if($errors->any())
            <div role="alert" class="rounded-2xl border border-rose-200/80 dark:border-rose-900/60 bg-rose-50 dark:bg-rose-950/20 p-4 space-y-1">
                <div class="flex items-start gap-3">
                    <i data-lucide="alert-circle" class="w-5 h-5 shrink-0 text-rose-600 dark:text-rose-400"></i>
                    <p class="text-sm font-semibold text-rose-800 dark:text-rose-200">Tipe bisnis tidak dapat disimpan.</p>
                </div>
                <ul class="pl-8 list-disc text-xs text-rose-700 dark:text-rose-300 space-y-0.5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 shadow-xs p-5 space-y-4">
            <div>
                <h2 class="text-sm font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                    <i data-lucide="store" class="w-4 h-4 text-indigo-600 dark:text-indigo-400"></i>
                    <span>Nama Bisnis / Toko</span>
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Ubah nama bisnis atau toko Anda kapan saja. Nama ini akan tampil di dashboard, struk kasir, dan aplikasi mobile.
                </p>
            </div>
            <form method="POST" action="{{ route('business-settings.name.update') }}" class="flex flex-col sm:flex-row sm:items-end gap-3">
                @csrf
                @method('PATCH')
                <div class="flex-1">
                    <label for="businessNameInput" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">
                        Nama Bisnis / Toko
                    </label>
                    <input
                        type="text"
                        id="businessNameInput"
                        name="name"
                        required
                        minlength="2"
                        maxlength="120"
                        value="{{ old('name', $business->name) }}"
                        placeholder="Contoh: Kopi Nusantara"
                        class="w-full h-10 px-3.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                    @error('name')
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>
                <button
                    type="submit"
                    class="inline-flex items-center justify-center gap-2 h-10 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer shrink-0"
                >
                    <i data-lucide="save" class="w-4 h-4"></i>
                    <span>Simpan Nama</span>
                </button>
            </form>
        </section>

        <section class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 shadow-xs p-5 space-y-3">
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                <div class="space-y-1">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        Tipe Bisnis Saat Ini
                    </p>
                    <p id="businessTypeCurrent" class="text-xl font-extrabold text-slate-900 dark:text-white">
                        {{ $currentTypeLabel }}
                    </p>
                    <p class="text-sm text-slate-500 dark:text-slate-400">
                        Bisnis aktif:
                        <span id="businessTypeBusinessName" class="font-semibold text-slate-700 dark:text-slate-200">{{ $business->name }}</span>
                    </p>
                </div>
                <span
                    id="businessTypeStateBadge"
                    data-business-type-state="{{ $isTypeLocked ? 'locked' : ($hasType ? 'set' : 'unset') }}"
                    class="inline-flex items-center px-2.5 py-1 rounded-md border text-[11px] font-bold self-start {{ $isTypeLocked
                        ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800'
                        : ($hasType
                            ? 'bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800'
                            : 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800') }}"
                >
                    {{ $isTypeLocked ? 'Terkunci' : ($hasType ? 'Dapat Diubah' : 'Belum ditentukan') }}
                </span>
            </div>

            @unless($hasType)
                <p class="text-xs text-amber-800 dark:text-amber-200 rounded-xl border border-amber-200/80 dark:border-amber-900/60 bg-amber-50 dark:bg-amber-950/20 p-3">
                    Tipe bisnis belum ditentukan. Selama belum dipilih, navigasi menampilkan menu umum yang aman dan
                    tidak menganggap bisnis ini sebagai Cafe. Data historis tetap utuh.
                </p>
            @endunless
        </section>

        <x-business-settings.business-type-form
            :currentType="$currentType"
            :currentTypeLabel="$currentTypeLabel"
            :hasType="$hasType"
            :isTypeLocked="$isTypeLocked"
            :typeOptions="$typeOptions"
        />

        <x-business-settings.device-limit-form
            :maxDevices="$maxDevices ?? 5"
        />

        {{-- Card Tautan ke Halaman Pengaturan Nomor Meja --}}
        <div class="rounded-2xl border border-slate-200/90 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3.5">
                <div class="w-11 h-11 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 border border-indigo-100 dark:border-indigo-800/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                    <i data-lucide="layout-grid" class="w-5 h-5"></i>
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-base font-bold text-slate-900 dark:text-white">Pengaturan Nomor Meja (Dine-In)</h2>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold {{ ($tableManagementEnabled ?? false) ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700' }}">
                            {{ ($tableManagementEnabled ?? false) ? 'Aktif di POS' : 'Nonaktif di POS' }}
                        </span>
                        <span class="text-xs text-slate-400 dark:text-slate-500">
                            &bull; {{ count($diningTables ?? []) }} meja terdaftar
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                        Kelola master nomor meja cabang dan sakelar aktif/nonaktif fitur meja pada kasir di halaman tersendiri.
                    </p>
                </div>
            </div>
            <a
                href="{{ route('tables.index') }}"
                wire:navigate
                class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs shadow-xs transition-colors shrink-0"
            >
                <i data-lucide="external-link" class="w-4 h-4"></i>
                <span>Buka Pengaturan Meja</span>
            </a>
        </div>

        <x-business-settings.tax-settings-form
            :taxEnabled="$taxEnabled"
            :taxRate="$taxRate"
        />

        <x-business-settings.cashier-pin-shift-form
            :cashierPin="$cashierPin"
            :defaultOpeningCash="$defaultOpeningCash"
            :autoOpenShift="$autoOpenShift"
        />

        <x-business-settings.receipt-settings-form
            :receiptLogoUrl="$receiptLogoUrl"
            :receiptAddress="$receiptAddress"
            :receiptFooter="$receiptFooter"
            :outlets="$business->outlets()->where('status', 'active')->orderByDesc('is_primary')->orderBy('id')->get()"
        />

        <p class="text-xs text-slate-500 dark:text-slate-400">
            Mengubah tipe bisnis, pengaturan pajak, serta PIN dan Shift berlaku untuk sesi operasional kasir baru.
        </p>
    </main>
</x-layouts::app>
