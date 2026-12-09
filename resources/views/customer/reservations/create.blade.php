@extends('layouts.customer')

@section('title', 'Reserve Products')

@section('content')
@php
    $manilaNow = \Carbon\Carbon::now(\App\Models\Reservation::STORE_TIMEZONE);
    $todayManila = $manilaNow->toDateString();
    $tomorrowManila = $manilaNow->copy()->addDay()->toDateString();
    $tomorrowLabel = $manilaNow->copy()->addDay()->format('M d, Y');
    $nowMinutesManila = ($manilaNow->hour * 60) + $manilaNow->minute;
    $timeSlots = \App\Models\Reservation::availableTimeSlots();
    $minSameDayTime = \App\Models\Reservation::minSameDayTimeString($manilaNow);
    $defaultPickupDate = old('pickup_date', $earliestValidDate ?? $todayManila);
    $defaultPickupTime = old('pickup_time') ?: (\App\Models\Reservation::earliestAvailableSlotForDate($defaultPickupDate, $manilaNow) ?? '08:00');
    $earliestTodaySlot = \App\Models\Reservation::earliestAvailableSlotForDate($todayManila, $manilaNow);
    $earliestTodayLabel = $earliestTodaySlot ? ($timeSlots[$earliestTodaySlot] ?? $earliestTodaySlot) : null;
    $oldItems = old('items');
    if (!is_array($oldItems) || count($oldItems) === 0) {
        $oldItems = [['product_id' => $preselectedProductId ?? '', 'size' => '', 'quantity' => 1]];
    }
@endphp

