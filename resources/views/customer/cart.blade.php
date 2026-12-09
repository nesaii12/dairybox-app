@extends('layouts.customer')

@section('title', 'My Shopping Cart')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
        <h2 class="text-2xl font-black text-slate-900">Shopping Cart</h2>
        <p class="text-xs text-slate-500">Select items to checkout for Store Pick-up (free, no minimum) or Delivery (₱300 min, ₱25 fee).</p>
    </div>

    @if($items->isNotEmpty())
        <div class="flex items-center gap-2.5">
            <a href="{{ route('customer.catalog') }}" class="inline-flex items-center space-x-1.5 py-2 px-3.5 rounded-xl text-xs font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200/80 transition-colors">
                <i class="bi bi-plus-lg"></i>
                <span>Add More Products</span>
            </a>
        </div>
    @endif
</div>

@if($items->isEmpty())
    <div class="bg-white rounded-2xl border border-slate-100 p-12 text-center shadow-sm max-w-lg mx-auto mt-12">
        <i class="bi bi-cart-x text-5xl text-slate-300 mb-4 block"></i>
        <h3 class="text-base font-bold text-slate-800">Your Cart is Empty</h3>
        <p class="text-xs text-slate-500 mt-1">Explore our delicious fresh milks, yogurts, and ice creams to add them to your cart.</p>
        <a href="{{ route('customer.catalog') }}" class="mt-6 inline-flex items-center space-x-2 py-2.5 px-5 rounded-xl text-xs font-bold text-white bg-sky-500 hover:bg-sky-600 transition-all shadow-md shadow-sky-100">
            <i class="bi bi-shop"></i>
            <span>Browse Products</span>
        </a>
    </div>
