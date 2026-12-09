<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\DefaultAdminService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DefaultAdminAccountTest extends TestCase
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

    public function test_default_admin_is_provisioned_once_hashed_preserves_existing_data_and_requires_first_login_password_change(): void
    {
        // Seed existing customer, category, product, and order to prove nothing existing is altered
        $existingCustomer = User::factory()->create([
            'name' => 'Existing Client',
            'email' => 'client@example.com',
            'role' => 'customer',
            'status' => 'active',
        ]);
        $category = Category::create(['category_name' => 'Milk', 'status' => 'active']);
        $product = Product::create([
            'category_id' => $category->id,
            'product_name' => 'Existing Milk',
            'milk_type' => 'Carabao',
            'size' => 'Medium',
            'price' => 65.00,
            'stock' => 25,
            'expiration_date' => now()->addDays(20)->toDateString(),
            'status' => 'active',
        ]);
        $targetMonth = \App\Services\ForecastService::getRollingWindow()['target_year'] . '-01';
        \App\Models\Forecast::create([
            'product_id' => $product->id,
            'forecast_month' => $targetMonth,
            'predicted_sales' => 10,
        ]);
        $existingOrder = Order::create([
            'order_number' => 'DB-EXIST-0001',
            'customer_id' => $existingCustomer->id,
            'order_type' => 'Pickup',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'order_status' => 'Pending',
            'subtotal' => 65.00,
            'delivery_fee' => 0.00,
            'total_amount' => 65.00,
            'schedule_date' => now()->toDateString(),
            'schedule_time' => '08:00:00',
        ]);

        // Visiting /login automatically provisions default admin if it does not yet exist
        $this->get(route('login'))->assertOk();

        // Running command again never creates duplicate admin accounts
        $this->artisan('app:ensure-default-admin')->assertSuccessful();
        DefaultAdminService::ensureDefaultAdminExists();

        $admins = User::where('email', DefaultAdminService::defaultEmail())->get();
        $this->assertCount(1, $admins);

        $defaultAdmin = $admins->first();
        $this->assertSame('admin', $defaultAdmin->role);
        $this->assertSame('active', $defaultAdmin->status);
        $this->assertNotNull($defaultAdmin->email_verified_at);
        $this->assertNotSame(DefaultAdminService::defaultPassword(), $defaultAdmin->password);
        $this->assertTrue(Hash::check(DefaultAdminService::defaultPassword(), $defaultAdmin->password));
        $this->assertTrue(DefaultAdminService::mustChangePassword($defaultAdmin));

        // Existing data remained untouched
        $this->assertSame('Existing Client', $existingCustomer->fresh()->name);
        $this->assertSame(25, (int) $product->fresh()->stock);
        $this->assertSame('Pending', $existingOrder->fresh()->order_status);

        // First login with default credentials succeeds without registration and forces password change
        $loginResp = $this->post(route('login'), [
            'email' => DefaultAdminService::defaultEmail(),
            'password' => DefaultAdminService::defaultPassword(),
        ]);
        $loginResp->assertRedirect(route('admin.password.forceChange'));

        // Admin features remain blocked until default password is changed
        $this->actingAs($defaultAdmin)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.password.forceChange'));

        $this->actingAs($defaultAdmin)
            ->get(route('admin.orders.index'))
            ->assertRedirect(route('admin.password.forceChange'));

        // Reusing the exact same default password is rejected
        $this->actingAs($defaultAdmin)
            ->post(route('admin.password.forceChange.update'), [
                'current_password' => DefaultAdminService::defaultPassword(),
                'password' => DefaultAdminService::defaultPassword(),
                'password_confirmation' => DefaultAdminService::defaultPassword(),
            ])
            ->assertSessionHasErrors('password');

        $this->assertTrue(DefaultAdminService::mustChangePassword($defaultAdmin->fresh()));

        // Updating to a new strong password unlocks full admin access immediately
        $newPassword = 'NewStrong#Admin2026';
        $changeResp = $this->actingAs($defaultAdmin)
            ->post(route('admin.password.forceChange.update'), [
                'current_password' => DefaultAdminService::defaultPassword(),
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ]);

        $changeResp->assertRedirect(route('admin.dashboard'));
        $this->assertFalse(DefaultAdminService::mustChangePassword($defaultAdmin->fresh()));
        $this->assertTrue(Hash::check($newPassword, $defaultAdmin->fresh()->password));

        // Full access across admin pages is now unlocked
        $this->actingAs($defaultAdmin->fresh())->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($defaultAdmin->fresh())->get(route('admin.orders.index'))->assertOk();
        $this->actingAs($defaultAdmin->fresh())->get(route('admin.locations.index'))->assertOk();

        // Subsequent login with the new password goes directly to dashboard with no duplicate created
        $this->post(route('logout'));
        $secondLogin = $this->post(route('login'), [
            'email' => DefaultAdminService::defaultEmail(),
            'password' => $newPassword,
        ]);
        $secondLogin->assertRedirect(route('admin.dashboard'));
        $this->assertCount(1, User::where('email', DefaultAdminService::defaultEmail())->get());
    }
}
