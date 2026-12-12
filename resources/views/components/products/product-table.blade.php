@props([
    'products' => [],
    'canManage' => false,
    'isGrosir' => false,
])

@php
    $getStockBadgeInfo = function ($status) {
        return match ($status) {
            'negative' => [
                'label' => 'Minus',
                'class' => 'bg-rose-100 dark:bg-rose-950/80 border border-rose-300 dark:border-rose-800 text-rose-800 dark:text-rose-300 font-bold',
                'dot' => 'bg-rose-600',
            ],
            'empty' => [
                'label' => 'Habis',
                'class' => 'bg-rose-50 dark:bg-rose-950/60 border border-rose-200/70 dark:border-rose-800/60 text-rose-700 dark:text-rose-400',
                'dot' => 'bg-rose-500',
            ],
            'low' => [
                'label' => 'Menipis',
                'class' => 'bg-amber-50 dark:bg-amber-950/60 border border-amber-200/70 dark:border-amber-800/60 text-amber-700 dark:text-amber-400',
                'dot' => 'bg-amber-500',
            ],
            default => [
                'label' => 'Aman',
                'class' => 'bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200/70 dark:border-emerald-800/60 text-emerald-700 dark:text-emerald-400',
                'dot' => 'bg-emerald-500',
            ],
        };
    };
@endphp

