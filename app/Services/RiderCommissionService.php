<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RiderCommissionService
{
    public const SETTING_KEY = 'rider_commission_tiers';
    public const SETTING_GROUP = 'rider_commission';
    public const TIMEZONE = 'Asia/Manila';
    public const REGULAR_COMMISSION_AMOUNT = 25.00;
    public const HIGH_VALUE_COMMISSION_AMOUNT = 50.00;
    public const HIGH_VALUE_THRESHOLD = 3000.00;
    public const FIXED_RATE_PERCENTAGE = 5.0;

    public const DELIVERED_ORDER_STATUSES = [
        'Delivered',
        'Delivered - Pending Remittance',
        'Paid & Remitted',
    ];

    /**
     * Fixed 5% commission rate per completed delivery based on total order amount (including delivery fee).
     *
     * @return array<int, array{min_amount: float, rate_percentage: float}>
     */
    public static function defaultTiers(): array
    {
        return [
            ['min_amount' => 0.00, 'rate_percentage' => self::FIXED_RATE_PERCENTAGE],
        ];
    }

    /**
     * Retrieve the active commission configuration (fixed 5% across all delivered orders).
     *
     * @return array<int, array{min_amount: float, max_amount: ?float, rate_percentage: float, range_label: string, short_label: string}>
     */
    public static function getTiers(): array
    {
        return self::normalizeTiers(self::defaultTiers());
    }

    /**
     * Persist updated commission tiers to the settings table and record an audit log entry.
     *
     * @param array<int, array{min_amount: mixed, rate_percentage: mixed}> $rawTiers
     */
    public static function saveTiers(array $rawTiers, ?int $adminId = null, ?string $ipAddress = null): array
    {
        $normalized = self::normalizeTiers($rawTiers);

        $storable = array_map(fn (array $tier) => [
            'min_amount' => $tier['min_amount'],
            'rate_percentage' => $tier['rate_percentage'],
        ], $normalized);

        DB::transaction(function () use ($storable, $normalized, $adminId, $ipAddress) {
            if (Schema::hasTable('settings')) {
                Setting::updateOrCreate(
                    ['key' => self::SETTING_KEY],
                    [
                        'value' => json_encode($storable),
                        'type' => 'json',
                        'group' => self::SETTING_GROUP,
                    ]
                );
            }

            if ($adminId && Schema::hasTable('audit_logs')) {
                $summary = implode(', ', array_map(
                    fn (array $t) => "{$t['short_label']} = " . self::formatRate($t['rate_percentage']) . '%',
                    $normalized
                ));

                AuditLog::create([
                    'user_id' => $adminId,
                    'action' => 'COMMISSION_TIERS_UPDATED',
                    'details' => "Updated rider commission tiers: {$summary}",
                    'ip_address' => $ipAddress,
                ]);
            }
        });

        return $normalized;
    }

    /**
     * Normalize, deduplicate, sort ascending by min_amount, and attach upper-bound labels.
     *
     * @param array<int, array<string, mixed>> $rawTiers
     * @return array<int, array{min_amount: float, max_amount: ?float, rate_percentage: float, range_label: string, short_label: string}>
     */
    public static function normalizeTiers(array $rawTiers): array
    {
        $byMin = [];

        foreach ($rawTiers as $tier) {
            if (!isset($tier['min_amount'], $tier['rate_percentage'])) {
                continue;
            }
            if (!is_numeric($tier['min_amount']) || !is_numeric($tier['rate_percentage'])) {
                continue;
            }

            $min = round(max(0.0, (float) $tier['min_amount']), 2);
            $rate = round(max(0.0, min(100.0, (float) $tier['rate_percentage'])), 2);
            $key = number_format($min, 2, '.', '');

            $byMin[$key] = [
                'min_amount' => $min,
                'rate_percentage' => $rate,
            ];
        }

        if (empty($byMin)) {
            $byMin = [];
            foreach (self::defaultTiers() as $tier) {
                $key = number_format($tier['min_amount'], 2, '.', '');
                $byMin[$key] = $tier;
            }
        }

        usort($byMin, fn (array $a, array $b) => $a['min_amount'] <=> $b['min_amount']);

        $result = [];
        $count = count($byMin);

        for ($i = 0; $i < $count; $i++) {
            $min = $byMin[$i]['min_amount'];
            $rate = $byMin[$i]['rate_percentage'];
            $nextMin = ($i + 1 < $count) ? $byMin[$i + 1]['min_amount'] : null;
            $max = $nextMin !== null ? round(max($min, $nextMin - 0.01), 2) : null;

            $minFormatted = '₱' . self::formatWholeOrDecimal($min);
            $rangeLabel = $max !== null
                ? $minFormatted . ' – ₱' . number_format($max, 2)
                : $minFormatted . '+';

            $result[] = [
                'min_amount' => $min,
                'max_amount' => $max,
                'rate_percentage' => $rate,
                'range_label' => $rangeLabel,
                'short_label' => $minFormatted . '+',
            ];
        }

        return $result;
    }

    /**
     * Calculate rider commission per completed delivery:
     * - Regular orders (< ₱3,000.00): ₱25.00 flat commission
     * - Orders worth ₱3,000.00 or more (free-delivery eligible): ₱50.00 flat commission
     *
     * @param array<int, array<string, mixed>>|null $tiers
     * @return array{order_amount: float, rate_percentage: float, commission_amount: float, tier_label: string}
     */
    public static function calculateOrderCommission(float $orderAmount, ?array $tiers = null): array
    {
        $amount = round(max(0.0, $orderAmount), 2);
        $isHighValue = $amount >= self::HIGH_VALUE_THRESHOLD;
        $commissionAmount = $amount <= 0
            ? 0.00
            : ($isHighValue ? self::HIGH_VALUE_COMMISSION_AMOUNT : self::REGULAR_COMMISSION_AMOUNT);
        $ratePercentage = $amount > 0 ? round(($commissionAmount / $amount) * 100, 2) : 0.0;
        $tierLabel = $amount <= 0
            ? 'No Commission'
            : ($isHighValue ? '₱50 Commission (₱3,000+ Order)' : '₱25 Commission (Regular Order)');

        return [
            'order_amount' => $amount,
            'rate_percentage' => $ratePercentage,
            'commission_amount' => $commissionAmount,
            'tier_label' => $tierLabel,
        ];
    }

    /**
     * Parse an optional Y-m-d date in Asia/Manila timezone, falling back to today.
     */
    public static function resolveTargetDate(?string $date = null): Carbon
    {
        if ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $date, self::TIMEZONE)->startOfDay();
            } catch (\Throwable $e) {
                // Fall back to today below
            }
        }

        return Carbon::now(self::TIMEZONE)->startOfDay();
    }

    /**
     * Get a single rider's daily delivery breakdown and total earned commission.
     */
    public static function getRiderDailySummary(int $riderId, ?string $date = null): array
    {
        $targetDate = self::resolveTargetDate($date);
        $startOfDay = $targetDate->copy()->startOfDay()->format('Y-m-d H:i:s');
        $endOfDay = $targetDate->copy()->endOfDay()->format('Y-m-d H:i:s');
        $tiers = self::getTiers();

        $deliveries = Delivery::with('order:id,order_number,total_amount,down_payment_paid,pending_balance,order_status,payment_method,payment_channel,payment_status,order_type')
            ->where('rider_id', $riderId)
            ->where('delivery_status', 'Delivered')
            ->where(function ($query) use ($startOfDay, $endOfDay) {
                $query->whereBetween('delivered_at', [$startOfDay, $endOfDay])
                    ->orWhere(function ($fallback) use ($startOfDay, $endOfDay) {
                        $fallback->whereNull('delivered_at')
                            ->whereBetween('updated_at', [$startOfDay, $endOfDay]);
                    });
            })
            ->whereHas('order', function ($query) {
                $query->whereIn('order_status', self::DELIVERED_ORDER_STATUSES);
            })
            ->orderBy('delivered_at', 'desc')
            ->get();

        $breakdown = self::buildBreakdown($deliveries, $tiers);
        $deliveredAmount = round((float) array_sum(array_column($breakdown, 'order_amount')), 2);
        $commissionAmount = round((float) array_sum(array_column($breakdown, 'commission_amount')), 2);

        return [
            'date' => $targetDate->toDateString(),
            'date_label' => $targetDate->format('M d, Y'),
            'delivered_count' => count($breakdown),
            'delivered_amount' => $deliveredAmount,
            'commission_amount' => $commissionAmount,
            'tiers' => $tiers,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Get daily delivered amounts, earned commissions, and per-order breakdowns for all riders (Admin view).
     */
    public static function getAllRidersDailySummary(?string $date = null): array
    {
        $targetDate = self::resolveTargetDate($date);
        $startOfDay = $targetDate->copy()->startOfDay()->format('Y-m-d H:i:s');
        $endOfDay = $targetDate->copy()->endOfDay()->format('Y-m-d H:i:s');
        $tiers = self::getTiers();

        $riders = User::where('role', 'rider')
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        $deliveriesByRider = Delivery::with('order:id,order_number,total_amount,down_payment_paid,pending_balance,order_status,payment_method,payment_channel,payment_status,order_type')
            ->where('delivery_status', 'Delivered')
            ->where(function ($query) use ($startOfDay, $endOfDay) {
                $query->whereBetween('delivered_at', [$startOfDay, $endOfDay])
                    ->orWhere(function ($fallback) use ($startOfDay, $endOfDay) {
                        $fallback->whereNull('delivered_at')
                            ->whereBetween('updated_at', [$startOfDay, $endOfDay]);
                    });
            })
            ->whereHas('order', function ($query) {
                $query->whereIn('order_status', self::DELIVERED_ORDER_STATUSES);
            })
            ->orderBy('delivered_at', 'desc')
            ->get()
            ->groupBy('rider_id');

        /** @var Collection<int, array<string, mixed>> $rows */
        $rows = $riders->map(function (User $rider) use ($deliveriesByRider, $tiers) {
            $riderDeliveries = $deliveriesByRider->get($rider->id, collect());
            $breakdown = self::buildBreakdown($riderDeliveries, $tiers);
            $deliveredAmount = round((float) array_sum(array_column($breakdown, 'order_amount')), 2);
            $commissionAmount = round((float) array_sum(array_column($breakdown, 'commission_amount')), 2);
            $appliedRates = collect($breakdown)
                ->pluck('rate_percentage')
                ->unique()
                ->sort()
                ->map(fn ($rate) => self::formatRate((float) $rate) . '%')
                ->values()
                ->all();

            return [
                'rider_id' => $rider->id,
                'rider_name' => $rider->name,
                'rider_phone' => $rider->phone,
                'delivered_count' => count($breakdown),
                'delivered_amount' => $deliveredAmount,
                'commission_amount' => $commissionAmount,
                'applied_rates' => $appliedRates,
                'applied_rates_label' => !empty($appliedRates) ? implode(', ', $appliedRates) : '—',
                'breakdown' => $breakdown,
            ];
        })->sortBy([
            ['commission_amount', 'desc'],
            ['delivered_amount', 'desc'],
            ['rider_name', 'asc'],
        ])->values();

        return [
            'date' => $targetDate->toDateString(),
            'date_label' => $targetDate->format('M d, Y'),
            'tiers' => $tiers,
            'riders' => $rows,
            'total_delivered_count' => (int) $rows->sum('delivered_count'),
            'total_delivered_amount' => round((float) $rows->sum('delivered_amount'), 2),
            'total_commission_amount' => round((float) $rows->sum('commission_amount'), 2),
        ];
    }

    /**
     * Build the Admin Rider Commissions report across all payment methods (Online Payment & COD)
     * with both per-order commission entries and total commission per rider.
     */
    public static function getAdminCommissionReport(?string $date = null, ?int $riderId = null, ?string $paymentType = null): array
    {
        $tiers = self::getTiers();

        $ridersQuery = User::where('role', 'rider')->orderBy('name');
        $allRiders = $ridersQuery->get(['id', 'name', 'phone']);
        $scopedRiders = $riderId
            ? $allRiders->where('id', $riderId)->values()
            : $allRiders;

        // Fetch all delivered Delivery orders with an assigned rider (regardless of payment method)
        $ordersQuery = Order::with([
                'rider:id,name,phone',
                'delivery:id,order_id,rider_id,delivery_status,delivered_at,updated_at',
            ])
            ->where('order_type', 'Delivery')
            ->whereNotNull('rider_id')
            ->whereIn('order_status', self::DELIVERED_ORDER_STATUSES);

        if ($riderId) {
            $ordersQuery->where('rider_id', $riderId);
        }

        if ($paymentType === 'online') {
            $ordersQuery->whereIn(DB::raw('LOWER(payment_method)'), ['online', 'gcash', 'xendit']);
        } elseif ($paymentType === 'cod') {
            $ordersQuery->where(function ($q) {
                $q->whereNull('payment_method')
                    ->orWhereNotIn(DB::raw('LOWER(payment_method)'), ['online', 'gcash', 'xendit']);
            });
        }

        $filterDate = null;
        if ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $filterDate = self::resolveTargetDate($date);
            $startOfDay = $filterDate->copy()->startOfDay()->format('Y-m-d H:i:s');
            $endOfDay = $filterDate->copy()->endOfDay()->format('Y-m-d H:i:s');

            $ordersQuery->where(function ($query) use ($startOfDay, $endOfDay) {
                $query->whereHas('delivery', function ($dq) use ($startOfDay, $endOfDay) {
                    $dq->whereBetween('delivered_at', [$startOfDay, $endOfDay])
                        ->orWhere(function ($fallback) use ($startOfDay, $endOfDay) {
                            $fallback->whereNull('delivered_at')
                                ->whereBetween('updated_at', [$startOfDay, $endOfDay]);
                        });
                })->orWhere(function ($noDelivery) use ($startOfDay, $endOfDay) {
                    $noDelivery->doesntHave('delivery')
                        ->whereBetween('updated_at', [$startOfDay, $endOfDay]);
                });
            });
        }

        $deliveredOrders = $ordersQuery
            ->orderByDesc('updated_at')
            ->get();

        $entries = $deliveredOrders->map(function (Order $order) use ($tiers) {
            $commissionBase = $order->riderCommissionBaseAmount();
            $calc = self::calculateOrderCommission($commissionBase, $tiers);
            $deliveredAt = $order->delivery?->delivered_at ?? $order->updated_at;
            $deliveredCarbon = $deliveredAt ? Carbon::parse($deliveredAt)->timezone(self::TIMEZONE) : null;
            $isOnline = $order->isOnlinePayment();
            $hasDownpaymentBase = $order->hasDownpaymentCommissionBase();
            $paymentDisplay = (!$isOnline && trim((string) ($order->payment_channel ?? '')) !== '')
                ? $order->balanceCollectionMethodLabel()
                : $order->paymentMethodLabel();

            return [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'rider_id' => $order->rider_id,
                'rider_name' => $order->rider?->name ?? 'Assigned Rider',
                'rider_phone' => $order->rider?->phone,
                'payment_method' => $paymentDisplay,
                'payment_short' => $isOnline ? 'Online Payment' : $paymentDisplay,
                'is_online_payment' => $isOnline,
                'delivery_status' => 'Delivered',
                'order_amount' => $calc['order_amount'],
                'total_amount' => round((float) $order->total_amount, 2),
                'down_payment_paid' => round((float) ($order->down_payment_paid ?? 0), 2),
                'remaining_balance' => $hasDownpaymentBase ? round((float) $order->pending_balance, 2) : null,
                'is_balance_based' => $hasDownpaymentBase,
                'rate_percentage' => $calc['rate_percentage'],
                'rate_label' => $calc['order_amount'] >= self::HIGH_VALUE_THRESHOLD ? '₱50 Flat (₱3,000+)' : '₱25 Flat',
                'commission_amount' => $calc['commission_amount'],
                'delivered_date' => $deliveredCarbon ? $deliveredCarbon->format('M d, Y') : '—',
                'delivered_time' => $deliveredCarbon ? $deliveredCarbon->format('g:i A') : '',
                'sort_timestamp' => $deliveredCarbon ? $deliveredCarbon->timestamp : 0,
            ];
        })->sortByDesc('sort_timestamp')->values();

        $entriesByRider = $entries->groupBy('rider_id');

        $riderTotals = $scopedRiders->map(function (User $rider) use ($entriesByRider) {
            $riderEntries = $entriesByRider->get($rider->id, collect());
            $onlineCount = $riderEntries->where('is_online_payment', true)->count();
            $codCount = $riderEntries->where('is_online_payment', false)->count();
            $deliveredAmount = round((float) $riderEntries->sum('order_amount'), 2);
            $totalCommission = round((float) $riderEntries->sum('commission_amount'), 2);

            return [
                'rider_id' => $rider->id,
                'rider_name' => $rider->name,
                'rider_phone' => $rider->phone,
                'delivered_count' => $riderEntries->count(),
                'online_count' => $onlineCount,
                'cod_count' => $codCount,
                'delivered_amount' => $deliveredAmount,
                'total_commission' => $totalCommission,
            ];
        })->sortBy([
            ['total_commission', 'desc'],
            ['delivered_count', 'desc'],
            ['rider_name', 'asc'],
        ])->values();

        return [
            'date' => $filterDate?->toDateString(),
            'date_label' => $filterDate ? $filterDate->format('M d, Y') : 'All Dates',
            'tiers' => $tiers,
            'all_riders' => $allRiders,
            'rider_totals' => $riderTotals,
            'entries' => $entries,
            'total_delivered_count' => $entries->count(),
            'total_online_count' => $entries->where('is_online_payment', true)->count(),
            'total_cod_count' => $entries->where('is_online_payment', false)->count(),
            'total_delivered_amount' => round((float) $entries->sum('order_amount'), 2),
            'total_commission_amount' => round((float) $entries->sum('commission_amount'), 2),
            'active_earning_riders' => $riderTotals->where('total_commission', '>', 0)->count(),
        ];
    }

    /**
     * Build per-order commission breakdown entries from a collection of delivered Delivery records.
     *
     * @param Collection<int, Delivery> $deliveries
     * @param array<int, array<string, mixed>> $tiers
     * @return array<int, array<string, mixed>>
     */
    private static function buildBreakdown(Collection $deliveries, array $tiers): array
    {
        return $deliveries->map(function (Delivery $delivery) use ($tiers) {
            $order = $delivery->order;
            $orderAmount = $order ? $order->riderCommissionBaseAmount() : 0.0;
            $calc = self::calculateOrderCommission($orderAmount, $tiers);
            $deliveredTime = $delivery->delivered_at
                ? $delivery->delivered_at->format('h:i A')
                : ($delivery->updated_at ? $delivery->updated_at->timezone(self::TIMEZONE)->format('h:i A') : '');
            $isOnline = $order ? $order->isOnlinePayment() : false;
            $hasDownpaymentBase = $order ? $order->hasDownpaymentCommissionBase() : false;
            $paymentDisplay = $order
                ? ((!$isOnline && trim((string) ($order->payment_channel ?? '')) !== '') ? $order->balanceCollectionMethodLabel() : $order->paymentMethodLabel())
                : 'Cash on Delivery (COD)';

            return [
                'delivery_id' => $delivery->id,
                'order_id' => $order?->id,
                'order_number' => $order?->order_number ?? ('#' . $delivery->order_id),
                'payment_method' => $paymentDisplay,
                'payment_short' => $isOnline ? 'Online Payment' : $paymentDisplay,
                'is_online_payment' => $isOnline,
                'delivery_status' => $delivery->delivery_status ?: 'Delivered',
                'delivered_time' => $deliveredTime,
                'order_amount' => $calc['order_amount'],
                'total_amount' => round((float) ($order?->total_amount ?? 0), 2),
                'down_payment_paid' => round((float) ($order?->down_payment_paid ?? 0), 2),
                'remaining_balance' => $hasDownpaymentBase ? round((float) $order->pending_balance, 2) : null,
                'is_balance_based' => $hasDownpaymentBase,
                'rate_percentage' => $calc['rate_percentage'],
                'rate_label' => $calc['order_amount'] >= self::HIGH_VALUE_THRESHOLD ? '₱50 Flat (₱3,000+)' : '₱25 Flat',
                'commission_amount' => $calc['commission_amount'],
                'tier_label' => $calc['tier_label'],
            ];
        })->values()->all();
    }

    public static function formatRate(float $rate): string
    {
        return fmod($rate, 1.0) === 0.0
            ? number_format($rate, 0)
            : rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.');
    }

    private static function formatWholeOrDecimal(float $amount): string
    {
        return fmod($amount, 1.0) === 0.0
            ? number_format($amount, 0)
            : number_format($amount, 2);
    }
}
