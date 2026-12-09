@extends('layouts.customer')

@section('title', 'My Orders')

@section('content')
<div class="w-full space-y-5">
    <!-- Clean, Airy Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-sky-50 to-cyan-100/70 text-sky-600 flex items-center justify-center border border-sky-100 shadow-2xs shrink-0">
                <i class="bi bi-bag-check-fill text-lg"></i>
            </div>
            <div>
                <h1 class="text-2xl font-bold text-slate-900 font-serif tracking-tight leading-tight">My Orders</h1>
                <p class="text-xs text-slate-500 mt-0.5">Track active orders and view your order history.</p>
            </div>
        </div>
        <a href="{{ route('customer.catalog') }}"
           class="db-btn-primary inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-full text-xs font-bold text-white self-start sm:self-auto">
            <i class="bi bi-shop"></i>
            <span>Shop Products</span>
        </a>
    </div>

    @if(session('order_confirmed'))
        <div role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 flex items-center gap-3 text-emerald-900 shadow-2xs">
            <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                <i class="bi bi-check-circle-fill text-lg"></i>
            </div>
            <div class="text-xs">
                <p class="font-extrabold text-sm text-emerald-900">Order Already Confirmed</p>
                <p class="text-emerald-800 mt-0.5">Order #{{ session('order_confirmed') }} has sufficient available stock and has been automatically confirmed.</p>
            </div>
        </div>
    @endif

    <!-- Orders Card -->
    <div class="db-surface rounded-3xl overflow-hidden">
        <!-- Mobile Card View -->
        <div class="md:hidden divide-y divide-slate-100">
            @forelse($orders as $order)
                @php
                    $statusStyles = [
                        'Pending' => ['bg' => 'bg-amber-50 text-amber-700', 'dot' => 'bg-amber-500'],
                        'Confirmed' => ['bg' => 'bg-sky-50 text-sky-700', 'dot' => 'bg-sky-500'],
                        'Preparing' => ['bg' => 'bg-indigo-50 text-indigo-700', 'dot' => 'bg-indigo-500'],
                        'Ready for Pickup' => ['bg' => 'bg-emerald-50 text-emerald-700', 'dot' => 'bg-emerald-500'],
                        'Out for Delivery' => ['bg' => 'bg-purple-50 text-purple-700', 'dot' => 'bg-purple-500'],
                        'Arrived at Destination' => ['bg' => 'bg-teal-50 text-teal-700', 'dot' => 'bg-teal-500'],
                        'Delivered' => ['bg' => 'bg-emerald-50 text-emerald-700', 'dot' => 'bg-emerald-500'],
                        'Cancelled' => ['bg' => 'bg-rose-50 text-rose-600', 'dot' => 'bg-rose-500'],
                        'Cancelled by Customer' => ['bg' => 'bg-rose-50 text-rose-600', 'dot' => 'bg-rose-500'],
                    ];
                    $displayStatus = in_array($order->order_status, ['Delivered - Pending Remittance', 'Paid & Remitted']) ? 'Delivered' : $order->order_status;
                    $st = $statusStyles[$displayStatus] ?? ['bg' => 'bg-slate-100 text-slate-600', 'dot' => 'bg-slate-400'];
                    $isDeliveryOrder = strtolower((string) $order->order_type) === 'delivery';
                    $orderItems = $order->orderItems;
                    $firstItem = $orderItems->first();
                    $extraItemsCount = max(0, $orderItems->count() - 1);
                    $firstProduct = $firstItem?->product;
                @endphp
                <div id="mobile-order-{{ $order->id }}" class="p-4 space-y-3 db-row-hover record-highlight-target group">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-start gap-3 min-w-0">
                            <a href="{{ route('customer.orders.show', $order->id) }}" class="relative w-12 h-12 rounded-2xl overflow-hidden bg-sky-50/70 border border-slate-200/80 shadow-2xs flex items-center justify-center shrink-0">
                                @if($firstProduct && $firstProduct->image)
                                    <img src="{{ asset('storage/' . $firstProduct->image) }}" alt="{{ $firstProduct->product_name }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                                @else
                                    <i class="bi bi-cup-straw text-sky-400 text-lg"></i>
                                @endif
                                @if($extraItemsCount > 0)
                                    <span class="absolute bottom-0.5 right-0.5 px-1.5 py-0.2 rounded-full bg-slate-900/80 text-white text-[9px] font-bold">+{{ $extraItemsCount }}</span>
                                @endif
                            </a>
                            <div class="min-w-0">
                                <a href="{{ route('customer.orders.show', $order->id) }}" class="text-sm font-bold text-slate-900 hover:text-sky-600 truncate block">
                                    {{ $firstProduct?->product_name ?? $order->order_number }}
                                    @if($extraItemsCount > 0)
                                        <span class="text-xs font-semibold text-sky-600">+{{ $extraItemsCount }} more</span>
                                    @endif
                                </a>
                                <span class="text-[11px] font-mono text-slate-500 block mt-0.5">
                                    {{ $order->order_number }}@if($firstItem) &middot; {{ $orderItems->sum('quantity') }} pcs @endif
                                </span>
                                <span class="text-xs text-slate-500 mt-0.5 flex items-center gap-1.5 flex-wrap">
                                    <span class="inline-flex items-center gap-1 font-medium text-slate-600">
                                        <i class="bi {{ $isDeliveryOrder ? 'bi-truck text-sky-500' : 'bi-shop text-slate-400' }} text-[11px]"></i>
                                        {{ $order->order_type }}
                                    </span>
                                    <span>&middot;</span>
                                    <span>{{ \Carbon\Carbon::parse($order->schedule_date)->format('M d, Y') }}@if($order->schedule_time) &middot; {{ \Carbon\Carbon::parse($order->schedule_time)->format('h:i A') }}@endif</span>
                                </span>
                                @if($order->latestRescheduleRequest)
                                    <span class="mt-1.5 inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {{ $order->latestRescheduleRequest->statusBadgeClasses() }}">
                                        {{ $order->latestRescheduleRequest->statusLabel() }}
                                    </span>
                                @endif
                            </div>
                        </div>
                        <span class="order-status-badge inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-semibold {{ $st['bg'] }} shrink-0">
                            <span class="w-1.5 h-1.5 rounded-full {{ $st['dot'] }}"></span>
                            <span>{{ $displayStatus }}</span>
                        </span>
                    </div>

                    <div class="flex items-center justify-between pt-2.5 border-t border-slate-100 gap-2">
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-extrabold text-slate-900">₱{{ number_format($order->total_amount, 2) }}</span>
                            @if($order->isPaid())
                                <span class="inline-flex items-center gap-1 text-[11px] text-emerald-600 font-semibold">
                                    <i class="bi bi-check-circle-fill text-[10px]"></i>
                                    <span>Paid</span>
                                </span>
                            @endif
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0 flex-wrap">
                            <x-chat-button
                                type="order"
                                :id="$order->id"
                                :label="'Order #' . $order->order_number"
                                :unread="$order->unreadChatCountFor('customer')"
                                size="sm" />
                            @if(in_array($order->order_status, ['Delivered', 'Ready for Pickup', 'Delivered - Pending Remittance', 'Paid & Remitted']))
                                <a href="{{ route('customer.orders.show', $order->id) }}#review-products"
                                   class="db-pill-action inline-flex items-center gap-1 py-1.5 px-3 rounded-full text-[11px] font-semibold text-amber-700 bg-amber-50 hover:bg-amber-100">
                                    <i class="bi bi-star-fill text-amber-400 text-[10px]"></i>
                                    <span>Rate</span>
                                </a>
                            @endif
                            <a href="{{ route('customer.orders.show', $order->id) }}"
                               class="db-pill-action inline-flex items-center gap-1 py-1.5 px-3.5 rounded-full text-[11px] font-semibold text-sky-700 bg-sky-50 hover:bg-sky-100">
                                <span>Track</span>
                                <i class="bi bi-chevron-right text-[9px] db-arrow"></i>
                            </a>
                        </div>
                    </div>
                </div>
            @empty
                <div class="py-14 px-4 text-center">
                    <div class="w-12 h-12 rounded-2xl bg-sky-50 text-sky-500 flex items-center justify-center mx-auto mb-3">
                        <i class="bi bi-bag text-xl"></i>
                    </div>
                    <p class="text-sm font-bold text-slate-800">No orders yet</p>
                    <p class="text-xs text-slate-500 mt-1">Browse the shop to place your first order.</p>
                    <a href="{{ route('customer.catalog') }}" class="db-btn-primary mt-4 inline-flex items-center gap-1.5 py-2.5 px-5 rounded-full text-xs font-bold text-white">
                        <i class="bi bi-shop"></i>
                        <span>Shop Now</span>
                    </a>
                </div>
            @endforelse
        </div>

        <!-- Desktop Table View -->
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/60 border-b border-slate-100 text-[11px] font-semibold text-slate-400 uppercase tracking-wider">
                        <th class="py-4 px-6">Order &amp; Product</th>
                        <th class="py-4 px-5">Type</th>
                        <th class="py-4 px-5">Schedule</th>
                        <th class="py-4 px-5 text-right">Total</th>
                        <th class="py-4 px-5">Status</th>
                        <th class="py-4 px-6 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100/90 bg-white text-xs text-slate-700">
                    @forelse($orders as $order)
                    @php
                        $statusStyles = [
                            'Pending' => ['bg' => 'bg-amber-50 text-amber-700', 'dot' => 'bg-amber-500'],
                            'Confirmed' => ['bg' => 'bg-sky-50 text-sky-700', 'dot' => 'bg-sky-500'],
                            'Preparing' => ['bg' => 'bg-indigo-50 text-indigo-700', 'dot' => 'bg-indigo-500'],
                            'Ready for Pickup' => ['bg' => 'bg-emerald-50 text-emerald-700', 'dot' => 'bg-emerald-500'],
                            'Out for Delivery' => ['bg' => 'bg-purple-50 text-purple-700', 'dot' => 'bg-purple-500'],
                            'Arrived at Destination' => ['bg' => 'bg-teal-50 text-teal-700', 'dot' => 'bg-teal-500'],
                            'Delivered' => ['bg' => 'bg-emerald-50 text-emerald-700', 'dot' => 'bg-emerald-500'],
                            'Cancelled' => ['bg' => 'bg-rose-50 text-rose-600', 'dot' => 'bg-rose-500'],
                            'Cancelled by Customer' => ['bg' => 'bg-rose-50 text-rose-600', 'dot' => 'bg-rose-500'],
                        ];
                        $displayStatus = in_array($order->order_status, ['Delivered - Pending Remittance', 'Paid & Remitted']) ? 'Delivered' : $order->order_status;
                        $st = $statusStyles[$displayStatus] ?? ['bg' => 'bg-slate-100 text-slate-600', 'dot' => 'bg-slate-400'];
                        $isDeliveryOrder = strtolower((string) $order->order_type) === 'delivery';
                        $orderItems = $order->orderItems;
                        $firstItem = $orderItems->first();
                        $firstProduct = $firstItem?->product;
                        $extraItemsCount = max(0, $orderItems->count() - 1);
                        $thumbItems = $orderItems->take(2);
                    @endphp
                    <tr id="order-{{ $order->id }}" data-record-id="order-{{ $order->id }}" data-record-number="{{ $order->order_number }}" class="db-row-hover record-highlight-target group">
                        <td class="py-4 px-6">
                            <div class="flex items-center gap-3.5">
                                <a href="{{ route('customer.orders.show', $order->id) }}" class="flex items-center -space-x-3 shrink-0">
                                    @forelse($thumbItems as $thumbItem)
                                        @php $tp = $thumbItem->product; @endphp
                                        <div class="w-12 h-12 rounded-2xl overflow-hidden bg-sky-50/70 border-2 border-white ring-1 ring-slate-200/80 shadow-xs flex items-center justify-center shrink-0">
                                            @if($tp && $tp->image)
                                                <img src="{{ asset('storage/' . $tp->image) }}" alt="{{ $tp->product_name }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                                            @else
                                                <i class="bi bi-cup-straw text-sky-400 text-base"></i>
                                            @endif
                                        </div>
                                    @empty
                                        <div class="w-12 h-12 rounded-2xl bg-sky-50/70 border border-slate-200/80 flex items-center justify-center shrink-0">
                                            <i class="bi bi-cup-straw text-sky-400 text-base"></i>
                                        </div>
                                    @endforelse
                                    @if($orderItems->count() > 2)
                                        <div class="w-8 h-8 rounded-full bg-slate-900/90 text-white border-2 border-white text-[10px] font-bold flex items-center justify-center shrink-0">
                                            +{{ $orderItems->count() - 2 }}
                                        </div>
                                    @endif
                                </a>

                                <div class="min-w-0">
                                    <a href="{{ route('customer.orders.show', $order->id) }}" class="font-bold text-[13px] text-slate-900 hover:text-sky-600 transition-colors block truncate max-w-[280px]">
                                        {{ $firstProduct?->product_name ?? 'DairyBox Order' }}
                                        @if($extraItemsCount > 0)
                                            <span class="text-[11px] font-semibold text-sky-600 ml-0.5">+{{ $extraItemsCount }} more</span>
                                        @endif
                                    </a>
                                    <span class="font-mono text-[11px] text-slate-500 block mt-0.5">
                                        {{ $order->order_number }}
                                        @if($orderItems->isNotEmpty())
                                            &middot; {{ $orderItems->sum('quantity') }} {{ \Illuminate\Support\Str::plural('pc', $orderItems->sum('quantity')) }}
                                        @endif
                                    </span>
                                </div>
                            </div>
                        </td>
                        <td class="py-4 px-5">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $isDeliveryOrder ? 'bg-sky-50/80 text-sky-700' : 'bg-slate-100/90 text-slate-600' }}">
                                <i class="bi {{ $isDeliveryOrder ? 'bi-truck' : 'bi-shop' }} text-[10px]"></i>
                                <span>{{ $order->order_type }}</span>
                            </span>
                        </td>
                        <td class="py-4 px-5 text-slate-600 whitespace-nowrap">
                            <span class="inline-flex items-center gap-1.5">
                                <i class="bi bi-calendar3 text-[11px] text-slate-400"></i>
                                <span>
                                    {{ \Carbon\Carbon::parse($order->schedule_date)->format('M d, Y') }}
                                    @if($order->schedule_time)
                                        &middot; {{ \Carbon\Carbon::parse($order->schedule_time)->format('h:i A') }}
                                    @endif
                                </span>
                            </span>
                            @if($order->latestRescheduleRequest)
                                <span class="mt-1 inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {{ $order->latestRescheduleRequest->statusBadgeClasses() }}">
                                    {{ $order->latestRescheduleRequest->statusLabel() }}
                                </span>
                            @endif
                        </td>
                        <td class="py-4 px-5 text-right font-extrabold text-[13px] text-slate-900">
                            ₱{{ number_format($order->total_amount, 2) }}
                        </td>
                        <td class="py-4 px-5">
                            <div class="inline-flex items-center gap-2">
                                <span class="order-status-badge inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-semibold {{ $st['bg'] }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $st['dot'] }}"></span>
                                    <span>{{ $displayStatus }}</span>
                                </span>
                                @if($order->isPaid())
                                    <span class="inline-flex items-center gap-1 text-[11px] text-emerald-600 font-semibold">
                                        <i class="bi bi-check-circle-fill text-[10px]"></i>
                                        <span>Paid</span>
                                    </span>
                                @endif
                            </div>
                        </td>
                        <td class="py-4 px-6 text-right">
                            <div class="inline-flex items-center justify-end gap-2">
                                <x-chat-button
                                    type="order"
                                    :id="$order->id"
                                    :label="'Order #' . $order->order_number"
                                    :unread="$order->unreadChatCountFor('customer')"
                                    size="sm" />
                                @if(in_array($order->order_status, ['Delivered', 'Ready for Pickup', 'Delivered - Pending Remittance', 'Paid & Remitted']))
                                    <a href="{{ route('customer.orders.show', $order->id) }}#review-products"
                                       class="db-pill-action inline-flex items-center gap-1 py-1.5 px-3 rounded-full text-[11px] font-semibold text-amber-700 bg-amber-50 hover:bg-amber-100">
                                        <i class="bi bi-star-fill text-amber-400 text-[10px]"></i>
                                        <span>Rate</span>
                                    </a>
                                @endif
                                @if($order->canBeRescheduled() && !$order->hasPendingRescheduleRequest())
                                    <a href="{{ route('customer.orders.show', $order->id) }}#reschedule"
                                       class="db-pill-action inline-flex items-center gap-1 py-1.5 px-3 rounded-full text-[11px] font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100">
                                        <i class="bi bi-calendar-event text-[10px]"></i>
                                        <span>Reschedule</span>
                                    </a>
                                @endif
                                <a href="{{ route('customer.orders.show', $order->id) }}"
                                   class="db-pill-action inline-flex items-center gap-1 py-1.5 px-3.5 rounded-full text-[11px] font-semibold text-sky-700 bg-sky-50 hover:bg-sky-100">
                                    <span>Track</span>
                                    <i class="bi bi-chevron-right text-[9px] db-arrow"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="py-16 text-center">
                            <div class="w-12 h-12 rounded-2xl bg-sky-50 text-sky-500 flex items-center justify-center mx-auto mb-3">
                                <i class="bi bi-bag text-xl"></i>
                            </div>
                            <p class="text-sm font-bold text-slate-800">No orders yet</p>
                            <p class="text-xs text-slate-500 mt-1">Browse the shop to place your first order.</p>
                            <a href="{{ route('customer.catalog') }}" class="db-btn-primary mt-4 inline-flex items-center gap-1.5 py-2.5 px-5 rounded-full text-xs font-bold text-white">
                                <i class="bi bi-shop"></i>
                                <span>Shop Now</span>
                            </a>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($orders->hasPages())
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/30">
                {{ $orders->links() }}
            </div>
        @endif
    </div>
</div>

@if(session('order_confirmed'))
<script>
    document.addEventListener('DOMContentLoaded', () => {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'success',
                title: 'Order Confirmed.',
                text: 'Order #{{ session("order_confirmed") }} has been placed and automatically confirmed.',
                confirmButtonColor: '#059669',
                customClass: { popup: 'rounded-2xl border border-slate-100 shadow-xl' }
            });
        }
    });
</script>
@endif
@endsection
