@extends('layouts.rider')

@section('title', 'Remittance')
@section('page_title', 'Remittance')

@section('content')
<div class="flex items-center justify-between gap-3 mb-4">
    <div>
        <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">Rider Remittance</h1>
        <p class="text-xs text-slate-500 mt-0.5">Enter the collected amount from your delivered order to confirm remittance and credit your commission.</p>
    </div>
    <a href="{{ route('rider.dashboard') }}" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 transition">
        <i class="bi bi-arrow-left"></i>
        <span>Deliveries</span>
    </a>
</div>

<!-- Commission Summary Strip -->
<section class="bg-white border border-slate-200/90 rounded-2xl p-4 mb-5 shadow-xs">
    <div class="grid grid-cols-3 gap-2.5 text-left">
        <div class="bg-slate-50 border border-slate-100 rounded-xl px-3 py-2.5">
            <span class="block text-[11px] font-semibold text-slate-500">Delivered Today</span>
            <span class="block text-base sm:text-lg font-extrabold text-slate-900 mt-0.5">{{ $dailyCommission['delivered_count'] }}</span>
        </div>
        <div class="bg-slate-50 border border-slate-100 rounded-xl px-3 py-2.5">
            <span class="block text-[11px] font-semibold text-slate-500">Commission Rule</span>
            <span class="block text-xs sm:text-sm font-extrabold text-slate-800 mt-1">₱25 / ₱50 (₱3k+)</span>
        </div>
        <div class="bg-emerald-50/70 border border-emerald-200/80 rounded-xl px-3 py-2.5">
            <span class="block text-[11px] font-semibold text-emerald-700">Today's Earnings</span>
            <span class="block text-base sm:text-lg font-black text-emerald-700 mt-0.5">₱{{ number_format($dailyCommission['commission_amount'], 2) }}</span>
        </div>
    </div>
</section>

