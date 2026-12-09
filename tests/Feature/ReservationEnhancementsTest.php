<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\User;
use App\Services\InventoryService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReservationEnhancementsTest extends TestCase
{
    protected User $admin;
    protected Product $freshMilk;
    protected Product $chocoMilk;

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

        if (config('database.default') === 'sqlite') {
            Schema::dropIfExists('orders');
            Schema::create('orders', function (Blueprint $table) {
                $table->id();
                $table->string('order_number')->unique();
                $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('rider_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedBigInteger('remittance_id')->nullable();
                $table->string('order_type', 50)->default('Pickup');
                $table->string('payment_method', 50)->default('cod');
                $table->string('payment_status', 50)->default('pending');
                $table->string('payment_channel')->nullable();
                $table->string('xendit_invoice_id')->nullable();
                $table->string('xendit_invoice_url')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->string('delivery_address')->nullable();
                $table->date('schedule_date');
                $table->time('schedule_time')->nullable();
                $table->decimal('subtotal', 10, 2);
                $table->decimal('delivery_fee', 10, 2)->default(0.00);
                $table->decimal('total_amount', 10, 2);
                $table->decimal('down_payment_paid', 10, 2)->default(0.00);
                $table->decimal('pending_balance', 10, 2)->nullable();
                $table->string('order_status', 50)->default('Pending');
                $table->boolean('cancelled_after_arrival')->default(false);
                $table->string('cancellation_reason')->nullable();
                $table->timestamps();
            });
        }

        $this->admin = User::create([
            'name' => 'Admin DairyBox',
            'email' => 'admin@dairybox.test',
            'password' => bcrypt('Password123!'),
            'role' => 'admin',
            'status' => 'active',
        ]);

        $category = Category::create(['category_name' => 'Fresh Milk']);

        $this->freshMilk = Product::create([
            'category_id' => $category->id,
            'product_name' => 'Fresh Milk',
            'description' => 'Farm-fresh milk',
            'milk_type' => 'Cow',
            'size' => 'Medium',
            'price' => 50.00,
            'stock' => 0,
            'reserved_stock' => 0,
            'manufacturing_date' => '2026-12-01',
            'expiration_date' => '2026-12-20',
            'status' => 'active',
        ]);

        $this->chocoMilk = Product::create([
            'category_id' => $category->id,
            'product_name' => 'Choco Milk',
            'description' => 'Rich chocolate milk',
            'milk_type' => 'Carabao',
            'size' => 'Medium',
            'price' => 60.00,
            'stock' => 0,
            'reserved_stock' => 0,
            'manufacturing_date' => '2026-12-01',
            'expiration_date' => '2026-12-20',
            'status' => 'active',
        ]);

        InventoryService::addStock($this->freshMilk->id, 40, '2026-12-20', 'Batch A', '2026-12-01');
        InventoryService::addStock($this->chocoMilk->id, 30, '2026-12-20', 'Batch B', '2026-12-01');
    }

    public function test_create_view_shows_clean_product_list_multi_product_button_and_50_percent_payment_summary(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00', 'Asia/Manila'));

        try {
            $response = $this->actingAs($this->admin)->get(route('admin.reservations.create'));
            $response->assertStatus(200)
                ->assertSee('2. Choose Product')
                ->assertSee('Add Product')
                ->assertSee('Store Hours: 8:00 AM – 5:00 PM')
                ->assertSee('Downpayment (50% Required)')
                ->assertSee('Remaining Balance')
                ->assertSee('Payable upon completion')
                ->assertDontSee('Reservable:')
                ->assertDontSee('Phys:');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_multi_product_reservation_allocates_completes_and_displays_all_items_with_50_percent_downpayment(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 09:00:00', 'Asia/Manila'));

        try {
            // 10x Fresh Milk (₱500) + 8x Choco Milk (₱480) = 18 pcs, Total = ₱980.00, 50% Downpayment = ₱490.00
            $response = $this->actingAs($this->admin)->post(route('admin.reservations.store'), [
                'customer_name' => 'Maria Santos',
                'contact_number' => '09171234567',
                'items' => [
                    [
                        'product_id' => $this->freshMilk->id,
                        'size' => 'Medium',
                        'quantity' => 10,
                        'unit_price' => 50.00,
                    ],
                    [
                        'product_id' => $this->chocoMilk->id,
                        'size' => 'Medium',
                        'quantity' => 8,
                        'unit_price' => 60.00,
                    ],
                ],
                'reservation_date' => '2026-12-02',
                'pickup_date' => '2026-12-03',
                'pickup_time' => '10:00',
                'down_payment' => 490.00,
                'payment_status' => 'Partially Paid',
                'status' => 'Confirmed',
                'notes' => 'Birthday pickup',
            ]);

            $reservation = Reservation::latest('id')->firstOrFail();
            $response->assertRedirect(route('admin.reservations.show', $reservation->id));

            // Verify totals & 50% / 50% split
            $this->assertEquals(18, $reservation->quantity);
            $this->assertEquals(18, $reservation->allocated_quantity);
            $this->assertEquals(980.00, (float) $reservation->total_amount);
            $this->assertEquals(490.00, (float) $reservation->down_payment);
            $this->assertEquals(490.00, (float) $reservation->remaining_balance);
            $this->assertEquals('10:00', $reservation->pickup_time);
            $this->assertEquals('Birthday pickup', $reservation->display_notes);
            $this->assertCount(2, $reservation->lineItems());

            // Both products allocated in Reserved Stock
            $this->assertEquals(10, $this->freshMilk->fresh()->reserved_stock);
            $this->assertEquals(8, $this->chocoMilk->fresh()->reserved_stock);

            // Show page renders both products, schedule time, and clean notes without metadata leak
            $this->actingAs($this->admin)
                ->get(route('admin.reservations.show', $reservation->id))
                ->assertStatus(200)
                ->assertSee('Fresh Milk')
                ->assertSee('Choco Milk')
                ->assertSee('10:00 AM')
                ->assertSee('₱980.00')
                ->assertSee('₱490.00')
                ->assertSee('Birthday pickup')
                ->assertDontSee('RES_META');

            // Complete reservation -> releases reserved stock & deducts physical stock for BOTH products
            $this->actingAs($this->admin)
                ->post(route('admin.reservations.complete', $reservation->id))
                ->assertSessionHas('success');

            $this->freshMilk->refresh();
            $this->chocoMilk->refresh();
            $this->assertEquals(30, $this->freshMilk->stock);
            $this->assertEquals(0, $this->freshMilk->reserved_stock);
            $this->assertEquals(22, $this->chocoMilk->stock);
            $this->assertEquals(0, $this->chocoMilk->reserved_stock);

            $order = Order::with('orderItems')->firstOrFail();
            $this->assertCount(2, $order->orderItems);
            $this->assertEquals(980.00, (float) Sale::firstOrFail()->total_amount);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_past_dates_and_times_outside_operating_hours_are_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00', 'Asia/Manila'));

        try {
            $basePayload = [
                'customer_name' => 'Juan Dela Cruz',
                'contact_number' => '09171234567',
                'items' => [[
                    'product_id' => $this->freshMilk->id,
                    'size' => 'Medium',
                    'quantity' => 15,
                    'unit_price' => 50.00,
                ]],
                'reservation_date' => '2026-12-02',
                'down_payment' => 375.00,
                'payment_status' => 'Partially Paid',
                'status' => 'Pending',
            ];

            // 1. Past date: Dec 1 when today is Dec 2
            $pastDateResp = $this->actingAs($this->admin)->post(route('admin.reservations.store'), array_merge($basePayload, [
                'pickup_date' => '2026-12-01',
                'pickup_time' => '10:00',
            ]));
            $pastDateResp->assertSessionHasErrors('pickup_date');

            // 2. Before opening hours (07:30)
            $tooEarlyResp = $this->actingAs($this->admin)->post(route('admin.reservations.store'), array_merge($basePayload, [
                'pickup_date' => '2026-12-03',
                'pickup_time' => '07:30',
            ]));
            $tooEarlyResp->assertSessionHasErrors('pickup_time');

            // 3. After closing hours (17:30 / 5:30 PM)
            $tooLateResp = $this->actingAs($this->admin)->post(route('admin.reservations.store'), array_merge($basePayload, [
                'pickup_date' => '2026-12-03',
                'pickup_time' => '17:30',
            ]));
            $tooLateResp->assertSessionHasErrors('pickup_time');

            // 4. Elapsed time today (09:00 when current Manila time is 10:00)
            $passedTodayResp = $this->actingAs($this->admin)->post(route('admin.reservations.store'), array_merge($basePayload, [
                'pickup_date' => '2026-12-02',
                'pickup_time' => '09:00',
            ]));
            $passedTodayResp->assertSessionHasErrors('pickup_time');

            $this->assertEquals(0, Reservation::count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_50_percent_downpayment_is_strictly_required(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 09:00:00', 'Asia/Manila'));

        try {
            // 15x Fresh Milk @ ₱50 = ₱750.00 -> Required 50% = ₱375.00
            $underpaidResp = $this->actingAs($this->admin)->post(route('admin.reservations.store'), [
                'customer_name' => 'Ana Reyes',
                'contact_number' => '09181112222',
                'items' => [[
                    'product_id' => $this->freshMilk->id,
                    'size' => 'Medium',
                    'quantity' => 15,
                    'unit_price' => 50.00,
                ]],
                'reservation_date' => '2026-12-02',
                'pickup_date' => '2026-12-03',
                'pickup_time' => '14:00',
                'down_payment' => 200.00, // Less than 50% (₱375.00)
                'payment_status' => 'Partially Paid',
                'status' => 'Pending',
            ]);

            $underpaidResp->assertSessionHas('error');
            $this->assertEquals(0, Reservation::count());

            // Exact 50% (₱375.00) succeeds with ₱375.00 remaining balance
            $validResp = $this->actingAs($this->admin)->post(route('admin.reservations.store'), [
                'customer_name' => 'Ana Reyes',
                'contact_number' => '09181112222',
                'items' => [[
                    'product_id' => $this->freshMilk->id,
                    'size' => 'Medium',
                    'quantity' => 15,
                    'unit_price' => 50.00,
                ]],
                'reservation_date' => '2026-12-02',
                'pickup_date' => '2026-12-03',
                'pickup_time' => '14:00',
                'down_payment' => 375.00,
                'payment_status' => 'Partially Paid',
                'status' => 'Pending',
            ]);

            $reservation = Reservation::latest('id')->firstOrFail();
            $validResp->assertRedirect(route('admin.reservations.show', $reservation->id));
            $this->assertEquals(750.00, (float) $reservation->total_amount);
            $this->assertEquals(375.00, (float) $reservation->down_payment);
            $this->assertEquals(375.00, (float) $reservation->remaining_balance);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_customer_reservation_notifies_admin_generates_receipt_and_appears_on_admin_dashboard_for_confirmation(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 09:00:00', 'Asia/Manila'));
        \Illuminate\Support\Facades\Storage::fake('public');

        try {
            $customer = User::create([
                'name' => 'Carla Mendoza',
                'email' => 'carla@dairybox.test',
                'phone' => '09171112233',
                'password' => bcrypt('Password123!'),
                'role' => 'customer',
                'status' => 'active',
                'email_verified_at' => now(),
            ]);

            // 1. Customer opens reservation form
            $this->actingAs($customer)
                ->get(route('customer.reservations.create'))
                ->assertOk()
                ->assertSee('Reserve Products')
                ->assertSee('2. Choose Product')
                ->assertSee('Add Product')
                ->assertSee('50% Downpayment')
                ->assertSee('Proof of Payment Photo');

            // 2. Customer submits multi-product reservation WITH proof photo: 10x Fresh Milk Medium (₱500) + 10x Choco Milk Large (₱700) = ₱1,200
            // 50% downpayment = ₱600.00, Remaining balance = ₱600.00
            $proofPhoto = \Illuminate\Http\UploadedFile::fake()->create('receipt.jpg', 100, 'image/jpeg');
            $submitResp = $this->actingAs($customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Carla Mendoza',
                'contact_number' => '09171112233',
                'items' => [
                    ['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 10],
                    ['product_id' => $this->chocoMilk->id, 'size' => 'Large', 'quantity' => 10],
                ],
                'pickup_date' => '2026-12-04',
                'pickup_time' => '10:00',
                'downpayment_method' => 'Cash at Store',
                'payment_proof' => $proofPhoto,
                'notes' => 'Morning pickup for school event',
            ]);

            $reservation = Reservation::latest('id')->firstOrFail();
            $submitResp->assertRedirect(route('customer.reservations.receipt', $reservation->id));

            $this->assertEquals('Pending', $reservation->status);
            $this->assertEquals(1200.00, (float) $reservation->total_amount);
            $this->assertEquals(600.00, (float) $reservation->down_payment);
            $this->assertEquals(600.00, (float) $reservation->remaining_balance);

            // 3. Simplified Official Reservation Receipt renders only essential details + Delivery Fee & Total
            $receiptPage = $this->actingAs($customer)->get(route('customer.reservations.receipt', $reservation->id));
            $receiptPage->assertOk()
                ->assertSee('Official Reservation Receipt')
                ->assertSee($reservation->reservation_code)
                ->assertSee('Carla Mendoza')
                ->assertSee('Fresh Milk')
                ->assertSee('Choco Milk')
                ->assertSee('Dec 04, 2026')
                ->assertSee('10:00 AM')
                ->assertSee('Pick-up')
                ->assertSee('Delivery Fee')
                ->assertSee('₱0.00 (Pick-up)')
                ->assertSee('₱1,200.00')
                ->assertSee('₱600.00')
                ->assertSee('50% Downpayment')
                ->assertSee('Remaining Balance')
                ->assertSee('Pending');

            // 4. Admin automatically receives an unread notification
            $adminNotif = \App\Models\AppNotification::where('user_id', $this->admin->id)
                ->where('title', 'New Reservation Submitted')
                ->first();
            $this->assertNotNull($adminNotif);
            $this->assertFalse((bool) $adminNotif->is_read);
            $this->assertStringContainsString($reservation->reservation_code, $adminNotif->message);
            $this->assertStringContainsString('Carla Mendoza', $adminNotif->message);
            $this->assertStringContainsString('1,200.00', $adminNotif->message);
            $this->assertStringContainsString('600.00', $adminNotif->message);

            // Pre-seed forecast row for SQLite compatibility on admin dashboard
            \App\Models\Forecast::create([
                'product_id' => $this->freshMilk->id,
                'forecast_month' => '2027-01',
                'predicted_sales' => 50,
            ]);

            // 5. Reservation appears prominently in the Admin Dashboard
            $dashboardResp = $this->actingAs($this->admin)->get(route('admin.dashboard'));
            $dashboardResp->assertOk()
                ->assertSee($reservation->reservation_code)
                ->assertSee('Carla Mendoza')
                ->assertSee('Fresh Milk')
                ->assertSee('Choco Milk')
                ->assertSee('₱1,200.00')
                ->assertSee('₱600.00');

            // Admin can also view the official printable receipt
            $this->actingAs($this->admin)
                ->get(route('admin.reservations.receipt', $reservation->id))
                ->assertOk()
                ->assertSee('Official Reservation Receipt')
                ->assertSee($reservation->reservation_code);

            // 6. Admin confirms/starts preparing reservation -> marks admin notification read & notifies customer with "Preparing"
            $this->actingAs($this->admin)
                ->post(route('admin.reservations.confirm', $reservation->id))
                ->assertSessionHas('success');

            $this->assertEquals('Confirmed', $reservation->fresh()->status);
            $this->assertTrue((bool) $adminNotif->fresh()->is_read);
            $this->assertDatabaseHas('notifications', [
                'user_id' => $customer->id,
                'title' => "Reservation Preparing ({$reservation->reservation_code})",
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_out_of_stock_and_low_stock_reservations_are_saved_and_flagged_for_restock_on_admin_dashboard(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 09:00:00', 'Asia/Manila'));
        \Illuminate\Support\Facades\Storage::fake('public');

        try {
            $category = Category::firstOrFail();

            $outOfStockProd = Product::create([
                'category_id' => $category->id,
                'product_name' => 'Vanilla Ice-cream',
                'description' => 'Out of stock ice cream',
                'milk_type' => 'Cow',
                'size' => 'Small',
                'price' => 25.00,
                'stock' => 0,
                'reserved_stock' => 0,
                'status' => 'active',
            ]);

            $lowStockProd = Product::create([
                'category_id' => $category->id,
                'product_name' => 'Fresh Yogurt',
                'description' => 'Low stock yogurt',
                'milk_type' => 'Cow',
                'size' => 'Small',
                'price' => 25.00,
                'stock' => 0,
                'reserved_stock' => 0,
                'manufacturing_date' => '2026-12-01',
                'expiration_date' => '2026-12-20',
                'status' => 'active',
            ]);
            InventoryService::addStock($lowStockProd->id, 2, '2026-12-20', 'Small batch', '2026-12-01');

            $customer = User::create([
                'name' => 'Restock Test Customer',
                'email' => 'restock@dairybox.test',
                'phone' => '09178889900',
                'password' => bcrypt('Password123!'),
                'role' => 'customer',
                'status' => 'active',
                'email_verified_at' => now(),
            ]);

            // 1. Customer submits reservation with 9x Out-of-Stock Vanilla Ice-cream + 10x Low-Stock Fresh Yogurt (only 2 avail)
            $proofPhoto = \Illuminate\Http\UploadedFile::fake()->create('restock-proof.jpg', 100, 'image/jpeg');
            $resp = $this->actingAs($customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Restock Test Customer',
                'contact_number' => '09178889900',
                'items' => [
                    ['product_id' => $outOfStockProd->id, 'size' => 'Small', 'quantity' => 9],
                    ['product_id' => $lowStockProd->id, 'size' => 'Small', 'quantity' => 10],
                ],
                'pickup_date' => '2026-12-05',
                'pickup_time' => '10:00',
                'downpayment_method' => 'Cash at Store',
                'payment_proof' => $proofPhoto,
            ]);

            $reservation = Reservation::latest('id')->firstOrFail();
            $resp->assertRedirect(route('customer.reservations.receipt', $reservation->id));
            $this->assertEquals('Pending', $reservation->status);
            $this->assertTrue($reservation->needsRestock());
            $this->assertCount(2, $reservation->restockItems());

            // Pre-seed forecast row for SQLite compatibility on admin dashboard
            \App\Models\Forecast::create([
                'product_id' => $this->freshMilk->id,
                'forecast_month' => '2027-01',
                'predicted_sales' => 50,
            ]);

            // 2. Admin Dashboard clearly displays the Reservation Stock Warnings card for both products
            $this->actingAs($this->admin)
                ->get(route('admin.dashboard'))
                ->assertOk()
                ->assertSee('Reservation Stock Warnings — Restock Required')
                ->assertSee($reservation->reservation_code)
                ->assertSee('Out of Stock:')
                ->assertSee('Vanilla Ice-cream')
                ->assertSee('Restock +9 pcs')
                ->assertSee('Low Stock:')
                ->assertSee('Fresh Yogurt')
                ->assertSee('Restock +8 pcs');

            // 3. Reservation Details & Index clearly mark the products requiring restocking
            $this->actingAs($this->admin)
                ->get(route('admin.reservations.show', $reservation->id))
                ->assertOk()
                ->assertSee('Restock Required Before Dec 05, 2026')
                ->assertSee('Out of Stock · Restock +9 pcs')
                ->assertSee('Low Stock · Restock +8 pcs');

            $this->actingAs($this->admin)
                ->get(route('admin.reservations.index'))
                ->assertOk()
                ->assertSee('Restock Needed');

            // 4. Confirming allocates only available stock safely (0 for Vanilla, 2 for Yogurt) without rejecting
            $this->actingAs($this->admin)
                ->post(route('admin.reservations.confirm', $reservation->id))
                ->assertSessionHas('success');

            $this->assertEquals('Confirmed', $reservation->fresh()->status);
            $this->assertEquals(0, $outOfStockProd->fresh()->reserved_stock);
            $this->assertEquals(2, $lowStockProd->fresh()->reserved_stock);
            $this->assertEquals(2, $reservation->fresh()->allocated_quantity);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_manual_50_percent_downpayment_methods_proof_upload_reject_resubmit_and_approve(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 09:00:00', 'Asia/Manila'));
        \Illuminate\Support\Facades\Storage::fake('public');

        try {
            $customer = User::create([
                'name' => 'Manual Pay Customer',
                'email' => 'manualpay@dairybox.test',
                'phone' => '09175559999',
                'password' => bcrypt('Password123!'),
                'role' => 'customer',
                'status' => 'active',
                'email_verified_at' => now(),
            ]);

            // 1. GCash without proof of payment MUST be rejected by validation
            $noProofGcash = $this->actingAs($customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Manual Pay Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 20]],
                'pickup_date' => '2026-12-05',
                'pickup_time' => '10:00',
                'downpayment_method' => 'GCash',
            ]);
            $noProofGcash->assertSessionHasErrors('payment_proof');

            // 2. Removed payment method "Bank Transfer" MUST be rejected by validation
            $removedBankResp = $this->actingAs($customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Manual Pay Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 20]],
                'pickup_date' => '2026-12-05',
                'pickup_time' => '10:00',
                'downpayment_method' => 'Bank Transfer',
                'payment_proof' => \Illuminate\Http\UploadedFile::fake()->create('bank.jpg', 100, 'image/jpeg'),
            ]);
            $removedBankResp->assertSessionHasErrors('downpayment_method');
            $this->assertEquals(0, Reservation::count());

            // 3. GCash WITH uploaded proof succeeds (20x ₱50 = ₱1,000 -> 50% downpayment ₱500, remaining ₱500)
            $fakeProof = \Illuminate\Http\UploadedFile::fake()->create('gcash-receipt.jpg', 120, 'image/jpeg');
            $gcashResp = $this->actingAs($customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Manual Pay Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 20]],
                'pickup_date' => '2026-12-05',
                'pickup_time' => '10:00',
                'downpayment_method' => 'GCash',
                'payment_proof' => $fakeProof,
                'downpayment_reference' => 'GCASH-998877',
            ]);

            $reservation = Reservation::latest('id')->firstOrFail();
            $gcashResp->assertRedirect(route('customer.reservations.receipt', $reservation->id));

            $this->assertEquals('GCash', $reservation->downpayment_method);
            $this->assertEquals('GCASH-998877', $reservation->downpayment_reference);
            $this->assertEquals(Reservation::DP_PROOF_PENDING, $reservation->downpayment_status);
            $this->assertNotNull($reservation->downpayment_proof_path);
            \Illuminate\Support\Facades\Storage::disk('public')->assertExists($reservation->downpayment_proof_path);
            $this->assertEquals(1000.00, (float) $reservation->total_amount);
            $this->assertEquals(500.00, (float) $reservation->down_payment);
            $this->assertEquals(500.00, (float) $reservation->remaining_balance);

            // Admin details page renders payment method, reference #, proof image, and Approve / Reject actions
            $this->actingAs($this->admin)
                ->get(route('admin.reservations.show', $reservation->id))
                ->assertOk()
                ->assertSee('50% Downpayment Proof')
                ->assertSee('GCash')
                ->assertSee('GCASH-998877')
                ->assertSee('Approve Downpayment &amp; Confirm', false)
                ->assertSee('Reject Payment Proof');

            // 4. Admin rejects blurry proof -> reservation stays Pending, customer notified & can resubmit
            $this->actingAs($this->admin)
                ->post(route('admin.reservations.downpayment.reject', $reservation->id), [
                    'rejection_reason' => 'Screenshot is blurry, please resend.',
                ])
                ->assertSessionHas('success');

            $reservation->refresh();
            $this->assertEquals('Pending', $reservation->status);
            $this->assertEquals(Reservation::DP_PROOF_REJECTED, $reservation->downpayment_status);
            $this->assertEquals('Screenshot is blurry, please resend.', $reservation->downpayment_rejection_reason);
            $this->assertDatabaseHas('notifications', [
                'user_id' => $customer->id,
                'title' => "Downpayment Proof Rejected ({$reservation->reservation_code})",
            ]);

            // Customer sees rejection notice & resubmit form on their receipt
            $this->actingAs($customer)
                ->get(route('customer.reservations.receipt', $reservation->id))
                ->assertOk()
                ->assertSee('Your 50% Downpayment Proof Was Rejected')
                ->assertSee('Screenshot is blurry, please resend.')
                ->assertSee('Resubmit');

            // 5. Customer resubmits a clear GCash proof
            $newProof = \Illuminate\Http\UploadedFile::fake()->create('gcash-clear.png', 150, 'image/png');
            $this->actingAs($customer)
                ->post(route('customer.reservations.resubmitProof', $reservation->id), [
                    'downpayment_method' => 'GCash',
                    'payment_proof' => $newProof,
                    'downpayment_reference' => 'GCASH-554433',
                ])
                ->assertRedirect(route('customer.reservations.receipt', $reservation->id));

            $reservation->refresh();
            $this->assertEquals('GCash', $reservation->downpayment_method);
            $this->assertEquals('GCASH-554433', $reservation->downpayment_reference);
            $this->assertEquals(Reservation::DP_PROOF_PENDING, $reservation->downpayment_status);

            // 6. Admin approves downpayment -> reservation becomes Confirmed (customer sees "Preparing") & customer is notified
            $this->actingAs($this->admin)
                ->post(route('admin.reservations.downpayment.approve', $reservation->id))
                ->assertSessionHas('success');

            $reservation->refresh();
            $this->assertEquals('Confirmed', $reservation->status);
            $this->assertEquals('Preparing', $reservation->customerStatusLabel());
            $this->assertEquals(Reservation::DP_PROOF_APPROVED, $reservation->downpayment_status);
            $this->assertEquals(500.00, (float) $reservation->remaining_balance);
            $this->assertDatabaseHas('notifications', [
                'user_id' => $customer->id,
                'title' => "Reservation Preparing ({$reservation->reservation_code})",
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_simplified_receipt_pickup_delivery_options_and_customer_edit_disabled_after_confirmation(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 09:00:00', 'Asia/Manila'));
        \Illuminate\Support\Facades\Storage::fake('public');

        try {
            $customer = User::create([
                'name' => 'Editable Customer',
                'email' => 'editcust@dairybox.test',
                'phone' => '09172223344',
                'password' => bcrypt('Password123!'),
                'role' => 'customer',
                'status' => 'active',
                'email_verified_at' => now(),
            ]);

            // 1. Create form clearly shows Pick-up and Delivery options + ₱25/₱3,000 free delivery rule + payment preferences + optional Cash at Store proof
            $this->actingAs($customer)
                ->get(route('customer.reservations.create'))
                ->assertOk()
                ->assertSee('Pick-up or Delivery Option')
                ->assertSee('Pick-up')
                ->assertSee('Delivery')
                ->assertSee('₱25.00 fee below ₱3,000')
                ->assertSee('Free for ₱3,000+')
                ->assertSee('50% Downpayment (Partial Payment)')
                ->assertSee('Full Payment (100%)')
                ->assertSee('Proof photo optional');

            // 1b. Delivery below ₱300 subtotal (4x ₱50 = ₱200) MUST be rejected
            $this->actingAs($customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Editable Customer',
                'contact_number' => '09172223344',
                'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 4]],
                'pickup_date' => '2026-12-05',
                'pickup_time' => '10:00',
                'fulfillment_type' => 'Delivery',
                'delivery_address' => 'Brgy. Poblacion, Trinidad',
                'downpayment_method' => 'Cash at Store',
                'payment_preference' => 'partial',
            ])->assertSessionHasErrors('fulfillment_type');

            // 2. Pick-up below ₱300 with Cash at Store and NO proof upload succeeds automatically as Pending (4x ₱50 = ₱200, ₱0 fee)
            $this->actingAs($customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Editable Customer',
                'contact_number' => '09172223344',
                'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 4]],
                'pickup_date' => '2026-12-05',
                'pickup_time' => '10:00',
                'fulfillment_type' => 'Pickup',
                'downpayment_method' => 'Cash at Store',
                'payment_preference' => 'partial',
            ])->assertRedirect();

            $reservation = Reservation::latest('id')->firstOrFail();
            $this->assertEquals('Pending', $reservation->status);
            $this->assertEquals('Pending', $reservation->customerStatusLabel());
            $this->assertEquals('Pickup', $reservation->fulfillment_type);
            $this->assertEquals(0.00, (float) $reservation->delivery_fee);
            $this->assertEquals(200.00, (float) $reservation->total_amount);
            $this->assertEquals(100.00, (float) $reservation->down_payment);
            $this->assertEquals(100.00, (float) $reservation->remaining_balance);
            $this->assertEquals('Cash at Store', $reservation->downpayment_method);
            $this->assertEquals(Reservation::PAYMENT_PREF_PARTIAL, $reservation->payment_preference);
            $this->assertNull($reservation->downpayment_proof_path);
            $this->assertTrue($reservation->canCustomerEdit());

            // 3. While Pending, receipt & index show "Pending" + Edit button
            $this->actingAs($customer)
                ->get(route('customer.reservations.index'))
                ->assertOk()
                ->assertSee('Pending')
                ->assertDontSee('Pending Confirmation');

            $this->actingAs($customer)
                ->get(route('customer.reservations.receipt', $reservation->id))
                ->assertOk()
                ->assertSee('Edit Reservation')
                ->assertSee('Pick-up')
                ->assertSee('Delivery Fee')
                ->assertSee('₱0.00 (Pick-up)')
                ->assertSee('₱200.00')
                ->assertSee('₱100.00')
                ->assertSee('Pending');

            // 4. Customer edits reservation -> switches to Delivery (>= ₱300: 20x ₱50 = ₱1,000 + ₱25 fee = ₱1,025; Partial 50% = ₱512.50) with GCash proof
            $this->actingAs($customer)
                ->get(route('customer.reservations.edit', $reservation->id))
                ->assertOk()
                ->assertSee('Edit Reservation');

            $proofFile = \Illuminate\Http\UploadedFile::fake()->create('gcash-edit.jpg', 100, 'image/jpeg');
            $this->actingAs($customer)
                ->put(route('customer.reservations.update', $reservation->id), [
                    'customer_name' => 'Editable Customer',
                    'contact_number' => '09172223344',
                    'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 20]],
                    'pickup_date' => '2026-12-06',
                    'pickup_time' => '14:00',
                    'fulfillment_type' => 'Delivery',
                    'delivery_address' => 'Brgy. Poblacion, Trinidad',
                    'downpayment_method' => 'GCash',
                    'payment_preference' => 'partial',
                    'payment_proof' => $proofFile,
                ])
                ->assertRedirect(route('customer.reservations.receipt', $reservation->id));

            $reservation->refresh();
            $this->assertEquals('Delivery', $reservation->fulfillment_type);
            $this->assertEquals('Brgy. Poblacion, Trinidad', $reservation->delivery_address);
            $this->assertEquals(20, $reservation->quantity);
            $this->assertEquals(25.00, (float) $reservation->delivery_fee);
            $this->assertEquals(1025.00, (float) $reservation->total_amount);
            $this->assertEquals(512.50, (float) $reservation->down_payment);
            $this->assertEquals(512.50, (float) $reservation->remaining_balance);

            // Receipt reflects Delivery option, address, ₱25.00 delivery fee, and updated total ₱1,025.00
            $this->actingAs($customer)
                ->get(route('customer.reservations.receipt', $reservation->id))
                ->assertOk()
                ->assertSee('Delivery')
                ->assertSee('Brgy. Poblacion, Trinidad')
                ->assertSee('20 pcs')
                ->assertSee('Dec 06, 2026')
                ->assertSee('2:00 PM')
                ->assertSee('₱1,000.00')
                ->assertSee('₱25.00')
                ->assertSee('₱1,025.00')
                ->assertSee('₱512.50');

            // 4b. Customer switches to Full Payment (100%) on Delivery worth ₱3,000 (60x ₱50 = ₱3,000 -> Free Delivery ₱0.00; Full Payment = ₱3,000, Balance = ₱0.00)
            $this->actingAs($customer)
                ->put(route('customer.reservations.update', $reservation->id), [
                    'customer_name' => 'Editable Customer',
                    'contact_number' => '09172223344',
                    'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 60]],
                    'pickup_date' => '2026-12-06',
                    'pickup_time' => '14:00',
                    'fulfillment_type' => 'Delivery',
                    'delivery_address' => 'Brgy. Poblacion, Trinidad',
                    'downpayment_method' => 'GCash',
                    'payment_preference' => 'full',
                ])
                ->assertRedirect(route('customer.reservations.receipt', $reservation->id));

            $reservation->refresh();
            $this->assertEquals(0.00, (float) $reservation->delivery_fee);
            $this->assertEquals(3000.00, (float) $reservation->total_amount);
            $this->assertEquals(3000.00, (float) $reservation->down_payment);
            $this->assertEquals(0.00, (float) $reservation->remaining_balance);
            $this->assertEquals(Reservation::PAYMENT_PREF_FULL, $reservation->payment_preference);
            $this->assertEquals(Reservation::PAYMENT_PAID, $reservation->payment_status);

            $this->actingAs($customer)
                ->get(route('customer.reservations.receipt', $reservation->id))
                ->assertOk()
                ->assertSee('Full Payment (100%)')
                ->assertSee('Free (₱0.00)')
                ->assertSee('₱3,000.00')
                ->assertSee('₱0.00');

            // 4c. Admin Dashboard clearly displays both the selected payment method (GCash) and payment preference (Full Payment (100%))
            \App\Models\Forecast::create([
                'product_id' => $this->freshMilk->id,
                'forecast_month' => '2027-01',
                'predicted_sales' => 50,
            ]);
            $this->actingAs($this->admin)
                ->get(route('admin.dashboard'))
                ->assertOk()
                ->assertSee($reservation->reservation_code)
                ->assertSee('GCash')
                ->assertSee('Full Payment (100%)');

            // 5. Admin advances reservation -> customer strictly sees "Preparing" (never "Confirmed") and editing is disabled
            $this->actingAs($this->admin)
                ->post(route('admin.reservations.downpayment.approve', $reservation->id))
                ->assertSessionHas('success');

            $reservation->refresh();
            $this->assertEquals('Confirmed', $reservation->status);
            $this->assertEquals('Preparing', $reservation->customerStatusLabel());
            $this->assertFalse($reservation->canCustomerEdit());

            // Customer receipt & index show ONLY "Preparing" (never "Confirmed") and hide Edit button
            $this->actingAs($customer)
                ->get(route('customer.reservations.receipt', $reservation->id))
                ->assertOk()
                ->assertSee('Preparing')
                ->assertDontSee('>Confirmed<', false)
                ->assertDontSee('Edit Reservation');

            $this->actingAs($customer)
                ->get(route('customer.reservations.index'))
                ->assertOk()
                ->assertSee('Preparing')
                ->assertDontSee('>Confirmed<', false);

            // Verify customerStatusLabel() strictly maps every status to either "Pending" or "Preparing"
            foreach (Reservation::STATUSES as $st) {
                $probe = new Reservation(['status' => $st]);
                $this->assertContains($probe->customerStatusLabel(), ['Pending', 'Preparing']);
            }

            // Direct GET /edit and PUT /update are blocked with error
            $this->actingAs($customer)
                ->get(route('customer.reservations.edit', $reservation->id))
                ->assertRedirect(route('customer.reservations.receipt', $reservation->id))
                ->assertSessionHas('error');

            $this->actingAs($customer)
                ->put(route('customer.reservations.update', $reservation->id), [
                    'customer_name' => 'Hacked Name',
                    'contact_number' => '09172223344',
                    'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 30]],
                    'pickup_date' => '2026-12-07',
                    'pickup_time' => '10:00',
                    'fulfillment_type' => 'Pickup',
                    'downpayment_method' => 'Cash at Store',
                ])
                ->assertRedirect(route('customer.reservations.receipt', $reservation->id))
                ->assertSessionHas('error');

            // Original reservation details remain untouched
            $this->assertEquals(60, $reservation->fresh()->quantity);
            $this->assertEquals('Delivery', $reservation->fresh()->fulfillment_type);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_minimum_30_minute_preparation_time_applies_to_pickup_and_delivery_and_disables_unavailable_slots(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03 11:00:00', 'Asia/Manila'));

        try {
            $customer = User::create([
                'name' => 'Prep Time Customer',
                'email' => 'preptime@dairybox.test',
                'phone' => '09176667788',
                'password' => bcrypt('Password123!'),
                'role' => 'customer',
                'status' => 'active',
                'email_verified_at' => now(),
            ]);

            // At 11:00 AM, earliest available slot today is 11:30 AM
            $this->assertSame('11:30', Reservation::earliestAvailableSlotForDate('2026-12-03'));
            $this->assertFalse(Reservation::isStoreClosedForToday());

            // Create page automatically disables slots earlier than 11:30 AM and highlights 11:30 AM
            $createPage = $this->actingAs($customer)->get(route('customer.reservations.create'));
            $createPage->assertOk()
                ->assertSee('30-min prep time')
                ->assertSee('Minimum 30 minutes preparation time applies to both Pick-up and Delivery.')
                ->assertSee('11:00 AM — Unavailable')
                ->assertSee('11:30 AM');

            // 1. Pick-up at 11:00 AM or 11:29 AM today (less than 30 min prep) MUST be rejected
            $this->actingAs($customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Prep Time Customer',
                'contact_number' => '09176667788',
                'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 2]],
                'pickup_date' => '2026-12-03',
                'pickup_time' => '11:29',
                'fulfillment_type' => 'Pickup',
                'downpayment_method' => 'Cash at Store',
            ])->assertSessionHasErrors('pickup_time');

            // 2. Delivery at 11:15 AM today (less than 30 min prep) MUST also be rejected
            $this->actingAs($customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Prep Time Customer',
                'contact_number' => '09176667788',
                'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 8]],
                'pickup_date' => '2026-12-03',
                'pickup_time' => '11:15',
                'fulfillment_type' => 'Delivery',
                'delivery_address' => 'Brgy. Poblacion, Trinidad',
                'downpayment_method' => 'Cash at Store',
            ])->assertSessionHasErrors('pickup_time');

            $this->assertEquals(0, Reservation::count());

            // 3. Pick-up at 11:30 AM today (exact 30-min prep boundary) SUCCEEDS
            $this->actingAs($customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Prep Time Customer',
                'contact_number' => '09176667788',
                'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 2]],
                'pickup_date' => '2026-12-03',
                'pickup_time' => '11:30',
                'fulfillment_type' => 'Pickup',
                'downpayment_method' => 'Cash at Store',
            ])->assertRedirect();

            // 4. Delivery at 11:30 AM today (exact 30-min prep boundary) SUCCEEDS
            $this->actingAs($customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Prep Time Customer',
                'contact_number' => '09176667788',
                'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 8]],
                'pickup_date' => '2026-12-03',
                'pickup_time' => '11:30',
                'fulfillment_type' => 'Delivery',
                'delivery_address' => 'Brgy. Poblacion, Trinidad',
                'downpayment_method' => 'Cash at Store',
            ])->assertRedirect();

            $this->assertEquals(2, Reservation::count());

            // 5. At 4:31 PM, 30-min prep passes 5:00 PM closing -> no same-day slots remain, earliest date becomes tomorrow
            Carbon::setTestNow(Carbon::parse('2026-12-03 16:31:00', 'Asia/Manila'));
            $this->assertTrue(Reservation::isStoreClosedForToday());
            $this->assertSame('2026-12-04', Reservation::earliestReservableDate());
            $this->assertNull(Reservation::earliestAvailableSlotForDate('2026-12-03'));

            $this->actingAs($customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Prep Time Customer',
                'contact_number' => '09176667788',
                'items' => [['product_id' => $this->freshMilk->id, 'size' => 'Medium', 'quantity' => 2]],
                'pickup_date' => '2026-12-03',
                'pickup_time' => '17:00',
                'fulfillment_type' => 'Pickup',
                'downpayment_method' => 'Cash at Store',
            ])->assertSessionHasErrors('pickup_date');
        } finally {
            Carbon::setTestNow();
        }
    }
}
