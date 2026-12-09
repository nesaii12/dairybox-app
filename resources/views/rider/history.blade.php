@extends('layouts.rider')

@section('title', 'Delivery History')

@section('content')
<!-- Header -->
<div class="mb-5">
    <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Delivery History</h1>
    <p class="text-xs text-slate-600 mt-1">Completed, failed, and cancelled deliveries.</p>
</div>

<div class="space-y-3">
    @forelse($deliveries as $delivery)
        @php
            $order = $delivery->order;
            $displayCustomerName = $order->reservation?->customer_name ?? $order->customer->name;
        @endphp
        <article id="delivery-{{ $delivery->id }}" data-record-id="delivery-{{ $delivery->id }}" data-record-number="{{ $order->order_number }}" class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-xs record-highlight-target">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-start gap-3 min-w-0 flex-1">
                    <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 border mt-0.5
                        @if($delivery->delivery_status === 'Delivered') bg-emerald-50 text-emerald-700 border-emerald-200
                        @elseif($delivery->delivery_status === 'Failed Delivery') bg-rose-50 text-rose-700 border-rose-200
                        @else bg-slate-100 text-slate-600 border-slate-200
                        @endif">
                        <i class="bi @if($delivery->delivery_status === 'Delivered') bi-check-lg @else bi-x-lg @endif text-sm"></i>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="text-sm font-bold text-slate-900 font-mono leading-tight">{{ $order->order_number }}</span>
                        </div>
                        <p class="text-xs text-slate-700 font-semibold truncate mt-1">{{ $displayCustomerName }}</p>
                        <p class="text-xs text-slate-500 truncate mt-0.5" title="{{ $order->delivery_address }}">{{ $order->delivery_address }}</p>
                        @if($delivery->cancellation_reason || $order->cancellation_reason)
                            <p class="text-xs text-rose-700 font-medium mt-1 truncate" title="{{ $delivery->cancellation_reason ?? $order->cancellation_reason }}">
                                Reason: {{ $delivery->cancellation_reason ?? $order->cancellation_reason }}
                            </p>
                        @endif
                    </div>
                </div>

                <div class="text-right shrink-0">
                    <span class="text-sm font-extrabold text-slate-900 block">₱{{ number_format($order->total_amount, 2) }}</span>
                    <span class="inline-flex items-center text-[11px] font-bold mt-1 px-2 py-0.5 rounded-md border
                        @if($delivery->delivery_status === 'Delivered') bg-emerald-50 text-emerald-700 border-emerald-200
                        @elseif($delivery->delivery_status === 'Failed Delivery') bg-rose-50 text-rose-700 border-rose-200
                        @else bg-slate-100 text-slate-600 border-slate-200
                        @endif">
                        {{ $delivery->delivery_status }}
                    </span>
                </div>
            </div>

            <div class="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                <span class="text-slate-500">{{ $delivery->updated_at->diffForHumans() }}</span>
                <button type="button" onclick="showHistoryCustomerDetails({{ $delivery->id }})" class="font-bold text-sky-700 hover:text-sky-800 bg-sky-50 hover:bg-sky-100 border border-sky-200 px-3 py-1.5 rounded-xl transition cursor-pointer inline-flex items-center gap-1">
                    <span>View Details</span>
                    <i class="bi bi-chevron-right text-[10px]"></i>
                </button>
            </div>
        </article>
    @empty
        <div class="py-14 px-6 text-center bg-white rounded-2xl border border-slate-200/80 flex flex-col items-center justify-center">
            <div class="w-14 h-14 rounded-2xl bg-sky-50 border border-sky-100 flex items-center justify-center p-2.5 mb-3">
                <img src="{{ asset('images/dairybox-icon.png') }}" alt="DairyBox" class="w-full h-full object-contain opacity-80">
            </div>
            <p class="text-sm font-bold text-slate-800">No Delivery History Yet</p>
            <p class="text-xs text-slate-500 mt-1">Completed deliveries will appear here.</p>
        </div>
    @endforelse

    @if($deliveries->hasPages())
    <div class="pt-4">
        {{ $deliveries->links() }}
    </div>
    @endif
</div>
@endsection

@section('scripts')
<script>
    const historyDataMap = {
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
                schedule_time: @js($delivery->order->schedule_time ? \Carbon\Carbon::parse($delivery->order->schedule_time)->format('h:i A') : 'Standard Window'),
                subtotal: @js(number_format($delivery->order->subtotal, 2)),
                delivery_fee: @js(number_format($delivery->order->delivery_fee, 2)),
                total_amount: @js(number_format($delivery->order->total_amount, 2)),
                created_at: @js($delivery->order->created_at->format('M d, Y h:i A')),
                items: [
                    @foreach($delivery->order->orderItems as $item)
                    {
                        name: @js($item->product ? $item->product->product_name : 'Item'),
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

    function showHistoryCustomerDetails(deliveryId) {
        const data = historyDataMap[deliveryId];
        if (data && window.renderCustomerDetailsModal) {
            window.renderCustomerDetailsModal(data.order, data.customer);
        } else if (data) {
            window.location.href = `/rider/orders/${data.order.id}`;
        }
    }
</script>
@endsection
