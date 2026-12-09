@extends('layouts.admin')

@section('title', 'Admin Dashboard')
@section('page_title', 'Dashboard')

@section('content')
<!-- Header & Primary Actions -->
<div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <h2 class="text-xl font-extrabold text-slate-900 tracking-tight">
            Welcome back, {{ auth()->user()->name }}
        </h2>
        <p class="text-xs text-slate-500 mt-0.5">
            Key sales metrics, stock alerts, and recent orders at a glance.
        </p>
    </div>
    <div class="flex items-center gap-2 shrink-0">
        <button type="button" onclick="openWalkInModal()" class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition cursor-pointer">
            <i class="bi bi-plus-lg"></i>
            <span>New Walk-in Sale</span>
        </button>
        <a href="{{ route('admin.orders.index') }}" class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 transition">
            <span>Manage Orders</span>
        </a>
    </div>
</div>

<!-- 3 Core KPI Cards -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 flex items-center justify-between">
        <div class="min-w-0 pr-2">
            <span class="text-xs font-semibold text-slate-500 block">Total Revenue</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1 truncate">₱{{ number_format($totalSales, 2) }}</span>
        </div>
        <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
            <i class="bi bi-wallet2 text-lg"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 flex items-center justify-between">
        <div class="min-w-0 pr-2">
            <span class="text-xs font-semibold text-slate-500 block">Total Orders</span>
            <span id="dashboardTotalOrders" class="text-2xl font-extrabold text-slate-900 block mt-1 truncate">{{ $totalOrders }}</span>
        </div>
        <div class="w-10 h-10 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center shrink-0">
            <i class="bi bi-cart-check text-lg"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 flex items-center justify-between">
        <div class="min-w-0 pr-2">
            <span class="text-xs font-semibold text-slate-500 block">Active Products</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1 truncate">{{ $totalProducts }}</span>
        </div>
        <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
            <i class="bi bi-box-seam text-lg"></i>
        </div>
    </div>
</div>

<!-- Actionable Stock Alerts (Only shown when needed) -->
@if($lowStockAlerts > 0 || $nearExpirationAlerts > 0)
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
    @if($lowStockAlerts > 0)
        <a href="{{ route('admin.inventory.index') }}" class="bg-rose-50 border border-rose-200 rounded-2xl px-4 py-3.5 flex items-center justify-between hover:bg-rose-100/70 transition">
            <div class="flex items-center gap-3 text-rose-900">
                <i class="bi bi-exclamation-triangle-fill text-lg text-rose-600"></i>
                <div>
                    <span class="block text-xs font-bold">Low Stock Alert</span>
                    <span class="text-xs text-rose-700">{{ $lowStockAlerts }} {{ \Illuminate\Support\Str::plural('product', $lowStockAlerts) }} below 10 units</span>
                </div>
            </div>
            <span class="text-xs font-bold text-rose-700 shrink-0">Restock &rarr;</span>
        </a>
    @endif

    @if($nearExpirationAlerts > 0)
        <button type="button" onclick="openNearestExpiryModal()" class="w-full text-left bg-amber-50 border border-amber-200 rounded-2xl px-4 py-3.5 flex items-center justify-between hover:bg-amber-100/70 transition cursor-pointer">
            <div class="flex items-center gap-3 text-amber-950 min-w-0">
                <i class="bi bi-clock-history text-lg text-amber-600 shrink-0"></i>
                <div class="min-w-0">
                    <span class="block text-xs font-bold">Nearest Expiry</span>
                    <span class="text-xs text-amber-800 block truncate">
                        {{ $nearExpirationAlerts }} {{ \Illuminate\Support\Str::plural('product', $nearExpirationAlerts) }} with upcoming expiry
                        @if(!empty($nearestExpiryBatch))
                            &middot; Soonest: {{ $nearestExpiryBatch['expiration_label'] }}
                        @endif
                    </span>
                </div>
            </div>
            <span class="text-xs font-bold text-amber-800 shrink-0 ml-3">View List &rarr;</span>
        </button>
    @endif
</div>
@endif

@if(isset($reservationsNeedingRestock) && $reservationsNeedingRestock->isNotEmpty())
<!-- Low-Stock / Out-of-Stock Warnings for Active Reservations -->
<div class="mb-6 bg-white rounded-2xl border border-rose-300 shadow-xs overflow-hidden">
    <div class="px-5 py-4 bg-rose-50/70 border-b border-rose-200/80 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill text-rose-600 text-sm"></i>
            <h3 class="text-sm font-extrabold text-rose-950">Reservation Stock Warnings — Restock Required</h3>
            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                {{ $reservationsNeedingRestock->count() }}
            </span>
        </div>
        <a href="{{ route('admin.inventory.index') }}" class="text-xs font-bold text-rose-700 hover:underline">
            Restock in Inventory &rarr;
        </a>
    </div>

    <div class="divide-y divide-slate-100">
        @foreach($reservationsNeedingRestock as $entry)
            @php
                $rRes = $entry['reservation'];
                $rItems = $entry['items'];
            @endphp
            <div class="px-5 py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3 text-xs">
                <div class="space-y-1.5 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <a href="{{ route('admin.reservations.show', $rRes->id) }}" class="font-mono font-extrabold text-sky-700 hover:underline">
                            {{ $rRes->reservation_code }}
                        </a>
                        <span class="font-bold text-slate-900">{{ $rRes->customer_name }}</span>
                        <span class="text-slate-500">
                            &middot; Needed by <strong class="text-slate-800">{{ $rRes->pickup_date->format('M d, Y') }}</strong>
                            @if($rRes->formatted_pickup_time)
                                ({{ $rRes->formatted_pickup_time }})
                            @endif
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @foreach($rItems as $rItem)
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-[11px] font-semibold {{ $rItem['status'] === 'out_of_stock' ? 'bg-rose-50 text-rose-800 border-rose-200' : 'bg-amber-50 text-amber-900 border-amber-200' }}">
                                <span class="font-bold">{{ $rItem['label'] }}:</span>
                                <span>{{ $rItem['product_name'] }}</span>
                                <span class="text-[10px] opacity-80">({{ $rItem['available_qty'] }}/{{ $rItem['required_qty'] }} avail · Restock +{{ $rItem['shortage_qty'] }} pcs)</span>
                            </span>
                        @endforeach
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <a href="{{ route('admin.inventory.index') }}"
                       class="px-3 py-1.5 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 transition">
                        Restock
                    </a>
                    <a href="{{ route('admin.reservations.show', $rRes->id) }}"
                       class="px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition">
                        View
                    </a>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endif

@if(isset($pendingReservations) && $pendingReservations->isNotEmpty())
<!-- Pending Reservations Awaiting Admin Confirmation -->
<div class="mb-6 bg-white rounded-2xl border border-amber-300 shadow-xs overflow-hidden">
    <div class="px-5 py-4 bg-amber-50/70 border-b border-amber-200/80 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <h3 class="text-sm font-extrabold text-slate-900">Pending Reservations — Awaiting Confirmation</h3>
            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-900 border border-amber-200">
                {{ $pendingReservations->count() }}
            </span>
        </div>
        <a href="{{ route('admin.reservations.index', ['status' => 'Pending']) }}" class="text-xs font-bold text-amber-900 hover:underline">
            View All Pending &rarr;
        </a>
    </div>

    <div class="divide-y divide-slate-100">
        @foreach($pendingReservations as $pRes)
            @php
                $pItems = $pRes->lineItems();
                $pItemsText = collect($pItems)->map(fn ($i) => "{$i['product_name']} ({$i['size']}) x{$i['quantity']}")->implode(', ');
                $pRestockItems = $pRes->restockItems();
            @endphp
            <div class="px-5 py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4 text-xs">
                <div class="space-y-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <a href="{{ route('admin.reservations.show', $pRes->id) }}" class="font-mono font-extrabold text-sky-700 hover:underline">
                            {{ $pRes->reservation_code }}
                        </a>
                        <span class="font-bold text-slate-900">{{ $pRes->customer_name }}</span>
                        <span class="font-mono text-[11px] text-slate-500">{{ $pRes->contact_number }}</span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $pRes->isFullPaymentPreference() ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-indigo-50 text-indigo-700 border-indigo-200' }}">
                            {{ $pRes->payment_preference_label }}
                        </span>
                        @if($pRes->downpayment_method)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $pRes->downpayment_status === 'rejected' ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-sky-50 text-sky-700 border-sky-200' }}">
                                {{ $pRes->downpayment_method }}
                                @if($pRes->downpayment_status === 'rejected')
                                    &middot; Proof Rejected
                                @elseif($pRes->downpayment_proof_url)
                                    &middot; Proof Uploaded
                                @endif
                            </span>
                        @endif
                        @if(!empty($pRestockItems))
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                Restock Needed
                            </span>
                        @endif
                    </div>
                    <p class="text-slate-600 truncate">{{ $pItemsText }}</p>
                    <p class="text-[11px] text-slate-500">
                        Schedule: <strong class="text-slate-800">{{ $pRes->pickup_date->format('M d, Y') }}</strong>
                        @if($pRes->formatted_pickup_time)
                            &middot; <strong class="text-slate-800">{{ $pRes->formatted_pickup_time }}</strong>
                        @endif
                        &middot; Total: <strong class="text-slate-900">₱{{ number_format((float) $pRes->total_amount, 2) }}</strong>
                        &middot; {{ $pRes->isFullPaymentPreference() ? 'Full Payment' : '50% Downpayment' }}: <strong class="text-emerald-700">₱{{ number_format((float) $pRes->down_payment, 2) }}</strong>
                        &middot; Remaining: <strong class="text-amber-800">₱{{ number_format((float) $pRes->remaining_balance, 2) }}</strong>
                    </p>
                </div>

                <div class="flex items-center gap-2 shrink-0 flex-wrap">
                    @if($pRes->downpayment_proof_url)
                        <a href="{{ $pRes->downpayment_proof_url }}" target="_blank" rel="noopener noreferrer"
                           class="px-3 py-1.5 rounded-xl text-xs font-semibold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 transition">
                            View Proof
                        </a>
                    @endif
                    <form action="{{ route('admin.reservations.downpayment.approve', $pRes->id) }}" method="POST" class="inline">
                        @csrf
                        <button type="submit" class="px-3.5 py-1.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition cursor-pointer">
                            Approve &amp; Confirm
                        </button>
                    </form>
                    <a href="{{ route('admin.reservations.receipt', $pRes->id) }}"
                       class="px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition">
                        Receipt
                    </a>
                    <a href="{{ route('admin.reservations.show', $pRes->id) }}"
                       class="px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 transition">
                        Review
                    </a>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endif

