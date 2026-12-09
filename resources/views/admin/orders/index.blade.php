@extends('layouts.admin')

@section('title', 'Orders')
@section('page_title', 'Orders')

@section('content')
<div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight">Orders</h2>
            <p class="text-xs text-slate-500 mt-0.5">View and manage customer orders, deliveries, and payment status.</p>
        </div>
        <a href="{{ route('admin.walkInSales.create') }}"
           class="self-start sm:self-auto inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 shadow-xs transition">
            <i class="bi bi-plus-lg"></i>
            <span>New Walk-in Sale</span>
        </a>
    </div>

    <!-- 4 Pastel Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="{{ route('admin.orders.index') }}"
           class="block rounded-2xl border p-5 transition {{ !request('status') ? 'bg-violet-50 border-violet-200 ring-2 ring-violet-200/70' : 'bg-violet-50/80 border-violet-100 hover:border-violet-200' }}">
            <span class="text-xs font-semibold text-slate-600 block">Total Orders</span>
            <span id="kpiTotalOrders" class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($totalOrdersCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">All recorded orders</span>
        </a>

        <a href="{{ route('admin.orders.index', array_filter(['status' => 'Pending', 'type' => request('type'), 'search' => request('search')])) }}"
           class="block rounded-2xl border p-5 transition {{ request('status') === 'Pending' ? 'bg-amber-50 border-amber-200 ring-2 ring-amber-200/70' : 'bg-amber-50/80 border-amber-100 hover:border-amber-200' }}">
            <span class="text-xs font-semibold text-slate-600 block">Pending</span>
            <span id="kpiPendingOrders" class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($pendingOrdersCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Needs preparation</span>
        </a>

        <a href="{{ route('admin.orders.index', array_filter(['status' => 'Out for Delivery', 'type' => request('type'), 'search' => request('search')])) }}"
           class="block rounded-2xl border p-5 transition {{ request('status') === 'Out for Delivery' ? 'bg-sky-50 border-sky-200 ring-2 ring-sky-200/70' : 'bg-sky-50/80 border-sky-100 hover:border-sky-200' }}">
            <span class="text-xs font-semibold text-slate-600 block">Out for Delivery</span>
            <span id="kpiOutForDeliveryOrders" class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($outForDeliveryCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">With delivery riders</span>
        </a>

        <a href="{{ route('admin.orders.index', array_filter(['status' => 'Completed', 'type' => request('type'), 'search' => request('search')])) }}"
           class="block rounded-2xl border p-5 transition {{ request('status') === 'Completed' ? 'bg-emerald-50 border-emerald-200 ring-2 ring-emerald-200/70' : 'bg-emerald-50/80 border-emerald-100 hover:border-emerald-200' }}">
            <span class="text-xs font-semibold text-slate-600 block">Completed</span>
            <span id="kpiCompletedOrders" class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($completedOrdersCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Delivered &amp; remitted</span>
        </a>
    </div>

    <!-- Orders Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <!-- Search & Filter Toolbar -->
        <div class="px-5 py-4 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <form action="{{ route('admin.orders.index') }}" method="GET" class="flex flex-wrap items-center gap-2.5 flex-1">
                <div class="relative flex-1 min-w-[200px] max-w-sm">
                    <i class="bi bi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}"
                        placeholder="Search order # or customer..."
                        class="w-full pl-9 pr-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 transition">
                </div>

                <select name="status" id="status" onchange="this.form.submit()"
                    class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-sky-500 cursor-pointer">
                    <option value="">All Statuses</option>
                    <option value="Pending" {{ request('status') === 'Pending' ? 'selected' : '' }}>Pending</option>
                    <option value="Confirmed" {{ request('status') === 'Confirmed' ? 'selected' : '' }}>Confirmed</option>
                    <option value="Preparing" {{ request('status') === 'Preparing' ? 'selected' : '' }}>Preparing</option>
                    <option value="Ready for Pickup" {{ request('status') === 'Ready for Pickup' ? 'selected' : '' }}>Ready for Pickup</option>
                    <option value="Out for Delivery" {{ request('status') === 'Out for Delivery' ? 'selected' : '' }}>Out for Delivery</option>
                    <option value="Arrived at Destination" {{ request('status') === 'Arrived at Destination' ? 'selected' : '' }}>Arrived at Destination</option>
                    <option value="Completed" {{ request('status') === 'Completed' ? 'selected' : '' }}>Completed</option>
                    <option value="Delivered" {{ request('status') === 'Delivered' ? 'selected' : '' }}>Delivered</option>
                    <option value="Delivered - Pending Remittance" {{ request('status') === 'Delivered - Pending Remittance' ? 'selected' : '' }}>Pending Remittance</option>
                    <option value="Paid & Remitted" {{ request('status') === 'Paid & Remitted' ? 'selected' : '' }}>Paid &amp; Remitted</option>
                    <option value="Cancelled" {{ request('status') === 'Cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>

                <select name="type" id="type" onchange="this.form.submit()"
                    class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-sky-500 cursor-pointer">
                    <option value="">All Types</option>
                    <option value="Delivery" {{ request('type') === 'Delivery' ? 'selected' : '' }}>Delivery</option>
                    <option value="Pickup" {{ request('type') === 'Pickup' ? 'selected' : '' }}>Pick-up</option>
                    <option value="Walk-in" {{ request('type') === 'Walk-in' ? 'selected' : '' }}>Walk-in</option>
                    <option value="Reservation" {{ request('type') === 'Reservation' ? 'selected' : '' }}>Reservation</option>
                </select>

                <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                    Search
                </button>

                @if(request()->hasAny(['search', 'status', 'type']))
                    <a href="{{ route('admin.orders.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 px-1.5">
                        Reset
                    </a>
                @endif
            </form>

            <div class="flex items-center gap-2 text-xs text-slate-500 shrink-0">
                <span>Show:</span>
                <select onchange="window.location.href = updateQueryStringParameter(window.location.href, 'per_page', this.value)"
                    class="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-sky-500 cursor-pointer">
                    @foreach([5, 10, 20, 50, 100] as $sizeOpt)
                        <option value="{{ $sizeOpt }}" {{ (int) request('per_page', session('per_page_orders', 10)) === $sizeOpt ? 'selected' : '' }}>
                            {{ $sizeOpt }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <!-- Clean 6-Column Essential Table -->
        <div class="overflow-x-auto">
            <table class="min-w-[780px] w-full divide-y divide-slate-100 text-left text-xs">
                <thead class="bg-slate-50/80 text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-bold">Order &amp; Schedule</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Customer</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Type &amp; Rider</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Total</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Status</th>
                        <th scope="col" class="px-5 py-3.5 font-bold text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($orders as $order)
                        @php
                            $isWalkIn = $order->order_type === 'Walk-in';
                            $isTerminal = $order->isDelivered() || $order->isCancelled();
                            $customerEmail = $order->customer?->email;
                            $showEmail = $customerEmail && !str_ends_with($customerEmail, '@dairybox.local');
                        @endphp
                        <tr id="order-{{ $order->id }}"
                            data-order-id="{{ $order->id }}"
                            data-order-status="{{ $order->order_status }}"
                            data-record-id="order-{{ $order->id }}"
                            data-record-number="{{ $order->order_number }}"
                            class="hover:bg-slate-50/70 transition-colors record-highlight-target">

                            <!-- Order & Schedule -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                <span class="font-mono text-sm font-extrabold text-slate-900 block">{{ $order->order_number }}</span>
                                <span class="text-[11px] text-slate-500 block mt-0.5">
                                    {{ \Carbon\Carbon::parse($order->schedule_date)->format('M d, Y') }}
                                    @if($order->schedule_time)
                                        &middot; {{ \Carbon\Carbon::parse($order->schedule_time)->format('g:i A') }}
                                    @endif
                                </span>
                            </td>

                            <!-- Customer -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-sm font-bold text-slate-900">{{ $order->customer?->name ?? 'Walk-in Customer' }}</span>
                                    @if($order->customer && $order->customer->isRestricted())
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                            Restricted
                                        </span>
                                    @endif
                                </div>
                                @if($showEmail)
                                    <span class="text-[11px] text-slate-500 block mt-0.5">{{ $customerEmail }}</span>
                                @endif
                            </td>

                            <!-- Type & Rider -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                <span class="font-semibold text-slate-800 block">
                                    {{ $order->order_type === 'Pickup' ? 'Pick-up' : $order->order_type }}
                                </span>
                                @if($order->rider)
                                    <span class="order-rider-name text-[11px] text-slate-500 block mt-0.5">Rider: <strong class="text-slate-700">{{ $order->rider->name }}</strong></span>
                                @elseif($order->order_type === 'Delivery')
                                    <span class="order-rider-name text-[11px] text-amber-700 block mt-0.5">No rider assigned</span>
                                @else
                                    <span class="order-rider-name text-[11px] text-slate-400 block mt-0.5">Store counter</span>
                                @endif
                            </td>

                            <!-- Total -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                <span class="text-sm font-extrabold text-sky-600 block">₱{{ number_format((float) $order->total_amount, 2) }}</span>
                                @if($order->isPaid())
                                    <span class="text-[11px] font-semibold text-emerald-700 block mt-0.5">Paid</span>
                                @elseif($order->isPaymentRejected())
                                    <span class="text-[11px] font-semibold text-rose-600 block mt-0.5">Payment Rejected</span>
                                @elseif($order->isOnlinePayment())
                                    <span class="text-[11px] font-semibold text-amber-700 block mt-0.5">Verify Payment</span>
                                @else
                                    <span class="text-[11px] text-slate-500 block mt-0.5">Cash</span>
                                @endif
                            </td>

                            <!-- Status -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                <span class="order-status-badge inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold border {{ $order->statusBadgeClasses() }}">
                                    {{ $order->statusBadgeLabel() }}
                                </span>
                            </td>

                            <!-- Actions -->
                            <td class="px-5 py-4 whitespace-nowrap text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @if(!$isWalkIn)
                                        <x-chat-button
                                            type="order"
                                            :id="$order->id"
                                            :label="'Order #' . $order->order_number"
                                            :unread="$order->unreadChatCountFor('admin')"
                                            size="xs"
                                            variant="indigo" />
                                    @endif

                                    <a href="{{ route('admin.orders.show', $order->id) }}"
                                       class="order-action-link inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-bold transition {{ $isTerminal ? 'text-slate-700 bg-slate-100 hover:bg-slate-200' : 'text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200/80' }}">
                                        <span>{{ $isTerminal ? 'View' : 'Manage' }}</span>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-14 text-center">
                                <div class="flex flex-col items-center justify-center space-y-2">
                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                                        <i class="bi bi-cart-x text-xl"></i>
                                    </div>
                                    <p class="text-sm font-bold text-slate-800">No orders found</p>
                                    <p class="text-xs text-slate-500">
                                        {{ request()->hasAny(['search', 'status', 'type']) ? 'Try adjusting your search or filter selection.' : 'Customer orders will appear here once placed.' }}
                                    </p>
                                    @if(request()->hasAny(['search', 'status', 'type']))
                                        <a href="{{ route('admin.orders.index') }}" class="mt-2 inline-flex items-center px-4 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition">
                                            Reset Filters
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($orders->hasPages())
            <div class="px-5 py-4 border-t border-slate-100 bg-slate-50/50">
                {{ $orders->links() }}
            </div>
        @endif
    </div>
</div>
@endsection

@section('scripts')
<script>
    (function () {
        const liveStatusUrl = @json(route('admin.orders.liveStatus'));
        let pollTimer = null;
        let isPolling = false;

        function getVisibleOrderIds() {
            return Array.from(document.querySelectorAll('tr[data-order-id]'))
                .map(row => row.dataset.orderId)
                .filter(Boolean);
        }

        function setTextIfPresent(id, value) {
            const el = document.getElementById(id);
            if (el && value !== undefined && value !== null) {
                el.textContent = Number(value).toLocaleString();
            }
        }

        async function syncAdminOrdersStatus() {
            if (isPolling || document.visibilityState === 'hidden') return;
            const ids = getVisibleOrderIds();
            isPolling = true;
            try {
                const params = new URLSearchParams();
                if (ids.length > 0) params.set('ids', ids.join(','));
                const res = await fetch(`${liveStatusUrl}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    cache: 'no-store'
                });
                if (!res.ok) return;
                const data = await res.json();

                if (data.counts) {
                    setTextIfPresent('kpiTotalOrders', data.counts.total);
                    setTextIfPresent('kpiPendingOrders', data.counts.pending);
                    setTextIfPresent('kpiOutForDeliveryOrders', data.counts.out_for_delivery);
                    setTextIfPresent('kpiCompletedOrders', data.counts.completed);
                }

                (data.orders || []).forEach(ord => {
                    const row = document.getElementById(`order-${ord.id}`);
                    if (!row) return;

                    const prevStatus = row.dataset.orderStatus || '';
                    if (prevStatus !== ord.order_status) {
                        row.dataset.orderStatus = ord.order_status;

                        const badge = row.querySelector('.order-status-badge');
                        if (badge) {
                            badge.textContent = ord.status_label;
                            badge.className = `order-status-badge inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold border ${ord.status_classes}`;
                        }

                        const actionLink = row.querySelector('.order-action-link');
                        if (actionLink && ord.is_terminal) {
                            actionLink.className = 'order-action-link inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-bold transition text-slate-700 bg-slate-100 hover:bg-slate-200';
                            const span = actionLink.querySelector('span');
                            if (span) span.textContent = 'View';
                        }

                        row.classList.remove('record-highlight-active');
                        void row.offsetWidth;
                        row.classList.add('record-highlight-active');
                        setTimeout(() => row.classList.remove('record-highlight-active'), 3200);
                    }

                    if (ord.rider_name) {
                        const riderEl = row.querySelector('.order-rider-name');
                        if (riderEl && !riderEl.textContent.includes(ord.rider_name)) {
                            riderEl.className = 'order-rider-name text-[11px] text-slate-500 block mt-0.5';
                            riderEl.innerHTML = 'Rider: <strong class="text-slate-700"></strong>';
                            riderEl.querySelector('strong').textContent = ord.rider_name;
                        }
                    }
                });
            } catch (err) {
                // Silent retry on next cycle
            } finally {
                isPolling = false;
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            pollTimer = setInterval(syncAdminOrdersStatus, 4000);
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') syncAdminOrdersStatus();
            });
            window.addEventListener('focus', syncAdminOrdersStatus);
        });
    })();
</script>
@endsection
