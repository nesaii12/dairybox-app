@extends('layouts.admin')

@section('title', 'Order Details ' . $order->order_number)
@section('page_title', 'Order Details')

@section('content')
@php
    $isWalkIn = $order->order_type === 'Walk-in';
    $isDelivery = $order->order_type === 'Delivery';
    $isPickup = $order->order_type === 'Pickup';
    $isTerminal = $order->isDelivered() || $order->isCancelled();
    $customerEmail = $order->customer?->email;
    $showEmail = $customerEmail && !str_ends_with($customerEmail, '@dairybox.local');
    $needsPaymentApproval = $order->requiresPaymentApprovalBeforeProceeding();
    $receiptUrl = $order->paymentReceiptUrl();
    $rejectionReason = $order->paymentRejectionReason();
@endphp

<!-- Page Header -->
<div class="mb-6 print:hidden">
    <a href="{{ route('admin.orders.index') }}" class="inline-flex items-center text-xs font-semibold text-slate-500 hover:text-slate-900 transition-colors">
        <i class="bi bi-arrow-left mr-1.5"></i> Back to Orders
    </a>

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mt-2">
        <div class="flex items-center flex-wrap gap-2.5">
            <h2 class="text-2xl font-black text-slate-900">Order #{{ $order->order_number }}</h2>
            <span id="orderHeaderStatusBadge" class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold border {{ $order->statusBadgeClasses() }}">
                {{ $order->statusBadgeLabel() }}
            </span>
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">
                {{ $isPickup ? 'Pick-up' : $order->order_type }}
            </span>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="window.print()"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 transition cursor-pointer">
                <i class="bi bi-printer"></i>
                <span>Print Receipt</span>
            </button>

            @if(!$isWalkIn)
                <x-chat-button
                    type="order"
                    :id="$order->id"
                    :label="'Order #' . $order->order_number"
                    :unread="$order->unreadChatCountFor('admin')"
                    size="md"
                    variant="indigo">
                    Chat
                </x-chat-button>
            @endif

            @if($isDelivery)
                <a href="{{ route('admin.deliveries.index', ['search' => $order->order_number]) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 transition">
                    <i class="bi bi-truck"></i>
                    <span>Deliveries</span>
                </a>
            @endif
        </div>
    </div>
</div>

<!-- Reschedule Request Notice (Only shown when present) -->
@if($order->latestRescheduleRequest)
    @php
        $resched = $order->latestRescheduleRequest;
    @endphp
    <div class="mb-6 print:hidden rounded-2xl border p-4 {{ $resched->isPending() ? 'bg-amber-50 border-amber-200' : ($resched->isApproved() ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200') }}">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="space-y-1 text-xs">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $resched->statusBadgeClasses() }}">
                        {{ $resched->statusLabel() }}
                    </span>
                    <span class="font-bold text-slate-900">
                        {{ $resched->formattedCurrentSchedule() }} &rarr; {{ $resched->formattedRequestedSchedule() }}
                    </span>
                </div>
                @if($resched->reason)
                    <p class="text-slate-700">Reason: <span class="italic">"{{ $resched->reason }}"</span></p>
                @endif
                @if($resched->admin_note)
                    <p class="text-slate-600">Admin note: {{ $resched->admin_note }}</p>
                @endif
            </div>

            @if($resched->isPending() && $order->canBeRescheduled())
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <form action="{{ route('admin.orders.reschedule.approve', $resched->id) }}" method="POST" class="inline-flex items-center gap-2">
                        @csrf
                        <input type="text" name="admin_note" placeholder="Optional note..." maxlength="500"
                            class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 w-44 focus:outline-none focus:border-emerald-500">
                        <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition cursor-pointer">
                            Approve Schedule
                        </button>
                    </form>
                    <form action="{{ route('admin.orders.reschedule.reject', $resched->id) }}" method="POST" class="inline">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-bold text-rose-700 bg-white hover:bg-rose-100 border border-rose-200 transition cursor-pointer">
                            Reject
                        </button>
                    </form>
                </div>
            @endif
        </div>
    </div>
@endif