<!-- Sales & Best Sellers Overview -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-5 mb-6">
    <!-- Monthly Revenue Chart -->
    <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200/80 p-5 flex flex-col">
        <div class="flex items-start justify-between gap-3 pb-4 mb-4 border-b border-slate-100">
            <div class="min-w-0">
                <h3 class="text-sm font-bold text-slate-900">Monthly Revenue</h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    @if(!empty($salesPeriodLabel))
                        Last {{ count($salesLabels) }} {{ \Illuminate\Support\Str::plural('month', count($salesLabels)) }} ({{ $salesPeriodLabel }})
                    @else
                        Recent monthly sales performance
                    @endif
                </p>
            </div>
            @if(!empty($salesValues))
                <div class="text-right shrink-0">
                    <span class="block text-[11px] font-medium text-slate-500">Period Total</span>
                    <span class="text-sm font-extrabold text-slate-900 tabular-nums">₱{{ number_format($recentSixMonthsRevenue ?? 0, 2) }}</span>
                </div>
            @endif
        </div>

        <div class="h-64 relative w-full flex-1">
            @if(!empty($salesValues))
                <canvas id="salesChart"></canvas>
            @else
                <div class="h-full flex flex-col items-center justify-center text-center px-4">
                    <p class="text-xs font-semibold text-slate-700">No monthly revenue recorded yet.</p>
                    <p class="text-xs text-slate-500 mt-1">Completed sales will appear here automatically.</p>
                </div>
            @endif
        </div>
    </div>

    <!-- Top Products Ranked List -->
    <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200/80 p-5 flex flex-col">
        <div class="flex items-start justify-between gap-3 pb-4 mb-4 border-b border-slate-100">
            <div class="min-w-0">
                <h3 class="text-sm font-bold text-slate-900">Top Products</h3>
                <p class="text-xs text-slate-500 mt-0.5">Best sellers by units sold</p>
            </div>
            <a href="{{ route('admin.products.index') }}" class="text-xs font-bold text-sky-700 hover:text-sky-800 shrink-0">
                View All &rarr;
            </a>
        </div>

        <div class="flex-1 flex flex-col justify-center">
            @if(isset($topProducts) && $topProducts->isNotEmpty())
                <div class="space-y-4">
                    @foreach($topProducts as $idx => $item)
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="w-6 h-6 rounded-lg text-[11px] font-bold flex items-center justify-center shrink-0 {{ $idx === 0 ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $idx + 1 }}
                                    </span>
                                    <div class="min-w-0">
                                        <span class="text-xs font-bold text-slate-800 block truncate">{{ $item['name'] }}</span>
                                        @if(!empty($item['size']))
                                            <span class="text-[11px] text-slate-500 block leading-tight">{{ $item['size'] }}</span>
                                        @endif
                                    </div>
                                </div>
                                <span class="text-xs font-extrabold text-slate-900 shrink-0 tabular-nums">
                                    {{ number_format($item['total_qty']) }} {{ \Illuminate\Support\Str::plural('unit', $item['total_qty']) }}
                                </span>
                            </div>
                            <div class="h-2 w-full bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full rounded-full {{ $idx === 0 ? 'bg-amber-500' : 'bg-sky-500' }}"
                                     style="width: {{ max(6, $item['percent']) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="py-10 text-center">
                    <p class="text-xs font-semibold text-slate-700">No product sales recorded yet.</p>
                    <p class="text-xs text-slate-500 mt-1">Top-selling products will appear once orders are delivered.</p>
                </div>
            @endif
        </div>
    </div>
</div>

@if(isset($pendingRescheduleRequests) && $pendingRescheduleRequests->isNotEmpty())
<!-- Pending Order Reschedule Requests -->
<div class="bg-white rounded-2xl border border-amber-200 overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-amber-100 bg-amber-50/40 flex items-center justify-between gap-2">
        <div>
            <h3 class="text-sm font-bold text-slate-900">Order Reschedule Requests</h3>
            <p class="text-xs text-slate-500 mt-0.5">Approve to update the delivery schedule and notify both customer and rider.</p>
        </div>
        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-900 border border-amber-200">
            {{ $pendingRescheduleRequests->count() }} pending
        </span>
    </div>

    <div class="divide-y divide-slate-100">
        @foreach($pendingRescheduleRequests as $req)
            @if($req->order)
                <div class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                    <div class="space-y-1 min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <a href="{{ route('admin.orders.show', $req->order->id) }}" class="font-mono font-bold text-sky-700 hover:underline">
                                {{ $req->order->order_number }}
                            </a>
                            <span class="text-slate-700 font-semibold">{{ $req->customer?->name ?? 'Customer' }}</span>
                        </div>
                        <p class="text-slate-600">
                            <span>Current: <strong>{{ $req->formattedCurrentSchedule() }}</strong></span>
                            <span class="mx-1.5 text-slate-400">&rarr;</span>
                            <span class="text-indigo-700">Requested: <strong>{{ $req->formattedRequestedSchedule() }}</strong></span>
                        </p>
                        @if($req->reason)
                            <p class="text-slate-500 italic">"{{ $req->reason }}"</p>
                        @endif
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <form action="{{ route('admin.orders.reschedule.approve', $req->id) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition cursor-pointer">
                                Approve
                            </button>
                        </form>
                        <form action="{{ route('admin.orders.reschedule.reject', $req->id) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition cursor-pointer">
                                Reject
                            </button>
                        </form>
                    </div>
                </div>
            @endif
        @endforeach
    </div>
</div>
@endif

