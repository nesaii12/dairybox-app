@extends('layouts.admin')

@section('title', 'Customers')
@section('page_title', 'Customers')

@section('content')
@php
    $totalCustomersCount = \App\Models\User::where('role', 'customer')->count();
    $restrictedCustomersCount = \App\Models\User::where('role', 'customer')->where('status', 'restricted')->count();
    $totalOrdersPlacedCount = \App\Models\Order::count();
@endphp

<div class="space-y-6">
    <!-- Page Header -->
    <div>
        <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight">Customers</h2>
        <p class="text-xs text-slate-500 mt-0.5">View registered customers, order counts, and account status.</p>
    </div>

    <!-- 3 Pastel Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="rounded-2xl border bg-violet-50/80 border-violet-100 p-5">
            <span class="text-xs font-semibold text-slate-600 block">Total Customers</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($totalCustomersCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Registered customer accounts</span>
        </div>

        <div class="rounded-2xl border bg-rose-50/80 border-rose-100 p-5">
            <span class="text-xs font-semibold text-slate-600 block">Restricted Accounts</span>
            <span class="text-2xl font-extrabold {{ $restrictedCustomersCount > 0 ? 'text-rose-700' : 'text-slate-900' }} block mt-1.5">{{ number_format($restrictedCustomersCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Temporarily suspended</span>
        </div>

        <div class="rounded-2xl border bg-emerald-50/80 border-emerald-100 p-5">
            <span class="text-xs font-semibold text-slate-600 block">Total Orders</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($totalOrdersPlacedCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Across all customers</span>
        </div>
    </div>

    <!-- Customers Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <!-- Search & Rows Bar -->
        <div class="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <form action="{{ route('admin.customers.index') }}" method="GET" class="flex items-center gap-2 flex-1 max-w-md">
                <div class="relative flex-1">
                    <i class="bi bi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Search customers..."
                        class="w-full pl-9 pr-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-sky-500 transition">
                    @if(request('per_page'))
                        <input type="hidden" name="per_page" value="{{ request('per_page') }}">
                    @endif
                </div>
                <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                    Search
                </button>
                @if(request('search'))
                    <a href="{{ route('admin.customers.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800">Reset</a>
                @endif
            </form>

            <div class="flex items-center gap-2 text-xs text-slate-500 shrink-0">
                <span>Show:</span>
                <select onchange="window.location.href = updateQueryStringParameter(window.location.href, 'per_page', this.value)"
                    class="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-sky-500 cursor-pointer">
                    @foreach([5, 10, 20, 50, 100] as $sizeOpt)
                        <option value="{{ $sizeOpt }}" {{ (int) request('per_page', session('per_page_customers', 10)) === $sizeOpt ? 'selected' : '' }}>
                            {{ $sizeOpt }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <!-- Clean 5-Column Table -->
        <div class="overflow-x-auto">
            <table class="min-w-[680px] w-full divide-y divide-slate-100 text-left text-xs">
                <thead class="bg-slate-50/80 text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-bold">Customer</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Phone</th>
                        <th scope="col" class="px-5 py-3.5 font-bold text-center">Orders</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Status</th>
                        <th scope="col" class="px-5 py-3.5 font-bold text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($customers as $client)
                        @php
                            $isSuspended = $client->status === 'restricted' && $client->isRestricted();
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-slate-100 text-slate-700 font-bold flex items-center justify-center text-xs shrink-0">
                                        {{ strtoupper(substr($client->name, 0, 2)) }}
                                    </div>
                                    <div>
                                        <span class="text-sm font-bold text-slate-900 block">{{ $client->name }}</span>
                                        <span class="text-[11px] text-slate-500 block">{{ $client->email }}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap font-mono text-slate-600">
                                {{ $client->phone ?? '—' }}
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap text-center font-bold text-slate-900">
                                {{ $client->orders_count }}
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                @if($isSuspended)
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                        Restricted
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-sky-50 text-sky-700 border border-sky-200/80">
                                        Active
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <a href="{{ route('admin.customers.show', $client->id) }}"
                                       class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition">
                                        <span>View</span>
                                    </a>
                                    <form action="{{ route('admin.customers.destroy', $client->id) }}" method="POST" class="inline"
                                          onsubmit="return confirm('Permanently delete customer {{ addslashes($client->name) }}? This cannot be undone.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200/80 transition cursor-pointer">
                                            <i class="bi bi-trash3 text-[11px]"></i>
                                            <span>Delete</span>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-14 text-center">
                                <p class="text-sm font-bold text-slate-800">No customers found</p>
                                <p class="text-xs text-slate-500 mt-1">Registered customer accounts will appear here.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($customers->hasPages())
            <div class="px-5 py-4 border-t border-slate-100 bg-slate-50/50">
                {{ $customers->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
