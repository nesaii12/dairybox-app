<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminOrderRealtimeDeliverySyncTest extends TestCase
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

    private function seedOrderDelivery(User $customer, User $rider, Product $product, string $orderNumber, string $paymentMethod, string $paymentStatus): array
    {
        $order = Order::create([
            'order_number' => $orderNumber,
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'order_type' => 'Delivery',
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
            'order_status' => 'Out for Delivery',
            'subtotal' => 400.00,
            'delivery_fee' => 25.00,
            'total_amount' => 425.00,
            'delivery_address' => 'Poblacion, Trinidad, Bohol',
            'schedule_date' => '2026-12-04',
            'schedule_time' => '13:00:00',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 8,
            'price' => 50.00,
            'subtotal' => 400.00,
        ]);

        $delivery = Delivery::create([
            'order_id' => $order->id,
            'rider_id' => $rider->id,
            'delivery_status' => 'Out for Delivery',
        ]);

        return [$order, $delivery];
    }

    public function test_rider_delivery_confirmation_automatically_updates_admin_orders_to_delivered_in_real_time(): void
    {
        $admin = User::factory()->create(['name' => 'Admin User', 'role' => 'admin', 'status' => 'active']);
        $customer = User::factory()->create(['name' => 'Customer One', 'role' => 'customer', 'status' => 'active']);
        $rider = User::factory()->create(['name' => 'Rider Juno', 'role' => 'rider', 'status' => 'active']);

        $category = Category::create(['category_name' => 'Fresh Milk', 'status' => 'active']);
        $product = Product::create([
            'category_id' => $category->id,
            'product_name' => 'Fresh Carabao Milk',
            'milk_type' => 'Carabao',
            'size' => 'Medium',
            'price' => 50.00,
            'stock' => 50,
            'reserved_stock' => 0,
            'manufacturing_date' => '2026-12-01',
            'expiration_date' => '2026-12-25',
            'status' => 'active',
        ]);

        [$codOrder, $codDelivery] = $this->seedOrderDelivery($customer, $rider, $product, 'DB-SYNC-COD-01', 'cod', 'pending');
        [$onlineOrder, $onlineDelivery] = $this->seedOrderDelivery($customer, $rider, $product, 'DB-SYNC-ONL-02', 'online', 'paid');

        // Before rider confirms delivery, live-status reports Out for Delivery
        $this->actingAs($admin)
            ->getJson(route('admin.orders.liveStatus', ['ids' => "{$codOrder->id},{$onlineOrder->id}"]))
            ->assertOk()
            ->assertJsonPath('counts.out_for_delivery', 2)
            ->assertJsonPath('counts.completed', 0);

        // Rider confirms both deliveries on rider side (redirects to Rider Remittance page)
        $this->actingAs($rider)
            ->post(route('rider.deliveries.updateStatus', $codDelivery->id), ['status' => 'Delivered'])
            ->assertRedirect(route('rider.remittance', ['order_id' => $codOrder->id]));

        $this->actingAs($rider)
            ->post(route('rider.deliveries.updateStatus', $onlineDelivery->id), ['status' => 'Delivered'])
            ->assertRedirect(route('rider.remittance', ['order_id' => $onlineOrder->id]));

        // Live-status endpoint immediately returns Delivered for BOTH orders and updated KPI counts
        $liveResp = $this->actingAs($admin)
            ->getJson(route('admin.orders.liveStatus', ['ids' => "{$codOrder->id},{$onlineOrder->id}"]))
            ->assertOk()
            ->assertJsonPath('counts.out_for_delivery', 0)
            ->assertJsonPath('counts.completed', 2);

        $ordersMap = collect($liveResp->json('orders'))->keyBy('id');
        $this->assertSame('Delivered', $ordersMap[$codOrder->id]['status_label']);
        $this->assertTrue($ordersMap[$codOrder->id]['is_delivered']);
        $this->assertTrue($ordersMap[$codOrder->id]['is_terminal']);
        $this->assertSame('Delivered', $ordersMap[$onlineOrder->id]['status_label']);
        $this->assertTrue($ordersMap[$onlineOrder->id]['is_delivered']);
        $this->assertTrue($ordersMap[$onlineOrder->id]['is_terminal']);

        // Admin Orders list & Delivered filter automatically display Delivered for both
        $this->actingAs($admin)
            ->get(route('admin.orders.index', ['status' => 'Delivered']))
            ->assertOk()
            ->assertSee('DB-SYNC-COD-01')
            ->assertSee('DB-SYNC-ONL-02')
            ->assertSee('Delivered');

        // Admin Order Show page displays Delivered and hides manual status update form
        $this->actingAs($admin)
            ->get(route('admin.orders.show', $codOrder->id))
            ->assertOk()
            ->assertSee('Delivered')
            ->assertDontSee('adminStatusUpdateForm');

        // Admin received notification of rider confirmation
        $this->assertTrue(
            AppNotification::where('user_id', $admin->id)
                ->where('title', 'Order Delivered by Rider')
                ->where('message', 'like', '%DB-SYNC-COD-01%')
                ->exists()
        );
    }

    public function test_admin_live_sync_repairs_unsynced_delivered_order_automatically(): void
    {
        $admin = User::factory()->create(['name' => 'Admin User', 'role' => 'admin', 'status' => 'active']);
        $customer = User::factory()->create(['name' => 'Customer Two', 'role' => 'customer', 'status' => 'active']);
        $rider = User::factory()->create(['name' => 'Rider Two', 'role' => 'rider', 'status' => 'active']);

        $category = Category::create(['category_name' => 'Fresh Milk', 'status' => 'active']);
        $product = Product::create([
            'category_id' => $category->id,
            'product_name' => 'Fresh Milk',
            'milk_type' => 'Cow',
            'size' => 'Medium',
            'price' => 50.00,
            'stock' => 20,
            'reserved_stock' => 0,
            'manufacturing_date' => '2026-12-01',
            'expiration_date' => '2026-12-25',
            'status' => 'active',
        ]);

        [$order, $delivery] = $this->seedOrderDelivery($customer, $rider, $product, 'DB-SYNC-REPAIR-03', 'online', 'paid');

        // Simulate delivery record updated to Delivered while order still says Out for Delivery
        $delivery->update(['delivery_status' => 'Delivered', 'delivered_at' => now()]);

        $this->actingAs($admin)
            ->getJson(route('admin.orders.liveStatus', ['order_id' => $order->id]))
            ->assertOk()
            ->assertJsonPath('orders.0.status_label', 'Delivered')
            ->assertJsonPath('orders.0.is_delivered', true);

        $this->assertSame('Delivered', $order->fresh()->order_status);
    }
}
