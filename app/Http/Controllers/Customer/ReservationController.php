<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Reservation;
use App\Services\InventoryService;
use App\Services\ReservationService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReservationController extends Controller
{
    /**
     * List the authenticated customer's reservations.
     */
    public function index()
    {
        $reservations = Reservation::with(['product', 'order'])
            ->where('customer_id', auth()->id())
            ->latest('id')
            ->paginate(10);

        $productIds = $reservations->getCollection()
            ->flatMap(fn (Reservation $r) => collect($r->lineItems())->pluck('product_id'))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        $reservationProducts = $productIds->isNotEmpty()
            ? Product::whereIn('id', $productIds)->get(['id', 'product_name', 'image'])->keyBy('id')
            : collect();

        return view('customer.reservations.index', compact('reservations', 'reservationProducts'));
    }

    /**
     * Show the customer reservation form (multi-product, store hours 8:00 AM–5:00 PM, 50% downpayment).
     */
    public function create(Request $request)
    {
        $products = $this->formatProductsForForm();
        $earliestValidDate = Reservation::earliestReservableDate();
        $isStoreClosedToday = Reservation::isStoreClosedForToday();
        $customer = auth()->user();
        $storeSettings = \App\Services\SettingService::all();
        $surigaoAreas = \App\Services\SettingService::getSurigaoDeliveryAreas();
        $preselectedProductId = $request->filled('product_id') ? (int) $request->query('product_id') : null;

        return view('customer.reservations.create', compact(
            'products',
            'earliestValidDate',
            'isStoreClosedToday',
            'customer',
            'storeSettings',
            'surigaoAreas',
            'preselectedProductId'
        ));
    }

    /**
     * Submit a new customer reservation with manual 50% downpayment (GCash, Cash at Store, or Cash on Delivery).
     */
    public function store(Request $request)
    {
        if ($request->filled('delivery_barangay') && $request->filled('delivery_street') && !$request->filled('delivery_address')) {
            $request->merge([
                'delivery_address' => trim((string) $request->input('delivery_street')) . ', Brgy. ' . trim((string) $request->input('delivery_barangay')) . ', Surigao City',
            ]);
        }

        $rawItems = collect($request->input('items', []))
            ->filter(fn ($row) => is_array($row) && !empty($row['product_id']))
            ->values();
        $totalRequestedQty = max(1, (int) $rawItems->sum(fn ($row) => max(0, (int) ($row['quantity'] ?? 0))));
        $preCheckProducts = $rawItems->isNotEmpty()
            ? Product::whereIn('id', $rawItems->pluck('product_id')->map(fn ($id) => (int) $id)->unique())->get()->keyBy('id')
            : collect();
        $stockEval = $rawItems->isNotEmpty()
            ? ReservationService::evaluateItemsStockShortage(
                $rawItems->map(fn ($r) => ['product_id' => (int) $r['product_id'], 'quantity' => max(0, (int) ($r['quantity'] ?? 0))])->all(),
                $preCheckProducts
            )
            : ['exceeds_stock' => false, 'shortage_quantity' => 0, 'available_stock' => 0];

        $validated = $request->validate([
            'customer_name' => 'required|string|max:150',
            'contact_number' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.size' => 'nullable|string|max:20',
            'items.*.quantity' => 'required|integer|min:1',
            'pickup_date' => [
                'required',
                'date',
                function (string $attribute, mixed $value, \Closure $fail) use ($totalRequestedQty, $stockEval) {
                    $err = Reservation::validateSchedule(
                        (string) $value,
                        null,
                        null,
                        $totalRequestedQty,
                        $stockEval['exceeds_stock'],
                        $stockEval['shortage_quantity'],
                        $stockEval['available_stock']
                    );
                    if ($err !== null) {
                        $fail($err);
                    }
                },
            ],
            'pickup_time' => [
                'required',
                'string',
                'max:10',
                function (string $attribute, mixed $value, \Closure $fail) use ($request, $totalRequestedQty, $stockEval) {
                    $pickupDate = (string) $request->input('pickup_date', '');
                    if ($pickupDate === '') {
                        return;
                    }
                    $err = Reservation::validateSchedule(
                        $pickupDate,
                        (string) $value,
                        null,
                        $totalRequestedQty,
                        $stockEval['exceeds_stock'],
                        $stockEval['shortage_quantity'],
                        $stockEval['available_stock']
                    );
                    if ($err !== null) {
                        $fail($err);
                    }
                },
            ],
            'fulfillment_type' => 'nullable|in:Pickup,Delivery',
            'delivery_address' => 'required_if:fulfillment_type,Delivery|nullable|string|max:255',
            'downpayment_method' => 'required|in:GCash,Cash at Store,Cash on Delivery',
            'payment_preference' => 'nullable|in:partial,full',
            'payment_proof' => 'required_if:downpayment_method,GCash|nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'downpayment_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ], [
            'contact_number.regex' => 'Invalid number',
            'items.required' => 'Please add at least one product to your reservation.',
            'items.*.product_id.required' => 'Please select a product for each row.',
            'items.*.quantity.min' => 'Each product quantity must be at least 1.',
            'pickup_time.required' => 'Please select a reservation time within store operating hours (8:00 AM – 5:00 PM).',
            'delivery_address.required_if' => 'Please enter a delivery address when selecting Delivery.',
            'downpayment_method.required' => 'Please choose a payment method.',
            'payment_proof.required_if' => 'Please upload proof of payment when paying via GCash.',
            'payment_proof.image' => 'Proof of payment must be a valid image file (JPG, PNG, or WEBP).',
            'payment_proof.max' => 'Proof of payment image must not exceed 5MB.',
        ]);

        // Compute authoritative subtotal from live database product prices (never trust client-submitted prices)
        $productMap = Product::whereIn('id', collect($validated['items'])->pluck('product_id')->unique())
            ->get()
            ->keyBy('id');

        $computedSubtotal = 0.0;
        $pricedItems = [];
        foreach ($validated['items'] as $row) {
            $product = $productMap->get((int) $row['product_id']);
            if (!$product) {
                continue;
            }
            $size = !empty($row['size']) ? trim((string) $row['size']) : ($product->size ?? 'Medium');
            $unitPrice = round((float) $product->getPriceForSize($size), 2);
            $qty = (int) $row['quantity'];
            $computedSubtotal = round($computedSubtotal + ($qty * $unitPrice), 2);

            $pricedItems[] = [
                'product_id' => $product->id,
                'size' => $size,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
            ];
        }

        $fulfillmentType = $validated['fulfillment_type'] ?? Reservation::FULFILLMENT_PICKUP;
        if ($fulfillmentType === Reservation::FULFILLMENT_DELIVERY) {
            $surigaoResolved = \App\Services\SettingService::resolveSurigaoDeliveryAddress(
                $request->input('delivery_barangay'),
                $request->input('delivery_street'),
                $validated['delivery_address'] ?? null
            );
            if (!$surigaoResolved['valid']) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors(['delivery_address' => $surigaoResolved['error']]);
            }
            $validated['delivery_address'] = $surigaoResolved['address'];
        }

        if ($fulfillmentType === Reservation::FULFILLMENT_DELIVERY && !Reservation::meetsDeliveryMinimum($computedSubtotal)) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['fulfillment_type' => 'Delivery is only available for reservations worth ₱300.00 and above. Please choose Pick-up or add more items.']);
        }

        $deliveryFee = Reservation::calculateDeliveryFee($computedSubtotal, $fulfillmentType);
        $computedTotal = round($computedSubtotal + $deliveryFee, 2);

        $paymentPreference = $validated['payment_preference'] ?? Reservation::PAYMENT_PREF_PARTIAL;
        $isFullPayment = $paymentPreference === Reservation::PAYMENT_PREF_FULL;
        $paymentAmount = $isFullPayment
            ? $computedTotal
            : Reservation::requiredDownPaymentAmount($computedTotal);
        $paymentStatus = $isFullPayment
            ? Reservation::PAYMENT_PAID
            : Reservation::PAYMENT_PARTIAL;

        $downpaymentMethod = $validated['downpayment_method'];
        if ($fulfillmentType === Reservation::FULFILLMENT_DELIVERY && $downpaymentMethod === Reservation::DP_METHOD_CASH) {
            $downpaymentMethod = Reservation::DP_METHOD_COD;
        } elseif ($fulfillmentType === Reservation::FULFILLMENT_PICKUP && $downpaymentMethod === Reservation::DP_METHOD_COD) {
            $downpaymentMethod = Reservation::DP_METHOD_CASH;
        }

        $proofPath = $request->hasFile('payment_proof')
            ? $request->file('payment_proof')->store('reservation-proofs', 'public')
            : null;

        try {
            $reservation = ReservationService::create([
                'customer_id' => auth()->id(),
                'customer_name' => $validated['customer_name'],
                'contact_number' => $validated['contact_number'],
                'items' => $pricedItems,
                'reservation_date' => Carbon::now(Reservation::STORE_TIMEZONE)->toDateString(),
                'pickup_date' => $validated['pickup_date'],
                'pickup_time' => $validated['pickup_time'],
                'fulfillment_type' => $fulfillmentType,
                'delivery_address' => $fulfillmentType === Reservation::FULFILLMENT_DELIVERY
                    ? ($validated['delivery_address'] ?? null)
                    : null,
                'down_payment' => $paymentAmount,
                'downpayment_method' => $downpaymentMethod,
                'payment_preference' => $paymentPreference,
                'downpayment_proof_path' => $proofPath,
                'downpayment_reference' => $validated['downpayment_reference'] ?? null,
                'payment_status' => $paymentStatus,
                'status' => Reservation::STATUS_PENDING,
                'notes' => $validated['notes'] ?? null,
                'enforce_min_quantity' => false,
            ], null, $request->ip());

            return redirect()
                ->route('customer.reservations.receipt', $reservation->id)
                ->with('success', "Reservation {$reservation->reservation_code} submitted! Your reservation status is now Pending and your official receipt is ready.");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Show the edit form for a customer's unconfirmed (Pending) reservation.
     */
    public function edit(Reservation $reservation)
    {
        if ((int) $reservation->customer_id !== (int) auth()->id()) {
            abort(403, 'Unauthorized access to this reservation.');
        }

        if (!$reservation->canCustomerEdit()) {
            return redirect()
                ->route('customer.reservations.receipt', $reservation->id)
                ->with('error', 'This reservation is already being prepared and can no longer be edited.');
        }

        $reservation->load('product');
        $products = $this->formatProductsForForm();
        $earliestValidDate = Reservation::earliestReservableDate();
        $isStoreClosedToday = Reservation::isStoreClosedForToday();
        $customer = auth()->user();
        $storeSettings = \App\Services\SettingService::all();
        $surigaoAreas = \App\Services\SettingService::getSurigaoDeliveryAreas();

        return view('customer.reservations.edit', compact(
            'reservation',
            'products',
            'earliestValidDate',
            'isStoreClosedToday',
            'customer',
            'storeSettings',
            'surigaoAreas'
        ));
    }

    /**
     * Update a customer's unconfirmed (Pending) reservation details.
     */
    public function update(Request $request, Reservation $reservation)
    {
        if ((int) $reservation->customer_id !== (int) auth()->id()) {
            abort(403, 'Unauthorized access to this reservation.');
        }

        if (!$reservation->canCustomerEdit()) {
            return redirect()
                ->route('customer.reservations.receipt', $reservation->id)
                ->with('error', 'This reservation is already being prepared and can no longer be edited.');
        }

        $hasExistingProof = !empty($reservation->downpayment_proof_path);
        $rawItems = collect($request->input('items', []))
            ->filter(fn ($row) => is_array($row) && !empty($row['product_id']))
            ->values();
        $totalRequestedQty = max(1, (int) $rawItems->sum(fn ($row) => max(0, (int) ($row['quantity'] ?? 0))));
        $preCheckProducts = $rawItems->isNotEmpty()
            ? Product::whereIn('id', $rawItems->pluck('product_id')->map(fn ($id) => (int) $id)->unique())->get()->keyBy('id')
            : collect();
        $stockEval = $rawItems->isNotEmpty()
            ? ReservationService::evaluateItemsStockShortage(
                $rawItems->map(fn ($r) => ['product_id' => (int) $r['product_id'], 'quantity' => max(0, (int) ($r['quantity'] ?? 0))])->all(),
                $preCheckProducts
            )
            : ['exceeds_stock' => false, 'shortage_quantity' => 0, 'available_stock' => 0];

        $validated = $request->validate([
            'customer_name' => 'required|string|max:150',
            'contact_number' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.size' => 'nullable|string|max:20',
            'items.*.quantity' => 'required|integer|min:1',
            'pickup_date' => [
                'required',
                'date',
                function (string $attribute, mixed $value, \Closure $fail) use ($totalRequestedQty, $stockEval) {
                    $err = Reservation::validateSchedule(
                        (string) $value,
                        null,
                        null,
                        $totalRequestedQty,
                        $stockEval['exceeds_stock'],
                        $stockEval['shortage_quantity'],
                        $stockEval['available_stock']
                    );
                    if ($err !== null) {
                        $fail($err);
                    }
                },
            ],
            'pickup_time' => [
                'required',
                'string',
                'max:10',
                function (string $attribute, mixed $value, \Closure $fail) use ($request, $totalRequestedQty, $stockEval) {
                    $pickupDate = (string) $request->input('pickup_date', '');
                    if ($pickupDate === '') {
                        return;
                    }
                    $err = Reservation::validateSchedule(
                        $pickupDate,
                        (string) $value,
                        null,
                        $totalRequestedQty,
                        $stockEval['exceeds_stock'],
                        $stockEval['shortage_quantity'],
                        $stockEval['available_stock']
                    );
                    if ($err !== null) {
                        $fail($err);
                    }
                },
            ],
            'fulfillment_type' => 'required|in:Pickup,Delivery',
            'delivery_address' => 'required_if:fulfillment_type,Delivery|nullable|string|max:255',
            'downpayment_method' => 'required|in:GCash,Cash at Store,Cash on Delivery',
            'payment_preference' => 'nullable|in:partial,full',
            'payment_proof' => [
                $hasExistingProof ? 'nullable' : 'required_if:downpayment_method,GCash',
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'downpayment_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ], [
            'contact_number.regex' => 'Invalid number',
            'items.required' => 'Please add at least one product to your reservation.',
            'delivery_address.required_if' => 'Please enter a delivery address when selecting Delivery.',
            'payment_proof.required_if' => 'Please upload proof of payment when paying via GCash.',
        ]);

        $productMap = Product::whereIn('id', collect($validated['items'])->pluck('product_id')->unique())
            ->get()
            ->keyBy('id');

        $computedSubtotal = 0.0;
        $pricedItems = [];
        foreach ($validated['items'] as $row) {
            $product = $productMap->get((int) $row['product_id']);
            if (!$product) {
                continue;
            }
            $size = !empty($row['size']) ? trim((string) $row['size']) : ($product->size ?? 'Medium');
            $unitPrice = round((float) $product->getPriceForSize($size), 2);
            $qty = (int) $row['quantity'];
            $computedSubtotal = round($computedSubtotal + ($qty * $unitPrice), 2);

            $pricedItems[] = [
                'product_id' => $product->id,
                'size' => $size,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
            ];
        }

        if ($validated['fulfillment_type'] === Reservation::FULFILLMENT_DELIVERY) {
            $surigaoResolved = \App\Services\SettingService::resolveSurigaoDeliveryAddress(
                $request->input('delivery_barangay'),
                $request->input('delivery_street'),
                $validated['delivery_address'] ?? null
            );
            if (!$surigaoResolved['valid']) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors(['delivery_address' => $surigaoResolved['error']]);
            }
            $validated['delivery_address'] = $surigaoResolved['address'];
        }

        if ($validated['fulfillment_type'] === Reservation::FULFILLMENT_DELIVERY && !Reservation::meetsDeliveryMinimum($computedSubtotal)) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['fulfillment_type' => 'Delivery is only available for reservations worth ₱300.00 and above. Please choose Pick-up or add more items.']);
        }

        $deliveryFee = Reservation::calculateDeliveryFee($computedSubtotal, $validated['fulfillment_type']);
        $computedTotal = round($computedSubtotal + $deliveryFee, 2);

        $paymentPreference = $validated['payment_preference'] ?? $reservation->payment_preference;
        $isFullPayment = $paymentPreference === Reservation::PAYMENT_PREF_FULL;
        $paymentAmount = $isFullPayment
            ? $computedTotal
            : Reservation::requiredDownPaymentAmount($computedTotal);
        $paymentStatus = $isFullPayment
            ? Reservation::PAYMENT_PAID
            : Reservation::PAYMENT_PARTIAL;

        $downpaymentMethod = $validated['downpayment_method'];
        if ($validated['fulfillment_type'] === Reservation::FULFILLMENT_DELIVERY && $downpaymentMethod === Reservation::DP_METHOD_CASH) {
            $downpaymentMethod = Reservation::DP_METHOD_COD;
        } elseif ($validated['fulfillment_type'] === Reservation::FULFILLMENT_PICKUP && $downpaymentMethod === Reservation::DP_METHOD_COD) {
            $downpaymentMethod = Reservation::DP_METHOD_CASH;
        }

        $proofPath = $request->hasFile('payment_proof')
            ? $request->file('payment_proof')->store('reservation-proofs', 'public')
            : $reservation->downpayment_proof_path;

        try {
            $updated = ReservationService::update($reservation, [
                'customer_name' => $validated['customer_name'],
                'contact_number' => $validated['contact_number'],
                'items' => $pricedItems,
                'pickup_date' => $validated['pickup_date'],
                'pickup_time' => $validated['pickup_time'],
                'fulfillment_type' => $validated['fulfillment_type'],
                'delivery_address' => $validated['fulfillment_type'] === Reservation::FULFILLMENT_DELIVERY
                    ? ($validated['delivery_address'] ?? null)
                    : null,
                'down_payment' => $paymentAmount,
                'downpayment_method' => $downpaymentMethod,
                'payment_preference' => $paymentPreference,
                'downpayment_proof_path' => $proofPath,
                'downpayment_reference' => $validated['downpayment_reference'] ?? null,
                'payment_status' => $paymentStatus,
                'status' => Reservation::STATUS_PENDING,
                'notes' => $validated['notes'] ?? null,
                'enforce_min_quantity' => false,
            ], null, $request->ip());

            // Notify admins that the customer updated their pending reservation
            $admins = \App\Models\User::where('role', 'admin')->get();
            foreach ($admins as $admin) {
                \App\Models\AppNotification::create([
                    'user_id' => $admin->id,
                    'title' => "Reservation Updated ({$updated->reservation_code})",
                    'message' => "{$updated->customer_name} updated reservation {$updated->reservation_code} ({$updated->fulfillmentOptionLabel()} · {$updated->pickup_date->format('M d, Y')}). New Total: ₱" . number_format((float) $updated->total_amount, 2) . " | 50% Downpayment: ₱" . number_format((float) $updated->down_payment, 2) . '.',
                    'link' => route('admin.reservations.show', $updated->id),
                    'is_read' => false,
                ]);
            }

            return redirect()
                ->route('customer.reservations.receipt', $updated->id)
                ->with('success', "Reservation {$updated->reservation_code} updated successfully.");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Allow customer to resubmit proof of payment after a rejection.
     */
    public function resubmitProof(Request $request, Reservation $reservation)
    {
        if ((int) $reservation->customer_id !== (int) auth()->id()) {
            abort(403, 'Unauthorized access to this reservation.');
        }

        $validated = $request->validate([
            'downpayment_method' => 'required|in:GCash,Cash at Store,Cash on Delivery',
            'payment_proof' => 'required_if:downpayment_method,GCash|nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'downpayment_reference' => 'nullable|string|max:100',
        ], [
            'payment_proof.required_if' => 'Please upload proof of payment when paying via GCash.',
            'payment_proof.image' => 'Proof of payment must be a valid image file (JPG, PNG, or WEBP).',
        ]);

        $downpaymentMethod = $validated['downpayment_method'];
        if ($reservation->isDelivery() && $downpaymentMethod === Reservation::DP_METHOD_CASH) {
            $downpaymentMethod = Reservation::DP_METHOD_COD;
        } elseif (!$reservation->isDelivery() && $downpaymentMethod === Reservation::DP_METHOD_COD) {
            $downpaymentMethod = Reservation::DP_METHOD_CASH;
        }

        $proofPath = $request->hasFile('payment_proof')
            ? $request->file('payment_proof')->store('reservation-proofs', 'public')
            : null;

        try {
            ReservationService::resubmitDownpaymentProof(
                $reservation,
                $downpaymentMethod,
                $proofPath,
                $validated['downpayment_reference'] ?? null
            );

            return redirect()
                ->route('customer.reservations.receipt', $reservation->id)
                ->with('success', 'Your updated 50% downpayment proof has been submitted for admin verification.');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Display the generated Reservation Receipt as proof of the transaction.
     */
    public function receipt(Reservation $reservation)
    {
        if ((int) $reservation->customer_id !== (int) auth()->id()) {
            abort(403, 'Unauthorized access to this reservation receipt.');
        }

        $reservation->load(['product.category', 'customer', 'order']);

        return view('customer.reservations.receipt', compact('reservation'));
    }

    /**
     * Prepare live active products dataset for the customer reservation form.
     */
    protected function formatProductsForForm()
    {
        $today = Carbon::now(Reservation::STORE_TIMEZONE)->toDateString();

        $allocatedReservations = Reservation::whereIn('status', Reservation::ALLOCATED_STATUSES)->get();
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
            ->where('status', 'active')
            ->orderBy('product_name')
            ->get()
            ->map(function ($product) use ($today, $allocationsByProduct) {
                $sizesWithPrices = [];
                foreach ($product->available_sizes as $size) {
                    $sizesWithPrices[] = [
                        'size' => $size,
                        'price' => (float) $product->getPriceForSize($size),
                    ];
                }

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

                return [
                    'id' => $product->id,
                    'product_name' => $product->product_name,
                    'category_name' => $product->category?->category_name ?? '',
                    'flavor' => $product->flavor ?? '',
                    'milk_type' => $product->milk_type ?? '',
                    'image_url' => $product->image ? asset('storage/' . $product->image) : null,
                    'size' => $product->size ?? 'Medium',
                    'base_price' => (float) $product->price,
                    'default_price' => (float) $product->getPriceForSize($product->size ?? 'Medium'),
                    'available_stock' => $availableStock,
                    'non_expired_stock' => $nonExpiredStock,
                    'reservable_stock' => $reservableToday,
                    'is_expired' => $nonExpiredStock <= 0,
                    'expiration_date' => $product->expiration_date ? Carbon::parse($product->expiration_date)->format('M d, Y') : null,
                    'valid_batches' => $batchesPayload,
                    'active_allocations' => $allocationsByProduct[$product->id] ?? [],
                    'sizes' => $sizesWithPrices,
                ];
            })
            ->values();
    }
}
