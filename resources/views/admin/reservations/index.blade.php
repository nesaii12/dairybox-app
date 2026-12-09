@extends('layouts.admin')

@section('title', 'Reservations')
@section('page_title', 'Reservations')

@section('content')
<div class="w-full space-y-5">
    <!-- Clean, Airy Header -->
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight">Reservations</h2>
            <p class="text-xs text-slate-500 mt-0.5">Track reservation payments, balances, fulfillment, and delivery commissions.</p>
        </div>
        <a href="{{ route('admin.reservations.create') }}"
           class="db-btn-primary inline-flex items-center gap-2 px-4 py-2.5 rounded-full text-xs font-bold text-white">
            <i class="bi bi-plus-lg"></i>
            <span>New Reservation</span>
        </a>
    </div>

    <!-- Main Reservation List Card -->
    <div class="db-surface rounded-3xl overflow-hidden">
        <!-- Refined Toolbar -->
        <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="w-8 h-8 rounded-full bg-sky-50 text-sky-600 flex items-center justify-center shrink-0">
                    <i class="bi bi-calendar2-check text-sm"></i>
                </span>
                <h3 class="text-sm font-bold text-slate-900">
                    Reservation List
                    <span class="ml-1 text-xs font-medium text-slate-400">({{ $reservations->total() }})</span>
                </h3>
            </div>

            <form action="{{ route('admin.reservations.index') }}" method="GET" class="flex flex-wrap items-center gap-2">
                <div class="relative">
                    <i class="bi bi-search text-[11px] text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="text" name="search" id="search" value="{{ request('search') }}"
                        placeholder="Search customer or code..."
                        class="pl-8 pr-3.5 py-2 bg-slate-50/90 border border-slate-200/80 rounded-full text-slate-800 text-xs focus:outline-none focus:bg-white focus:border-sky-400 focus:ring-2 focus:ring-sky-100 transition w-52">
                </div>

                <select name="status" id="status" onchange="this.form.submit()"
                    class="px-3.5 py-2 bg-slate-50/90 border border-slate-200/80 rounded-full text-slate-700 text-xs font-medium focus:outline-none focus:bg-white focus:border-sky-400 cursor-pointer transition">
                    <option value="">All Statuses</option>
                    @foreach(\App\Models\Reservation::STATUSES as $st)
                        <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                    @endforeach
                </select>

                @if(request()->hasAny(['search', 'status', 'pickup_date', 'date_from', 'date_to']))
                    <a href="{{ route('admin.reservations.index') }}" class="text-xs font-medium text-slate-500 hover:text-slate-800 px-2 transition">Clear</a>
                @endif
            </form>
        </div>

        <!-- 5 Essential Columns: Reservation, Downpayment, Remaining Balance, Status, Actions -->
        <div class="overflow-x-auto">
            <table class="w-full divide-y divide-slate-100 text-left text-xs">
                <thead>
                    <tr class="text-[11px] font-semibold text-slate-400 bg-slate-50/40">
                        <th scope="col" class="px-6 py-3.5">Reservation</th>
                        <th scope="col" class="px-5 py-3.5">Downpayment</th>
                        <th scope="col" class="px-5 py-3.5">Remaining Balance</th>
                        <th scope="col" class="px-5 py-3.5">Status</th>
                        <th scope="col" class="px-6 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100/90 bg-white">
                    @forelse($reservations as $reservation)
                        @php
                            $statusStyles = [
                                'Pending' => ['bg' => 'bg-amber-50 text-amber-700', 'dot' => 'bg-amber-500'],
                                'Confirmed' => ['bg' => 'bg-sky-50 text-sky-700', 'dot' => 'bg-sky-500'],
                                'Ready for Pickup' => ['bg' => 'bg-indigo-50 text-indigo-700', 'dot' => 'bg-indigo-500'],
                                'Out for Delivery' => ['bg' => 'bg-purple-50 text-purple-700', 'dot' => 'bg-purple-500'],
                                'Completed' => ['bg' => 'bg-emerald-50 text-emerald-700', 'dot' => 'bg-emerald-500'],
                                'Cancelled' => ['bg' => 'bg-rose-50 text-rose-600', 'dot' => 'bg-rose-500'],
                            ];
                            $stStyle = $statusStyles[$reservation->status] ?? ['bg' => 'bg-slate-100 text-slate-600', 'dot' => 'bg-slate-400'];
                            $isDelivery = $reservation->isDelivery();

                            $effectiveDate = $reservation->order?->schedule_date ?? $reservation->pickup_date;
                            $formattedTime = $reservation->formatted_pickup_time;
                            if (!$formattedTime && $reservation->order?->schedule_time) {
                                try {
                                    $formattedTime = \Carbon\Carbon::parse($reservation->order->schedule_time)->format('g:i A');
                                } catch (\Throwable $e) {
                                    $formattedTime = $reservation->order->schedule_time;
                                }
                            }

                            $lineItems = $reservation->lineItems();
                            $extraItemCount = max(0, count($lineItems) - 1);
                            $primaryItemName = $lineItems[0]['product_name'] ?? ($reservation->product?->product_name ?? 'Deleted Product');
                            $rowRestockItems = $reservation->restockItems();

                            $paymentMethodDisplay = ($reservation->order?->payment_channel && !($reservation->isCashOnDelivery() && strtolower((string) $reservation->order->payment_channel) === 'cash'))
                                ? $reservation->order->balanceCollectionMethodLabel()
                                : ($reservation->downpayment_method ? $reservation->paymentMethodDisplayLabel() : null);

                            $totalAmount = max(0.0, (float) $reservation->total_amount);
                            $downpaymentDisplay = ($reservation->order && (float) ($reservation->order->down_payment_paid ?? 0) > 0)
                                ? (float) $reservation->order->down_payment_paid
                                : (($reservation->isCashOnDelivery() && !$reservation->downpayment_proof_path && $reservation->order) ? 0.00 : (float) $reservation->down_payment);
                            $remainingDisplay = max(0.0, (float) $reservation->remaining_balance);

                            $paidRatio = $totalAmount > 0
                                ? min(100, max(0, (int) round((($totalAmount - $remainingDisplay) / $totalAmount) * 100)))
                                : ($reservation->payment_status === 'Fully Paid' ? 100 : 0);

                            $riderCommCalc = null;
                            if ($isDelivery) {
                                if ($reservation->order) {
                                    $riderCommCalc = \App\Services\RiderCommissionService::calculateOrderCommission(
                                        $reservation->order->riderCommissionBaseAmount()
                                    );
                                } else {
                                    $estBase = ($reservation->isCashOnDelivery() && !$reservation->downpayment_proof_path)
                                        ? (float) $reservation->total_amount
                                        : (float) $reservation->remaining_balance;
                                    $riderCommCalc = \App\Services\RiderCommissionService::calculateOrderCommission($estBase);
                                }
                            }
                        @endphp
                        <tr class="db-row-hover">
                            <!-- 1. Reservation -->
                            <td class="px-6 py-4 align-middle">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <a href="{{ route('admin.reservations.show', $reservation->id) }}"
                                       class="font-bold text-slate-900 hover:text-sky-600 transition text-[13px]">
                                        {{ $reservation->customer_name }}
                                    </a>
                                    <span class="inline-flex items-center gap-1 text-[10px] font-semibold px-2 py-0.5 rounded-full {{ $isDelivery ? 'bg-sky-50 text-sky-700' : 'bg-slate-100 text-slate-600' }}">
                                        <i class="bi {{ $isDelivery ? 'bi-truck' : 'bi-shop' }} text-[9px]"></i>
                                        <span>{{ $isDelivery ? 'Delivery' : 'Pick-up' }}</span>
                                    </span>
                                    @if(!empty($rowRestockItems))
                                        <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-rose-600 bg-rose-50 px-2 py-0.5 rounded-full">
                                            <i class="bi bi-exclamation-circle text-[9px]"></i>
                                            <span>Restock Needed</span>
                                        </span>
                                    @endif
                                </div>
                                <p class="text-[11px] text-slate-600 mt-1">
                                    {{ $primaryItemName }}@if($extraItemCount > 0) <span class="text-sky-600 font-semibold">+{{ $extraItemCount }}</span>@endif
                                    &middot; {{ $reservation->quantity }} pcs
                                </p>
                                <p class="text-[11px] text-slate-400 mt-0.5 flex items-center gap-1.5 flex-wrap">
                                    <span class="font-mono text-slate-500">{{ $reservation->reservation_code }}</span>
                                    @if($effectiveDate)
                                        <span>&middot;</span>
                                        <span>{{ $effectiveDate->format('M d, Y') }}@if($formattedTime) &middot; {{ $formattedTime }}@endif</span>
                                    @endif
                                </p>
                            </td>

                            <!-- 2. Downpayment + Payment Progress & Method -->
                            <td class="px-5 py-4 align-middle whitespace-nowrap">
                                <div class="w-36 space-y-1.5">
                                    <div class="flex items-baseline justify-between gap-2">
                                        <span class="font-bold text-slate-900 text-[13px]">₱{{ number_format($downpaymentDisplay, 2) }}</span>
                                        <span class="text-[10px] font-semibold {{ $paidRatio >= 100 ? 'text-emerald-600' : 'text-slate-400' }}">{{ $paidRatio }}%</span>
                                    </div>
                                    <div class="w-full h-1.5 rounded-full bg-slate-100 overflow-hidden" aria-label="Payment progress {{ $paidRatio }}%">
                                        <div class="h-full rounded-full transition-all {{ $paidRatio >= 100 ? 'bg-emerald-500' : 'bg-sky-500' }}" style="width: {{ $paidRatio }}%"></div>
                                    </div>
                                    @if($paymentMethodDisplay)
                                        <span class="inline-flex items-center gap-1 text-[11px] text-slate-500">
                                            <i class="bi bi-wallet2 text-[10px] text-slate-400"></i>
                                            <span>{{ $paymentMethodDisplay }}</span>
                                        </span>
                                    @endif
                                </div>
                            </td>

                            <!-- 3. Remaining Balance + Rider Commission Highlight (Delivery Only) -->
                            <td class="px-5 py-4 align-middle whitespace-nowrap">
                                <span class="font-bold text-[13px] {{ $remainingDisplay > 0 ? 'text-slate-900' : 'text-emerald-600' }} block">
                                    ₱{{ number_format($remainingDisplay, 2) }}
                                </span>
                                @if($isDelivery && $riderCommCalc)
                                    <span class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700">
                                        <i class="bi bi-bicycle text-[10px]"></i>
                                        <span>Commission: ₱{{ number_format($riderCommCalc['commission_amount'], 2) }}</span>
                                    </span>
                                @else
                                    <span class="text-[11px] text-slate-400 block mt-1">
                                        {{ $remainingDisplay > 0 ? 'Payable on pick-up' : 'Settled' }}
                                    </span>
                                @endif
                            </td>

                            <!-- 4. Status -->
                            <td class="px-5 py-4 align-middle whitespace-nowrap">
                                <div class="flex flex-col items-start gap-1">
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-semibold {{ $stStyle['bg'] }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $stStyle['dot'] }}"></span>
                                        <span>{{ $reservation->status }}</span>
                                    </span>
                                    <span class="text-[11px] font-medium pl-1 {{ $reservation->payment_status === 'Fully Paid' ? 'text-emerald-600' : 'text-slate-400' }}">
                                        {{ $reservation->payment_status }}
                                    </span>
                                </div>
                            </td>

                            <!-- 5. Actions -->
                            <td class="px-6 py-4 align-middle whitespace-nowrap text-right">
                                <div class="inline-flex items-center justify-end gap-2">
                                    @if($reservation->canConfirm())
                                        <form action="{{ route('admin.reservations.confirm', $reservation->id) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="db-pill-action inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-[11px] font-semibold text-sky-700 bg-sky-50 hover:bg-sky-100 cursor-pointer">
                                                <i class="bi bi-check2"></i>
                                                <span>Confirm</span>
                                            </button>
                                        </form>
                                    @elseif($reservation->canConvertToDelivery() && $isDelivery)
                                        @php
                                            $effectiveIndexDp = ($reservation->isCashOnDelivery() && !$reservation->downpayment_proof_path)
                                                ? 0.00
                                                : (float) $reservation->down_payment;
                                            $convertData = [
                                                'url' => route('admin.reservations.convertToDelivery', $reservation->id),
                                                'code' => $reservation->reservation_code,
                                                'customer' => $reservation->customer_name,
                                                'product' => $primaryItemName,
                                                'quantity' => (int) $reservation->quantity,
                                                'subtotal' => $reservation->productSubtotal(),
                                                'down_payment' => $effectiveIndexDp,
                                                'address' => $reservation->delivery_address ?: ($reservation->customer?->address ?? ''),
                                            ];
                                        @endphp
                                        <button type="button"
                                            data-convert="{{ json_encode($convertData) }}"
                                            onclick="openIndexConvertModal(this)"
                                            class="db-pill-action inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-[11px] font-semibold text-amber-700 bg-amber-50 hover:bg-amber-100 cursor-pointer">
                                            <i class="bi bi-truck"></i>
                                            <span>Dispatch</span>
                                        </button>
                                    @elseif($reservation->canComplete() && !$isDelivery)
                                        @php
                                            $pickupData = [
                                                'url' => route('admin.reservations.complete', $reservation->id),
                                                'code' => $reservation->reservation_code,
                                                'customer' => $reservation->customer_name,
                                                'down_payment' => (float) $reservation->down_payment,
                                                'remaining_balance' => (float) $reservation->remaining_balance,
                                            ];
                                        @endphp
                                        <button type="button"
                                            data-pickup="{{ json_encode($pickupData) }}"
                                            onclick="openIndexPickupModal(this)"
                                            class="db-pill-action inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-[11px] font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 cursor-pointer">
                                            <i class="bi bi-check2-circle"></i>
                                            <span>Complete</span>
                                        </button>
                                    @endif

                                    <a href="{{ route('admin.reservations.show', $reservation->id) }}"
                                       class="db-pill-action inline-flex items-center gap-1 px-3.5 py-1.5 rounded-full text-[11px] font-semibold text-sky-700 bg-sky-50/80 hover:bg-sky-100">
                                        <span>View</span>
                                        <i class="bi bi-chevron-right text-[9px] db-arrow"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-16 text-center">
                                <div class="w-12 h-12 rounded-2xl bg-slate-50 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                    <i class="bi bi-calendar2-x text-xl"></i>
                                </div>
                                <p class="text-sm font-semibold text-slate-700">No reservations found</p>
                                <p class="text-xs text-slate-400 mt-1">
                                    @if(request()->hasAny(['search', 'status', 'pickup_date', 'date_from', 'date_to']))
                                        Try clearing your search or status filter.
                                    @else
                                        New customer reservations will appear here automatically.
                                    @endif
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($reservations->hasPages())
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/30">
                {{ $reservations->links() }}
            </div>
        @endif
    </div>
