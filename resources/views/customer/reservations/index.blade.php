@extends('layouts.customer')

@section('title', 'My Reservations')

@section('content')
<div class="w-full space-y-5">
    <!-- Clean, Airy Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-sky-50 to-cyan-100/70 text-sky-600 flex items-center justify-center border border-sky-100 shadow-2xs shrink-0">
                <i class="bi bi-calendar2-check-fill text-lg"></i>
            </div>
            <div>
                <h1 class="text-2xl font-bold text-slate-900 font-serif tracking-tight leading-tight">My Reservations</h1>
                <p class="text-xs text-slate-500 mt-0.5">Reserve products in advance and view your official reservation receipts.</p>
            </div>
        </div>
        <a href="{{ route('customer.reservations.create') }}"
           class="db-btn-primary self-start sm:self-auto inline-flex items-center gap-2 px-5 py-2.5 rounded-full text-xs font-bold text-white">
            <i class="bi bi-plus-lg"></i>
            <span>New Reservation</span>
        </a>
    </div>

    <!-- Reservations List -->
    <div class="space-y-4">
        @forelse($reservations as $reservation)
            @php
                $items = $reservation->lineItems();
                $customerStatus = $reservation->customerStatusLabel();
                $isPending = $customerStatus === 'Pending';
                $isDelivery = $reservation->isDelivery();
                $totalAmount = max(0.0, (float) $reservation->total_amount);
                $remainingAmount = max(0.0, (float) $reservation->remaining_balance);
                $paidPercent = $totalAmount > 0
                    ? min(100, max(0, (int) round((($totalAmount - $remainingAmount) / $totalAmount) * 100)))
                    : 100;
            @endphp
            <div class="db-surface db-card-hover rounded-3xl p-5 sm:p-6 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3.5 border-b border-slate-100">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-mono text-sm font-extrabold text-slate-900">{{ $reservation->reservation_code }}</span>
                            <span class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full text-[11px] font-semibold {{ $isPending ? 'bg-amber-50 text-amber-700' : 'bg-sky-50 text-sky-700' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $isPending ? 'bg-amber-500' : 'bg-sky-500' }}"></span>
                                <span>{{ $customerStatus }}</span>
                            </span>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-semibold {{ $isDelivery ? 'bg-sky-50/70 text-sky-700' : 'bg-slate-100 text-slate-600' }}">
                                <i class="bi {{ $isDelivery ? 'bi-truck' : 'bi-shop' }} text-[9px]"></i>
                                <span>{{ $reservation->fulfillmentOptionLabel() }}</span>
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 mt-1.5 flex items-center gap-1.5 flex-wrap">
                            <i class="bi bi-calendar3 text-[11px] text-slate-400"></i>
                            <span>
                                <strong class="text-slate-700">{{ $reservation->pickup_date->format('M d, Y') }}</strong>
                                @if($reservation->formatted_pickup_time)
                                    &middot; <strong class="text-slate-700">{{ $reservation->formatted_pickup_time }}</strong>
                                @endif
                            </span>
                            @if($reservation->downpayment_method)
                                <span>&middot;</span>
                                <span class="text-slate-600">{{ $reservation->paymentMethodDisplayLabel() }}</span>
                            @endif
                        </p>
                    </div>

                    <div class="flex items-center gap-2 self-start sm:self-auto">
                        @if($reservation->canCustomerEdit())
                            <a href="{{ route('customer.reservations.edit', $reservation->id) }}"
                               class="db-pill-action inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full text-xs font-semibold text-amber-700 bg-amber-50 hover:bg-amber-100">
                                <i class="bi bi-pencil-square"></i>
                                <span>Edit</span>
                            </a>
                        @endif
                        <a href="{{ route('customer.reservations.receipt', $reservation->id) }}"
                           class="db-pill-action inline-flex items-center gap-1.5 px-4 py-2 rounded-full text-xs font-semibold text-sky-700 bg-sky-50 hover:bg-sky-100">
                            <i class="bi bi-receipt"></i>
                            <span>View Receipt</span>
                            <i class="bi bi-chevron-right text-[9px] db-arrow"></i>
                        </a>
                    </div>
                </div>

                <!-- Products & Payment Summary -->
                <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-center text-xs">
                    <div class="md:col-span-6 space-y-2">
                        <span class="text-[11px] font-semibold text-slate-400 block">Selected Products</span>
                        @foreach($items as $item)
                            @php
                                $itemProduct = isset($reservationProducts) ? $reservationProducts->get((int) ($item['product_id'] ?? 0)) : null;
                                $itemImage = $itemProduct?->image ?? ((int) ($item['product_id'] ?? 0) === (int) $reservation->product_id ? $reservation->product?->image : null);
                            @endphp
                            <div class="flex items-center gap-2.5">
                                <div class="w-9 h-9 rounded-xl overflow-hidden bg-sky-50/70 border border-slate-200/80 flex items-center justify-center shrink-0">
                                    @if($itemImage)
                                        <img src="{{ asset('storage/' . $itemImage) }}" alt="{{ $item['product_name'] }}" class="w-full h-full object-cover">
                                    @else
                                        <i class="bi bi-cup-straw text-sky-400 text-sm"></i>
                                    @endif
                                </div>
                                <p class="text-slate-800 font-semibold leading-snug">
                                    {{ $item['product_name'] }} <span class="text-slate-500 font-normal">({{ $item['size'] }})</span> &times; {{ $item['quantity'] }} pcs
                                    <span class="text-slate-500 font-normal block sm:inline">&middot; ₱{{ number_format((float) $item['subtotal'], 2) }}</span>
                                </p>
                            </div>
                        @endforeach
                    </div>

                    <div class="md:col-span-6 space-y-2.5">
                        <div class="grid grid-cols-3 gap-2">
                            <div class="p-3 rounded-2xl bg-slate-50/90 border border-slate-100">
                                <span class="text-[10px] font-semibold text-slate-500 block">Total</span>
                                <span class="font-extrabold text-slate-900 block mt-0.5">₱{{ number_format($totalAmount, 2) }}</span>
                            </div>
                            <div class="p-3 rounded-2xl bg-emerald-50/70 border border-emerald-100/80">
                                <span class="text-[10px] font-semibold text-emerald-700 block">{{ $reservation->isFullPaymentPreference() ? 'Full Payment (100%)' : '50% Downpayment' }}</span>
                                <span class="font-extrabold text-emerald-700 block mt-0.5">₱{{ number_format((float) $reservation->down_payment, 2) }}</span>
                            </div>
                            <div class="p-3 rounded-2xl bg-amber-50/70 border border-amber-100/80">
                                <span class="text-[10px] font-semibold text-amber-800 block">Remaining</span>
                                <span class="font-extrabold text-amber-900 block mt-0.5">₱{{ number_format($remainingAmount, 2) }}</span>
                            </div>
                        </div>

                        <div class="flex items-center gap-2.5">
                            <div class="flex-1 h-1.5 rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full rounded-full {{ $paidPercent >= 100 ? 'bg-emerald-500' : 'bg-sky-500' }} transition-all duration-300" style="width: {{ $paidPercent }}%"></div>
                            </div>
                            <span class="text-[10px] font-semibold {{ $paidPercent >= 100 ? 'text-emerald-600' : 'text-slate-400' }} shrink-0">{{ $paidPercent }}% Paid</span>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="db-surface rounded-3xl py-16 px-6 text-center space-y-3">
                <div class="w-12 h-12 rounded-2xl bg-sky-50 text-sky-500 flex items-center justify-center mx-auto">
                    <i class="bi bi-calendar-check text-xl"></i>
                </div>
                <h2 class="text-base font-bold text-slate-900">No reservations yet</h2>
                <p class="text-xs text-slate-500 max-w-sm mx-auto">
                    Reserve multiple products in advance with a 50% downpayment and receive an instant reservation receipt.
                </p>
                <a href="{{ route('customer.reservations.create') }}"
                   class="db-btn-primary inline-flex items-center gap-1.5 px-5 py-2.5 rounded-full text-xs font-bold text-white">
                    <i class="bi bi-plus-lg"></i>
                    <span>Create Reservation</span>
                </a>
            </div>
        @endforelse
    </div>

    @if($reservations->hasPages())
        <div class="pt-2">
            {{ $reservations->links() }}
        </div>
    @endif
</div>
@endsection