@else
    @php
        $minimumOrderSubtotal = \App\Models\Order::MINIMUM_ONLINE_ORDER_SUBTOTAL;
        $selectableItems = $items->filter(function ($cartItem) {
            $availStock = $cartItem->product ? $cartItem->product->available_stock : 0;
            $expired = $cartItem->product?->expiration_date && \Carbon\Carbon::parse($cartItem->product->expiration_date)->startOfDay()->lt(now()->startOfDay());
            return $cartItem->product && $availStock > 0 && !$expired && $cartItem->product->status === 'active';
        });
        $initialSelectedCount = $selectableItems->count();
        $initialSelectedUnits = (int) $selectableItems->sum('quantity');
        $initialSelectedSubtotal = round((float) $selectableItems->sum('subtotal'), 2);
        $initialMeetsMinimum = \App\Models\Order::meetsMinimumOnlineOrder($initialSelectedSubtotal);
        $initialRemaining = \App\Models\Order::remainingForMinimumOnlineOrder($initialSelectedSubtotal);
    @endphp
    <!-- Hidden Bulk Delete Form -->
    <form id="bulkDeleteCartForm" action="{{ route('customer.cart.removeSelected') }}" method="POST" class="hidden">
        @csrf
        <div id="bulkDeleteItemInputs"></div>
    </form>

    <!-- Consolidated Merged Shopping Cart Layout -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden mb-8">
        
        <!-- Cart Table Header Bar with Select All & Bulk Delete -->
        <div class="bg-slate-50/90 border-b border-slate-200/80 px-4 sm:px-6 py-3.5 flex flex-wrap items-center justify-between gap-3">
            <label class="inline-flex items-center gap-3 cursor-pointer select-none">
                <input type="checkbox" id="selectAllCheckbox" {{ $initialSelectedCount === $items->count() && $items->count() > 0 ? 'checked' : '' }} class="h-4.5 w-4.5 rounded text-sky-600 focus:ring-sky-500 border-slate-300 cursor-pointer">
                <span class="text-xs font-bold text-slate-800">Select All (<span id="selectAllLabelCount">{{ $items->count() }}</span> {{ \Illuminate\Support\Str::plural('item', $items->count()) }})</span>
            </label>
            <button type="button"
                    id="topDeleteSelectedBtn"
                    onclick="deleteSelectedItems()"
                    {{ $initialSelectedCount === 0 ? 'disabled' : '' }}
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200/80 transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-rose-50">
                <i class="bi bi-trash3"></i>
                <span id="topDeleteSelectedText">
                    {{ $initialSelectedCount === $items->count() && $items->count() > 0 ? 'Delete All' : 'Delete Selected' }} ({{ $initialSelectedCount }})
                </span>
            </button>
        </div>

        <!-- Merged Product Items List -->
        <div class="divide-y divide-slate-100" id="cartItemsList">
            @foreach($items as $item)
                @php
                    $itemCustom = \App\Models\Product::getCartItemCustomization($item->id, $item->product);
                    $itemAvailStock = $item->product ? $item->product->available_stock : 0;
                    $isExpired = $item->product?->expiration_date && \Carbon\Carbon::parse($item->product->expiration_date)->startOfDay()->lt(now()->startOfDay());
                    $isOutOfStock = !$item->product || $itemAvailStock <= 0;
                    $isItemUnavailable = $isExpired || $isOutOfStock || ($item->product?->status !== 'active');
                    $itemPricing = $item->pricing;
                    $hasBulkDiscount = $itemPricing['has_bulk_discount'];
                @endphp
                <div class="cart-item-row p-4 sm:px-6 sm:py-5 flex flex-col sm:flex-row items-center justify-between gap-4 hover:bg-slate-50/40 transition-colors {{ $isItemUnavailable ? 'opacity-75 bg-slate-50/40' : '' }}"
                     id="cart-item-{{ $item->id }}"
                     data-item-id="{{ $item->id }}"
                     data-unit-price="{{ $itemPricing['unit_price'] }}"
                     data-raw-subtotal="{{ $itemPricing['raw_subtotal'] }}"
                     data-discount="{{ $itemPricing['discount_amount'] }}"
                     data-subtotal="{{ $itemPricing['subtotal'] }}"
                     data-qty="{{ $item->quantity }}"
                     data-unavailable="{{ $isItemUnavailable ? '1' : '0' }}">
                    
                    <!-- Checkbox, Image & Product Details -->
                    <div class="flex items-center space-x-3.5 w-full sm:w-auto flex-1 min-w-0">
                        <!-- Checkbox to select item (enabled even for out-of-stock/expired items so customers can select & delete them) -->
                        <div class="flex items-center flex-shrink-0">
                            <input type="checkbox"
                                   name="selected_items[]"
                                   value="{{ $item->id }}"
                                   class="item-checkbox h-4.5 w-4.5 rounded text-sky-600 focus:ring-sky-500 border-slate-300 cursor-pointer"
                                   {{ $isItemUnavailable ? '' : 'checked' }}
                                   data-id="{{ $item->id }}"
                                   data-subtotal="{{ (float) $item->subtotal }}"
                                   data-qty="{{ $item->quantity }}"
                                   data-unavailable="{{ $isItemUnavailable ? '1' : '0' }}"
                                   title="{{ $isExpired ? 'Product expired — select to delete' : ($isOutOfStock ? 'Out of stock — select to delete' : 'Select product for checkout or deletion') }}">
                        </div>

                        <!-- Product Thumbnail -->
                        <a href="{{ route('customer.product', $item->product->id) }}" class="h-16 w-16 rounded-xl overflow-hidden bg-slate-50 border border-slate-100 flex items-center justify-center flex-shrink-0 hover:opacity-90 transition-opacity">
                            @if($item->product->image)
                                <img src="{{ asset('storage/' . $item->product->image) }}" alt="{{ $item->product->product_name }}" class="h-full w-full object-cover">
                            @else
                                <i class="bi bi-image text-slate-300 text-xl"></i>
                            @endif
                        </a>

                        <!-- Name and Customization Options -->
                        <div class="min-w-0 flex-1">
                            <h4 class="text-sm font-bold text-slate-900 hover:text-sky-600 truncate">
                                <a href="{{ route('customer.product', $item->product->id) }}">{{ $item->product->product_name }}</a>
                            </h4>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                {{ $itemCustom['milk_type'] === 'Cow' ? "Cow's Milk" : 'Carabao Milk' }} &middot; {{ $itemCustom['size'] }}
                                @if($item->product->expiration_date)
                                    &middot; Exp {{ \Carbon\Carbon::parse($item->product->expiration_date)->format('M d, Y') }}
                                @endif
                            </p>
                        </div>
                    </div>

                    <!-- Unit Price, Stepper, Subtotal, Remove Action -->
                    <div class="flex items-center justify-between sm:justify-end gap-4 sm:gap-6 w-full sm:w-auto border-t sm:border-t-0 pt-3 sm:pt-0 border-slate-100">
                        <!-- Unit Price -->
                        <div class="text-left sm:text-right min-w-[70px]">
                            <span class="text-[9px] text-slate-400 font-bold block uppercase tracking-wider">Unit Price</span>
                            <span class="text-sm font-bold text-slate-900">₱{{ number_format($item->unit_price, 2) }}</span>
                            @if($isExpired)
                                <span class="block text-[9px] font-bold text-rose-600">Expired</span>
                            @elseif($isOutOfStock)
                                <span class="block text-[9px] font-bold text-rose-600">Out of stock</span>
                            @elseif($itemAvailStock <= 5)
                                <span class="block text-[9px] font-bold text-amber-600">Only {{ $itemAvailStock }} left</span>
                            @else
                                <span class="block text-[9px] text-slate-400 font-medium">{{ $itemAvailStock }} in stock</span>
                            @endif
                        </div>

                        <!-- Stepper & 1 Dozen (12 pcs) Option -->
                        <div class="flex flex-col items-center gap-1.5">
                            <form action="{{ route('customer.cart.update', $item->id) }}" method="POST"
                                  class="cart-qty-form flex items-center border border-slate-200 rounded-xl overflow-hidden bg-slate-50 w-28 justify-between focus-within:border-sky-400 focus-within:ring-2 focus-within:ring-sky-400/20 transition-all"
                                  data-item-id="{{ $item->id }}"
                                  data-stock="{{ $itemAvailStock }}">
                                @csrf
                                <button type="button" class="btn-qty-minus px-2 py-1 text-slate-500 hover:text-slate-900 disabled:opacity-30 transition-colors flex-shrink-0 cursor-pointer" {{ $item->quantity <= 1 ? 'disabled' : '' }} title="Decrease">
                                    <i class="bi bi-dash pointer-events-none"></i>
                                </button>
                                <input type="number" name="quantity" value="{{ min($item->quantity, max(1, $itemAvailStock)) }}" min="1" max="{{ max(1, $itemAvailStock) }}"
                                    class="qty-input w-full min-w-0 text-center text-xs font-bold text-slate-900 bg-transparent border-0 p-0 focus:ring-0 focus:outline-none appearance-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                    autocomplete="off"
                                    title="Enter quantity">
                                <button type="button" class="btn-qty-plus px-2 py-1 text-slate-500 hover:text-slate-900 disabled:opacity-30 transition-colors flex-shrink-0 cursor-pointer" {{ $itemAvailStock <= $item->quantity ? 'disabled' : '' }} title="Increase">
                                    <i class="bi bi-plus pointer-events-none"></i>
                                </button>
                            </form>
                            <button type="button"
                                    class="btn-qty-dozen inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-bold transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed {{ $hasBulkDiscount ? 'bg-emerald-600 text-white' : 'bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200' }}"
                                    data-item-id="{{ $item->id }}"
                                    {{ $itemAvailStock < 12 ? 'disabled' : '' }}
                                    title="{{ $itemAvailStock < 12 ? 'Requires at least 12 pcs in stock' : 'Select 1 Dozen (12 pcs) for automatic 5% bulk discount' }}">
                                <i class="bi bi-box-seam"></i>
                                <span>1 Dozen (12 pcs)</span>
                            </button>
                        </div>

                        <!-- Subtotal & Bulk Discount Badge -->
                        <div class="text-right min-w-[96px]">
                            <span class="text-[9px] text-slate-400 font-bold block uppercase tracking-wider">Subtotal</span>
                            <span class="item-raw-subtotal text-[10px] text-slate-400 line-through block {{ $hasBulkDiscount ? '' : 'hidden' }}">
                                ₱{{ number_format($itemPricing['raw_subtotal'], 2) }}
                            </span>
                            <span class="item-subtotal text-sm font-black text-slate-950">₱{{ number_format($itemPricing['subtotal'], 2) }}</span>
                            <span class="item-discount-badge {{ $hasBulkDiscount ? 'inline-flex' : 'hidden' }} items-center gap-1 mt-0.5 px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-[9px] font-bold text-emerald-700">
                                {{ $itemPricing['dozens'] }} {{ \Illuminate\Support\Str::plural('dozen', $itemPricing['dozens']) }} &middot; {{ $itemPricing['discount_percentage'] }}% Off (-₱{{ number_format($itemPricing['discount_amount'], 2) }})
                            </span>
                        </div>

                        <!-- Remove Item Button -->
                        <form action="{{ route('customer.cart.remove', $item->id) }}" method="POST">
                            @csrf
                            <button type="submit" class="p-1.5 text-slate-400 hover:text-rose-500 hover:bg-rose-50 rounded-xl transition-all cursor-pointer" title="Remove item from cart">
                                <i class="bi bi-trash3 text-base"></i>
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>

        <!-- Sticky / Bottom Consolidated Checkout Bar -->
        <div class="bg-slate-50/95 border-t border-slate-200/90 px-4 sm:px-6 py-4 sticky bottom-0 z-20 shadow-md">
            <!-- Fulfillment Eligibility Note (Informative, Never Blocks Pick-up Checkout) -->
            <div id="minimumOrderHelper" class="{{ ($initialSelectedCount === 0 || !$initialMeetsMinimum) ? '' : 'hidden' }} mb-3 pb-3 border-b border-slate-200/80 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs text-slate-600">
                <div class="flex items-start sm:items-center gap-2">
                    <i class="bi bi-info-circle-fill text-sky-600 shrink-0 mt-0.5 sm:mt-0"></i>
                    <span id="minimumOrderHelperText" class="font-medium">
                        @if($initialSelectedCount === 0)
                            Select at least one product to proceed to checkout.
                        @else
                            Eligible for free Store Pick-up. Add ₱{{ number_format($initialRemaining, 2) }} more to also unlock Delivery (₱{{ number_format(\App\Models\Order::DELIVERY_FEE, 2) }} fee).
                        @endif
                    </span>
                </div>
                <a href="{{ route('customer.catalog') }}" class="inline-flex items-center gap-1 text-[11px] font-bold text-sky-700 hover:text-sky-800 whitespace-nowrap underline underline-offset-2">
                    <span>Add More Products</span>
                    <i class="bi bi-arrow-right"></i>
                </a>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <!-- Left: Select All, Delete Selected & Count Info -->
                <div class="flex flex-wrap items-center gap-3">
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                        <input type="checkbox" id="bottomSelectAllCheckbox" {{ $initialSelectedCount === $items->count() && $items->count() > 0 ? 'checked' : '' }} class="h-4.5 w-4.5 rounded text-sky-600 focus:ring-sky-500 border-slate-300 cursor-pointer">
                        <span class="text-xs font-bold text-slate-700">Select All</span>
                    </label>
                    <button type="button"
                            id="bottomDeleteSelectedBtn"
                            onclick="deleteSelectedItems()"
                            {{ $initialSelectedCount === 0 ? 'disabled' : '' }}
                            class="inline-flex items-center gap-1 text-xs font-bold text-rose-600 hover:text-rose-700 transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                        <i class="bi bi-trash3"></i>
                        <span id="bottomDeleteSelectedText">
                            {{ $initialSelectedCount === $items->count() && $items->count() > 0 ? 'Delete All' : 'Delete' }} (<span id="bottomDeleteCount">{{ $initialSelectedCount }}</span>)
                        </span>
                    </button>
                    <span class="text-slate-300">|</span>
                    <span class="text-xs text-slate-600">
                        Selected: <span id="selectedCountDisplay" class="font-bold text-slate-900">{{ $initialSelectedCount }}</span> of {{ $items->count() }} {{ \Illuminate\Support\Str::plural('item', $items->count()) }}
                        (<span id="selectedUnitsDisplay" class="font-bold text-slate-900">{{ $initialSelectedUnits }}</span> units)
                    </span>
                </div>

                <!-- Right: Subtotal, Bulk Discount & Checkout Action Button -->
                <div class="flex items-center justify-between sm:justify-end gap-5">
                    <div class="text-right">
                        <span id="selectedDiscountNotice" class="hidden text-[10px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full mb-1">
                            5% Bulk Discount: -₱0.00
                        </span>
                        <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block">Product Subtotal</span>
                        <span class="text-xl font-black text-sky-600" id="selectedTotalDisplay">₱{{ number_format($initialSelectedSubtotal, 2) }}</span>
                    </div>

                    @if(auth()->user()->isRestricted())
                        <button type="button" disabled
                                class="inline-flex items-center space-x-2 py-2.5 px-6 rounded-xl text-xs font-bold text-slate-400 bg-slate-100 border border-slate-200 cursor-not-allowed"
                                title="Ordering restricted until {{ auth()->user()->restricted_until->format('M d, Y h:i A') }}">
                            <i class="bi bi-lock-fill"></i>
                            <span>Checkout Restricted</span>
                        </button>
                    @else
                        <button type="button"
                                id="checkoutSelectedBtn"
                                onclick="proceedToCheckout()"
                                {{ $initialSelectedCount === 0 ? 'disabled' : '' }}
                                class="inline-flex items-center space-x-2 py-3 px-7 rounded-xl text-xs font-black text-white bg-sky-600 hover:bg-sky-700 shadow-sm transition-all cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                            <span>Proceed to Checkout (<span id="btnSelectedCount">{{ $initialSelectedCount }}</span>)</span>
                            <i class="bi bi-arrow-right"></i>
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endif

