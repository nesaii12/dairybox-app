@extends('layouts.admin')

@section('title', 'Rider Remittances')
@section('page_title', 'Rider Remittances')

@section('content')
<div class="space-y-6 pb-10">
    <!-- Clean Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Rider Remittances</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                View rider remittance submissions and payment totals. Remittance statuses update automatically upon rider submission.
            </p>
        </div>

        <button type="button" onclick="toggleManualRemittanceForm()"
            class="self-start sm:self-auto inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 transition cursor-pointer">
            <i class="bi bi-plus-lg"></i>
            <span>Record Manually</span>
        </button>
    </div>

    <!-- 3 Essential Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <a href="{{ route('admin.remittances.index', ['status' => 'confirmed']) }}"
           class="bg-white rounded-2xl border border-slate-200/80 hover:bg-slate-50/60 p-5 flex items-center justify-between transition">
            <div>
                <span class="text-xs font-semibold text-slate-500 block">Confirmed Remittances</span>
                <span class="text-2xl font-extrabold text-emerald-700 block mt-1">
                    {{ $remittances->total() }}
                </span>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                <i class="bi bi-check2-all text-lg"></i>
            </div>
        </a>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 flex items-center justify-between">
            <div>
                <span class="text-xs font-semibold text-slate-500 block">Remitted Today</span>
                <span class="text-2xl font-extrabold text-slate-900 block mt-1">₱{{ number_format($totalRemittedToday, 2) }}</span>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                <i class="bi bi-check-circle text-lg"></i>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 flex items-center justify-between">
            <div>
                <span class="text-xs font-semibold text-slate-500 block">Unremitted Deliveries</span>
                <span class="text-2xl font-extrabold text-slate-900 block mt-1">₱{{ number_format($totalUnremittedCash, 2) }}</span>
            </div>
            <div class="w-10 h-10 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center">
                <i class="bi bi-bicycle text-lg"></i>
            </div>
        </div>
    </div>

    <!-- Collapsible Manual Record Form (Hidden by Default) -->
    <div id="manualRemittanceCard" class="{{ old('rider_id') || $selectedRiderId ? '' : 'hidden' }} bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Record Remittance Manually</h2>
                <p class="text-xs text-slate-500 mt-0.5">Select a rider and their delivered orders to record and verify cash handover.</p>
            </div>
            <button type="button" onclick="toggleManualRemittanceForm()" class="text-slate-400 hover:text-slate-700 p-1 rounded-lg cursor-pointer" aria-label="Close">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>

        <form id="remittanceForm" action="{{ route('admin.remittances.store') }}" method="POST" class="p-5 space-y-4">
            @csrf
            <input type="hidden" name="action_type" value="confirm">

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <div class="lg:col-span-7 space-y-4">
                    <div>
                        <label for="rider_select" class="block text-xs font-bold text-slate-700 mb-1.5">Rider</label>
                        <select name="rider_id" id="rider_select" required
                            class="block w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 font-semibold text-xs focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 cursor-pointer">
                            <option value="">-- Choose rider --</option>
                            @foreach($activeRiders as $rider)
                                <option value="{{ $rider->id }}" {{ (string) old('rider_id', $selectedRiderId) === (string) $rider->id ? 'selected' : '' }}>
                                    {{ $rider->name }}@if($rider->pending_orders_count > 0) ({{ $rider->pending_orders_count }} pending · ₱{{ number_format($rider->pending_cod_total, 2) }})@endif
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-xs font-bold text-slate-700">Delivered Orders</label>
                            <div id="batch_controls" class="hidden items-center gap-2">
                                <button type="button" id="selectAllOrdersBtn" class="text-[11px] font-bold text-sky-700 hover:underline cursor-pointer">Select All</button>
                                <button type="button" id="deselectAllOrdersBtn" class="text-[11px] font-semibold text-slate-500 hover:underline cursor-pointer">Clear</button>
                            </div>
                        </div>

                        <div id="ordersLoadingSpinner" class="hidden py-6 text-center text-xs text-slate-500 bg-slate-50 rounded-xl border border-slate-200">
                            Loading delivered orders...
                        </div>
                        <div id="noRiderSelectedState" class="py-6 text-center text-xs text-slate-500 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                            Select a rider above to load their unremitted delivered orders.
                        </div>
                        <div id="emptyOrdersState" class="hidden py-6 text-center text-xs text-slate-500 bg-slate-50 rounded-xl border border-slate-200">
                            No unremitted delivered COD orders for this rider.
                        </div>
                        <div id="ordersListWrapper" class="hidden space-y-2 max-h-56 overflow-y-auto"></div>
                    </div>
                </div>

                <div class="lg:col-span-5 bg-slate-50 rounded-xl p-4 border border-slate-200/80 space-y-3">
                    <div class="flex items-center justify-between text-xs pb-2 border-b border-slate-200">
                        <span class="font-semibold text-slate-600">Expected Total</span>
                        <span class="text-base font-extrabold text-slate-900">₱<span id="cashExpectedDisplay">0.00</span></span>
                    </div>

                    <div>
                        <label for="actual_amount" class="block text-xs font-semibold text-slate-700 mb-1">Amount Received (₱)</label>
                        <input type="number" step="0.01" min="0" name="actual_amount" id="actual_amount" required placeholder="0.00"
                            class="block w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-slate-900 font-bold text-sm focus:outline-none focus:border-sky-500">
                    </div>

                    <div>
                        <label for="payment_method" class="block text-xs font-semibold text-slate-700 mb-1">Payment Method</label>
                        <select name="payment_method" id="payment_method" required
                            class="block w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-slate-900 font-semibold text-xs focus:outline-none focus:border-sky-500">
                            <option value="Cash">Cash</option>
                            <option value="GCash">GCash</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>

                    <div>
                        <label for="notes" class="block text-xs font-semibold text-slate-700 mb-1">Notes (Optional)</label>
                        <input type="text" name="notes" id="notes" maxlength="1000" placeholder="Optional remarks..."
                            class="block w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-slate-900 text-xs focus:outline-none focus:border-sky-500">
                    </div>

                    <button type="submit" id="confirmRemittanceBtn"
                        class="w-full py-2.5 px-4 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer">
                        Record Remittance
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Main Section: Remittance Submissions -->
    <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <!-- Status Filter Pills -->
            <div class="flex flex-wrap items-center gap-1.5">
                @php
                    $currentStatus = request('status', 'all');
                @endphp
                <a href="{{ route('admin.remittances.index', array_merge(request()->except(['status', 'page']), ['status' => 'all'])) }}"
                   class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $currentStatus === 'all' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    All
                </a>
                <a href="{{ route('admin.remittances.index', array_merge(request()->except(['status', 'page']), ['status' => 'confirmed'])) }}"
                   class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $currentStatus === 'confirmed' ? 'bg-emerald-600 text-white' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}">
                    Confirmed
                </a>
            </div>

            <!-- Simple Rider & Search Filter -->
            <form action="{{ route('admin.remittances.index') }}" method="GET" class="flex flex-wrap items-center gap-2">
                @if(request()->filled('status'))
                    <input type="hidden" name="status" value="{{ request('status') }}">
                @endif
                <select name="rider_id" onchange="this.form.submit()"
                    class="px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:outline-none focus:border-sky-500 cursor-pointer">
                    <option value="">All Riders</option>
                    @foreach($activeRiders as $r)
                        <option value="{{ $r->id }}" {{ (string) request('rider_id') === (string) $r->id ? 'selected' : '' }}>{{ $r->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search ref # or rider..."
                    class="px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-sky-500 w-44">
                @if(request()->hasAny(['search', 'rider_id', 'status']))
                    <a href="{{ route('admin.remittances.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 px-2">Reset</a>
                @endif
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-[740px] w-full divide-y divide-slate-100 text-left text-xs">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-5 py-3 font-bold text-slate-500">Reference &amp; Date</th>
                        <th class="px-5 py-3 font-bold text-slate-500">Rider</th>
                        <th class="px-5 py-3 font-bold text-slate-500">Delivered Orders</th>
                        <th class="px-5 py-3 text-right font-bold text-slate-500">Amount</th>
                        <th class="px-5 py-3 text-center font-bold text-slate-500">Status</th>
                        <th class="px-5 py-3 text-right font-bold text-slate-500">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($remittances as $remittance)
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="font-mono font-bold text-slate-900 block">{{ $remittance->reference_no }}</span>
                                <span class="text-[11px] text-slate-500">{{ $remittance->created_at->format('M d, Y · h:i A') }}</span>
                            </td>

                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="font-bold text-slate-900 block">{{ $remittance->rider?->name ?? 'Unknown Rider' }}</span>
                                @if($remittance->rider?->phone)
                                    <span class="text-[11px] text-slate-500 font-mono">{{ $remittance->rider->phone }}</span>
                                @endif
                            </td>

                            <td class="px-5 py-3.5">
                                <div class="space-y-1.5">
                                    @foreach($remittance->orders->take(3) as $ord)
                                        @php
                                            $custName = $ord->reservation?->customer_name ?? $ord->customer?->name ?? 'Customer';
                                            $isResOrder = $ord->reservation !== null || $ord->isReservationOrder();
                                            $ordTotal = round((float) $ord->total_amount, 2);
                                            $ordDp = round((float) ($ord->down_payment_paid > 0 ? $ord->down_payment_paid : ($ord->reservation?->down_payment ?? 0)), 2);
                                            $ordBal = round(max(0.0, $ord->pending_balance !== null ? (float) $ord->pending_balance : ($ordTotal - $ordDp)), 2);
                                        @endphp
                                        <div>
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                @if($isResOrder)
                                                    <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold">Reservation</span>
                                                @endif
                                                <a href="{{ route('admin.orders.show', $ord->id) }}" class="font-mono font-bold text-sky-700 hover:underline">
                                                    {{ $ord->order_number }}
                                                </a>
                                                <span class="text-slate-400">&middot;</span>
                                                <span class="text-slate-700 truncate max-w-[160px]">{{ $custName }}</span>
                                            </div>
                                            @if($isResOrder)
                                                <p class="text-[10px] text-slate-500 mt-0.5">
                                                    Total: <strong class="text-slate-700">₱{{ number_format($ordTotal, 2) }}</strong>
                                                    &middot; Downpayment: <strong class="text-emerald-700">₱{{ number_format($ordDp, 2) }}</strong>
                                                    &middot; Balance: <strong class="text-amber-800">₱{{ number_format($ordBal, 2) }}</strong>
                                                </p>
                                            @endif
                                        </div>
                                    @endforeach
                                    @if($remittance->orders->count() > 3)
                                        <span class="text-[11px] text-slate-500">+{{ $remittance->orders->count() - 3 }} more</span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <span class="font-extrabold text-slate-900 block">₱{{ number_format($remittance->actual_amount, 2) }}</span>
                                <span class="text-[11px] text-slate-500">{{ $remittance->payment_method }}</span>
                                @if((float) $remittance->variance !== 0.0)
                                    <span class="block text-[10px] font-semibold {{ $remittance->variance < 0 ? 'text-rose-600' : 'text-sky-600' }}">
                                        Expected ₱{{ number_format($remittance->expected_amount, 2) }}
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-3.5 text-center whitespace-nowrap">
                                @if($remittance->status === 'confirmed')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Confirmed
                                    </span>
                                @elseif($remittance->status === 'rejected')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                        Returned
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        Recorded
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <button type="button" onclick="openRemittanceDetail({{ $remittance->id }})"
                                    class="px-2.5 py-1.5 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                                    View
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-slate-500">
                                No remittance submissions found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($remittances->hasPages())
            <div class="px-5 py-4 border-t border-slate-100 bg-slate-50/50">
                {{ $remittances->links() }}
            </div>
        @endif
    </div>

    @if(isset($pickupReservationRemittances) && $pickupReservationRemittances->isNotEmpty())
    <!-- Pick-up Reservation Remaining Balance Remittances (Handled by Admin) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-extrabold text-slate-900">Pick-up Reservation Balance Remittances (Admin)</h2>
                <p class="text-xs text-slate-500 mt-0.5">Remaining balances collected and remitted directly by admin for store pick-up reservations.</p>
            </div>
            <span class="text-xs font-semibold text-slate-500">{{ $pickupReservationRemittances->count() }} recent</span>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-[640px] w-full divide-y divide-slate-100 text-left text-xs">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-5 py-3 font-bold text-slate-500">Reservation</th>
                        <th class="px-5 py-3 font-bold text-slate-500">Customer</th>
                        <th class="px-5 py-3 text-right font-bold text-slate-500">Downpayment</th>
                        <th class="px-5 py-3 text-right font-bold text-slate-500">Remaining Balance</th>
                        <th class="px-5 py-3 font-bold text-slate-500">Payment Method</th>
                        <th class="px-5 py-3 font-bold text-slate-500">Admin</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @foreach($pickupReservationRemittances as $entry)
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                @if($entry->reservation)
                                    <a href="{{ route('admin.reservations.show', $entry->reservation->id) }}" class="font-mono font-bold text-sky-700 hover:underline">
                                        {{ $entry->reservation->reservation_code }}
                                    </a>
                                @else
                                    <span class="font-mono font-bold text-slate-700">#{{ $entry->reservation_id }}</span>
                                @endif
                                <span class="block text-[11px] text-slate-500">{{ $entry->recorded_at?->timezone('Asia/Manila')->format('M d, Y · h:i A') }}</span>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap font-semibold text-slate-900">
                                {{ $entry->reservation?->customer_name ?? 'Customer' }}
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-right font-bold text-emerald-700">
                                ₱{{ number_format((float) ($entry->reservation?->down_payment ?? 0), 2) }}
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-right font-extrabold text-slate-900">
                                ₱{{ number_format((float) $entry->amount_remitted, 2) }}
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                    {{ $entry->payment_method }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap font-semibold text-slate-700">
                                {{ $entry->admin?->name ?? 'Admin' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>

<!-- Simple Remittance Details Modal -->
<div id="remittanceDetailModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-xl max-h-[85vh] overflow-hidden flex flex-col">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h3 id="detailModalRef" class="text-sm font-extrabold text-slate-900 font-mono">Remittance Details</h3>
                <p id="detailModalMeta" class="text-xs text-slate-500 mt-0.5"></p>
            </div>
            <button type="button" onclick="closeRemittanceDetail()" class="text-slate-400 hover:text-slate-700 p-1 rounded-lg cursor-pointer">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>
        <div id="detailModalBody" class="p-5 overflow-y-auto space-y-4 text-xs"></div>
        <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 text-right">
            <button type="button" onclick="closeRemittanceDetail()" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-100 border border-slate-200 cursor-pointer">
                Close
            </button>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    function toggleManualRemittanceForm() {
        document.getElementById('manualRemittanceCard')?.classList.toggle('hidden');
    }

    const riderSelect = document.getElementById('rider_select');
    const ordersListWrapper = document.getElementById('ordersListWrapper');
    const ordersLoadingSpinner = document.getElementById('ordersLoadingSpinner');
    const noRiderSelectedState = document.getElementById('noRiderSelectedState');
    const emptyOrdersState = document.getElementById('emptyOrdersState');
    const batchControls = document.getElementById('batch_controls');
    const cashExpectedDisplay = document.getElementById('cashExpectedDisplay');
    const actualAmountInput = document.getElementById('actual_amount');

    function updateExpectedTotal() {
        let total = 0;
        document.querySelectorAll('.manual-order-checkbox:checked').forEach(cb => {
            total += parseFloat(cb.dataset.amount || '0') || 0;
        });
        if (cashExpectedDisplay) cashExpectedDisplay.textContent = total.toFixed(2);
        if (actualAmountInput) actualAmountInput.value = total.toFixed(2);
    }

    async function loadRiderOrders(riderId) {
        if (!riderId) {
            ordersListWrapper.classList.add('hidden');
            emptyOrdersState.classList.add('hidden');
            batchControls.classList.add('hidden');
            noRiderSelectedState.classList.remove('hidden');
            updateExpectedTotal();
            return;
        }

        noRiderSelectedState.classList.add('hidden');
        emptyOrdersState.classList.add('hidden');
        ordersListWrapper.classList.add('hidden');
        ordersLoadingSpinner.classList.remove('hidden');

        try {
            const url = `{{ url('/admin/remittances/rider') }}/${riderId}/orders`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            ordersLoadingSpinner.classList.add('hidden');

            if (!data.orders || data.orders.length === 0) {
                emptyOrdersState.classList.remove('hidden');
                batchControls.classList.add('hidden');
                ordersListWrapper.innerHTML = '';
                updateExpectedTotal();
                return;
            }

            ordersListWrapper.innerHTML = data.orders.map(o => `
                <label class="flex items-center justify-between gap-3 p-3 bg-slate-50 hover:bg-sky-50/40 rounded-xl border border-slate-200 cursor-pointer text-xs">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <input type="checkbox" name="order_ids[]" value="${o.id}" data-amount="${o.total_amount}" checked
                            onchange="updateExpectedTotal()"
                            class="manual-order-checkbox w-4 h-4 rounded border-slate-300 text-sky-600">
                        <div class="min-w-0">
                            <span class="font-mono font-bold text-slate-900 block">${o.order_number}</span>
                            <span class="text-[11px] text-slate-500 block truncate">${o.customer_name} · ${o.schedule_date}</span>
                        </div>
                    </div>
                    <span class="font-bold text-slate-900 shrink-0">₱${Number(o.total_amount).toFixed(2)}</span>
                </label>
            `).join('');

            ordersListWrapper.classList.remove('hidden');
            batchControls.classList.remove('hidden');
            batchControls.classList.add('flex');
            updateExpectedTotal();
        } catch (e) {
            ordersLoadingSpinner.classList.add('hidden');
            emptyOrdersState.classList.remove('hidden');
        }
    }

    riderSelect?.addEventListener('change', (e) => loadRiderOrders(e.target.value));
    document.getElementById('selectAllOrdersBtn')?.addEventListener('click', () => {
        document.querySelectorAll('.manual-order-checkbox').forEach(cb => cb.checked = true);
        updateExpectedTotal();
    });
    document.getElementById('deselectAllOrdersBtn')?.addEventListener('click', () => {
        document.querySelectorAll('.manual-order-checkbox').forEach(cb => cb.checked = false);
        updateExpectedTotal();
    });

    if (riderSelect && riderSelect.value) {
        loadRiderOrders(riderSelect.value);
    }

    async function openRemittanceDetail(id) {
        const modal = document.getElementById('remittanceDetailModal');
        const body = document.getElementById('detailModalBody');
        const refEl = document.getElementById('detailModalRef');
        const metaEl = document.getElementById('detailModalMeta');

        body.innerHTML = '<p class="text-center text-slate-500 py-6">Loading details...</p>';
        modal.classList.remove('hidden');
        modal.classList.add('flex');

        try {
            const res = await fetch(`{{ url('/admin/remittances') }}/${id}`, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            const r = data.remittance;

            refEl.textContent = r.reference_no;
            metaEl.textContent = `${r.rider_name} · ${r.created_at} · ${r.payment_method}`;

            const ordersHtml = (r.orders || []).map(o => `
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200/80 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            ${o.is_reservation ? '<span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold">Reservation</span>' : ''}
                            <span class="font-mono font-bold text-slate-900">${o.reservation_code || o.order_number}</span>
                        </div>
                        <span class="font-bold text-emerald-700">Rider Remit: ₱${Number(o.amount).toFixed(2)}</span>
                    </div>
                    <p class="text-[11px] text-slate-600">${o.customer_name} · ${o.delivery_address}${o.reservation_schedule ? ` · ${o.reservation_schedule}` : ''}</p>
                    ${o.is_reservation ? `
                        <div class="grid grid-cols-3 gap-2 pt-2 border-t border-slate-200/70 text-[11px]">
                            <div>
                                <span class="text-slate-500 block">Total Amount</span>
                                <strong class="text-slate-900">₱${Number(o.total_sales_value).toFixed(2)}</strong>
                            </div>
                            <div>
                                <span class="text-slate-500 block">Downpayment</span>
                                <strong class="text-emerald-700">₱${Number(o.down_payment).toFixed(2)}</strong>
                            </div>
                            <div>
                                <span class="text-slate-500 block">Remaining Balance</span>
                                <strong class="text-amber-800">₱${Number(o.remaining_balance).toFixed(2)}</strong>
                            </div>
                        </div>
                    ` : ''}
                </div>
            `).join('');

            body.innerHTML = `
                <div class="grid grid-cols-2 gap-3">
                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-200/70">
                        <span class="text-[11px] text-slate-500 block">Remitted Amount</span>
                        <span class="text-base font-extrabold text-slate-900">₱${Number(r.actual_amount).toFixed(2)}</span>
                    </div>
                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-200/70">
                        <span class="text-[11px] text-slate-500 block">Expected COD</span>
                        <span class="text-base font-extrabold text-slate-900">₱${Number(r.expected_amount).toFixed(2)}</span>
                    </div>
                </div>
                ${r.notes ? `<div class="p-3 bg-amber-50/50 border border-amber-200 rounded-xl text-slate-700"><strong class="block text-[11px] text-amber-800 mb-0.5">Notes</strong>${r.notes}</div>` : ''}
                <div class="space-y-2">
                    <span class="block font-bold text-slate-700">Delivered Orders (${r.orders_count})</span>
                    ${ordersHtml || '<p class="text-slate-500">No attached orders.</p>'}
                </div>
            `;
        } catch (e) {
            body.innerHTML = '<p class="text-center text-rose-600 py-6">Could not load remittance details.</p>';
        }
    }

    function closeRemittanceDetail() {
        const modal = document.getElementById('remittanceDetailModal');
        modal?.classList.add('hidden');
        modal?.classList.remove('flex');
    }

    document.getElementById('remittanceDetailModal')?.addEventListener('click', (e) => {
        if (e.target.id === 'remittanceDetailModal') closeRemittanceDetail();
    });
</script>
@endsection
