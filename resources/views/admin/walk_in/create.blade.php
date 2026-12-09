@extends('layouts.admin')

@section('title', 'New Walk-in Sale')
@section('page_title', 'New Walk-in Sale')

@section('content')
<div class="w-full space-y-5">
    <!-- Clean Header -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-50 to-teal-100/70 text-emerald-600 flex items-center justify-center border border-emerald-100 shadow-2xs shrink-0">
                <i class="bi bi-bag-plus-fill text-lg"></i>
            </div>
            <div>
                <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center gap-1 text-[11px] font-semibold text-slate-400 hover:text-slate-700 transition mb-0.5">
                    <i class="bi bi-arrow-left"></i>
                    <span>Back to Dashboard</span>
                </a>
                <h2 class="text-xl font-extrabold text-slate-900 tracking-tight leading-tight">Record Walk-in Counter Sale</h2>
            </div>
        </div>
    </div>

    @if(session('error'))
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-center gap-2.5">
            <i class="bi bi-exclamation-circle-fill text-base text-rose-500 shrink-0"></i>
            <span class="font-medium">{{ session('error') }}</span>
        </div>
    @endif

    <form action="{{ route('admin.walkInSales.store') }}" method="POST" id="walkInForm" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        @csrf

        <!-- Left Column: Products & Customer Details -->
        <div class="lg:col-span-8 space-y-5">
            <!-- Selected Products Card -->
            <div class="db-surface rounded-3xl overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                            <i class="bi bi-box-seam text-sm"></i>
                        </span>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Selected Products</h3>
                            <p class="text-[11px] text-slate-400">Stock is deducted immediately using FIFO batches.</p>
                        </div>
                    </div>

                    <button type="button" onclick="addProductRow()"
                        class="db-pill-action inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 cursor-pointer">
                        <i class="bi bi-plus-lg"></i>
                        <span>Add Product</span>
                    </button>
                </div>

                <!-- Table Column Labels (Desktop) -->
                <div class="hidden sm:grid grid-cols-12 gap-3 px-6 py-3 text-[11px] font-semibold text-slate-400 bg-slate-50/50 border-b border-slate-100">
                    <div class="col-span-5">Product</div>
                    <div class="col-span-3 text-center">Quantity</div>
                    <div class="col-span-2">Unit Price</div>
                    <div class="col-span-1 text-right">Subtotal</div>
                    <div class="col-span-1 text-center"></div>
                </div>

                <!-- Dynamic Product Rows -->
                <div id="itemsContainer" class="divide-y divide-slate-100">
                    <!-- Rows injected by JS -->
                </div>
            </div>

            <!-- Customer & Notes Card -->
            <div class="db-surface rounded-3xl p-6 space-y-4">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-full bg-sky-50 text-sky-600 flex items-center justify-center shrink-0">
                        <i class="bi bi-person-badge text-sm"></i>
                    </span>
                    <h3 class="text-sm font-bold text-slate-900">Customer Details</h3>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="page_customer_type" class="block text-xs font-semibold text-slate-600 mb-1.5">Customer Type</label>
                        <select name="customer_type" id="page_customer_type" onchange="toggleCustomerSelect(this.value)"
                            class="w-full text-xs font-semibold rounded-xl border-slate-200 bg-slate-50/80 focus:bg-white py-2.5 px-3.5 focus:border-sky-400 focus:ring-2 focus:ring-sky-100 transition cursor-pointer">
                            <option value="walkin" selected>Walk-in Guest</option>
                            <option value="registered">Registered Customer</option>
                        </select>
                    </div>

                    <div id="page_walkin_name_field">
                        <label for="walkin_customer_name" class="block text-xs font-semibold text-slate-600 mb-1.5">Customer Name (Optional)</label>
                        <input type="text" name="customer_name" id="walkin_customer_name" placeholder="Enter guest name"
                            class="w-full text-xs rounded-xl border-slate-200 bg-slate-50/80 focus:bg-white py-2.5 px-3.5 focus:border-sky-400 focus:ring-2 focus:ring-sky-100 transition">
                    </div>

                    <div id="page_registered_field" class="hidden">
                        <label for="walkin_customer_id" class="block text-xs font-semibold text-slate-600 mb-1.5">Select Customer</label>
                        <select name="customer_id" id="walkin_customer_id"
                            class="w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50/80 focus:bg-white py-2.5 px-3.5 focus:border-sky-400 focus:ring-2 focus:ring-sky-100 transition cursor-pointer">
                            <option value="">-- Choose Registered Customer --</option>
                            @foreach($customers as $c)
                                <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->email }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label for="walkin_notes" class="block text-xs font-semibold text-slate-600 mb-1.5">Notes (Optional)</label>
                    <input type="text" name="notes" id="walkin_notes" placeholder="Optional counter note or receipt reference"
                        class="w-full text-xs rounded-xl border-slate-200 bg-slate-50/80 focus:bg-white py-2.5 px-3.5 focus:border-sky-400 focus:ring-2 focus:ring-sky-100 transition">
                </div>
            </div>
        </div>

        <!-- Right Column: Sticky Payment & Sale Summary -->
        <div class="lg:col-span-4 lg:sticky lg:top-20 space-y-5">
            <div class="db-surface rounded-3xl p-6 space-y-5">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                        <i class="bi bi-receipt-cutoff text-sm"></i>
                    </span>
                    <h3 class="text-sm font-bold text-slate-900">Sale Summary</h3>
                </div>

                <!-- Interactive Payment Method Pills -->
                <div class="space-y-2">
                    <label class="block text-xs font-semibold text-slate-600">Payment Method</label>
                    <div class="grid grid-cols-2 gap-2" id="walkinPaymentMethodGrid">
                        <label class="walkin-pay-opt flex items-center gap-2 px-3.5 py-2.5 rounded-2xl border border-emerald-400 bg-emerald-50/70 text-emerald-800 cursor-pointer transition-all text-xs font-semibold">
                            <input type="radio" name="payment_method" value="cash" checked onchange="syncWalkInPayStyles()" class="sr-only">
                            <i class="bi bi-cash-stack text-emerald-600"></i>
                            <span>Cash</span>
                        </label>
                        <label class="walkin-pay-opt flex items-center gap-2 px-3.5 py-2.5 rounded-2xl border border-slate-200 bg-slate-50/70 text-slate-600 hover:bg-slate-100/80 cursor-pointer transition-all text-xs font-semibold">
                            <input type="radio" name="payment_method" value="gcash" onchange="syncWalkInPayStyles()" class="sr-only">
                            <i class="bi bi-phone text-sky-600"></i>
                            <span>GCash</span>
                        </label>
                        <label class="walkin-pay-opt flex items-center gap-2 px-3.5 py-2.5 rounded-2xl border border-slate-200 bg-slate-50/70 text-slate-600 hover:bg-slate-100/80 cursor-pointer transition-all text-xs font-semibold">
                            <input type="radio" name="payment_method" value="card" onchange="syncWalkInPayStyles()" class="sr-only">
                            <i class="bi bi-credit-card text-indigo-600"></i>
                            <span>Card</span>
                        </label>
                        <label class="walkin-pay-opt flex items-center gap-2 px-3.5 py-2.5 rounded-2xl border border-slate-200 bg-slate-50/70 text-slate-600 hover:bg-slate-100/80 cursor-pointer transition-all text-xs font-semibold">
                            <input type="radio" name="payment_method" value="other" onchange="syncWalkInPayStyles()" class="sr-only">
                            <i class="bi bi-wallet2 text-slate-500"></i>
                            <span>Other</span>
                        </label>
                    </div>
                </div>

                <!-- Totals Box -->
                <div class="rounded-2xl bg-slate-50/90 border border-slate-100 p-4 space-y-2.5 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">Total Quantity</span>
                        <span id="grandQty" class="font-bold text-slate-900">0 units</span>
                    </div>
                    <div class="flex items-center justify-between pt-2.5 border-t border-slate-200/70">
                        <span class="font-semibold text-slate-700">Total Sale Amount</span>
                        <span id="grandTotal" class="text-2xl font-extrabold text-emerald-600 tracking-tight">₱0.00</span>
                    </div>
                </div>

                <!-- Primary Action Buttons -->
                <div class="space-y-2.5 pt-1">
                    <button type="submit" id="submitBtn"
                        class="w-full inline-flex items-center justify-center gap-2 px-5 py-3 rounded-full text-xs font-bold text-white bg-gradient-to-r from-emerald-500 to-teal-600 hover:brightness-105 shadow-[0_6px_18px_-6px_rgba(16,185,129,0.6)] hover:-translate-y-0.5 active:translate-y-0 active:scale-[0.98] transition-all cursor-pointer disabled:opacity-45 disabled:hover:translate-y-0 disabled:cursor-not-allowed">
                        <i class="bi bi-check2-circle text-sm"></i>
                        <span>Record Walk-in Sale</span>
                    </button>

                    <a href="{{ route('admin.dashboard') }}"
                       class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-full text-xs font-semibold text-slate-500 hover:text-slate-800 hover:bg-slate-100/80 transition">
                        Cancel
                    </a>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
    const availableProducts = @json($products);
    let rowCounter = 0;

    function syncWalkInPayStyles() {
        document.querySelectorAll('#walkinPaymentMethodGrid .walkin-pay-opt').forEach(label => {
            const radio = label.querySelector('input[type="radio"]');
            const isChecked = Boolean(radio && radio.checked);
            if (isChecked) {
                label.className = 'walkin-pay-opt flex items-center gap-2 px-3.5 py-2.5 rounded-2xl border border-emerald-400 bg-emerald-50/80 text-emerald-800 shadow-2xs cursor-pointer transition-all text-xs font-bold';
            } else {
                label.className = 'walkin-pay-opt flex items-center gap-2 px-3.5 py-2.5 rounded-2xl border border-slate-200 bg-slate-50/70 text-slate-600 hover:bg-slate-100/80 cursor-pointer transition-all text-xs font-semibold';
            }
        });
    }

    function toggleCustomerSelect(val) {
        const walkinField = document.getElementById('page_walkin_name_field');
        const regField = document.getElementById('page_registered_field');
        if (val === 'registered') {
            walkinField.classList.add('hidden');
            regField.classList.remove('hidden');
        } else {
            walkinField.classList.remove('hidden');
            regField.classList.add('hidden');
        }
    }

    function adjustRowQty(rowId, delta) {
        const row = document.getElementById(rowId);
        if (!row) return;
        const qtyInput = row.querySelector('.qty-input');
        const maxVal = parseInt(qtyInput.max || '99999', 10) || 99999;
        const current = parseInt(qtyInput.value || '1', 10) || 1;
        const next = Math.max(1, Math.min(maxVal, current + delta));
        qtyInput.value = next;
        calculateTotals();
    }

    function addProductRow(preselectedKey = '', quantity = 1, customPrice = '') {
        rowCounter++;
        const rowId = `item_row_${rowCounter}`;
        const container = document.getElementById('itemsContainer');

        let optionsHtml = '<option value="">-- Choose Active Product --</option>';
        availableProducts.forEach(p => {
            const isOutOfStock = p.stock <= 0;
            const hasMultipleSizes = p.sizes && p.sizes.length > 1;

            if (hasMultipleSizes) {
                optionsHtml += `<optgroup label="${p.product_name} — Stock: ${p.stock} (${p.sizes_summary})">`;
                p.sizes.forEach(s => {
                    const optKey = `${p.id}:${s.size}`;
                    const isSelected = optKey === preselectedKey ? 'selected' : '';
                    optionsHtml += `
                        <option value="${optKey}" ${isSelected} ${isOutOfStock ? 'disabled class="text-slate-400"' : ''} data-product-id="${p.id}" data-size="${s.size}" data-price="${s.price}" data-stock="${p.stock}">
                            ${p.product_name} (${s.size}) — ${s.formatted_price} · Stock: ${p.stock}
                        </option>
                    `;
                });
                optionsHtml += `</optgroup>`;
            } else {
                const singleSize = p.sizes && p.sizes[0] ? p.sizes[0] : { size: p.size, price: p.base_price, formatted_price: '₱' + p.base_price.toFixed(2) };
                const optKey = `${p.id}:${singleSize.size}`;
                const isSelected = optKey === preselectedKey ? 'selected' : '';
                optionsHtml += `
                    <option value="${optKey}" ${isSelected} ${isOutOfStock ? 'disabled class="text-slate-400"' : ''} data-product-id="${p.id}" data-size="${singleSize.size}" data-price="${singleSize.price}" data-stock="${p.stock}">
                        ${p.product_name} (${singleSize.size}) — ${singleSize.formatted_price} · Stock: ${p.stock}
                    </option>
                `;
            }
        });

        const row = document.createElement('div');
        row.id = rowId;
        row.className = 'grid grid-cols-1 sm:grid-cols-12 gap-3 px-6 py-4 items-center db-row-hover db-page-enter';
        row.innerHTML = `
            <!-- Product Select & Size Pills -->
            <div class="sm:col-span-5 space-y-1.5">
                <label class="block sm:hidden text-[11px] font-semibold text-slate-500">Product</label>
                <select name="items[${rowCounter}][selection]" required onchange="onProductChange('${rowId}')"
                    class="product-select w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50/80 focus:bg-white py-2.5 px-3 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100 transition cursor-pointer">
                    ${optionsHtml}
                </select>
                <input type="hidden" name="items[${rowCounter}][product_id]" class="product-id-input" value="">
                <input type="hidden" name="items[${rowCounter}][size]" class="size-input" value="">

                <div class="flex items-center gap-2 flex-wrap">
                    <div class="stock-badge text-[10px]"></div>
                    <div class="size-pills flex items-center gap-1 flex-wrap"></div>
                </div>
            </div>

            <!-- Quantity Stepper -->
            <div class="sm:col-span-3">
                <label class="block sm:hidden text-[11px] font-semibold text-slate-500 mb-1">Quantity</label>
                <div class="flex items-center justify-center gap-1.5">
                    <button type="button" onclick="adjustRowQty('${rowId}', -1)"
                        class="w-8 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs flex items-center justify-center transition cursor-pointer shrink-0" aria-label="Decrease quantity">
                        <i class="bi bi-dash"></i>
                    </button>
                    <input type="number" name="items[${rowCounter}][quantity]" value="${quantity}" min="1" required oninput="calculateTotals()"
                        class="qty-input w-16 text-xs font-bold text-center rounded-xl border-slate-200 bg-slate-50/80 focus:bg-white py-2 px-1.5 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100 transition">
                    <button type="button" onclick="adjustRowQty('${rowId}', 1)"
                        class="w-8 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs flex items-center justify-center transition cursor-pointer shrink-0" aria-label="Increase quantity">
                        <i class="bi bi-plus"></i>
                    </button>
                </div>
            </div>

            <!-- Unit Price -->
            <div class="sm:col-span-2">
                <label class="block sm:hidden text-[11px] font-semibold text-slate-500 mb-1">Unit Price</label>
                <div class="flex items-center rounded-xl border border-slate-200 bg-slate-50/80 focus-within:bg-white focus-within:border-emerald-400 focus-within:ring-2 focus-within:ring-emerald-100 transition overflow-hidden">
                    <span class="pl-2.5 pr-1 text-xs font-bold text-slate-400 select-none">₱</span>
                    <input type="number" step="0.01" min="0" name="items[${rowCounter}][price]" value="${customPrice}" required
                        oninput="this.dataset.manualOverride='1'; calculateTotals()"
                        class="price-input w-full text-xs font-bold text-slate-900 bg-transparent border-0 py-2 pr-2 pl-0.5 focus:ring-0">
                </div>
            </div>

            <!-- Subtotal -->
            <div class="sm:col-span-1 flex items-center justify-between sm:justify-end">
                <span class="block sm:hidden text-[11px] font-semibold text-slate-500">Subtotal</span>
                <span class="subtotal-display text-xs font-extrabold text-slate-900 whitespace-nowrap">₱0.00</span>
            </div>

            <!-- Remove -->
            <div class="sm:col-span-1 text-right sm:text-center">
                <button type="button" onclick="removeProductRow('${rowId}')"
                    class="remove-btn w-8 h-8 inline-flex items-center justify-center rounded-full text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer" title="Remove product">
                    <i class="bi bi-trash3 text-xs"></i>
                </button>
            </div>
        `;

        container.appendChild(row);

        if (preselectedKey) {
            onProductChange(rowId);
        } else {
            calculateTotals();
        }
    }

    function onProductChange(rowId) {
        const row = document.getElementById(rowId);
        if (!row) return;

        const select = row.querySelector('.product-select');
        const priceInput = row.querySelector('.price-input');
        const qtyInput = row.querySelector('.qty-input');
        const stockBadge = row.querySelector('.stock-badge');
        const sizePills = row.querySelector('.size-pills');
        const productIdInput = row.querySelector('.product-id-input');
        const sizeInput = row.querySelector('.size-input');

        const selectedOption = select.options[select.selectedIndex];
        if (!selectedOption || !selectedOption.value) {
            stockBadge.innerHTML = '';
            sizePills.innerHTML = '';
            productIdInput.value = '';
            sizeInput.value = '';
            priceInput.value = '';
            delete priceInput.dataset.manualOverride;
            calculateTotals();
            return;
        }

        const productId = parseInt(selectedOption.getAttribute('data-product-id') || '0', 10);
        const currentSize = selectedOption.getAttribute('data-size') || '';
        const stock = parseInt(selectedOption.getAttribute('data-stock') || '0', 10);
        const defaultPrice = parseFloat(selectedOption.getAttribute('data-price') || '0');

        productIdInput.value = productId;
        sizeInput.value = currentSize;

        if (!priceInput.value || parseFloat(priceInput.value) <= 0 || !priceInput.dataset.manualOverride) {
            priceInput.value = defaultPrice.toFixed(2);
        }

        qtyInput.max = stock > 0 ? stock : 1;
        if (parseInt(qtyInput.value, 10) > stock) {
            qtyInput.value = stock;
        }

        if (stock <= 5) {
            stockBadge.innerHTML = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 text-rose-600 font-semibold"><i class="bi bi-exclamation-circle"></i> ${stock} left</span>`;
        } else {
            stockBadge.innerHTML = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-semibold"><i class="bi bi-check-circle"></i> ${stock} in stock</span>`;
        }

        const productData = availableProducts.find(p => p.id === productId);
        if (productData && productData.sizes && productData.sizes.length > 1) {
            let pillsHtml = '';
            productData.sizes.forEach(s => {
                const isSelectedSize = s.size === currentSize;
                pillsHtml += `
                    <button type="button" onclick="selectRowSize('${rowId}', ${productId}, '${s.size}', ${s.price})"
                        class="px-2 py-0.5 rounded-full text-[10px] transition-all cursor-pointer ${isSelectedSize ? 'font-bold bg-emerald-600 text-white shadow-2xs' : 'font-semibold bg-slate-100 text-slate-600 hover:bg-emerald-50 hover:text-emerald-700'}">
                        ${s.size}
                    </button>
                `;
            });
            sizePills.innerHTML = pillsHtml;
        } else {
            sizePills.innerHTML = '';
        }

        calculateTotals();
    }

    function selectRowSize(rowId, productId, sizeName, sizePrice) {
        const row = document.getElementById(rowId);
        if (!row) return;

        const select = row.querySelector('.product-select');
        const priceInput = row.querySelector('.price-input');
        const sizeInput = row.querySelector('.size-input');

        select.value = `${productId}:${sizeName}`;
        sizeInput.value = sizeName;
        priceInput.value = parseFloat(sizePrice).toFixed(2);
        delete priceInput.dataset.manualOverride;

        onProductChange(rowId);
    }

    function removeProductRow(rowId) {
        const container = document.getElementById('itemsContainer');
        const rows = container.querySelectorAll('[id^="item_row_"]');
        if (rows.length <= 1) {
            alert('A walk-in sale requires at least one product.');
            return;
        }
        const row = document.getElementById(rowId);
        if (row) {
            row.remove();
            calculateTotals();
        }
    }

    function calculateTotals() {
        const container = document.getElementById('itemsContainer');
        const rows = container.querySelectorAll('[id^="item_row_"]');

        let grandQty = 0;
        let grandTotal = 0.0;
        let hasValidProduct = false;
        let hasError = false;

        rows.forEach(row => {
            const select = row.querySelector('.product-select');
            const qtyInput = row.querySelector('.qty-input');
            const priceInput = row.querySelector('.price-input');
            const subtotalDisplay = row.querySelector('.subtotal-display');

            const selectedOption = select.options[select.selectedIndex];
            const isSelected = Boolean(selectedOption && selectedOption.value);
            const stock = isSelected ? parseInt(selectedOption.getAttribute('data-stock') || '0', 10) : 0;

            const qty = parseInt(qtyInput.value, 10) || 0;
            const price = parseFloat(priceInput.value) || 0.0;

            if (isSelected) {
                hasValidProduct = true;
            }

            if (isSelected && qty > stock) {
                qtyInput.classList.add('border-rose-400', 'bg-rose-50', 'text-rose-700');
                hasError = true;
            } else {
                qtyInput.classList.remove('border-rose-400', 'bg-rose-50', 'text-rose-700');
            }

            const lineTotal = isSelected ? Math.max(0, qty * price) : 0;
            subtotalDisplay.innerText = `₱${lineTotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

            if (isSelected) {
                grandQty += qty;
                grandTotal += lineTotal;
            }
        });

        document.getElementById('grandQty').innerText = `${grandQty} unit${grandQty === 1 ? '' : 's'}`;
        document.getElementById('grandTotal').innerText = `₱${grandTotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

        const submitBtn = document.getElementById('submitBtn');
        submitBtn.disabled = !hasValidProduct || grandQty <= 0 || grandTotal < 0 || hasError;
    }

    document.addEventListener('DOMContentLoaded', function() {
        syncWalkInPayStyles();
        addProductRow();
    });
</script>
@endsection
