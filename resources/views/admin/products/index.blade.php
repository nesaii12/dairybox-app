@extends('layouts.admin')

@section('title', 'Products Management')
@section('page_title', 'Products')

@section('content')
<div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight">Products</h2>
            <p class="text-xs text-slate-500 mt-0.5">Manage your product catalog, pricing, stock, and availability in one place.</p>
        </div>
        <a href="{{ route('admin.products.create') }}"
           class="self-start sm:self-auto inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 shadow-xs transition">
            <i class="bi bi-plus-lg"></i>
            <span>Add Product</span>
        </a>
    </div>

    <!-- 4 Pastel Summary Cards (Live Database Metrics) -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="{{ route('admin.products.index') }}"
           class="block rounded-2xl border p-5 transition {{ $activeFilter === '' ? 'bg-violet-50 border-violet-200 ring-2 ring-violet-200/70' : 'bg-violet-50/80 border-violet-100 hover:border-violet-200' }}">
            <span class="text-xs font-semibold text-slate-600 block">Total Products</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($totalProductsCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Active &amp; inactive products</span>
        </a>

        <a href="{{ route('admin.products.index', array_filter(['filter' => 'active', 'search' => request('search'), 'category_id' => request('category_id')])) }}"
           class="block rounded-2xl border p-5 transition {{ $activeFilter === 'active' ? 'bg-sky-50 border-sky-200 ring-2 ring-sky-200/70' : 'bg-sky-50/80 border-sky-100 hover:border-sky-200' }}">
            <span class="text-xs font-semibold text-slate-600 block">Active Products</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($activeProductsCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Currently listed</span>
        </a>

        <a href="{{ route('admin.products.index', array_filter(['filter' => 'out_of_stock', 'search' => request('search'), 'category_id' => request('category_id')])) }}"
           class="block rounded-2xl border p-5 transition {{ $activeFilter === 'out_of_stock' ? 'bg-orange-50 border-orange-200 ring-2 ring-orange-200/70' : 'bg-orange-50/80 border-orange-100 hover:border-orange-200' }}">
            <span class="text-xs font-semibold text-slate-600 block">Out of Stock</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($outOfStockCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Needs stock</span>
        </a>

        <a href="{{ route('admin.products.index', array_filter(['filter' => 'low_stock', 'search' => request('search'), 'category_id' => request('category_id')])) }}"
           class="block rounded-2xl border p-5 transition {{ $activeFilter === 'low_stock' ? 'bg-emerald-50 border-emerald-200 ring-2 ring-emerald-200/70' : 'bg-emerald-50/80 border-emerald-100 hover:border-emerald-200' }}">
            <span class="text-xs font-semibold text-slate-600 block">Low Stock</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($lowStockCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Below 10 units</span>
        </a>
    </div>

    <!-- Main Products Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <!-- Search & Filter Bar -->
        <div class="px-5 py-4 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <form action="{{ route('admin.products.index') }}" method="GET" class="flex flex-wrap items-center gap-2.5 flex-1">
                <div class="relative flex-1 min-w-[200px] max-w-sm">
                    <i class="bi bi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}"
                        placeholder="Search products..."
                        class="w-full pl-9 pr-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 transition">
                </div>

                <select name="category_id" onchange="this.form.submit()"
                    class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-sky-500 cursor-pointer">
                    <option value="">All Categories</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" {{ (string) request('category_id') === (string) $category->id ? 'selected' : '' }}>
                            {{ $category->category_name }}
                        </option>
                    @endforeach
                </select>

                <select name="filter" onchange="this.form.submit()"
                    class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-sky-500 cursor-pointer">
                    <option value="">All Status</option>
                    <option value="active" {{ $activeFilter === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ $activeFilter === 'inactive' ? 'selected' : '' }}>Inactive</option>
                    <option value="low_stock" {{ $activeFilter === 'low_stock' ? 'selected' : '' }}>Low Stock</option>
                    <option value="out_of_stock" {{ $activeFilter === 'out_of_stock' ? 'selected' : '' }}>Out of Stock</option>
                </select>

                <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                    Search
                </button>

                @if(request()->hasAny(['search', 'category_id', 'filter']))
                    <a href="{{ route('admin.products.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 px-1.5">
                        Reset
                    </a>
                @endif
            </form>

            <div class="flex items-center gap-2 text-xs text-slate-500 shrink-0">
                <span>Show:</span>
                <select onchange="window.location.href = updateQueryStringParameter(window.location.href, 'per_page', this.value)"
                    class="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-sky-500 cursor-pointer">
                    @foreach([5, 10, 20, 50, 100] as $sizeOpt)
                        <option value="{{ $sizeOpt }}" {{ (int) request('per_page', session('per_page_products', 10)) === $sizeOpt ? 'selected' : '' }}>
                            {{ $sizeOpt }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <!-- Clean 6-Column Products Table -->
        <div class="overflow-x-auto">
            <table class="min-w-[760px] w-full divide-y divide-slate-100 text-left text-xs">
                <thead class="bg-slate-50/80 text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-bold">Product Name &amp; Size</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Price</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Stock</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Category</th>
                        <th scope="col" class="px-5 py-3.5 font-bold text-center">Status</th>
                        <th scope="col" class="px-5 py-3.5 font-bold text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($products as $product)
                        @php
                            $isOutOfStock = $product->stock <= 0;
                            $isLowStock = !$isOutOfStock && $product->stock < 10;
                            $isExpired = false;
                            $isNearExpiration = false;
                            if ($product->expiration_date) {
                                $expiryDate = \Carbon\Carbon::parse($product->expiration_date)->startOfDay();
                                $today = now()->startOfDay();
                                if ($expiryDate->lt($today)) {
                                    $isExpired = true;
                                } elseif (!$isOutOfStock && $expiryDate->lte($today->copy()->addDays(7))) {
                                    $isNearExpiration = true;
                                }
                            }
                            $isListedActive = !empty($product->expiration_date) && $product->stock > 0 && $product->status === 'active';
                            $sizesText = implode(', ', $product->available_sizes);
                            $milkText = implode(' / ', $product->available_milk_types);
                        @endphp
                        <tr id="product-{{ $product->id }}"
                            data-record-id="product-{{ $product->id }}"
                            data-record-name="{{ strtolower($product->product_name . ' (' . $product->size . ')') }}"
                            class="hover:bg-slate-50/70 transition-colors record-highlight-target">

                            <!-- Product Name & Size -->
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3.5">
                                    <div class="h-11 w-11 rounded-xl bg-slate-100 border border-slate-200/70 overflow-hidden flex items-center justify-center shrink-0">
                                        @if($product->image)
                                            <img src="{{ asset('storage/' . $product->image) }}" alt="{{ $product->product_name }}" class="h-full w-full object-cover">
                                        @else
                                            <i class="bi bi-image text-slate-400 text-base"></i>
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <span class="text-sm font-bold text-slate-900 block truncate max-w-[230px]">{{ $product->product_name }}</span>
                                        <span class="text-[11px] text-slate-500 block mt-0.5 truncate max-w-[230px]">
                                            Size: {{ $sizesText }}
                                            @if($milkText)
                                                &middot; {{ $milkText }} Milk
                                            @endif
                                        </span>
                                    </div>
                                </div>
                            </td>

                            <!-- Price -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                <span class="text-sm font-extrabold text-sky-600">₱{{ number_format((float) $product->price, 2) }}</span>
                            </td>

                            <!-- Stock & Expiry -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                @if($isOutOfStock)
                                    <span class="text-xs font-bold text-orange-700 block">Out of stock</span>
                                @elseif($isLowStock)
                                    <span class="text-xs font-bold text-rose-600 block">{{ number_format($product->stock) }} pcs left (Low)</span>
                                @else
                                    <span class="text-xs font-bold text-slate-900 block">{{ number_format($product->stock) }} pcs left</span>
                                @endif

                                @if($product->expiration_date)
                                    <span class="text-[11px] block mt-0.5 {{ $isExpired ? 'text-rose-600 font-semibold' : ($isNearExpiration ? 'text-amber-700 font-semibold' : 'text-slate-400') }}">
                                        @if($isExpired)
                                            Expired {{ \Carbon\Carbon::parse($product->expiration_date)->format('M d, Y') }}
                                        @elseif($isNearExpiration)
                                            Expiring {{ \Carbon\Carbon::parse($product->expiration_date)->format('M d, Y') }}
                                        @else
                                            Exp: {{ \Carbon\Carbon::parse($product->expiration_date)->format('M d, Y') }}
                                        @endif
                                    </span>
                                @else
                                    <span class="text-[11px] text-amber-700 block mt-0.5">No expiry date set</span>
                                @endif
                            </td>

                            <!-- Category -->
                            <td class="px-5 py-4 whitespace-nowrap text-slate-600 font-medium">
                                {{ $product->category?->category_name ?? 'Uncategorized' }}
                            </td>

                            <!-- Status -->
                            <td class="px-5 py-4 whitespace-nowrap text-center">
                                @if($isListedActive)
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-[11px] font-bold bg-sky-50 text-sky-700 border border-sky-200/80">
                                        Active
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-500 border border-slate-200/80"
                                          title="{{ empty($product->expiration_date) ? 'Add an expiration date to activate' : ($isOutOfStock ? 'Restock to activate' : 'Hidden from storefront') }}">
                                        Inactive
                                    </span>
                                @endif
                            </td>

                            <!-- Clear, Easy-to-Identify Actions -->
                            <td class="px-5 py-4 whitespace-nowrap text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <a href="{{ route('admin.products.show', $product->id) }}"
                                       class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition">
                                        <i class="bi bi-eye text-[11px]"></i>
                                        <span>View</span>
                                    </a>

                                    <button type="button" onclick="toggleEditProductModal({{ $product->id }})"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200/80 transition cursor-pointer">
                                        <i class="bi bi-pencil text-[11px]"></i>
                                        <span>Edit</span>
                                    </button>

                                    <form action="{{ route('admin.products.destroy', $product->id) }}" method="POST" class="inline"
                                          onsubmit="return confirm('Delete {{ addslashes($product->product_name) }}? This will also remove its inventory history.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200/80 transition cursor-pointer">
                                            <i class="bi bi-trash3 text-[11px]"></i>
                                            <span>Delete</span>
                                        </button>
                                    </form>
                                </div>

                                <!-- Edit Product Modal -->
                                <div id="editProductModal-{{ $product->id }}" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
                                    <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity" onclick="toggleEditProductModal({{ $product->id }})"></div>

                                    <div class="fixed inset-0 flex items-center justify-center p-4">
                                        <div class="bg-white rounded-2xl border border-slate-200 shadow-xl w-full max-w-2xl overflow-hidden flex flex-col max-h-[90vh] text-left">
                                            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                                                <div>
                                                    <h3 class="text-base font-bold text-slate-900">Edit Product</h3>
                                                    <p class="text-xs text-slate-500 mt-0.5">Update product details, price, sizes, dates, or status.</p>
                                                </div>
                                                <button type="button" onclick="toggleEditProductModal({{ $product->id }})" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-100 transition cursor-pointer">
                                                    <i class="bi bi-x-lg text-sm"></i>
                                                </button>
                                            </div>

                                            <form action="{{ route('admin.products.update', $product->id) }}" method="POST" enctype="multipart/form-data"
                                                  id="editProductForm_{{ $product->id }}"
                                                  onsubmit="return validateProductDates({{ $product->id }}, event)"
                                                  class="flex-grow overflow-y-auto p-6 space-y-5 whitespace-normal">
                                                @csrf
                                                @method('PUT')

                                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                                    <div class="sm:col-span-2 space-y-1">
                                                        <label for="product_name_{{ $product->id }}" class="block text-xs font-bold text-slate-700">Product Name</label>
                                                        <input type="text" name="product_name" id="product_name_{{ $product->id }}" required value="{{ old('product_name', $product->product_name) }}"
                                                            class="w-full px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-xs transition"
                                                            placeholder="e.g. Fresh Carabao Milk">
                                                    </div>

                                                    <div class="space-y-1">
                                                        <label for="category_id_{{ $product->id }}" class="block text-xs font-bold text-slate-700">Category</label>
                                                        <select name="category_id" id="category_id_{{ $product->id }}" required
                                                            class="w-full px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-xs transition">
                                                            @foreach($categories as $category)
                                                                <option value="{{ $category->id }}" {{ old('category_id', $product->category_id) == $category->id ? 'selected' : '' }}>
                                                                    {{ $category->category_name }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>

                                                    <div class="space-y-1">
                                                        <label for="price_{{ $product->id }}" class="block text-xs font-bold text-slate-700">Price (PHP)</label>
                                                        <div class="relative">
                                                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 text-xs font-bold">₱</span>
                                                            <input type="number" step="0.01" name="price" id="price_{{ $product->id }}" required value="{{ old('price', $product->price) }}"
                                                                class="w-full pl-8 pr-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-xs transition"
                                                                placeholder="0.00">
                                                        </div>
                                                    </div>

                                                    <div class="space-y-1">
                                                        <label class="block text-xs font-bold text-slate-700">Milk Type</label>
                                                        @php $prodMilks = $product->available_milk_types; @endphp
                                                        <div class="grid grid-cols-2 gap-2">
                                                            @foreach(['Carabao' => 'Carabao Milk', 'Cow' => "Cow's Milk"] as $mVal => $mLabel)
                                                                <label class="flex items-center gap-2 px-3 py-2 bg-slate-50 hover:bg-sky-50/40 border border-slate-200 has-[:checked]:border-sky-500 has-[:checked]:bg-sky-50/60 rounded-xl cursor-pointer transition select-none">
                                                                    <input type="checkbox" name="milk_types[]" value="{{ $mVal }}" {{ in_array($mVal, $prodMilks) ? 'checked' : '' }}
                                                                        class="h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 cursor-pointer">
                                                                    <span class="text-xs font-semibold text-slate-800">{{ $mLabel }}</span>
                                                                </label>
                                                            @endforeach
                                                        </div>
                                                    </div>

                                                    <div class="space-y-1">
                                                        <label class="block text-xs font-bold text-slate-700">Available Sizes</label>
                                                        @php $prodSizes = $product->available_sizes; @endphp
                                                        <div class="grid grid-cols-3 gap-1.5">
                                                            @foreach(['Small', 'Medium', 'Large'] as $sVal)
                                                                <label class="flex items-center gap-1.5 px-2.5 py-2 bg-slate-50 hover:bg-sky-50/40 border border-slate-200 has-[:checked]:border-sky-500 has-[:checked]:bg-sky-50/60 rounded-xl cursor-pointer transition select-none">
                                                                    <input type="checkbox" name="sizes[]" value="{{ $sVal }}" {{ in_array($sVal, $prodSizes) ? 'checked' : '' }}
                                                                        class="h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 cursor-pointer">
                                                                    <span class="text-xs font-semibold text-slate-800">{{ $sVal }}</span>
                                                                </label>
                                                            @endforeach
                                                        </div>
                                                    </div>

                                                    <div class="sm:col-span-2 space-y-1 p-3.5 bg-slate-50/70 border border-slate-200/80 rounded-xl">
                                                        <div class="flex items-center justify-between mb-1">
                                                            <label for="flavor_{{ $product->id }}" class="block text-xs font-bold text-slate-800">Flavor (Optional)</label>
                                                            <span class="text-[10px] text-slate-400">Preset or custom</span>
                                                        </div>
                                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                            <select onchange="handleEditFlavorSelect({{ $product->id }}, this)"
                                                                class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:border-sky-500 text-xs cursor-pointer">
                                                                <option value="">-- Choose Preset Flavor --</option>
                                                                @foreach($flavorPresets as $fp)
                                                                    <option value="{{ $fp['name'] }}" data-image="{{ $fp['image'] }}" {{ old('flavor', $product->flavor) == $fp['name'] ? 'selected' : '' }}>
                                                                        {{ $fp['name'] }}
                                                                    </option>
                                                                @endforeach
                                                                <option value="CUSTOM">Custom Flavor...</option>
                                                            </select>
                                                            <input type="text" name="flavor" id="flavor_{{ $product->id }}" value="{{ old('flavor', $product->flavor) }}"
                                                                class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:border-sky-500 text-xs"
                                                                placeholder="Flavor name...">
                                                        </div>
                                                    </div>

                                                    <div class="space-y-1">
                                                        <label for="manufacturing_date_{{ $product->id }}" class="block text-xs font-bold text-slate-700">Manufacturing Date</label>
                                                        <input type="date" name="manufacturing_date" id="manufacturing_date_{{ $product->id }}"
                                                            value="{{ old('manufacturing_date', $product->manufacturing_date ? \Carbon\Carbon::parse($product->manufacturing_date)->format('Y-m-d') : '') }}"
                                                            max="{{ date('Y-m-d') }}"
                                                            oninput="syncProductDates({{ $product->id }})" onchange="syncProductDates({{ $product->id }})"
                                                            class="w-full px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:border-sky-500 text-xs">
                                                    </div>

                                                    @php
                                                        $mfgVal = old('manufacturing_date', $product->manufacturing_date ? \Carbon\Carbon::parse($product->manufacturing_date)->format('Y-m-d') : '');
                                                        $minExpiry = $mfgVal ? \Carbon\Carbon::parse($mfgVal)->addDay()->format('Y-m-d') : '';
                                                    @endphp
                                                    <div class="space-y-1">
                                                        <label for="expiration_date_{{ $product->id }}" class="block text-xs font-bold text-slate-700">Expiration Date</label>
                                                        <input type="date" name="expiration_date" id="expiration_date_{{ $product->id }}"
                                                            value="{{ old('expiration_date', $product->expiration_date ? \Carbon\Carbon::parse($product->expiration_date)->format('Y-m-d') : '') }}"
                                                            @if($minExpiry) min="{{ $minExpiry }}" @endif
                                                            oninput="syncProductDates({{ $product->id }})" onchange="syncProductDates({{ $product->id }})"
                                                            class="w-full px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:border-sky-500 text-xs">
                                                        <p id="date_error_{{ $product->id }}" class="hidden text-[11px] font-semibold text-rose-600 flex items-center gap-1 mt-1">
                                                            <i class="bi bi-exclamation-circle-fill"></i>
                                                            <span id="date_error_text_{{ $product->id }}">Expiration date must be strictly after the manufacturing date.</span>
                                                        </p>
                                                    </div>

                                                    <div class="space-y-1 sm:col-span-2">
                                                        <div class="flex items-center justify-between gap-2">
                                                            <label for="status_{{ $product->id }}" class="block text-xs font-bold text-slate-700">Status</label>
                                                            <span id="status_lock_notice_{{ $product->id }}" class="{{ $product->expiration_date ? 'hidden' : '' }} text-[10px] font-semibold text-amber-800 bg-amber-50 px-2 py-0.5 rounded-md border border-amber-200">
                                                                Expiration date required for Active
                                                            </span>
                                                        </div>
                                                        <select name="status" id="status_{{ $product->id }}" required onchange="handleStatusChange({{ $product->id }}, this)"
                                                            class="w-full px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:border-sky-500 text-xs cursor-pointer">
                                                            <option value="active" id="opt_active_{{ $product->id }}" {{ old('status', $product->status) == 'active' && $product->expiration_date ? 'selected' : '' }} {{ empty($product->expiration_date) ? 'disabled' : '' }}>
                                                                Active (Visible to customers)
                                                            </option>
                                                            <option value="inactive" id="opt_inactive_{{ $product->id }}" {{ old('status', $product->status) == 'inactive' || empty($product->expiration_date) ? 'selected' : '' }}>
                                                                Inactive (Hidden)
                                                            </option>
                                                        </select>
                                                    </div>

                                                    <div class="sm:col-span-2 space-y-1">
                                                        <label for="description_{{ $product->id }}" class="block text-xs font-bold text-slate-700">Description</label>
                                                        <textarea name="description" id="description_{{ $product->id }}" rows="2"
                                                            class="w-full px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:border-sky-500 text-xs"
                                                            placeholder="Short product description...">{{ old('description', $product->description) }}</textarea>
                                                    </div>
                                                </div>

                                                <div class="space-y-1.5">
                                                    <label class="block text-xs font-bold text-slate-700">Product Image</label>
                                                    @if($product->image)
                                                        <div class="flex items-center gap-3 mb-2">
                                                            <div class="h-10 w-10 rounded-lg overflow-hidden bg-slate-100 border border-slate-200 shrink-0">
                                                                <img src="{{ asset('storage/' . $product->image) }}" alt="{{ $product->product_name }}" class="h-full w-full object-cover">
                                                            </div>
                                                            <span class="text-[11px] text-slate-500">Current image. Upload a new file below to replace it.</span>
                                                        </div>
                                                    @endif
                                                    <input type="file" name="image" id="image_{{ $product->id }}" accept="image/*"
                                                        class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-sky-50 file:text-sky-700 hover:file:bg-sky-100 cursor-pointer">
                                                    <p class="text-[10px] text-slate-400">JPG, PNG, or WEBP (max 2MB).</p>
                                                </div>

                                                <div class="flex items-center justify-end gap-2 pt-4 border-t border-slate-100">
                                                    <button type="button" onclick="toggleEditProductModal({{ $product->id }})" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 bg-white hover:bg-slate-50 text-xs font-semibold transition cursor-pointer">
                                                        Cancel
                                                    </button>
                                                    <button type="submit" id="submitBtn_{{ $product->id }}" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer">
                                                        Save Changes
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-14 text-center">
                                <div class="flex flex-col items-center justify-center space-y-2">
                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                                        <i class="bi bi-box-seam text-xl"></i>
                                    </div>
                                    <p class="text-sm font-bold text-slate-800">
                                        {{ request()->hasAny(['search', 'category_id', 'filter']) ? 'No matching products found' : 'No products registered yet' }}
                                    </p>
                                    <p class="text-xs text-slate-500">
                                        {{ request()->hasAny(['search', 'category_id', 'filter']) ? 'Try adjusting your search or filter criteria.' : 'Add your first product to start managing your catalog.' }}
                                    </p>
                                    @if(request()->hasAny(['search', 'category_id', 'filter']))
                                        <a href="{{ route('admin.products.index') }}" class="mt-2 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition">
                                            Reset Filters
                                        </a>
                                    @else
                                        <a href="{{ route('admin.products.create') }}" class="mt-2 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition">
                                            <i class="bi bi-plus-lg"></i>
                                            <span>Add Product</span>
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($products->hasPages())
            <div class="px-5 py-4 border-t border-slate-100 bg-slate-50/50">
                {{ $products->links() }}
            </div>
        @endif
    </div>
</div>

@section('scripts')
<script>
    function handleEditFlavorSelect(productId, select) {
        const val = select.value;
        const flavorInput = document.getElementById('flavor_' + productId);
        if (!val) return;
        if (val === 'CUSTOM') {
            flavorInput.value = '';
            flavorInput.focus();
            return;
        }
        flavorInput.value = val;
    }

    function syncProductDates(productId, showErrorImmediately = true) {
        const mfgInput = document.getElementById('manufacturing_date_' + productId);
        const expInput = document.getElementById('expiration_date_' + productId);
        const errContainer = document.getElementById('date_error_' + productId);
        const errText = document.getElementById('date_error_text_' + productId);
        const submitBtn = document.getElementById('submitBtn_' + productId);
        const optActive = document.getElementById('opt_active_' + productId);
        const statusSelect = document.getElementById('status_' + productId);
        const lockNotice = document.getElementById('status_lock_notice_' + productId);

        if (!mfgInput || !expInput) return true;

        const mfgVal = mfgInput.value;
        const expVal = expInput.value;

        if (!expVal) {
            if (optActive) {
                optActive.disabled = true;
                optActive.textContent = 'Active (Requires Expiration Date)';
            }
            if (statusSelect && statusSelect.value === 'active') {
                statusSelect.value = 'inactive';
            }
            if (lockNotice) lockNotice.classList.remove('hidden');
        } else {
            if (optActive) {
                optActive.disabled = false;
                optActive.textContent = 'Active (Visible to customers)';
            }
            if (lockNotice) lockNotice.classList.add('hidden');
        }

        if (mfgVal) {
            const parts = mfgVal.split('-');
            const year = parseInt(parts[0], 10);
            const month = parseInt(parts[1], 10);
            const day = parseInt(parts[2], 10);

            const nextDay = new Date(year, month - 1, day + 1);
            const minExpiryStr = `${nextDay.getFullYear()}-${String(nextDay.getMonth() + 1).padStart(2, '0')}-${String(nextDay.getDate()).padStart(2, '0')}`;
            expInput.min = minExpiryStr;

            if (expVal && expVal <= mfgVal) {
                if (showErrorImmediately && errContainer && errText) {
                    const mfgDateObj = new Date(year, month - 1, day);
                    const formattedMfg = mfgDateObj.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                    errText.textContent = `Expiration date must be strictly after the manufacturing date (${formattedMfg}).`;
                    errContainer.classList.remove('hidden');
                }
                expInput.classList.add('border-rose-500', 'bg-rose-50/40', 'text-rose-900');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
                }
                return false;
            }
        } else {
            expInput.removeAttribute('min');
        }

        if (errContainer) errContainer.classList.add('hidden');
        expInput.classList.remove('border-rose-500', 'bg-rose-50/40', 'text-rose-900');
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
        }
        return true;
    }

    function handleStatusChange(productId, select) {
        const expInput = document.getElementById('expiration_date_' + productId);
        if (select.value === 'active' && (!expInput || !expInput.value)) {
            select.value = 'inactive';
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Expiration Date Required',
                    text: 'Products cannot be set to Active without a valid expiration date. Please enter an expiration date first.',
                    confirmButtonColor: '#0284c7'
                });
            } else {
                alert('Products cannot be set to Active without a valid expiration date.');
            }
            if (expInput) expInput.focus();
        }
    }

    function validateProductDates(productId, event) {
        const statusSelect = document.getElementById('status_' + productId);
        const expInput = document.getElementById('expiration_date_' + productId);

        if (statusSelect && statusSelect.value === 'active' && (!expInput || !expInput.value)) {
            if (event) event.preventDefault();
            statusSelect.value = 'inactive';
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'error',
                    title: 'Active Status Blocked',
                    text: 'A valid expiration date is required before setting Status to Active.',
                    confirmButtonColor: '#0284c7'
                });
            }
            if (expInput) expInput.focus();
            return false;
        }

        const isValid = syncProductDates(productId, true);
        if (!isValid) {
            if (event) event.preventDefault();
            if (expInput) expInput.focus();
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'error',
                    title: 'Invalid Expiration Date',
                    text: 'Expiration date must be strictly after the manufacturing date.',
                    confirmButtonColor: '#0284c7'
                });
            }
            return false;
        }
        return true;
    }

    function toggleEditProductModal(id) {
        const modal = document.getElementById('editProductModal-' + id);
        if (modal) {
            modal.classList.toggle('hidden');
            if (!modal.classList.contains('hidden')) {
                syncProductDates(id, true);
            }
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[id^="manufacturing_date_"]').forEach(input => {
            const prodId = input.id.replace('manufacturing_date_', '');
            syncProductDates(prodId, false);
        });

        const urlParams = new URLSearchParams(window.location.search);
        const editProductId = urlParams.get('edit_product_id');
        if (editProductId) {
            toggleEditProductModal(editProductId);
        }
    });
</script>
@endsection
@endsection
