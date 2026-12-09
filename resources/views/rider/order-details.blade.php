@extends('layouts.rider')

@section('title', 'Order #' . $order->order_number)

@section('content')
<!-- Top Back Navigation & Header -->
<div class="mb-5">
    <a href="{{ route('rider.dashboard') }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-600 hover:text-sky-700 transition mb-2.5">
        <i class="bi bi-arrow-left"></i>
        <span>Back to Deliveries</span>
    </a>
    <div class="flex items-start justify-between gap-3">
        <div>
            <span class="text-xs font-semibold text-slate-500 block">Order Details</span>
            <h1 class="text-lg font-extrabold text-slate-900 font-mono leading-tight mt-0.5">#{{ $order->order_number }}</h1>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            @if((int) $order->rider_id === (int) auth()->id())
                <x-chat-button
                    type="order"
                    :id="$order->id"
                    :label="'Order #' . $order->order_number"
                    :unread="$order->unreadChatCountFor('rider')"
                    size="xs"
                    variant="amber" />
            @endif
            <span class="inline-flex items-center text-xs font-bold px-2.5 py-1 rounded-full border {{ $order->statusBadgeClasses() }}">
                {{ $order->statusBadgeLabel() }}
            </span>
        </div>
    </div>
</div>

@php
    $isResOrder = $order->isReservationOrder();
    $resDownPayment = (float) ($order->down_payment_paid ?? 0);
    $codCollectible = $order->collectibleCodAmount();
    $hasPendingCod = $order->hasPendingBalance();
    $displayCustomerName = $order->reservation?->customer_name ?? $customer->name;
    $displayCustomerPhone = $order->reservation?->contact_number ?? $customer->phone;
@endphp

