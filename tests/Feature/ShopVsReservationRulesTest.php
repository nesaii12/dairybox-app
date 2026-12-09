<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\User;
use App\Services\InventoryService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShopVsReservationRulesTest extends TestCase
{
    protected User $customer;
    protected Product $milk;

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

        $this->customer = User::factory()->create([
            'name' => 'Elena Customer',
            'phone' => '09175559999',
            'role' => 'customer',
            'status' => 'active',
        ]);

        $category = Category::create(['category_name' => 'Fresh Milk', 'status' => 'active']);
        $this->milk = Product::create([
            'category_id' => $category->id,
            'product_name' => 'Pasteurized Fresh Milk',
            'milk_type' => 'Carabao',
            'size' => 'Medium',
            'available_sizes' => ['Small', 'Medium', 'Large'],
            'available_milk_types' => ['Cow', 'Carabao'],
            'price' => 50.00,
            'stock' => 0,
            'reserved_stock' => 0,
            'manufacturing_date' => '2026-12-01',
            'expiration_date' => '2026-12-25',
            'status' => 'active',
        ]);

        InventoryService::addStock($this->milk->id, 10, '2026-12-25', 'Initial Stock', '2026-12-01');
    }

    public function test_shop_and_reservations_show_same_product_info_with_select_all_delete_and_different_stock_limits(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 09:00:00', 'Asia/Manila'));

        try {
            // 1. Both Shop and Reservations display Product Name, Price, and Available Stock (10 pcs)
            $shopRes = $this->actingAs($this->customer)->get(route('customer.catalog'));
            $shopRes->assertOk()
                ->assertSee('Pasteurized Fresh Milk')
                ->assertSee('₱50.00')
                ->assertSee('Available Stock: 10 pcs');

            // Reservations displays essential details + Select All checkbox + Delete button + per-row checkbox
            $reserveRes = $this->actingAs($this->customer)->get(route('customer.reservations.create'));
            $reserveRes->assertOk()
                ->assertSee('Pasteurized Fresh Milk')
                ->assertSee('₱50.00')
                ->assertSee('Available Stock: 10 pcs')
                ->assertSee('Available Stock')
                ->assertSee('Requested Quantity')
                ->assertSee('Preparation Time')
                ->assertSee('Estimated Delivery Time')
                ->assertSee('Select All')
                ->assertSee('custSelectAllProducts', false)
                ->assertSee('custDeleteSelectedBtn', false)
                ->assertSee('row-select-checkbox', false)
                ->assertSee('Delete')
                ->assertDontSee('Shop vs. Reservations')
                ->assertDontSee('custStockWarning');

            // 2. Shop BLOCKS ordering more than available stock (25 pcs > 10 pcs)
            $shopExceed = $this->actingAs($this->customer)
                ->post(route('customer.cart.add', $this->milk->id), [
                    'quantity' => 25,
                    'milk_type' => 'Carabao',
                    'size' => 'Medium',
                ]);
            $shopExceed->assertSessionHas('error');

            // 3. Reservations ALLOWS ordering more than available stock (100 pcs > 10 pcs)
            // With 10 available and 100 reserved (90 needed) -> 3 hours -> 09:00 + 3h = 12:00 PM
            $reserveExceed = $this->actingAs($this->customer)
                ->post(route('customer.reservations.store'), [
                    'customer_name' => 'Elena Customer',
                    'contact_number' => '09175559999',
                    'items' => [[
                        'product_id' => $this->milk->id,
                        'size' => 'Medium',
                        'quantity' => 100,
                    ]],
                    'pickup_date' => '2026-12-04',
                    'pickup_time' => '12:00',
                    'fulfillment_type' => 'Delivery',
                    'delivery_address' => 'Brgy. Poblacion, Trinidad, Bohol',
                    'downpayment_method' => 'Cash at Store',
                ]);

            $reserveExceed->assertRedirect();
            $this->assertDatabaseHas('reservations', [
                'customer_id' => $this->customer->id,
                'quantity' => 100,
                'fulfillment_type' => 'Delivery',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_low_stock_10_pcs_applies_2h_3h_5h_prep_times_and_next_day_rollover(): void
    {
        // Product has 10 available stock. At 10:00 AM:
        // - 40–70 reserved (30–60 needed)   -> 2 hours -> 12:00 PM
        // - 71–100 reserved (61–90 needed)  -> 3 hours -> 1:00 PM
        // - 300–400 reserved (290–390 needed) -> 5 hours -> 3:00 PM
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00', 'Asia/Manila'));

        try {
            $cases = [
                [40, 30, 10, 120, '2 hours', '12:00'],
                [70, 60, 10, 120, '2 hours', '12:00'],
                [75, 65, 10, 180, '3 hours', '13:00'],
                [100, 90, 10, 180, '3 hours', '13:00'],
                [300, 290, 10, 300, '5 hours', '15:00'],
                [400, 390, 10, 300, '5 hours', '15:00'],
            ];

            foreach ($cases as [$qty, $shortage, $avail, $expectedMins, $expectedLabel, $expectedSlot]) {
                $sched = Reservation::calculateRecommendedSchedule($qty, null, true, $shortage, $avail);
                $this->assertSame($expectedMins, $sched['preparation_minutes'], "Failed prep minutes for qty {$qty}");
                $this->assertSame($expectedLabel, $sched['preparation_label'], "Failed prep label for qty {$qty}");
                $this->assertFalse($sched['moved_to_next_day']);
                $this->assertSame('2026-12-04', $sched['date']);
                $this->assertSame($expectedSlot, $sched['time']);
            }

            // 50 pcs with 10 available (2h prep -> 12:00 PM): 11:30 rejected, 12:00 succeeds
            $this->actingAs($this->customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Elena Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->milk->id, 'size' => 'Medium', 'quantity' => 50]],
                'pickup_date' => '2026-12-04',
                'pickup_time' => '11:30',
                'fulfillment_type' => 'Delivery',
                'delivery_address' => 'Brgy. Centro',
                'downpayment_method' => 'Cash at Store',
            ])->assertSessionHasErrors('pickup_time');

            $this->actingAs($this->customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Elena Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->milk->id, 'size' => 'Medium', 'quantity' => 50]],
                'pickup_date' => '2026-12-04',
                'pickup_time' => '12:00',
                'fulfillment_type' => 'Delivery',
                'delivery_address' => 'Brgy. Centro',
                'downpayment_method' => 'Cash at Store',
            ])->assertRedirect();

            // 350 pcs with 10 available (5h prep -> 3:00 PM): 2:30 rejected, 3:00 succeeds
            $this->actingAs($this->customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Elena Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->milk->id, 'size' => 'Medium', 'quantity' => 350]],
                'pickup_date' => '2026-12-04',
                'pickup_time' => '14:30',
                'fulfillment_type' => 'Pickup',
                'downpayment_method' => 'Cash at Store',
            ])->assertSessionHasErrors('pickup_time');

            $this->actingAs($this->customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Elena Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->milk->id, 'size' => 'Medium', 'quantity' => 350]],
                'pickup_date' => '2026-12-04',
                'pickup_time' => '15:00',
                'fulfillment_type' => 'Pickup',
                'downpayment_method' => 'Cash at Store',
            ])->assertRedirect();

            // At 3:30 PM, 50 pcs (2 hrs -> 5:30 PM > 5:00 PM closing) automatically rolls over to next opening day (Dec 5, 8:00 AM)
            Carbon::setTestNow(Carbon::parse('2026-12-04 15:30:00', 'Asia/Manila'));
            $rollover50 = Reservation::calculateRecommendedSchedule(50, null, true, 40, 10);
            $this->assertTrue($rollover50['moved_to_next_day']);
            $this->assertSame('2026-12-05', $rollover50['date']);
            $this->assertSame('08:00', $rollover50['time']);

            $this->actingAs($this->customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Elena Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->milk->id, 'size' => 'Medium', 'quantity' => 50]],
                'pickup_date' => '2026-12-04',
                'pickup_time' => '17:00',
                'fulfillment_type' => 'Delivery',
                'delivery_address' => 'Brgy. Centro',
                'downpayment_method' => 'Cash at Store',
            ])->assertSessionHasErrors('pickup_date');

            $this->actingAs($this->customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Elena Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->milk->id, 'size' => 'Medium', 'quantity' => 50]],
                'pickup_date' => '2026-12-05',
                'pickup_time' => '08:00',
                'fulfillment_type' => 'Delivery',
                'delivery_address' => 'Brgy. Centro',
                'downpayment_method' => 'Cash at Store',
            ])->assertRedirect();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_300_available_stock_250_reserved_is_30_minutes_and_350_reserved_is_1_hour_for_both_pickup_and_delivery(): void
    {
        // Replenish stock so product has 300 total available stock (10 existing + 290 added)
        InventoryService::addStock($this->milk->id, 290, '2026-12-25', 'Restock Batch', '2026-12-02');
        $this->assertSame(300, InventoryService::getAvailableStock($this->milk->fresh()));

        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00', 'Asia/Manila'));

        try {
            // 1. 250 reserved out of 300 available (0 additional needed) -> 30 minutes (10:30 AM)
            $inStockSched = Reservation::calculateRecommendedSchedule(250, null, false, 0, 300);
            $this->assertSame(30, $inStockSched['preparation_minutes']);
            $this->assertSame('30 minutes', $inStockSched['preparation_label']);
            $this->assertSame('10:30', $inStockSched['time']);

            $this->actingAs($this->customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Elena Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->milk->id, 'size' => 'Medium', 'quantity' => 250]],
                'pickup_date' => '2026-12-04',
                'pickup_time' => '10:30',
                'fulfillment_type' => 'Delivery',
                'delivery_address' => 'Brgy. Poblacion',
                'downpayment_method' => 'Cash at Store',
            ])->assertRedirect();

            $this->actingAs($this->customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Elena Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->milk->id, 'size' => 'Medium', 'quantity' => 250]],
                'pickup_date' => '2026-12-04',
                'pickup_time' => '10:30',
                'fulfillment_type' => 'Pickup',
                'downpayment_method' => 'Cash at Store',
            ])->assertRedirect();

            // 2. 350 reserved out of 300 available (only 50 additional needed) -> 1 hour (11:00 AM) for BOTH Delivery & Pickup
            $shortage50Sched = Reservation::calculateRecommendedSchedule(350, null, true, 50, 300);
            $this->assertSame(60, $shortage50Sched['preparation_minutes']);
            $this->assertSame('1 hour', $shortage50Sched['preparation_label']);
            $this->assertSame('11:00', $shortage50Sched['time']);

            // 10:30 AM rejected (less than 1 hour); 11:00 AM succeeds for both Delivery and Pickup
            $this->actingAs($this->customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Elena Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->milk->id, 'size' => 'Medium', 'quantity' => 350]],
                'pickup_date' => '2026-12-04',
                'pickup_time' => '10:30',
                'fulfillment_type' => 'Delivery',
                'delivery_address' => 'Brgy. Poblacion',
                'downpayment_method' => 'Cash at Store',
            ])->assertSessionHasErrors('pickup_time');

            $this->actingAs($this->customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Elena Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->milk->id, 'size' => 'Medium', 'quantity' => 350]],
                'pickup_date' => '2026-12-04',
                'pickup_time' => '11:00',
                'fulfillment_type' => 'Delivery',
                'delivery_address' => 'Brgy. Poblacion',
                'downpayment_method' => 'Cash at Store',
            ])->assertRedirect();

            $this->actingAs($this->customer)->post(route('customer.reservations.store'), [
                'customer_name' => 'Elena Customer',
                'contact_number' => '09175559999',
                'items' => [['product_id' => $this->milk->id, 'size' => 'Medium', 'quantity' => 350]],
                'pickup_date' => '2026-12-04',
                'pickup_time' => '11:00',
                'fulfillment_type' => 'Pickup',
                'downpayment_method' => 'Cash at Store',
            ])->assertRedirect();
        } finally {
            Carbon::setTestNow();
        }
    }
}
