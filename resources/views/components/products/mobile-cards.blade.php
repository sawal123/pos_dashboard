@props([
    'items' => null,
    'activeTab' => 'products',
    'products' => [],
    'services' => [],
    'categories' => [],
    'canManage' => false,
    'isGrosir' => false,
])

@php
    $resolvedProducts = $items !== null && $activeTab === 'products' ? $items : $products;
    $resolvedServices = $items !== null && $activeTab === 'services' ? $items : $services;
    $resolvedCategories = $items !== null && $activeTab === 'categories' ? $items : $categories;

    $getMobileStockBadgeInfo = function ($status) {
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

<div class="md:hidden space-y-3">
    {{-- 1. Mobile Product Cards Container --}}
    @if($activeTab === 'products' && count($resolvedProducts) > 0)
        <div id="mobileProductCards" class="space-y-3">
            @foreach($resolvedProducts as $product)
                @php
                    $stockStatusKey = $product['stock_status'] ?? 'safe';
                    $stockBadge = $getMobileStockBadgeInfo($stockStatusKey);
                    $costNum = (float) $product['cost'];
                    $formattedCost = (fmod($costNum, 1.0) !== 0.0)
                        ? 'Rp ' . number_format($costNum, 2, ',', '.')
                        : 'Rp ' . number_format($costNum, 0, ',', '.');
                    $formattedPrice = 'Rp ' . number_format($product['price'], 0, ',', '.');
                    $rawStatus = $product['status_raw'] ?? $product['status'];
                @endphp
                <div
                    class="product-card p-4 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 shadow-xs space-y-3"
                    data-id="{{ $product['id'] }}"
                    data-name="{{ $product['name'] }}"
                    data-sku="{{ $product['sku'] }}"
                    data-barcode="{{ $product['barcode'] ?? '' }}"
                    data-category="{{ $product['category_name'] }}"
                    data-status="{{ $rawStatus }}"
                    data-stock-status="{{ $stockStatusKey }}"
                    data-raw="{{ json_encode($product) }}"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-2.5 min-w-0 flex-1">
                            @if(!empty($product['image_url']))
                                <img src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" class="w-10 h-10 rounded-xl object-cover shrink-0 border border-slate-200/80 dark:border-slate-700/80">
                            @endif
                            <div class="min-w-0 flex-1">
                                <h3 class="font-bold text-slate-900 dark:text-white text-sm truncate">{{ $product['name'] }}</h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                    <span class="font-mono">{{ $product['sku'] }}</span> · {{ $product['category_name'] }}
                                </p>
                            </div>
                        </div>
                        @if(! ($product['is_sellable'] ?? true))
                            <span class="text-xs font-semibold px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 shrink-0">
                                Non-Jual
                            </span>
                        @else
                            <span class="font-extrabold text-sm text-slate-900 dark:text-white tabular-nums shrink-0">
                                {{ $formattedPrice }}
                            </span>
                        @endif
                    </div>

                    <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100 dark:border-slate-800 text-xs">
                        <div>
                            <span class="text-[11px] text-slate-400 dark:text-slate-500 block">Modal (HPP)</span>
                            <span class="font-semibold text-slate-700 dark:text-slate-300 tabular-nums">{{ $formattedCost }}</span>
                            @if(isset($product['margin_percent']))
                                <span class="block text-[10px] font-semibold {{ (float)$product['margin_percent'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                    Margin {{ number_format($product['margin_percent'], 1) }}%
                                </span>
                            @endif
                        </div>
                        <div class="text-right">
                            <span class="text-[11px] text-slate-400 dark:text-slate-500 block">Stok Saat Ini</span>
                            <div class="flex items-center justify-end gap-1.5 mt-0.5">
                                <span class="font-extrabold tabular-nums {{ $stockStatusKey === 'negative' ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">
                                    {{ \App\Support\NumberFormat::quantity($product['stock']) }} {{ $product['unit'] }}
                                </span>
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] {{ $stockBadge['class'] }}">
                                    <span>{{ $stockBadge['label'] }}</span>
                                </span>
                            </div>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums mt-0.5 block">
                                Terjual: <strong class="text-slate-700 dark:text-slate-200">{{ \App\Support\NumberFormat::quantity($product['sold_quantity'] ?? 0) }} {{ $product['unit'] }}</strong>
                            </span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-800">
                        <div>
                            @if($rawStatus === 'active')
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-800/60">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    <span>Aktif</span>
                                </span>
                            @elseif($rawStatus === 'inactive')
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                    <span>Nonaktif</span>
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                    <span>{{ $product['status'] ?? $rawStatus }}</span>
                                </span>
                            @endif
                        </div>
                        <div class="flex items-center gap-1.5 flex-wrap justify-end">
                            @if($isGrosir || !empty($product['barcode']))
                                @if(!empty($product['barcode']))
                                    <button
                                        type="button"
                                        data-open-qr-modal="{{ $product['id'] }}"
                                        onclick="window.openQrModal && window.openQrModal({{ $product['id'] }})"
                                        class="px-2.5 py-1.5 rounded-xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 font-semibold text-xs transition-colors flex items-center gap-1 cursor-pointer"
                                        title="Lihat QR & Barcode"
                                    >
                                        <i data-lucide="qr-code" class="w-3.5 h-3.5"></i>
                                        <span>Lihat QR</span>
                                    </button>
                                @elseif($isGrosir && $canManage)
                                    <button
                                        type="button"
                                        data-qr-generate-btn="{{ $product['id'] }}"
                                        onclick="window.generateQrCode && window.generateQrCode({{ $product['id'] }}, this)"
                                        class="px-2.5 py-1.5 rounded-xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 font-semibold text-xs transition-colors flex items-center gap-1 cursor-pointer"
                                        title="Buat Kode & QR"
                                    >
                                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                                        <span>Buat QR</span>
                                    </button>
                                @endif
                            @endif
                            @if($canManage)
                                <button
                                    type="button"
                                    data-open-catalog-modal
                                    data-catalog-mode="edit"
                                    data-catalog-kind="product"
                                    data-catalog-raw="{{ json_encode($product) }}"
                                    class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold text-xs transition-colors"
                                >
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('products.status.update', ['productId' => $product['id']]) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $rawStatus === 'active' ? 'inactive' : 'active' }}">
                                    <button type="submit" class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 font-semibold text-xs transition-colors">
                                        {{ $rawStatus === 'active' ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            @endif
                            <button
                                type="button"
                                class="view-product-detail-btn px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold text-xs transition-colors"
                            >
                                Lihat Detail
                            </button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- 2. Mobile Service Cards Container --}}
    @if($activeTab === 'services' && count($resolvedServices) > 0)
        <div id="mobileServiceCards" class="space-y-3">
            @foreach($resolvedServices as $service)
                @php
                    $formattedPrice = 'Rp ' . number_format($service['price'], 0, ',', '.');
                    $unitStr = !empty($service['pricing_unit']) ? $service['pricing_unit'] : (!empty($service['unit']) ? $service['unit'] : '');
                    $priceSuffix = $unitStr !== '' ? '/' . $unitStr : '';
                    $rawStatus = $service['status_raw'] ?? $service['status'];
                @endphp
                <div
                    class="service-card p-4 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 shadow-xs space-y-3"
                    data-id="{{ $service['id'] }}"
                    data-name="{{ $service['name'] }}"
                    data-sku="{{ $service['sku'] }}"
                    data-category="{{ $service['category_name'] }}"
                    data-status="{{ $rawStatus }}"
                    data-raw="{{ json_encode($service) }}"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="font-bold text-slate-900 dark:text-white text-sm truncate">{{ $service['name'] }}</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                <span class="font-mono">{{ $service['sku'] }}</span> · {{ $service['category_name'] }}
                            </p>
                        </div>
                        <span class="font-extrabold text-sm text-indigo-600 dark:text-indigo-400 tabular-nums shrink-0">
                            {{ $formattedPrice }}{{ $priceSuffix }}
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100 dark:border-slate-800 text-xs">
                        <div>
                            <span class="text-[11px] text-slate-400 dark:text-slate-500 block">Minimum Order</span>
                            <span class="font-semibold text-slate-700 dark:text-slate-300 tabular-nums">{{ $service['min_quantity'] }}{{ !empty($service['unit']) ? ' ' . $service['unit'] : '' }}</span>
                        </div>
                        <div class="text-right">
                            <span class="text-[11px] text-slate-400 dark:text-slate-500 block">Estimasi Durasi</span>
                            <span class="font-semibold text-slate-700 dark:text-slate-300">{{ $service['estimated_duration'] ?? '-' }}</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-800">
                        <div>
                            @if($rawStatus === 'active')
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-800/60">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    <span>Aktif</span>
                                </span>
                            @elseif($rawStatus === 'inactive')
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                    <span>Nonaktif</span>
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                    <span>{{ $service['status'] ?? $rawStatus }}</span>
                                </span>
                            @endif
                        </div>
                        <div class="flex items-center gap-1.5 flex-wrap justify-end">
                            @if($isGrosir || !empty($product['barcode']))
                                @if(!empty($product['barcode']))
                                    <button
                                        type="button"
                                        data-open-qr-modal="{{ $product['id'] }}"
                                        onclick="window.openQrModal && window.openQrModal({{ $product['id'] }})"
                                        class="px-2.5 py-1.5 rounded-xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 font-semibold text-xs transition-colors flex items-center gap-1 cursor-pointer"
                                        title="Lihat QR & Barcode"
                                    >
                                        <i data-lucide="qr-code" class="w-3.5 h-3.5"></i>
                                        <span>Lihat QR</span>
                                    </button>
                                @elseif($isGrosir && $canManage)
                                    <button
                                        type="button"
                                        data-qr-generate-btn="{{ $product['id'] }}"
                                        onclick="window.generateQrCode && window.generateQrCode({{ $product['id'] }}, this)"
                                        class="px-2.5 py-1.5 rounded-xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 font-semibold text-xs transition-colors flex items-center gap-1 cursor-pointer"
                                        title="Buat Kode & QR"
                                    >
                                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                                        <span>Buat QR</span>
                                    </button>
                                @endif
                            @endif
                            @if($canManage)
                                <button
                                    type="button"
                                    data-open-catalog-modal
                                    data-catalog-mode="edit"
                                    data-catalog-kind="service"
                                    data-catalog-raw="{{ json_encode($service) }}"
                                    class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold text-xs transition-colors"
                                >
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('products.status.update', ['productId' => $service['id']]) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $rawStatus === 'active' ? 'inactive' : 'active' }}">
                                    <button type="submit" class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 font-semibold text-xs transition-colors">
                                        {{ $rawStatus === 'active' ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            @endif
                            <button
                                type="button"
                                class="view-service-detail-btn px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold text-xs transition-colors"
                            >
                                Lihat Detail
                            </button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- 3. Mobile Category Cards Container --}}
    @if($activeTab === 'categories' && count($resolvedCategories) > 0)
        <div id="mobileCategoryCards" class="space-y-3">
            @foreach($resolvedCategories as $cat)
                @php
                    $rawStatus = $cat['status_raw'] ?? $cat['status'];
                @endphp
                <div
                    class="category-card p-4 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 shadow-xs space-y-3"
                    data-id="{{ $cat['id'] }}"
                    data-name="{{ $cat['name'] }}"
                    data-status="{{ $rawStatus }}"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h3 class="font-bold text-slate-900 dark:text-white text-sm">{{ $cat['name'] }}</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                {{ $cat['items_count'] }} item terdaftar
                            </p>
                        </div>
                        @if($rawStatus === 'active')
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-800/60">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                <span>Aktif</span>
                            </span>
                        @elseif($rawStatus === 'inactive')
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                <span>Nonaktif</span>
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                <span>{{ $cat['status'] ?? $rawStatus }}</span>
                            </span>
                        @endif
                    </div>

                    <div class="pt-2 border-t border-slate-100 dark:border-slate-800 flex justify-end">
                        <div class="flex items-center gap-1.5 flex-wrap justify-end">
                            @if($isGrosir || !empty($product['barcode']))
                                @if(!empty($product['barcode']))
                                    <button
                                        type="button"
                                        data-open-qr-modal="{{ $product['id'] }}"
                                        onclick="window.openQrModal && window.openQrModal({{ $product['id'] }})"
                                        class="px-2.5 py-1.5 rounded-xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 font-semibold text-xs transition-colors flex items-center gap-1 cursor-pointer"
                                        title="Lihat QR & Barcode"
                                    >
                                        <i data-lucide="qr-code" class="w-3.5 h-3.5"></i>
                                        <span>Lihat QR</span>
                                    </button>
                                @elseif($isGrosir && $canManage)
                                    <button
                                        type="button"
                                        data-qr-generate-btn="{{ $product['id'] }}"
                                        onclick="window.generateQrCode && window.generateQrCode({{ $product['id'] }}, this)"
                                        class="px-2.5 py-1.5 rounded-xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 font-semibold text-xs transition-colors flex items-center gap-1 cursor-pointer"
                                        title="Buat Kode & QR"
                                    >
                                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                                        <span>Buat QR</span>
                                    </button>
                                @endif
                            @endif
                            @if($canManage)
                                <button
                                    type="button"
                                    data-open-catalog-modal
                                    data-catalog-mode="edit"
                                    data-catalog-kind="category"
                                    data-catalog-raw="{{ json_encode($cat) }}"
                                    class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold text-xs transition-colors"
                                >
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('products.categories.status.update', ['categoryId' => $cat['id']]) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $rawStatus === 'active' ? 'inactive' : 'active' }}">
                                    <button type="submit" class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 font-semibold text-xs transition-colors">
                                        {{ $rawStatus === 'active' ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            @else
                                <span class="text-[11px] text-slate-400 dark:text-slate-500">Hanya baca</span>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
