@extends('layouts.admin')

@section('title', 'Demand Forecasting')
@section('page_title', 'Demand Forecasting')

@section('content')
<!-- Top Header with Forecast Period & Product Filters -->
<div class="mb-5 flex flex-col md:flex-row md:items-center justify-between gap-4">
    <div>
        <h2 class="text-xl font-extrabold text-slate-900 tracking-tight">Demand Forecasting ({{ $selectedPeriodLabel }})</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            Predicting <strong>{{ $selectedYear }}</strong> demand from <strong>{{ $selectedBasisYear }}</strong> sales to help prioritize restocking.
        </p>
    </div>

    <form id="forecastFilterForm" action="{{ route('admin.forecast.index') }}" method="GET" class="flex flex-wrap items-center gap-2.5 shrink-0">
        @if(request()->filled('sort'))
            <input type="hidden" name="sort" value="{{ request('sort') }}">
        @endif
        @if(request()->filled('per_page'))
            <input type="hidden" name="per_page" value="{{ request('per_page') }}">
        @endif

        <!-- Forecast Period (Year Range) Selector -->
        <div class="flex items-center gap-1.5">
            <label for="forecast_period" class="text-xs font-bold text-slate-700">Period:</label>
            <select name="period" id="forecast_period" onchange="this.form.submit()"
                class="bg-white text-indigo-700 border border-indigo-200 rounded-xl px-3 py-2 text-xs font-bold focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer">
                @foreach($availablePeriods as $periodOpt)
                    <option value="{{ $periodOpt['value'] }}" {{ $selectedPeriodValue === $periodOpt['value'] ? 'selected' : '' }}>
                        {{ $periodOpt['label'] }}@if($periodOpt['is_current']) (Current)@endif
                    </option>
                @endforeach
            </select>
        </div>

        <!-- Product / Flavor Scope Filter -->
        <div class="flex items-center gap-1.5">
            <label for="product_filter" class="text-xs font-semibold text-slate-600">Product:</label>
            <select name="product_filter" id="product_filter" onchange="this.form.submit()"
                class="bg-white text-slate-800 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 cursor-pointer">
                <option value="">All Products</option>
                @foreach($allProducts as $prodItem)
                    <option value="{{ $prodItem->id }}" {{ ($selectedProduct && $selectedProduct->id === $prodItem->id) ? 'selected' : '' }}>
                        {{ $prodItem->product_name }} ({{ $prodItem->size }})
                    </option>
                @endforeach
            </select>
        </div>

        @if($selectedProduct)
            <a href="{{ route('admin.forecast.index', ['period' => $selectedPeriodValue]) }}" class="text-xs font-bold text-sky-700 hover:underline">Reset</a>
        @endif
    </form>
</div>

