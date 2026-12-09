<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'customer_id',
        'rider_id',
        'remittance_id',
        'order_type',
        'payment_method',
        'payment_status',
        'payment_channel',
        'xendit_invoice_id',
        'xendit_invoice_url',
        'paid_at',
        'delivery_address',
        'schedule_date',
        'schedule_time',
        'subtotal',
        'delivery_fee',
        'total_amount',
        'down_payment_paid',
        'pending_balance',
        'order_status',
        'cancelled_after_arrival',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'schedule_date' => 'date',
            'subtotal' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'down_payment_paid' => 'decimal:2',
            'pending_balance' => 'decimal:2',
            'cancelled_after_arrival' => 'boolean',
            'paid_at' => 'datetime',
        ];
    }

    public function isPaid(): bool
    {
        return strtolower((string) $this->payment_status) === 'paid';
    }

    public function isPaymentRejected(): bool
    {
        return strtolower((string) $this->payment_status) === 'rejected';
    }

    public function isOnlinePayment(): bool
    {
        return in_array(strtolower((string) $this->payment_method), ['online', 'gcash', 'xendit'], true);
    }

    public function isXenditPayment(): bool
    {
        return strtolower((string) $this->payment_method) === 'xendit';
    }

    public function paymentReceiptPath(): ?string
    {
        if ($this->isXenditPayment()) {
            return null;
        }

        $path = trim((string) ($this->xendit_invoice_url ?? ''));

        return $path !== '' && str_starts_with($path, 'order-receipts/') ? $path : null;
    }

    public function hasPaymentReceipt(): bool
    {
        return $this->paymentReceiptPath() !== null;
    }

    public function paymentReceiptUrl(): ?string
    {
        $path = $this->paymentReceiptPath();

        return $path ? asset('storage/' . $path) : null;
    }

    public function paymentDate(): ?\Carbon\Carbon
    {
        return $this->paid_at ?? $this->created_at;
    }

    public function isPaymentPendingVerification(): bool
    {
        return $this->isOnlinePayment()
            && !$this->isXenditPayment()
            && !$this->isPaid()
            && !$this->isPaymentRejected();
    }

    public function paymentRejectionReason(): ?string
    {
        if ($this->isXenditPayment() || !$this->isPaymentRejected()) {
            return null;
        }

        $raw = trim((string) ($this->xendit_invoice_id ?? ''));
        if ($raw === '') {
            return null;
        }

        if (str_starts_with($raw, 'rejected:')) {
            $reason = trim(substr($raw, strlen('rejected:')));
            return $reason !== '' ? $reason : null;
        }

        return $raw;
    }

    public function requiresPaymentApprovalBeforeProceeding(): bool
    {
        return $this->isOnlinePayment() && !$this->isPaid();
    }

    public function paymentStatusLabel(): string
    {
        if ($this->isPaid()) {
            return 'Paid';
        }

        if ($this->isPaymentRejected()) {
            return 'Payment Rejected';
        }

        if ($this->isOnlinePayment()) {
            return 'Pending Verification';
        }

        return $this->order_type === 'Pickup' ? 'Cash at Store' : 'Cash on Delivery';
    }

    public function paymentStatusBadgeClasses(): string
    {
        if ($this->isPaid()) {
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        }

        if ($this->isPaymentRejected()) {
            return 'bg-rose-50 text-rose-700 border-rose-200';
        }

        if ($this->isOnlinePayment()) {
            return 'bg-amber-50 text-amber-800 border-amber-200';
        }

        return 'bg-slate-100 text-slate-700 border-slate-200';
    }

    public function paymentMethodLabel(): string
    {
        return match (strtolower((string) $this->payment_method)) {
            'online', 'gcash' => 'Online Payment (GCash QR)',
            'xendit' => 'Online Payment (Xendit)',
            'reservation_prepaid' => 'Reservation (Prepaid)',
            'cash' => 'Cash (Walk-in)',
            default => $this->order_type === 'Pickup' ? 'Cash on Delivery (Store Pickup)' : 'Cash on Delivery (COD)',
        };
    }

    public function isReservationOrder(): bool
    {
        return (float) ($this->down_payment_paid ?? 0) > 0
            || $this->pending_balance !== null
            || ($this->relationLoaded('reservation') && $this->reservation !== null);
    }

    /**
     * Check if this order is cancelled (either cancelled by customer or admin).
     */
    public function isCancelled(): bool
    {
        return in_array($this->order_status, ['Cancelled', 'Cancelled by Customer']);
    }

    /**
     * Check if this order was cancelled specifically by the customer.
     */
    public function isCancelledByCustomer(): bool
    {
        if ($this->order_status === 'Cancelled by Customer') {
            return true;
        }

        if ($this->order_status === 'Cancelled') {
            $reason = strtolower($this->cancellation_reason ?? '');
            if (
                str_contains($reason, 'customer') ||
                str_contains($reason, 'changed my mind') ||
                str_contains($reason, 'wrong item') ||
                str_contains($reason, 'schedule is too late') ||
                str_contains($reason, 'change delivery address') ||
                str_contains($reason, 'alternative product')
            ) {
                return true;
            }

            // Check if an audit log exists for customer cancellation
            return \App\Models\AuditLog::where('action', 'ORDER_CANCELLED_BY_CUSTOMER')
                ->where('details', 'like', "%{$this->order_number}%")
                ->exists();
        }

        return false;
    }

    /**
     * Check if this order has actually been dispatched for delivery.
     * Pickup and Walk-in orders are fulfillment at store and never dispatched.
     * Delivery orders are dispatched when assigned to a rider and marked Out for Delivery.
     */
    public function isDispatched(): bool
    {
        // Pickup and Walk-in orders are never dispatched
        if (in_array($this->order_type, ['Pickup', 'Walk-in'])) {
            return false;
        }

        // Explicit status check
        if (in_array($this->order_status, ['Out for Delivery', 'Dispatched'])) {
            return true;
        }

        // Post-arrival cancellation incident implies rider was dispatched
        if ($this->cancelled_after_arrival) {
            return true;
        }

        // Associated delivery record check
        $delivery = $this->relationLoaded('delivery') ? $this->delivery : $this->delivery()->first();
        if ($delivery) {
            if ($delivery->arrived_at !== null || $delivery->cancelled_after_arrival) {
                return true;
            }
            if (in_array($delivery->delivery_status, ['Out for Delivery', 'Dispatched', 'Delivered'])) {
                return true;
            }
            if ($delivery->rider_id !== null && !in_array($delivery->delivery_status, ['Pending', 'Assigned'])) {
                return true;
            }
        }

        // Reservation converted with dispatched timestamp
        $reservation = $this->relationLoaded('reservation') ? $this->reservation : $this->reservation()->first();
        if ($reservation && $reservation->dispatched_at !== null) {
            return true;
        }

        return false;
    }

    /**
     * Whether this order has been delivered by the rider or completed at store.
     */
    public function isDelivered(): bool
    {
        return in_array($this->order_status, ['Delivered', 'Delivered - Pending Remittance', 'Paid & Remitted'], true)
            || ($this->relationLoaded('delivery') && $this->delivery?->delivery_status === 'Delivered');
    }

    /**
     * Return the human-readable status badge label for the Admin UI and customer views.
     */
    public function statusBadgeLabel(): string
    {
        if ($this->isCancelledByCustomer()) {
            return 'Cancelled by Customer';
        }

        if ($this->isDelivered()) {
            return 'Delivered';
        }

        return $this->order_status;
    }

    /**
     * Return CSS classes for status badges.
     */
    public function statusBadgeClasses(): string
    {
        if ($this->isCancelledByCustomer()) {
            return 'bg-rose-50 text-rose-700 border-rose-200';
        }

        if ($this->isDelivered()) {
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        }

        return match ($this->order_status) {
            'Pending' => 'bg-amber-50 text-amber-700 border-amber-100',
            'Confirmed' => 'bg-sky-50 text-sky-700 border-sky-100',
            'Preparing' => 'bg-indigo-50 text-indigo-700 border-indigo-100',
            'Ready for Pickup' => 'bg-emerald-50 text-emerald-700 border-emerald-100',
            'Out for Delivery' => 'bg-purple-50 text-purple-700 border-purple-100',
            'Arrived at Destination' => 'bg-teal-50 text-teal-700 border-teal-200',
            'Cancelled' => 'bg-rose-50 text-rose-600 border-rose-100',
            default => 'bg-slate-50 text-slate-600 border-slate-200',
        };
    }

    /**
     * Exact cash-on-delivery (COD) amount the rider must collect upon handover and remit to admin.
     * - Paid orders: ₱0.00
     * - Converted reservation deliveries: pending_balance (Total Amount - Down Payment Paid)
     * - Standard COD orders: total_amount
     */
    public function collectibleCodAmount(): float
    {
        if ($this->isPaid()) {
            return 0.00;
        }

        if ($this->pending_balance !== null) {
            return round(max(0.0, (float) $this->pending_balance), 2);
        }

        if (strtolower((string) $this->payment_method) === 'cod') {
            return round(max(0.0, (float) $this->total_amount), 2);
        }

        return 0.00;
    }

    public function hasPendingBalance(): bool
    {
        return $this->collectibleCodAmount() > 0;
    }

    /**
     * Rider commission is always calculated on the full total order amount (including delivery fee).
     */
    public function hasDownpaymentCommissionBase(): bool
    {
        return false;
    }

    /**
     * Amount used to calculate the rider's delivery commission:
     * ₱25 for regular orders (< ₱3,000) and ₱50 for orders worth ₱3,000 or more.
     */
    public function riderCommissionBaseAmount(): float
    {
        return round(max(0.0, (float) $this->total_amount), 2);
    }

    /**
     * Human-readable label for how the remaining balance (or order payment) was collected.
     */
    public function balanceCollectionMethodLabel(): string
    {
        $channel = trim((string) ($this->payment_channel ?? ''));
        if ($channel !== '') {
            return match (strtolower($channel)) {
                'gcash', 'gcash transfer' => 'GCash',
                'cash' => 'Cash',
                'card' => 'Card',
                'other' => 'Other',
                default => $channel,
            };
        }

        return $this->paymentMethodLabel();
    }

    public const MINIMUM_ONLINE_ORDER_SUBTOTAL = 300.00;

    public const MINIMUM_DELIVERY_SUBTOTAL = 300.00;

    public const DELIVERY_FEE = 25.00;

    public const FREE_DELIVERY_THRESHOLD = 3000.00;

    public const BULK_DISCOUNT_MIN_QTY = 12;

    public const BULK_DISCOUNT_RATE = 0.05;

    /**
     * Calculate line pricing with automatic 5% bulk order discount per dozen (12 pieces).
     * 12 pcs = 5%, 24 pcs = 10%, 36 pcs = 15%, etc.
     *
     * @return array{unit_price: float, quantity: int, dozens: int, discount_percentage: int, raw_subtotal: float, discount_rate: float, discount_amount: float, subtotal: float, has_bulk_discount: bool}
     */
    public static function calculateLinePricing(float $unitPrice, int $quantity): array
    {
        $qty = max(0, $quantity);
        $cleanUnitPrice = round(max(0.0, $unitPrice), 2);
        $rawSubtotal = round($cleanUnitPrice * $qty, 2);
        $dozens = intdiv($qty, self::BULK_DISCOUNT_MIN_QTY);
        $discountPercentage = min(100, $dozens * 5);
        $discountRate = $discountPercentage / 100;
        $hasBulkDiscount = $dozens >= 1;
        $discountAmount = $hasBulkDiscount ? round($rawSubtotal * $discountRate, 2) : 0.00;
        $subtotal = round(max(0.0, $rawSubtotal - $discountAmount), 2);

        return [
            'unit_price' => $cleanUnitPrice,
            'quantity' => $qty,
            'dozens' => $dozens,
            'discount_percentage' => $discountPercentage,
            'raw_subtotal' => $rawSubtotal,
            'discount_rate' => $discountRate,
            'discount_amount' => $discountAmount,
            'subtotal' => $subtotal,
            'has_bulk_discount' => $hasBulkDiscount,
        ];
    }

    public const MINIMUM_ONLINE_ORDER_POLICY = 'Store Pick-up has no minimum order amount and no delivery fee. Home Delivery requires a minimum order of ₱300.00 with a ₱25.00 delivery fee.';

    /**
     * Check whether the given product subtotal meets the minimum requirement for Home Delivery.
     */
    public static function meetsMinimumOnlineOrder(float $subtotal): bool
    {
        return round($subtotal, 2) >= self::MINIMUM_DELIVERY_SUBTOTAL;
    }

    /**
     * Alias specifically for delivery eligibility checks.
     */
    public static function meetsDeliveryMinimum(float $subtotal): bool
    {
        return self::meetsMinimumOnlineOrder($subtotal);
    }

    /**
     * Calculate the remaining product subtotal needed to unlock Home Delivery.
     */
    public static function remainingForMinimumOnlineOrder(float $subtotal): float
    {
        return max(0.00, round(self::MINIMUM_DELIVERY_SUBTOTAL - round($subtotal, 2), 2));
    }

    /**
     * Calculate delivery fee based on fulfillment type and subtotal.
     * - Pick-up / Walk-in: ₱0.00 (Free)
     * - Delivery: ₱0.00 (Free) when subtotal is ₱3,000.00 or more; otherwise ₱25.00 flat fee
     */
    public static function calculateDeliveryFee(float $subtotal, string $orderType = 'Delivery'): float
    {
        if ($orderType !== 'Delivery') {
            return 0.00;
        }

        return round($subtotal, 2) >= self::FREE_DELIVERY_THRESHOLD ? 0.00 : self::DELIVERY_FEE;
    }

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::created(function (Order $order) {
            try {
                broadcast(new \App\Events\OrderUpdated($order, 'created'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Order broadcast failed: ' . $e->getMessage());
            }
        });

        static::updated(function (Order $order) {
            try {
                broadcast(new \App\Events\OrderUpdated($order, 'updated'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Order broadcast failed: ' . $e->getMessage());
            }
        });
    }

    /**
     * Get the customer who placed this order.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /**
     * Get the rider assigned to this order.
     */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    /**
     * Get the remittance record associated with this order.
     */
    public function remittance(): BelongsTo
    {
        return $this->belongsTo(RiderRemittance::class, 'remittance_id');
    }

    /**
     * Get the items in this order.
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Get the delivery record for this order.
     */
    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    /**
     * Get the sale record for this order.
     */
    public function sale(): HasOne
    {
        return $this->hasOne(Sale::class);
    }

    public function reservation(): HasOne
    {
        return $this->hasOne(Reservation::class, 'order_id');
    }

    public function chatThread(): MorphOne
    {
        return $this->morphOne(ChatThread::class, 'chatable');
    }

    public function rescheduleRequests(): HasMany
    {
        return $this->hasMany(OrderRescheduleRequest::class)->latest('id');
    }

    public function latestRescheduleRequest(): HasOne
    {
        return $this->hasOne(OrderRescheduleRequest::class)->latestOfMany();
    }

    /**
     * Only allow rescheduling for orders that have not yet been delivered or cancelled.
     */
    public function canBeRescheduled(): bool
    {
        $blockedStatuses = [
            'Delivered',
            'Delivered - Pending Remittance',
            'Paid & Remitted',
            'Cancelled',
            'Cancelled by Customer',
        ];

        if (in_array($this->order_status, $blockedStatuses, true)) {
            return false;
        }

        if ($this->order_type === 'Walk-in') {
            return false;
        }

        return true;
    }

    public function hasPendingRescheduleRequest(): bool
    {
        if ($this->relationLoaded('latestRescheduleRequest')) {
            return (bool) ($this->latestRescheduleRequest && $this->latestRescheduleRequest->isPending());
        }

        return $this->rescheduleRequests()
            ->where('status', OrderRescheduleRequest::STATUS_PENDING)
            ->exists();
    }

    public function unreadChatCountFor(string $viewerRole): int
    {
        if (!$this->relationLoaded('chatThread')) {
            $this->load('chatThread');
        }

        return $this->chatThread ? $this->chatThread->unreadCountForRole($viewerRole) : 0;
    }

    /**
     * Generate a unique order number.
     */
    public static function generateOrderNumber(): string
    {
        $prefix = 'DB-' . date('Ymd');
        $lastOrder = static::where('order_number', 'like', $prefix . '%')
            ->orderBy('id', 'desc')
            ->first();

        if ($lastOrder) {
            $lastNumber = (int) substr($lastOrder->order_number, -4);
            $newNumber = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT);
        } else {
            $newNumber = '0001';
        }

        return $prefix . '-' . $newNumber;
    }
}