</div>

<!-- Dispatch to Rider Modal -->
<div id="indexConvertModal" class="hidden fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="idxConvertTitle">
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xl max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="w-7 h-7 rounded-full bg-amber-50 text-amber-600 flex items-center justify-center">
                    <i class="bi bi-truck text-xs"></i>
                </span>
                <h3 id="idxConvertTitle" class="text-sm font-bold text-slate-900">Dispatch to Rider</h3>
            </div>
            <button type="button" onclick="closeIndexConvertModal()" class="text-slate-400 hover:text-slate-700 cursor-pointer">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>

        <form id="idxConvertForm" action="#" method="POST" class="p-6 space-y-4">
            @csrf

            <div class="rounded-2xl bg-slate-50/90 border border-slate-100 p-4 text-xs space-y-2">
                <div class="flex items-center justify-between">
                    <span id="idxConvertCustomer" class="font-bold text-slate-900">—</span>
                    <span id="idxConvertProduct" class="text-slate-500">—</span>
                </div>
                <div class="flex items-center justify-between pt-2 border-t border-slate-200/60">
                    <span class="text-slate-500">Downpayment</span>
                    <span id="idxConvertDownPayment" class="font-semibold text-emerald-600">₱0.00</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="font-semibold text-slate-700">Remaining Balance</span>
                    <span id="idxConvertPendingCod" class="font-bold text-slate-900">₱0.00</span>
                </div>
            </div>

            <div>
                <label for="idxConvertAddress" class="block text-xs font-semibold text-slate-700 mb-1.5">Delivery Address</label>
                <input type="text" name="delivery_address" id="idxConvertAddress" required maxlength="250"
                    placeholder="Enter delivery address"
                    class="w-full text-xs rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2.5 px-3.5 focus:border-sky-400 focus:ring-2 focus:ring-sky-100">
            </div>

            <div>
                <label for="idxConvertRider" class="block text-xs font-semibold text-slate-700 mb-1.5">Assign Rider</label>
                @if($activeRiders->isEmpty())
                    <p class="p-3 rounded-xl bg-amber-50 text-amber-700 text-xs">No active riders available.</p>
                @else
                    <select name="rider_id" id="idxConvertRider" required
                        class="w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2.5 px-3.5 focus:border-sky-400 focus:ring-2 focus:ring-sky-100">
                        <option value="">-- Select Rider --</option>
                        @foreach($activeRiders as $riderOption)
                            <option value="{{ $riderOption->id }}">{{ $riderOption->name }}</option>
                        @endforeach
                    </select>
                @endif
            </div>

            <div class="flex items-center justify-end gap-2 pt-2">
                <button type="button" onclick="closeIndexConvertModal()" class="px-4 py-2 rounded-full text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 cursor-pointer transition">Cancel</button>
                <button type="submit" {{ $activeRiders->isEmpty() ? 'disabled' : '' }}
                    class="px-5 py-2 rounded-full text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 cursor-pointer disabled:opacity-50 transition">
                    Dispatch Rider
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Complete Pick-up Modal -->
<div id="indexPickupModal" class="hidden fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="idxPickupTitle">
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xl max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="w-7 h-7 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center">
                    <i class="bi bi-check2-circle text-xs"></i>
                </span>
                <h3 id="idxPickupTitle" class="text-sm font-bold text-slate-900">Complete Pick-up</h3>
            </div>
            <button type="button" onclick="closeIndexPickupModal()" class="text-slate-400 hover:text-slate-700 cursor-pointer">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>

        <form id="idxPickupForm" action="#" method="POST" class="p-6 space-y-4">
            @csrf

            <div class="rounded-2xl bg-slate-50/90 border border-slate-100 p-4 text-xs space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Customer</span>
                    <span id="idxPickupCustomer" class="font-bold text-slate-900">—</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Downpayment</span>
                    <span id="idxPickupDownpayment" class="font-semibold text-emerald-600">₱0.00</span>
                </div>
                <div class="flex items-center justify-between pt-2 border-t border-slate-200/60">
                    <span class="font-semibold text-slate-700">Remaining Balance</span>
                    <span id="idxPickupBalance" class="text-sm font-bold text-slate-900">₱0.00</span>
                </div>
            </div>

            <div>
                <label for="idxPickupMethod" class="block text-xs font-semibold text-slate-700 mb-1.5">Payment Method</label>
                <select name="payment_method" id="idxPickupMethod" required
                    class="w-full text-xs font-medium rounded-xl border-slate-200 bg-slate-50 focus:bg-white py-2.5 px-3.5 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100">
                    <option value="Cash">Cash</option>
                    <option value="GCash">GCash</option>
                    <option value="Card">Card</option>
                    <option value="Other">Other</option>
                </select>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2">
                <button type="button" onclick="closeIndexPickupModal()" class="px-4 py-2 rounded-full text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 cursor-pointer transition">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-full text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 cursor-pointer transition">Confirm &amp; Remit</button>
            </div>
        </form>
    </div>
