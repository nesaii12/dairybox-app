<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MinimumOrderRequirementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $migrationFiles = glob(database_path('migrations/*.php'));
        sort($migrationFiles);

        foreach ($migrationFiles as $file) {
            $basename = basename($file);
            if ($basename === '2026_11_11_000001_create_rider_remittances_and_cash_ledger_tables.php') {
                if (!Schema::hasColumn('orders', 'remittance_id')) {
                    Schema::table('orders', function (Blueprint $table) {
                        $table->unsignedBigInteger('remittance_id')->nullable()->after('rider_id');
                    });
                }
                continue;
            }

            Artisan::call('migrate', ['--path' => 'database/migrations/' . $basename, '--force' => true]);
        }
    }

    private function createCustomerAndProduct(float $price = 100.00): array
    {
        $customer = User::factory()->create([
            'role' => 'customer',
            'status' => 'active',
            'phone' => '09123456789',
        ]);

        $category = Category::create([
            'category_name' => 'Dairy Products',
            'status' => 'active',
        ]);

        $product = Product::create([
            'product_name' => 'Fresh Yogurt',
            'category_id' => $category->id,
            'price' => $price,
            'milk_type' => 'Carabao',
            'size' => 'Medium',
            'available_sizes' => ['Small', 'Medium', 'Large'],
            'available_milk_types' => ['Cow', 'Carabao'],
            'shelf_life_days' => 14,
            'expiration_date' => now()->addDays(10)->toDateString(),
            'status' => 'active',
        ]);

        InventoryService::addStock(
            $product->id,
            50,
            now()->addDays(10)->toDateString(),
            'Initial Test Stock',
            now()->subDay()->toDateString()
        );

        $cart = Cart::create(['customer_id' => $customer->id]);

        return compact('customer', 'product', 'cart');
    }

    public function test_catalog_and_product_pages_show_add_to_cart_and_place_order_options(): void
    {
        $data = $this->createCustomerAndProduct(50.00);

        $catalogResponse = $this->actingAs($data['customer'])
            ->get(route('customer.catalog'));

        $catalogResponse->assertStatus(200);
        $catalogResponse->assertSee('Add to Cart');
        $catalogResponse->assertSee('Place Order');
        $catalogResponse->assertSee(route('customer.checkout.buyNow', $data['product']->id), false);

        $detailResponse = $this->actingAs($data['customer'])
            ->get(route('customer.product', $data['product']->id));

        $detailResponse->assertStatus(200);
        $detailResponse->assertSee('Add to Cart');
        $detailResponse->assertSee('Place Order');
    }

    public function test_immediate_place_order_allows_pickup_below_300_without_modifying_cart(): void
    {
        $data = $this->createCustomerAndProduct(50.00);

        // Pre-populate cart with another item to prove immediate Place Order does not touch cart
        $existingCartItem = CartItem::create([
            'cart_id' => $data['cart']->id,
            'product_id' => $data['product']->id,
            'quantity' => 2,
            'subtotal' => 100.00,
        ]);

        // Click "Place Order" for 1 unit (₱50.00 < ₱300.00)
        $buyNowResponse = $this->actingAs($data['customer'])
            ->post(route('customer.checkout.buyNow', $data['product']->id), [
                'quantity' => 1,
                'milk_type' => 'Carabao',
                'size' => 'Medium',
            ]);

        $buyNowResponse->assertRedirect(route('customer.checkout.index', ['direct' => 1]));

        // Checkout page opens with Delivery automatically disabled and Pick-up selected
        $checkoutResponse = $this->actingAs($data['customer'])
            ->get(route('customer.checkout.index', ['direct' => 1]));

        $checkoutResponse->assertStatus(200);
        $checkoutResponse->assertSee('Store Pick-up');
        $checkoutResponse->assertSee('Home Delivery');
        $checkoutResponse->assertSee('₱0.00 (Free)');
        $checkoutResponse->assertSee('Place Order (COD) — ₱35.00');
        $this->assertMatchesRegularExpression('/id="order_type_delivery"[^>]*\sdisabled(?=[\s>])/s', $checkoutResponse->getContent());
        $this->assertMatchesRegularExpression('/id="order_type_pickup"[^>]*\schecked(?=[\s>])/s', $checkoutResponse->getContent());
        $this->assertDoesNotMatchRegularExpression('/id="submit-order-btn"[^>]*\sdisabled(?=[\s>])/s', $checkoutResponse->getContent());

        // Submit direct Pick-up order for ₱35.00 (Fresh Yogurt Medium)
        $scheduleDate = Carbon::now('Asia/Manila')->addDay()->format('Y-m-d');
        $placeResponse = $this->actingAs($data['customer'])
            ->post(route('customer.checkout.placeOrder'), [
                'direct_checkout' => 1,
                'direct_product_id' => $data['product']->id,
                'direct_quantity' => 1,
                'direct_milk_type' => 'Carabao',
                'direct_size' => 'Medium',
                'order_type' => 'Pickup',
                'schedule_date' => $scheduleDate,
                'schedule_time' => '08:00:00',
                'payment_method' => 'cod',
            ]);

        $placeResponse->assertRedirect(route('customer.orders.index'));
        $placeResponse->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'customer_id' => $data['customer']->id,
            'order_type' => 'Pickup',
            'subtotal' => 35.00,
            'delivery_fee' => 0.00,
            'total_amount' => 35.00,
        ]);

        // Original cart item remains untouched
        $this->assertDatabaseHas('cart_items', ['id' => $existingCartItem->id]);
        $this->assertEquals(49, $data['product']->fresh()->available_stock);
    }

    public function test_cart_allows_checkout_below_300_for_pickup_and_shows_delivery_hint(): void
    {
        $data = $this->createCustomerAndProduct(25.00);

        CartItem::create([
            'cart_id' => $data['cart']->id,
            'product_id' => $data['product']->id,
            'quantity' => 4,
            'subtotal' => 100.00,
        ]);

        $response = $this->actingAs($data['customer'])
            ->get(route('customer.cart.index'));

        $response->assertStatus(200);
        $response->assertSee('Eligible for free Store Pick-up. Add ₱200.00 more to also unlock Delivery (₱25.00 fee).');
        $response->assertSee('Proceed to Checkout (');
        $this->assertDoesNotMatchRegularExpression('/id="checkoutSelectedBtn"[^>]*\sdisabled(?=[\s>])/s', $response->getContent());
    }

    public function test_delivery_is_rejected_below_300_while_pickup_succeeds_at_any_amount(): void
    {
        $data = $this->createCustomerAndProduct(275.00);

        $item = CartItem::create([
            'cart_id' => $data['cart']->id,
            'product_id' => $data['product']->id,
            'quantity' => 1,
            'subtotal' => 275.00,
        ]);

        $scheduleDate = Carbon::now('Asia/Manila')->addDay()->format('Y-m-d');

        // Delivery attempt with ₱275 subtotal is rejected even though +₱25 fee would equal ₱300
        $deliveryResponse = $this->actingAs($data['customer'])
            ->from(route('customer.checkout.index', ['items' => $item->id]))
            ->post(route('customer.checkout.placeOrder'), [
                'order_type' => 'Delivery',
                'delivery_address' => '123 Main St, Barangay Centro, City',
                'schedule_date' => $scheduleDate,
                'schedule_time' => '08:00:00',
                'payment_method' => 'cod',
                'item_ids' => [$item->id],
            ]);

        $deliveryResponse->assertSessionHasErrors(['order_type', 'subtotal']);
        $this->assertEquals(0, Order::count());

        // Pick-up attempt with ₱275 subtotal succeeds with ₱0.00 fee
        $pickupResponse = $this->actingAs($data['customer'])
            ->post(route('customer.checkout.placeOrder'), [
                'order_type' => 'Pickup',
                'schedule_date' => $scheduleDate,
                'schedule_time' => '08:00:00',
                'payment_method' => 'cod',
                'item_ids' => [$item->id],
            ]);

        $pickupResponse->assertRedirect(route('customer.orders.index'));
        $pickupResponse->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'customer_id' => $data['customer']->id,
            'order_type' => 'Pickup',
            'subtotal' => 275.00,
            'delivery_fee' => 0.00,
            'total_amount' => 275.00,
        ]);
    }

    public function test_delivery_is_enabled_at_300_minimum_with_flat_25_delivery_fee(): void
    {
        $data = $this->createCustomerAndProduct(100.00);

        $item = CartItem::create([
            'cart_id' => $data['cart']->id,
            'product_id' => $data['product']->id,
            'quantity' => 3,
            'subtotal' => 300.00,
        ]);

        $previewResponse = $this->actingAs($data['customer'])
            ->get(route('customer.checkout.index', ['items' => $item->id]));

        $previewResponse->assertStatus(200);
        $previewResponse->assertSee('₱25.00 delivery fee');
        $previewResponse->assertSee('Place Order (COD) — ₱325.00');
        $this->assertDoesNotMatchRegularExpression('/id="order_type_delivery"[^>]*\sdisabled(?=[\s>])/s', $previewResponse->getContent());
        $this->assertDoesNotMatchRegularExpression('/id="submit-order-btn"[^>]*\sdisabled(?=[\s>])/s', $previewResponse->getContent());

        $scheduleDate = Carbon::now('Asia/Manila')->addDay()->format('Y-m-d');

        $placeResponse = $this->actingAs($data['customer'])
            ->post(route('customer.checkout.placeOrder'), [
                'order_type' => 'Delivery',
                'delivery_address' => '123 Main St, Barangay Centro, City',
                'schedule_date' => $scheduleDate,
                'schedule_time' => '08:00:00',
                'payment_method' => 'cod',
                'item_ids' => [$item->id],
            ]);

        $placeResponse->assertRedirect(route('customer.orders.index'));
        $placeResponse->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'customer_id' => $data['customer']->id,
            'subtotal' => 300.00,
            'delivery_fee' => 25.00,
            'total_amount' => 325.00,
            'order_type' => 'Delivery',
            'payment_method' => 'cod',
        ]);

        // Verify flat ₱25 delivery fee applies consistently across delivery totals >= ₱300
        $this->assertEquals(25.00, Order::calculateDeliveryFee(1200.00, 'Delivery'));
        $this->assertEquals(0.00, Order::calculateDeliveryFee(1200.00, 'Pickup'));
    }

    public function test_cart_supports_select_all_and_bulk_deletion_including_out_of_stock_items(): void
    {
        $data = $this->createCustomerAndProduct(50.00);

        $outOfStockProduct = Product::create([
            'product_name' => 'Out of Stock Strawberry Milk',
            'category_id' => $data['product']->category_id,
            'price' => 50.00,
            'milk_type' => 'Cow',
            'size' => 'Medium',
            'available_sizes' => ['Medium'],
            'available_milk_types' => ['Cow'],
            'shelf_life_days' => 10,
            'expiration_date' => now()->addDays(5)->toDateString(),
            'stock' => 0,
            'status' => 'active',
        ]);

        $inStockItem = CartItem::create([
            'cart_id' => $data['cart']->id,
            'product_id' => $data['product']->id,
            'quantity' => 2,
            'subtotal' => 100.00,
        ]);

        $outOfStockItem = CartItem::create([
            'cart_id' => $data['cart']->id,
            'product_id' => $outOfStockProduct->id,
            'quantity' => 1,
            'subtotal' => 50.00,
        ]);

        // Another user's cart item must never be deletable by this customer
        $otherUser = User::factory()->create(['role' => 'customer', 'status' => 'active']);
        $otherCart = Cart::create(['customer_id' => $otherUser->id]);
        $otherItem = CartItem::create([
            'cart_id' => $otherCart->id,
            'product_id' => $data['product']->id,
            'quantity' => 1,
            'subtotal' => 50.00,
        ]);

        // Verify cart UI shows Select All, Delete Selected, and keeps out-of-stock checkbox enabled
        $cartResponse = $this->actingAs($data['customer'])->get(route('customer.cart.index'));
        $cartResponse->assertStatus(200);
        $cartResponse->assertSee('Select All');
        $cartResponse->assertSee('id="topDeleteSelectedBtn"', false);
        $cartResponse->assertSee('id="bottomDeleteSelectedBtn"', false);
        $cartResponse->assertSee(route('customer.cart.removeSelected'), false);
        $this->assertDoesNotMatchRegularExpression('/value="' . $outOfStockItem->id . '"[^>]*\sdisabled(?=[\s>])/s', $cartResponse->getContent());

        // Bulk delete both own items (+ attempt including another user's item ID)
        $deleteResponse = $this->actingAs($data['customer'])
            ->post(route('customer.cart.removeSelected'), [
                'item_ids' => [$inStockItem->id, $outOfStockItem->id, $otherItem->id],
            ]);

        $deleteResponse->assertRedirect(route('customer.cart.index'));
        $deleteResponse->assertSessionHas('success', 'Removed 2 items from your cart.');

        $this->assertDatabaseMissing('cart_items', ['id' => $inStockItem->id]);
        $this->assertDatabaseMissing('cart_items', ['id' => $outOfStockItem->id]);
        $this->assertDatabaseHas('cart_items', ['id' => $otherItem->id]);
    }
}
