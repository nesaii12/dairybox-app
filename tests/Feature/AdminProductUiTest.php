<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class AdminProductUiTest extends TestCase
{
    protected User $admin;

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

        $this->admin = User::create([
            'name' => 'Admin DairyBox',
            'email' => 'admin-products@dairybox.test',
            'password' => bcrypt('Password123!'),
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    public function test_simplified_products_ui_displays_live_kpis_filters_and_clear_actions(): void
    {
        $milkCat = Category::create(['category_name' => 'Fresh Milk']);
        $iceCat = Category::create(['category_name' => 'Ice Cream']);

        // 1. Active healthy-stock product (25 pcs)
        Product::create([
            'category_id' => $milkCat->id,
            'product_name' => 'Carabao Fresh Milk',
            'milk_type' => 'Carabao',
            'size' => 'Medium',
            'price' => 50.00,
            'stock' => 25,
            'manufacturing_date' => now()->subDay()->toDateString(),
            'expiration_date' => now()->addDays(14)->toDateString(),
            'status' => 'active',
        ]);

        // 2. Active low-stock product (4 pcs)
        Product::create([
            'category_id' => $iceCat->id,
            'product_name' => 'Vanilla Ice Cream',
            'milk_type' => 'Cow',
            'size' => 'Small',
            'price' => 25.00,
            'stock' => 4,
            'manufacturing_date' => now()->subDay()->toDateString(),
            'expiration_date' => now()->addDays(10)->toDateString(),
            'status' => 'active',
        ]);

        // 3. Out-of-stock product (0 pcs)
        Product::create([
            'category_id' => $milkCat->id,
            'product_name' => 'Choco Milk Drink',
            'milk_type' => 'Cow',
            'size' => 'Large',
            'price' => 70.00,
            'stock' => 0,
            'manufacturing_date' => now()->subDay()->toDateString(),
            'expiration_date' => now()->addDays(10)->toDateString(),
            'status' => 'active',
        ]);

        // Main Products index shows live KPIs (Total: 3, Active: 2, Out of Stock: 1, Low Stock: 1) & clean columns/actions
        $response = $this->actingAs($this->admin)->get(route('admin.products.index'));
        $response->assertOk()
            ->assertViewHas('totalProductsCount', 3)
            ->assertViewHas('activeProductsCount', 2)
            ->assertViewHas('outOfStockCount', 1)
            ->assertViewHas('lowStockCount', 1)
            ->assertSee('Total Products')
            ->assertSee('Active Products')
            ->assertSee('Out of Stock')
            ->assertSee('Low Stock')
            ->assertSee('Product Name &amp; Size', false)
            ->assertSee('Add Product')
            ->assertSee('Carabao Fresh Milk')
            ->assertSee('25 pcs left')
            ->assertSee('Vanilla Ice Cream')
            ->assertSee('4 pcs left (Low)')
            ->assertSee('Choco Milk Drink')
            ->assertSee('Out of stock')
            ->assertSee('View')
            ->assertSee('Edit')
            ->assertSee('Delete');

        // Filter: Out of Stock
        $this->actingAs($this->admin)
            ->get(route('admin.products.index', ['filter' => 'out_of_stock']))
            ->assertOk()
            ->assertSee('Choco Milk Drink')
            ->assertDontSee('Carabao Fresh Milk')
            ->assertDontSee('Vanilla Ice Cream');

        // Filter: Low Stock
        $this->actingAs($this->admin)
            ->get(route('admin.products.index', ['filter' => 'low_stock']))
            ->assertOk()
            ->assertSee('Vanilla Ice Cream')
            ->assertDontSee('Carabao Fresh Milk')
            ->assertDontSee('Choco Milk Drink');

        // Search & Category filter
        $this->actingAs($this->admin)
            ->get(route('admin.products.index', ['search' => 'Carabao', 'category_id' => $milkCat->id]))
            ->assertOk()
            ->assertSee('Carabao Fresh Milk')
            ->assertDontSee('Choco Milk Drink')
            ->assertDontSee('Vanilla Ice Cream');
    }
}
