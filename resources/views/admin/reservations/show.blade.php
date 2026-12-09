@extends('layouts.admin')

@section('title', 'Reservation ' . $reservation->reservation_code)
@section('page_title', 'Reservation Details')

@section('content')
@php
    $statusStyles = [
        'Pending' => 'bg-amber-50 text-amber-700',
        'Confirmed' => 'bg-sky-50 text-sky-700',
        'Ready for Pickup' => 'bg-indigo-50 text-indigo-700',
        'Out for Delivery' => 'bg-purple-50 text-purple-700',
        'Completed' => 'bg-emerald-50 text-emerald-700',
        'Cancelled' => 'bg-rose-50 text-rose-600',
    ];
    $paymentStyles = [
        'Unpaid' => 'bg-slate-100 text-slate-600',
        'Partially Paid' => 'bg-amber-50 text-amber-700',
        'Fully Paid' => 'bg-emerald-50 text-emerald-700',
    ];
    $isDelivery = $reservation->isDelivery();
    $reservedItems = $reservation->lineItems();
    $restockByProduct = $reservation->restockRequirements();
    $restockAlerts = $reservation->restockItems();

    $paymentMethodLabel = ($reservation->order?->payment_channel && !($reservation->isCashOnDelivery() && strtolower((string) $reservation->order->payment_channel) === 'cash'))
        ? $reservation->order->balanceCollectionMethodLabel()
        : ($reservation->downpayment_method ? $reservation->paymentMethodDisplayLabel() : '—');

    $totalAmountVal = max(0.0, (float) $reservation->total_amount);
    $downpaymentDisplay = ($reservation->order && (float) ($reservation->order->down_payment_paid ?? 0) > 0)
        ? (float) $reservation->order->down_payment_paid
        : (($reservation->isCashOnDelivery() && !$reservation->downpayment_proof_path && $reservation->order) ? 0.00 : (float) $reservation->down_payment);
    $remainingVal = max(0.0, (float) $reservation->remaining_balance);
    $paidPercent = $totalAmountVal > 0
        ? min(100, max(0, (int) round((($totalAmountVal - $remainingVal) / $totalAmountVal) * 100)))
        : ($reservation->payment_status === 'Fully Paid' ? 100 : 0);

    $riderCommissionCalc = null;
    $riderCommissionBase = 0.0;
    if ($isDelivery) {
        if ($reservation->order) {
            $riderCommissionBase = $reservation->order->riderCommissionBaseAmount();
        } else {
            $riderCommissionBase = ($reservation->isCashOnDelivery() && !$reservation->downpayment_proof_path)
                ? (float) $reservation->total_amount
                : (float) $reservation->remaining_balance;
        }
        $riderCommissionCalc = \App\Services\RiderCommissionService::calculateOrderCommission($riderCommissionBase);
    }
@endphp

