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

class RiderArrivalNotificationTest extends TestCase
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

    private function createAssignedDelivery(): array
    {
        $admin = User::factory()->create([
            'name' => 'Admin DairyBox',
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
            'name' => 'Juno Rider',
            'role' => 'rider',
            'status' => 'active',
            'phone' => '09181234567',
        ]);

        $category = Category::create([
            'category_name' => 'Milk',
            'status' => 'active',
        ]);

        $product = Product::create([
            'product_name' => 'Fresh Carabao Milk',
            'category_id' => $category->id,
            'price' => 150.00,
            'milk_type' => 'Carabao',
            'size' => 'Large',
            'available_sizes' => ['Small', 'Medium', 'Large'],
            'available_milk_types' => ['Cow', 'Carabao'],
            'shelf_life_days' => 14,
            'expiration_date' => now()->addDays(10)->toDateString(),
            'status' => 'active',
        ]);

        $order = Order::create([
            'order_number' => 'DB-20261202-0099',
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'order_type' => 'Delivery',
            'payment_method' => 'COD',
            'payment_status' => 'Unpaid',
            'order_status' => 'Out for Delivery',
            'subtotal' => 300.00,
            'delivery_fee' => 25.00,
            'total_amount' => 325.00,
            'delivery_address' => 'Poblacion, Trinidad, Bohol',
            'schedule_date' => now()->toDateString(),
            'schedule_time' => '13:00:00',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 150.00,
            'price' => 150.00,
            'subtotal' => 300.00,
        ]);

        $delivery = Delivery::create([
            'order_id' => $order->id,
            'rider_id' => $rider->id,
            'delivery_status' => 'Out for Delivery',
        ]);

        return compact('admin', 'customer', 'rider', 'order', 'delivery');
    }

    public function test_arrived_at_destination_notifies_customer_directly_and_not_admin(): void
    {
        $data = $this->createAssignedDelivery();

        $response = $this->actingAs($data['rider'])
            ->from(route('rider.dashboard'))
            ->post(route('rider.deliveries.markArrived', $data['delivery']->id));

        $response->assertRedirect(route('rider.dashboard'));
        $response->assertSessionHas('success');

        $data['delivery']->refresh();
        $this->assertNotNull($data['delivery']->arrived_at);
        $this->assertSame('Out for Delivery', $data['delivery']->delivery_status);

        $customerNotifs = AppNotification::where('user_id', $data['customer']->id)->get();
        $this->assertCount(1, $customerNotifs);
        $this->assertSame('Rider Arrived at Destination', $customerNotifs->first()->title);
        $this->assertStringContainsString($data['order']->order_number, $customerNotifs->first()->message);
        $this->assertStringContainsString($data['rider']->name, $customerNotifs->first()->message);
        $this->assertSame(route('customer.orders.show', $data['order']->id), $customerNotifs->first()->link);

        $adminNotifCount = AppNotification::where('user_id', $data['admin']->id)->count();
        $this->assertSame(0, $adminNotifCount);
    }

    public function test_unassigned_rider_cannot_mark_another_riders_delivery_arrived(): void
    {
        $data = $this->createAssignedDelivery();
        $otherRider = User::factory()->create([
            'role' => 'rider',
            'status' => 'active',
        ]);

        $response = $this->actingAs($otherRider)
            ->post(route('rider.deliveries.markArrived', $data['delivery']->id));

        $response->assertForbidden();
        $this->assertSame(0, AppNotification::count());
    }

    public function test_simplified_rider_dashboard_and_details_views_render_clear_controls(): void
    {
        $data = $this->createAssignedDelivery();

        $dashboardBefore = $this->actingAs($data['rider'])->get(route('rider.dashboard'));
        $dashboardBefore->assertOk();
        $dashboardBefore->assertSee('Active Deliveries');
        $dashboardBefore->assertSee('Arrived at Destination');
        $dashboardBefore->assertSee('Confirm Delivered');
        $dashboardBefore->assertSee('Deliveries');
        $dashboardBefore->assertSee('History');
        $dashboardBefore->assertDontSee('09:41');

        $detailsBefore = $this->actingAs($data['rider'])->get(route('rider.orders.show', $data['order']->id));
        $detailsBefore->assertOk();
        $detailsBefore->assertSee('Arrived at Destination');
        $detailsBefore->assertSee('Back to Deliveries');
        $detailsBefore->assertDontSee('09:41');

        // Mark arrived and check post-arrival UI state
        $this->actingAs($data['rider'])
            ->post(route('rider.deliveries.markArrived', $data['delivery']->id));

        $dashboardAfter = $this->actingAs($data['rider'])->get(route('rider.dashboard'));
        $dashboardAfter->assertOk();
        $dashboardAfter->assertSee('Arrived at Destination · Customer notified');
        $dashboardAfter->assertSee('Confirm Delivered');
        $dashboardAfter->assertSee('Cancelled Upon Arrival');

        $history = $this->actingAs($data['rider'])->get(route('rider.history'));
        $history->assertOk();
        $history->assertSee('Delivery History');
        $history->assertDontSee('09:41');
    }
}
