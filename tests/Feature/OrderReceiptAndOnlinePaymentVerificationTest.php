<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderReceiptAndOnlinePaymentVerificationTest extends TestCase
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

    private function seedCheckoutScenario(): array
    {
        $admin = User::factory()->create([
            'name' => 'Admin DairyBox',
            'role' => 'admin',
            'status' => 'active',
        ]);

        $rider = User::factory()->create([
            'name' => 'Juno Rider',
            'role' => 'rider',
            'status' => 'active',
            'phone' => '09171112222',
        ]);

        $customer = User::factory()->create([
            'name' => 'Maria Clara',
            'email' => 'maria@example.com',
            'phone' => '09178889999',
            'role' => 'customer',
            'status' => 'active',
        ]);

        $category = Category::create([
            'category_name' => 'Fresh Milk',
            'status' => 'active',
        ]);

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

        InventoryService::addStock($product->id, 50, now()->addDays(10)->toDateString(), 'Test Stock', now()->subDay()->toDateString());

        $cart = Cart::create(['customer_id' => $customer->id]);
        $cartItem = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'subtotal' => 450.00,
        ]);

        return compact('admin', 'rider', 'customer', 'product', 'cart', 'cartItem');
    }

    public function test_online_payment_checkout_requires_payment_receipt_upload(): void
    {
        $data = $this->seedCheckoutScenario();

        $targetMonth = \App\Services\ForecastService::getRollingWindow()['target_year'] . '-01';
        \App\Models\Forecast::create([
            'product_id' => $data['product']->id,
            'forecast_month' => $targetMonth,
            'predicted_sales' => 10,
        ]);
        $scheduleDate = Carbon::now('Asia/Manila')->addDay()->format('Y-m-d');

        // Checkout page explicitly restricts receipt upload to 1 image only
        $checkoutRes = $this->actingAs($data['customer'])->get(route('customer.checkout.index'));
        $checkoutRes->assertOk();
        $checkoutRes->assertSee('1 Image Only');
        $checkoutRes->assertSee('Payment Proof');
        $checkoutRes->assertDontSee('name="payment_receipt[]"', false);

        $response = $this->actingAs($data['customer'])
            ->from(route('customer.checkout.index'))
            ->post(route('customer.checkout.placeOrder'), [
                'order_type' => 'Delivery',
                'delivery_address' => '123 Dairy Road, Brgy. San Isidro',
                'schedule_date' => $scheduleDate,
                'schedule_time' => '08:00:00',
                'payment_method' => 'online',
                'item_ids' => [$data['cartItem']->id],
            ]);

        $response->assertRedirect(route('customer.checkout.index'));
        $response->assertSessionHasErrors(['payment_receipt']);
        $this->assertDatabaseCount('orders', 0);

        // Multiple receipt images in one request are rejected
        $multiResponse = $this->actingAs($data['customer'])
            ->from(route('customer.checkout.index'))
            ->post(route('customer.checkout.placeOrder'), [
                'order_type' => 'Delivery',
                'delivery_address' => '123 Dairy Road, Brgy. San Isidro',
                'schedule_date' => $scheduleDate,
                'schedule_time' => '08:00:00',
                'payment_method' => 'online',
                'payment_receipt' => [
                    UploadedFile::fake()->image('receipt-1.jpg'),
                    UploadedFile::fake()->image('receipt-2.jpg'),
                ],
                'item_ids' => [$data['cartItem']->id],
            ]);

        $multiResponse->assertRedirect(route('customer.checkout.index'));
        $multiResponse->assertSessionHasErrors(['payment_receipt']);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_online_payment_receipt_is_not_auto_confirmed_and_supports_reject_reupload_approve_and_fulfillment(): void
    {
        Storage::fake('public');
        $data = $this->seedCheckoutScenario();

        $targetMonth = \App\Services\ForecastService::getRollingWindow()['target_year'] . '-01';
        \App\Models\Forecast::create([
            'product_id' => $data['product']->id,
            'forecast_month' => $targetMonth,
            'predicted_sales' => 10,
        ]);
        $scheduleDate = Carbon::now('Asia/Manila')->addDay()->format('Y-m-d');

        // 1. Customer submits Online Payment order WITH receipt image
        $placeResponse = $this->actingAs($data['customer'])
            ->post(route('customer.checkout.placeOrder'), [
                'order_type' => 'Delivery',
                'delivery_address' => '456 Creamery Ave, Brgy. Centro',
                'schedule_date' => $scheduleDate,
                'schedule_time' => '08:00:00',
                'payment_method' => 'online',
                'payment_receipt' => UploadedFile::fake()->image('first-receipt.png'),
                'item_ids' => [$data['cartItem']->id],
            ]);

        $placeResponse->assertRedirect(route('customer.orders.index'));

        $order = Order::where('customer_id', $data['customer']->id)->latest('id')->first();
        $this->assertNotNull($order);
        // Must NEVER be auto-confirmed as Paid upon upload
        $this->assertSame('pending', $order->payment_status);
        $this->assertFalse($order->isPaid());
        $this->assertTrue($order->isPaymentPendingVerification());
        $this->assertTrue($order->hasPaymentReceipt());
        $firstReceiptPath = $order->paymentReceiptPath();
        Storage::disk('public')->assertExists($firstReceiptPath);

        // Admin receives notification for verification
        $this->assertDatabaseHas('notifications', [
            'user_id' => $data['admin']->id,
            'title' => 'Online Payment Receipt for Verification',
        ]);

        // Customer views clean Payment Receipt card with all essential details & cannot upload a second receipt while pending
        $customerPendingShow = $this->actingAs($data['customer'])->get(route('customer.orders.show', $order->id));
        $customerPendingShow->assertOk();
        $customerPendingShow->assertSee('Payment Receipt');
        $customerPendingShow->assertSee('Order Number');
        $customerPendingShow->assertSee('Customer Name');
        $customerPendingShow->assertSee('Products Ordered');
        $customerPendingShow->assertSee('Total Amount');
        $customerPendingShow->assertSee('Payment Method');
        $customerPendingShow->assertSee('Payment Date');
        $customerPendingShow->assertSee('Payment Proof');
        $customerPendingShow->assertDontSee('Upload New Receipt');

        $duplicateUploadRes = $this->actingAs($data['customer'])
            ->post(route('customer.orders.payment.reupload', $order->id), [
                'payment_receipt' => UploadedFile::fake()->image('extra-receipt.jpg'),
            ]);
        $duplicateUploadRes->assertSessionHas('error');
        $this->assertSame($firstReceiptPath, $order->fresh()->paymentReceiptPath());

        // 2. Admin views clean Order Receipt & Payment Receipt card with all details and verification controls
        $adminShow = $this->actingAs($data['admin'])->get(route('admin.orders.show', $order->id));
        $adminShow->assertOk();
        $adminShow->assertSee('Order Receipt');
        $adminShow->assertSee('Payment Receipt');
        $adminShow->assertSee('Order Number');
        $adminShow->assertSee('Customer Name');
        $adminShow->assertSee('Products Ordered');
        $adminShow->assertSee('Total Amount');
        $adminShow->assertSee('Payment Method');
        $adminShow->assertSee('Payment Date');
        $adminShow->assertSee('Payment Proof');
        $adminShow->assertSee('Maria Clara');
        $adminShow->assertSee('09178889999');
        $adminShow->assertSee('456 Creamery Ave, Brgy. Centro');
        $adminShow->assertSee('Pasteurized Ube Milk');
        $adminShow->assertSee('Online Payment (GCash QR)');
        $adminShow->assertSee('Approve Payment');
        $adminShow->assertSee('Reject Payment');
        $adminShow->assertSee('Pending Verification');

        // 3. Admin CANNOT proceed with Preparing or Rider Assignment before approving payment
        // (Order status is auto-Confirmed due to sufficient stock, while payment_status stays pending)
        $blockedPrep = $this->actingAs($data['admin'])
            ->post(route('admin.orders.updateStatus', $order->id), [
                'order_status' => 'Preparing',
            ]);
        $blockedPrep->assertSessionHas('error');
        $this->assertSame('Confirmed', $order->fresh()->order_status);

        $blockedRider = $this->actingAs($data['admin'])
            ->post(route('admin.orders.assignRider', $order->id), [
                'rider_id' => $data['rider']->id,
            ]);
        $blockedRider->assertSessionHas('error');
        $this->assertNull($order->fresh()->rider_id);

        // 4. Admin rejects the receipt with a reason
        $rejectRes = $this->actingAs($data['admin'])
            ->post(route('admin.orders.payment.reject', $order->id), [
                'rejection_reason' => 'Receipt screenshot is blurry and unreadable.',
            ]);
        $rejectRes->assertRedirect(route('admin.orders.show', $order->id));

        $order->refresh();
        $this->assertSame('rejected', $order->payment_status);
        $this->assertTrue($order->isPaymentRejected());
        $this->assertSame('Receipt screenshot is blurry and unreadable.', $order->paymentRejectionReason());

        // Customer is notified and sees rejection + re-upload form
        $this->assertDatabaseHas('notifications', [
            'user_id' => $data['customer']->id,
            'title' => 'Payment Receipt Rejected',
        ]);

        $customerShowRejected = $this->actingAs($data['customer'])->get(route('customer.orders.show', $order->id));
        $customerShowRejected->assertOk();
        $customerShowRejected->assertSee('Payment Receipt Rejected');
        $customerShowRejected->assertSee('Receipt screenshot is blurry and unreadable.');
        $customerShowRejected->assertSee('Upload New Receipt');

        // 5. Customer uploads a new payment receipt
        $reuploadRes = $this->actingAs($data['customer'])
            ->post(route('customer.orders.payment.reupload', $order->id), [
                'payment_receipt' => UploadedFile::fake()->image('clear-receipt.jpg'),
            ]);
        $reuploadRes->assertRedirect(route('customer.orders.show', $order->id));

        $order->refresh();
        // Still NOT auto-confirmed as Paid!
        $this->assertSame('pending', $order->payment_status);
        $this->assertFalse($order->isPaid());
        $this->assertTrue($order->isPaymentPendingVerification());
        $this->assertNull($order->paymentRejectionReason());
        $secondReceiptPath = $order->paymentReceiptPath();
        $this->assertNotSame($firstReceiptPath, $secondReceiptPath);
        Storage::disk('public')->assertExists($secondReceiptPath);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $data['admin']->id,
            'title' => 'New Payment Receipt Uploaded',
        ]);

        // 6. Admin approves the new payment receipt -> status becomes Paid
        $approveRes = $this->actingAs($data['admin'])
            ->post(route('admin.orders.payment.approve', $order->id));
        $approveRes->assertRedirect(route('admin.orders.show', $order->id));

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertTrue($order->isPaid());
        $this->assertNotNull($order->paid_at);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $data['customer']->id,
            'title' => 'Online Payment Approved',
        ]);

        // 7. Admin can now see Preparing / Out for Delivery / Delivered & Assign Rider controls
        $adminAfterApprove = $this->actingAs($data['admin'])->get(route('admin.orders.show', $order->id));
        $adminAfterApprove->assertOk();
        $adminAfterApprove->assertSee('Paid');
        $adminAfterApprove->assertSee('Preparing');
        $adminAfterApprove->assertSee('Out for Delivery');
        $adminAfterApprove->assertSee('Delivered');
        $adminAfterApprove->assertSee('Assign Rider');
        $adminAfterApprove->assertSee('Juno Rider');

        // 8. Admin updates status to Preparing, assigns Rider, updates to Out for Delivery, then Delivered
        $this->actingAs($data['admin'])
            ->post(route('admin.orders.updateStatus', $order->id), ['order_status' => 'Preparing'])
            ->assertRedirect(route('admin.orders.show', $order->id));
        $this->assertSame('Preparing', $order->fresh()->order_status);

        $this->actingAs($data['admin'])
            ->post(route('admin.orders.assignRider', $order->id), ['rider_id' => $data['rider']->id])
            ->assertRedirect(route('admin.orders.show', $order->id));
        $this->assertSame($data['rider']->id, $order->fresh()->rider_id);

        $this->actingAs($data['admin'])
            ->post(route('admin.orders.updateStatus', $order->id), ['order_status' => 'Out for Delivery'])
            ->assertRedirect(route('admin.orders.show', $order->id));
        $this->assertSame('Out for Delivery', $order->fresh()->order_status);

        $this->actingAs($data['admin'])
            ->post(route('admin.orders.updateStatus', $order->id), ['order_status' => 'Delivered'])
            ->assertRedirect(route('admin.orders.show', $order->id));
        $this->assertSame('Delivered', $order->fresh()->order_status);
    }

    public function test_admin_registered_gcash_qr_is_displayed_on_checkout_alongside_screenshot_upload(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $data = $this->seedCheckoutScenario();

        $targetMonth = \App\Services\ForecastService::getRollingWindow()['target_year'] . '-01';
        \App\Models\Forecast::create([
            'product_id' => $data['product']->id,
            'forecast_month' => $targetMonth,
            'predicted_sales' => 10,
        ]);

        // 1. Admin uploads registered GCash QR code in Store Settings
        $qrFile = UploadedFile::fake()->image('admin-gcash-qr.png', 400, 400);
        $this->actingAs($data['admin'])
            ->put(route('admin.settings.updateStore'), [
                'store_name' => 'DairyBox',
                'store_email' => 'contact@dairybox.com',
                'low_stock_threshold' => 10,
                'near_expiry_days' => 7,
                'order_auto_cancel_hours' => 24,
                'gcash_account_name' => 'DairyBox Official',
                'gcash_account_number' => '09171234567',
                'gcash_qr_image' => $qrFile,
            ])
            ->assertRedirect();

        $qrPath = \App\Services\SettingService::get('gcash_qr_path');
        $this->assertNotEmpty($qrPath);
        Storage::disk('public')->assertExists($qrPath);

        // 2. Customer adds product to cart and opens checkout
        $this->actingAs($data['customer'])->post(route('customer.cart.add', $data['product']->id), [
            'quantity' => 10,
            'size' => 'Medium',
            'milk_type' => 'Carabao',
        ]);

        $checkoutResp = $this->actingAs($data['customer'])->get(route('customer.checkout.index'));
        $checkoutResp->assertOk()
            ->assertSee('Scan to Pay via GCash')
            ->assertSee('DairyBox Official')
            ->assertSee('09171234567')
            ->assertSee($qrPath)
            ->assertSee('payment_receipt');
    }

    public function test_admin_dashboard_gcash_qr_upload_edit_replace_and_delete_updates_checkout(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $data = $this->seedCheckoutScenario();

        $targetMonth = \App\Services\ForecastService::getRollingWindow()['target_year'] . '-01';
        \App\Models\Forecast::create([
            'product_id' => $data['product']->id,
            'forecast_month' => $targetMonth,
            'predicted_sales' => 10,
        ]);

        $this->actingAs($data['customer'])->post(route('customer.cart.add', $data['product']->id), [
            'quantity' => 10,
            'size' => 'Medium',
            'milk_type' => 'Carabao',
        ]);

        // Non-admin cannot manage Admin Dashboard GCash QR (blocked by role:admin middleware & stays unset)
        $this->actingAs($data['customer'])->post(route('admin.gcashQr.save'), [
            'gcash_qr_image' => UploadedFile::fake()->image('hack.png', 200, 200),
        ])->assertRedirect();
        $this->actingAs($data['rider'])->delete(route('admin.gcashQr.delete'))->assertRedirect();
        $this->assertNull(\App\Services\SettingService::get('gcash_qr_path'));

        // 1. Upload active QR from Admin Dashboard
        $qrOne = UploadedFile::fake()->image('gcash-qr-v1.png', 400, 400);
        $this->actingAs($data['admin'])
            ->post(route('admin.gcashQr.save'), [
                'gcash_qr_image' => $qrOne,
                'gcash_account_name' => 'DairyBox Store',
                'gcash_account_number' => '09170001111',
            ])
            ->assertRedirect();

        $pathOne = \App\Services\SettingService::get('gcash_qr_path');
        $this->assertNotEmpty($pathOne);
        Storage::disk('public')->assertExists($pathOne);

        $this->actingAs($data['admin'])->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('GCash QR Code Management')
            ->assertSee($pathOne)
            ->assertSee('DairyBox Store');

        $this->actingAs($data['customer'])->get(route('customer.checkout.index'))
            ->assertOk()
            ->assertSee('Online Payment (GCash)')
            ->assertSee($pathOne)
            ->assertSee('DairyBox Store')
            ->assertSee('09170001111');

        // 2. Edit details & Replace QR image
        $qrTwo = UploadedFile::fake()->image('gcash-qr-v2.png', 400, 400);
        $this->actingAs($data['admin'])
            ->post(route('admin.gcashQr.save'), [
                'gcash_qr_image' => $qrTwo,
                'gcash_account_name' => 'DairyBox Main Hub',
                'gcash_account_number' => '09189998888',
            ])
            ->assertRedirect();

        $pathTwo = \App\Services\SettingService::get('gcash_qr_path');
        $this->assertNotSame($pathOne, $pathTwo);
        Storage::disk('public')->assertMissing($pathOne);
        Storage::disk('public')->assertExists($pathTwo);

        $this->actingAs($data['customer'])->get(route('customer.checkout.index'))
            ->assertOk()
            ->assertSee($pathTwo)
            ->assertDontSee($pathOne)
            ->assertSee('DairyBox Main Hub')
            ->assertSee('09189998888');

        // 3. Delete active QR image
        $this->actingAs($data['admin'])
            ->delete(route('admin.gcashQr.delete'))
            ->assertRedirect();

        $this->assertNull(\App\Services\SettingService::get('gcash_qr_path'));
        Storage::disk('public')->assertMissing($pathTwo);

        $this->actingAs($data['admin'])->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('No Active GCash QR');

        $this->actingAs($data['customer'])->get(route('customer.checkout.index'))
            ->assertOk()
            ->assertDontSee($pathTwo)
            ->assertDontSee('Scan to Pay via GCash');
    }
}
