<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Forecast;
use App\Models\AuditLog;
use App\Services\ForecastService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Carbon\Carbon;

class ForecastController extends Controller
{
    public function index(Request $request)
    {
        $perPage = max(1, (int) $request->input('per_page', session('per_page_forecast', 10)));
        session(['per_page_forecast' => $perPage]);

        $sortBy = in_array($request->input('sort'), ['demand', 'sales'], true)
            ? $request->input('sort')
            : 'demand';

        $selectedProductId = $request->filled('product_filter') ? (int) $request->input('product_filter') : null;
        $selectedProduct = $selectedProductId ? Product::find($selectedProductId) : null;

        $allProducts = Product::where('status', 'active')->orderBy('product_name')->get();

        // Rolling baseline window & historical analytics
        $rollingWindow = ForecastService::getRollingWindow();
        $analytics = ForecastService::getHistoricalAnalytics($selectedProduct?->id);

        // Build valid forecasting periods from business launch year (2025) up to currentYear -> currentYear+1.
        // In 2026: only 2025–2026 and 2026–2027 (Current). Never pre-2025 ranges or 2027–2028 until 2027 arrives.
        $nowManila = Carbon::now('Asia/Manila');
        $currentYear = (int) $nowManila->year;
        $earliestBasisYear = ForecastService::BUSINESS_START_YEAR;

        $availablePeriods = [];
        for ($basis = $earliestBasisYear; $basis <= $currentYear; $basis++) {
            $target = $basis + 1;
            $availablePeriods[] = [
                'value' => "{$basis}-{$target}",
                'label' => "{$basis}–{$target}",
                'basis_year' => $basis,
                'target_year' => $target,
                'is_current' => $basis === $currentYear,
            ];
        }

        // Resolve selected period from ?period=YYYY-YYYY (or legacy ?year=YYYY / ?target_month=YYYY-MM).
        // Reject malformed/duplicate ranges (e.g. 2025-2025) and clamp strictly to [2025, currentYear].
        $requestedPeriod = (string) $request->input('period', '');
        $requestedMonthParam = (string) $request->input('target_month', '');
        $selectedMonthNum = 1;
        if (preg_match('/^(\d{4})-(\d{2})$/', $requestedMonthParam, $monthMatches)) {
            $selectedMonthNum = max(1, min(12, (int) $monthMatches[2]));
        }

        if (preg_match('/^(\d{4})-(\d{4})$/', $requestedPeriod, $periodMatches)) {
            $parsedBasis = (int) $periodMatches[1];
            $parsedTarget = (int) $periodMatches[2];
            $selectedBasisYear = ($parsedTarget === $parsedBasis + 1) ? $parsedBasis : $currentYear;
        } elseif ($request->filled('year') && is_numeric($request->input('year'))) {
            $selectedBasisYear = (int) $request->input('year');
        } elseif (preg_match('/^(\d{4})-(\d{2})$/', $requestedMonthParam, $monthMatches)) {
            $selectedBasisYear = ((int) $monthMatches[1]) - 1;
        } else {
            $selectedBasisYear = $currentYear;
        }

        if ($selectedBasisYear > $currentYear || $selectedBasisYear < $earliestBasisYear) {
            $selectedBasisYear = $currentYear;
        }

        $selectedYear = $selectedBasisYear + 1; // Forecast target year (e.g., 2027 for 2026-2027)
        $selectedPeriodValue = "{$selectedBasisYear}-{$selectedYear}";
        $selectedPeriodLabel = "{$selectedBasisYear}–{$selectedYear}";

        $targetMonth = sprintf('%04d-%02d', $selectedYear, $selectedMonthNum);
        $targetMonthLabel = Carbon::createFromFormat('Y-m', $targetMonth)->format('F Y');

        // Last Month Product Sales Stats (drives next-month momentum predictions)
        $lastMonthStats = ForecastService::getLastMonthProductStats($targetMonth);

        // Auto-generate forecasts for targetMonth if historical sales exist and any active product lacks a forecast
        if ($analytics['has_data']) {
            $missingForecastCount = Product::where('status', 'active')
                ->whereDoesntHave('forecasts', function ($q) use ($targetMonth) {
                    $q->where('forecast_month', $targetMonth);
                })
                ->count();

            if ($missingForecastCount > 0) {
                ForecastService::generateAllProducts($targetMonth, $selectedBasisYear);
            }
        }

        // Period-specific 12-month chart data (basisYear actuals vs forecastYear demand)
        $yearlyChartData = ForecastService::getYearlyForecastChartData(
            $selectedYear,
            $analytics,
            $selectedProduct?->id,
            $selectedBasisYear
        );

        // Load all products with their target-month forecast and sort strictly highest -> lowest
        $allRankedProducts = Product::with(['forecasts' => function ($q) use ($targetMonth) {
            $q->where('forecast_month', $targetMonth);
        }])->get();

        $sortedProducts = $allRankedProducts->sort(function (Product $a, Product $b) use ($lastMonthStats, $sortBy) {
            $predA = (float) ($a->forecasts->first()?->predicted_sales ?? -1);
            $predB = (float) ($b->forecasts->first()?->predicted_sales ?? -1);
            $salesA = (int) ($lastMonthStats['products'][$a->id]['qty'] ?? 0);
            $salesB = (int) ($lastMonthStats['products'][$b->id]['qty'] ?? 0);

            if ($sortBy === 'sales') {
                if ($salesB !== $salesA) {
                    return $salesB <=> $salesA;
                }
                if ($predB !== $predA) {
                    return $predB <=> $predA;
                }
            } else {
                if ($predB !== $predA) {
                    return $predB <=> $predA;
                }
                if ($salesB !== $salesA) {
                    return $salesB <=> $salesA;
                }
            }

            return strcasecmp((string) $a->product_name, (string) $b->product_name);
        })->values();

        // Paginate the sorted collection while preserving query parameters
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $products = new LengthAwarePaginator(
            $sortedProducts->forPage($currentPage, $perPage)->values(),
            $sortedProducts->count(),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        // Essential forecast summary metrics across all active products for targetMonth
        $totalPredictedUnits = 0;
        $totalExpectedRevenue = 0.0;
        $positivePredictions = [];
        $topForecastProduct = null;

        foreach ($sortedProducts as $prod) {
            $fc = $prod->forecasts->first();
            if ($fc) {
                $pred = (float) $fc->predicted_sales;
                $rev = round($pred * (float) $prod->price, 2);
                $totalPredictedUnits += (int) round($pred);
                $totalExpectedRevenue += $rev;

                if ($pred > 0) {
                    $positivePredictions[] = $pred;
                }

                if (!$topForecastProduct || $pred > $topForecastProduct['predicted_sales']) {
                    $topForecastProduct = [
                        'id' => $prod->id,
                        'name' => $prod->product_name,
                        'size' => $prod->size,
                        'predicted_sales' => $pred,
                        'expected_revenue' => $rev,
                    ];
                }
            }
        }

        $avgPredictedDemand = count($positivePredictions) > 0
            ? round(array_sum($positivePredictions) / count($positivePredictions), 2)
            : 0.0;

        return view('admin.forecast.index', compact(
            'products',
            'allProducts',
            'selectedProduct',
            'selectedBasisYear',
            'selectedYear',
            'selectedPeriodValue',
            'selectedPeriodLabel',
            'availablePeriods',
            'yearlyChartData',
            'targetMonth',
            'targetMonthLabel',
            'rollingWindow',
            'analytics',
            'lastMonthStats',
            'topForecastProduct',
            'totalPredictedUnits',
            'totalExpectedRevenue',
            'avgPredictedDemand',
            'sortBy'
        ));
    }

    public function generate(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
        ]);

