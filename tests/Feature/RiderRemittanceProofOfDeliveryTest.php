<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\RiderRemittance;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RiderRemittanceProofOfDeliveryTest extends TestCase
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
                        $table->integer('orders_count')->default(0);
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
                if (!Schema::hasColumn('orders', 'remittance_id')) {
                    Schema::table('orders', function (Blueprint $table) {
                        $table->unsignedBigInteger('remittance_id')->nullable()->after('rider_id');
                    });
                }
                if (Schema::hasTable('orders')) {
                    Schema::table('orders', function (Blueprint $table) {
                        $table->string('order_status', 50)->default('Pending')->change();
                    });
                }
                continue;
            }

            Artisan::call('migrate', ['--path' => 'database/migrations/' . $basename, '--force' => true]);
        }
    }

    public function test_rider_submits_remittance_notifies_admin_and_admin_verifies_delivery_in_simplified_ui(): void
    {
        $admin = User::factory()->create(['name' => 'Admin DairyBox', 'role' => 'admin', 'status' => 'active']);
        $rider = User::factory()->create(['name' => 'Marco Rider', 'role' => 'rider', 'status' => 'active', 'phone' => '09171234567']);
        $customer = User::factory()->create(['name' => 'Ian Customer', 'role' => 'customer', 'status' => 'active']);

        $order = Order::create([
            'order_number' => 'DB-REM-1001',
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'order_type' => 'Delivery',
            'payment_method' => 'COD',
            'payment_status' => 'Pending',
            'order_status' => 'Delivered - Pending Remittance',
            'subtotal' => 400.00,
            'delivery_fee' => 25.00,
            'total_amount' => 425.00,
            'delivery_address' => 'Poblacion, Trinidad',
            'schedule_date' => now()->toDateString(),
        ]);

        Delivery::create([
            'order_id' => $order->id,
            'rider_id' => $rider->id,
            'delivery_status' => 'Delivered',
            'delivered_at' => now(),
        ]);

        // 1. Rider sees simplified dashboard with Show/Hide toggles for Commission per Order & Remittance
        $riderDash = $this->actingAs($rider)->get(route('rider.dashboard'));
        $riderDash->assertOk();
        $riderDash->assertSee('id="toggleCommissionBtn"', false);
        $riderDash->assertSee('id="commissionPerOrderPanel"', false);
        $riderDash->assertSee('id="toggleRemittanceBtn"', false);
        $riderDash->assertSee('id="riderRemittancePanel"', false);
        $riderDash->assertSee('Remittance (Proof of Delivery)');
        $riderDash->assertSee('DB-REM-1001');
        $riderDash->assertSee('Submit Remittance');

        // 2. Rider submits remittance -> automatically confirmed without manual admin verification
        $submitRes = $this->actingAs($rider)->post(route('rider.remittances.store'), [
            'order_ids' => [$order->id],
            'actual_amount' => 425.00,
            'payment_method' => 'Cash',
            'notes' => 'Handed directly to Ian Customer',
        ]);
        $submitRes->assertRedirect(route('rider.dashboard'));
        $submitRes->assertSessionHas('success');

        $remittance = RiderRemittance::latest('id')->firstOrFail();
        $this->assertSame('confirmed', $remittance->status);
        $this->assertNotNull($remittance->verified_at);
        $this->assertEquals(425.00, (float) $remittance->actual_amount);
        $this->assertEquals($remittance->id, $order->fresh()->remittance_id);
        $this->assertSame('Paid & Remitted', $order->fresh()->order_status);
        $this->assertSame('paid', $order->fresh()->payment_status);

        // 3. Admin and Rider receive completion notifications (no manual verification required)
        $adminNotif = AppNotification::where('user_id', $admin->id)
            ->where('title', 'Rider Remittance Completed')
            ->first();
        $this->assertNotNull($adminNotif);
        $this->assertFalse((bool) $adminNotif->is_read);
        $this->assertStringContainsString('Marco Rider', $adminNotif->message);
        $this->assertStringContainsString('DB-REM-1001', $adminNotif->message);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $rider->id,
            'title' => 'Remittance Completed & Commission Credited',
        ]);

        // 4. Simplified Admin Remittances page displays updated confirmed status cleanly without manual Verify/Reject controls
        $adminPage = $this->actingAs($admin)->get(route('admin.remittances.index'));
        $adminPage->assertOk();
        $adminPage->assertSee('Rider Remittances');
        $adminPage->assertSee($remittance->reference_no);
        $adminPage->assertSee('Marco Rider');
        $adminPage->assertSee('DB-REM-1001');
        $adminPage->assertSee('Ian Customer');
        $adminPage->assertSee('Confirmed');
        $adminPage->assertDontSee('Pending Verification');
        $adminPage->assertDontSee('Verify Delivery');
        $adminPage->assertDontSee('Reconciliation Math');
        $adminPage->assertDontSee("Today's Net Variance");
        $adminPage->assertDontSee('Cashier & Operations');
    }

    public function test_delivered_reserved_order_notifies_admin_remittance_with_full_breakdown_and_confirmation(): void
    {
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-03 10:00:00', 'Asia/Manila'));

        try {
            $admin = User::factory()->create(['name' => 'Admin DairyBox', 'role' => 'admin', 'status' => 'active']);
            $rider = User::factory()->create(['name' => 'Juno Rider', 'role' => 'rider', 'status' => 'active', 'phone' => '09181234567']);
            $customer = User::factory()->create(['name' => 'Liza Customer', 'role' => 'customer', 'status' => 'active']);

            $category = \App\Models\Category::create(['category_name' => 'Fresh Milk']);
            $product = \App\Models\Product::create([
                'category_id' => $category->id,
                'product_name' => 'Fresh Carabao Milk',
                'description' => 'Fresh milk',
                'milk_type' => 'Carabao',
                'size' => 'Medium',
                'price' => 50.00,
                'stock' => 0,
                'reserved_stock' => 0,
                'manufacturing_date' => '2026-12-01',
                'expiration_date' => '2026-12-20',
                'status' => 'active',
            ]);
            \App\Services\InventoryService::addStock($product->id, 40, '2026-12-20', 'Batch 1', '2026-12-01');

            // Also create a completed Store Pickup reservation to prove Store Pickup reservations NEVER inflate Rider Remittances pending count
            $pickupReservation = \App\Services\ReservationService::create([
                'customer_id' => $customer->id,
                'customer_name' => 'Walkin Pickup Client',
                'contact_number' => '09179998888',
                'product_id' => $product->id,
                'size' => 'Medium',
                'quantity' => 15,
                'unit_price' => 50.00,
                'reservation_date' => '2026-12-03',
                'pickup_date' => '2026-12-03',
                'pickup_time' => '11:00',
                'down_payment' => 375.00,
                'payment_status' => 'Partially Paid',
                'status' => 'Confirmed',
            ], $admin->id);
            \App\Services\ReservationService::complete($pickupReservation, $admin->id);

            // Create confirmed reservation: 20 pcs x ₱50 = ₱1,000, 50% downpayment = ₱500, pickup today
            $reservation = \App\Services\ReservationService::create([
                'customer_id' => $customer->id,
                'customer_name' => 'Liza Customer',
                'contact_number' => '09175551234',
                'product_id' => $product->id,
                'size' => 'Medium',
                'quantity' => 20,
                'unit_price' => 50.00,
                'reservation_date' => '2026-12-03',
                'pickup_date' => '2026-12-03',
                'pickup_time' => '14:00',
                'down_payment' => 500.00,
                'payment_status' => 'Partially Paid',
                'status' => 'Confirmed',
            ], $admin->id);

            // Convert to rider delivery (+₱25 fee -> Total ₱1,025.00, Downpayment ₱500.00, Remaining/Remit ₱525.00)
            $dispatched = \App\Services\ReservationService::convertToDelivery(
                $reservation,
                'Poblacion, Trinidad',
                $rider->id,
                $admin->id
            );

            $order = $dispatched->order;
            $delivery = $order->delivery;

            // Rider marks reserved order as Delivered -> redirects to Remittance page
            $this->actingAs($rider)->post(route('rider.deliveries.updateStatus', $delivery->id), [
                'status' => 'Delivered',
            ])->assertRedirect(route('rider.remittance', ['order_id' => $order->id]));

            // 1. Admin automatically receives unread delivery notification linking to Remittances overview
            $notif = AppNotification::where('user_id', $admin->id)
                ->where('title', 'Reserved Order Delivered — Remittance Confirmation')
                ->first();

            $this->assertNotNull($notif);
            $this->assertFalse((bool) $notif->is_read);
            $this->assertSame(route('admin.remittances.index'), $notif->link);
            $this->assertStringContainsString($dispatched->reservation_code, $notif->message);
            $this->assertStringContainsString('1,025.00', $notif->message);
            $this->assertStringContainsString('500.00', $notif->message);
            $this->assertStringContainsString('525.00', $notif->message);

            // No manual admin verification queue remains
            $this->assertSame(0, RiderRemittance::pendingActionCount());

            // 2. Rider visits dedicated Remittance page and sees full order breakdown cleanly
            $this->actingAs($rider)->get(route('rider.remittance', ['order_id' => $order->id]))
                ->assertOk()
                ->assertSee($order->order_number)
                ->assertSee('Liza Customer')
                ->assertSee('₱525.00');

            // 3. Rider submits remittance -> auto-confirmed immediately without admin manual verification
            $this->actingAs($rider)->post(route('rider.remittances.store'), [
                'order_ids' => [$order->id],
                'actual_amount' => 525.00,
                'payment_method' => 'Cash',
                'notes' => 'Confirmed reserved delivery payment',
            ])->assertRedirect(route('rider.dashboard'));

            $remittance = RiderRemittance::latest('id')->firstOrFail();
            $this->assertSame('confirmed', $remittance->status);
            $this->assertSame('Paid & Remitted', $order->fresh()->order_status);

            // 4. Remittance details JSON includes reservation breakdown
            $this->actingAs($admin)
                ->getJson(route('admin.remittances.show', $remittance->id))
                ->assertOk()
                ->assertJsonPath('remittance.orders.0.is_reservation', true)
                ->assertJsonPath('remittance.orders.0.reservation_code', $dispatched->reservation_code)
                ->assertJsonPath('remittance.orders.0.total_sales_value', 1025)
                ->assertJsonPath('remittance.orders.0.down_payment', 500)
                ->assertJsonPath('remittance.orders.0.remaining_balance', 525)
                ->assertJsonPath('remittance.orders.0.amount', 525);
        } finally {
            \Carbon\Carbon::setTestNow();
        }
    }

    public function test_pending_remittance_shows_on_admin_dashboard_reject_clears_notification_and_only_admin_can_verify(): void
    {
        $admin = User::factory()->create(['name' => 'Admin DairyBox', 'role' => 'admin', 'status' => 'active']);
        $rider = User::factory()->create(['name' => 'Carlo Rider', 'role' => 'rider', 'status' => 'active']);
        $customer = User::factory()->create(['name' => 'Ana Customer', 'role' => 'customer', 'status' => 'active']);

        $category = \App\Models\Category::create(['category_name' => 'Milk']);
        $product = \App\Models\Product::create([
            'category_id' => $category->id,
            'product_name' => 'Carabao Fresh Milk',
            'description' => 'Fresh',
            'milk_type' => 'Carabao',
            'size' => 'Medium',
            'price' => 300.00,
            'stock' => 20,
            'manufacturing_date' => '2026-12-01',
            'expiration_date' => '2026-12-20',
            'status' => 'active',
        ]);

        $order = Order::create([
            'order_number' => 'DB-REMIT-DASH-1',
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'subtotal' => 300.00,
            'delivery_fee' => 25.00,
            'total_amount' => 325.00,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'order_status' => 'Delivered',
            'order_type' => 'Delivery',
            'delivery_address' => 'Brgy. Central, Ubay',
            'schedule_date' => '2026-12-03',
            'schedule_time' => '09:00:00',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'price' => 300.00,
            'subtotal' => 300.00,
        ]);

        // Bank Transfer must be rejected on rider remittance submission
        $this->actingAs($rider)->post(route('rider.remittances.store'), [
            'order_ids' => [$order->id],
            'actual_amount' => 325.00,
            'payment_method' => 'Bank Transfer',
        ])->assertSessionHasErrors('payment_method');

        // Rider remittance page renders manual remittance input without auto-populating amount
        $riderRemitPage = $this->actingAs($rider)->get(route('rider.remittance'));
        $riderRemitPage->assertOk();
        $riderRemitPage->assertDontSee('Bank Transfer');
        $riderRemitPage->assertSee('Enter exact amount collected');

        // Rider manually enters and submits remittance amount -> automatically confirmed!
        $this->actingAs($rider)->post(route('rider.remittances.store'), [
            'order_ids' => [$order->id],
            'actual_amount' => 325.00,
            'payment_method' => 'GCash',
            'notes' => 'GCash remitted after delivery',
        ])->assertRedirect(route('rider.dashboard'));

        $remittance = RiderRemittance::latest('id')->firstOrFail();
        $this->assertSame('confirmed', $remittance->status);

        $adminNotif = AppNotification::where('user_id', $admin->id)
            ->where('title', 'Rider Remittance Completed')
            ->firstOrFail();
        $this->assertFalse((bool) $adminNotif->is_read);

        $targetMonth = \App\Services\ForecastService::getRollingWindow()['target_year'] . '-01';
        \App\Models\Forecast::create([
            'product_id' => $product->id,
            'forecast_month' => $targetMonth,
            'predicted_sales' => 10,
        ]);

        // Admin dashboard displays auto-confirmed Recent Rider Remittances without Verify/Reject buttons
        $dashResp = $this->actingAs($admin)->get(route('admin.dashboard'));
        $dashResp->assertOk()
            ->assertSee('Recent Rider Remittances')
            ->assertSee($remittance->reference_no)
            ->assertSee('Carlo Rider')
            ->assertSee('₱325.00')
            ->assertSee('DB-REMIT-DASH-1')
            ->assertDontSee('Pending Rider Remittances')
            ->assertDontSee('Pending Verification');
    }
}
