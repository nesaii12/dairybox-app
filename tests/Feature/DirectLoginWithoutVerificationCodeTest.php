<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DirectLoginWithoutVerificationCodeTest extends TestCase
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

    public function test_unverified_customer_can_log_in_directly_with_email_and_password_without_verification_code(): void
    {
        Mail::fake();

        $customer = User::factory()->unverified()->create([
            'email' => 'customer.direct@example.com',
            'password' => Hash::make('SecretPass123!'),
            'role' => 'customer',
            'status' => 'active',
        ]);

        $response = $this->post('/login', [
            'email' => 'customer.direct@example.com',
            'password' => 'SecretPass123!',
        ]);

        $response->assertRedirect(route('customer.catalog'));
        $this->assertAuthenticatedAs($customer);
        Mail::assertNothingSent();

        // Authenticated customer can access protected customer pages without being redirected to /verify-otp
        $ordersResponse = $this->get(route('customer.orders.index'));
        $ordersResponse->assertOk();
    }

    public function test_invalid_password_is_still_rejected_on_login(): void
    {
        User::factory()->unverified()->create([
            'email' => 'customer.wrongpass@example.com',
            'password' => Hash::make('CorrectPass123!'),
            'role' => 'customer',
            'status' => 'active',
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => 'customer.wrongpass@example.com',
            'password' => 'WrongPass123!',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_customer_can_register_directly_without_verification_code_modal_or_email(): void
    {
        Mail::fake();

        $page = $this->get('/register');
        $page->assertOk();
        $page->assertDontSee('id="otp-modal"', false);
        $page->assertDontSee('Sending Verification Code');
        $page->assertDontSee('Continue with Google');

        $response = $this->post('/register', [
            'name' => 'Maria Santos',
            'email' => 'maria.santos@example.com',
            'phone' => '09171234567',
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ]);

        $response->assertRedirect(route('customer.catalog'));
        $this->assertDatabaseHas('users', [
            'email' => 'maria.santos@example.com',
            'phone' => '09171234567',
            'role' => 'customer',
        ]);
        $this->assertAuthenticated();
        Mail::assertNothingSent();
    }

    public function test_registration_rejects_invalid_philippine_mobile_numbers_with_clear_error(): void
    {
        $invalidNumbers = [
            '08171234567',   // does not start with 09
            '0917123456',    // only 10 digits
            '091712345678',  // 12 digits
            '+639171234567', // does not start with 09 / 13 chars
            '0917123456a',   // non-digit character
        ];

        foreach ($invalidNumbers as $idx => $badPhone) {
            $response = $this->from('/register')->post('/register', [
                'name' => 'Test User ' . $idx,
                'email' => "invalid.phone{$idx}@example.com",
                'phone' => $badPhone,
                'password' => 'StrongPass1!',
                'password_confirmation' => 'StrongPass1!',
            ]);

            $response->assertRedirect('/register');
            $response->assertSessionHasErrors([
                'phone' => 'Invalid number',
            ]);
            $this->assertDatabaseMissing('users', ['email' => "invalid.phone{$idx}@example.com"]);
        }
    }
}
