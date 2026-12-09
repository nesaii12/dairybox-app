<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Inventory;
use App\Models\AuditLog;
use App\Services\InventoryService;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        $hasStockInDateCol = Inventory::hasStockInDateColumn();

        // Get all active products with their active FIFO batches for the Stock Management form
        $productsForForm = Product::where('status', 'active')
            ->with(['category', 'inventories' => function ($query) use ($hasStockInDateCol) {
                $query->where('remaining_stock', '>', 0);
                if ($hasStockInDateCol) {
                    $query->orderByRaw('COALESCE(stock_in_date, DATE(created_at)) ASC');
                }
                $query->orderBy('created_at', 'asc')->orderBy('id', 'asc');
            }])
            ->get();

        $perPage = $request->input('per_page', session('per_page_inventory', 10));
        session(['per_page_inventory' => $perPage]);

        $filter = $request->input('filter', 'all');

        $today        = now('Asia/Manila')->toDateString();
        $sevenDaysOut = now('Asia/Manila')->addDays(7)->toDateString();
        $recentCutoff = now()->subDay();

        // Build product query filtered by inventory batch criteria
        $productQuery = Product::with(['category', 'inventories' => function ($query) use ($hasStockInDateCol) {
            if ($hasStockInDateCol) {
                $query->orderByRaw('COALESCE(stock_in_date, DATE(created_at)) ASC');
            }
            $query->orderBy('created_at', 'asc')->orderBy('id', 'asc');
        }]);

        $upcomingExpiryBatches = null;

        if ($filter === 'near_expiry') {
            $allUpcomingBatches = InventoryService::getUpcomingExpiryBatches();
            $currentPage = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();
            $perPageInt = max(1, (int) $perPage);
            $upcomingExpiryBatches = new \Illuminate\Pagination\LengthAwarePaginator(
                $allUpcomingBatches->forPage($currentPage, $perPageInt)->values(),
                $allUpcomingBatches->count(),
                $perPageInt,
                $currentPage,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            );
            $products = new \Illuminate\Pagination\LengthAwarePaginator(
                collect(),
                0,
                $perPageInt,
                1,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            );
        } elseif ($filter === 'expired') {
            // Products with at least one active batch already past its expiration date
            $productQuery->where('stock', '>', 0)
                ->whereHas('inventories', function ($q) use ($today) {
                    $q->where('remaining_stock', '>', 0)
                      ->whereNotNull('expiration_date')
                      ->whereDate('expiration_date', '<', $today);
                })
                ->orderBy('expiration_date', 'asc')
                ->orderBy('created_at', 'desc');

        } elseif ($filter === 'new_stock') {
            // Only products with genuinely recent stock-in batches (last 24 hours)
            // that are not cancelled-delivery returns and not already near-expiry or expired
            $productQuery->where('stock', '>', 0)
                ->whereHas('inventories', function ($q) use ($recentCutoff, $sevenDaysOut) {
                    $q->where('remaining_stock', '>', 0)
                      ->where('stock_in', '>', 0)
                      ->where('created_at', '>=', $recentCutoff)
                      ->where(function ($rq) {
                          $rq->whereNull('remarks')
                             ->orWhere('remarks', 'not like', 'Delivery Cancelled/Failed%');
                      })
                      ->where(function ($eq) use ($sevenDaysOut) {
                          $eq->whereNull('expiration_date')
                             ->orWhereDate('expiration_date', '>', $sevenDaysOut);
                      });
                })
                ->orderByDesc(
                    Inventory::select('created_at')
                        ->whereColumn('inventories.product_id', 'products.id')
                        ->where('remaining_stock', '>', 0)
                        ->where('stock_in', '>', 0)
                        ->where('created_at', '>=', $recentCutoff)
                        ->where(function ($rq) {
                            $rq->whereNull('remarks')
                               ->orWhere('remarks', 'not like', 'Delivery Cancelled/Failed%');
                        })
                        ->latest('created_at')
                        ->limit(1)
                )
                ->orderBy('products.created_at', 'desc');

        } else {
            // "All" filter — place 0 stock products in the first rows, then arrange by date manufactured
            $mfgDateExpr = "COALESCE((
                SELECT inventories.manufacturing_date
                FROM inventories
                WHERE inventories.product_id = products.id
                  AND inventories.remaining_stock > 0
                  AND inventories.manufacturing_date IS NOT NULL
                ORDER BY inventories.created_at ASC
                LIMIT 1
            ), products.manufacturing_date)";

            $productQuery
                ->orderByRaw("CASE WHEN products.stock <= 0 THEN 0 ELSE 1 END ASC")
                ->orderByRaw("CASE WHEN {$mfgDateExpr} IS NULL THEN 1 ELSE 0 END ASC")
                ->orderByRaw("{$mfgDateExpr} ASC")
                ->orderBy('products.expiration_date', 'asc')
                ->orderBy('products.id', 'asc');
        }

        if ($filter !== 'near_expiry') {
            $products = $productQuery->paginate($perPage)->withQueryString();
        }

        // Get recent inventory transaction history
        $recentTransactions = Inventory::with('product')
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->take(10)
            ->get();

        $suggestedBatchNumber = Inventory::generateNextBatchNumber($today);

        // Structured active batches map per product for live preview in the Stock Management form
        $productBatchesMap = $productsForForm->mapWithKeys(function ($product) {
            $active = $product->inventories
                ->where('remaining_stock', '>', 0)
                ->sortBy(fn ($b) => $b->fifoSortKey())
                ->values();

            $count = $active->count();

            return [
                $product->id => $active->map(function ($batch, $index) use ($count) {
                    $stockInDate = $batch->effectiveStockInDate();

                    return [
                        'id' => $batch->id,
                        'batch_number' => $batch->displayBatchNumber(),
                        'remaining_stock' => (int) $batch->remaining_stock,
                        'stock_in' => (int) $batch->stock_in,
                        'stock_in_date' => $batch->created_at
                            ? $batch->created_at->timezone('Asia/Manila')->format('M d, Y h:i A')
                            : ($stockInDate ? $stockInDate->format('M d, Y') : '—'),
                        'expiration_date' => $batch->expiration_date ? \Carbon\Carbon::parse($batch->expiration_date)->format('M d, Y') : null,
                        'is_oldest' => $count > 1 && $index === 0,
                        'is_newest' => $count > 1 && $index === $count - 1,
                    ];
                })->all(),
            ];
        });

        return view('admin.inventory.index', compact(
            'products',
            'upcomingExpiryBatches',
            'productsForForm',
            'recentTransactions',
            'filter',
            'today',
            'suggestedBatchNumber',
            'productBatchesMap'
        ));
    }

    public function adjust(Request $request)
    {
        $isStockIn = $request->input('adjustment_type') === 'in';
        $stockInNow = now('Asia/Manila');
        $todayManila = $stockInNow->toDateString();

        $expirationRules = ['exclude_unless:adjustment_type,in', 'nullable', 'date'];
        if ($isStockIn && $request->filled('manufacturing_date') && $request->filled('expiration_date')) {
            $expirationRules[] = 'after_or_equal:manufacturing_date';
        }

        $request->validate([
            'product_id' => 'required|exists:products,id',
            'adjustment_type' => 'required|in:in,out',
            'quantity' => 'required|integer|min:1',
            'batch_number' => 'exclude_unless:adjustment_type,in|nullable|string|max:64',
            'stock_in_date' => 'exclude_unless:adjustment_type,in|nullable|date|before_or_equal:' . $todayManila,
            'manufacturing_date' => 'exclude_unless:adjustment_type,in|nullable|date|before_or_equal:' . $todayManila,
            'expiration_date' => $expirationRules,
            'remarks' => 'required|string|max:255',
        ], [
            'expiration_date.after_or_equal' => 'Expiration date must be on or after the manufacturing date.',
            'stock_in_date.before_or_equal' => 'Stock-in date cannot be in the future.',
        ]);

        $productId = $request->product_id;
        $qty = $request->quantity;
        $remarks = $request->remarks;
        $product = Product::with('category')->findOrFail($productId);

        try {
            if ($request->adjustment_type === 'in') {
                if (((int) $product->stock + (int) $qty) > Product::MAX_STOCK_LIMIT) {
                    $limitMsg = InventoryService::stockLimitExceededMessage($product, (int) $qty);
                    return redirect()->back()
                        ->withErrors(['quantity' => $limitMsg])
                        ->with('error', $limitMsg)
                        ->withInput();
                }

                // Real-time stock-in date and time automatically recorded from current timestamp
                $stockInDate = $todayManila;

                // Automatically assign expiration date from stock-in date using product shelf life
                $shelfLifeDays = $product->resolveShelfLifeDays();
                $resolvedExpirationDate = $shelfLifeDays !== null
                    ? $stockInNow->copy()->addDays($shelfLifeDays)->toDateString()
                    : ($request->filled('expiration_date') ? $request->input('expiration_date') : null);

                if (!$resolvedExpirationDate) {
                    return redirect()->back()
                        ->withErrors(['expiration_date' => 'Expiration date is required when product shelf life is not configured.'])
                        ->withInput();
                }

                $manufacturingDate = $request->filled('manufacturing_date')
                    ? $request->input('manufacturing_date')
                    : $todayManila;

                $customBatchNumber = $request->filled('batch_number')
                    ? trim((string) $request->input('batch_number'))
                    : null;

                if ($customBatchNumber !== null && Inventory::hasBatchNumberColumn()) {
                    $duplicateBatch = Inventory::where('product_id', $productId)
                        ->where('stock_in', '>', 0)
                        ->whereRaw('LOWER(batch_number) = ?', [mb_strtolower($customBatchNumber)])
                        ->exists();

                    if ($duplicateBatch) {
                        $dupMsg = "Batch number '{$customBatchNumber}' already exists for {$product->product_name}. Please use a unique batch number.";
                        return redirect()->back()
                            ->withErrors(['batch_number' => $dupMsg])
                            ->with('error', $dupMsg)
                            ->withInput();
                    }
                }

                $batch = InventoryService::addStock(
                    $productId,
                    $qty,
                    $resolvedExpirationDate,
                    $remarks,
                    $manufacturingDate,
                    true,
                    $stockInDate,
                    $customBatchNumber,
                    $stockInNow
                );

                $batchCode = $batch->displayBatchNumber();
                $formattedStockIn = $stockInNow->format('M d, Y h:i A');
                $formattedExpiry = \Carbon\Carbon::parse($resolvedExpirationDate)->format('M d, Y');

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'STOCK_ADJUSTMENT_IN',
                    'details' => "Stock added: {$product->product_name} (+{$qty} units, Batch: {$batchCode}, Stock-In: {$formattedStockIn}, Expiry: {$resolvedExpirationDate}, Remarks: {$remarks})",
                    'ip_address' => $request->ip(),
                ]);

                \App\Services\ExpiryNotificationService::checkProduct($product->fresh());

                return redirect()->route('admin.inventory.index')
                    ->with('success', "Stock added for {$product->product_name} — {$batchCode} (+{$qty} units, Stock-In: {$formattedStockIn}, Exp: {$formattedExpiry}).");
            } else {
                // Check if available stock (Physical - Reserved) is sufficient
                $availableStock = InventoryService::getAvailableStock($product);
                if ($availableStock < $qty) {
                    return redirect()->back()->with('error', InventoryService::insufficientStockMessage($product, $availableStock))
                        ->withInput();
                }

                InventoryService::deductStock($productId, $qty, $remarks);

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'STOCK_ADJUSTMENT_OUT',
                    'details' => "Stock removed: {$product->product_name} (-{$qty} units, Remarks: {$remarks})",
                    'ip_address' => $request->ip(),
                ]);

                return redirect()->route('admin.inventory.index')->with('success', "Stock deducted successfully for {$product->product_name} under FIFO resolution.");
            }
        } catch (\Exception $e) {
            return redirect()->back()->with('error', "Inventory adjustment failed: " . $e->getMessage())
                ->withInput();
        }
    }
}