<!-- Recent Rider Remittances & GCash QR Management -->
<div class="grid grid-cols-1 xl:grid-cols-12 gap-5 mb-6">
    <!-- Recent Rider Remittances (Auto-Confirmed) -->
    <div class="xl:col-span-7 bg-white rounded-2xl border border-slate-200/80 overflow-hidden flex flex-col">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-600 flex items-center justify-center shrink-0">
                    <i class="bi bi-wallet2 text-sm"></i>
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="text-sm font-bold text-slate-900">Recent Rider Remittances</h3>
                        @if(isset($pendingRemittances) && $pendingRemittances->count() > 0)
                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-bold">
                                {{ $pendingRemittances->count() }} confirmed
                            </span>
                        @endif
                    </div>
                    <p class="text-[11px] text-slate-500">Remittance status updates automatically once a rider submits their collection.</p>
                </div>
            </div>
            <a href="{{ route('admin.remittances.index') }}" class="text-xs font-bold text-sky-700 hover:text-sky-800 shrink-0">
                View All &rarr;
            </a>
        </div>

        @if(isset($pendingRemittances) && $pendingRemittances->isNotEmpty())
            <div class="divide-y divide-slate-100">
                @foreach($pendingRemittances as $remit)
                    @php
                        $orderList = $remit->orders->pluck('order_number')->implode(', ');
                        $variance = round((float) $remit->variance, 2);
                    @endphp
                    <div class="p-4 hover:bg-slate-50/70 transition-colors flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="space-y-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold text-slate-900">{{ $remit->reference_no }}</span>
                                <span class="px-2 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-[10px] font-bold uppercase">Remitted</span>
                                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-semibold">{{ $remit->payment_method }}</span>
                            </div>
                            <p class="text-xs text-slate-700">
                                Rider: <strong class="text-slate-900">{{ $remit->rider?->name ?? 'Rider' }}</strong>
                                &middot; Remitted Amount: <strong class="text-emerald-700">₱{{ number_format((float) $remit->actual_amount, 2) }}</strong>
                                <span class="text-slate-500">(Expected: ₱{{ number_format((float) $remit->expected_amount, 2) }})</span>
                                @if(abs($variance) > 0.009)
                                    <span class="font-bold {{ $variance < 0 ? 'text-rose-600' : 'text-sky-700' }}">
                                        &middot; Diff: {{ $variance > 0 ? '+' : '' }}₱{{ number_format($variance, 2) }}
                                    </span>
                                @endif
                            </p>
                            <p class="text-[11px] text-slate-500 truncate">
                                Orders ({{ $remit->orders_count }}): <span class="font-mono text-slate-700">{{ $orderList ?: '—' }}</span>
                                &middot; {{ $remit->created_at?->timezone('Asia/Manila')->format('M d, Y h:i A') }}
                            </p>
                            @if($remit->notes)
                                <p class="text-[11px] text-slate-500 italic">"{{ $remit->notes }}"</p>
                            @endif
                        </div>

                        <a href="{{ route('admin.remittances.index') }}" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition shrink-0">
                            <span>Details</span>
                            <i class="bi bi-arrow-right text-[10px]"></i>
                        </a>
                    </div>
                @endforeach
            </div>
        @else
            <div class="p-8 text-center text-xs text-slate-500 my-auto">
                <i class="bi bi-wallet2 text-2xl text-slate-400 block mb-1.5"></i>
                No rider remittances recorded yet.
            </div>
        @endif
    </div>

    <!-- GCash QR Code Management -->
    <div id="gcash-qr-management" class="xl:col-span-5 bg-white rounded-2xl border border-slate-200/80 overflow-hidden flex flex-col">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-600 flex items-center justify-center shrink-0">
                    <i class="bi bi-qr-code-scan text-sm"></i>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">GCash QR Code Management</h3>
                    <p class="text-[11px] text-slate-500">Shown automatically at Customer Checkout for Online Payment.</p>
                </div>
            </div>
            @if(!empty($gcashQr['url']))
                <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold uppercase shrink-0">Active</span>
            @else
                <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 border border-slate-200 text-[10px] font-bold uppercase shrink-0">Not Set</span>
            @endif
        </div>

        <div class="p-5 grid grid-cols-1 sm:grid-cols-12 gap-4 items-start">
            <!-- Current QR Preview & Delete -->
            <div class="sm:col-span-5 flex flex-col items-center text-center bg-slate-50/80 border border-slate-200/80 rounded-2xl p-3.5">
                @if(!empty($gcashQr['url']))
                    <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-2xs mb-2.5">
                        <img id="adminDashboardQrImg" src="{{ $gcashQr['url'] }}" alt="Active Owner GCash QR Code"
                            class="w-36 h-36 object-contain" style="image-rendering: crisp-edges;">
                    </div>
                    @if(!empty($gcashQr['account_name']))
                        <p class="text-xs font-bold text-slate-900 leading-tight">{{ $gcashQr['account_name'] }}</p>
                    @endif
                    @if(!empty($gcashQr['account_number']))
                        <p class="text-[11px] font-mono text-slate-600 mt-0.5">{{ $gcashQr['account_number'] }}</p>
                    @endif
                    <form action="{{ route('admin.gcashQr.delete') }}" method="POST" class="mt-3 w-full"
                        onsubmit="return confirm('Delete the active GCash QR code? Customers will not see a QR code at checkout until a new one is uploaded.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition cursor-pointer">
                            <i class="bi bi-trash3"></i>
                            <span>Delete QR Code</span>
                        </button>
                    </form>
                @else
                    <div class="py-6 px-2 text-slate-400">
                        <i class="bi bi-qr-code text-4xl text-slate-300 block mb-2"></i>
                        <p class="text-xs font-semibold text-slate-700">No Active GCash QR</p>
                        <p class="text-[11px] text-slate-500 mt-1">Upload a clear GCash QR code to show at checkout.</p>
                    </div>
                @endif
            </div>

            <!-- Upload / Edit / Replace Form -->
            <form action="{{ route('admin.gcashQr.save') }}" method="POST" enctype="multipart/form-data" class="sm:col-span-7 space-y-3">
                @csrf
                <div>
                    <label for="dashboard_gcash_qr_image" class="block text-[11px] font-bold text-slate-700 mb-1">
                        {{ !empty($gcashQr['url']) ? 'Replace GCash QR Image (Optional)' : 'Upload GCash QR Code Image' }}
                    </label>
                    <input type="file" id="dashboard_gcash_qr_image" name="gcash_qr_image" accept="image/jpeg,image/png,image/webp"
                        {{ empty($gcashQr['url']) ? 'required' : '' }}
                        onchange="previewAdminDashboardQr(this)"
                        class="block w-full text-[11px] text-slate-600 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[11px] file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 bg-slate-50 border border-slate-200 rounded-xl p-1">
                    @error('gcash_qr_image')
                        <p class="text-[11px] text-rose-600 font-medium mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="dashboard_gcash_account_name" class="block text-[11px] font-bold text-slate-700 mb-1">GCash Account Name</label>
                    <input type="text" id="dashboard_gcash_account_name" name="gcash_account_name"
                        value="{{ old('gcash_account_name', $gcashQr['account_name'] ?? '') }}"
                        placeholder="e.g. DairyBox Official"
                        class="w-full px-3 py-2 text-xs text-slate-900 bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500">
                    @error('gcash_account_name')
                        <p class="text-[11px] text-rose-600 font-medium mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="dashboard_gcash_account_number" class="block text-[11px] font-bold text-slate-700 mb-1">GCash Mobile Number</label>
                    <input type="text" id="dashboard_gcash_account_number" name="gcash_account_number"
                        value="{{ old('gcash_account_number', $gcashQr['account_number'] ?? '') }}"
                        placeholder="e.g. 09171234567"
                        class="w-full px-3 py-2 text-xs text-slate-900 bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500">
                    @error('gcash_account_number')
                        <p class="text-[11px] text-rose-600 font-medium mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 transition cursor-pointer">
                    <i class="bi bi-cloud-arrow-up"></i>
                    <span>{{ !empty($gcashQr['url']) ? 'Update / Replace GCash QR' : 'Upload & Activate GCash QR' }}</span>
                </button>
            </form>
        </div>
    </div>
</div>

<script>
    function previewAdminDashboardQr(input) {
        const img = document.getElementById('adminDashboardQrImg');
        if (img && input && input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function (ev) {
                img.src = ev.target.result;
            };
            reader.readAsDataURL(input.files[0]);
        }
    }
</script>

<!-- Recent Orders Table -->
<div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
        <h3 class="text-sm font-bold text-slate-900">Recent Orders</h3>
        <a href="{{ route('admin.orders.index') }}" class="text-xs font-bold text-sky-700 hover:text-sky-800">View All &rarr;</a>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-[560px] w-full divide-y divide-slate-100 text-xs">
            <thead class="bg-slate-50">
                <tr>
                    <th scope="col" class="px-5 py-3 text-left font-bold text-slate-500">Order #</th>
                    <th scope="col" class="px-5 py-3 text-left font-bold text-slate-500">Customer</th>
                    <th scope="col" class="px-5 py-3 text-left font-bold text-slate-500">Type</th>
                    <th scope="col" class="px-5 py-3 text-right font-bold text-slate-500">Total</th>
                    <th scope="col" class="px-5 py-3 text-left font-bold text-slate-500">Status</th>
                    <th scope="col" class="px-5 py-3 text-right font-bold text-slate-500">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
                @forelse($recentOrders as $order)
                <tr class="hover:bg-slate-50/60 transition-colors">
                    <td class="px-5 py-3.5 font-mono font-bold text-slate-900">{{ $order->order_number }}</td>
                    <td class="px-5 py-3.5 font-semibold text-slate-800">{{ $order->customer?->name ?? 'Walk-in Customer' }}</td>
                    <td class="px-5 py-3.5 text-slate-600">{{ $order->order_type }}</td>
                    <td class="px-5 py-3.5 text-right font-bold text-slate-900">₱{{ number_format($order->total_amount, 2) }}</td>
                    <td class="px-5 py-3.5">
                        <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $order->statusBadgeClasses() }}">
                            {{ $order->statusBadgeLabel() }}
                        </span>
                    </td>
                    <td class="px-5 py-3.5 text-right">
                        <a href="{{ route('admin.orders.show', $order->id) }}" class="text-sky-700 hover:text-sky-900 font-bold">View</a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-5 py-8 text-center text-slate-500">No orders yet.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Daily Rider Commissions (₱25 Regular / ₱50 for ₱3,000+ Orders) -->
