<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\CashLedgerEntry;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ReservationService
{
    /**
     * Normalize requested reservation items (supports multi-product `items` array and legacy single-product fields).
     * Returns [$normalizedItems, $lockedProductsById, $totalQuantity, $totalAmount].
     */
    protected static function normalizeAndLockItems(array $data, bool $enforceMinQuantity = true): array
    {
        $rawItems = [];
        if (!empty($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as $row) {
                if (!is_array($row) || empty($row['product_id'])) {
                    continue;
                }
                $rawItems[] = [
                    'product_id' => (int) $row['product_id'],
                    'size' => isset($row['size']) ? trim((string) $row['size']) : '',
                    'quantity' => (int) ($row['quantity'] ?? 0),
                    'unit_price' => isset($row['unit_price']) && $row['unit_price'] !== '' && $row['unit_price'] !== null
                        ? round((float) $row['unit_price'], 2)
                        : null,
                ];
            }
        } elseif (!empty($data['product_id'])) {
            $rawItems[] = [
                'product_id' => (int) $data['product_id'],
                'size' => isset($data['size']) ? trim((string) $data['size']) : '',
                'quantity' => (int) ($data['quantity'] ?? 0),
                'unit_price' => isset($data['unit_price']) && $data['unit_price'] !== '' && $data['unit_price'] !== null
                    ? round((float) $data['unit_price'], 2)
                    : null,
            ];
        }

        if (empty($rawItems)) {
            throw new \Exception('Please add at least one product to the reservation.');
        }

        $productIds = array_values(array_unique(array_map(fn ($i) => $i['product_id'], $rawItems)));
        sort($productIds);

        $lockedProducts = Product::whereIn('id', $productIds)
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $normalized = [];
        $totalQuantity = 0;
        $totalAmount = 0.0;

        foreach ($rawItems as $row) {
            $product = $lockedProducts->get($row['product_id']);
            if (!$product) {
                throw new \Exception('One of the selected products was not found.');
            }
            $qty = (int) $row['quantity'];
            if ($qty <= 0) {
                throw new \Exception("Quantity for {$product->product_name} must be at least 1.");
            }
            $size = $row['size'] !== '' ? $row['size'] : ($product->size ?? 'Medium');
            $unitPrice = $row['unit_price'] !== null
                ? $row['unit_price']
                : round((float) $product->getPriceForSize($size), 2);
            $subtotal = round($qty * $unitPrice, 2);

            $normalized[] = [
                'product_id' => $product->id,
                'product_name' => $product->product_name,
                'size' => $size,
                'quantity' => $qty,
                'allocated_quantity' => 0,
                'unit_price' => $unitPrice,
                'subtotal' => $subtotal,
            ];

            $totalQuantity += $qty;
            $totalAmount = round($totalAmount + $subtotal, 2);
        }

        if ($enforceMinQuantity && $totalQuantity < Reservation::MIN_QUANTITY) {
            throw new \Exception('Minimum reservation is 15 pieces of products.');
        }

        return [$normalized, $lockedProducts, $totalQuantity, $totalAmount];
    }

    /**
     * Compute stock availability summary across requested items:
     * returns ['exceeds_stock' => bool, 'shortage_quantity' => int, 'available_stock' => int].
     */
    public static function evaluateItemsStockShortage(array $items, $productsById): array
    {
        $totals = self::aggregateQuantitiesByProduct($items);
        $shortageQty = 0;
        $totalAvailable = 0;

        foreach ($totals as $productId => $requestedQty) {
            $product = $productsById->get((int) $productId);
            $availableStock = $product ? InventoryService::getAvailableStock($product) : 0;
            $totalAvailable += $availableStock;
            if ($requestedQty > $availableStock) {
                $shortageQty += ($requestedQty - $availableStock);
            }
        }

        return [
            'exceeds_stock' => $shortageQty > 0,
            'shortage_quantity' => $shortageQty,
            'available_stock' => $totalAvailable,
        ];
    }

    /**
     * Determine whether any requested line item exceeds its current available stock.
     */
    public static function itemsExceedAvailableStock(array $items, $productsById): bool
    {
        return self::evaluateItemsStockShortage($items, $productsById)['exceeds_stock'];
    }

    /**
     * Aggregate total requested quantity per product_id across line items.
     */
    protected static function aggregateQuantitiesByProduct(array $items): array
    {
        $totals = [];
        foreach ($items as $item) {
            $pid = (int) $item['product_id'];
            $totals[$pid] = ($totals[$pid] ?? 0) + (int) $item['quantity'];
        }

        return $totals;
    }

    /**
     * Lock all products referenced in a reservation's line items in deterministic ID order.
     */
    protected static function lockReservationProducts(Reservation $reservation)
    {
        $productIds = array_values(array_unique(array_map(
            fn ($item) => (int) $item['product_id'],
            $reservation->lineItems()
        )));
        sort($productIds);

        return Product::whereIn('id', $productIds)
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /**
     * Create a new reservation (supports single or multiple products).
     * - Validates schedule date (no past dates) & store hours (8:00 AM - 5:00 PM Asia/Manila).
     * - Enforces minimum 50% downpayment upon reservation.
     * - Pending: does NOT allocate stock.
     * - Confirmed / Ready for Pickup: validates Available Stock + batch expiry >= pickup date and allocates Reserved Stock under lockForUpdate().
     */
    public static function create(array $data, ?int $adminId = null, ?string $ipAddress = null): Reservation
    {
        return DB::transaction(function () use ($data, $adminId, $ipAddress) {
            $enforceMinQuantity = array_key_exists('enforce_min_quantity', $data)
                ? (bool) $data['enforce_min_quantity']
                : ($adminId !== null);
            [$normalizedItems, $lockedProducts, $totalQuantity, $productSubtotal] = self::normalizeAndLockItems($data, $enforceMinQuantity);

            $reservationDate = Carbon::parse($data['reservation_date'] ?? Carbon::now(Reservation::STORE_TIMEZONE)->toDateString())->toDateString();
            $pickupDate = Carbon::parse($data['pickup_date'])->toDateString();
            $pickupTime = isset($data['pickup_time']) && trim((string) $data['pickup_time']) !== ''
                ? substr(trim((string) $data['pickup_time']), 0, 5)
                : null;

            $stockEval = self::evaluateItemsStockShortage($normalizedItems, $lockedProducts);
            $scheduleError = Reservation::validateSchedule(
                $pickupDate,
                $pickupTime,
                null,
                $totalQuantity,
                $stockEval['exceeds_stock'],
                $stockEval['shortage_quantity'],
                $stockEval['available_stock']
            );
            if ($scheduleError !== null) {
                throw new \Exception($scheduleError);
            }

            $fulfillmentType = in_array($data['fulfillment_type'] ?? '', [Reservation::FULFILLMENT_PICKUP, Reservation::FULFILLMENT_DELIVERY], true)
                ? $data['fulfillment_type']
                : Reservation::FULFILLMENT_PICKUP;

            if ($fulfillmentType === Reservation::FULFILLMENT_DELIVERY && !Reservation::meetsDeliveryMinimum($productSubtotal)) {
                throw new \Exception('Delivery is only available for reservations worth ₱300.00 and above. Please choose Pick-up or add more items.');
            }

            $deliveryAddress = $fulfillmentType === Reservation::FULFILLMENT_DELIVERY && !empty($data['delivery_address'])
                ? trim((string) $data['delivery_address'])
                : null;
            $deliveryFee = Reservation::calculateDeliveryFee($productSubtotal, $fulfillmentType);
            $totalAmount = round($productSubtotal + $deliveryFee, 2);

            [$downPayment, $remainingBalance, $paymentStatus] = self::resolvePaymentFields(
                $totalAmount,
                (float) ($data['down_payment'] ?? 0),
                $data['payment_status'] ?? null
            );

            $status = $data['status'] ?? Reservation::STATUS_PENDING;
            if (!in_array($status, [Reservation::STATUS_PENDING, Reservation::STATUS_CONFIRMED, Reservation::STATUS_READY], true)) {
                $status = Reservation::STATUS_PENDING;
            }

            // Allow saving reservations even when some or all products are low/out of stock (never reject for insufficient stock).
            // When Confirmed / Ready for Pickup, allocate up to currently available valid stock and flag any shortfall for restocking.
            $allocatedQty = 0;
            $confirmedAt = null;
            $readyAt = null;

            if (in_array($status, Reservation::ALLOCATED_STATUSES, true)) {
                $allocatedQty = self::allocateAvailableForItems($normalizedItems, $lockedProducts, $pickupDate);
                $confirmedAt = now();
                if ($status === Reservation::STATUS_READY) {
                    $readyAt = now();
                }
            }

            $reservationCode = !empty($data['reservation_code'])
                ? trim((string) $data['reservation_code'])
                : Reservation::generateReservationCode();

            if (Reservation::where('reservation_code', $reservationCode)->exists()) {
                $reservationCode = Reservation::generateReservationCode();
            }

            $primaryItem = $normalizedItems[0];
            $metaItems = count($normalizedItems) > 1 ? $normalizedItems : [];

            $paymentPreference = in_array($data['payment_preference'] ?? '', [Reservation::PAYMENT_PREF_PARTIAL, Reservation::PAYMENT_PREF_FULL], true)
                ? $data['payment_preference']
                : ($paymentStatus === Reservation::PAYMENT_PAID ? Reservation::PAYMENT_PREF_FULL : Reservation::PAYMENT_PREF_PARTIAL);

            $downpaymentMeta = null;
            if (!empty($data['downpayment_method']) || !empty($data['payment_preference'])) {
                $dpMethod = !empty($data['downpayment_method']) ? trim((string) $data['downpayment_method']) : null;
                $dpProofPath = !empty($data['downpayment_proof_path']) ? trim((string) $data['downpayment_proof_path']) : null;
                $dpRef = !empty($data['downpayment_reference']) ? trim((string) $data['downpayment_reference']) : null;
                $dpStatus = $data['downpayment_status'] ?? (
                    $adminId !== null && $status !== Reservation::STATUS_PENDING
                        ? Reservation::DP_PROOF_APPROVED
                        : ($dpProofPath
                            ? Reservation::DP_PROOF_PENDING
                            : ($dpMethod === Reservation::DP_METHOD_COD
                                ? Reservation::DP_PROOF_COD
                                : ($dpMethod === Reservation::DP_METHOD_CASH
                                    ? Reservation::DP_PROOF_PAY_AT_STORE
                                    : Reservation::DP_PROOF_PENDING)))
                );

                $downpaymentMeta = array_filter([
                    'method' => $dpMethod,
                    'preference' => $paymentPreference,
                    'proof_path' => $dpProofPath,
                    'reference_no' => $dpRef,
                    'status' => $dpStatus,
                    'verified_at' => $dpStatus === Reservation::DP_PROOF_APPROVED ? now()->toDateTimeString() : null,
                    'verified_by' => $dpStatus === Reservation::DP_PROOF_APPROVED ? $adminId : null,
                ], fn ($v) => $v !== null && $v !== '');
            }

            $encodedNotes = Reservation::encodeNotesWithMeta(
                isset($data['notes']) ? (string) $data['notes'] : null,
                $pickupTime,
                $metaItems,
                $downpaymentMeta
            );

            $reservation = Reservation::create([
                'reservation_code' => $reservationCode,
                'customer_id' => !empty($data['customer_id']) ? (int) $data['customer_id'] : null,
                'customer_name' => trim((string) $data['customer_name']),
                'contact_number' => trim((string) $data['contact_number']),
                'product_id' => $primaryItem['product_id'],
                'size' => $primaryItem['size'],
                'quantity' => $totalQuantity,
                'allocated_quantity' => $allocatedQty,
                'unit_price' => $primaryItem['unit_price'],
                'delivery_fee' => $deliveryFee,
                'total_amount' => $totalAmount,
                'down_payment' => $downPayment,
                'remaining_balance' => $remainingBalance,
                'payment_status' => $paymentStatus,
                'status' => $status,
                'fulfillment_type' => $fulfillmentType,
                'delivery_address' => $deliveryAddress,
                'reservation_date' => $reservationDate,
                'pickup_date' => $pickupDate,
                'notes' => $encodedNotes,
                'created_by' => $adminId,
                'confirmed_at' => $confirmedAt,
                'ready_at' => $readyAt,
            ]);

            $itemsDesc = collect($normalizedItems)
                ->map(fn ($i) => "{$i['quantity']}x {$i['product_name']} ({$i['size']})")
                ->implode(', ');
            $formattedTime = $reservation->formatted_pickup_time;
            $scheduleSummary = Carbon::parse($pickupDate)->format('M d, Y') . ($formattedTime ? " · {$formattedTime}" : '');
            $restockItems = $reservation->restockItems();
            $restockNote = '';
            if (!empty($restockItems)) {
                $shortageDesc = collect($restockItems)
                    ->map(fn ($r) => "{$r['product_name']} ({$r['label']}, need +{$r['shortage_qty']} pcs)")
                    ->implode(', ');
                $restockNote = " Restock needed before " . Carbon::parse($pickupDate)->format('M d, Y') . ": {$shortageDesc}.";
            }

            $paymentMethodSummary = $reservation->downpayment_method
                ? " Method: {$reservation->downpayment_method} ({$reservation->payment_preference_label}" . ($reservation->downpayment_proof_path ? ', Proof Uploaded' : '') . ').'
                : " Preference: {$reservation->payment_preference_label}.";

            // Automatically notify all admins when a customer submits a reservation, when pending, or when restocking is required
            if ($adminId === null || $status === Reservation::STATUS_PENDING || !empty($restockItems)) {
                $notifTitle = ($adminId === null || $status === Reservation::STATUS_PENDING)
                    ? (!empty($restockItems) ? 'New Reservation Submitted (Restock Needed)' : 'New Reservation Submitted')
                    : "Reservation Restock Needed — {$reservation->reservation_code}";

                $admins = User::where('role', 'admin')->get();
                foreach ($admins as $admin) {
                    AppNotification::create([
                        'user_id' => $admin->id,
                        'title' => $notifTitle,
                        'message' => "{$reservation->customer_name} submitted reservation {$reservation->reservation_code} ({$itemsDesc}) for {$scheduleSummary}. Total: ₱" . number_format($totalAmount, 2) . " | Downpayment (50%): ₱" . number_format($downPayment, 2) . " | Remaining Balance: ₱" . number_format($remainingBalance, 2) . ".{$paymentMethodSummary}{$restockNote}",
                        'link' => route('admin.reservations.show', $reservation->id),
                        'is_read' => false,
                    ]);
                }
            }

            if ($adminId) {
                $timeDesc = $pickupTime ? " {$pickupTime}" : '';
                AuditLog::create([
                    'user_id' => $adminId,
                    'action' => 'RESERVATION_CREATED',
                    'details' => "Created reservation {$reservation->reservation_code} for {$reservation->customer_name}: {$itemsDesc}, Schedule: {$pickupDate}{$timeDesc}, Status: {$status}, Total: ₱" . number_format($totalAmount, 2) . ", Down Payment: ₱" . number_format($downPayment, 2),
                    'ip_address' => $ipAddress,
                ]);
            }

            return $reservation->fresh(['product', 'customer', 'order']);
        });
    }

    /**
     * Edit an active (non-Completed, non-Cancelled) reservation.
     * Safely adjusts Reserved Stock under row locks across all items without duplicate allocation.
     */
    public static function update(Reservation $reservation, array $data, ?int $adminId = null, ?string $ipAddress = null): Reservation
    {
        return DB::transaction(function () use ($reservation, $data, $adminId, $ipAddress) {
            $lockedReservation = Reservation::where('id', $reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$lockedReservation->canEdit()) {
                throw new \Exception("Reservation {$lockedReservation->reservation_code} is already {$lockedReservation->status} and cannot be edited.");
            }

            $oldItems = $lockedReservation->lineItems();
            $targetStatus = $data['status'] ?? $lockedReservation->status;
            $isCancelling = $targetStatus === Reservation::STATUS_CANCELLED;

            // Gather all old + new product IDs and lock them in deterministic ascending order
            $rawNewProductIds = [];
            if (!empty($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $row) {
                    if (!empty($row['product_id'])) {
                        $rawNewProductIds[] = (int) $row['product_id'];
                    }
                }
            } else {
                $rawNewProductIds[] = (int) ($data['product_id'] ?? $lockedReservation->product_id);
            }

            $allProductIds = array_values(array_unique(array_merge(
                array_map(fn ($i) => (int) $i['product_id'], $oldItems),
                $rawNewProductIds
            )));
            sort($allProductIds);

            $lockedProducts = Product::whereIn('id', $allProductIds)
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Temporarily release existing allocations across all previously allocated items
            $releasedQty = 0;
            if ((int) $lockedReservation->allocated_quantity > 0) {
                foreach ($oldItems as $oldItem) {
                    $itemAllocated = (int) ($oldItem['allocated_quantity'] ?? 0);
                    if ($itemAllocated > 0) {
                        $oldProd = $lockedProducts->get((int) $oldItem['product_id']);
                        if ($oldProd) {
                            $oldProd->reserved_stock = max(0, (int) $oldProd->reserved_stock - $itemAllocated);
                            $oldProd->save();
                        }
                        $releasedQty += $itemAllocated;
                    }
                }
                $lockedReservation->allocated_quantity = 0;
            }

            // Prepare normalized items (fallback to existing items when neither items nor product_id provided)
            $itemData = $data;
            if (empty($itemData['items']) && empty($itemData['product_id'])) {
                $itemData['items'] = $oldItems;
            }
            $enforceMinQuantity = !$isCancelling && (array_key_exists('enforce_min_quantity', $data)
                ? (bool) $data['enforce_min_quantity']
                : ($adminId !== null));
            [$normalizedItems, $newProductsMap, $totalQuantity, $productSubtotal] = self::normalizeAndLockItems($itemData, $enforceMinQuantity);
            foreach ($newProductsMap as $pid => $prod) {
                $lockedProducts->put($pid, $prod);
            }

            $effectiveFulfillmentType = (array_key_exists('fulfillment_type', $data) && in_array($data['fulfillment_type'], [Reservation::FULFILLMENT_PICKUP, Reservation::FULFILLMENT_DELIVERY], true))
                ? $data['fulfillment_type']
                : ($lockedReservation->fulfillment_type ?? Reservation::FULFILLMENT_PICKUP);

            if (!$isCancelling && $effectiveFulfillmentType === Reservation::FULFILLMENT_DELIVERY && !Reservation::meetsDeliveryMinimum($productSubtotal)) {
                throw new \Exception('Delivery is only available for reservations worth ₱300.00 and above. Please choose Pick-up or add more items.');
            }

            $deliveryFee = Reservation::calculateDeliveryFee($productSubtotal, $effectiveFulfillmentType);
            $totalAmount = round($productSubtotal + $deliveryFee, 2);

            $reservationDate = Carbon::parse($data['reservation_date'] ?? $lockedReservation->reservation_date->toDateString())->toDateString();
            $pickupDate = Carbon::parse($data['pickup_date'] ?? $lockedReservation->pickup_date->toDateString())->toDateString();
            $pickupTime = array_key_exists('pickup_time', $data)
                ? (trim((string) $data['pickup_time']) !== '' ? substr(trim((string) $data['pickup_time']), 0, 5) : null)
                : $lockedReservation->pickup_time;

            if (!$isCancelling && $targetStatus !== Reservation::STATUS_COMPLETED) {
                $stockEval = self::evaluateItemsStockShortage($normalizedItems, $lockedProducts);
                $scheduleError = Reservation::validateSchedule(
                    $pickupDate,
                    $pickupTime,
                    null,
                    $totalQuantity,
                    $stockEval['exceeds_stock'],
                    $stockEval['shortage_quantity'],
                    $stockEval['available_stock']
                );
                if ($scheduleError !== null) {
                    throw new \Exception($scheduleError);
                }
            }

            if ($isCancelling) {
                $downPayment = round(max(0, (float) ($data['down_payment'] ?? $lockedReservation->down_payment)), 2);
                $remainingBalance = round(max(0, $totalAmount - $downPayment), 2);
                $paymentStatus = Reservation::computePaymentStatus($totalAmount, $downPayment);
            } else {
                [$downPayment, $remainingBalance, $paymentStatus] = self::resolvePaymentFields(
                    $totalAmount,
                    (float) ($data['down_payment'] ?? $lockedReservation->down_payment),
                    $data['payment_status'] ?? null
                );
            }

            $primaryItem = $normalizedItems[0];
            $plainNotes = array_key_exists('notes', $data)
                ? (isset($data['notes']) ? (string) $data['notes'] : null)
                : $lockedReservation->display_notes;

            $lockedReservation->customer_id = array_key_exists('customer_id', $data)
                ? (!empty($data['customer_id']) ? (int) $data['customer_id'] : null)
                : $lockedReservation->customer_id;
            $lockedReservation->customer_name = trim((string) ($data['customer_name'] ?? $lockedReservation->customer_name));
            $lockedReservation->contact_number = trim((string) ($data['contact_number'] ?? $lockedReservation->contact_number));
            $lockedReservation->product_id = $primaryItem['product_id'];
            $lockedReservation->size = $primaryItem['size'];
            $lockedReservation->quantity = $totalQuantity;
            $lockedReservation->unit_price = $primaryItem['unit_price'];
            $lockedReservation->delivery_fee = $deliveryFee;
            $lockedReservation->total_amount = $totalAmount;
            $lockedReservation->down_payment = $downPayment;
            $lockedReservation->remaining_balance = $remainingBalance;
            $lockedReservation->payment_status = $paymentStatus;
            $lockedReservation->reservation_date = $reservationDate;
            $lockedReservation->pickup_date = $pickupDate;
            if (array_key_exists('fulfillment_type', $data) && in_array($data['fulfillment_type'], [Reservation::FULFILLMENT_PICKUP, Reservation::FULFILLMENT_DELIVERY], true)) {
                $lockedReservation->fulfillment_type = $data['fulfillment_type'];
                $lockedReservation->delivery_address = $data['fulfillment_type'] === Reservation::FULFILLMENT_DELIVERY && !empty($data['delivery_address'])
                    ? trim((string) $data['delivery_address'])
                    : null;
            } elseif (array_key_exists('delivery_address', $data)) {
                $lockedReservation->delivery_address = !empty($data['delivery_address']) ? trim((string) $data['delivery_address']) : null;
            }

            $qtyByProduct = self::aggregateQuantitiesByProduct($normalizedItems);
            $primaryProduct = $lockedProducts->get($primaryItem['product_id']);

            $existingDownpaymentMeta = $lockedReservation->downpaymentMeta();
            if (!empty($data['payment_preference']) && in_array($data['payment_preference'], [Reservation::PAYMENT_PREF_PARTIAL, Reservation::PAYMENT_PREF_FULL], true)) {
                $existingDownpaymentMeta['preference'] = $data['payment_preference'];
            }
            if (!empty($data['downpayment_method'])) {
                $dpMethod = trim((string) $data['downpayment_method']);
                $existingDownpaymentMeta['method'] = $dpMethod;
                if (!empty($data['downpayment_proof_path'])) {
                    $existingDownpaymentMeta['proof_path'] = trim((string) $data['downpayment_proof_path']);
                }
                if (array_key_exists('downpayment_reference', $data)) {
                    $refVal = trim((string) ($data['downpayment_reference'] ?? ''));
                    if ($refVal !== '') {
                        $existingDownpaymentMeta['reference_no'] = $refVal;
                    } else {
                        unset($existingDownpaymentMeta['reference_no']);
                    }
                }
                if ($targetStatus === Reservation::STATUS_PENDING) {
                    $existingDownpaymentMeta['status'] = !empty($existingDownpaymentMeta['proof_path'])
                        ? Reservation::DP_PROOF_PENDING
                        : ($dpMethod === Reservation::DP_METHOD_COD
                            ? Reservation::DP_PROOF_COD
                            : ($dpMethod === Reservation::DP_METHOD_CASH
                                ? Reservation::DP_PROOF_PAY_AT_STORE
                                : Reservation::DP_PROOF_PENDING));
                    unset($existingDownpaymentMeta['rejection_reason']);
                }
            }

            if ($targetStatus === Reservation::STATUS_PENDING) {
                // Allow saving even if some products are low/out of stock (flagged for restocking in Admin Dashboard)
                $lockedReservation->status = Reservation::STATUS_PENDING;
                $lockedReservation->allocated_quantity = 0;
                $lockedReservation->notes = Reservation::encodeNotesWithMeta(
                    $plainNotes,
                    $pickupTime,
                    count($normalizedItems) > 1 ? $normalizedItems : [],
                    $existingDownpaymentMeta
                );
                $lockedReservation->save();
            } elseif (in_array($targetStatus, Reservation::ALLOCATED_STATUSES, true)) {
                // Allocate up to currently available stock without rejecting low/out-of-stock products
                $allocatedTotal = self::allocateAvailableForItems($normalizedItems, $lockedProducts, $pickupDate, $lockedReservation->id);
                $lockedReservation->status = $targetStatus;
                $lockedReservation->allocated_quantity = $allocatedTotal;
                if (!$lockedReservation->confirmed_at) {
                    $lockedReservation->confirmed_at = now();
                }
                if ($targetStatus === Reservation::STATUS_READY && !$lockedReservation->ready_at) {
                    $lockedReservation->ready_at = now();
                }
                if (!empty($existingDownpaymentMeta)) {
                    $existingDownpaymentMeta['status'] = Reservation::DP_PROOF_APPROVED;
                    $existingDownpaymentMeta['verified_at'] = $existingDownpaymentMeta['verified_at'] ?? now()->toDateTimeString();
                    $existingDownpaymentMeta['verified_by'] = $existingDownpaymentMeta['verified_by'] ?? $adminId;
                    unset($existingDownpaymentMeta['rejection_reason']);
                }
                $lockedReservation->notes = Reservation::encodeNotesWithMeta(
                    $plainNotes,
                    $pickupTime,
                    count($normalizedItems) > 1 ? $normalizedItems : [],
                    $existingDownpaymentMeta
                );
                $lockedReservation->save();
            } elseif ($targetStatus === Reservation::STATUS_COMPLETED) {
                foreach ($qtyByProduct as $pid => $reqQty) {
                    self::validateAndAllocateStock($lockedProducts->get($pid), $reqQty, $pickupDate, $lockedReservation->id);
                }
                foreach ($normalizedItems as &$item) {
                    $item['allocated_quantity'] = (int) $item['quantity'];
                }
                unset($item);
                $lockedReservation->status = Reservation::STATUS_CONFIRMED;
                $lockedReservation->allocated_quantity = $totalQuantity;
                if (!$lockedReservation->confirmed_at) {
                    $lockedReservation->confirmed_at = now();
                }
                $lockedReservation->notes = Reservation::encodeNotesWithMeta(
                    $plainNotes,
                    $pickupTime,
                    count($normalizedItems) > 1 ? $normalizedItems : [],
                    $existingDownpaymentMeta
                );
                $lockedReservation->save();

                return self::completeLockedReservation(
                    $lockedReservation,
                    $lockedProducts,
                    $adminId,
                    $ipAddress,
                    $data['payment_method'] ?? 'cash'
                );
            } elseif ($isCancelling) {
                $lockedReservation->notes = Reservation::encodeNotesWithMeta(
                    $plainNotes,
                    $pickupTime,
                    count($normalizedItems) > 1 ? $normalizedItems : [],
                    $existingDownpaymentMeta
                );
                $cleanReason = !empty($data['cancellation_reason'])
                    ? trim((string) $data['cancellation_reason'])
                    : 'Cancelled by administrator.';
                $initiatedBy = $data['cancellation_initiated_by'] ?? Reservation::CANCELLED_BY_CUSTOMER;

                self::applyCancellationSnapshot(
                    $lockedReservation,
                    $cleanReason,
                    $initiatedBy,
                    $adminId,
                    $ipAddress,
                    $releasedQty,
                    $primaryProduct
                );

                return $lockedReservation->fresh(['product', 'customer', 'order', 'refundConfirmer']);
            } else {
                throw new \Exception("Invalid reservation status: {$targetStatus}");
            }

            if ($adminId) {
                $itemsDesc = collect($normalizedItems)
                    ->map(fn ($i) => "{$i['quantity']}x {$i['product_name']}")
                    ->implode(', ');
                AuditLog::create([
                    'user_id' => $adminId,
                    'action' => 'RESERVATION_UPDATED',
                    'details' => "Updated reservation {$lockedReservation->reservation_code} ({$lockedReservation->customer_name}): {$itemsDesc}, Pickup: {$pickupDate}, Status: {$lockedReservation->status}, Balance: ₱" . number_format($remainingBalance, 2),
                    'ip_address' => $ipAddress,
                ]);
            }

            return $lockedReservation->fresh(['product', 'customer', 'order']);
        });
    }

    /**
     * Confirm a Pending reservation -> allocates Reserved Stock across all reserved items (does NOT deduct Physical Stock).
     */
    public static function confirm(Reservation $reservation, ?int $adminId = null, ?string $ipAddress = null): Reservation
    {
        return DB::transaction(function () use ($reservation, $adminId, $ipAddress) {
            $lockedReservation = Reservation::where('id', $reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReservation->status === Reservation::STATUS_CONFIRMED) {
                return $lockedReservation->fresh(['product', 'customer', 'order']);
            }

            if ($lockedReservation->status !== Reservation::STATUS_PENDING) {
                throw new \Exception("Only Pending reservations can be confirmed. Current status: {$lockedReservation->status}.");
            }

            $lockedProducts = self::lockReservationProducts($lockedReservation);
            $items = $lockedReservation->lineItems();
            $dpMeta = $lockedReservation->downpaymentMeta();

            if ($lockedReservation->allocated_quantity === 0) {
                $allocatedTotal = self::allocateAvailableForItems(
                    $items,
                    $lockedProducts,
                    $lockedReservation->pickup_date->toDateString(),
                    $lockedReservation->id
                );
                $lockedReservation->allocated_quantity = $allocatedTotal;
            }

            if (!empty($dpMeta)) {
                $isCodNoProof = ($dpMeta['method'] ?? null) === Reservation::DP_METHOD_COD && empty($dpMeta['proof_path']);
                $dpMeta['status'] = $isCodNoProof ? Reservation::DP_PROOF_COD : Reservation::DP_PROOF_APPROVED;
                $dpMeta['verified_at'] = now()->toDateTimeString();
                $dpMeta['verified_by'] = $adminId;
                unset($dpMeta['rejection_reason']);
            }

            if (count($items) > 1 || !empty($dpMeta)) {
                $lockedReservation->notes = Reservation::encodeNotesWithMeta(
                    $lockedReservation->display_notes,
                    $lockedReservation->pickup_time,
                    count($items) > 1 ? $items : [],
                    $dpMeta
                );
            }

            $lockedReservation->status = Reservation::STATUS_CONFIRMED;
            $lockedReservation->confirmed_at = now();
            $lockedReservation->save();

            // Mark matching unread admin reservation notifications as read upon confirmation
            $adminIds = User::where('role', 'admin')->pluck('id');
            if ($adminIds->isNotEmpty()) {
                AppNotification::whereIn('user_id', $adminIds)
                    ->where('is_read', false)
                    ->where('message', 'like', '%' . $lockedReservation->reservation_code . '%')
                    ->update(['is_read' => true]);
            }

            // Notify customer if linked to a customer account (customer-facing status is "Preparing")
            if ($lockedReservation->customer_id) {
                $schedLabel = $lockedReservation->pickup_date->format('M d, Y')
                    . ($lockedReservation->formatted_pickup_time ? ' · ' . $lockedReservation->formatted_pickup_time : '');
                AppNotification::create([
                    'user_id' => $lockedReservation->customer_id,
                    'title' => "Reservation Preparing ({$lockedReservation->reservation_code})",
                    'message' => "Your reservation {$lockedReservation->reservation_code} is now Preparing. Schedule: {$schedLabel}. Remaining 50% balance of ₱" . number_format((float) $lockedReservation->remaining_balance, 2) . ' is payable upon completion.',
                    'link' => route('customer.reservations.receipt', $lockedReservation->id),
                    'is_read' => false,
                ]);
            }

            if ($adminId) {
                $itemsDesc = collect($items)->map(fn ($i) => "{$i['quantity']}x {$i['product_name']}")->implode(', ');
                AuditLog::create([
                    'user_id' => $adminId,
                    'action' => 'RESERVATION_CONFIRMED',
                    'details' => "Confirmed reservation {$lockedReservation->reservation_code}: verified 50% downpayment and allocated {$itemsDesc} to Reserved Stock.",
                    'ip_address' => $ipAddress,
                ]);
            }

            return $lockedReservation->fresh(['product', 'customer', 'order']);
        });
    }

    /**
     * Approve a customer's submitted 50% downpayment proof (or Cash at Store payment) and confirm the reservation.
     */
    public static function approveDownpayment(Reservation $reservation, ?int $adminId = null, ?string $ipAddress = null): Reservation
    {
        return self::confirm($reservation, $adminId, $ipAddress);
    }

    /**
     * Reject a submitted downpayment proof, keeping the reservation Pending and notifying the customer to re-upload.
     */
    public static function rejectDownpayment(
        Reservation $reservation,
        string $reason,
        ?int $adminId = null,
        ?string $ipAddress = null
    ): Reservation {
        return DB::transaction(function () use ($reservation, $reason, $adminId, $ipAddress) {
            $lockedReservation = Reservation::where('id', $reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReservation->status !== Reservation::STATUS_PENDING) {
                throw new \Exception("Only Pending reservations can have their downpayment proof rejected. Current status: {$lockedReservation->status}.");
            }

            $cleanReason = trim($reason) !== '' ? trim($reason) : 'Payment proof could not be verified. Please upload a clear screenshot or receipt.';
            $dpMeta = $lockedReservation->downpaymentMeta();
            $dpMeta['method'] = $dpMeta['method'] ?? Reservation::DP_METHOD_GCASH;
            $dpMeta['status'] = Reservation::DP_PROOF_REJECTED;
            $dpMeta['rejection_reason'] = $cleanReason;
            $dpMeta['verified_at'] = now()->toDateTimeString();
            $dpMeta['verified_by'] = $adminId;

            $items = $lockedReservation->lineItems();
            $lockedReservation->notes = Reservation::encodeNotesWithMeta(
                $lockedReservation->display_notes,
                $lockedReservation->pickup_time,
                count($items) > 1 ? $items : [],
                $dpMeta
            );
            $lockedReservation->save();

            // Mark matching unread admin notification as read now that admin reviewed it
            $adminIds = User::where('role', 'admin')->pluck('id');
            if ($adminIds->isNotEmpty()) {
                AppNotification::whereIn('user_id', $adminIds)
                    ->where('is_read', false)
                    ->where('message', 'like', '%' . $lockedReservation->reservation_code . '%')
                    ->update(['is_read' => true]);
            }

            // Notify customer with exact reason & link to re-upload proof
            if ($lockedReservation->customer_id) {
                AppNotification::create([
                    'user_id' => $lockedReservation->customer_id,
                    'title' => "Downpayment Proof Rejected ({$lockedReservation->reservation_code})",
                    'message' => "Your 50% downpayment proof for reservation {$lockedReservation->reservation_code} was rejected. Reason: {$cleanReason} Please re-upload a valid proof of payment.",
                    'link' => route('customer.reservations.receipt', $lockedReservation->id),
                    'is_read' => false,
                ]);
            }

            if ($adminId) {
                AuditLog::create([
                    'user_id' => $adminId,
                    'action' => 'RESERVATION_DOWNPAYMENT_REJECTED',
                    'details' => "Rejected 50% downpayment proof for reservation {$lockedReservation->reservation_code} ({$lockedReservation->customer_name}). Reason: {$cleanReason}",
                    'ip_address' => $ipAddress,
                ]);
            }

            return $lockedReservation->fresh(['product', 'customer', 'order']);
        });
    }

    /**
     * Allow a customer whose downpayment proof was rejected to resubmit proof (or switch to Cash at Store).
     */
    public static function resubmitDownpaymentProof(
        Reservation $reservation,
        string $method,
        ?string $proofPath = null,
        ?string $referenceNo = null
    ): Reservation {
        return DB::transaction(function () use ($reservation, $method, $proofPath, $referenceNo) {
            $lockedReservation = Reservation::where('id', $reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReservation->status !== Reservation::STATUS_PENDING) {
                throw new \Exception('Payment proof can only be updated while the reservation is still Pending.');
            }

            $dpMeta = [
                'method' => $method,
                'preference' => $lockedReservation->payment_preference,
                'proof_path' => $proofPath,
                'reference_no' => $referenceNo && trim($referenceNo) !== '' ? trim($referenceNo) : null,
                'status' => $method === Reservation::DP_METHOD_COD
                    ? Reservation::DP_PROOF_COD
                    : ($method === Reservation::DP_METHOD_CASH
                        ? Reservation::DP_PROOF_PAY_AT_STORE
                        : Reservation::DP_PROOF_PENDING),
            ];
            $dpMeta = array_filter($dpMeta, fn ($v) => $v !== null && $v !== '');

            $items = $lockedReservation->lineItems();
            $lockedReservation->notes = Reservation::encodeNotesWithMeta(
                $lockedReservation->display_notes,
                $lockedReservation->pickup_time,
                count($items) > 1 ? $items : [],
                $dpMeta
            );
            $lockedReservation->save();

            $admins = User::where('role', 'admin')->get();
            foreach ($admins as $admin) {
                AppNotification::create([
                    'user_id' => $admin->id,
                    'title' => 'Downpayment Proof Resubmitted — Review Required',
                    'message' => "{$lockedReservation->customer_name} resubmitted 50% downpayment proof (₱" . number_format((float) $lockedReservation->down_payment, 2) . " via {$method}) for reservation {$lockedReservation->reservation_code}.",
                    'link' => route('admin.reservations.show', $lockedReservation->id),
                    'is_read' => false,
                ]);
            }

            return $lockedReservation->fresh(['product', 'customer', 'order']);
        });
    }

    /**
     * Mark reservation Ready for Pickup -> preserves existing Reserved Stock allocation without duplicate allocation.
     */
    public static function markReadyForPickup(Reservation $reservation, ?int $adminId = null, ?string $ipAddress = null): Reservation
    {
        return DB::transaction(function () use ($reservation, $adminId, $ipAddress) {
            $lockedReservation = Reservation::where('id', $reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReservation->status === Reservation::STATUS_READY) {
                return $lockedReservation->fresh(['product', 'customer', 'order']);
            }

            if (!in_array($lockedReservation->status, [Reservation::STATUS_PENDING, Reservation::STATUS_CONFIRMED], true)) {
                throw new \Exception("Cannot mark reservation {$lockedReservation->reservation_code} as Ready for Pickup from status '{$lockedReservation->status}'.");
            }

            $lockedProducts = self::lockReservationProducts($lockedReservation);
            $items = $lockedReservation->lineItems();

            // Allocate ONLY if not already allocated (prevents duplicate allocation on Confirmed -> Ready for Pickup)
            if ($lockedReservation->allocated_quantity === 0) {
                $allocatedTotal = self::allocateAvailableForItems(
                    $items,
                    $lockedProducts,
                    $lockedReservation->pickup_date->toDateString(),
                    $lockedReservation->id
                );
                $lockedReservation->allocated_quantity = $allocatedTotal;
                if (count($items) > 1) {
                    $lockedReservation->notes = Reservation::encodeNotesWithMeta(
                        $lockedReservation->display_notes,
                        $lockedReservation->pickup_time,
                        $items,
                        $lockedReservation->downpaymentMeta()
                    );
                }
                if (!$lockedReservation->confirmed_at) {
                    $lockedReservation->confirmed_at = now();
                }
            }

            $lockedReservation->status = Reservation::STATUS_READY;
            $lockedReservation->ready_at = now();
            $lockedReservation->save();

            if ($adminId) {
                $itemsDesc = collect($items)->map(fn ($i) => "{$i['quantity']}x {$i['product_name']}")->implode(', ');
                AuditLog::create([
                    'user_id' => $adminId,
                    'action' => 'RESERVATION_READY',
                    'details' => "Marked reservation {$lockedReservation->reservation_code} as Ready for Pickup ({$itemsDesc}).",
                    'ip_address' => $ipAddress,
                ]);
            }

            return $lockedReservation->fresh(['product', 'customer', 'order']);
        });
    }

    /**
     * Complete a Confirmed or Ready for Pickup reservation:
     * - Releases Reserved Stock for every reserved item
     * - Deducts Physical Stock via FIFO for every reserved item
     * - Logs a single fulfilled Order + OrderItems + Sale into ledger/reports (no double-counting down payments)
     */
    public static function complete(Reservation $reservation, ?int $adminId = null, ?string $ipAddress = null, string $paymentMethod = 'cash'): Reservation
    {
        return DB::transaction(function () use ($reservation, $adminId, $ipAddress, $paymentMethod) {
            $lockedReservation = Reservation::where('id', $reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$lockedReservation->canComplete()) {
                throw new \Exception("Only Confirmed or Ready for Pickup reservations can be marked Completed. Current status: {$lockedReservation->status}.");
            }

            $lockedProducts = self::lockReservationProducts($lockedReservation);

            return self::completeLockedReservation($lockedReservation, $lockedProducts, $adminId, $ipAddress, $paymentMethod);
        });
    }

    /**
     * Tiered Delivery Fee rule for converted reservations:
     * - Reserved Product Subtotal >= ₱3,000.00 -> ₱0.00 (Free Delivery)
     * - Reserved Product Subtotal <  ₱3,000.00 -> ₱25.00
     */
    public static function calculateReservationDeliveryFee(float $productSubtotal): float
    {
        return round($productSubtotal, 2) >= Reservation::FREE_DELIVERY_THRESHOLD
            ? 0.00
            : Reservation::STANDARD_DELIVERY_FEE;
    }

    /**
     * Compute delivery fee, updated total amount, and pending COD balance for a converted reservation.
     *
     * @return array{
     *     product_subtotal: float,
     *     delivery_fee: float,
     *     total_amount: float,
     *     down_payment_paid: float,
     *     pending_balance: float,
     *     is_fully_paid: bool
     * }
     */
    public static function calculateDeliveryConversionBreakdown(float $productSubtotal, float $downPayment): array
    {
        $subtotal = round(max(0.0, $productSubtotal), 2);
        $deliveryFee = self::calculateReservationDeliveryFee($subtotal);
        $totalAmount = round($subtotal + $deliveryFee, 2);
        $downPaymentPaid = round(max(0.0, $downPayment), 2);
        $pendingBalance = round(max(0.0, $totalAmount - $downPaymentPaid), 2);

        return [
            'product_subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'total_amount' => $totalAmount,
            'down_payment_paid' => $downPaymentPaid,
            'pending_balance' => $pendingBalance,
            'is_fully_paid' => $pendingBalance <= 0.00,
        ];
    }

    /**
     * Convert an unclaimed Confirmed or Ready for Pickup reservation to Rider Delivery on its scheduled pickup date.
     * - Validates pickup day (Asia/Manila), delivery address, and active rider.
     * - Keeps quantity locked in Reserved Stock while in transit (does NOT deduct Physical Stock yet).
     * - Creates linked Delivery Order + Delivery record with explicit Down Payment Paid and Pending Balance (COD).
     */
    public static function convertToDelivery(
        Reservation $reservation,
        string $deliveryAddress,
        int $riderId,
        ?int $adminId = null,
        ?string $ipAddress = null
    ): Reservation {
        return DB::transaction(function () use ($reservation, $deliveryAddress, $riderId, $adminId, $ipAddress) {
            $lockedReservation = Reservation::where('id', $reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($lockedReservation->status, [Reservation::STATUS_CONFIRMED, Reservation::STATUS_READY], true)) {
                throw new \Exception("Only Confirmed or Ready for Pickup reservations can be converted to Rider Delivery. Current status: {$lockedReservation->status}.");
            }

            if ($lockedReservation->order_id !== null || $lockedReservation->status === Reservation::STATUS_OUT_FOR_DELIVERY) {
                throw new \Exception("Reservation {$lockedReservation->reservation_code} has already been converted to Rider Delivery.");
            }

            $nowManila = Carbon::now('Asia/Manila');
            if (!$lockedReservation->isPickupDay($nowManila)) {
                $pickupLabel = $lockedReservation->pickup_date?->format('M d, Y') ?? 'scheduled date';
                throw new \Exception("Conversion to Rider Delivery is only available on the scheduled pickup date ({$pickupLabel}).");
            }

            $cleanAddress = trim($deliveryAddress);
            if ($cleanAddress === '') {
                throw new \Exception('A delivery destination address is required before dispatching to a rider.');
            }

            $rider = User::where('id', $riderId)
                ->where('role', 'rider')
                ->where('status', 'active')
                ->first();

            if (!$rider) {
                throw new \Exception('Please select an active delivery rider.');
            }

            $lockedProducts = self::lockReservationProducts($lockedReservation);
            $items = $lockedReservation->lineItems();

            // Keep stock locked in Reserved Stock while in transit (never deduct Physical Stock before rider confirms delivery)
            if ((int) $lockedReservation->allocated_quantity < (int) $lockedReservation->quantity) {
                foreach ($items as &$item) {
                    $missingQty = (int) $item['quantity'] - (int) ($item['allocated_quantity'] ?? 0);
                    if ($missingQty > 0) {
                        self::validateAndAllocateStock(
                            $lockedProducts->get((int) $item['product_id']),
                            $missingQty,
                            $lockedReservation->pickup_date->toDateString(),
                            $lockedReservation->id
                        );
                        $item['allocated_quantity'] = (int) $item['quantity'];
                    }
                }
                unset($item);
                $lockedReservation->allocated_quantity = (int) $lockedReservation->quantity;
                if (count($items) > 1) {
                    $lockedReservation->notes = Reservation::encodeNotesWithMeta(
                        $lockedReservation->display_notes,
                        $lockedReservation->pickup_time,
                        $items,
                        $lockedReservation->downpaymentMeta()
                    );
                }
            }

            $isUnpaidCod = $lockedReservation->isCashOnDelivery()
                && empty($lockedReservation->downpayment_proof_path);

            $effectiveDownPayment = $isUnpaidCod ? 0.00 : (float) $lockedReservation->down_payment;

            $breakdown = self::calculateDeliveryConversionBreakdown(
                $lockedReservation->productSubtotal(),
                $effectiveDownPayment
            );

            // Resolve customer User linkage
            $customer = $lockedReservation->customer_id ? User::find($lockedReservation->customer_id) : null;
            if (!$customer) {
                $customer = User::firstOrCreate(
                    ['email' => 'reservation@dairybox.local'],
                    [
                        'name' => 'Reservation Customer',
                        'role' => 'customer',
                        'status' => 'active',
                        'password' => bcrypt(Str::random(32)),
                    ]
                );
            }

            $orderNumber = $lockedReservation->reservation_code;
            if (Order::where('order_number', $orderNumber)->exists()) {
                $orderNumber = $lockedReservation->reservation_code . '-DEL';
            }

            $scheduleTime = $lockedReservation->pickup_time
                ? ($lockedReservation->pickup_time . ':00')
                : $nowManila->format('H:i:s');

            $orderPayload = [
                'order_number' => $orderNumber,
                'customer_id' => $customer->id,
                'rider_id' => $rider->id,
                'order_type' => 'Delivery',
                'payment_method' => $breakdown['is_fully_paid'] ? 'reservation_prepaid' : 'cod',
                'payment_status' => $breakdown['is_fully_paid'] ? 'paid' : 'pending',
                'paid_at' => $breakdown['is_fully_paid'] ? $nowManila : null,
                'delivery_address' => Str::limit($cleanAddress, 250),
                'schedule_date' => $lockedReservation->pickup_date->toDateString(),
                'schedule_time' => $scheduleTime,
                'subtotal' => $breakdown['product_subtotal'],
                'delivery_fee' => $breakdown['delivery_fee'],
                'total_amount' => $breakdown['total_amount'],
                'order_status' => 'Out for Delivery',
            ];

            if (Schema::hasColumn('orders', 'down_payment_paid')) {
                $orderPayload['down_payment_paid'] = $breakdown['down_payment_paid'];
            }
            if (Schema::hasColumn('orders', 'pending_balance')) {
                $orderPayload['pending_balance'] = $breakdown['pending_balance'];
            }

            $order = Order::create($orderPayload);

            foreach ($items as $item) {
                $itemProduct = $lockedProducts->get((int) $item['product_id']);
                $orderItem = OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => (int) $item['product_id'],
                    'quantity' => (int) $item['quantity'],
                    'price' => (float) $item['unit_price'],
                    'subtotal' => (float) $item['subtotal'],
                ]);

                Product::saveOrderItemCustomization(
                    $orderItem->id,
                    $itemProduct?->milk_type ?? 'Cow',
                    $item['size'] ?? $itemProduct?->size ?? 'Medium'
                );
            }

            Delivery::create([
                'order_id' => $order->id,
                'rider_id' => $rider->id,
                'delivery_status' => 'Out for Delivery',
            ]);

            $lockedReservation->status = Reservation::STATUS_OUT_FOR_DELIVERY;
            $lockedReservation->fulfillment_type = Reservation::FULFILLMENT_DELIVERY;
            $lockedReservation->delivery_address = Str::limit($cleanAddress, 250);
            $lockedReservation->rider_id = $rider->id;
            $lockedReservation->delivery_fee = $breakdown['delivery_fee'];
            $lockedReservation->total_amount = $breakdown['total_amount'];
            $lockedReservation->remaining_balance = $breakdown['pending_balance'];
            $lockedReservation->payment_status = $breakdown['is_fully_paid']
                ? Reservation::PAYMENT_PAID
                : Reservation::PAYMENT_PARTIAL;
            $lockedReservation->order_id = $order->id;
            $lockedReservation->dispatched_at = $nowManila;
            $lockedReservation->save();

            // Notify assigned rider with exact COD collection summary
            $collectionNote = $breakdown['is_fully_paid']
                ? 'Fully Paid (₱0.00 to collect).'
                : 'Collect Pending Balance (COD): ₱' . number_format($breakdown['pending_balance'], 2) . ' (Down Payment Paid: ₱' . number_format($breakdown['down_payment_paid'], 2) . ').';
            $itemsSummary = collect($items)->map(fn ($i) => "{$i['quantity']}x {$i['product_name']}")->implode(', ');

            AppNotification::create([
                'user_id' => $rider->id,
                'title' => "Reservation Delivery Assigned: {$order->order_number}",
                'message' => "Deliver {$itemsSummary} to {$lockedReservation->customer_name} at {$cleanAddress}. {$collectionNote}",
                'link' => route('rider.dashboard'),
                'is_read' => false,
            ]);

            if ($lockedReservation->customer_id) {
                AppNotification::create([
                    'user_id' => $lockedReservation->customer_id,
                    'title' => "Reservation Converted to Delivery ({$lockedReservation->reservation_code})",
                    'message' => "Your reservation has been dispatched via rider {$rider->name} to {$cleanAddress}. {$collectionNote}",
                    'link' => route('customer.orders.show', $order->id),
                    'is_read' => false,
                ]);
            }

            if ($adminId) {
                $feeText = $breakdown['delivery_fee'] > 0
                    ? '₱' . number_format($breakdown['delivery_fee'], 2)
                    : '₱0.00 (Free)';
                AuditLog::create([
                    'user_id' => $adminId,
                    'action' => 'RESERVATION_CONVERTED_TO_DELIVERY',
                    'details' => "Converted reservation {$lockedReservation->reservation_code} ({$lockedReservation->customer_name}) to Rider Delivery. Rider: {$rider->name}, Destination: {$cleanAddress}, Subtotal: ₱" . number_format($breakdown['product_subtotal'], 2) . ", Delivery Fee: {$feeText}, Total: ₱" . number_format($breakdown['total_amount'], 2) . ", Down Payment Paid: ₱" . number_format($breakdown['down_payment_paid'], 2) . ", Pending COD Balance: ₱" . number_format($breakdown['pending_balance'], 2) . ". Stock remains locked in Reserved Stock ({$lockedReservation->allocated_quantity} pcs) until delivery confirmation.",
                    'ip_address' => $ipAddress,
                ]);
            }

            return $lockedReservation->fresh(['product', 'customer', 'order.delivery', 'rider', 'refundConfirmer']);
        });
    }

    /**
     * Finalize a converted reservation when the assigned rider confirms delivery.
     * Executed inside the rider delivery DB transaction:
     * - Releases Reserved Stock
     * - Deducts Physical Stock via FIFO
     * - Marks Reservation Completed
     * - Logs a single fulfilled Sale and refreshes demand forecasts
     */
    public static function completeConvertedDeliveryOrder(Order $order, ?int $riderId = null, ?string $ipAddress = null): ?Reservation
    {
        $lockedReservation = Reservation::where('order_id', $order->id)
            ->lockForUpdate()
            ->first();

        if (!$lockedReservation) {
            return null;
        }

        if ($lockedReservation->status === Reservation::STATUS_COMPLETED) {
            return $lockedReservation;
        }

        $lockedProducts = self::lockReservationProducts($lockedReservation);
        $items = $lockedReservation->lineItems();

        foreach ($items as $item) {
            $itemProduct = $lockedProducts->get((int) $item['product_id']);
            if (!$itemProduct) {
                continue;
            }
            $itemAllocated = (int) ($item['allocated_quantity'] ?? 0);
            if ($itemAllocated > 0) {
                $itemProduct->reserved_stock = max(0, (int) $itemProduct->reserved_stock - $itemAllocated);
                $itemProduct->save();
            }

            InventoryService::deductStock(
                $itemProduct->id,
                (int) $item['quantity'],
                "Reservation Delivery Completed #{$lockedReservation->reservation_code}",
                true,
                $lockedReservation->pickup_date?->toDateString()
            );
        }

        $nowManila = Carbon::now('Asia/Manila');

        $lockedReservation->status = Reservation::STATUS_COMPLETED;
        $lockedReservation->allocated_quantity = 0;
        $lockedReservation->payment_status = Reservation::PAYMENT_PAID;
        $lockedReservation->remaining_balance = 0.00;
        $lockedReservation->completed_at = $nowManila;
        $lockedReservation->save();

        if (!Sale::where('order_id', $order->id)->exists()) {
            Sale::create([
                'order_id' => $order->id,
                'total_amount' => (float) $order->total_amount,
                'sales_date' => $nowManila->toDateString(),
            ]);
        }

        if ($riderId) {
            $codAmount = $order->collectibleCodAmount();
            $itemsDesc = collect($items)->map(fn ($i) => "{$i['quantity']}x {$i['product_name']}")->implode(', ');
            $commCalc = RiderCommissionService::calculateOrderCommission($order->riderCommissionBaseAmount());
            $commAmountText = number_format($commCalc['commission_amount'], 2);
            $collectionMethod = $order->balanceCollectionMethodLabel();

            AuditLog::create([
                'user_id' => $riderId,
                'action' => 'RESERVATION_DELIVERY_COMPLETED',
                'details' => "Completed converted reservation delivery {$lockedReservation->reservation_code} ({$lockedReservation->customer_name}): deducted {$itemsDesc} from Physical Stock, released Reserved Stock, logged sale ₱" . number_format((float) $order->total_amount, 2) . ", Balance Collected ({$collectionMethod}): ₱" . number_format($codAmount, 2) . ", Rider Commission Earned: ₱{$commAmountText} ({$commCalc['tier_label']}).",
                'ip_address' => $ipAddress,
            ]);
        }

        try {
            $targetMonth = $nowManila->copy()->addMonth()->format('Y-m');
            ForecastService::generateAllProducts($targetMonth);
        } catch (\Throwable $th) {
            Log::warning('Forecast auto-refresh after reservation delivery completion failed: ' . $th->getMessage());
        }

        return $lockedReservation->fresh(['product', 'customer', 'order', 'rider']);
    }

    /**
     * Handle cancellation or failed delivery for a converted reservation delivery.
     * Releases Reserved Stock back to Available Stock WITHOUT inflating Physical Stock.
     */
    public static function cancelConvertedDeliveryOrder(
        Order $order,
        string $reason,
        ?int $actorId = null,
        ?string $ipAddress = null,
        string $initiatedBy = Reservation::CANCELLED_BY_CUSTOMER
    ): ?Reservation {
        $lockedReservation = Reservation::where('order_id', $order->id)
            ->lockForUpdate()
            ->first();

        if (!$lockedReservation || $lockedReservation->status === Reservation::STATUS_CANCELLED) {
            return $lockedReservation;
        }

        $lockedProducts = self::lockReservationProducts($lockedReservation);
        $items = $lockedReservation->lineItems();

        $releasedQty = 0;
        if ((int) $lockedReservation->allocated_quantity > 0) {
            foreach ($items as $item) {
                $itemAllocated = (int) ($item['allocated_quantity'] ?? 0);
                if ($itemAllocated > 0) {
                    $itemProduct = $lockedProducts->get((int) $item['product_id']);
                    if ($itemProduct) {
                        $itemProduct->reserved_stock = max(0, (int) $itemProduct->reserved_stock - $itemAllocated);
                        $itemProduct->save();
                    }
                    $releasedQty += $itemAllocated;
                }
            }
            $lockedReservation->allocated_quantity = 0;
        }

        $primaryProduct = $lockedProducts->get((int) $lockedReservation->product_id) ?? $lockedProducts->first();

        self::applyCancellationSnapshot(
            $lockedReservation,
            trim($reason) !== '' ? trim($reason) : 'Converted reservation delivery cancelled/failed.',
            $initiatedBy,
            $actorId,
            $ipAddress,
            $releasedQty,
            $primaryProduct
        );

        return $lockedReservation->fresh(['product', 'customer', 'order', 'rider']);
    }

    /**
     * Backend source of truth for cancellation fee and refund calculation.
     * Always reads policy percentages dynamically from database settings unless explicitly provided.
     *
     * Rules:
     * - Customer-Initiated + Fee Enabled:
     *     Cancellation Fee Amount = Down Payment * (Cancellation Fee % / 100)
     *     Refund Amount = Down Payment - Cancellation Fee Amount
     * - Full Refund Override (₱0 Fee):
     *     Issued when Cancellation Fee is Disabled OR Business cancels due to inability to fulfill.
     *
     * @return array{
     *     cancellation_initiated_by: string,
     *     applied_fee_percentage: float,
     *     cancellation_fee_amount: float,
     *     refund_amount: float,
     *     refund_status: string,
     *     applied_policy_description: string
     * }
     */
    public static function calculateCancellationAmounts(
        float $downPayment,
        string $initiatedBy = Reservation::CANCELLED_BY_CUSTOMER,
        ?array $policy = null
    ): array {
        $policy = $policy ?? SettingService::getReservationCancellationPolicy();
        $normalizedDownPayment = round(max(0.0, $downPayment), 2);
        $initiator = $initiatedBy === Reservation::CANCELLED_BY_BUSINESS
            ? Reservation::CANCELLED_BY_BUSINESS
            : Reservation::CANCELLED_BY_CUSTOMER;

        $feeEnabled = (bool) ($policy['enabled'] ?? false);

        if ($initiator === Reservation::CANCELLED_BY_BUSINESS || !$feeEnabled) {
            $appliedFeePercentage = 0.00;
            $cancellationFeeAmount = 0.00;
            $refundAmount = $normalizedDownPayment;
        } else {
            $appliedFeePercentage = round(max(0.0, min(100.0, (float) ($policy['fee_percentage'] ?? 0.0))), 2);
            $cancellationFeeAmount = round($normalizedDownPayment * ($appliedFeePercentage / 100), 2);
            $refundAmount = round(max(0.0, $normalizedDownPayment - $cancellationFeeAmount), 2);
        }

        $refundStatus = $refundAmount > 0
            ? Reservation::REFUND_PENDING
            : Reservation::REFUND_NOT_APPLICABLE;

        return [
            'cancellation_initiated_by' => $initiator,
            'applied_fee_percentage' => $appliedFeePercentage,
            'cancellation_fee_amount' => $cancellationFeeAmount,
            'refund_amount' => $refundAmount,
            'refund_status' => $refundStatus,
            'applied_policy_description' => trim((string) ($policy['description'] ?? '')),
        ];
    }

    /**
     * Cancel a reservation -> releases Reserved Stock back to Available Stock and saves a permanent
     * cancellation & refund snapshot based on the active database policy.
     */
    public static function cancel(
        Reservation $reservation,
        ?string $reason = null,
        ?int $adminId = null,
        ?string $ipAddress = null,
        string $initiatedBy = Reservation::CANCELLED_BY_CUSTOMER
    ): Reservation {
        return DB::transaction(function () use ($reservation, $reason, $adminId, $ipAddress, $initiatedBy) {
            $lockedReservation = Reservation::where('id', $reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$lockedReservation->canCancel()) {
                throw new \Exception("Reservation {$lockedReservation->reservation_code} cannot be cancelled from status '{$lockedReservation->status}'.");
            }

            $lockedProducts = self::lockReservationProducts($lockedReservation);
            $items = $lockedReservation->lineItems();

            $releasedQty = 0;
            if ((int) $lockedReservation->allocated_quantity > 0) {
                foreach ($items as $item) {
                    $itemAllocated = (int) ($item['allocated_quantity'] ?? 0);
                    if ($itemAllocated > 0) {
                        $itemProduct = $lockedProducts->get((int) $item['product_id']);
                        if ($itemProduct) {
                            $itemProduct->reserved_stock = max(0, (int) $itemProduct->reserved_stock - $itemAllocated);
                            $itemProduct->save();
                        }
                        $releasedQty += $itemAllocated;
                    }
                }
                $lockedReservation->allocated_quantity = 0;
            }

            $primaryProduct = $lockedProducts->get((int) $lockedReservation->product_id) ?? $lockedProducts->first();

            $defaultReason = $initiatedBy === Reservation::CANCELLED_BY_BUSINESS
                ? 'Cancelled by business (unable to fulfill order).'
                : 'Cancelled at customer request.';
            $cleanReason = $reason && trim($reason) !== '' ? trim($reason) : $defaultReason;

            self::applyCancellationSnapshot(
                $lockedReservation,
                $cleanReason,
                $initiatedBy,
                $adminId,
                $ipAddress,
                $releasedQty,
                $primaryProduct
            );

            return $lockedReservation->fresh(['product', 'customer', 'order', 'refundConfirmer']);
        });
    }

    /**
     * Explicitly confirm physical/digital refund handover for a cancelled reservation.
     * Refunds remain Pending until this method is executed by an administrator.
     */
    public static function confirmRefund(
        Reservation $reservation,
        string $refundMethod = 'Cash',
        ?string $refundReference = null,
        ?int $adminId = null,
        ?string $ipAddress = null
    ): Reservation {
        return DB::transaction(function () use ($reservation, $refundMethod, $refundReference, $adminId, $ipAddress) {
            $lockedReservation = Reservation::where('id', $reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReservation->status !== Reservation::STATUS_CANCELLED) {
                throw new \Exception("Refund confirmation is only available for Cancelled reservations.");
            }

            if ($lockedReservation->refund_status === Reservation::REFUND_COMPLETED) {
                throw new \Exception("Refund for reservation {$lockedReservation->reservation_code} has already been marked as Completed.");
            }

            if (!$lockedReservation->canConfirmRefund()) {
                throw new \Exception("Reservation {$lockedReservation->reservation_code} does not have a pending refund amount to confirm.");
            }

            $allowedMethods = ['Cash', 'GCash', 'Other'];
            $normalizedMethod = in_array($refundMethod, $allowedMethods, true) ? $refundMethod : 'Cash';
            $cleanReference = $refundReference && trim($refundReference) !== '' ? trim($refundReference) : null;
            $refundAmount = round((float) $lockedReservation->refund_amount, 2);

            $lockedReservation->refund_status = Reservation::REFUND_COMPLETED;
            $lockedReservation->refund_confirmed_at = now();
            $lockedReservation->refund_confirmed_by = $adminId;
            $lockedReservation->refund_method = $normalizedMethod;
            $lockedReservation->refund_reference = $cleanReference;
            $lockedReservation->save();

            // Record confirmed refund cash outflow in the Official Daily Cash Ledger
            if ($adminId && Schema::hasTable('cash_ledger_entries')) {
                $ledgerPayload = [
                    'ledger_date' => now()->toDateString(),
                    'admin_id' => $adminId,
                    'rider_id' => null,
                    'rider_name' => $lockedReservation->customer_name . ' (Reservation Refund)',
                    'remittance_id' => null,
                    'entry_type' => 'RESERVATION_REFUND',
                    'amount_expected' => -$refundAmount,
                    'amount_remitted' => -$refundAmount,
                    'variance' => 0.00,
                    'payment_method' => $normalizedMethod,
                    'notes' => "Confirmed refund handover for {$lockedReservation->reservation_code} ({$lockedReservation->customer_name})." . ($cleanReference ? " Ref: {$cleanReference}" : ''),
                    'recorded_at' => now(),
                ];

                if (Schema::hasColumn('cash_ledger_entries', 'reservation_id')) {
                    $ledgerPayload['reservation_id'] = $lockedReservation->id;
                }

                CashLedgerEntry::create($ledgerPayload);
            }

            if ($adminId) {
                $refDetail = $cleanReference ? ", Reference: {$cleanReference}" : '';
                AuditLog::create([
                    'user_id' => $adminId,
                    'action' => 'RESERVATION_REFUND_CONFIRMED',
                    'details' => "Confirmed refund handover for {$lockedReservation->reservation_code} ({$lockedReservation->customer_name}): ₱" . number_format($refundAmount, 2) . " via {$normalizedMethod}{$refDetail}. Refund Status: Completed.",
                    'ip_address' => $ipAddress,
                ]);
            }

            return $lockedReservation->fresh(['product', 'customer', 'order', 'refundConfirmer']);
        });
    }

    /**
     * Persist permanent historical cancellation snapshot, log any forfeited fee to the cash ledger
     * (never as a product unit sale), and create the audit trail entry.
     */
    protected static function applyCancellationSnapshot(
        Reservation $lockedReservation,
        string $cleanReason,
        string $initiatedBy,
        ?int $adminId,
        ?string $ipAddress,
        int $releasedQty,
        Product $product
    ): void {
        $snapshot = self::calculateCancellationAmounts(
            (float) $lockedReservation->down_payment,
            $initiatedBy
        );

        $lockedReservation->status = Reservation::STATUS_CANCELLED;
        $lockedReservation->allocated_quantity = 0;
        $lockedReservation->cancelled_at = now();
        $lockedReservation->cancellation_reason = $cleanReason;
        $lockedReservation->cancellation_initiated_by = $snapshot['cancellation_initiated_by'];
        $lockedReservation->applied_fee_percentage = $snapshot['applied_fee_percentage'];
        $lockedReservation->cancellation_fee_amount = $snapshot['cancellation_fee_amount'];
        $lockedReservation->refund_amount = $snapshot['refund_amount'];
        $lockedReservation->refund_status = $snapshot['refund_status'];
        $lockedReservation->applied_policy_description = $snapshot['applied_policy_description'] !== ''
            ? $snapshot['applied_policy_description']
            : null;
        $lockedReservation->save();

        // Log forfeited cancellation fee as non-product ledger income (never creates an Order, OrderItem, or Sale)
        if ($snapshot['cancellation_fee_amount'] > 0 && $adminId && Schema::hasTable('cash_ledger_entries')) {
            $ledgerPayload = [
                'ledger_date' => now()->toDateString(),
                'admin_id' => $adminId,
                'rider_id' => null,
                'rider_name' => $lockedReservation->customer_name . ' (Cancellation Fee)',
                'remittance_id' => null,
                'entry_type' => 'RESERVATION_CANCELLATION_FEE',
                'amount_expected' => $snapshot['cancellation_fee_amount'],
                'amount_remitted' => $snapshot['cancellation_fee_amount'],
                'variance' => 0.00,
                'payment_method' => 'Forfeited Deposit',
                'notes' => "Forfeited cancellation fee ({$snapshot['applied_fee_percentage']}%) retained from ₱" . number_format((float) $lockedReservation->down_payment, 2) . " down payment on {$lockedReservation->reservation_code}. Excluded from product unit sales.",
                'recorded_at' => now(),
            ];

            if (Schema::hasColumn('cash_ledger_entries', 'reservation_id')) {
                $ledgerPayload['reservation_id'] = $lockedReservation->id;
            }

            CashLedgerEntry::create($ledgerPayload);
        }

        if ($adminId) {
            $initiatorText = $snapshot['cancellation_initiated_by'] === Reservation::CANCELLED_BY_BUSINESS
                ? 'Business (Full Refund Override)'
                : 'Customer';

            AuditLog::create([
                'user_id' => $adminId,
                'action' => 'RESERVATION_CANCELLED',
                'details' => "Cancelled reservation {$lockedReservation->reservation_code} ({$lockedReservation->customer_name}) [Initiated by: {$initiatorText}]. Released {$releasedQty} reserved unit(s) of {$product->product_name} back to Available Stock. Applied Fee: {$snapshot['applied_fee_percentage']}% (₱" . number_format($snapshot['cancellation_fee_amount'], 2) . "), Refund: ₱" . number_format($snapshot['refund_amount'], 2) . " ({$snapshot['refund_status']}). Reason: {$cleanReason}",
                'ip_address' => $ipAddress,
            ]);
        }
    }

    /**
     * Core completion routine executed inside an existing DB transaction with locked reservation & product rows.
     */
    protected static function completeLockedReservation(
        Reservation $lockedReservation,
        \Illuminate\Support\Collection $lockedProducts,
        ?int $adminId,
        ?string $ipAddress,
        string $paymentMethod = 'cash'
    ): Reservation {
        $items = $lockedReservation->lineItems();

        // 1. Release Reserved Stock & deduct Physical Stock via FIFO for every item in the reservation
        foreach ($items as $item) {
            $itemProduct = $lockedProducts->get((int) $item['product_id']);
            if (!$itemProduct) {
                continue;
            }
            $itemAllocated = (int) ($item['allocated_quantity'] ?? 0);
            if ($itemAllocated > 0) {
                $itemProduct->reserved_stock = max(0, (int) $itemProduct->reserved_stock - $itemAllocated);
                $itemProduct->save();
            }

            InventoryService::deductStock(
                $itemProduct->id,
                (int) $item['quantity'],
                "Reservation Completed #{$lockedReservation->reservation_code}",
                true,
                $lockedReservation->pickup_date?->toDateString()
            );
        }

        // 2. Resolve customer user record for Order/Sale ledger linkage
        $customer = $lockedReservation->customer_id ? User::find($lockedReservation->customer_id) : null;

        if (!$customer) {
            $customer = User::firstOrCreate(
                ['email' => 'reservation@dairybox.local'],
                [
                    'name' => 'Reservation Customer',
                    'role' => 'customer',
                    'status' => 'active',
                    'password' => bcrypt(Str::random(32)),
                ]
            );
        }

        // 3. Create single fulfilled Order + OrderItems + Sale (never double-counts down payments)
        $orderNumber = $lockedReservation->reservation_code;
        if (Order::where('order_number', $orderNumber)->exists()) {
            $orderNumber = $lockedReservation->reservation_code . '-' . strtoupper(Str::random(3));
        }

        $fulfillmentSummary = "Store Reservation Pickup ({$lockedReservation->customer_name} | {$lockedReservation->contact_number})";
        if (!empty($lockedReservation->display_notes)) {
            $fulfillmentSummary .= ' - ' . $lockedReservation->display_notes;
        }

        $productSubtotal = $lockedReservation->productSubtotal();
        $deliveryFee = (float) ($lockedReservation->delivery_fee ?? 0.00);
        $totalAmount = (float) $lockedReservation->total_amount;
        $downPaymentPaid = round(max(0.0, (float) $lockedReservation->down_payment), 2);
        $remainingCollected = round(max(0.0, (float) $lockedReservation->remaining_balance), 2);

        $rawMethodKey = strtolower(trim($paymentMethod));
        $normalizedMethod = match ($rawMethodKey) {
            'gcash', 'gcash transfer' => 'gcash',
            'card' => 'card',
            'other' => 'other',
            default => 'cash',
        };
        $displayPaymentMethod = match ($normalizedMethod) {
            'gcash' => 'GCash',
            'card' => 'Card',
            'other' => 'Other',
            default => 'Cash',
        };

        $scheduleTime = $lockedReservation->pickup_time
            ? ($lockedReservation->pickup_time . ':00')
            : now()->format('H:i:s');

        $orderPayload = [
            'order_number' => $orderNumber,
            'customer_id' => $customer->id,
            'order_type' => 'Reservation',
            'payment_method' => $normalizedMethod,
            'payment_status' => 'paid',
            'paid_at' => now(),
            'delivery_address' => Str::limit($fulfillmentSummary, 250),
            'schedule_date' => $lockedReservation->pickup_date->toDateString(),
            'schedule_time' => $scheduleTime,
            'subtotal' => $productSubtotal,
            'delivery_fee' => $deliveryFee,
            'total_amount' => $totalAmount,
            'order_status' => 'Delivered',
        ];
        if (Schema::hasColumn('orders', 'payment_channel')) {
            $orderPayload['payment_channel'] = $displayPaymentMethod;
        }
        if (Schema::hasColumn('orders', 'down_payment_paid')) {
            $orderPayload['down_payment_paid'] = $downPaymentPaid;
        }
        if (Schema::hasColumn('orders', 'pending_balance')) {
            $orderPayload['pending_balance'] = $remainingCollected;
        }

        $order = Order::create($orderPayload);

        foreach ($items as $item) {
            $itemProduct = $lockedProducts->get((int) $item['product_id']);
            $orderItem = OrderItem::create([
                'order_id' => $order->id,
                'product_id' => (int) $item['product_id'],
                'quantity' => (int) $item['quantity'],
                'price' => (float) $item['unit_price'],
                'subtotal' => (float) $item['subtotal'],
            ]);

            Product::saveOrderItemCustomization(
                $orderItem->id,
                $itemProduct?->milk_type ?? 'Cow',
                $item['size'] ?? $itemProduct?->size ?? 'Medium'
            );
        }

        Sale::create([
            'order_id' => $order->id,
            'total_amount' => $totalAmount,
            'sales_date' => now()->toDateString(),
        ]);

        // 4. Finalize Reservation record
        $lockedReservation->status = Reservation::STATUS_COMPLETED;
        $lockedReservation->allocated_quantity = 0;
        $lockedReservation->payment_status = Reservation::PAYMENT_PAID;
        $lockedReservation->remaining_balance = 0.00;
        $lockedReservation->order_id = $order->id;
        $lockedReservation->completed_at = now();
        $lockedReservation->save();

        // 4b. Record Admin's collection & remittance of pick-up remaining balance (regardless of payment method)
        $ledgerAdminId = $adminId ?? User::where('role', 'admin')->orderBy('id')->value('id');
        if ($ledgerAdminId && Schema::hasTable('cash_ledger_entries')) {
            $ledgerData = [
                'ledger_date' => Carbon::now('Asia/Manila')->toDateString(),
                'admin_id' => $ledgerAdminId,
                'rider_id' => null,
                'rider_name' => 'Admin (Store Pick-up)',
                'entry_type' => 'PICKUP_BALANCE_REMITTANCE',
                'amount_expected' => $remainingCollected,
                'amount_remitted' => $remainingCollected,
                'variance' => 0.00,
                'payment_method' => $displayPaymentMethod,
                'notes' => "Pick-up reservation {$lockedReservation->reservation_code} ({$lockedReservation->customer_name}) — Downpayment: ₱" . number_format($downPaymentPaid, 2) . ", Remaining Balance Collected & Remitted by Admin: ₱" . number_format($remainingCollected, 2) . " ({$displayPaymentMethod}).",
                'recorded_at' => now(),
            ];
            if (Schema::hasColumn('cash_ledger_entries', 'reservation_id')) {
                $ledgerData['reservation_id'] = $lockedReservation->id;
            }
            CashLedgerEntry::create($ledgerData);
        }

        // 5. Audit Log
        if ($adminId) {
            $itemsDesc = collect($items)->map(fn ($i) => "{$i['quantity']}x {$i['product_name']}")->implode(', ');
            AuditLog::create([
                'user_id' => $adminId,
                'action' => 'RESERVATION_COMPLETED',
                'details' => "Completed pick-up reservation {$lockedReservation->reservation_code} ({$lockedReservation->customer_name}): deducted {$itemsDesc} from Physical Stock, logged fulfilled sale of ₱" . number_format($totalAmount, 2) . ", Downpayment: ₱" . number_format($downPaymentPaid, 2) . ", Remaining Balance Collected & Remitted by Admin: ₱" . number_format($remainingCollected, 2) . " via {$displayPaymentMethod} (Order #{$order->order_number}).",
                'ip_address' => $ipAddress,
            ]);
        }

        // 6. Refresh demand forecasts safely
        try {
            $targetMonth = Carbon::now()->addMonth()->format('Y-m');
            ForecastService::generateAllProducts($targetMonth);
        } catch (\Throwable $th) {
            Log::warning('Forecast auto-refresh after reservation completion failed: ' . $th->getMessage());
        }

        return $lockedReservation->fresh(['product', 'customer', 'order']);
    }

    /**
     * Validate that the product has non-expired stock (expiration_date >= today)
     * and enough batch stock expiring on or after the scheduled pickup date.
     * Enforced for ALL active reservation statuses including Pending.
     */
    protected static function validateReservableEligibility(
        Product $lockedProduct,
        int $quantity,
        string $pickupDate,
        ?int $excludeReservationId = null
    ): void {
        // 1. Block completely expired products (expiration_date < today)
        $nonExpiredStock = InventoryService::getNonExpiredStock($lockedProduct);
        if ($nonExpiredStock <= 0) {
            throw new \Exception(
                "{$lockedProduct->product_name} cannot be reserved because its remaining stock has expired."
            );
        }

        // 2. Check Available Stock = Physical Stock - Reserved Stock
        $availableStock = InventoryService::getAvailableStock($lockedProduct);
        if ($availableStock < $quantity) {
            throw new \Exception(InventoryService::insufficientStockMessage($lockedProduct, $availableStock));
        }

        // 3. Validate non-expired batch stock valid through the scheduled pickup date (expiration_date >= max(today, pickup_date))
        $eligibleBatchStock = InventoryService::getEligibleBatchStockForDate($lockedProduct->id, $pickupDate);

        $alreadyReservedForDateOrLater = (int) Reservation::whereIn('status', Reservation::ALLOCATED_STATUSES)
            ->whereDate('pickup_date', '>=', $pickupDate)
            ->when($excludeReservationId, fn ($q) => $q->where('id', '!=', $excludeReservationId))
            ->get()
            ->sum(fn (Reservation $r) => $r->allocatedQuantityForProduct($lockedProduct->id));

        $netEligibleForDate = max(0, $eligibleBatchStock - $alreadyReservedForDateOrLater);

        if ($netEligibleForDate < $quantity) {
            $formattedDate = Carbon::parse($pickupDate)->format('M d, Y');
            throw new \Exception(
                "Cannot reserve {$quantity} pieces of {$lockedProduct->product_name} for {$formattedDate}. Only {$netEligibleForDate} non-expired pieces have a batch expiration date on or after the scheduled pickup date."
            );
        }
    }

    /**
     * Allocate up to currently available valid stock per product without rejecting low-stock or out-of-stock reservations.
     * Mutates each item's `allocated_quantity` in place and returns the total allocated units.
     */
    protected static function allocateAvailableForItems(
        array &$items,
        \Illuminate\Support\Collection $lockedProducts,
        string $pickupDate,
        ?int $excludeReservationId = null
    ): int {
        $remainingByProduct = [];
        $totalAllocated = 0;

        foreach ($items as &$item) {
            $pid = (int) $item['product_id'];
            $product = $lockedProducts->get($pid);
            if (!$product) {
                $item['allocated_quantity'] = 0;
                continue;
            }

            if (!array_key_exists($pid, $remainingByProduct)) {
                $remainingByProduct[$pid] = InventoryService::getReservableStockForDate(
                    $product,
                    $pickupDate,
                    $excludeReservationId
                );
            }

            $reqQty = (int) $item['quantity'];
            $allocQty = max(0, min($reqQty, (int) $remainingByProduct[$pid]));
            $item['allocated_quantity'] = $allocQty;

            if ($allocQty > 0) {
                $product->reserved_stock = (int) ($product->reserved_stock ?? 0) + $allocQty;
                $product->save();
                $remainingByProduct[$pid] -= $allocQty;
                $totalAllocated += $allocQty;
            }
        }
        unset($item);

        return $totalAllocated;
    }

    /**
     * Validate Available Stock and Batch Expiry >= Pickup Date, then increment Product::reserved_stock.
     * Must be called with $lockedProduct already locked via lockForUpdate().
     */
    protected static function validateAndAllocateStock(
        Product $lockedProduct,
        int $quantity,
        string $pickupDate,
        ?int $excludeReservationId = null
    ): void {
        self::validateReservableEligibility($lockedProduct, $quantity, $pickupDate, $excludeReservationId);

        // Allocate to Reserved Stock (do NOT deduct Physical Stock)
        $lockedProduct->reserved_stock = (int) ($lockedProduct->reserved_stock ?? 0) + $quantity;
        $lockedProduct->save();
    }

    /**
     * Compute consistent [downPayment, remainingBalance, paymentStatus] values.
     * Strictly requires at least a 50% downpayment upon reservation, with the remaining 50% payable upon completion.
     */
    public static function resolvePaymentFields(float $totalAmount, float $downPayment, ?string $requestedPaymentStatus = null): array
    {
        $downPayment = round($downPayment, 2);
        $requiredDownPayment = Reservation::requiredDownPaymentAmount($totalAmount);

        if ($requestedPaymentStatus === Reservation::PAYMENT_UNPAID) {
            throw new \Exception('Unpaid reservations are not allowed. A 50% downpayment is required upon reservation.');
        }

        if ($requestedPaymentStatus === Reservation::PAYMENT_PAID && $downPayment < $totalAmount) {
            $downPayment = $totalAmount;
        }

        if ($downPayment <= 0) {
            throw new \Exception('A 50% downpayment (₱' . number_format($requiredDownPayment, 2) . ') is required upon reservation.');
        }

        if ($totalAmount > 0 && ($downPayment + 0.001) < $requiredDownPayment) {
            throw new \Exception('A 50% downpayment (₱' . number_format($requiredDownPayment, 2) . ') is required upon reservation.');
        }

        if ($downPayment > $totalAmount) {
            throw new \Exception('Down payment cannot exceed the total reservation amount (₱' . number_format($totalAmount, 2) . ').');
        }

        $remainingBalance = round(max(0, $totalAmount - $downPayment), 2);
        $paymentStatus = Reservation::computePaymentStatus($totalAmount, $downPayment);

        return [$downPayment, $remainingBalance, $paymentStatus];
    }
}
