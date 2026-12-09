<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BatchInventoryTrackingTest extends TestCase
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

    private function createAdminAndProduct(): array
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $category = Category::create([
            'category_name' => 'Graham Bars',
            'status' => 'active',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'product_name' => 'Cookies & Cream Graham Bar',
            'description' => 'Fresh dairy graham bar',
            'milk_type' => 'Cow',
            'size' => 'Medium',
            'price' => 65.00,
            'stock' => 0,
            'status' => 'active',
        ]);

        return compact('admin', 'product');
    }

    public function test_admin_adding_stock_records_separate_batches_with_real_time_stock_in_and_auto_expiry(): void
    {
        ['admin' => $admin, 'product' => $product] = $this->createAdminAndProduct();

        $todayManila = now('Asia/Manila')->toDateString();
        $autoExpiryGraham = now('Asia/Manila')->addDays(30)->toDateString();

        // Add first batch without manually passing stock_in_date or expiration_date
        $firstResponse = $this->actingAs($admin)->post(route('admin.inventory.adjust'), [
            'product_id' => $product->id,
            'adjustment_type' => 'in',
            'quantity' => 25,
            'batch_number' => 'BATCH-OLD-001',
            'remarks' => 'First delivery intake',
        ]);

        $firstResponse->assertRedirect(route('admin.inventory.index'));
        $firstResponse->assertSessionHasNoErrors();

        // Add second batch without batch_number -> auto-generated separately with real-time timestamp & 30d Graham Bar expiry
        $secondResponse = $this->actingAs($admin)->post(route('admin.inventory.adjust'), [
            'product_id' => $product->id,
            'adjustment_type' => 'in',
            'quantity' => 15,
            'batch_number' => '',
            'remarks' => 'Second delivery intake',
        ]);

        $secondResponse->assertRedirect(route('admin.inventory.index'));
        $secondResponse->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertEquals(40, $product->stock);

        $batches = Inventory::where('product_id', $product->id)
            ->where('stock_in', '>', 0)
            ->orderBy('id', 'asc')
            ->get();

        $this->assertCount(2, $batches);

        $firstBatch = $batches[0];
        $secondBatch = $batches[1];

        $this->assertSame('BATCH-OLD-001', $firstBatch->batch_number);
        $this->assertSame($todayManila, $firstBatch->stock_in_date->toDateString());
        $this->assertSame($autoExpiryGraham, $firstBatch->expiration_date->toDateString());
        $this->assertEquals(25, $firstBatch->stock_in);
        $this->assertEquals(25, $firstBatch->remaining_stock);

        $this->assertNotEmpty($secondBatch->batch_number);
        $this->assertNotSame($firstBatch->batch_number, $secondBatch->batch_number);
        $this->assertStringStartsWith('BATCH-' . now('Asia/Manila')->format('Ymd') . '-', $secondBatch->batch_number);
        $this->assertSame($todayManila, $secondBatch->stock_in_date->toDateString());
        $this->assertSame($autoExpiryGraham, $secondBatch->expiration_date->toDateString());
        $this->assertEquals(15, $secondBatch->stock_in);
        $this->assertEquals(15, $secondBatch->remaining_stock);

        // Verify Inventory Overview displays both batches separately with remaining stock & real-time timestamp
        $indexResponse = $this->actingAs($admin)->get(route('admin.inventory.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('BATCH-OLD-001');
        $indexResponse->assertSee($secondBatch->batch_number);
        $indexResponse->assertSee('25 left');
        $indexResponse->assertSee('15 left');
        $indexResponse->assertSee(\Carbon\Carbon::parse($todayManila)->format('M d, Y'));
        $indexResponse->assertSee('Oldest');
        $indexResponse->assertSee('Newest');
        $indexResponse->assertSee('2 active batches');
        $indexResponse->assertDontSee('Stock Breakdown');
        $indexResponse->assertDontSee('/ 100');
        $indexResponse->assertDontSee('Over 100 Limit');
        $indexResponse->assertDontSee('At Limit');
    }

    public function test_fifo_deduction_prioritizes_older_stock_in_date_and_updates_batch_remaining_stock(): void
    {
        ['product' => $product] = $this->createAdminAndProduct();

        $newerDate = now('Asia/Manila')->toDateString();
        $olderDate = now('Asia/Manila')->subDays(7)->toDateString();
        $expiry = now('Asia/Manila')->addDays(20)->toDateString();

        // Insert newer batch first, then backdated older batch to prove stock_in_date controls FIFO order
        $newerBatch = InventoryService::addStock($product->id, 20, $expiry, 'Newer batch', $newerDate, true, $newerDate, 'BATCH-NEW-002');
        $olderBatch = InventoryService::addStock($product->id, 10, $expiry, 'Older batch', $olderDate, true, $olderDate, 'BATCH-OLD-001');

        // Deduct 14 units: should fully deplete BATCH-OLD-001 (10) and take 4 from BATCH-NEW-002 (leaving 16)
        InventoryService::deductStock($product->id, 14, 'Order deduction test');

        $olderBatch->refresh();
        $newerBatch->refresh();
        $product->refresh();

        $this->assertEquals(0, $olderBatch->remaining_stock);
        $this->assertEquals(10, $olderBatch->stock_out);

        $this->assertEquals(16, $newerBatch->remaining_stock);
        $this->assertEquals(4, $newerBatch->stock_out);

        $this->assertEquals(16, $product->stock);

        // Stock-out logs carry the consumed batch numbers
        $this->assertDatabaseHas('inventories', [
            'product_id' => $product->id,
            'batch_number' => 'BATCH-OLD-001',
            'stock_in' => 0,
            'stock_out' => 10,
        ]);
        $this->assertDatabaseHas('inventories', [
            'product_id' => $product->id,
            'batch_number' => 'BATCH-NEW-002',
            'stock_in' => 0,
            'stock_out' => 4,
        ]);
    }

    public function test_duplicate_batch_number_for_same_product_is_rejected(): void
    {
        ['admin' => $admin, 'product' => $product] = $this->createAdminAndProduct();

        $today = now('Asia/Manila')->toDateString();
        $expiry = now('Asia/Manila')->addDays(14)->toDateString();

        InventoryService::addStock($product->id, 10, $expiry, 'First batch', $today, true, $today, 'BATCH-DUP-001');

        $response = $this->actingAs($admin)->post(route('admin.inventory.adjust'), [
            'product_id' => $product->id,
            'adjustment_type' => 'in',
            'quantity' => 5,
            'batch_number' => 'BATCH-DUP-001',
            'stock_in_date' => $today,
            'manufacturing_date' => $today,
            'expiration_date' => $expiry,
            'remarks' => 'Attempted duplicate batch',
        ]);

        $response->assertSessionHasErrors(['batch_number']);
        $this->assertEquals(10, $product->fresh()->stock);
    }

    public function test_nearest_expiry_in_dashboard_and_inventory_lists_upcoming_batches_soonest_first(): void
    {
        ['admin' => $admin, 'product' => $firstProduct] = $this->createAdminAndProduct();

        $secondProduct = Product::create([
            'category_id' => $firstProduct->category_id,
            'product_name' => 'Pasteurized Ube Milk',
            'description' => 'Fresh ube milk',
            'milk_type' => 'Cow',
            'size' => 'Small',
            'price' => 45.00,
            'stock' => 0,
            'status' => 'active',
        ]);

        $today = now('Asia/Manila')->toDateString();
        $expSoon = now('Asia/Manila')->addDays(8)->toDateString();
        $expLater = now('Asia/Manila')->addDays(20)->toDateString();
        $expPast = now('Asia/Manila')->subDays(2)->toDateString();

        // Add batches: one expiring in 20 days, one in 8 days, and one already expired
        InventoryService::addStock($firstProduct->id, 18, $expLater, 'Later batch', $today, true, $today, 'BATCH-LATER-020');
        InventoryService::addStock($secondProduct->id, 42, $expSoon, 'Soonest batch', $today, true, $today, 'BATCH-SOON-008');
        InventoryService::addStock($firstProduct->id, 5, $expPast, 'Expired batch', now('Asia/Manila')->subDays(10)->toDateString(), true, now('Asia/Manila')->subDays(10)->toDateString(), 'BATCH-PAST-001');

        // Pre-seed forecast so Admin Dashboard renders smoothly in SQLite test DB
        \App\Models\Forecast::create([
            'product_id' => $firstProduct->id,
            'forecast_month' => \App\Services\ForecastService::getRollingWindow()['target_year'] . '-01',
            'predicted_sales' => 25,
        ]);

        // 1. Admin Dashboard shows Nearest Expiry alert + modal list with soonest batch first and excludes expired batch
        $dashboardResponse = $this->actingAs($admin)->get(route('admin.dashboard'));
        $dashboardResponse->assertOk();
        $dashboardResponse->assertSee('Nearest Expiry');
        $dashboardResponse->assertSee('nearestExpiryModal', false);
        $dashboardResponse->assertSee('Batch Number');
        $dashboardResponse->assertSee('Stock Quantity');
        $dashboardResponse->assertSee('Expiration Date');
        $dashboardResponse->assertSeeInOrder([
            'Pasteurized Ube Milk',
            'BATCH-SOON-008',
            '42 units',
            \Carbon\Carbon::parse($expSoon)->format('M d, Y'),
            'Cookies &amp; Cream Graham Bar',
            'BATCH-LATER-020',
            '18 units',
            \Carbon\Carbon::parse($expLater)->format('M d, Y'),
        ], false);
        $dashboardResponse->assertDontSee('BATCH-PAST-001');

        // 2. Inventory Management Nearest Expiry filter lists upcoming batches soonest first
        $inventoryResponse = $this->actingAs($admin)->get(route('admin.inventory.index', ['filter' => 'near_expiry']));
        $inventoryResponse->assertOk();
        $inventoryResponse->assertSee('Nearest Expiry');
        $inventoryResponse->assertSee('Batch Number');
        $inventoryResponse->assertSee('Stock Quantity');
        $inventoryResponse->assertSee('Expiration Date');
        $inventoryResponse->assertSeeInOrder([
            'Pasteurized Ube Milk',
            'BATCH-SOON-008',
            '42 units',
            \Carbon\Carbon::parse($expSoon)->format('M d, Y'),
            'Cookies &amp; Cream Graham Bar',
            'BATCH-LATER-020',
            '18 units',
            \Carbon\Carbon::parse($expLater)->format('M d, Y'),
        ], false);

        // Verify the Nearest Expiry table strictly excludes expired batches (Recent Inventory Logs below still shows historical logs)
        preg_match('/<table.*?<\/table>/s', $inventoryResponse->getContent(), $tableMatch);
        $this->assertNotEmpty($tableMatch);
        $this->assertStringNotContainsString('BATCH-PAST-001', $tableMatch[0]);
        $this->assertSame(
            ['BATCH-SOON-008', 'BATCH-LATER-020'],
            InventoryService::getUpcomingExpiryBatches()->pluck('batch_number')->all()
        );
    }
}
