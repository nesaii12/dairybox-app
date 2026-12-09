<?php

namespace App\Http\Controllers\Rider;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Sale;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\RiderRemittance;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\ReservationService;
use App\Services\RiderCommissionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RiderController extends Controller
{
    public function index()
    {
        if (!auth()->check()) {
            return redirect()->route('login');
        }

        if (auth()->user()->role !== 'rider') {
            if (auth()->user()->role === 'admin') {
                return redirect()->route('admin.dashboard');
            }
            return redirect()->route('customer.catalog');
        }

        $riderId = auth()->id();

        // Sync any active Delivery orders assigned to this rider so they always appear automatically
        $this->syncAssignedDeliveries($riderId);

        // Fetch active deliveries strictly matching orders currently assigned to this rider
        $deliveryRelations = ['order.customer', 'order.orderItems.product', 'order.reservation'];
        if (Schema::hasTable('order_reschedule_requests')) {
            $deliveryRelations[] = 'order.latestRescheduleRequest';
        }
        $deliveries = Delivery::with($deliveryRelations)
            ->where('rider_id', $riderId)
            ->whereIn('delivery_status', ['Out for Delivery', 'Assigned', 'Arrived at Destination'])
            ->whereHas('order', function ($q) use ($riderId) {
                $q->where('rider_id', $riderId)
                    ->where('order_type', 'Delivery')
                    ->whereIn('order_status', ['Pending', 'Confirmed', 'Preparing', 'Out for Delivery', 'Arrived at Destination']);
            })
            ->orderBy('created_at', 'asc')
            ->get();

        // Count of pending unassigned delivery orders waiting for fleet dispatch
        $pendingDispatchCount = Order::where('order_type', 'Delivery')
            ->whereNull('rider_id')
            ->whereIn('order_status', ['Pending', 'Confirmed', 'Preparing'])
            ->count();

        // Also fetch pending unassigned delivery orders so rider can view incoming customer orders
        $pendingOrders = Order::with(['customer', 'orderItems.product'])
            ->where('order_type', 'Delivery')
            ->whereNull('rider_id')
            ->whereIn('order_status', ['Pending', 'Confirmed', 'Preparing'])
            ->latest()
            ->take(5)
            ->get();

        // Daily automatic rider commission summary
        $dailyCommission = RiderCommissionService::getRiderDailySummary($riderId);

        // Delivered orders awaiting remittance submission (proof of delivery)
        $unremittedOrders = Order::with(['customer', 'reservation', 'delivery'])
            ->where(function ($q) use ($riderId) {
                $q->where('rider_id', $riderId)
                  ->orWhereHas('delivery', function ($dq) use ($riderId) {
                      $dq->where('rider_id', $riderId);
                  });
            })
            ->where('order_type', 'Delivery')
            ->whereNull('remittance_id')
            ->whereIn('order_status', ['Delivered', 'Delivered - Pending Remittance'])
            ->latest('updated_at')
            ->get();

        $recentRemittances = Schema::hasTable('rider_remittances')
            ? RiderRemittance::with(['orders.customer', 'orders.reservation'])
                ->where('rider_id', $riderId)
                ->latest('id')
                ->take(5)
                ->get()
            : collect();

        return view('rider.dashboard', compact(
            'deliveries',
            'pendingDispatchCount',
            'pendingOrders',
            'dailyCommission',
            'unremittedOrders',
            'recentRemittances'
        ));
    }

    /**
     * Dedicated rider remittance submission page (opened automatically after confirming delivery).
     */
    public function remittancePage(Request $request)
    {
        if (!auth()->check()) {
            return redirect()->route('login');
        }

        if (auth()->user()->role !== 'rider') {
            if (auth()->user()->role === 'admin') {
                return redirect()->route('admin.dashboard');
            }
            return redirect()->route('customer.catalog');
        }

        $riderId = auth()->id();
        $selectedOrderId = $request->integer('order_id') ?: null;

        $dailyCommission = RiderCommissionService::getRiderDailySummary($riderId);

        $unremittedOrders = Order::with(['customer', 'reservation', 'delivery', 'orderItems.product'])
            ->where(function ($q) use ($riderId) {
                $q->where('rider_id', $riderId)
                  ->orWhereHas('delivery', function ($dq) use ($riderId) {
                      $dq->where('rider_id', $riderId);
                  });
            })
            ->where('order_type', 'Delivery')
            ->whereNull('remittance_id')
            ->whereIn('order_status', ['Delivered', 'Delivered - Pending Remittance'])
            ->latest('updated_at')
            ->get();

        $recentRemittances = Schema::hasTable('rider_remittances')
            ? RiderRemittance::with(['orders.customer', 'orders.reservation'])
                ->where('rider_id', $riderId)
                ->latest('id')
                ->take(10)
                ->get()
            : collect();

        return view('rider.remittance', compact(
            'unremittedOrders',
            'recentRemittances',
            'selectedOrderId',
            'dailyCommission'
        ));
    }

    /**
     * Rider submits remittance after delivery; automatically confirms status and credits commission.
     */
    public function submitRemittance(Request $request)
    {
        abort_if(auth()->user()?->role !== 'rider', 403, 'Only riders can submit remittances.');

        $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'required|exists:orders,id',
            'actual_amount' => 'required|numeric|min:0',
            'payment_method' => 'required|string|in:Cash,GCash,GCash Transfer,Card,Other',
            'notes' => 'nullable|string|max:500',
        ]);

        $rider = auth()->user();

        $orders = Order::with(['customer', 'reservation'])
            ->whereIn('id', $request->order_ids)
            ->where(function ($q) use ($rider) {
                $q->where('rider_id', $rider->id)
                  ->orWhereHas('delivery', function ($dq) use ($rider) {
                      $dq->where('rider_id', $rider->id);
                  });
            })
            ->where('order_type', 'Delivery')
            ->whereNull('remittance_id')
            ->whereIn('order_status', ['Delivered', 'Delivered - Pending Remittance'])
            ->get();

        if ($orders->isEmpty()) {
            return redirect()->back()->with('error', 'No eligible delivered orders selected for remittance.');
        }

        $expectedAmount = (float) $orders->sum(fn ($order) => $order->collectibleCodAmount());
        $actualAmount = round((float) $request->actual_amount, 2);
        $variance = round($actualAmount - $expectedAmount, 2);
        $defaultAdminId = User::where('role', 'admin')->orderBy('id')->value('id') ?? $rider->id;

        try {
            DB::beginTransaction();

            $referenceNo = RiderRemittance::generateReferenceNo();

            $remittance = RiderRemittance::create([
                'reference_no' => $referenceNo,
                'rider_id' => $rider->id,
                'admin_id' => $defaultAdminId,
                'orders_count' => $orders->count(),
                'expected_amount' => $expectedAmount,
                'actual_amount' => $actualAmount,
                'variance' => $variance,
                'status' => 'confirmed',
                'payment_method' => $request->payment_method,
                'notes' => $request->notes,
                'verified_at' => now(),
            ]);

            $totalCommissionEarned = 0.0;
            foreach ($orders as $order) {
                $collectible = $order->collectibleCodAmount();
                $remittance->orders()->attach($order->id, [
                    'amount' => $collectible,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $order->update([
                    'remittance_id' => $remittance->id,
                    'order_status' => 'Paid & Remitted',
                    'payment_status' => 'paid',
                    'paid_at' => $order->paid_at ?? now(),
                ]);

                $calc = RiderCommissionService::calculateOrderCommission($order->riderCommissionBaseAmount());
                $totalCommissionEarned += $calc['commission_amount'];
            }

            \App\Models\CashLedgerEntry::updateOrCreate(
                ['remittance_id' => $remittance->id],
                [
                    'ledger_date' => now('Asia/Manila')->toDateString(),
                    'admin_id' => $defaultAdminId,
                    'rider_id' => $rider->id,
                    'rider_name' => $rider->name,
                    'entry_type' => 'RIDER_REMITTANCE',
                    'amount_expected' => $expectedAmount,
                    'amount_remitted' => $actualAmount,
                    'variance' => $variance,
                    'payment_method' => $request->payment_method,
                    'notes' => $request->notes,
                    'recorded_at' => now(),
                ]
            );

            $totalCommissionEarned = round($totalCommissionEarned, 2);
            $orderNums = $orders->pluck('order_number')->implode(', ');

            AppNotification::create([
                'user_id' => $rider->id,
                'title' => 'Remittance Completed & Commission Credited',
                'message' => "Your remittance {$referenceNo} (₱" . number_format($actualAmount, 2) . ") is confirmed. ₱" . number_format($totalCommissionEarned, 2) . " commission has been automatically credited.",
                'link' => route('rider.remittance'),
                'is_read' => false,
            ]);

            $admins = User::where('role', 'admin')->get();
            foreach ($admins as $admin) {
                AppNotification::create([
                    'user_id' => $admin->id,
                    'title' => 'Rider Remittance Completed',
                    'message' => "{$rider->name} remitted {$referenceNo} (₱" . number_format($actualAmount, 2) . ") for {$orderNums}. Status: Confirmed.",
                    'link' => route('admin.remittances.index'),
                    'is_read' => false,
                ]);
            }

            AuditLog::create([
                'user_id' => $rider->id,
                'action' => 'RIDER_REMITTANCE_CONFIRMED',
                'details' => "Rider {$rider->name} remitted {$referenceNo} for {$orders->count()} order(s) ({$orderNums}), amount ₱" . number_format($actualAmount, 2) . ". Auto-credited commission: ₱" . number_format($totalCommissionEarned, 2),
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            return redirect()->route('rider.dashboard')
                ->with('success', "Remittance {$referenceNo} completed! ₱" . number_format($totalCommissionEarned, 2) . " commission has been credited.");
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()
                ->withInput()
                ->with('error', 'Failed to submit remittance: ' . $e->getMessage());
        }
    }

    /**
     * Ensure every active delivery order assigned to this rider has a synced Delivery row.
     */
    private function syncAssignedDeliveries(int $riderId): void
    {
        $assignedOrders = Order::where('rider_id', $riderId)
            ->where('order_type', 'Delivery')
            ->whereIn('order_status', ['Pending', 'Confirmed', 'Preparing', 'Out for Delivery', 'Arrived at Destination'])
            ->get(['id', 'rider_id']);

        foreach ($assignedOrders as $ao) {
            Delivery::updateOrCreate(
                ['order_id' => $ao->id],
                [
                    'rider_id' => $riderId,
                    'delivery_status' => 'Out for Delivery',
                ]
            );
        }
    }

    /**
     * Real-time live polling endpoint for rider notifications and queue updates.
     */
    public function liveCheck(Request $request)
    {
        $riderId = auth()->id();
        $this->syncAssignedDeliveries($riderId);

        $unreadCount = AppNotification::where('user_id', $riderId)
            ->where('is_read', false)
            ->count();

        $latestNotif = AppNotification::where('user_id', $riderId)
            ->latest('id')
            ->first();

        $activeDeliveriesCount = Delivery::where('rider_id', $riderId)
            ->whereIn('delivery_status', ['Out for Delivery', 'Assigned', 'Arrived at Destination'])
            ->whereHas('order', function ($q) use ($riderId) {
                $q->where('rider_id', $riderId)
                    ->where('order_type', 'Delivery')
                    ->whereIn('order_status', ['Pending', 'Confirmed', 'Preparing', 'Out for Delivery', 'Arrived at Destination']);
            })
            ->count();

        $pendingDispatchCount = Order::where('order_type', 'Delivery')
            ->whereNull('rider_id')
            ->whereIn('order_status', ['Pending', 'Confirmed', 'Preparing'])
            ->count();

        return response()->json([
            'unread_count' => $unreadCount,
            'active_deliveries_count' => $activeDeliveriesCount,
            'pending_dispatch_count' => $pendingDispatchCount,
            'latest_notif' => $latestNotif ? [
                'id' => $latestNotif->id,
                'title' => $latestNotif->title,
                'message' => $latestNotif->message,
                'link' => route('notifications.readAndRedirect', $latestNotif->id),
                'is_read' => (bool) $latestNotif->is_read,
                'time' => $latestNotif->created_at->diffForHumans(),
                'timestamp' => $latestNotif->created_at->timestamp,
            ] : null,
        ]);
    }

    public function markArrived(Request $request, Delivery $delivery)
    {
        if ($delivery->rider_id !== auth()->id()) {
            abort(403);
        }

        if (!in_array($delivery->delivery_status, ['Out for Delivery', 'Assigned'], true)) {
            return redirect()->back()->with('error', 'Only active deliveries can be marked as arrived.');
        }

        // Record the exact current server time in Philippine Time (Asia/Manila, UTC+8)
        $nowInManila = Carbon::now('Asia/Manila');

        $delivery->update([
            'arrived_at' => $nowInManila,
            'delivery_status' => 'Out for Delivery',
        ]);

        $order = $delivery->order;
        if ($order) {
            $order->update(['order_status' => 'Arrived at Destination']);
        }

        $formattedTime = $nowInManila->format('h:i A');
        $riderName = $delivery->rider?->name ?? auth()->user()?->name ?? 'Your rider';

        // Notify the customer directly that the rider has arrived at the destination
        if ($order && $order->customer_id) {
            AppNotification::create([
                'user_id' => $order->customer_id,
                'title' => 'Rider Arrived at Destination',
                'message' => "{$riderName} has arrived at your location for Order {$order->order_number} at {$formattedTime}. Please prepare to receive your items.",
                'link' => route('customer.orders.show', $order->id),
                'is_read' => false,
            ]);
        }

        // Notify all Admins so arrival is visible in admin notifications and order status
        if ($order) {
            $admins = User::where('role', 'admin')->get();
            foreach ($admins as $admin) {
                AppNotification::create([
                    'user_id' => $admin->id,
                    'title' => 'Rider Arrived at Destination',
                    'message' => "{$riderName} has arrived at destination for Order {$order->order_number} at {$formattedTime}.",
                    'link' => route('admin.orders.show', $order->id),
                    'is_read' => false,
                ]);
            }
        }

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'RIDER_ARRIVED',
            'details' => "Rider arrived at destination for Order {$order->order_number} at {$formattedTime} (Philippine Time) — Customer notified",
            'ip_address' => $request->ip(),
        ]);

        return redirect()->back()->with('success', "Customer notified of your arrival at {$formattedTime} for Order {$order->order_number}.");
    }

    public function updateStatus(Request $request, Delivery $delivery)
    {
        $request->validate([
            'status' => 'required|in:Delivered,Failed Delivery,Cancelled',
            'balance_payment_method' => 'nullable|string|in:Cash,GCash,GCash Transfer,Card,Other',
            'cancellation_reason' => 'nullable|string|max:255',
            'cancelled_after_arrival' => 'nullable|boolean',
        ]);

        if ($delivery->rider_id !== auth()->id()) {
            abort(403);
        }

        $newStatus = $request->status;
        $order = $delivery->order;
        $hasArrived = $delivery->arrived_at !== null;
        $cancelledAfterArrival = $request->boolean('cancelled_after_arrival') || ($hasArrived && in_array($newStatus, ['Cancelled', 'Failed Delivery']));
        $cancellationReason = $request->input('cancellation_reason') ?: ($cancelledAfterArrival ? 'Customer cancelled after rider arrived at destination.' : "Order marked as {$newStatus}");

        try {
            DB::beginTransaction();

            $nowManila = Carbon::now('Asia/Manila');
            $linkedReservation = \App\Models\Reservation::where('order_id', $order->id)->first();
            $collectibleCod = $order->collectibleCodAmount();

            // 1. Update delivery status & metadata (always accurate Asia/Manila timestamps)
            $deliveryData = [
                'delivery_status' => $newStatus,
                'delivered_at' => ($newStatus === 'Delivered') ? $nowManila : null,
            ];

            if ($newStatus === 'Delivered' && $delivery->arrived_at === null) {
                $deliveryData['arrived_at'] = $nowManila;
            }

            if ($newStatus !== 'Delivered') {
                $deliveryData['cancelled_after_arrival'] = $cancelledAfterArrival;
                $deliveryData['cancellation_reason'] = $cancellationReason;
            }

            $delivery->update($deliveryData);

            // 2. Update order status
            if ($newStatus === 'Delivered') {
                $requiresRemittance = $collectibleCod > 0;
                $orderStatus = $requiresRemittance ? 'Delivered - Pending Remittance' : 'Delivered';
                $orderData = [
                    'order_status' => $orderStatus,
                ];
                if ($requiresRemittance && Schema::hasColumn('orders', 'payment_channel')) {
                    $rawBalanceMethod = trim((string) $request->input('balance_payment_method', ''));
                    if ($rawBalanceMethod !== '') {
                        $orderData['payment_channel'] = $rawBalanceMethod === 'GCash Transfer' ? 'GCash' : $rawBalanceMethod;
                    } elseif (empty($order->payment_channel)) {
                        $orderData['payment_channel'] = 'Cash';
                    }
                }
                if (!$requiresRemittance) {
                    $orderData['payment_status'] = 'paid';
                    $orderData['paid_at'] = $order->paid_at ?? $nowManila;
                }
            } else {
                $orderData = [
                    'order_status' => 'Cancelled',
                    'cancelled_after_arrival' => $cancelledAfterArrival,
                    'cancellation_reason' => $cancellationReason,
                ];
            }

            $order->update($orderData);

            // 3. Fulfill downstream consequences
            if ($newStatus === 'Delivered') {
                if ($linkedReservation) {
                    $resTotalAmount = round((float) $order->total_amount, 2);
                    $resDownPayment = round((float) ($order->down_payment_paid > 0 ? $order->down_payment_paid : $linkedReservation->down_payment), 2);
                    $resRemainingBalance = round(max(0.0, $order->pending_balance !== null ? (float) $order->pending_balance : ($resTotalAmount - $resDownPayment)), 2);

                    // Converted reservation delivery: deduct Physical Stock (FIFO), release Reserved Stock,
                    // mark Reservation Completed, log fulfilled Sale, and refresh Forecast.
                    ReservationService::completeConvertedDeliveryOrder($order, auth()->id(), $request->ip());

                    // Automatically notify Admin's Remittance section with complete reservation & payment breakdown
                    $riderName = auth()->user()?->name ?? 'Rider';
                    $admins = User::where('role', 'admin')->get();
                    foreach ($admins as $admin) {
                        AppNotification::create([
                            'user_id' => $admin->id,
                            'title' => 'Reserved Order Delivered — Remittance Confirmation',
                            'message' => "Reserved order {$linkedReservation->reservation_code} ({$linkedReservation->customer_name}) was delivered by {$riderName}. Total: ₱" . number_format($resTotalAmount, 2) . " | Downpayment: ₱" . number_format($resDownPayment, 2) . " | Remaining Balance: ₱" . number_format($resRemainingBalance, 2) . " | Rider Remittance: ₱" . number_format($collectibleCod, 2) . '.',
                            'link' => route('admin.remittances.index'),
                            'is_read' => false,
                        ]);
                    }
                } else {
                    // Standard online delivery order: record sales
                    Sale::create([
                        'order_id' => $order->id,
                        'total_amount' => $order->total_amount,
                        'sales_date' => $nowManila->toDateString(),
                    ]);

                    // Notify admins that rider confirmed delivery
                    $riderName = auth()->user()?->name ?? 'Rider';
                    $admins = User::where('role', 'admin')->get();
                    foreach ($admins as $admin) {
                        AppNotification::create([
                            'user_id' => $admin->id,
                            'title' => 'Order Delivered by Rider',
                            'message' => "{$riderName} confirmed delivery for Order {$order->order_number}. Status is now Delivered.",
                            'link' => route('admin.orders.show', $order->id),
                            'is_read' => false,
                        ]);
                    }
                }

                // Notify customer
                AppNotification::create([
                    'user_id' => $order->customer_id,
                    'title' => 'Order Delivered',
                    'message' => "Your order {$order->order_number} has been marked as Delivered by the rider.",
                    'link' => route('customer.orders.show', $order->id),
                    'is_read' => false,
                ]);

                $commBase = $order->riderCommissionBaseAmount();
                $commCalc = RiderCommissionService::calculateOrderCommission($commBase);
                $riderNameForLog = auth()->user()?->name ?? 'Rider';
                $collectionMethod = $order->balanceCollectionMethodLabel();

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'RIDER_DELIVERY_SUCCESS',
                    'details' => "Rider completed delivery of Order {$order->order_number}" . ($linkedReservation ? " (Reservation Delivery — Collected Balance via {$collectionMethod}: ₱" . number_format($collectibleCod, 2) . ")" : ''),
                    'ip_address' => $request->ip(),
                ]);

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'RIDER_COMMISSION_EARNED',
                    'details' => "Rider {$riderNameForLog} earned ₱" . number_format($commCalc['commission_amount'], 2) . " ({$commCalc['tier_label']}) commission for delivered Order {$order->order_number} ({$collectionMethod}, Base: ₱" . number_format($commBase, 2) . ")" . ($linkedReservation ? " [Reservation {$linkedReservation->reservation_code}]" : ''),
                    'ip_address' => $request->ip(),
                ]);
            } else {
                if ($linkedReservation) {
                    // Converted reservation delivery: stock was held in Reserved Stock (not deducted from Physical Stock),
                    // so release Reserved Stock cleanly without inflating Physical Stock.
                    ReservationService::cancelConvertedDeliveryOrder($order, $cancellationReason, auth()->id(), $request->ip());
                } else {
                    // Standard online delivery order: return FIFO inventory back
                    foreach ($order->orderItems as $item) {
                        InventoryService::addStock(
                            $item->product_id, 
                            $item->quantity, 
                            $item->product->expiration_date, 
                            "Delivery Cancelled/Failed #{$order->order_number} (" . ($cancelledAfterArrival ? 'Post-Arrival' : 'Standard') . ")"
                        );
                    }
                }

                // Notify customer
                AppNotification::create([
                    'user_id' => $order->customer_id,
                    'title' => 'Delivery Unsuccessful',
                    'message' => "Your delivery for order {$order->order_number} is logged as: {$newStatus}." . ($cancelledAfterArrival ? " Reason: Cancellation after rider arrival." : ""),
                    'link' => route('customer.orders.show', $order->id),
                    'is_read' => false,
                ]);

                // If customer cancelled after rider arrived, alert admins for verification & 3-day restriction
                if ($cancelledAfterArrival) {
                    $admins = User::where('role', 'admin')->get();
                    foreach ($admins as $admin) {
                        AppNotification::create([
                            'user_id' => $admin->id,
                            'title' => "Incident: Order {$order->order_number} Cancelled After Arrival",
                            'message' => "Customer {$order->customer->name} cancelled Order {$order->order_number} after rider arrived. Review and verify to apply 3-day restriction.",
                            'link' => route('admin.deliveries.index', ['status' => 'incidents', 'search' => $order->order_number]),
                            'is_read' => false,
                        ]);
                    }
                }

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => $cancelledAfterArrival ? 'ORDER_CANCELLED_AFTER_ARRIVAL' : 'RIDER_DELIVERY_FAILED',
                    'details' => "Rider reported Order {$order->order_number} as {$newStatus}. Cancelled after arrival: " . ($cancelledAfterArrival ? 'YES' : 'NO') . ". Reason: {$cancellationReason}",
                    'ip_address' => $request->ip(),
                ]);
            }

            DB::commit();

            if ($newStatus === 'Delivered') {
                $orderCalc = RiderCommissionService::calculateOrderCommission($order->riderCommissionBaseAmount());
                $orderCommText = number_format($orderCalc['commission_amount'], 2);

                return redirect()->route('rider.remittance', ['order_id' => $order->id])->with(
                    'success',
                    "Order {$order->order_number} marked as Delivered (Commission: ₱{$orderCommText}). Enter the collected amount to complete remittance."
                );
            }

            return redirect()->route('rider.dashboard')->with('success', "Delivery status updated to {$newStatus}." . ($cancelledAfterArrival ? " Incident reported to administrator." : ""));

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Update failed: ' . $e->getMessage());
        }
    }

    public function history()
    {
        if (!auth()->check()) {
            return redirect()->route('login');
        }

        if (auth()->user()->role !== 'rider') {
            if (auth()->user()->role === 'admin') {
                return redirect()->route('admin.dashboard');
            }
            return redirect()->route('customer.catalog');
        }

        $deliveries = Delivery::with(['order.customer', 'order.orderItems.product', 'order.reservation'])
            ->where('rider_id', auth()->id())
            ->where('delivery_status', '!=', 'Out for Delivery')
            ->orderBy('updated_at', 'desc')
            ->paginate(15);

        return view('rider.history', compact('deliveries'));
    }

    /**
     * Display order & customer details for the rider.
     */
    public function showOrder(Request $request, Order $order)
    {
        $riderId = auth()->id();

        // Security check: Rider can only view Delivery orders assigned to them or unassigned delivery orders in the fleet
        if ($order->order_type !== 'Delivery' || ($order->rider_id && $order->rider_id !== $riderId)) {
            abort(403, 'Unauthorized access to this order record.');
        }

        $order->load(['customer', 'orderItems.product', 'delivery', 'rider', 'reservation']);

        $customer = $order->customer;
        $completedOrdersCount = $customer->orders()
            ->whereIn('order_status', ['Delivered', 'Paid & Remitted'])
            ->count();

        if ($request->wantsJson() || $request->ajax()) {
            $displayCustomerName = $order->reservation?->customer_name ?? $customer->name;
            $displayCustomerPhone = $order->reservation?->contact_number ?? $customer->phone;
            $collectibleCod = $order->collectibleCodAmount();

            return response()->json([
                'success' => true,
                'order' => [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'order_status' => $order->order_status,
                    'order_type' => $order->order_type,
                    'is_reservation' => $order->isReservationOrder(),
                    'payment_method' => $order->payment_method,
                    'payment_status' => $order->payment_status,
                    'is_paid' => $order->isPaid() || !$order->hasPendingBalance(),
                    'has_pending_balance' => $order->hasPendingBalance(),
                    'down_payment_paid' => number_format((float) ($order->down_payment_paid ?? 0), 2),
                    'pending_balance' => number_format($collectibleCod, 2),
                    'collectible_cod' => number_format($collectibleCod, 2),
                    'delivery_address' => $order->delivery_address,
                    'schedule_date' => $order->schedule_date ? $order->schedule_date->format('M d, Y') : null,
                    'schedule_time' => $order->schedule_time ? \Carbon\Carbon::parse($order->schedule_time)->format('h:i A') : 'Flexible Window',
                    'subtotal' => number_format($order->subtotal, 2),
                    'delivery_fee' => number_format($order->delivery_fee, 2),
                    'total_amount' => number_format($order->total_amount, 2),
                    'created_at' => $order->created_at->format('M d, Y h:i A'),
                    'items' => $order->orderItems->map(function ($item) {
                        return [
                            'name' => $item->product ? $item->product->product_name : 'Item',
                            'size' => $item->product ? $item->product->size : null,
                            'quantity' => $item->quantity,
                            'price' => number_format((float) ($item->price ?? $item->unit_price ?? 0), 2),
                            'subtotal' => number_format($item->subtotal, 2),
                        ];
                    }),
                    'delivery' => $order->delivery ? [
                        'id' => $order->delivery->id,
                        'delivery_status' => $order->delivery->delivery_status,
                        'arrived_at' => $order->delivery->arrived_at ? $order->delivery->arrived_at->timezone('Asia/Manila')->format('h:i A') : null,
                    ] : null,
                ],
                'customer' => [
                    'id' => $customer->id,
                    'name' => $displayCustomerName,
                    'phone' => $displayCustomerPhone,
                    'email' => $customer->email,
                    'avatar' => $customer->avatar,
                    'member_since' => $customer->created_at->format('M Y'),
                    'completed_orders_count' => $completedOrdersCount,
                    'status' => $customer->status ?? 'active',
                ],
            ]);
        }

        return view('rider.order-details', compact('order', 'customer', 'completedOrdersCount'));
    }
}