<!-- Two Side-by-Side Forecasting Graphs at Top of Page -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <!-- Left Chart: Monthly Sales & Forecast Comparison (Smooth Line Chart) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 mb-4 border-b border-slate-100">
            <div>
                <h3 class="text-sm font-bold text-slate-900 flex items-center gap-1.5">
                    <i class="bi bi-bar-chart-line-fill text-sky-600"></i>
                    <span>{{ $selectedPeriodLabel }} Monthly Demand Forecast</span>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    {{ $selectedBasisYear }} sales vs. {{ $selectedYear }} projected demand ({{ $selectedProduct ? $selectedProduct->product_name . ' - ' . $selectedProduct->size : 'All Products' }})
                </p>
            </div>
            <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-bold bg-sky-50 text-sky-700 border border-sky-200 shrink-0">
                {{ $selectedBasisYear }} vs {{ $selectedYear }}
            </span>
        </div>

        <div class="h-64 relative w-full">
            @if($yearlyChartData['has_forecast_data'] || $yearlyChartData['has_comparison_data'])
                <canvas id="yearlyForecastChart"></canvas>
            @else
                <div class="h-full flex flex-col items-center justify-center text-center px-4">
                    <p class="text-xs font-bold text-slate-700">No sales data recorded for {{ $selectedPeriodLabel }} yet</p>
                    <p class="text-xs text-slate-500 mt-1">Select another period or record delivered orders to view demand trends.</p>
                </div>
            @endif
        </div>
    </div>

    <!-- Right Chart: Seasonal Demand Pattern (Jan – Dec) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 mb-4 border-b border-slate-100">
            <div>
                <h3 class="text-sm font-bold text-slate-900 flex items-center gap-1.5">
                    <i class="bi bi-sun-fill text-amber-500"></i>
                    <span>Seasonal Demand Pattern ({{ $selectedPeriodLabel }})</span>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    {{ $yearlyChartData['bar_source_label'] }} for {{ $selectedYear }} (avg {{ $yearlyChartData['bar_avg'] }} units/mo)
                </p>
            </div>
            <div class="flex items-center gap-2 text-[11px] font-bold shrink-0">
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200">
                    <span class="w-2 h-2 rounded-full bg-amber-500"></span> High Season
                </span>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200">
                    <span class="w-2 h-2 rounded-full bg-indigo-500"></span> Normal
                </span>
            </div>
        </div>

        <div class="h-64 relative w-full">
            @if($yearlyChartData['has_forecast_data'] || $yearlyChartData['has_comparison_data'])
                <canvas id="seasonalDemandChart"></canvas>
            @else
                <div class="h-full flex flex-col items-center justify-center text-center px-4">
                    <p class="text-xs font-bold text-slate-700">No seasonal data for {{ $selectedPeriodLabel }} yet</p>
                    <p class="text-xs text-slate-500 mt-1">High-season months will highlight automatically once sales data is available.</p>
                </div>
            @endif
        </div>
    </div>
</div>

<!-- 3 Essential Summary Cards -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 flex items-start justify-between gap-3">
        <div class="min-w-0">
            <span class="text-xs font-semibold text-slate-500 block">Top Projected Product</span>
            @if(!empty($topForecastProduct) && $topForecastProduct['predicted_sales'] > 0)
                <h3 class="text-base font-extrabold text-slate-900 mt-1 truncate">
                    {{ $topForecastProduct['name'] }} ({{ $topForecastProduct['size'] }})
                </h3>
                <p class="text-xs text-slate-500 mt-1">
                    <strong class="text-indigo-700">{{ round($topForecastProduct['predicted_sales'], 1) }} units</strong>
                    &middot; ₱{{ number_format($topForecastProduct['expected_revenue'], 2) }}
                </p>
            @else
                <h3 class="text-sm font-bold text-slate-400 mt-1">No forecasts yet</h3>
            @endif
        </div>
        <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
            <i class="bi bi-trophy-fill text-lg"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 flex items-start justify-between gap-3">
        <div class="min-w-0">
            <span class="text-xs font-semibold text-slate-500 block">Projected Demand ({{ $targetMonthLabel }})</span>
            <h3 class="text-xl font-extrabold text-slate-900 mt-1">
                {{ number_format($totalPredictedUnits) }} units
            </h3>
            <p class="text-xs text-emerald-700 font-semibold mt-1">
                Est. ₱{{ number_format($totalExpectedRevenue, 2) }} revenue
            </p>
        </div>
        <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
            <i class="bi bi-graph-up-arrow text-lg"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 flex items-start justify-between gap-3">
        <div class="min-w-0">
            <span class="text-xs font-semibold text-slate-500 block">Peak Season &amp; Trend ({{ $selectedPeriodLabel }})</span>
            @php
                $periodPeakMonth = $yearlyChartData['peak_month_name'] ?? ($analytics['peak_seasonal_month']['full_name'] ?? null);
                $periodTrend = $yearlyChartData['trend_direction'] ?? ($analytics['trend_direction'] ?? 'insufficient');
            @endphp
            @if($periodPeakMonth)
                <h3 class="text-base font-extrabold text-slate-900 mt-1 truncate">
                    {{ $periodPeakMonth }}
                </h3>
                <p class="text-xs text-slate-500 mt-1">
                    @if($periodTrend === 'upward')
                        <span class="font-semibold text-emerald-700">Growing demand</span>
                    @elseif($periodTrend === 'downward')
                        <span class="font-semibold text-rose-600">Slowing demand</span>
                    @elseif($periodTrend === 'stable')
                        <span class="font-semibold text-sky-700">Steady demand</span>
                    @else
                        <span>Needs more sales history</span>
                    @endif
                </p>
            @else
                <h3 class="text-sm font-bold text-slate-400 mt-1">No sales history yet</h3>
            @endif
        </div>
        <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
            <i class="bi bi-calendar-check-fill text-lg"></i>
        </div>
    </div>
