<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\RiderCommissionService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SystemEnhancementsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $migrationFiles = glob(database_path('migrations/*.php'));
        sort($migrationFiles);

        foreach ($migrationFiles as $file) {
            $basename = basename($file);
            if ($basename === '2026_11_11_000001_create_rider_remittances_and_cash_ledger_tables.php') {
                if (!Schema::hasTable('rider_remittances')) {
                    Schema::create('rider_remittances', function (Blueprint $table) {
                        $table->id();
                        $table->string('reference_no')->unique();
                        $table->foreignId('rider_id')->constrained('users')->onDelete('cascade');
                        $table->foreignId('admin_id')->constrained('users')->onDelete('cascade');
                        $table->unsignedInteger('orders_count')->default(0);
                        $table->decimal('expected_amount', 10, 2)->default(0.00);
                        $table->decimal('actual_amount', 10, 2)->default(0.00);
                        $table->decimal('variance', 10, 2)->default(0.00);
                        $table->string('status', 30)->default('pending_verification');
                        $table->string('payment_method')->default('Cash');
                        $table->text('notes')->nullable();
                        $table->timestamp('verified_at')->nullable();
                        $table->timestamps();
                    });
                }
                if (!Schema::hasTable('remittance_orders')) {
                    Schema::create('remittance_orders', function (Blueprint $table) {
                        $table->id();
                        $table->foreignId('remittance_id')->constrained('rider_remittances')->onDelete('cascade');
                        $table->foreignId('order_id')->constrained('orders')->onDelete('cascade');
                        $table->decimal('amount', 10, 2)->default(0.00);
                        $table->timestamps();
                    });
                }
                if (!Schema::hasTable('cash_ledger_entries')) {
                    Schema::create('cash_ledger_entries', function (Blueprint $table) {
                        $table->id();
                        $table->date('ledger_date');
                        $table->foreignId('admin_id')->constrained('users')->onDelete('cascade');
                        $table->foreignId('rider_id')->nullable()->constrained('users')->onDelete('set null');
                        $table->string('rider_name');
                        $table->foreignId('remittance_id')->nullable()->constrained('rider_remittances')->onDelete('set null');
                        $table->unsignedBigInteger('reservation_id')->nullable();
                        $table->string('entry_type')->default('RIDER_REMITTANCE');
                        $table->decimal('amount_expected', 10, 2)->default(0.00);
                        $table->decimal('amount_remitted', 10, 2)->default(0.00);
                        $table->decimal('variance', 10, 2)->default(0.00);
                        $table->string('payment_method')->default('Cash');
                        $table->text('notes')->nullable();
                        $table->timestamp('recorded_at');
                        $table->timestamps();
                    });
                }
                Schema::table('orders', function (Blueprint $table) {
                    if (!Schema::hasColumn('orders', 'remittance_id')) {
                        $table->unsignedBigInteger('remittance_id')->nullable()->after('rider_id');
                    }
                    $table->string('order_status', 50)->default('Pending')->change();
                });
                continue;
            }

            Artisan::call('migrate', ['--path' => 'database/migrations/' . $basename, '--force' => true]);
        }
    }

    public function test_fixed_5_percent_rider_commission_includes_delivery_fee(): void
    {
        $rider = User::factory()->create(['name' => 'Ken Rider', 'role' => 'rider', 'status' => 'active']);
        $customer = User::factory()->create(['name' => 'Lorna Buyer', 'role' => 'customer', 'status' => 'active']);
        $category = Category::create(['category_name' => 'Milk', 'status' => 'active']);

        $product = Product::create([
            'category_id' => $category->id,
            'product_name' => 'Fresh Carabao Milk',
            'milk_type' => 'Carabao',
            'size' => 'Medium',
            'price' => 50.00,
            'stock' => 20,
            'expiration_date' => now()->addDays(27)->toDateString(),
            'status' => 'active',
        ]);

        // Product ₱300.00 + Delivery Fee ₱25.00 = ₱325.00 Total -> 5% Commission = ₱16.25
        $order = Order::create([
            'order_number' => 'DB-COMM-5PCT',
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'order_type' => 'Delivery',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'order_status' => 'Out for Delivery',
            'subtotal' => 300.00,
            'delivery_fee' => 25.00,
            'total_amount' => 325.00,
            'delivery_address' => 'Brgy. Central, Ubay',
            'schedule_date' => Carbon::now('Asia/Manila')->toDateString(),
            'schedule_time' => '09:00:00',
        ]);

        $delivery = Delivery::create([
            'order_id' => $order->id,
            'rider_id' => $rider->id,
            'delivery_status' => 'Out for Delivery',
        ]);

        $resp = $this->actingAs($rider)
            ->from(route('rider.dashboard'))
            ->post(route('rider.deliveries.updateStatus', $delivery->id), [
                'status' => 'Delivered',
            ]);

        // Automatically redirects to Rider Remittance page for amount collection & submission
        $resp->assertRedirect(route('rider.remittance', ['order_id' => $order->id]));
        $resp->assertSessionHas('success');

        $this->actingAs($rider)
            ->get(route('rider.remittance', ['order_id' => $order->id]))
            ->assertOk()
            ->assertSee('DB-COMM-5PCT')
            ->assertSee('+₱25.00 Commission');

        // Regular order (< ₱3,000) receives ₱25 flat commission; orders >= ₱3,000 (free delivery) receive ₱50 flat commission
        $summary = RiderCommissionService::getRiderDailySummary($rider->id);
        $this->assertEquals(325.00, $summary['delivered_amount']);
        $this->assertEquals(25.00, $summary['commission_amount']);

        $highValueCalc = RiderCommissionService::calculateOrderCommission(3000.00);
        $this->assertEquals(50.00, $highValueCalc['commission_amount']);
        $this->assertEquals(0.00, Order::calculateDeliveryFee(3000.00, 'Delivery'));
        $this->assertEquals(25.00, Order::calculateDeliveryFee(2999.00, 'Delivery'));
    }

    public function test_auto_expiration_by_shelf_life_and_real_time_stock_in_date(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 30, 0, 'Asia/Manila'));

        try {
            $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

            $specs = [
                ['category' => 'Yogurt', 'name' => 'Fresh Plain Yogurt', 'days' => 24],
                ['category' => 'Milk', 'name' => 'Pasteurized Fresh Milk', 'days' => 27],
                ['category' => 'Graham Bar', 'name' => 'Mango Graham Bar', 'days' => 30],
                ['category' => 'Ice Cream', 'name' => 'Carabao Cheese Ice Cream', 'days' => 30],
            ];

            // Verify inventory UI displays real-time auto clock & auto-calculated expiry notices (no manual stock-in date input)
            $uiResp = $this->actingAs($admin)->get(route('admin.inventory.index'));
            $uiResp->assertOk()
                ->assertSee('Stock-In Date &amp; Time (Auto-Recorded)', false)
                ->assertSee('Expiration Date (Auto-Calculated)', false)
                ->assertDontSee('name="stock_in_date"', false);

            foreach ($specs as $spec) {
                $cat = Category::create(['category_name' => $spec['category'], 'status' => 'active']);
                $prod = Product::create([
                    'category_id' => $cat->id,
                    'product_name' => $spec['name'],
                    'milk_type' => 'Cow',
                    'size' => 'Medium',
                    'price' => 50.00,
                    'stock' => 0,
                    'status' => 'active',
                ]);

                $this->actingAs($admin)->post(route('admin.inventory.adjust'), [
                    'product_id' => $prod->id,
                    'adjustment_type' => 'in',
                    'quantity' => 20,
                    'remarks' => 'Auto batch test',
                ])->assertRedirect(route('admin.inventory.index'))->assertSessionHasNoErrors();

                $batch = Inventory::where('product_id', $prod->id)->where('stock_in', 20)->firstOrFail();
                $expectedExpiry = Carbon::now('Asia/Manila')->addDays($spec['days'])->toDateString();

                $this->assertSame('2026-12-07', $batch->stock_in_date->toDateString());
                $this->assertSame('2026-12-07 15:30:00', $batch->created_at->timezone('Asia/Manila')->format('Y-m-d H:i:s'));
                $this->assertSame($expectedExpiry, $batch->expiration_date->toDateString());
                $this->assertSame($expectedExpiry, $prod->fresh()->expiration_date->toDateString());
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_dozen_cart_option_and_automatic_5_percent_bulk_discount_and_auto_order_confirmation(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0, 'Asia/Manila'));

        try {
            $customer = User::factory()->create(['role' => 'customer', 'status' => 'active', 'phone' => '09171234567']);
            $category = Category::create(['category_name' => 'Milk', 'status' => 'active']);
            $product = Product::create([
                'category_id' => $category->id,
                'product_name' => 'Fresh Carabao Milk',
                'milk_type' => 'Carabao',
                'size' => 'Medium',
                'price' => 50.00,
                'stock' => 0,
                'expiration_date' => now('Asia/Manila')->addDays(27)->toDateString(),
                'status' => 'active',
            ]);
            InventoryService::addStock($product->id, 50, now('Asia/Manila')->addDays(27)->toDateString(), 'Fresh intake');

            $cart = Cart::create(['customer_id' => $customer->id]);
            $cartItem = CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'quantity' => 11,
                'subtotal' => 550.00,
            ]);
            Product::saveCartItemCustomization($cartItem->id, 'Carabao', 'Medium');

            // 1. Shopping Cart renders the "1 Dozen (12 pcs)" option and regular total for 11 pcs
            $cartResp = $this->actingAs($customer)->get(route('customer.cart.index'));
            $cartResp->assertOk()
                ->assertSee('1 Dozen (12 pcs)')
                ->assertSee('₱550.00');

            // 2. Updating cart item to 12 pcs (1 Dozen) via AJAX automatically applies 5% bulk discount (₱600 - ₱30 = ₱570.00)
            $ajaxUpdate = $this->actingAs($customer)
                ->postJson(route('customer.cart.update', $cartItem->id), ['quantity' => 12]);

            $ajaxUpdate->assertOk()
                ->assertJson([
                    'success' => true,
                    'quantity' => 12,
                    'raw_subtotal' => 600.0,
                    'discount_amount' => 30.0,
                    'has_bulk_discount' => true,
                    'subtotal_raw' => 570.0,
                ]);
            $this->assertEquals(570.00, (float) $cartItem->fresh()->subtotal);

            // 3. Checkout displays Original Total, Total Discount (1 dozen), and Final Amount Payable (₱570 + ₱25 fee = ₱595.00)
            $checkoutResp = $this->actingAs($customer)->get(route('customer.checkout.index', ['items' => $cartItem->id]));
            if ($checkoutResp->isRedirect()) {
                $this->fail('Unexpected redirect from checkout: ' . $checkoutResp->headers->get('Location') . ' | error=' . session('error') . ' | warning=' . session('warning'));
            }
            $checkoutResp->assertOk()
                ->assertSee('Original Total')
                ->assertSee('Total Discount (1 dozen)')
                ->assertSee('-₱30.00')
                ->assertSee('Place Order (COD) — ₱595.00');

            // 4. Placing order with sufficient available stock automatically sets status to Confirmed and displays "Order Already Confirmed" notification box with checkmark
            $scheduleDate = Carbon::now('Asia/Manila')->addDay()->toDateString();
            $placeResp = $this->actingAs($customer)
                ->followingRedirects()
                ->post(route('customer.checkout.placeOrder'), [
                    'order_type' => 'Delivery',
                    'delivery_address' => 'Brgy. Poblacion, Trinidad, Bohol',
                    'schedule_date' => $scheduleDate,
                    'schedule_time' => '08:00:00',
                    'payment_method' => 'cod',
                    'item_ids' => [$cartItem->id],
                ]);

            $placeResp->assertOk()
                ->assertSee('Order Confirmed.')
                ->assertSee('Order Already Confirmed')
                ->assertSee('bi-check-circle-fill', false);

            $order = Order::latest('id')->firstOrFail();
            $this->assertSame('Confirmed', $order->order_status);
            $this->assertEquals(570.00, (float) $order->subtotal);
            $this->assertEquals(25.00, (float) $order->delivery_fee);
            $this->assertEquals(595.00, (float) $order->total_amount);

            // Customer Orders index displays Confirmed status badge
            $this->actingAs($customer)->get(route('customer.orders.index'))
                ->assertOk()
                ->assertSee('Confirmed');

            // Customer Order Details shows emerald "Order Already Confirmed" notification box with checkmark icon & bulk discount
            $this->actingAs($customer)->get(route('customer.orders.show', $order->id))
                ->assertOk()
                ->assertSee('Order Already Confirmed')
                ->assertSee('bi-check-circle-fill', false)
                ->assertSee('5% Bulk Discount');

            // Insufficient stock blocks auto-confirmation cleanly
            $insufficientCart = CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'quantity' => 45, // only 38 left after 12 ordered
                'subtotal' => 2137.50,
            ]);
            Product::saveCartItemCustomization($insufficientCart->id, 'Carabao', 'Medium');

            $failedPlace = $this->actingAs($customer)->post(route('customer.checkout.placeOrder'), [
                'order_type' => 'Pickup',
                'schedule_date' => $scheduleDate,
                'schedule_time' => '08:00:00',
                'payment_method' => 'cod',
                'item_ids' => [$insufficientCart->id],
            ]);
            $failedPlace->assertRedirect();
            $failedPlace->assertSessionHas('error');
            $this->assertSame(1, Order::count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_tiered_dozen_discounts_and_rider_assignment_and_arrived_at_destination_sync(): void
    {
        // Verify tiered dozen pricing: 12 pcs = 5%, 24 pcs = 10%, 36 pcs = 15%
        $p12 = Order::calculateLinePricing(100.00, 12);
        $this->assertSame(1, $p12['dozens']);
        $this->assertSame(5, $p12['discount_percentage']);
        $this->assertEquals(60.00, $p12['discount_amount']);
        $this->assertEquals(1140.00, $p12['subtotal']);

        $p24 = Order::calculateLinePricing(100.00, 24);
        $this->assertSame(2, $p24['dozens']);
        $this->assertSame(10, $p24['discount_percentage']);
        $this->assertEquals(240.00, $p24['discount_amount']);
        $this->assertEquals(2160.00, $p24['subtotal']);

        $p36 = Order::calculateLinePricing(100.00, 36);
        $this->assertSame(3, $p36['dozens']);
        $this->assertSame(15, $p36['discount_percentage']);
        $this->assertEquals(540.00, $p36['discount_amount']);
        $this->assertEquals(3060.00, $p36['subtotal']);

        // Verify assigning rider automatically sets "Out for Delivery", and "Arrived at Destination" updates status & notifies both customer and admin
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $rider = User::factory()->create(['name' => 'Rico Rider', 'role' => 'rider', 'status' => 'active', 'phone' => '09170002222']);
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active']);

        $order = Order::create([
            'order_number' => 'DB-ARRIVE-01',
            'customer_id' => $customer->id,
            'order_type' => 'Delivery',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'order_status' => 'Confirmed',
            'subtotal' => 300.00,
            'delivery_fee' => 25.00,
            'total_amount' => 325.00,
            'delivery_address' => 'Brgy. Central, Ubay',
            'schedule_date' => now('Asia/Manila')->toDateString(),
            'schedule_time' => '09:00:00',
        ]);

        // 1. Admin assigns rider -> order status automatically updates to Out for Delivery
        $this->actingAs($admin)
            ->post(route('admin.orders.assignRider', $order->id), ['rider_id' => $rider->id])
            ->assertRedirect();

        $this->assertSame('Out for Delivery', $order->fresh()->order_status);
        $delivery = Delivery::where('order_id', $order->id)->firstOrFail();

        // 2. Rider clicks "Arrived at Destination" -> updates status to "Arrived at Destination" & notifies BOTH customer and admin
        $this->actingAs($rider)
            ->post(route('rider.deliveries.markArrived', $delivery->id))
            ->assertRedirect();

        $this->assertSame('Arrived at Destination', $order->fresh()->order_status);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'title' => 'Rider Arrived at Destination',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'title' => 'Rider Arrived at Destination',
        ]);
    }

    public function test_surigao_city_delivery_areas_management_and_auto_commission_on_remittance(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $rider = User::factory()->create(['name' => 'Jay Rider', 'role' => 'rider', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active', 'phone' => '09171234567']);

        // 1. Admin adds & updates Surigao City Barangays and Streets/Puroks
        $this->actingAs($admin)->post(route('admin.settings.deliveryAreas.save'), [
            'barangay' => 'Espina',
            'streets' => "Purok 4, Purok 8, Purok 10",
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('admin.settings.deliveryAreas.save'), [
            'barangay' => 'Navalca',
            'streets' => "Purok 1, Purok 2",
        ])->assertRedirect();

        $areas = \App\Services\SettingService::getSurigaoDeliveryAreas();
        $this->assertArrayHasKey('Espina', $areas);
        $this->assertSame(['Purok 4', 'Purok 8', 'Purok 10'], $areas['Espina']);
        $this->assertSame(['Purok 1', 'Purok 2'], $areas['Navalca']);

        // Admin Locations Management page renders configured Surigao City areas
        $this->actingAs($admin)->get(route('admin.locations.index'))
            ->assertOk()
            ->assertSee('Surigao City Delivery Locations')
            ->assertSee('Brgy. Espina')
            ->assertSee('Brgy. Navalca')
            ->assertSee('Purok 4');

        // Customer checkout automatically renders Surigao City Barangay & Street/Purok dropdowns
        $category = Category::create(['category_name' => 'Milk', 'status' => 'active']);
        $product = Product::create([
            'category_id' => $category->id,
            'product_name' => 'Fresh Carabao Milk',
            'milk_type' => 'Carabao',
            'size' => 'Medium',
            'price' => 50.00,
            'stock' => 0,
            'expiration_date' => now('Asia/Manila')->addDays(27)->toDateString(),
            'status' => 'active',
        ]);
        InventoryService::addStock($product->id, 20, now('Asia/Manila')->addDays(27)->toDateString(), 'Fresh');

        $cart = Cart::create(['customer_id' => $customer->id]);
        $cartItem = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 7,
            'subtotal' => 350.00,
        ]);
        Product::saveCartItemCustomization($cartItem->id, 'Carabao', 'Medium');

        $this->actingAs($customer)->get(route('customer.checkout.index', ['items' => $cartItem->id]))
            ->assertOk()
            ->assertSee('Surigao City Only')
            ->assertSee('Brgy. Espina')
            ->assertSee('Brgy. Navalca')
            ->assertSee('Purok 4');

        // Rejects non-Surigao City delivery addresses when Surigao City areas are active
        $scheduleDate = now('Asia/Manila')->addDay()->toDateString();
        $this->actingAs($customer)->post(route('customer.checkout.placeOrder'), [
            'order_type' => 'Delivery',
            'delivery_address' => 'Brgy. Mabolo, Cebu City',
            'schedule_date' => $scheduleDate,
            'schedule_time' => '08:00:00',
            'payment_method' => 'cod',
            'item_ids' => [$cartItem->id],
        ])->assertSessionHasErrors('delivery_address');

        // Placing order with Barangay + Street/Purok composes Surigao City address cleanly
        $this->actingAs($customer)->post(route('customer.checkout.placeOrder'), [
            'order_type' => 'Delivery',
            'delivery_barangay' => 'Espina',
            'delivery_street' => 'Purok 8',
            'schedule_date' => $scheduleDate,
            'schedule_time' => '08:00:00',
            'payment_method' => 'cod',
            'item_ids' => [$cartItem->id],
        ])->assertRedirect(route('customer.orders.index'));

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('Purok 8, Brgy. Espina, Surigao City', $order->delivery_address);

        // 2. Rider marks delivered order as remitted -> automatically confirmed & ₱25 regular commission credited without admin verification
        $order->update(['rider_id' => $rider->id, 'order_status' => 'Delivered']);
        Delivery::create([
            'order_id' => $order->id,
            'rider_id' => $rider->id,
            'delivery_status' => 'Delivered',
            'delivered_at' => now('Asia/Manila'),
        ]);
        $this->actingAs($rider)
            ->from(route('rider.remittance', ['order_id' => $order->id]))
            ->post(route('rider.remittances.store'), [
                'order_ids' => [$order->id],
                'actual_amount' => 375.00,
                'payment_method' => 'Cash',
            ])->assertRedirect(route('rider.dashboard'));

        $remittance = \App\Models\RiderRemittance::latest('id')->firstOrFail();
        $this->assertSame('confirmed', $remittance->status);
        $this->assertNotNull($remittance->verified_at);
        $this->assertSame('Paid & Remitted', $order->fresh()->order_status);
        $this->assertSame('paid', $order->fresh()->payment_status);

        // Regular order (< ₱3,000) receives ₱25.00 commission automatically
        $summary = RiderCommissionService::getRiderDailySummary($rider->id);
        $this->assertEquals(25.00, $summary['commission_amount']);

        // Admin sees updated remittance status notification
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'title' => 'Rider Remittance Completed',
        ]);
    }

    public function test_custom_batch_number_preserves_exact_user_input_and_admin_order_count_updates_live(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active', 'phone' => '09171234567']);
        $category = Category::create(['category_name' => 'Graham Bar', 'status' => 'active']);

        $product = Product::create([
            'category_id' => $category->id,
            'product_name' => "Cookies & Cream Graham Bar",
            'milk_type' => 'Cow',
            'size' => 'Medium',
            'price' => 50.00,
            'stock' => 0,
            'expiration_date' => now('Asia/Manila')->addDays(30)->toDateString(),
            'status' => 'active',
        ]);

        // 1. Inventory page leaves Batch Number input blank by default so exact text is entered cleanly
        $this->actingAs($admin)->get(route('admin.inventory.index'))
            ->assertOk()
            ->assertSee('Saved exactly as entered. Auto-generated only if left blank.');

        // Admin enters exact custom batch number "Batch 2" -> stored verbatim without modifying format or appending digits
        $this->actingAs($admin)->post(route('admin.inventory.adjust'), [
            'product_id' => $product->id,
            'adjustment_type' => 'in',
            'quantity' => 20,
            'batch_number' => 'Batch 2',
            'remarks' => 'New intake',
        ])->assertRedirect(route('admin.inventory.index'))->assertSessionHasNoErrors();

        $batch = Inventory::where('product_id', $product->id)->latest('id')->firstOrFail();
        $this->assertSame('Batch 2', $batch->batch_number);
        $this->assertSame('Batch 2', $batch->displayBatchNumber());

        $this->actingAs($admin)->get(route('admin.inventory.index'))
            ->assertOk()
            ->assertSee('Batch 2')
            ->assertDontSee('BATCH-' . str_pad((string) $batch->id, 4, '0', STR_PAD_LEFT));

        // Duplicate check matches case-insensitively without mutating existing batch
        $this->actingAs($admin)->post(route('admin.inventory.adjust'), [
            'product_id' => $product->id,
            'adjustment_type' => 'in',
            'quantity' => 5,
            'batch_number' => 'batch 2',
            'remarks' => 'Duplicate attempt',
        ])->assertSessionHasErrors('batch_number');

        // 2. Seed 5 existing customer orders (e.g. Pending), then customer places a 6th order (auto-Confirmed)
        for ($i = 1; $i <= 5; $i++) {
            Order::create([
                'order_number' => "DB-INIT-00{$i}",
                'customer_id' => $customer->id,
                'order_type' => 'Pickup',
                'payment_method' => 'cod',
                'payment_status' => 'pending',
                'order_status' => 'Pending',
                'subtotal' => 100.00,
                'delivery_fee' => 0.00,
                'total_amount' => 100.00,
                'schedule_date' => now('Asia/Manila')->addDay()->toDateString(),
                'schedule_time' => '08:00:00',
            ]);
        }

        // Admin sidebar and live-status both report 5 before the 6th order
        $this->actingAs($admin)->getJson(route('admin.orders.liveStatus'))
            ->assertOk()
            ->assertJsonPath('counts.total', 5)
            ->assertJsonPath('counts.active_queue', 5);

        // Customer places a 6th order with sufficient stock (auto-confirmed)
        $cart = Cart::create(['customer_id' => $customer->id]);
        $item = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'subtotal' => 100.00,
        ]);
        Product::saveCartItemCustomization($item->id, 'Cow', 'Medium');

        $placeResp = $this->actingAs($customer)->post(route('customer.checkout.placeOrder'), [
            'order_type' => 'Pickup',
            'schedule_date' => now('Asia/Manila')->addDay()->toDateString(),
            'schedule_time' => '08:00:00',
            'payment_method' => 'cod',
            'item_ids' => [$item->id],
        ]);
        if ($placeResp->getTargetUrl() !== route('customer.orders.index')) {
            $this->fail('Redirected to ' . $placeResp->getTargetUrl() . ' | error=' . session('error') . ' | warning=' . session('warning'));
        }
        $placeResp->assertRedirect(route('customer.orders.index'));

        // Live-status & Admin Dashboard/Sidebar immediately reflect 6 without requiring manual page refresh to compute counts
        $this->actingAs($admin)->getJson(route('admin.orders.liveStatus'))
            ->assertOk()
            ->assertJsonPath('counts.total', 6)
            ->assertJsonPath('counts.pending', 6)
            ->assertJsonPath('counts.active_queue', 6);

        $this->actingAs($admin)->get(route('admin.deliveries.index'))
            ->assertOk()
            ->assertSee('id="sidebarOrdersBadgeFull"', false)
            ->assertSee('Orders (6 active)');

        // Clicking Pending on Admin Orders displays ALL 6 orders (both Pending and auto-Confirmed) without missing any
        $latestOrder = Order::latest('id')->firstOrFail();
        $pendingListResp = $this->actingAs($admin)->get(route('admin.orders.index', ['status' => 'Pending']))
            ->assertOk();
        for ($i = 1; $i <= 5; $i++) {
            $pendingListResp->assertSee("DB-INIT-00{$i}");
        }
        $pendingListResp->assertSee($latestOrder->order_number);
    }
}
