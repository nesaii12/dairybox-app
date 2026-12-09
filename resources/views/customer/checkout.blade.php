@extends('layouts.customer')

@section('title', 'Order Summary & Checkout')

@section('content')
@php
    $batchItemCount = $items->count();
    $batchUnitCount = $items->sum('quantity');
    $minimumDeliverySubtotal = \App\Models\Order::MINIMUM_DELIVERY_SUBTOTAL;
    $meetsDeliveryMinimum = \App\Models\Order::meetsDeliveryMinimum((float) $subtotal);
    $remainingForDelivery = \App\Models\Order::remainingForMinimumOnlineOrder((float) $subtotal);
    $isDirect = !empty($isDirectCheckout) && !empty($directItemData);
    $requestedOrderType = old('order_type', $meetsDeliveryMinimum ? 'Delivery' : 'Pickup');
    $selectedOrderType = ($meetsDeliveryMinimum && $requestedOrderType === 'Delivery') ? 'Delivery' : 'Pickup';
    $selectedPaymentMethod = old('payment_method', 'cod') === 'online' ? 'online' : 'cod';
    $initialDeliveryFee = $selectedOrderType === 'Pickup' ? 0.00 : (float) $deliveryFee;
    $initialTotal = round((float) $subtotal + $initialDeliveryFee, 2);
@endphp

<div class="mb-6">
    <a href="{{ $isDirect ? route('customer.catalog') : route('customer.cart.index') }}" class="inline-flex items-center text-xs font-semibold text-slate-500 hover:text-slate-900 transition-colors">
        <i class="bi bi-arrow-left mr-1"></i> {{ $isDirect ? 'Back to Shop' : 'Back to Shopping Cart' }}
    </a>
    <div class="flex flex-wrap items-center gap-3 mt-2">
        <h2 class="text-2xl font-black text-slate-900">Checkout</h2>
        <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold">
            {{ $batchItemCount }} {{ \Illuminate\Support\Str::plural('item', $batchItemCount) }} &bull; {{ $batchUnitCount }} {{ \Illuminate\Support\Str::plural('unit', $batchUnitCount) }}
        </span>
    </div>
    <p class="text-xs text-slate-500 mt-1">Choose Pick-up or Delivery, pick a schedule, and confirm your payment method.</p>
</div>

