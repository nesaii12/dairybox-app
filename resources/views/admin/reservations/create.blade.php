@extends('layouts.admin')

@section('title', 'New Reservation')
@section('page_title', 'New Reservation')

@section('content')
@php
    $manilaNow = \Carbon\Carbon::now(\App\Models\Reservation::STORE_TIMEZONE);
    $todayManila = $manilaNow->toDateString();
    $timeSlots = \App\Models\Reservation::availableTimeSlots();
    $minSameDayTime = \App\Models\Reservation::minSameDayTimeString($manilaNow);
    $defaultPickupDate = old('pickup_date', $earliestValidDate ?? $todayManila);
    $defaultPickupTime = old('pickup_time') ?: (\App\Models\Reservation::earliestAvailableSlotForDate($defaultPickupDate, $manilaNow) ?? '08:00');
    $oldItems = old('items');
    if (!is_array($oldItems) || count($oldItems) === 0) {
        $oldItems = [[
            'product_id' => old('product_id', ''),
            'size' => old('size', ''),
            'quantity' => old('quantity', 15),
            'unit_price' => old('unit_price', ''),
        ]];
    }
@endphp

<div class="max-w-4xl mx-auto space-y-6">
    <!-- Top Bar -->
    <div class="flex items-center justify-between">
        <a href="{{ route('admin.reservations.index') }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-slate-800 transition-colors">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Reservations</span>
        </a>
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-sky-50 text-sky-700 border border-sky-200 text-xs font-bold">
            <i class="bi bi-calendar-check"></i>
            <span>{{ $nextReservationCode }}</span>
        </span>
    </div>

    <!-- Main Form Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="p-6 border-b border-slate-100">
            <h2 class="text-xl font-extrabold text-slate-900 tracking-tight">New Reservation</h2>
            <p class="text-xs text-slate-500 mt-1">
                Select one or more products, set a valid schedule (8:00 AM – 5:00 PM), and record the required 50% downpayment.
            </p>
        </div>

        @if($errors->any())
            <div class="mx-6 mt-5 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
                <p class="font-bold">Please fix the following before saving:</p>
                <ul class="list-disc pl-5 space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('admin.reservations.store') }}" method="POST" id="reservationForm" class="p-6 space-y-6">
            @csrf
            <input type="hidden" name="reservation_code" value="{{ old('reservation_code', $nextReservationCode) }}">
            <input type="hidden" name="reservation_date" id="reservation_date" value="{{ old('reservation_date', $todayManila) }}">

            <!-- 1. Customer Details -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider">1. Customer Details</h3>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="customer_id" class="block text-xs font-semibold text-slate-600 mb-1">Registered Customer (Optional)</label>
                        <select name="customer_id" id="customer_id" onchange="fillRegisteredCustomer(this)"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                            <option value="">Walk-in / Manual Entry</option>
                            @foreach($customers as $c)
                                <option value="{{ $c->id }}"
                                        data-name="{{ $c->name }}"
                                        data-phone="{{ $c->phone ?? '' }}"
                                        {{ old('customer_id') == $c->id ? 'selected' : '' }}>
                                    {{ $c->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="customer_name" class="block text-xs font-semibold text-slate-600 mb-1">Customer Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="customer_name" id="customer_name" required value="{{ old('customer_name') }}"
                            placeholder="Full name"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>

                    <div>
                        <label for="contact_number" class="block text-xs font-semibold text-slate-600 mb-1">Contact Number <span class="text-rose-500">*</span></label>
                        <input type="text" name="contact_number" id="contact_number" required value="{{ old('contact_number') }}"
                            placeholder="09171234567" maxlength="11"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>
                </div>
            </div>

            <!-- 2. Choose Product (Multi-Product List) -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider">2. Choose Product</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Add one or more products. Minimum total reservation is 15 pieces.</p>
                    </div>
                    <button type="button" id="addProductRowBtn" onclick="addProductRow()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 transition cursor-pointer">
                        <i class="bi bi-plus-lg"></i>
                        <span>Add Product</span>
                    </button>
                </div>

                <!-- Header Labels (Desktop) -->
                <div class="hidden sm:grid sm:grid-cols-12 gap-3 px-1 text-[11px] font-bold text-slate-500">
                    <div class="sm:col-span-5">Product</div>
                    <div class="sm:col-span-2">Size</div>
                    <div class="sm:col-span-2">Quantity</div>
                    <div class="sm:col-span-2 text-right">Subtotal</div>
                    <div class="sm:col-span-1"></div>
                </div>

                <div id="productRowsContainer" class="space-y-2.5"></div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200/70 text-xs">
                    <span class="text-slate-600">Total Items: <strong id="totalPiecesDisplay" class="text-slate-900">0 pcs</strong></span>
                    <span class="text-slate-600">Products Subtotal: <strong id="itemsSubtotalDisplay" class="text-slate-900">₱0.00</strong></span>
                </div>

                <p id="quantityError" class="hidden text-xs font-semibold text-rose-600"></p>
                <div id="stockWarningMsg" class="hidden rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 text-xs font-semibold text-amber-800"></div>
            </div>

            <!-- 3. Schedule (Operating Hours: 8:00 AM - 5:00 PM) -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider">3. Reservation Schedule</h3>
                    <span class="text-[11px] font-semibold text-slate-500">Store Hours: 8:00 AM – 5:00 PM</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="pickup_date" class="block text-xs font-semibold text-slate-600 mb-1">Scheduled Date <span class="text-rose-500">*</span></label>
                        <input type="date" name="pickup_date" id="pickup_date" required
                            value="{{ $defaultPickupDate }}"
                            min="{{ $earliestValidDate ?? $todayManila }}"
                            onchange="syncAdminCreateTimeSlots()"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>

                    <div>
                        <label for="pickup_time" class="block text-xs font-semibold text-slate-600 mb-1">Scheduled Time <span class="text-rose-500">*</span></label>
                        <select name="pickup_time" id="pickup_time" required
                            onchange="recalculateReservation()"
                            class="w-full text-xs font-semibold rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                            @foreach($timeSlots as $slotValue => $slotLabel)
                                @php
                                    $isSlotUnavailable = $defaultPickupDate === $todayManila && ($isStoreClosedToday || $slotValue < $minSameDayTime);
                                @endphp
                                <option value="{{ $slotValue }}"
                                    data-base-label="{{ $slotLabel }}"
                                    {{ $isSlotUnavailable ? 'disabled' : '' }}
                                    {{ (!$isSlotUnavailable && $defaultPickupTime === $slotValue) ? 'selected' : '' }}>
                                    {{ $slotLabel }}{{ $isSlotUnavailable ? ' — Unavailable' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Automatic Invalid Schedule Alert -->
                <div id="scheduleErrorBanner" class="hidden rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-700 font-semibold flex items-start gap-2">
                    <i class="bi bi-exclamation-triangle-fill text-rose-600 mt-0.5 shrink-0"></i>
                    <span id="scheduleErrorText"></span>
                </div>
            </div>

            <!-- 4. Payment Summary (50% Downpayment Required) -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider">4. Payment Summary</h3>
                    <span class="text-[11px] font-semibold text-sky-700">50% downpayment required • 50% payable upon completion</span>
                </div>

                <!-- Clear 3-Box Payment Breakdown -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="bg-white rounded-xl border border-slate-200 p-4">
                        <span class="text-[11px] font-semibold text-slate-500 block">Total Amount</span>
                        <span id="total_amount_display" class="text-lg font-extrabold text-slate-900 block mt-1">₱0.00</span>
                    </div>

                    <div class="bg-white rounded-xl border border-sky-200 p-4">
                        <label for="down_payment" class="text-[11px] font-semibold text-sky-700 block">
                            Downpayment (50% Required) <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative mt-1">
                            <span class="absolute inset-y-0 left-0 pl-2.5 flex items-center text-xs font-bold text-slate-400">₱</span>
                            <input type="number" name="down_payment" id="down_payment" required step="0.01" min="0.01"
                                value="{{ old('down_payment', '') }}"
                                oninput="onDownPaymentInput()"
                                class="w-full pl-6 pr-2.5 py-1.5 text-sm font-extrabold text-slate-900 rounded-lg border-slate-200 bg-slate-50 focus:bg-white focus:border-sky-500 focus:ring-sky-500">
                        </div>
                        <span id="requiredDownpaymentHint" class="text-[11px] text-slate-500 block mt-1">Minimum 50%: ₱0.00</span>
                        <p id="downPaymentError" class="hidden mt-1 text-[11px] font-semibold text-rose-600"></p>
                    </div>

                    <div class="bg-white rounded-xl border border-emerald-200 p-4">
                        <span class="text-[11px] font-semibold text-emerald-700 block">Remaining Balance</span>
                        <span id="remaining_balance_display" class="text-lg font-extrabold text-emerald-700 block mt-1">₱0.00</span>
                        <span class="text-[11px] text-slate-500 block mt-0.5">Payable upon completion</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-1">
                    <div>
                        <label for="payment_status" class="block text-xs font-semibold text-slate-600 mb-1">Payment Status</label>
                        <select name="payment_status" id="payment_status" onchange="onPaymentStatusChange()"
                            class="w-full text-xs font-semibold rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                            <option value="Partially Paid" {{ old('payment_status', 'Partially Paid') === 'Partially Paid' ? 'selected' : '' }}>Partially Paid (50% Downpayment)</option>
                            <option value="Fully Paid" {{ old('payment_status') === 'Fully Paid' ? 'selected' : '' }}>Fully Paid (100%)</option>
                        </select>
                    </div>

                    <div>
                        <label for="status" class="block text-xs font-semibold text-slate-600 mb-1">Reservation Status</label>
                        <select name="status" id="status" onchange="recalculateReservation()"
                            class="w-full text-xs font-semibold rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                            <option value="Pending" {{ old('status', 'Pending') === 'Pending' ? 'selected' : '' }}>Pending</option>
                            <option value="Confirmed" {{ old('status') === 'Confirmed' ? 'selected' : '' }}>Confirmed</option>
                            <option value="Ready for Pickup" {{ old('status') === 'Ready for Pickup' ? 'selected' : '' }}>Ready for Pickup</option>
                        </select>
                    </div>

                    <div>
                        <label for="notes" class="block text-xs font-semibold text-slate-600 mb-1">Notes (Optional)</label>
                        <input type="text" name="notes" id="notes" value="{{ old('notes') }}"
                            placeholder="Special instructions"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>
                </div>
            </div>

            <!-- Footer Actions -->
            <div class="border-t border-slate-100 pt-5 flex items-center justify-end gap-2.5">
                <a href="{{ route('admin.reservations.index') }}" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-600 bg-white hover:bg-slate-50 border border-slate-200 transition">
                    Cancel
                </a>
                <button type="submit" id="saveReservationBtn"
                    class="inline-flex items-center gap-1.5 px-6 py-2.5 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="bi bi-check2-circle text-sm"></i>
                    <span>Save Reservation</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    const reservationProducts = @json($products);
    const initialRows = @json($oldItems);
    const todayDateStr = @json($todayManila);
    const currentManilaTimeStr = @json($manilaNow->format('H:i'));
    const hasInitialDownPayment = @json(old('down_payment') !== null && old('down_payment') !== '');

    let rowCounter = 0;
    let downPaymentManuallyEdited = hasInitialDownPayment;

    function formatPeso(amount) {
        return '₱' + Number(amount || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function computeReservableForPickup(product, pickupDate) {
        if (!product || product.is_expired || (product.non_expired_stock || 0) <= 0) {
            return 0;
        }
        const effectiveDate = pickupDate && pickupDate > todayDateStr ? pickupDate : todayDateStr;
        const batches = product.valid_batches || [];
        let eligibleBatchQty = 0;
        batches.forEach(b => {
            if (b.expiration_date && b.expiration_date >= effectiveDate) {
                eligibleBatchQty += parseInt(b.remaining_stock || 0, 10);
            }
        });

        const allocations = product.active_allocations || [];
        let allocatedForDateOrLater = 0;
        allocations.forEach(a => {
            if (a.pickup_date && a.pickup_date >= effectiveDate) {
                allocatedForDateOrLater += parseInt(a.allocated_quantity || 0, 10);
            }
        });

        const netEligible = Math.max(0, eligibleBatchQty - allocatedForDateOrLater);
        return Math.max(0, Math.min(parseInt(product.available_stock || 0, 10), netEligible));
    }

    function fillRegisteredCustomer(select) {
        const opt = select.options[select.selectedIndex];
        if (!opt || !opt.value) return;
        const nameInput = document.getElementById('customer_name');
        const phoneInput = document.getElementById('contact_number');
        if (opt.dataset.name) nameInput.value = opt.dataset.name;
        if (opt.dataset.phone) phoneInput.value = opt.dataset.phone;
    }

    function buildProductOptionsHtml(selectedProductId = '') {
        let html = '<option value="">-- Choose Product --</option>';
        reservationProducts.forEach(p => {
            const isSelected = String(p.id) === String(selectedProductId) ? 'selected' : '';
            html += `<option value="${p.id}" ${isSelected}>${escapeHtml(p.product_name)}</option>`;
        });
        return html;
    }

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    }

    function addProductRow(prefill = null) {
        const idx = rowCounter++;
        const container = document.getElementById('productRowsContainer');
        const row = document.createElement('div');
        row.className = 'product-item-row grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center bg-white border border-slate-200 rounded-xl p-3';
        row.dataset.rowIndex = idx;

        const qtyVal = prefill && prefill.quantity ? prefill.quantity : (container.children.length === 0 ? 15 : 1);

        row.innerHTML = `
            <div class="sm:col-span-5">
                <label class="sm:hidden block text-[11px] font-semibold text-slate-500 mb-1">Product</label>
                <select name="items[${idx}][product_id]" required onchange="onRowProductChange(this)"
                    class="row-product w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-3 focus:border-sky-500 focus:ring-sky-500">
                    ${buildProductOptionsHtml(prefill ? prefill.product_id : '')}
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="sm:hidden block text-[11px] font-semibold text-slate-500 mb-1">Size</label>
                <select name="items[${idx}][size]" onchange="onRowSizeChange(this)"
                    class="row-size w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-2.5 focus:border-sky-500 focus:ring-sky-500">
                    <option value="">Size</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="sm:hidden block text-[11px] font-semibold text-slate-500 mb-1">Quantity</label>
                <input type="number" name="items[${idx}][quantity]" required min="1" value="${qtyVal}"
                    oninput="recalculateReservation()"
                    class="row-qty w-full text-xs font-bold text-center rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-2.5 focus:border-sky-500 focus:ring-sky-500">
                <input type="hidden" name="items[${idx}][unit_price]" class="row-price" value="${prefill && prefill.unit_price ? prefill.unit_price : ''}">
            </div>
            <div class="sm:col-span-2 text-left sm:text-right">
                <span class="sm:hidden text-[11px] text-slate-500 mr-1">Subtotal:</span>
                <span class="row-subtotal text-xs font-extrabold text-slate-900">₱0.00</span>
                <span class="row-unit-label block text-[10px] text-slate-400"></span>
            </div>
            <div class="sm:col-span-1 flex justify-end">
                <button type="button" onclick="removeProductRow(this)" title="Remove product"
                    class="row-remove-btn p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer">
                    <i class="bi bi-trash3"></i>
                </button>
            </div>
        `;

        container.appendChild(row);
        if (prefill && prefill.product_id) {
            populateRowSizes(row, prefill.size, prefill.unit_price);
        }
        updateRemoveButtonsVisibility();
        recalculateReservation();
    }

    function removeProductRow(btn) {
        const container = document.getElementById('productRowsContainer');
        if (container.children.length <= 1) return;
        btn.closest('.product-item-row')?.remove();
        updateRemoveButtonsVisibility();
        recalculateReservation();
    }

    function updateRemoveButtonsVisibility() {
        const rows = document.querySelectorAll('.product-item-row');
        rows.forEach(row => {
            const btn = row.querySelector('.row-remove-btn');
            if (btn) btn.classList.toggle('invisible', rows.length <= 1);
        });
    }

    function populateRowSizes(row, preferredSize = '', preferredPrice = '') {
        const productId = parseInt(row.querySelector('.row-product').value || '0', 10);
        const product = reservationProducts.find(p => p.id === productId);
        const sizeSelect = row.querySelector('.row-size');
        const priceInput = row.querySelector('.row-price');

        sizeSelect.innerHTML = '';
        if (!product) {
            sizeSelect.innerHTML = '<option value="">Size</option>';
            priceInput.value = '';
            return;
        }

        const sizes = product.sizes && product.sizes.length ? product.sizes : [{ size: product.size || 'Medium', price: product.base_price }];
        const targetSize = preferredSize || product.size || sizes[0].size;
        sizes.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.size;
            opt.textContent = s.size;
            opt.dataset.price = s.price;
            if (s.size === targetSize) opt.selected = true;
            sizeSelect.appendChild(opt);
        });

        const selectedOpt = sizeSelect.options[sizeSelect.selectedIndex];
        const resolvedPrice = preferredPrice !== '' && preferredPrice !== null
            ? parseFloat(preferredPrice)
            : (selectedOpt ? parseFloat(selectedOpt.dataset.price || product.base_price) : product.base_price);
        priceInput.value = Number(resolvedPrice || 0).toFixed(2);
    }

    function onRowProductChange(select) {
        const row = select.closest('.product-item-row');
        populateRowSizes(row);
        recalculateReservation();
    }

    function onRowSizeChange(select) {
        const row = select.closest('.product-item-row');
        const opt = select.options[select.selectedIndex];
        if (opt && opt.dataset.price) {
            row.querySelector('.row-price').value = Number(opt.dataset.price).toFixed(2);
        }
        recalculateReservation();
    }

    function onDownPaymentInput() {
        downPaymentManuallyEdited = true;
        recalculateReservation(true);
    }

    function onPaymentStatusChange() {
        const payStatus = document.getElementById('payment_status').value;
        const dpInput = document.getElementById('down_payment');
        const total = computeCurrentTotal();
        if (payStatus === 'Fully Paid') {
            downPaymentManuallyEdited = true;
            dpInput.value = total.toFixed(2);
        } else {
            downPaymentManuallyEdited = false;
            dpInput.value = (Math.round(total * 50) / 100).toFixed(2);
        }
        recalculateReservation(false);
    }

    function computeCurrentTotal() {
        let total = 0;
        document.querySelectorAll('.product-item-row').forEach(row => {
            const pid = parseInt(row.querySelector('.row-product').value || '0', 10);
            const qty = Math.max(0, parseInt(row.querySelector('.row-qty').value || '0', 10));
            const price = Math.max(0, parseFloat(row.querySelector('.row-price').value || '0'));
            if (pid > 0 && qty > 0) {
                total = Math.round((total + (qty * price)) * 100) / 100;
            }
        });
        return total;
    }

    const minSameDayTimeStr = @json($minSameDayTime);
    const adminStoreClosedToday = @json((bool) $isStoreClosedToday);

    function syncAdminCreateTimeSlots() {
        const dateEl = document.getElementById('pickup_date');
        const timeEl = document.getElementById('pickup_time');
        if (!dateEl || !timeEl) return;

        const pickupDate = dateEl.value;
        const isToday = pickupDate === todayDateStr;
        let firstAvailable = null;

        Array.from(timeEl.options).forEach(opt => {
            const baseLabel = opt.dataset.baseLabel || opt.textContent.replace(' — Unavailable', '');
            const unavailable = !pickupDate || pickupDate < todayDateStr || (isToday && (adminStoreClosedToday || opt.value < minSameDayTimeStr));
            opt.disabled = unavailable;
            opt.textContent = unavailable ? `${baseLabel} — Unavailable` : baseLabel;
            if (!unavailable && !firstAvailable) {
                firstAvailable = opt;
            }
        });

        const currentOpt = timeEl.options[timeEl.selectedIndex];
        if ((!currentOpt || currentOpt.disabled) && firstAvailable) {
            timeEl.value = firstAvailable.value;
        }
        recalculateReservation();
    }

    function validateScheduleInputs() {
        const pickupDate = document.getElementById('pickup_date').value;
        const timeEl = document.getElementById('pickup_time');
        const pickupTime = timeEl.value;
        const selectedOpt = timeEl.selectedIndex >= 0 ? timeEl.options[timeEl.selectedIndex] : null;
        const banner = document.getElementById('scheduleErrorBanner');
        const textEl = document.getElementById('scheduleErrorText');
        let error = '';

        if (!pickupDate) {
            error = 'Invalid reservation: please select a scheduled date.';
        } else if (pickupDate < todayDateStr) {
            error = 'Invalid reservation: you cannot reserve for a past date.';
        } else if (pickupDate === todayDateStr && adminStoreClosedToday) {
            error = 'No available slots left for today (requires 30 minutes preparation time before 5:00 PM).';
        } else if (!pickupTime || (selectedOpt && selectedOpt.disabled)) {
            error = 'Please select an available time slot (requires at least 30 minutes preparation time).';
        } else if (pickupTime < '08:00' || pickupTime > '17:00') {
            error = 'Invalid reservation: selected time is outside store operating hours (8:00 AM – 5:00 PM).';
        } else if (pickupDate === todayDateStr && pickupTime < minSameDayTimeStr) {
            error = 'Invalid reservation: requires at least 30 minutes preparation time.';
        }

        if (error) {
            textEl.textContent = error;
            banner.classList.remove('hidden');
            return false;
        }
        textEl.textContent = '';
        banner.classList.add('hidden');
        return true;
    }

    function recalculateReservation(fromManualDownPayment = false) {
        let totalPieces = 0;
        let grandTotal = 0;
        let hasSelectedProduct = false;
        let qtyByProduct = {};

        document.querySelectorAll('.product-item-row').forEach(row => {
            const pid = parseInt(row.querySelector('.row-product').value || '0', 10);
            const qty = Math.max(0, parseInt(row.querySelector('.row-qty').value || '0', 10));
            const price = Math.max(0, parseFloat(row.querySelector('.row-price').value || '0'));
            const sub = pid > 0 ? Math.round(qty * price * 100) / 100 : 0;

            row.querySelector('.row-subtotal').textContent = formatPeso(sub);
            row.querySelector('.row-unit-label').textContent = pid > 0 ? `${formatPeso(price)} / pc` : '';

            if (pid > 0) {
                hasSelectedProduct = true;
                totalPieces += qty;
                grandTotal = Math.round((grandTotal + sub) * 100) / 100;
                qtyByProduct[pid] = (qtyByProduct[pid] || 0) + qty;
            }
        });

        document.getElementById('totalPiecesDisplay').textContent = `${totalPieces} pcs`;
        document.getElementById('itemsSubtotalDisplay').textContent = formatPeso(grandTotal);
        document.getElementById('total_amount_display').textContent = formatPeso(grandTotal);

        const required50 = Math.round(grandTotal * 50) / 100;
        document.getElementById('requiredDownpaymentHint').textContent = `Minimum 50%: ${formatPeso(required50)}`;

        const dpInput = document.getElementById('down_payment');
        const paySelect = document.getElementById('payment_status');

        if (!downPaymentManuallyEdited) {
            dpInput.value = grandTotal > 0
                ? (paySelect.value === 'Fully Paid' ? grandTotal.toFixed(2) : required50.toFixed(2))
                : '';
        }

        const dpVal = dpInput.value === '' ? 0 : parseFloat(dpInput.value);
        const remaining = Math.max(0, Math.round((grandTotal - (isNaN(dpVal) ? 0 : dpVal)) * 100) / 100);
        document.getElementById('remaining_balance_display').textContent = formatPeso(remaining);

        if (fromManualDownPayment && grandTotal > 0 && !isNaN(dpVal)) {
            paySelect.value = dpVal >= grandTotal ? 'Fully Paid' : 'Partially Paid';
        }

        let hasBlockingError = !hasSelectedProduct;

        // Validate minimum total quantity (15 pieces)
        const qtyErrorEl = document.getElementById('quantityError');
        if (hasSelectedProduct && totalPieces < 15) {
            qtyErrorEl.textContent = 'Minimum reservation is 15 pieces of products.';
            qtyErrorEl.classList.remove('hidden');
            hasBlockingError = true;
        } else {
            qtyErrorEl.textContent = '';
            qtyErrorEl.classList.add('hidden');
        }

        // Non-blocking restock advisory per distinct product (never blocks reservation submission)
        const pickupDate = document.getElementById('pickup_date').value;
        const stockWarningEl = document.getElementById('stockWarningMsg');
        const warnings = [];
        Object.keys(qtyByProduct).forEach(pidStr => {
            const product = reservationProducts.find(p => p.id === parseInt(pidStr, 10));
            if (!product) return;
            const reqQty = qtyByProduct[pidStr];
            const reservable = computeReservableForPickup(product, pickupDate);
            if (product.is_expired || (product.non_expired_stock || 0) <= 0 || reservable <= 0) {
                warnings.push(`Out of stock: ${product.product_name} requires restocking (${reqQty} pcs needed before ${pickupDate || 'reservation date'}).`);
            } else if (reqQty > reservable) {
                warnings.push(`Low stock: ${product.product_name} has ${reservable} pc(s) available for ${pickupDate || 'this date'} (${reqQty} pcs requested — restock +${reqQty - reservable} pcs).`);
            }
        });

        if (warnings.length > 0) {
            stockWarningEl.textContent = warnings.join(' ');
            stockWarningEl.classList.remove('hidden');
        } else {
            stockWarningEl.textContent = '';
            stockWarningEl.classList.add('hidden');
        }

        // Validate schedule (past date / outside 8:00 AM - 5:00 PM)
        if (!validateScheduleInputs()) {
            hasBlockingError = true;
        }

        // Validate 50% downpayment
        const dpErrorEl = document.getElementById('downPaymentError');
        let dpError = '';
        if (grandTotal > 0) {
            if (isNaN(dpVal) || dpVal + 0.001 < required50) {
                dpError = `A 50% downpayment (${formatPeso(required50)}) is required.`;
                hasBlockingError = true;
            } else if (dpVal > grandTotal + 0.001) {
                dpError = `Downpayment cannot exceed ${formatPeso(grandTotal)}.`;
                hasBlockingError = true;
            }
        }

        if (dpError) {
            dpErrorEl.textContent = dpError;
            dpErrorEl.classList.remove('hidden');
        } else {
            dpErrorEl.textContent = '';
            dpErrorEl.classList.add('hidden');
        }

        const saveBtn = document.getElementById('saveReservationBtn');
        if (saveBtn) {
            saveBtn.disabled = hasBlockingError;
        }

        return !hasBlockingError;
    }

    document.addEventListener('DOMContentLoaded', () => {
        initialRows.forEach(r => addProductRow(r));
        syncAdminCreateTimeSlots();
        document.getElementById('reservationForm')?.addEventListener('submit', (e) => {
            if (!recalculateReservation(false)) {
                e.preventDefault();
            }
        });
    });
</script>
@endsection
