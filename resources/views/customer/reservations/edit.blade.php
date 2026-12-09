@extends('layouts.customer')

@section('title', 'Edit Reservation ' . $reservation->reservation_code)

@section('content')
@php
    $manilaNow = \Carbon\Carbon::now(\App\Models\Reservation::STORE_TIMEZONE);
    $todayManila = $manilaNow->toDateString();
    $tomorrowManila = $manilaNow->copy()->addDay()->toDateString();
    $tomorrowLabel = $manilaNow->copy()->addDay()->format('M d, Y');
    $nowMinutesManila = ($manilaNow->hour * 60) + $manilaNow->minute;
    $timeSlots = \App\Models\Reservation::availableTimeSlots();
    $minSameDayTime = \App\Models\Reservation::minSameDayTimeString($manilaNow);
    $editPickupDate = old('pickup_date', $reservation->pickup_date->toDateString());
    $editPickupTime = old('pickup_time', $reservation->pickup_time ?? (\App\Models\Reservation::earliestAvailableSlotForDate($editPickupDate, $manilaNow) ?? '08:00'));
    if ($editPickupTime && !array_key_exists($editPickupTime, $timeSlots)) {
        try {
            $timeSlots[$editPickupTime] = \Carbon\Carbon::parse($editPickupTime, \App\Models\Reservation::STORE_TIMEZONE)->format('g:i A');
            ksort($timeSlots);
        } catch (\Throwable $e) {
            // keep default slots
        }
    }
    $earliestTodaySlot = \App\Models\Reservation::earliestAvailableSlotForDate($todayManila, $manilaNow);
    $earliestTodayLabel = $earliestTodaySlot ? ($timeSlots[$earliestTodaySlot] ?? $earliestTodaySlot) : null;
    $existingItems = old('items');
    if (!is_array($existingItems) || count($existingItems) === 0) {
        $existingItems = collect($reservation->lineItems())->map(fn ($item) => [
            'product_id' => $item['product_id'],
            'size' => $item['size'],
            'quantity' => $item['quantity'],
        ])->values()->all();
    }
    $selectedFulfillment = old('fulfillment_type', $reservation->fulfillment_type ?? 'Pickup');
    $selectedMethod = old('downpayment_method', $reservation->downpayment_method ?? 'GCash');
    $selectedPreference = old('payment_preference', $reservation->payment_preference);
    $hasExistingProof = !empty($reservation->downpayment_proof_path);
@endphp