<script>
const MIN_ORDER_SUBTOTAL = {{ \App\Models\Order::MINIMUM_ONLINE_ORDER_SUBTOTAL }};

function formatPesoAmount(amount) {
    return Number(amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// Calculate and update selection statistics in real time
function updateSelection() {
    const allBoxes = Array.from(document.querySelectorAll('.item-checkbox'));
    const checkedBoxes = Array.from(document.querySelectorAll('.item-checkbox:checked'));
    const checkoutableCheckedBoxes = checkedBoxes.filter(cb => {
        const row = cb.closest('.cart-item-row');
        return row && row.dataset.unavailable !== '1';
    });

    let totalSubtotal = 0;
    let totalDiscount = 0;
    let totalUnits = 0;

    checkoutableCheckedBoxes.forEach(cb => {
        const row = cb.closest('.cart-item-row');
        if (row) {
            const subtotal = parseFloat(row.dataset.subtotal) || 0;
            const discount = parseFloat(row.dataset.discount) || 0;
            const qty = parseInt(row.dataset.qty, 10) || 0;
            totalSubtotal += subtotal;
            totalDiscount += discount;
            totalUnits += qty;
        }
    });

    const roundedSubtotal = Math.round(totalSubtotal * 100) / 100;
    const roundedDiscount = Math.round(totalDiscount * 100) / 100;
    const discountNoticeEl = document.getElementById('selectedDiscountNotice');
    if (discountNoticeEl) {
        if (roundedDiscount > 0) {
            discountNoticeEl.textContent = `5% Bulk Discount: -₱${formatPesoAmount(roundedDiscount)}`;
            discountNoticeEl.classList.remove('hidden');
            discountNoticeEl.classList.add('inline-block');
        } else {
            discountNoticeEl.classList.add('hidden');
            discountNoticeEl.classList.remove('inline-block');
        }
    }
    const meetsMinimum = roundedSubtotal >= MIN_ORDER_SUBTOTAL;
    const remaining = Math.max(0, Math.round((MIN_ORDER_SUBTOTAL - roundedSubtotal) * 100) / 100);
    const totalCheckedCount = checkedBoxes.length;
    const checkoutCount = checkoutableCheckedBoxes.length;
    const allChecked = allBoxes.length > 0 && totalCheckedCount === allBoxes.length;
    const someChecked = totalCheckedCount > 0 && !allChecked;

    // Update count labels
    const selectedCountEl = document.getElementById('selectedCountDisplay');
    const selectedUnitsEl = document.getElementById('selectedUnitsDisplay');
    const btnCountEl = document.getElementById('btnSelectedCount');
    const totalDisplayEl = document.getElementById('selectedTotalDisplay');
    const minHelperEl = document.getElementById('minimumOrderHelper');
    const minHelperTextEl = document.getElementById('minimumOrderHelperText');
    const topDeleteBtn = document.getElementById('topDeleteSelectedBtn');
    const topDeleteText = document.getElementById('topDeleteSelectedText');
    const bottomDeleteBtn = document.getElementById('bottomDeleteSelectedBtn');
    const bottomDeleteText = document.getElementById('bottomDeleteSelectedText');

    if (selectedCountEl) selectedCountEl.textContent = totalCheckedCount;
    if (selectedUnitsEl) selectedUnitsEl.textContent = totalUnits;
    if (btnCountEl) btnCountEl.textContent = checkoutCount;
    if (totalDisplayEl) {
        totalDisplayEl.textContent = '₱' + formatPesoAmount(roundedSubtotal);
    }

    // Update bulk delete buttons (reflects all checked items, including out-of-stock/expired)
    if (topDeleteBtn) topDeleteBtn.disabled = totalCheckedCount === 0;
    if (bottomDeleteBtn) bottomDeleteBtn.disabled = totalCheckedCount === 0;
    if (topDeleteText) {
        topDeleteText.textContent = `${allChecked ? 'Delete All' : 'Delete Selected'} (${totalCheckedCount})`;
    }
    if (bottomDeleteText) {
        bottomDeleteText.textContent = `${allChecked ? 'Delete All' : 'Delete'} (${totalCheckedCount})`;
    }

    // Update fulfillment helper note (never blocks Pick-up checkout for valid items)
    if (minHelperEl && minHelperTextEl) {
        if (totalCheckedCount === 0) {
            minHelperTextEl.textContent = 'Select at least one product to proceed to checkout or delete.';
            minHelperEl.classList.remove('hidden');
        } else if (checkoutCount === 0) {
            minHelperTextEl.textContent = 'Selected item(s) are currently out of stock or expired. Use Delete Selected to remove them.';
            minHelperEl.classList.remove('hidden');
        } else if (!meetsMinimum) {
            minHelperTextEl.textContent = `Eligible for free Store Pick-up. Add ₱${formatPesoAmount(remaining)} more to also unlock Delivery (₱25.00 fee).`;
            minHelperEl.classList.remove('hidden');
        } else {
            minHelperEl.classList.add('hidden');
        }
    }

    // Sync Master Checkboxes state across ALL items in cart
    const topMaster = document.getElementById('selectAllCheckbox');
    const bottomMaster = document.getElementById('bottomSelectAllCheckbox');

    if (topMaster) {
        topMaster.checked = allChecked;
        topMaster.indeterminate = someChecked;
    }
    if (bottomMaster) {
        bottomMaster.checked = allChecked;
        bottomMaster.indeterminate = someChecked;
    }

    // Enable checkout whenever at least one available product is selected (Pick-up has no minimum)
    const checkoutBtn = document.getElementById('checkoutSelectedBtn');
    if (checkoutBtn) {
        checkoutBtn.disabled = checkoutCount === 0;
    }
}

// Master checkbox toggle handler (selects or deselects ALL cart items for checkout or bulk deletion)
function toggleSelectAll(checked) {
    const checkboxes = document.querySelectorAll('.item-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = checked;
    });
    updateSelection();
}

// Bulk delete all checked cart items (including out-of-stock or expired items)
function deleteSelectedItems() {
    const checkedBoxes = Array.from(document.querySelectorAll('.item-checkbox:checked'));
    if (checkedBoxes.length === 0) {
        return;
    }

    const count = checkedBoxes.length;
    const allCount = document.querySelectorAll('.item-checkbox').length;
    const itemWord = count === 1 ? 'item' : 'items';
    const title = count === allCount ? 'Clear Entire Cart?' : `Delete ${count} Selected ${itemWord}?`;
    const message = count === allCount
        ? `All ${count} ${itemWord} will be removed from your shopping cart.`
        : `Remove the ${count} selected ${itemWord} from your shopping cart?`;

    const submitBulkDelete = () => {
        const form = document.getElementById('bulkDeleteCartForm');
        const inputsContainer = document.getElementById('bulkDeleteItemInputs');
        if (!form || !inputsContainer) return;

        inputsContainer.innerHTML = '';
        checkedBoxes.forEach(cb => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'item_ids[]';
            input.value = cb.value;
            inputsContainer.appendChild(input);
        });
        form.submit();
    };

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: title,
            text: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#e11d48',
            cancelButtonColor: '#64748b',
            confirmButtonText: count === allCount ? 'Yes, delete all' : 'Yes, delete selected',
            cancelButtonText: 'Cancel',
            customClass: {
                popup: 'rounded-2xl border border-slate-100 shadow-xl'
            }
        }).then((result) => {
            if (result.isConfirmed) {
                submitBulkDelete();
            }
        });
    } else if (confirm(message)) {
        submitBulkDelete();
    }
}