</div>

<!-- Product Demand Forecast Table (Highest to Lowest) -->
<div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div>
            <h3 class="text-sm font-bold text-slate-900">Product Demand Forecast ({{ $targetMonthLabel }})</h3>
            <p class="text-xs text-slate-500 mt-0.5">
                Sorted highest to lowest by {{ $sortBy === 'sales' ? ($lastMonthStats['reference_label'] ?? 'recent') . ' sales' : 'projected demand' }}.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <!-- Sort Selector -->
            <div class="flex items-center gap-1.5 text-xs text-slate-600">
                <span class="font-semibold">Sort:</span>
                <select onchange="window.location.href = updateQueryStringParameter(window.location.href, 'sort', this.value)"
                    class="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs font-semibold text-slate-800 focus:outline-none focus:border-sky-500 cursor-pointer">
                    <option value="demand" {{ $sortBy === 'demand' ? 'selected' : '' }}>Highest Demand</option>
                    <option value="sales" {{ $sortBy === 'sales' ? 'selected' : '' }}>Highest Sales</option>
                </select>
            </div>

            <!-- Month Selector (Scoped to Selected Year) -->
            <div class="flex items-center gap-1.5 text-xs text-slate-600">
                <span class="font-semibold">Month:</span>
                <select onchange="window.location.href = updateQueryStringParameter(window.location.href, 'target_month', this.value)"
                    class="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs font-bold text-indigo-700 focus:outline-none focus:border-indigo-500 cursor-pointer">
                    @for($m = 1; $m <= 12; $m++)
                        @php
                            $optVal = sprintf('%04d-%02d', $selectedYear, $m);
                            $optLabel = \Carbon\Carbon::createFromFormat('Y-m', $optVal)->format('F Y');
                        @endphp
                        <option value="{{ $optVal }}" {{ $targetMonth === $optVal ? 'selected' : '' }}>
                            {{ $optLabel }}
                        </option>
                    @endfor
                </select>
            </div>

            <!-- Rows per page -->
            <div class="flex items-center gap-1.5 text-xs text-slate-600">
                <span class="font-semibold">Rows:</span>
                <select onchange="window.location.href = updateQueryStringParameter(window.location.href, 'per_page', this.value)"
                    class="bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs font-semibold text-slate-800 focus:outline-none focus:border-sky-500 cursor-pointer">
                    <option value="5" {{ request('per_page', session('per_page_forecast', 10)) == 5 ? 'selected' : '' }}>5</option>
                    <option value="10" {{ request('per_page', session('per_page_forecast', 10)) == 10 ? 'selected' : '' }}>10</option>
                    <option value="20" {{ request('per_page', session('per_page_forecast', 10)) == 20 ? 'selected' : '' }}>20</option>
                    <option value="50" {{ request('per_page', session('per_page_forecast', 10)) == 50 ? 'selected' : '' }}>50</option>
                    <option value="100" {{ request('per_page', session('per_page_forecast', 10)) == 100 ? 'selected' : '' }}>100</option>
                </select>
            </div>

            <!-- Refresh All Button -->
            <form action="{{ route('admin.forecast.generateAll') }}" method="POST"
                  data-confirm-message="Refresh demand forecasts for all active products for {{ $targetMonthLabel }}?">
                @csrf
                <input type="hidden" name="target_month" value="{{ $targetMonth }}">
                <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-indigo-200 text-indigo-700 bg-indigo-50 hover:bg-indigo-100 transition font-bold text-xs cursor-pointer">
                    <i class="bi bi-arrow-repeat"></i>
                    <span>Refresh All</span>
                </button>
            </form>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-[680px] w-full text-left border-collapse">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-100 text-xs font-bold text-slate-500">
                    <th class="py-3.5 px-5 w-16">#</th>
                    <th class="py-3.5 px-5">Product</th>
                    <th class="py-3.5 px-5 text-right">{{ $lastMonthStats['reference_label'] ?? 'Last Month' }} Sales</th>
                    <th class="py-3.5 px-5 text-right">Forecast ({{ $targetMonth }})</th>
                    <th class="py-3.5 px-5 text-right">Expected Revenue</th>
                    <th class="py-3.5 px-5 text-center">Demand Level</th>
                    <th class="py-3.5 px-5 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white text-xs text-slate-700">
                @forelse($products as $idx => $product)
                @php
                    $rank = ($products->firstItem() ?? 1) + $idx;
                    $forecast = $product->forecasts->where('forecast_month', $targetMonth)->first();
                    $predictedSales = $forecast ? (float) $forecast->predicted_sales : null;
                    $expectedRevenue = $predictedSales !== null ? round($predictedSales * (float) $product->price, 2) : null;
                    $lastMonthItem = $lastMonthStats['products'][$product->id] ?? null;
                    $isTopLastMonth = $lastMonthItem && $lastMonthItem['rank'] === 1 && $lastMonthItem['qty'] > 0;

                    if ($predictedSales === null || $predictedSales <= 0) {
                        $demandTier = 'low';
                    } elseif ($avgPredictedDemand > 0 && $predictedSales >= ($avgPredictedDemand * 1.15)) {
                        $demandTier = 'high';
                    } elseif ($avgPredictedDemand > 0 && $predictedSales >= ($avgPredictedDemand * 0.5)) {
                        $demandTier = 'moderate';
                    } else {
                        $demandTier = 'low';
                    }
                @endphp
                <tr class="hover:bg-slate-50/60 transition-colors {{ ($selectedProduct && $selectedProduct->id === $product->id) ? 'bg-sky-50/50' : '' }}">
                    <td class="py-3.5 px-5 font-bold {{ $rank <= 3 ? 'text-indigo-700' : 'text-slate-400' }}">
                        #{{ $rank }}
                    </td>
                    <td class="py-3.5 px-5">
                        <a href="{{ route('admin.forecast.index', array_merge(request()->query(), ['period' => $selectedPeriodValue, 'product_filter' => $product->id])) }}"
                           class="font-bold text-slate-900 hover:text-indigo-700 transition inline-flex items-center gap-1.5"
                           title="View graph for this product">
                            <span>{{ $product->product_name }} ({{ $product->size }})</span>
                        </a>
                        @if($product->flavor && !str_contains(strtolower($product->product_name), strtolower($product->flavor)))
                            <span class="block text-[11px] text-slate-500">{{ $product->flavor }}</span>
                        @endif
                        @if($isTopLastMonth)
                            <span class="ml-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                Top Seller
                            </span>
                        @endif
                    </td>
                    <td class="py-3.5 px-5 text-right">
                        @if($lastMonthItem && $lastMonthItem['qty'] > 0)
                            <span class="font-bold text-slate-900 block">{{ number_format($lastMonthItem['qty']) }} units</span>
                            <span class="text-[11px] text-slate-500">₱{{ number_format($lastMonthItem['revenue'], 2) }}</span>
                        @else
                            <span class="text-slate-400">0 units</span>
                        @endif
                    </td>
                    <td class="py-3.5 px-5 text-right">
                        @if($forecast)
                            <span class="text-sm font-extrabold text-indigo-700">{{ round($predictedSales, 1) }} units</span>
                        @else
                            <span class="text-slate-400">Not generated</span>
                        @endif
                    </td>
                    <td class="py-3.5 px-5 text-right font-bold">
                        @if($expectedRevenue !== null)
                            <span class="text-emerald-700">₱{{ number_format($expectedRevenue, 2) }}</span>
                        @else
                            <span class="text-slate-300">—</span>
                        @endif
                    </td>
                    <td class="py-3.5 px-5 text-center">
                        @if($demandTier === 'high')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                High Demand
                            </span>
                        @elseif($demandTier === 'moderate')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-sky-50 text-sky-700 border border-sky-200">
                                Moderate
                            </span>
                        @else
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                Low Demand
                            </span>
                        @endif
                    </td>
                    <td class="py-3.5 px-5 text-right">
                        <form action="{{ route('admin.forecast.generate') }}" method="POST" class="inline">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $product->id }}">
                            <input type="hidden" name="target_month" value="{{ $targetMonth }}">
                            <button type="submit" class="inline-flex items-center gap-1 py-1.5 px-3 rounded-xl border border-slate-200 text-slate-700 bg-white hover:bg-slate-50 transition font-semibold text-xs cursor-pointer">
                                <i class="bi bi-arrow-repeat text-slate-400"></i>
                                <span>{{ $forecast ? 'Refresh' : 'Run' }}</span>
                            </button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="py-12 text-center text-slate-500">No products available for forecasting.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($products->hasPages())
    <div class="px-5 py-4 border-t border-slate-100 bg-slate-50/50">
        {{ $products->links() }}
    </div>
    @endif
