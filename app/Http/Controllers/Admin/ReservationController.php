<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashLedgerEntry;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\ReservationService;
use App\Services\SettingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ReservationController extends Controller
{
    /**
     * Display the Reservation Management dashboard & history table.
     */
    public function index(Request $request)
    {
        $query = Reservation::with(['product.category', 'customer', 'order.delivery', 'rider']);

        // Search filter (Reservation ID, Customer Name, Contact Number, Product Name, Notes)
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('reservation_code', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('contact_number', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('product', function ($pq) use ($search) {
                        $pq->where('product_name', 'like', "%{$search}%");
                    });
            });
        }

        // Status filter
        if ($request->filled('status') && in_array($request->status, Reservation::STATUSES, true)) {
            $query->where('status', $request->status);
        }

        // Pickup Date exact filter
        if ($request->filled('pickup_date')) {
            $query->whereDate('pickup_date', $request->pickup_date);
        }

        // Optional Pickup Date range filter
        if ($request->filled('date_from')) {
            $query->whereDate('pickup_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('pickup_date', '<=', $request->date_to);
        }

        $perPage = (int) $request->input('per_page', session('per_page_reservations', 10));
        if (!in_array($perPage, [5, 10, 20, 50, 100], true)) {
            $perPage = 10;
        }
        session(['per_page_reservations' => $perPage]);

        $reservations = $query
            ->orderByRaw("CASE
                WHEN status = 'Out for Delivery' THEN 1
                WHEN status = 'Ready for Pickup' THEN 2
                WHEN status = 'Confirmed' THEN 3
                WHEN status = 'Pending' THEN 4
                WHEN status = 'Completed' THEN 5
                ELSE 6
            END ASC")
            ->orderBy('pickup_date', 'asc')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        // Real-time KPI summary metrics from live database
        $activeReservedUnits = (int) Reservation::whereIn('status', Reservation::ALLOCATED_STATUSES)
            ->sum('allocated_quantity');
        $pendingCount = (int) Reservation::where('status', Reservation::STATUS_PENDING)->count();
        $confirmedCount = (int) Reservation::where('status', Reservation::STATUS_CONFIRMED)->count();
        $readyCount = (int) Reservation::where('status', Reservation::STATUS_READY)->count();
        $outstandingBalance = (float) Reservation::whereIn('status', [
            Reservation::STATUS_PENDING,
            Reservation::STATUS_CONFIRMED,
            Reservation::STATUS_READY,
            Reservation::STATUS_OUT_FOR_DELIVERY,
        ])->sum('remaining_balance');

        $cancellationPolicy = SettingService::getReservationCancellationPolicy();
        $activeRiders = User::where('role', 'rider')
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        return view('admin.reservations.index', compact(
            'reservations',
            'activeReservedUnits',
            'pendingCount',
            'confirmedCount',
            'readyCount',
            'outstandingBalance',
            'cancellationPolicy',
            'activeRiders'
        ));
    }

    /**
     * Show the form for creating a new reservation.
     */
    public function create()
    {
        $nextReservationCode = Reservation::generateReservationCode();
        $products = $this->formatProductsForForm();
        $customers = User::where('role', 'customer')
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone']);
        $storeTimeSlots = Reservation::availableTimeSlots();
        $earliestValidDate = Reservation::earliestReservableDate();
        $isStoreClosedToday = Reservation::isStoreClosedForToday();

        return view('admin.reservations.create', compact(
            'nextReservationCode',
            'products',
            'customers',
            'storeTimeSlots',
            'earliestValidDate',
            'isStoreClosedToday'
        ));
    }

    /**
     * Store a newly created reservation (supports multiple products, schedule hours 8:00 AM–5:00 PM, and 50% downpayment).
     */
    public function store(Request $request)
    {
        $hasItemsArray = is_array($request->input('items')) && count($request->input('items')) > 0;

        $rules = [
            'reservation_code' => 'nullable|string|max:32',
            'customer_id' => 'nullable|exists:users,id',
            'customer_name' => 'required|string|max:150',
            'contact_number' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'reservation_date' => 'required|date',
            'pickup_date' => [
                'required',
                'date',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    $err = Reservation::validateSchedule((string) $value, null);
                    if ($err !== null) {
                        $fail($err);
                    }
                },
            ],
            'pickup_time' => [
                'nullable',
                'string',
                'max:10',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    if ($value === null || trim((string) $value) === '') {
                        return;
                    }
                    $pickupDate = (string) $request->input('pickup_date', '');
                    if ($pickupDate === '') {
                        return;
                    }
                    $err = Reservation::validateSchedule($pickupDate, (string) $value);
                    if ($err !== null) {
                        $fail($err);
                    }
                },
            ],
            'down_payment' => 'required|numeric|gt:0',
            'payment_status' => 'nullable|in:Partially Paid,Fully Paid',
            'status' => 'required|in:Pending,Confirmed,Ready for Pickup',
            'notes' => 'nullable|string|max:1000',
        ];

        if ($hasItemsArray) {
            $rules['items'] = 'required|array|min:1';
            $rules['items.*.product_id'] = 'required|exists:products,id';
            $rules['items.*.size'] = 'nullable|string|max:20';
            $rules['items.*.quantity'] = 'required|integer|min:1';
            $rules['items.*.unit_price'] = 'nullable|numeric|min:0';
        } else {
            $rules['product_id'] = 'required|exists:products,id';
            $rules['size'] = 'nullable|string|max:20';
            $rules['quantity'] = 'required|integer|min:15';
            $rules['unit_price'] = 'nullable|numeric|min:0';
        }

        $validated = $request->validate($rules, [
            'contact_number.regex' => 'Invalid number',
            'quantity.min' => 'Minimum reservation is 15 pieces of products.',
            'items.required' => 'Please add at least one product to the reservation.',
            'items.*.product_id.required' => 'Please select a product for each item.',
            'items.*.quantity.min' => 'Each product quantity must be at least 1.',
            'down_payment.required' => 'A 50% downpayment is required upon reservation.',
            'down_payment.gt' => 'A 50% downpayment is required upon reservation.',
            'payment_status.in' => 'Unpaid reservations are not allowed. Please select Partially Paid or Fully Paid.',
        ]);

        if ($hasItemsArray) {
            $totalQty = collect($validated['items'])->sum(fn ($item) => (int) ($item['quantity'] ?? 0));
            if ($totalQty < Reservation::MIN_QUANTITY) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors(['items' => 'Minimum reservation is 15 pieces of products.']);
            }
        }

        try {
            $reservation = ReservationService::create($validated, auth()->id(), $request->ip());

            return redirect()
                ->route('admin.reservations.show', $reservation->id)
                ->with('success', "Reservation {$reservation->reservation_code} created successfully ({$reservation->status}).");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Display the specified reservation details.
     */
    public function show(Reservation $reservation)
    {
        $reservation->load([
            'product.category',
            'product.inventories' => fn ($q) => $q->where('remaining_stock', '>', 0)->orderBy('expiration_date', 'asc'),
            'customer',
            'order.sale',
            'order.delivery.rider',
            'creator',
            'rider',
            'refundConfirmer',
        ]);

        $cancellationPolicy = SettingService::getReservationCancellationPolicy();
        $activeRiders = User::where('role', 'rider')
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        $pickupRemittanceEntry = (Schema::hasTable('cash_ledger_entries') && Schema::hasColumn('cash_ledger_entries', 'reservation_id'))
            ? CashLedgerEntry::with('admin')
                ->where('reservation_id', $reservation->id)
                ->where('entry_type', 'PICKUP_BALANCE_REMITTANCE')
                ->latest('id')
                ->first()
            : null;

        return view('admin.reservations.show', compact('reservation', 'cancellationPolicy', 'activeRiders', 'pickupRemittanceEntry'));
    }

    /**
     * Display printable Reservation Receipt as proof of the transaction.
     */
    public function receipt(Reservation $reservation)
    {
        $reservation->load(['product.category', 'customer', 'order']);

        return view('admin.reservations.receipt', compact('reservation'));
    }

    /**
     * Show the form for editing an active reservation.
     */
    public function edit(Reservation $reservation)
    {
        if (!$reservation->canEdit()) {
            return redirect()
                ->route('admin.reservations.show', $reservation->id)
                ->with('error', "Reservation {$reservation->reservation_code} is {$reservation->status} and can no longer be edited.");
        }

        $reservation->load('product');
        $includedIds = array_values(array_unique(array_map(
            fn ($item) => (int) $item['product_id'],
            $reservation->lineItems()
        )));
        $products = $this->formatProductsForForm($includedIds, $reservation->id);
        $customers = User::where('role', 'customer')
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone']);
        $cancellationPolicy = SettingService::getReservationCancellationPolicy();
        $storeTimeSlots = Reservation::availableTimeSlots();
        $earliestValidDate = Reservation::earliestReservableDate();
        $isStoreClosedToday = Reservation::isStoreClosedForToday();

        return view('admin.reservations.edit', compact(
            'reservation',
            'products',
            'customers',
            'cancellationPolicy',
            'storeTimeSlots',
            'earliestValidDate',
            'isStoreClosedToday'
        ));
    }

    /**
     * Update an active reservation.
     */
    public function update(Request $request, Reservation $reservation)
    {
        $isCancelling = $request->input('status') === Reservation::STATUS_CANCELLED;
        $isCompleting = $request->input('status') === Reservation::STATUS_COMPLETED;
        $hasItemsArray = is_array($request->input('items')) && count($request->input('items')) > 0;

        $rules = [
            'customer_id' => 'nullable|exists:users,id',
            'customer_name' => 'required|string|max:150',
            'contact_number' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'reservation_date' => 'required|date',
            'pickup_date' => [
                'required',
                'date',
                function (string $attribute, mixed $value, \Closure $fail) use ($isCancelling, $isCompleting) {
                    if ($isCancelling || $isCompleting) {
                        return;
                    }
                    $err = Reservation::validateSchedule((string) $value, null);
                    if ($err !== null) {
                        $fail($err);
                    }
                },
            ],
            'pickup_time' => [
                'nullable',
                'string',
                'max:10',
                function (string $attribute, mixed $value, \Closure $fail) use ($request, $isCancelling, $isCompleting) {
                    if ($isCancelling || $isCompleting || $value === null || trim((string) $value) === '') {
                        return;
                    }
                    $pickupDate = (string) $request->input('pickup_date', '');
                    if ($pickupDate === '') {
                        return;
                    }
                    $err = Reservation::validateSchedule($pickupDate, (string) $value);
                    if ($err !== null) {
                        $fail($err);
                    }
                },
            ],
            'down_payment' => $isCancelling ? 'nullable|numeric|min:0' : 'required|numeric|gt:0',
            'payment_status' => $isCancelling ? 'nullable|in:Unpaid,Partially Paid,Fully Paid' : 'nullable|in:Partially Paid,Fully Paid',
            'status' => 'required|in:Pending,Confirmed,Ready for Pickup,Completed,Cancelled',
            'notes' => 'nullable|string|max:1000',
            'payment_method' => 'nullable|in:cash,gcash,card,other',
            'cancellation_reason' => 'nullable|string|max:255',
            'cancellation_initiated_by' => 'nullable|in:customer,business',
        ];

        if ($hasItemsArray) {
            $rules['items'] = 'required|array|min:1';
            $rules['items.*.product_id'] = 'required|exists:products,id';
            $rules['items.*.size'] = 'nullable|string|max:20';
            $rules['items.*.quantity'] = 'required|integer|min:1';
            $rules['items.*.unit_price'] = 'nullable|numeric|min:0';
        } else {
            $rules['product_id'] = 'required|exists:products,id';
            $rules['size'] = 'nullable|string|max:20';
            $rules['quantity'] = 'required|integer|min:15';
            $rules['unit_price'] = 'nullable|numeric|min:0';
        }

        $validated = $request->validate($rules, [
            'contact_number.regex' => 'Invalid number',
            'quantity.min' => 'Minimum reservation is 15 pieces of products.',
            'items.required' => 'Please add at least one product to the reservation.',
            'items.*.product_id.required' => 'Please select a product for each item.',
            'items.*.quantity.min' => 'Each product quantity must be at least 1.',
            'down_payment.required' => 'A 50% downpayment is required upon reservation.',
            'down_payment.gt' => 'A 50% downpayment is required upon reservation.',
            'payment_status.in' => 'Unpaid reservations are not allowed. Please select Partially Paid or Fully Paid.',
        ]);

        if ($hasItemsArray && !$isCancelling) {
            $totalQty = collect($validated['items'])->sum(fn ($item) => (int) ($item['quantity'] ?? 0));
            if ($totalQty < Reservation::MIN_QUANTITY) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors(['items' => 'Minimum reservation is 15 pieces of products.']);
            }
        }

        try {
            $updated = ReservationService::update($reservation, $validated, auth()->id(), $request->ip());

            return redirect()
                ->route('admin.reservations.show', $updated->id)
                ->with('success', "Reservation {$updated->reservation_code} updated successfully.");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Confirm a Pending reservation and allocate Reserved Stock.
     */
    public function confirm(Request $request, Reservation $reservation)
    {
        try {
            $confirmed = ReservationService::confirm($reservation, auth()->id(), $request->ip());

            return redirect()
                ->back()
                ->with('success', "Reservation {$confirmed->reservation_code} confirmed. {$confirmed->allocated_quantity} piece(s) allocated to Reserved Stock.");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Approve a submitted 50% downpayment proof (or Cash at Store) and confirm the reservation.
     */
    public function approveDownpayment(Request $request, Reservation $reservation)
    {
        abort_if(auth()->user()?->role !== 'admin', 403, 'Only admins can verify payments.');

        try {
            $confirmed = ReservationService::approveDownpayment($reservation, auth()->id(), $request->ip());

            return redirect()
                ->back()
                ->with('success', "50% downpayment verified for {$confirmed->reservation_code}. Reservation is now Confirmed and the customer has been notified.");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Reject a submitted downpayment proof and notify the customer to re-upload.
     */
    public function rejectDownpayment(Request $request, Reservation $reservation)
    {
        abort_if(auth()->user()?->role !== 'admin', 403, 'Only admins can reject payments.');

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:255',
        ], [
            'rejection_reason.required' => 'Please enter a short reason for rejecting the payment proof.',
        ]);

        try {
            $updated = ReservationService::rejectDownpayment(
                $reservation,
                $validated['rejection_reason'],
                auth()->id(),
                $request->ip()
            );

            return redirect()
                ->back()
                ->with('success', "Payment proof rejected for {$updated->reservation_code}. The customer has been notified to re-upload.");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Mark a Confirmed reservation as Ready for Pickup without duplicating stock allocation.
     */
    public function markReady(Request $request, Reservation $reservation)
    {
        try {
            $ready = ReservationService::markReadyForPickup($reservation, auth()->id(), $request->ip());

            return redirect()
                ->back()
                ->with('success', "Reservation {$ready->reservation_code} is now marked Ready for Pickup.");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Mark a reservation Completed: deduct Physical Stock, release Reserved Stock, and log fulfilled Sale.
     */
    public function complete(Request $request, Reservation $reservation)
    {
        $request->validate([
            'payment_method' => 'nullable|in:cash,gcash,card,other,Cash,GCash,Card,Other',
        ]);

        $remainingBeforeComplete = round(max(0.0, (float) $reservation->remaining_balance), 2);
        $rawMethod = trim((string) $request->input('payment_method', 'cash'));
        $methodLabel = match (strtolower($rawMethod)) {
            'gcash' => 'GCash',
            'card' => 'Card',
            'other' => 'Other',
            default => 'Cash',
        };

        try {
            $completed = ReservationService::complete(
                $reservation,
                auth()->id(),
                $request->ip(),
                $rawMethod
            );

            $balanceNote = $remainingBeforeComplete > 0
                ? ' Remaining balance of ₱' . number_format($remainingBeforeComplete, 2) . " collected and remitted by Admin via {$methodLabel}."
                : ' Fully paid.';

            return redirect()
                ->back()
                ->with('success', "Pick-up reservation {$completed->reservation_code} completed!{$balanceNote}");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Convert an unclaimed Confirmed or Ready for Pickup reservation to Rider Delivery on its scheduled pickup date.
     */
    public function convertToDelivery(Request $request, Reservation $reservation)
    {
        $validated = $request->validate([
            'delivery_address' => 'required|string|max:250',
            'rider_id' => 'required|exists:users,id',
        ], [
            'delivery_address.required' => 'Please enter a delivery destination address.',
            'rider_id.required' => 'Please assign an active delivery rider.',
        ]);

        try {
            $dispatched = ReservationService::convertToDelivery(
                $reservation,
                $validated['delivery_address'],
                (int) $validated['rider_id'],
                auth()->id(),
                $request->ip()
            );

            $codAmount = (float) ($dispatched->order?->pending_balance ?? $dispatched->remaining_balance);
            $codText = $codAmount > 0
                ? 'Amount to Collect (COD): ₱' . number_format($codAmount, 2)
                : 'Fully Paid (₱0.00 to Collect)';

            return redirect()
                ->route('admin.reservations.show', $dispatched->id)
                ->with('success', "Reservation {$dispatched->reservation_code} dispatched to Rider {$dispatched->rider?->name}. {$codText}.");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Cancel a reservation, release Reserved Stock back to Available Stock, and record cancellation snapshot.
     */
    public function cancel(Request $request, Reservation $reservation)
    {
        $validated = $request->validate([
            'cancellation_reason' => 'nullable|string|max:255',
            'cancellation_initiated_by' => 'nullable|in:customer,business',
        ]);

        try {
            $initiatedBy = $validated['cancellation_initiated_by'] ?? Reservation::CANCELLED_BY_CUSTOMER;

            $cancelled = ReservationService::cancel(
                $reservation,
                $validated['cancellation_reason'] ?? null,
                auth()->id(),
                $request->ip(),
                $initiatedBy
            );

            $feeSummary = 'Fee: ₱' . number_format((float) $cancelled->cancellation_fee_amount, 2)
                . ' (' . rtrim(rtrim(number_format((float) $cancelled->applied_fee_percentage, 2), '0'), '.') . '%)'
                . ', Refund: ₱' . number_format((float) $cancelled->refund_amount, 2)
                . ' (' . $cancelled->refund_status . ')';

            return redirect()
                ->back()
                ->with('success', "Reservation {$cancelled->reservation_code} cancelled and reserved stock released back to available inventory. {$feeSummary}.");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Explicitly confirm physical/digital refund handover for a cancelled reservation.
     */
    public function confirmRefund(Request $request, Reservation $reservation)
    {
        $validated = $request->validate([
            'refund_method' => 'required|in:Cash,GCash,Other',
            'refund_reference' => 'nullable|string|max:100',
        ]);

        try {
            $confirmed = ReservationService::confirmRefund(
                $reservation,
                $validated['refund_method'],
                $validated['refund_reference'] ?? null,
                auth()->id(),
                $request->ip()
            );

            return redirect()
                ->back()
                ->with('success', "Refund handover of ₱" . number_format((float) $confirmed->refund_amount, 2) . " for {$confirmed->reservation_code} confirmed via {$confirmed->refund_method} and logged in the cash ledger.");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Prepare product dataset for Reservation create/edit forms with real non-expired stock & batch expiry metadata.
     */
    protected function formatProductsForForm(int|array|null $includeProductIds = null, ?int $excludeReservationId = null)
    {
        $today = \Carbon\Carbon::now(Reservation::STORE_TIMEZONE)->toDateString();
        $includedIds = is_array($includeProductIds)
            ? array_values(array_filter(array_map('intval', $includeProductIds)))
            : ($includeProductIds ? [(int) $includeProductIds] : []);

        $allocatedReservations = Reservation::whereIn('status', Reservation::ALLOCATED_STATUSES)
            ->when($excludeReservationId, fn ($rq) => $rq->where('id', '!=', $excludeReservationId))
            ->get();

        $allocationsByProduct = [];
        foreach ($allocatedReservations as $res) {
            $pickupDateStr = $res->pickup_date?->toDateString();
            if (!$pickupDateStr) {
                continue;
            }
            foreach ($res->lineItems() as $item) {
                $allocQty = (int) ($item['allocated_quantity'] ?? 0);
                if ($allocQty <= 0) {
                    continue;
                }
                $pid = (int) $item['product_id'];
                $allocationsByProduct[$pid][] = [
                    'pickup_date' => $pickupDateStr,
                    'allocated_quantity' => $allocQty,
                ];
            }
        }

        return Product::with([
            'category',
            'inventories' => fn ($q) => $q->where('remaining_stock', '>', 0)->orderBy('expiration_date', 'asc'),
        ])
            ->where(function ($q) use ($includedIds) {
                $q->where('status', 'active');
                if (!empty($includedIds)) {
                    $q->orWhereIn('id', $includedIds);
                }
            })
            ->orderBy('product_name')
            ->get()
            ->map(function ($product) use ($today, $allocationsByProduct) {
                $sizesWithPrices = [];
                foreach ($product->available_sizes as $size) {
                    $sizesWithPrices[] = [
                        'size' => $size,
                        'price' => (float) $product->getPriceForSize($size),
                        'formatted_price' => '₱' . number_format($product->getPriceForSize($size), 2),
                    ];
                }

                // Only include non-expired active batches (expiration_date >= today)
                $validBatches = $product->inventories
                    ->filter(fn ($b) => $b->expiration_date && $b->expiration_date->toDateString() >= $today)
                    ->values();

                $nonExpiredStock = (int) $validBatches->sum('remaining_stock');
                if ($product->inventories->isEmpty() && $product->expiration_date && $product->expiration_date->toDateString() >= $today) {
                    $nonExpiredStock = (int) $product->stock;
                }

                $availableStock = InventoryService::getAvailableStock($product);
                $reservableToday = max(0, min($availableStock, $nonExpiredStock));

                $latestValidExpiry = $validBatches
                    ->sortByDesc('expiration_date')
                    ->first()?->expiration_date?->toDateString()
                    ?? ($product->expiration_date && $product->expiration_date->toDateString() >= $today
                        ? $product->expiration_date->toDateString()
                        : null);

                $nearestValidExpiry = $validBatches
                    ->sortBy('expiration_date')
                    ->first()?->expiration_date?->toDateString()
                    ?? $latestValidExpiry;

                $batchesPayload = $validBatches->map(fn ($b) => [
                    'remaining_stock' => (int) $b->remaining_stock,
                    'expiration_date' => $b->expiration_date->toDateString(),
                ])->values()->all();

                if (empty($batchesPayload) && $nonExpiredStock > 0 && $latestValidExpiry) {
                    $batchesPayload = [[
                        'remaining_stock' => $nonExpiredStock,
                        'expiration_date' => $latestValidExpiry,
                    ]];
                }

                $activeAllocations = $allocationsByProduct[$product->id] ?? [];

                return [
                    'id' => $product->id,
                    'product_name' => $product->product_name,
                    'category_name' => $product->category?->category_name ?? '',
                    'milk_type' => $product->milk_type ?? 'Cow',
                    'size' => $product->size ?? 'Medium',
                    'base_price' => (float) $product->price,
                    'physical_stock' => (int) $product->stock,
                    'reserved_stock' => (int) ($product->reserved_stock ?? 0),
                    'available_stock' => $availableStock,
                    'non_expired_stock' => $nonExpiredStock,
                    'reservable_stock' => $reservableToday,
                    'is_expired' => $nonExpiredStock <= 0,
                    'nearest_expiry' => $nearestValidExpiry,
                    'latest_expiry' => $latestValidExpiry,
                    'valid_batches' => $batchesPayload,
                    'active_allocations' => $activeAllocations,
                    'sizes' => $sizesWithPrices,
                ];
            })
            ->values();
    }
}
