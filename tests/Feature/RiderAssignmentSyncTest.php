<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RiderAssignmentSyncTest extends TestCase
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

    private function seedScenario(): array
    {
        $admin = User::factory()->create(['name' => 'Admin User', 'role' => 'admin', 'status' => 'active']);
        $customer = User::factory()->create(['name' => 'Juan Dela Cruz', 'phone' => '09175551234', 'role' => 'customer', 'status' => 'active']);
        $riderA = User::factory()->create(['name' => 'Juno Rider', 'phone' => '09171111111', 'role' => 'rider', 'status' => 'active']);
        $riderB = User::factory()->create(['name' => 'Marco Rider', 'phone' => '09172222222', 'role' => 'rider', 'status' => 'active']);

        $category = Category::create(['category_name' => 'Milk', 'status' => 'active']);
        $product = Product::create([
            'product_name' => 'Pasteurized Ube Milk',
            'category_id' => $category->id,
            'price' => 150.00,
            'milk_type' => 'Carabao',
            'size' => 'Medium',
            'available_sizes' => ['Small', 'Medium', 'Large'],
            'available_milk_types' => ['Cow', 'Carabao'],
            'shelf_life_days' => 14,
            'expiration_date' => now()->addDays(10)->toDateString(),
            'status' => 'active',
        ]);

        $order = Order::create([
            'order_number' => 'DB-SYNC-0001',
            'customer_id' => $customer->id,
            'order_type' => 'Delivery',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'order_status' => 'Pending',
            'subtotal' => 300.00,
            'delivery_fee' => 25.00,
            'total_amount' => 325.00,
            'delivery_address' => '789 Poblacion Street, Trinidad, Bohol',
            'schedule_date' => Carbon::now('Asia/Manila')->toDateString(),
            'schedule_time' => '13:00:00',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'price' => 150.00,
            'subtotal' => 300.00,
        ]);

        return compact('admin', 'customer', 'riderA', 'riderB', 'product', 'order');
    }

    public function test_admin_assigned_delivery_automatically_syncs_to_correct_rider_and_handles_reassignment(): void
    {
        $data = $this->seedScenario();

        // 1. Admin assigns Pending order to Rider A
        $this->actingAs($data['admin'])
            ->post(route('admin.orders.assignRider', $data['order']->id), [
                'rider_id' => $data['riderA']->id,
            ])
            ->assertRedirect(route('admin.orders.show', $data['order']->id));

        // Both orders.rider_id and deliveries.rider_id are saved & synced
        $this->assertDatabaseHas('orders', [
            'id' => $data['order']->id,
            'rider_id' => $data['riderA']->id,
        ]);
        $this->assertDatabaseHas('deliveries', [
            'order_id' => $data['order']->id,
            'rider_id' => $data['riderA']->id,
        ]);

        // Rider A immediately sees Order Number, Customer Name, Delivery Address, and Delivery Status
        $riderADash = $this->actingAs($data['riderA'])->get(route('rider.dashboard'));
        $riderADash->assertOk();
        $riderADash->assertSee('DB-SYNC-0001');
        $riderADash->assertSee('Juan Dela Cruz');
        $riderADash->assertSee('789 Poblacion Street, Trinidad, Bohol');
        $riderADash->assertSee('Pending');

        // Rider A liveCheck reports 1 active delivery
        $this->actingAs($data['riderA'])
            ->getJson(route('rider.api.liveCheck'))
            ->assertOk()
            ->assertJson(['active_deliveries_count' => 1]);

        // Rider B does NOT see Rider A's assigned order
        $riderBDash = $this->actingAs($data['riderB'])->get(route('rider.dashboard'));
        $riderBDash->assertOk();
        $riderBDash->assertDontSee('DB-SYNC-0001');

        // 2. Admin updates status to Out for Delivery -> Rider A sees updated status
        $this->actingAs($data['admin'])
            ->post(route('admin.orders.updateStatus', $data['order']->id), [
                'order_status' => 'Out for Delivery',
            ])
            ->assertRedirect(route('admin.orders.show', $data['order']->id));

        $riderAAfterStatus = $this->actingAs($data['riderA'])->get(route('rider.dashboard'));
        $riderAAfterStatus->assertOk();
        $riderAAfterStatus->assertSee('DB-SYNC-0001');
        $riderAAfterStatus->assertSee('Out for Delivery');

        // 3. Admin reassigns order to Rider B -> syncs to Rider B and disappears from Rider A
        $this->actingAs($data['admin'])
            ->post(route('admin.orders.assignRider', $data['order']->id), [
                'rider_id' => $data['riderB']->id,
            ])
            ->assertRedirect(route('admin.orders.show', $data['order']->id));

        $this->assertDatabaseHas('deliveries', [
            'order_id' => $data['order']->id,
            'rider_id' => $data['riderB']->id,
        ]);

        $riderAAfterReassign = $this->actingAs($data['riderA'])->get(route('rider.dashboard'));
        $riderAAfterReassign->assertOk();
        $riderAAfterReassign->assertSee('No Active Deliveries');
        $riderAAfterReassign->assertDontSee('data-record-number="DB-SYNC-0001"', false);

        $this->actingAs($data['riderA'])
            ->getJson(route('rider.api.liveCheck'))
            ->assertOk()
            ->assertJson(['active_deliveries_count' => 0]);

        $riderBAfterReassign = $this->actingAs($data['riderB'])->get(route('rider.dashboard'));
        $riderBAfterReassign->assertOk();
        $riderBAfterReassign->assertSee('data-record-number="DB-SYNC-0001"', false);
        $riderBAfterReassign->assertSee('DB-SYNC-0001');
        $riderBAfterReassign->assertSee('Juan Dela Cruz');
        $riderBAfterReassign->assertSee('789 Poblacion Street, Trinidad, Bohol');
        $riderBAfterReassign->assertSee('Out for Delivery');

        $this->actingAs($data['riderB'])
            ->getJson(route('rider.api.liveCheck'))
            ->assertOk()
            ->assertJson(['active_deliveries_count' => 1]);
    }

    public function test_rider_dashboard_auto_syncs_pending_order_assigned_without_delivery_row(): void
    {
        $data = $this->seedScenario();

        // Simulate an order assigned directly on orders table with no deliveries row yet
        $data['order']->update(['rider_id' => $data['riderA']->id]);
        $this->assertDatabaseCount('deliveries', 0);

        $response = $this->actingAs($data['riderA'])->get(route('rider.dashboard'));
        $response->assertOk();
        $response->assertSee('DB-SYNC-0001');
        $response->assertSee('Juan Dela Cruz');
        $response->assertSee('789 Poblacion Street, Trinidad, Bohol');

        $this->assertDatabaseHas('deliveries', [
            'order_id' => $data['order']->id,
            'rider_id' => $data['riderA']->id,
        ]);
    }
}
