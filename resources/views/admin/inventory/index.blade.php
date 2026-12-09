@extends('layouts.admin')

@section('title', 'Inventory')
@section('page_title', 'Inventory')

@section('content')
<div class="mb-6">
    <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight">Inventory</h2>
    <p class="text-xs text-slate-500 mt-0.5">Monitor stock levels, active batches, and upcoming expiration dates.</p>
</div>

<!-- Top Panel: Stock Overview Table -->
<div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden mb-6">
    <div class="px-6 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h3 class="text-base font-bold text-slate-950">Stock Overview</h3>
            <p class="text-xs text-slate-500">Current stock levels, active batches (oldest to newest), and nearest expiry dates.</p>
        </div>
        <!-- Filter + Rows per page -->
        <div class="flex flex-wrap items-center gap-3 self-start sm:self-center">
            {{-- Filter Pills --}}
            <div class="flex items-center gap-1.5">
                <a href="{{ request()->fullUrlWithQuery(['filter' => 'all', 'page' => 1]) }}"
                   class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-semibold transition-all
                          {{ $filter === 'all' ? 'bg-slate-800 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    <i class="bi bi-grid-3x3-gap"></i> All
                </a>
                <a href="{{ request()->fullUrlWithQuery(['filter' => 'near_expiry', 'page' => 1]) }}"
                   class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-semibold transition-all
                          {{ $filter === 'near_expiry' ? 'bg-amber-500 text-white' : 'bg-amber-50 text-amber-700 hover:bg-amber-100' }}">
                    <i class="bi bi-exclamation-triangle"></i> Nearest Expiry
                </a>
                <a href="{{ request()->fullUrlWithQuery(['filter' => 'expired', 'page' => 1]) }}"
                   class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-semibold transition-all
                          {{ $filter === 'expired' ? 'bg-rose-600 text-white' : 'bg-rose-50 text-rose-700 hover:bg-rose-100' }}">
                    <i class="bi bi-x-circle"></i> Expired
                </a>
                <a href="{{ request()->fullUrlWithQuery(['filter' => 'new_stock', 'page' => 1]) }}"
                   class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-semibold transition-all
                          {{ $filter === 'new_stock' ? 'bg-emerald-600 text-white' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}">
                    <i class="bi bi-box-seam"></i> New Stock
                </a>
            </div>
            {{-- Rows per page --}}
            <div class="flex items-center space-x-2 text-xs text-slate-500">
                <span>Rows:</span>
                <select onchange="window.location.href = updateQueryStringParameter(window.location.href, 'per_page', this.value)" class="bg-slate-50 border border-slate-200 rounded-lg px-2 py-1 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 font-semibold text-slate-700 cursor-pointer">
                    <option value="5"   {{ request('per_page', session('per_page_inventory', 10)) == 5   ? 'selected' : '' }}>5</option>
                    <option value="10"  {{ request('per_page', session('per_page_inventory', 10)) == 10  ? 'selected' : '' }}>10</option>
                    <option value="20"  {{ request('per_page', session('per_page_inventory', 10)) == 20  ? 'selected' : '' }}>20</option>
                    <option value="50"  {{ request('per_page', session('per_page_inventory', 10)) == 50  ? 'selected' : '' }}>50</option>
                    <option value="100" {{ request('per_page', session('per_page_inventory', 10)) == 100 ? 'selected' : '' }}>100</option>
                </select>
            </div>
        </div>
    </div>

    <div class="overflow-x-auto">
        @if($filter === 'near_expiry')
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-slate-50">
                    <tr>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Product</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Batch Number</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Stock Quantity</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Expiration Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse(($upcomingExpiryBatches ?? collect()) as $expItem)
                        @php
                            $daysLeft = (int) $expItem['days_left'];
                            $urgencyBadge = $daysLeft <= 3
                                ? 'bg-rose-100 text-rose-700'
                                : ($daysLeft <= 7
                                    ? 'bg-amber-100 text-amber-700'
                                    : 'bg-slate-100 text-slate-600');
                            $daysText = $daysLeft === 0
                                ? 'Expires today'
                                : ($daysLeft === 1 ? '1 day left' : "{$daysLeft} days left");
                        @endphp
                        <tr id="product-{{ $expItem['product_id'] }}" class="hover:bg-slate-50/50 transition-colors">
                            <td class="px-6 py-3.5 whitespace-nowrap">
                                <div class="flex items-center space-x-3">
                                    <div class="h-9 w-9 rounded-lg overflow-hidden bg-slate-100 flex items-center justify-center flex-shrink-0 border border-slate-200/60">
                                        @if(!empty($expItem['image']))
                                            <img src="{{ asset('storage/' . $expItem['image']) }}" alt="{{ $expItem['product_name'] }}" class="h-full w-full object-cover">
                                        @else
                                            <i class="bi bi-image text-slate-400"></i>
                                        @endif
                                    </div>
                                    <div>
                                        <span class="block text-sm font-bold text-slate-900">{{ $expItem['product_name'] }}</span>
                                        <span class="block text-[11px] text-slate-500">
                                            {{ $expItem['category_name'] ?? 'Product' }}@if(!empty($expItem['size'])) &middot; {{ $expItem['size'] }}@endif
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 border border-slate-200/80 font-mono text-xs font-bold text-slate-800">
                                    {{ $expItem['batch_number'] }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5 whitespace-nowrap">
                                <span class="text-sm font-bold {{ $expItem['stock_quantity'] < 10 ? 'text-rose-600' : 'text-slate-900' }} tabular-nums">
                                    {{ number_format($expItem['stock_quantity']) }} {{ \Illuminate\Support\Str::plural('unit', $expItem['stock_quantity']) }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5 whitespace-nowrap">
                                <span class="text-sm font-semibold {{ $daysLeft <= 7 ? 'text-amber-700' : 'text-slate-800' }}">
                                    {{ $expItem['expiration_label'] }}
                                </span>
                                <span class="ml-1.5 inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold {{ $urgencyBadge }}">
                                    {{ $daysText }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-6 py-12 text-center">
                                <i class="bi bi-check-circle text-3xl text-emerald-300 mb-2 block"></i>
                                <p class="text-xs text-slate-500 font-medium">No active batches with upcoming expiration dates.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        @else
        <table class="min-w-full divide-y divide-slate-100">
            <thead class="bg-slate-50">
                <tr>
                    <th scope="col" class="px-6 py-3 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Product</th>
                    <th scope="col" class="px-6 py-3 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Stock</th>
                    <th scope="col" class="px-6 py-3 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Active Batches (Oldest &rarr; Newest)</th>
                    <th scope="col" class="px-6 py-3 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Nearest Expiry</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
                @forelse($products as $product)
                @php
                    $todayCarbon  = now('Asia/Manila')->startOfDay();
                    $sevenDaysOut = now('Asia/Manila')->addDays(7)->endOfDay();
                    $recentCutoff = now()->subDay();

                    // All active batches sorted chronologically (FIFO: oldest stock-in first)
                    $activeBatches = $product->inventories
                        ->where('remaining_stock', '>', 0)
                        ->sortBy(fn($b) => $b->fifoSortKey())
                        ->values();
                    $isLowStock = $product->stock < 10;
                    $firstBatch = $activeBatches->first();

                    // Near-expiry: soonest batch expiring within 7 days (from today forward)
                    $nearExpiryBatches = $activeBatches
                        ->filter(fn($b) => $b->expiration_date &&
                            \Carbon\Carbon::parse($b->expiration_date)->gte($todayCarbon) &&
                            \Carbon\Carbon::parse($b->expiration_date)->lte($sevenDaysOut))
                        ->sortBy('expiration_date')
                        ->values();
                    $nearExpiryBatch = $nearExpiryBatches->first();

                    // Expired: batches already past expiry
                    $expiredBatches = $activeBatches
                        ->filter(fn($b) => $b->expiration_date &&
                            \Carbon\Carbon::parse($b->expiration_date)->lt($todayCarbon))
                        ->sortBy('expiration_date')
                        ->values();
                    $expiredBatch = $expiredBatches->first();

                    // New stock: recent genuine stock-in batches (last 24 hours, not near-expiry/expired)
                    $newBatches = $activeBatches
                        ->filter(fn($b) => $b->stock_in > 0
                            && !str_starts_with((string) $b->remarks, 'Delivery Cancelled/Failed')
                            && $b->created_at >= $recentCutoff
                            && (!$b->expiration_date || \Carbon\Carbon::parse($b->expiration_date)->gt($sevenDaysOut)))
                        ->sortBy(fn($b) => $b->fifoSortKey())
                        ->values();
                    $newBatch = $newBatches->last();

                    // Batches to list in the Active Batches column based on active filter
                    if ($filter === 'near_expiry') {
                        $batchesToDisplay = $nearExpiryBatches->isNotEmpty() ? $nearExpiryBatches : $activeBatches;
                        $displayBatch = $nearExpiryBatch ?? $firstBatch;
                    } elseif ($filter === 'expired') {
                        $batchesToDisplay = $expiredBatches->isNotEmpty() ? $expiredBatches : $activeBatches;
                        $displayBatch = $expiredBatch ?? $firstBatch;
                    } elseif ($filter === 'new_stock') {
                        $batchesToDisplay = $newBatches;
                        $displayBatch = $newBatch;
                    } else {
                        $batchesToDisplay = $activeBatches;
                        $displayBatch = $activeBatches
                            ->whereNotNull('expiration_date')
                            ->sortBy('expiration_date')
                            ->first() ?? $firstBatch;
                    }

                    $activeBatchCount = $activeBatches->count();
                    $listedBatchCount = $batchesToDisplay->count();
                @endphp
                <tr id="product-{{ $product->id }}"
                    data-record-id="product-{{ $product->id }}"
                    data-record-name="{{ strtolower($product->product_name) }}"
                    class="hover:bg-slate-50/50 transition-colors record-highlight-target align-top">

                    <!-- Product Details -->
                    <td class="px-6 py-3.5 whitespace-nowrap">
                        <div class="flex items-center space-x-3">
                            <div class="h-9 w-9 rounded-lg overflow-hidden bg-slate-100 flex items-center justify-center flex-shrink-0 border border-slate-200/60">
                                @if($product->image)
                                    <img src="{{ asset('storage/' . $product->image) }}" alt="{{ $product->product_name }}" class="h-full w-full object-cover">
                                @else
                                    <i class="bi bi-image text-slate-400"></i>
                                @endif
                            </div>
                            <div>
                                <span class="block text-sm font-bold text-slate-900">{{ $product->product_name }}</span>
                                <span class="block text-[11px] text-slate-500">
                                    {{ $product->category->category_name }} &middot; {{ $product->size }}
                                    @if($activeBatchCount > 1)
                                        &middot; <span class="font-semibold text-slate-600">{{ $activeBatchCount }} active batches</span>
                                    @endif
                                </span>
                            </div>
                        </div>
                    </td>

                    <!-- Actual Stock Quantity -->
                    <td class="px-6 py-3.5 whitespace-nowrap">
                        @php
                            $displayedStock = ($filter === 'new_stock' && $batchesToDisplay->isNotEmpty())
                                ? (int) $batchesToDisplay->sum('remaining_stock')
                                : (int) $product->stock;
                            $reservedStock = (int) ($product->reserved_stock ?? 0);
                        @endphp
                        <span class="text-sm font-bold {{ $displayedStock == 0 ? 'text-slate-400' : ($isLowStock ? 'text-rose-600' : 'text-slate-900') }}">
                            {{ $displayedStock }}
                        </span>
                        <div class="flex items-center gap-1.5 mt-1 flex-wrap">
                            @if($product->stock == 0)
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-500">
                                    Out of Stock
                                </span>
                            @else
                                @if($isLowStock)
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-50 text-rose-600">
                                        Low Stock
                                    </span>
                                @endif
                                @if($reservedStock > 0)
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-700">
                                        {{ $reservedStock }} reserved
                                    </span>
                                @endif
                            @endif
                        </div>
                    </td>

                    <!-- Active Batches List (Oldest -> Newest) -->
                    <td class="px-6 py-3.5 min-w-[300px]">
                        @if($listedBatchCount > 0)
                            <div class="rounded-xl border border-slate-200/80 divide-y divide-slate-100 bg-slate-50/40 overflow-hidden">
                                @foreach($batchesToDisplay as $batchIdx => $batch)
                                    @php
                                        $batchStockInDate = $batch->effectiveStockInDate();
                                        $batchExpDate = $batch->expiration_date ? \Carbon\Carbon::parse($batch->expiration_date) : null;
                                        $batchDaysLeft = $batchExpDate ? (int) $todayCarbon->diffInDays($batchExpDate->copy()->startOfDay(), false) : null;
                                        $batchExpired = $batchDaysLeft !== null && $batchDaysLeft < 0;
                                        $batchNearExpiry = $batchDaysLeft !== null && !$batchExpired && $batchDaysLeft <= 7;
                                        $isOldest = $listedBatchCount > 1 && $batchIdx === 0;
                                        $isNewest = $listedBatchCount > 1 && $batchIdx === $listedBatchCount - 1;
                                        $isHiddenExtra = $batchIdx >= 3;
                                    @endphp
                                    <div class="{{ $isHiddenExtra ? 'hidden extra-batch-row-' . $product->id : '' }} {{ $batchExpired ? 'bg-rose-50/50' : ($batchNearExpiry ? 'bg-amber-50/40' : '') }} px-3 py-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="font-mono text-[11px] font-bold text-slate-800">{{ $batch->displayBatchNumber() }}</span>
                                                @if($isOldest)
                                                    <span class="px-1.5 py-0.2 rounded bg-amber-100/90 text-amber-800 text-[9px] font-bold">Oldest</span>
                                                @elseif($isNewest)
                                                    <span class="px-1.5 py-0.2 rounded bg-sky-100/90 text-sky-700 text-[9px] font-bold">Newest</span>
                                                @endif
                                            </div>
                                            <span class="text-[11px] font-bold {{ $batchExpired ? 'text-rose-700' : 'text-slate-900' }} shrink-0">
                                                {{ $batch->remaining_stock }} left
                                            </span>
                                        </div>
                                        <div class="flex items-center gap-x-2.5 flex-wrap mt-0.5 text-[10px] text-slate-500">
                                            <span>Added {{ $batch->created_at ? $batch->created_at->timezone('Asia/Manila')->format('M d, Y h:i A') : ($batchStockInDate ? $batchStockInDate->format('M d, Y') : '—') }}</span>
                                            @if($batchExpDate)
                                                <span class="text-slate-300">&middot;</span>
                                                <span class="{{ $batchExpired ? 'text-rose-600 font-semibold' : ($batchNearExpiry ? 'text-amber-700 font-semibold' : 'text-slate-500') }}">
                                                    Exp {{ $batchExpDate->format('M d, Y') }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            @if($listedBatchCount > 3)
                                <button type="button"
                                        onclick="toggleExtraBatches({{ $product->id }}, this, {{ $listedBatchCount - 3 }})"
                                        class="mt-1.5 text-[11px] font-semibold text-sky-600 hover:text-sky-800 inline-flex items-center gap-1 cursor-pointer">
                                    <i class="bi bi-chevron-down text-[10px]"></i>
                                    <span>Show {{ $listedBatchCount - 3 }} more {{ \Illuminate\Support\Str::plural('batch', $listedBatchCount - 3) }}</span>
                                </button>
                            @endif
                        @else
                            <span class="text-xs text-slate-400">—</span>
                        @endif
                    </td>

                    <!-- Nearest Expiry Date -->
                    <td class="px-6 py-3.5 whitespace-nowrap">
                        @if($displayBatch && $displayBatch->expiration_date)
                            @php
                                $expDate      = \Carbon\Carbon::parse($displayBatch->expiration_date);
                                $daysLeft     = (int) $todayCarbon->diffInDays($expDate->copy()->startOfDay(), false);
                                $isExpired    = $daysLeft < 0;
                                $isNearExpiry = !$isExpired && $daysLeft <= 7;
                            @endphp
                            <span class="text-sm font-semibold
                                {{ $isExpired ? 'text-rose-600' : ($isNearExpiry ? 'text-amber-600' : 'text-slate-700') }}">
                                {{ $expDate->format('M d, Y') }}
                            </span>
                            @if($isExpired)
                                <span class="ml-1.5 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-100 text-rose-700">
                                    Expired
                                </span>
                            @elseif($isNearExpiry)
                                <span class="ml-1.5 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-100 text-amber-700">
                                    {{ $daysLeft }}d left
                                </span>
                            @endif
                            @if($activeBatchCount > 1)
                                <span class="block text-[10px] font-mono text-slate-400 mt-0.5">{{ $displayBatch->displayBatchNumber() }}</span>
                            @endif
                        @elseif($displayBatch)
                            <span class="text-xs text-slate-400">No expiry set</span>
                        @else
                            <span class="text-xs text-slate-400">—</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" class="px-6 py-12 text-center">
                        @if($filter === 'near_expiry')
                            <i class="bi bi-check-circle text-3xl text-emerald-300 mb-2 block"></i>
                            <p class="text-xs text-slate-500 font-medium">No products with batches expiring within 7 days.</p>
                        @elseif($filter === 'expired')
                            <i class="bi bi-check-circle text-3xl text-emerald-300 mb-2 block"></i>
                            <p class="text-xs text-slate-500 font-medium">No products with expired batches found.</p>
                        @elseif($filter === 'new_stock')
                            <i class="bi bi-box-seam text-3xl text-slate-300 mb-2 block"></i>
                            <p class="text-xs text-slate-500 font-medium">No recent new stock available.</p>
                        @else
                            <p class="text-xs text-slate-500 font-medium">No products found.</p>
                        @endif
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        @endif
    </div>

    @if($filter === 'near_expiry' && $upcomingExpiryBatches && $upcomingExpiryBatches->hasPages())
    <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50">
        {{ $upcomingExpiryBatches->links() }}
    </div>
    @elseif($filter !== 'near_expiry' && $products->hasPages())
    <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50">
        {{ $products->links() }}
    </div>
    @endif
</div>

<!-- Bottom Panel: Stock Management & Recent Inventory Logs -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
    <!-- Left Column: Adjustment Form Card -->
    <div class="lg:col-span-1">
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 sm:p-6">
            <h3 class="text-lg font-bold text-slate-950 mb-1">Stock Management</h3>
            <p class="text-xs text-slate-500 mb-6">Manually adjust warehouse inventory levels. Stock In is capped at {{ \App\Models\Product::MAX_STOCK_LIMIT }} units per product to avoid spoilage.</p>
            
            <form id="stockAdjustmentForm" action="{{ route('admin.inventory.adjust') }}" method="POST" class="space-y-4">
                @csrf
                <!-- Product Selector -->
                <div>
                    <label for="product_id" class="block text-sm font-semibold text-slate-700">Select Product</label>
                    <select name="product_id" id="product_id" required onchange="syncStockLimitState(); renderSelectedProductBatches();"
                        class="mt-1.5 block w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-sm transition-all">
                        <option value="">-- Choose Product --</option>
                        @foreach($productsForForm as $p)
                            @php $pShelfLife = $p->resolveShelfLifeDays(); @endphp
                            <option value="{{ $p->id }}" data-stock="{{ $p->stock }}" data-available="{{ $p->available_stock }}" data-name="{{ $p->product_name }}" data-shelf-life="{{ $pShelfLife ?? '' }}" {{ old('product_id') == $p->id ? 'selected' : '' }}>
                                {{ $p->product_name }} ({{ $p->size }}) — Stock: {{ $p->stock }}
                            </option>
                        @endforeach
                    </select>
                    @error('product_id')
                        <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Selected Product Existing Batches Preview -->
                <div id="selected-product-batches-panel" class="hidden rounded-xl bg-slate-50 border border-slate-200/80 p-3 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold text-slate-700 flex items-center gap-1.5">
                            <i class="bi bi-layers text-sky-600"></i>
                            <span>Existing Active Batches</span>
                        </span>
                        <span id="selected-product-batches-count" class="text-[10px] font-semibold text-slate-500"></span>
                    </div>
                    <div id="selected-product-batches-list" class="space-y-1.5 max-h-36 overflow-y-auto pr-0.5"></div>
                    <p id="selected-product-batches-note" class="text-[10px] text-slate-500 border-t border-slate-200/70 pt-1.5"></p>
                </div>

                <!-- Adjustment Type -->
                <div>
                    <label for="adjustment_type" class="block text-sm font-semibold text-slate-700">Adjustment Type</label>
                    <select name="adjustment_type" id="adjustment_type" required onchange="toggleExpiryField()"
                        class="mt-1.5 block w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-sm transition-all">
                        <option value="in" {{ old('adjustment_type', 'in') == 'in' ? 'selected' : '' }}>Stock In (Add New Batch)</option>
                        <option value="out" {{ old('adjustment_type') == 'out' ? 'selected' : '' }}>Stock Out (FIFO Deduction)</option>
                    </select>
                </div>

                <!-- Quantity -->
                <div>
                    <label for="quantity" class="block text-sm font-semibold text-slate-700">Quantity</label>
                    <input type="number" name="quantity" id="quantity" required min="1" value="{{ old('quantity', 1) }}"
                        oninput="syncStockLimitState()" onchange="syncStockLimitState()"
                        class="mt-1.5 block w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-sm transition-all">
                    <p id="stock_limit_hint" class="hidden mt-1.5 text-[11px] font-medium text-slate-500"></p>
                    <p id="stock_limit_error" class="hidden items-start gap-1.5 mt-1.5 text-xs font-semibold text-rose-600" role="alert">
                        <i class="bi bi-exclamation-circle-fill mt-0.5 shrink-0"></i>
                        <span id="stock_limit_error_text"></span>
                    </p>
                    @error('quantity')
                        <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Batch Details & Automated Dates (Only for Stock In) -->
                @php
                    $initialBatchNumber = old('batch_number', '');
                @endphp
                <div id="dates_container" class="space-y-4">
                    <div>
                        <div class="flex items-center justify-between">
                            <label for="batch_number" class="block text-sm font-semibold text-slate-700">Batch Number</label>
                            <button type="button" onclick="resetSuggestedBatchNumber()" class="text-[11px] font-semibold text-sky-600 hover:text-sky-800 cursor-pointer">
                                Auto Suggest
                            </button>
                        </div>
                        <input type="text" name="batch_number" id="batch_number" maxlength="64" value="{{ $initialBatchNumber }}"
                            oninput="batchNumberManuallyEdited = true;"
                            class="mt-1.5 block w-full px-3 py-2 bg-slate-50 border {{ $errors->has('batch_number') ? 'border-rose-500 bg-rose-50/40' : 'border-slate-200' }} rounded-xl text-slate-900 font-mono focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-sm transition-all"
                            placeholder="e.g. Batch 2 (auto-generated if blank)">
                        <p class="mt-1 text-[10px] text-slate-400">Saved exactly as entered. Auto-generated only if left blank.</p>
                        @error('batch_number')
                            <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Real-Time Stock-In Timestamp (Auto) -->
                    <div class="rounded-xl bg-sky-50/70 border border-sky-200/80 px-3.5 py-2.5">
                        <span class="block text-[11px] font-bold text-sky-900">Stock-In Date &amp; Time (Auto-Recorded)</span>
                        <span id="realtime_stock_in_display" class="block text-sm font-mono font-bold text-sky-700 mt-0.5">
                            {{ now('Asia/Manila')->format('M d, Y h:i A') }}
                        </span>
                        <span class="block text-[10px] text-slate-500 mt-0.5">Current date &amp; time are automatically logged on submission.</span>
                    </div>

                    <!-- Auto-Calculated Expiration Date Preview -->
                    <div id="auto_expiry_box" class="rounded-xl bg-emerald-50/70 border border-emerald-200/80 px-3.5 py-2.5">
                        <span class="block text-[11px] font-bold text-emerald-900">Expiration Date (Auto-Calculated)</span>
                        <span id="auto_expiry_display" class="block text-sm font-bold text-emerald-700 mt-0.5">Select a product to preview expiration date</span>
                        <span id="auto_expiry_rule" class="block text-[10px] text-slate-500 mt-0.5">Yogurt: 24d &middot; Milk: 27d &middot; Graham Bar &amp; Ice Cream: 30d</span>
                    </div>

                    <!-- Fallback Manual Expiry Input (Only shown if product has no shelf-life rule) -->
                    <div id="manual_expiry_wrap" class="hidden">
                        <label for="expiration_date" class="block text-sm font-semibold text-slate-700">Expiration Date</label>
                        <input type="date" name="expiration_date" id="expiration_date" value="{{ old('expiration_date') }}"
                            min="{{ $today }}"
                            oninput="syncStockDates()" onchange="syncStockDates()"
                            class="mt-1.5 block w-full px-3 py-2 {{ $errors->has('expiration_date') ? 'bg-rose-50/40 border-rose-500 text-rose-900 focus:ring-rose-500/20 focus:border-rose-500' : 'bg-slate-50 border-slate-200 text-slate-900 focus:ring-sky-500/20 focus:border-sky-500' }} border rounded-xl focus:outline-none focus:ring-2 text-sm transition-all">
                        <p id="stock_date_error" class="hidden items-start gap-1.5 mt-1.5 text-xs font-semibold text-rose-600" role="alert">
                            <i class="bi bi-exclamation-circle-fill mt-0.5 shrink-0"></i>
                            <span id="stock_date_error_text">Invalid expiration date.</span>
                        </p>
                        @error('expiration_date')
                            <p id="stock_date_server_error" class="flex items-start gap-1.5 mt-1.5 text-xs font-semibold text-rose-600" role="alert">
                                <i class="bi bi-exclamation-circle-fill mt-0.5 shrink-0"></i>
                                <span>{{ $message }}</span>
                            </p>
                        @enderror
                    </div>
                </div>

                <!-- Remarks -->
                <div>
                    <label for="remarks" class="block text-sm font-semibold text-slate-700">Remarks / Reason</label>
                    <textarea name="remarks" id="remarks" required rows="2"
                        class="mt-1.5 block w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-sm transition-all"
                        placeholder="e.g. New delivery batch, damaged stock dump...">{{ old('remarks') }}</textarea>
                    @error('remarks')
                        <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                    @enderror
                </div>
                
                <button type="submit" id="stockAdjustmentSubmitBtn" class="w-full flex items-center justify-center space-x-2 py-2.5 px-4 rounded-xl text-sm font-bold text-white bg-sky-600 hover:bg-sky-500 transition-all shadow-md shadow-sky-100 cursor-pointer">
                    <i class="bi bi-arrow-down-up"></i>
                    <span>Execute Transaction</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Right Column: Recent Transactions List -->
    <div class="lg:col-span-2">
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden flex flex-col h-full">
            <div class="px-6 py-5 border-b border-slate-100">
                <h3 class="text-lg font-bold text-slate-950">Recent Inventory Logs</h3>
                <p class="text-xs text-slate-500">The 10 latest stock-in and stock-out events recorded.</p>
            </div>
            
            <div class="flex-grow overflow-y-auto max-h-[420px]">
                <div class="divide-y divide-slate-100">
                    @forelse($recentTransactions as $log)
                    @php
                        $logStockInDate = $log->effectiveStockInDate();
                    @endphp
                    <div class="p-4 flex items-start justify-between gap-3 hover:bg-slate-50/50 transition-colors">
                        <div class="flex space-x-3 min-w-0">
                            <div class="w-9 h-9 rounded-lg flex items-center justify-center flex-shrink-0 {{ $log->stock_in > 0 ? 'bg-emerald-50 text-emerald-700 border border-emerald-100' : 'bg-rose-50 text-rose-700 border border-rose-100' }}">
                                <i class="bi {{ $log->stock_in > 0 ? 'bi-plus-circle-fill' : 'bi-dash-circle-fill' }} text-lg"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <p class="text-sm font-bold text-slate-950">{{ $log->product->product_name }} ({{ $log->product->size }})</p>
                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200/80 font-mono text-[10px] font-bold text-slate-700">{{ $log->displayBatchNumber() }}</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5">Remarks: <span class="font-medium text-slate-700">{{ $log->remarks }}</span></p>
                                <div class="flex items-center gap-x-2.5 gap-y-0.5 flex-wrap text-[10px] text-slate-400 mt-0.5">
                                    @if($log->stock_in > 0 && $logStockInDate)
                                        <span>Stock-In: <strong class="text-slate-600">{{ $log->created_at ? $log->created_at->timezone('Asia/Manila')->format('M d, Y h:i A') : $logStockInDate->format('M d, Y') }}</strong></span>
                                        <span>&bull;</span>
                                    @endif
                                    <span>Logged {{ $log->created_at->timezone('Asia/Manila')->format('M d, Y h:i A') }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="text-right flex-shrink-0">
                            <span class="text-sm font-black {{ $log->stock_in > 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                                {{ $log->stock_in > 0 ? '+' . $log->stock_in : '-' . $log->stock_out }}
                            </span>
                            @if($log->stock_in > 0)
                                <p class="text-[10px] font-bold mt-0.5 {{ $log->remaining_stock > 0 ? 'text-sky-700' : 'text-slate-400' }}">
                                    {{ $log->remaining_stock > 0 ? 'Rem: ' . $log->remaining_stock . ' / ' . $log->stock_in : 'Depleted' }}
                                </p>
                            @endif
                            @if($log->manufacturing_date)
                                <p class="text-[9px] text-slate-400 font-medium mt-0.5">Mfg: {{ \Carbon\Carbon::parse($log->manufacturing_date)->format('M d, Y') }}</p>
                            @endif
                            @if($log->expiration_date)
                                <p class="text-[9px] text-slate-500 font-semibold mt-0.5">Exp: {{ \Carbon\Carbon::parse($log->expiration_date)->format('M d, Y') }}</p>
                            @endif
                        </div>
                    </div>
                    @empty
                    <div class="py-12 text-center">
                        <i class="bi bi-journal-x text-3xl text-slate-300 mb-2 block"></i>
                        <p class="text-xs font-semibold text-slate-500">No inventory transactions logged yet.</p>
                    </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    function formatIsoDate(isoDate) {
        if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(isoDate)) return isoDate;
        const [year, month, day] = isoDate.split('-').map(Number);
        const dateObj = new Date(year, month - 1, day);
        return dateObj.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    }

    const MAX_STOCK_LIMIT = {{ \App\Models\Product::MAX_STOCK_LIMIT }};
    let isExpiryInvalidState = false;
    let isStockLimitInvalidState = false;

    function updateAdjustmentSubmitButton() {
        const submitBtn = document.getElementById('stockAdjustmentSubmitBtn');
        if (!submitBtn) return;
        const blocked = isExpiryInvalidState || isStockLimitInvalidState;
        submitBtn.disabled = blocked;
        submitBtn.classList.toggle('opacity-50', blocked);
        submitBtn.classList.toggle('cursor-not-allowed', blocked);
        submitBtn.classList.toggle('hover:bg-sky-500', !blocked);
        submitBtn.classList.toggle('cursor-pointer', !blocked);
    }

    function syncStockLimitState() {
        const productSelect = document.getElementById('product_id');
        const typeSelect = document.getElementById('adjustment_type');
        const qtyInput = document.getElementById('quantity');
        const hintEl = document.getElementById('stock_limit_hint');
        const errEl = document.getElementById('stock_limit_error');
        const errText = document.getElementById('stock_limit_error_text');

        if (!productSelect || !typeSelect || !qtyInput) return true;

        const selectedOpt = productSelect.options[productSelect.selectedIndex];
        const hasProduct = Boolean(selectedOpt && selectedOpt.value);

        if (typeSelect.value !== 'in' || !hasProduct) {
            qtyInput.removeAttribute('max');
            qtyInput.setCustomValidity('');
            if (hintEl) hintEl.classList.add('hidden');
            if (errEl) {
                errEl.classList.add('hidden');
                errEl.classList.remove('flex');
            }
            isStockLimitInvalidState = false;
            updateAdjustmentSubmitButton();
            return true;
        }

        const currentStock = parseInt(selectedOpt.dataset.stock || '0', 10) || 0;
        const productName = selectedOpt.dataset.name || 'this product';
        const remaining = Math.max(0, MAX_STOCK_LIMIT - currentStock);
        const qty = parseInt(qtyInput.value || '0', 10) || 0;

        if (remaining > 0) {
            qtyInput.max = String(remaining);
            if (hintEl) {
                hintEl.textContent = `Remaining stock capacity: ${remaining} of ${MAX_STOCK_LIMIT} units (to avoid spoilage).`;
                hintEl.classList.remove('hidden');
            }
        } else {
            qtyInput.max = '0';
            if (hintEl) hintEl.classList.add('hidden');
        }

        let invalidMsg = '';
        if (remaining <= 0) {
            invalidMsg = `Stock limit reached for ${productName} (${currentStock}/${MAX_STOCK_LIMIT} units). Stock In is blocked until stock drops below ${MAX_STOCK_LIMIT}.`;
        } else if (qty > remaining) {
            invalidMsg = `Cannot add ${qty} units. Remaining capacity for ${productName} is ${remaining} units (max ${MAX_STOCK_LIMIT} to avoid spoilage).`;
        }

        if (invalidMsg) {
            if (errText) errText.textContent = invalidMsg;
            if (errEl) {
                errEl.classList.remove('hidden');
                errEl.classList.add('flex');
            }
            qtyInput.setCustomValidity(invalidMsg);
            isStockLimitInvalidState = true;
            updateAdjustmentSubmitButton();
            return false;
        }

        if (errEl) {
            errEl.classList.add('hidden');
            errEl.classList.remove('flex');
        }
        qtyInput.setCustomValidity('');
        isStockLimitInvalidState = false;
        updateAdjustmentSubmitButton();
        return true;
    }

    function setExpiryErrorState(isInvalid, message = '', clearServerError = true) {
        const expiryInput = document.getElementById('expiration_date');
        const errContainer = document.getElementById('stock_date_error');
        const errText = document.getElementById('stock_date_error_text');
        const serverErr = document.getElementById('stock_date_server_error');

        if (!expiryInput) return;

        if (isInvalid) {
            if (serverErr) {
                serverErr.classList.add('hidden');
                serverErr.classList.remove('flex');
            }
            if (errContainer && errText) {
                errText.textContent = message;
                errContainer.classList.remove('hidden');
                errContainer.classList.add('flex');
            }
            expiryInput.classList.remove('bg-slate-50', 'border-slate-200', 'text-slate-900', 'focus:ring-sky-500/20', 'focus:border-sky-500');
            expiryInput.classList.add('bg-rose-50/40', 'border-rose-500', 'text-rose-900', 'focus:ring-rose-500/20', 'focus:border-rose-500');
            expiryInput.setCustomValidity(message);
            expiryInput.setAttribute('aria-invalid', 'true');

            isExpiryInvalidState = true;
            updateAdjustmentSubmitButton();
            return;
        }

        if (errContainer) {
            errContainer.classList.add('hidden');
            errContainer.classList.remove('flex');
        }
        if (clearServerError && serverErr) {
            serverErr.classList.add('hidden');
            serverErr.classList.remove('flex');
        }

        const hasVisibleServerError = serverErr && !serverErr.classList.contains('hidden');
        if (!hasVisibleServerError) {
            expiryInput.classList.remove('bg-rose-50/40', 'border-rose-500', 'text-rose-900', 'focus:ring-rose-500/20', 'focus:border-rose-500');
            expiryInput.classList.add('bg-slate-50', 'border-slate-200', 'text-slate-900', 'focus:ring-sky-500/20', 'focus:border-sky-500');
            expiryInput.removeAttribute('aria-invalid');
        }

        expiryInput.setCustomValidity('');
        isExpiryInvalidState = false;
        updateAdjustmentSubmitButton();
    }

    function updateRealtimeStockInClock() {
        const el = document.getElementById('realtime_stock_in_display');
        if (!el) return;
        const now = new Date();
        el.textContent = now.toLocaleString('en-US', {
            timeZone: 'Asia/Manila',
            month: 'short',
            day: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: true
        });
    }

    function updateAutoExpiryPreview() {
        const productSelect = document.getElementById('product_id');
        const typeSelect = document.getElementById('adjustment_type');
        const autoBox = document.getElementById('auto_expiry_box');
        const autoDisplay = document.getElementById('auto_expiry_display');
        const autoRule = document.getElementById('auto_expiry_rule');
        const manualWrap = document.getElementById('manual_expiry_wrap');
        const expiryInput = document.getElementById('expiration_date');

        if (!productSelect || (typeSelect && typeSelect.value === 'out')) return;

        const selectedOpt = productSelect.options[productSelect.selectedIndex];
        const shelfLifeRaw = selectedOpt ? selectedOpt.dataset.shelfLife : '';
        const shelfLife = shelfLifeRaw ? parseInt(shelfLifeRaw, 10) : 0;

        if (shelfLife > 0) {
            const expDate = new Date();
            expDate.setDate(expDate.getDate() + shelfLife);
            const formatted = expDate.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
            if (autoDisplay) autoDisplay.textContent = formatted;
            if (autoRule) autoRule.textContent = `Automatically assigned (+${shelfLife} days from real-time stock-in date).`;
            if (autoBox) autoBox.classList.remove('hidden');
            if (manualWrap) manualWrap.classList.add('hidden');
            if (expiryInput) {
                expiryInput.removeAttribute('required');
                expiryInput.disabled = true;
            }
        } else if (productSelect.value) {
            if (autoBox) autoBox.classList.add('hidden');
            if (manualWrap) manualWrap.classList.remove('hidden');
            if (expiryInput) {
                expiryInput.disabled = false;
                expiryInput.setAttribute('required', 'required');
            }
        } else {
            if (autoBox) autoBox.classList.remove('hidden');
            if (autoDisplay) autoDisplay.textContent = 'Select a product to preview expiration date';
            if (autoRule) autoRule.textContent = 'Yogurt: 24d · Milk: 27d · Graham Bar & Ice Cream: 30d';
            if (manualWrap) manualWrap.classList.add('hidden');
            if (expiryInput) {
                expiryInput.removeAttribute('required');
                expiryInput.disabled = true;
            }
        }
    }

    function syncStockDates(clearServerError = true) {
        const typeSelect = document.getElementById('adjustment_type');
        const expiryInput = document.getElementById('expiration_date');

        updateAutoExpiryPreview();

        if (!expiryInput || expiryInput.disabled || (typeSelect && typeSelect.value === 'out')) {
            setExpiryErrorState(false, '', true);
            return true;
        }

        setExpiryErrorState(false, '', clearServerError);
        return true;
    }

    const PRODUCT_BATCHES_MAP = @json($productBatchesMap);
    const INITIAL_SUGGESTED_BATCH = @json($suggestedBatchNumber);
    let batchNumberManuallyEdited = {{ old('batch_number') && old('batch_number') !== $suggestedBatchNumber ? 'true' : 'false' }};

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function toggleExtraBatches(productId, btn, hiddenCount) {
        const rows = document.querySelectorAll(`.extra-batch-row-${productId}`);
        if (!rows.length) return;
        const willExpand = rows[0].classList.contains('hidden');
        rows.forEach((row) => row.classList.toggle('hidden', !willExpand));
        const label = hiddenCount === 1 ? 'batch' : 'batches';
        btn.innerHTML = willExpand
            ? `<i class="bi bi-chevron-up text-[10px]"></i><span>Show fewer batches</span>`
            : `<i class="bi bi-chevron-down text-[10px]"></i><span>Show ${hiddenCount} more ${label}</span>`;
    }

    function renderSelectedProductBatches() {
        const productSelect = document.getElementById('product_id');
        const typeSelect = document.getElementById('adjustment_type');
        const panel = document.getElementById('selected-product-batches-panel');
        const countEl = document.getElementById('selected-product-batches-count');
        const listEl = document.getElementById('selected-product-batches-list');
        const noteEl = document.getElementById('selected-product-batches-note');

        if (!productSelect || !panel || !listEl) return;

        const productId = productSelect.value;
        if (!productId) {
            panel.classList.add('hidden');
            listEl.innerHTML = '';
            return;
        }

        const batches = PRODUCT_BATCHES_MAP[productId] || [];
        panel.classList.remove('hidden');

        if (countEl) {
            countEl.textContent = batches.length === 1 ? '1 active batch' : `${batches.length} active batches`;
        }

        if (!batches.length) {
            listEl.innerHTML = `<p class="text-[11px] text-slate-400 italic py-1">No active batches registered yet.</p>`;
        } else {
            listEl.innerHTML = batches.map((b) => {
                const ageBadge = b.is_oldest
                    ? `<span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[9px] font-bold">Oldest</span>`
                    : (b.is_newest
                        ? `<span class="px-1.5 py-0.5 rounded bg-sky-100 text-sky-700 text-[9px] font-bold">Newest</span>`
                        : '');
                const expPart = b.expiration_date ? ` &bull; Exp: ${escapeHtml(b.expiration_date)}` : '';
                return `
                    <div class="rounded-lg bg-white border border-slate-200/80 px-2.5 py-1.5 text-[11px]">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5 min-w-0">
                                <span class="font-mono font-bold text-slate-800 truncate">${escapeHtml(b.batch_number)}</span>
                                ${ageBadge}
                            </div>
                            <span class="font-bold text-slate-900 shrink-0">${b.remaining_stock} left</span>
                        </div>
                        <div class="text-[10px] text-slate-500 mt-0.5">Added: ${escapeHtml(b.stock_in_date)}${expPart}</div>
                    </div>
                `;
            }).join('');
        }

        if (noteEl) {
            const isOut = typeSelect && typeSelect.value === 'out';
            noteEl.textContent = isOut
                ? 'FIFO deduction will automatically consume the oldest batch first.'
                : 'New stock will be recorded as a separate batch without overwriting older batches.';
        }
    }

    function syncBatchNumberWithStockInDate() {
        // Intentionally preserve exact user-entered batch_number without auto-mutating
    }

    function resetSuggestedBatchNumber() {
        const batchInput = document.getElementById('batch_number');
        if (!batchInput) return;

        batchNumberManuallyEdited = false;
        batchInput.value = INITIAL_SUGGESTED_BATCH;
    }

    function toggleExpiryField(isInitialLoad = false) {
        const typeSelect = document.getElementById('adjustment_type');
        const datesContainer = document.getElementById('dates_container');
        const batchInput = document.getElementById('batch_number');
        const expiryInput = document.getElementById('expiration_date');

        if (typeSelect.value === 'out') {
            datesContainer.style.display = 'none';
            if (expiryInput) {
                expiryInput.removeAttribute('required');
                expiryInput.disabled = true;
            }
            if (batchInput) batchInput.disabled = true;
            syncStockDates(true);
        } else {
            datesContainer.style.display = 'block';
            if (batchInput) batchInput.disabled = false;
            updateAutoExpiryPreview();
            syncStockDates(!isInitialLoad);
        }
        syncStockLimitState();
        renderSelectedProductBatches();
    }

    document.addEventListener('DOMContentLoaded', function () {
        updateRealtimeStockInClock();
        setInterval(updateRealtimeStockInClock, 1000);
        toggleExpiryField(true);
        syncStockLimitState();
        renderSelectedProductBatches();

        const productSelect = document.getElementById('product_id');
        if (productSelect) {
            productSelect.addEventListener('change', updateAutoExpiryPreview);
        }

        const form = document.getElementById('stockAdjustmentForm');
        const expiryInput = document.getElementById('expiration_date');
        const typeSelect = document.getElementById('adjustment_type');

        if (form) {
            form.addEventListener('submit', function (e) {
                if (typeSelect && typeSelect.value === 'in') {
                    if (!syncStockLimitState()) {
                        e.preventDefault();
                        const qtyInput = document.getElementById('quantity');
                        if (qtyInput) qtyInput.focus();
                        return;
                    }
                    if (!syncStockDates(true)) {
                        e.preventDefault();
                        if (expiryInput && !expiryInput.disabled) expiryInput.focus();
                    }
                }
            });
        }
    });
</script>
@endsection
