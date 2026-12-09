<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\AppNotification;
use App\Models\User;
use App\Models\AuditLog;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CartController extends Controller
{
    /**
     * Retrieve or create the customer's consolidated cart, merging any fragmented carts and duplicate items.
     */
    protected function getCustomerCart(int $customerId): Cart
    {
        $carts = Cart::where('customer_id', $customerId)->orderBy('id', 'asc')->get();

        if ($carts->isEmpty()) {
            return Cart::create(['customer_id' => $customerId]);
        }

        $primaryCart = $carts->first();

        // If customer had fragmented carts (e.g. from previous sessions), merge all items into primaryCart
        if ($carts->count() > 1) {
            $otherCarts = $carts->slice(1);
            foreach ($otherCarts as $other) {
                foreach ($other->cartItems as $item) {
                    $item->update(['cart_id' => $primaryCart->id]);
                }
                $other->delete();
            }
        }

        // Merge duplicate line items with matching product_id, milk_type, and size
        $items = CartItem::where('cart_id', $primaryCart->id)->with('product')->get();
        $grouped = [];

        foreach ($items as $item) {
            $custom = Product::getCartItemCustomization($item->id, $item->product);
            $key = $item->product_id . '_' . ($custom['milk_type'] ?? '') . '_' . ($custom['size'] ?? '');

            if (!isset($grouped[$key])) {
                $grouped[$key] = $item;
            } else {
                $existing = $grouped[$key];
                $freshProduct = $item->product ? $item->product->fresh() : null;
                $maxStock = $freshProduct ? $freshProduct->available_stock : 9999;
                $newQty = min($existing->quantity + $item->quantity, $maxStock);
                $customMerged = Product::getCartItemCustomization($existing->id, $existing->product);
                $unitPrice = $existing->product ? $existing->product->getPriceForSize($customMerged['size'] ?? 'Medium') : $existing->unit_price;
                $pricing = Order::calculateLinePricing((float) $unitPrice, (int) $newQty);
                $existing->update([
                    'quantity' => $newQty,
                    'subtotal' => $pricing['subtotal'],
                ]);
                $item->delete();
            }
        }

        return $primaryCart;
    }

    public function index()
    {
        session()->forget('active_cart_batch_id');

        $cart = $this->getCustomerCart(auth()->id());
        $items = $cart->cartItems()->with('product')->orderBy('id', 'desc')->get();

        $adjustedItems = [];

        foreach ($items as $item) {
            $freshProduct = $item->product ? $item->product->fresh() : null;
            $freshStock = $freshProduct ? $freshProduct->available_stock : 0;

            if (!$freshProduct || empty($freshProduct->expiration_date) || $freshProduct->status !== 'active') {
                $pName = $freshProduct ? $freshProduct->product_name : 'An item';
                $adjustedItems[] = "{$pName} lacks verified expiration date info and cannot be checked out.";
            } elseif ($freshStock > 0 && $item->quantity > $freshStock) {
                $unitPrice = (float) $item->unit_price;
                $pricing = Order::calculateLinePricing($unitPrice, (int) $freshStock);
                $item->update([
                    'quantity' => $freshStock,
                    'subtotal' => $pricing['subtotal'],
                ]);
                $adjustedItems[] = "{$item->product->product_name} quantity was adjusted to the maximum available stock ({$freshStock}).";
            } elseif ($freshProduct) {
                $unitPrice = (float) $item->unit_price;
                $pricing = Order::calculateLinePricing($unitPrice, (int) $item->quantity);
                if (round((float) $item->subtotal, 2) !== $pricing['subtotal']) {
                    $item->update(['subtotal' => $pricing['subtotal']]);
                }
            }
        }

        if (!empty($adjustedItems)) {
            session()->flash('warning', implode(' ', array_unique($adjustedItems)));
            $items = $cart->cartItems()->with('product')->orderBy('id', 'desc')->get();
        }

        $total = $items->sum('subtotal');
        $cartCount = (int) $items->sum('quantity');

        // Maintain batches for backward compatibility if any view helper needs it
        $batches = collect([$cart]);

        return view('customer.cart', compact('cart', 'items', 'total', 'cartCount', 'batches'));
    }

    public function add(Request $request, Product $product)
    {
        $product = $product->fresh();

        if (auth()->user()->isRestricted()) {
            $until = auth()->user()->restricted_until->format('M d, Y h:i A');
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => "Your account is temporarily restricted from ordering until {$until}."
                ], 403);
            }
            return redirect()->back()->with('error', "Your account is temporarily restricted from ordering until {$until}.");
        }

        $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $qty = (int) $request->quantity;

        // Block products without valid expiration info or inactive
        if (empty($product->expiration_date) || $product->status !== 'active') {
            $msg = "{$product->product_name} cannot be added to cart because it lacks verified expiration data.";
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'available_left' => 0,
                    'stock' => 0,
                ], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        // Check if product is expired
        if ($product->expiration_date && \Carbon\Carbon::parse($product->expiration_date)->startOfDay()->lt(now()->startOfDay())) {
            $msg = "{$product->product_name} is no longer available as it has expired.";
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'available_left' => 0,
                    'stock' => 0,
                ], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $availableStock = InventoryService::getAvailableStock($product);

        // Check if product is completely out of available stock
        if ($availableStock <= 0) {
            $msg = InventoryService::insufficientStockMessage($product, 0);
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'available_left' => 0,
                    'stock' => 0,
                ], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        // Retrieve customer's consolidated cart early to check combined product quantity
        $cart = $this->getCustomerCart(auth()->id());
        $alreadyInCartForProduct = (int) CartItem::where('cart_id', $cart->id)
            ->where('product_id', $product->id)
            ->sum('quantity');

        if (($alreadyInCartForProduct + $qty) > $availableStock) {
            $msg = InventoryService::insufficientStockMessage($product, $availableStock);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'available_to_add' => max(0, $availableStock - $alreadyInCartForProduct),
                    'stock' => $availableStock,
                    'available_left' => $availableStock,
                ], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $selectedMilk = $request->input('milk_type', $product->milk_type);
        $selectedSize = $request->input('size', $product->size);
        if (!in_array($selectedMilk, $product->available_milk_types, true)) {
            $selectedMilk = $product->available_milk_types[0] ?? $product->milk_type;
        }
        if (!in_array($selectedSize, $product->available_sizes, true)) {
            $selectedSize = $product->available_sizes[0] ?? $product->size;
        }

        $unitPrice = $product->getPriceForSize($selectedSize);

        // Check if identical item (same product, milk type, and size) already exists in cart -> merge!
        $existingItem = null;
        $itemsInCart = CartItem::where('cart_id', $cart->id)
            ->where('product_id', $product->id)
            ->get();

        foreach ($itemsInCart as $ci) {
            $cust = Product::getCartItemCustomization($ci->id, $product);
            if ($cust['milk_type'] === $selectedMilk && $cust['size'] === $selectedSize) {
                $existingItem = $ci;
                break;
            }
        }

        if ($existingItem) {
            // Merge: increase quantity capped at available stock
            $newQty = min($existingItem->quantity + $qty, $availableStock);
            $pricing = Order::calculateLinePricing((float) $unitPrice, (int) $newQty);
            $existingItem->update([
                'quantity' => $newQty,
                'subtotal' => $pricing['subtotal'],
            ]);
            $cartItem = $existingItem;
        } else {
            // Add new line item to the same cart layout
            $pricing = Order::calculateLinePricing((float) $unitPrice, (int) $qty);
            $cartItem = CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'quantity' => $qty,
                'subtotal' => $pricing['subtotal'],
            ]);
            Product::saveCartItemCustomization($cartItem->id, $selectedMilk, $selectedSize);
        }

        $totalItemsCount = (int) CartItem::where('cart_id', $cart->id)->sum('quantity');

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "{$qty}x {$product->product_name} added to cart.",
                'cart_count' => $totalItemsCount,
                'added_quantity' => $qty,
                'current_in_cart' => $totalItemsCount,
                'product_name' => $product->product_name,
                'product_image' => $product->image ? asset('storage/' . $product->image) : null,
                'product_price' => number_format($unitPrice, 2),
                'product_id' => $product->id,
                'stock' => $availableStock,
                'available_left' => $availableStock,
            ]);
        }

        return redirect()->back()->with('success', "{$qty}x {$product->product_name} added to cart.");
    }

    public function update(Request $request, CartItem $item)
    {
        if (!$item->cart || $item->cart->customer_id !== auth()->id()) {
            abort(403);
        }

        $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $qty = (int) $request->quantity;
        $product = $item->product->fresh();
        $availableStock = InventoryService::getAvailableStock($product);
        $otherSameProductQty = (int) CartItem::where('cart_id', $item->cart_id)
            ->where('product_id', $product->id)
            ->where('id', '!=', $item->id)
            ->sum('quantity');

        if (($otherSameProductQty + $qty) > $availableStock) {
            $msg = InventoryService::insufficientStockMessage($product, $availableStock);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'max_stock' => max(0, $availableStock - $otherSameProductQty),
                    'quantity' => min($item->quantity, max(1, $availableStock - $otherSameProductQty)),
                ], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $unitPrice = (float) $item->unit_price;
        $pricing = Order::calculateLinePricing($unitPrice, $qty);

        $item->update([
            'quantity' => $qty,
            'subtotal' => $pricing['subtotal'],
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            $batchCart = $item->cart;
            $batchItems = $batchCart->cartItems()->get();
            $batchSubtotal = $batchItems->sum('subtotal');
            $batchUnitCount = (int) $batchItems->sum('quantity');

            $customerCartIds = Cart::where('customer_id', auth()->id())->pluck('id');
            $allItems = CartItem::whereIn('cart_id', $customerCartIds)->get();
            $total = $allItems->sum('subtotal');
            $cartCount = (int) $allItems->sum('quantity');

            return response()->json([
                'success' => true,
                'item_id' => $item->id,
                'quantity' => $item->quantity,
                'unit_price' => $unitPrice,
                'raw_subtotal' => $pricing['raw_subtotal'],
                'discount_amount' => $pricing['discount_amount'],
                'has_bulk_discount' => $pricing['has_bulk_discount'],
                'subtotal' => '₱' . number_format($item->subtotal, 2),
                'subtotal_raw' => (float) $item->subtotal,
                'batch_id' => $batchCart->id,
                'batch_subtotal' => '₱' . number_format($batchSubtotal, 2),
                'batch_unit_count' => $batchUnitCount,
                'total' => '₱' . number_format($total, 2),
                'total_raw' => (float) $total,
                'cart_count' => $cartCount,
                'max_stock' => $availableStock,
            ]);
        }

        return redirect()->route('customer.cart.index');
    }

    public function remove(CartItem $item)
    {
        if (!$item->cart || $item->cart->customer_id !== auth()->id()) {
            abort(403);
        }

        $batchCart = $item->cart;
        $item->delete();

        if ($batchCart->cartItems()->count() === 0) {
            if (session('active_cart_batch_id') == $batchCart->id) {
                session()->forget('active_cart_batch_id');
            }
            $batchCart->delete();
        }

        return redirect()->route('customer.cart.index')->with('success', 'Item removed from cart.');
    }

    public function removeSelected(Request $request)
    {
        $request->validate([
            'item_ids' => 'required|array|min:1',
            'item_ids.*' => 'integer',
        ]);

        $itemIds = array_values(array_unique(array_map('intval', $request->input('item_ids', []))));

        $items = CartItem::whereIn('id', $itemIds)
            ->whereHas('cart', fn ($q) => $q->where('customer_id', auth()->id()))
            ->with('cart')
            ->get();

        if ($items->isEmpty()) {
            return redirect()->route('customer.cart.index')->with('error', 'No matching cart items found to remove.');
        }

        $affectedCarts = $items->pluck('cart')->filter()->unique('id');
        $removedCount = $items->count();

        CartItem::whereIn('id', $items->pluck('id'))->delete();

        foreach ($affectedCarts as $batchCart) {
            if ($batchCart->cartItems()->count() === 0) {
                if (session('active_cart_batch_id') == $batchCart->id) {
                    session()->forget('active_cart_batch_id');
                }
                $batchCart->delete();
            }
        }

        $label = \Illuminate\Support\Str::plural('item', $removedCount);

        return redirect()->route('customer.cart.index')
            ->with('success', "Removed {$removedCount} {$label} from your cart.");
    }

    public function removeBatch(Cart $cart)
    {
        if ($cart->customer_id !== auth()->id()) {
            abort(403);
        }

        if (session('active_cart_batch_id') == $cart->id) {
            session()->forget('active_cart_batch_id');
        }

        $cart->cartItems()->delete();
        $cart->delete();

        return redirect()->route('customer.cart.index')->with('success', 'Cart removed.');
    }

    public function startNewBatch(Request $request)
    {
        session()->forget('active_cart_batch_id');

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Started a new cart.',
            ]);
        }

        return redirect()->route('customer.catalog')->with('success', 'Ready to create a new cart.');
    }

    /**
     * Immediate "Place Order" (Buy Now) entry point for purchasing a single product directly
     * without requiring the customer to go through the shopping cart first.
     */
    public function buyNow(Request $request, Product $product)
    {
        $product = $product->fresh();

        if (auth()->user()->isRestricted()) {
            $until = auth()->user()->restricted_until->format('M d, Y h:i A');
            return redirect()->back()->with('error', "Your account is temporarily restricted from ordering until {$until}.");
        }

        $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $qty = (int) $request->quantity;

        if (empty($product->expiration_date) || $product->status !== 'active') {
            return redirect()->back()->with('error', "{$product->product_name} cannot be ordered because its expiration date information is missing or unverified.");
        }

        if (\Carbon\Carbon::parse($product->expiration_date)->startOfDay()->lt(now()->startOfDay())) {
            return redirect()->back()->with('error', "{$product->product_name} is no longer available as it has expired.");
        }

        $availableStock = InventoryService::getAvailableStock($product);
        if ($availableStock <= 0 || $qty > $availableStock) {
            return redirect()->back()->with('error', InventoryService::insufficientStockMessage($product, $availableStock));
        }

        $selectedMilk = $request->input('milk_type', $product->milk_type);
        $selectedSize = $request->input('size', $product->size);
        if (!in_array($selectedMilk, $product->available_milk_types, true)) {
            $selectedMilk = $product->available_milk_types[0] ?? $product->milk_type;
        }
        if (!in_array($selectedSize, $product->available_sizes, true)) {
            $selectedSize = $product->available_sizes[0] ?? $product->size;
        }

        $unitPrice = $product->getPriceForSize($selectedSize);
        $pricing = Order::calculateLinePricing((float) $unitPrice, $qty);

        session([
            'direct_checkout_item' => [
                'product_id' => $product->id,
                'quantity' => $qty,
                'milk_type' => $selectedMilk,
                'size' => $selectedSize,
                'unit_price' => $unitPrice,
                'subtotal' => $pricing['subtotal'],
            ],
        ]);

        return redirect()->route('customer.checkout.index', ['direct' => 1]);
    }

    public function checkout(Request $request)
    {
        $isDirectCheckout = $request->boolean('direct') && session()->has('direct_checkout_item');
        $directItemData = null;

        if ($isDirectCheckout) {
            $directData = session('direct_checkout_item');
            $freshProduct = Product::find($directData['product_id'] ?? 0);

            if (!$freshProduct || empty($freshProduct->expiration_date) || $freshProduct->status !== 'active') {
                session()->forget('direct_checkout_item');
                return redirect()->route('customer.catalog')
                    ->with('error', 'The selected product is currently unavailable for ordering.');
            }

            if (\Carbon\Carbon::parse($freshProduct->expiration_date)->startOfDay()->lt(now()->startOfDay())) {
                session()->forget('direct_checkout_item');
                return redirect()->route('customer.catalog')
                    ->with('error', "{$freshProduct->product_name} has expired and cannot be ordered.");
            }

            $qty = max(1, (int) ($directData['quantity'] ?? 1));
            $freshStock = $freshProduct->available_stock;
            if ($freshStock < $qty) {
                session()->forget('direct_checkout_item');
                return redirect()->route('customer.product', $freshProduct->id)
                    ->with('error', InventoryService::insufficientStockMessage($freshProduct, $freshStock));
            }

            $selectedMilk = $directData['milk_type'] ?? $freshProduct->milk_type;
            $selectedSize = $directData['size'] ?? $freshProduct->size;
            if (!in_array($selectedMilk, $freshProduct->available_milk_types, true)) {
                $selectedMilk = $freshProduct->available_milk_types[0] ?? $freshProduct->milk_type;
            }
            if (!in_array($selectedSize, $freshProduct->available_sizes, true)) {
                $selectedSize = $freshProduct->available_sizes[0] ?? $freshProduct->size;
            }

            $unitPrice = $freshProduct->getPriceForSize($selectedSize);
            $pricing = Order::calculateLinePricing((float) $unitPrice, $qty);

            $directItem = (object) [
                'id' => null,
                'product_id' => $freshProduct->id,
                'product' => $freshProduct,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'raw_subtotal' => $pricing['raw_subtotal'],
                'discount_amount' => $pricing['discount_amount'],
                'has_bulk_discount' => $pricing['has_bulk_discount'],
                'subtotal' => $pricing['subtotal'],
                'milk_type' => $selectedMilk,
                'size' => $selectedSize,
            ];

            $items = collect([$directItem]);
            $directItemData = [
                'product_id' => $freshProduct->id,
                'quantity' => $qty,
                'milk_type' => $selectedMilk,
                'size' => $selectedSize,
            ];
            $cart = null;
            $selectedBatch = null;
        } else {
            session()->forget('direct_checkout_item');
            $cart = $this->getCustomerCart(auth()->id());

            // Support selecting specific item IDs via ?items=1,2,3 or items[]
            $selectedItemsParam = $request->query('items') ?? $request->input('items');
            if (!empty($selectedItemsParam)) {
                $itemIds = is_array($selectedItemsParam) ? $selectedItemsParam : explode(',', $selectedItemsParam);
                $itemIds = array_filter(array_map('intval', $itemIds));
                $items = CartItem::where('cart_id', $cart->id)
                    ->whereIn('id', $itemIds)
                    ->with('product')
                    ->orderBy('id', 'desc')
                    ->get();
            } else {
                $items = $cart->cartItems()->with('product')->orderBy('id', 'desc')->get();
            }

            if ($items->isEmpty()) {
                return redirect()->route('customer.cart.index')->with('error', 'Please select at least one product using the checkbox to checkout.');
            }

            // Double check available stock and expiration availability before checkout screen
            foreach ($items as $item) {
                $freshProduct = $item->product ? $item->product->fresh() : null;
                $freshStock   = $freshProduct ? $freshProduct->available_stock : 0;

                if (!$freshProduct || empty($freshProduct->expiration_date) || $freshProduct->status !== 'active') {
                    $pName = $freshProduct ? $freshProduct->product_name : 'An item';
                    return redirect()->route('customer.cart.index')
                        ->with('error', "{$pName} cannot be checked out because its expiration date information is missing or unverified. Please remove it from your cart.");
                }

                if ($freshProduct && $freshProduct->expiration_date &&
                    \Carbon\Carbon::parse($freshProduct->expiration_date)->startOfDay()->lt(now()->startOfDay())) {
                    return redirect()->route('customer.cart.index')
                        ->with('error', "{$freshProduct->product_name} has expired and cannot be ordered. Please remove it from your cart.");
                }

                if ($freshStock < $item->quantity) {
                    if ($freshStock > 0) {
                        $unitPrice = (float) $item->unit_price;
                        $clampedPricing = Order::calculateLinePricing($unitPrice, (int) $freshStock);
                        $item->update([
                            'quantity' => $freshStock,
                            'subtotal' => $clampedPricing['subtotal'],
                        ]);
                        return redirect()->route('customer.cart.index')->with('warning', "Stock changed for {$item->product->product_name}. Quantity was adjusted to {$freshStock}. Please review before continuing.");
                    } else {
                        return redirect()->route('customer.cart.index')->with('error', "{$item->product->product_name} is now out of stock. Please remove it from your cart to proceed.");
                    }
                }

                $unitPrice = (float) $item->unit_price;
                $linePricing = Order::calculateLinePricing($unitPrice, (int) $item->quantity);
                if (round((float) $item->subtotal, 2) !== $linePricing['subtotal']) {
                    $item->update(['subtotal' => $linePricing['subtotal']]);
                }
            }

            $selectedBatch = $cart;
        }

        $rawSubtotal = round((float) $items->sum(function ($it) {
            return isset($it->raw_subtotal) ? $it->raw_subtotal : $it->pricing['raw_subtotal'];
        }), 2);
        $bulkDiscountAmount = round((float) $items->sum(function ($it) {
            return isset($it->discount_amount) ? $it->discount_amount : $it->pricing['discount_amount'];
        }), 2);
        $subtotal = round((float) $items->sum('subtotal'), 2);
        $deliveryFee = Order::calculateDeliveryFee($subtotal, 'Delivery');
        $batchNumber = 1;

        $gcashQrPath = \App\Services\SettingService::get('gcash_qr_path');
        $gcashQrUrl = $gcashQrPath ? asset('storage/' . $gcashQrPath) : null;
        $gcashAccountName = \App\Services\SettingService::get('gcash_account_name');
        $gcashAccountNumber = \App\Services\SettingService::get('gcash_account_number');
        $surigaoAreas = \App\Services\SettingService::getSurigaoDeliveryAreas();

        return view('customer.checkout', compact(
            'cart',
            'selectedBatch',
            'batchNumber',
            'items',
            'rawSubtotal',
            'bulkDiscountAmount',
            'subtotal',
            'deliveryFee',
            'isDirectCheckout',
            'directItemData',
            'gcashQrUrl',
            'gcashAccountName',
            'gcashAccountNumber',
            'surigaoAreas'
        ));
    }

    public function placeOrder(Request $request)
    {
        $nowInManila = Carbon::now('Asia/Manila');
        $todayStr = $nowInManila->format('Y-m-d');
        $isDirectCheckout = $request->boolean('direct_checkout');

        if ($request->filled('delivery_barangay') && $request->filled('delivery_street') && !$request->filled('delivery_address')) {
            $request->merge([
                'delivery_address' => trim((string) $request->input('delivery_street')) . ', Brgy. ' . trim((string) $request->input('delivery_barangay')) . ', Surigao City',
            ]);
        }

        if (is_array($request->file('payment_receipt'))) {
            return back()->withInput()->withErrors([
                'payment_receipt' => 'Only one payment receipt image can be uploaded per order.',
            ]);
        }

        $rules = [
            'batch_id' => 'nullable|integer',
            'order_type' => 'required|in:Delivery,Pickup',
            'delivery_address' => 'required_if:order_type,Delivery|nullable|string|max:255',
            'schedule_date' => 'required|date|after_or_equal:' . $todayStr,
            'schedule_time' => 'required|in:08:00:00,13:00:00',
            'payment_method' => 'required|in:cod,online',
            'payment_receipt' => 'required_if:payment_method,online|nullable|file|image|mimes:jpg,jpeg,png,webp|max:5120',
        ];

        if ($isDirectCheckout) {
            $rules['direct_product_id'] = 'required|integer|exists:products,id';
            $rules['direct_quantity'] = 'required|integer|min:1';
            $rules['direct_milk_type'] = 'nullable|string|max:50';
            $rules['direct_size'] = 'nullable|string|max:50';
        }

        $request->validate($rules, [
            'payment_receipt.required_if' => 'Please upload a screenshot or image of your payment receipt before submitting your Online Payment order.',
            'payment_receipt.image' => 'The payment receipt must be a valid image file (JPG, PNG, or WEBP).',
            'payment_receipt.mimes' => 'The payment receipt must be a JPG, JPEG, PNG, or WEBP image.',
            'payment_receipt.max' => 'The payment receipt image may not be larger than 5 MB.',
        ]);

        // Validate time slot cutoff if schedule_date is today
        if ($request->schedule_date === $todayStr) {
            $currentTimeMinutes = ((int)$nowInManila->format('G')) * 60 + ((int)$nowInManila->format('i'));

            if ($request->schedule_time === '08:00:00' && $currentTimeMinutes >= 720) {
                return back()->withInput()->withErrors([
                    'schedule_time' => 'The Morning time slot (08:00 AM - 12:00 PM) has already passed for today. Please select the Afternoon slot or choose a future date.'
                ]);
            }

            if ($request->schedule_time === '13:00:00' && $currentTimeMinutes >= 1020) {
                return back()->withInput()->withErrors([
                    'schedule_time' => 'All time slots for today have ended (cut-off 5:00 PM). Please select tomorrow or a later date.'
                ]);
            }
        }

        // Check if user is restricted
        if (auth()->user()->isRestricted()) {
            $until = auth()->user()->restricted_until->format('M d, Y h:i A');
            return redirect()->route($isDirectCheckout ? 'customer.catalog' : 'customer.cart.index')
                ->with('error', "Your account is temporarily restricted from placing orders until {$until}.");
        }

        // Resolve order line items from either direct "Place Order" or Shopping Cart
        $cartItems = collect();
        $orderLines = [];

        if ($isDirectCheckout) {
            $directProduct = Product::find($request->input('direct_product_id'));
            if (!$directProduct) {
                return redirect()->route('customer.catalog')->with('error', 'Selected product was not found.');
            }

            $qty = (int) $request->input('direct_quantity', 1);
            $selectedMilk = $request->input('direct_milk_type', $directProduct->milk_type);
            $selectedSize = $request->input('direct_size', $directProduct->size);
            if (!in_array($selectedMilk, $directProduct->available_milk_types, true)) {
                $selectedMilk = $directProduct->available_milk_types[0] ?? $directProduct->milk_type;
            }
            if (!in_array($selectedSize, $directProduct->available_sizes, true)) {
                $selectedSize = $directProduct->available_sizes[0] ?? $directProduct->size;
            }

            $unitPrice = $directProduct->getPriceForSize($selectedSize);
            $pricing = Order::calculateLinePricing((float) $unitPrice, $qty);

            $orderLines[] = [
                'product_id' => $directProduct->id,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'subtotal' => $pricing['subtotal'],
                'milk_type' => $selectedMilk,
                'size' => $selectedSize,
                'cart_item' => null,
            ];
        } else {
            $itemIds = $request->input('item_ids', []);
            if (!empty($itemIds)) {
                $cartItems = CartItem::whereIn('id', (array) $itemIds)
                    ->whereHas('cart', fn($q) => $q->where('customer_id', auth()->id()))
                    ->with('product')
                    ->orderBy('id', 'asc')
                    ->get();
            } else {
                $cart = $this->getCustomerCart(auth()->id());
                $cartItems = $cart->cartItems()->with('product')->orderBy('id', 'asc')->get();
            }

            if ($cartItems->isEmpty()) {
                return redirect()->route('customer.cart.index')->with('error', 'No items selected or available to place order.');
            }

            foreach ($cartItems as $item) {
                $itemCust = Product::getCartItemCustomization($item->id, $item->product);
                $unitPrice = (float) $item->unit_price;
                $pricing = Order::calculateLinePricing($unitPrice, (int) $item->quantity);

                $orderLines[] = [
                    'product_id' => (int) $item->product_id,
                    'quantity' => (int) $item->quantity,
                    'unit_price' => $unitPrice,
                    'subtotal' => $pricing['subtotal'],
                    'milk_type' => $itemCust['milk_type'],
                    'size' => $itemCust['size'],
                    'cart_item' => $item,
                ];
            }
        }

        // Enforce ₱300 minimum product subtotal ONLY for Delivery orders; Pick-up allows any amount
        $subtotal = round((float) collect($orderLines)->sum('subtotal'), 2);
        if ($request->order_type === 'Delivery' && !Order::meetsDeliveryMinimum($subtotal)) {
            $remaining = Order::remainingForMinimumOnlineOrder($subtotal);
            $errorMsg = 'Home Delivery requires a minimum order of ₱' . number_format(Order::MINIMUM_DELIVERY_SUBTOTAL, 2) . ' (add ₱' . number_format($remaining, 2) . ' more) or choose Store Pick-up with no minimum.';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $errorMsg,
                    'errors' => [
                        'order_type' => [$errorMsg],
                        'subtotal' => [$errorMsg],
                    ],
                ], 422);
            }

            return back()
                ->withInput()
                ->with('error', $errorMsg)
                ->withErrors([
                    'order_type' => $errorMsg,
                    'subtotal' => $errorMsg,
                ]);
        }

        if ($request->order_type === 'Delivery') {
            $surigaoResolved = \App\Services\SettingService::resolveSurigaoDeliveryAddress(
                $request->input('delivery_barangay'),
                $request->input('delivery_street'),
                $request->input('delivery_address')
            );
            if (!$surigaoResolved['valid']) {
                return back()->withInput()->withErrors([
                    'delivery_address' => $surigaoResolved['error'],
                ]);
            }
            $request->merge(['delivery_address' => $surigaoResolved['address']]);
        }

        $uploadedReceiptPath = null;

        try {
            DB::beginTransaction();

            // Aggregate quantities per product and lock rows in deterministic order to prevent overselling
            $aggregatedQuantities = [];
            foreach ($orderLines as $line) {
                $pId = (int) $line['product_id'];
                $aggregatedQuantities[$pId] = ($aggregatedQuantities[$pId] ?? 0) + (int) $line['quantity'];
            }
            $productIds = array_keys($aggregatedQuantities);
            sort($productIds);

            $lockedProducts = Product::whereIn('id', $productIds)
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($aggregatedQuantities as $pId => $totalRequestedQty) {
                $product = $lockedProducts->get($pId);
                if (!$product) {
                    throw new \Exception('Selected product was not found.');
                }

                // Block products without valid expiration info or inactive at order placement
                if (empty($product->expiration_date) || $product->status !== 'active') {
                    throw new \Exception("'{$product->product_name}' cannot be ordered because its expiration date information is missing or unverified.");
                }

                // Block expired products at order placement
                if ($product->expiration_date && \Carbon\Carbon::parse($product->expiration_date)->startOfDay()->lt(now()->startOfDay())) {
                    throw new \Exception("'{$product->product_name}' has expired and cannot be ordered.");
                }

                $available = InventoryService::getAvailableStock($product);
                if ($available < $totalRequestedQty) {
                    throw new \Exception(InventoryService::insufficientStockMessage($product, $available));
                }
            }

            // Unique Order Number resolution DB-YYYYMMDD-XXXX
            $today = Carbon::today()->format('Ymd');
            $ordersTodayCount = Order::whereDate('created_at', Carbon::today())->count();
            $orderNumber = 'DB-' . $today . '-' . str_pad($ordersTodayCount + 1, 4, '0', STR_PAD_LEFT);
            while (Order::where('order_number', $orderNumber)->exists()) {
                $ordersTodayCount++;
                $orderNumber = 'DB-' . $today . '-' . str_pad($ordersTodayCount + 1, 4, '0', STR_PAD_LEFT);
            }

            $deliveryFee = Order::calculateDeliveryFee((float) $subtotal, $request->order_type);
            $totalAmount = round($subtotal + $deliveryFee, 2);
            $paymentMethod = $request->input('payment_method', 'cod');
            $isOnlinePayment = $paymentMethod === 'online';
            $paymentChannel = $isOnlinePayment ? 'GCash QR' : null;
            $paymentLabel = $isOnlinePayment ? 'Online Payment (GCash QR)' : 'COD';

            if ($isOnlinePayment && $request->hasFile('payment_receipt')) {
                $uploadedReceiptPath = $request->file('payment_receipt')->store('order-receipts', 'public');
            }

            $order = Order::create([
                'order_number' => $orderNumber,
                'customer_id' => auth()->id(),
                'order_type' => $request->order_type,
                'payment_method' => $paymentMethod,
                'payment_status' => 'pending',
                'payment_channel' => $paymentChannel,
                'xendit_invoice_url' => $uploadedReceiptPath,
                'delivery_address' => ($request->order_type === 'Delivery') ? $request->delivery_address : null,
                'schedule_date' => $request->schedule_date,
                'schedule_time' => $request->schedule_time,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'total_amount' => $totalAmount,
                'order_status' => 'Confirmed',
            ]);

            $totalQuantityOrdered = 0;
            foreach ($orderLines as $line) {
                // Create Order Item
                $orderItem = OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['product_id'],
                    'quantity' => $line['quantity'],
                    'price' => $line['unit_price'],
                    'subtotal' => $line['subtotal'],
                ]);

                Product::saveOrderItemCustomization($orderItem->id, $line['milk_type'], $line['size']);

                // Deduct stock using FIFO logic (also enforces Available Stock under lockForUpdate)
                InventoryService::deductStock($line['product_id'], $line['quantity'], "Order checkout #{$orderNumber}");

                $totalQuantityOrdered += $line['quantity'];

                // Delete only checked-out cart items (direct checkout leaves cart untouched)
                if ($line['cart_item']) {
                    $line['cart_item']->delete();
                }
            }

            session()->forget(['active_cart_batch_id', 'direct_checkout_item']);

            // Record audit log
            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'ORDER_PLACED',
                'details' => "Order {$orderNumber} placed with {$totalQuantityOrdered} items (Total: ₱" . number_format($totalAmount, 2) . ", Mode: {$request->order_type}, Method: {$paymentLabel})",
                'ip_address' => $request->ip(),
            ]);

            // Create notification for customer
            AppNotification::create([
                'user_id' => auth()->id(),
                'title' => 'Order Already Confirmed',
                'message' => $isOnlinePayment
                    ? "Order {$orderNumber} is already confirmed. Your payment receipt has been submitted for admin verification."
                    : "Order Already Confirmed — Your order {$orderNumber} has been confirmed automatically.",
                'link' => route('customer.orders.show', $order->id),
                'is_read' => false,
            ]);

            // Create notification for admins
            $admins = User::where('role', 'admin')->get();
            foreach ($admins as $admin) {
                AppNotification::create([
                    'user_id' => $admin->id,
                    'title' => $isOnlinePayment ? 'Online Payment Receipt for Verification' : 'New Order Received',
                    'message' => $isOnlinePayment
                        ? "New order {$orderNumber} placed by " . auth()->user()->name . " (₱" . number_format($totalAmount, 2) . ") with an uploaded payment receipt. Please review and approve or reject."
                        : "New order {$orderNumber} placed by " . auth()->user()->name . " (₱" . number_format($totalAmount, 2) . " via {$paymentLabel}).",
                    'link' => route('admin.orders.show', $order->id),
                    'is_read' => false,
                ]);
            }

            // Create notification for active delivery fleet riders if this is a delivery order
            if ($request->order_type === 'Delivery' && !$isOnlinePayment) {
                $activeRiders = User::where('role', 'rider')->where('status', 'active')->get();
                foreach ($activeRiders as $rider) {
                    AppNotification::create([
                        'user_id' => $rider->id,
                        'title' => 'New Customer Delivery Order',
                        'message' => "New delivery order {$orderNumber} placed by " . auth()->user()->name . " to {$order->delivery_address} (₱" . number_format($totalAmount, 2) . ").",
                        'link' => route('rider.orders.show', $order->id),
                        'is_read' => false,
                    ]);
                }
            }

            DB::commit();

            $successMessage = $isOnlinePayment
                ? "Order #{$orderNumber} confirmed! Your payment receipt has been sent to the admin for verification."
                : "Order Already Confirmed! Order Number: {$orderNumber}";

            return redirect()->route('customer.orders.index')
                ->with('order_confirmed', $orderNumber)
                ->with('success', $successMessage);

        } catch (\Exception $e) {
            DB::rollBack();
            if ($uploadedReceiptPath && \Illuminate\Support\Facades\Storage::disk('public')->exists($uploadedReceiptPath)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($uploadedReceiptPath);
            }
            return redirect()->route($isDirectCheckout ? 'customer.catalog' : 'customer.cart.index')->with('error', $e->getMessage());
        }
    }
}