<div class="max-w-5xl mx-auto space-y-6">
    <div class="flex items-center justify-between">
        <a href="{{ route('customer.reservations.index') }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-slate-800 transition">
            <i class="bi bi-arrow-left"></i>
            <span>Back to My Reservations</span>
        </a>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="p-6 border-b border-slate-100">
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Reserve Products</h1>
        </div>

        @if($errors->any())
            <div class="mx-6 mt-5 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
                <p class="font-bold">Please fix the following before submitting:</p>
                <ul class="list-disc pl-5 space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('customer.reservations.store') }}" method="POST" enctype="multipart/form-data" id="customerReservationForm" class="p-6 space-y-6">
            @csrf

            <!-- 1. Customer Details -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider">1. Customer Details</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="customer_name" class="block text-xs font-semibold text-slate-600 mb-1">Full Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="customer_name" id="customer_name" required
                            value="{{ old('customer_name', $customer->name ?? '') }}"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>

                    <div>
                        <label for="contact_number" class="block text-xs font-semibold text-slate-600 mb-1">Contact Number <span class="text-rose-500">*</span></label>
                        <input type="text" name="contact_number" id="contact_number" required maxlength="11"
                            value="{{ old('contact_number', $customer->phone ?? '') }}"
                            placeholder="09171234567"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>
                </div>
            </div>

            <!-- 2. Choose Product (Same Product Info as Shop: Name, Price & Available Stock) -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider">2. Choose Product</h2>
                    <button type="button" onclick="addCustProductRow()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 transition cursor-pointer">
                        <i class="bi bi-plus-lg"></i>
                        <span>Add Product</span>
                    </button>
                </div>

                @if(count($products) > 0)
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 max-h-72 overflow-y-auto pr-1">
                        @foreach($products as $prodCard)
                            <div class="bg-white rounded-xl border border-slate-200/90 p-3 flex items-center gap-3 hover:border-sky-300 transition">
                                <div class="h-12 w-12 rounded-lg overflow-hidden bg-slate-50 border border-slate-100 flex items-center justify-center shrink-0">
                                    @if(!empty($prodCard['image_url']))
                                        <img src="{{ $prodCard['image_url'] }}" alt="{{ $prodCard['product_name'] }}" class="h-full w-full object-cover">
                                    @else
                                        <i class="bi bi-droplet-fill text-sky-500 text-lg"></i>
                                    @endif
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-bold text-slate-900 truncate">{{ $prodCard['product_name'] }}</p>
                                    <p class="text-xs font-extrabold text-sky-700 mt-0.5">₱{{ number_format((float) ($prodCard['default_price'] ?? $prodCard['base_price']), 2) }}</p>
                                    <p class="text-[10px] font-semibold {{ (int) $prodCard['available_stock'] > 0 ? 'text-slate-500' : 'text-amber-700' }}">
                                        Available Stock: {{ (int) $prodCard['available_stock'] }} pcs
                                    </p>
                                </div>
                                <button type="button" onclick="quickAddReservationProduct({{ $prodCard['id'] }})"
                                    class="shrink-0 px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 transition cursor-pointer">
                                    + Add
                                </button>
                            </div>
                        @endforeach
                    </div>
                @endif

                <!-- Select All & Bulk Delete Bar -->
                <div class="flex items-center justify-between gap-3 bg-white border border-slate-200/80 rounded-xl px-3.5 py-2 text-xs">
                    <label for="custSelectAllProducts" class="inline-flex items-center gap-2 font-semibold text-slate-700 cursor-pointer select-none">
                        <input type="checkbox" id="custSelectAllProducts" onchange="toggleSelectAllReservationProducts(this.checked)"
                            class="h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 cursor-pointer">
                        <span>Select All</span>
                    </label>
                    <button type="button" id="custDeleteSelectedBtn" onclick="deleteSelectedReservationProducts()" disabled
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-40 disabled:cursor-not-allowed transition cursor-pointer">
                        <i class="bi bi-trash3"></i>
                        <span id="custDeleteSelectedText">Delete</span>
                    </button>
                </div>

                <div class="hidden sm:grid sm:grid-cols-12 gap-3 px-1 text-[11px] font-bold text-slate-500">
                    <div class="sm:col-span-5">Product &amp; Available Stock</div>
                    <div class="sm:col-span-2">Size</div>
                    <div class="sm:col-span-2">Quantity</div>
                    <div class="sm:col-span-2 text-right">Subtotal</div>
                    <div class="sm:col-span-1"></div>
                </div>

                <div id="custProductRowsContainer" class="space-y-2.5"></div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200/70 text-xs">
                    <span class="text-slate-600">Requested Quantity: <strong id="custTotalPieces" class="text-slate-900">0 pcs</strong></span>
                    <span class="text-slate-600">Subtotal: <strong id="custItemsSubtotal" class="text-slate-900">₱0.00</strong></span>
                </div>

                <p id="custQuantityError" class="hidden text-xs font-semibold text-rose-600"></p>
            </div>

            <!-- 3. Reservation Date & Time -->
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider">3. Reservation Date &amp; Time</h2>
                    <span id="custPrepHeaderTag" class="text-[11px] font-semibold text-slate-500">Store Hours: 8:00 AM – 5:00 PM &bull; 30-min prep time</span>
                </div>

                <!-- Essential Summary: Available Stock, Requested Quantity, Preparation Time & Estimated Delivery Time -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 bg-white border border-slate-200/90 rounded-xl p-3.5 text-xs">
                    <div>
                        <span class="block text-[10px] font-bold text-slate-400 uppercase">Available Stock</span>
                        <span id="custEstAvailStock" class="font-bold text-slate-900 block mt-0.5">—</span>
                    </div>
                    <div>
                        <span class="block text-[10px] font-bold text-slate-400 uppercase">Requested Quantity</span>
                        <span id="custEstQty" class="font-bold text-slate-900 block mt-0.5">0 pcs</span>
                    </div>
                    <div>
                        <span class="block text-[10px] font-bold text-slate-400 uppercase">Preparation Time</span>
                        <span id="custEstPrepDuration" class="font-bold text-slate-900 block mt-0.5">30 minutes</span>
                    </div>
                    <div>
                        <span id="custEstTimeLabel" class="block text-[10px] font-bold text-slate-400 uppercase">Estimated Delivery Time</span>
                        <span id="custEstSchedule" class="font-extrabold text-sky-700 block mt-0.5">—</span>
                    </div>
                </div>

                <div id="custNextDayBanner" class="hidden rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 text-xs text-amber-900 font-semibold"></div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="pickup_date" class="block text-xs font-semibold text-slate-600 mb-1">Scheduled Date <span class="text-rose-500">*</span></label>
                        <input type="date" name="pickup_date" id="pickup_date" required
                            value="{{ $defaultPickupDate }}"
                            min="{{ $earliestValidDate ?? $todayManila }}"
                            onchange="syncCustomerTimeSlots()"
                            class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>

                    <div>
                        <label for="pickup_time" class="block text-xs font-semibold text-slate-600 mb-1">Scheduled Time <span class="text-rose-500">*</span></label>
                        <select name="pickup_time" id="pickup_time" required
                            onchange="recalcCustomerReservation()"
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

                <p id="custPrepHint" class="text-[11px] text-slate-600 bg-white border border-slate-200/80 rounded-xl px-3.5 py-2">
                    @if($defaultPickupDate === $todayManila && $earliestTodayLabel)
                        Minimum 30 minutes preparation time applies to both Pick-up and Delivery. Earliest available time today: <strong class="text-slate-900">{{ $earliestTodayLabel }}</strong>.
                    @else
                        Minimum 30 minutes preparation time applies to both Pick-up and Delivery. All store hours (8:00 AM – 5:00 PM) are available for this date.
                    @endif
                </p>

                <div id="custScheduleError" class="hidden rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-700 font-semibold flex items-start gap-2">
                    <i class="bi bi-exclamation-triangle-fill text-rose-600 mt-0.5 shrink-0"></i>
                    <span id="custScheduleErrorText"></span>
                </div>

                <!-- Clear Pick-up or Delivery Option -->
                @php
                    $selectedFulfillment = old('fulfillment_type', 'Pickup');
                @endphp
                <div class="space-y-2.5 pt-1">
                    <label class="block text-xs font-semibold text-slate-600">Pick-up or Delivery Option <span class="text-rose-500">*</span></label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="flex items-start gap-2.5 p-3.5 rounded-xl border bg-white cursor-pointer hover:border-sky-400 transition">
                            <input type="radio" name="fulfillment_type" id="fulfillmentPickupRadio" value="Pickup" {{ $selectedFulfillment === 'Pickup' ? 'checked' : '' }}
                                onchange="onFulfillmentOptionChange()" class="mt-0.5 text-sky-600 focus:ring-sky-500">
                            <div class="text-xs">
                                <span class="font-bold text-slate-900 block">Pick-up</span>
                                <span class="text-[11px] text-slate-500">Free (₱0.00) &bull; No minimum order</span>
                            </div>
                        </label>

                        <label id="deliveryOptionLabel" class="flex items-start gap-2.5 p-3.5 rounded-xl border bg-white cursor-pointer hover:border-sky-400 transition">
                            <input type="radio" name="fulfillment_type" id="fulfillmentDeliveryRadio" value="Delivery" {{ $selectedFulfillment === 'Delivery' ? 'checked' : '' }}
                                onchange="onFulfillmentOptionChange()" class="mt-0.5 text-sky-600 focus:ring-sky-500">
                            <div class="text-xs">
                                <span class="font-bold text-slate-900 block">Delivery</span>
                                <span class="text-[11px] text-slate-500">₱25.00 fee below ₱3,000 &bull; Free for ₱3,000+ (₱300 min)</span>
                            </div>
                        </label>
                    </div>

                    <p id="deliveryMinHint" class="hidden text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2"></p>

                    <div id="deliveryAddressWrap" class="{{ $selectedFulfillment === 'Delivery' ? '' : 'hidden' }} space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="block text-xs font-semibold text-slate-600">Surigao City Delivery Address <span class="text-rose-500">*</span></span>
                            <span class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 border border-sky-200 text-[10px] font-bold">Surigao City Only</span>
                        </div>
                        @if(!empty($surigaoAreas))
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <select name="delivery_barangay" id="res_delivery_barangay" onchange="onResBarangayChange()"
                                    class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500 font-semibold">
                                    <option value="">-- Select Barangay --</option>
                                    @foreach($surigaoAreas as $bName => $bStreets)
                                        <option value="{{ $bName }}" {{ old('delivery_barangay') === $bName ? 'selected' : '' }}>Brgy. {{ $bName }}</option>
                                    @endforeach
                                </select>
                                <select name="delivery_street" id="res_delivery_street" onchange="syncResSurigaoAddress()"
                                    class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500 font-semibold">
                                    <option value="">-- Select Barangay First --</option>
                                </select>
                            </div>
                        @endif
                        <input type="text" name="delivery_address" id="delivery_address" maxlength="255"
                            {{ !empty($surigaoAreas) ? 'readonly' : '' }}
                            value="{{ old('delivery_address', !empty($surigaoAreas) ? '' : ($customer->address ?? '')) }}"
                            placeholder="{{ !empty($surigaoAreas) ? 'Select Barangay and Street / Purok above (Surigao City)' : 'Purok / Street, Barangay, Surigao City' }}"
                            class="w-full text-xs rounded-xl border-slate-200 {{ !empty($surigaoAreas) ? 'bg-slate-100 text-slate-700 cursor-not-allowed' : 'bg-white' }} py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                    </div>
                </div>

                <div>
                    <label for="notes" class="block text-xs font-semibold text-slate-600 mb-1">Notes (Optional)</label>
                    <input type="text" name="notes" id="notes" value="{{ old('notes') }}"
                        placeholder="Optional pickup or event instructions"
                        class="w-full text-xs rounded-xl border-slate-200 bg-white py-2.5 px-3 focus:border-sky-500 focus:ring-sky-500">
                </div>
            </div>

            <!-- 4. Payment & Summary -->
            @php
                $selectedPreference = old('payment_preference', 'partial');
                $selectedMethod = old('downpayment_method', 'GCash');
            @endphp
            <div class="bg-slate-50/70 border border-slate-200/70 rounded-2xl p-5 space-y-5">
                <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider">4. Payment &amp; Summary</h2>

                <!-- Step A: Payment Amount Preference -->
                <div class="space-y-2">
                    <label class="block text-xs font-semibold text-slate-700">Payment Option <span class="text-rose-500">*</span></label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="flex items-start gap-2.5 p-3.5 rounded-xl border bg-white cursor-pointer hover:border-sky-400 transition">
                            <input type="radio" name="payment_preference" value="partial" {{ $selectedPreference === 'partial' ? 'checked' : '' }}
                                onchange="recalcCustomerReservation()" class="mt-0.5 text-sky-600 focus:ring-sky-500">
                            <div class="text-xs">
                                <span class="font-bold text-slate-900 block">50% Downpayment (Partial Payment)</span>
                                <span class="text-[11px] text-slate-500">Pay 50% now, 50% upon completion</span>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-3.5 rounded-xl border bg-white cursor-pointer hover:border-sky-400 transition">
                            <input type="radio" name="payment_preference" value="full" {{ $selectedPreference === 'full' ? 'checked' : '' }}
                                onchange="recalcCustomerReservation()" class="mt-0.5 text-sky-600 focus:ring-sky-500">
                            <div class="text-xs">
                                <span class="font-bold text-slate-900 block">Full Payment (100%)</span>
                                <span class="text-[11px] text-slate-500">₱0.00 remaining balance</span>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Step B: Payment Method -->
                @php
                    $isDeliverySelected = $selectedFulfillment === 'Delivery';
                    $cashMethodValue = $isDeliverySelected ? 'Cash on Delivery' : 'Cash at Store';
                    $cashMethodLabel = $isDeliverySelected ? 'Cash on Delivery (COD)' : 'Cash at Store';
                    $isCashMethodChecked = in_array($selectedMethod, ['Cash at Store', 'Cash on Delivery'], true);
                @endphp
                <div class="space-y-2">
                    <label class="block text-xs font-semibold text-slate-700">Payment Method <span class="text-rose-500">*</span></label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="flex items-start gap-2.5 p-3.5 rounded-xl border bg-white cursor-pointer hover:border-sky-400 transition">
                            <input type="radio" name="downpayment_method" value="GCash" {{ $selectedMethod === 'GCash' ? 'checked' : '' }}
                                onchange="onDownpaymentMethodChange()" class="mt-0.5 text-sky-600 focus:ring-sky-500">
                            <div class="text-xs">
                                <span class="font-bold text-slate-900 block">GCash</span>
                                <span class="text-[11px] text-slate-500">Proof photo required</span>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-3.5 rounded-xl border bg-white cursor-pointer hover:border-sky-400 transition">
                            <input type="radio" name="downpayment_method" id="cashPaymentMethodRadio" value="{{ $cashMethodValue }}" {{ $isCashMethodChecked ? 'checked' : '' }}
                                onchange="onDownpaymentMethodChange()" class="mt-0.5 text-sky-600 focus:ring-sky-500">
                            <div class="text-xs">
                                <span id="cashPaymentMethodLabel" class="font-bold text-slate-900 block">{{ $cashMethodLabel }}</span>
                                <span class="text-[11px] text-slate-500">Proof photo optional</span>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Step C: Proof of Payment (Required for GCash, Optional for Cash at Store) -->
                <div id="proofUploadSection" class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <p class="font-bold text-slate-900">
                            Proof of Payment Photo
                            <span id="proofReqBadge" class="ml-1.5 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">Required</span>
                        </p>
                        @if(!empty($storeSettings['store_phone']))
                            <span class="text-[11px] text-slate-500">Payment inquiries: <strong class="text-slate-700">{{ $storeSettings['store_phone'] }}</strong></span>
                        @endif
                    </div>

                    <p id="proofHelperText" class="text-[11px] text-slate-500">
                        Upload a clear screenshot or photo of your GCash receipt before submitting.
                    </p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="payment_proof" class="block text-[11px] font-semibold text-slate-600 mb-1">Receipt / Screenshot Photo (JPG, PNG, WEBP)</label>
                            <input type="file" name="payment_proof" id="payment_proof" accept="image/jpeg,image/png,image/webp"
                                onchange="previewPaymentProof(this)"
                                class="block w-full text-xs text-slate-700 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-sky-50 file:text-sky-700 hover:file:bg-sky-100 border border-slate-200 rounded-xl p-1">
                        </div>

                        <div>
                            <label for="downpayment_reference" class="block text-[11px] font-semibold text-slate-600 mb-1">Reference Number (Optional)</label>
                            <input type="text" name="downpayment_reference" id="downpayment_reference" maxlength="100"
                                value="{{ old('downpayment_reference') }}"
                                placeholder="e.g., GCash Ref #"
                                class="w-full text-xs rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2.5 px-3 focus:border-sky-500">
                        </div>
                    </div>

                    <p id="custProofError" class="text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2">
                        Please upload a proof of payment photo for GCash before submitting.
                    </p>

                    <div id="proofPreviewWrap" class="hidden pt-1">
                        <img id="proofPreviewImg" src="" alt="Proof preview" class="max-h-40 rounded-xl border border-slate-200 object-contain">
                    </div>
                </div>

                <!-- Clean Payment Summary -->
                <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-2 text-xs">
                    <div class="flex items-center justify-between py-1 border-b border-slate-100">
                        <span class="text-slate-600">Products Subtotal</span>
                        <span id="custSummarySubtotal" class="font-bold text-slate-900">₱0.00</span>
                    </div>
                    <div class="flex items-center justify-between py-1 border-b border-slate-100">
                        <span class="text-slate-600">Delivery Fee <span id="custDeliveryFeeHint" class="text-[11px] text-slate-400">(Store Pick-up)</span></span>
                        <span id="custDeliveryFeeDisplay" class="font-bold text-slate-900">₱0.00</span>
                    </div>
                    <div class="flex items-center justify-between py-1 border-b border-slate-100">
                        <span class="font-bold text-slate-900">Total Amount</span>
                        <span id="custTotalDisplay" class="text-sm font-extrabold text-slate-900">₱0.00</span>
                    </div>
                    <div class="flex items-center justify-between py-1 border-b border-slate-100">
                        <span id="custPayNowLabel" class="font-semibold text-sky-700">50% Downpayment</span>
                        <span id="custDownpaymentDisplay" class="text-sm font-extrabold text-sky-700">₱0.00</span>
                    </div>
                    <div class="flex items-center justify-between pt-1">
                        <span class="font-bold text-slate-900">Remaining Balance <span id="custRemainingHint" class="text-[11px] font-normal text-slate-400">(Payable upon completion)</span></span>
                        <span id="custRemainingDisplay" class="text-base font-black text-emerald-700">₱0.00</span>
                    </div>
                </div>
            </div>

            <div class="border-t border-slate-100 pt-5 flex items-center justify-end gap-2.5">
                <a href="{{ route('customer.reservations.index') }}" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-600 bg-white hover:bg-slate-50 border border-slate-200 transition">
                    Cancel
                </a>
                <button type="submit" id="submitCustomerReservationBtn"
                    class="inline-flex items-center gap-1.5 px-6 py-2.5 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="bi bi-check2-circle text-sm"></i>
                    <span>Submit Reservation &amp; Get Receipt</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    const custProducts = @json($products);
    const custInitialRows = @json($oldItems);
    const custTodayStr = @json($todayManila);
    const custTomorrowStr = @json($tomorrowManila);
    const custTomorrowLabel = @json($tomorrowLabel);
    const custNowMinutes = @json($nowMinutesManila);
    const custStoreOpenMinutes = {{ \App\Models\Reservation::STORE_OPEN_HOUR * 60 }};
    const custStoreCloseMinutes = {{ \App\Models\Reservation::STORE_CLOSE_HOUR * 60 }};
    let custRowIdx = 0;
    let custLastPrepMinutes = 30;

    function fmtPeso(v) {
        return '₱' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function escHtml(str) {
        return String(str || '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    }

    function getRequiredPrepInfo(totalPieces, exceedsStock, shortageQty = 0, availableStock = 0) {
        const shortage = Math.max(0, parseInt(shortageQty || 0, 10));
        const avail = Math.max(0, parseInt(availableStock || 0, 10));

        if (!exceedsStock || shortage === 0) {
            return { minutes: 30, label: '30 minutes', shortTag: '30-min prep time', tierText: 'Minimum 30 minutes preparation time applies to both Pick-up and Delivery.' };
        }
        if (shortage < 30 || (shortage <= 50 && avail >= shortage)) {
            return { minutes: 60, label: '1 hour', shortTag: '1-hr prep', tierText: 'Requires 1 hour preparation time.' };
        }
        if (shortage <= 60) {
            return { minutes: 120, label: '2 hours', shortTag: '2-hr prep', tierText: 'Requires 2 hours preparation time.' };
        }
        if (shortage <= 100) {
            return { minutes: 180, label: '3 hours', shortTag: '3-hr prep', tierText: 'Requires 3 hours preparation time.' };
        }
        if (shortage < 290) {
            return { minutes: 240, label: '4 hours', shortTag: '4-hr prep', tierText: 'Requires 4 hours preparation time.' };
        }
        if (shortage <= 400) {
            return { minutes: 300, label: '5 hours', shortTag: '5-hr prep', tierText: 'Requires 5 hours preparation time.' };
        }
        const extraBlocks = Math.ceil((shortage - 400) / 100);
        const hours = 5 + extraBlocks;
        return {
            minutes: hours * 60,
            label: `${hours} hours`,
            shortTag: `${hours}-hr prep`,
            tierText: `Requires ${hours} hours preparation time.`,
        };
    }

    function minutesToHHMM(totalMinutes) {
        const clamped = Math.max(0, Math.min(23 * 60 + 59, totalMinutes));
        const h = String(Math.floor(clamped / 60)).padStart(2, '0');
        const m = String(clamped % 60).padStart(2, '0');
        return `${h}:${m}`;
    }

    function formatDateReadable(dateStr) {
        if (!dateStr) return '—';
        const parts = dateStr.split('-');
        if (parts.length !== 3) return dateStr;
        const d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
        return d.toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' });
    }

    function computeTodayScheduleState(totalPieces, exceedsStock, shortageQty = 0, availableStock = 0) {
        const prep = getRequiredPrepInfo(totalPieces, exceedsStock, shortageQty, availableStock);
        let cutoffMinutes;
        if (prep.minutes > 30) {
            const startMin = Math.max(custNowMinutes, custStoreOpenMinutes);
            cutoffMinutes = startMin + prep.minutes;
        } else {
            cutoffMinutes = Math.max(custNowMinutes + prep.minutes, custStoreOpenMinutes);
        }
        const exceedsClosing = cutoffMinutes > custStoreCloseMinutes;
        return {
            prep,
            exceedsStock,
            shortageQty,
            availableStock,
            cutoffMinutes,
            minTodayTime: exceedsClosing ? '99:99' : minutesToHHMM(cutoffMinutes),
            exceedsClosing,
            earliestDate: exceedsClosing ? custTomorrowStr : custTodayStr,
        };
    }

    function computeCurrentSelectionStats() {
        let totalPieces = 0;
        const qtyByProduct = {};
        document.querySelectorAll('.cust-product-row').forEach(r => {
            const pid = parseInt(r.querySelector('.row-product')?.value || '0', 10);
            if (pid > 0) {
                const q = Math.max(0, parseInt(r.querySelector('.row-qty')?.value || '0', 10));
                totalPieces += q;
                qtyByProduct[pid] = (qtyByProduct[pid] || 0) + q;
            }
        });
        let shortageQty = 0;
        let availableStock = 0;
        Object.keys(qtyByProduct).forEach(pidStr => {
            const prod = custProducts.find(p => p.id === parseInt(pidStr, 10));
            const avail = prod ? parseInt(prod.available_stock || 0, 10) : 0;
            availableStock += avail;
            if (qtyByProduct[pidStr] > avail) {
                shortageQty += (qtyByProduct[pidStr] - avail);
            }
        });
        return { totalPieces, exceedsStock: shortageQty > 0, shortageQty, availableStock };
    }

    function toggleSelectAllReservationProducts(checked) {
        document.querySelectorAll('.cust-product-row .row-select-checkbox').forEach(cb => {
            cb.checked = Boolean(checked);
        });
        updateReservationSelectionUI();
    }

    function updateReservationSelectionUI() {
        const checkboxes = Array.from(document.querySelectorAll('.cust-product-row .row-select-checkbox'));
        const checkedCount = checkboxes.filter(cb => cb.checked).length;
        const selectAll = document.getElementById('custSelectAllProducts');
        const deleteBtn = document.getElementById('custDeleteSelectedBtn');
        const deleteText = document.getElementById('custDeleteSelectedText');

        if (selectAll) {
            selectAll.checked = checkboxes.length > 0 && checkedCount === checkboxes.length;
            selectAll.indeterminate = checkedCount > 0 && checkedCount < checkboxes.length;
        }
        if (deleteBtn) {
            deleteBtn.disabled = checkedCount === 0;
        }
        if (deleteText) {
            deleteText.textContent = checkedCount > 0 ? `Delete (${checkedCount})` : 'Delete';
        }
    }

    function deleteSelectedReservationProducts() {
        const container = document.getElementById('custProductRowsContainer');
        const rows = Array.from(document.querySelectorAll('.cust-product-row'));
        rows.forEach(row => {
            const cb = row.querySelector('.row-select-checkbox');
            if (cb && cb.checked) {
                row.remove();
            }
        });
        if (container && container.children.length === 0) {
            addCustProductRow();
        } else {
            updateCustRemoveBtns();
            updateReservationSelectionUI();
            recalcCustomerReservation();
        }
    }

    function quickAddReservationProduct(productId) {
        const rows = Array.from(document.querySelectorAll('.cust-product-row'));
        // If product already exists in a row, increment its quantity
        const existingRow = rows.find(r => parseInt(r.querySelector('.row-product')?.value || '0', 10) === productId);
        if (existingRow) {
            const qtyInput = existingRow.querySelector('.row-qty');
            if (qtyInput) {
                qtyInput.value = Math.max(1, parseInt(qtyInput.value || '0', 10) + 1);
                recalcCustomerReservation();
                qtyInput.focus();
            }
            return;
        }
        // Otherwise fill the first empty row if available
        const emptyRow = rows.find(r => !r.querySelector('.row-product')?.value);
        if (emptyRow) {
            const select = emptyRow.querySelector('.row-product');
            select.value = String(productId);
            onCustRowProductChange(select);
            return;
        }
        addCustProductRow({ product_id: productId, size: '', quantity: 1 });
    }

    function custProductOptions(selectedId = '') {
        let html = '<option value="">-- Choose Product --</option>';
        custProducts.forEach(p => {
            const sel = String(p.id) === String(selectedId) ? 'selected' : '';
            const price = p.default_price ?? p.base_price ?? 0;
            const stock = parseInt(p.available_stock || 0, 10);
            html += `<option value="${p.id}" ${sel}>${escHtml(p.product_name)} — ${fmtPeso(price)} (${stock} pcs in stock)</option>`;
        });
        return html;
    }

    function addCustProductRow(prefill = null) {
        const idx = custRowIdx++;
        const container = document.getElementById('custProductRowsContainer');
        const row = document.createElement('div');
        row.className = 'cust-product-row grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center bg-white border border-slate-200 rounded-xl p-3';
        const qtyVal = prefill && prefill.quantity ? prefill.quantity : 1;

        row.innerHTML = `
            <div class="sm:col-span-5 flex items-start gap-2.5">
                <input type="checkbox" aria-label="Select product" onchange="updateReservationSelectionUI()"
                    class="row-select-checkbox mt-2.5 h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 cursor-pointer shrink-0">
                <div class="flex-1 min-w-0 space-y-1">
                    <select name="items[${idx}][product_id]" required onchange="onCustRowProductChange(this)"
                        class="row-product w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-3 focus:border-sky-500">
                        ${custProductOptions(prefill ? prefill.product_id : '')}
                    </select>
                    <span class="row-stock-badge block text-[10px] font-semibold text-slate-500 px-1"></span>
                </div>
            </div>
            <div class="sm:col-span-2">
                <select name="items[${idx}][size]" onchange="onCustRowSizeChange(this)"
                    class="row-size w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-2.5 focus:border-sky-500">
                    <option value="">Size</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <input type="number" name="items[${idx}][quantity]" required min="1" value="${qtyVal}"
                    oninput="recalcCustomerReservation()"
                    class="row-qty w-full text-xs font-bold text-center rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-2.5 focus:border-sky-500">
                <input type="hidden" class="row-price" value="">
            </div>
            <div class="sm:col-span-2 text-left sm:text-right">
                <span class="row-subtotal text-xs font-extrabold text-slate-900">₱0.00</span>
                <span class="row-unit block text-[10px] text-slate-400"></span>
            </div>
            <div class="sm:col-span-1 flex justify-end">
                <button type="button" onclick="removeCustProductRow(this)" class="row-remove-btn p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer">
                    <i class="bi bi-trash3"></i>
                </button>
            </div>
        `;
        container.appendChild(row);
        if (prefill && prefill.product_id) populateCustSizes(row, prefill.size);
        updateCustRemoveBtns();
        updateReservationSelectionUI();
        recalcCustomerReservation();
    }

    function removeCustProductRow(btn) {
        const container = document.getElementById('custProductRowsContainer');
        if (container.children.length <= 1) return;
        btn.closest('.cust-product-row')?.remove();
        updateCustRemoveBtns();
        updateReservationSelectionUI();
        recalcCustomerReservation();
    }

    function updateCustRemoveBtns() {
        const rows = document.querySelectorAll('.cust-product-row');
        rows.forEach(r => {
            const b = r.querySelector('.row-remove-btn');
            if (b) b.classList.toggle('invisible', rows.length <= 1);
        });
    }

    function populateCustSizes(row, preferredSize = '') {
        const pid = parseInt(row.querySelector('.row-product').value || '0', 10);
        const product = custProducts.find(p => p.id === pid);
        const sizeSelect = row.querySelector('.row-size');
        const priceEl = row.querySelector('.row-price');
        sizeSelect.innerHTML = '';
        if (!product) {
            sizeSelect.innerHTML = '<option value="">Size</option>';
            priceEl.value = '';
            return;
        }
        const sizes = product.sizes && product.sizes.length ? product.sizes : [{ size: product.size || 'Medium', price: product.base_price }];
        const target = preferredSize || product.size || sizes[0].size;
        sizes.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.size;
            opt.textContent = s.size;
            opt.dataset.price = s.price;
            if (s.size === target) opt.selected = true;
            sizeSelect.appendChild(opt);
        });
        const sel = sizeSelect.options[sizeSelect.selectedIndex];
        priceEl.value = Number(sel ? sel.dataset.price : product.base_price).toFixed(2);
    }

    function onCustRowProductChange(select) {
        populateCustSizes(select.closest('.cust-product-row'));
        recalcCustomerReservation();
    }

    function onCustRowSizeChange(select) {
        const row = select.closest('.cust-product-row');
        const sel = select.options[select.selectedIndex];
        if (sel && sel.dataset.price) row.querySelector('.row-price').value = Number(sel.dataset.price).toFixed(2);
        recalcCustomerReservation();
    }

    function recalcCustomerReservation() {
        let totalPieces = 0;
        let itemsSubtotal = 0;
        let hasProduct = false;
        let qtyByProduct = {};

        document.querySelectorAll('.cust-product-row').forEach(row => {
            const pid = parseInt(row.querySelector('.row-product').value || '0', 10);
            const qty = Math.max(0, parseInt(row.querySelector('.row-qty').value || '0', 10));
            const price = Math.max(0, parseFloat(row.querySelector('.row-price').value || '0'));
            const sub = pid > 0 ? Math.round(qty * price * 100) / 100 : 0;
            const prod = pid > 0 ? custProducts.find(p => p.id === pid) : null;

            row.querySelector('.row-subtotal').textContent = fmtPeso(sub);
            row.querySelector('.row-unit').textContent = pid > 0 ? `${fmtPeso(price)} / pc` : '';

            const stockBadge = row.querySelector('.row-stock-badge');
            if (stockBadge) {
                if (prod) {
                    const avail = parseInt(prod.available_stock || 0, 10);
                    stockBadge.className = 'row-stock-badge block text-[10px] font-semibold text-slate-500 px-1';
                    stockBadge.textContent = `Available Stock: ${avail} pcs`;
                } else {
                    stockBadge.textContent = '';
                }
            }

            if (pid > 0) {
                hasProduct = true;
                totalPieces += qty;
                itemsSubtotal = Math.round((itemsSubtotal + sub) * 100) / 100;
                qtyByProduct[pid] = (qtyByProduct[pid] || 0) + qty;
            }
        });

        // Calculate shortage and total available stock across selected products
        let shortageQty = 0;
        let selectedAvailStockTotal = 0;
        Object.keys(qtyByProduct).forEach(pidStr => {
            const prod = custProducts.find(p => p.id === parseInt(pidStr, 10));
            const avail = prod ? parseInt(prod.available_stock || 0, 10) : 0;
            selectedAvailStockTotal += avail;
            if (qtyByProduct[pidStr] > avail) {
                shortageQty += (qtyByProduct[pidStr] - avail);
            }
        });
        const exceedsStock = shortageQty > 0;

        // Automatically recalculate preparation time & delivery/pick-up schedule based on stock & shortage
        const schedState = syncCustomerTimeSlots(totalPieces, exceedsStock, shortageQty, selectedAvailStockTotal, false);

        const deliveryRadio = document.getElementById('fulfillmentDeliveryRadio');
        const pickupRadio = document.getElementById('fulfillmentPickupRadio');
        const deliveryLabel = document.getElementById('deliveryOptionLabel');
        const deliveryMinHint = document.getElementById('deliveryMinHint');
        const deliveryEligible = itemsSubtotal >= 300;

        if (deliveryRadio && deliveryLabel) {
            deliveryRadio.disabled = !deliveryEligible;
            deliveryLabel.classList.toggle('opacity-50', !deliveryEligible);
            deliveryLabel.classList.toggle('cursor-not-allowed', !deliveryEligible);
            if (!deliveryEligible && deliveryRadio.checked && pickupRadio) {
                pickupRadio.checked = true;
                document.getElementById('deliveryAddressWrap')?.classList.add('hidden');
                const addrInput = document.getElementById('delivery_address');
                if (addrInput) addrInput.required = false;
            }
        }
        if (deliveryMinHint) {
            if (hasProduct && !deliveryEligible) {
                const remainingForDelivery = Math.max(0, Math.round((300 - itemsSubtotal) * 100) / 100);
                deliveryMinHint.textContent = `Delivery is disabled below ₱300.00. Add ${fmtPeso(remainingForDelivery)} more to unlock Delivery (₱25.00 fee), or proceed with free Pick-up.`;
                deliveryMinHint.classList.remove('hidden');
            } else {
                deliveryMinHint.textContent = '';
                deliveryMinHint.classList.add('hidden');
            }
        }

        const fulfillment = document.querySelector('input[name="fulfillment_type"]:checked')?.value || 'Pickup';
        const isDelivery = fulfillment === 'Delivery' && deliveryEligible;
        syncCashPaymentMethodOption(isDelivery);
        const deliveryFee = isDelivery ? (itemsSubtotal >= 3000 ? 0 : 25) : 0;
        const grandTotal = Math.round((itemsSubtotal + deliveryFee) * 100) / 100;

        const paymentPref = document.querySelector('input[name="payment_preference"]:checked')?.value || 'partial';
        const isFull = paymentPref === 'full';
        const payNow = isFull ? grandTotal : Math.round(grandTotal * 50) / 100;
        const remainingBal = isFull ? 0 : Math.max(0, Math.round((grandTotal - payNow) * 100) / 100);

        document.getElementById('custTotalPieces').textContent = `${totalPieces} pcs`;
        document.getElementById('custItemsSubtotal').textContent = fmtPeso(itemsSubtotal);
        const sumSubEl = document.getElementById('custSummarySubtotal');
        if (sumSubEl) sumSubEl.textContent = fmtPeso(itemsSubtotal);
        const feeEl = document.getElementById('custDeliveryFeeDisplay');
        const feeHintEl = document.getElementById('custDeliveryFeeHint');
        if (feeEl && feeHintEl) {
            if (!isDelivery) {
                feeEl.textContent = '₱0.00';
                feeEl.className = 'font-bold text-slate-900';
                feeHintEl.textContent = '(Store Pick-up — Free)';
            } else if (itemsSubtotal >= 3000) {
                feeEl.textContent = 'Free (₱0.00)';
                feeEl.className = 'font-bold text-emerald-700';
                feeHintEl.textContent = '(Orders ₱3,000+ qualify for free delivery)';
            } else {
                feeEl.textContent = fmtPeso(deliveryFee);
                feeEl.className = 'font-bold text-slate-900';
                feeHintEl.textContent = '(Below ₱3,000 free delivery minimum)';
            }
        }
        document.getElementById('custTotalDisplay').textContent = fmtPeso(grandTotal);
        document.getElementById('custPayNowLabel').textContent = isFull ? 'Full Payment (100%)' : '50% Downpayment';
        document.getElementById('custDownpaymentDisplay').textContent = fmtPeso(payNow);
        document.getElementById('custRemainingDisplay').textContent = fmtPeso(remainingBal);
        document.getElementById('custRemainingHint').textContent = isFull ? '(No remaining balance)' : '(Payable upon completion)';

        let blocked = !hasProduct || totalPieces < 1;

        const qtyErr = document.getElementById('custQuantityError');
        if (qtyErr) {
            qtyErr.textContent = '';
            qtyErr.classList.add('hidden');
        }

        const pickupDate = document.getElementById('pickup_date').value;
        const pickupTime = document.getElementById('pickup_time').value;

        const schedBox = document.getElementById('custScheduleError');
        const schedText = document.getElementById('custScheduleErrorText');
        const timeSelect = document.getElementById('pickup_time');
        const selectedOpt = timeSelect && timeSelect.selectedIndex >= 0 ? timeSelect.options[timeSelect.selectedIndex] : null;
        let sErr = '';
        if (!pickupDate || pickupDate < custTodayStr) {
            sErr = 'Invalid reservation: you cannot reserve for a past date.';
        } else if (pickupDate === custTodayStr && schedState.exceedsClosing) {
            sErr = `Preparation time (${schedState.prep.label}) exceeds today's 5:00 PM closing hours. Please schedule on the next opening day (${custTomorrowLabel} at 8:00 AM) or later.`;
        } else if (!pickupTime || (selectedOpt && selectedOpt.disabled)) {
            sErr = `Please select an available time slot (${schedState.prep.tierText}).`;
        } else if (pickupTime < '08:00' || pickupTime > '17:00') {
            sErr = 'Invalid reservation: selected time is outside store operating hours (8:00 AM – 5:00 PM).';
        } else if (pickupDate === custTodayStr && pickupTime < schedState.minTodayTime) {
            sErr = `${schedState.prep.tierText}`;
        }
        if (sErr) {
            schedText.textContent = sErr;
            schedBox.classList.remove('hidden');
            blocked = true;
        } else {
            schedText.textContent = '';
            schedBox.classList.add('hidden');
        }

        // Update Clean 4-Field Summary: Available Stock, Requested Quantity, Preparation Time, Estimated Delivery/Pick-up Time
        const estAvailEl = document.getElementById('custEstAvailStock');
        const estQtyEl = document.getElementById('custEstQty');
        const estPrepEl = document.getElementById('custEstPrepDuration');
        const estTimeLabelEl = document.getElementById('custEstTimeLabel');
        const estSchedEl = document.getElementById('custEstSchedule');
        if (estAvailEl) estAvailEl.textContent = hasProduct ? `${selectedAvailStockTotal} pcs` : '—';
        if (estQtyEl) estQtyEl.textContent = `${totalPieces} pcs`;
        if (estPrepEl) estPrepEl.textContent = schedState.prep.label;
        if (estTimeLabelEl) estTimeLabelEl.textContent = isDelivery ? 'Estimated Delivery Time' : 'Estimated Pick-up Time';
        if (estSchedEl) {
            const timeLabel = selectedOpt ? (selectedOpt.dataset.baseLabel || pickupTime) : '';
            estSchedEl.textContent = pickupDate && timeLabel ? `${formatDateReadable(pickupDate)} · ${timeLabel}` : '—';
        }

        const selectedMethod = document.querySelector('input[name="downpayment_method"]:checked')?.value || 'GCash';
        const needsProof = selectedMethod === 'GCash';
        const proofInput = document.getElementById('payment_proof');
        const proofErr = document.getElementById('custProofError');
        const hasProof = Boolean(proofInput && proofInput.files && proofInput.files.length > 0);
        if (needsProof && !hasProof) {
            proofErr?.classList.remove('hidden');
            blocked = true;
        } else {
            proofErr?.classList.add('hidden');
        }

        document.getElementById('submitCustomerReservationBtn').disabled = blocked;
        return !blocked;
    }

    const RES_SURIGAO_AREAS = @json($surigaoAreas ?? []);

    function onResBarangayChange() {
        const bSel = document.getElementById('res_delivery_barangay');
        const sSel = document.getElementById('res_delivery_street');
        if (!bSel || !sSel) return;
        const streets = RES_SURIGAO_AREAS[bSel.value] || [];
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
                sSel.appendChild(o);
            });
        }
        syncResSurigaoAddress();
    }

    function syncResSurigaoAddress() {
        const bSel = document.getElementById('res_delivery_barangay');
        const sSel = document.getElementById('res_delivery_street');
        const addr = document.getElementById('delivery_address');
        if (!bSel || !sSel || !addr) return;
        if (bSel.value && sSel.value) {
            addr.value = `${sSel.value}, Brgy. ${bSel.value}, Surigao City`;
        } else if (Object.keys(RES_SURIGAO_AREAS).length > 0) {
            addr.value = '';
        }
    }

    function syncCashPaymentMethodOption(isDelivery) {
        const cashRadio = document.getElementById('cashPaymentMethodRadio');
        const cashLabel = document.getElementById('cashPaymentMethodLabel');
        if (cashRadio) {
            cashRadio.value = isDelivery ? 'Cash on Delivery' : 'Cash at Store';
        }
        if (cashLabel) {
            cashLabel.textContent = isDelivery ? 'Cash on Delivery (COD)' : 'Cash at Store';
        }
    }

    function onFulfillmentOptionChange() {
        const selected = document.querySelector('input[name="fulfillment_type"]:checked')?.value || 'Pickup';
        const isDelivery = selected === 'Delivery';
        const wrap = document.getElementById('deliveryAddressWrap');
        const input = document.getElementById('delivery_address');
        const bSel = document.getElementById('res_delivery_barangay');
        const sSel = document.getElementById('res_delivery_street');
        const hasSurigao = bSel && sSel && Object.keys(RES_SURIGAO_AREAS).length > 0;
        if (wrap) wrap.classList.toggle('hidden', !isDelivery);
        if (input) input.required = isDelivery;
        if (hasSurigao) {
            bSel.required = isDelivery;
            sSel.required = isDelivery;
        }
        syncCashPaymentMethodOption(isDelivery);
        onDownpaymentMethodChange();
    }

    function onDownpaymentMethodChange() {
        const selected = document.querySelector('input[name="downpayment_method"]:checked')?.value || 'GCash';
        const needsProof = selected === 'GCash';
        const proofSection = document.getElementById('proofUploadSection');
        const proofInput = document.getElementById('payment_proof');
        const badge = document.getElementById('proofReqBadge');
        const helper = document.getElementById('proofHelperText');

        if (proofSection) proofSection.classList.toggle('hidden', !needsProof);
        if (proofInput) proofInput.required = needsProof;
        if (badge) {
            badge.textContent = needsProof ? 'Required' : 'Optional';
            badge.className = needsProof
                ? 'ml-1.5 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200'
                : 'ml-1.5 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200';
        }
        if (helper) {
            helper.textContent = needsProof
                ? 'Upload a clear screenshot or photo of your GCash receipt before submitting.'
                : (selected === 'Cash on Delivery'
                    ? 'Pay cash directly to the rider upon delivery.'
                    : 'Pay cash at the store counter.');
        }
        recalcCustomerReservation();
    }

    function previewPaymentProof(input) {
        const wrap = document.getElementById('proofPreviewWrap');
        const img = document.getElementById('proofPreviewImg');
        if (!input.files || !input.files[0]) {
            wrap?.classList.add('hidden');
            recalcCustomerReservation();
            return;
        }
        const reader = new FileReader();
        reader.onload = (e) => {
            if (img) img.src = e.target.result;
            wrap?.classList.remove('hidden');
        };
        reader.readAsDataURL(input.files[0]);
        recalcCustomerReservation();
    }

    function syncCustomerTimeSlots(forcedTotalPieces = null, forcedExceedsStock = null, forcedShortageQty = null, forcedAvailableStock = null, shouldRecalc = true) {
        const dateEl = document.getElementById('pickup_date');
        const timeEl = document.getElementById('pickup_time');
        const hintEl = document.getElementById('custPrepHint');
        const headerTag = document.getElementById('custPrepHeaderTag');
        const nextDayBanner = document.getElementById('custNextDayBanner');

        let totalPieces = forcedTotalPieces;
        let exceedsStock = forcedExceedsStock;
        let shortageQty = forcedShortageQty;
        let availableStock = forcedAvailableStock;
        if (totalPieces === null || exceedsStock === null || shortageQty === null || availableStock === null) {
            const stats = computeCurrentSelectionStats();
            totalPieces = stats.totalPieces;
            exceedsStock = stats.exceedsStock;
            shortageQty = stats.shortageQty;
            availableStock = stats.availableStock;
        }

        const state = computeTodayScheduleState(totalPieces, exceedsStock, shortageQty, availableStock);
        if (!dateEl || !timeEl) return state;

        dateEl.min = state.earliestDate;

        // If preparation time exceeds today's closing hour (5:00 PM), automatically move schedule to next opening day (8:00 AM)
        let movedAutomatically = false;
        if (state.exceedsClosing && (!dateEl.value || dateEl.value <= custTodayStr)) {
            dateEl.value = custTomorrowStr;
            movedAutomatically = true;
        }

        const pickupDate = dateEl.value;
        const isToday = pickupDate === custTodayStr;
        let firstAvailable = null;

        Array.from(timeEl.options).forEach(opt => {
            const baseLabel = opt.dataset.baseLabel || opt.textContent.replace(' — Unavailable', '');
            const unavailable = !pickupDate || pickupDate < custTodayStr || (isToday && (state.exceedsClosing || opt.value < state.minTodayTime));
            opt.disabled = unavailable;
            opt.textContent = unavailable ? `${baseLabel} — Unavailable` : baseLabel;
            if (!unavailable && !firstAvailable) {
                firstAvailable = opt;
            }
        });

        const currentOpt = timeEl.options[timeEl.selectedIndex];
        if (movedAutomatically && firstAvailable) {
            timeEl.value = firstAvailable.value;
        } else if ((!currentOpt || currentOpt.disabled) && firstAvailable) {
            timeEl.value = firstAvailable.value;
        } else if (state.prep.minutes !== custLastPrepMinutes && isToday && firstAvailable) {
            timeEl.value = firstAvailable.value;
        }
        custLastPrepMinutes = state.prep.minutes;

        if (headerTag) {
            headerTag.textContent = `Store Hours: 8:00 AM – 5:00 PM · ${state.prep.shortTag}`;
        }

        if (nextDayBanner) {
            if (state.exceedsClosing && pickupDate === custTomorrowStr) {
                nextDayBanner.textContent = `Preparation time (${state.prep.label}) exceeds today's 5:00 PM store closing hours. Schedule was automatically moved to the next opening day: ${custTomorrowLabel} at 8:00 AM.`;
                nextDayBanner.classList.remove('hidden');
            } else {
                nextDayBanner.textContent = '';
                nextDayBanner.classList.add('hidden');
            }
        }

        if (hintEl) {
            if (isToday && firstAvailable) {
                const label = firstAvailable.dataset.baseLabel || firstAvailable.value;
                hintEl.innerHTML = `${escHtml(state.prep.tierText)} Earliest available time today: <strong class="text-slate-900">${escHtml(label)}</strong>.`;
            } else if (isToday && !firstAvailable) {
                hintEl.textContent = `No available slots left for today (${state.prep.label} preparation required before 5:00 PM). Schedule moves to the next opening day (${custTomorrowLabel} at 8:00 AM).`;
            } else {
                hintEl.textContent = `${state.prep.tierText} All store hours (8:00 AM – 5:00 PM) are available for ${formatDateReadable(pickupDate)}.`;
            }
        }

        if (shouldRecalc) {
            recalcCustomerReservation();
        }
        return state;
    }

    document.addEventListener('DOMContentLoaded', () => {
        custInitialRows.forEach(r => addCustProductRow(r));
        syncCustomerTimeSlots();
        onFulfillmentOptionChange();
        if (document.getElementById('res_delivery_barangay')?.value) {
            onResBarangayChange();
        }
        onDownpaymentMethodChange();
        document.getElementById('customerReservationForm')?.addEventListener('submit', (e) => {
            if (!recalcCustomerReservation()) e.preventDefault();
        });
    });
</script>
@endsection