<!-- Cancellation Banner (Only shown when cancelled) -->
@if($order->isCancelled() && !$order->cancelled_after_arrival && !($order->delivery && $order->delivery->cancelled_after_arrival))
<div class="mb-6 print:hidden bg-rose-50 border border-rose-200 rounded-2xl p-5">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="space-y-1 text-xs">
            <div class="flex items-center gap-2 flex-wrap">
                <h3 class="text-sm font-bold text-rose-900">
                    {{ $order->isCancelledByCustomer() ? 'Order Cancelled by Customer' : 'Order Cancelled' }}
                </h3>
                @if($order->customer && $order->customer->isRestricted())
                    <span class="text-[10px] font-bold bg-rose-200 text-rose-800 px-2 py-0.5 rounded-full">Customer Restricted</span>
                @endif
            </div>
            @if($order->cancellation_reason || $order->delivery?->cancellation_reason)
                <p class="text-rose-800 font-medium">
                    <span class="font-bold">Reason:</span> "{{ $order->cancellation_reason ?? $order->delivery->cancellation_reason }}"
                </p>
            @endif
            <div>
                @if($order->customer && $order->customer->isRestricted())
                    <span class="text-rose-900 font-semibold">
                        Customer is restricted from ordering until {{ $order->customer->restricted_until->format('M d, Y h:i A') }}.
                    </span>
                @elseif($order->isDispatched())
                    <span class="text-slate-600">
                        Orders cancelled after dispatch allow restricting this customer for 3 days.
                    </span>
                @else
                    <span class="text-slate-600">
                        No restriction applied: Order was not dispatched.
                    </span>
                @endif
            </div>
        </div>

        @if($order->customer)
            <div class="flex items-center gap-2 shrink-0">
                @if($order->customer->isRestricted())
                    <form action="{{ route('admin.customers.unrestrict', $order->customer->id) }}" method="POST" onsubmit="return confirmLiftRestriction(this, '{{ addslashes($order->customer->name) }}');">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 rounded-xl text-xs font-bold transition cursor-pointer">
                            Lift Restriction
                        </button>
                    </form>
                @elseif($order->isDispatched())
                    <form action="{{ route('admin.customers.restrict', $order->customer->id) }}" method="POST" onsubmit="return confirmRestrictCustomer(this, '{{ addslashes($order->customer->name) }}', '{{ addslashes('Cancelled Order #' . $order->order_number . ': ' . ($order->cancellation_reason ?? 'Customer cancellation')) }}');">
                        @csrf
                        <input type="hidden" name="order_id" value="{{ $order->id }}">
                        <input type="hidden" name="reason" value="Cancelled Order #{{ $order->order_number }}: {{ $order->cancellation_reason ?? 'Customer cancellation' }}">
                        <button type="submit" class="px-3.5 py-2 bg-rose-600 hover:bg-rose-500 text-white rounded-xl text-xs font-bold transition cursor-pointer">
                            Restrict Customer (3 Days)
                        </button>
                    </form>
                @endif
            </div>
        @endif
    </div>
</div>
@endif

@if($order->cancelled_after_arrival || ($order->delivery && $order->delivery->cancelled_after_arrival))
<div class="mb-6 print:hidden bg-rose-50 border border-rose-200 rounded-2xl p-5">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="space-y-1 text-xs">
            <div class="flex items-center gap-2 flex-wrap">
                <h3 class="text-sm font-bold text-rose-900">Post-Arrival Cancellation</h3>
                @if($order->delivery && $order->delivery->admin_verified_at)
                    <span class="text-[10px] font-bold bg-rose-200 text-rose-800 px-2 py-0.5 rounded-full">Verified</span>
                @else
                    <span class="text-[10px] font-bold bg-amber-100 text-amber-800 px-2 py-0.5 rounded-full">Needs Review</span>
                @endif
            </div>
            <p class="text-rose-700">
                Customer cancelled after the rider arrived at the delivery address
                @if($order->delivery?->arrived_at)
                    ({{ $order->delivery->arrived_at->timezone('Asia/Manila')->format('M d, Y h:i A') }})
                @endif.
            </p>
            @if($order->cancellation_reason || $order->delivery?->cancellation_reason)
                <p class="text-rose-800 font-medium">
                    <span class="font-bold">Reason:</span> "{{ $order->cancellation_reason ?? $order->delivery->cancellation_reason }}"
                </p>
            @endif
        </div>

        @if($order->customer)
            <div class="flex items-center gap-2 shrink-0">
                @if($order->customer->isRestricted())
                    <form action="{{ route('admin.customers.unrestrict', $order->customer->id) }}" method="POST" onsubmit="return confirmLiftRestriction(this, '{{ addslashes($order->customer->name) }}');">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 rounded-xl text-xs font-bold transition cursor-pointer">
                            Lift Restriction
                        </button>
                    </form>
                @elseif($order->delivery)
                    <form action="{{ route('admin.deliveries.verifyRestrict', $order->delivery->id) }}" method="POST" onsubmit="return confirmRestrictCustomer(this, '{{ addslashes($order->customer->name) }}', '{{ addslashes('Cancelled Order #' . $order->order_number . ' after rider arrived at destination.') }}');">
                        @csrf
                        <input type="hidden" name="reason" value="Cancelled Order #{{ $order->order_number }} after rider arrived at destination.">
                        <button type="submit" class="px-3.5 py-2 bg-rose-600 hover:bg-rose-500 text-white rounded-xl text-xs font-bold transition cursor-pointer">
                            Verify &amp; Restrict Customer (3 Days)
                        </button>
                    </form>
                @else
                    <form action="{{ route('admin.customers.restrict', $order->customer->id) }}" method="POST" onsubmit="return confirmRestrictCustomer(this, '{{ addslashes($order->customer->name) }}', '{{ addslashes('Cancelled Order #' . $order->order_number . ' after rider arrived at destination.') }}');">
                        @csrf
                        <input type="hidden" name="reason" value="Cancelled Order #{{ $order->order_number }} after rider arrived at destination.">
                        <button type="submit" class="px-3.5 py-2 bg-rose-600 hover:bg-rose-500 text-white rounded-xl text-xs font-bold transition cursor-pointer">
                            Restrict Customer (3 Days)
                        </button>
                    </form>
                @endif
            </div>
        @endif
    </div>
