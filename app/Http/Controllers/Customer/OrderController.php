<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderRescheduleRequest;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\InventoryService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OrderController extends Controller
{
    public function index()
    {
        $relations = ['orderItems.product'];
        if (Schema::hasTable('order_reschedule_requests')) {
            $relations[] = 'latestRescheduleRequest';
        }

        $orders = Order::with($relations)
            ->where('customer_id', auth()->id())
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return view('customer.orders.index', compact('orders'));
    }

    public function show(Order $order)
    {
        if ($order->customer_id !== auth()->id()) {
            abort(403);
        }

        $relations = ['orderItems.product', 'rider'];
        if (Schema::hasTable('order_reschedule_requests')) {
            $relations[] = 'latestRescheduleRequest';
            $relations[] = 'rescheduleRequests';
        }
        $order->load($relations);

        return view('customer.orders.show', compact('order'));
    }

    public function requestReschedule(Request $request, Order $order)
    {
        if ($order->customer_id !== auth()->id()) {
            abort(403);
        }

        if (!$order->canBeRescheduled()) {
            return redirect()->back()->with('error', 'Delivered or cancelled orders cannot be rescheduled.');
        }

        if ($order->hasPendingRescheduleRequest()) {
            return redirect()->back()->with('error', 'You already have a pending reschedule request for this order.');
        }

        $nowManila = Carbon::now('Asia/Manila');
        $todayManila = $nowManila->toDateString();
        $todayMinutes = ($nowManila->hour * 60) + $nowManila->minute;
        $storeOpenMinutes = 8 * 60;   // 08:00 AM
        $storeCloseMinutes = 17 * 60; // 05:00 PM
        $minAllowedDate = $todayMinutes >= $storeCloseMinutes
            ? $nowManila->copy()->addDay()->toDateString()
            : $todayManila;

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'requested_schedule_date' => ['required', 'date_format:Y-m-d'],
            'requested_schedule_time' => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'requested_schedule_date.required' => 'Please select a valid delivery date.',
            'requested_schedule_date.date_format' => 'Please select a valid delivery date.',
            'requested_schedule_time.required' => 'Please select an available delivery time within store hours (8:00 AM – 5:00 PM).',
            'requested_schedule_time.regex' => 'Please select a valid delivery time within store hours (8:00 AM – 5:00 PM).',
        ]);

        $validator->after(function ($validator) use ($request, $nowManila, $todayManila, $todayMinutes, $storeOpenMinutes, $storeCloseMinutes, $minAllowedDate) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $dateStr = (string) $request->input('requested_schedule_date');
            $rawTime = (string) $request->input('requested_schedule_time');
            $timeHi = substr($rawTime, 0, 5);

            try {
                $requestedDate = Carbon::createFromFormat('Y-m-d', $dateStr, 'Asia/Manila')->startOfDay();
                $requestedDateTime = Carbon::createFromFormat('Y-m-d H:i', "{$dateStr} {$timeHi}", 'Asia/Manila');
            } catch (\Throwable $e) {
                $validator->errors()->add('requested_schedule_date', 'Invalid date or time selected. Please choose another available date and time.');
                return;
            }

            // 1. Never allow past dates
            if ($requestedDate->lt($nowManila->copy()->startOfDay())) {
                $validator->errors()->add('requested_schedule_date', 'You cannot schedule an order for a past date. Please choose another available date and time.');
                return;
            }

            // 2. Reject current date when no valid delivery slot remains today (past 5:00 PM)
            if ($dateStr === $todayManila && $todayMinutes >= $storeCloseMinutes) {
                $validator->errors()->add('requested_schedule_date', 'No delivery slots remain for today (store hours: 8:00 AM – 5:00 PM). Please choose ' . Carbon::parse($minAllowedDate)->format('M d, Y') . ' or a later date.');
                return;
            }

            // 3. Enforce store operating hours (8:00 AM – 5:00 PM)
            $requestedMinutes = ($requestedDateTime->hour * 60) + $requestedDateTime->minute;
            if ($requestedMinutes < $storeOpenMinutes || $requestedMinutes > $storeCloseMinutes) {
                $validator->errors()->add('requested_schedule_time', 'Selected time is outside store operating hours (8:00 AM – 5:00 PM). Please choose an available time.');
                return;
            }

            // 4. Prevent selecting a time slot that has already passed today
            if ($requestedDateTime->lte($nowManila)) {
                $validator->errors()->add('requested_schedule_time', 'That delivery time has already passed. Please choose an upcoming time within store hours (8:00 AM – 5:00 PM) or a future date.');
            }
        });

        if ($validator->fails()) {
            return redirect()->route('customer.orders.show', $order->id)
                ->withErrors($validator)
                ->withInput();
        }

        $validated = $validator->validated();
        $normalizedTime = substr($validated['requested_schedule_time'], 0, 5);

        try {
            DB::beginTransaction();

            $reschedule = OrderRescheduleRequest::create([
                'order_id' => $order->id,
                'customer_id' => auth()->id(),
                'current_schedule_date' => $order->schedule_date,
                'current_schedule_time' => $order->schedule_time,
                'requested_schedule_date' => $validated['requested_schedule_date'],
                'requested_schedule_time' => $normalizedTime,
                'reason' => trim((string) ($validated['reason'] ?? '')) ?: null,
                'status' => OrderRescheduleRequest::STATUS_PENDING,
            ]);

            $requestedLabel = $reschedule->formattedRequestedSchedule();
            $customerName = auth()->user()->name;

            $admins = User::where('role', 'admin')->get();
            foreach ($admins as $admin) {
                AppNotification::create([
                    'user_id' => $admin->id,
                    'title' => 'Order Reschedule Request',
                    'message' => "{$customerName} requested to reschedule Order {$order->order_number} to {$requestedLabel}.",
                    'link' => route('admin.orders.show', $order->id),
                    'is_read' => false,
                ]);
            }

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'ORDER_RESCHEDULE_REQUESTED',
                'details' => "Customer requested reschedule for Order {$order->order_number} to {$requestedLabel}",
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            return redirect()->route('customer.orders.show', $order->id)
                ->with('success', "Reschedule request submitted for {$requestedLabel}. Waiting for admin approval.");
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Could not submit reschedule request: ' . $e->getMessage());
        }
    }

    public function cancel(Request $request, Order $order)
    {
        if ($order->customer_id !== auth()->id()) {
            abort(403);
        }

        if ($order->order_status !== 'Pending') {
            return redirect()->back()->with('error', 'Only pending orders can be cancelled.');
        }

        $request->validate([
            'cancellation_reason' => 'nullable|string|max:255',
        ]);

        $reason = trim($request->input('cancellation_reason')) ?: 'Cancelled by customer';

        try {
            DB::beginTransaction();

            $order->update([
                'order_status' => 'Cancelled',
                'cancellation_reason' => $reason,
            ]);

            // Restore stock back using FIFO stock additions
            foreach ($order->orderItems as $item) {
                InventoryService::addStock(
                    $item->product_id, 
                    $item->quantity, 
                    $item->product->expiration_date, 
                    "Order Cancelled #{$order->order_number}: {$reason}"
                );
            }

            // Notification for customer
            AppNotification::create([
                'user_id' => auth()->id(),
                'title' => 'Order Cancelled',
                'message' => "You have cancelled your order {$order->order_number}. Reason: {$reason}",
                'link' => route('customer.orders.show', $order->id),
                'is_read' => false,
            ]);

            // Notification for admins
            $admins = User::where('role', 'admin')->get();
            foreach ($admins as $admin) {
                AppNotification::create([
                    'user_id' => $admin->id,
                    'title' => 'Order Cancelled by Customer',
                    'message' => "Order {$order->order_number} was cancelled by " . auth()->user()->name . ". Reason: {$reason}",
                    'link' => route('admin.orders.show', $order->id),
                    'is_read' => false,
                ]);
            }

            // Notification for assigned rider if delivery was in progress
            if ($order->rider_id) {
                AppNotification::create([
                    'user_id' => $order->rider_id,
                    'title' => 'Assigned Delivery Cancelled',
                    'message' => "Order {$order->order_number} assigned to you was cancelled by customer {$order->customer->name}. Reason: {$reason}",
                    'link' => route('rider.dashboard'),
                    'is_read' => false,
                ]);
            }

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'ORDER_CANCELLED_BY_CUSTOMER',
                'details' => "Customer cancelled order: {$order->order_number}. Reason: {$reason}",
                'ip_address' => request()->ip(),
            ]);

            DB::commit();

            return redirect()->route('customer.orders.show', $order->id)->with('success', 'Order has been cancelled.');
            
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Cancellation failed: ' . $e->getMessage());
        }
    }

    public function reuploadPaymentReceipt(Request $request, Order $order)
    {
        if ($order->customer_id !== auth()->id()) {
            abort(403);
        }

        if (!$order->isOnlinePayment() || $order->isXenditPayment()) {
            return redirect()->back()->with('error', 'This order does not require an uploaded online payment receipt.');
        }

        if ($order->isCancelled()) {
            return redirect()->back()->with('error', 'Cannot upload a payment receipt for a cancelled order.');
        }

        if ($order->isPaid()) {
            return redirect()->route('customer.orders.show', $order->id)->with('success', 'Your payment has already been verified and marked as Paid.');
        }

        if (!$order->isPaymentRejected() && $order->hasPaymentReceipt()) {
            return redirect()->back()->with('error', 'Only one payment receipt image is allowed per order. Your uploaded receipt is currently awaiting admin review.');
        }

        if (is_array($request->file('payment_receipt'))) {
            return redirect()->back()->withErrors([
                'payment_receipt' => 'Only one payment receipt image can be uploaded per order.',
            ]);
        }

        $request->validate([
            'payment_receipt' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'payment_receipt.required' => 'Please choose a screenshot or image of your payment receipt.',
            'payment_receipt.image' => 'The uploaded file must be a valid image (JPG, PNG, or WEBP).',
            'payment_receipt.mimes' => 'The payment receipt must be a JPG, JPEG, PNG, or WEBP image.',
            'payment_receipt.max' => 'The payment receipt image may not be larger than 5 MB.',
        ]);

        $newReceiptPath = null;
        $oldReceiptPath = $order->paymentReceiptPath();

        try {
            $newReceiptPath = $request->file('payment_receipt')->store('order-receipts', 'public');

            DB::beginTransaction();

            $order->update([
                'xendit_invoice_url' => $newReceiptPath,
                'payment_status' => 'pending',
                'paid_at' => null,
                'xendit_invoice_id' => null,
            ]);

            $admins = User::where('role', 'admin')->get();
            foreach ($admins as $admin) {
                AppNotification::create([
                    'user_id' => $admin->id,
                    'title' => 'New Payment Receipt Uploaded',
                    'message' => auth()->user()->name . " uploaded a new payment receipt for Order #{$order->order_number}. Please review and approve or reject.",
                    'link' => route('admin.orders.show', $order->id),
                    'is_read' => false,
                ]);
            }

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'ORDER_PAYMENT_RECEIPT_REUPLOADED',
                'details' => "Customer uploaded a new payment receipt for Order {$order->order_number}",
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            if ($oldReceiptPath && $oldReceiptPath !== $newReceiptPath && \Illuminate\Support\Facades\Storage::disk('public')->exists($oldReceiptPath)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($oldReceiptPath);
            }

            return redirect()->route('customer.orders.show', $order->id)
                ->with('success', 'New payment receipt uploaded! It has been sent to the admin for verification.');
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($newReceiptPath && \Illuminate\Support\Facades\Storage::disk('public')->exists($newReceiptPath)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($newReceiptPath);
            }
            return redirect()->back()->with('error', 'Failed to upload payment receipt: ' . $e->getMessage());
        }
    }
}