</div>
@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const chartData = {!! json_encode($yearlyChartData) !!};
        if (!chartData) return;

        // 1. Left Chart: Smooth Line Chart strictly matching Selected Period ({basis_year} Sales vs {year} Forecast)
        const lineCtx = document.getElementById('yearlyForecastChart');
        if (lineCtx) {
            const lineDatasets = [];

            if (chartData.has_comparison_data) {
                lineDatasets.push({
                    label: `${chartData.basis_year} Sales (Units)`,
                    data: chartData.comparison_quantities,
                    borderColor: '#0284c7',
                    backgroundColor: 'rgba(2, 132, 199, 0.10)',
                    borderWidth: 2.5,
                    tension: 0.35,
                    fill: false,
                    pointRadius: 3.5,
                    pointHoverRadius: 5,
                    pointBackgroundColor: '#0284c7'
                });
            }

            if (chartData.has_forecast_data) {
                lineDatasets.push({
                    label: `${chartData.year} Forecast (Units)`,
                    data: chartData.forecast_quantities,
                    borderColor: '#4f46e5',
                    backgroundColor: 'rgba(79, 70, 229, 0.10)',
                    borderWidth: 2.5,
                    tension: 0.35,
                    fill: !chartData.has_comparison_data,
                    pointRadius: 3.5,
                    pointHoverRadius: 5,
                    pointBackgroundColor: '#4f46e5'
                });
            }

            new Chart(lineCtx, {
                type: 'line',
                data: {
                    labels: chartData.labels,
                    datasets: lineDatasets
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top',
                            labels: {
                                boxWidth: 10,
                                usePointStyle: true,
                                font: { size: 11, weight: 'bold' }
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return ' ' + context.dataset.label + ': ' + Number(context.raw).toLocaleString() + ' units';
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: { color: '#f1f5f9' },
                            ticks: { precision: 0, font: { size: 10 } }
                        },
                        x: {
                            grid: { display: false },
                            ticks: { font: { size: 10 } }
                        }
                    }
                }
            });
        }

        // 2. Right Chart: Seasonal Demand Pattern Bar Chart (Amber High Season / Indigo Normal)
        const barCtx = document.getElementById('seasonalDemandChart');
        if (barCtx) {
            const barColors = chartData.bar_quantities.map((qty, idx) => {
                if (chartData.bar_high_flags[idx]) return '#f59e0b';
                if (Number(qty) > 0) return '#6366f1';
                return '#e2e8f0';
            });

            new Chart(barCtx, {
                type: 'bar',
                data: {
                    labels: chartData.labels,
                    datasets: [{
                        label: `${chartData.year} ${chartData.bar_source_label} (Units)`,
                        data: chartData.bar_quantities,
                        backgroundColor: barColors,
                        borderRadius: 6,
                        barThickness: 18
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const isHigh = chartData.bar_high_flags[context.dataIndex];
                                    return ' ' + Number(context.raw).toLocaleString() + ' units' + (isHigh ? ' (High Season)' : '');
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: { color: '#f1f5f9' },
                            ticks: { precision: 0, font: { size: 10 } }
                        },
                        x: {
                            grid: { display: false },
                            ticks: { font: { size: 10 } }
                        }
                    }
                }
            });
        }
    });
</script>
@endsection