<form action="{{ route('customer.checkout.placeOrder') }}" method="POST" enctype="multipart/form-data" id="checkout-form">
    @csrf
    @if($isDirect)
        <input type="hidden" name="direct_checkout" value="1">
        <input type="hidden" name="direct_product_id" value="{{ $directItemData['product_id'] }}">
        <input type="hidden" name="direct_quantity" value="{{ $directItemData['quantity'] }}">
        <input type="hidden" name="direct_milk_type" value="{{ $directItemData['milk_type'] }}">
        <input type="hidden" name="direct_size" value="{{ $directItemData['size'] }}">
    @else
        @foreach($items as $item)
            <input type="hidden" name="item_ids[]" value="{{ $item->id }}">
        @endforeach
        @if(isset($selectedBatch))
            <input type="hidden" name="batch_id" value="{{ $selectedBatch->id }}">
        @endif
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 lg:gap-8 items-start">
        <!-- Left Columns (lg:col-span-2): Fulfillment, Address, Schedule & Payment Details -->
        <div class="lg:col-span-2 space-y-5">

            <!-- Customer Information Strip -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs px-5 py-4 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-full bg-sky-50 text-sky-700 font-bold flex items-center justify-center border border-sky-100">
                        {{ strtoupper(substr(auth()->user()->name, 0, 2)) }}
                    </div>
                    <div>
                        <span class="font-bold text-slate-900 block">{{ auth()->user()->name }}</span>
                        <span class="text-[11px] text-slate-500">{{ auth()->user()->email }}</span>
                    </div>
                </div>
                <span class="text-[11px] font-semibold text-slate-600">
                    <i class="bi bi-telephone text-slate-400 mr-1"></i>{{ auth()->user()->phone ?: 'No phone on file' }}
                </span>
            </div>
            
            <!-- 1. Order Type Selection -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-6">
                <h3 class="text-sm font-bold text-slate-950 mb-4 flex items-center space-x-2">
                    <span class="w-5 h-5 rounded-full bg-sky-100 text-sky-700 flex items-center justify-center text-[10px] font-bold">1</span>
                    <span>Select Fulfillment Mode</span>
                </h3>

                @error('order_type')
                    <p class="mb-3 text-xs text-rose-600 font-semibold">{{ $message }}</p>
                @enderror
                
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <label id="pickup-card" class="relative {{ $selectedOrderType === 'Pickup' ? 'border-2 border-sky-500 bg-sky-50/30' : 'border border-slate-200 hover:bg-slate-50/50' }} rounded-2xl p-5 flex flex-col items-center justify-center text-center cursor-pointer transition-all select-none">
                        <input type="radio" name="order_type" id="order_type_pickup" value="Pickup" {{ $selectedOrderType === 'Pickup' ? 'checked' : '' }} onchange="toggleFulfillmentMode()" class="absolute right-4 top-4 h-4 w-4 text-sky-600 border-slate-300 focus:ring-sky-500 accent-sky-600 cursor-pointer">
                        <i class="bi bi-shop text-3xl {{ $selectedOrderType === 'Pickup' ? 'text-sky-600' : 'text-slate-400' }} mb-2"></i>
                        <span class="text-sm {{ $selectedOrderType === 'Pickup' ? 'font-black text-slate-900' : 'font-bold text-slate-700' }}">Store Pick-up</span>
                        <span class="text-[11px] text-emerald-600 font-semibold mt-1">Free &middot; No minimum order</span>
                    </label>

                    <label id="delivery-card" class="relative {{ !$meetsDeliveryMinimum ? 'border border-slate-200 bg-slate-50/90 opacity-60 cursor-not-allowed' : ($selectedOrderType === 'Delivery' ? 'border-2 border-sky-500 bg-sky-50/30 cursor-pointer' : 'border border-slate-200 hover:bg-slate-50/50 cursor-pointer') }} rounded-2xl p-5 flex flex-col items-center justify-center text-center transition-all select-none" aria-disabled="{{ !$meetsDeliveryMinimum ? 'true' : 'false' }}">
                        <input type="radio" name="order_type" id="order_type_delivery" value="Delivery" {{ $selectedOrderType === 'Delivery' ? 'checked' : '' }} {{ !$meetsDeliveryMinimum ? 'disabled' : '' }} onchange="toggleFulfillmentMode()" class="absolute right-4 top-4 h-4 w-4 text-sky-600 border-slate-300 focus:ring-sky-500 accent-sky-600 {{ !$meetsDeliveryMinimum ? 'cursor-not-allowed' : 'cursor-pointer' }}">
                        <i class="bi bi-truck text-3xl {{ !$meetsDeliveryMinimum ? 'text-slate-300' : ($selectedOrderType === 'Delivery' ? 'text-sky-600' : 'text-slate-400') }} mb-2"></i>
                        <span class="text-sm {{ !$meetsDeliveryMinimum ? 'font-bold text-slate-500' : ($selectedOrderType === 'Delivery' ? 'font-black text-slate-900' : 'font-bold text-slate-700') }}">Home Delivery</span>
                        @if($meetsDeliveryMinimum)
                            @if($deliveryFee == 0)
                                <span class="text-[11px] text-emerald-600 font-bold mt-1">FREE delivery (₱3,000+ order)</span>
                            @else
                                <span class="text-[11px] text-slate-500 font-semibold mt-1">₱{{ number_format($deliveryFee, 2) }} delivery fee &middot; Free at ₱3,000+</span>
                            @endif
                        @else
                            <span class="text-[11px] text-rose-600 font-semibold mt-1">Requires ₱{{ number_format($minimumDeliverySubtotal, 2) }} min. (Add ₱{{ number_format($remainingForDelivery, 2) }} more)</span>
                        @endif
                    </label>
                </div>

                @if(!$meetsDeliveryMinimum)
                    <div class="mt-3.5 px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200/80 text-xs text-slate-600 flex flex-wrap items-center justify-between gap-2">
                        <span>Delivery is unavailable below ₱{{ number_format($minimumDeliverySubtotal, 2) }}. Your order is ready for free <strong>Store Pick-up</strong>.</span>
                        <a href="{{ route('customer.catalog') }}" class="font-bold text-sky-700 hover:text-sky-800 whitespace-nowrap">Add more items &rarr;</a>
                    </div>
                @endif
            </div>

            <!-- 2. Address Details (Toggled dynamically) -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-6" id="address-section" style="{{ $selectedOrderType === 'Pickup' ? 'display: none;' : '' }}">
                <h3 class="text-sm font-bold text-slate-950 mb-4 flex items-center space-x-2">
                    <span class="w-5 h-5 rounded-full bg-sky-100 text-sky-700 flex items-center justify-center text-[10px] font-bold">2</span>
                    <span>Delivery Address</span>
                </h3>
                
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <span class="block text-xs font-semibold text-slate-700">Surigao City Delivery Address</span>
                        <span class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 border border-sky-200 text-[10px] font-bold">Surigao City Only</span>
                    </div>

                    @if(!empty($surigaoAreas))
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                            <div>
                                <label for="checkout_delivery_barangay" class="block text-[11px] font-semibold text-slate-600 mb-1">Barangay <span class="text-rose-500">*</span></label>
                                <select name="delivery_barangay" id="checkout_delivery_barangay" onchange="onCheckoutBarangayChange()"
                                    class="block w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-xs font-semibold">
                                    <option value="">-- Select Barangay --</option>
                                    @foreach($surigaoAreas as $bName => $bStreets)
                                        <option value="{{ $bName }}" {{ old('delivery_barangay') === $bName ? 'selected' : '' }}>Brgy. {{ $bName }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="checkout_delivery_street" class="block text-[11px] font-semibold text-slate-600 mb-1">Street / Purok <span class="text-rose-500">*</span></label>
                                <select name="delivery_street" id="checkout_delivery_street" onchange="syncCheckoutSurigaoAddress()"
                                    class="block w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-xs font-semibold">
                                    <option value="">-- Select Barangay First --</option>
                                </select>
                            </div>
                        </div>
                    @else
                        <p class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 mb-2">
                            No Surigao City barangays configured yet. Enter your Surigao City address below.
                        </p>
                    @endif

                    <label for="delivery_address" class="block text-xs font-semibold text-slate-700">Full Delivery Address (Surigao City)</label>
                    <input type="text" name="delivery_address" id="delivery_address" {{ $selectedOrderType === 'Delivery' ? 'required' : '' }} {{ !empty($surigaoAreas) ? 'readonly' : '' }} value="{{ old('delivery_address') }}"
                        class="mt-1.5 block w-full px-3 py-2.5 {{ !empty($surigaoAreas) ? 'bg-slate-100 text-slate-700 cursor-not-allowed' : 'bg-slate-50 text-slate-900' }} border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-sm transition-all"
                        placeholder="Select Barangay and Street / Purok above">
                    @error('delivery_address')
                        <p class="mt-1 text-xs text-rose-600 font-semibold">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <!-- 3. Scheduling Date & Time -->
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
                <h3 class="text-sm font-bold text-slate-950 mb-4 flex items-center space-x-2">
                    <span class="w-5 h-5 rounded-full bg-sky-100 text-sky-700 flex items-center justify-center text-[10px] font-bold">3</span>
                    <span>Schedule Date &amp; Time</span>
                </h3>
                
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="schedule_date" class="block text-xs font-semibold text-slate-700">Select Date</label>
                        <input type="date" name="schedule_date" id="schedule_date" required min="{{ \Carbon\Carbon::now('Asia/Manila')->format('Y-m-d') }}" value="{{ old('schedule_date', \Carbon\Carbon::now('Asia/Manila')->format('Y-m-d')) }}"
                            class="mt-1.5 block w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-sm transition-all">
                        @error('schedule_date')
                            <p class="mt-1 text-xs text-rose-600 font-semibold">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="schedule_time" class="block text-xs font-semibold text-slate-700">Select Time Slot</label>
                        <select name="schedule_time" id="schedule_time" required
                            class="mt-1.5 block w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 text-sm transition-all">
                            <option value="08:00:00" id="slot-morning" {{ old('schedule_time') == '08:00:00' ? 'selected' : '' }}>Morning (08:00 AM - 12:00 PM)</option>
                            <option value="13:00:00" id="slot-afternoon" {{ old('schedule_time') == '13:00:00' ? 'selected' : '' }}>Afternoon (01:00 PM - 05:00 PM)</option>
                        </select>
                        @error('schedule_time')
                            <p class="mt-1 text-xs text-rose-600 font-semibold">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <!-- Dynamic Notice / Warning Container -->
                <div id="schedule_notice" class="mt-3 hidden"></div>
            </div>

            <!-- 4. Payment Method Selection -->
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
                <div class="mb-4">
                    <h3 class="text-sm font-bold text-slate-950 flex items-center space-x-2">
                        <span class="w-5 h-5 rounded-full bg-sky-100 text-sky-700 flex items-center justify-center text-[10px] font-bold">4</span>
                        <span>Select Payment Method</span>
                    </h3>
                </div>

                @error('payment_method')
                    <div class="mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700 font-semibold flex items-center gap-2">
                        <i class="bi bi-exclamation-circle-fill text-rose-600"></i>
                        <span>{{ $message }}</span>
                    </div>
                @enderror

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" role="radiogroup" aria-label="Payment Method">
                    <!-- Option 1: Cash on Delivery (COD) -->
                    <label id="payment-cod-card" for="payment_method_cod" class="relative {{ $selectedPaymentMethod === 'cod' ? 'border-2 border-sky-500 bg-sky-50/40 ring-2 ring-sky-500/15 shadow-sm' : 'border border-slate-200 bg-white hover:border-sky-300 hover:bg-slate-50/50' }} rounded-2xl p-5 flex flex-col justify-between cursor-pointer transition-all select-none">
                        <div>
                            <div class="flex items-start justify-between gap-2 mb-2">
                                <div class="flex items-center space-x-2.5">
                                    <div id="cod-icon-wrap" class="w-9 h-9 rounded-xl {{ $selectedPaymentMethod === 'cod' ? 'bg-gradient-to-tr from-sky-500 to-sky-600 text-white shadow-sm' : 'bg-slate-100 text-slate-400' }} flex items-center justify-center text-base transition-colors flex-shrink-0">
                                        <i class="bi bi-cash-stack"></i>
                                    </div>
                                    <div>
                                        <span id="cod-title" class="text-sm {{ $selectedPaymentMethod === 'cod' ? 'font-black text-slate-950' : 'font-bold text-slate-700' }} block leading-tight">Cash on Delivery</span>
                                        <span class="text-[9px] font-bold {{ $selectedPaymentMethod === 'cod' ? 'text-sky-600' : 'text-slate-400' }} uppercase tracking-wider" id="cod-label-subtitle">Pay upon Delivery</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 flex-shrink-0">
                                    <span id="cod-selected-badge" class="{{ $selectedPaymentMethod === 'cod' ? 'inline-flex' : 'hidden' }} items-center gap-1 px-2 py-0.5 rounded-full bg-sky-600 text-white text-[10px] font-bold">
                                        <i class="bi bi-check-lg"></i> Selected
                                    </span>
                                    <input type="radio" name="payment_method" id="payment_method_cod" value="cod" {{ $selectedPaymentMethod === 'cod' ? 'checked' : '' }} onchange="togglePaymentMethod()" class="h-4 w-4 text-sky-600 border-slate-300 focus:ring-sky-500 accent-sky-600 cursor-pointer">
                                </div>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed mt-2.5" id="cod-desc">
                                Prepare exact cash payment upon receiving your order from the dispatch rider.
                            </p>
                        </div>

                        <div id="cod-footer" class="flex items-center space-x-2 mt-4 pt-3 border-t {{ $selectedPaymentMethod === 'cod' ? 'border-sky-200/70 text-sky-800' : 'border-slate-100 text-slate-400' }} text-[10px] font-semibold">
                            <i id="cod-footer-icon" class="bi {{ $selectedPaymentMethod === 'cod' ? 'bi-check-circle-fill text-sky-600' : 'bi-circle text-slate-300' }}"></i>
                            <span id="cod-footer-text">{{ $selectedPaymentMethod === 'cod' ? 'Selected payment method' : 'Select to pay with cash' }}</span>
                        </div>
                    </label>

                    <!-- Option 2: Online Payment via GCash QR -->
                    <label id="payment-online-card" for="payment_method_online" class="relative {{ $selectedPaymentMethod === 'online' ? 'border-2 border-indigo-500 bg-indigo-50/40 ring-2 ring-indigo-500/15 shadow-sm' : 'border border-slate-200 bg-white hover:border-indigo-300 hover:bg-slate-50/50' }} rounded-2xl p-5 flex flex-col justify-between cursor-pointer transition-all select-none">
                        <div>
                            <div class="flex items-start justify-between gap-2 mb-2">
                                <div class="flex items-center space-x-2.5">
                                    <div id="online-icon-wrap" class="w-9 h-9 rounded-xl {{ $selectedPaymentMethod === 'online' ? 'bg-gradient-to-tr from-sky-500 to-indigo-600 text-white shadow-sm' : 'bg-slate-100 text-slate-400' }} flex items-center justify-center text-base transition-colors flex-shrink-0">
                                        <i class="bi bi-qr-code-scan"></i>
                                    </div>
                                    <div>
                                        <span id="online-title" class="text-sm {{ $selectedPaymentMethod === 'online' ? 'font-black text-slate-950' : 'font-bold text-slate-700' }} block leading-tight">Online Payment (GCash)</span>
                                        <span id="online-label-subtitle" class="text-[9px] font-bold {{ $selectedPaymentMethod === 'online' ? 'text-indigo-600' : 'text-slate-400' }} uppercase tracking-wider">Instant QR Code</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 flex-shrink-0">
                                    <span id="online-selected-badge" class="{{ $selectedPaymentMethod === 'online' ? 'inline-flex' : 'hidden' }} items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-600 text-white text-[10px] font-bold">
                                        <i class="bi bi-check-lg"></i> Selected
                                    </span>
                                    <input type="radio" name="payment_method" id="payment_method_online" value="online" {{ $selectedPaymentMethod === 'online' ? 'checked' : '' }} onchange="togglePaymentMethod()" class="h-4 w-4 text-indigo-600 border-slate-300 focus:ring-indigo-500 accent-indigo-600 cursor-pointer">
                                </div>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed mt-2.5">
                                Pay online via GCash. Scan the owner's active GCash QR code shown below and upload your payment screenshot for admin verification.
                            </p>
                        </div>

                        <div id="online-footer" class="flex items-center space-x-2 mt-4 pt-3 border-t {{ $selectedPaymentMethod === 'online' ? 'border-indigo-200/70 text-indigo-800' : 'border-slate-100 text-slate-400' }} text-[10px] font-semibold">
                            <i id="online-footer-icon" class="bi {{ $selectedPaymentMethod === 'online' ? 'bi-check-circle-fill text-indigo-600' : 'bi-circle text-slate-300' }}"></i>
                            <span id="online-footer-text">{{ $selectedPaymentMethod === 'online' ? 'Selected — scan GCash QR below' : 'Select to pay via GCash QR' }}</span>
                        </div>
                    </label>
                </div>

                <!-- Selected Payment Confirmation Strip -->
                <div id="checkout-selected-payment-banner" class="mt-4 px-3.5 py-2.5 rounded-xl {{ $selectedPaymentMethod === 'online' ? 'bg-indigo-50/70 border border-indigo-200/80' : 'bg-sky-50/70 border border-sky-200/80' }} flex items-center justify-between gap-3 text-xs transition-colors">
                    <div class="flex items-center gap-2 min-w-0">
                        <i id="checkout-selected-payment-icon" class="bi {{ $selectedPaymentMethod === 'online' ? 'bi-qr-code-scan text-indigo-600' : 'bi-cash-stack text-sky-600' }} text-sm flex-shrink-0"></i>
                        <span class="text-slate-600 font-medium">Selected Payment:</span>
                        <span id="checkout-selected-payment-name" class="font-black {{ $selectedPaymentMethod === 'online' ? 'text-indigo-950' : 'text-sky-950' }} truncate">
                            {{ $selectedPaymentMethod === 'online' ? 'Online Payment (GCash QR)' : 'Cash on Delivery (COD)' }}
                        </span>
                    </div>
                    <span id="checkout-selected-payment-chip" class="px-2 py-0.5 rounded-md bg-white border {{ $selectedPaymentMethod === 'online' ? 'border-indigo-200 text-indigo-700' : 'border-sky-200 text-sky-700' }} text-[10px] font-bold uppercase tracking-wide flex-shrink-0">
                        {{ $selectedPaymentMethod === 'online' ? 'Online Payment' : 'COD' }}
                    </span>
                </div>

                <!-- Online Payment: Admin GCash QR Code + Screenshot Proof Upload -->
                <div id="online-payment-receipt-section" class="mt-4 {{ $selectedPaymentMethod === 'online' ? '' : 'hidden' }} rounded-2xl border border-indigo-200 bg-indigo-50/30 p-4 space-y-4">
                    <!-- Registered Admin GCash QR Code -->
                    <div id="checkout-gcash-qr-card" class="rounded-xl border border-indigo-200/80 bg-white p-4 flex flex-col sm:flex-row items-center gap-4">
                        @if(!empty($gcashQrUrl))
                            <a href="{{ $gcashQrUrl }}" target="_blank" rel="noopener" class="shrink-0 rounded-xl border border-slate-200 bg-slate-50 p-2 hover:opacity-95 transition">
                                <img src="{{ $gcashQrUrl }}" alt="Admin GCash QR Code" class="w-32 h-32 object-contain rounded-lg">
                            </a>
                            <div class="min-w-0 flex-1 text-center sm:text-left space-y-1">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 text-[10px] font-bold uppercase tracking-wider">
                                    <i class="bi bi-qr-code-scan"></i>
                                    <span>Scan to Pay via GCash</span>
                                </span>
                                <p class="text-xs font-bold text-slate-900">
                                    Scan the administrator's GCash QR code to complete your payment.
                                </p>
                                @if(!empty($gcashAccountName) || !empty($gcashAccountNumber))
                                    <p class="text-[11px] text-slate-600">
                                        @if(!empty($gcashAccountName))
                                            Account: <strong class="text-slate-900">{{ $gcashAccountName }}</strong>
                                        @endif
                                        @if(!empty($gcashAccountName) && !empty($gcashAccountNumber))
                                            &middot;
                                        @endif
                                        @if(!empty($gcashAccountNumber))
                                            Number: <strong class="font-mono text-slate-900">{{ $gcashAccountNumber }}</strong>
                                        @endif
                                    </p>
                                @endif
                                <a href="{{ $gcashQrUrl }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 hover:text-indigo-700 pt-0.5">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                    <span>View full QR code</span>
                                </a>
                            </div>
                        @else
                            <div class="w-full text-center sm:text-left flex items-center gap-3 text-xs text-slate-600">
                                <span class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-500 flex items-center justify-center shrink-0">
                                    <i class="bi bi-qr-code-scan text-lg"></i>
                                </span>
                                <div>
                                    <p class="font-bold text-slate-800">GCash QR Code Not Yet Uploaded</p>
                                    <p class="text-[11px] text-slate-500">Please contact the administrator in Live Chat to request the GCash QR code.</p>
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <label for="payment_receipt" class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                                <i class="bi bi-receipt text-indigo-600"></i>
                                <span>Payment Proof <span class="text-rose-500">*</span></span>
                            </label>
                            <p class="text-[11px] text-slate-600 mt-0.5 leading-relaxed">
                                Upload <strong>1 payment receipt image</strong> for this order. Admin will review and approve your payment before preparing your order.
                            </p>
                        </div>
                        <span class="shrink-0 px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 text-[10px] font-bold">1 Image Only</span>
                    </div>

                    <input type="file"
                           name="payment_receipt"
                           id="payment_receipt"
                           accept="image/jpeg,image/png,image/webp"
                           {{ $selectedPaymentMethod === 'online' ? 'required' : '' }}
                           onchange="handleCheckoutReceiptPreview(this)"
                           class="sr-only">

                    <label id="payment-receipt-dropzone" for="payment_receipt" class="flex flex-col items-center justify-center w-full rounded-xl border-2 border-dashed border-indigo-300 bg-white hover:bg-indigo-50/40 px-4 py-5 text-center cursor-pointer transition-colors">
                        <i class="bi bi-cloud-arrow-up text-2xl text-indigo-500 mb-1"></i>
                        <span class="text-xs font-bold text-slate-800" id="payment-receipt-drop-label">Upload 1 payment receipt image</span>
                        <span class="text-[11px] text-slate-500 mt-0.5">JPG, PNG, or WEBP &middot; Max 5 MB</span>
                    </label>

                    <div id="payment-receipt-preview-wrap" class="hidden rounded-xl border border-indigo-200 bg-white p-3 flex items-center gap-3">
                        <img id="payment-receipt-preview-img" src="" alt="Payment receipt preview" class="h-16 w-16 rounded-lg object-cover border border-slate-200 shrink-0">
                        <div class="min-w-0 flex-1">
                            <p id="payment-receipt-filename" class="text-xs font-bold text-slate-900 truncate"></p>
                            <p class="text-[11px] text-emerald-700 font-medium mt-0.5">1 payment proof attached for admin verification.</p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <label for="payment_receipt" class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-indigo-700 hover:bg-indigo-50 border border-indigo-200 transition cursor-pointer">
                                Change
                            </label>
                            <button type="button" onclick="clearCheckoutReceipt()" class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-rose-600 hover:bg-rose-50 border border-rose-200 transition cursor-pointer">
                                Remove
                            </button>
                        </div>
                    </div>

                    <p id="payment-receipt-client-error" class="hidden text-xs font-semibold text-rose-600 flex items-center gap-1.5">
                        <i class="bi bi-exclamation-circle-fill"></i>
                        <span>Please upload 1 payment receipt image before submitting your order.</span>
                    </p>

                    @error('payment_receipt')
                        <p class="text-xs font-semibold text-rose-600 flex items-center gap-1.5">
                            <i class="bi bi-exclamation-circle-fill"></i>
                            <span>{{ $message }}</span>
                        </p>
                    @enderror
                </div>
            </div>
        </div>

        <!-- Right Column (lg:col-span-1): Exclusive Batch Order Summary -->
        <div class="lg:col-span-1">
            <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm p-6 sticky top-24">
                <!-- Cart Order Summary Header -->
                <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
                    <div>
                        <h3 class="text-base font-black text-slate-950">Order Summary</h3>
                        <p class="text-[10px] text-slate-400 font-medium">{{ $batchItemCount }} {{ \Illuminate\Support\Str::plural('item', $batchItemCount) }} selected</p>
                    </div>
                </div>

                <!-- Customer & Shipping Summary Snapshot -->
                <div class="mb-4 p-3 rounded-xl bg-slate-50 border border-slate-100 text-[11px] space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400 font-bold uppercase text-[9px] tracking-wider">Customer</span>
                        <span class="font-bold text-slate-800 truncate max-w-[170px]">{{ auth()->user()->name }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400 font-bold uppercase text-[9px] tracking-wider">Fulfillment</span>
                        <span id="summary-fulfillment-mode" class="font-bold text-sky-700">{{ $selectedOrderType === 'Pickup' ? 'Store Pickup' : 'Home Delivery' }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-400 font-bold uppercase text-[9px] tracking-wider">Payment</span>
                        <span id="summary-payment-method" class="font-bold {{ $selectedPaymentMethod === 'online' ? 'text-indigo-700' : 'text-sky-700' }} text-right">
                            {{ $selectedPaymentMethod === 'online' ? 'Online Payment (GCash QR)' : 'Cash on Delivery (COD)' }}
                        </span>
                    </div>
                    <div class="flex items-start justify-between gap-2" id="summary-address-row">
                        <span class="text-slate-400 font-bold uppercase text-[9px] tracking-wider flex-shrink-0">Ship To</span>
                        <span id="summary-address-preview" class="font-medium text-slate-600 text-right break-words">Enter address on the left</span>
                    </div>
                </div>
                
                <!-- Itemized List of Products in This Cart -->
                <div class="mb-4">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Cart Items ({{ $batchItemCount }})</span>
                        <span class="text-[10px] font-bold text-slate-600">{{ $batchUnitCount }} {{ \Illuminate\Support\Str::plural('unit', $batchUnitCount) }} total</span>
                    </div>

                    <div class="max-h-60 overflow-y-auto pr-1 divide-y divide-slate-100 border border-slate-100 rounded-xl px-3">
                        @foreach($items as $item)
                            @php
                                $itemHasBulk = (int) $item->quantity >= \App\Models\Order::BULK_DISCOUNT_MIN_QTY;
                                $itemDiscountAmt = isset($item->discount_amount)
                                    ? (float) $item->discount_amount
                                    : ($item->pricing['discount_amount'] ?? 0);
                            @endphp
                            <div class="py-2.5 flex items-center justify-between gap-3 text-xs">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="h-10 w-10 rounded-lg overflow-hidden bg-slate-50 border border-slate-100 flex items-center justify-center flex-shrink-0">
                                        @if($item->product->image)
                                            <img src="{{ asset('storage/' . $item->product->image) }}" alt="{{ $item->product->product_name }}" class="h-full w-full object-cover">
                                        @else
                                            <i class="bi bi-image text-slate-300 text-sm"></i>
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <span class="font-bold text-slate-900 block truncate">{{ $item->product->product_name }}</span>
                                        <span class="block text-[10px] text-slate-500 font-medium truncate">
                                            ₱{{ number_format($item->unit_price, 2) }} &times; <strong class="text-slate-800">{{ $item->quantity }}</strong>
                                        </span>
                                        @if($itemHasBulk)
                                            @php
                                                $itemDozens = intdiv((int) $item->quantity, 12);
                                                $itemPct = min(100, $itemDozens * 5);
                                            @endphp
                                            <span class="inline-flex items-center px-1.5 py-0.2 rounded bg-emerald-50 border border-emerald-200 text-[9px] font-bold text-emerald-700 mt-0.5">
                                                {{ $itemDozens }} {{ \Illuminate\Support\Str::plural('dozen', $itemDozens) }} &middot; {{ $itemPct }}% Off (-₱{{ number_format($itemDiscountAmt, 2) }})
                                            </span>
                                        @endif
                                    </div>
                                </div>
                                <span class="font-bold text-slate-900 flex-shrink-0">₱{{ number_format($item->subtotal, 2) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Price Breakdown (Subtotal, Shipping, Taxes, Total Units) -->
                <div class="space-y-2.5 mb-5 border-t border-slate-100 pt-4 text-xs">
                    <div class="flex items-center justify-between text-slate-600">
                        <span>Total Unit Count</span>
                        <span class="font-bold text-slate-800">{{ $batchUnitCount }} {{ \Illuminate\Support\Str::plural('unit', $batchUnitCount) }}</span>
                    </div>
                    @if(($bulkDiscountAmount ?? 0) > 0)
                        <div class="flex items-center justify-between text-slate-600">
                            <span>Original Total</span>
                            <span class="font-medium text-slate-500 line-through">₱{{ number_format($rawSubtotal ?? $subtotal, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between text-emerald-700 font-semibold">
                            <span>Total Discount ({{ intdiv((int) $batchUnitCount, 12) }} {{ \Illuminate\Support\Str::plural('dozen', intdiv((int) $batchUnitCount, 12)) }})</span>
                            <span>-₱{{ number_format($bulkDiscountAmount, 2) }}</span>
                        </div>
                    @endif
                    <div class="flex items-center justify-between text-slate-600">
                        <span>Final Amount Payable (Items)</span>
                        <span class="font-semibold text-slate-900">₱{{ number_format($subtotal, 2) }}</span>
                    </div>
                    <div class="flex items-center justify-between text-slate-600">
                        <span>Delivery Fee</span>
                        <span class="font-semibold {{ $initialDeliveryFee == 0 ? 'text-emerald-600 font-bold' : 'text-slate-900' }}" id="delivery-fee-display">
                            {{ $initialDeliveryFee == 0 ? '₱0.00 (Free)' : '₱' . number_format($initialDeliveryFee, 2) }}
                        </span>
                    </div>
                </div>

                <div class="border-t border-slate-100 pt-4 mb-6">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-bold text-slate-900">Total Amount</span>
                        <span class="text-xl font-black text-sky-600" id="total-amount-display">₱{{ number_format($initialTotal, 2) }}</span>
                    </div>
                </div>

                <!-- Selected Payment Method Confirmation Box -->
                <div id="payment-method-indicator" class="mb-6 p-3.5 {{ $selectedPaymentMethod === 'online' ? 'bg-indigo-50/70 border border-indigo-200' : 'bg-sky-50/70 border border-sky-200' }} rounded-2xl text-[11px] text-slate-700 space-y-1.5 transition-colors">
                    <div class="flex items-center justify-between gap-2 font-bold text-slate-900">
                        <span class="flex items-center">
                            <i id="payment-indicator-icon" class="bi {{ $selectedPaymentMethod === 'online' ? 'bi-qr-code-scan text-indigo-600' : 'bi-cash-stack text-sky-600' }} mr-1.5"></i>
                            <span>Payment Method</span>
                        </span>
                        <span id="gateway-tag" class="text-[10px] uppercase px-2.5 py-0.5 rounded-full {{ $selectedPaymentMethod === 'online' ? 'bg-indigo-600 text-white' : 'bg-sky-600 text-white' }} font-bold tracking-wide">
                            {{ $selectedPaymentMethod === 'online' ? 'Online Payment' : 'Cash on Delivery (COD)' }}
                        </span>
                    </div>
                    <p class="text-[11px] {{ $selectedPaymentMethod === 'online' ? 'text-indigo-900/80' : 'text-sky-900/80' }} leading-relaxed" id="payment-hint-text">
                        @if($selectedPaymentMethod === 'online')
                            Online Payment (GCash QR) — Contact our Admin via Live Chat to request the GCash QR code and verify your payment.
                        @elseif($selectedOrderType === 'Pickup')
                            Cash on Delivery (Store Pick-up) — Pay cash directly at the store counter upon picking up your order.
                        @else
                            Cash on Delivery — Prepare exact cash payment upon receiving your order from the dispatch rider.
                        @endif
                    </p>
                </div>

                <button type="submit" id="submit-order-btn" class="w-full flex items-center justify-center space-x-2 py-3 px-4 rounded-xl text-sm font-black text-white bg-sky-600 hover:bg-sky-700 shadow-sm transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                    <i class="bi {{ $selectedPaymentMethod === 'online' ? 'bi-qr-code-scan' : 'bi-check2-circle' }} text-base" id="submit-btn-icon"></i>
                    <span id="submit-btn-text">
                        {{ $selectedPaymentMethod === 'online' ? 'Place Order (Online Payment)' : 'Place Order (COD)' }} — ₱{{ number_format($initialTotal, 2) }}
                    </span>
                </button>
            </div>
        </div>
    </div>
</form>
@endsection

@section('scripts')
<script>
    const SURIGAO_DELIVERY_AREAS = @json($surigaoAreas ?? []);

    function onCheckoutBarangayChange() {
        const bSelect = document.getElementById('checkout_delivery_barangay');
        const sSelect = document.getElementById('checkout_delivery_street');
        if (!bSelect || !sSelect) return;

        const barangay = bSelect.value;
        const streets = SURIGAO_DELIVERY_AREAS[barangay] || [];
        const prevStreet = sSelect.value || @json(old('delivery_street', ''));

        sSelect.innerHTML = '';
        if (!barangay || !streets.length) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = '-- Select Barangay First --';
            sSelect.appendChild(opt);
        } else {
            const defOpt = document.createElement('option');
            defOpt.value = '';
            defOpt.textContent = '-- Select Street / Purok --';
            sSelect.appendChild(defOpt);
            streets.forEach((st) => {
                const opt = document.createElement('option');
                opt.value = st;
                opt.textContent = st;
                if (st === prevStreet) opt.selected = true;
                sSelect.appendChild(opt);
            });
        }
        syncCheckoutSurigaoAddress();
    }

    function syncCheckoutSurigaoAddress() {
        const bSelect = document.getElementById('checkout_delivery_barangay');
        const sSelect = document.getElementById('checkout_delivery_street');
        const addrInput = document.getElementById('delivery_address');
        if (!bSelect || !sSelect || !addrInput) return;

        if (bSelect.value && sSelect.value) {
            addrInput.value = `${sSelect.value}, Brgy. ${bSelect.value}, Surigao City`;
        } else if (Object.keys(SURIGAO_DELIVERY_AREAS).length > 0) {
            addrInput.value = '';
        }
        syncAddressPreview();
    }

    const subtotal = {{ round((float) $subtotal, 2) }};
    const minimumOrderSubtotal = {{ \App\Models\Order::MINIMUM_ONLINE_ORDER_SUBTOTAL }};
    const calculatedDeliveryFee = {{ $deliveryFee }};
    const deliveryFeeDisplay = document.getElementById('delivery-fee-display');
    const totalAmountDisplay = document.getElementById('total-amount-display');
    const addressSection = document.getElementById('address-section');
    const addressInput = document.getElementById('delivery_address');
    const deliveryCard = document.getElementById('delivery-card');
    const pickupCard = document.getElementById('pickup-card');
    const paymentCodCard = document.getElementById('payment-cod-card');
    const paymentOnlineCard = document.getElementById('payment-online-card');
    const codIconWrap = document.getElementById('cod-icon-wrap');
    const onlineIconWrap = document.getElementById('online-icon-wrap');
    const codTitle = document.getElementById('cod-title');
    const onlineTitle = document.getElementById('online-title');
    const codLabelSubtitle = document.getElementById('cod-label-subtitle');
    const onlineLabelSubtitle = document.getElementById('online-label-subtitle');
    const codSelectedBadge = document.getElementById('cod-selected-badge');
    const onlineSelectedBadge = document.getElementById('online-selected-badge');
    const codFooter = document.getElementById('cod-footer');
    const codFooterIcon = document.getElementById('cod-footer-icon');
    const codFooterText = document.getElementById('cod-footer-text');
    const onlineFooter = document.getElementById('online-footer');
    const onlineFooterIcon = document.getElementById('online-footer-icon');
    const onlineFooterText = document.getElementById('online-footer-text');
    const checkoutSelectedPaymentBanner = document.getElementById('checkout-selected-payment-banner');
    const checkoutSelectedPaymentIcon = document.getElementById('checkout-selected-payment-icon');
    const checkoutSelectedPaymentName = document.getElementById('checkout-selected-payment-name');
    const checkoutSelectedPaymentChip = document.getElementById('checkout-selected-payment-chip');
    const paymentMethodIndicator = document.getElementById('payment-method-indicator');
    const paymentIndicatorIcon = document.getElementById('payment-indicator-icon');
    const paymentHintText = document.getElementById('payment-hint-text');
    const gatewayTag = document.getElementById('gateway-tag');
    const summaryPaymentMethod = document.getElementById('summary-payment-method');
    const submitOrderBtn = document.getElementById('submit-order-btn');
    const submitBtnText = document.getElementById('submit-btn-text');
    const submitBtnIcon = document.getElementById('submit-btn-icon');
    const checkoutMinimumHelper = document.getElementById('checkout-minimum-helper');
    const checkoutMinimumHelperText = document.getElementById('checkout-minimum-helper-text');
    const codDesc = document.getElementById('cod-desc');
    const summaryFulfillmentMode = document.getElementById('summary-fulfillment-mode');
    const summaryAddressRow = document.getElementById('summary-address-row');
    const summaryAddressPreview = document.getElementById('summary-address-preview');

    const deliveryRadio = document.getElementById('order_type_delivery');
    const pickupRadio = document.getElementById('order_type_pickup');

    function enforceMinimumOrderUI() {
        const roundedSubtotal = Math.round(subtotal * 100) / 100;
        const meetsDeliveryMinimum = roundedSubtotal >= minimumOrderSubtotal;

        if (deliveryRadio) {
            deliveryRadio.disabled = !meetsDeliveryMinimum;
            if (!meetsDeliveryMinimum && deliveryRadio.checked && pickupRadio) {
                deliveryRadio.checked = false;
                pickupRadio.checked = true;
            }
        }

        if (submitOrderBtn) {
            submitOrderBtn.disabled = false;
        }
    }

    function syncAddressPreview() {
        if (!summaryAddressPreview || !addressInput) return;
        const val = addressInput.value.trim();
        summaryAddressPreview.textContent = val ? val : 'Enter address on the left';
    }

    if (addressInput) {
        addressInput.addEventListener('input', syncAddressPreview);
    }

    function togglePaymentMethod() {
        const checkedPayment = document.querySelector('input[name="payment_method"]:checked');
        const paymentMethod = checkedPayment ? checkedPayment.value : 'cod';
        const checkedOrderType = document.querySelector('input[name="order_type"]:checked');
        const isPickup = checkedOrderType && checkedOrderType.value === 'Pickup';
        const totalText = totalAmountDisplay ? totalAmountDisplay.textContent.trim() : '';
        const isOnline = paymentMethod === 'online';

        if (isOnline) {
            // Highlight Online Payment Card
            if (paymentOnlineCard) {
                paymentOnlineCard.className = "relative border-2 border-indigo-500 bg-indigo-50/40 ring-2 ring-indigo-500/15 shadow-sm rounded-2xl p-5 flex flex-col justify-between cursor-pointer transition-all select-none";
            }
            if (onlineIconWrap) onlineIconWrap.className = "w-9 h-9 rounded-xl bg-gradient-to-tr from-sky-500 to-indigo-600 text-white shadow-sm flex items-center justify-center text-base transition-colors flex-shrink-0";
            if (onlineTitle) onlineTitle.className = "text-sm font-black text-slate-950 block leading-tight";
            if (onlineLabelSubtitle) onlineLabelSubtitle.className = "text-[9px] font-bold text-indigo-600 uppercase tracking-wider";
            if (onlineSelectedBadge) onlineSelectedBadge.className = "inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-600 text-white text-[10px] font-bold";
            if (onlineFooter) onlineFooter.className = "flex items-center space-x-2 mt-4 pt-3 border-t border-indigo-200/70 text-indigo-800 text-[10px] font-semibold";
            if (onlineFooterIcon) onlineFooterIcon.className = "bi bi-check-circle-fill text-indigo-600";
            if (onlineFooterText) onlineFooterText.textContent = "Selected — scan GCash QR below";

            // Unhighlight COD Card
            if (paymentCodCard) {
                paymentCodCard.className = "relative border border-slate-200 bg-white hover:border-sky-300 hover:bg-slate-50/50 rounded-2xl p-5 flex flex-col justify-between cursor-pointer transition-all select-none";
            }
            if (codIconWrap) codIconWrap.className = "w-9 h-9 rounded-xl bg-slate-100 text-slate-400 flex items-center justify-center text-base transition-colors flex-shrink-0";
            if (codTitle) codTitle.className = "text-sm font-bold text-slate-700 block leading-tight";
            if (codLabelSubtitle) codLabelSubtitle.className = "text-[9px] font-bold text-slate-400 uppercase tracking-wider";
            if (codSelectedBadge) codSelectedBadge.className = "hidden items-center gap-1 px-2 py-0.5 rounded-full bg-sky-600 text-white text-[10px] font-bold";
            if (codFooter) codFooter.className = "flex items-center space-x-2 mt-4 pt-3 border-t border-slate-100 text-slate-400 text-[10px] font-semibold";
            if (codFooterIcon) codFooterIcon.className = "bi bi-circle text-slate-300";
            if (codFooterText) codFooterText.textContent = "Select to pay with cash";

            // Checkout Selected Payment Strip
            if (checkoutSelectedPaymentBanner) checkoutSelectedPaymentBanner.className = "mt-4 px-3.5 py-2.5 rounded-xl bg-indigo-50/70 border border-indigo-200/80 flex items-center justify-between gap-3 text-xs transition-colors";
            if (checkoutSelectedPaymentIcon) checkoutSelectedPaymentIcon.className = "bi bi-qr-code-scan text-indigo-600 text-sm flex-shrink-0";
            if (checkoutSelectedPaymentName) {
                checkoutSelectedPaymentName.textContent = "Online Payment (GCash QR)";
                checkoutSelectedPaymentName.className = "font-black text-indigo-950 truncate";
            }
            if (checkoutSelectedPaymentChip) {
                checkoutSelectedPaymentChip.textContent = "Online Payment";
                checkoutSelectedPaymentChip.className = "px-2 py-0.5 rounded-md bg-white border border-indigo-200 text-indigo-700 text-[10px] font-bold uppercase tracking-wide flex-shrink-0";
            }

            // Order Summary Snapshot & Confirmation Box
            if (summaryPaymentMethod) {
                summaryPaymentMethod.textContent = "Online Payment (GCash QR)";
                summaryPaymentMethod.className = "font-bold text-indigo-700 text-right";
            }
            if (paymentMethodIndicator) paymentMethodIndicator.className = "mb-6 p-3.5 bg-indigo-50/70 border border-indigo-200 rounded-2xl text-[11px] text-slate-700 space-y-1.5 transition-colors";
            if (paymentIndicatorIcon) paymentIndicatorIcon.className = "bi bi-qr-code-scan text-indigo-600 mr-1.5";
            if (gatewayTag) {
                gatewayTag.textContent = "Online Payment";
                gatewayTag.className = "text-[10px] uppercase px-2.5 py-0.5 rounded-full bg-indigo-600 text-white font-bold tracking-wide";
            }
            if (paymentHintText) {
                paymentHintText.textContent = "Online Payment (GCash QR) — Upload your payment receipt on the left. Admin will verify and approve your payment before preparing your order.";
                paymentHintText.className = "text-[11px] text-indigo-900/80 leading-relaxed";
            }
            if (submitBtnIcon) submitBtnIcon.className = "bi bi-qr-code-scan text-base";
            if (submitBtnText) submitBtnText.textContent = `Place Order (Online Payment) — ${totalText}`;

            const receiptSection = document.getElementById('online-payment-receipt-section');
            const receiptInput = document.getElementById('payment_receipt');
            if (receiptSection) receiptSection.classList.remove('hidden');
            if (receiptInput) receiptInput.setAttribute('required', 'required');
        } else {
            // Highlight COD Card
            if (paymentCodCard) {
                paymentCodCard.className = "relative border-2 border-sky-500 bg-sky-50/40 ring-2 ring-sky-500/15 shadow-sm rounded-2xl p-5 flex flex-col justify-between cursor-pointer transition-all select-none";
            }
            if (codIconWrap) codIconWrap.className = "w-9 h-9 rounded-xl bg-gradient-to-tr from-sky-500 to-sky-600 text-white shadow-sm flex items-center justify-center text-base transition-colors flex-shrink-0";
            if (codTitle) codTitle.className = "text-sm font-black text-slate-950 block leading-tight";
            if (codLabelSubtitle) codLabelSubtitle.className = "text-[9px] font-bold text-sky-600 uppercase tracking-wider";
            if (codSelectedBadge) codSelectedBadge.className = "inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-sky-600 text-white text-[10px] font-bold";
            if (codFooter) codFooter.className = "flex items-center space-x-2 mt-4 pt-3 border-t border-sky-200/70 text-sky-800 text-[10px] font-semibold";
            if (codFooterIcon) codFooterIcon.className = "bi bi-check-circle-fill text-sky-600";
            if (codFooterText) codFooterText.textContent = "Selected payment method";

            // Unhighlight Online Payment Card
            if (paymentOnlineCard) {
                paymentOnlineCard.className = "relative border border-slate-200 bg-white hover:border-indigo-300 hover:bg-slate-50/50 rounded-2xl p-5 flex flex-col justify-between cursor-pointer transition-all select-none";
            }
            if (onlineIconWrap) onlineIconWrap.className = "w-9 h-9 rounded-xl bg-slate-100 text-slate-400 flex items-center justify-center text-base transition-colors flex-shrink-0";
            if (onlineTitle) onlineTitle.className = "text-sm font-bold text-slate-700 block leading-tight";
            if (onlineLabelSubtitle) onlineLabelSubtitle.className = "text-[9px] font-bold text-slate-400 uppercase tracking-wider";
            if (onlineSelectedBadge) onlineSelectedBadge.className = "hidden items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-600 text-white text-[10px] font-bold";
            if (onlineFooter) onlineFooter.className = "flex items-center space-x-2 mt-4 pt-3 border-t border-slate-100 text-slate-400 text-[10px] font-semibold";
            if (onlineFooterIcon) onlineFooterIcon.className = "bi bi-circle text-slate-300";
            if (onlineFooterText) onlineFooterText.textContent = "Select to pay via GCash QR";

            // Checkout Selected Payment Strip
            if (checkoutSelectedPaymentBanner) checkoutSelectedPaymentBanner.className = "mt-4 px-3.5 py-2.5 rounded-xl bg-sky-50/70 border border-sky-200/80 flex items-center justify-between gap-3 text-xs transition-colors";
            if (checkoutSelectedPaymentIcon) checkoutSelectedPaymentIcon.className = "bi bi-cash-stack text-sky-600 text-sm flex-shrink-0";
            if (checkoutSelectedPaymentName) {
                checkoutSelectedPaymentName.textContent = isPickup ? "Cash on Delivery (Store Pickup)" : "Cash on Delivery (COD)";
                checkoutSelectedPaymentName.className = "font-black text-sky-950 truncate";
            }
            if (checkoutSelectedPaymentChip) {
                checkoutSelectedPaymentChip.textContent = "COD";
                checkoutSelectedPaymentChip.className = "px-2 py-0.5 rounded-md bg-white border border-sky-200 text-sky-700 text-[10px] font-bold uppercase tracking-wide flex-shrink-0";
            }

            // Order Summary Snapshot & Confirmation Box
            if (summaryPaymentMethod) {
                summaryPaymentMethod.textContent = isPickup ? "Cash on Delivery (Pickup)" : "Cash on Delivery (COD)";
                summaryPaymentMethod.className = "font-bold text-sky-700 text-right";
            }
            if (paymentMethodIndicator) paymentMethodIndicator.className = "mb-6 p-3.5 bg-sky-50/70 border border-sky-200 rounded-2xl text-[11px] text-slate-700 space-y-1.5 transition-colors";
            if (paymentIndicatorIcon) paymentIndicatorIcon.className = "bi bi-cash-stack text-sky-600 mr-1.5";
            if (gatewayTag) {
                gatewayTag.textContent = "Cash on Delivery (COD)";
                gatewayTag.className = "text-[10px] uppercase px-2.5 py-0.5 rounded-full bg-sky-600 text-white font-bold tracking-wide";
            }
            if (paymentHintText) {
                paymentHintText.textContent = isPickup
                    ? "Cash on Delivery (Store Pickup) — Pay cash directly at the store counter upon picking up your order."
                    : "Cash on Delivery — Prepare exact cash payment upon receiving your order from the dispatch rider.";
                paymentHintText.className = "text-[11px] text-sky-900/80 leading-relaxed";
            }
            if (submitBtnIcon) submitBtnIcon.className = "bi bi-check2-circle text-base";
            if (submitBtnText) submitBtnText.textContent = `Place Order (COD) — ${totalText}`;

            const receiptSection = document.getElementById('online-payment-receipt-section');
            const receiptInput = document.getElementById('payment_receipt');
            const receiptClientError = document.getElementById('payment-receipt-client-error');
            if (receiptSection) receiptSection.classList.add('hidden');
            if (receiptInput) receiptInput.removeAttribute('required');
            if (receiptClientError) receiptClientError.classList.add('hidden');
        }
    }

    function handleCheckoutReceiptPreview(input) {
        const dropzone = document.getElementById('payment-receipt-dropzone');
        const previewWrap = document.getElementById('payment-receipt-preview-wrap');
        const previewImg = document.getElementById('payment-receipt-preview-img');
        const filenameEl = document.getElementById('payment-receipt-filename');
        const clientError = document.getElementById('payment-receipt-client-error');

        if (clientError) clientError.classList.add('hidden');

        if (input && input.files && input.files[0]) {
            const file = input.files[0];
            if (filenameEl) filenameEl.textContent = file.name;
            if (dropzone) dropzone.classList.add('hidden');
            if (previewWrap) previewWrap.classList.remove('hidden');

            const reader = new FileReader();
            reader.onload = function (ev) {
                if (previewImg) previewImg.src = ev.target.result;
            };
            reader.readAsDataURL(file);
        } else {
            clearCheckoutReceipt();
        }
    }

    function clearCheckoutReceipt() {
        const receiptInput = document.getElementById('payment_receipt');
        const dropzone = document.getElementById('payment-receipt-dropzone');
        const previewWrap = document.getElementById('payment-receipt-preview-wrap');
        const previewImg = document.getElementById('payment-receipt-preview-img');
        const filenameEl = document.getElementById('payment-receipt-filename');

        if (receiptInput) receiptInput.value = '';
        if (dropzone) dropzone.classList.remove('hidden');
        if (previewWrap) previewWrap.classList.add('hidden');
        if (previewImg) previewImg.src = '';
        if (filenameEl) filenameEl.textContent = '';
    }

    function toggleFulfillmentMode() {
        const roundedSubtotal = Math.round(subtotal * 100) / 100;
        const meetsDeliveryMinimum = roundedSubtotal >= minimumOrderSubtotal;

        if (!meetsDeliveryMinimum && deliveryRadio && pickupRadio) {
            deliveryRadio.disabled = true;
            deliveryRadio.checked = false;
            pickupRadio.checked = true;
        }

        const checkedOrderType = document.querySelector('input[name="order_type"]:checked');
        const orderTypeInput = checkedOrderType ? checkedOrderType.value : 'Pickup';

        const bSel = document.getElementById('checkout_delivery_barangay');
        const sSel = document.getElementById('checkout_delivery_street');
        const hasSurigaoDropdowns = bSel && sSel && Object.keys(SURIGAO_DELIVERY_AREAS).length > 0;

        if (orderTypeInput === 'Pickup') {
            addressSection.style.display = 'none';
            addressInput.removeAttribute('required');
            if (bSel) bSel.removeAttribute('required');
            if (sSel) sSel.removeAttribute('required');
            
            deliveryFeeDisplay.textContent = '₱0.00 (Free)';
            deliveryFeeDisplay.className = 'font-bold text-emerald-600';
            const totalText = '₱' + formatCurrency(subtotal);
            totalAmountDisplay.textContent = totalText;

            if (summaryFulfillmentMode) summaryFulfillmentMode.textContent = 'Store Pick-up';
            if (summaryAddressRow) summaryAddressRow.style.display = 'none';

            // Active Pickup Card styling
            pickupCard.className = "relative border-2 border-sky-500 bg-sky-50/30 rounded-2xl p-5 flex flex-col items-center justify-center text-center cursor-pointer transition-all select-none";
            pickupCard.querySelector('i').className = "bi bi-shop text-3xl text-sky-600 mb-2";
            pickupCard.querySelector('span.text-sm').className = "text-sm font-black text-slate-900";
            
            // Inactive or Disabled Delivery Card styling
            if (!meetsDeliveryMinimum) {
                deliveryCard.className = "relative border border-slate-200 bg-slate-50/90 opacity-60 cursor-not-allowed rounded-2xl p-5 flex flex-col items-center justify-center text-center transition-all select-none";
                deliveryCard.querySelector('i').className = "bi bi-truck text-3xl text-slate-300 mb-2";
                deliveryCard.querySelector('span.text-sm').className = "text-sm font-bold text-slate-500";
            } else {
                deliveryCard.className = "relative border border-slate-200 rounded-2xl p-5 flex flex-col items-center justify-center text-center cursor-pointer hover:bg-slate-50/50 transition-all select-none";
                deliveryCard.querySelector('i').className = "bi bi-truck text-3xl text-slate-400 mb-2";
                deliveryCard.querySelector('span.text-sm').className = "text-sm font-bold text-slate-700";
            }

            if (codLabelSubtitle) codLabelSubtitle.textContent = "Pay upon Store Pick-up";
            if (codDesc) codDesc.textContent = "Pay cash directly at the store counter upon picking up your order.";
        } else {
            addressSection.style.display = 'block';
            addressInput.setAttribute('required', 'required');
            if (hasSurigaoDropdowns) {
                bSel.setAttribute('required', 'required');
                sSel.setAttribute('required', 'required');
            }
            
            if (calculatedDeliveryFee === 0) {
                deliveryFeeDisplay.textContent = '₱0.00 (Free)';
                deliveryFeeDisplay.className = 'font-bold text-emerald-600';
            } else {
                deliveryFeeDisplay.textContent = '₱' + formatCurrency(calculatedDeliveryFee);
                deliveryFeeDisplay.className = 'font-semibold text-slate-900';
            }
            const totalText = '₱' + formatCurrency(subtotal + calculatedDeliveryFee);
            totalAmountDisplay.textContent = totalText;

            if (summaryFulfillmentMode) summaryFulfillmentMode.textContent = 'Home Delivery';
            if (summaryAddressRow) summaryAddressRow.style.display = 'flex';
            syncAddressPreview();

            // Active Delivery Card styling
            deliveryCard.className = "relative border-2 border-sky-500 bg-sky-50/30 rounded-2xl p-5 flex flex-col items-center justify-center text-center cursor-pointer transition-all select-none";
            deliveryCard.querySelector('i').className = "bi bi-truck text-3xl text-sky-600 mb-2";
            deliveryCard.querySelector('span.text-sm').className = "text-sm font-black text-slate-900";
            
            // Inactive Pickup Card styling
            pickupCard.className = "relative border border-slate-200 rounded-2xl p-5 flex flex-col items-center justify-center text-center cursor-pointer hover:bg-slate-50/50 transition-all select-none";
            pickupCard.querySelector('i').className = "bi bi-shop text-3xl text-slate-400 mb-2";
            pickupCard.querySelector('span.text-sm').className = "text-sm font-bold text-slate-700";

            if (codLabelSubtitle) codLabelSubtitle.textContent = "Pay upon Delivery";
            if (codDesc) codDesc.textContent = "Prepare exact cash payment upon receiving your order from the dispatch rider.";
        }

        togglePaymentMethod();
        enforceMinimumOrderUI();
    }

    function contactAdminForGcashQR() {
        const onlineRadio = document.getElementById('payment_method_online');
        if (onlineRadio && !onlineRadio.checked) {
            onlineRadio.checked = true;
            togglePaymentMethod();
        }

        const prefillMessage = "Hi Admin, I would like to pay for my order via GCash QR.";
        if (typeof window.openLiveChat === 'function') {
            window.openLiveChat(prefillMessage);
        } else {
            const bubble = document.getElementById('floatingChatBubble');
            if (bubble) bubble.click();
            const input = document.getElementById('chatMessageInput');
            if (input) {
                input.value = prefillMessage;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                setTimeout(() => input.focus(), 200);
            }
        }
    }

    function formatCurrency(number) {
        return Number(number).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Schedule Time Slot Availability & Validation Logic
    function updateScheduleSlots() {
        const dateInput = document.getElementById('schedule_date');
        const timeSelect = document.getElementById('schedule_time');
        const morningOption = document.getElementById('slot-morning');
        const afternoonOption = document.getElementById('slot-afternoon');
        const noticeContainer = document.getElementById('schedule_notice');

        if (!dateInput || !timeSelect || !morningOption || !afternoonOption) return;

        const now = new Date();
        const year = now.getFullYear();
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const day = String(now.getDate()).padStart(2, '0');
        const todayStr = `${year}-${month}-${day}`;

        // Ensure date input min is at least today
        if (!dateInput.min || dateInput.min < todayStr) {
            dateInput.min = todayStr;
        }

        const selectedDate = dateInput.value;
        const morningBaseText = "Morning (08:00 AM - 12:00 PM)";
        const afternoonBaseText = "Afternoon (01:00 PM - 05:00 PM)";

        if (selectedDate === todayStr) {
            const currentHour = now.getHours();
            const currentMinute = now.getMinutes();
            const currentMinutes = currentHour * 60 + currentMinute;

            const morningCutoff = 12 * 60; // 12:00 PM
            const afternoonCutoff = 17 * 60; // 05:00 PM (17:00)

            if (currentMinutes >= afternoonCutoff) {
                // All slots for today have closed
                morningOption.disabled = true;
                morningOption.textContent = `${morningBaseText} — Closed`;

                afternoonOption.disabled = true;
                afternoonOption.textContent = `${afternoonBaseText} — Closed`;

                timeSelect.value = "";

                // Calculate tomorrow's date for convenient 1-click action
                const tomorrow = new Date(now);
                tomorrow.setDate(now.getDate() + 1);
                const tYear = tomorrow.getFullYear();
                const tMonth = String(tomorrow.getMonth() + 1).padStart(2, '0');
                const tDay = String(tomorrow.getDate()).padStart(2, '0');
                const tomorrowStr = `${tYear}-${tMonth}-${tDay}`;
                const tomorrowFormatted = tomorrow.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });

                if (noticeContainer) {
                    noticeContainer.className = "mt-3 block";
                    noticeContainer.innerHTML = `
                        <div class="p-3 bg-amber-50 border border-amber-200/80 rounded-xl text-xs text-amber-900 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
                            <div class="flex items-start gap-2.5">
                                <i class="bi bi-clock-history text-amber-600 text-sm mt-0.5 shrink-0"></i>
                                <div>
                                    <p class="font-bold text-amber-950">All delivery time slots for today have ended.</p>
                                    <p class="text-amber-800 text-[11px] mt-0.5">Orders for today close at 5:00 PM. Please select tomorrow or a later date to schedule fulfillment.</p>
                                </div>
                            </div>
                            <button type="button" id="btn-pick-tomorrow" class="shrink-0 px-3 py-1.5 bg-amber-600 hover:bg-amber-700 active:scale-95 text-white font-bold rounded-lg text-xs transition-all shadow-xs flex items-center justify-center gap-1.5 cursor-pointer">
                                <i class="bi bi-calendar-check text-xs"></i>
                                <span>Choose Tomorrow (${tomorrowFormatted})</span>
                            </button>
                        </div>
                    `;

                    const btnTomorrow = document.getElementById('btn-pick-tomorrow');
                    if (btnTomorrow) {
                        btnTomorrow.onclick = function() {
                            dateInput.value = tomorrowStr;
                            updateScheduleSlots();
                        };
                    }
                }
            } else if (currentMinutes >= morningCutoff) {
                // Morning slot has passed; Afternoon is open
                morningOption.disabled = true;
                morningOption.textContent = `${morningBaseText} — Unavailable (Passed)`;

                afternoonOption.disabled = false;
                afternoonOption.textContent = afternoonBaseText;

                // Auto-select the next valid available time slot (Afternoon)
                timeSelect.value = "13:00:00";

                if (noticeContainer) {
                    noticeContainer.className = "mt-3 block";
                    noticeContainer.innerHTML = `
                        <div class="p-2.5 bg-sky-50 border border-sky-100 rounded-xl text-xs text-sky-800 flex items-center gap-2">
                            <i class="bi bi-info-circle-fill text-sky-600 shrink-0"></i>
                            <span>The morning delivery window has passed for today. <strong>Afternoon (01:00 PM - 05:00 PM)</strong> has been auto-selected.</span>
                        </div>
                    `;
                }
            } else {
                // Both Morning and Afternoon slots are open
                morningOption.disabled = false;
                morningOption.textContent = morningBaseText;

                afternoonOption.disabled = false;
                afternoonOption.textContent = afternoonBaseText;

                if (!timeSelect.value || (timeSelect.selectedOptions[0] && timeSelect.selectedOptions[0].disabled)) {
                    timeSelect.value = "08:00:00";
                }

                if (noticeContainer) {
                    noticeContainer.className = "mt-3 hidden";
                    noticeContainer.innerHTML = "";
                }
            }
        } else {
            // Future date selected: all time slots available
            morningOption.disabled = false;
            morningOption.textContent = morningBaseText;

            afternoonOption.disabled = false;
            afternoonOption.textContent = afternoonBaseText;

            if (!timeSelect.value || (timeSelect.selectedOptions[0] && timeSelect.selectedOptions[0].disabled)) {
                timeSelect.value = "08:00:00";
            }

            if (noticeContainer) {
                noticeContainer.className = "mt-3 hidden";
                noticeContainer.innerHTML = "";
            }
        }
    }

    const scheduleDateInput = document.getElementById('schedule_date');
    const scheduleTimeSelect = document.getElementById('schedule_time');

    if (scheduleDateInput) {
        scheduleDateInput.addEventListener('change', updateScheduleSlots);
        scheduleDateInput.addEventListener('input', updateScheduleSlots);
    }

    if (scheduleTimeSelect) {
        scheduleTimeSelect.addEventListener('change', function() {
            const selectedOpt = scheduleTimeSelect.options[scheduleTimeSelect.selectedIndex];
            if (selectedOpt && selectedOpt.disabled) {
                updateScheduleSlots();
            }
        });
    }

    const checkoutForm = document.getElementById('checkout-form');
    if (checkoutForm) {
        checkoutForm.addEventListener('submit', function(e) {
            const checkedOrderType = document.querySelector('input[name="order_type"]:checked');
            const selectedOrderType = checkedOrderType ? checkedOrderType.value : 'Pickup';
            const roundedSubtotal = Math.round(subtotal * 100) / 100;

            if (selectedOrderType === 'Delivery' && roundedSubtotal < minimumOrderSubtotal) {
                e.preventDefault();
                const remaining = Math.max(0, Math.round((minimumOrderSubtotal - roundedSubtotal) * 100) / 100);
                const message = `Home Delivery requires a minimum order of ₱${formatCurrency(minimumOrderSubtotal)} (add ₱${formatCurrency(remaining)} more), or select Store Pick-up with no minimum.`;
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Delivery Minimum Requirement',
                        text: message,
                        confirmButtonColor: '#0ea5e9'
                    });
                } else {
                    alert(message);
                }
                return false;
            }

            const timeSelect = document.getElementById('schedule_time');
            const selectedOpt = timeSelect ? timeSelect.options[timeSelect.selectedIndex] : null;
            if (!timeSelect || !timeSelect.value || (selectedOpt && selectedOpt.disabled)) {
                e.preventDefault();
                alert('Please select an available delivery date and time slot.');
                if (scheduleDateInput) scheduleDateInput.focus();
                return false;
            }

            const checkedPayment = document.querySelector('input[name="payment_method"]:checked');
            const selectedPayment = checkedPayment ? checkedPayment.value : 'cod';
            if (selectedPayment === 'online') {
                const receiptInput = document.getElementById('payment_receipt');
                const receiptError = document.getElementById('payment-receipt-client-error');
                if (!receiptInput || !receiptInput.files || receiptInput.files.length === 0) {
                    e.preventDefault();
                    if (receiptError) receiptError.classList.remove('hidden');
                    const receiptSection = document.getElementById('online-payment-receipt-section');
                    if (receiptSection) receiptSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return false;
                }
            }
        });
    }

    // Call on load
    document.addEventListener('DOMContentLoaded', () => {
        toggleFulfillmentMode();
        if (document.getElementById('checkout_delivery_barangay')?.value) {
            onCheckoutBarangayChange();
        }
        updateScheduleSlots();
        enforceMinimumOrderUI();
    });
</script>
@endsection
