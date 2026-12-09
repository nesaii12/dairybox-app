<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Delivery;
use App\Models\Forecast;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\RiderCommissionService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RiderDailyCommissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $migrationFiles = glob(database_path('migrations/*.php'));
        sort($migrationFiles);

        foreach ($migrationFiles as $file) {
            $basename = basename($file);
            if ($basename === '2026_11_11_000001_create_rider_remittances_and_cash_ledger_tables.php') {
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

    private function createOrderWithDelivery(
        User $customer,
        User $rider,
        Product $product,
        string $orderNumber,
        float $totalAmount,
        string $orderStatus,
        string $deliveryStatus,
        ?Carbon $deliveredAt = null
    ): Delivery {
        $order = Order::create([
            'order_number' => $orderNumber,
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'order_type' => 'Delivery',
            'payment_method' => 'COD',
            'payment_status' => 'Unpaid',
            'order_status' => $orderStatus,
            'subtotal' => max(0, $totalAmount - 25),
            'delivery_fee' => 25.00,
            'total_amount' => $totalAmount,
            'delivery_address' => 'Poblacion, Trinidad, Bohol',
            'schedule_date' => Carbon::now('Asia/Manila')->toDateString(),
            'schedule_time' => '13:00:00',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => max(0, $totalAmount - 25),
            'price' => max(0, $totalAmount - 25),
            'subtotal' => max(0, $totalAmount - 25),
        ]);

        return Delivery::create([
            'order_id' => $order->id,
            'rider_id' => $rider->id,
            'delivery_status' => $deliveryStatus,
            'delivered_at' => $deliveredAt,
        ]);
    }

    private function seedActorsAndProduct(): array
    {
        $admin = User::factory()->create(['name' => 'Admin User', 'role' => 'admin', 'status' => 'active']);
        $customer = User::factory()->create(['name' => 'Maria Customer', 'role' => 'customer', 'status' => 'active']);
        $riderA = User::factory()->create(['name' => 'Juno Rider', 'role' => 'rider', 'status' => 'active', 'phone' => '09171111111']);
        $riderB = User::factory()->create(['name' => 'Marco Rider', 'role' => 'rider', 'status' => 'active', 'phone' => '09172222222']);

        $category = Category::create(['category_name' => 'Milk', 'status' => 'active']);
        $product = Product::create([
            'product_name' => 'Fresh Milk',
            'category_id' => $category->id,
            'price' => 100.00,
            'milk_type' => 'Carabao',
            'size' => 'Large',
            'available_sizes' => ['Small', 'Medium', 'Large'],
            'available_milk_types' => ['Cow', 'Carabao'],
            'shelf_life_days' => 14,
            'expiration_date' => now()->addDays(10)->toDateString(),
            'status' => 'active',
        ]);

        Forecast::create([
            'product_id' => $product->id,
            'forecast_month' => now()->addMonth()->format('Y-m'),
            'predicted_sales' => 20,
        ]);

        return compact('admin', 'customer', 'riderA', 'riderB', 'product');
    }

    public function test_fixed_5_percent_commission_applies_to_total_order_amount_including_delivery_fee(): void
    {
        $data = $this->seedActorsAndProduct();
        $today = Carbon::now('Asia/Manila');
        $yesterday = $today->copy()->subDay();

        // Rider A:
        // - ₱325.00 order (regular < ₱3,000) -> ₱25.00 commission
        // - ₱3,000.00 order (free-delivery eligible >= ₱3,000) -> ₱50.00 commission
        // Total delivered = ₱3,325.00, Total daily commission = ₱75.00
        $this->createOrderWithDelivery($data['customer'], $data['riderA'], $data['product'], 'DB-LOW-01', 325.00, 'Delivered - Pending Remittance', 'Delivered', $today);
        $this->createOrderWithDelivery($data['customer'], $data['riderA'], $data['product'], 'DB-HIGH-02', 3000.00, 'Paid & Remitted', 'Delivered', $today);

        // Excluded orders for Rider A
        $this->createOrderWithDelivery($data['customer'], $data['riderA'], $data['product'], 'DB-OUT-03', 1500.00, 'Out for Delivery', 'Out for Delivery', null);
        $this->createOrderWithDelivery($data['customer'], $data['riderA'], $data['product'], 'DB-CANCEL-04', 2000.00, 'Cancelled', 'Cancelled', null);
        $this->createOrderWithDelivery($data['customer'], $data['riderA'], $data['product'], 'DB-YEST-05', 1000.00, 'Delivered', 'Delivered', $yesterday);

        // Rider B:
        // - ₱400.00 order (< ₱3,000) -> ₱25.00
        // - ₱1,500.00 order (< ₱3,000) -> ₱25.00
        // Total delivered = ₱1,900.00, Total daily earnings = ₱50.00
        $this->createOrderWithDelivery($data['customer'], $data['riderB'], $data['product'], 'DB-MID-06', 400.00, 'Delivered', 'Delivered', $today);
        $this->createOrderWithDelivery($data['customer'], $data['riderB'], $data['product'], 'DB-UPPER-07', 1500.00, 'Delivered', 'Delivered', $today);

        // Verify Rider A summary & per-order breakdown
        $summaryA = RiderCommissionService::getRiderDailySummary($data['riderA']->id);
        $this->assertSame(2, $summaryA['delivered_count']);
        $this->assertEquals(3325.00, $summaryA['delivered_amount']);
        $this->assertEquals(75.00, $summaryA['commission_amount']);
        $this->assertCount(2, $summaryA['breakdown']);

        // Verify Rider Dashboard displays ₱25 / ₱50 flat per-order commission and total daily earnings
        $riderResponse = $this->actingAs($data['riderA'])->get(route('rider.dashboard'));
        $riderResponse->assertOk();
        $riderResponse->assertSee("Today's Earnings", false);
        $riderResponse->assertSee('Total Daily Earnings');
        $riderResponse->assertSee('Commission per Order');
        $riderResponse->assertSee('DB-LOW-01');
        $riderResponse->assertSee('₱25.00');
        $riderResponse->assertSee('DB-HIGH-02');
        $riderResponse->assertSee('₱50.00');
        $riderResponse->assertSee('₱75.00');
        // Active delivery card (₱1,500.00) displays its commission (₱25.00)
        $riderResponse->assertSee('Commission: ₱25.00 (Regular)');

        // Verify Admin Dashboard displays each rider's commission rate & total earnings (₱5,225.00 / ₱125.00)
        $adminResponse = $this->actingAs($data['admin'])->get(route('admin.dashboard'));
        $adminResponse->assertOk();
        $adminResponse->assertSee('Daily Rider Commissions');
        $adminResponse->assertSee('Commission Rule:');
        $adminResponse->assertSee('Total Earnings');
        $adminResponse->assertSee('View Breakdown (2)');
        $adminResponse->assertSee('Juno Rider');
        $adminResponse->assertSee('₱3,325.00');
        $adminResponse->assertSee('₱75.00');
        $adminResponse->assertSee('Marco Rider');
        $adminResponse->assertSee('₱1,900.00');
        $adminResponse->assertSee('₱50.00');
        $adminResponse->assertSee('₱5,225.00');
        $adminResponse->assertSee('₱125.00');

        // Verify date filtering on Admin Dashboard (yesterday had Rider A's ₱1,000 order = ₱25.00)
        $yesterdayResponse = $this->actingAs($data['admin'])->get(route('admin.dashboard', [
            'commission_date' => $yesterday->toDateString(),
        ]));
        $yesterdayResponse->assertOk();
        $yesterdayResponse->assertSee('₱1,000.00');
        $yesterdayResponse->assertSee('₱25.00');
    }

    public function test_fixed_5_percent_commission_remains_consistent_regardless_of_tier_updates(): void
    {
        $data = $this->seedActorsAndProduct();
        $today = Carbon::now('Asia/Manila');

        $this->createOrderWithDelivery($data['customer'], $data['riderA'], $data['product'], 'DB-ADJ-01', 400.00, 'Delivered', 'Delivered', $today);
        $this->createOrderWithDelivery($data['customer'], $data['riderA'], $data['product'], 'DB-ADJ-02', 3000.00, 'Delivered', 'Delivered', $today);

        // Even if tier update route is called, fixed 5% commission stays enforced across deliveries
        $this->actingAs($data['admin'])
            ->post(route('admin.commissions.updateRates'), [
                'tiers' => [
                    ['min_amount' => 325, 'rate_percentage' => 12],
                    ['min_amount' => 2500, 'rate_percentage' => 22],
                ],
            ])
            ->assertRedirect(route('admin.dashboard'));

        // ₱400 -> ₱25.00; ₱3,000 -> ₱50.00 => Total = ₱75.00
        $summary = RiderCommissionService::getRiderDailySummary($data['riderA']->id);
        $this->assertEquals(75.00, $summary['commission_amount']);

        $riderPage = $this->actingAs($data['riderA'])->get(route('rider.dashboard'));
        $riderPage->assertOk();
        $riderPage->assertSee('₱25 Flat');
        $riderPage->assertSee('₱50 Flat (₱3,000+)');
        $riderPage->assertSee('₱75.00');
    }

    public function test_confirming_delivery_uses_fixed_5_percent_rate_for_daily_earnings(): void
    {
        $data = $this->seedActorsAndProduct();

        $delivery = $this->createOrderWithDelivery(
            $data['customer'],
            $data['riderA'],
            $data['product'],
            'DB-AUTO-01',
            325.00,
            'Out for Delivery',
            'Out for Delivery',
            null
        );

        $response = $this->actingAs($data['riderA'])
            ->post(route('rider.deliveries.updateStatus', $delivery->id), [
                'status' => 'Delivered',
            ]);

        $response->assertRedirect(route('rider.remittance', ['order_id' => $delivery->order_id]));
        $response->assertSessionHas('success', 'Order DB-AUTO-01 marked as Delivered (Commission: ₱25.00). Enter the collected amount to complete remittance.');

        $after = RiderCommissionService::getRiderDailySummary($data['riderA']->id);
        $this->assertSame(1, $after['delivered_count']);
        $this->assertEquals(325.00, $after['delivered_amount']);
        $this->assertEquals(25.00, $after['commission_amount']);
    }

    public function test_rider_earns_commission_on_online_payment_deliveries_and_admin_commissions_ui_displays_totals(): void
    {
        $data = $this->seedActorsAndProduct();
        $today = Carbon::now('Asia/Manila');

        // 1. Online Payment + Delivery order marked Delivered by Admin (after payment approved & rider assigned, no prior Delivery row)
        $onlineOrderAdminDelivered = Order::create([
            'order_number' => 'DB-ONLINE-ADMIN-01',
            'customer_id' => $data['customer']->id,
            'rider_id' => $data['riderA']->id,
            'order_type' => 'Delivery',
            'payment_method' => 'online',
            'payment_channel' => 'GCash QR',
            'payment_status' => 'paid',
            'paid_at' => $today,
            'order_status' => 'Preparing',
            'subtotal' => 475.00,
            'delivery_fee' => 25.00,
            'total_amount' => 500.00, // 15% tier -> ₱75.00 commission
            'delivery_address' => 'Poblacion, Trinidad, Bohol',
            'schedule_date' => $today->toDateString(),
            'schedule_time' => '13:00:00',
        ]);

        OrderItem::create([
            'order_id' => $onlineOrderAdminDelivered->id,
            'product_id' => $data['product']->id,
            'quantity' => 5,
            'price' => 95.00,
            'subtotal' => 475.00,
        ]);

        $this->actingAs($data['admin'])
            ->post(route('admin.orders.updateStatus', $onlineOrderAdminDelivered->id), [
                'order_status' => 'Delivered',
            ])
            ->assertRedirect(route('admin.orders.show', $onlineOrderAdminDelivered->id));

        // Delivery record was synced and commission automatically calculated (₱500 * 15% = ₱75.00)
        $this->assertDatabaseHas('deliveries', [
            'order_id' => $onlineOrderAdminDelivered->id,
            'rider_id' => $data['riderA']->id,
            'delivery_status' => 'Delivered',
        ]);

        // 2. Online Payment + Delivery order marked Delivered by Rider
        $onlineOrderRiderDelivered = Order::create([
            'order_number' => 'DB-ONLINE-RIDER-02',
            'customer_id' => $data['customer']->id,
            'rider_id' => $data['riderA']->id,
            'order_type' => 'Delivery',
            'payment_method' => 'online',
            'payment_channel' => 'GCash QR',
            'payment_status' => 'paid',
            'paid_at' => $today,
            'order_status' => 'Out for Delivery',
            'subtotal' => 300.00,
            'delivery_fee' => 25.00,
            'total_amount' => 325.00, // 10% tier -> ₱32.50 commission
            'delivery_address' => 'Centro, Trinidad, Bohol',
            'schedule_date' => $today->toDateString(),
            'schedule_time' => '13:00:00',
        ]);

        $riderDelivery = Delivery::create([
            'order_id' => $onlineOrderRiderDelivered->id,
            'rider_id' => $data['riderA']->id,
            'delivery_status' => 'Out for Delivery',
        ]);

        $this->actingAs($data['riderA'])
            ->post(route('rider.deliveries.updateStatus', $riderDelivery->id), [
                'status' => 'Delivered',
            ])
            ->assertRedirect(route('rider.remittance', ['order_id' => $onlineOrderRiderDelivered->id]));

        // 3. COD Delivery order for Rider B (₱400 -> ₱25.00)
        $this->createOrderWithDelivery(
            $data['customer'],
            $data['riderB'],
            $data['product'],
            'DB-COD-03',
            400.00,
            'Delivered - Pending Remittance',
            'Delivered',
            $today
        );

        // Verify Rider A earned ₱25.00 flat commission on BOTH Online Payment deliveries (₱25.00 + ₱25.00 = ₱50.00)
        $summaryA = RiderCommissionService::getRiderDailySummary($data['riderA']->id);
        $this->assertSame(2, $summaryA['delivered_count']);
        $this->assertEquals(825.00, $summaryA['delivered_amount']);
        $this->assertEquals(50.00, $summaryA['commission_amount']);

        // Verify Admin Rider Commissions page renders all requested columns and rider totals cleanly
        $commissionsPage = $this->actingAs($data['admin'])->get(route('admin.commissions.index'));
        $commissionsPage->assertOk();
        $commissionsPage->assertSee('Rider Commissions');
        $commissionsPage->assertSee('Total Commission per Rider');
        $commissionsPage->assertSee('Rider Name');
        $commissionsPage->assertSee('Order Number');
        $commissionsPage->assertSee('Payment Method');
        $commissionsPage->assertSee('Delivery Status');
        $commissionsPage->assertSee('Commission Earned');

        // Rider A online payment orders & total (₱50.00)
        $commissionsPage->assertSee('Juno Rider');
        $commissionsPage->assertSee('DB-ONLINE-ADMIN-01');
        $commissionsPage->assertSee('DB-ONLINE-RIDER-02');
        $commissionsPage->assertSee('Online Payment (GCash QR)');
        $commissionsPage->assertSee('₱25.00');
        $commissionsPage->assertSee('₱50.00');

        // Rider B COD order & total (₱25.00) and grand total (₱75.00)
        $commissionsPage->assertSee('Marco Rider');
        $commissionsPage->assertSee('DB-COD-03');
        $commissionsPage->assertSee('Cash on Delivery (COD)');
        $commissionsPage->assertSee('₱75.00');

        // Payment Method filter (online only) excludes COD order
        $onlineOnlyPage = $this->actingAs($data['admin'])->get(route('admin.commissions.index', [
            'payment' => 'online',
        ]));
        $onlineOnlyPage->assertOk();
        $onlineOnlyPage->assertSee('DB-ONLINE-ADMIN-01');
        $onlineOnlyPage->assertSee('DB-ONLINE-RIDER-02');
        $onlineOnlyPage->assertDontSee('DB-COD-03');
    }
}
