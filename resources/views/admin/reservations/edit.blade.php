@extends('layouts.admin')

@section('title', 'Edit Reservation ' . $reservation->reservation_code)
@section('page_title', 'Edit Reservation')

@section('content')
@php
    $manilaNow = \Carbon\Carbon::now(\App\Models\Reservation::STORE_TIMEZONE);
    $todayManila = $manilaNow->toDateString();
    $timeSlots = \App\Models\Reservation::availableTimeSlots();
    $minSameDayTime = \App\Models\Reservation::minSameDayTimeString($manilaNow);
    $editPickupDate = old('pickup_date', $reservation->pickup_date->toDateString());
    $existingItems = old('items');
    if (!is_array($existingItems) || count($existingItems) === 0) {
        $existingItems = collect($reservation->lineItems())->map(fn ($item) => [
            'product_id' => $item['product_id'],
            'size' => $item['size'],
            'quantity' => $item['quantity'],
            'unit_price' => number_format((float) $item['unit_price'], 2, '.', ''),
        ])->values()->all();
    }
    $currentPickupTime = old('pickup_time', $reservation->pickup_time ?? (\App\Models\Reservation::earliestAvailableSlotForDate($editPickupDate, $manilaNow) ?? '08:00'));
    if ($currentPickupTime && !array_key_exists($currentPickupTime, $timeSlots)) {
        try {
            $timeSlots[$currentPickupTime] = \Carbon\Carbon::parse($currentPickupTime, \App\Models\Reservation::STORE_TIMEZONE)->format('g:i A');
            ksort($timeSlots);
        } catch (\Throwable $e) {
            // keep default slots
        }
    }
@endphp

