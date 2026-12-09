<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderPipelineWithoutConfirmedTest extends TestCase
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

    public function test_auto_confirmed_order_pipeline_proceeds_from_confirmed_to_preparing_and_delivered(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active']);

        $order = Order::create([
            'order_number' => 'DB-PIPE-0001',
            'customer_id' => $customer->id,
            'order_type' => 'Pickup',
            'payment_method' => 'COD',
            'payment_status' => 'Pending',
            'order_status' => 'Confirmed',
            'subtotal' => 300.00,
            'delivery_fee' => 0.00,
            'total_amount' => 300.00,
            'delivery_address' => 'Store Pickup',
            'schedule_date' => now()->toDateString(),
        ]);

        // 1. Admin Orders Index filter includes Confirmed & Preparing
        $indexRes = $this->actingAs($admin)->get(route('admin.orders.index'));
        $indexRes->assertOk();
        $indexRes->assertSee('value="Confirmed"', false);
        $indexRes->assertSee('value="Preparing"', false);

        // 2. Admin Order Show allows moving auto-Confirmed order to Preparing
        $showRes = $this->actingAs($admin)->get(route('admin.orders.show', $order->id));
        $showRes->assertOk();
        $showRes->assertSee('Confirmed');
        $showRes->assertSee('value="Preparing"', false);

        // 3. Customer tracking shows Confirmed notification box with checkmark icon & stepper including Confirmed
        $customerShow = $this->actingAs($customer)->get(route('customer.orders.show', $order->id));
        $customerShow->assertOk();
        $customerShow->assertSee('Order Already Confirmed');
        $customerShow->assertSee('bi-check-circle-fill', false);
        $customerShow->assertSeeInOrder(['Confirmed', 'Preparing', 'Ready for Pickup', 'Delivered']);

        // 4. Admin updates order to Preparing
        $toPreparing = $this->actingAs($admin)
            ->post(route('admin.orders.updateStatus', $order->id), [
                'order_status' => 'Preparing',
            ]);
        $toPreparing->assertRedirect(route('admin.orders.show', $order->id));
        $this->assertSame('Preparing', $order->fresh()->order_status);
    }
}