<div class="w-full space-y-5">
    <!-- Clean Header -->
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-1.5">
            <a href="{{ route('admin.reservations.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 hover:text-slate-800 transition">
                <i class="bi bi-arrow-left"></i>
                <span>Back to Reservations</span>
            </a>
            <div class="flex items-center gap-2 flex-wrap">
                <h2 class="text-xl font-extrabold text-slate-900 tracking-tight font-mono">{{ $reservation->reservation_code }}</h2>
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold {{ $statusStyles[$reservation->status] ?? 'bg-slate-100 text-slate-700' }}">
                    {{ $reservation->status }}
                </span>
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold {{ $paymentStyles[$reservation->payment_status] ?? 'bg-slate-100 text-slate-700' }}">
                    {{ $reservation->payment_status }}
                </span>
            </div>
        </div>

        <!-- Focused Actions -->
        <div class="flex items-center gap-2 flex-wrap">
            @if($reservation->canConfirm())
                <form action="{{ route('admin.reservations.confirm', $reservation->id) }}" method="POST" class="inline">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer">
                        <i class="bi bi-check-circle"></i>
                        <span>Confirm</span>
                    </button>
                </form>
            @endif

            @if($reservation->canMarkReady())
                <form action="{{ route('admin.reservations.ready', $reservation->id) }}" method="POST" class="inline">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 transition cursor-pointer">
                        <span>Mark Ready</span>
                    </button>
                </form>
            @endif

            @if($reservation->canConvertToDelivery())
                <button type="button" onclick="openConvertDeliveryModal()"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 transition cursor-pointer">
                    <i class="bi bi-truck"></i>
                    <span>{{ $isDelivery ? 'Assign & Dispatch Rider' : 'Convert to Rider Delivery' }}</span>
                </button>
            @elseif(in_array($reservation->status, [\App\Models\Reservation::STATUS_CONFIRMED, \App\Models\Reservation::STATUS_READY], true) && !$reservation->order_id)
                <button type="button" disabled
                    title="Available on {{ $reservation->pickup_date->format('M d, Y') }}"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-medium text-slate-400 bg-slate-100 border border-slate-200 cursor-not-allowed">
                    <i class="bi bi-truck"></i>
                    <span>{{ $isDelivery ? 'Dispatch' : 'Convert' }} ({{ $reservation->pickup_date->format('M d') }})</span>
                </button>
            @endif

            @if($reservation->canComplete())
                @if(!$isDelivery)
                    <button type="button" onclick="openCompletePickupModal()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 transition cursor-pointer">
                        <i class="bi bi-check2-circle"></i>
                        <span>Collect Balance &amp; Complete</span>
                    </button>
                @else
                    <form action="{{ route('admin.reservations.complete', $reservation->id) }}" method="POST" class="inline"
                          onsubmit="return confirm('Mark {{ $reservation->reservation_code }} as Completed?')">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 transition cursor-pointer">
                            <i class="bi bi-check2-circle"></i>
                            <span>Complete</span>
                        </button>
                    </form>
                @endif
            @endif

            <x-chat-button
                type="reservation"
                :id="$reservation->id"
                :label="$reservation->reservation_code"
                :unread="$reservation->unreadChatCountFor('admin')"
                size="md"
                variant="indigo">
                Chat
            </x-chat-button>

            <a href="{{ route('admin.reservations.receipt', $reservation->id) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 transition">
                <i class="bi bi-receipt"></i>
                <span>Receipt</span>
            </a>

            @if($reservation->canEdit())
                <a href="{{ route('admin.reservations.edit', $reservation->id) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 transition">
                    <span>Edit</span>
                </a>
            @endif

            @if($reservation->canCancel())
                <button type="button" onclick="openShowCancelModal()"
                    class="inline-flex items-center gap-1 px-3 py-2 rounded-xl text-xs font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition cursor-pointer">
                    <span>Cancel</span>
                </button>
            @endif
        </div>
    </div>

    <!-- Clean 2-Column Content -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Left Column (Customer, Fulfillment & Items) -->
        <div class="lg:col-span-2 space-y-5">
            <!-- Customer & Fulfillment Card -->
            <div class="bg-white rounded-3xl border border-slate-200/70 shadow-xs p-6 space-y-4">
                <h3 class="text-xs font-bold text-slate-500 uppercase tracking-wider">Customer &amp; Schedule</h3>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div class="p-3 rounded-xl bg-slate-50/80 border border-slate-100">
                        <span class="text-[11px] text-slate-500 block">Customer</span>
                        <span class="text-sm font-bold text-slate-900 mt-0.5 block">{{ $reservation->customer_name }}</span>
                        <span class="text-[11px] text-slate-500 font-mono">{{ $reservation->contact_number }}</span>
                    </div>

                    <div class="p-3 rounded-xl bg-slate-50/80 border border-slate-100">
                        <span class="text-[11px] text-slate-500 block">Schedule</span>
                        <span class="text-sm font-bold text-slate-900 mt-0.5 block">
                            {{ $reservation->pickup_date->format('M d, Y') }}@if($reservation->formatted_pickup_time) &middot; {{ $reservation->formatted_pickup_time }}@endif
                        </span>
                        <span class="text-[11px] font-semibold {{ $isDelivery ? 'text-orange-700' : 'text-slate-500' }}">
                            {{ $isDelivery ? 'Delivery' : 'Store Pick-up' }}
                        </span>
                    </div>
                </div>

                @if($isDelivery)
                    <div class="p-3.5 rounded-xl bg-orange-50/60 border border-orange-200/80 text-xs space-y-2.5">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <span class="text-[11px] text-slate-500 block">Delivery Address</span>
                                <span class="font-semibold text-slate-900 block mt-0.5">{{ $reservation->delivery_address ?: '—' }}</span>
                            </div>
                            <div>
                                <span class="text-[11px] text-slate-500 block">Assigned Rider</span>
                                <span class="font-semibold text-slate-900 block mt-0.5">{{ $reservation->rider?->name ?? 'Unassigned' }}</span>
                            </div>
                        </div>

                        @if($reservation->order?->delivery)
                            @php
                                $resDelivery = $reservation->order->delivery;
                                $isDelivered = $resDelivery->delivery_status === 'Delivered';
                            @endphp
                            <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-orange-200/70 text-[11px]">
                                <span class="text-slate-600">
                                    Delivery Status: <strong class="text-slate-900">{{ $resDelivery->delivery_status }}</strong>
                                </span>
                                @if($riderCommissionCalc)
                                    <a href="{{ route('admin.commissions.index') }}" class="font-bold text-emerald-700 hover:underline">
                                        {{ $isDelivered ? 'Rider Commission' : 'Est. Rider Commission' }}:
                                        ₱{{ number_format($riderCommissionCalc['commission_amount'], 2) }} &rarr;
                                    </a>
                                @endif
                            </div>
                        @endif
                    </div>
                @elseif(isset($pickupRemittanceEntry) && $pickupRemittanceEntry)
                    <div class="p-3.5 rounded-xl bg-emerald-50/60 border border-emerald-200/80 text-xs space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-emerald-800">Store Pick-up Collection &amp; Remittance (Admin)</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-100 text-emerald-800">Remitted</span>
                        </div>
                        <div class="grid grid-cols-3 gap-2 pt-1 text-[11px]">
                            <div>
                                <span class="text-slate-500 block">Balance Collected</span>
                                <strong class="text-slate-900">₱{{ number_format((float) $pickupRemittanceEntry->amount_remitted, 2) }}</strong>
                            </div>
                            <div>
                                <span class="text-slate-500 block">Payment Method</span>
                                <strong class="text-slate-900">{{ $pickupRemittanceEntry->payment_method }}</strong>
                            </div>
                            <div>
                                <span class="text-slate-500 block">Admin</span>
                                <strong class="text-slate-900">{{ $pickupRemittanceEntry->admin?->name ?? 'Admin' }}</strong>
                            </div>
                        </div>
                    </div>
                @endif

                @if($reservation->display_notes)
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 text-xs">
                        <span class="text-[11px] font-semibold text-slate-500 block mb-0.5">Notes</span>
                        <p class="text-slate-700">{{ $reservation->display_notes }}</p>
                    </div>
                @endif

                @if($reservation->status === 'Cancelled' && $reservation->cancellation_reason)
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs">
                        <span class="text-[11px] font-semibold text-rose-700 block mb-0.5">Cancellation Reason</span>
                        <p class="text-rose-800">{{ $reservation->cancellation_reason }}</p>
                    </div>
                @endif
            </div>

            <!-- Reserved Items Card -->
            <div class="bg-white rounded-3xl border border-slate-200/70 shadow-xs p-6 space-y-3.5">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-bold text-slate-500 uppercase tracking-wider">Reserved Products</h3>
                    <span class="text-xs text-slate-500">{{ $reservation->quantity }} pcs</span>
                </div>

                @if(!empty($restockAlerts))
                    <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-900 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="font-bold text-rose-800">Restock Required Before {{ $reservation->pickup_date->format('M d, Y') }}</p>
                            <p class="text-rose-700 text-[11px]">Some reserved items are low or out of stock.</p>
                        </div>
                        <a href="{{ route('admin.inventory.index') }}" class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-semibold transition">
                            Restock
                        </a>
                    </div>
                @endif

                <div class="divide-y divide-slate-100 rounded-xl border border-slate-100 overflow-hidden">
                    @foreach($reservedItems as $item)
                        @php
                            $stockInfo = $restockByProduct[$item['product_id']] ?? null;
                            $itemNeedsRestock = $stockInfo && !empty($stockInfo['needs_restock']);
                        @endphp
                        <div class="flex items-center justify-between gap-3 px-4 py-3 {{ $itemNeedsRestock ? 'bg-rose-50/30' : 'bg-white' }}">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-xs font-bold text-slate-900">{{ $item['product_name'] }}</span>
                                    @if($itemNeedsRestock)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $stockInfo['status'] === 'out_of_stock' ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-amber-50 text-amber-800 border-amber-200' }}">
                                            {{ $stockInfo['label'] }} · Restock +{{ $stockInfo['shortage_qty'] }} pcs
                                        </span>
                                    @endif
                                </div>
                                <span class="text-[11px] text-slate-500 block mt-0.5">
                                    {{ $item['size'] }} &middot; {{ $item['quantity'] }} pcs &times; ₱{{ number_format((float) $item['unit_price'], 2) }}
                                </span>
                            </div>
                            <span class="text-xs font-bold text-slate-900 shrink-0">₱{{ number_format((float) $item['subtotal'], 2) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Right Column (Unified Payment Summary) -->
        <div class="space-y-5">
            <div class="bg-white rounded-3xl border border-slate-200/70 shadow-xs p-6 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-xs font-bold text-slate-500 uppercase tracking-wider">Payment Summary</h3>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold {{ $paymentStyles[$reservation->payment_status] ?? 'bg-slate-100 text-slate-700' }}">
                        {{ $reservation->payment_status }}
                    </span>
                </div>

                <!-- Slim Payment Progress Highlight -->
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="text-slate-500 font-medium">Payment Progress</span>
                        <span class="font-bold {{ $paidPercent >= 100 ? 'text-emerald-600' : 'text-sky-600' }}">{{ $paidPercent }}% Paid</span>
                    </div>
                    <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                        <div class="h-full rounded-full transition-all {{ $paidPercent >= 100 ? 'bg-emerald-500' : 'bg-sky-500' }}" style="width: {{ $paidPercent }}%"></div>
                    </div>
                </div>

                <div class="space-y-2.5 text-xs">
                    <div class="flex items-center justify-between py-1.5 border-b border-slate-100">
                        <span class="text-slate-500">Payment Method</span>
                        <span class="font-semibold text-slate-900">{{ $paymentMethodLabel }}</span>
                    </div>

                    @if($isDelivery)
                        <div class="flex items-center justify-between py-1.5 border-b border-slate-100">
                            <span class="text-slate-500">Delivery Fee</span>
                            <span class="font-semibold {{ (float) $reservation->delivery_fee > 0 ? 'text-slate-900' : 'text-emerald-600' }}">
                                {{ (float) $reservation->delivery_fee > 0 ? '₱' . number_format((float) $reservation->delivery_fee, 2) : 'Free' }}
                            </span>
                        </div>
                    @endif

                    <div class="flex items-center justify-between py-1.5 border-b border-slate-100">
                        <span class="text-slate-500">Total Amount</span>
                        <span class="font-bold text-slate-900">₱{{ number_format((float) $reservation->total_amount, 2) }}</span>
                    </div>

                    <div class="flex items-center justify-between py-1.5 border-b border-slate-100">
                        <span class="text-slate-500">Downpayment</span>
                        <span class="font-bold text-emerald-600">₱{{ number_format($downpaymentDisplay, 2) }}</span>
                    </div>

                    <div class="flex items-center justify-between py-1.5">
                        <span class="font-semibold text-slate-800">Remaining Balance</span>
                        <span class="text-base font-extrabold {{ (float) $reservation->remaining_balance > 0 ? 'text-slate-900' : 'text-emerald-600' }}">
                            ₱{{ number_format((float) $reservation->remaining_balance, 2) }}
                        </span>
                    </div>

                    @if($isDelivery && $riderCommissionCalc)
                        <div class="flex items-center justify-between px-3.5 py-2.5 rounded-2xl bg-emerald-50/80 text-emerald-800">
                            <span class="inline-flex items-center gap-1.5 font-semibold text-xs">
                                <i class="bi bi-bicycle text-emerald-600"></i>
                                <span>Rider Commission</span>
                            </span>
                            <span class="font-bold text-emerald-700">
                                ₱{{ number_format($riderCommissionCalc['commission_amount'], 2) }}
                                <span class="text-[11px] font-medium text-emerald-600/80">({{ $riderCommissionCalc['order_amount'] >= \App\Services\RiderCommissionService::HIGH_VALUE_THRESHOLD ? '₱3,000+ Order' : 'Regular' }})</span>
                            </span>
                        </div>
                    @endif
                </div>

                <!-- Downpayment Proof & Verification (Only When Present or Pending Approval) -->
                @if($reservation->downpayment_proof_url || $reservation->canApproveDownpayment() || $reservation->downpayment_status === 'rejected')
                    <div class="pt-3 border-t border-slate-100 space-y-3">
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="font-semibold text-slate-600">50% Downpayment Proof</span>
                            <span class="font-semibold {{ $reservation->downpayment_status === 'approved' ? 'text-emerald-700' : ($reservation->downpayment_status === 'rejected' ? 'text-rose-700' : 'text-amber-700') }}">
                                {{ $reservation->downpayment_status_label }}
                            </span>
                        </div>

                        @if($reservation->downpayment_reference)
                            <p class="text-[11px] text-slate-500">
                                Ref #: <span class="font-mono font-semibold text-slate-800">{{ $reservation->downpayment_reference }}</span>
                            </p>
                        @endif

                        @if($reservation->downpayment_proof_url)
                            <a href="{{ $reservation->downpayment_proof_url }}" target="_blank" rel="noopener noreferrer" class="block">
                                <img src="{{ $reservation->downpayment_proof_url }}" alt="Payment proof"
                                     class="w-full max-h-48 object-contain rounded-xl border border-slate-200 bg-slate-50 hover:opacity-90 transition">
                            </a>
                        @endif

                        @if($reservation->downpayment_status === 'rejected' && $reservation->downpayment_rejection_reason)
                            <div class="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-800">
                                <strong>Rejected:</strong> {{ $reservation->downpayment_rejection_reason }}
                            </div>
                        @endif

                        @if($reservation->canApproveDownpayment())
                            <div class="space-y-2">
                                <form action="{{ route('admin.reservations.downpayment.approve', $reservation->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="w-full py-2 px-3 rounded-xl text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 transition cursor-pointer">
                                        Approve Downpayment &amp; Confirm
                                    </button>
                                </form>

                                @if($reservation->canRejectDownpayment())
                                    <form action="{{ route('admin.reservations.downpayment.reject', $reservation->id) }}" method="POST" class="space-y-1.5">
                                        @csrf
                                        <input type="text" name="rejection_reason" required maxlength="255"
                                            placeholder="Reason for rejection..."
                                            class="w-full text-xs rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-1.5 px-3 focus:border-rose-500">
                                        <button type="submit" class="w-full py-1.5 px-3 rounded-xl text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition cursor-pointer">
                                            Reject Payment Proof
                                        </button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif

                @if($reservation->order)
                    <div class="pt-3 border-t border-slate-100">
                        <a href="{{ route('admin.orders.show', $reservation->order->id) }}" class="w-full inline-flex items-center justify-between px-3 py-2 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-slate-700 text-xs font-semibold transition">
                            <span>Order #{{ $reservation->order->order_number }}</span>
                            <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                @endif
            </div>

            <!-- Cancellation & Refund Card (Only Shown When Cancelled) -->
            @if($reservation->hasCancellationSnapshot())
                @php
                    $appliedFeePctFormatted = fmod((float) $reservation->applied_fee_percentage, 1.0) === 0.0
                        ? (string) (int) $reservation->applied_fee_percentage
                        : rtrim(rtrim(number_format((float) $reservation->applied_fee_percentage, 2, '.', ''), '0'), '.');
                @endphp
                <div class="bg-white rounded-2xl border border-rose-200 p-5 space-y-3 text-xs">
                    <div class="flex items-center justify-between">
                        <h3 class="font-bold text-rose-700 uppercase tracking-wider">Refund Summary</h3>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-700">{{ $reservation->refund_status }}</span>
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500">Fee ({{ $appliedFeePctFormatted }}%)</span>
                            <span class="font-semibold text-rose-600">₱{{ number_format((float) $reservation->cancellation_fee_amount, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between pt-1.5 border-t border-slate-100">
                            <span class="font-semibold text-slate-800">Refund Amount</span>
                            <span class="font-bold text-emerald-700">₱{{ number_format((float) $reservation->refund_amount, 2) }}</span>
                        </div>
                    </div>
                    @if($reservation->canConfirmRefund())
                        <form action="{{ route('admin.reservations.confirmRefund', $reservation->id) }}" method="POST">
                            @csrf
                            <button type="submit" class="w-full py-2 px-3 rounded-xl text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 transition cursor-pointer">
                                Confirm Refund Handover
                            </button>
                        </form>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>

@if($reservation->canCancel())
<!-- Cancel Reservation Modal -->
<div id="showCancelModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="showCancelModalTitle">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xl max-w-md w-full overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="showCancelModalTitle" class="text-sm font-bold text-slate-900">Cancel {{ $reservation->reservation_code }}</h3>
            <button type="button" onclick="closeShowCancelModal()" class="text-slate-400 hover:text-slate-700 cursor-pointer">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>

        <form action="{{ route('admin.reservations.cancel', $reservation->id) }}" method="POST" class="p-5 space-y-4">
            @csrf

            <div class="space-y-2 text-xs">
                <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 cursor-pointer bg-white">
                    <input type="radio" name="cancellation_initiated_by" value="customer" checked onchange="updateShowCancelPreview()" class="text-sky-600">
                    <span class="font-semibold text-slate-900">Customer-Initiated</span>
                </label>
                <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 cursor-pointer bg-white">
                    <input type="radio" name="cancellation_initiated_by" value="business" onchange="updateShowCancelPreview()" class="text-emerald-600">
                    <span class="font-semibold text-slate-900">Business-Initiated (100% Refund)</span>
                </label>
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-1.5 text-xs">
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Fee (<span id="showPreviewFeePct">0%</span>)</span>
                    <span id="showPreviewFeeAmt" class="font-semibold text-rose-600">₱0.00</span>
                </div>
                <div class="flex items-center justify-between pt-1.5 border-t border-slate-200">
                    <span class="font-semibold text-slate-800">Refund Amount</span>
                    <span id="showPreviewRefundAmt" class="font-bold text-emerald-700">₱0.00</span>
                </div>
            </div>

            <div>
                <label for="show_cancellation_reason" class="block text-xs font-semibold text-slate-700 mb-1">Reason (Optional)</label>
                <input type="text" name="cancellation_reason" id="show_cancellation_reason" maxlength="255"
                    placeholder="Reason for cancellation"
                    class="w-full text-xs rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-3">
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="closeShowCancelModal()" class="px-3.5 py-2 rounded-xl text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 cursor-pointer">Keep</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 cursor-pointer">Confirm Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
    const showPolicy = @json($cancellationPolicy);
    const showDownPayment = {{ (float) $reservation->down_payment }};
    function formatShowPeso(val) {
        return '₱' + Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function formatShowPct(val) {
        const r = Math.round(Number(val || 0) * 100) / 100;
        return (Number.isInteger(r) ? String(r) : r.toFixed(2).replace(/\.?0+$/, '')) + '%';
    }
    function updateShowCancelPreview() {
        const selected = document.querySelector('#showCancelModal input[name="cancellation_initiated_by"]:checked');
        const initiator = selected ? selected.value : 'customer';
        const feePct = (initiator === 'business' || !showPolicy.enabled) ? 0 : Number(showPolicy.fee_percentage || 0);
        const feeAmt = Math.round(showDownPayment * (feePct / 100) * 100) / 100;
        const refundAmt = Math.max(0, Math.round((showDownPayment - feeAmt) * 100) / 100);
        document.getElementById('showPreviewFeePct').textContent = formatShowPct(feePct);
        document.getElementById('showPreviewFeeAmt').textContent = formatShowPeso(feeAmt);
        document.getElementById('showPreviewRefundAmt').textContent = formatShowPeso(refundAmt);
    }
    function openShowCancelModal() {
        updateShowCancelPreview();
        document.getElementById('showCancelModal').classList.remove('hidden');
    }
    function closeShowCancelModal() {
        document.getElementById('showCancelModal').classList.add('hidden');
    }
</script>
@endif

@if($reservation->canConvertToDelivery())
@php
    $effectiveDownpaymentForDispatch = ($reservation->isCashOnDelivery() && !$reservation->downpayment_proof_path)
        ? 0.00
        : (float) $reservation->down_payment;
    $convertBreakdown = \App\Services\ReservationService::calculateDeliveryConversionBreakdown(
        $reservation->productSubtotal(),
        $effectiveDownpaymentForDispatch
    );
@endphp
<!-- Dispatch / Convert to Rider Delivery Modal -->
<div id="convertDeliveryModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="convertDeliveryTitle">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xl max-w-md w-full overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="convertDeliveryTitle" class="text-sm font-bold text-slate-900">
                {{ $isDelivery ? 'Dispatch ' . $reservation->reservation_code . ' to Rider' : 'Convert ' . $reservation->reservation_code . ' to Delivery' }}
            </h3>
            <button type="button" onclick="closeConvertDeliveryModal()" class="text-slate-400 hover:text-slate-700 cursor-pointer">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>

        <form action="{{ route('admin.reservations.convertToDelivery', $reservation->id) }}" method="POST" class="p-5 space-y-4">
            @csrf

            <div>
                <label for="convert_delivery_address" class="block text-xs font-semibold text-slate-700 mb-1">Delivery Address <span class="text-rose-500">*</span></label>
                <input type="text" name="delivery_address" id="convert_delivery_address" required maxlength="250"
                    value="{{ old('delivery_address', $reservation->delivery_address ?? $reservation->customer?->address ?? '') }}"
                    placeholder="Enter complete delivery address"
                    class="w-full text-xs rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-3 focus:border-sky-500 focus:ring-sky-500">
            </div>

            <div>
                <label for="convert_rider_id" class="block text-xs font-semibold text-slate-700 mb-1">Assign Rider <span class="text-rose-500">*</span></label>
                @if($activeRiders->isEmpty())
                    <p class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs">No active riders available.</p>
                @else
                    <select name="rider_id" id="convert_rider_id" required
                        class="w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-3 focus:border-sky-500 focus:ring-sky-500">
                        <option value="">-- Select Rider --</option>
                        @foreach($activeRiders as $riderOption)
                            <option value="{{ $riderOption->id }}" {{ (string) old('rider_id') === (string) $riderOption->id ? 'selected' : '' }}>
                                {{ $riderOption->name }}
                            </option>
                        @endforeach
                    </select>
                @endif
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-1.5 text-xs">
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Total Amount</span>
                    <span class="font-semibold text-slate-900">₱{{ number_format($convertBreakdown['total_amount'], 2) }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Downpayment</span>
                    <span class="font-semibold text-emerald-700">₱{{ number_format($convertBreakdown['down_payment_paid'], 2) }}</span>
                </div>
                <div class="flex items-center justify-between pt-1.5 border-t border-slate-200">
                    <span class="font-semibold text-slate-800">Remaining Balance to Collect</span>
                    <span class="font-bold text-slate-900">₱{{ number_format($convertBreakdown['pending_balance'], 2) }}</span>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="closeConvertDeliveryModal()" class="px-3.5 py-2 rounded-xl text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 cursor-pointer">Cancel</button>
                <button type="submit" {{ $activeRiders->isEmpty() ? 'disabled' : '' }}
                    class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 cursor-pointer disabled:opacity-50">
                    Dispatch Rider
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openConvertDeliveryModal() {
        document.getElementById('convertDeliveryModal').classList.remove('hidden');
    }
    function closeConvertDeliveryModal() {
        document.getElementById('convertDeliveryModal').classList.add('hidden');
    }
</script>
@endif

@if($reservation->canComplete() && !$isDelivery)
<!-- Complete Pick-up & Admin Balance Collection Modal -->
<div id="completePickupModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="completePickupTitle">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xl max-w-md w-full overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="completePickupTitle" class="text-sm font-bold text-slate-900">Complete Pick-up · {{ $reservation->reservation_code }}</h3>
            <button type="button" onclick="closeCompletePickupModal()" class="text-slate-400 hover:text-slate-700 cursor-pointer">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>

        <form action="{{ route('admin.reservations.complete', $reservation->id) }}" method="POST" class="p-5 space-y-4">
            @csrf

            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-1.5 text-xs">
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Downpayment</span>
                    <span class="font-semibold text-emerald-700">₱{{ number_format((float) $reservation->down_payment, 2) }}</span>
                </div>
                <div class="flex items-center justify-between pt-1.5 border-t border-slate-200">
                    <span class="font-semibold text-slate-800">Remaining Balance</span>
                    <span class="text-sm font-bold text-slate-900">₱{{ number_format((float) $reservation->remaining_balance, 2) }}</span>
                </div>
            </div>

            <div>
                <label for="pickup_payment_method" class="block text-xs font-semibold text-slate-700 mb-1">Payment Method</label>
                <select name="payment_method" id="pickup_payment_method" required
                    class="w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2 px-3 focus:border-emerald-500 focus:ring-emerald-500">
                    <option value="Cash">Cash</option>
                    <option value="GCash">GCash</option>
                    <option value="Card">Card</option>
                    <option value="Other">Other</option>
                </select>
                <p class="text-[11px] text-slate-500 mt-1">Admin collects and remits the remaining balance for pick-up reservations.</p>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="closeCompletePickupModal()" class="px-3.5 py-2 rounded-xl text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 cursor-pointer">Confirm &amp; Remit</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openCompletePickupModal() {
        document.getElementById('completePickupModal')?.classList.remove('hidden');
    }
    function closeCompletePickupModal() {
        document.getElementById('completePickupModal')?.classList.add('hidden');
    }
</script>
@endif
@endsection