<div class="space-y-4">
    <!-- Active Delivery Step Controls (Placed at top when assigned so rider doesn't have to hunt) -->
    @if($order->delivery && $order->delivery->rider_id === auth()->id() && in_array($order->delivery->delivery_status, ['Out for Delivery', 'Assigned']))
        <div class="bg-white rounded-2xl border border-slate-200/90 p-4 sm:p-5 shadow-xs space-y-3">
            <h2 class="text-sm font-bold text-slate-900">Delivery Actions</h2>

            @if(!$order->delivery->arrived_at)
                <p class="text-xs text-slate-600">
                    Step 1: Tap <strong class="text-slate-800">Arrived at Destination</strong> when you reach the customer to notify them directly.
                </p>
                <form action="{{ route('rider.deliveries.markArrived', $order->delivery->id) }}" method="POST" class="w-full">
                    @csrf
                    <button type="submit" class="w-full flex items-center justify-center gap-2 py-3 px-4 rounded-xl text-sm font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer">
                        <i class="bi bi-geo-alt-fill"></i>
                        <span>Arrived at Destination</span>
                    </button>
                </form>

                <form action="{{ route('rider.deliveries.updateStatus', $order->delivery->id) }}" method="POST" class="w-full">
                    @csrf
                    <input type="hidden" name="status" value="Delivered">
                    <button type="submit" class="w-full flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl text-xs font-bold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 transition cursor-pointer">
                        <i class="bi bi-check2-circle text-sm"></i>
                        <span>Confirm Delivered</span>
                    </button>
                </form>
            @else
                <div class="bg-emerald-50 border border-emerald-200 rounded-xl py-2.5 px-3.5 flex items-center justify-between gap-2 text-xs text-emerald-900">
                    <span class="flex items-center gap-2 font-bold">
                        <i class="bi bi-check-circle-fill text-emerald-600 text-sm"></i>
                        <span>Arrived at Destination · Customer notified</span>
                    </span>
                    <span class="font-mono font-semibold text-emerald-800 shrink-0">{{ $order->delivery->arrived_at->timezone('Asia/Manila')->format('h:i A') }}</span>
                </div>

                <p class="text-xs text-slate-600">
                    Step 2: Hand over the order{{ $hasPendingCod ? ' and collect ₱' . number_format($codCollectible, 2) : '' }}, then tap <strong class="text-slate-800">Confirm Delivered</strong>.
                </p>

                <form action="{{ route('rider.deliveries.updateStatus', $order->delivery->id) }}" method="POST" class="w-full">
                    @csrf
                    <input type="hidden" name="status" value="Delivered">
                    <button type="submit" class="w-full flex items-center justify-center gap-2 py-3 px-4 rounded-xl text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition cursor-pointer">
                        <i class="bi bi-check2-circle text-base"></i>
                        <span>Confirm Delivered</span>
                    </button>
                </form>
            @endif
        </div>
    @endif

    <!-- Customer Contact Card -->
    <div class="bg-white rounded-2xl border border-slate-200/90 p-4 sm:p-5 shadow-xs space-y-4">
        <div class="flex items-center gap-3 pb-3.5 border-b border-slate-100">
            <div class="w-11 h-11 rounded-xl bg-sky-600 text-white font-bold flex items-center justify-center text-base shrink-0">
                @if($customer->avatar)
                    <img src="{{ asset('storage/' . $customer->avatar) }}" alt="{{ $displayCustomerName }}" class="w-full h-full object-cover rounded-xl">
                @else
                    {{ strtoupper(substr($displayCustomerName, 0, 1)) }}
                @endif
            </div>
            <div class="flex-1 min-w-0">
                <h2 class="text-sm font-bold text-slate-900 truncate">{{ $displayCustomerName }}</h2>
                <p class="text-xs text-slate-500 truncate mt-0.5">{{ $customer->email }}</p>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-2.5">
            <div class="bg-slate-50 p-2.5 rounded-xl border border-slate-100 text-center">
                <span class="block text-[11px] font-medium text-slate-500">Member Since</span>
                <span class="text-xs font-bold text-slate-800 mt-0.5 block">{{ $customer->created_at->format('M Y') }}</span>
            </div>
            <div class="bg-slate-50 p-2.5 rounded-xl border border-slate-100 text-center">
                <span class="block text-[11px] font-medium text-slate-500">Completed Orders</span>
                <span class="text-xs font-bold text-emerald-700 mt-0.5 block">{{ $completedOrdersCount }}</span>
            </div>
        </div>

        <div>
            <span class="block text-xs font-bold text-slate-700 mb-2">Contact Customer</span>
            <a href="mailto:{{ $customer->email }}" class="w-full flex items-center justify-center gap-2 p-2.5 bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-xl text-slate-700 transition">
                <i class="bi bi-envelope-fill text-sm"></i>
                <span class="text-xs font-semibold">Email</span>
            </a>
            @if($displayCustomerPhone)
                <p class="text-center text-xs text-slate-600 font-mono mt-2">
                    Phone: <span class="font-bold text-slate-900 select-all">{{ $displayCustomerPhone }}</span>
                </p>
            @endif
        </div>
    </div>

    <!-- Delivery Address & Schedule Card -->
    <div class="bg-white rounded-2xl border border-slate-200/90 p-4 sm:p-5 shadow-xs space-y-3">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900 flex items-center gap-1.5">
                <i class="bi bi-geo-alt-fill text-sky-600"></i>
                <span>Delivery Address</span>
            </h2>
            <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($order->delivery_address) }}" target="_blank" rel="noopener noreferrer"
               class="inline-flex items-center gap-1.5 text-xs font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 px-3 py-1.5 rounded-xl border border-sky-200 transition">
                <i class="bi bi-map-fill"></i>
                <span>Open Maps</span>
            </a>
        </div>
        <p class="text-sm font-semibold text-slate-800 leading-relaxed bg-slate-50 p-3.5 rounded-xl border border-slate-100 select-all">
            {{ $order->delivery_address }}
        </p>

        <div class="grid grid-cols-2 gap-2.5">
            <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                <span class="block text-[11px] font-medium text-slate-500">Scheduled Date</span>
                <span class="text-xs font-bold text-slate-800 mt-1 block">
                    {{ $order->schedule_date ? $order->schedule_date->format('M d, Y') : 'Today' }}
                </span>
            </div>
            <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                <span class="block text-[11px] font-medium text-slate-500">Time Window</span>
                <span class="text-xs font-bold text-slate-800 mt-1 block">
                    {{ $order->schedule_time ? \Carbon\Carbon::parse($order->schedule_time)->format('h:i A') : 'Flexible Window' }}
                </span>
            </div>
        </div>

        @if(\Illuminate\Support\Facades\Schema::hasTable('order_reschedule_requests') && $order->latestRescheduleRequest)
            @php
                $riderResched = $order->latestRescheduleRequest;
            @endphp
            @if($riderResched->isApproved())
                <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-900 flex items-center justify-between gap-2">
                    <span class="font-bold">Rescheduled Delivery</span>
                    <span class="font-semibold">{{ $riderResched->formattedRequestedSchedule() }}</span>
                </div>
            @elseif($riderResched->isPending())
                <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                    <span class="font-bold">Reschedule Pending Admin Approval:</span>
                    <span>Requested {{ $riderResched->formattedRequestedSchedule() }}</span>
                </div>
            @endif
        @endif
    </div>

    <!-- Payment & Collection Card -->
    <div class="bg-white rounded-2xl border border-slate-200/90 p-4 sm:p-5 shadow-xs space-y-3">
        <div class="flex items-center justify-between gap-3">
            <div>
                <span class="text-xs font-medium text-slate-500 block">Payment Method</span>
                <span class="text-sm font-bold text-slate-900 mt-0.5 block">
                    {{ $isResOrder ? ($hasPendingCod ? 'Reservation COD Balance' : 'Reservation Fully Paid') : $order->paymentMethodLabel() }}
                </span>
            </div>
            <div class="text-right">
                @if(!$hasPendingCod)
                    <span class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2.5 py-1 rounded-lg">
                        <i class="bi bi-check-circle-fill"></i>
                        <span>{{ $isResOrder ? 'Fully Paid · ₱0.00' : 'Paid · ₱0.00 to collect' }}</span>
                    </span>
                @else
                    <span class="block text-[11px] font-bold text-amber-800">Collect Cash (COD)</span>
                    <span class="text-lg font-black text-slate-950">₱{{ number_format($codCollectible, 2) }}</span>
                @endif
            </div>
        </div>

        @if($isResOrder)
            <div class="pt-3 border-t border-slate-100 space-y-1.5 text-xs">
                <div class="flex justify-between">
                    <span class="text-slate-600">Down Payment Paid</span>
                    <span class="font-bold text-emerald-700">₱{{ number_format($resDownPayment, 2) }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-600">Delivery Fee</span>
                    <span class="font-bold {{ (float) $order->delivery_fee > 0 ? 'text-slate-900' : 'text-emerald-700' }}">
                        {{ (float) $order->delivery_fee > 0 ? '₱' . number_format((float) $order->delivery_fee, 2) : 'Free' }}
                    </span>
                </div>
                <div class="flex justify-between font-bold">
                    <span class="text-slate-900">Balance to Collect</span>
                    <span class="{{ $hasPendingCod ? 'text-amber-800' : 'text-emerald-700' }}">
                        {{ $hasPendingCod ? '₱' . number_format($codCollectible, 2) : '₱0.00 (Fully Paid)' }}
                    </span>
                </div>
            </div>
        @endif
    </div>

    <!-- Order Items Card -->
    <div class="bg-white rounded-2xl border border-slate-200/90 p-4 sm:p-5 shadow-xs space-y-3">
        <h2 class="text-sm font-bold text-slate-900 pb-2 border-b border-slate-100">
            Order Items ({{ $order->orderItems->count() }})
        </h2>
        <div class="space-y-2">
            @foreach($order->orderItems as $item)
                <div class="flex items-center justify-between text-xs py-1.5 border-b border-slate-100 last:border-0">
                    <div class="min-w-0 pr-3">
                        <p class="font-bold text-slate-900 truncate">{{ $item->product ? $item->product->product_name : 'Dairy Product' }}</p>
                        <p class="text-xs text-slate-500">{{ $item->product?->size }} &bull; ₱{{ number_format((float) ($item->price ?? $item->unit_price ?? 0), 2) }}</p>
                    </div>
                    <div class="text-right shrink-0">
                        <span class="text-xs font-bold bg-slate-100 text-slate-700 px-2 py-0.5 rounded-md">x{{ $item->quantity }}</span>
                        <p class="text-xs font-bold text-slate-900 mt-0.5">₱{{ number_format($item->subtotal, 2) }}</p>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="pt-3 border-t border-slate-100 space-y-1.5 text-xs text-slate-600">
            <div class="flex justify-between">
                <span>Subtotal</span>
                <span class="font-semibold text-slate-800">₱{{ number_format($order->subtotal, 2) }}</span>
            </div>
            <div class="flex justify-between">
                <span>Delivery Fee</span>
                <span class="font-semibold text-slate-800">₱{{ number_format($order->delivery_fee, 2) }}</span>
            </div>
            <div class="flex justify-between text-sm font-extrabold text-slate-900 pt-2 border-t border-slate-100">
                <span>Total Amount</span>
                <span class="text-sky-700">₱{{ number_format($order->total_amount, 2) }}</span>
            </div>
        </div>
    </div>
</div>
@endsection
