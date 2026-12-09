@extends('layouts.customer')

@section('title', 'Reservation Receipt ' . $reservation->reservation_code)

@section('content')
<div class="max-w-3xl mx-auto space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <a href="{{ route('customer.reservations.index') }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-slate-800 transition">
            <i class="bi bi-arrow-left"></i>
            <span>Back to My Reservations</span>
        </a>

        <div class="flex items-center gap-2 flex-wrap">
            @if($reservation->canCustomerEdit())
                <a href="{{ route('customer.reservations.edit', $reservation->id) }}"
                   class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 transition">
                    <i class="bi bi-pencil-square"></i>
                    <span>Edit Reservation</span>
                </a>
            @endif
            <button type="button" onclick="window.print()"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 transition cursor-pointer">
                <i class="bi bi-printer"></i>
                <span>Print Receipt</span>
            </button>
            <a href="{{ route('customer.reservations.create') }}"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition">
                <i class="bi bi-plus-lg"></i>
                <span>New Reservation</span>
            </a>
        </div>
    </div>

    @if($reservation->canResubmitDownpaymentProof())
        <div class="bg-rose-50 border border-rose-200 rounded-2xl p-5 space-y-4 print:hidden">
            <div class="space-y-1 text-xs">
                <p class="font-bold text-rose-800 flex items-center gap-1.5">
                    <i class="bi bi-exclamation-octagon-fill text-rose-600"></i>
                    <span>Your 50% Downpayment Proof Was Rejected</span>
                </p>
                @if($reservation->downpayment_rejection_reason)
                    <p class="text-rose-700">Reason: <strong>{{ $reservation->downpayment_rejection_reason }}</strong></p>
                @endif
                <p class="text-rose-700">Please upload a clear photo of your proof of payment to update your reservation.</p>
            </div>

            <form action="{{ route('customer.reservations.resubmitProof', $reservation->id) }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end text-xs">
                @csrf
                <div>
                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Payment Method</label>
                    <select name="downpayment_method" id="resubmitMethod" onchange="toggleResubmitProofField()"
                        class="w-full rounded-xl border-slate-200 bg-white py-2 px-3 text-xs font-semibold">
                        <option value="GCash" {{ ($reservation->downpayment_method ?? 'GCash') === 'GCash' ? 'selected' : '' }}>GCash</option>
                        @if($reservation->isDelivery())
                            <option value="Cash on Delivery" {{ in_array($reservation->downpayment_method, ['Cash on Delivery', 'Cash at Store'], true) ? 'selected' : '' }}>Cash on Delivery (COD)</option>
                        @else
                            <option value="Cash at Store" {{ in_array($reservation->downpayment_method, ['Cash at Store', 'Cash on Delivery'], true) ? 'selected' : '' }}>Cash at Store</option>
                        @endif
                    </select>
                </div>

                <div id="resubmitProofWrap">
                    <label id="resubmitProofLabel" class="block text-[11px] font-semibold text-slate-700 mb-1">New Proof Image <span class="text-rose-500">*</span></label>
                    <input type="file" name="payment_proof" id="resubmitProofInput" accept="image/jpeg,image/png,image/webp" required
                        class="block w-full text-xs text-slate-700 bg-white border border-slate-200 rounded-xl p-1">
                </div>

                <div class="flex items-center gap-2">
                    <input type="text" name="downpayment_reference" placeholder="Ref # (optional)"
                        class="flex-1 rounded-xl border-slate-200 bg-white py-2 px-3 text-xs">
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer shrink-0">
                        Resubmit
                    </button>
                </div>
            </form>

            <script>
                function toggleResubmitProofField() {
                    const method = document.getElementById('resubmitMethod')?.value || 'GCash';
                    const needs = method === 'GCash';
                    const inp = document.getElementById('resubmitProofInput');
                    const lbl = document.getElementById('resubmitProofLabel');
                    if (inp) inp.required = needs;
                    if (lbl) lbl.innerHTML = needs ? 'New Proof Image <span class="text-rose-500">*</span>' : 'Proof Image (Optional)';
                }
                document.addEventListener('DOMContentLoaded', toggleResubmitProofField);
            </script>
        </div>
    @endif

    @include('reservations.receipt-content', ['reservation' => $reservation, 'viewerRole' => 'customer'])
</div>
@endsection
