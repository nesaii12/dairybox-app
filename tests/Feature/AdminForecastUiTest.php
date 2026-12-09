<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Forecast;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\ForecastService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminForecastUiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $pdo = DB::connection()->getPdo();
            $pdo->sqliteCreateFunction('DATE_FORMAT', function ($date, $format) {
                if (!$date) {
                    return null;
                }
                $phpFormat = str_replace(['%Y', '%m', '%d'], ['Y', 'm', 'd'], (string) $format);
                return Carbon::parse($date)->format($phpFormat);
            }, 2);
            $pdo->sqliteCreateFunction('YEAR', fn ($date) => $date ? (int) Carbon::parse($date)->year : null, 1);
            $pdo->sqliteCreateFunction('MONTH', fn ($date) => $date ? (int) Carbon::parse($date)->month : null, 1);
        }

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

    public function test_forecast_page_ranks_highest_to_lowest_and_hides_inventory_columns(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active']);
        $category = Category::create(['category_name' => 'Graham Bar', 'status' => 'active']);

        $lowProduct = Product::create([
            'product_name' => 'Low Seller Milk',
            'category_id' => $category->id,
            'price' => 30.00,
            'milk_type' => 'Cow',
            'size' => 'Small',
            'available_sizes' => ['Small'],
            'available_milk_types' => ['Cow'],
            'shelf_life_days' => 10,
            'expiration_date' => now()->addDays(10)->toDateString(),
            'stock' => 50,
            'status' => 'active',
        ]);

        $midProduct = Product::create([
            'product_name' => 'Mid Seller Yogurt',
            'category_id' => $category->id,
            'price' => 50.00,
            'milk_type' => 'Cow',
            'size' => 'Medium',
            'available_sizes' => ['Medium'],
            'available_milk_types' => ['Cow'],
            'shelf_life_days' => 10,
            'expiration_date' => now()->addDays(10)->toDateString(),
            'stock' => 25,
            'status' => 'active',
        ]);

        $topProduct = Product::create([
            'product_name' => 'Top Seller Mango Bar',
            'category_id' => $category->id,
            'price' => 100.00,
            'milk_type' => 'Carabao',
            'size' => 'Large',
            'available_sizes' => ['Large'],
            'available_milk_types' => ['Carabao'],
            'shelf_life_days' => 10,
            'expiration_date' => now()->addDays(10)->toDateString(),
            'stock' => 10,
            'status' => 'active',
        ]);

        $nowManila = Carbon::now('Asia/Manila');
        $currentYear = (int) $nowManila->year;
        $forecastYear = $currentYear + 1;
        $targetMonth = sprintf('%04d-01', $forecastYear);

        // Seed 2025 sales so 2025–2026 forecasting period has real historical baseline data
        $order2025 = Order::create([
            'order_number' => 'DB-FC-2025',
            'customer_id' => $customer->id,
            'order_type' => 'Pickup',
            'payment_method' => 'COD',
            'payment_status' => 'Paid',
            'order_status' => 'Delivered',
            'subtotal' => 2500.00,
            'delivery_fee' => 0.00,
            'total_amount' => 2500.00,
            'delivery_address' => 'Store Pickup',
            'schedule_date' => '2025-05-15',
            'created_at' => Carbon::create(2025, 5, 15, 10, 0, 0, 'Asia/Manila'),
            'updated_at' => Carbon::create(2025, 5, 15, 10, 0, 0, 'Asia/Manila'),
        ]);

        OrderItem::create([
            'order_id' => $order2025->id,
            'product_id' => $topProduct->id,
            'quantity' => 25,
            'unit_price' => 100.00,
            'price' => 100.00,
            'subtotal' => 2500.00,
        ]);

        // Seed forecasts out of order to verify highest -> lowest sorting
        Forecast::create(['product_id' => $lowProduct->id, 'forecast_month' => $targetMonth, 'predicted_sales' => 12.0]);
        Forecast::create(['product_id' => $topProduct->id, 'forecast_month' => $targetMonth, 'predicted_sales' => 260.0]);
        Forecast::create(['product_id' => $midProduct->id, 'forecast_month' => $targetMonth, 'predicted_sales' => 80.0]);

        // Seed recent delivered sales where midProduct sold more units than topProduct to test sort=sales
        $lastMonth = $nowManila->copy()->subMonth();
        $order = Order::create([
            'order_number' => 'DB-FC-0001',
            'customer_id' => $customer->id,
            'order_type' => 'Pickup',
            'payment_method' => 'COD',
            'payment_status' => 'Paid',
            'order_status' => 'Delivered',
            'subtotal' => 4500.00,
            'delivery_fee' => 0.00,
            'total_amount' => 4500.00,
            'delivery_address' => 'Store Pickup',
            'schedule_date' => $lastMonth->toDateString(),
            'created_at' => $lastMonth,
            'updated_at' => $lastMonth,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $midProduct->id,
            'quantity' => 70,
            'unit_price' => 50.00,
            'price' => 50.00,
            'subtotal' => 3500.00,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $topProduct->id,
            'quantity' => 10,
            'unit_price' => 100.00,
            'price' => 100.00,
            'subtotal' => 1000.00,
        ]);

        $currentPeriodLabel = "{$currentYear}–{$forecastYear}";
        $futurePeriodVal = ($currentYear + 1) . '-' . ($currentYear + 2);

        // 1. Default view displays ONLY 2025–2026 and 2026–2027 (business started in 2025), hides pre-2025 & 2027–2028
        $response = $this->actingAs($admin)->get(route('admin.forecast.index'));
        $response->assertOk();
        $response->assertSee('id="forecast_period"', false);
        $response->assertSee('id="yearlyForecastChart"', false);
        $response->assertSee('id="seasonalDemandChart"', false);
        $response->assertSee("Demand Forecasting ({$currentPeriodLabel})");
        $response->assertSee('value="2025-2026"', false);
        $response->assertSee('value="' . $currentYear . '-' . $forecastYear . '"', false);
        $response->assertDontSee('value="2023-2024"', false);
        $response->assertDontSee('value="2024-2025"', false);
        $response->assertDontSee('value="' . $futurePeriodVal . '"', false);
        $response->assertDontSee('Actual Sales (Units)', false);
        $response->assertSeeInOrder([
            "{$currentPeriodLabel} Monthly Demand Forecast",
            "Seasonal Demand Pattern ({$currentPeriodLabel})",
            'Product Demand Forecast',
        ]);
        $response->assertSee('Demand Level');
        $response->assertSee('High Demand');
        $response->assertSee('Low Demand');

        // Removed inventory/clutter columns must not appear
        $response->assertDontSee('Current Stock');
        $response->assertDontSee('Additional Stock Needed');
        $response->assertDontSee('Forecasting Methodology');
        $response->assertDontSee('Risk Level Guide');
        $response->assertDontSee('Category');

        // Verify exact highest-to-lowest order in the table
        $response->assertSeeInOrder([
            'Top Seller Mango Bar',
            'Mid Seller Yogurt',
            'Low Seller Milk',
        ]);

        // 2. Selecting 2025–2026 updates both graphs, badge, summary card, and table results consistently
        $period2025Response = $this->actingAs($admin)->get(route('admin.forecast.index', ['period' => '2025-2026']));
        $period2025Response->assertOk();
        $period2025Response->assertSee('Demand Forecasting (2025–2026)');
        $period2025Response->assertSee('2025–2026 Monthly Demand Forecast');
        $period2025Response->assertSee('2025 vs 2026');
        $period2025Response->assertSee('Seasonal Demand Pattern (2025–2026)');
        $period2025Response->assertSee('Peak Season &amp; Trend (2025–2026)', false);
        $period2025Response->assertSee('Forecast (2026-01)');
        $period2025Response->assertSee('"basis_year":2025', false);
        $period2025Response->assertSee('"year":2026', false);
        $period2025Response->assertDontSee('Actual Sales (Units)', false);

        // 3. Invalid pre-2025 (2024-2025), duplicate (2025-2025), and future (2027-2028) periods fall back to current period
        foreach (['2024-2025', '2025-2025', $futurePeriodVal] as $invalidPeriod) {
            $clampedResponse = $this->actingAs($admin)->get(route('admin.forecast.index', ['period' => $invalidPeriod]));
            $clampedResponse->assertOk();
            $clampedResponse->assertSee("Demand Forecasting ({$currentPeriodLabel})");
        }

        // 4. Sort by Highest Sales: midProduct (70 units) -> topProduct (10 units) -> lowProduct (0 units)
        $salesSorted = $this->actingAs($admin)->get(route('admin.forecast.index', [
            'period' => "{$currentYear}-{$forecastYear}",
            'target_month' => $targetMonth,
            'sort' => 'sales',
        ]));
        $salesSorted->assertOk();
        $salesSorted->assertSeeInOrder([
            'Mid Seller Yogurt',
            'Top Seller Mango Bar',
            'Low Seller Milk',
        ]);
    }
}