<div class="hidden md:block rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 shadow-xs overflow-hidden">
    <div class="overflow-x-auto">
        <table id="desktopProductTable" class="w-full text-left text-xs">
            <thead class="bg-slate-50/80 dark:bg-slate-800/50 border-b border-slate-200/80 dark:border-slate-800 text-slate-500 dark:text-slate-400 font-bold uppercase tracking-wider text-[11px]">
                <tr>
                    <th scope="col" class="py-3.5 px-4">Produk</th>
                    <th scope="col" class="py-3.5 px-4">SKU / Barcode</th>
                    <th scope="col" class="py-3.5 px-4">Kategori</th>
                    <th scope="col" class="py-3.5 px-4 text-right">Modal (HPP)</th>
                    <th scope="col" class="py-3.5 px-4 text-right">Harga Jual</th>
                    <th scope="col" class="py-3.5 px-4 text-center">Stok</th>
                    <th scope="col" class="py-3.5 px-4 text-center">Terjual</th>
                    <th scope="col" class="py-3.5 px-4 text-center">Status</th>
                    <th scope="col" class="py-3.5 px-4 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800 font-medium">
                @foreach($products as $product)
                    @php
                        $stockStatusKey = $product['stock_status'] ?? 'safe';
                        $stockBadge = $getStockBadgeInfo($stockStatusKey);
                        $costNum = (float) $product['cost'];
                        $formattedCost = (fmod($costNum, 1.0) !== 0.0)
                            ? 'Rp ' . number_format($costNum, 2, ',', '.')
                            : 'Rp ' . number_format($costNum, 0, ',', '.');
                        $formattedPrice = 'Rp ' . number_format($product['price'], 0, ',', '.');
                        $rawStatus = $product['status_raw'] ?? $product['status'];
                    @endphp
                    <tr
                        class="product-row hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors"
                        data-id="{{ $product['id'] }}"
                        data-name="{{ $product['name'] }}"
                        data-sku="{{ $product['sku'] }}"
                        data-barcode="{{ $product['barcode'] ?? '' }}"
                        data-category="{{ $product['category_name'] }}"
                        data-status="{{ $rawStatus }}"
                        data-stock-status="{{ $stockStatusKey }}"
                        data-raw="{{ json_encode($product) }}"
                    >
                        {{-- 1. Nama Produk --}}
                        <td class="py-3 px-4">
                            <div class="flex items-center gap-2.5">
                                @if(!empty($product['image_url']))
                                    <img src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" class="w-8 h-8 rounded-lg object-cover shrink-0 border border-slate-200/80 dark:border-slate-700/80">
                                @else
                                    <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                                        <i data-lucide="package" class="w-4 h-4"></i>
                                    </div>
                                @endif
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-900 dark:text-white truncate">{{ $product['name'] }}</p>
                                    <p class="text-[11px] text-slate-400 dark:text-slate-500">Katalog Fisik</p>
                                </div>
                            </div>
                        </td>

                        {{-- 2. SKU / Barcode --}}
                        <td class="py-3 px-4" data-qr-cell="{{ $product['id'] }}">
                            <div class="font-mono text-[11px] text-slate-700 dark:text-slate-300">
                                {{ $product['sku'] }}
                            </div>
                            @if(!empty($product['barcode']))
                                <button
                                    type="button"
                                    data-open-qr-modal="{{ $product['id'] }}"
                                    onclick="window.openQrModal && window.openQrModal({{ $product['id'] }})"
                                    class="font-mono text-[10px] text-slate-500 hover:text-indigo-600 dark:text-slate-400 dark:hover:text-indigo-400 mt-0.5 inline-flex items-center gap-1 cursor-pointer transition-colors"
                                    title="Klik untuk lihat & cetak Barcode / QR"
                                >
                                    <i data-lucide="barcode" class="w-3 h-3 text-slate-400"></i>
                                    <span class="underline decoration-dotted underline-offset-2">{{ $product['barcode'] }}</span>
                                </button>
                            @endif
                            @if($isGrosir || !empty($product['barcode']))
                                <div class="mt-1 flex items-center gap-1">
                                    @if(!empty($product['barcode']))
                                        <button
                                            type="button"
                                            data-open-qr-modal="{{ $product['id'] }}"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 border border-indigo-200/70 dark:border-indigo-800/70 transition-colors cursor-pointer"
                                            onclick="window.openQrModal && window.openQrModal({{ $product['id'] }})"
                                            title="Lihat & Cetak QR / Barcode"
                                        >
                                            <i data-lucide="qr-code" class="w-3 h-3"></i>
                                            <span>Lihat QR & Barcode</span>
                                        </button>
                                    @elseif($isGrosir && $canManage)
                                        <button
                                            type="button"
                                            data-qr-generate-btn="{{ $product['id'] }}"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 border border-emerald-200/70 dark:border-emerald-800/70 transition-colors cursor-pointer"
                                            onclick="window.generateQrCode && window.generateQrCode({{ $product['id'] }}, this)"
                                            title="Buat Kode & QR"
                                        >
                                            <i data-lucide="plus" class="w-3 h-3"></i>
                                            <span>Buat Kode & QR</span>
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </td>

                        {{-- 3. Kategori --}}
                        <td class="py-3 px-4">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">
                                {{ $product['category_name'] }}
                            </span>
                        </td>

                        {{-- 4. Modal (HPP) --}}
                        <td class="py-3 px-4 text-right tabular-nums">
                            <span class="font-semibold text-slate-800 dark:text-slate-200 block">{{ $formattedCost }}</span>
                            @if(($product['cost_source'] ?? 'manual') === 'hpp')
                                <span class="inline-flex items-center text-[10px] font-bold text-indigo-600 dark:text-indigo-400">
                                    Auto HPP
                                </span>
                            @elseif(($product['hpp_method'] ?? 'average') === 'recipe')
                                <span class="inline-flex items-center text-[10px] font-bold text-purple-600 dark:text-purple-400">
                                    Resep
                                </span>
                            @else
                                <span class="inline-flex items-center text-[10px] text-slate-400 dark:text-slate-500">
                                    Manual
                                </span>
                            @endif
                        </td>

                        {{-- 5. Harga Jual & Margin --}}
                        <td class="py-3 px-4 text-right tabular-nums">
                            @if(! ($product['is_sellable'] ?? true))
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400">Non-Jual</span>
                            @elseif(!empty($product['promo_price']) && $product['promo_price'] > 0 && $product['promo_price'] < $product['price'])
                                <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                    <span class="font-bold text-rose-600 dark:text-rose-400">Rp {{ number_format($product['promo_price'], 0, ',', '.') }}</span>
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-extrabold bg-rose-50 text-rose-600 dark:bg-rose-950 dark:text-rose-400 border border-rose-200 dark:border-rose-900">-{{ $product['discount_percent'] }}%</span>
                                </div>
                                <span class="text-[11px] text-slate-400 line-through block">{{ $formattedPrice }}</span>
                                @if(isset($product['margin_percent']))
                                    <span class="block text-[10px] font-semibold {{ (float)$product['margin_percent'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                        Margin {{ number_format($product['margin_percent'], 1) }}%
                                    </span>
                                @endif
                            @else
                                <span class="font-bold text-slate-900 dark:text-white block">{{ $formattedPrice }}</span>
                                @if(isset($product['margin_percent']))
                                    <span class="block text-[10px] font-semibold {{ (float)$product['margin_percent'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                        Margin {{ number_format($product['margin_percent'], 1) }}%
                                    </span>
                                @endif
                            @endif
                        </td>

                        {{-- 6. Stok & Badge --}}
                        <td class="py-3 px-4 text-center">
                            <div class="inline-flex flex-col items-center">
                                <span class="font-extrabold tabular-nums {{ $stockStatusKey === 'negative' ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">
                                    {{ \App\Support\NumberFormat::quantity($product['stock']) }} {{ $product['unit'] }}
                                </span>
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] {{ $stockBadge['class'] }} mt-0.5">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $stockBadge['dot'] }}"></span>
                                    <span>{{ $stockBadge['label'] }}</span>
                                </span>
                            </div>
                        </td>

                        {{-- 7. Terjual --}}
                        <td class="py-3 px-4 text-center tabular-nums">
                            <span class="font-bold text-slate-900 dark:text-white">
                                {{ \App\Support\NumberFormat::quantity($product['sold_quantity'] ?? 0) }} {{ $product['unit'] }}
                            </span>
                        </td>

                        {{-- 7. Status Produk --}}
                        <td class="py-3 px-4 text-center">
                            @if($rawStatus === 'active')
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200/60 dark:border-emerald-800/60 text-emerald-700 dark:text-emerald-400">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    <span>Aktif</span>
                                </span>
                            @elseif($rawStatus === 'inactive')
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                    <span>Nonaktif</span>
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                    <span>{{ $product['status'] ?? $rawStatus }}</span>
                                </span>
                            @endif
                        </td>

                        {{-- 8. Aksi --}}
                        <td class="py-3 px-4 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                @if($canManage)
                                    <button
                                        type="button"
                                        data-open-catalog-modal
                                        data-catalog-mode="edit"
                                        data-catalog-kind="product"
                                        data-catalog-raw="{{ json_encode($product) }}"
                                        class="px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold text-xs transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                    >
                                        Edit
                                    </button>
                                    <form method="POST" action="{{ route('products.status.update', ['productId' => $product['id']]) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $rawStatus === 'active' ? 'inactive' : 'active' }}">
                                        <button
                                            type="submit"
                                            class="px-2.5 py-1.5 rounded-xl border font-semibold text-xs transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 {{ $rawStatus === 'active' ? 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800' : 'border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/40' }}"
                                        >
                                            {{ $rawStatus === 'active' ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                @endif
                                <button
                                    type="button"
                                    class="view-product-detail-btn px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold text-xs transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                >
                                    Lihat Detail
                                </button>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
