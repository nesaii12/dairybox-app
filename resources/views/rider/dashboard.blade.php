@extends('layouts.rider')

@section('title', 'Active Deliveries')

@section('content')
<!-- Page Header -->
<div class="mb-4 flex items-center justify-between gap-2">
    <div class="flex items-center gap-2.5">
        <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Active Deliveries</h1>
        <span class="bg-sky-50 text-sky-700 border border-sky-200 text-xs px-2.5 py-0.5 rounded-full font-bold">
            {{ $deliveries->count() }}
        </span>
    </div>
</div>

@if(isset($dailyCommission))
<!-- Compact Daily Earnings Card with Show/Hide for Commission per Order -->
<section aria-label="Today's Earnings" class="mb-4 bg-white border border-slate-200/90 rounded-2xl p-4 shadow-xs space-y-3">
    <div class="flex items-center justify-between gap-2">
        <div>
            <h2 class="text-sm font-bold text-slate-900">Today's Earnings</h2>
            <p class="text-[11px] text-slate-500">{{ $dailyCommission['date_label'] }}</p>
        </div>
        <button type="button"
                id="toggleCommissionBtn"
                aria-expanded="false"
                aria-controls="commissionPerOrderPanel"
                onclick="toggleRiderPanel('commissionPerOrderPanel', 'toggleCommissionBtn')"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
            <span data-toggle-label>Show</span>
            <span>Commission per Order</span>
            <i data-toggle-icon class="bi bi-chevron-down text-[10px] transition-transform duration-200"></i>
        </button>
    </div>

    <!-- 3 Essential Summary Totals -->
    <div class="grid grid-cols-3 gap-2">
        <div class="bg-slate-50 rounded-xl p-2.5 border border-slate-100">
            <span class="block text-[11px] font-medium text-slate-500">Delivered</span>
            <span class="block text-base font-extrabold text-slate-900 mt-0.5">
                {{ $dailyCommission['delivered_count'] }}
            </span>
        </div>

        <div class="bg-slate-50 rounded-xl p-2.5 border border-slate-100">
            <span class="block text-[11px] font-medium text-slate-500">Orders Total</span>
            <span class="block text-base font-extrabold text-slate-900 mt-0.5 truncate">
                ₱{{ number_format($dailyCommission['delivered_amount'], 2) }}
            </span>
        </div>

        <div class="bg-emerald-50 rounded-xl p-2.5 border border-emerald-200">
            <span class="block text-[11px] font-semibold text-emerald-800">Total Daily Earnings</span>
            <span class="block text-base font-extrabold text-emerald-700 mt-0.5 truncate">
                ₱{{ number_format($dailyCommission['commission_amount'], 2) }}
            </span>
        </div>
    </div>

    <!-- Collapsible Commission per Order Breakdown -->
    <div id="commissionPerOrderPanel" class="hidden pt-3 border-t border-slate-100 space-y-2.5">
        <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-600">
            <span class="font-semibold text-slate-700">Rate:</span>
            <span class="bg-slate-50 border border-slate-200 px-2 py-0.5 rounded-lg">
                Fixed <strong class="text-emerald-700">5%</strong> of Total Order Amount (including Delivery Fee)
            </span>
        </div>

        @if(!empty($dailyCommission['breakdown']))
            <div class="divide-y divide-slate-100 bg-slate-50/70 rounded-xl border border-slate-100">
                @foreach($dailyCommission['breakdown'] as $entry)
                    <div class="px-3 py-2.5 flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <span class="font-mono font-bold text-slate-900">{{ $entry['order_number'] }}</span>
                            @if($entry['delivered_time'])
                                <span class="text-[11px] text-slate-500 ml-1.5">{{ $entry['delivered_time'] }}</span>
                            @endif
                            <span class="block text-[11px] text-slate-500 mt-0.5">
                                @if(!empty($entry['is_balance_based']))
                                    Collected Balance: ₱{{ number_format($entry['order_amount'], 2) }}
                                @else
                                    Order: ₱{{ number_format($entry['order_amount'], 2) }}
                                @endif
                                @if(!empty($entry['payment_method']))
                                    &middot; {{ $entry['payment_method'] }}
                                @endif
                            </span>
                        </div>
                        <div class="text-right shrink-0">
                            <span class="font-extrabold text-emerald-700 block">+₱{{ number_format($entry['commission_amount'], 2) }}</span>
                            <span class="inline-block text-[10px] font-bold text-sky-700 bg-sky-50 border border-sky-200 px-1.5 py-0.5 rounded-md mt-0.5">{{ $entry['rate_label'] }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <p class="text-xs text-slate-500">No delivered orders yet today.</p>
        @endif
    </div>
</section>
@endif

@if(isset($pendingDispatchCount) && $pendingDispatchCount > 0)
    <!-- Compact Incoming Unassigned Orders Notice -->
    <div class="mb-4 bg-sky-50/80 border border-sky-200 rounded-2xl p-3.5 text-xs text-sky-950">
        <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
                <p class="font-bold text-xs text-slate-900">Incoming Orders ({{ $pendingDispatchCount }})</p>
                <p class="text-[11px] text-slate-600 mt-0.5">
                    {{ $pendingDispatchCount }} {{ \Illuminate\Support\Str::plural('order', $pendingDispatchCount) }} waiting for dispatch.
                </p>
            </div>
            @if(isset($pendingOrders) && $pendingOrders->count() > 0)
                <button type="button"
                        id="toggleIncomingBtn"
                        aria-expanded="false"
                        aria-controls="pendingOrdersDrawer"
                        onclick="toggleRiderPanel('pendingOrdersDrawer', 'toggleIncomingBtn')"
                        class="text-xs font-bold bg-white hover:bg-sky-100 border border-sky-200 text-sky-800 px-3 py-1.5 rounded-xl shrink-0 transition cursor-pointer inline-flex items-center gap-1">
                    <span data-toggle-label>Show</span>
                    <i data-toggle-icon class="bi bi-chevron-down text-[10px] transition-transform duration-200"></i>
                </button>
            @endif
        </div>

        @if(isset($pendingOrders) && $pendingOrders->count() > 0)
            <div id="pendingOrdersDrawer" class="hidden mt-3 pt-3 border-t border-sky-200/80 space-y-2">
                @foreach($pendingOrders as $po)
                    <div class="bg-white rounded-xl p-3 border border-sky-100 flex items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <span class="font-mono font-bold text-xs text-slate-900">{{ $po->order_number }}</span>
                            <p class="text-[11px] text-slate-600 truncate mt-0.5">
                                <strong class="text-slate-800">{{ $po->customer->name }}</strong> &bull; {{ $po->delivery_address }}
                            </p>
                        </div>
                        <button type="button" onclick="fetchAndShowCustomerDetails({{ $po->id }})" class="shrink-0 text-xs font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 px-2.5 py-1.5 rounded-lg transition cursor-pointer">
                            Details
                        </button>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endif

@if((isset($unremittedOrders) && $unremittedOrders->isNotEmpty()) || (isset($recentRemittances) && $recentRemittances->isNotEmpty()))
<!-- Collapsible Remittance Section (Proof of Delivery) -->
<section aria-label="Submit Remittance" class="mb-4 bg-white border border-slate-200/90 rounded-2xl p-4 shadow-xs">
    <div class="flex items-center justify-between gap-3">
        <div class="min-w-0">
            <div class="flex items-center gap-2 flex-wrap">
                <h2 class="text-sm font-bold text-slate-900">Remittance (Proof of Delivery)</h2>
                @if(isset($unremittedOrders) && $unremittedOrders->isNotEmpty())
                    <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200">
                        {{ $unremittedOrders->count() }} ready
                    </span>
                @endif
            </div>
            <p class="text-[11px] text-slate-500 mt-0.5">
                @if(isset($unremittedOrders) && $unremittedOrders->isNotEmpty())
                    Enter collected cash on remittance to complete delivery and credit commission automatically.
                @else
                    View your completed remittances and automatic commission status.
                @endif
            </p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <a href="{{ route('rider.remittance') }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 transition">
                <i class="bi bi-cash-coin"></i>
                <span>Remittance Page</span>
            </a>
            <button type="button"
                    id="toggleRemittanceBtn"
                    aria-expanded="false"
                    aria-controls="riderRemittancePanel"
                    onclick="toggleRiderPanel('riderRemittancePanel', 'toggleRemittanceBtn')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                <span data-toggle-label>Show</span>
                <span>Quick Form</span>
                <i data-toggle-icon class="bi bi-chevron-down text-[10px] transition-transform duration-200"></i>
            </button>
        </div>
    </div>

    <div id="riderRemittancePanel" class="hidden mt-4 pt-4 border-t border-slate-100 space-y-4">
        @if(isset($unremittedOrders) && $unremittedOrders->isNotEmpty())
            @php
                $initialRemitTotal = (float) $unremittedOrders->sum(fn ($o) => $o->collectibleCodAmount());
            @endphp
            <form action="{{ route('rider.remittances.store') }}" method="POST" class="space-y-3.5">
                @csrf
                <div class="space-y-1.5">
                    <span class="block text-xs font-bold text-slate-700">Delivered Orders</span>
                    <div class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden bg-slate-50/50">
                        @foreach($unremittedOrders as $uOrder)
                            @php
                                $codAmt = $uOrder->collectibleCodAmount();
                                $custName = $uOrder->reservation?->customer_name ?? $uOrder->customer?->name ?? 'Customer';
                            @endphp
                            <label class="flex items-center justify-between gap-3 px-3.5 py-2.5 cursor-pointer hover:bg-white transition">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <input type="checkbox" name="order_ids[]" value="{{ $uOrder->id }}"
                                        data-cod="{{ $codAmt }}" checked onchange="recalcRiderRemitTotal()"
                                        class="rider-remit-checkbox w-4 h-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                    <div class="min-w-0">
                                        <span class="font-mono font-bold text-xs text-slate-900 block">{{ $uOrder->order_number }}</span>
                                        <span class="text-[11px] text-slate-500 block truncate">
                                            {{ $custName }}
                                            @if($uOrder->isReservationOrder() && (float) ($uOrder->down_payment_paid ?? 0) > 0)
                                                &middot; DP: ₱{{ number_format((float) $uOrder->down_payment_paid, 2) }}
                                            @endif
                                            @if($uOrder->payment_channel)
                                                &middot; {{ $uOrder->balanceCollectionMethodLabel() }}
                                            @endif
                                        </span>
                                    </div>
                                </div>
                                <span class="text-xs font-bold shrink-0 {{ $codAmt > 0 ? 'text-slate-900' : 'text-emerald-700' }}">
                                    {{ $codAmt > 0 ? '₱' . number_format($codAmt, 2) : 'Paid Online' }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="rider_remit_amount" class="block text-xs font-semibold text-slate-700 mb-1">Total Amount Remitted (₱)</label>
                        <input type="number" step="0.01" min="0" name="actual_amount" id="rider_remit_amount" required
                            value="{{ old('actual_amount') }}"
                            placeholder="Enter exact total amount collected"
                            class="w-full px-3 py-2 text-xs font-bold text-slate-900 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
                    </div>
                    <div>
                        <label for="rider_remit_method" class="block text-xs font-semibold text-slate-700 mb-1">Payment Method</label>
                        <select name="payment_method" id="rider_remit_method" required
                            class="w-full px-3 py-2 text-xs font-semibold text-slate-900 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
                            <option value="Cash">Cash</option>
                            <option value="GCash">GCash</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label for="rider_remit_notes" class="block text-xs font-semibold text-slate-700 mb-1">Notes (Optional)</label>
                    <input type="text" name="notes" id="rider_remit_notes" maxlength="500"
                        placeholder="e.g., Delivered to customer, cash ready for turnover"
                        class="w-full px-3 py-2 text-xs text-slate-900 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
                </div>

                <button type="submit" class="w-full flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer">
                    <i class="bi bi-send-check"></i>
                    <span>Submit Remittance</span>
                </button>
            </form>
        @endif

        @if(isset($recentRemittances) && $recentRemittances->isNotEmpty())
            <div class="{{ (isset($unremittedOrders) && $unremittedOrders->isNotEmpty()) ? 'pt-3 border-t border-slate-100' : '' }}">
                <h3 class="text-xs font-bold text-slate-700 mb-2">Recent Remittances</h3>
                <div class="divide-y divide-slate-100 bg-slate-50/70 rounded-xl border border-slate-100">
                    @foreach($recentRemittances as $rem)
                        <div class="px-3 py-2.5 flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0">
                                <span class="font-mono font-bold text-slate-900 block">{{ $rem->reference_no }}</span>
                                <span class="text-[11px] text-slate-500">
                                    {{ $rem->orders_count }} {{ \Illuminate\Support\Str::plural('order', $rem->orders_count) }}
                                    &middot; ₱{{ number_format($rem->actual_amount, 2) }}
                                    &middot; {{ $rem->created_at->format('M d, h:i A') }}
                                </span>
                            </div>
                            @if($rem->status === 'confirmed')
                                <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    Remitted
                                </span>
                            @elseif($rem->status === 'rejected')
                                <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                    Returned
                                </span>
                            @else
                                <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                    Recorded
                                </span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</section>
@endif

<div class="space-y-4">
    @forelse($deliveries as $delivery)
        @php
            $order = $delivery->order;
            $customer = $order->customer;
            $isReservation = $order->isReservationOrder();
            $downPaymentPaid = (float) ($order->down_payment_paid ?? 0);
            $collectibleCod = $order->collectibleCodAmount();
            $hasPendingBalance = $order->hasPendingBalance();
            $displayCustomerName = $order->reservation?->customer_name ?? $customer->name;
            $displayCustomerPhone = $order->reservation?->contact_number ?? $customer->phone;
            $estimatedCommission = \App\Services\RiderCommissionService::calculateOrderCommission(
                $order->riderCommissionBaseAmount(),
                $dailyCommission['tiers'] ?? null
            );
            $deliveryStatusLabel = $delivery->arrived_at
                ? 'Arrived'
                : ($order->order_status === 'Confirmed' ? 'Preparing' : $order->statusBadgeLabel());
            $deliveryStatusClasses = $delivery->arrived_at
                ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                : $order->statusBadgeClasses();
        @endphp

        <article id="delivery-{{ $delivery->id }}" data-record-id="delivery-{{ $delivery->id }}" data-record-number="{{ $order->order_number }}" class="bg-white border border-slate-200/90 rounded-2xl p-4 sm:p-5 shadow-xs space-y-4 record-highlight-target">
            <!-- 1. Order Number, Delivery Status & Amount to Collect -->
            <div class="flex items-start justify-between gap-3 pb-3.5 border-b border-slate-100">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-xs font-semibold text-slate-500">Order Number</span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $deliveryStatusClasses }}">
                            {{ $deliveryStatusLabel }}
                        </span>
                        @if($isReservation)
                            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 border border-amber-200">Reservation</span>
                        @endif
                    </div>
                    <h2 class="text-base font-extrabold text-slate-900 font-mono mt-0.5 break-all">{{ $order->order_number }}</h2>
                    @if($estimatedCommission['commission_amount'] > 0)
                        <p class="text-xs text-emerald-700 font-semibold mt-1">
                            Commission: ₱{{ number_format($estimatedCommission['commission_amount'], 2) }} ({{ $estimatedCommission['order_amount'] >= \App\Services\RiderCommissionService::HIGH_VALUE_THRESHOLD ? '₱3,000+ Order' : 'Regular' }})
                        </p>
                    @endif
                </div>

                <div class="text-right shrink-0">
                    @if($isReservation)
                        @if($hasPendingBalance)
                            <span class="block text-[11px] font-bold text-amber-800">Collect Cash (COD)</span>
                            <span class="text-lg font-black text-slate-950 leading-tight block">₱{{ number_format($collectibleCod, 2) }}</span>
                            <span class="text-[11px] font-semibold text-amber-700">Pending Balance</span>
                        @else
                            <span class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2.5 py-1 rounded-lg">
                                <i class="bi bi-check-circle-fill"></i>
                                <span>Fully Paid · ₱0.00 to Collect</span>
                            </span>
                        @endif
                    @elseif($order->isPaid())
                        <span class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2.5 py-1 rounded-lg">
                            <i class="bi bi-check-circle-fill"></i>
                            <span>Paid Online · ₱0.00</span>
                        </span>
                    @else
                        <span class="block text-[11px] font-bold text-slate-500">Collect Cash (COD)</span>
                        <span class="text-lg font-black text-slate-950 leading-tight block">₱{{ number_format($collectibleCod, 2) }}</span>
                    @endif
                </div>
            </div>

            @if($isReservation)
                <!-- Simple Reservation Payment & Commission Breakdown -->
                <div class="p-3.5 rounded-xl border {{ $hasPendingBalance ? 'bg-amber-50/70 border-amber-200' : 'bg-emerald-50/70 border-emerald-200' }} text-xs space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-600">Downpayment</span>
                        <span class="font-bold text-emerald-700">₱{{ number_format($downPaymentPaid, 2) }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-600">Remaining Balance</span>
                        @if($hasPendingBalance)
                            <span class="font-black text-amber-900">₱{{ number_format($collectibleCod, 2) }}</span>
                        @else
                            <span class="font-black text-emerald-700">₱0.00 (Fully Paid)</span>
                        @endif
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-600">Payment Method</span>
                        <span class="font-semibold text-slate-900">
                            {{ $hasPendingBalance ? 'Cash or GCash' : ($order->reservation?->paymentMethodDisplayLabel() ?? $order->paymentMethodLabel()) }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between pt-1.5 border-t {{ $hasPendingBalance ? 'border-amber-200/80' : 'border-emerald-200/80' }}">
                        <span class="font-bold text-slate-800">Commission {{ $order->hasDownpaymentCommissionBase() ? '(from Balance)' : '' }}</span>
                        <span class="font-extrabold text-emerald-700">
                            ₱{{ number_format($estimatedCommission['commission_amount'], 2) }}
                            ({{ $estimatedCommission['order_amount'] >= \App\Services\RiderCommissionService::HIGH_VALUE_THRESHOLD ? '₱3,000+ Order' : 'Regular' }})
                        </span>
                    </div>
                </div>
            @endif

            <!-- 2. Customer & Delivery Address -->
            <div class="space-y-3 text-sm">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 rounded-xl p-3.5 border border-slate-100">
                    <div class="min-w-0">
                        <span class="block text-[11px] font-semibold text-slate-500">Customer</span>
                        <p class="text-sm font-bold text-slate-900 truncate mt-0.5">{{ $displayCustomerName }}</p>
                        <p class="text-xs text-slate-600 font-mono mt-0.5 select-all">{{ $displayCustomerPhone ?? 'No phone listed' }}</p>
                    </div>
                    <div class="min-w-0">
                        <span class="block text-[11px] font-semibold text-slate-500">Delivery Address</span>
                        <p class="text-sm font-semibold text-slate-800 leading-snug break-words mt-0.5">{{ $order->delivery_address }}</p>
                        @if($order->schedule_date)
                            <div class="flex items-center gap-1.5 flex-wrap mt-1">
                                <p class="text-xs text-slate-500">
                                    <i class="bi bi-clock mr-1 text-sky-600"></i>{{ $order->schedule_date->format('M d, Y') }} &bull; {{ $order->schedule_time ? \Carbon\Carbon::parse($order->schedule_time)->format('h:i A') : 'Flexible Window' }}
                                </p>
                                @if($order->latestRescheduleRequest && $order->latestRescheduleRequest->isApproved())
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Rescheduled
                                    </span>
                                @elseif($order->latestRescheduleRequest && $order->latestRescheduleRequest->isPending())
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                        Reschedule Pending
                                    </span>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Essential Quick Actions -->
                <div class="flex flex-wrap items-center gap-2">
                    <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($order->delivery_address) }}" target="_blank" rel="noopener noreferrer"
                       class="inline-flex items-center gap-1.5 px-3 py-2 bg-sky-50 hover:bg-sky-100 text-sky-800 rounded-xl border border-sky-200 text-xs font-bold transition">
                        <i class="bi bi-map-fill"></i>
                        <span>Maps</span>
                    </a>

                    <x-chat-button
                        type="order"
                        :id="$order->id"
                        :label="'Order #' . $order->order_number"
                        :unread="$order->unreadChatCountFor('rider')"
                        size="xs"
                        variant="amber" />

                    <button type="button" onclick="showDeliveryCustomerDetails({{ $delivery->id }})" class="ml-auto inline-flex items-center gap-1 px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 rounded-xl border border-slate-200 text-xs font-bold transition cursor-pointer">
                        <span>Details</span>
                        <i class="bi bi-chevron-right text-[10px]"></i>
                    </button>
                </div>
            </div>

            <!-- 3. Items Summary -->
            <div class="bg-slate-50/80 rounded-xl p-3.5 border border-slate-100 space-y-1.5">
                <div class="flex items-center justify-between text-xs font-bold text-slate-700 pb-1.5 border-b border-slate-200/70">
                    <span>Items ({{ $order->orderItems->count() }})</span>
                    <span class="text-slate-500 font-semibold">Qty</span>
                </div>
                @foreach($order->orderItems as $item)
                    <div class="flex items-center justify-between text-xs text-slate-700 py-0.5">
                        <span class="truncate pr-4 font-medium">{{ $item->product->product_name }} ({{ $item->product->size }})</span>
                        <span class="font-bold text-slate-900 bg-white border border-slate-200 px-2 py-0.5 rounded-md shrink-0">x{{ $item->quantity }}</span>
                    </div>
                @endforeach
            </div>

            <!-- 4. Focused Delivery Controls -->
            <div class="pt-3.5 border-t border-slate-100 space-y-2.5">
                @if(!$delivery->arrived_at)
                    <!-- Primary Action: Arrived at Destination -->
                    <form action="{{ route('rider.deliveries.markArrived', $delivery->id) }}" method="POST" class="w-full">
                        @csrf
                        <button type="submit" class="w-full flex items-center justify-center gap-2 py-3 px-4 rounded-xl text-sm font-bold text-white bg-sky-600 hover:bg-sky-700 active:scale-[0.99] transition cursor-pointer shadow-xs">
                            <i class="bi bi-geo-alt-fill"></i>
                            <span>Arrived at Destination</span>
                        </button>
                    </form>

                    <!-- Compact Secondary Row -->
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-xs">
                        <form action="{{ route('rider.deliveries.updateStatus', $delivery->id) }}" method="POST" class="inline-flex items-center gap-1.5 flex-wrap">
                            @csrf
                            <input type="hidden" name="status" value="Delivered">
                            @if($hasPendingBalance)
                                <select name="balance_payment_method" aria-label="Balance payment method"
                                    class="px-2 py-1 text-xs font-semibold text-slate-700 bg-slate-50 border border-slate-200 rounded-lg focus:border-emerald-500">
                                    <option value="Cash">Cash</option>
                                    <option value="GCash">GCash</option>
                                    <option value="Other">Other</option>
                                </select>
                            @endif
                            <button type="submit" class="font-bold text-emerald-700 hover:text-emerald-900 px-2 py-1 rounded-lg hover:bg-emerald-50 transition cursor-pointer">
                                Confirm Delivered
                            </button>
                        </form>
                        <div class="flex items-center gap-3">
                            <button type="button" onclick="openRiderCancellationModal('{{ $delivery->id }}', '{{ $order->order_number }}', 'cancel', 0)" class="font-semibold text-slate-500 hover:text-slate-800 transition cursor-pointer">
                                Cancel
                            </button>
                            <button type="button" onclick="openRiderCancellationModal('{{ $delivery->id }}', '{{ $order->order_number }}', 'failed', 0)" class="font-semibold text-rose-600 hover:text-rose-800 transition cursor-pointer">
                                Failed
                            </button>
                        </div>
                    </div>
                @else
                    <!-- Arrival Confirmation Banner -->
                    <div class="bg-emerald-50 border border-emerald-200 rounded-xl py-2.5 px-3.5 flex items-center justify-between gap-2 text-xs text-emerald-900">
                        <span class="flex items-center gap-2 font-bold">
                            <i class="bi bi-check-circle-fill text-emerald-600 text-sm"></i>
                            <span>Arrived at Destination · Customer notified</span>
                        </span>
                        <span class="font-mono font-semibold text-emerald-800 shrink-0">{{ $delivery->arrived_at->timezone('Asia/Manila')->format('h:i A') }}</span>
                    </div>

                    <!-- Primary Action: Confirm Delivered -->
                    <form action="{{ route('rider.deliveries.updateStatus', $delivery->id) }}" method="POST" class="w-full space-y-2">
                        @csrf
                        <input type="hidden" name="status" value="Delivered">
                        @if($hasPendingBalance)
                            <div class="flex items-center justify-between gap-2 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs">
                                <label for="balance_method_{{ $delivery->id }}" class="font-semibold text-slate-700">Balance Paid Via</label>
                                <select name="balance_payment_method" id="balance_method_{{ $delivery->id }}"
                                    class="px-2.5 py-1 text-xs font-bold text-slate-900 bg-white border border-slate-200 rounded-lg focus:border-emerald-500">
                                    <option value="Cash">Cash</option>
                                    <option value="GCash">GCash</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                        @endif
                        <button type="submit" class="w-full flex items-center justify-center gap-2 py-3 px-4 rounded-xl text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 active:scale-[0.99] transition cursor-pointer shadow-xs">
                            <i class="bi bi-check2-circle text-base"></i>
                            <span>Confirm Delivered</span>
                        </button>
                    </form>

                    <!-- Post-Arrival Issue Row -->
                    <div class="grid grid-cols-2 gap-2 pt-1">
                        <button type="button" onclick="openRiderCancellationModal('{{ $delivery->id }}', '{{ $order->order_number }}', 'arrival', 1)"
                            class="flex items-center justify-center gap-1.5 py-2 px-3 rounded-xl text-xs font-semibold text-rose-700 bg-rose-50 border border-rose-200 hover:bg-rose-100 transition cursor-pointer">
                            <span>Cancelled Upon Arrival</span>
                        </button>
                        <button type="button" onclick="openRiderCancellationModal('{{ $delivery->id }}', '{{ $order->order_number }}', 'failed', 1)"
                            class="flex items-center justify-center gap-1.5 py-2 px-3 rounded-xl text-xs font-semibold text-slate-700 bg-slate-50 border border-slate-200 hover:bg-slate-100 transition cursor-pointer">
                            <span>Failed Delivery</span>
                        </button>
                    </div>
                @endif
            </div>
        </article>
    @empty
        <!-- Clean Empty State -->
        <div class="py-14 px-6 text-center bg-white rounded-2xl border border-slate-200/80 flex flex-col items-center justify-center">
            <div class="w-16 h-16 rounded-2xl bg-sky-50 border border-sky-100 p-3 flex items-center justify-center mb-4">
                <img src="{{ asset('images/dairybox-icon.png') }}" alt="DairyBox" class="w-full h-full object-contain">
            </div>
            <h2 class="text-base font-bold text-slate-900">No Active Deliveries</h2>
            <p class="text-xs text-slate-500 mt-1 max-w-xs leading-relaxed">
                You have no assigned deliveries right now. New dispatches will appear here automatically.
            </p>
        </div>
    @endforelse
</div>

<script>
    function toggleRiderPanel(panelId, btnId) {
        const panel = document.getElementById(panelId);
        const btn = document.getElementById(btnId);
        if (!panel || !btn) return;

        const isHidden = panel.classList.toggle('hidden');
        const label = btn.querySelector('[data-toggle-label]');
        const icon = btn.querySelector('[data-toggle-icon]');

        btn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
        if (label) {
            label.textContent = isHidden ? 'Show' : 'Hide';
        }
        if (icon) {
            icon.classList.toggle('rotate-180', !isHidden);
        }
    }

    function recalcRiderRemitTotal() {
        // Rider manually enters total remittance amount; do not overwrite rider_remit_amount.
    }
</script>

<!-- Rider Cancellation / Failure Reason Modal -->
<div id="riderCancellationModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs hidden transition-all">
    <div class="bg-white w-full max-w-md rounded-2xl p-5 shadow-2xl border border-slate-200 flex flex-col space-y-4">
        <div class="flex items-start justify-between pb-3 border-b border-slate-100">
            <div>
                <h3 id="riderModalTitle" class="text-base font-bold text-slate-900">Cancel Delivery</h3>
                <p id="riderModalSubtitle" class="text-xs text-slate-500 mt-0.5">Select or enter a reason below.</p>
            </div>
            <button type="button" onclick="closeRiderCancellationModal()" class="text-slate-400 hover:text-slate-700 p-1.5 rounded-lg hover:bg-slate-100 cursor-pointer" aria-label="Close">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>

        <form id="riderCancellationForm" action="" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" name="status" id="rider_modal_status" value="Cancelled">
            <input type="hidden" name="cancelled_after_arrival" id="rider_modal_arrival" value="0">

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-2">Common Reasons (Tap to select)</label>
                <div id="riderPresetContainer" class="flex flex-wrap gap-1.5"></div>
            </div>

            <div>
                <label for="rider_reason_text" class="block text-xs font-bold text-slate-700 mb-1.5">Reason / Notes</label>
                <textarea name="cancellation_reason" id="rider_reason_text" rows="3" required
                    class="block w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-xs focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-400 transition focus:bg-white resize-none"
                    placeholder="Enter reason..."></textarea>
            </div>

            <div class="pt-1 flex flex-col gap-2">
                <button type="submit" id="riderModalSubmitBtn"
                    class="w-full flex items-center justify-center gap-1.5 py-2.5 px-4 rounded-xl text-sm font-bold text-white bg-rose-600 hover:bg-rose-700 transition cursor-pointer">
                    <i class="bi bi-check2-circle"></i>
                    <span id="riderSubmitBtnText">Confirm Cancellation</span>
                </button>
                <button type="button" onclick="closeRiderCancellationModal()"
                    class="w-full py-2.5 text-xs font-semibold text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded-xl transition cursor-pointer">
                    Keep Delivery Active
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
    const riderPresets = {
        arrival: [
            "Customer refused delivery upon arrival",
            "Customer cancelled order at the door",
            "Customer unavailable / not at home",
            "Customer refused payment / cash not ready",
            "Customer requested return / exchange"
        ],
        failed: [
            "Customer unreachable after multiple calls",
            "Incorrect or incomplete delivery address",
            "Delivery address inaccessible or gated",
            "Inclement weather / road impassable",
            "Customer requested rescheduling"
        ],
        cancel: [
            "Customer requested cancellation before arrival",
            "Unable to contact customer (phone unreachable)",
            "Address cannot be located",
            "Vehicle emergency / mechanical breakdown",
            "Package damaged during transit"
        ]
    };

    function openRiderCancellationModal(deliveryId, orderNumber, type, isAfterArrival) {
        const modal = document.getElementById('riderCancellationModal');
        const form = document.getElementById('riderCancellationForm');
        const title = document.getElementById('riderModalTitle');
        const subtitle = document.getElementById('riderModalSubtitle');
        const statusInput = document.getElementById('rider_modal_status');
        const arrivalInput = document.getElementById('rider_modal_arrival');
        const presetContainer = document.getElementById('riderPresetContainer');
        const textarea = document.getElementById('rider_reason_text');
        const submitBtnText = document.getElementById('riderSubmitBtnText');

        form.action = `/rider/deliveries/${deliveryId}/update-status`;
        arrivalInput.value = isAfterArrival ? '1' : '0';

        if (type === 'arrival') {
            statusInput.value = 'Cancelled';
            title.innerText = 'Report Cancellation Upon Arrival';
            subtitle.innerText = `Order #${orderNumber} • Post-arrival incident report`;
            submitBtnText.innerText = 'Submit Post-Arrival Cancellation';
        } else if (type === 'failed') {
            statusInput.value = 'Failed Delivery';
            title.innerText = 'Report Failed Delivery';
            subtitle.innerText = `Order #${orderNumber} • Log delivery failure`;
            submitBtnText.innerText = 'Confirm Failed Delivery';
        } else {
            statusInput.value = 'Cancelled';
            title.innerText = 'Cancel Delivery Assignment';
            subtitle.innerText = `Order #${orderNumber} • State cancellation reason`;
            submitBtnText.innerText = 'Confirm Order Cancellation';
        }

        // Populate preset buttons
        presetContainer.innerHTML = '';
        const presets = riderPresets[type] || riderPresets.cancel;
        presets.forEach((preset) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'text-[10px] px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-rose-50 hover:text-rose-700 text-slate-700 font-medium transition-colors cursor-pointer text-left';
            btn.innerText = preset;
            btn.onclick = () => {
                textarea.value = preset;
                textarea.focus();
            };
            presetContainer.appendChild(btn);
        });

        textarea.value = presets[0] || '';
        modal.classList.remove('hidden');
    }

    function closeRiderCancellationModal() {
        document.getElementById('riderCancellationModal').classList.add('hidden');
    }

    // Active deliveries data map for instantaneous customer details modal rendering
    const deliveryDataMap = {
        @foreach($deliveries as $delivery)
        {{ $delivery->id }}: {
            order: {
                id: {{ $delivery->order->id }},
                order_number: @js($delivery->order->order_number),
                order_status: @js($delivery->order->order_status),
                order_type: @js($delivery->order->order_type),
                is_reservation: {{ $delivery->order->isReservationOrder() ? 'true' : 'false' }},
                payment_method: @js($delivery->order->payment_method),
                payment_status: @js($delivery->order->payment_status),
                is_paid: {{ ($delivery->order->isPaid() || !$delivery->order->hasPendingBalance()) ? 'true' : 'false' }},
                has_pending_balance: {{ $delivery->order->hasPendingBalance() ? 'true' : 'false' }},
                down_payment_paid: @js(number_format((float) ($delivery->order->down_payment_paid ?? 0), 2)),
                collectible_cod: @js(number_format($delivery->order->collectibleCodAmount(), 2)),
                delivery_address: @js($delivery->order->delivery_address),
                schedule_date: @js($delivery->order->schedule_date ? $delivery->order->schedule_date->format('M d, Y') : null),
                schedule_time: @js($delivery->order->schedule_time ? \Carbon\Carbon::parse($delivery->order->schedule_time)->format('h:i A') : 'Flexible Window'),
                subtotal: @js(number_format($delivery->order->subtotal, 2)),
                delivery_fee: @js(number_format($delivery->order->delivery_fee, 2)),
                total_amount: @js(number_format($delivery->order->total_amount, 2)),
                created_at: @js($delivery->order->created_at->format('M d, Y h:i A')),
                items: [
                    @foreach($delivery->order->orderItems as $item)
                    {
                        name: @js($item->product ? $item->product->product_name : 'Dairy Product'),
                        size: @js($item->product ? $item->product->size : null),
                        quantity: {{ $item->quantity }},
                        price: @js(number_format((float) ($item->price ?? $item->unit_price ?? 0), 2)),
                        subtotal: @js(number_format($item->subtotal, 2)),
                    },
                    @endforeach
                ]
            },
            customer: {
                id: {{ $delivery->order->customer->id }},
                name: @js($delivery->order->reservation?->customer_name ?? $delivery->order->customer->name),
                phone: @js($delivery->order->reservation?->contact_number ?? $delivery->order->customer->phone),
                email: @js($delivery->order->customer->email),
                avatar: @js($delivery->order->customer->avatar),
                member_since: @js($delivery->order->customer->created_at->format('M Y')),
                completed_orders_count: {{ $delivery->order->customer->orders()->whereIn('order_status', ['Delivered', 'Paid & Remitted'])->count() }},
                status: @js($delivery->order->customer->status ?? 'active'),
            }
        },
        @endforeach
    };

    function showDeliveryCustomerDetails(deliveryId) {
        const data = deliveryDataMap[deliveryId];
        if (data && window.renderCustomerDetailsModal) {
            window.renderCustomerDetailsModal(data.order, data.customer);
        } else if (data) {
            window.location.href = `/rider/orders/${data.order.id}`;
        }
    }
</script>
@endsection
