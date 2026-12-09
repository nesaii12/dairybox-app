<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Forecast;
use App\Models\OrderRescheduleRequest;
use App\Models\Product;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\RiderRemittance;
use App\Models\User;
use App\Models\Sale;
use App\Services\ForecastService;
use App\Services\InventoryService;
use App\Services\RiderCommissionService;
use App\Services\SettingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        // 1. KPI Counts
        $totalSales = Sale::sum('total_amount');
        $totalOrders = Order::count();
        $totalCustomers = User::where('role', 'customer')->count();
        $totalProducts = Product::count();
        
        $lowStockAlerts = Product::where('status', 'active')
            ->where('stock', '<', 10)
            ->count();

        $upcomingExpiryBatches = InventoryService::getUpcomingExpiryBatches();
        $nearExpirationAlerts = $upcomingExpiryBatches->pluck('product_id')->unique()->count();
        $nearestExpiryBatch = $upcomingExpiryBatches->first();

        // 2. Recent Orders
        $recentOrders = Order::with('customer')
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();

        // 3. Chart 1: Monthly Revenue (most recent 6 recorded months, ordered chronologically)
        $rawSales = DB::table('sales')
            ->select('sales_date', 'total_amount')
            ->orderBy('sales_date', 'asc')
            ->get();

        $salesData = $rawSales->groupBy(function ($item) {
            return Carbon::parse($item->sales_date)->format('Y-m');
        })->map(function ($group, $key) {
            return [
                'sort_key' => $key,
                'month_label' => Carbon::parse($group->first()->sales_date)->format('M Y'),
                'total_sales' => (float) $group->sum('total_amount'),
            ];
        })->sortByDesc('sort_key')->take(6)->sortBy('sort_key')->values();

        $salesLabels = $salesData->pluck('month_label')->toArray();
        $salesValues = $salesData->pluck('total_sales')->toArray();
        $recentSixMonthsRevenue = (float) $salesData->sum('total_sales');
        $salesPeriodLabel = count($salesLabels) >= 2
            ? ($salesLabels[0] . ' – ' . $salesLabels[count($salesLabels) - 1])
            : ($salesLabels[0] ?? null);

        // 4. Top Selling Products (Top 5 by delivered units sold)
        $topProductsRaw = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->select(
                'products.product_name',
                'products.size',
                DB::raw('SUM(order_items.quantity) as total_qty'),
                DB::raw('SUM(order_items.subtotal) as total_revenue')
            )
            ->whereIn('orders.order_status', ['Delivered', 'Delivered - Pending Remittance', 'Paid & Remitted'])
            ->groupBy('products.product_name', 'products.size')
            ->orderByDesc('total_qty')
            ->take(5)
            ->get();

        $maxTopProductQty = max(1, (int) ($topProductsRaw->first()->total_qty ?? 0));
        $topProducts = $topProductsRaw->map(function ($p) use ($maxTopProductQty) {
            $qty = (int) $p->total_qty;
            return [
                'name' => $p->product_name,
                'size' => $p->size,
                'total_qty' => $qty,
                'total_revenue' => (float) $p->total_revenue,
                'percent' => (int) round(($qty / $maxTopProductQty) * 100),
            ];
        })->values();

        $productLabels = $topProducts->map(fn ($p) => "{$p['name']} ({$p['size']})")->toArray();
        $productValues = $topProducts->pluck('total_qty')->toArray();

        // 5. Forecast Summary for Dashboard Widget (Rolling Year-over-Year Baseline)
        $rollingWindow = ForecastService::getRollingWindow();
        $targetMonth = $rollingWindow['target_year'] . '-01';
        $targetMonthLabel = Carbon::createFromFormat('Y-m', $targetMonth)->format('F Y');

        // Automatically ensure forecasts exist for the target forecast month
        $existingForecastsCount = Forecast::where('forecast_month', $targetMonth)->count();
        if ($existingForecastsCount === 0) {
            ForecastService::generateAllProducts($targetMonth);
        }

        // Load all active products with their latest forecast for target month
        $forecastSummary = Product::where('status', 'active')
            ->with(['category', 'forecasts' => function ($q) use ($targetMonth) {
                $q->where('forecast_month', $targetMonth);
            }])
            ->get()
            ->map(function ($product) use ($targetMonth) {
                $forecast = $product->forecasts->first();
                $predictedSales = $forecast ? (float) $forecast->predicted_sales : null;
                $expectedRevenue = $predictedSales !== null ? round($predictedSales * (float) $product->price, 2) : null;
                $recommendedRestock = $predictedSales !== null
                    ? ForecastService::recommendedRestock($predictedSales, $product->stock)
                    : null;
                $stockoutRisk = $predictedSales !== null
                    ? ForecastService::stockoutRisk($predictedSales, $product->stock)
                    : 'unknown';

                return [
                    'id'                => $product->id,
                    'name'              => $product->product_name . ' (' . $product->size . ')',
                    'category'          => $product->category?->category_name ?? '—',
                    'current_stock'     => $product->stock,
                    'price'             => (float) $product->price,
                    'predicted_sales'   => $predictedSales,
                    'expected_revenue'  => $expectedRevenue,
                    'recommended_restock' => $recommendedRestock,
                    'stockout_risk'     => $stockoutRisk,
                    'forecast_updated'  => $forecast?->updated_at,
                ];
            });

        // Count products with forecasts generated
        $forecastedCount = $forecastSummary->whereNotNull('predicted_sales')->count();

        // Products at critical/low stockout risk (sorted by severity)
        $stockoutRiskProducts = $forecastSummary
            ->whereIn('stockout_risk', ['critical', 'low'])
            ->sortByDesc(fn($p) => $p['stockout_risk'] === 'critical' ? 2 : 1)
            ->take(5)
            ->values();

        // Top 5 predicted demand products (highest predicted_sales)
        $topDemandProducts = $forecastSummary
            ->whereNotNull('predicted_sales')
            ->sortByDesc('predicted_sales')
            ->take(5)
            ->values();

        // Total expected revenue from forecasts
        $totalForecastRevenue = $forecastSummary->sum('expected_revenue');

        // Active catalog products & registered customers for Walk-in Sales form
        $activeProducts = Product::where('status', 'active')
            ->with('category')
            ->orderBy('product_name')
            ->get()
            ->map(function ($product) {
                $sizesWithPrices = [];
                foreach ($product->available_sizes as $size) {
                    $sizesWithPrices[] = [
                        'size' => $size,
                        'price' => (float) $product->getPriceForSize($size),
                        'formatted_price' => '₱' . number_format($product->getPriceForSize($size), 2),
                    ];
                }

                return [
                    'id' => $product->id,
                    'product_name' => $product->product_name,
                    'category_name' => $product->category?->category_name ?? '',
                    'milk_type' => $product->milk_type ?? 'Cow',
                    'size' => $product->size ?? 'Medium',
                    'base_price' => (float) $product->price,
                    'stock' => InventoryService::getAvailableStock($product),
                    'physical_stock' => (int) $product->stock,
                    'reserved_stock' => (int) ($product->reserved_stock ?? 0),
                    'sizes' => $sizesWithPrices,
                    'sizes_summary' => implode(' | ', array_map(fn($sp) => "{$sp['size']}: {$sp['formatted_price']}", $sizesWithPrices)),
                ];
            });

        $customers = User::where('role', 'customer')
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        // Upcoming / Active Reservations, Pending Confirmations & Restock Warnings overview for Dashboard
        try {
            $pendingReservations = Reservation::with('product')
                ->where('status', Reservation::STATUS_PENDING)
                ->latest('id')
                ->take(10)
                ->get();
            $upcomingReservations = Reservation::with('product')
                ->whereIn('status', [
                    Reservation::STATUS_PENDING,
                    Reservation::STATUS_CONFIRMED,
                    Reservation::STATUS_READY,
                ])
                ->orderByRaw("CASE WHEN status = 'Pending' THEN 0 ELSE 1 END ASC")
                ->orderBy('pickup_date', 'asc')
                ->take(5)
                ->get();
            $reservationsNeedingRestock = Reservation::with('product')
                ->whereIn('status', [
                    Reservation::STATUS_PENDING,
                    Reservation::STATUS_CONFIRMED,
                    Reservation::STATUS_READY,
                ])
                ->orderBy('pickup_date', 'asc')
                ->get()
                ->map(function (Reservation $res) {
                    $restockItems = $res->restockItems();
                    return !empty($restockItems) ? [
                        'reservation' => $res,
                        'items' => $restockItems,
                    ] : null;
                })
                ->filter()
                ->values();
            $totalReservedUnits = (int) Reservation::whereIn('status', Reservation::ALLOCATED_STATUSES)
                ->sum('allocated_quantity');
        } catch (\Throwable $e) {
            $pendingReservations = collect();
            $upcomingReservations = collect();
            $reservationsNeedingRestock = collect();
            $totalReservedUnits = 0;
        }

        // Daily Rider Commissions
        $riderCommissions = RiderCommissionService::getAllRidersDailySummary($request->query('commission_date'));

        // Pending Customer Order Reschedule Requests
        $pendingRescheduleRequests = Schema::hasTable('order_reschedule_requests')
            ? OrderRescheduleRequest::with(['order.rider', 'customer'])
                ->where('status', OrderRescheduleRequest::STATUS_PENDING)
                ->latest('id')
                ->take(10)
                ->get()
            : collect();

        // Recent Rider Remittances (automatically confirmed on rider submission)
        $pendingRemittances = Schema::hasTable('rider_remittances')
            ? RiderRemittance::with(['rider', 'orders.customer', 'orders.reservation'])
                ->where('status', 'confirmed')
                ->latest('id')
                ->take(10)
                ->get()
            : collect();

        // Owner GCash QR Code Management
        $gcashQrPath = SettingService::get('gcash_qr_path');
        $hasActiveGcashQr = !empty($gcashQrPath) && Storage::disk('public')->exists($gcashQrPath);
        $gcashQr = [
            'path' => $hasActiveGcashQr ? $gcashQrPath : null,
            'url' => $hasActiveGcashQr
                ? asset('storage/' . $gcashQrPath) . '?v=' . Storage::disk('public')->lastModified($gcashQrPath)
                : null,
            'account_name' => SettingService::get('gcash_account_name'),
            'account_number' => SettingService::get('gcash_account_number'),
        ];

        return view('admin.dashboard', compact(
            'totalSales', 'totalOrders', 'totalCustomers', 'totalProducts',
            'lowStockAlerts', 'nearExpirationAlerts', 'upcomingExpiryBatches', 'nearestExpiryBatch', 'recentOrders',
            'salesLabels', 'salesValues', 'recentSixMonthsRevenue', 'salesPeriodLabel',
            'topProducts', 'productLabels', 'productValues',
            'targetMonth', 'targetMonthLabel', 'rollingWindow',
            'forecastedCount', 'forecastSummary',
            'stockoutRiskProducts', 'topDemandProducts', 'totalForecastRevenue',
            'activeProducts', 'customers',
            'pendingReservations', 'upcomingReservations', 'reservationsNeedingRestock', 'totalReservedUnits',
            'riderCommissions', 'pendingRescheduleRequests',
            'pendingRemittances', 'gcashQr'
        ));
    }

    /**
     * Simple Admin Rider Commissions overview showing per-rider totals and per-order commissions
     * across both Online Payment and Cash on Delivery orders.
     */
    public function commissions(Request $request)
    {
        $selectedDate = $request->filled('date') ? (string) $request->input('date') : null;
        $selectedRiderId = $request->filled('rider_id') ? (int) $request->input('rider_id') : null;
        $selectedPayment = in_array($request->input('payment'), ['online', 'cod'], true)
            ? (string) $request->input('payment')
            : null;

        $report = RiderCommissionService::getAdminCommissionReport(
            $selectedDate,
            $selectedRiderId,
            $selectedPayment
        );

        return view('admin.commissions.index', compact(
            'report',
            'selectedDate',
            'selectedRiderId',
            'selectedPayment'
        ));
    }

    /**
     * Save adjustable order-value rider commission tiers from the Admin Dashboard.
     */
    public function updateCommissionRates(Request $request)
    {
        $redirectParams = $request->filled('commission_date')
            ? ['commission_date' => $request->input('commission_date')]
            : [];

        if ($request->boolean('reset_defaults')) {
            RiderCommissionService::saveTiers(
                RiderCommissionService::defaultTiers(),
                auth()->id(),
                $request->ip()
            );

            return redirect()->route('admin.dashboard', $redirectParams)
                ->with('success', 'Rider commission rates reset to default tiers.');
        }

        $validated = $request->validate([
            'tiers' => ['required', 'array', 'min:1', 'max:10'],
            'tiers.*.min_amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'tiers.*.rate_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
        ], [
            'tiers.required' => 'Please define at least one commission tier.',
            'tiers.*.min_amount.required' => 'Each tier needs a minimum order amount.',
            'tiers.*.rate_percentage.required' => 'Each tier needs a commission percentage.',
            'tiers.*.rate_percentage.max' => 'Commission percentage cannot exceed 100%.',
        ]);

        RiderCommissionService::saveTiers(
            $validated['tiers'],
            auth()->id(),
            $request->ip()
        );

        return redirect()->route('admin.dashboard', $redirectParams)
            ->with('success', 'Rider commission rates updated successfully.');
    }
}