</div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
    <!-- Left Column (2/3): Simple Order Receipt & Details -->
    <div class="lg:col-span-2 space-y-6">
        <div id="order-{{ $order->id }}" data-record-id="order-{{ $order->id }}" data-record-number="{{ $order->order_number }}"
             class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden record-highlight-target">

            <!-- Receipt Header -->
            <div class="px-6 py-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-base font-extrabold text-slate-900">Order Receipt</h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Order #{{ $order->order_number }} &middot; Placed {{ $order->created_at->format('M d, Y g:i A') }}
                    </p>
                </div>
                <div class="text-left sm:text-right">
                    <span class="text-[11px] font-semibold text-slate-500 block">Schedule</span>
                    <span class="text-xs font-bold text-slate-900">
                        {{ \Carbon\Carbon::parse($order->schedule_date)->format('M d, Y') }}
                        @if($order->schedule_time)
                            &middot; {{ \Carbon\Carbon::parse($order->schedule_time)->format('g:i A') }}
                        @endif
                    </span>
                </div>
            </div>

            <!-- Customer Information -->
            <div class="px-6 py-5 border-b border-slate-100 bg-slate-50/40">
                <h4 class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-3">Customer Information</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                    <div>
                        <span class="block text-slate-400 font-medium">Customer Name</span>
                        <div class="flex items-center gap-2 mt-0.5">
                            <span class="text-sm font-bold text-slate-900">{{ $order->customer?->name ?? 'Walk-in Customer' }}</span>
                            @if($order->customer && $order->customer->isRestricted())
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200">Restricted</span>
                            @endif
                        </div>
                    </div>

                    <div>
                        <span class="block text-slate-400 font-medium">Phone Number</span>
                        <span class="text-sm font-bold text-slate-900 font-mono mt-0.5 block">{{ $order->customer?->phone ?? 'Not provided' }}</span>
                    </div>

                    @if($showEmail)
                    <div>
                        <span class="block text-slate-400 font-medium">Email</span>
                        <span class="text-xs font-semibold text-slate-800 mt-0.5 block">{{ $customerEmail }}</span>
                    </div>
                    @endif

                    <div>
                        <span class="block text-slate-400 font-medium">Order Type</span>
                        <span class="text-xs font-bold text-slate-900 mt-0.5 block">{{ $isPickup ? 'Store Pick-up' : $order->order_type }}</span>
                    </div>

                    @if($isDelivery)
                    <div class="sm:col-span-2">
                        <span class="block text-slate-400 font-medium">Delivery Address</span>
                        <span class="text-xs font-semibold text-slate-800 mt-0.5 block">{{ $order->delivery_address ?: 'Not provided' }}</span>
                    </div>
                    @endif

                    @if($order->rider)
                    <div class="sm:col-span-2">
                        <span class="block text-slate-400 font-medium">Assigned Rider</span>
                        <span class="text-xs font-bold text-slate-900 mt-0.5 block">
                            {{ $order->rider->name }}@if($order->rider->phone) ({{ $order->rider->phone }})@endif
                        </span>
                    </div>
                    @endif
                </div>
            </div>

            <!-- Ordered Products -->
            <div class="px-6 py-5 border-b border-slate-100">
                <div class="flex items-center justify-between mb-3">
                    <h4 class="text-xs font-bold text-slate-500 uppercase tracking-wider">Ordered Products</h4>
                    <span class="text-xs text-slate-500 font-semibold">
                        {{ $order->orderItems->sum('quantity') }} {{ \Illuminate\Support\Str::plural('item', $order->orderItems->sum('quantity')) }}
                    </span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="text-slate-400 border-b border-slate-100">
                            <tr>
                                <th class="pb-2.5 font-semibold">Product</th>
                                <th class="pb-2.5 font-semibold text-center">Qty</th>
                                <th class="pb-2.5 font-semibold text-right">Price</th>
                                <th class="pb-2.5 font-semibold text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($order->orderItems as $item)
                            <tr>
                                <td class="py-3 pr-3">
                                    <div class="flex items-center gap-3">
                                        <div class="h-10 w-10 rounded-lg overflow-hidden bg-slate-50 border border-slate-200 flex items-center justify-center shrink-0">
                                            @if($item->product?->image)
                                                <img src="{{ asset('storage/' . $item->product->image) }}" alt="{{ $item->product->product_name }}" class="h-full w-full object-cover">
                                            @else
                                                <i class="bi bi-image text-slate-300"></i>
                                            @endif
                                        </div>
                                        <div>
                                            <span class="block text-sm font-bold text-slate-900">{{ $item->product?->product_name ?? 'Product' }}</span>
                                            @if($item->product?->size)
                                                <span class="text-[11px] text-slate-500">Size: {{ $item->product->size }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 px-2 text-center font-bold text-slate-800">{{ $item->quantity }}</td>
                                <td class="py-3 px-2 text-right text-slate-600">₱{{ number_format((float) $item->price, 2) }}</td>
                                <td class="py-3 pl-2 text-right font-extrabold text-slate-900">
                                    ₱{{ number_format((float) $item->subtotal, 2) }}
                                    @if(round((float) $item->price * (int) $item->quantity, 2) > round((float) $item->subtotal, 2))
                                        <span class="block text-[10px] font-bold text-emerald-700">5% Bulk Discount</span>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Totals & Payment Method Summary -->
            <div class="px-6 py-5 space-y-2.5 text-xs">
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Payment Method</span>
                    <span class="font-bold text-slate-900">{{ $order->paymentMethodLabel() }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Payment Date</span>
                    <span class="font-semibold text-slate-800">{{ $order->paymentDate()?->format('M d, Y g:i A') ?? '—' }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Payment Status</span>
                    <span id="orderReceiptPaymentBadge" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $order->paymentStatusBadgeClasses() }}">
                        {{ $order->paymentStatusLabel() }}
                    </span>
                </div>
                <div class="border-t border-slate-100 pt-2.5 flex items-center justify-between">
                    <span class="text-slate-500">Subtotal</span>
                    <span class="font-semibold text-slate-900">₱{{ number_format((float) $order->subtotal, 2) }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Delivery Fee</span>
                    @if($isDelivery && (float) $order->delivery_fee == 0)
                        <span class="font-bold text-emerald-600">Free Delivery</span>
                    @else
                        <span class="font-semibold text-slate-900">₱{{ number_format((float) $order->delivery_fee, 2) }}</span>
                    @endif
                </div>
                <div class="border-t border-slate-200 pt-3 flex items-center justify-between">
                    <span class="text-sm font-extrabold text-slate-900">Total Amount</span>
                    <span class="text-lg font-black text-sky-600">₱{{ number_format((float) $order->total_amount, 2) }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column (1/3): Payment Verification, Order Status & Rider Assignment -->
    <div class="lg:col-span-1 space-y-5 print:hidden">

        <!-- 1. Online Payment Receipt & Verification Card -->
        @if($order->isOnlinePayment())
        <div class="bg-white rounded-2xl border {{ $order->isPaymentPendingVerification() ? 'border-amber-300' : ($order->isPaymentRejected() ? 'border-rose-200' : 'border-slate-200/80') }} p-5 shadow-xs space-y-4">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-slate-900">Payment Receipt</h3>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $order->paymentStatusBadgeClasses() }}">
                    {{ $order->paymentStatusLabel() }}
                </span>
            </div>

            <!-- Essential Payment Receipt Details -->
            <div class="space-y-2 rounded-xl bg-slate-50/80 border border-slate-100 p-3.5 text-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-slate-500">Order Number</span>
                    <span class="font-mono font-bold text-slate-900">#{{ $order->order_number }}</span>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-slate-500">Customer Name</span>
                    <span class="font-bold text-slate-900 text-right">{{ $order->customer?->name ?? 'Walk-in Customer' }}</span>
                </div>
                <div class="pt-1.5 border-t border-slate-200/70">
                    <span class="block text-slate-500 mb-1">Products Ordered</span>
                    <ul class="space-y-1">
                        @foreach($order->orderItems as $receiptItem)
                            <li class="flex items-center justify-between gap-2 text-slate-800">
                                <span class="font-semibold truncate">{{ $receiptItem->product?->product_name ?? 'Product' }}</span>
                                <span class="font-bold text-slate-600 shrink-0">&times; {{ $receiptItem->quantity }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70">
                    <span class="text-slate-500">Total Amount</span>
                    <span class="font-black text-sky-600 text-sm">₱{{ number_format((float) $order->total_amount, 2) }}</span>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-slate-500">Payment Method</span>
                    <span class="font-bold text-slate-900 text-right">{{ $order->paymentMethodLabel() }}</span>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-slate-500">Payment Date</span>
                    <span class="font-semibold text-slate-800 text-right">{{ $order->paymentDate()?->format('M d, Y g:i A') ?? '—' }}</span>
                </div>
            </div>

            <!-- Single Uploaded Payment Proof -->
            @if($receiptUrl)
                <div class="space-y-2">
                    <span class="block text-xs font-bold text-slate-700">Payment Proof</span>
                    <a href="{{ $receiptUrl }}" target="_blank" rel="noopener"
                       class="block rounded-xl overflow-hidden border border-slate-200 bg-slate-50 hover:opacity-95 transition">
                        <img src="{{ $receiptUrl }}" alt="Payment Proof for Order {{ $order->order_number }}" class="w-full max-h-60 object-contain bg-slate-50">
                    </a>
                    <a href="{{ $receiptUrl }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-semibold text-sky-600 hover:text-sky-700">
                        <i class="bi bi-box-arrow-up-right"></i>
                        <span>View full image</span>
                    </a>
                </div>
            @elseif(!$order->isXenditPayment())
                <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                    No payment proof image uploaded yet.
                </div>
            @endif

            @if($order->isPaid())
                <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-900 font-medium flex items-center gap-2">
                    <i class="bi bi-check-circle-fill text-emerald-600 text-sm"></i>
                    <span>Payment verified and marked as Paid.</span>
                </div>
            @elseif($order->isPaymentRejected())
                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-900 space-y-1">
                    <span class="font-bold block">Payment Rejected</span>
                    @if($rejectionReason)
                        <p class="text-rose-800">Reason: "{{ $rejectionReason }}"</p>
                    @endif
                    <p class="text-[11px] text-rose-700">Waiting for the customer to upload a replacement receipt.</p>
                </div>
            @elseif(!$order->isCancelled() && $receiptUrl)
                <div class="space-y-2 pt-1">
                    <form action="{{ route('admin.orders.payment.approve', $order->id) }}" method="POST">
                        @csrf
                        <button type="submit"
                            class="w-full py-2.5 px-4 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition cursor-pointer flex items-center justify-center gap-1.5">
                            <i class="bi bi-check-circle-fill"></i>
                            <span>Approve Payment</span>
                        </button>
                    </form>

                    <button type="button" onclick="toggleRejectPaymentForm()"
                        class="w-full py-2.5 px-4 rounded-xl text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition cursor-pointer flex items-center justify-center gap-1.5">
                        <i class="bi bi-x-circle"></i>
                        <span>Reject Payment</span>
                    </button>

                    <form id="reject-payment-form" action="{{ route('admin.orders.payment.reject', $order->id) }}" method="POST"
                          class="{{ $errors->has('rejection_reason') ? '' : 'hidden' }} space-y-2.5 pt-2 border-t border-slate-100">
                        @csrf
                        <div>
                            <label for="rejection_reason" class="block text-xs font-semibold text-rose-800 mb-1">
                                Rejection Reason <span class="text-rose-500">*</span>
                            </label>
                            <textarea name="rejection_reason" id="rejection_reason" rows="2" required maxlength="200"
                                placeholder="State why this payment proof was rejected..."
                                class="block w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-900 focus:outline-none focus:border-rose-500 focus:bg-white resize-none">{{ old('rejection_reason') }}</textarea>
                            @error('rejection_reason')
                                <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                        <button type="submit"
                            class="w-full py-2 px-4 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 transition cursor-pointer">
                            Confirm Rejection
                        </button>
                    </form>
                </div>
            @endif
        </div>
        @endif

        <!-- 2. Update Order Status Card -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs space-y-4">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-slate-900">Order Status</h3>
                <span id="orderCardStatusBadge" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $order->statusBadgeClasses() }}">
                    {{ $order->statusBadgeLabel() }}
                </span>
            </div>

            <div id="orderStatusCardBody" class="space-y-3.5">
            @if(!$isTerminal)
                @if($needsPaymentApproval)
                    <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 leading-relaxed">
                        <strong>Payment verification required:</strong> Approve the customer's online payment receipt above before moving this order to Preparing, Out for Delivery, or Delivered.
                    </div>
                @endif

                <form id="adminStatusUpdateForm" action="{{ route('admin.orders.updateStatus', $order->id) }}" method="POST" onsubmit="return validateAdminStatusUpdate(event)" class="space-y-3.5">
                    @csrf

                    @if($isDelivery && !$order->rider_id && !$needsPaymentApproval)
                        <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 leading-relaxed">
                            Assign a rider below before marking this order as <strong>Out for Delivery</strong> or <strong>Delivered</strong>.
                        </div>
                    @endif

                    <div>
                        <label for="order_status" class="block text-xs font-semibold text-slate-700 mb-1.5">Update Status</label>
                        <select name="order_status" id="order_status" required onchange="toggleAdminCancellationReason(this.value)"
                            class="block w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/15 focus:border-sky-500 text-xs font-semibold cursor-pointer">

                            @if($needsPaymentApproval)
                                <option value="Cancelled">Cancel Order</option>
                            @else
                                <option value="Preparing" {{ $order->order_status === 'Preparing' ? 'selected' : '' }}>Preparing</option>
                                @if($isPickup)
                                    <option value="Ready for Pickup" {{ $order->order_status === 'Ready for Pickup' ? 'selected' : '' }}>Ready for Pickup</option>
                                @elseif($isDelivery)
                                    <option value="Out for Delivery" {{ $order->order_status === 'Out for Delivery' ? 'selected' : '' }} {{ !$order->rider_id ? 'disabled' : '' }}>
                                        Out for Delivery{{ !$order->rider_id ? ' (Assign Rider First)' : '' }}
                                    </option>
                                @endif
                                <option value="Delivered" {{ ($isDelivery && !$order->rider_id) ? 'disabled' : '' }}>
                                    Delivered{{ ($isDelivery && !$order->rider_id) ? ' (Assign Rider First)' : '' }}
                                </option>
                                <option value="Cancelled">Cancel Order</option>
                            @endif
                        </select>

                        <p id="status_no_rider_error" class="{{ $errors->has('rider_id') ? '' : 'hidden' }} mt-1.5 text-[11px] font-semibold text-rose-600">
                            Please assign a delivery rider below before setting Out for Delivery or Delivered.
                        </p>
                    </div>

                    <!-- Cancellation Reason Box (Only shown if Cancel Order is selected) -->
                    <div id="admin_cancellation_reason_box" class="{{ $needsPaymentApproval ? '' : 'hidden' }} space-y-2 pt-2 border-t border-slate-100">
                        <label for="admin_cancellation_reason" class="block text-xs font-semibold text-rose-700">
                            Cancellation Reason <span class="text-rose-500">*</span>
                        </label>
                        <textarea name="cancellation_reason" id="admin_cancellation_reason" rows="2" {{ $needsPaymentApproval ? 'required' : '' }}
                            placeholder="Enter reason for cancelling this order..."
                            class="block w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-900 focus:outline-none focus:border-rose-500 focus:bg-white resize-none"></textarea>

                        @if($order->isDispatched())
                            <label class="flex items-center gap-2 text-xs font-semibold text-rose-800 cursor-pointer pt-1">
                                <input type="checkbox" name="restrict_customer" value="1" class="h-4 w-4 rounded border-slate-300 text-rose-600">
                                <span>Restrict customer for 3 days</span>
                            </label>
                        @endif
                    </div>

                    <button type="submit" id="adminSubmitStatusBtn"
                        class="w-full py-2.5 px-4 rounded-xl text-xs font-bold text-white {{ $needsPaymentApproval ? 'bg-rose-600 hover:bg-rose-700' : 'bg-sky-600 hover:bg-sky-700' }} transition cursor-pointer">
                        <span id="adminSubmitStatusText">{{ $needsPaymentApproval ? 'Cancel Order' : 'Update Status' }}</span>
                    </button>
                </form>
            @else
                @if($order->order_status === 'Delivered - Pending Remittance')
                    <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 space-y-2">
                        <p class="font-bold">Waiting for Rider Remittance</p>
                        <p class="text-[11px] text-amber-800">
                            COD payment of ₱{{ number_format((float) $order->total_amount, 2) }} is pending remittance from {{ $order->rider?->name ?? 'Assigned Rider' }}.
                        </p>
                        @if($order->rider_id)
                            <a href="{{ route('admin.remittances.index', ['rider_id' => $order->rider_id]) }}"
                               class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-xs font-bold transition">
                                <span>Open Remittances</span>
                            </a>
                        @endif
                    </div>
                @elseif($order->order_status === 'Paid & Remitted' || $order->remittance_id)
                    <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-900">
                        <p class="font-bold">Completed &amp; Remitted</p>
                        @if($order->remittance)
                            <p class="text-[11px] text-emerald-800 mt-0.5">Ref: {{ $order->remittance->reference_no }}</p>
                        @endif
                    </div>
                @else
                    <p class="text-xs text-slate-500">This order is finalized and can no longer be updated.</p>
                @endif
            @endif
            </div>
        </div>

        <!-- 3. Assign Rider Card (Delivery Orders Only) -->
        @if($isDelivery && !$isTerminal)
        <div id="assign_rider_card" class="bg-white rounded-2xl border {{ $errors->has('rider_id') ? 'border-rose-400 ring-2 ring-rose-500/15' : 'border-slate-200/80' }} p-5 shadow-xs space-y-4">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-slate-900">Assign Rider</h3>
                @if($order->rider)
                    <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                        Assigned
                    </span>
                @else
                    <span id="no_rider_badge" class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200">
                        Unassigned
                    </span>
                @endif
            </div>

            @if($order->rider)
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 text-xs">
                    <span class="block text-slate-500">Current Rider</span>
                    <span class="font-bold text-slate-900 text-sm block mt-0.5">{{ $order->rider->name }}</span>
                    @if($order->rider->phone)
                        <span class="text-slate-600 font-mono text-[11px]">{{ $order->rider->phone }}</span>
                    @endif
                </div>
            @endif

            @if($needsPaymentApproval)
                <p class="text-xs text-slate-500">
                    Approve the online payment receipt first before assigning a delivery rider.
                </p>
            @else
                <form action="{{ route('admin.orders.assignRider', $order->id) }}" method="POST" class="space-y-3.5">
                    @csrf
                    <div>
                        <label for="rider_id" class="block text-xs font-semibold text-slate-700 mb-1.5">
                            Select Rider <span class="text-rose-500">*</span>
                        </label>
                        <select name="rider_id" id="rider_id" required
                            class="block w-full px-3 py-2.5 bg-slate-50 border {{ $errors->has('rider_id') ? 'border-rose-500' : 'border-slate-200' }} rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-500/15 focus:border-indigo-500 text-xs font-semibold cursor-pointer">
                            <option value="">-- Select Rider --</option>
                            @foreach($riders as $rider)
                                <option value="{{ $rider->id }}" {{ $order->rider_id == $rider->id ? 'selected' : '' }}>
                                    {{ $rider->name }}@if($rider->phone) ({{ $rider->phone }})@endif
                                </option>
                            @endforeach
                        </select>
                        @error('rider_id')
                            <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit"
                        class="w-full py-2.5 px-4 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 transition cursor-pointer">
                        {{ $order->rider ? 'Update Rider' : 'Assign Rider' }}
                    </button>
                </form>
            @endif
        </div>
        @endif
    </div>
</div>
@endsection

@section('scripts')
<script>
    const hasAssignedRider = @json((bool) $order->rider_id);
    const isDeliveryOrder = @json($isDelivery);

    function toggleRejectPaymentForm() {
        const form = document.getElementById('reject-payment-form');
        if (!form) return;
        form.classList.toggle('hidden');
        if (!form.classList.contains('hidden')) {
            const textarea = document.getElementById('rejection_reason');
            if (textarea) textarea.focus();
        }
    }

    function validateAdminStatusUpdate(event) {
        const statusSelect = document.getElementById('order_status');
        if (!statusSelect) return true;

        if (['Out for Delivery', 'Delivered'].includes(statusSelect.value) && !hasAssignedRider && isDeliveryOrder) {
            event.preventDefault();
            const statusError = document.getElementById('status_no_rider_error');
            const riderSelect = document.getElementById('rider_id');
            if (statusError) statusError.classList.remove('hidden');
            if (riderSelect) {
                riderSelect.scrollIntoView({ behavior: 'smooth', block: 'center' });
                riderSelect.focus();
            }
            return false;
        }

        return true;
    }

    function toggleAdminCancellationReason(status) {
        const box = document.getElementById('admin_cancellation_reason_box');
        const textarea = document.getElementById('admin_cancellation_reason');
        const btn = document.getElementById('adminSubmitStatusBtn');
        const btnText = document.getElementById('adminSubmitStatusText');
        if (!box || !btn || !btnText) return;

        if (status === 'Cancelled') {
            box.classList.remove('hidden');
            if (textarea) textarea.setAttribute('required', 'required');
            btn.classList.remove('bg-sky-600', 'hover:bg-sky-700');
            btn.classList.add('bg-rose-600', 'hover:bg-rose-700');
            btnText.textContent = 'Cancel Order';
        } else {
            box.classList.add('hidden');
            if (textarea) textarea.removeAttribute('required');
            btn.classList.remove('bg-rose-600', 'hover:bg-rose-700');
            btn.classList.add('bg-sky-600', 'hover:bg-sky-700');
            btnText.textContent = 'Update Status';
        }
    }

    function confirmRestrictCustomer(form, customerName, defaultReason) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                title: `Restrict ${customerName}?`,
                text: 'This will temporarily suspend this customer from placing orders for 3 days.',
                input: 'textarea',
                inputValue: defaultReason || '',
                inputLabel: 'Reason for Restriction',
                inputValidator: (value) => {
                    if (!value || !value.trim()) return 'A reason is required.';
                },
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Restrict (3 Days)',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#e11d48',
                cancelButtonColor: '#64748b'
            }).then((result) => {
                if (result.isConfirmed) {
                    const reasonInput = form.querySelector('input[name="reason"]');
                    if (reasonInput) reasonInput.value = result.value.trim();
                    form.submit();
                }
            });
            return false;
        }
        return confirm(`Restrict ${customerName} from ordering for 3 days?`);
    }

    function confirmLiftRestriction(form, customerName) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                title: `Lift Restriction for ${customerName}?`,
                text: 'This will restore their ability to place orders immediately.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Lift Restriction',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#0ea5e9',
                cancelButtonColor: '#64748b'
            }).then((result) => {
                if (result.isConfirmed) form.submit();
            });
            return false;
        }
        return confirm(`Restore ordering privileges for ${customerName}?`);
    }

    // Automatically synchronize Order Status in real time when the rider confirms delivery
    (function () {
        const orderId = {{ (int) $order->id }};
        const liveStatusUrl = @json(route('admin.orders.liveStatus'));
        let currentStatus = @json($order->order_status);
        let isTerminalNow = @json($isTerminal);
        let isChecking = false;

        async function checkOrderStatusLive() {
            if (isTerminalNow || isChecking || document.visibilityState === 'hidden') return;
            isChecking = true;
            try {
                const res = await fetch(`${liveStatusUrl}?order_id=${orderId}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    cache: 'no-store'
                });
                if (!res.ok) return;
                const data = await res.json();
                const ord = (data.orders || []).find(o => Number(o.id) === orderId);
                if (!ord || ord.order_status === currentStatus) return;

                currentStatus = ord.order_status;

                const headerBadge = document.getElementById('orderHeaderStatusBadge');
                if (headerBadge) {
                    headerBadge.textContent = ord.status_label;
                    headerBadge.className = `inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold border ${ord.status_classes}`;
                }

                const cardBadge = document.getElementById('orderCardStatusBadge');
                if (cardBadge) {
                    cardBadge.textContent = ord.status_label;
                    cardBadge.className = `inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${ord.status_classes}`;
                }

                const payBadge = document.getElementById('orderReceiptPaymentBadge');
                if (payBadge && ord.payment_status_label) {
                    payBadge.textContent = ord.payment_status_label;
                    payBadge.className = `inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${ord.payment_status_classes}`;
                }

                if (ord.is_terminal) {
                    isTerminalNow = true;
                    const assignCard = document.getElementById('assign_rider_card');
                    if (assignCard) assignCard.classList.add('hidden');

                    const body = document.getElementById('orderStatusCardBody');
                    if (body) {
                        if (ord.requires_remittance) {
                            body.innerHTML = `
                                <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-900 space-y-2">
                                    <p class="font-bold flex items-center gap-1.5">
                                        <i class="bi bi-check-circle-fill text-emerald-600"></i>
                                        <span>Delivered${ord.delivered_at_label ? ' · ' + ord.delivered_at_label : ''}</span>
                                    </p>
                                    <p class="text-[11px] text-emerald-800">
                                        Confirmed by rider. COD balance of ₱${ord.collectible_amount} is ready for remittance verification.
                                    </p>
                                    <a href="${ord.remittance_url}" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold transition">
                                        <span>Open Remittances</span>
                                    </a>
                                </div>
                            `;
                        } else if (ord.is_delivered) {
                            body.innerHTML = `
                                <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-900">
                                    <p class="font-bold flex items-center gap-1.5">
                                        <i class="bi bi-check-circle-fill text-emerald-600"></i>
                                        <span>Delivered${ord.delivered_at_label ? ' · ' + ord.delivered_at_label : ''}</span>
                                    </p>
                                    <p class="text-[11px] text-emerald-800 mt-0.5">Confirmed by rider. No manual update needed.</p>
                                </div>
                            `;
                        } else {
                            body.innerHTML = `<p class="text-xs text-slate-500">Order status updated to ${ord.status_label}.</p>`;
                        }
                    }
                }
            } catch (err) {
                // Silent retry on next cycle
            } finally {
                isChecking = false;
            }
        }

        if (!isTerminalNow) {
            document.addEventListener('DOMContentLoaded', () => {
                setInterval(checkOrderStatusLive, 4000);
                document.addEventListener('visibilitychange', () => {
                    if (document.visibilityState === 'visible') checkOrderStatusLive();
                });
                window.addEventListener('focus', checkOrderStatusLive);
            });
        }
    })();
</script>
@endsection