@if(isset($riderCommissions))
<div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden mb-6">
    <!-- Card Header -->
    <div class="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h3 class="text-sm font-bold text-slate-900">Daily Rider Commissions</h3>
            <p class="text-xs text-slate-500 mt-0.5">
                {{ $riderCommissions['date_label'] }} &middot; Automatic ₱25.00 commission for regular orders and ₱50.00 for ₱3,000+ orders.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <form action="{{ route('admin.dashboard') }}" method="GET" class="flex items-center gap-2">
                <label for="commission_date" class="text-xs font-semibold text-slate-600">Date:</label>
                <input type="date" id="commission_date" name="commission_date" value="{{ $riderCommissions['date'] }}" onchange="this.form.submit()"
                    class="text-xs font-semibold text-slate-800 bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
            </form>
            <a href="{{ route('admin.commissions.index') }}"
               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 transition">
                <span>Full Table &rarr;</span>
            </a>
        </div>
    </div>

    <!-- Active Rate Summary Strip -->
    <div class="px-5 py-2.5 bg-slate-50/70 border-b border-slate-100 flex flex-wrap items-center gap-2 text-xs">
        <span class="font-semibold text-slate-600">Commission Rule:</span>
        <span class="bg-white border border-slate-200 px-2.5 py-0.5 rounded-lg text-slate-700">
            <strong class="text-emerald-700">₱25.00</strong> Regular Orders &middot; <strong class="text-emerald-700">₱50.00</strong> Orders ₱3,000+ (Free Delivery)
        </span>
    </div>

    <!-- Adjustable Commission Rates Panel (Hidden until clicked, or open on validation errors) -->
    @php
        $hasTierErrors = $errors->has('tiers') || collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'tiers.'));
    @endphp
    <div id="commissionRatesEditor" class="{{ $hasTierErrors ? '' : 'hidden' }} px-5 py-4 bg-sky-50/40 border-b border-slate-200">
        <form action="{{ route('admin.commissions.updateRates') }}" method="POST" class="space-y-3">
            @csrf
            <input type="hidden" name="commission_date" value="{{ $riderCommissions['date'] }}">

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h4 class="text-xs font-bold text-slate-900">Adjust Commission Rates by Order Value</h4>
                    <p class="text-[11px] text-slate-600">Set the minimum order amount and percentage for each tier. Higher tiers automatically apply once an order reaches that amount.</p>
                </div>
                <button type="button" onclick="addCommissionTierRow()" class="self-start sm:self-auto inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold text-sky-700 bg-white hover:bg-sky-50 border border-sky-200 transition cursor-pointer">
                    <i class="bi bi-plus-lg"></i>
                    <span>Add Tier</span>
                </button>
            </div>

            @if($hasTierErrors)
                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
                    {{ $errors->first() }}
                </div>
            @endif

            <div id="commissionTiersContainer" class="space-y-2">
                @foreach($riderCommissions['tiers'] as $idx => $tier)
                    <div class="commission-tier-row grid grid-cols-12 gap-2 items-center bg-white p-2.5 rounded-xl border border-slate-200">
                        <div class="col-span-6 sm:col-span-5">
                            <label class="block text-[11px] font-semibold text-slate-500 mb-1">Min Order Amount (₱)</label>
                            <input type="number" name="tiers[{{ $idx }}][min_amount]" value="{{ old("tiers.{$idx}.min_amount", $tier['min_amount']) }}" step="0.01" min="0" required
                                class="w-full text-xs font-semibold text-slate-900 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1.5 focus:outline-none focus:border-sky-500">
                        </div>
                        <div class="col-span-4 sm:col-span-5">
                            <label class="block text-[11px] font-semibold text-slate-500 mb-1">Commission Rate (%)</label>
                            <input type="number" name="tiers[{{ $idx }}][rate_percentage]" value="{{ old("tiers.{$idx}.rate_percentage", $tier['rate_percentage']) }}" step="0.5" min="0" max="100" required
                                class="w-full text-xs font-semibold text-slate-900 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1.5 focus:outline-none focus:border-sky-500">
                        </div>
                        <div class="col-span-2 flex justify-end pt-4">
                            <button type="button" onclick="removeCommissionTierRow(this)" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition cursor-pointer" title="Remove tier">
                                <i class="bi bi-trash text-sm"></i>
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                <button type="submit" name="reset_defaults" value="1" class="text-xs font-semibold text-slate-600 hover:text-slate-900 underline cursor-pointer">
                    Reset to Default Tiers
                </button>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="toggleCommissionRatesEditor()" class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-600 bg-white hover:bg-slate-100 border border-slate-200 transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer">
                        Save Rates
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Per-Rider Monitoring Table -->
    <div class="overflow-x-auto">
        <table class="min-w-[620px] w-full divide-y divide-slate-100 text-xs">
            <thead class="bg-slate-50">
                <tr>
                    <th scope="col" class="px-5 py-3 text-left font-bold text-slate-500">Rider</th>
                    <th scope="col" class="px-5 py-3 text-center font-bold text-slate-500">Delivered Orders</th>
                    <th scope="col" class="px-5 py-3 text-right font-bold text-slate-500">Delivered Amount</th>
                    <th scope="col" class="px-5 py-3 text-center font-bold text-slate-500">Commission Rate</th>
                    <th scope="col" class="px-5 py-3 text-right font-bold text-slate-500">Total Earnings</th>
                    <th scope="col" class="px-5 py-3 text-right font-bold text-slate-500">Breakdown</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
                @forelse($riderCommissions['riders'] as $row)
                <tr class="hover:bg-slate-50/60 transition-colors">
                    <td class="px-5 py-3.5">
                        <span class="font-bold text-slate-900 block">{{ $row['rider_name'] }}</span>
                        @if($row['rider_phone'])
                            <span class="text-[11px] text-slate-500 font-mono">{{ $row['rider_phone'] }}</span>
                        @endif
                    </td>
                    <td class="px-5 py-3.5 text-center font-semibold text-slate-700">
                        {{ $row['delivered_count'] }}
                    </td>
                    <td class="px-5 py-3.5 text-right font-bold text-slate-900">
                        ₱{{ number_format($row['delivered_amount'], 2) }}
                    </td>
                    <td class="px-5 py-3.5 text-center">
                        @if(!empty($row['applied_rates']))
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold bg-sky-50 text-sky-700 border border-sky-200">
                                {{ $row['applied_rates_label'] }}
                            </span>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                    <td class="px-5 py-3.5 text-right font-extrabold {{ $row['commission_amount'] > 0 ? 'text-emerald-700' : 'text-slate-400' }}">
                        ₱{{ number_format($row['commission_amount'], 2) }}
                    </td>
                    <td class="px-5 py-3.5 text-right">
                        @if(!empty($row['breakdown']))
                            <button type="button" onclick="document.getElementById('rider-breakdown-{{ $row['rider_id'] }}').classList.toggle('hidden')"
                                class="text-xs font-bold text-sky-700 hover:text-sky-900 cursor-pointer">
                                View Breakdown ({{ count($row['breakdown']) }})
                            </button>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                </tr>
                @if(!empty($row['breakdown']))
                <tr id="rider-breakdown-{{ $row['rider_id'] }}" class="hidden bg-slate-50/70">
                    <td colspan="6" class="px-5 py-3">
                        <div class="space-y-1.5">
                            @foreach($row['breakdown'] as $entry)
                                <div class="flex flex-wrap items-center justify-between gap-2 text-xs bg-white px-3 py-2 rounded-lg border border-slate-200/80">
                                    <div class="flex flex-wrap items-center gap-2 min-w-0">
                                        <span class="font-mono font-bold text-slate-900">{{ $entry['order_number'] }}</span>
                                        <span class="text-slate-500">₱{{ number_format($entry['order_amount'], 2) }}</span>
                                        <span class="text-[11px] font-semibold {{ ($entry['is_online_payment'] ?? false) ? 'text-indigo-700 bg-indigo-50 border-indigo-200' : 'text-slate-700 bg-slate-100 border-slate-200' }} border px-1.5 py-0.5 rounded">{{ $entry['payment_short'] ?? 'Cash on Delivery' }}</span>
                                        <span class="text-[11px] font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 rounded">{{ $entry['delivery_status'] ?? 'Delivered' }}</span>
                                        <span class="text-[11px] font-bold text-sky-700 bg-sky-50 border border-sky-200 px-1.5 py-0.5 rounded">{{ $entry['rate_label'] }}</span>
                                    </div>
                                    <span class="font-extrabold text-emerald-700 shrink-0">₱{{ number_format($entry['commission_amount'], 2) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </td>
                </tr>
                @endif
                @empty
                <tr>
                    <td colspan="6" class="px-5 py-8 text-center text-slate-500">No riders registered yet.</td>
                </tr>
                @endforelse
            </tbody>
            @if($riderCommissions['riders']->isNotEmpty())
            <tfoot class="bg-slate-50/80 border-t border-slate-200">
                <tr>
                    <td class="px-5 py-3 font-bold text-slate-800">Total ({{ $riderCommissions['date_label'] }})</td>
                    <td class="px-5 py-3 text-center font-bold text-slate-900">{{ $riderCommissions['total_delivered_count'] }}</td>
                    <td class="px-5 py-3 text-right font-extrabold text-slate-900">₱{{ number_format($riderCommissions['total_delivered_amount'], 2) }}</td>
                    <td class="px-5 py-3 text-center text-slate-400">—</td>
                    <td class="px-5 py-3 text-right font-extrabold text-emerald-700">₱{{ number_format($riderCommissions['total_commission_amount'], 2) }}</td>
                    <td class="px-5 py-3"></td>
                </tr>
            </tfoot>
            @endif
        </table>
    </div>
</div>
@endif

<!-- Compact Secondary Summaries: Reservations & Demand Forecast -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <!-- Reservation Management Summary -->
    <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden flex flex-col">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0">
                <h3 class="text-sm font-bold text-slate-900 truncate">Reservation Management</h3>
                @if(($totalReservedUnits ?? 0) > 0)
                    <span class="text-[11px] font-semibold text-sky-700 bg-sky-50 border border-sky-200 px-2 py-0.5 rounded-full shrink-0">{{ number_format($totalReservedUnits) }} pcs</span>
                @endif
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <a href="{{ route('admin.reservations.create') }}" class="px-2.5 py-1 rounded-lg text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition">New</a>
                <a href="{{ route('admin.reservations.index') }}" class="text-xs font-bold text-sky-700 hover:text-sky-800">View All</a>
            </div>
        </div>
        <div class="divide-y divide-slate-100 flex-1">
            @forelse(($upcomingReservations ?? collect())->take(4) as $res)
                @php
                    $resItems = $res->lineItems();
                    $firstProd = $resItems[0]['product_name'] ?? ($res->product?->product_name ?? 'Product');
                    $extraProds = max(0, count($resItems) - 1);
                @endphp
                <div class="px-5 py-3 flex items-center justify-between gap-3 text-xs hover:bg-slate-50/60 transition">
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <p class="font-bold text-slate-900 truncate">{{ $res->customer_name }} <span class="font-mono font-semibold text-slate-500">({{ $res->reservation_code }})</span></p>
                            @if($res->status === 'Pending')
                                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">Pending</span>
                            @endif
                            <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold border {{ $res->isFullPaymentPreference() ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-indigo-50 text-indigo-700 border-indigo-200' }}">
                                {{ $res->payment_preference_label }}
                            </span>
                            @if($res->downpayment_method)
                                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-sky-700 border border-sky-200">
                                    {{ $res->downpayment_method }}
                                </span>
                            @endif
                        </div>
                        <p class="text-slate-500 truncate mt-0.5">
                            {{ $firstProd }}
                            @if($extraProds > 0)
                                +{{ $extraProds }} more
                            @endif
                            &middot; {{ $res->quantity }} pcs
                            &middot; {{ $res->pickup_date->format('M d, Y') }}
                            @if($res->formatted_pickup_time)
                                {{ $res->formatted_pickup_time }}
                            @endif
                        </p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        @if($res->canConfirm())
                            <form action="{{ route('admin.reservations.confirm', $res->id) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition cursor-pointer">
                                    Confirm
                                </button>
                            </form>
                        @endif
                        <a href="{{ route('admin.reservations.show', $res->id) }}" class="font-bold text-sky-700 hover:text-sky-900">Manage</a>
                    </div>
                </div>
            @empty
                <div class="px-5 py-8 text-center text-xs text-slate-500">No upcoming reservations.</div>
            @endforelse
        </div>
    </div>

    <!-- Demand Forecast Summary -->
    <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden flex flex-col">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0">
                <h3 class="text-sm font-bold text-slate-900 truncate">Demand Forecast</h3>
                <span class="text-[11px] font-semibold text-indigo-700 bg-indigo-50 px-2 py-0.5 rounded-full shrink-0">{{ $targetMonthLabel }}</span>
            </div>
            <a href="{{ route('admin.forecast.index') }}" class="text-xs font-bold text-indigo-700 hover:text-indigo-900 shrink-0">Open Forecasting &rarr;</a>
        </div>
        <div class="p-5 flex-1 flex flex-col justify-center">
            @if($forecastedCount === 0)
                <div class="text-center py-3">
                    <p class="text-xs font-semibold text-slate-700">No forecasts generated yet.</p>
                    <p class="text-xs text-slate-500 mt-1">Generate demand predictions from completed sales on the Forecasting page.</p>
                </div>
            @else
                @php
                    $riskCount = $stockoutRiskProducts->whereIn('stockout_risk', ['critical', 'low'])->count();
                @endphp
                <div class="grid grid-cols-2 gap-3">
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-100">
                        <span class="block text-[11px] font-medium text-slate-500">Expected Revenue</span>
                        <span class="block text-base font-extrabold text-slate-900 mt-0.5">₱{{ number_format($totalForecastRevenue, 2) }}</span>
                    </div>
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-100">
                        <span class="block text-[11px] font-medium text-slate-500">Stockout Risks</span>
                        <span class="block text-base font-extrabold {{ $riskCount > 0 ? 'text-rose-600' : 'text-emerald-700' }} mt-0.5">
                            {{ $riskCount }} {{ \Illuminate\Support\Str::plural('product', $riskCount) }}
                        </span>
                    </div>
                </div>
                @if($topDemandProducts->isNotEmpty())
                    <p class="text-xs text-slate-600 mt-3.5">
                        Top demand: <strong class="text-slate-900">{{ $topDemandProducts->first()['name'] }}</strong>
                        ({{ round($topDemandProducts->first()['predicted_sales'], 0) }} projected units)
                    </p>
                @endif
            @endif
        </div>
    </div>
</div>

<!-- ========================================== -->
<!-- Nearest Expiry Modal Dialog                -->
<!-- ========================================== -->
<div id="nearestExpiryModal" class="fixed inset-0 z-50 hidden items-center justify-center p-3 sm:p-5 bg-slate-950/60 backdrop-blur-xs overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="nearest-expiry-modal-title">
    <div class="relative bg-white rounded-2xl border border-slate-200/80 shadow-2xl w-full max-w-3xl my-auto overflow-hidden flex flex-col max-h-[88vh]">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 border border-amber-200 flex items-center justify-center shrink-0">
                    <i class="bi bi-clock-history text-base"></i>
                </div>
                <div class="min-w-0">
                    <h3 id="nearest-expiry-modal-title" class="text-sm sm:text-base font-extrabold text-slate-900">Nearest Expiry</h3>
                    <p class="text-xs text-slate-500">Active stock batches ordered from soonest expiration date first.</p>
                </div>
            </div>
            <button type="button" onclick="closeNearestExpiryModal()" class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition-colors cursor-pointer shrink-0" aria-label="Close modal">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>

        <div class="overflow-y-auto flex-1">
            <div class="overflow-x-auto">
                <table class="min-w-[540px] w-full divide-y divide-slate-100 text-xs">
                    <thead class="bg-slate-50 sticky top-0">
                        <tr>
                            <th scope="col" class="px-5 py-3 text-left font-bold text-slate-500">Product</th>
                            <th scope="col" class="px-5 py-3 text-left font-bold text-slate-500">Batch Number</th>
                            <th scope="col" class="px-5 py-3 text-right font-bold text-slate-500">Stock Quantity</th>
                            <th scope="col" class="px-5 py-3 text-right font-bold text-slate-500">Expiration Date</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse(($upcomingExpiryBatches ?? collect()) as $expItem)
                            @php
                                $daysLeft = (int) $expItem['days_left'];
                                $urgencyClass = $daysLeft <= 3
                                    ? 'bg-rose-50 text-rose-700 border-rose-200'
                                    : ($daysLeft <= 7
                                        ? 'bg-amber-50 text-amber-700 border-amber-200'
                                        : 'bg-slate-100 text-slate-600 border-slate-200');
                                $daysLabel = $daysLeft === 0
                                    ? 'Expires today'
                                    : ($daysLeft === 1 ? '1 day left' : "{$daysLeft} days left");
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="px-5 py-3">
                                    <span class="font-bold text-slate-900 block">{{ $expItem['product_name'] }}</span>
                                    @if(!empty($expItem['size']))
                                        <span class="text-[11px] text-slate-500">{{ $expItem['size'] }}</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 font-mono text-[11px] font-bold text-slate-800">
                                        {{ $expItem['batch_number'] }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right font-bold text-slate-900 tabular-nums">
                                    {{ number_format($expItem['stock_quantity']) }} {{ \Illuminate\Support\Str::plural('unit', $expItem['stock_quantity']) }}
                                </td>
                                <td class="px-5 py-3 text-right whitespace-nowrap">
                                    <span class="font-bold {{ $daysLeft <= 7 ? 'text-amber-700' : 'text-slate-800' }}">
                                        {{ $expItem['expiration_label'] }}
                                    </span>
                                    <span class="ml-1.5 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $urgencyClass }}">
                                        {{ $daysLabel }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-5 py-10 text-center text-slate-500">
                                    No active batches with upcoming expiration dates.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50/70 flex items-center justify-between gap-3">
            <a href="{{ route('admin.inventory.index', ['filter' => 'near_expiry']) }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-sky-700 hover:text-sky-900">
                <span>Open in Inventory</span>
                <span>&rarr;</span>
            </a>
            <button type="button" onclick="closeNearestExpiryModal()" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-100 border border-slate-200 transition cursor-pointer">
                Close
            </button>
        </div>
    </div>
</div>

<!-- ========================================== -->
<!-- Walk-in Sale Modal Dialog                  -->
<!-- ========================================== -->
<div id="walkInModal" class="fixed inset-0 z-50 hidden items-center justify-center p-3 sm:p-5 bg-slate-950/60 backdrop-blur-xs overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="modal-title">
    <div class="relative bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-2xl w-full max-w-3xl my-auto overflow-hidden flex flex-col max-h-[92vh]">
        <!-- Modal Header -->
        <div class="p-5 sm:p-6 border-b border-slate-100 bg-gradient-to-r from-emerald-500/[0.06] via-transparent to-amber-500/[0.04] flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center text-lg font-bold shrink-0 shadow-2xs">
                    <i class="bi bi-cart-plus-fill"></i>
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h3 id="modal-title" class="text-base sm:text-lg font-black text-slate-900 tracking-tight">New Walk-in Sale</h3>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-100 text-purple-800 border border-purple-200">
                            <i class="bi bi-person-walking"></i> Walk-in
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-500 mt-0.5">Record counter sale, deduct FIFO product stock, and update sales forecasts immediately.</p>
                </div>
            </div>
            <button type="button" onclick="closeWalkInModal()" class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition-colors cursor-pointer shrink-0" aria-label="Close modal">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>

        <!-- Modal Form -->
        <form action="{{ route('admin.walkInSales.store') }}" method="POST" id="dashboardWalkInForm" class="flex flex-col flex-1 overflow-hidden">
            @csrf

            <!-- Scrollable Form Body -->
            <div class="p-5 sm:p-6 space-y-5 overflow-y-auto flex-1">
                <!-- Customer & Payment Context -->
                <div class="bg-slate-50/80 border border-slate-200/70 rounded-2xl p-4 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <!-- Customer Type -->
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Customer Type</label>
                            <select name="customer_type" id="modal_customer_type" onchange="toggleModalCustomer(this.value)" class="w-full text-xs font-semibold rounded-xl border-slate-200 bg-white py-2 px-3 focus:border-emerald-500 focus:ring-emerald-500 shadow-2xs">
                                <option value="walkin" selected>Walk-in Guest</option>
                                <option value="registered">Registered Customer</option>
                            </select>
                        </div>

                        <!-- Customer Input / Select -->
                        <div id="modal_walkin_name_field">
                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Customer Reference / Name (Optional)</label>
                            <input type="text" name="customer_name" placeholder="e.g. Counter Guest / Juan Dela Cruz" class="w-full text-xs rounded-xl border-slate-200 bg-white py-2 px-3 focus:border-emerald-500 focus:ring-emerald-500 shadow-2xs">
                        </div>

                        <div id="modal_registered_field" class="hidden">
                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Registered Customer</label>
                            <select name="customer_id" class="w-full text-xs rounded-xl border-slate-200 bg-white py-2 px-3 focus:border-emerald-500 focus:ring-emerald-500 shadow-2xs">
                                <option value="">-- Choose Customer --</option>
                                @foreach($customers as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->email }})</option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Payment Method -->
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Payment Method</label>
                            <select name="payment_method" class="w-full text-xs font-semibold rounded-xl border-slate-200 bg-white py-2 px-3 focus:border-emerald-500 focus:ring-emerald-500 shadow-2xs">
                                <option value="cash" selected>Cash</option>
                                <option value="gcash">GCash</option>
                                <option value="card">Card</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                    </div>

                    <!-- Notes -->
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Notes / Remarks (Optional)</label>
                        <input type="text" name="notes" placeholder="e.g. Paid in exact amount, official receipt provided" class="w-full text-xs rounded-xl border-slate-200 bg-white py-2 px-3 focus:border-emerald-500 focus:ring-emerald-500 shadow-2xs">
                    </div>
                </div>

                <!-- Products Selection Section -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                            <i class="bi bi-box-seam text-slate-500"></i>
                            <span>Products to Sell</span>
                        </span>
                        <button type="button" onclick="addModalProductRow()" class="inline-flex items-center gap-1 px-3 py-1 rounded-xl text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 transition-all cursor-pointer">
                            <i class="bi bi-plus-circle"></i>
                            <span>Add Product</span>
                        </button>
                    </div>

                    <!-- Table Header on Desktop -->
                    <div class="hidden sm:grid grid-cols-12 gap-3 px-3 py-1.5 text-[9px] font-bold uppercase tracking-wider text-slate-400 bg-slate-50 rounded-xl">
                        <div class="col-span-5">Product & Stock</div>
                        <div class="col-span-2">Quantity</div>
                        <div class="col-span-2">Price (₱)</div>
                        <div class="col-span-2 text-right">Subtotal</div>
                        <div class="col-span-1 text-center">Remove</div>
                    </div>

                    <!-- Dynamic Rows Container -->
                    <div id="modalItemsContainer" class="space-y-2.5">
                        <!-- Populated by JavaScript -->
                    </div>
                </div>
            </div>

            <!-- Modal Footer / Sticky Summary Bar -->
            <div class="p-4 sm:p-5 border-t border-slate-100 bg-slate-50/70 flex flex-col sm:flex-row items-center justify-between gap-4">
                <div class="w-full sm:w-auto flex items-center justify-between sm:justify-start gap-4">
                    <div>
                        <span class="block text-[9px] uppercase font-bold text-slate-400">Total Items</span>
                        <span id="modalGrandQty" class="text-xs sm:text-sm font-black text-slate-900">0 units</span>
                    </div>
                    <div class="h-8 w-px bg-slate-200 hidden sm:block"></div>
                    <div>
                        <span class="block text-[9px] uppercase font-bold text-slate-400">Total Amount</span>
                        <span id="modalGrandTotal" class="text-lg sm:text-2xl font-black text-emerald-600">₱0.00</span>
                    </div>
                </div>

                <div class="w-full sm:w-auto flex items-center gap-2">
                    <button type="button" onclick="closeWalkInModal()" class="flex-1 sm:flex-initial px-4 py-2 rounded-xl text-xs font-bold text-slate-600 bg-white hover:bg-slate-100 border border-slate-200 transition-all cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" id="modalSubmitBtn" class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 px-5 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 border border-emerald-600 shadow-sm transition-all active:scale-95 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                        <i class="bi bi-check2-circle text-sm"></i>
                        <span>Complete Walk-in Sale</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<!-- Chart.js Library CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Monthly Revenue Line Chart
        const salesCtx = document.getElementById('salesChart');
        if (salesCtx) {
            const ctx2d = salesCtx.getContext('2d');
            const revenueGradient = ctx2d.createLinearGradient(0, 0, 0, 240);
            revenueGradient.addColorStop(0, 'rgba(2, 132, 199, 0.16)');
            revenueGradient.addColorStop(1, 'rgba(2, 132, 199, 0.00)');

            const salesValues = {!! json_encode($salesValues) !!};
            const maxRevenueVal = salesValues.length ? Math.max(...salesValues.map(Number)) : 0;
            const yAxisMax = maxRevenueVal > 80000 ? Math.ceil(maxRevenueVal / 20000) * 20000 : 80000;

            new Chart(salesCtx, {
                type: 'line',
                data: {
                    labels: {!! json_encode($salesLabels) !!},
                    datasets: [{
                        label: 'Revenue',
                        data: salesValues,
                        borderColor: '#0284c7',
                        backgroundColor: revenueGradient,
                        borderWidth: 2.5,
                        fill: true,
                        tension: 0.35,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#ffffff',
                        pointBorderColor: '#0284c7',
                        pointBorderWidth: 2.5
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#0f172a',
                            padding: 10,
                            cornerRadius: 8,
                            displayColors: false,
                            callbacks: {
                                label: function(context) {
                                    const val = Number(context.raw || 0);
                                    return '₱' + val.toLocaleString('en-PH', {
                                        minimumFractionDigits: 2,
                                        maximumFractionDigits: 2
                                    });
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            min: 0,
                            max: yAxisMax,
                            border: { display: false },
                            grid: { color: '#f1f5f9' },
                            ticks: {
                                stepSize: 20000,
                                color: '#64748b',
                                font: { size: 11 },
                                callback: function(value) {
                                    const k = Number(value) / 1000;
                                    return '₱' + (Number.isInteger(k) ? k : k.toFixed(1)) + 'K';
                                }
                            }
                        },
                        x: {
                            border: { display: false },
                            grid: { display: false },
                            ticks: {
                                color: '#64748b',
                                font: { size: 11 }
                            }
                        }
                    }
                }
            });
        }
    });

    // ==========================================
    // Walk-in Sale Modal Interactive Controller
    // ==========================================
    const dashboardAvailableProducts = @json($activeProducts);
    let modalRowCounter = 0;

    function openWalkInModal() {
        const modal = document.getElementById('walkInModal');
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');

        // If no rows exist, initialize first row
        const container = document.getElementById('modalItemsContainer');
        if (container && container.children.length === 0) {
            addModalProductRow();
        }
    }

    function closeWalkInModal() {
        const modal = document.getElementById('walkInModal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
    }

    function openNearestExpiryModal() {
        const modal = document.getElementById('nearestExpiryModal');
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');
    }

    function closeNearestExpiryModal() {
        const modal = document.getElementById('nearestExpiryModal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
    }

    // Close on Escape or click outside
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeWalkInModal();
            closeNearestExpiryModal();
        }
    });

    document.getElementById('walkInModal')?.addEventListener('click', function(e) {
        if (e.target === this) {
            closeWalkInModal();
        }
    });

    document.getElementById('nearestExpiryModal')?.addEventListener('click', function(e) {
        if (e.target === this) {
            closeNearestExpiryModal();
        }
    });

    function toggleModalCustomer(val) {
        const walkinField = document.getElementById('modal_walkin_name_field');
        const regField = document.getElementById('modal_registered_field');
        if (val === 'registered') {
            walkinField?.classList.add('hidden');
            regField?.classList.remove('hidden');
        } else {
            walkinField?.classList.remove('hidden');
            regField?.classList.add('hidden');
        }
    }

    function addModalProductRow(preselectedKey = '', quantity = 1, customPrice = '') {
        modalRowCounter++;
        const rowId = `modal_item_row_${modalRowCounter}`;
        const container = document.getElementById('modalItemsContainer');
        if (!container) return;

        let optionsHtml = '<option value="">-- Choose Active Product --</option>';
        dashboardAvailableProducts.forEach(p => {
            const isOutOfStock = p.stock <= 0;
            const hasMultipleSizes = p.sizes && p.sizes.length > 1;

            if (hasMultipleSizes) {
                optionsHtml += `<optgroup label="${p.product_name} — Current Stock: ${p.stock} (${p.sizes_summary})">`;
                p.sizes.forEach(s => {
                    const optKey = `${p.id}:${s.size}`;
                    const isSelected = optKey === preselectedKey ? 'selected' : '';
                    optionsHtml += `
                        <option value="${optKey}" ${isSelected} ${isOutOfStock ? 'disabled class="text-slate-400"' : ''} data-product-id="${p.id}" data-size="${s.size}" data-price="${s.price}" data-stock="${p.stock}">
                            ${p.product_name} (${s.size}) — ${s.formatted_price} (Current Stock: ${p.stock})
                        </option>
                    `;
                });
                optionsHtml += `</optgroup>`;
            } else {
                const singleSize = p.sizes && p.sizes[0] ? p.sizes[0] : { size: p.size, price: p.base_price, formatted_price: '₱' + p.base_price.toFixed(2) };
                const optKey = `${p.id}:${singleSize.size}`;
                const isSelected = optKey === preselectedKey ? 'selected' : '';
                optionsHtml += `
                    <option value="${optKey}" ${isSelected} ${isOutOfStock ? 'disabled class="text-slate-400"' : ''} data-product-id="${p.id}" data-size="${singleSize.size}" data-price="${singleSize.price}" data-stock="${p.stock}">
                        ${p.product_name} (${singleSize.size}) — ${singleSize.formatted_price} (Current Stock: ${p.stock})
                    </option>
                `;
            }
        });

        const row = document.createElement('div');
        row.id = rowId;
        row.className = "grid grid-cols-1 sm:grid-cols-12 gap-2.5 p-3 sm:p-2.5 bg-slate-50/70 sm:bg-white rounded-2xl sm:rounded-xl border border-slate-200/80 items-start transition-colors shadow-2xs";
        row.innerHTML = `
            <!-- Product Select & Size Selection -->
            <div class="sm:col-span-5 space-y-1">
                <label class="block sm:hidden text-[9px] font-bold uppercase text-slate-400">Product</label>
                <select name="items[${modalRowCounter}][selection]" required onchange="onModalProductChange('${rowId}')" class="modal-product-select w-full text-xs font-medium rounded-xl border-slate-200 bg-white py-1.5 px-2.5 focus:border-emerald-500 focus:ring-emerald-500 shadow-2xs">
                    ${optionsHtml}
                </select>
                <input type="hidden" name="items[${modalRowCounter}][product_id]" class="modal-product-id-input" value="">
                <input type="hidden" name="items[${modalRowCounter}][size]" class="modal-size-input" value="">

                <div class="modal-stock-badge text-[10px] font-semibold text-slate-500 px-0.5"></div>
                <div class="modal-size-pills flex items-center gap-1 flex-wrap pt-0.5"></div>
            </div>

            <!-- Quantity & Price Container (2-col grid on mobile, flattened on sm+) -->
            <div class="sm:col-span-4 grid grid-cols-2 gap-2 sm:contents">
                <!-- Quantity -->
                <div class="sm:col-span-2 pt-0.5">
                    <label class="block sm:hidden text-[9px] font-bold uppercase text-slate-400 mb-1">Quantity</label>
                    <div class="flex items-center">
                        <input type="number" name="items[${modalRowCounter}][quantity]" value="${quantity}" min="1" required oninput="calculateModalTotals()" class="modal-qty-input w-full text-xs font-bold text-center rounded-xl border-slate-200 bg-white py-1.5 px-2 focus:border-emerald-500 focus:ring-emerald-500 shadow-2xs">
                    </div>
                </div>

                <!-- Unit Price -->
                <div class="sm:col-span-2 pt-0.5">
                    <label class="block sm:hidden text-[9px] font-bold uppercase text-slate-400 mb-1">Price (₱)</label>
                    <div class="relative">
                        <span class="absolute left-2.5 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">₱</span>
                        <input type="number" step="0.01" min="0" name="items[${modalRowCounter}][price]" value="${customPrice}" required oninput="calculateModalTotals()" class="modal-price-input w-full text-xs font-bold rounded-xl border-slate-200 bg-white py-1.5 pl-6 pr-2 focus:border-emerald-500 focus:ring-emerald-500 shadow-2xs">
                    </div>
                </div>
            </div>

            <!-- Subtotal & Action (Row on mobile, flattened on sm+) -->
            <div class="flex items-center justify-between sm:contents pt-1 sm:pt-0">
                <!-- Subtotal -->
                <div class="sm:col-span-2 flex items-center justify-between sm:justify-end sm:pt-2">
                    <span class="block sm:hidden text-[9px] font-bold uppercase text-slate-400 mr-2">Subtotal:</span>
                    <span class="modal-subtotal-display text-xs sm:text-sm font-black text-slate-900">₱0.00</span>
                </div>

                <!-- Action -->
                <div class="sm:col-span-1 text-right sm:text-center sm:pt-1">
                    <button type="button" onclick="removeModalProductRow('${rowId}')" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer" title="Remove item">
                        <i class="bi bi-trash3 text-xs"></i>
                    </button>
                </div>
            </div>
        `;

        container.appendChild(row);

        if (preselectedKey) {
            onModalProductChange(rowId);
        } else {
            calculateModalTotals();
        }
    }

    function onModalProductChange(rowId) {
        const row = document.getElementById(rowId);
        if (!row) return;

        const select = row.querySelector('.modal-product-select');
        const priceInput = row.querySelector('.modal-price-input');
        const qtyInput = row.querySelector('.modal-qty-input');
        const stockBadge = row.querySelector('.modal-stock-badge');
        const sizePills = row.querySelector('.modal-size-pills');
        const productIdInput = row.querySelector('.modal-product-id-input');
        const sizeInput = row.querySelector('.modal-size-input');

        const selectedOption = select.options[select.selectedIndex];
        if (!selectedOption || !selectedOption.value) {
            stockBadge.innerHTML = '';
            sizePills.innerHTML = '';
            productIdInput.value = '';
            sizeInput.value = '';
            calculateModalTotals();
            return;
        }

        const productId = parseInt(selectedOption.getAttribute('data-product-id') || '0', 10);
        const currentSize = selectedOption.getAttribute('data-size') || '';
        const stock = parseInt(selectedOption.getAttribute('data-stock') || '0', 10);
        const defaultPrice = parseFloat(selectedOption.getAttribute('data-price') || '0');

        productIdInput.value = productId;
        sizeInput.value = currentSize;

        // Pre-fill price if empty or not overridden
        if (!priceInput.value || parseFloat(priceInput.value) <= 0 || !priceInput.dataset.manualOverride) {
            priceInput.value = defaultPrice.toFixed(2);
        }

        // Adjust qty limit
        qtyInput.max = stock > 0 ? stock : 1;
        if (parseInt(qtyInput.value, 10) > stock) {
            qtyInput.value = stock;
        }

        // Show live badge
        if (stock <= 5) {
            stockBadge.innerHTML = `<span class="text-rose-600 font-bold"><i class="bi bi-exclamation-triangle-fill"></i> Low: ${stock} left</span>`;
        } else {
            stockBadge.innerHTML = `<span class="text-emerald-700 font-bold"><i class="bi bi-check-circle-fill"></i> Current Stock: ${stock} units</span>`;
        }

        // Render size pills
        const productData = dashboardAvailableProducts.find(p => p.id === productId);
        if (productData && productData.sizes && productData.sizes.length > 1) {
            let pillsHtml = '<span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider mr-0.5">Size:</span>';
            productData.sizes.forEach(s => {
                const isSelectedSize = s.size === currentSize;
                pillsHtml += `
                    <button type="button" onclick="selectModalRowSize('${rowId}', ${productId}, '${s.size}', ${s.price})" class="px-2 py-0.5 rounded-lg text-[10px] transition-all cursor-pointer ${isSelectedSize ? 'font-black bg-emerald-600 text-white shadow-2xs' : 'font-semibold bg-white text-slate-700 border border-slate-200 hover:border-emerald-500 hover:text-emerald-700'}">
                        ${s.size} (${s.formatted_price})
                    </button>
                `;
            });
            sizePills.innerHTML = pillsHtml;
        } else {
            sizePills.innerHTML = '';
        }

        calculateModalTotals();
    }

    function selectModalRowSize(rowId, productId, sizeName, sizePrice) {
        const row = document.getElementById(rowId);
        if (!row) return;

        const select = row.querySelector('.modal-product-select');
        const priceInput = row.querySelector('.modal-price-input');
        const sizeInput = row.querySelector('.modal-size-input');

        const targetValue = `${productId}:${sizeName}`;
        select.value = targetValue;
        sizeInput.value = sizeName;
        priceInput.value = parseFloat(sizePrice).toFixed(2);
        delete priceInput.dataset.manualOverride;

        onModalProductChange(rowId);
    }

    function removeModalProductRow(rowId) {
        const container = document.getElementById('modalItemsContainer');
        const rows = container.querySelectorAll('[id^="modal_item_row_"]');
        if (rows.length <= 1) {
            alert('A walk-in sale requires at least one product.');
            return;
        }
        const row = document.getElementById(rowId);
        if (row) {
            row.remove();
            calculateModalTotals();
        }
    }

    function calculateModalTotals() {
        const container = document.getElementById('modalItemsContainer');
        if (!container) return;
        const rows = container.querySelectorAll('[id^="modal_item_row_"]');

        let grandQty = 0;
        let grandTotal = 0.0;
        let hasError = false;

        rows.forEach(row => {
            const select = row.querySelector('.modal-product-select');
            const qtyInput = row.querySelector('.modal-qty-input');
            const priceInput = row.querySelector('.modal-price-input');
            const subtotalDisplay = row.querySelector('.modal-subtotal-display');

            const selectedOption = select.options[select.selectedIndex];
            const stock = selectedOption && selectedOption.value ? parseInt(selectedOption.getAttribute('data-stock') || '0', 10) : 0;

            const qty = parseInt(qtyInput.value, 10) || 0;
            const price = parseFloat(priceInput.value) || 0.0;

            if (selectedOption && selectedOption.value && qty > stock) {
                qtyInput.classList.add('border-rose-500', 'bg-rose-50');
                hasError = true;
            } else {
                qtyInput.classList.remove('border-rose-500', 'bg-rose-50');
            }

            const lineTotal = Math.max(0, qty * price);
            subtotalDisplay.innerText = `₱${lineTotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

            grandQty += qty;
            grandTotal += lineTotal;
        });

        const qtyDisplay = document.getElementById('modalGrandQty');
        const totalDisplay = document.getElementById('modalGrandTotal');
        const submitBtn = document.getElementById('modalSubmitBtn');

        if (qtyDisplay) qtyDisplay.innerText = `${grandQty} unit${grandQty === 1 ? '' : 's'}`;
        if (totalDisplay) totalDisplay.innerText = `₱${grandTotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

        if (submitBtn) {
            submitBtn.disabled = (grandQty <= 0 || grandTotal < 0 || hasError);
        }
    }

    // Adjustable Rider Commission Tiers Editor
    let commissionTierIndex = {{ isset($riderCommissions['tiers']) ? count($riderCommissions['tiers']) : 4 }};

    function toggleCommissionRatesEditor() {
        const panel = document.getElementById('commissionRatesEditor');
        if (panel) panel.classList.toggle('hidden');
    }

    function addCommissionTierRow() {
        const container = document.getElementById('commissionTiersContainer');
        if (!container) return;

        const idx = commissionTierIndex++;
        const row = document.createElement('div');
        row.className = 'commission-tier-row grid grid-cols-12 gap-2 items-center bg-white p-2.5 rounded-xl border border-slate-200';
        row.innerHTML = `
            <div class="col-span-6 sm:col-span-5">
                <label class="block text-[11px] font-semibold text-slate-500 mb-1">Min Order Amount (₱)</label>
                <input type="number" name="tiers[${idx}][min_amount]" value="" step="0.01" min="0" required placeholder="e.g. 500"
                    class="w-full text-xs font-semibold text-slate-900 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1.5 focus:outline-none focus:border-sky-500">
            </div>
            <div class="col-span-4 sm:col-span-5">
                <label class="block text-[11px] font-semibold text-slate-500 mb-1">Commission Rate (%)</label>
                <input type="number" name="tiers[${idx}][rate_percentage]" value="" step="0.5" min="0" max="100" required placeholder="e.g. 8"
                    class="w-full text-xs font-semibold text-slate-900 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1.5 focus:outline-none focus:border-sky-500">
            </div>
            <div class="col-span-2 flex justify-end pt-4">
                <button type="button" onclick="removeCommissionTierRow(this)" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition cursor-pointer" title="Remove tier">
                    <i class="bi bi-trash text-sm"></i>
                </button>
            </div>
        `;
        container.appendChild(row);
    }

    function removeCommissionTierRow(btn) {
        const container = document.getElementById('commissionTiersContainer');
        if (!container) return;
        const rows = container.querySelectorAll('.commission-tier-row');
        if (rows.length <= 1) return;
        btn.closest('.commission-tier-row')?.remove();
    }
</script>
@endsection
