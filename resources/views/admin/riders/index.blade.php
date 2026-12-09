@extends('layouts.admin')

@section('title', 'Riders')
@section('page_title', 'Riders')

@section('content')
@php
    $totalRidersCount = \App\Models\User::where('role', 'rider')->count();
    $activeRidersCount = \App\Models\User::where('role', 'rider')->where('status', 'active')->count();
    $restrictedRidersCount = \App\Models\User::where('role', 'rider')->where('status', 'restricted')->count();
@endphp

<div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight">Riders</h2>
            <p class="text-xs text-slate-500 mt-0.5">Add, update, and manage delivery rider accounts.</p>
        </div>
        <a href="{{ route('admin.riders.create') }}"
           class="self-start sm:self-auto inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 shadow-xs transition">
            <i class="bi bi-plus-lg"></i>
            <span>Add Rider</span>
        </a>
    </div>

    <!-- 3 Pastel Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="rounded-2xl border bg-violet-50/80 border-violet-100 p-5">
            <span class="text-xs font-semibold text-slate-600 block">Total Riders</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($totalRidersCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">All rider accounts</span>
        </div>

        <div class="rounded-2xl border bg-sky-50/80 border-sky-100 p-5">
            <span class="text-xs font-semibold text-slate-600 block">Active Riders</span>
            <span class="text-2xl font-extrabold text-slate-900 block mt-1.5">{{ number_format($activeRidersCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Available for deliveries</span>
        </div>

        <div class="rounded-2xl border bg-rose-50/80 border-rose-100 p-5">
            <span class="text-xs font-semibold text-slate-600 block">Restricted Riders</span>
            <span class="text-2xl font-extrabold {{ $restrictedRidersCount > 0 ? 'text-rose-700' : 'text-slate-900' }} block mt-1.5">{{ number_format($restrictedRidersCount) }}</span>
            <span class="text-[11px] text-slate-500 block mt-1">Suspended from deliveries</span>
        </div>
    </div>

    <!-- Riders Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <!-- Search & Rows Bar -->
        <div class="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <form action="{{ route('admin.riders.index') }}" method="GET" class="flex items-center gap-2 flex-1 max-w-md">
                <div class="relative flex-1">
                    <i class="bi bi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Search riders..."
                        class="w-full pl-9 pr-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-sky-500 transition">
                    @if(request('per_page'))
                        <input type="hidden" name="per_page" value="{{ request('per_page') }}">
                    @endif
                </div>
                <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                    Search
                </button>
                @if(request('search'))
                    <a href="{{ route('admin.riders.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800">Reset</a>
                @endif
            </form>

            <div class="flex items-center gap-2 text-xs text-slate-500 shrink-0">
                <span>Show:</span>
                <select onchange="window.location.href = updateQueryStringParameter(window.location.href, 'per_page', this.value)"
                    class="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-sky-500 cursor-pointer">
                    @foreach([5, 10, 20, 50, 100] as $sizeOpt)
                        <option value="{{ $sizeOpt }}" {{ (int) request('per_page', session('per_page_riders', 10)) === $sizeOpt ? 'selected' : '' }}>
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
                        <th class="py-3.5 px-5 font-bold">Rider</th>
                        <th class="py-3.5 px-5 font-bold">Phone</th>
                        <th class="py-3.5 px-5 font-bold">Status</th>
                        <th class="py-3.5 px-5 font-bold">Registered</th>
                        <th class="py-3.5 px-5 font-bold text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($riders as $rider)
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="py-4 px-5 whitespace-nowrap">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-sky-50 text-sky-700 border border-sky-200/70 flex items-center justify-center font-bold text-xs shrink-0">
                                        {{ strtoupper(substr($rider->name, 0, 2)) }}
                                    </div>
                                    <div>
                                        <span class="text-sm font-bold text-slate-900 block">{{ $rider->name }}</span>
                                        <span class="text-[11px] text-slate-500 block">{{ $rider->email }}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="py-4 px-5 whitespace-nowrap font-mono text-slate-600">{{ $rider->phone ?? '—' }}</td>
                            <td class="py-4 px-5 whitespace-nowrap">
                                @if($rider->status === 'active')
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-sky-50 text-sky-700 border border-sky-200/80">
                                        Active
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                        Restricted
                                    </span>
                                @endif
                            </td>
                            <td class="py-4 px-5 whitespace-nowrap text-slate-500">{{ $rider->created_at->format('M d, Y') }}</td>
                            <td class="py-4 px-5 whitespace-nowrap text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button type="button" onclick="toggleEditRiderModal({{ $rider->id }})"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200/80 transition cursor-pointer">
                                        <i class="bi bi-pencil text-[11px]"></i>
                                        <span>Edit</span>
                                    </button>

                                    <form action="{{ route('admin.riders.destroy', $rider->id) }}" method="POST" class="inline"
                                          onsubmit="return confirm('Delete rider account {{ addslashes($rider->name) }}? Assigned deliveries will be unassigned.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200/80 transition cursor-pointer">
                                            <i class="bi bi-trash3 text-[11px]"></i>
                                            <span>Delete</span>
                                        </button>
                                    </form>
                                </div>

                                <!-- Edit Rider Modal -->
                                <div id="editRiderModal-{{ $rider->id }}" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
                                    <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity" onclick="toggleEditRiderModal({{ $rider->id }})"></div>

                                    <div class="fixed inset-0 flex items-center justify-center p-4">
                                        <div class="bg-white rounded-2xl border border-slate-200 shadow-xl w-full max-w-lg overflow-hidden flex flex-col max-h-[90vh] text-left whitespace-normal">
                                            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                                                <div>
                                                    <h3 class="text-base font-bold text-slate-900">Edit Rider: {{ $rider->name }}</h3>
                                                    <p class="text-xs text-slate-500 mt-0.5">Update contact details, status, or password.</p>
                                                </div>
                                                <button type="button" onclick="toggleEditRiderModal({{ $rider->id }})" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-100 transition cursor-pointer">
                                                    <i class="bi bi-x-lg text-sm"></i>
                                                </button>
                                            </div>

                                            <form action="{{ route('admin.riders.update', $rider->id) }}" method="POST" class="flex-grow overflow-y-auto p-6 space-y-4">
                                                @csrf
                                                @method('PUT')

                                                <div class="space-y-4">
                                                    <div>
                                                        <label for="name_{{ $rider->id }}" class="block text-xs font-bold text-slate-700 mb-1">Full Name</label>
                                                        <input type="text" name="name" id="name_{{ $rider->id }}" required value="{{ old('name', $rider->name) }}"
                                                            class="w-full px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:border-sky-500 text-xs">
                                                    </div>

                                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                                        <div>
                                                            <label for="email_{{ $rider->id }}" class="block text-xs font-bold text-slate-700 mb-1">Email Address</label>
                                                            <input type="email" name="email" id="email_{{ $rider->id }}" required value="{{ old('email', $rider->email) }}"
                                                                class="w-full px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:border-sky-500 text-xs">
                                                        </div>
                                                        <div>
                                                            <label for="phone_{{ $rider->id }}" class="block text-xs font-bold text-slate-700 mb-1">Phone Number</label>
                                                            <input type="text" name="phone" id="phone_{{ $rider->id }}" required value="{{ old('phone', $rider->phone) }}"
                                                                class="w-full px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:border-sky-500 text-xs">
                                                        </div>
                                                    </div>

                                                    <div>
                                                        <label for="status_{{ $rider->id }}" class="block text-xs font-bold text-slate-700 mb-1">Status</label>
                                                        <select name="status" id="status_{{ $rider->id }}" required
                                                            class="w-full px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:border-sky-500 text-xs cursor-pointer">
                                                            <option value="active" {{ old('status', $rider->status) === 'active' ? 'selected' : '' }}>Active (Can deliver orders)</option>
                                                            <option value="restricted" {{ old('status', $rider->status) === 'restricted' ? 'selected' : '' }}>Restricted (Suspended)</option>
                                                        </select>
                                                    </div>

                                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1 border-t border-slate-100">
                                                        <div>
                                                            <label for="password_{{ $rider->id }}" class="block text-xs font-bold text-slate-700 mb-1">New Password (Optional)</label>
                                                            <input type="password" name="password" id="password_{{ $rider->id }}" placeholder="Leave blank to keep current"
                                                                class="w-full px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:border-sky-500 text-xs">
                                                        </div>
                                                        <div>
                                                            <label for="password_confirmation_{{ $rider->id }}" class="block text-xs font-bold text-slate-700 mb-1">Confirm Password</label>
                                                            <input type="password" name="password_confirmation" id="password_confirmation_{{ $rider->id }}" placeholder="Re-enter password"
                                                                class="w-full px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:border-sky-500 text-xs">
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="flex items-center justify-end gap-2 pt-4 border-t border-slate-100">
                                                    <button type="button" onclick="toggleEditRiderModal({{ $rider->id }})" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 bg-white hover:bg-slate-50 text-xs font-semibold transition cursor-pointer">
                                                        Cancel
                                                    </button>
                                                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer">
                                                        Save Changes
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-14 text-center">
                                <p class="text-sm font-bold text-slate-800">No riders registered yet</p>
                                <p class="text-xs text-slate-500 mt-1">Click "Add Rider" to create a delivery rider account.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($riders->hasPages())
            <div class="px-5 py-4 border-t border-slate-100 bg-slate-50/50">
                {{ $riders->links() }}
            </div>
        @endif
    </div>
</div>

@section('scripts')
<script>
    function toggleEditRiderModal(id) {
        const modal = document.getElementById('editRiderModal-' + id);
        if (modal) modal.classList.toggle('hidden');
    }

    document.addEventListener('DOMContentLoaded', () => {
        const urlParams = new URLSearchParams(window.location.search);
        const editRiderId = urlParams.get('edit_rider_id');
        if (editRiderId) toggleEditRiderModal(editRiderId);
    });
</script>
@endsection
@endsection
