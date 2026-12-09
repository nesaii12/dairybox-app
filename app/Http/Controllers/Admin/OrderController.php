<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderRescheduleRequest;
use App\Models\User;
use App\Models\Sale;
use App\Models\Delivery;
use App\Models\Reservation;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Services\InventoryService;
use App\Services\ReservationService;
use App\Services\RiderCommissionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OrderController extends Controller
{
    /**
     * Synchronize any order whose rider Delivery record is already marked Delivered
     * so Admin Order Management always reflects rider confirmations automatically.
     */
    private function syncDeliveredOrders(): void
    {
        $outOfSyncOrders = Order::with('delivery')
            ->whereIn('order_status', ['Pending', 'Confirmed', 'Preparing', 'Out for Delivery', 'Arrived at Destination'])
            ->whereHas('delivery', fn ($q) => $q->where('delivery_status', 'Delivered'))
            ->get();

        foreach ($outOfSyncOrders as $ord) {
            $requiresRemittance = $ord->collectibleCodAmount() > 0;
            $update = [
                'order_status' => $requiresRemittance ? 'Delivered - Pending Remittance' : 'Delivered',
            ];
            if (!$requiresRemittance && !$ord->isPaid()) {
                $update['payment_status'] = 'paid';
                $update['paid_at'] = $ord->paid_at ?? $ord->delivery?->delivered_at ?? now();
            }
            $ord->update($update);
        }
    }

    public function index(Request $request)
    {
        $this->syncDeliveredOrders();

        $relations = ['customer', 'rider', 'delivery'];
        if (Schema::hasTable('order_reschedule_requests')) {
            $relations[] = 'latestRescheduleRequest';
        }

        // Live KPI counts from database
        $totalOrdersCount = Order::count();
        $pendingOrdersCount = Order::whereIn('order_status', ['Pending', 'Confirmed'])->count();
        $outForDeliveryCount = Order::where('order_status', 'Out for Delivery')->count();
        $completedOrdersCount = Order::whereIn('order_status', ['Delivered', 'Delivered - Pending Remittance', 'Paid & Remitted'])->count();

        $query = Order::with($relations);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        // Apply filters
        if ($request->filled('status')) {
            if ($request->status === 'Pending') {
                $query->whereIn('order_status', ['Pending', 'Confirmed']);
            } elseif ($request->status === 'Cancelled') {
                $query->whereIn('order_status', ['Cancelled', 'Cancelled by Customer']);
            } elseif (in_array($request->status, ['Completed', 'Delivered'], true)) {
                $query->whereIn('order_status', ['Delivered', 'Delivered - Pending Remittance', 'Paid & Remitted']);
            } else {
                $query->where('order_status', $request->status);
            }
        }

        if ($request->filled('type')) {
            $query->where('order_type', $request->type);
        }

        $defaultPerPage = $request->status === 'Pending' ? 100 : (int) session('per_page_orders', 10);
        $perPage = (int) $request->input('per_page', $defaultPerPage);
        if (!in_array($perPage, [5, 10, 20, 50, 100], true)) {
            $perPage = 10;
        }
        if ($request->filled('per_page')) {
            session(['per_page_orders' => $perPage]);
        }

        $orders = $query->orderBy('created_at', 'desc')->orderBy('id', 'desc')->paginate($perPage)->withQueryString();

        return view('admin.orders.index', compact(
            'orders',
            'totalOrdersCount',
            'pendingOrdersCount',
            'outForDeliveryCount',
            'completedOrdersCount'
        ));
    }

    /**
     * Real-time JSON status sync endpoint for Admin Orders list and order detail pages.
     */
    public function liveStatus(Request $request)
    {
        $this->syncDeliveredOrders();

        $rawIds = $request->input('ids', []);
        if (is_string($rawIds)) {
            $rawIds = array_filter(explode(',', $rawIds), fn ($v) => trim($v) !== '');
        }
        if ($request->filled('order_id')) {
            $rawIds[] = $request->input('order_id');
        }
        $ids = collect($rawIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->take(100)
            ->values();

        $orders = $ids->isNotEmpty()
            ? Order::with(['rider:id,name', 'delivery:id,order_id,delivery_status,delivered_at', 'remittance:id,reference_no'])
                ->whereIn('id', $ids)
                ->get()
                ->map(function (Order $order) {
                    $isDelivered = $order->isDelivered();
                    $isTerminal = $isDelivered || $order->isCancelled();
                    $deliveredAt = $order->delivery?->delivered_at;

                    return [
                        'id' => $order->id,
                        'order_number' => $order->order_number,
                        'order_status' => $order->order_status,
                        'status_label' => $order->statusBadgeLabel(),
                        'status_classes' => $order->statusBadgeClasses(),
                        'is_delivered' => $isDelivered,
                        'is_terminal' => $isTerminal,
                        'is_paid' => $order->isPaid(),
                        'payment_status_label' => $order->paymentStatusLabel(),
                        'payment_status_classes' => $order->paymentStatusBadgeClasses(),
                        'rider_id' => $order->rider_id,
                        'rider_name' => $order->rider?->name,
                        'delivered_at_label' => $deliveredAt
                            ? $deliveredAt->timezone('Asia/Manila')->format('M d, Y g:i A')
                            : null,
                        'requires_remittance' => $order->order_status === 'Delivered - Pending Remittance',
                        'remittance_ref' => $order->remittance?->reference_no,
                        'remittance_url' => $order->rider_id
                            ? route('admin.remittances.index', ['rider_id' => $order->rider_id])
                            : route('admin.remittances.index'),
                        'collectible_amount' => number_format($order->collectibleCodAmount(), 2),
                    ];
                })
                ->values()
            : collect();

        return response()->json([
            'counts' => [
                'total' => Order::count(),
                'pending' => Order::whereIn('order_status', ['Pending', 'Confirmed'])->count(),
                'active_queue' => Order::whereIn('order_status', ['Pending', 'Confirmed'])->count(),
                'out_for_delivery' => Order::where('order_status', 'Out for Delivery')->count(),
                'completed' => Order::whereIn('order_status', ['Delivered', 'Delivered - Pending Remittance', 'Paid & Remitted'])->count(),
            ],
            'orders' => $orders,
        ]);
    }

    public function show(Order $order)
    {
        $this->syncDeliveredOrders();
        $order->refresh();

        $relations = ['customer', 'orderItems.product', 'rider', 'delivery', 'remittance'];
        if (Schema::hasTable('order_reschedule_requests')) {
            $relations[] = 'latestRescheduleRequest';
            $relations[] = 'rescheduleRequests';
        }
        $order->load($relations);

        // Fetch all active riders to assign
        $riders = User::where('role', 'rider')->where('status', 'active')->get();

        return view('admin.orders.show', compact('order', 'riders'));
    }

    public function approvePayment(Request $request, Order $order)
    {
        abort_if(auth()->user()?->role !== 'admin', 403, 'Only admins can verify payments.');

        if (!$order->isOnlinePayment()) {
            return redirect()->back()->with('error', 'This order does not use online payment.');
        }

        if ($order->isCancelled()) {
            return redirect()->back()->with('error', 'Cannot approve payment for a cancelled order.');
        }

        if ($order->isPaid()) {
            return redirect()->route('admin.orders.show', $order->id)->with('success', 'Payment is already marked as Paid.');
        }

        if (!$order->hasPaymentReceipt()) {
            return redirect()->back()->with('error', 'No payment receipt has been uploaded by the customer yet.');
        }

        try {
            DB::beginTransaction();

            $order->update([
                'payment_status' => 'paid',
                'paid_at' => now(),
                'xendit_invoice_id' => null,
            ]);

            AppNotification::create([
                'user_id' => $order->customer_id,
                'title' => 'Online Payment Approved',
                'message' => "Your online payment for Order #{$order->order_number} has been verified and approved. Payment status is now Paid and your order will proceed.",
                'link' => route('customer.orders.show', $order->id),
                'is_read' => false,
            ]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'ORDER_PAYMENT_APPROVED',
                'details' => "Approved online payment receipt for Order {$order->order_number} (₱" . number_format((float) $order->total_amount, 2) . ")",
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            return redirect()->route('admin.orders.show', $order->id)
                ->with('success', "Online payment for Order #{$order->order_number} has been approved and marked as Paid. You can now proceed with the order.");
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Failed to approve payment: ' . $e->getMessage());
        }
    }

    public function rejectPayment(Request $request, Order $order)
    {
        abort_if(auth()->user()?->role !== 'admin', 403, 'Only admins can reject payments.');

        if (!$order->isOnlinePayment()) {
            return redirect()->back()->with('error', 'This order does not use online payment.');
        }

        if ($order->isCancelled()) {
            return redirect()->back()->with('error', 'Cannot reject payment for a cancelled order.');
        }

        if ($order->isPaid()) {
            return redirect()->back()->with('error', 'This order payment has already been approved and marked as Paid.');
        }

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:200',
        ], [
            'rejection_reason.required' => 'Please enter a reason for rejecting the payment receipt.',
        ]);

        $reason = trim($validated['rejection_reason']);

        try {
            DB::beginTransaction();

            $order->update([
                'payment_status' => 'rejected',
                'paid_at' => null,
                'xendit_invoice_id' => 'rejected:' . $reason,
            ]);

            AppNotification::create([
                'user_id' => $order->customer_id,
                'title' => 'Payment Receipt Rejected',
                'message' => "Your payment receipt for Order #{$order->order_number} was rejected. Reason: {$reason}. Please open your order and upload a new valid payment receipt.",
                'link' => route('customer.orders.show', $order->id),
                'is_read' => false,
            ]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'ORDER_PAYMENT_REJECTED',
                'details' => "Rejected online payment receipt for Order {$order->order_number}. Reason: {$reason}",
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            return redirect()->route('admin.orders.show', $order->id)
                ->with('success', "Payment receipt rejected. The customer has been notified to upload a new receipt.");
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Failed to reject payment: ' . $e->getMessage());
        }
    }

    public function updateStatus(Request $request, Order $order)
    {
        $request->validate([
            'order_status' => 'required|in:Pending,Confirmed,Preparing,Ready for Pickup,Out for Delivery,Arrived at Destination,Delivered,Delivered - Pending Remittance,Paid & Remitted,Cancelled,Cancelled by Customer',
            'cancellation_reason' => 'nullable|string|max:255',
        ]);

        $oldStatus = $order->order_status;
        $newStatus = $request->order_status;
        $cancellationReason = trim($request->input('cancellation_reason')) ?: 'Cancelled by administrator.';

        if ($order->requiresPaymentApprovalBeforeProceeding() && !in_array($newStatus, ['Pending', 'Cancelled', 'Cancelled by Customer'], true)) {
            return redirect()->back()
                ->with('error', "Online payment for Order {$order->order_number} must be verified and approved before setting status to '{$newStatus}'.");
        }

        if ($order->order_type === 'Delivery' && !$order->rider_id && in_array($newStatus, ['Out for Delivery', 'Delivered', 'Delivered - Pending Remittance'])) {
            return redirect()->back()
                ->with('error', "Invalid action: No delivery rider is in charge. Order {$order->order_number} cannot be marked as '{$newStatus}' while rider status is Unassigned. Please assign a delivery driver first.")
                ->withErrors(['rider_id' => "Invalid: Please select and assign a delivery rider before setting the order to {$newStatus}."]);
        }

        if ($oldStatus === $newStatus) {
            return redirect()->back()->with('success', 'Order status updated (no changes).');
        }

        try {
            DB::beginTransaction();

            $orderData = ['order_status' => $newStatus];
            if (in_array($newStatus, ['Cancelled', 'Cancelled by Customer'])) {
                $orderData['cancellation_reason'] = $cancellationReason;
            }
            $order->update($orderData);

            if ($newStatus === 'Out for Delivery' && $order->rider_id) {
                Delivery::updateOrCreate(
                    ['order_id' => $order->id],
                    [
                        'rider_id' => $order->rider_id,
                        'delivery_status' => 'Out for Delivery',
                    ]
                );

                // Notify assigned rider
                AppNotification::create([
                    'user_id' => $order->rider_id,
                    'title' => 'Order Out for Delivery',
                    'message' => "Order {$order->order_number} is out for delivery to {$order->delivery_address}.",
                    'link' => route('rider.orders.show', $order->id),
                    'is_read' => false,
                ]);
            }

            // If cancelled, return the inventory back using FIFO additions
            if (in_array($newStatus, ['Cancelled', 'Cancelled by Customer'])) {
                if ($order->delivery) {
                    $order->delivery->update([
                        'delivery_status' => 'Cancelled',
                        'cancellation_reason' => $cancellationReason,
                    ]);
                }

                foreach ($order->orderItems as $item) {
                    InventoryService::addStock(
                        $item->product_id, 
                        $item->quantity, 
                        $item->product->expiration_date,
                        "Order Cancelled #{$order->order_number}: {$cancellationReason}"
                    );
                }

                // If admin requested restricting customer upon cancellation
                if ($request->boolean('restrict_customer')) {
                    if (!$order->isDispatched()) {
                        session()->flash('warning', "Order status updated to {$newStatus}. Customer was NOT restricted because this order has not been dispatched. Policy only permits restrictions after dispatch.");
                    } else {
                        $banDurationDays = 3;
                        $until = now()->addDays($banDurationDays);
                        $order->customer->update([
                            'status' => 'restricted',
                            'restricted_until' => $until,
                        ]);

                        AppNotification::create([
                            'user_id' => $order->customer_id,
                            'title' => 'Ordering Privileges Suspended (3 Days)',
                            'message' => "Your ordering privileges have been suspended for {$banDurationDays} days until " . $until->format('M d, Y h:i A') . ". Reason: Order #{$order->order_number} cancellation ({$cancellationReason}).",
                            'link' => route('customer.orders.index'),
                            'is_read' => false,
                        ]);

                        AuditLog::create([
                            'user_id' => auth()->id(),
                            'action' => 'CUSTOMER_RESTRICTED',
                            'details' => "Restricted customer {$order->customer->name} for {$banDurationDays} days due to post-dispatch cancellation of Order #{$order->order_number}",
                            'ip_address' => $request->ip(),
                        ]);
                    }
                }
            }

            // If updated to Delivered, record in sales and sync delivery record for automatic rider commission
            if ($newStatus === 'Delivered') {
                $nowManila = Carbon::now('Asia/Manila');
                $linkedReservation = Reservation::where('order_id', $order->id)->first();

                if ($linkedReservation && $linkedReservation->status !== Reservation::STATUS_COMPLETED) {
                    ReservationService::completeConvertedDeliveryOrder($order, auth()->id(), $request->ip());
                } else {
                    $saleExists = Sale::where('order_id', $order->id)->exists();
                    if (!$saleExists) {
                        Sale::create([
                            'order_id' => $order->id,
                            'total_amount' => $order->total_amount,
                            'sales_date' => $nowManila->toDateString(),
                        ]);
                    }
                }

                // Always ensure a Delivered record exists for Delivery orders with an assigned rider
                // so rider commission is automatically calculated regardless of payment method (COD or Online Payment).
                if ($order->order_type === 'Delivery' && $order->rider_id) {
                    $existingDelivery = Delivery::where('order_id', $order->id)->first();
                    $deliveredAt = $existingDelivery?->delivered_at ?? $nowManila;

                    Delivery::updateOrCreate(
                        ['order_id' => $order->id],
                        [
                            'rider_id' => $order->rider_id,
                            'delivery_status' => 'Delivered',
                            'delivered_at' => $deliveredAt,
                        ]
                    );

                    $commBase = $order->riderCommissionBaseAmount();
                    $orderCalc = RiderCommissionService::calculateOrderCommission($commBase);
                    $commFormatted = number_format($orderCalc['commission_amount'], 2);
                    $assignedRiderName = $order->rider?->name ?? User::find($order->rider_id)?->name ?? 'Rider';
                    $collectionMethod = $order->balanceCollectionMethodLabel();

                    AppNotification::create([
                        'user_id' => $order->rider_id,
                        'title' => 'Delivery Completed — Commission Earned',
                        'message' => "Order {$order->order_number} ({$collectionMethod}) was marked Delivered. Commission earned: ₱{$commFormatted} ({$orderCalc['tier_label']}).",
                        'link' => route('rider.dashboard'),
                        'is_read' => false,
                    ]);

                    AuditLog::create([
                        'user_id' => auth()->id(),
                        'action' => 'RIDER_COMMISSION_EARNED',
                        'details' => "Rider {$assignedRiderName} earned ₱{$commFormatted} ({$orderCalc['tier_label']}) commission for delivered Order {$order->order_number} ({$collectionMethod}, Base: ₱" . number_format($commBase, 2) . ")" . ($linkedReservation ? " [Reservation {$linkedReservation->reservation_code}]" : ''),
                        'ip_address' => $request->ip(),
                    ]);
                } else {
                    $delivery = Delivery::where('order_id', $order->id)->first();
                    if ($delivery) {
                        $delivery->update([
                            'delivery_status' => 'Delivered',
                            'delivered_at' => $delivery->delivered_at ?? $nowManila,
                        ]);
                    }
                }
            }

            // Create notification for customer
            $customerMsg = in_array($newStatus, ['Cancelled', 'Cancelled by Customer'])
                ? "Your order {$order->order_number} has been marked as {$newStatus}. Reason: {$cancellationReason}"
                : "Your order {$order->order_number} status has been updated to '{$newStatus}'.";

            AppNotification::create([
                'user_id' => $order->customer_id,
                'title' => "Order {$newStatus}",
                'message' => $customerMsg,
                'link' => route('customer.orders.show', $order->id),
                'is_read' => false,
            ]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'ORDER_STATUS_CHANGED',
                'details' => "Updated order {$order->order_number} status from {$oldStatus} to {$newStatus}" . (in_array($newStatus, ['Cancelled', 'Cancelled by Customer']) ? ". Reason: {$cancellationReason}" : ""),
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            return redirect()->route('admin.orders.show', $order->id)->with('success', "Order status successfully updated to {$newStatus}.");

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Status update failed: ' . $e->getMessage());
        }
    }

    public function assignRider(Request $request, Order $order)
    {
        if ($order->order_type !== 'Delivery') {
            return redirect()->back()->with('error', 'Riders can only be assigned to Delivery orders.');
        }

        if ($order->isCancelled() || in_array($order->order_status, ['Delivered', 'Delivered - Pending Remittance', 'Paid & Remitted'], true)) {
            return redirect()->back()->with('error', 'Cannot assign a rider to a completed or cancelled order.');
        }

        if ($order->requiresPaymentApprovalBeforeProceeding()) {
            return redirect()->back()->with('error', "Online payment for Order {$order->order_number} must be verified and approved before assigning a rider.");
        }

        $request->validate([
            'rider_id' => 'required|exists:users,id',
        ]);

        $rider = User::findOrFail($request->rider_id);

        if ($rider->role !== 'rider') {
            return redirect()->back()->with('error', 'Selected user is not registered as a Rider.');
        }

        try {
            DB::beginTransaction();

            $order->update([
                'rider_id' => $rider->id,
                'order_status' => 'Out for Delivery',
            ]);

            // Always create or update the Delivery record so the assignment immediately
            // syncs to the assigned rider's dashboard (and removes it from any previous rider).
            Delivery::updateOrCreate(
                ['order_id' => $order->id],
                [
                    'rider_id' => $rider->id,
                    'delivery_status' => 'Out for Delivery',
                ]
            );

            // Notify Rider
            AppNotification::create([
                'user_id' => $rider->id,
                'title' => 'New Delivery Assigned',
                'message' => "You have been assigned to deliver order {$order->order_number} to {$order->delivery_address}.",
                'link' => route('rider.orders.show', $order->id),
                'is_read' => false,
            ]);

            // Notify Customer
            AppNotification::create([
                'user_id' => $order->customer_id,
                'title' => 'Rider Assigned to Your Order',
                'message' => "Rider {$rider->name} ({$rider->phone}) has been assigned to deliver your order {$order->order_number}.",
                'link' => route('customer.orders.show', $order->id),
                'is_read' => false,
            ]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'ORDER_RIDER_ASSIGNED',
                'details' => "Assigned Rider {$rider->name} to Order {$order->order_number}",
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            return redirect()->route('admin.orders.show', $order->id)->with('success', "Rider {$rider->name} has been assigned to Order #{$order->order_number}.");

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Rider assignment failed: ' . $e->getMessage());
        }
    }

    public function approveReschedule(Request $request, OrderRescheduleRequest $reschedule)
    {
        $reschedule->load(['order.customer', 'order.delivery']);
        $order = $reschedule->order;

        if (!$reschedule->isPending()) {
            return redirect()->back()->with('error', 'This reschedule request has already been reviewed.');
        }

        if (!$order || !$order->canBeRescheduled()) {
            return redirect()->back()->with('error', 'This order can no longer be rescheduled because it is already delivered or cancelled.');
        }

        $adminNote = trim((string) $request->input('admin_note', '')) ?: null;

        try {
            DB::beginTransaction();

            $order->update([
                'schedule_date' => $reschedule->requested_schedule_date->toDateString(),
                'schedule_time' => $reschedule->requested_schedule_time,
            ]);

            $reschedule->update([
                'status' => OrderRescheduleRequest::STATUS_APPROVED,
                'admin_note' => $adminNote,
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);

            $newScheduleLabel = $reschedule->formattedRequestedSchedule();

            // Notify Customer
            if ($order->customer_id) {
                AppNotification::create([
                    'user_id' => $order->customer_id,
                    'title' => 'Order Reschedule Approved',
                    'message' => "Your reschedule request for Order {$order->order_number} was approved. New schedule: {$newScheduleLabel}." . ($adminNote ? " Note: {$adminNote}" : ''),
                    'link' => route('customer.orders.show', $order->id),
                    'is_read' => false,
                ]);
            }

            // Notify assigned Rider
            $assignedRiderId = $order->rider_id ?? $order->delivery?->rider_id;
            if ($assignedRiderId) {
                AppNotification::create([
                    'user_id' => $assignedRiderId,
                    'title' => 'Delivery Schedule Updated',
                    'message' => "Order {$order->order_number} has been rescheduled to {$newScheduleLabel}.",
                    'link' => route('rider.orders.show', $order->id),
                    'is_read' => false,
                ]);
            }

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'ORDER_RESCHEDULE_APPROVED',
                'details' => "Approved reschedule for Order {$order->order_number} to {$newScheduleLabel}",
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            return redirect()->back()->with('success', "Reschedule approved! Order {$order->order_number} updated to {$newScheduleLabel}.");
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Failed to approve reschedule: ' . $e->getMessage());
        }
    }

    public function rejectReschedule(Request $request, OrderRescheduleRequest $reschedule)
    {
        $reschedule->load(['order.customer']);
        $order = $reschedule->order;

        if (!$reschedule->isPending()) {
            return redirect()->back()->with('error', 'This reschedule request has already been reviewed.');
        }

        $adminNote = trim((string) $request->input('admin_note', '')) ?: null;

        try {
            DB::beginTransaction();

            $reschedule->update([
                'status' => OrderRescheduleRequest::STATUS_REJECTED,
                'admin_note' => $adminNote,
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);

            if ($order && $order->customer_id) {
                AppNotification::create([
                    'user_id' => $order->customer_id,
                    'title' => 'Order Reschedule Rejected',
                    'message' => "Your reschedule request for Order {$order->order_number} was not approved. Original schedule remains." . ($adminNote ? " Reason: {$adminNote}" : ''),
                    'link' => route('customer.orders.show', $order->id),
                    'is_read' => false,
                ]);
            }

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'ORDER_RESCHEDULE_REJECTED',
                'details' => "Rejected reschedule for Order " . ($order?->order_number ?? $reschedule->order_id) . ($adminNote ? ". Note: {$adminNote}" : ''),
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            return redirect()->back()->with('success', 'Reschedule request rejected and customer notified.');
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Failed to reject reschedule: ' . $e->getMessage());
        }
    }
}
