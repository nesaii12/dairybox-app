@extends('layouts.admin')

@section('title', 'Reservation Receipt ' . $reservation->reservation_code)
@section('page_title', 'Reservation Receipt')

@section('content')
<div class="max-w-3xl mx-auto space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <a href="{{ route('admin.reservations.show', $reservation->id) }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-slate-800 transition">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Reservation Details</span>
        </a>

        <button type="button" onclick="window.print()"
            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer">
            <i class="bi bi-printer"></i>
            <span>Print Receipt</span>
        </button>
    </div>

    @include('reservations.receipt-content', ['reservation' => $reservation])
</div>
@endsection