        $productId = $request->product_id;
        $product = Product::findOrFail($productId);
        $nowManila = Carbon::now('Asia/Manila');
        $currentYear = (int) $nowManila->year;
        $minForecastYear = ForecastService::BUSINESS_START_YEAR + 1;
        $maxForecastYear = $currentYear + 1;
        $targetMonth = $request->input('target_month') ?: sprintf('%04d-01', $maxForecastYear);
        if (preg_match('/^(\d{4})-(\d{2})$/', $targetMonth, $m)) {
            $reqYr = (int) $m[1];
            $reqMo = max(1, min(12, (int) $m[2]));
            $clampedYr = max($minForecastYear, min($maxForecastYear, $reqYr));
            $targetMonth = sprintf('%04d-%02d', $clampedYr, $reqMo);
        } else {
            $targetMonth = sprintf('%04d-01', $maxForecastYear);
        }
        $forecastYear = (int) substr($targetMonth, 0, 4);
        $basisYear = $forecastYear - 1;
        $periodParam = "{$basisYear}-{$forecastYear}";
        $targetMonthLabel = Carbon::createFromFormat('Y-m', $targetMonth)->format('F Y');

        try {
            // Predict demand based on basisYear sales
            $predictedQty = ForecastService::predictProductDemand($productId, $targetMonth, $basisYear);

            // Save in database
            Forecast::updateOrCreate(
                [
                    'product_id' => $productId,
                    'forecast_month' => $targetMonth,
                ],
                [
                    'predicted_sales' => $predictedQty,
                ]
            );

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'FORECAST_GENERATED',
                'details' => "Generated demand forecast for {$product->product_name} (Period: {$periodParam}, Month: {$targetMonth}, Predicted Sales: {$predictedQty} units)",
                'ip_address' => $request->ip(),
            ]);

            return redirect()->route('admin.forecast.index', [
                'period' => $periodParam,
                'target_month' => $targetMonth,
            ])->with('success', "Forecasting generated successfully for {$product->product_name} in {$targetMonthLabel}. Predicted Demand: " . round($predictedQty, 1) . " units.");

        } catch (\Exception $e) {
            return redirect()->route('admin.forecast.index', [
                'period' => $periodParam,
                'target_month' => $targetMonth,
            ])->with('error', "Forecasting calculation failed: " . $e->getMessage());
        }
    }

    /**
     * Bulk-generate forecasts for all active products at once.
     */
    public function generateAll(Request $request)
    {
        $nowManila = Carbon::now('Asia/Manila');
        $currentYear = (int) $nowManila->year;
        $minForecastYear = ForecastService::BUSINESS_START_YEAR + 1;
        $maxForecastYear = $currentYear + 1;
        $targetMonth = $request->input('target_month') ?: sprintf('%04d-01', $maxForecastYear);
        if (preg_match('/^(\d{4})-(\d{2})$/', $targetMonth, $m)) {
            $reqYr = (int) $m[1];
            $reqMo = max(1, min(12, (int) $m[2]));
            $clampedYr = max($minForecastYear, min($maxForecastYear, $reqYr));
            $targetMonth = sprintf('%04d-%02d', $clampedYr, $reqMo);
        } else {
            $targetMonth = sprintf('%04d-01', $maxForecastYear);
        }
        $forecastYear = (int) substr($targetMonth, 0, 4);
        $basisYear = $forecastYear - 1;
        $periodParam = "{$basisYear}-{$forecastYear}";
        $targetMonthLabel = Carbon::createFromFormat('Y-m', $targetMonth)->format('F Y');

        try {
            $count = ForecastService::generateAllProducts($targetMonth, $basisYear);

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'FORECAST_BULK_GENERATED',
                'details' => "Bulk-generated demand forecasts for {$count} active product(s) (Period: {$periodParam}, Month: {$targetMonth})",
                'ip_address' => $request->ip(),
            ]);

            return redirect()->route('admin.forecast.index', [
                'period' => $periodParam,
                'target_month' => $targetMonth,
            ])->with('success', "Demand forecasts refreshed for {$count} product(s) in {$targetMonthLabel}.");

        } catch (\Exception $e) {
            return redirect()->route('admin.forecast.index', [
                'period' => $periodParam,
                'target_month' => $targetMonth,
            ])->with('error', "Bulk forecast generation failed: " . $e->getMessage());
        }
    }
}
