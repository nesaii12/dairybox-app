<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Delivery;
use App\Models\Forecast;
use App\Models\Order;
use App\Models\OrderRescheduleRequest;
use App\Models\User;
use App\Services\ForecastService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderRescheduleTest extends TestCase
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

    private function seedActorsAndOrder(string $orderStatus = 'Out for Delivery'): array
    {
        $admin = User::factory()->create(['name' => 'Admin DairyBox', 'role' => 'admin', 'status' => 'active']);
        $customer = User::factory()->create(['name' => 'Ian Customer', 'role' => 'customer', 'status' => 'active']);
        $rider = User::factory()->create(['name' => 'Marco Rider', 'role' => 'rider', 'status' => 'active']);

        $origDate = Carbon::now('Asia/Manila')->addDay()->toDateString();

        $order = Order::create([
            'order_number' => 'DB-RSCH-0001',
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'order_type' => 'Delivery',
            'payment_method' => 'COD',
            'payment_status' => 'Pending',
            'order_status' => $orderStatus,
            'subtotal' => 350.00,
            'delivery_fee' => 25.00,
            'total_amount' => 375.00,
            'delivery_address' => 'Poblacion, Trinidad',
            'schedule_date' => $origDate,
            'schedule_time' => '09:00',
        ]);

        Delivery::create([
            'order_id' => $order->id,
            'rider_id' => $rider->id,
            'delivery_status' => $orderStatus === 'Delivered' ? 'Delivered' : 'Out for Delivery',
        ]);

        return compact('admin', 'customer', 'rider', 'order', 'origDate');
    }

    public function test_customer_requests_reschedule_and_admin_approves_updating_schedule_and_notifying_both_customer_and_rider(): void
    {
        ['admin' => $admin, 'customer' => $customer, 'rider' => $rider, 'order' => $order] = $this->seedActorsAndOrder('Out for Delivery');

        $newDate = Carbon::now('Asia/Manila')->addDays(3)->toDateString();
        $newDateFormatted = Carbon::parse($newDate)->format('M d, Y');

        // 1. Customer sees Reschedule Order button and submits request
        $customerShow = $this->actingAs($customer)->get(route('customer.orders.show', $order->id));
        $customerShow->assertOk();
        $customerShow->assertSee('Reschedule Order');

        $reqRes = $this->actingAs($customer)->post(route('customer.orders.reschedule', $order->id), [
            'requested_schedule_date' => $newDate,
            'requested_schedule_time' => '15:30',
            'reason' => 'Not home in the morning',
        ]);
        $reqRes->assertRedirect(route('customer.orders.show', $order->id));

        $reschedule = OrderRescheduleRequest::latest('id')->firstOrFail();
        $this->assertSame('pending', $reschedule->status);

        // Admin receives reschedule request notification
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'title' => 'Order Reschedule Request',
        ]);

        // Admin Dashboard displays the pending reschedule request
        $adminDash = $this->actingAs($admin)->get(route('admin.dashboard'));
        $adminDash->assertOk();
        $adminDash->assertSee('Order Reschedule Requests');
        $adminDash->assertSee('DB-RSCH-0001');
        $adminDash->assertSee($newDateFormatted);

        // 2. Admin approves the reschedule request
        $approveRes = $this->actingAs($admin)->post(route('admin.orders.reschedule.approve', $reschedule->id), [
            'admin_note' => 'Afternoon slot confirmed.',
        ]);
        $approveRes->assertRedirect();

        $order->refresh();
        $reschedule->refresh();

        $this->assertSame('approved', $reschedule->status);
        $this->assertSame($newDate, $order->schedule_date->toDateString());
        $this->assertSame('15:30', $order->schedule_time);

        // Both Customer and Rider receive notifications
        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'title' => 'Order Reschedule Approved',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $rider->id,
            'title' => 'Delivery Schedule Updated',
        ]);

        // Updated schedule & reschedule status are shown clearly in Customer, Admin, and Rider dashboards
        $customerOrders = $this->actingAs($customer)->get(route('customer.orders.index'));
        $customerOrders->assertOk();
        $customerOrders->assertSee('Reschedule Approved');
        $customerOrders->assertSee($newDateFormatted);
        $customerOrders->assertSee('03:30 PM');

        $riderDash = $this->actingAs($rider)->get(route('rider.dashboard'));
        $riderDash->assertOk();
        $riderDash->assertSee('Rescheduled');
        $riderDash->assertSee($newDateFormatted);
        $riderDash->assertSee('03:30 PM');
    }

    public function test_admin_can_reject_reschedule_keeping_original_schedule_and_notifying_customer(): void
    {
        ['admin' => $admin, 'customer' => $customer, 'order' => $order, 'origDate' => $origDate] = $this->seedActorsAndOrder('Preparing');

        $newDate = Carbon::now('Asia/Manila')->addDays(4)->toDateString();

        $this->actingAs($customer)->post(route('customer.orders.reschedule', $order->id), [
            'requested_schedule_date' => $newDate,
            'requested_schedule_time' => '16:00',
            'reason' => 'Travel conflict',
        ]);

        $reschedule = OrderRescheduleRequest::latest('id')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.orders.reschedule.reject', $reschedule->id), [
            'admin_note' => 'Rider fully booked on that day.',
        ])->assertRedirect();

        $order->refresh();
        $reschedule->refresh();

        $this->assertSame('rejected', $reschedule->status);
        $this->assertSame($origDate, $order->schedule_date->toDateString());
        $this->assertSame('09:00', $order->schedule_time);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'title' => 'Order Reschedule Rejected',
        ]);

        $customerShow = $this->actingAs($customer)->get(route('customer.orders.show', $order->id));
        $customerShow->assertOk();
        $customerShow->assertSee('Reschedule Rejected');
    }

    public function test_delivered_orders_cannot_be_rescheduled(): void
    {
        ['customer' => $customer, 'order' => $order] = $this->seedActorsAndOrder('Delivered');

        $customerShow = $this->actingAs($customer)->get(route('customer.orders.show', $order->id));
        $customerShow->assertOk();
        $customerShow->assertDontSee('Reschedule Order');

        $res = $this->actingAs($customer)->post(route('customer.orders.reschedule', $order->id), [
            'requested_schedule_date' => Carbon::now('Asia/Manila')->addDays(2)->toDateString(),
            'requested_schedule_time' => '14:00',
        ]);

        $res->assertRedirect();
        $res->assertSessionHas('error');
        $this->assertSame(0, OrderRescheduleRequest::count());
    }

    public function test_reschedule_enforces_store_operating_hours_and_blocks_past_dates_and_elapsed_slots(): void
    {
        // Freeze time at 2026-12-02 10:30 AM Asia/Manila (mid-morning during store hours)
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 30, 0, 'Asia/Manila'));

        try {
            ['customer' => $customer, 'order' => $order] = $this->seedActorsAndOrder('Preparing');

            // 1. Past date (yesterday) is rejected
            $this->actingAs($customer)->post(route('customer.orders.reschedule', $order->id), [
                'requested_schedule_date' => '2026-12-01',
                'requested_schedule_time' => '10:00',
            ])->assertSessionHasErrors('requested_schedule_date');

            // 2. Time before 8:00 AM is rejected
            $this->actingAs($customer)->post(route('customer.orders.reschedule', $order->id), [
                'requested_schedule_date' => '2026-12-03',
                'requested_schedule_time' => '07:30',
            ])->assertSessionHasErrors('requested_schedule_time');

            // 3. Time after 5:00 PM is rejected
            $this->actingAs($customer)->post(route('customer.orders.reschedule', $order->id), [
                'requested_schedule_date' => '2026-12-03',
                'requested_schedule_time' => '17:30',
            ])->assertSessionHasErrors('requested_schedule_time');

            // 4. Past time slot on current date (09:00 when it is 10:30 AM) is rejected
            $this->actingAs($customer)->post(route('customer.orders.reschedule', $order->id), [
                'requested_schedule_date' => '2026-12-02',
                'requested_schedule_time' => '09:00',
            ])->assertSessionHasErrors('requested_schedule_time');

            $this->assertSame(0, OrderRescheduleRequest::count());

            // 5. After 5:00 PM (10:15 PM), current date has no remaining slots and min date becomes tomorrow
            Carbon::setTestNow(Carbon::create(2026, 12, 2, 22, 15, 0, 'Asia/Manila'));

            $pageAfterHours = $this->actingAs($customer)->get(route('customer.orders.show', $order->id));
            $pageAfterHours->assertOk();
            $pageAfterHours->assertSee('min="2026-12-03"', false);
            $pageAfterHours->assertSee('Store hours for today (8:00 AM – 5:00 PM) have ended');

            $this->actingAs($customer)->post(route('customer.orders.reschedule', $order->id), [
                'requested_schedule_date' => '2026-12-02',
                'requested_schedule_time' => '08:00',
            ])->assertSessionHasErrors('requested_schedule_date');

            // 6. Tomorrow at 08:00 AM (within 8:00 AM - 5:00 PM) succeeds
            $this->actingAs($customer)->post(route('customer.orders.reschedule', $order->id), [
                'requested_schedule_date' => '2026-12-03',
                'requested_schedule_time' => '08:00',
            ])->assertRedirect(route('customer.orders.show', $order->id))
              ->assertSessionHasNoErrors();

            $this->assertSame(1, OrderRescheduleRequest::count());
        } finally {
            Carbon::setTestNow();
        }
    }
}
