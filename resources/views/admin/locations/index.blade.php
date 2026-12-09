@extends('layouts.admin')

@section('title', 'Location Management — Surigao City')
@section('page_title', 'Location Management (Surigao City)')

@section('content')
<div class="space-y-6 pb-10">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Surigao City Delivery Locations</h1>
                <span class="px-2.5 py-0.5 rounded-full bg-sky-50 text-sky-700 border border-sky-200 text-[11px] font-bold">Surigao City Only</span>
            </div>
            <p class="text-xs text-slate-500 mt-1">
                Manage Surigao City barangays and their corresponding streets or puroks. Updates automatically reflect on Customer Checkout and Reservation forms.
            </p>
        </div>

        <a href="{{ route('admin.settings.index') }}"
           class="self-start sm:self-auto inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 transition">
            <i class="bi bi-sliders"></i>
            <span>System Settings</span>
        </a>
    </div>

    <!-- Summary Strip -->
    @php
        $barangayCount = count($surigaoAreas);
        $streetsTotal = collect($surigaoAreas)->sum(fn ($list) => is_array($list) ? count($list) : 0);
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 flex items-center justify-between">
            <div>
                <span class="text-xs font-semibold text-slate-500 block">Configured Barangays</span>
                <span class="text-2xl font-extrabold text-slate-900 block mt-1">{{ $barangayCount }}</span>
            </div>
            <div class="w-10 h-10 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center">
                <i class="bi bi-geo-alt-fill text-lg"></i>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 flex items-center justify-between">
            <div>
                <span class="text-xs font-semibold text-slate-500 block">Total Streets / Puroks</span>
                <span class="text-2xl font-extrabold text-slate-900 block mt-1">{{ $streetsTotal }}</span>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                <i class="bi bi-signpost-split-fill text-lg"></i>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Left Column: Add or Edit Barangay & Streets/Puroks -->
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
                <div>
                    <h2 id="locationFormTitle" class="text-sm font-bold text-slate-900">Add Barangay &amp; Streets / Puroks</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">All barangays added here belong strictly to Surigao City.</p>
                </div>
                <button type="button" id="resetLocationFormBtn" onclick="resetLocationForm()" class="hidden text-xs font-bold text-slate-500 hover:text-slate-800 cursor-pointer">
                    Cancel Edit
                </button>
            </div>

            <form action="{{ route('admin.settings.deliveryAreas.save') }}" method="POST" class="p-5 space-y-4">
                @csrf
                <input type="hidden" name="original_barangay" id="locationOriginalBarangay" value="{{ old('original_barangay') }}">

                <div>
                    <label for="locationBarangayInput" class="block text-xs font-bold text-slate-700 mb-1">Barangay Name (Surigao City) <span class="text-rose-500">*</span></label>
                    <input type="text" name="barangay" id="locationBarangayInput" required maxlength="100"
                        value="{{ old('barangay') }}"
                        placeholder="e.g., Espina"
                        class="w-full px-3.5 py-2.5 text-sm font-semibold text-slate-900 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">
                    @error('barangay')
                        <p class="mt-1 text-xs text-rose-600 font-semibold">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="locationStreetsInput" class="block text-xs font-bold text-slate-700 mb-1">Streets / Puroks <span class="text-rose-500">*</span></label>
                    <textarea name="streets" id="locationStreetsInput" rows="4" required maxlength="2000"
                        placeholder="Enter one per line or comma-separated (e.g., Purok 4, Purok 8, Purok 10)"
                        class="w-full px-3.5 py-2.5 text-xs text-slate-900 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500">{{ old('streets') }}</textarea>
                    <p class="text-[11px] text-slate-400 mt-1">Separate multiple streets or puroks using commas or new lines.</p>
                    @error('streets')
                        <p class="mt-1 text-xs text-rose-600 font-semibold">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" id="locationSubmitBtn"
                    class="w-full flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition cursor-pointer">
                    <i class="bi bi-save"></i>
                    <span id="locationSubmitLabel">Save Barangay &amp; Streets</span>
                </button>
            </form>
        </div>

        <!-- Right Column: Existing Barangays List -->
        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Active Surigao City Delivery Areas</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Select Edit to update streets/puroks or rename a barangay.</p>
                </div>
                <input type="text" id="locationSearchInput" oninput="filterLocationsList()" placeholder="Search barangay or purok..."
                    class="px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-sky-500 w-full sm:w-52">
            </div>

            @if(!empty($surigaoAreas))
                <div id="locationsListContainer" class="divide-y divide-slate-100">
                    @foreach($surigaoAreas as $barangayName => $streetsList)
                        <div class="location-item p-4 hover:bg-slate-50/70 transition flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                             data-search="{{ strtolower($barangayName . ' ' . implode(' ', $streetsList)) }}">
                            <div class="min-w-0 space-y-1.5">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-bold text-sm text-slate-900">Brgy. {{ $barangayName }}</span>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">
                                        {{ count($streetsList) }} {{ \Illuminate\Support\Str::plural('option', count($streetsList)) }}
                                    </span>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($streetsList as $st)
                                        <span class="px-2 py-0.5 rounded-lg bg-sky-50 text-sky-800 border border-sky-200/70 text-[11px] font-semibold">
                                            {{ $st }}
                                        </span>
                                    @endforeach
                                </div>
                            </div>

                            <div class="flex items-center gap-2 shrink-0">
                                <button type="button"
                                    onclick="editLocationArea(@js($barangayName), @js(implode(', ', $streetsList)))"
                                    class="px-3 py-1.5 rounded-xl text-xs font-bold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 transition cursor-pointer">
                                    Edit
                                </button>
                                <form action="{{ route('admin.settings.deliveryAreas.delete') }}" method="POST"
                                      onsubmit="return confirm('Delete Brgy. {{ addslashes($barangayName) }} from Surigao City delivery areas?');">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="barangay" value="{{ $barangayName }}">
                                    <button type="submit"
                                        class="px-3 py-1.5 rounded-xl text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition cursor-pointer">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="p-10 text-center">
                    <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                        <i class="bi bi-geo-alt text-2xl"></i>
                    </div>
                    <h3 class="text-sm font-bold text-slate-900">No Surigao City Barangays Added Yet</h3>
                    <p class="text-xs text-slate-500 mt-1 max-w-sm mx-auto">
                        Use the form on the left to add Surigao City barangays and their corresponding streets or puroks.
                    </p>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    function editLocationArea(barangay, streetsCsv) {
        document.getElementById('locationOriginalBarangay').value = barangay;
        document.getElementById('locationBarangayInput').value = barangay;
        document.getElementById('locationStreetsInput').value = streetsCsv;
        document.getElementById('locationFormTitle').textContent = `Edit Brgy. ${barangay}`;
        document.getElementById('locationSubmitLabel').textContent = 'Update Barangay & Streets';
        document.getElementById('resetLocationFormBtn').classList.remove('hidden');
        document.getElementById('locationBarangayInput').focus();
    }

    function resetLocationForm() {
        document.getElementById('locationOriginalBarangay').value = '';
        document.getElementById('locationBarangayInput').value = '';
        document.getElementById('locationStreetsInput').value = '';
        document.getElementById('locationFormTitle').textContent = 'Add Barangay & Streets / Puroks';
        document.getElementById('locationSubmitLabel').textContent = 'Save Barangay & Streets';
        document.getElementById('resetLocationFormBtn').classList.add('hidden');
    }

    function filterLocationsList() {
        const q = (document.getElementById('locationSearchInput')?.value || '').trim().toLowerCase();
        document.querySelectorAll('.location-item').forEach((el) => {
            const hay = el.getAttribute('data-search') || '';
            el.style.display = !q || hay.includes(q) ? '' : 'none';
        });
    }
</script>
@endsection
