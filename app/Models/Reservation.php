<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Reservation extends Model
{
    use HasFactory;

    public const MIN_QUANTITY = 15;
    public const DOWN_PAYMENT_RATE = 0.50;
    public const MINIMUM_DELIVERY_SUBTOTAL = 300.00;
    public const FREE_DELIVERY_THRESHOLD = 3000.00;
    public const STANDARD_DELIVERY_FEE = 25.00;
    public const STORE_OPEN_HOUR = 8;
    public const STORE_CLOSE_HOUR = 17;
    public const MIN_PREPARATION_MINUTES = 30;
    public const BULK_40_MIN_QUANTITY = 40;
    public const BULK_40_PREPARATION_MINUTES = 120; // 2 hours (40–70 pcs)
    public const BULK_70_MAX_QUANTITY = 70;
    public const BULK_100_MAX_QUANTITY = 100;
    public const BULK_100_PREPARATION_MINUTES = 180; // 3 hours (71–100 pcs)
    public const BULK_BETWEEN_PREPARATION_MINUTES = 240; // 4 hours (101–299 pcs)
    public const BULK_300_MIN_QUANTITY = 300;
    public const BULK_400_MAX_QUANTITY = 400;
    public const BULK_300_PREPARATION_MINUTES = 300; // 5 hours (300–400 pcs)
    public const STORE_TIMEZONE = 'Asia/Manila';
    public const META_MARKER_START = '<!--RES_META:';
    public const META_MARKER_END = '-->';

    public const CUSTOMER_STATUS_PENDING = 'Pending';
    public const CUSTOMER_STATUS_PREPARING = 'Preparing';

    public const PAYMENT_PREF_PARTIAL = 'partial';
    public const PAYMENT_PREF_FULL = 'full';

    public const DP_METHOD_GCASH = 'GCash';
    public const DP_METHOD_CASH = 'Cash at Store';
    public const DP_METHOD_COD = 'Cash on Delivery';
    public const DOWNPAYMENT_METHODS = [
        self::DP_METHOD_GCASH,
        self::DP_METHOD_CASH,
        self::DP_METHOD_COD,
    ];

    public const DP_PROOF_PENDING = 'pending_verification';
    public const DP_PROOF_APPROVED = 'approved';
    public const DP_PROOF_REJECTED = 'rejected';
    public const DP_PROOF_PAY_AT_STORE = 'pay_at_store';
    public const DP_PROOF_COD = 'cash_on_delivery';

    public const FULFILLMENT_PICKUP = 'Pickup';
    public const FULFILLMENT_DELIVERY = 'Delivery';

    public const STATUS_PENDING = 'Pending';
    public const STATUS_CONFIRMED = 'Confirmed';
    public const STATUS_READY = 'Ready for Pickup';
    public const STATUS_OUT_FOR_DELIVERY = 'Out for Delivery';
    public const STATUS_COMPLETED = 'Completed';
    public const STATUS_CANCELLED = 'Cancelled';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_CONFIRMED,
        self::STATUS_READY,
        self::STATUS_OUT_FOR_DELIVERY,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    public const ALLOCATED_STATUSES = [
        self::STATUS_CONFIRMED,
        self::STATUS_READY,
        self::STATUS_OUT_FOR_DELIVERY,
    ];

    public const PAYMENT_UNPAID = 'Unpaid';
    public const PAYMENT_PARTIAL = 'Partially Paid';
    public const PAYMENT_PAID = 'Fully Paid';

    public const PAYMENT_STATUSES = [
        self::PAYMENT_UNPAID,
        self::PAYMENT_PARTIAL,
        self::PAYMENT_PAID,
    ];

    public const CANCELLED_BY_CUSTOMER = 'customer';
    public const CANCELLED_BY_BUSINESS = 'business';

    public const CANCELLATION_INITIATORS = [
        self::CANCELLED_BY_CUSTOMER,
        self::CANCELLED_BY_BUSINESS,
    ];

    public const REFUND_PENDING = 'Pending';
    public const REFUND_COMPLETED = 'Completed';
    public const REFUND_NOT_APPLICABLE = 'Not Applicable';

    public const REFUND_STATUSES = [
        self::REFUND_PENDING,
        self::REFUND_COMPLETED,
        self::REFUND_NOT_APPLICABLE,
    ];

    protected $fillable = [
        'reservation_code',
        'customer_id',
        'customer_name',
        'contact_number',
        'product_id',
        'size',
        'quantity',
        'allocated_quantity',
        'unit_price',
        'total_amount',
        'delivery_fee',
        'down_payment',
        'remaining_balance',
        'payment_status',
        'status',
        'fulfillment_type',
        'delivery_address',
        'rider_id',
        'reservation_date',
        'pickup_date',
        'notes',
        'order_id',
        'created_by',
        'confirmed_at',
        'ready_at',
        'dispatched_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
        'cancellation_initiated_by',
        'applied_fee_percentage',
        'cancellation_fee_amount',
        'refund_amount',
        'refund_status',
        'applied_policy_description',
        'refund_confirmed_at',
        'refund_confirmed_by',
        'refund_method',
        'refund_reference',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'allocated_quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'down_payment' => 'decimal:2',
            'remaining_balance' => 'decimal:2',
            'applied_fee_percentage' => 'decimal:2',
            'cancellation_fee_amount' => 'decimal:2',
            'refund_amount' => 'decimal:2',
            'reservation_date' => 'date',
            'pickup_date' => 'date',
            'confirmed_at' => 'datetime',
            'ready_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'refund_confirmed_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    public function refundConfirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refund_confirmed_by');
    }

    public function cashLedgerEntries(): HasMany
    {
        return $this->hasMany(CashLedgerEntry::class, 'reservation_id');
    }

    public function chatThread(): MorphOne
    {
        return $this->morphOne(ChatThread::class, 'chatable');
    }

    public function unreadChatCountFor(string $viewerRole): int
    {
        if (!$this->relationLoaded('chatThread')) {
            $this->load('chatThread');
        }

        return $this->chatThread ? $this->chatThread->unreadCountForRole($viewerRole) : 0;
    }

    public static function generateReservationCode(): string
    {
        $prefix = 'RES-' . now()->format('Ymd');
        $last = static::where('reservation_code', 'like', $prefix . '-%')
            ->orderBy('id', 'desc')
            ->first();

        $nextSeq = 1;
        if ($last) {
            $parts = explode('-', $last->reservation_code);
            $lastNum = (int) end($parts);
            $nextSeq = $lastNum + 1;
        }

        $code = $prefix . '-' . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        while (static::where('reservation_code', $code)->exists()) {
            $nextSeq++;
            $code = $prefix . '-' . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        }

        return $code;
    }

    public static function computePaymentStatus(float $totalAmount, float $downPayment): string
    {
        if ($downPayment <= 0) {
            return self::PAYMENT_UNPAID;
        }

        if ($totalAmount > 0 && $downPayment >= $totalAmount) {
            return self::PAYMENT_PAID;
        }

        return self::PAYMENT_PARTIAL;
    }

    public function isAllocated(): bool
    {
        return in_array($this->status, self::ALLOCATED_STATUSES, true) && $this->allocated_quantity > 0;
    }

    public function canEdit(): bool
    {
        return !in_array($this->status, [self::STATUS_OUT_FOR_DELIVERY, self::STATUS_COMPLETED, self::STATUS_CANCELLED], true);
    }

    /**
     * Customers may edit or update their reservation only while the status is still Pending.
     */
    public function canCustomerEdit(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Customer-facing reservation status strictly limited to "Pending" and "Preparing".
     */
    public function customerStatusLabel(): string
    {
        return $this->status === self::STATUS_PENDING
            ? self::CUSTOMER_STATUS_PENDING
            : self::CUSTOMER_STATUS_PREPARING;
    }

    public function isDelivery(): bool
    {
        return ($this->fulfillment_type ?? self::FULFILLMENT_PICKUP) === self::FULFILLMENT_DELIVERY;
    }

    public function fulfillmentOptionLabel(): string
    {
        return $this->isDelivery() ? 'Delivery' : 'Pick-up';
    }

    public static function meetsDeliveryMinimum(float $productSubtotal): bool
    {
        return round($productSubtotal, 2) >= self::MINIMUM_DELIVERY_SUBTOTAL;
    }

    /**
     * Compute reservation delivery fee:
     * - Pick-up: ₱0.00 (no minimum order, no delivery fee)
     * - Delivery (₱300.00 to ₱2,999.99): ₱25.00 delivery fee
     * - Delivery (₱3,000.00 and above): ₱0.00 (Free Delivery)
     */
    public static function calculateDeliveryFee(float $productSubtotal, string $fulfillmentType = self::FULFILLMENT_PICKUP): float
    {
        if ($fulfillmentType !== self::FULFILLMENT_DELIVERY) {
            return 0.00;
        }

        return round($productSubtotal, 2) >= self::FREE_DELIVERY_THRESHOLD
            ? 0.00
            : self::STANDARD_DELIVERY_FEE;
    }

    public function canConfirm(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function canMarkReady(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
    }

    public function canComplete(): bool
    {
        return in_array($this->status, [self::STATUS_CONFIRMED, self::STATUS_READY], true);
    }

    public function canCancel(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_READY], true);
    }

    public function isPickupDay(?\Carbon\Carbon $now = null): bool
    {
        if (!$this->pickup_date) {
            return false;
        }

        $todayManila = ($now ?? \Carbon\Carbon::now('Asia/Manila'))->toDateString();

        return $this->pickup_date->toDateString() === $todayManila;
    }

    public function canConvertToDelivery(?\Carbon\Carbon $now = null): bool
    {
        return in_array($this->status, [self::STATUS_CONFIRMED, self::STATUS_READY], true)
            && $this->order_id === null
            && $this->isPickupDay($now);
    }

    /**
     * All 30-minute schedule slots within store operating hours (8:00 AM – 5:00 PM).
     */
    public static function availableTimeSlots(): array
    {
        $slots = [];
        for ($minutes = self::STORE_OPEN_HOUR * 60; $minutes <= self::STORE_CLOSE_HOUR * 60; $minutes += 30) {
            $hour = intdiv($minutes, 60);
            $minute = $minutes % 60;
            $value = str_pad((string) $hour, 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) $minute, 2, '0', STR_PAD_LEFT);
            $label = \Carbon\Carbon::createFromTime($hour, $minute, 0, self::STORE_TIMEZONE)->format('g:i A');
            $slots[$value] = $label;
        }

        return $slots;
    }

    /**
     * Required preparation minutes based on available stock and requested quantity (additional pieces needed):
     * - Within available stock (shortage = 0, e.g. 250 reserved out of 300 available): 30 minutes
     * - Additional pieces needed (shortage = max(0, requested - available)):
     *   - Small shortage (1–29 pcs, or <= 50 pcs when available stock >= shortage, e.g. 350 reserved with 300 available = 50 needed): 1 hour
     *   - 30–60 additional pcs (e.g. 40–70 reserved with 10 available): 2 hours
     *   - 61–100 additional pcs (e.g. 71–100 reserved with 10 available): 3 hours
     *   - 101–289 additional pcs: 4 hours
     *   - 290–400 additional pcs (e.g. 300–400 reserved with 10 available): 5 hours
     *   - 401+ additional pcs: 5 hours + 1 hour per additional 100 pieces
     */
    public static function requiredPreparationMinutes(
        int $totalQuantity = 1,
        bool $exceedsAvailableStock = false,
        ?int $shortageQuantity = null,
        ?int $availableStock = null
    ): int {
        $shortage = $shortageQuantity !== null
            ? max(0, $shortageQuantity)
            : ($exceedsAvailableStock ? max(0, $totalQuantity) : 0);

        if (!$exceedsAvailableStock || $shortage === 0) {
            return self::MIN_PREPARATION_MINUTES;
        }

        $avail = $availableStock !== null ? max(0, $availableStock) : 0;

        if ($shortage < 30 || ($shortage <= 50 && $avail >= $shortage)) {
            return 60; // 1 hour
        }

        if ($shortage <= 60) {
            return self::BULK_40_PREPARATION_MINUTES; // 2 hours
        }

        if ($shortage <= 100) {
            return self::BULK_100_PREPARATION_MINUTES; // 3 hours
        }

        if ($shortage < 290) {
            return self::BULK_BETWEEN_PREPARATION_MINUTES; // 4 hours
        }

        if ($shortage <= 400) {
            return self::BULK_300_PREPARATION_MINUTES; // 5 hours
        }

        $extraBlocks = (int) ceil(($shortage - 400) / 100);
        return self::BULK_300_PREPARATION_MINUTES + ($extraBlocks * 60);
    }

    /**
     * Human-readable preparation duration label for the given total pieces and stock availability.
     */
    public static function preparationDurationLabel(
        int $totalQuantity = 1,
        bool $exceedsAvailableStock = false,
        ?int $shortageQuantity = null,
        ?int $availableStock = null
    ): string {
        $minutes = self::requiredPreparationMinutes($totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock);
        if ($minutes >= 60 && $minutes % 60 === 0) {
            $hours = intdiv($minutes, 60);
            return $hours === 1 ? '1 hour' : "{$hours} hours";
        }

        return "{$minutes} minutes";
    }

    /**
     * Earliest permitted same-day reservation timestamp, respecting stock-aware preparation time.
     */
    public static function earliestCutoffForToday(
        ?\Carbon\Carbon $now = null,
        int $totalQuantity = 1,
        bool $exceedsAvailableStock = false,
        ?int $shortageQuantity = null,
        ?int $availableStock = null
    ): \Carbon\Carbon {
        $nowManila = ($now ?? \Carbon\Carbon::now(self::STORE_TIMEZONE))->copy()->setTimezone(self::STORE_TIMEZONE)->second(0);
        $prepMinutes = self::requiredPreparationMinutes($totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock);
        $openTime = $nowManila->copy()->setTime(self::STORE_OPEN_HOUR, 0, 0);

        if ($prepMinutes > self::MIN_PREPARATION_MINUTES) {
            $prepStart = $nowManila->greaterThan($openTime) ? $nowManila : $openTime;
            return $prepStart->copy()->addMinutes($prepMinutes);
        }

        $minAllowed = $nowManila->copy()->addMinutes($prepMinutes);

        return $minAllowed->greaterThan($openTime) ? $minAllowed : $openTime;
    }

    /**
     * Returns HH:MM string for the minimum allowed same-day time.
     */
    public static function minSameDayTimeString(
        ?\Carbon\Carbon $now = null,
        int $totalQuantity = 1,
        bool $exceedsAvailableStock = false,
        ?int $shortageQuantity = null,
        ?int $availableStock = null
    ): string {
        return self::earliestCutoffForToday($now, $totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock)->format('H:i');
    }

    /**
     * Earliest available 30-minute schedule slot for the given date, respecting stock-aware preparation time.
     */
    public static function earliestAvailableSlotForDate(
        string $dateStr,
        ?\Carbon\Carbon $now = null,
        int $totalQuantity = 1,
        bool $exceedsAvailableStock = false,
        ?int $shortageQuantity = null,
        ?int $availableStock = null
    ): ?string {
        $nowManila = ($now ?? \Carbon\Carbon::now(self::STORE_TIMEZONE))->copy()->setTimezone(self::STORE_TIMEZONE);
        $todayStr = $nowManila->toDateString();

        if ($dateStr < $todayStr) {
            return null;
        }

        $slots = self::availableTimeSlots();
        if ($dateStr > $todayStr) {
            return array_key_first($slots);
        }

        if (self::isStoreClosedForToday($nowManila, $totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock)) {
            return null;
        }

        $minTime = self::minSameDayTimeString($nowManila, $totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock);
        foreach ($slots as $value => $label) {
            if ($value >= $minTime) {
                return $value;
            }
        }

        return null;
    }

    public static function isStoreClosedForToday(
        ?\Carbon\Carbon $now = null,
        int $totalQuantity = 1,
        bool $exceedsAvailableStock = false,
        ?int $shortageQuantity = null,
        ?int $availableStock = null
    ): bool {
        $nowManila = ($now ?? \Carbon\Carbon::now(self::STORE_TIMEZONE))->copy()->setTimezone(self::STORE_TIMEZONE)->second(0);
        $closingTime = $nowManila->copy()->setTime(self::STORE_CLOSE_HOUR, 0, 0);

        return self::earliestCutoffForToday($nowManila, $totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock)->greaterThan($closingTime);
    }

    public static function earliestReservableDate(
        ?\Carbon\Carbon $now = null,
        int $totalQuantity = 1,
        bool $exceedsAvailableStock = false,
        ?int $shortageQuantity = null,
        ?int $availableStock = null
    ): string {
        $nowManila = ($now ?? \Carbon\Carbon::now(self::STORE_TIMEZONE))->copy()->setTimezone(self::STORE_TIMEZONE);

        return self::isStoreClosedForToday($nowManila, $totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock)
            ? $nowManila->copy()->addDay()->toDateString()
            : $nowManila->toDateString();
    }

    /**
     * Automatically calculate the recommended preparation and delivery/pick-up schedule.
     * If preparation time exceeds store closing hours (5:00 PM), automatically moves to the next opening day (8:00 AM).
     */
    public static function calculateRecommendedSchedule(
        int $totalQuantity = 1,
        ?\Carbon\Carbon $now = null,
        bool $exceedsAvailableStock = false,
        ?int $shortageQuantity = null,
        ?int $availableStock = null
    ): array {
        $nowManila = ($now ?? \Carbon\Carbon::now(self::STORE_TIMEZONE))->copy()->setTimezone(self::STORE_TIMEZONE)->second(0);
        $prepMinutes = self::requiredPreparationMinutes($totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock);
        $prepLabel = self::preparationDurationLabel($totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock);
        $movedToNextDay = self::isStoreClosedForToday($nowManila, $totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock);
        $targetDate = self::earliestReservableDate($nowManila, $totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock);
        $targetSlot = self::earliestAvailableSlotForDate($targetDate, $nowManila, $totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock) ?? '08:00';
        $slots = self::availableTimeSlots();

        $dateObj = \Carbon\Carbon::parse($targetDate, self::STORE_TIMEZONE);

        return [
            'total_quantity' => max(0, $totalQuantity),
            'exceeds_available_stock' => $exceedsAvailableStock,
            'shortage_quantity' => $shortageQuantity ?? ($exceedsAvailableStock ? max(0, $totalQuantity) : 0),
            'preparation_minutes' => $prepMinutes,
            'preparation_label' => $prepLabel,
            'moved_to_next_day' => $movedToNextDay,
            'date' => $targetDate,
            'time' => $targetSlot,
            'formatted_date' => $dateObj->format('M d, Y'),
            'formatted_time' => $slots[$targetSlot] ?? \Carbon\Carbon::parse($targetSlot, self::STORE_TIMEZONE)->format('g:i A'),
        ];
    }

    /**
     * Validate reservation date & time against store operating hours (8:00 AM - 5:00 PM Asia/Manila),
     * block past dates, and enforce stock-aware preparation time for both Pick-up and Delivery.
     * Returns null when valid or an error message when invalid.
     */
    public static function validateSchedule(
        string $pickupDate,
        ?string $pickupTime = null,
        ?\Carbon\Carbon $now = null,
        int $totalQuantity = 1,
        bool $exceedsAvailableStock = false,
        ?int $shortageQuantity = null,
        ?int $availableStock = null
    ): ?string {
        $nowManila = ($now ?? \Carbon\Carbon::now(self::STORE_TIMEZONE))->copy()->setTimezone(self::STORE_TIMEZONE);
        $todayStr = $nowManila->toDateString();
        $prepMinutes = self::requiredPreparationMinutes($totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock);
        $prepLabel = self::preparationDurationLabel($totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock);

        try {
            $dateObj = \Carbon\Carbon::parse($pickupDate, self::STORE_TIMEZONE)->startOfDay();
        } catch (\Throwable $e) {
            return 'Invalid reservation date. Please select a valid date.';
        }

        $normalizedDate = $dateObj->toDateString();

        if ($normalizedDate < $todayStr) {
            return 'Invalid reservation: you cannot reserve for a past date.';
        }

        if ($normalizedDate === $todayStr && self::isStoreClosedForToday($nowManila, $totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock)) {
            $nextOpeningDay = $nowManila->copy()->addDay()->format('M d, Y');
            return "Preparation time ({$prepLabel}) exceeds today's 5:00 PM store closing hours. Please schedule on the next opening day ({$nextOpeningDay} at 8:00 AM) or later.";
        }

        if ($pickupTime !== null && trim($pickupTime) !== '') {
            $cleanTime = trim($pickupTime);
            if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $cleanTime, $matches)) {
                return 'Invalid reservation time. Store operating hours are 8:00 AM – 5:00 PM.';
            }

            $hour = (int) $matches[1];
            $minute = (int) $matches[2];
            $second = isset($matches[3]) ? (int) $matches[3] : 0;

            if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59 || $second < 0 || $second > 59) {
                return 'Invalid reservation time. Store operating hours are 8:00 AM – 5:00 PM.';
            }

            $minutesFromMidnight = ($hour * 60) + $minute;
            $openMinutes = self::STORE_OPEN_HOUR * 60;
            $closeMinutes = self::STORE_CLOSE_HOUR * 60;

            if ($minutesFromMidnight < $openMinutes || $minutesFromMidnight > $closeMinutes || ($minutesFromMidnight === $closeMinutes && $second > 0)) {
                return 'Invalid reservation: selected time is outside store operating hours (8:00 AM – 5:00 PM).';
            }

            if ($normalizedDate === $todayStr) {
                $selectedDateTime = $dateObj->copy()->setTime($hour, $minute, $second);
                $minAllowedDateTime = self::earliestCutoffForToday($nowManila, $totalQuantity, $exceedsAvailableStock, $shortageQuantity, $availableStock);
                if ($selectedDateTime->lessThan($minAllowedDateTime)) {
                    $earliestLabel = $minAllowedDateTime->format('g:i A');
                    $tierText = $prepMinutes > self::MIN_PREPARATION_MINUTES
                        ? "This reservation requires {$prepLabel} of preparation"
                        : 'Pick-up and Delivery require at least 30 minutes preparation time';
                    return "Invalid reservation: {$tierText}. Earliest available time today is {$earliestLabel}.";
                }
            }
        }

        return null;
    }

    public static function requiredDownPaymentAmount(float $totalAmount): float
    {
        return round(max(0.0, $totalAmount) * self::DOWN_PAYMENT_RATE, 2);
    }

    public static function encodeNotesWithMeta(
        ?string $plainNotes,
        ?string $pickupTime = null,
        array $items = [],
        ?array $downpaymentMeta = null
    ): ?string {
        $cleanNotes = $plainNotes !== null ? trim($plainNotes) : '';
        // Strip any pre-existing meta marker so repeated edits never duplicate markers
        $markerPos = strpos($cleanNotes, self::META_MARKER_START);
        if ($markerPos !== false) {
            $cleanNotes = trim(substr($cleanNotes, 0, $markerPos));
        }

        $meta = [];
        if ($pickupTime !== null && trim($pickupTime) !== '') {
            $meta['pickup_time'] = substr(trim($pickupTime), 0, 5);
        }
        if (!empty($items)) {
            $meta['items'] = array_values($items);
        }
        if (!empty($downpaymentMeta)) {
            $meta['downpayment'] = $downpaymentMeta;
        }

        if (empty($meta)) {
            return $cleanNotes !== '' ? $cleanNotes : null;
        }

        $encoded = self::META_MARKER_START . json_encode($meta, JSON_UNESCAPED_UNICODE) . self::META_MARKER_END;

        return $cleanNotes !== '' ? ($cleanNotes . "\n\n" . $encoded) : $encoded;
    }

    public function parseNotesMeta(): array
    {
        $raw = (string) ($this->attributes['notes'] ?? '');
        $startPos = strpos($raw, self::META_MARKER_START);

        if ($startPos === false) {
            return [
                'notes' => trim($raw) !== '' ? trim($raw) : null,
                'pickup_time' => null,
                'items' => [],
                'downpayment' => [],
            ];
        }

        $plain = trim(substr($raw, 0, $startPos));
        $metaStart = $startPos + strlen(self::META_MARKER_START);
        $endPos = strpos($raw, self::META_MARKER_END, $metaStart);
        $json = $endPos !== false ? substr($raw, $metaStart, $endPos - $metaStart) : '';
        $decoded = json_decode($json, true);

        if (!is_array($decoded)) {
            $decoded = [];
        }

        return [
            'notes' => $plain !== '' ? $plain : null,
            'pickup_time' => isset($decoded['pickup_time']) && is_string($decoded['pickup_time']) ? $decoded['pickup_time'] : null,
            'items' => isset($decoded['items']) && is_array($decoded['items']) ? $decoded['items'] : [],
            'downpayment' => isset($decoded['downpayment']) && is_array($decoded['downpayment']) ? $decoded['downpayment'] : [],
        ];
    }

    public function downpaymentMeta(): array
    {
        return $this->parseNotesMeta()['downpayment'];
    }

    public function getDownpaymentMethodAttribute(): ?string
    {
        $val = $this->downpaymentMeta()['method'] ?? null;

        return is_string($val) && trim($val) !== '' ? trim($val) : null;
    }

    public function getPaymentPreferenceAttribute(): string
    {
        $val = $this->downpaymentMeta()['preference'] ?? null;
        if (in_array($val, [self::PAYMENT_PREF_PARTIAL, self::PAYMENT_PREF_FULL], true)) {
            return $val;
        }

        $total = (float) $this->total_amount;
        $paid = (float) $this->down_payment;
        if ($this->payment_status === self::PAYMENT_PAID || ($total > 0 && $paid >= $total)) {
            return self::PAYMENT_PREF_FULL;
        }

        return self::PAYMENT_PREF_PARTIAL;
    }

    public function isFullPaymentPreference(): bool
    {
        return $this->payment_preference === self::PAYMENT_PREF_FULL;
    }

    public function getPaymentPreferenceLabelAttribute(): string
    {
        return $this->isFullPaymentPreference()
            ? 'Full Payment (100%)'
            : 'Partial Payment (50% Downpayment)';
    }

    public function getDownpaymentProofPathAttribute(): ?string
    {
        $val = $this->downpaymentMeta()['proof_path'] ?? null;

        return is_string($val) && trim($val) !== '' ? trim($val) : null;
    }

    public function getDownpaymentProofUrlAttribute(): ?string
    {
        $path = $this->downpayment_proof_path;

        return $path ? asset('storage/' . ltrim($path, '/')) : null;
    }

    public function getDownpaymentReferenceAttribute(): ?string
    {
        $val = $this->downpaymentMeta()['reference_no'] ?? null;

        return is_string($val) && trim($val) !== '' ? trim($val) : null;
    }

    public function getDownpaymentStatusAttribute(): ?string
    {
        $val = $this->downpaymentMeta()['status'] ?? null;

        return is_string($val) && trim($val) !== '' ? trim($val) : null;
    }

    public function getDownpaymentRejectionReasonAttribute(): ?string
    {
        $val = $this->downpaymentMeta()['rejection_reason'] ?? null;

        return is_string($val) && trim($val) !== '' ? trim($val) : null;
    }

    public function isCashOnDelivery(): bool
    {
        return $this->downpayment_method === self::DP_METHOD_COD;
    }

    public function paymentMethodDisplayLabel(): string
    {
        return match ($this->downpayment_method) {
            self::DP_METHOD_COD => 'Cash on Delivery (COD)',
            self::DP_METHOD_CASH => 'Cash at Store',
            self::DP_METHOD_GCASH => 'GCash',
            default => $this->isDelivery() ? 'Cash on Delivery (COD)' : 'Cash at Store',
        };
    }

    public function getDownpaymentStatusLabelAttribute(): string
    {
        return match ($this->downpayment_status) {
            self::DP_PROOF_PENDING => 'Proof Submitted — Pending Verification',
            self::DP_PROOF_APPROVED => 'Downpayment Verified',
            self::DP_PROOF_REJECTED => 'Proof Rejected — Action Required',
            self::DP_PROOF_PAY_AT_STORE => 'Cash at Store — Pending Verification',
            self::DP_PROOF_COD => 'Cash on Delivery (COD)',
            default => $this->status === self::STATUS_PENDING ? 'Pending Verification' : 'Verified',
        };
    }

    public function requiresPaymentProof(): bool
    {
        return $this->downpayment_method === self::DP_METHOD_GCASH;
    }

    public function canApproveDownpayment(): bool
    {
        return $this->status === self::STATUS_PENDING
            && $this->downpayment_status !== self::DP_PROOF_APPROVED;
    }

    public function canRejectDownpayment(): bool
    {
        return $this->status === self::STATUS_PENDING
            && in_array($this->downpayment_status, [self::DP_PROOF_PENDING, self::DP_PROOF_PAY_AT_STORE, self::DP_PROOF_COD], true);
    }

    public function canResubmitDownpaymentProof(): bool
    {
        return $this->status === self::STATUS_PENDING
            && $this->downpayment_status === self::DP_PROOF_REJECTED;
    }

    public function getDisplayNotesAttribute(): ?string
    {
        return $this->parseNotesMeta()['notes'];
    }

    public function getPickupTimeAttribute(): ?string
    {
        $metaTime = $this->parseNotesMeta()['pickup_time'];
        if ($metaTime) {
            return $metaTime;
        }

        if ($this->relationLoaded('order') && $this->order?->schedule_time) {
            return substr((string) $this->order->schedule_time, 0, 5);
        }

        return null;
    }

    public function getFormattedPickupTimeAttribute(): ?string
    {
        $raw = $this->pickup_time;
        if (!$raw) {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($raw, self::STORE_TIMEZONE)->format('g:i A');
        } catch (\Throwable $e) {
            return $raw;
        }
    }

    /**
     * Normalized array of all products reserved in this reservation.
     * Supports both multi-product reservations and legacy single-product reservations seamlessly.
     */
    public function lineItems(): array
    {
        $metaItems = $this->parseNotesMeta()['items'];

        if (!empty($metaItems)) {
            $items = [];
            $isAllocated = in_array($this->status, self::ALLOCATED_STATUSES, true) && (int) $this->allocated_quantity > 0;

            foreach ($metaItems as $item) {
                $qty = (int) ($item['quantity'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                $unitPrice = round((float) ($item['unit_price'] ?? 0), 2);
                $allocated = isset($item['allocated_quantity'])
                    ? (int) $item['allocated_quantity']
                    : ($isAllocated ? $qty : 0);

                $items[] = [
                    'product_id' => (int) ($item['product_id'] ?? $this->product_id),
                    'product_name' => (string) ($item['product_name'] ?? 'Product'),
                    'size' => (string) ($item['size'] ?? 'Medium'),
                    'quantity' => $qty,
                    'allocated_quantity' => $isAllocated ? $allocated : 0,
                    'unit_price' => $unitPrice,
                    'subtotal' => round($qty * $unitPrice, 2),
                ];
            }

            if (!empty($items)) {
                return $items;
            }
        }

        $qty = (int) $this->quantity;
        $unitPrice = round((float) $this->unit_price, 2);

        return [[
            'product_id' => (int) $this->product_id,
            'product_name' => $this->product?->product_name ?? 'Deleted Product',
            'size' => (string) ($this->size ?? $this->product?->size ?? 'Medium'),
            'quantity' => $qty,
            'allocated_quantity' => (int) $this->allocated_quantity,
            'unit_price' => $unitPrice,
            'subtotal' => round($qty * $unitPrice, 2),
        ]];
    }

    public function isMultiItem(): bool
    {
        return count($this->lineItems()) > 1;
    }

    public function allocatedQuantityForProduct(int $productId): int
    {
        if (!in_array($this->status, self::ALLOCATED_STATUSES, true) || (int) $this->allocated_quantity <= 0) {
            return 0;
        }

        $total = 0;
        foreach ($this->lineItems() as $item) {
            if ((int) $item['product_id'] === $productId) {
                $total += (int) ($item['allocated_quantity'] ?? 0);
            }
        }

        return $total;
    }

    public function productSubtotal(): float
    {
        $items = $this->lineItems();
        $sum = 0.0;
        foreach ($items as $item) {
            $sum += (float) $item['subtotal'];
        }

        return round($sum, 2);
    }

    /**
     * Evaluate live stock coverage for each reserved product against the scheduled pickup date.
     * Returns per-product status ('ok', 'low_stock', 'out_of_stock') and exact shortage count.
     */
    public function restockRequirements(): array
    {
        if (in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED], true)) {
            return [];
        }

        $items = $this->lineItems();
        if (empty($items)) {
            return [];
        }

        $pickupDateStr = $this->pickup_date?->toDateString()
            ?? \Carbon\Carbon::now(self::STORE_TIMEZONE)->toDateString();

        $productIds = array_values(array_unique(array_map(fn ($i) => (int) $i['product_id'], $items)));
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

        $otherAllocatedReservations = static::whereIn('status', self::ALLOCATED_STATUSES)
            ->whereDate('pickup_date', '>=', $pickupDateStr)
            ->when($this->id, fn ($q) => $q->where('id', '!=', $this->id))
            ->get();

        // Aggregate requested quantity per product across line items
        $requestedByProduct = [];
        $metaByProduct = [];
        foreach ($items as $item) {
            $pid = (int) $item['product_id'];
            $requestedByProduct[$pid] = ($requestedByProduct[$pid] ?? 0) + (int) $item['quantity'];
            if (!isset($metaByProduct[$pid])) {
                $metaByProduct[$pid] = [
                    'product_id' => $pid,
                    'product_name' => $item['product_name'],
                    'size' => $item['size'],
                ];
            }
        }

        $results = [];
        foreach ($requestedByProduct as $pid => $requiredQty) {
            $product = $products->get($pid);
            $alreadyAllocated = $this->allocatedQuantityForProduct($pid);

            if (!$product) {
                $results[$pid] = [
                    'product_id' => $pid,
                    'product_name' => $metaByProduct[$pid]['product_name'],
                    'size' => $metaByProduct[$pid]['size'],
                    'required_qty' => $requiredQty,
                    'available_qty' => 0,
                    'allocated_qty' => $alreadyAllocated,
                    'shortage_qty' => $requiredQty,
                    'status' => 'out_of_stock',
                    'label' => 'Out of Stock',
                    'needs_restock' => true,
                ];
                continue;
            }

            $availableOverallWithOwn = \App\Services\InventoryService::getAvailableStock($product) + $alreadyAllocated;
            $eligibleBatchStock = \App\Services\InventoryService::getEligibleBatchStockForDate($product->id, $pickupDateStr);
            $reservedByOthers = (int) $otherAllocatedReservations->sum(fn (self $r) => $r->allocatedQuantityForProduct($pid));
            $netEligible = max(0, $eligibleBatchStock - $reservedByOthers);
            $availableForThis = max(0, min($availableOverallWithOwn, $netEligible));

            $shortage = max(0, $requiredQty - $availableForThis);
            $status = $shortage <= 0
                ? 'ok'
                : ($availableForThis <= 0 ? 'out_of_stock' : 'low_stock');

            $results[$pid] = [
                'product_id' => $pid,
                'product_name' => $product->product_name,
                'size' => $metaByProduct[$pid]['size'],
                'required_qty' => $requiredQty,
                'available_qty' => $availableForThis,
                'allocated_qty' => $alreadyAllocated,
                'shortage_qty' => $shortage,
                'status' => $status,
                'label' => $status === 'out_of_stock' ? 'Out of Stock' : ($status === 'low_stock' ? 'Low Stock' : 'In Stock'),
                'needs_restock' => $shortage > 0,
            ];
        }

        return $results;
    }

    /**
     * Return only products in this reservation that currently require restocking.
     */
    public function restockItems(): array
    {
        return array_values(array_filter(
            $this->restockRequirements(),
            fn (array $entry) => !empty($entry['needs_restock'])
        ));
    }

    public function needsRestock(): bool
    {
        return count($this->restockItems()) > 0;
    }

    public function canConfirmRefund(): bool
    {
        return $this->status === self::STATUS_CANCELLED
            && $this->refund_status === self::REFUND_PENDING
            && (float) $this->refund_amount > 0;
    }

    public function hasCancellationSnapshot(): bool
    {
        return $this->status === self::STATUS_CANCELLED
            && ($this->cancellation_initiated_by !== null || $this->refund_status !== null);
    }

    public function cancellationInitiatorLabel(): ?string
    {
        return match ($this->cancellation_initiated_by) {
            self::CANCELLED_BY_CUSTOMER => 'Customer-Initiated',
            self::CANCELLED_BY_BUSINESS => 'Business-Initiated (Unable to Fulfill)',
            default => null,
        };
    }
}