<!-- Remittance Submission Card -->
<section class="bg-white border border-slate-200/90 rounded-2xl p-4 sm:p-5 mb-5 shadow-xs">
    @if($unremittedOrders->isNotEmpty())
        <form action="{{ route('rider.remittances.store') }}" method="POST" class="space-y-4">
            @csrf

            <div>
                <div class="flex items-center justify-between gap-2 mb-2">
                    <h2 class="text-sm font-bold text-slate-900">Select Delivered Orders to Remit</h2>
                    <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200">
                        {{ $unremittedOrders->count() }} awaiting remittance
                    </span>
                </div>

                <div class="space-y-2.5">
                    @foreach($unremittedOrders as $uOrder)
                        @php
                            $codAmt = $uOrder->collectibleCodAmount();
                            $custName = $uOrder->reservation?->customer_name ?? $uOrder->customer?->name ?? 'Customer';
                            $custAddress = $uOrder->delivery_address ?: 'No address recorded';
                            $commCalc = \App\Services\RiderCommissionService::calculateOrderCommission($uOrder->riderCommissionBaseAmount());
                            $isChecked = $selectedOrderId ? ((int) $selectedOrderId === (int) $uOrder->id) : true;
                        @endphp
                        <label class="block p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white cursor-pointer transition">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-start gap-2.5 min-w-0">
                                    <input type="checkbox" name="order_ids[]" value="{{ $uOrder->id }}"
                                        data-cod="{{ $codAmt }}"
                                        {{ $isChecked ? 'checked' : '' }}
                                        onchange="recalcRemittanceExpected()"
                                        class="remit-page-checkbox mt-0.5 w-4 h-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-mono font-bold text-xs text-slate-900">{{ $uOrder->order_number }}</span>
                                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                +₱{{ number_format($commCalc['commission_amount'], 2) }} Commission
                                            </span>
                                        </div>
                                        <p class="text-xs font-semibold text-slate-800 mt-0.5">{{ $custName }}</p>
                                        <p class="text-[11px] text-slate-500 truncate">{{ $custAddress }}</p>
                                        @if($uOrder->orderItems->isNotEmpty())
                                            <p class="text-[11px] text-slate-600 mt-1">
                                                {{ $uOrder->orderItems->map(fn ($it) => ($it->product?->product_name ?? 'Item') . ' × ' . $it->quantity)->implode(', ') }}
                                            </p>
                                        @endif
                                    </div>
                                </div>

                                <div class="text-right shrink-0">
                                    <span class="block text-[10px] font-semibold text-slate-500 uppercase">
                                        {{ $codAmt > 0 ? 'To Collect' : 'Collection' }}
                                    </span>
                                    <span class="text-sm font-black {{ $codAmt > 0 ? 'text-slate-950' : 'text-emerald-700' }}">
                                        {{ $codAmt > 0 ? '₱' . number_format($codAmt, 2) : 'Paid Online (₱0.00)' }}
                                    </span>
                                    <span class="block text-[10px] text-slate-500 mt-0.5">
                                        Order Total: ₱{{ number_format((float) $uOrder->total_amount, 2) }}
                                    </span>
                                </div>
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="p-3.5 rounded-xl bg-sky-50/70 border border-sky-200/80 flex items-center justify-between gap-2 text-xs">
                <span class="font-semibold text-sky-900">Expected Collectible Amount</span>
                <span id="expectedCollectibleDisplay" class="text-base font-black text-sky-700">₱0.00</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label for="actual_amount" class="block text-xs font-bold text-slate-700 mb-1">Amount Collected from Customer (₱) <span class="text-rose-500">*</span></label>
                    <input type="number" step="0.01" min="0" name="actual_amount" id="actual_amount" required
                        value="{{ old('actual_amount') }}"
                        placeholder="Enter exact amount collected"
                        class="w-full px-3.5 py-2.5 text-sm font-bold text-slate-900 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
                </div>
                <div>
                    <label for="payment_method" class="block text-xs font-bold text-slate-700 mb-1">Collection Method <span class="text-rose-500">*</span></label>
                    <select name="payment_method" id="payment_method" required
                        class="w-full px-3.5 py-2.5 text-sm font-semibold text-slate-900 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
                        <option value="Cash" {{ old('payment_method') === 'Cash' ? 'selected' : '' }}>Cash</option>
                        <option value="GCash" {{ old('payment_method') === 'GCash' ? 'selected' : '' }}>GCash</option>
                        <option value="Other" {{ old('payment_method') === 'Other' ? 'selected' : '' }}>Other</option>
                    </select>
                </div>
            </div>

            <div>
                <label for="remit_notes" class="block text-xs font-bold text-slate-700 mb-1">Notes (Optional)</label>
                <input type="text" name="notes" id="remit_notes" maxlength="500"
                    value="{{ old('notes') }}"
                    placeholder="Optional notes on cash turnover"
                    class="w-full px-3.5 py-2.5 text-xs text-slate-900 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
            </div>

            <button type="submit" class="w-full flex items-center justify-center gap-2 py-3 px-4 rounded-xl text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition shadow-xs cursor-pointer">
                <i class="bi bi-check2-circle text-base"></i>
                <span>Submit Remittance &amp; Credit Commission</span>
            </button>
        </form>
    @else
        <div class="py-8 text-center">
            <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-3 border border-emerald-200/80">
                <i class="bi bi-check2-all text-2xl"></i>
            </div>
            <h2 class="text-sm font-bold text-slate-900">All Delivered Orders Remitted</h2>
            <p class="text-xs text-slate-500 mt-1 max-w-xs mx-auto">You have no pending unremitted deliveries right now.</p>
            <a href="{{ route('rider.dashboard') }}" class="inline-flex items-center gap-1.5 mt-4 px-4 py-2 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition">
                <i class="bi bi-truck"></i>
                <span>Back to Active Deliveries</span>
            </a>
        </div>
    @endif
</section>

<!-- Recent Remittances -->
@if($recentRemittances->isNotEmpty())
<section class="bg-white border border-slate-200/90 rounded-2xl p-4 sm:p-5 shadow-xs">
    <h2 class="text-sm font-bold text-slate-900 mb-3">Recent Remittances</h2>
    <div class="divide-y divide-slate-100 bg-slate-50/70 rounded-xl border border-slate-100">
        @foreach($recentRemittances as $rem)
            <div class="px-3.5 py-2.5 flex items-center justify-between gap-2 text-xs">
                <div class="min-w-0">
                    <span class="font-mono font-bold text-slate-900 block">{{ $rem->reference_no }}</span>
                    <span class="text-[11px] text-slate-500">
                        {{ $rem->orders_count }} {{ \Illuminate\Support\Str::plural('order', $rem->orders_count) }}
                        &middot; ₱{{ number_format($rem->actual_amount, 2) }}
                        &middot; {{ $rem->created_at->format('M d, h:i A') }}
                    </span>
                </div>
                <span class="shrink-0 inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    {{ $rem->status === 'confirmed' ? 'Remitted' : ucfirst($rem->status) }}
                </span>
            </div>
        @endforeach
    </div>
</section>
@endif

<script>
    function recalcRemittanceExpected() {
        const boxes = document.querySelectorAll('.remit-page-checkbox:checked');
        const display = document.getElementById('expectedCollectibleDisplay');
        let total = 0;
        boxes.forEach((box) => {
            total += parseFloat(box.getAttribute('data-cod') || '0') || 0;
        });
        if (display) {
            display.textContent = '₱' + total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
    }
    document.addEventListener('DOMContentLoaded', recalcRemittanceExpected);
</script>
@endsection
