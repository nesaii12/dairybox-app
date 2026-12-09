@extends('layouts.admin')

@section('title', 'Deliveries')
@section('page_title', 'Deliveries')

@section('content')
<div class="space-y-6">
    <!-- Page Header -->
    <div>
        <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight">Deliveries</h2>
        <p class="text-xs text-slate-500 mt-0.5">Track active rider dispatches, arrivals, and completed handovers.</p>
    </div>

    <!-- 4 Pastel Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="{{ route('admin.deliveries.index', ['status' => 'active']) }}"
           class="block rounded-2xl border p-5 transition {{ $statusFilter === 'active' ? 'bg-sky-50 border-sky-200 ring-2 ring-sky-200/70' : 'bg-sky-50/80 border-sky-100 hover:border-sky-200' }}">
            <span class="text-xs font-semibold text-slate-600 block">Out for Delivery</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($activeCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Currently on the road</span>
        </a>

        <a href="{{ route('admin.deliveries.index', ['status' => 'arrived']) }}"
           class="block rounded-2xl border p-5 transition {{ $statusFilter === 'arrived' ? 'bg-amber-50 border-amber-200 ring-2 ring-amber-200/70' : 'bg-amber-50/80 border-amber-100 hover:border-amber-200' }}">
            <span class="text-xs font-semibold text-slate-600 block">Arrived</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($arrivedCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">At customer location</span>
        </a>

        <a href="{{ route('admin.deliveries.index', ['status' => 'delivered']) }}"
           class="block rounded-2xl border p-5 transition {{ $statusFilter === 'delivered' ? 'bg-emerald-50 border-emerald-200 ring-2 ring-emerald-200/70' : 'bg-emerald-50/80 border-emerald-100 hover:border-emerald-200' }}">
            <span class="text-xs font-semibold text-slate-600 block">Delivered Today</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($deliveredTodayCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Completed handovers</span>
        </a>

        <a href="{{ route('admin.deliveries.index', ['status' => 'incidents']) }}"
           class="block rounded-2xl border p-5 transition {{ $statusFilter === 'incidents' ? 'bg-rose-50 border-rose-200 ring-2 ring-rose-200/70' : 'bg-rose-50/80 border-rose-100 hover:border-rose-200' }}">
            <span class="text-xs font-semibold text-slate-600 block">Post-Arrival Incidents</span>
            <span class="text-2xl font-extrabold {{ $incidentsCount > 0 ? 'text-rose-700' : 'text-slate-900' }} block mt-1.5">{{ number_format($incidentsCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">
                {{ $unverifiedIncidentsCount > 0 ? "{$unverifiedIncidentsCount} awaiting review" : 'Cancelled after arrival' }}
            </span>
        </a>
    </div>

    <!-- Deliveries Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <!-- Tabs & Search -->
        <div class="px-5 py-4 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1.5">
                @php
                    $tabs = [
                        'all' => 'All',
                        'active' => 'Out for Delivery',
                        'arrived' => 'Arrived',
                        'delivered' => 'Delivered',
                        'incidents' => 'Incidents',
                        'cancelled' => 'Cancelled',
                    ];
                @endphp
                @foreach($tabs as $key => $label)
                    <a href="{{ route('admin.deliveries.index', array_merge(request()->query(), ['status' => $key, 'page' => 1])) }}"
                       class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $statusFilter === $key ? 'bg-sky-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                        <span>{{ $label }}</span>
                        @if($key === 'arrived' && $arrivedCount > 0)
                            <span class="ml-1 text-[10px] font-extrabold opacity-90">({{ $arrivedCount }})</span>
                        @endif
                        @if($key === 'incidents' && $incidentsCount > 0)
                            <span class="ml-1 text-[10px] font-extrabold opacity-90">({{ $incidentsCount }})</span>
                        @endif
                    </a>
                @endforeach
            </div>

            <form action="{{ route('admin.deliveries.index') }}" method="GET" class="flex items-center gap-2">
                <input type="hidden" name="status" value="{{ $statusFilter }}">
                <div class="relative">
                    <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" name="search" value="{{ $search }}" placeholder="Search order, customer, or rider..."
                        class="pl-8 pr-3 py-2 text-xs bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-sky-500 w-60 transition">
                </div>
                @if($search)
                    <a href="{{ route('admin.deliveries.index', ['status' => $statusFilter]) }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        <!-- Clean 6-Column Table -->
        <div class="overflow-x-auto">
            <table class="min-w-[780px] w-full divide-y divide-slate-100 text-left text-xs">
                <thead class="bg-slate-50/80 text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-bold">Order</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Customer &amp; Address</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Rider</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Timeline</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Status</th>
                        <th scope="col" class="px-5 py-3.5 font-bold text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($deliveries as $delivery)
                        @php
                            $order = $delivery->order;
                            $customer = $order->customer;
                            $rider = $delivery->rider;
                            $isPostArrivalCancel = $delivery->cancelled_after_arrival;
                            $isCustomerRestricted = $customer->status === 'restricted' && $customer->restricted_until && $customer->restricted_until->isFuture();
                            $displayCustomerName = $order->reservation?->customer_name ?? $customer->name;
                            $displayCustomerPhone = $order->reservation?->contact_number ?? $customer->phone;
                        @endphp
                        <tr id="delivery-{{ $delivery->id }}"
                            data-record-id="delivery-{{ $delivery->id }}"
                            data-record-number="{{ $order->order_number }}"
                            class="hover:bg-slate-50/70 transition-colors record-highlight-target {{ $isPostArrivalCancel && !$delivery->admin_verified_at ? 'bg-rose-50/30' : '' }}">

                            <!-- Order -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                <a href="{{ route('admin.orders.show', $order->id) }}" class="font-mono text-sm font-extrabold text-slate-900 hover:text-sky-700 block">
                                    {{ $order->order_number }}
                                </a>
                                <span class="text-[11px] text-slate-600 block mt-0.5">
                                    ₱{{ number_format((float) $order->total_amount, 2) }} &middot; {{ $order->orderItems->count() }} {{ \Illuminate\Support\Str::plural('item', $order->orderItems->count()) }}
                                </span>
                                @if($order->isReservationOrder())
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold mt-1 {{ $order->hasPendingBalance() ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                                        {{ $order->hasPendingBalance() ? 'COD: ₱' . number_format($order->collectibleCodAmount(), 2) : 'Fully Paid' }}
                                    </span>
                                @endif
                            </td>

                            <!-- Customer & Address -->
                            <td class="px-5 py-4">
                                <div class="max-w-xs space-y-0.5">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="text-sm font-bold text-slate-900">{{ $displayCustomerName }}</span>
                                        @if($isCustomerRestricted)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                                Restricted
                                            </span>
                                        @endif
                                    </div>
                                    @if($displayCustomerPhone)
                                        <span class="text-[11px] font-mono text-slate-500 block">{{ $displayCustomerPhone }}</span>
                                    @endif
                                    <p class="text-[11px] text-slate-600 truncate" title="{{ $order->delivery_address }}">
                                        {{ $order->delivery_address }}
                                    </p>
                                </div>
                            </td>

                            <!-- Rider -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                @if($rider)
                                    <span class="font-bold text-slate-900 block">{{ $rider->name }}</span>
                                    @if($rider->phone)
                                        <span class="text-[11px] font-mono text-slate-500 block mt-0.5">{{ $rider->phone }}</span>
                                    @endif
                                @else
                                    <span class="text-slate-400">Unassigned</span>
                                @endif
                            </td>

                            <!-- Timeline -->
                            <td class="px-5 py-4 whitespace-nowrap text-[11px] space-y-0.5">
                                <span class="text-slate-600 block">Dispatched: {{ $delivery->created_at->timezone('Asia/Manila')->format('M d, g:i A') }}</span>
                                @if($delivery->arrived_at)
                                    <span class="delivery-arrived-time text-amber-700 font-semibold block">Arrived: {{ $delivery->arrived_at->timezone('Asia/Manila')->format('M d, g:i A') }}</span>
                                @endif
                                @if($delivery->delivered_at)
                                    <span class="text-emerald-700 font-semibold block">Delivered: {{ $delivery->delivered_at->timezone('Asia/Manila')->format('M d, g:i A') }}</span>
                                @endif
                            </td>

                            <!-- Status -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                @if($delivery->delivery_status === 'Delivered')
                                    <span class="delivery-status-badge inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Delivered
                                    </span>
                                @elseif($delivery->delivery_status === 'Out for Delivery')
                                    @if($delivery->arrived_at)
                                        <span class="delivery-status-badge inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                            At Customer Location
                                        </span>
                                    @else
                                        <span class="delivery-status-badge inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-sky-50 text-sky-700 border border-sky-200">
                                            Out for Delivery
                                        </span>
                                    @endif
                                @elseif($delivery->delivery_status === 'Cancelled')
                                    <span class="delivery-status-badge inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                        Cancelled
                                    </span>
                                @else
                                    <span class="delivery-status-badge inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        {{ $delivery->delivery_status }}
                                    </span>
                                @endif

                                @if($isPostArrivalCancel)
                                    <span class="block text-[10px] font-semibold text-rose-700 mt-1">Cancelled after rider arrived</span>
                                @endif
                                @if($delivery->cancellation_reason || $order->cancellation_reason)
                                    <span class="text-[11px] text-slate-500 max-w-[180px] truncate block mt-0.5" title="{{ $delivery->cancellation_reason ?? $order->cancellation_reason }}">
                                        {{ $delivery->cancellation_reason ?? $order->cancellation_reason }}
                                    </span>
                                @endif
                            </td>

                            <!-- Actions -->
                            <td class="px-5 py-4 whitespace-nowrap text-right">
                                <div class="inline-flex items-center justify-end gap-1.5 flex-wrap">
                                    @if($isPostArrivalCancel)
                                        @if(!$isCustomerRestricted)
                                            <form action="{{ route('admin.deliveries.verifyRestrict', $delivery->id) }}" method="POST"
                                                onsubmit="return confirm('Verify that {{ addslashes($customer->name) }} cancelled Order #{{ $order->order_number }} after rider arrival? This restricts the customer for 3 days.');">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 transition cursor-pointer">
                                                    Verify &amp; Restrict
                                                </button>
                                            </form>
                                        @else
                                            <form action="{{ route('admin.customers.unrestrict', $customer->id) }}" method="POST"
                                                onsubmit="return confirm('Restore ordering access for {{ addslashes($customer->name) }}?');">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 transition cursor-pointer">
                                                    Lift Restriction
                                                </button>
                                            </form>
                                        @endif
                                    @elseif($delivery->delivery_status === 'Out for Delivery')
                                        <button type="button" onclick="openCancelModal({{ $delivery->id }}, '{{ $order->order_number }}', {{ $delivery->arrived_at ? 'true' : 'false' }})"
                                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition cursor-pointer">
                                            Cancel
                                        </button>
                                    @endif

                                    <a href="{{ route('admin.orders.show', $order->id) }}"
                                       class="px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition">
                                        View
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-14 text-center">
                                <div class="flex flex-col items-center justify-center space-y-2">
                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                                        <i class="bi bi-truck text-xl"></i>
                                    </div>
                                    <p class="text-sm font-bold text-slate-800">No deliveries found</p>
                                    <p class="text-xs text-slate-500">Dispatched rider deliveries will appear here.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($deliveries->hasPages())
            <div class="px-5 py-4 border-t border-slate-100 bg-slate-50/50">
                {{ $deliveries->links() }}
            </div>
        @endif
    </div>
</div>

<!-- Admin Cancel Delivery Modal -->
<div id="cancelDeliveryModal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs hidden">
    <div class="bg-white rounded-2xl p-6 max-w-md w-full mx-4 shadow-xl border border-slate-200">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
            <h3 class="text-base font-bold text-slate-900">Cancel Delivery</h3>
            <button type="button" onclick="closeCancelModal()" class="p-1 text-slate-400 hover:text-slate-600 cursor-pointer">
                <i class="bi bi-x-lg text-sm"></i>
            </button>
        </div>

        <form id="cancelDeliveryForm" method="POST" action="" class="space-y-4">
            @csrf
            <div>
                <span class="block text-xs font-semibold text-slate-500 mb-0.5">Order Number</span>
                <span id="modalOrderNumber" class="text-sm font-bold text-slate-900 font-mono"></span>
            </div>

            <div>
                <label for="cancel_reason" class="block text-xs font-semibold text-slate-700 mb-1">Cancellation Reason</label>
                <textarea name="reason" id="cancel_reason" required rows="3"
                    class="w-full px-3 py-2 text-xs bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:border-sky-500"
                    placeholder="Enter reason for cancelling this delivery..."></textarea>
            </div>

            <div class="p-3 bg-rose-50/70 border border-rose-200 rounded-xl">
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" name="cancelled_after_arrival" id="modalPostArrivalCheck" value="1" class="mt-0.5 rounded text-rose-600 focus:ring-rose-500 border-rose-300">
                    <div class="text-xs text-rose-800">
                        <span class="font-bold block">Cancelled after rider arrived</span>
                        <span class="text-[11px] text-rose-700">Flag this incident so the customer can be restricted for 3 days.</span>
                    </div>
                </label>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" onclick="closeCancelModal()" class="px-4 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-xl transition cursor-pointer">
                    Confirm Cancellation
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openCancelModal(deliveryId, orderNumber, hasArrived) {
        const form = document.getElementById('cancelDeliveryForm');
        form.action = `/admin/deliveries/${deliveryId}/cancel`;
        document.getElementById('modalOrderNumber').textContent = orderNumber;
        const check = document.getElementById('modalPostArrivalCheck');
        check.checked = hasArrived;
        document.getElementById('cancelDeliveryModal').classList.remove('hidden');
    }

    function closeCancelModal() {
        document.getElementById('cancelDeliveryModal').classList.add('hidden');
    }
</script>
@endsection