// Proceed to checkout with only the available checked products
function proceedToCheckout() {
    const checkedBoxes = Array.from(document.querySelectorAll('.item-checkbox:checked')).filter(cb => {
        const row = cb.closest('.cart-item-row');
        return row && row.dataset.unavailable !== '1';
    });

    if (checkedBoxes.length === 0) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'info',
                title: 'No Available Products Selected',
                text: 'Please select at least one available product to proceed to checkout.',
                confirmButtonColor: '#0ea5e9'
            });
        } else {
            alert('Please select at least one available product to proceed to checkout.');
        }
        return;
    }

    const itemIds = checkedBoxes.map(cb => cb.value).join(',');
    window.location.href = "{{ route('customer.checkout.index') }}?items=" + encodeURIComponent(itemIds);
}

document.addEventListener('DOMContentLoaded', () => {
    // Checkbox listeners
    const topMaster = document.getElementById('selectAllCheckbox');
    const bottomMaster = document.getElementById('bottomSelectAllCheckbox');

    if (topMaster) {
        topMaster.addEventListener('change', () => toggleSelectAll(topMaster.checked));
    }
    if (bottomMaster) {
        bottomMaster.addEventListener('change', () => toggleSelectAll(bottomMaster.checked));
    }

    document.querySelectorAll('.item-checkbox').forEach(cb => {
        cb.addEventListener('change', updateSelection);
    });

    // Initialize selection count & total on load
    updateSelection();

    // Live AJAX quantity stepper updates
    const qtyForms = document.querySelectorAll('.cart-qty-form');

    qtyForms.forEach(form => {
        const minusBtn = form.querySelector('.btn-qty-minus');
        const plusBtn = form.querySelector('.btn-qty-plus');
        const qtyInput = form.querySelector('.qty-input');
        const parentRow = form.closest('.cart-item-row');
        const subtotalEl = parentRow ? parentRow.querySelector('.item-subtotal') : null;
        const maxStock = parseInt(form.dataset.stock, 10) || 1;
        const updateUrl = form.action;
        const csrfToken = form.querySelector('input[name="_token"]').value;

        let isUpdating = false;
        let lastCommittedQty = parseInt(qtyInput.value, 10) || 1;

        async function updateQuantity(targetQty) {
            if (isUpdating) return;

            let sanitizedQty = parseInt(targetQty, 10);
            if (isNaN(sanitizedQty) || sanitizedQty < 1) {
                sanitizedQty = 1;
            } else if (sanitizedQty > maxStock) {
                sanitizedQty = maxStock;
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Stock Limit',
                        text: `Cannot exceed available warehouse stock of ${maxStock} units.`,
                        timer: 2000,
                        showConfirmButton: false,
                        customClass: { popup: 'rounded-2xl border border-slate-100 shadow-xl' }
                    });
                }
            }

            qtyInput.value = sanitizedQty;

            if (sanitizedQty === lastCommittedQty) {
                minusBtn.disabled = (sanitizedQty <= 1);
                plusBtn.disabled = (sanitizedQty >= maxStock);
                return;
            }

            isUpdating = true;
            minusBtn.disabled = true;
            plusBtn.disabled = true;
            qtyInput.disabled = true;

            try {
                const response = await fetch(updateUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ quantity: sanitizedQty })
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    lastCommittedQty = data.quantity;
                    qtyInput.value = data.quantity;
                    if (subtotalEl) {
                        subtotalEl.textContent = data.subtotal;
                    }

                    // Update parent row dataset & bulk discount badges for instant live calculation
                    if (parentRow) {
                        const rawSubtotal = data.subtotal_raw !== undefined ? data.subtotal_raw : (data.unit_price * data.quantity);
                        parentRow.dataset.subtotal = rawSubtotal;
                        parentRow.dataset.rawSubtotal = data.raw_subtotal ?? rawSubtotal;
                        parentRow.dataset.discount = data.discount_amount ?? 0;
                        parentRow.dataset.qty = data.quantity;

                        const rawSubtotalEl = parentRow.querySelector('.item-raw-subtotal');
                        const discountBadgeEl = parentRow.querySelector('.item-discount-badge');
                        const dozenBtn = parentRow.querySelector('.btn-qty-dozen');
                        const hasBulk = Boolean(data.has_bulk_discount);
                        if (rawSubtotalEl) {
                            rawSubtotalEl.textContent = '₱' + formatPesoAmount(data.raw_subtotal ?? rawSubtotal);
                            rawSubtotalEl.classList.toggle('hidden', !hasBulk);
                        }
                        if (discountBadgeEl) {
                            const dozens = Math.floor((data.quantity || 0) / 12);
                            const pct = dozens * 5;
                            discountBadgeEl.textContent = `${dozens} ${dozens === 1 ? 'dozen' : 'dozens'} · ${pct}% Off (-₱${formatPesoAmount(data.discount_amount ?? 0)})`;
                            discountBadgeEl.classList.toggle('hidden', !hasBulk);
                            discountBadgeEl.classList.toggle('inline-flex', hasBulk);
                        }
                        if (dozenBtn) {
                            dozenBtn.className = `btn-qty-dozen inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-bold transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed ${hasBulk ? 'bg-emerald-600 text-white' : 'bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200'}`;
                        }
                    }

                    // Update navbar cart counters
                    document.querySelectorAll('.cart-nav-badge').forEach(badge => {
                        badge.textContent = data.cart_count;
                        if (data.cart_count > 0) {
                            badge.classList.remove('hidden');
                        } else {
                            badge.classList.add('hidden');
                        }
                    });

                    minusBtn.disabled = (data.quantity <= 1);
                    plusBtn.disabled = (data.quantity >= data.max_stock);

                    // Re-calculate live selected total
                    updateSelection();
                } else {
                    if (data.message && typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Stock Limit',
                            text: data.message,
                            timer: 2500,
                            showConfirmButton: false,
                            customClass: { popup: 'rounded-2xl border border-slate-100 shadow-xl' }
                        });
                    }
                    qtyInput.value = lastCommittedQty;
                    minusBtn.disabled = (lastCommittedQty <= 1);
                    plusBtn.disabled = (lastCommittedQty >= maxStock);
                }
            } catch (err) {
                console.error('Cart quantity update error:', err);
                qtyInput.value = lastCommittedQty;
                minusBtn.disabled = (lastCommittedQty <= 1);
                plusBtn.disabled = (lastCommittedQty >= maxStock);
            } finally {
                qtyInput.disabled = false;
                isUpdating = false;
            }
        }

        minusBtn.addEventListener('click', (e) => {
            e.preventDefault();
            const current = parseInt(qtyInput.value, 10) || 1;
            if (current > 1) updateQuantity(current - 1);
        });

        plusBtn.addEventListener('click', (e) => {
            e.preventDefault();
            const current = parseInt(qtyInput.value, 10) || 1;
            if (current < maxStock) updateQuantity(current + 1);
        });

        const dozenBtn = parentRow ? parentRow.querySelector('.btn-qty-dozen') : null;
        if (dozenBtn) {
            dozenBtn.addEventListener('click', (e) => {
                e.preventDefault();
                if (maxStock >= 12) {
                    updateQuantity(12);
                }
            });
        }

        qtyInput.addEventListener('focus', () => {
            qtyInput.select();
        });

        qtyInput.addEventListener('input', () => {
            let val = parseInt(qtyInput.value, 10);
            if (val > maxStock) {
                qtyInput.value = maxStock;
            } else if (val < 1 && qtyInput.value !== '') {
                qtyInput.value = 1;
            }
        });

        qtyInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                qtyInput.blur();
            }
        });

        qtyInput.addEventListener('blur', () => {
            updateQuantity(qtyInput.value);
        });

        form.addEventListener('submit', (e) => {
            e.preventDefault();
            updateQuantity(qtyInput.value);
        });
    });
});
</script>
@endsection