<div class="max-w-4xl mx-auto space-y-6">
    <div class="flex items-center justify-between">
        <a href="{{ route('customer.reservations.receipt', $reservation->id) }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-slate-800 transition">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Reservation Receipt</span>
        </a>
        <span class="font-mono text-xs font-bold px-3 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200">
            {{ $reservation->reservation_code }} &middot; {{ $reservation->customerStatusLabel() }}
        </span>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="p-6 border-b border-slate-100">
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Edit Reservation</h1>
            <p class="text-xs text-slate-500 mt-1">
                Update your reservation details while the status is still Pending. Once preparation starts, editing will be disabled.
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

        <form action="{{ route('customer.reservations.update', $reservation->id) }}" method="POST" enctype="multipart/form-data" id="editCustomerReservationForm" class="p-6 space-y-6">
            @csrf
            @method('PUT')

            <!-- 1. Customer Details -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider">1. Customer Details</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="customer_name" class="block text-xs font-semibold text-slate-600 mb-1">Full Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="customer_name" id="customer_name" required
                            value="{{ old('customer_name', $reservation->customer_name) }}"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>

                    <div>
                        <label for="contact_number" class="block text-xs font-semibold text-slate-600 mb-1">Contact Number <span class="text-rose-500">*</span></label>
                        <input type="text" name="contact_number" id="contact_number" required maxlength="11"
                            value="{{ old('contact_number', $reservation->contact_number) }}"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>
                </div>
            </div>

            <!-- 2. Choose Product -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider">2. Choose Product</h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">Add or adjust your reserved products.</p>
                    </div>
                    <button type="button" onclick="addEditCustRow()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 transition cursor-pointer">
                        <i class="bi bi-plus-lg"></i>
                        <span>Add Product</span>
                    </button>
                </div>

                <!-- Select All & Bulk Delete Bar -->
                <div class="flex items-center justify-between gap-3 bg-white border border-slate-200/80 rounded-xl px-3.5 py-2 text-xs">
                    <label for="editSelectAllProducts" class="inline-flex items-center gap-2 font-semibold text-slate-700 cursor-pointer select-none">
                        <input type="checkbox" id="editSelectAllProducts" onchange="toggleEditSelectAllProducts(this.checked)"
                            class="h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 cursor-pointer">
                        <span>Select All</span>
                    </label>
                    <button type="button" id="editDeleteSelectedBtn" onclick="deleteEditSelectedProducts()" disabled
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-40 disabled:cursor-not-allowed transition cursor-pointer">
                        <i class="bi bi-trash3"></i>
                        <span id="editDeleteSelectedText">Delete</span>
                    </button>
                </div>

                <div class="hidden sm:grid sm:grid-cols-12 gap-3 px-1 text-[11px] font-bold text-slate-500">
                    <div class="sm:col-span-5">Product</div>
                    <div class="sm:col-span-2">Size</div>
                    <div class="sm:col-span-2">Quantity</div>
                    <div class="sm:col-span-2 text-right">Subtotal</div>
                    <div class="sm:col-span-1"></div>
                </div>

                <div id="editCustRowsContainer" class="space-y-2.5"></div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200/70 text-xs">
                    <span class="text-slate-600">Total Items: <strong id="editCustTotalPieces" class="text-slate-900">0 pcs</strong></span>
                    <span class="text-slate-600">Products Subtotal: <strong id="editCustSubtotal" class="text-slate-900">₱0.00</strong></span>
                </div>

                <p id="editCustQtyError" class="hidden text-xs font-semibold text-rose-600"></p>
                <div id="editCustStockNotice" class="hidden rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 text-xs font-semibold text-amber-800"></div>
            </div>

            <!-- 3. Schedule & Pick-up / Delivery -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider">3. Reservation Date, Time &amp; Option</h2>
                    <span id="editPrepHeaderTag" class="text-[11px] font-semibold text-slate-500">Store Hours: 8:00 AM – 5:00 PM &bull; 30-min prep time</span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 bg-white border border-slate-200/90 rounded-xl p-3.5 text-xs">
                    <div>
                        <span class="block text-[10px] font-bold text-slate-400 uppercase">Available Stock</span>
                        <span id="editEstAvailStock" class="font-bold text-slate-900 block mt-0.5">—</span>
                    </div>
                    <div>
                        <span class="block text-[10px] font-bold text-slate-400 uppercase">Requested Quantity</span>
                        <span id="editEstQty" class="font-bold text-slate-900 block mt-0.5">0 pcs</span>
                    </div>
                    <div>
                        <span class="block text-[10px] font-bold text-slate-400 uppercase">Preparation Time</span>
                        <span id="editEstPrepDuration" class="font-bold text-slate-900 block mt-0.5">30 minutes</span>
                    </div>
                    <div>
                        <span id="editEstTimeLabel" class="block text-[10px] font-bold text-slate-400 uppercase">Estimated Delivery Time</span>
                        <span id="editEstSchedule" class="font-extrabold text-sky-700 block mt-0.5">—</span>
                    </div>
                </div>

                <div id="editNextDayBanner" class="hidden rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 text-xs text-amber-900 font-semibold"></div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="pickup_date" class="block text-xs font-semibold text-slate-600 mb-1">Scheduled Date <span class="text-rose-500">*</span></label>
                        <input type="date" name="pickup_date" id="pickup_date" required
                            value="{{ $editPickupDate }}"
                            min="{{ $earliestValidDate ?? $todayManila }}"
                            onchange="syncEditCustTimeSlots()"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>

                    <div>
                        <label for="pickup_time" class="block text-xs font-semibold text-slate-600 mb-1">Scheduled Time <span class="text-rose-500">*</span></label>
                        <select name="pickup_time" id="pickup_time" required
                            onchange="recalcEditCustomer()"
                            class="w-full text-xs font-semibold rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                            @foreach($timeSlots as $slotValue => $slotLabel)
                                @php
                                    $isSlotUnavailable = $editPickupDate === $todayManila && ($isStoreClosedToday || $slotValue < $minSameDayTime);
                                @endphp
                                <option value="{{ $slotValue }}"
                                    data-base-label="{{ $slotLabel }}"
                                    {{ $isSlotUnavailable ? 'disabled' : '' }}
                                    {{ (!$isSlotUnavailable && $editPickupTime === $slotValue) ? 'selected' : '' }}>
                                    {{ $slotLabel }}{{ $isSlotUnavailable ? ' — Unavailable' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <p id="editCustPrepHint" class="text-[11px] text-slate-600 bg-white border border-slate-200/80 rounded-xl px-3.5 py-2">
                    @if($editPickupDate === $todayManila && $earliestTodayLabel)
                        Minimum 30 minutes preparation time applies to both Pick-up and Delivery. Earliest available time today: <strong class="text-slate-900">{{ $earliestTodayLabel }}</strong>.
                    @else
                        Minimum 30 minutes preparation time applies to both Pick-up and Delivery. All store hours (8:00 AM – 5:00 PM) are available for this date.
                    @endif
                </p>

                <div id="editCustScheduleError" class="hidden rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-700 font-semibold"></div>

                <div class="space-y-2.5 pt-1">
                    <label class="block text-xs font-semibold text-slate-600">Pick-up or Delivery Option <span class="text-rose-500">*</span></label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="flex items-start gap-2.5 p-3.5 rounded-xl border bg-white cursor-pointer hover:border-sky-400 transition">
                            <input type="radio" name="fulfillment_type" id="editPickupRadio" value="Pickup" {{ $selectedFulfillment === 'Pickup' ? 'checked' : '' }}
                                onchange="onEditFulfillmentChange()" class="mt-0.5 text-sky-600 focus:ring-sky-500">
                            <div class="text-xs">
                                <span class="font-bold text-slate-900 block">Pick-up</span>
                                <span class="text-[11px] text-slate-500">Free (₱0.00) &bull; No minimum order</span>
                            </div>
                        </label>

                        <label id="editDeliveryOptionLabel" class="flex items-start gap-2.5 p-3.5 rounded-xl border bg-white cursor-pointer hover:border-sky-400 transition">
                            <input type="radio" name="fulfillment_type" id="editDeliveryRadio" value="Delivery" {{ $selectedFulfillment === 'Delivery' ? 'checked' : '' }}
                                onchange="onEditFulfillmentChange()" class="mt-0.5 text-sky-600 focus:ring-sky-500">
                            <div class="text-xs">
                                <span class="font-bold text-slate-900 block">Delivery</span>
                                <span class="text-[11px] text-slate-500">₱25.00 fee below ₱3,000 &bull; Free for ₱3,000+ (₱300 min)</span>
                            </div>
                        </label>
                    </div>

                    <p id="editDeliveryMinHint" class="hidden text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2"></p>

                    <div id="editDeliveryAddressWrap" class="{{ $selectedFulfillment === 'Delivery' ? '' : 'hidden' }} space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="block text-xs font-semibold text-slate-600">Surigao City Delivery Address <span class="text-rose-500">*</span></span>
                            <span class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 border border-sky-200 text-[10px] font-bold">Surigao City Only</span>
                        </div>
                        @if(!empty($surigaoAreas))
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <select name="delivery_barangay" id="edit_delivery_barangay" onchange="onEditResBarangayChange()"
                                    class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500 font-semibold">
                                    <option value="">-- Select Barangay --</option>
                                    @foreach($surigaoAreas as $bName => $bStreets)
                                        <option value="{{ $bName }}" {{ old('delivery_barangay') === $bName ? 'selected' : '' }}>Brgy. {{ $bName }}</option>
                                    @endforeach
                                </select>
                                <select name="delivery_street" id="edit_delivery_street" onchange="syncEditResSurigaoAddress()"
                                    class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500 font-semibold">
                                    <option value="">-- Select Barangay First --</option>
                                </select>
                            </div>
                        @endif
                        <input type="text" name="delivery_address" id="delivery_address" maxlength="255"
                            {{ !empty($surigaoAreas) ? 'readonly' : '' }}
                            value="{{ old('delivery_address', $reservation->delivery_address ?? $customer->address ?? '') }}"
                            placeholder="{{ !empty($surigaoAreas) ? 'Select Barangay and Street / Purok above (Surigao City)' : 'Purok / Street, Barangay, Surigao City' }}"
                            class="w-full text-xs rounded-xl border-slate-200 {{ !empty($surigaoAreas) ? 'bg-slate-100 text-slate-700 cursor-not-allowed' : 'bg-white' }} py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>
                </div>

                <div>
                    <label for="notes" class="block text-xs font-semibold text-slate-600 mb-1">Notes (Optional)</label>
                    <input type="text" name="notes" id="notes" value="{{ old('notes', $reservation->display_notes) }}"
                        placeholder="Optional instructions"
                        class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                </div>
            </div>

            <!-- 4. Payment Details -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider">4. Payment Details</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="flex items-start gap-2.5 p-3 rounded-xl border bg-white cursor-pointer">
                        <input type="radio" name="payment_preference" value="partial" {{ $selectedPreference === 'partial' ? 'checked' : '' }}
                            onchange="recalcEditCustomer()" class="mt-0.5 text-sky-600">
                        <div class="text-xs">
                            <span class="font-bold text-slate-900 block">50% Downpayment (Partial Payment)</span>
                            <span class="text-[11px] text-slate-500">Pay 50% now, remaining 50% upon completion</span>
                        </div>
                    </label>
                    <label class="flex items-start gap-2.5 p-3 rounded-xl border bg-white cursor-pointer">
                        <input type="radio" name="payment_preference" value="full" {{ $selectedPreference === 'full' ? 'checked' : '' }}
                            onchange="recalcEditCustomer()" class="mt-0.5 text-sky-600">
                        <div class="text-xs">
                            <span class="font-bold text-slate-900 block">Full Payment (100%)</span>
                            <span class="text-[11px] text-slate-500">Pay full reservation amount now</span>
                        </div>
                    </label>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div class="bg-white rounded-xl border border-slate-200 p-4">
                        <span class="text-[11px] font-semibold text-slate-500 block">Delivery Fee</span>
                        <span id="editCustDeliveryFee" class="text-lg font-extrabold text-slate-900 block mt-1">₱0.00</span>
                        <span id="editCustDeliveryFeeHint" class="text-[11px] text-slate-500 block mt-0.5">Store Pick-up</span>
                    </div>
                    <div class="bg-white rounded-xl border border-slate-200 p-4">
                        <span class="text-[11px] font-semibold text-slate-500 block">Total Amount</span>
                        <span id="editCustTotal" class="text-lg font-extrabold text-slate-900 block mt-1">₱0.00</span>
                    </div>
                    <div class="bg-white rounded-xl border border-sky-200 p-4">
                        <span id="editCustPayNowLabel" class="text-[11px] font-semibold text-sky-700 block">50% Downpayment</span>
                        <span id="editCustDp" class="text-lg font-extrabold text-sky-700 block mt-1">₱0.00</span>
                    </div>
                    <div class="bg-white rounded-xl border border-emerald-200 p-4">
                        <span class="text-[11px] font-semibold text-emerald-700 block">Remaining Balance</span>
                        <span id="editCustBal" class="text-lg font-extrabold text-emerald-700 block mt-1">₱0.00</span>
                    </div>
                </div>

                @php
                    $editIsDelivery = $selectedFulfillment === 'Delivery';
                    $editCashVal = $editIsDelivery ? 'Cash on Delivery' : 'Cash at Store';
                    $editCashLbl = $editIsDelivery ? 'Cash on Delivery (COD)' : 'Cash at Store';
                    $editCashChecked = in_array($selectedMethod, ['Cash at Store', 'Cash on Delivery'], true);
                @endphp
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="flex items-start gap-2.5 p-3 rounded-xl border bg-white cursor-pointer">
                        <input type="radio" name="downpayment_method" value="GCash" {{ $selectedMethod === 'GCash' ? 'checked' : '' }}
                            onchange="onEditDpMethodChange()" class="mt-0.5 text-sky-600">
                        <span class="text-xs font-bold text-slate-900">GCash</span>
                    </label>
                    <label class="flex items-start gap-2.5 p-3 rounded-xl border bg-white cursor-pointer">
                        <input type="radio" name="downpayment_method" id="editCashMethodRadio" value="{{ $editCashVal }}" {{ $editCashChecked ? 'checked' : '' }}
                            onchange="onEditDpMethodChange()" class="mt-0.5 text-sky-600">
                        <span id="editCashMethodLabel" class="text-xs font-bold text-slate-900">{{ $editCashLbl }}</span>
                    </label>
                </div>

                <div id="editProofSection" class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold text-slate-900">
                            Proof of Payment Photo
                            <span id="editProofReqBadge" class="ml-1.5 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">Required</span>
                        </span>
                    </div>
                    <p id="editProofHelper" class="text-[11px] text-slate-500">
                        Upload a clear screenshot or receipt photo for GCash.
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="payment_proof" class="block text-[11px] font-semibold text-slate-600 mb-1">
                                Receipt / Screenshot Photo {{ $hasExistingProof ? '(Leave blank to keep current photo)' : '' }}
                            </label>
                            <input type="file" name="payment_proof" id="payment_proof" accept="image/jpeg,image/png,image/webp"
                                onchange="recalcEditCustomer()"
                                class="block w-full text-xs text-slate-700 border border-slate-200 rounded-xl p-1">
                        </div>
                        <div>
                            <label for="downpayment_reference" class="block text-[11px] font-semibold text-slate-600 mb-1">Reference Number (Optional)</label>
                            <input type="text" name="downpayment_reference" id="downpayment_reference" maxlength="100"
                                value="{{ old('downpayment_reference', $reservation->downpayment_reference) }}"
                                class="w-full text-xs rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2.5 px-3">
                        </div>
                    </div>
                    @if($reservation->downpayment_proof_url)
                        <div class="pt-1 flex items-center gap-3 text-[11px] text-slate-600">
                            <a href="{{ $reservation->downpayment_proof_url }}" target="_blank" rel="noopener noreferrer" class="font-bold text-sky-700 hover:underline">
                                View current proof photo &rarr;
                            </a>
                        </div>
                    @endif
                    <p id="editCustProofError" class="hidden text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2">
                        Please upload a photo of your proof of payment for GCash.
                    </p>
                </div>
            </div>

            <div class="border-t border-slate-100 pt-5 flex items-center justify-end gap-2.5">
                <a href="{{ route('customer.reservations.receipt', $reservation->id) }}" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-600 bg-white hover:bg-slate-50 border border-slate-200 transition">
                    Cancel
                </a>
                <button type="submit" id="saveEditCustBtn"
                    class="inline-flex items-center gap-1.5 px-6 py-2.5 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="bi bi-check2-circle text-sm"></i>
                    <span>Save Changes</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    const editCustProducts = @json($products);
    const editCustRowsInit = @json($existingItems);
    const editCustToday = @json($todayManila);
    const editCustTomorrow = @json($tomorrowManila);
    const editCustTomorrowLabel = @json($tomorrowLabel);
    const editNowMinutes = @json($nowMinutesManila);
    const editStoreOpenMinutes = {{ \App\Models\Reservation::STORE_OPEN_HOUR * 60 }};
    const editStoreCloseMinutes = {{ \App\Models\Reservation::STORE_CLOSE_HOUR * 60 }};
    const editHasProof = @json($hasExistingProof);
    let editCustIdx = 0;

    function fmtEditPeso(v) {
        return '₱' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function escEditHtml(s) {
        return String(s || '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    }
    function editPrepInfo(pieces, exceedsStock, shortageQty = 0, availableStock = 0) {
        const shortage = Math.max(0, parseInt(shortageQty || 0, 10));
        const avail = Math.max(0, parseInt(availableStock || 0, 10));

        if (!exceedsStock || shortage === 0) {
            return { minutes: 30, label: '30 minutes', shortTag: '30-min prep time', tierText: 'Minimum 30 minutes preparation time applies to both Pick-up and Delivery.' };
        }
        if (shortage < 30 || (shortage <= 50 && avail >= shortage)) {
            return { minutes: 60, label: '1 hour', shortTag: '1-hr prep', tierText: 'Requires 1 hour preparation time.' };
        }
        if (shortage <= 60) return { minutes: 120, label: '2 hours', shortTag: '2-hr prep', tierText: 'Requires 2 hours preparation time.' };
        if (shortage <= 100) return { minutes: 180, label: '3 hours', shortTag: '3-hr prep', tierText: 'Requires 3 hours preparation time.' };
        if (shortage < 290) return { minutes: 240, label: '4 hours', shortTag: '4-hr prep', tierText: 'Requires 4 hours preparation time.' };
        if (shortage <= 400) return { minutes: 300, label: '5 hours', shortTag: '5-hr prep', tierText: 'Requires 5 hours preparation time.' };
        const hours = 5 + Math.ceil((shortage - 400) / 100);
        return { minutes: hours * 60, label: `${hours} hours`, shortTag: `${hours}-hr prep`, tierText: `Requires ${hours} hours preparation time.` };
    }
    function editMinutesToHHMM(mins) {
        const c = Math.max(0, Math.min(23 * 60 + 59, mins));
        return `${String(Math.floor(c / 60)).padStart(2, '0')}:${String(c % 60).padStart(2, '0')}`;
    }
    function editComputeTodayState(pieces, exceedsStock, shortageQty = 0, availableStock = 0) {
        const prep = editPrepInfo(pieces, exceedsStock, shortageQty, availableStock);
        const cutoff = prep.minutes > 30
            ? Math.max(editNowMinutes, editStoreOpenMinutes) + prep.minutes
            : Math.max(editNowMinutes + prep.minutes, editStoreOpenMinutes);
        const exceedsClosing = cutoff > editStoreCloseMinutes;
        return {
            prep,
            exceedsStock,
            shortageQty,
            availableStock,
            minTodayTime: exceedsClosing ? '99:99' : editMinutesToHHMM(cutoff),
            exceedsClosing,
            earliestDate: exceedsClosing ? editCustTomorrow : editCustToday,
        };
    }
    function editSelectionStats() {
        let pieces = 0;
        const byProd = {};
        document.querySelectorAll('.edit-cust-row').forEach(r => {
            const pid = parseInt(r.querySelector('.row-product')?.value || '0', 10);
            if (pid > 0) {
                const q = Math.max(0, parseInt(r.querySelector('.row-qty')?.value || '0', 10));
                pieces += q;
                byProd[pid] = (byProd[pid] || 0) + q;
            }
        });
        let shortageQty = 0;
        let availableStock = 0;
        Object.keys(byProd).forEach(pidStr => {
            const prod = editCustProducts.find(p => p.id === parseInt(pidStr, 10));
            const avail = prod ? parseInt(prod.available_stock || 0, 10) : 0;
            availableStock += avail;
            if (byProd[pidStr] > avail) shortageQty += (byProd[pidStr] - avail);
        });
        return { pieces, exceedsStock: shortageQty > 0, shortageQty, availableStock };
    }
    function toggleEditSelectAllProducts(checked) {
        document.querySelectorAll('.edit-cust-row .edit-row-select').forEach(cb => {
            cb.checked = Boolean(checked);
        });
        updateEditSelectionUI();
    }
    function updateEditSelectionUI() {
        const boxes = Array.from(document.querySelectorAll('.edit-cust-row .edit-row-select'));
        const checkedCount = boxes.filter(b => b.checked).length;
        const selectAll = document.getElementById('editSelectAllProducts');
        const delBtn = document.getElementById('editDeleteSelectedBtn');
        const delText = document.getElementById('editDeleteSelectedText');
        if (selectAll) {
            selectAll.checked = boxes.length > 0 && checkedCount === boxes.length;
            selectAll.indeterminate = checkedCount > 0 && checkedCount < boxes.length;
        }
        if (delBtn) delBtn.disabled = checkedCount === 0;
        if (delText) delText.textContent = checkedCount > 0 ? `Delete (${checkedCount})` : 'Delete';
    }
    function deleteEditSelectedProducts() {
        const container = document.getElementById('editCustRowsContainer');
        document.querySelectorAll('.edit-cust-row').forEach(row => {
            if (row.querySelector('.edit-row-select')?.checked) row.remove();
        });
        if (container && container.children.length === 0) {
            addEditCustRow();
        } else {
            updateEditCustRemoveBtns();
            updateEditSelectionUI();
            recalcEditCustomer();
        }
    }
    function editCustOptions(selId = '') {
        let html = '<option value="">-- Choose Product --</option>';
        editCustProducts.forEach(p => {
            const price = p.default_price ?? p.base_price ?? 0;
            const stock = parseInt(p.available_stock || 0, 10);
            html += `<option value="${p.id}" ${String(p.id) === String(selId) ? 'selected' : ''}>${escEditHtml(p.product_name)} — ${fmtEditPeso(price)} (${stock} pcs in stock)</option>`;
        });
        return html;
    }

    function addEditCustRow(prefill = null) {
        const idx = editCustIdx++;
        const container = document.getElementById('editCustRowsContainer');
        const row = document.createElement('div');
        row.className = 'edit-cust-row grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center bg-white border border-slate-200 rounded-xl p-3';
        const qty = prefill && prefill.quantity ? prefill.quantity : 1;

        row.innerHTML = `
            <div class="sm:col-span-5 flex items-center gap-2.5">
                <input type="checkbox" aria-label="Select product" onchange="updateEditSelectionUI()"
                    class="edit-row-select h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 cursor-pointer shrink-0">
                <select name="items[${idx}][product_id]" required onchange="onEditCustProdChange(this)"
                    class="row-product w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-3">
                    ${editCustOptions(prefill ? prefill.product_id : '')}
                </select>
            </div>
            <div class="sm:col-span-2">
                <select name="items[${idx}][size]" onchange="onEditCustSizeChange(this)"
                    class="row-size w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-2.5">
                    <option value="">Size</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <input type="number" name="items[${idx}][quantity]" required min="1" value="${qty}"
                    oninput="recalcEditCustomer()"
                    class="row-qty w-full text-xs font-bold text-center rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-2.5">
                <input type="hidden" class="row-price" value="">
            </div>
            <div class="sm:col-span-2 text-left sm:text-right">
                <span class="row-subtotal text-xs font-extrabold text-slate-900">₱0.00</span>
                <span class="row-unit block text-[10px] text-slate-400"></span>
            </div>
            <div class="sm:col-span-1 flex justify-end">
                <button type="button" onclick="removeEditCustRow(this)" class="row-remove-btn p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer">
                    <i class="bi bi-trash3"></i>
                </button>
            </div>
        `;
        container.appendChild(row);
        if (prefill && prefill.product_id) populateEditCustSizes(row, prefill.size);
        updateEditCustRemoveBtns();
        updateEditSelectionUI();
        recalcEditCustomer();
    }

    function removeEditCustRow(btn) {
        const c = document.getElementById('editCustRowsContainer');
        if (c.children.length <= 1) return;
        btn.closest('.edit-cust-row')?.remove();
        updateEditCustRemoveBtns();
        updateEditSelectionUI();
        recalcEditCustomer();
    }

    function updateEditCustRemoveBtns() {
        const rows = document.querySelectorAll('.edit-cust-row');
        rows.forEach(r => r.querySelector('.row-remove-btn')?.classList.toggle('invisible', rows.length <= 1));
    }

    function populateEditCustSizes(row, preferred = '') {
        const pid = parseInt(row.querySelector('.row-product').value || '0', 10);
        const product = editCustProducts.find(p => p.id === pid);
        const sel = row.querySelector('.row-size');
        const priceEl = row.querySelector('.row-price');
        sel.innerHTML = '';
        if (!product) {
            sel.innerHTML = '<option value="">Size</option>';
            priceEl.value = '';
            return;
        }
        const sizes = product.sizes && product.sizes.length ? product.sizes : [{ size: product.size || 'Medium', price: product.base_price }];
        const target = preferred || product.size || sizes[0].size;
        sizes.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.size;
            opt.textContent = s.size;
            opt.dataset.price = s.price;
            if (s.size === target) opt.selected = true;
            sel.appendChild(opt);
        });
        const active = sel.options[sel.selectedIndex];
        priceEl.value = Number(active ? active.dataset.price : product.base_price).toFixed(2);
    }

    function onEditCustProdChange(select) {
        populateEditCustSizes(select.closest('.edit-cust-row'));
        recalcEditCustomer();
    }

    function onEditCustSizeChange(select) {
        const row = select.closest('.edit-cust-row');
        const active = select.options[select.selectedIndex];
        if (active && active.dataset.price) row.querySelector('.row-price').value = Number(active.dataset.price).toFixed(2);
        recalcEditCustomer();
    }

    function syncEditCashMethodOption(isDel) {
        const radio = document.getElementById('editCashMethodRadio');
        const label = document.getElementById('editCashMethodLabel');
        if (radio) radio.value = isDel ? 'Cash on Delivery' : 'Cash at Store';
        if (label) label.textContent = isDel ? 'Cash on Delivery (COD)' : 'Cash at Store';
    }

    const EDIT_SURIGAO_AREAS = @json($surigaoAreas ?? []);

    function onEditResBarangayChange() {
        const bSel = document.getElementById('edit_delivery_barangay');
        const sSel = document.getElementById('edit_delivery_street');
        if (!bSel || !sSel) return;
        const streets = EDIT_SURIGAO_AREAS[bSel.value] || [];
        const prevStreet = sSel.value || @json(old('delivery_street', ''));
        sSel.innerHTML = '';
        if (!bSel.value || !streets.length) {
            const o = document.createElement('option');
            o.value = '';
            o.textContent = '-- Select Barangay First --';
            sSel.appendChild(o);
        } else {
            const d = document.createElement('option');
            d.value = '';
            d.textContent = '-- Select Street / Purok --';
            sSel.appendChild(d);
            streets.forEach((st) => {
                const o = document.createElement('option');
                o.value = st;
                o.textContent = st;
                if (st === prevStreet) o.selected = true;
                sSel.appendChild(o);
            });
        }
        syncEditResSurigaoAddress();
    }

    function syncEditResSurigaoAddress() {
        const bSel = document.getElementById('edit_delivery_barangay');
        const sSel = document.getElementById('edit_delivery_street');
        const addr = document.getElementById('delivery_address');
        if (!bSel || !sSel || !addr) return;
        if (bSel.value && sSel.value) {
            addr.value = `${sSel.value}, Brgy. ${bSel.value}, Surigao City`;
        } else if (Object.keys(EDIT_SURIGAO_AREAS).length > 0 && !addr.value) {
            addr.value = '';
        }
    }

    function onEditFulfillmentChange() {
        const val = document.querySelector('input[name="fulfillment_type"]:checked')?.value || 'Pickup';
        const isDel = val === 'Delivery';
        document.getElementById('editDeliveryAddressWrap')?.classList.toggle('hidden', !isDel);
        const addr = document.getElementById('delivery_address');
        const bSel = document.getElementById('edit_delivery_barangay');
        const sSel = document.getElementById('edit_delivery_street');
        const hasSurigao = bSel && sSel && Object.keys(EDIT_SURIGAO_AREAS).length > 0;
        if (addr) addr.required = isDel;
        if (hasSurigao) {
            bSel.required = isDel;
            sSel.required = isDel;
        }
        syncEditCashMethodOption(isDel);
        onEditDpMethodChange();
    }

    function onEditDpMethodChange() {
        const val = document.querySelector('input[name="downpayment_method"]:checked')?.value || 'GCash';
        const needs = val === 'GCash';
        const proofSection = document.getElementById('editProofSection');
        const inp = document.getElementById('payment_proof');
        const badge = document.getElementById('editProofReqBadge');
        const helper = document.getElementById('editProofHelper');

        if (proofSection) proofSection.classList.toggle('hidden', !needs);
        if (inp) inp.required = needs && !editHasProof;
        if (badge) {
            badge.textContent = needs ? (editHasProof ? 'On File' : 'Required') : 'Optional';
            badge.className = needs && !editHasProof
                ? 'ml-1.5 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200'
                : 'ml-1.5 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200';
        }
        if (helper) {
            helper.textContent = needs
                ? 'Upload a clear screenshot or receipt photo for GCash.'
                : (val === 'Cash on Delivery'
                    ? 'Pay cash directly to the rider upon delivery.'
                    : 'Pay cash at the store counter.');
        }
        recalcEditCustomer();
    }

    function recalcEditCustomer() {
        let pieces = 0;
        let itemsSubtotal = 0;
        let hasProd = false;
        document.querySelectorAll('.edit-cust-row').forEach(row => {
            const pid = parseInt(row.querySelector('.row-product').value || '0', 10);
            const qty = Math.max(0, parseInt(row.querySelector('.row-qty').value || '0', 10));
            const price = Math.max(0, parseFloat(row.querySelector('.row-price').value || '0'));
            const sub = pid > 0 ? Math.round(qty * price * 100) / 100 : 0;
            row.querySelector('.row-subtotal').textContent = fmtEditPeso(sub);
            row.querySelector('.row-unit').textContent = pid > 0 ? `${fmtEditPeso(price)} / pc` : '';
            if (pid > 0) {
                hasProd = true;
                pieces += qty;
                itemsSubtotal = Math.round((itemsSubtotal + sub) * 100) / 100;
            }
        });

        const editStats = editSelectionStats();
        const editSchedState = syncEditCustTimeSlots(pieces, editStats.exceedsStock, editStats.shortageQty, editStats.availableStock, false);

        const delRadio = document.getElementById('editDeliveryRadio');
        const pickRadio = document.getElementById('editPickupRadio');
        const delLabel = document.getElementById('editDeliveryOptionLabel');
        const delHint = document.getElementById('editDeliveryMinHint');
        const delEligible = itemsSubtotal >= 300;
        if (delRadio && delLabel) {
            delRadio.disabled = !delEligible;
            delLabel.classList.toggle('opacity-50', !delEligible);
            delLabel.classList.toggle('cursor-not-allowed', !delEligible);
            if (!delEligible && delRadio.checked && pickRadio) {
                pickRadio.checked = true;
                document.getElementById('editDeliveryAddressWrap')?.classList.add('hidden');
                const addr = document.getElementById('delivery_address');
                if (addr) addr.required = false;
            }
        }
        if (delHint) {
            if (hasProd && !delEligible) {
                const rem = Math.max(0, Math.round((300 - itemsSubtotal) * 100) / 100);
                delHint.textContent = `Delivery is disabled below ₱300.00. Add ${fmtEditPeso(rem)} more to unlock Delivery (₱25.00 fee), or use free Pick-up.`;
                delHint.classList.remove('hidden');
            } else {
                delHint.textContent = '';
                delHint.classList.add('hidden');
            }
        }

        const fulfillment = document.querySelector('input[name="fulfillment_type"]:checked')?.value || 'Pickup';
        const isDelivery = fulfillment === 'Delivery' && delEligible;
        syncEditCashMethodOption(isDelivery);
        const deliveryFee = isDelivery ? (itemsSubtotal >= 3000 ? 0 : 25) : 0;
        const total = Math.round((itemsSubtotal + deliveryFee) * 100) / 100;

        const pref = document.querySelector('input[name="payment_preference"]:checked')?.value || 'partial';
        const isFull = pref === 'full';
        const payNow = isFull ? total : Math.round(total * 50) / 100;
        const bal = isFull ? 0 : Math.max(0, Math.round((total - payNow) * 100) / 100);

        document.getElementById('editCustTotalPieces').textContent = `${pieces} pcs`;
        document.getElementById('editCustSubtotal').textContent = fmtEditPeso(itemsSubtotal);
        const feeEl = document.getElementById('editCustDeliveryFee');
        const feeHintEl = document.getElementById('editCustDeliveryFeeHint');
        if (feeEl && feeHintEl) {
            if (!isDelivery) {
                feeEl.textContent = '₱0.00';
                feeEl.className = 'text-lg font-extrabold text-slate-900 block mt-1';
                feeHintEl.textContent = 'Store Pick-up (Free)';
            } else if (itemsSubtotal >= 3000) {
                feeEl.textContent = 'Free';
                feeEl.className = 'text-lg font-extrabold text-emerald-700 block mt-1';
                feeHintEl.textContent = '₱3,000+ free delivery';
            } else {
                feeEl.textContent = fmtEditPeso(deliveryFee);
                feeEl.className = 'text-lg font-extrabold text-slate-900 block mt-1';
                feeHintEl.textContent = 'Below ₱3,000 minimum';
            }
        }
        document.getElementById('editCustTotal').textContent = fmtEditPeso(total);
        document.getElementById('editCustPayNowLabel').textContent = isFull ? 'Full Payment (100%)' : '50% Downpayment';
        document.getElementById('editCustDp').textContent = fmtEditPeso(payNow);
        document.getElementById('editCustBal').textContent = fmtEditPeso(bal);

        let blocked = !hasProd || pieces < 1;
        const qtyErr = document.getElementById('editCustQtyError');
        if (qtyErr) {
            qtyErr.textContent = '';
            qtyErr.classList.add('hidden');
        }

        const pDate = document.getElementById('pickup_date').value;
        const pTime = document.getElementById('pickup_time').value;
        const timeSelect = document.getElementById('pickup_time');
        const selectedOpt = timeSelect && timeSelect.selectedIndex >= 0 ? timeSelect.options[timeSelect.selectedIndex] : null;
        const sErrEl = document.getElementById('editCustScheduleError');
        let sErr = '';
        if (!pDate || pDate < editCustToday) {
            sErr = 'Invalid reservation: you cannot reserve for a past date.';
        } else if (pDate === editCustToday && editSchedState.exceedsClosing) {
            sErr = `Preparation time (${editSchedState.prep.label}) exceeds today's 5:00 PM closing hours. Please schedule on the next opening day (${editCustTomorrowLabel} at 8:00 AM) or later.`;
        } else if (!pTime || (selectedOpt && selectedOpt.disabled)) {
            sErr = `Please select an available time slot (${editSchedState.prep.tierText})`;
        } else if (pTime < '08:00' || pTime > '17:00') {
            sErr = 'Invalid reservation: selected time is outside store operating hours (8:00 AM – 5:00 PM).';
        } else if (pDate === editCustToday && pTime < editSchedState.minTodayTime) {
            sErr = editSchedState.prep.tierText;
        }
        if (sErr) {
            sErrEl.textContent = sErr;
            sErrEl.classList.remove('hidden');
            blocked = true;
        } else {
            sErrEl.textContent = '';
            sErrEl.classList.add('hidden');
        }

        const estAvail = document.getElementById('editEstAvailStock');
        const estQty = document.getElementById('editEstQty');
        const estPrep = document.getElementById('editEstPrepDuration');
        const estTimeLabel = document.getElementById('editEstTimeLabel');
        const estSched = document.getElementById('editEstSchedule');
        let editAvailStock = 0;
        const seenEditPids = new Set();
        document.querySelectorAll('.edit-cust-row').forEach(row => {
            const pid = parseInt(row.querySelector('.row-product')?.value || '0', 10);
            if (pid > 0 && !seenEditPids.has(pid)) {
                seenEditPids.add(pid);
                const prod = editCustProducts.find(p => p.id === pid);
                if (prod) editAvailStock += parseInt(prod.available_stock || 0, 10);
            }
        });
        if (estAvail) estAvail.textContent = hasProd ? `${editAvailStock} pcs` : '—';
        if (estQty) estQty.textContent = `${pieces} pcs`;
        if (estPrep) estPrep.textContent = editSchedState.prep.label;
        if (estTimeLabel) estTimeLabel.textContent = isDelivery ? 'Estimated Delivery Time' : 'Estimated Pick-up Time';
        if (estSched) {
            const tLbl = selectedOpt ? (selectedOpt.dataset.baseLabel || pTime) : '';
            estSched.textContent = pDate && tLbl ? `${pDate} · ${tLbl}` : '—';
        }

        const method = document.querySelector('input[name="downpayment_method"]:checked')?.value || 'GCash';
        const needsProof = method === 'GCash';
        const proofInput = document.getElementById('payment_proof');
        const proofErr = document.getElementById('editCustProofError');
        const hasProof = editHasProof || Boolean(proofInput && proofInput.files && proofInput.files.length > 0);
        if (needsProof && !hasProof) {
            proofErr?.classList.remove('hidden');
            blocked = true;
        } else {
            proofErr?.classList.add('hidden');
        }

        document.getElementById('saveEditCustBtn').disabled = blocked;
        return !blocked;
    }

    function syncEditCustTimeSlots(forcedPieces = null, forcedExceedsStock = null, forcedShortageQty = null, forcedAvailableStock = null, shouldRecalc = true) {
        const dateEl = document.getElementById('pickup_date');
        const timeEl = document.getElementById('pickup_time');
        const hintEl = document.getElementById('editCustPrepHint');
        const headerTag = document.getElementById('editPrepHeaderTag');
        const nextBanner = document.getElementById('editNextDayBanner');

        let pieces = forcedPieces;
        let exceedsStock = forcedExceedsStock;
        let shortageQty = forcedShortageQty;
        let availableStock = forcedAvailableStock;
        if (pieces === null || exceedsStock === null || shortageQty === null || availableStock === null) {
            const stats = editSelectionStats();
            pieces = stats.pieces;
            exceedsStock = stats.exceedsStock;
            shortageQty = stats.shortageQty;
            availableStock = stats.availableStock;
        }

        const state = editComputeTodayState(pieces, exceedsStock, shortageQty, availableStock);
        if (!dateEl || !timeEl) return state;

        dateEl.min = state.earliestDate;
        let movedAuto = false;
        if (state.exceedsClosing && (!dateEl.value || dateEl.value <= editCustToday)) {
            dateEl.value = editCustTomorrow;
            movedAuto = true;
        }

        const pickupDate = dateEl.value;
        const isToday = pickupDate === editCustToday;
        let firstAvailable = null;

        Array.from(timeEl.options).forEach(opt => {
            const baseLabel = opt.dataset.baseLabel || opt.textContent.replace(' — Unavailable', '');
            const unavailable = !pickupDate || pickupDate < editCustToday || (isToday && (state.exceedsClosing || opt.value < state.minTodayTime));
            opt.disabled = unavailable;
            opt.textContent = unavailable ? `${baseLabel} — Unavailable` : baseLabel;
            if (!unavailable && !firstAvailable) {
                firstAvailable = opt;
            }
        });

        const currentOpt = timeEl.options[timeEl.selectedIndex];
        if ((movedAuto || !currentOpt || currentOpt.disabled) && firstAvailable) {
            timeEl.value = firstAvailable.value;
        }

        if (headerTag) {
            headerTag.textContent = `Store Hours: 8:00 AM – 5:00 PM · ${state.prep.shortTag}`;
        }

        if (nextBanner) {
            if (state.exceedsClosing && pickupDate === editCustTomorrow) {
                nextBanner.textContent = `Preparation time (${state.prep.label}) exceeds today's 5:00 PM store closing hours. Schedule moved to next opening day: ${editCustTomorrowLabel} at 8:00 AM.`;
                nextBanner.classList.remove('hidden');
            } else {
                nextBanner.textContent = '';
                nextBanner.classList.add('hidden');
            }
        }

        if (hintEl) {
            if (isToday && firstAvailable) {
                const label = firstAvailable.dataset.baseLabel || firstAvailable.value;
                hintEl.innerHTML = `${escEditHtml(state.prep.tierText)} Earliest available time today: <strong class="text-slate-900">${escEditHtml(label)}</strong>.`;
            } else if (isToday && !firstAvailable) {
                hintEl.textContent = `No available slots left for today (${state.prep.label} preparation required before 5:00 PM). Schedule moves to the next opening day (${editCustTomorrowLabel} at 8:00 AM).`;
            } else {
                hintEl.textContent = `${state.prep.tierText} All store hours (8:00 AM – 5:00 PM) are available for this date.`;
            }
        }

        if (shouldRecalc) {
            recalcEditCustomer();
        }
        return state;
    }

    document.addEventListener('DOMContentLoaded', () => {
        editCustRowsInit.forEach(r => addEditCustRow(r));
        syncEditCustTimeSlots();
        onEditFulfillmentChange();
        if (document.getElementById('edit_delivery_barangay')?.value) {
            onEditResBarangayChange();
        }
        onEditDpMethodChange();
        document.getElementById('editCustomerReservationForm')?.addEventListener('submit', (e) => {
            if (!recalcEditCustomer()) e.preventDefault();
        });
    });
</script>
@endsection
