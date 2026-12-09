@extends('layouts.admin')

@section('title', 'Rider Commissions')
@section('page_title', 'Rider Commissions')

@section('content')
<div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight">Rider Commissions</h2>
            <p class="text-xs text-slate-500 mt-0.5">
                Automatically calculated per completed delivery: ₱25.00 for regular orders and ₱50.00 for ₱3,000+ free-delivery orders.
            </p>
        </div>

        <span class="self-start sm:self-auto inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200">
            <i class="bi bi-bicycle"></i>
            <span>₱25 Regular &middot; ₱50 (₱3,000+ Orders)</span>
        </span>
    </div>

    <!-- 3 Pastel Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="rounded-2xl border bg-emerald-50/80 border-emerald-100 p-5">
            <span class="text-xs font-semibold text-slate-600 block">Total Commission Earned</span>
            <span class="text-2xl font-extrabold text-emerald-700 block mt-1.5">₱{{ number_format($report['total_commission_amount'], 2) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">{{ $report['date_label'] }}</span>
        </div>

        <div class="rounded-2xl border bg-sky-50/80 border-sky-100 p-5">
            <span class="text-xs font-semibold text-slate-600 block">Delivered Orders</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($report['total_delivered_count']) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">
                {{ $report['total_online_count'] }} Online Payment &middot; {{ $report['total_cod_count'] }} Cash on Delivery
            </span>
        </div>

        <div class="rounded-2xl border bg-violet-50/80 border-violet-100 p-5">
            <span class="text-xs font-semibold text-slate-600 block">Riders with Earnings</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($report['active_earning_riders']) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">
                Out of {{ $report['rider_totals']->count() }} {{ \Illuminate\Support\Str::plural('rider', $report['rider_totals']->count()) }}
            </span>
        </div>
    </div>

    <!-- Simple Filter Bar -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
        <form action="{{ route('admin.commissions.index') }}" method="GET" class="flex flex-wrap items-end gap-3 text-xs">
            <div class="w-full sm:w-48">
                <label for="rider_id" class="block text-[11px] font-bold text-slate-600 mb-1">Rider</label>
                <select name="rider_id" id="rider_id"
                    class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:outline-none focus:border-sky-500 cursor-pointer">
                    <option value="">All Riders</option>
                    @foreach($report['all_riders'] as $riderOption)
                        <option value="{{ $riderOption->id }}" {{ (int) $selectedRiderId === (int) $riderOption->id ? 'selected' : '' }}>
                            {{ $riderOption->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="w-full sm:w-48">
                <label for="payment" class="block text-[11px] font-bold text-slate-600 mb-1">Payment Method</label>
                <select name="payment" id="payment"
                    class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:outline-none focus:border-sky-500 cursor-pointer">
                    <option value="">All Payment Methods</option>
                    <option value="online" {{ $selectedPayment === 'online' ? 'selected' : '' }}>Online Payment</option>
                    <option value="cod" {{ $selectedPayment === 'cod' ? 'selected' : '' }}>Cash on Delivery</option>
                </select>
            </div>

            <div class="w-full sm:w-44">
                <label for="date" class="block text-[11px] font-bold text-slate-600 mb-1">Delivery Date</label>
                <input type="date" name="date" id="date" value="{{ $selectedDate }}"
                    class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:outline-none focus:border-sky-500">
            </div>

            <div class="flex items-center gap-2">
                <button type="submit"
                    class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer">
                    Apply Filters
                </button>
                @if($selectedDate || $selectedRiderId || $selectedPayment)
                    <a href="{{ route('admin.commissions.index') }}"
                       class="px-3 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 transition">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Table 1: Total Commission per Rider -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900">Total Commission per Rider</h3>
                <p class="text-xs text-slate-500 mt-0.5">Summary of completed deliveries and total commission earned by each rider.</p>
            </div>
            <span class="text-xs font-semibold text-slate-500">{{ $report['date_label'] }}</span>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-[640px] w-full divide-y divide-slate-100 text-left text-xs">
                <thead class="bg-slate-50/80 text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-bold">Rider Name</th>
                        <th scope="col" class="px-5 py-3.5 font-bold text-center">Delivered Orders</th>
                        <th scope="col" class="px-5 py-3.5 font-bold text-center">Online Payment</th>
                        <th scope="col" class="px-5 py-3.5 font-bold text-center">Cash on Delivery</th>
                        <th scope="col" class="px-5 py-3.5 font-bold text-right">Total Commission</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($report['rider_totals'] as $riderRow)
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="text-sm font-bold text-slate-900 block">{{ $riderRow['rider_name'] }}</span>
                                @if($riderRow['rider_phone'])
                                    <span class="text-[11px] text-slate-500 font-mono">{{ $riderRow['rider_phone'] }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-center font-bold text-slate-800">
                                {{ $riderRow['delivered_count'] }}
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-center text-indigo-700 font-semibold">
                                {{ $riderRow['online_count'] }}
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-center text-slate-700 font-semibold">
                                {{ $riderRow['cod_count'] }}
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-right text-sm font-extrabold {{ $riderRow['total_commission'] > 0 ? 'text-emerald-700' : 'text-slate-400' }}">
                                ₱{{ number_format($riderRow['total_commission'], 2) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-slate-500">
                                No riders registered yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($report['rider_totals']->isNotEmpty())
                <tfoot class="bg-slate-50/80 border-t border-slate-200">
                    <tr>
                        <td class="px-5 py-3.5 font-extrabold text-slate-900">All Riders Total</td>
                        <td class="px-5 py-3.5 text-center font-extrabold text-slate-900">{{ $report['total_delivered_count'] }}</td>
                        <td class="px-5 py-3.5 text-center font-bold text-indigo-700">{{ $report['total_online_count'] }}</td>
                        <td class="px-5 py-3.5 text-center font-bold text-slate-700">{{ $report['total_cod_count'] }}</td>
                        <td class="px-5 py-3.5 text-right text-sm font-black text-emerald-700">₱{{ number_format($report['total_commission_amount'], 2) }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

    <!-- Table 2: Commission Details by Delivered Order -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900">Commission Details by Order</h3>
                <p class="text-xs text-slate-500 mt-0.5">Individual delivered orders showing payment method, delivery status, and commission earned.</p>
            </div>
            <span class="text-xs font-semibold text-slate-500">
                {{ $report['entries']->count() }} {{ \Illuminate\Support\Str::plural('delivery', $report['entries']->count()) }}
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-[680px] w-full divide-y divide-slate-100 text-left text-xs">
                <thead class="bg-slate-50/80 text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-bold">Rider Name</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Order Number</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Payment Method</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Delivery Status</th>
                        <th scope="col" class="px-5 py-3.5 font-bold text-right">Commission Earned</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($report['entries'] as $entry)
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="text-sm font-bold text-slate-900 block">{{ $entry['rider_name'] }}</span>
                                <span class="text-[11px] text-slate-500">{{ $entry['delivered_date'] }}@if($entry['delivered_time']) &middot; {{ $entry['delivered_time'] }}@endif</span>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <a href="{{ route('admin.orders.show', $entry['order_id']) }}" class="font-mono text-sm font-extrabold text-sky-700 hover:underline block">
                                    {{ $entry['order_number'] }}
                                </a>
                                @if(!empty($entry['is_balance_based']))
                                    <span class="text-[11px] text-slate-500">
                                        Downpayment: ₱{{ number_format($entry['down_payment_paid'], 2) }} &middot; Balance: ₱{{ number_format($entry['order_amount'], 2) }}
                                    </span>
                                @else
                                    <span class="text-[11px] text-slate-500">Order Total: ₱{{ number_format($entry['order_amount'], 2) }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                @if($entry['is_online_payment'])
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                        {{ $entry['payment_method'] }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        {{ $entry['payment_method'] }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    {{ $entry['delivery_status'] }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                <span class="text-sm font-extrabold text-emerald-700 block">₱{{ number_format($entry['commission_amount'], 2) }}</span>
                                <span class="text-[11px] text-slate-500">{{ $entry['rate_label'] }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center">
                                <p class="text-sm font-bold text-slate-800">No delivered orders recorded yet</p>
                                <p class="text-xs text-slate-500 mt-1">Rider commissions will appear here automatically once delivery orders are marked as Delivered.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
