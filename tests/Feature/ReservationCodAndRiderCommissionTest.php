<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CashLedgerEntry;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\RiderRemittance;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\RiderCommissionService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReservationCodAndRiderCommissionTest extends TestCase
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

        Carbon::setTestNow(Carbon::create(2026, 12, 4, 10, 0, 0, Reservation::STORE_TIMEZONE));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function seedActorsAndProduct(): array
    {
        $admin = User::factory()->create([
            'name' => 'Admin User',
            'role' => 'admin',
            'status' => 'active',
        ]);

        $customer = User::factory()->create([
            'name' => 'Maria Santos',
            'role' => 'customer',
            'status' => 'active',
            'phone' => '09171234567',
        ]);

        $rider = User::factory()->create([
            'name' => 'Juan Rider',
            'role' => 'rider',
            'status' => 'active',
            'phone' => '09179876543',
        ]);

        $category = Category::create([
            'category_name' => 'Fresh Milk',
            'status' => 'active',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'product_name' => 'Fresh Carabao Milk',
            'milk_type' => 'Carabao',
            'size' => 'Medium',
            'available_sizes' => ['Small', 'Medium', 'Large'],
            'available_milk_types' => ['Cow', 'Carabao'],
            'price' => 100.00,
            'stock' => 0,
            'reserved_stock' => 0,
            'manufacturing_date' => '2026-12-01',
            'expiration_date' => '2026-12-25',
            'status' => 'active',
        ]);

        InventoryService::addStock($product->id, 50, '2026-12-25', 'Initial Stock', '2026-12-01');

        return [$admin, $customer, $rider, $product];
    }

    public function test_delivery_reservation_allows_cash_on_delivery_and_pickup_keeps_cash_at_store(): void
    {
        [$admin, $customer, $rider, $product] = $this->seedActorsAndProduct();

        // 1. Delivery reservation with Cash on Delivery (no proof image required)
        $deliveryResponse = $this->actingAs($customer)->post(route('customer.reservations.store'), [
            'customer_name' => $customer->name,
            'contact_number' => '09171234567',
            'items' => [
                ['product_id' => $product->id, 'size' => 'Medium', 'quantity' => 10], // ₱500 + ₱25 delivery = ₱525
            ],
            'pickup_date' => '2026-12-04',
            'pickup_time' => '11:00',
            'fulfillment_type' => 'Delivery',
            'delivery_address' => 'Brgy. Poblacion, Trinidad, Bohol',
            'payment_preference' => 'partial',
            'downpayment_method' => 'Cash on Delivery',
        ]);

        $deliveryResponse->assertRedirect()->assertSessionHasNoErrors();
        $deliveryRes = Reservation::where('fulfillment_type', 'Delivery')->latest('id')->firstOrFail();

        $this->assertSame(Reservation::DP_METHOD_COD, $deliveryRes->downpayment_method);
        $this->assertSame(Reservation::DP_PROOF_COD, $deliveryRes->downpayment_status);
        $this->assertTrue($deliveryRes->isCashOnDelivery());
        $this->assertSame('Cash on Delivery (COD)', $deliveryRes->paymentMethodDisplayLabel());

        // Receipt renders Cash on Delivery (COD) cleanly
        $this->actingAs($customer)
            ->get(route('customer.reservations.receipt', $deliveryRes->id))
            ->assertOk()
            ->assertSee('Cash on Delivery (COD)');

        // 2. Pick-up reservation with Cash at Store (and Cash on Delivery normalizes back to Cash at Store)
        $pickupResponse = $this->actingAs($customer)->post(route('customer.reservations.store'), [
            'customer_name' => $customer->name,
            'contact_number' => '09171234567',
            'items' => [
                ['product_id' => $product->id, 'size' => 'Medium', 'quantity' => 2],
            ],
            'pickup_date' => '2026-12-04',
            'pickup_time' => '11:00',
            'fulfillment_type' => 'Pickup',
            'payment_preference' => 'partial',
            'downpayment_method' => 'Cash on Delivery', // normalized to Cash at Store for Pickup
        ]);

        $pickupResponse->assertRedirect();
        $pickupRes = Reservation::where('fulfillment_type', 'Pickup')->latest('id')->firstOrFail();

        $this->assertSame(Reservation::DP_METHOD_CASH, $pickupRes->downpayment_method);
        $this->assertSame(Reservation::DP_PROOF_PAY_AT_STORE, $pickupRes->downpayment_status);
        $this->assertSame('Cash at Store', $pickupRes->paymentMethodDisplayLabel());

        // 3. Delivery reservation submitted with Cash at Store normalizes to Cash on Delivery
        $normalizedDeliveryResp = $this->actingAs($customer)->post(route('customer.reservations.store'), [
            'customer_name' => $customer->name,
            'contact_number' => '09171234567',
            'items' => [
                ['product_id' => $product->id, 'size' => 'Medium', 'quantity' => 8],
            ],
            'pickup_date' => '2026-12-04',
            'pickup_time' => '11:00',
            'fulfillment_type' => 'Delivery',
            'delivery_address' => 'Brgy. Poblacion, Trinidad, Bohol',
            'payment_preference' => 'full',
            'downpayment_method' => 'Cash at Store',
        ]);

        $normalizedDeliveryResp->assertRedirect();
        $normalizedRes = Reservation::latest('id')->firstOrFail();
        $this->assertSame(Reservation::DP_METHOD_COD, $normalizedRes->downpayment_method);
    }

    public function test_reservation_delivery_completion_automatically_records_and_displays_rider_commission(): void
    {
        [$admin, $customer, $rider, $product] = $this->seedActorsAndProduct();

        // 1. Customer submits a Delivery COD reservation (10 pcs * ₱50 = ₱500 + ₱25 delivery = ₱525 total)
        $this->actingAs($customer)->post(route('customer.reservations.store'), [
            'customer_name' => $customer->name,
            'contact_number' => '09171234567',
            'items' => [
                ['product_id' => $product->id, 'size' => 'Medium', 'quantity' => 10],
            ],
            'pickup_date' => '2026-12-04',
            'pickup_time' => '11:00',
            'fulfillment_type' => 'Delivery',
            'delivery_address' => 'Brgy. Poblacion, Trinidad, Bohol',
            'payment_preference' => 'partial',
            'downpayment_method' => 'Cash on Delivery',
        ])->assertRedirect();

        $reservation = Reservation::latest('id')->firstOrFail();

        // 2. Admin confirms reservation
        $this->actingAs($admin)
            ->post(route('admin.reservations.confirm', $reservation->id))
            ->assertRedirect();

        $reservation->refresh();
        $this->assertSame(Reservation::STATUS_CONFIRMED, $reservation->status);
        $this->assertTrue($reservation->canConvertToDelivery());

        // 3. Admin dispatches reservation to the Rider
        $this->actingAs($admin)
            ->post(route('admin.reservations.convertToDelivery', $reservation->id), [
                'delivery_address' => 'Brgy. Poblacion, Trinidad, Bohol',
                'rider_id' => $rider->id,
            ])
            ->assertRedirect(route('admin.reservations.show', $reservation->id));

        $reservation->refresh();
        $this->assertSame(Reservation::STATUS_OUT_FOR_DELIVERY, $reservation->status);
        $this->assertNotNull($reservation->order_id);

        $order = $reservation->order;
        $this->assertSame('Delivery', $order->order_type);
        $this->assertSame('cod', $order->payment_method);
        $this->assertEquals(525.00, (float) $order->total_amount);
        // Unpaid COD reservation collects full total upon delivery
        $this->assertEquals(0.00, (float) $order->down_payment_paid);
        $this->assertEquals(525.00, (float) $order->pending_balance);

        $delivery = Delivery::where('order_id', $order->id)->firstOrFail();
        $this->assertSame($rider->id, (int) $delivery->rider_id);

        // 4. Rider marks delivery as Delivered -> redirects to Remittance page
        $this->actingAs($rider)
            ->post(route('rider.deliveries.updateStatus', $delivery->id), [
                'status' => 'Delivered',
            ])
            ->assertRedirect(route('rider.remittance', ['order_id' => $order->id]));

        $reservation->refresh();
        $delivery->refresh();
        $this->assertSame(Reservation::STATUS_COMPLETED, $reservation->status);
        $this->assertSame('Delivered', $delivery->delivery_status);

        // 5. Verify automatic rider commission calculation (Regular order < ₱3,000 -> ₱25.00 commission)
        $expectedCalc = RiderCommissionService::calculateOrderCommission(525.00);
        $this->assertEquals(25.00, $expectedCalc['commission_amount']);

        $dailySummary = RiderCommissionService::getRiderDailySummary($rider->id, Carbon::now(Reservation::STORE_TIMEZONE));
        $this->assertSame(1, $dailySummary['delivered_count']);
        $this->assertEquals(25.00, $dailySummary['commission_amount']);

        // 6. Verify commission is recorded in AuditLog
        $this->assertTrue(
            AuditLog::where('action', 'RIDER_COMMISSION_EARNED')
                ->where('details', 'like', "%{$order->order_number}%")
                ->where('details', 'like', '%25.00%')
                ->exists()
        );

        // 7. Verify commission is reflected on Admin Commissions page, Admin Reservation Show page, and Rider Dashboard
        $this->actingAs($admin)
            ->get(route('admin.commissions.index', ['date' => '2026-12-04']))
            ->assertOk()
            ->assertSee('Juan Rider')
            ->assertSee($order->order_number)
            ->assertSee('25.00');

        $this->actingAs($admin)
            ->get(route('admin.reservations.show', $reservation->id))
            ->assertOk()
            ->assertSee('Cash on Delivery (COD)')
            ->assertSee('25.00');

        $this->actingAs($rider)
            ->get(route('rider.dashboard'))
            ->assertOk()
            ->assertSee('25.00');
    }

    public function test_delivery_reservation_with_downpayment_lets_rider_collect_and_remit_via_gcash_and_earns_commission_on_remaining_balance(): void
    {
        Storage::fake('public');
        [$admin, $customer, $rider, $product] = $this->seedActorsAndProduct();

        // 1. Customer submits Delivery reservation (20 pcs @ ₱50 = ₱1,000 + ₱25 delivery = ₱1,025.00)
        // Pays 50% downpayment (₱512.50) via GCash, leaving ₱512.50 remaining balance
        $proofFile = UploadedFile::fake()->image('gcash-dp.png', 400, 400);
        $this->actingAs($customer)->post(route('customer.reservations.store'), [
            'customer_name' => $customer->name,
            'contact_number' => '09171234567',
            'items' => [
                ['product_id' => $product->id, 'size' => 'Medium', 'quantity' => 20],
            ],
            'pickup_date' => '2026-12-04',
            'pickup_time' => '11:00',
            'fulfillment_type' => 'Delivery',
            'delivery_address' => 'Brgy. Poblacion, Trinidad, Bohol',
            'payment_preference' => 'partial',
            'downpayment_method' => 'GCash',
            'payment_proof' => $proofFile,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $reservation = Reservation::latest('id')->firstOrFail();
        $this->assertEquals(1025.00, (float) $reservation->total_amount);
        $this->assertEquals(512.50, (float) $reservation->down_payment);
        $this->assertEquals(512.50, (float) $reservation->remaining_balance);

        // 2. Admin approves downpayment & confirms, then dispatches to Rider
        $this->actingAs($admin)
            ->post(route('admin.reservations.downpayment.approve', $reservation->id))
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('admin.reservations.convertToDelivery', $reservation->id), [
                'delivery_address' => 'Brgy. Poblacion, Trinidad, Bohol',
                'rider_id' => $rider->id,
            ])
            ->assertRedirect(route('admin.reservations.show', $reservation->id));

        $reservation->refresh();
        $order = $reservation->order;
        $delivery = Delivery::where('order_id', $order->id)->firstOrFail();

        $this->assertEquals(1025.00, (float) $order->total_amount);
        $this->assertEquals(512.50, (float) $order->down_payment_paid);
        $this->assertEquals(512.50, (float) $order->pending_balance);
        $this->assertEquals(1025.00, $order->riderCommissionBaseAmount());

        // Rider Dashboard displays Remaining Balance & Commission (Regular < ₱3,000 = ₱25.00)
        $this->actingAs($rider)
            ->get(route('rider.dashboard'))
            ->assertOk()
            ->assertSee('512.50')
            ->assertSee('25.00')
            ->assertSee('GCash');

        // 3. Rider collects remaining balance via GCash and marks Delivered -> redirects to Remittance page
        $this->actingAs($rider)
            ->post(route('rider.deliveries.updateStatus', $delivery->id), [
                'status' => 'Delivered',
                'balance_payment_method' => 'GCash',
            ])
            ->assertRedirect(route('rider.remittance', ['order_id' => $order->id]));

        $order->refresh();
        $this->assertSame('GCash', $order->payment_channel);
        $this->assertSame('GCash', $order->balanceCollectionMethodLabel());

        // Verify automatic ₱25.00 commission for regular order (< ₱3,000)
        $dailySummary = RiderCommissionService::getRiderDailySummary($rider->id, '2026-12-04');
        $this->assertEquals(1025.00, $dailySummary['delivered_amount']);
        $this->assertEquals(25.00, $dailySummary['commission_amount']);

        $this->assertTrue(
            AuditLog::where('action', 'RIDER_COMMISSION_EARNED')
                ->where('details', 'like', "%{$order->order_number}%")
                ->where('details', 'like', '%25.00%')
                ->where('details', 'like', '%GCash%')
                ->exists()
        );

        // 4. Rider remits collected remaining balance via GCash -> auto-confirmed without manual admin verification
        $this->actingAs($rider)
            ->post(route('rider.remittances.store'), [
                'order_ids' => [$order->id],
                'actual_amount' => 512.50,
                'payment_method' => 'GCash',
                'notes' => 'Remaining balance paid via GCash',
            ])
            ->assertRedirect(route('rider.dashboard'))
            ->assertSessionHasNoErrors();

        $remittance = RiderRemittance::latest('id')->firstOrFail();
        $this->assertEquals(512.50, (float) $remittance->expected_amount);
        $this->assertEquals(512.50, (float) $remittance->actual_amount);
        $this->assertSame('GCash', $remittance->payment_method);
        $this->assertSame('confirmed', $remittance->status);

        // Commission stays ₱25.00 even after remittance marks order as Paid & Remitted
        $afterRemitSummary = RiderCommissionService::getRiderDailySummary($rider->id, '2026-12-04');
        $this->assertEquals(25.00, $afterRemitSummary['commission_amount']);

        // Admin Commissions & Admin Reservation Details display Balance, GCash, and Commission cleanly
        $this->actingAs($admin)
            ->get(route('admin.commissions.index', ['date' => '2026-12-04']))
            ->assertOk()
            ->assertSee('512.50')
            ->assertSee('25.00')
            ->assertSee('GCash');

        $this->actingAs($admin)
            ->get(route('admin.reservations.show', $reservation->id))
            ->assertOk()
            ->assertSee('512.50')
            ->assertSee('25.00')
            ->assertSee('GCash');
    }

    public function test_pickup_reservation_remaining_balance_collection_and_remittance_is_handled_by_admin_for_any_payment_method(): void
    {
        [$admin, $customer, $rider, $product] = $this->seedActorsAndProduct();

        // 1. Customer submits Pick-up reservation (20 pcs @ ₱50 = ₱1,000.00; 50% downpayment = ₱500.00; remaining balance = ₱500.00)
        $this->actingAs($customer)->post(route('customer.reservations.store'), [
            'customer_name' => $customer->name,
            'contact_number' => '09171234567',
            'items' => [
                ['product_id' => $product->id, 'size' => 'Medium', 'quantity' => 20],
            ],
            'pickup_date' => '2026-12-04',
            'pickup_time' => '11:00',
            'fulfillment_type' => 'Pickup',
            'payment_preference' => 'partial',
            'downpayment_method' => 'Cash at Store',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $reservation = Reservation::latest('id')->firstOrFail();
        $this->assertEquals(1000.00, (float) $reservation->total_amount);
        $this->assertEquals(500.00, (float) $reservation->down_payment);
        $this->assertEquals(500.00, (float) $reservation->remaining_balance);

        // 2. Admin confirms pick-up reservation
        $this->actingAs($admin)
            ->post(route('admin.reservations.confirm', $reservation->id))
            ->assertRedirect();

        // 3. Admin collects & remits the remaining balance via GCash (any payment method works)
        $this->actingAs($admin)
            ->post(route('admin.reservations.complete', $reservation->id), [
                'payment_method' => 'GCash',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $reservation->refresh();
        $this->assertSame(Reservation::STATUS_COMPLETED, $reservation->status);
        $this->assertSame(Reservation::PAYMENT_PAID, $reservation->payment_status);
        $this->assertEquals(0.00, (float) $reservation->remaining_balance);

        // 4. Verify Admin collection & remittance ledger entry recorded cleanly with no rider assigned
        $ledgerEntry = CashLedgerEntry::where('entry_type', 'PICKUP_BALANCE_REMITTANCE')
            ->where('reservation_id', $reservation->id)
            ->firstOrFail();

        $this->assertEquals(500.00, (float) $ledgerEntry->amount_expected);
        $this->assertEquals(500.00, (float) $ledgerEntry->amount_remitted);
        $this->assertSame('GCash', $ledgerEntry->payment_method);
        $this->assertSame($admin->id, (int) $ledgerEntry->admin_id);
        $this->assertNull($ledgerEntry->rider_id);

        // 5. No rider commission earned for store pick-up reservations
        $commissionReport = RiderCommissionService::getAdminCommissionReport('2026-12-04');
        $this->assertSame(0, $commissionReport['total_delivered_count']);
        $this->assertEquals(0.00, $commissionReport['total_commission_amount']);

        // 6. Verify Admin Reservation Details & Admin Remittances display Admin collection & remittance cleanly
        $this->actingAs($admin)
            ->get(route('admin.reservations.show', $reservation->id))
            ->assertOk()
            ->assertSee('Store Pick-up Collection')
            ->assertSee('500.00')
            ->assertSee('GCash')
            ->assertSee('Remitted');

        $this->actingAs($admin)
            ->get(route('admin.remittances.index'))
            ->assertOk()
            ->assertSee($reservation->reservation_code)
            ->assertSee('500.00')
            ->assertSee('GCash');
    }
}
