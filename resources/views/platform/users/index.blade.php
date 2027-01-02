<x-layouts::platform :title="'Pengguna'">
    <div class="space-y-6">

        {{-- Flash Notification --}}
        @if(session('status'))
            <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-xs font-semibold flex items-center gap-2.5 shadow-xs">
                <i data-lucide="check-circle" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                <span>{{ session('status') }}</span>
            </div>
        @endif
        @if(session('error'))
            <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-300 text-xs font-semibold flex items-center gap-2.5 shadow-xs">
                <i data-lucide="alert-circle" class="w-4 h-4 text-rose-600 dark:text-rose-400 shrink-0"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif
        @if($errors->any())
            <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-300 text-xs font-semibold space-y-1 shadow-xs">
                <div class="flex items-center gap-2">
                    <i data-lucide="alert-circle" class="w-4 h-4 text-rose-600 dark:text-rose-400 shrink-0"></i>
                    <span>Terdapat beberapa kesalahan input:</span>
                </div>
                <ul class="list-disc list-inside pl-6 text-[11px] font-normal">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Page Heading & Create Action --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-xl md:text-2xl font-black tracking-tight text-slate-900 dark:text-white">
                    Manajemen Pengguna Platform
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Daftar seluruh pengguna terdaftar, status verifikasi email, serta relasi dan peran pada entitas bisnis.
                </p>
            </div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-xs text-xs font-bold text-slate-700 dark:text-slate-300 shrink-0">
                    <i data-lucide="users" class="w-4 h-4 text-indigo-600 dark:text-indigo-400"></i>
                    <span>Total: <strong class="text-slate-900 dark:text-white">{{ number_format($users->total()) }}</strong> Pengguna</span>
                </div>
                <button
                    type="button"
                    onclick="openCreateUserModal()"
                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500 shrink-0"
                >
                    <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
                    <span>Buat Akun</span>
                </button>
            </div>
        </div>

        {{-- Search & Filter Bar --}}
        <div class="p-4 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-xs">
            <form method="GET" action="{{ route('platform.users.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-center">
                {{-- Search query input --}}
                <div class="lg:col-span-5 relative">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <i data-lucide="search" class="w-4 h-4"></i>
                    </span>
                    <input
                        type="text"
                        name="q"
                        value="{{ $filters['q'] }}"
                        placeholder="Cari nama, email, atau nama bisnis..."
                        class="w-full pl-9 pr-3 py-2 rounded-xl text-xs bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                        aria-label="Cari pengguna"
                    />
                </div>

                {{-- Account Type Filter --}}
                <div class="lg:col-span-3">
                    <select
                        name="type"
                        class="w-full px-3 py-2 rounded-xl text-xs bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                        aria-label="Filter tipe akun"
                    >
                        <option value="">Semua Tipe Akun</option>
                        <option value="platform_admin" {{ $filters['type'] === 'platform_admin' ? 'selected' : '' }}>Platform Admin</option>
                        <option value="business_user" {{ $filters['type'] === 'business_user' ? 'selected' : '' }}>User Bisnis</option>
                        <option value="unconnected" {{ $filters['type'] === 'unconnected' ? 'selected' : '' }}>Belum Terhubung</option>
                    </select>
                </div>

                {{-- Email Verification Filter --}}
                <div class="lg:col-span-2">
                    <select
                        name="verification"
                        class="w-full px-3 py-2 rounded-xl text-xs bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                        aria-label="Filter status verifikasi"
                    >
                        <option value="">Semua Verifikasi</option>
                        <option value="verified" {{ $filters['verification'] === 'verified' ? 'selected' : '' }}>Terverifikasi</option>
                        <option value="unverified" {{ $filters['verification'] === 'unverified' ? 'selected' : '' }}>Belum Verifikasi</option>
                    </select>
                </div>

                {{-- Actions --}}
                <div class="lg:col-span-2 flex items-center gap-2">
                    <button
                        type="submit"
                        class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        <i data-lucide="filter" class="w-3.5 h-3.5"></i>
                        Filter
                    </button>
                    @if($filters['q'] || $filters['type'] || $filters['verification'])
                        <a
                            href="{{ route('platform.users.index') }}"
                            class="p-2 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-500 dark:text-slate-400 text-xs font-semibold transition-colors"
                            title="Reset Filter"
                        >
                            <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>

        {{-- Table Container --}}
        <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-600 dark:text-slate-400" aria-label="Daftar Pengguna Platform">
                    <thead class="bg-slate-50 dark:bg-slate-800/50 border-b border-slate-200/80 dark:border-slate-800 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 select-none">
                        <tr>
                            <th scope="col" class="py-3.5 px-4 md:px-6">Nama & Email</th>
                            <th scope="col" class="py-3.5 px-4">Tipe Akun</th>
                            <th scope="col" class="py-3.5 px-4">Email Verified</th>
                            <th scope="col" class="py-3.5 px-3 text-center">Jumlah Bisnis</th>
                            <th scope="col" class="py-3.5 px-4">Role / Relasi Bisnis</th>
                            <th scope="col" class="py-3.5 px-4">Tanggal Daftar</th>
                            <th scope="col" class="py-3.5 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse($users as $user)
                            @php
                                $isPlatformAdmin = (bool) $user->is_platform_admin;
                                $hasBusiness = $user->businesses_count > 0;
                                $accountType = $isPlatformAdmin ? 'Platform Admin' : ($hasBusiness ? 'User Bisnis' : 'Belum Terhubung');
                                $isEmailVerified = $user->email_verified_at !== null;

                                $userPayload = [
                                    'id' => $user->id,
                                    'name' => $user->name,
                                    'email' => $user->email,
                                    'initials' => $user->initials(),
                                    'is_platform_admin' => $isPlatformAdmin,
                                    'account_type' => $accountType,
                                    'is_email_verified' => $isEmailVerified,
                                    'email_verified_at' => $user->email_verified_at ? $user->email_verified_at->format('d M Y, H:i') : null,
                                    'businesses_count' => $user->businesses_count,
                                    'created_at' => $user->created_at ? $user->created_at->format('d M Y, H:i') : '-',
                                    'updated_at' => $user->updated_at ? $user->updated_at->format('d M Y, H:i') : '-',
                                    'show_url' => route('platform.users.show', $user),
                                    'businesses' => $user->businesses->map(function ($b) {
                                        return [
                                            'id' => $b->id,
                                            'name' => $b->name,
                                            'slug' => $b->slug,
                                            'status' => $b->status,
                                            'business_type' => $b->businessTypeLabel(),
                                            'role' => $b->pivot->role ?? '',
                                            'role_label' => \App\Models\Business::roleLabel($b->pivot->role ?? ''),
                                            'joined_at' => $b->pivot->created_at ? \Illuminate\Support\Carbon::parse($b->pivot->created_at)->format('d M Y') : '-',
                                            'url' => route('platform.businesses.show', $b),
                                        ];
                                    })->values()->all(),
                                ];
                            @endphp
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                                {{-- Nama & Email --}}
                                <td class="py-3.5 px-4 md:px-6">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-xl bg-gradient-to-br {{ $isPlatformAdmin ? 'from-purple-600 to-indigo-700 text-white' : 'from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 text-slate-700 dark:text-slate-300' }} flex items-center justify-center font-bold text-xs shrink-0 shadow-xs cursor-pointer open-user-detail-btn" data-user='@json($userPayload)' title="Lihat detail {{ $user->name }}">
                                            {{ $user->initials() }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 dark:text-white truncate max-w-xs">
                                                <button
                                                    type="button"
                                                    class="hover:text-indigo-600 dark:hover:text-indigo-400 focus:outline-none text-left open-user-detail-btn font-bold"
                                                    data-user='@json($userPayload)'
                                                >
                                                    {{ $user->name }}
                                                </button>
                                            </div>
                                            <div class="text-[11px] font-mono text-slate-400 dark:text-slate-500 truncate max-w-xs">
                                                {{ $user->email }}
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                {{-- Tipe Akun --}}
                                <td class="py-3.5 px-4">
                                    @if($isPlatformAdmin)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 border border-purple-200/80 dark:border-purple-800/60">
                                            <i data-lucide="shield-check" class="w-3.5 h-3.5 text-purple-600 dark:text-purple-400"></i>
                                            Platform Admin
                                        </span>
                                    @elseif($hasBusiness)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800/60">
                                            <i data-lucide="briefcase" class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400"></i>
                                            User Bisnis
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/60">
                                            <i data-lucide="link-2-off" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400"></i>
                                            Belum Terhubung
                                        </span>
                                    @endif
                                </td>

                                {{-- Email Verified --}}
                                <td class="py-3.5 px-4">
                                    @if($isEmailVerified)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-800/60">
                                            <i data-lucide="check" class="w-3 h-3 text-emerald-600 dark:text-emerald-400"></i>
                                            Terverifikasi
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                                            <i data-lucide="clock" class="w-3 h-3 text-slate-400"></i>
                                            Belum Verifikasi
                                        </span>
                                    @endif
                                </td>

                                {{-- Jumlah Bisnis --}}
                                <td class="py-3.5 px-3 text-center">
                                    <span class="font-bold text-slate-800 dark:text-slate-200">
                                        {{ number_format($user->businesses_count) }}
                                    </span>
                                </td>

                                {{-- Role / Relasi Bisnis --}}
                                <td class="py-3.5 px-4">
                                    @if($user->businesses->isNotEmpty())
                                        <div class="space-y-1">
                                            @foreach($user->businesses->take(2) as $business)
                                                <div class="text-[11px] truncate max-w-[200px]" title="{{ $business->name }} ({{ \App\Models\Business::roleLabel($business->pivot->role ?? '') }})">
                                                    <span class="font-medium text-slate-800 dark:text-slate-200">{{ $business->name }}</span>
                                                    <span class="text-slate-400 dark:text-slate-500">({{ \App\Models\Business::roleLabel($business->pivot->role ?? '') }})</span>
                                                </div>
                                            @endforeach
                                            @if($user->businesses_count > 2)
                                                <span class="inline-block text-[10px] text-slate-400 dark:text-slate-500 font-medium">
                                                    +{{ $user->businesses_count - 2 }} bisnis lain
                                                </span>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-slate-400 italic text-[11px]">-</span>
                                    @endif
                                </td>

                                {{-- Tanggal Daftar --}}
                                <td class="py-3.5 px-4 text-slate-500 dark:text-slate-400 whitespace-nowrap">
                                    {{ $user->created_at ? $user->created_at->format('d M Y') : '-' }}
                                </td>

                                {{-- Aksi --}}
                                <td class="py-3.5 px-4 text-right">
                                    <div class="inline-flex items-center gap-1.5 justify-end">
                                        @if(!$isEmailVerified)
                                            <form method="POST" action="{{ route('platform.users.verify-email', $user) }}" class="inline">
                                                @csrf
                                                <button
                                                    type="submit"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/60 dark:hover:bg-emerald-900/70 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800 transition-colors cursor-pointer"
                                                    title="Verifikasi email {{ $user->email }} secara manual"
                                                >
                                                    <i data-lucide="check-circle" class="w-3.5 h-3.5"></i>
                                                    <span>Verifikasi</span>
                                                </button>
                                            </form>
                                        @endif

                                        {{-- Tombol Detail: Membuka Modal Detail Interaktif --}}
                                        <button
                                            type="button"
                                            class="open-user-detail-btn inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-indigo-50 dark:bg-slate-800 dark:hover:bg-indigo-950/60 text-slate-700 hover:text-indigo-600 dark:text-slate-300 dark:hover:text-indigo-400 transition-colors"
                                            data-user='@json($userPayload)'
                                            title="Lihat detail {{ $user->name }} di modal"
                                        >
                                            <span>Detail</span>
                                            <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                                        </button>

                                        {{-- Tombol Buka di Tab / Halaman Baru --}}
                                        <a
                                            href="{{ route('platform.users.show', $user) }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="p-1 rounded-lg text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                                            title="Buka detail di halaman / tab baru"
                                            aria-label="Buka detail {{ $user->name }} di tab baru"
                                        >
                                            <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-12 px-4 text-center">
                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                        <i data-lucide="inbox" class="w-6 h-6"></i>
                                    </div>
                                    <p class="text-sm font-bold text-slate-700 dark:text-slate-300">
                                        @if($filters['q'] || $filters['type'] || $filters['verification'])
                                            Tidak ada pengguna yang cocok dengan filter pencarian.
                                        @else
                                            Belum ada pengguna terdaftar di sistem.
                                        @endif
                                    </p>
                                    @if($filters['q'] || $filters['type'] || $filters['verification'])
                                        <div class="mt-2">
                                            <a href="{{ route('platform.users.index') }}" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                                                Reset filter pencarian
                                            </a>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Pagination Links --}}
            @if($users->hasPages())
                <div class="p-4 border-t border-slate-200/80 dark:border-slate-800">
                    {{ $users->links() }}
                </div>
            @endif
        </div>

    </div>

    {{-- ==================== MODAL 1: DETAIL PENGGUNA PLATFORM ==================== --}}
    <div
        id="user-detail-modal"
        class="fixed inset-0 z-50 hidden overflow-y-auto"
        aria-labelledby="user-detail-modal-title"
        role="dialog"
        aria-modal="true"
    >
        {{-- Backdrop --}}
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity" onclick="closeUserDetailModal()"></div>

        {{-- Modal Container --}}
        <div class="min-h-full flex items-center justify-center p-4">
            <div class="relative w-full max-w-2xl rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl p-6 space-y-6 animate-in fade-in zoom-in-95 duration-150">
                
                {{-- Modal Header --}}
                <div class="flex items-start justify-between pb-4 border-b border-slate-100 dark:border-slate-800 gap-4">
                    <div class="flex items-center gap-3.5">
                        <div
                            id="detail-avatar"
                            class="w-12 h-12 rounded-2xl bg-gradient-to-br from-indigo-500 to-purple-600 text-white flex items-center justify-center font-black text-base shrink-0 shadow-xs"
                        >
                            U
                        </div>
                        <div class="space-y-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span
                                    id="detail-badge-account-type"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800/60"
                                >
                                    User Bisnis
                                </span>
                                <span
                                    id="detail-badge-verification"
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-800/60"
                                >
                                    Email Terverifikasi
                                </span>
                                <span
                                    id="detail-user-id"
                                    class="font-mono text-xs text-slate-400 dark:text-slate-500"
                                >
                                    ID: #0
                                </span>
                            </div>
                            <h2
                                id="user-detail-modal-title"
                                class="text-lg font-black tracking-tight text-slate-900 dark:text-white"
                            >
                                Detail Pengguna
                            </h2>
                            <p
                                id="detail-email"
                                class="text-xs font-mono text-slate-500 dark:text-slate-400"
                            >
                                user@example.com
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onclick="closeUserDetailModal()"
                        class="p-1.5 rounded-xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                        title="Tutup Modal"
                    >
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                {{-- Modal Body: Grid Informasi Akun --}}
                <div class="space-y-5">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-3 flex items-center gap-2">
                            <i data-lucide="info" class="w-3.5 h-3.5"></i>
                            Informasi Identitas & Status
                        </h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 p-4 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800 text-xs">
                            <div>
                                <span class="block text-[11px] text-slate-400 dark:text-slate-500">Nama Lengkap</span>
                                <span id="detail-full-name" class="font-bold text-slate-900 dark:text-white">-</span>
                            </div>
                            <div>
                                <span class="block text-[11px] text-slate-400 dark:text-slate-500">Alamat Email</span>
                                <span id="detail-email-full" class="font-semibold text-slate-900 dark:text-white font-mono">-</span>
                            </div>
                            <div>
                                <span class="block text-[11px] text-slate-400 dark:text-slate-500">Hak Akses Platform Admin</span>
                                <span id="detail-admin-status" class="font-semibold text-slate-900 dark:text-white">-</span>
                            </div>
                            <div>
                                <span class="block text-[11px] text-slate-400 dark:text-slate-500">Status & Waktu Verifikasi</span>
                                <span id="detail-verification-time" class="font-semibold text-slate-900 dark:text-white">-</span>
                            </div>
                            <div>
                                <span class="block text-[11px] text-slate-400 dark:text-slate-500">Tanggal Terdaftar</span>
                                <span id="detail-created-at" class="font-medium text-slate-700 dark:text-slate-300">-</span>
                            </div>
                            <div>
                                <span class="block text-[11px] text-slate-400 dark:text-slate-500">Terakhir Diperbarui</span>
                                <span id="detail-updated-at" class="font-medium text-slate-700 dark:text-slate-300">-</span>
                            </div>
                        </div>
                    </div>

                    {{-- Modal Body: Keanggotaan Bisnis --}}
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 flex items-center gap-2">
                                <i data-lucide="building-2" class="w-3.5 h-3.5"></i>
                                Keanggotaan Bisnis
                            </h3>
                            <span id="detail-business-count-badge" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400">
                                0 Bisnis
                            </span>
                        </div>

                        {{-- Bisnis List Container --}}
                        <div id="detail-businesses-list" class="space-y-2 max-h-56 overflow-y-auto pr-1">
                            {{-- Dynamically populated --}}
                        </div>

                        {{-- Bisnis Empty State --}}
                        <div id="detail-businesses-empty" class="hidden p-6 rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800 text-center">
                            <i data-lucide="link-2-off" class="w-7 h-7 text-slate-400 mx-auto mb-2"></i>
                            <p class="text-xs font-bold text-slate-700 dark:text-slate-300">Pengguna ini belum terhubung ke entitas bisnis mana pun.</p>
                            <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">Akun ini berstatus mandiri atau belum ditugaskan sebagai staf / kasir.</p>
                        </div>
                    </div>
                </div>

                {{-- Modal Footer --}}
                <div class="flex flex-col sm:flex-row items-center justify-between gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
                    <div class="flex items-center gap-2 w-full sm:w-auto">
                        <a
                            id="detail-open-new-tab-btn"
                            href="#"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-bold transition-colors w-full sm:w-auto"
                            title="Buka detail lengkap di tab baru"
                        >
                            <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                            <span>Buka di Halaman Baru</span>
                        </a>
                        <a
                            id="detail-open-full-btn"
                            href="#"
                            class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 text-indigo-700 dark:text-indigo-300 text-xs font-bold transition-colors w-full sm:w-auto"
                        >
                            <i data-lucide="settings" class="w-3.5 h-3.5"></i>
                            <span>Halaman Lengkap / Edit</span>
                        </a>
                    </div>
                    <button
                        type="button"
                        onclick="closeUserDetailModal()"
                        class="w-full sm:w-auto px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-bold transition-colors"
                    >
                        Tutup
                    </button>
                </div>

            </div>
        </div>
    </div>


    {{-- ==================== MODAL 2: BUAT AKUN PENGGUNA BARU ==================== --}}
    <div
        id="create-user-modal"
        class="fixed inset-0 z-50 hidden overflow-y-auto"
        aria-labelledby="create-user-modal-title"
        role="dialog"
        aria-modal="true"
    >
        {{-- Backdrop --}}
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity" onclick="closeCreateUserModal()"></div>

        {{-- Modal Container --}}
        <div class="min-h-full flex items-center justify-center p-4">
            <div class="relative w-full max-w-lg rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl p-6 space-y-5 animate-in fade-in zoom-in-95 duration-150">
                
                {{-- Header --}}
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                    <div class="flex items-center gap-2.5">
                        <span class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                            <i data-lucide="user-plus" class="w-5 h-5"></i>
                        </span>
                        <div>
                            <h2 id="create-user-modal-title" class="text-base font-black text-slate-900 dark:text-white">
                                Buat Akun Pengguna Baru
                            </h2>
                            <p class="text-[11px] text-slate-400 dark:text-slate-500">
                                Tambahkan akun pengguna baru ke platform dengan kredensial login.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onclick="closeCreateUserModal()"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                    >
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>

                {{-- Form Buat Akun --}}
                <form method="POST" action="{{ route('platform.users.store') }}" class="space-y-4">
                    @csrf

                    {{-- Nama Lengkap --}}
                    <div>
                        <label for="new_user_name" class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">
                            Nama Lengkap <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="new_user_name"
                            name="name"
                            type="text"
                            placeholder="cth: Ahmad Fauzi"
                            value="{{ old('name') }}"
                            maxlength="120"
                            class="w-full px-3 py-2 rounded-xl text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            required
                        />
                        @error('name')<p class="mt-1 text-[11px] text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    </div>

                    {{-- Alamat Email --}}
                    <div>
                        <label for="new_user_email" class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">
                            Alamat Email <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="new_user_email"
                            name="email"
                            type="email"
                            placeholder="cth: ahmad@domain.com"
                            value="{{ old('email') }}"
                            maxlength="255"
                            class="w-full px-3 py-2 rounded-xl text-xs font-mono bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            required
                        />
                        @error('email')<p class="mt-1 text-[11px] text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    </div>

                    {{-- Kata Sandi & Konfirmasi --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="new_user_password" class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">
                                Kata Sandi <span class="text-rose-500">*</span>
                            </label>
                            <input
                                id="new_user_password"
                                name="password"
                                type="password"
                                placeholder="Minimal 8 karakter"
                                minlength="8"
                                class="w-full px-3 py-2 rounded-xl text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                required
                            />
                            @error('password')<p class="mt-1 text-[11px] text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="new_user_password_confirmation" class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">
                                Konfirmasi Kata Sandi <span class="text-rose-500">*</span>
                            </label>
                            <input
                                id="new_user_password_confirmation"
                                name="password_confirmation"
                                type="password"
                                placeholder="Ulangi kata sandi"
                                minlength="8"
                                class="w-full px-3 py-2 rounded-xl text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                required
                            />
                        </div>
                    </div>

                    {{-- Opsi Hak Akses & Verifikasi --}}
                    <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800 space-y-3">
                        <label class="flex items-center gap-2 cursor-pointer select-none">
                            <input
                                type="checkbox"
                                name="is_platform_admin"
                                value="1"
                                {{ old('is_platform_admin') ? 'checked' : '' }}
                                class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                            />
                            <span class="text-xs font-semibold text-slate-700 dark:text-slate-300">
                                Jadikan Platform Admin (Operator Global)
                            </span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer select-none">
                            <input
                                type="checkbox"
                                name="verify_email"
                                value="1"
                                checked
                                class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                            />
                            <span class="text-xs font-semibold text-slate-700 dark:text-slate-300">
                                Tandai Email Langsung Terverifikasi
                            </span>
                        </label>
                    </div>

                    {{-- Actions --}}
                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            onclick="closeCreateUserModal()"
                            class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-semibold transition-colors"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <i data-lucide="check" class="w-3.5 h-3.5"></i>
                            <span>Simpan & Buat Akun</span>
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>

    {{-- ==================== CLIENT JAVASCRIPT ==================== --}}
    <script>
        // Modal Buat Akun Handlers
        function openCreateUserModal() {
            const modal = document.getElementById('create-user-modal');
            if (modal) {
                modal.classList.remove('hidden');
                document.body.style.overflow = 'hidden';
                setTimeout(() => {
                    document.getElementById('new_user_name')?.focus();
                }, 50);
                if (typeof lucide !== 'undefined') lucide.createIcons();
            }
        }

        function closeCreateUserModal() {
            const modal = document.getElementById('create-user-modal');
            if (modal) {
                modal.classList.add('hidden');
                document.body.style.overflow = '';
            }
        }

        // Modal Detail Pengguna Handlers
        function openUserDetailModal(userData) {
            const modal = document.getElementById('user-detail-modal');
            if (!modal || !userData) return;

            // Avatar & Initials
            const avatarEl = document.getElementById('detail-avatar');
            if (avatarEl) {
                avatarEl.textContent = userData.initials || 'U';
                if (userData.is_platform_admin) {
                    avatarEl.className = 'w-12 h-12 rounded-2xl bg-gradient-to-br from-purple-600 to-indigo-700 text-white flex items-center justify-center font-black text-base shrink-0 shadow-xs';
                } else {
                    avatarEl.className = 'w-12 h-12 rounded-2xl bg-gradient-to-br from-indigo-500 to-indigo-700 text-white flex items-center justify-center font-black text-base shrink-0 shadow-xs';
                }
            }

            // Title & Email
            const titleEl = document.getElementById('user-detail-modal-title');
            if (titleEl) titleEl.textContent = userData.name || '-';

            const emailEl = document.getElementById('detail-email');
            if (emailEl) emailEl.textContent = userData.email || '-';

            const emailFullEl = document.getElementById('detail-email-full');
            if (emailFullEl) emailFullEl.textContent = userData.email || '-';

            const fullNameEl = document.getElementById('detail-full-name');
            if (fullNameEl) fullNameEl.textContent = userData.name || '-';

            const userIdEl = document.getElementById('detail-user-id');
            if (userIdEl) userIdEl.textContent = 'ID: #' + userData.id;

            // Badges
            const badgeAccountTypeEl = document.getElementById('detail-badge-account-type');
            if (badgeAccountTypeEl) {
                badgeAccountTypeEl.textContent = userData.account_type || (userData.is_platform_admin ? 'Platform Admin' : 'User Bisnis');
                if (userData.is_platform_admin) {
                    badgeAccountTypeEl.className = 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 border border-purple-200/80 dark:border-purple-800/60';
                } else if (userData.businesses_count > 0) {
                    badgeAccountTypeEl.className = 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800/60';
                } else {
                    badgeAccountTypeEl.className = 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/60';
                }
            }

            const badgeVerificationEl = document.getElementById('detail-badge-verification');
            if (badgeVerificationEl) {
                if (userData.is_email_verified) {
                    badgeVerificationEl.className = 'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-800/60';
                    badgeVerificationEl.innerHTML = '<i data-lucide="check" class="w-3 h-3 text-emerald-600 dark:text-emerald-400"></i> Email Terverifikasi';
                } else {
                    badgeVerificationEl.className = 'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700';
                    badgeVerificationEl.innerHTML = '<i data-lucide="clock" class="w-3 h-3 text-slate-400"></i> Belum Verifikasi';
                }
            }

            // Admin Status & Verification time
            const adminStatusEl = document.getElementById('detail-admin-status');
            if (adminStatusEl) {
                adminStatusEl.textContent = userData.is_platform_admin ? 'Ya (Operator Global)' : 'Tidak (Pengguna Standar)';
            }

            const verificationTimeEl = document.getElementById('detail-verification-time');
            if (verificationTimeEl) {
                verificationTimeEl.textContent = userData.is_email_verified ? (userData.email_verified_at || 'Terverifikasi') : 'Belum Diverifikasi';
            }

            const createdAtEl = document.getElementById('detail-created-at');
            if (createdAtEl) createdAtEl.textContent = userData.created_at || '-';

            const updatedAtEl = document.getElementById('detail-updated-at');
            if (updatedAtEl) updatedAtEl.textContent = userData.updated_at || '-';

            // Businesses
            const countBadge = document.getElementById('detail-business-count-badge');
            if (countBadge) countBadge.textContent = (userData.businesses_count || 0) + ' Bisnis';

            const listEl = document.getElementById('detail-businesses-list');
            const emptyEl = document.getElementById('detail-businesses-empty');

            if (listEl && emptyEl) {
                listEl.innerHTML = '';
                const businesses = Array.isArray(userData.businesses) ? userData.businesses : [];

                if (businesses.length === 0) {
                    listEl.classList.add('hidden');
                    emptyEl.classList.remove('hidden');
                } else {
                    emptyEl.classList.add('hidden');
                    listEl.classList.remove('hidden');

                    businesses.forEach(b => {
                        const isOwner = (b.role === 'owner' || b.role === 'pemilik');
                        const card = document.createElement('div');
                        card.className = 'p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3 text-xs';
                        card.innerHTML = `
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-slate-900 dark:text-white truncate">${b.name}</span>
                                    <span class="text-[10px] px-1.5 py-0.2 rounded font-mono text-slate-400 dark:text-slate-500 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">${b.slug}</span>
                                </div>
                                <div class="flex items-center gap-2 mt-1 text-[11px] text-slate-500 dark:text-slate-400">
                                    <span>${b.business_type || 'Retail'}</span>
                                    <span>&bull;</span>
                                    <span>Bergabung: ${b.joined_at || '-'}</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${isOwner ? 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/60' : 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800/60'}">
                                    ${b.role_label || b.role || 'Anggota'}
                                </span>
                                ${b.url ? `<a href="${b.url}" target="_blank" rel="noopener noreferrer" class="p-1.5 rounded-lg text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-white dark:hover:bg-slate-700 transition-colors" title="Buka Detail Bisnis"><i data-lucide="external-link" class="w-3.5 h-3.5"></i></a>` : ''}
                            </div>
                        `;
                        listEl.appendChild(card);
                    });
                }
            }

            // Links
            const newTabBtn = document.getElementById('detail-open-new-tab-btn');
            if (newTabBtn) newTabBtn.href = userData.show_url || '#';

            const fullBtn = document.getElementById('detail-open-full-btn');
            if (fullBtn) fullBtn.href = userData.show_url || '#';

            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function closeUserDetailModal() {
            const modal = document.getElementById('user-detail-modal');
            if (modal) {
                modal.classList.add('hidden');
                document.body.style.overflow = '';
            }
        }

        // Attach event listeners
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.open-user-detail-btn').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const raw = this.getAttribute('data-user');
                    if (raw) {
                        try {
                            const data = JSON.parse(raw);
                            openUserDetailModal(data);
                        } catch (err) {
                            console.error('Failed to parse user data:', err);
                        }
                    }
                });
            });

            // Keyboard Escape handling
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    closeUserDetailModal();
                    closeCreateUserModal();
                }
            });

            @if($errors->has('name') || $errors->has('email') || $errors->has('password'))
                openCreateUserModal();
            @endif
        });
    </script>
</x-layouts::platform>
