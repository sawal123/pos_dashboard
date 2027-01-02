@props([
    'payments' => null,
])

<section class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 shadow-xs p-5 space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-slate-100 dark:border-slate-800 pb-3">
        <div>
            <h2 class="text-sm font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                <i data-lucide="receipt" class="w-4 h-4 text-indigo-600 dark:text-indigo-400"></i>
                <span>Riwayat Transaksi Langganan</span>
            </h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                Daftar transaksi pembayaran paket Cloud dan tagihan akun bisnis Anda.
            </p>
        </div>
    </div>

    @if($payments === null || $payments->isEmpty())
        <div class="py-8 text-center space-y-2">
            <div class="w-10 h-10 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 dark:text-slate-500 flex items-center justify-center mx-auto">
                <i data-lucide="inbox" class="w-5 h-5"></i>
            </div>
            <p class="text-xs font-medium text-slate-600 dark:text-slate-300">Belum ada riwayat transaksi</p>
            <p class="text-[11px] text-slate-400 dark:text-slate-500">Transaksi baru akan tercatat di sini setelah Anda memulai langganan.</p>
        </div>
    @else
        {{-- Desktop Table --}}
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-600 dark:text-slate-300">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] uppercase tracking-wider text-slate-400 dark:text-slate-500 font-bold">
                        <th class="py-3 px-3">Order ID & Tanggal</th>
                        <th class="py-3 px-3">Paket</th>
                        <th class="py-3 px-3">Periode</th>
                        <th class="py-3 px-3 text-right">Total</th>
                        <th class="py-3 px-3 text-center">Status</th>
                        <th class="py-3 px-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach($payments as $payment)
                        @php
                            $isPending = $payment->status === \App\Models\SubscriptionPayment::STATUS_PENDING;
                            $isPaid = $payment->status === \App\Models\SubscriptionPayment::STATUS_PAID;
                            $isCancelled = $payment->status === \App\Models\SubscriptionPayment::STATUS_CANCELLED;
                            $isFailed = $payment->status === \App\Models\SubscriptionPayment::STATUS_FAILED;
                            $isExpired = $payment->status === \App\Models\SubscriptionPayment::STATUS_EXPIRED;

                            $badgeClass = match($payment->status) {
                                \App\Models\SubscriptionPayment::STATUS_PAID => 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800',
                                \App\Models\SubscriptionPayment::STATUS_PENDING => 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800',
                                \App\Models\SubscriptionPayment::STATUS_FAILED => 'bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800',
                                \App\Models\SubscriptionPayment::STATUS_CANCELLED => 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-700',
                                \App\Models\SubscriptionPayment::STATUS_EXPIRED => 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border-slate-200 dark:border-slate-700',
                                default => 'bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 border-purple-200 dark:border-purple-800',
                            };

                            $dotClass = match($payment->status) {
                                \App\Models\SubscriptionPayment::STATUS_PAID => 'bg-emerald-500',
                                \App\Models\SubscriptionPayment::STATUS_PENDING => 'bg-amber-500 animate-pulse',
                                \App\Models\SubscriptionPayment::STATUS_FAILED => 'bg-rose-500',
                                default => 'bg-slate-400',
                            };

                            $statusText = match($payment->status) {
                                \App\Models\SubscriptionPayment::STATUS_PAID => 'Berhasil',
                                \App\Models\SubscriptionPayment::STATUS_PENDING => 'Menunggu Pembayaran',
                                \App\Models\SubscriptionPayment::STATUS_FAILED => 'Gagal',
                                \App\Models\SubscriptionPayment::STATUS_CANCELLED => 'Dibatalkan',
                                \App\Models\SubscriptionPayment::STATUS_EXPIRED => 'Kedaluwarsa',
                                default => ucfirst($payment->status),
                            };

                            $periodLabel = match($payment->billing_period) {
                                'monthly' => 'Bulanan',
                                'yearly' => 'Tahunan',
                                default => ucfirst((string) $payment->billing_period),
                            };

                            $paymentTypeLabel = match((string) ($payment->provider_payment_type ?? '')) {
                                'manual_admin' => 'Aktivasi / Perpanjangan Manual Admin',
                                'qris' => 'QRIS',
                                'bank_transfer' => 'Transfer Bank / Virtual Account',
                                'gopay' => 'GoPay',
                                'shopeepay' => 'ShopeePay',
                                'credit_card' => 'Kartu Kredit / Debit',
                                'cstore' => 'Gerai Retail (Alfamart / Indomaret)',
                                '' => $payment->isManual() ? 'Manual Admin' : 'Midtrans Snap',
                                default => ucwords(str_replace('_', ' ', (string) $payment->provider_payment_type)),
                            };

                            $detailPayload = [
                                'order_id' => (string) $payment->provider_order_id,
                                'status' => (string) $payment->status,
                                'status_text' => $statusText,
                                'badge_class' => $badgeClass,
                                'is_manual' => $payment->isManual(),
                                'provider_label' => $payment->isManual() ? 'Manual Admin' : strtoupper((string) $payment->provider),
                                'payment_type' => $paymentTypeLabel,
                                'plan_label' => ucfirst((string) $payment->plan),
                                'period_label' => $periodLabel,
                                'amount_formatted' => 'Rp '.number_format((int) $payment->amount, 0, ',', '.'),
                                'created_at' => $payment->created_at ? $payment->created_at->translatedFormat('d M Y, H:i').' WIB' : '-',
                                'paid_at' => $payment->paid_at ? $payment->paid_at->translatedFormat('d M Y, H:i').' WIB' : null,
                                'activated_at' => $payment->activated_at ? $payment->activated_at->translatedFormat('d M Y, H:i').' WIB' : null,
                                'expires_at' => $payment->expires_at ? $payment->expires_at->translatedFormat('d M Y, H:i').' WIB' : null,
                                'provider_transaction_id' => $payment->provider_transaction_id,
                                'actor_name' => is_array($payment->provider_payload) ? ($payment->provider_payload['actor_name'] ?? null) : null,
                                'note' => $payment->manualNote(),
                                'redirect_url' => $isPending ? $payment->redirect_url : null,
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/40 transition-colors">
                            {{-- Order ID & Date --}}
                            <td class="py-3 px-3">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-mono font-semibold text-slate-900 dark:text-white truncate max-w-[200px]" title="{{ $payment->provider_order_id }}">
                                        {{ $payment->provider_order_id }}
                                    </span>
                                    @if($payment->isManual())
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/60">
                                            Manual Admin
                                        </span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">
                                    {{ $payment->created_at?->translatedFormat('d M Y, H:i') ?? '-' }} WIB
                                    @if($payment->manualNote())
                                        &bull; {{ $payment->manualNote() }}
                                    @endif
                                </div>
                            </td>

                            {{-- Plan --}}
                            <td class="py-3 px-3">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-800/60">
                                    <i data-lucide="cloud" class="w-3 h-3"></i>
                                    <span>{{ ucfirst($payment->plan) }}</span>
                                </span>
                            </td>

                            {{-- Period --}}
                            <td class="py-3 px-3">
                                <span class="text-xs font-medium text-slate-700 dark:text-slate-300">
                                    {{ $periodLabel }}
                                </span>
                            </td>

                            {{-- Amount --}}
                            <td class="py-3 px-3 text-right font-bold text-slate-900 dark:text-white tabular-nums">
                                Rp {{ number_format((int) $payment->amount, 0, ',', '.') }}
                            </td>

                            {{-- Status Badge --}}
                            <td class="py-3 px-3 text-center">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-bold border {{ $badgeClass }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $dotClass }}"></span>
                                    <span>{{ $statusText }}</span>
                                </span>
                            </td>

                            {{-- Actions --}}
                            <td class="py-3 px-3 text-right">
                                <div class="inline-flex items-center gap-1.5 justify-end">
                                    @if($isPending)
                                        @if(!empty($payment->redirect_url))
                                            <a
                                                href="{{ $payment->redirect_url }}"
                                                target="_blank"
                                                class="px-2.5 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs transition-colors inline-flex items-center gap-1 shadow-xs"
                                                title="Lanjutkan Pembayaran"
                                            >
                                                <i data-lucide="external-link" class="w-3 h-3"></i>
                                                <span>Bayar</span>
                                            </a>
                                        @endif
                                        <form
                                            method="POST"
                                            action="{{ route('subscriptions.payments.sync', ['paymentId' => $payment->id]) }}"
                                            class="inline"
                                        >
                                            @csrf
                                            <button
                                                type="submit"
                                                class="px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold text-xs transition-colors inline-flex items-center gap-1 cursor-pointer"
                                                title="Periksa status pembayaran dari Midtrans"
                                            >
                                                <i data-lucide="refresh-cw" class="w-3 h-3 text-indigo-500"></i>
                                                <span>Cek Status</span>
                                            </button>
                                        </form>
                                        <form
                                            method="POST"
                                            action="{{ route('subscriptions.payments.cancel', ['paymentId' => $payment->id]) }}"
                                            data-confirm-title="Batalkan Transaksi Pembayaran"
                                            data-confirm-message="Apakah Anda yakin ingin membatalkan transaksi pembayaran ini?"
                                            data-confirm-button="Ya, Batalkan"
                                            data-confirm-variant="danger"
                                            class="inline"
                                        >
                                            @csrf
                                            <button
                                                type="submit"
                                                class="px-2.5 py-1.5 rounded-xl border border-rose-200 dark:border-rose-800 text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 font-semibold text-xs transition-colors cursor-pointer"
                                                title="Batalkan Transaksi"
                                            >
                                                Batalkan
                                            </button>
                                        </form>
                                    @endif
                                    <button
                                        type="button"
                                        data-open-sub-payment-detail='@json($detailPayload)'
                                        class="px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold text-xs transition-colors inline-flex items-center gap-1 cursor-pointer"
                                        title="Lihat detail transaksi"
                                    >
                                        <i data-lucide="eye" class="w-3 h-3 text-indigo-500"></i>
                                        <span>Detail</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Mobile Cards --}}
        <div class="md:hidden space-y-3">
            @foreach($payments as $payment)
                @php
                    $isPending = $payment->status === \App\Models\SubscriptionPayment::STATUS_PENDING;
                    $badgeClass = match($payment->status) {
                        \App\Models\SubscriptionPayment::STATUS_PAID => 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800',
                        \App\Models\SubscriptionPayment::STATUS_PENDING => 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800',
                        \App\Models\SubscriptionPayment::STATUS_FAILED => 'bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800',
                        \App\Models\SubscriptionPayment::STATUS_CANCELLED => 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-700',
                        \App\Models\SubscriptionPayment::STATUS_EXPIRED => 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border-slate-200 dark:border-slate-700',
                        default => 'bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 border-purple-200 dark:border-purple-800',
                    };
                    $statusText = match($payment->status) {
                        \App\Models\SubscriptionPayment::STATUS_PAID => 'Berhasil',
                        \App\Models\SubscriptionPayment::STATUS_PENDING => 'Menunggu Pembayaran',
                        \App\Models\SubscriptionPayment::STATUS_FAILED => 'Gagal',
                        \App\Models\SubscriptionPayment::STATUS_CANCELLED => 'Dibatalkan',
                        \App\Models\SubscriptionPayment::STATUS_EXPIRED => 'Kedaluwarsa',
                        default => ucfirst($payment->status),
                    };
                    $periodLabel = match($payment->billing_period) {
                        'monthly' => 'Bulanan',
                        'yearly' => 'Tahunan',
                        default => ucfirst((string) $payment->billing_period),
                    };
                    $paymentTypeLabel = match((string) ($payment->provider_payment_type ?? '')) {
                        'manual_admin' => 'Aktivasi / Perpanjangan Manual Admin',
                        'qris' => 'QRIS',
                        'bank_transfer' => 'Transfer Bank / Virtual Account',
                        'gopay' => 'GoPay',
                        'shopeepay' => 'ShopeePay',
                        'credit_card' => 'Kartu Kredit / Debit',
                        'cstore' => 'Gerai Retail (Alfamart / Indomaret)',
                        '' => $payment->isManual() ? 'Manual Admin' : 'Midtrans Snap',
                        default => ucwords(str_replace('_', ' ', (string) $payment->provider_payment_type)),
                    };
                    $mobileDetailPayload = [
                        'order_id' => (string) $payment->provider_order_id,
                        'status' => (string) $payment->status,
                        'status_text' => $statusText,
                        'badge_class' => $badgeClass,
                        'is_manual' => $payment->isManual(),
                        'provider_label' => $payment->isManual() ? 'Manual Admin' : strtoupper((string) $payment->provider),
                        'payment_type' => $paymentTypeLabel,
                        'plan_label' => ucfirst((string) $payment->plan),
                        'period_label' => $periodLabel,
                        'amount_formatted' => 'Rp '.number_format((int) $payment->amount, 0, ',', '.'),
                        'created_at' => $payment->created_at ? $payment->created_at->translatedFormat('d M Y, H:i').' WIB' : '-',
                        'paid_at' => $payment->paid_at ? $payment->paid_at->translatedFormat('d M Y, H:i').' WIB' : null,
                        'activated_at' => $payment->activated_at ? $payment->activated_at->translatedFormat('d M Y, H:i').' WIB' : null,
                        'expires_at' => $payment->expires_at ? $payment->expires_at->translatedFormat('d M Y, H:i').' WIB' : null,
                        'provider_transaction_id' => $payment->provider_transaction_id,
                        'actor_name' => is_array($payment->provider_payload) ? ($payment->provider_payload['actor_name'] ?? null) : null,
                        'note' => $payment->manualNote(),
                        'redirect_url' => $isPending ? $payment->redirect_url : null,
                    ];
                @endphp
                <div class="p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="space-y-0.5">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <p class="font-mono text-xs font-bold text-slate-900 dark:text-white truncate max-w-[180px]">
                                    {{ $payment->provider_order_id }}
                                </p>
                                @if($payment->isManual())
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/60">
                                        Manual Admin
                                    </span>
                                @endif
                            </div>
                            <p class="text-[11px] text-slate-400">
                                {{ $payment->created_at?->translatedFormat('d M Y, H:i') ?? '-' }} WIB
                                @if($payment->manualNote())
                                    &bull; {{ $payment->manualNote() }}
                                @endif
                            </p>
                        </div>
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold border {{ $badgeClass }}">
                            {{ $statusText }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-800 text-xs">
                        <span class="text-slate-500 dark:text-slate-400">Paket {{ ucfirst($payment->plan) }} ({{ $periodLabel }})</span>
                        <span class="font-bold text-slate-900 dark:text-white tabular-nums">
                            Rp {{ number_format((int) $payment->amount, 0, ',', '.') }}
                        </span>
                    </div>

                    @if($isPending)
                        <div class="flex items-center gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                            @if(!empty($payment->redirect_url))
                                <a
                                    href="{{ $payment->redirect_url }}"
                                    target="_blank"
                                    class="flex-1 py-2 text-center rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs transition-colors"
                                >
                                    Bayar
                                </a>
                            @endif
                            <form
                                method="POST"
                                action="{{ route('subscriptions.payments.sync', ['paymentId' => $payment->id]) }}"
                                class="flex-1"
                            >
                                @csrf
                                <button
                                    type="submit"
                                    class="w-full py-2 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold text-xs flex items-center justify-center gap-1 cursor-pointer"
                                >
                                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-indigo-500"></i>
                                    <span>Cek Status</span>
                                </button>
                            </form>
                            <form
                                method="POST"
                                action="{{ route('subscriptions.payments.cancel', ['paymentId' => $payment->id]) }}"
                                data-confirm-title="Batalkan Transaksi Pembayaran"
                                data-confirm-message="Apakah Anda yakin ingin membatalkan transaksi pembayaran ini?"
                                data-confirm-button="Ya, Batalkan"
                                data-confirm-variant="danger"
                                class="flex-1"
                            >
                                @csrf
                                <button
                                    type="submit"
                                    class="w-full py-2 rounded-xl border border-rose-200 dark:border-rose-800 text-rose-600 dark:text-rose-400 font-semibold text-xs"
                                >
                                    Batalkan
                                </button>
                            </form>
                        </div>
                    @endif

                    <div class="pt-1">
                        <button
                            type="button"
                            data-open-sub-payment-detail='@json($mobileDetailPayload)'
                            class="w-full py-2 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold text-xs inline-flex items-center justify-center gap-1.5 cursor-pointer"
                        >
                            <i data-lucide="eye" class="w-3.5 h-3.5 text-indigo-500"></i>
                            <span>Lihat Detail Transaksi</span>
                        </button>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Pagination Links --}}
        @if($payments->hasPages())
            <div class="pt-2 border-t border-slate-100 dark:border-slate-800">
                {{ $payments->links() }}
            </div>
        @endif

        {{-- Detail Transaksi Langganan Modal --}}
        <div
            id="subPaymentDetailModal"
            class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/70 backdrop-blur-xs p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="subPaymentDetailTitle"
        >
            <div class="w-full max-w-md rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4 border-b border-slate-200/80 dark:border-slate-800">
                    <div>
                        <h3 id="subPaymentDetailTitle" class="text-sm font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                            <i data-lucide="receipt" class="w-4 h-4 text-indigo-500"></i>
                            <span>Detail Transaksi Langganan</span>
                        </h3>
                        <p class="text-[11px] text-slate-400 mt-0.5">Informasi lengkap tagihan &amp; aktivasi paket</p>
                    </div>
                    <button
                        type="button"
                        data-close-sub-payment-detail
                        class="p-1.5 rounded-xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"
                        aria-label="Tutup modal"
                    >
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>

                <div class="p-5 space-y-4 text-xs">
                    {{-- Highlight Total & Status --}}
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/60 p-4 flex items-center justify-between gap-3">
                        <div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Total Pembayaran</p>
                            <p id="subDetailAmount" class="text-xl font-black text-slate-900 dark:text-white tabular-nums mt-0.5">Rp 0</p>
                        </div>
                        <span id="subDetailStatusBadge" class="inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-bold border"></span>
                    </div>

                    {{-- Key-Value Details --}}
                    <dl class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
                        <div class="py-2.5 flex items-start justify-between gap-3">
                            <dt class="text-slate-500 dark:text-slate-400 shrink-0">Order ID</dt>
                            <dd class="text-right font-mono font-semibold text-slate-900 dark:text-white break-all flex items-center justify-end gap-1.5">
                                <span id="subDetailOrderId">-</span>
                                <button
                                    type="button"
                                    id="subDetailCopyOrderBtn"
                                    class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-400 hover:text-indigo-500 cursor-pointer shrink-0"
                                    title="Salin Order ID"
                                >
                                    <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                                </button>
                            </dd>
                        </div>
                        <div class="py-2.5 flex items-center justify-between gap-3">
                            <dt class="text-slate-500 dark:text-slate-400">Paket &amp; Periode</dt>
                            <dd id="subDetailPlanPeriod" class="font-bold text-slate-900 dark:text-white text-right">-</dd>
                        </div>
                        <div class="py-2.5 flex items-center justify-between gap-3">
                            <dt class="text-slate-500 dark:text-slate-400">Sumber / Metode</dt>
                            <dd id="subDetailMethod" class="font-semibold text-slate-800 dark:text-slate-200 text-right">-</dd>
                        </div>
                        <div class="py-2.5 flex items-center justify-between gap-3">
                            <dt class="text-slate-500 dark:text-slate-400">Dibuat</dt>
                            <dd id="subDetailCreatedAt" class="text-slate-700 dark:text-slate-300 text-right">-</dd>
                        </div>
                        <div id="subDetailPaidAtRow" class="py-2.5 hidden items-center justify-between gap-3">
                            <dt class="text-slate-500 dark:text-slate-400">Dibayar</dt>
                            <dd id="subDetailPaidAt" class="text-emerald-600 dark:text-emerald-400 font-semibold text-right">-</dd>
                        </div>
                        <div id="subDetailExpiresAtRow" class="py-2.5 hidden items-center justify-between gap-3">
                            <dt class="text-slate-500 dark:text-slate-400">Aktif Sampai</dt>
                            <dd id="subDetailExpiresAt" class="text-slate-700 dark:text-slate-300 font-semibold text-right">-</dd>
                        </div>
                        <div id="subDetailTxIdRow" class="py-2.5 hidden items-start justify-between gap-3">
                            <dt class="text-slate-500 dark:text-slate-400 shrink-0">ID Transaksi Gateway</dt>
                            <dd id="subDetailTxId" class="font-mono text-[11px] text-slate-600 dark:text-slate-300 break-all text-right">-</dd>
                        </div>
                        <div id="subDetailActorRow" class="py-2.5 hidden items-center justify-between gap-3">
                            <dt class="text-slate-500 dark:text-slate-400">Diproses Oleh</dt>
                            <dd id="subDetailActor" class="text-slate-700 dark:text-slate-300 font-semibold text-right">-</dd>
                        </div>
                        <div id="subDetailNoteRow" class="py-2.5 hidden items-start justify-between gap-3">
                            <dt class="text-slate-500 dark:text-slate-400 shrink-0">Catatan</dt>
                            <dd id="subDetailNote" class="text-slate-700 dark:text-slate-300 text-right">-</dd>
                        </div>
                    </dl>
                </div>

                <div class="px-5 py-3.5 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-2 bg-slate-50/50 dark:bg-slate-950/30">
                    <a
                        id="subDetailPayLink"
                        href="#"
                        target="_blank"
                        class="hidden px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold shadow-xs"
                    >
                        Lanjutkan Pembayaran
                    </a>
                    <button
                        type="button"
                        data-close-sub-payment-detail
                        class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-semibold cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>

        <script>
            (function () {
                const modal = document.getElementById('subPaymentDetailModal');
                if (!modal || modal.dataset.bound === 'true') return;
                modal.dataset.bound = 'true';

                let currentOrderId = '';

                function setRow(rowId, valId, value) {
                    const row = document.getElementById(rowId);
                    const el = document.getElementById(valId);
                    if (!row || !el) return;
                    if (value) {
                        el.textContent = value;
                        row.classList.remove('hidden');
                        row.classList.add('flex');
                    } else {
                        row.classList.add('hidden');
                        row.classList.remove('flex');
                    }
                }

                function openModal(data) {
                    currentOrderId = data.order_id || '';
                    document.getElementById('subDetailAmount').textContent = data.amount_formatted || 'Rp 0';
                    document.getElementById('subDetailOrderId').textContent = data.order_id || '-';
                    document.getElementById('subDetailPlanPeriod').textContent = (data.plan_label || '-') + ' — ' + (data.period_label || '-');
                    document.getElementById('subDetailMethod').textContent = (data.provider_label || '-') + (data.payment_type ? ' (' + data.payment_type + ')' : '');
                    document.getElementById('subDetailCreatedAt').textContent = data.created_at || '-';

                    const badge = document.getElementById('subDetailStatusBadge');
                    if (badge) {
                        badge.textContent = data.status_text || data.status || '-';
                        badge.className = 'inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-bold border ' + (data.badge_class || '');
                    }

                    setRow('subDetailPaidAtRow', 'subDetailPaidAt', data.paid_at);
                    setRow('subDetailExpiresAtRow', 'subDetailExpiresAt', data.expires_at);
                    setRow('subDetailTxIdRow', 'subDetailTxId', data.provider_transaction_id);
                    setRow('subDetailActorRow', 'subDetailActor', data.is_manual ? data.actor_name : null);
                    setRow('subDetailNoteRow', 'subDetailNote', data.note);

                    const payLink = document.getElementById('subDetailPayLink');
                    if (payLink) {
                        if (data.redirect_url) {
                            payLink.href = data.redirect_url;
                            payLink.classList.remove('hidden');
                        } else {
                            payLink.classList.add('hidden');
                        }
                    }

                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                }

                function closeModal() {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                }

                document.addEventListener('click', (e) => {
                    const btn = e.target.closest('[data-open-sub-payment-detail]');
                    if (btn) {
                        try {
                            openModal(JSON.parse(btn.getAttribute('data-open-sub-payment-detail') || '{}'));
                        } catch (err) {}
                        return;
                    }
                    if (e.target.closest('[data-close-sub-payment-detail]') || e.target === modal) {
                        closeModal();
                    }
                });

                document.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                        closeModal();
                    }
                });

                document.getElementById('subDetailCopyOrderBtn')?.addEventListener('click', () => {
                    if (!currentOrderId || !navigator.clipboard) return;
                    navigator.clipboard.writeText(currentOrderId).catch(() => {});
                });
            })();
        </script>
    @endif
</section>

