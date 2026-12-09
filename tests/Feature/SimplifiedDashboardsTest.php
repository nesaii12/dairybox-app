<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Forecast;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SimplifiedDashboardsTest extends TestCase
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

    public function test_admin_customer_and_rider_dashboards_render_cleanly_without_clutter(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active']);
        $rider = User::factory()->create(['role' => 'rider', 'status' => 'active']);

        $category = Category::create(['category_name' => 'Milk', 'status' => 'active']);
        $product = Product::create([
            'product_name' => 'Fresh Milk',
            'category_id' => $category->id,
            'price' => 30.00,
            'milk_type' => 'Cow',
            'size' => 'Small',
            'available_sizes' => ['Small', 'Medium', 'Large'],
            'available_milk_types' => ['Cow', 'Carabao'],
            'shelf_life_days' => 10,
            'expiration_date' => now()->addDays(7)->toDateString(),
            'status' => 'active',
        ]);

        // Pre-seed forecast for rolling target month so SQLite test skips MySQL YEAR()
        Forecast::create([
            'product_id' => $product->id,
            'forecast_month' => now()->addMonth()->format('Y-m'),
            'predicted_sales' => 25,
        ]);

        // 1. Admin Dashboard
        $adminResponse = $this->actingAs($admin)->get(route('admin.dashboard'));
        $adminResponse->assertOk();
        $adminResponse->assertSee('Total Revenue');
        $adminResponse->assertSee('Total Orders');
        $adminResponse->assertSee('Active Products');
        $adminResponse->assertSee('Monthly Revenue');
        $adminResponse->assertSee('Top Products');
        $adminResponse->assertSee('Best sellers by units sold');
        $adminResponse->assertDontSee('id="productsChart"', false);
        $adminResponse->assertSee('Recent Orders');
        $adminResponse->assertSee('Reservation Management');
        $adminResponse->assertSee('Demand Forecast');
        $adminResponse->assertSee('New Walk-in Sale');

        // 2. Customer Home, Shop, and My Orders
        $homeResponse = $this->actingAs($customer)->get(route('home'));
        $homeResponse->assertOk();
        $homeResponse->assertSee('Shop Now');
        $homeResponse->assertSee('My Orders');
        $homeResponse->assertDontSee('2,400+ families');
        $homeResponse->assertDontSee('Subscribe to a weekly DairyBox');

        $shopResponse = $this->actingAs($customer)->get(route('customer.catalog'));
        $shopResponse->assertOk();
        $shopResponse->assertSee('Shop');

        $ordersResponse = $this->actingAs($customer)->get(route('customer.orders.index'));
        $ordersResponse->assertOk();
        $ordersResponse->assertSee('My Orders');
        $ordersResponse->assertSee('Shop Products');

        // 3. Rider Dashboard
        $riderResponse = $this->actingAs($rider)->get(route('rider.dashboard'));
        $riderResponse->assertOk();
        $riderResponse->assertSee('Active Deliveries');
        $riderResponse->assertSee('Deliveries');
        $riderResponse->assertSee('History');
        $riderResponse->assertDontSee('09:41');

        // 4. Simplified Admin Management Screens render cleanly with clear labels and live KPIs
        $this->actingAs($admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Total Orders')
            ->assertSee('Out for Delivery')
            ->assertSee('Completed')
            ->assertSee('Order &amp; Schedule', false)
            ->assertDontSee('progress pipelines');

        $this->actingAs($admin)
            ->get(route('admin.deliveries.index'))
            ->assertOk()
            ->assertSee('Deliveries')
            ->assertSee('Out for Delivery')
            ->assertSee('Delivered Today');

        $this->actingAs($admin)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Categories')
            ->assertSee('Add Category');

        $this->actingAs($admin)
            ->get(route('admin.customers.index'))
            ->assertOk()
            ->assertSee('Customers')
            ->assertSee('Total Customers');

        $this->actingAs($admin)
            ->get(route('admin.riders.index'))
            ->assertOk()
            ->assertSee('Riders')
            ->assertSee('Add Rider')
            ->assertSee('Active Riders');

        $this->actingAs($admin)
            ->get(route('admin.inventory.index'))
            ->assertOk()
            ->assertSee('Inventory')
            ->assertSee('Stock Overview');
    }
}