</div>

<script>
    function formatIdxPeso(val) {
        return '₱' + Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function openIndexConvertModal(trigger) {
        const data = JSON.parse(trigger.dataset.convert);
        const subtotal = Number(data.subtotal || 0);
        const downPayment = Number(data.down_payment || 0);
        const deliveryFee = subtotal >= 3000 ? 0 : 25;
        const total = Math.round((subtotal + deliveryFee) * 100) / 100;
        const pendingCod = Math.max(0, Math.round((total - downPayment) * 100) / 100);

        document.getElementById('idxConvertTitle').textContent = `Dispatch ${data.code}`;
        document.getElementById('idxConvertForm').action = data.url;
        document.getElementById('idxConvertCustomer').textContent = data.customer;
        document.getElementById('idxConvertProduct').textContent = `${data.quantity} pcs · ${data.product}`;
        document.getElementById('idxConvertAddress').value = data.address || '';
        document.getElementById('idxConvertDownPayment').textContent = formatIdxPeso(downPayment);
        document.getElementById('idxConvertPendingCod').textContent = pendingCod > 0 ? formatIdxPeso(pendingCod) : '₱0.00';
        document.getElementById('indexConvertModal').classList.remove('hidden');
    }

    function closeIndexConvertModal() {
        document.getElementById('indexConvertModal').classList.add('hidden');
    }

    function openIndexPickupModal(trigger) {
        const data = JSON.parse(trigger.dataset.pickup);
        document.getElementById('idxPickupTitle').textContent = `Complete Pick-up · ${data.code}`;
        document.getElementById('idxPickupForm').action = data.url;
        document.getElementById('idxPickupCustomer').textContent = data.customer;
        document.getElementById('idxPickupDownpayment').textContent = formatIdxPeso(data.down_payment);
        document.getElementById('idxPickupBalance').textContent = formatIdxPeso(data.remaining_balance);
        document.getElementById('indexPickupModal').classList.remove('hidden');
    }

    function closeIndexPickupModal() {
        document.getElementById('indexPickupModal').classList.add('hidden');
    }
</script>
@endsection
