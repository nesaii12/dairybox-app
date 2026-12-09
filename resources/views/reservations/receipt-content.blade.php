@php
    $items = $reservation->lineItems();
    $isCustomerView = ($viewerRole ?? (auth()->user()?->role === 'customer' ? 'customer' : 'admin')) === 'customer';
    $displayStatus = $isCustomerView ? $reservation->customerStatusLabel() : $reservation->status;
    $statusStyles = [
        'Pending' => 'bg-amber-50 text-amber-800 border-amber-200',
        'Preparing' => 'bg-sky-50 text-sky-700 border-sky-200',
        'Confirmed' => 'bg-sky-50 text-sky-700 border-sky-200',
        'Ready for Pickup' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
        'Out for Delivery' => 'bg-orange-50 text-orange-700 border-orange-200',
        'Completed' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'Cancelled' => 'bg-rose-50 text-rose-700 border-rose-200',
    ];
    $badgeClass = $statusStyles[$displayStatus] ?? 'bg-slate-100 text-slate-700 border-slate-200';
    $fulfillmentOption = $reservation->fulfillmentOptionLabel();
    $productSubtotal = $reservation->productSubtotal();
    $deliveryFee = (float) ($reservation->delivery_fee ?? 0.00);
@endphp

<div id="reservationReceiptCard" class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden print:shadow-none print:border-slate-300">
    <!-- Simple Receipt Header -->
    <div class="px-6 py-5 border-b border-slate-200 bg-slate-50/70 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-white border border-slate-200 p-1.5 flex items-center justify-center shrink-0">
                <img src="{{ asset('images/dairybox-icon.png') }}" alt="DairyBox" class="w-full h-full object-contain">
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-sky-700">Official Reservation Receipt</p>
                <span class="font-mono text-base font-extrabold text-slate-900 block">{{ $reservation->reservation_code }}</span>
            </div>
        </div>

        <span class="self-start sm:self-auto inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border {{ $badgeClass }}">
            {{ $displayStatus }}
        </span>
    </div>

    <!-- Essential Receipt Details -->
    <div class="p-6 space-y-5 text-xs">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Customer Name</span>
                <span class="text-sm font-bold text-slate-900 block mt-0.5">{{ $reservation->customer_name }}</span>
            </div>

            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Reservation Date &amp; Time</span>
                <span class="text-sm font-bold text-slate-900 block mt-0.5">
                    {{ $reservation->pickup_date->format('M d, Y') }}
                    @if($reservation->formatted_pickup_time)
                        &middot; {{ $reservation->formatted_pickup_time }}
                    @endif
                </span>
            </div>

            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Pick-up or Delivery</span>
                <span class="text-sm font-bold text-slate-900 block mt-0.5">{{ $fulfillmentOption }}</span>
                @if($fulfillmentOption === 'Delivery' && $reservation->delivery_address)
                    <span class="text-[11px] text-slate-500 block mt-0.5">{{ $reservation->delivery_address }}</span>
                @endif
            </div>
        </div>

        <!-- Reserved Products & Quantities -->
        <div class="space-y-2">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Reserved Products</h2>
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-left text-xs divide-y divide-slate-100">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-2.5 font-bold text-slate-600">Product</th>
                            <th class="px-4 py-2.5 text-center font-bold text-slate-600">Quantity</th>
                            <th class="px-4 py-2.5 text-right font-bold text-slate-600">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach($items as $item)
                            <tr>
                                <td class="px-4 py-3 font-bold text-slate-900">
                                    {{ $item['product_name'] }}
                                    <span class="text-slate-500 font-normal">({{ $item['size'] }})</span>
                                </td>
                                <td class="px-4 py-3 text-center font-bold text-slate-900">{{ $item['quantity'] }} pcs</td>
                                <td class="px-4 py-3 text-right font-bold text-slate-900">₱{{ number_format((float) $item['subtotal'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Essential Payment Summary -->
        <div class="rounded-2xl border border-slate-200 bg-slate-50/60 p-4 space-y-2">
            @if($reservation->downpayment_method)
                <div class="flex items-center justify-between py-1 border-b border-slate-200/70">
                    <span class="text-slate-600 font-medium">Payment Method</span>
                    <span class="text-xs font-bold text-slate-900">{{ $reservation->paymentMethodDisplayLabel() }}</span>
                </div>
            @endif

            <div class="flex items-center justify-between py-1 border-b border-slate-200/70">
                <span class="text-slate-600 font-medium">Products Subtotal</span>
                <span class="text-xs font-bold text-slate-900">₱{{ number_format($productSubtotal, 2) }}</span>
            </div>

            <div class="flex items-center justify-between py-1 border-b border-slate-200/70">
                <span class="text-slate-600 font-medium">Delivery Fee</span>
                @if($reservation->isDelivery())
                    @if($deliveryFee > 0)
                        <span class="text-xs font-bold text-slate-900">₱{{ number_format($deliveryFee, 2) }}</span>
                    @else
                        <span class="text-xs font-bold text-emerald-700">Free (₱0.00)</span>
                    @endif
                @else
                    <span class="text-xs font-semibold text-slate-500">₱0.00 (Pick-up)</span>
                @endif
            </div>

            <div class="flex items-center justify-between py-1 border-b border-slate-200/70">
                <span class="text-slate-800 font-bold">Total Amount</span>
                <span class="text-sm font-extrabold text-slate-900">₱{{ number_format((float) $reservation->total_amount, 2) }}</span>
            </div>

            <div class="flex items-center justify-between py-1 border-b border-slate-200/70">
                <span class="text-emerald-700 font-semibold">
                    {{ $reservation->isFullPaymentPreference() ? 'Full Payment (100%)' : '50% Downpayment' }}
                </span>
                <span class="text-sm font-extrabold text-emerald-700">₱{{ number_format((float) $reservation->down_payment, 2) }}</span>
            </div>

            <div class="flex items-center justify-between pt-1">
                <span class="text-slate-900 font-bold">Remaining Balance</span>
                <span class="text-base font-black text-slate-900">₱{{ number_format((float) $reservation->remaining_balance, 2) }}</span>
            </div>
        </div>
    </div>
</div>