<div class="max-w-4xl mx-auto space-y-6">
    <!-- Top Bar -->
    <div class="flex items-center justify-between">
        <a href="{{ route('admin.reservations.show', $reservation->id) }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-slate-800 transition-colors">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Reservation Details</span>
        </a>
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-sky-50 text-sky-700 border border-sky-200 text-xs font-bold">
            <i class="bi bi-pencil-square"></i>
            <span>{{ $reservation->reservation_code }}</span>
        </span>
    </div>

    <!-- Main Form Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="p-6 border-b border-slate-100">
            <h2 class="text-xl font-extrabold text-slate-900 tracking-tight">Edit Reservation {{ $reservation->reservation_code }}</h2>
            <p class="text-xs text-slate-500 mt-1">
                Update products, schedule (8:00 AM – 5:00 PM), payment, or reservation status.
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

        <form action="{{ route('admin.reservations.update', $reservation->id) }}" method="POST" id="editReservationForm" class="p-6 space-y-6">
            @csrf
            @method('PUT')
            <input type="hidden" name="reservation_date" id="reservation_date" value="{{ old('reservation_date', $reservation->reservation_date->toDateString()) }}">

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
                                        {{ old('customer_id', $reservation->customer_id) == $c->id ? 'selected' : '' }}>
                                    {{ $c->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="customer_name" class="block text-xs font-semibold text-slate-600 mb-1">Customer Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="customer_name" id="customer_name" required value="{{ old('customer_name', $reservation->customer_name) }}"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>

                    <div>
                        <label for="contact_number" class="block text-xs font-semibold text-slate-600 mb-1">Contact Number <span class="text-rose-500">*</span></label>
                        <input type="text" name="contact_number" id="contact_number" required value="{{ old('contact_number', $reservation->contact_number) }}"
                            maxlength="11"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>
                </div>
            </div>

            <!-- 2. Choose Product (Multi-Product List) -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider">2. Choose Product</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Add or update products. Minimum total reservation is 15 pieces.</p>
                    </div>
                    <button type="button" onclick="addEditProductRow()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 transition cursor-pointer">
                        <i class="bi bi-plus-lg"></i>
                        <span>Add Product</span>
                    </button>
                </div>

                <div class="hidden sm:grid sm:grid-cols-12 gap-3 px-1 text-[11px] font-bold text-slate-500">
                    <div class="sm:col-span-5">Product</div>
                    <div class="sm:col-span-2">Size</div>
                    <div class="sm:col-span-2">Quantity</div>
                    <div class="sm:col-span-2 text-right">Subtotal</div>
                    <div class="sm:col-span-1"></div>
                </div>

                <div id="editProductRowsContainer" class="space-y-2.5"></div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200/70 text-xs">
                    <span class="text-slate-600">Total Items: <strong id="editTotalPiecesDisplay" class="text-slate-900">0 pcs</strong></span>
                    <span class="text-slate-600">Products Subtotal: <strong id="editItemsSubtotalDisplay" class="text-slate-900">₱0.00</strong></span>
                </div>

                <p id="editQuantityError" class="hidden text-xs font-semibold text-rose-600"></p>
                <div id="editStockWarningMsg" class="hidden rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 text-xs font-semibold text-amber-800"></div>
            </div>

            <!-- 3. Reservation Schedule -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider">3. Reservation Schedule</h3>
                    <span class="text-[11px] font-semibold text-slate-500">Store Hours: 8:00 AM – 5:00 PM</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="pickup_date" class="block text-xs font-semibold text-slate-600 mb-1">Scheduled Date <span class="text-rose-500">*</span></label>
                        <input type="date" name="pickup_date" id="pickup_date" required
                            value="{{ $editPickupDate }}"
                            min="{{ $earliestValidDate ?? $todayManila }}"
                            onchange="syncAdminEditTimeSlots()"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>

                    <div>
                        <label for="pickup_time" class="block text-xs font-semibold text-slate-600 mb-1">Scheduled Time <span class="text-rose-500">*</span></label>
                        <select name="pickup_time" id="pickup_time" required
                            onchange="recalculateEdit(false)"
                            class="w-full text-xs font-semibold rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                            @foreach($timeSlots as $slotValue => $slotLabel)
                                @php
                                    $isSlotUnavailable = $editPickupDate === $todayManila && ($isStoreClosedToday || $slotValue < $minSameDayTime);
                                @endphp
                                <option value="{{ $slotValue }}"
                                    data-base-label="{{ $slotLabel }}"
                                    {{ $isSlotUnavailable ? 'disabled' : '' }}
                                    {{ (!$isSlotUnavailable && $currentPickupTime === $slotValue) ? 'selected' : '' }}>
                                    {{ $slotLabel }}{{ $isSlotUnavailable ? ' — Unavailable' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div id="editScheduleErrorBanner" class="hidden rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-700 font-semibold flex items-start gap-2">
                    <i class="bi bi-exclamation-triangle-fill text-rose-600 mt-0.5 shrink-0"></i>
                    <span id="editScheduleErrorText"></span>
                </div>
            </div>

            <!-- 4. Payment Summary & Status -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider">4. Payment Summary</h3>
                    <span class="text-[11px] font-semibold text-sky-700">50% downpayment required • 50% payable upon completion</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="bg-white rounded-xl border border-slate-200 p-4">
                        <span class="text-[11px] font-semibold text-slate-500 block">Total Amount</span>
                        <span id="total_amount_display" class="text-lg font-extrabold text-slate-900 block mt-1">₱{{ number_format((float) $reservation->total_amount, 2) }}</span>
                    </div>

                    <div class="bg-white rounded-xl border border-sky-200 p-4">
                        <label for="down_payment" class="text-[11px] font-semibold text-sky-700 block">
                            Downpayment (50% Required) <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative mt-1">
                            <span class="absolute inset-y-0 left-0 pl-2.5 flex items-center text-xs font-bold text-slate-400">₱</span>
                            <input type="number" name="down_payment" id="down_payment" required step="0.01" min="0.01"
                                value="{{ old('down_payment', (float) $reservation->down_payment > 0 ? number_format((float) $reservation->down_payment, 2, '.', '') : '') }}"
                                oninput="recalculateEdit(true)"
                                class="w-full pl-6 pr-2.5 py-1.5 text-sm font-extrabold text-slate-900 rounded-lg border-slate-200 bg-slate-50 focus:bg-white focus:border-sky-500 focus:ring-sky-500">
                        </div>
                        <span id="editRequiredDownpaymentHint" class="text-[11px] text-slate-500 block mt-1">Minimum 50%: ₱0.00</span>
                        <p id="editDownPaymentError" class="hidden mt-1 text-[11px] font-semibold text-rose-600"></p>
                    </div>

                    <div class="bg-white rounded-xl border border-emerald-200 p-4">
                        <span class="text-[11px] font-semibold text-emerald-700 block">Remaining Balance</span>
                        <span id="remaining_balance_display" class="text-lg font-extrabold text-emerald-700 block mt-1">₱{{ number_format((float) $reservation->remaining_balance, 2) }}</span>
                        <span class="text-[11px] text-slate-500 block mt-0.5">Payable upon completion</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-1">
                    <div>
                        <label for="payment_status" class="block text-xs font-semibold text-slate-600 mb-1">Payment Status</label>
                        <select name="payment_status" id="payment_status" onchange="onEditPaymentStatusChange()"
                            class="w-full text-xs font-semibold rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                            <option value="Partially Paid" {{ old('payment_status', $reservation->payment_status) === 'Partially Paid' ? 'selected' : '' }}>Partially Paid</option>
                            <option value="Fully Paid" {{ old('payment_status', $reservation->payment_status) === 'Fully Paid' ? 'selected' : '' }}>Fully Paid</option>
                        </select>
                    </div>

                    <div>
                        <label for="status" class="block text-xs font-semibold text-slate-600 mb-1">Reservation Status</label>
                        <select name="status" id="status" onchange="recalculateEdit(false)"
                            class="w-full text-xs font-semibold rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                            @foreach(\App\Models\Reservation::STATUSES as $st)
                                <option value="{{ $st }}" {{ old('status', $reservation->status) === $st ? 'selected' : '' }}>{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="notes" class="block text-xs font-semibold text-slate-600 mb-1">Notes (Optional)</label>
                        <input type="text" name="notes" id="notes" value="{{ old('notes', $reservation->display_notes) }}"
                            placeholder="Special instructions"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>
                </div>

                <!-- Conditional Cancellation Policy Panel (shown when Status = Cancelled) -->
                <div id="editCancellationPolicyBox" class="hidden rounded-xl border border-rose-200 bg-rose-50/50 p-4 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-rose-800 flex items-center gap-1.5">
                            <i class="bi bi-x-circle-fill text-rose-600"></i>
                            <span>Cancellation &amp; Refund Policy Details</span>
                        </span>
                        <span id="editCancelPreviewBadge" class="text-[11px] font-bold text-rose-700"></span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="cancellation_initiated_by" class="block text-[11px] font-bold text-slate-700 mb-1">Cancellation Initiated By</label>
                            <select name="cancellation_initiated_by" id="cancellation_initiated_by" onchange="recalculateEdit(false)"
                                class="w-full text-xs font-semibold rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                                <option value="customer" {{ old('cancellation_initiated_by', 'customer') === 'customer' ? 'selected' : '' }}>Customer-Initiated</option>
                                <option value="business" {{ old('cancellation_initiated_by') === 'business' ? 'selected' : '' }}>Business-Initiated (Unable to Fulfill — 100% Refund)</option>
                            </select>
                        </div>

                        <div>
                            <label for="cancellation_reason" class="block text-[11px] font-bold text-slate-700 mb-1">Cancellation Reason</label>
                            <input type="text" name="cancellation_reason" id="cancellation_reason" value="{{ old('cancellation_reason', $reservation->cancellation_reason) }}"
                                maxlength="255" placeholder="Optional cancellation reason"
                                class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-xs bg-white rounded-xl border border-rose-100 p-3">
                        <div>
                            <span class="text-[10px] font-bold uppercase text-slate-400 block">Applied Fee</span>
                            <span id="editCancelFeeAmount" class="font-bold text-rose-600">₱0.00</span>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold uppercase text-slate-400 block">Refund Amount (Pending)</span>
                            <span id="editCancelRefundAmount" class="font-black text-emerald-700">₱0.00</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer Actions -->
            <div class="border-t border-slate-100 pt-5 flex items-center justify-end gap-2.5">
                <a href="{{ route('admin.reservations.show', $reservation->id) }}" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-600 bg-white hover:bg-slate-50 border border-slate-200 transition">
                    Cancel
                </a>
                <button type="submit" id="updateReservationBtn"
                    class="inline-flex items-center gap-1.5 px-6 py-2.5 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="bi bi-check2-circle text-sm"></i>
                    <span>Save Changes</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    const editProducts = @json($products);
    const editInitialRows = @json($existingItems);
    const editAllocatedByProduct = @json(
        collect($reservation->lineItems())->groupBy('product_id')->map(fn ($g) => $g->sum('allocated_quantity'))->all()
    );
    const editTodayDateStr = @json($todayManila);
    const editCurrentManilaTimeStr = @json($manilaNow->format('H:i'));
    const editCancellationPolicy = @json($cancellationPolicy);

    let editRowCounter = 0;

    function formatPeso(amount) {
        return '₱' + Number(amount || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    }

    function fillRegisteredCustomer(select) {
        const opt = select.options[select.selectedIndex];
        if (!opt || !opt.value) return;
        if (opt.dataset.name) document.getElementById('customer_name').value = opt.dataset.name;
        if (opt.dataset.phone) document.getElementById('contact_number').value = opt.dataset.phone;
    }

    function computeEditReservable(product, pickupDate) {
        if (!product || product.is_expired || (product.non_expired_stock || 0) <= 0) {
            return 0;
        }
        const effectiveDate = pickupDate && pickupDate > editTodayDateStr ? pickupDate : editTodayDateStr;
        let eligibleBatchQty = 0;
        (product.valid_batches || []).forEach(b => {
            if (b.expiration_date && b.expiration_date >= effectiveDate) {
                eligibleBatchQty += parseInt(b.remaining_stock || 0, 10);
            }
        });

        let allocatedForDateOrLater = 0;
        (product.active_allocations || []).forEach(a => {
            if (a.pickup_date && a.pickup_date >= effectiveDate) {
                allocatedForDateOrLater += parseInt(a.allocated_quantity || 0, 10);
            }
        });

        const heldByThis = parseInt(editAllocatedByProduct[product.id] || 0, 10);
        const availableWithHeld = parseInt(product.available_stock || 0, 10) + heldByThis;
        const netEligible = Math.max(0, eligibleBatchQty - allocatedForDateOrLater);

        return Math.max(0, Math.min(availableWithHeld, netEligible));
    }

    function buildEditProductOptionsHtml(selectedProductId = '') {
        let html = '<option value="">-- Choose Product --</option>';
        editProducts.forEach(p => {
            const isSelected = String(p.id) === String(selectedProductId);
            html += `<option value="${p.id}" ${isSelected ? 'selected' : ''}>${escapeHtml(p.product_name)}</option>`;
        });
        return html;
    }

    function addEditProductRow(prefill = null) {
        const idx = editRowCounter++;
        const container = document.getElementById('editProductRowsContainer');
        const row = document.createElement('div');
        row.className = 'edit-product-row grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center bg-white border border-slate-200 rounded-xl p-3';

        const qtyVal = prefill && prefill.quantity ? prefill.quantity : 1;

        row.innerHTML = `
            <div class="sm:col-span-5">
                <label class="sm:hidden block text-[11px] font-semibold text-slate-500 mb-1">Product</label>
                <select name="items[${idx}][product_id]" required onchange="onEditRowProductChange(this)"
                    class="row-product w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-3 focus:border-sky-500 focus:ring-sky-500">
                    ${buildEditProductOptionsHtml(prefill ? prefill.product_id : '')}
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="sm:hidden block text-[11px] font-semibold text-slate-500 mb-1">Size</label>
                <select name="items[${idx}][size]" onchange="onEditRowSizeChange(this)"
                    class="row-size w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-2.5 focus:border-sky-500 focus:ring-sky-500">
                    <option value="">Size</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="sm:hidden block text-[11px] font-semibold text-slate-500 mb-1">Quantity</label>
                <input type="number" name="items[${idx}][quantity]" required min="1" value="${qtyVal}"
                    oninput="recalculateEdit(false)"
                    class="row-qty w-full text-xs font-bold text-center rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-2.5 focus:border-sky-500 focus:ring-sky-500">
                <input type="hidden" name="items[${idx}][unit_price]" class="row-price" value="${prefill && prefill.unit_price ? prefill.unit_price : ''}">
            </div>
            <div class="sm:col-span-2 text-left sm:text-right">
                <span class="sm:hidden text-[11px] text-slate-500 mr-1">Subtotal:</span>
                <span class="row-subtotal text-xs font-extrabold text-slate-900">₱0.00</span>
                <span class="row-unit-label block text-[10px] text-slate-400"></span>
            </div>
            <div class="sm:col-span-1 flex justify-end">
                <button type="button" onclick="removeEditProductRow(this)" title="Remove product"
                    class="row-remove-btn p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer">
                    <i class="bi bi-trash3"></i>
                </button>
            </div>
        `;

        container.appendChild(row);
        if (prefill && prefill.product_id) {
            populateEditRowSizes(row, prefill.size, prefill.unit_price);
        }
        updateEditRemoveVisibility();
        recalculateEdit(false);
    }

    function removeEditProductRow(btn) {
        const container = document.getElementById('editProductRowsContainer');
        if (container.children.length <= 1) return;
        btn.closest('.edit-product-row')?.remove();
        updateEditRemoveVisibility();
        recalculateEdit(false);
    }

    function updateEditRemoveVisibility() {
        const rows = document.querySelectorAll('.edit-product-row');
        rows.forEach(r => {
            const btn = r.querySelector('.row-remove-btn');
            if (btn) btn.classList.toggle('invisible', rows.length <= 1);
        });
    }

    function populateEditRowSizes(row, preferredSize = '', preferredPrice = '') {
        const pid = parseInt(row.querySelector('.row-product').value || '0', 10);
        const product = editProducts.find(p => p.id === pid);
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

    function onEditRowProductChange(select) {
        populateEditRowSizes(select.closest('.edit-product-row'));
        recalculateEdit(false);
    }

    function onEditRowSizeChange(select) {
        const row = select.closest('.edit-product-row');
        const opt = select.options[select.selectedIndex];
        if (opt && opt.dataset.price) {
            row.querySelector('.row-price').value = Number(opt.dataset.price).toFixed(2);
        }
        recalculateEdit(false);
    }

    function onEditPaymentStatusChange() {
        const payStatus = document.getElementById('payment_status').value;
        const dpInput = document.getElementById('down_payment');
        let total = 0;
        document.querySelectorAll('.edit-product-row').forEach(r => {
            const pid = parseInt(r.querySelector('.row-product').value || '0', 10);
            const qty = Math.max(0, parseInt(r.querySelector('.row-qty').value || '0', 10));
            const price = Math.max(0, parseFloat(r.querySelector('.row-price').value || '0'));
            if (pid > 0) total = Math.round((total + qty * price) * 100) / 100;
        });

        if (payStatus === 'Fully Paid') {
            dpInput.value = total.toFixed(2);
        } else {
            dpInput.value = (Math.round(total * 50) / 100).toFixed(2);
        }
        recalculateEdit(false);
    }

    function recalculateEdit(fromManualDownPayment = false) {
        const statusVal = document.getElementById('status').value;
        const isCancelling = statusVal === 'Cancelled';
        const isCompleting = statusVal === 'Completed';

        let totalPieces = 0;
        let grandTotal = 0;
        let hasProduct = false;
        let qtyByProduct = {};

        document.querySelectorAll('.edit-product-row').forEach(row => {
            const pid = parseInt(row.querySelector('.row-product').value || '0', 10);
            const qty = Math.max(0, parseInt(row.querySelector('.row-qty').value || '0', 10));
            const price = Math.max(0, parseFloat(row.querySelector('.row-price').value || '0'));
            const sub = pid > 0 ? Math.round(qty * price * 100) / 100 : 0;

            row.querySelector('.row-subtotal').textContent = formatPeso(sub);
            row.querySelector('.row-unit-label').textContent = pid > 0 ? `${formatPeso(price)} / pc` : '';

            if (pid > 0) {
                hasProduct = true;
                totalPieces += qty;
                grandTotal = Math.round((grandTotal + sub) * 100) / 100;
                qtyByProduct[pid] = (qtyByProduct[pid] || 0) + qty;
            }
        });

        document.getElementById('editTotalPiecesDisplay').textContent = `${totalPieces} pcs`;
        document.getElementById('editItemsSubtotalDisplay').textContent = formatPeso(grandTotal);
        document.getElementById('total_amount_display').textContent = formatPeso(grandTotal);

        const required50 = Math.round(grandTotal * 50) / 100;
        document.getElementById('editRequiredDownpaymentHint').textContent = `Minimum 50%: ${formatPeso(required50)}`;

        const dpInput = document.getElementById('down_payment');
        const dpVal = dpInput.value === '' ? 0 : parseFloat(dpInput.value);
        const remaining = Math.max(0, Math.round((grandTotal - (isNaN(dpVal) ? 0 : dpVal)) * 100) / 100);
        document.getElementById('remaining_balance_display').textContent = formatPeso(remaining);

        if (fromManualDownPayment && grandTotal > 0 && !isNaN(dpVal)) {
            document.getElementById('payment_status').value = dpVal >= grandTotal ? 'Fully Paid' : 'Partially Paid';
        }

        let hasBlockingError = !hasProduct;

        // Quantity check
        const qtyErrorEl = document.getElementById('editQuantityError');
        if (!isCancelling && hasProduct && totalPieces < 15) {
            qtyErrorEl.textContent = 'Minimum reservation is 15 pieces of products.';
            qtyErrorEl.classList.remove('hidden');
            hasBlockingError = true;
        } else {
            qtyErrorEl.textContent = '';
            qtyErrorEl.classList.add('hidden');
        }

        // Non-blocking restock advisory (never rejects saving a reservation due to insufficient stock)
        const pickupDate = document.getElementById('pickup_date').value;
        const stockWarningEl = document.getElementById('editStockWarningMsg');
        const warnings = [];
        if (!isCancelling) {
            Object.keys(qtyByProduct).forEach(pidStr => {
                const product = editProducts.find(p => p.id === parseInt(pidStr, 10));
                if (!product) return;
                const reqQty = qtyByProduct[pidStr];
                const reservable = computeEditReservable(product, pickupDate);
                if (product.is_expired || (product.non_expired_stock || 0) <= 0 || reservable <= 0) {
                    warnings.push(`Out of stock: ${product.product_name} requires restocking (${reqQty} pcs needed before ${pickupDate || 'reservation date'}).`);
                } else if (reqQty > reservable) {
                    warnings.push(`Low stock: ${product.product_name} has ${reservable} pc(s) available for ${pickupDate || 'this date'} (${reqQty} pcs requested — restock +${reqQty - reservable} pcs).`);
                }
            });
        }
        if (warnings.length > 0) {
            stockWarningEl.textContent = warnings.join(' ');
            stockWarningEl.classList.remove('hidden');
        } else {
            stockWarningEl.textContent = '';
            stockWarningEl.classList.add('hidden');
        }

        // Schedule check (only for active Pending / Confirmed / Ready statuses)
        const timeEl = document.getElementById('pickup_time');
        const pickupTime = timeEl.value;
        const selectedOpt = timeEl.selectedIndex >= 0 ? timeEl.options[timeEl.selectedIndex] : null;
        const schedBanner = document.getElementById('editScheduleErrorBanner');
        const schedText = document.getElementById('editScheduleErrorText');
        let schedErr = '';
        if (!isCancelling && !isCompleting) {
            if (!pickupDate || pickupDate < editTodayDateStr) {
                schedErr = 'Invalid reservation: you cannot reserve for a past date.';
            } else if (pickupDate === editTodayDateStr && editAdminStoreClosedToday) {
                schedErr = 'No available slots left for today (requires 30 minutes preparation time before 5:00 PM).';
            } else if (!pickupTime || (selectedOpt && selectedOpt.disabled)) {
                schedErr = 'Please select an available time slot (requires at least 30 minutes preparation time).';
            } else if (pickupTime < '08:00' || pickupTime > '17:00') {
                schedErr = 'Invalid reservation: selected time is outside store operating hours (8:00 AM – 5:00 PM).';
            } else if (pickupDate === editTodayDateStr && pickupTime < editMinSameDayTimeStr) {
                schedErr = 'Invalid reservation: requires at least 30 minutes preparation time.';
            }
        }
        if (schedErr) {
            schedText.textContent = schedErr;
            schedBanner.classList.remove('hidden');
            hasBlockingError = true;
        } else {
            schedText.textContent = '';
            schedBanner.classList.add('hidden');
        }

        // 50% Downpayment check
        const dpErrorEl = document.getElementById('editDownPaymentError');
        let dpError = '';
        if (!isCancelling && grandTotal > 0) {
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

        // Cancellation preview box
        const cancelBox = document.getElementById('editCancellationPolicyBox');
        if (isCancelling) {
            cancelBox.classList.remove('hidden');
            const initiator = document.getElementById('cancellation_initiated_by').value;
            const feePct = (initiator === 'business' || !editCancellationPolicy.enabled)
                ? 0
                : Number(editCancellationPolicy.fee_percentage || 0);
            const feeAmt = Math.round(Math.max(0, dpVal) * (feePct / 100) * 100) / 100;
            const refundAmt = Math.max(0, Math.round((Math.max(0, dpVal) - feeAmt) * 100) / 100);
            document.getElementById('editCancelFeeAmount').textContent = formatPeso(feeAmt);
            document.getElementById('editCancelRefundAmount').textContent = formatPeso(refundAmt);
            document.getElementById('editCancelPreviewBadge').textContent = feePct > 0 ? `${feePct}% Fee Applied` : 'Full Refund (0% Fee)';
        } else {
            cancelBox.classList.add('hidden');
        }

        const updateBtn = document.getElementById('updateReservationBtn');
        if (updateBtn) {
            updateBtn.disabled = hasBlockingError;
        }

        return !hasBlockingError;
    }

    const editMinSameDayTimeStr = @json($minSameDayTime);
    const editAdminStoreClosedToday = @json((bool) $isStoreClosedToday);

    function syncAdminEditTimeSlots() {
        const dateEl = document.getElementById('pickup_date');
        const timeEl = document.getElementById('pickup_time');
        if (!dateEl || !timeEl) return;

        const pickupDate = dateEl.value;
        const isToday = pickupDate === editTodayDateStr;
        let firstAvailable = null;

        Array.from(timeEl.options).forEach(opt => {
            const baseLabel = opt.dataset.baseLabel || opt.textContent.replace(' — Unavailable', '');
            const unavailable = !pickupDate || pickupDate < editTodayDateStr || (isToday && (editAdminStoreClosedToday || opt.value < editMinSameDayTimeStr));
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
        recalculateEdit(false);
    }

    document.addEventListener('DOMContentLoaded', () => {
        editInitialRows.forEach(r => addEditProductRow(r));
        syncAdminEditTimeSlots();
        document.getElementById('editReservationForm')?.addEventListener('submit', (e) => {
            if (!recalculateEdit(false)) {
                e.preventDefault();
            }
        });
    });
</script>
@endsection
