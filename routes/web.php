<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// Public Landing Route
Route::get('/', function () {
    return view('welcome');
})->name('home');

// Guest Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/register/send-otp', [AuthController::class, 'sendRegistrationOtp'])->name('register.sendOtp')->middleware('throttle:3,1');
    Route::post('/register/verify-otp', [AuthController::class, 'verifyRegistrationOtp'])->name('register.verifyOtp')->middleware('throttle:10,1');
    Route::post('/register/email-otp/send', [AuthController::class, 'sendEmailOtp'])->name('register.email.sendOtp')->middleware('throttle:5,1');
    Route::post('/register/email-otp/verify', [AuthController::class, 'verifyEmailOtp'])->name('register.email.verifyOtp')->middleware('throttle:10,1');
    Route::post('/register/phone-otp/send', [AuthController::class, 'sendPhoneOtp'])->name('register.phone.sendOtp')->middleware('throttle:5,1');
    Route::post('/register/phone-otp/verify', [AuthController::class, 'verifyPhoneOtp'])->name('register.phone.verifyOtp')->middleware('throttle:10,1');

    // Google OAuth Routes
    Route::get('/auth/google', [AuthController::class, 'redirectToGoogle'])->name('auth.google');
    Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');

    // Password Reset Routes
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLinkEmail'])->name('password.email')->middleware('throttle:5,1');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

// OTP Email Verification Routes
Route::get('/verify-otp', [AuthController::class, 'showOtpVerification'])->name('otp.verify');
Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->name('otp.submit')->middleware('throttle:10,1');
Route::post('/verify-otp/resend', [AuthController::class, 'resendOtp'])->name('otp.resend')->middleware('throttle:5,1');

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Admin Routes (Role: admin)
Route::middleware(['auth', 'role:admin', 'force.password.change'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/password/force-change', [\App\Http\Controllers\Admin\SettingController::class, 'forcePasswordChangeForm'])->name('password.forceChange');
    Route::post('/password/force-change', [\App\Http\Controllers\Admin\SettingController::class, 'updateForcedPassword'])->name('password.forceChange.update');
    Route::get('/dashboard', [\App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/commissions', [\App\Http\Controllers\Admin\DashboardController::class, 'commissions'])->name('commissions.index');
    Route::post('/commissions/rates', [\App\Http\Controllers\Admin\DashboardController::class, 'updateCommissionRates'])->name('commissions.updateRates');
    
    // Products
    Route::resource('products', \App\Http\Controllers\Admin\ProductController::class)->except('edit');
    
    // Categories
    Route::get('/categories', [\App\Http\Controllers\Admin\CategoryController::class, 'index'])->name('categories.index');
    Route::post('/categories', [\App\Http\Controllers\Admin\CategoryController::class, 'store'])->name('categories.store');
    Route::delete('/categories/{category}', [\App\Http\Controllers\Admin\CategoryController::class, 'destroy'])->name('categories.destroy');
    
    // Inventory
    Route::get('/inventory', [\App\Http\Controllers\Admin\InventoryController::class, 'index'])->name('inventory.index');
    Route::post('/inventory/adjust', [\App\Http\Controllers\Admin\InventoryController::class, 'adjust'])->name('inventory.adjust');
    
    // Orders
    Route::get('/orders', [\App\Http\Controllers\Admin\OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/live-status', [\App\Http\Controllers\Admin\OrderController::class, 'liveStatus'])->name('orders.liveStatus');
    Route::get('/orders/{order}', [\App\Http\Controllers\Admin\OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/payment/approve', [\App\Http\Controllers\Admin\OrderController::class, 'approvePayment'])->name('orders.payment.approve');
    Route::post('/orders/{order}/payment/reject', [\App\Http\Controllers\Admin\OrderController::class, 'rejectPayment'])->name('orders.payment.reject');
    Route::post('/orders/{order}/update-status', [\App\Http\Controllers\Admin\OrderController::class, 'updateStatus'])->name('orders.updateStatus');
    Route::post('/orders/{order}/assign-rider', [\App\Http\Controllers\Admin\OrderController::class, 'assignRider'])->name('orders.assignRider');
    Route::post('/reschedules/{reschedule}/approve', [\App\Http\Controllers\Admin\OrderController::class, 'approveReschedule'])->name('orders.reschedule.approve');
    Route::post('/reschedules/{reschedule}/reject', [\App\Http\Controllers\Admin\OrderController::class, 'rejectReschedule'])->name('orders.reschedule.reject');

    // Walk-in Sales
    Route::get('/walk-in-sales/create', [\App\Http\Controllers\Admin\WalkInSaleController::class, 'create'])->name('walkInSales.create');
    Route::post('/walk-in-sales', [\App\Http\Controllers\Admin\WalkInSaleController::class, 'store'])->name('walkInSales.store');

    // Reservations
    Route::get('/reservations', [\App\Http\Controllers\Admin\ReservationController::class, 'index'])->name('reservations.index');
    Route::get('/reservations/create', [\App\Http\Controllers\Admin\ReservationController::class, 'create'])->name('reservations.create');
    Route::post('/reservations', [\App\Http\Controllers\Admin\ReservationController::class, 'store'])->name('reservations.store');
    Route::get('/reservations/{reservation}', [\App\Http\Controllers\Admin\ReservationController::class, 'show'])->name('reservations.show');
    Route::get('/reservations/{reservation}/receipt', [\App\Http\Controllers\Admin\ReservationController::class, 'receipt'])->name('reservations.receipt');
    Route::get('/reservations/{reservation}/edit', [\App\Http\Controllers\Admin\ReservationController::class, 'edit'])->name('reservations.edit');
    Route::put('/reservations/{reservation}', [\App\Http\Controllers\Admin\ReservationController::class, 'update'])->name('reservations.update');
    Route::post('/reservations/{reservation}/confirm', [\App\Http\Controllers\Admin\ReservationController::class, 'confirm'])->name('reservations.confirm');
    Route::post('/reservations/{reservation}/downpayment/approve', [\App\Http\Controllers\Admin\ReservationController::class, 'approveDownpayment'])->name('reservations.downpayment.approve');
    Route::post('/reservations/{reservation}/downpayment/reject', [\App\Http\Controllers\Admin\ReservationController::class, 'rejectDownpayment'])->name('reservations.downpayment.reject');
    Route::post('/reservations/{reservation}/ready', [\App\Http\Controllers\Admin\ReservationController::class, 'markReady'])->name('reservations.ready');
    Route::post('/reservations/{reservation}/complete', [\App\Http\Controllers\Admin\ReservationController::class, 'complete'])->name('reservations.complete');
    Route::post('/reservations/{reservation}/convert-to-delivery', [\App\Http\Controllers\Admin\ReservationController::class, 'convertToDelivery'])->name('reservations.convertToDelivery');
    Route::post('/reservations/{reservation}/cancel', [\App\Http\Controllers\Admin\ReservationController::class, 'cancel'])->name('reservations.cancel');
    Route::post('/reservations/{reservation}/confirm-refund', [\App\Http\Controllers\Admin\ReservationController::class, 'confirmRefund'])->name('reservations.confirmRefund');
    
    // Customers
    Route::get('/customers', [\App\Http\Controllers\Admin\CustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/{customer}', [\App\Http\Controllers\Admin\CustomerController::class, 'show'])->name('customers.show');
    Route::post('/customers/{customer}/restrict', [\App\Http\Controllers\Admin\CustomerController::class, 'restrict'])->name('customers.restrict');
    Route::post('/customers/{customer}/unrestrict', [\App\Http\Controllers\Admin\CustomerController::class, 'unrestrict'])->name('customers.unrestrict');
    Route::delete('/customers/{customer}', [\App\Http\Controllers\Admin\CustomerController::class, 'destroy'])->name('customers.destroy');
    
    // Delivery Monitoring & Incident Handling
    Route::get('/deliveries', [\App\Http\Controllers\Admin\DeliveryController::class, 'index'])->name('deliveries.index');
    Route::post('/deliveries/{delivery}/verify-restrict', [\App\Http\Controllers\Admin\DeliveryController::class, 'verifyAndRestrict'])->name('deliveries.verifyRestrict');
    Route::post('/deliveries/{delivery}/cancel', [\App\Http\Controllers\Admin\DeliveryController::class, 'cancelDelivery'])->name('deliveries.cancel');

    // Riders
    Route::resource('riders', \App\Http\Controllers\Admin\RiderController::class)->except('edit');

    // Rider Cash Remittances & Daily Cash Ledger
    Route::get('/remittances', [\App\Http\Controllers\Admin\RiderRemittanceController::class, 'index'])->name('remittances.index');
    Route::get('/remittances/export/excel', [\App\Http\Controllers\Admin\RiderRemittanceController::class, 'exportExcel'])->name('remittances.export.excel');
    Route::get('/remittances/export/pdf', [\App\Http\Controllers\Admin\RiderRemittanceController::class, 'exportPdf'])->name('remittances.export.pdf');
    Route::get('/remittances/rider/{rider}/orders', [\App\Http\Controllers\Admin\RiderRemittanceController::class, 'getRiderOrders'])->name('remittances.riderOrders');
    Route::post('/remittances', [\App\Http\Controllers\Admin\RiderRemittanceController::class, 'store'])->name('remittances.store');
    Route::get('/remittances/{remittance}', [\App\Http\Controllers\Admin\RiderRemittanceController::class, 'show'])->name('remittances.show');
    Route::post('/remittances/{remittance}/verify', [\App\Http\Controllers\Admin\RiderRemittanceController::class, 'verify'])->name('remittances.verify');
    Route::post('/remittances/{remittance}/reject', [\App\Http\Controllers\Admin\RiderRemittanceController::class, 'reject'])->name('remittances.reject');
    
    // Reports
    Route::get('/reports', [\App\Http\Controllers\Admin\ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/sales/excel', [\App\Http\Controllers\Admin\ReportController::class, 'salesExcel'])->name('reports.salesExcel');
    Route::get('/reports/sales/pdf', [\App\Http\Controllers\Admin\ReportController::class, 'salesPdf'])->name('reports.salesPdf');
    Route::get('/reports/inventory/excel', [\App\Http\Controllers\Admin\ReportController::class, 'inventoryExcel'])->name('reports.inventoryExcel');
    Route::get('/reports/inventory/pdf', [\App\Http\Controllers\Admin\ReportController::class, 'inventoryPdf'])->name('reports.inventoryPdf');
    
    // Forecasting
    Route::get('/forecast', [\App\Http\Controllers\Admin\ForecastController::class, 'index'])->name('forecast.index');
    Route::post('/forecast/generate', [\App\Http\Controllers\Admin\ForecastController::class, 'generate'])->name('forecast.generate');
    Route::post('/forecast/generate-all', [\App\Http\Controllers\Admin\ForecastController::class, 'generateAll'])->name('forecast.generateAll');

    // Notifications
    Route::post('/notifications/read-all', [\App\Http\Controllers\Admin\NotificationController::class, 'markAllAsRead'])->name('notifications.readAll');
    Route::post('/notifications/{notification}/read', [\App\Http\Controllers\Admin\NotificationController::class, 'markAsRead'])->name('notifications.read');

    // Settings, Surigao City Locations & GCash QR Management
    Route::get('/locations', [\App\Http\Controllers\Admin\SettingController::class, 'locations'])->name('locations.index');
    Route::get('/settings', [\App\Http\Controllers\Admin\SettingController::class, 'index'])->name('settings.index');
    Route::put('/settings/profile', [\App\Http\Controllers\Admin\SettingController::class, 'updateProfile'])->name('settings.updateProfile');
    Route::put('/settings/password', [\App\Http\Controllers\Admin\SettingController::class, 'updatePassword'])->name('settings.updatePassword');
    Route::put('/settings/store', [\App\Http\Controllers\Admin\SettingController::class, 'updateStore'])->name('settings.updateStore');
    Route::put('/settings/reservation-policy', [\App\Http\Controllers\Admin\SettingController::class, 'updateReservationPolicy'])->name('settings.updateReservationPolicy');
    Route::post('/gcash-qr', [\App\Http\Controllers\Admin\SettingController::class, 'upsertGcashQr'])->name('gcashQr.save');
    Route::delete('/gcash-qr', [\App\Http\Controllers\Admin\SettingController::class, 'deleteGcashQr'])->name('gcashQr.delete');
    Route::post('/settings/delivery-areas', [\App\Http\Controllers\Admin\SettingController::class, 'upsertSurigaoArea'])->name('settings.deliveryAreas.save');
    Route::delete('/settings/delivery-areas', [\App\Http\Controllers\Admin\SettingController::class, 'deleteSurigaoArea'])->name('settings.deliveryAreas.delete');
});

// Public Customer Catalog Routes
Route::prefix('customer')->name('customer.')->group(function () {
    Route::get('/products', [\App\Http\Controllers\Customer\StoreController::class, 'index'])->name('catalog');
    Route::get('/products/{product}', [\App\Http\Controllers\Customer\StoreController::class, 'show'])->name('product');
});

// Customer Routes (Role: customer)
Route::middleware(['auth', 'role:customer'])->prefix('customer')->name('customer.')->group(function () {
    // Cart
    Route::get('/cart', [\App\Http\Controllers\Customer\CartController::class, 'index'])->name('cart.index');
    Route::post('/cart/add/{product}', [\App\Http\Controllers\Customer\CartController::class, 'add'])->name('cart.add');
    Route::post('/cart/update/{item}', [\App\Http\Controllers\Customer\CartController::class, 'update'])->name('cart.update');
    Route::post('/cart/remove-selected', [\App\Http\Controllers\Customer\CartController::class, 'removeSelected'])->name('cart.removeSelected');
    Route::post('/cart/remove/{item}', [\App\Http\Controllers\Customer\CartController::class, 'remove'])->name('cart.remove');
    Route::post('/cart/batch/new', [\App\Http\Controllers\Customer\CartController::class, 'startNewBatch'])->name('cart.newBatch');
    Route::post('/cart/batch/{cart}/remove', [\App\Http\Controllers\Customer\CartController::class, 'removeBatch'])->name('cart.removeBatch');
    
    // Checkout (requires check.restriction to ensure restricted users can't place orders)
    Route::middleware('check.restriction')->group(function () {
        Route::post('/checkout/buy-now/{product}', [\App\Http\Controllers\Customer\CartController::class, 'buyNow'])
            ->name('checkout.buyNow');
        Route::get('/checkout', [\App\Http\Controllers\Customer\CartController::class, 'checkout'])->name('checkout.index');
        Route::post('/checkout/place', [\App\Http\Controllers\Customer\CartController::class, 'placeOrder'])
            ->name('checkout.placeOrder')
            ->middleware('throttle:10,1');
    });
    
    // Orders
    Route::get('/orders', [\App\Http\Controllers\Customer\OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [\App\Http\Controllers\Customer\OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/payment/reupload', [\App\Http\Controllers\Customer\OrderController::class, 'reuploadPaymentReceipt'])->name('orders.payment.reupload');
    Route::post('/orders/{order}/cancel', [\App\Http\Controllers\Customer\OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('/orders/{order}/reschedule', [\App\Http\Controllers\Customer\OrderController::class, 'requestReschedule'])->name('orders.reschedule');

    // Customer Reservations & Official Reservation Receipt
    Route::get('/reservations', [\App\Http\Controllers\Customer\ReservationController::class, 'index'])->name('reservations.index');
    Route::get('/reservations/create', [\App\Http\Controllers\Customer\ReservationController::class, 'create'])->name('reservations.create');
    Route::post('/reservations', [\App\Http\Controllers\Customer\ReservationController::class, 'store'])->name('reservations.store');
    Route::get('/reservations/{reservation}/edit', [\App\Http\Controllers\Customer\ReservationController::class, 'edit'])->name('reservations.edit');
    Route::put('/reservations/{reservation}', [\App\Http\Controllers\Customer\ReservationController::class, 'update'])->name('reservations.update');
    Route::get('/reservations/{reservation}/receipt', [\App\Http\Controllers\Customer\ReservationController::class, 'receipt'])->name('reservations.receipt');
    Route::post('/reservations/{reservation}/resubmit-proof', [\App\Http\Controllers\Customer\ReservationController::class, 'resubmitProof'])->name('reservations.resubmitProof');
    
    // Ratings & Reviews
    Route::post('/products/{product}/rate', [\App\Http\Controllers\Customer\RatingController::class, 'store'])
        ->name('ratings.store')
        ->middleware('throttle:10,1');
    
    // Notifications
    Route::post('/notifications/read-all', [\App\Http\Controllers\Customer\NotificationController::class, 'markAllAsRead'])->name('notifications.readAll');
    Route::post('/notifications/{notification}/read', [\App\Http\Controllers\Customer\NotificationController::class, 'markAsRead'])->name('notifications.read');

    // Account Settings
    Route::get('/settings', [\App\Http\Controllers\Customer\SettingController::class, 'index'])->name('settings.index');
    Route::put('/settings/profile', [\App\Http\Controllers\Customer\SettingController::class, 'updateProfile'])->name('settings.updateProfile');
    Route::put('/settings/password', [\App\Http\Controllers\Customer\SettingController::class, 'updatePassword'])->name('settings.updatePassword');

    // Payments (Xendit Return & Retry)
    Route::get('/orders/{order}/payment/success', [\App\Http\Controllers\Customer\PaymentController::class, 'success'])->name('orders.payment.success');
    Route::get('/orders/{order}/payment/failure', [\App\Http\Controllers\Customer\PaymentController::class, 'failure'])->name('orders.payment.failure');
    Route::get('/orders/{order}/payment/retry', [\App\Http\Controllers\Customer\PaymentController::class, 'retry'])->name('orders.payment.retry');
});

// Xendit Webhook (CSRF excluded in bootstrap/app.php)
Route::post('/api/webhooks/xendit', [\App\Http\Controllers\Webhook\XenditWebhookController::class, 'handle'])->name('webhooks.xendit');

// Global Authenticated Notification Click & Redirect Route (Applies to Admin, Customer, and Rider)
Route::middleware('auth')->get('/notifications/{notification}/go', [\App\Http\Controllers\NotificationClickController::class, 'handleClick'])
    ->name('notifications.readAndRedirect');

// Direct & Transaction-Scoped Real-Time Live Chat (Customer, Rider, Admin)
Route::middleware('auth')->prefix('chat')->name('chat.')->group(function () {
    Route::get('/threads', [\App\Http\Controllers\ChatController::class, 'threads'])
        ->name('threads');
    Route::get('/thread/{type}/{id}', [\App\Http\Controllers\ChatController::class, 'showThread'])
        ->whereIn('type', ['order', 'reservation', 'direct'])
        ->whereNumber('id')
        ->name('thread');
    Route::post('/thread/{thread}/messages', [\App\Http\Controllers\ChatController::class, 'storeMessage'])
        ->whereNumber('thread')
        ->name('messages.store');
});

// Rider Routes (Role: rider)
Route::middleware(['auth', 'role:rider'])->prefix('rider')->name('rider.')->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\Rider\RiderController::class, 'index'])->name('dashboard');
    Route::get('/api/live-check', [\App\Http\Controllers\Rider\RiderController::class, 'liveCheck'])->name('api.liveCheck');
    Route::get('/orders/{order}', [\App\Http\Controllers\Rider\RiderController::class, 'showOrder'])->name('orders.show');
    Route::post('/deliveries/{delivery}/mark-arrived', [\App\Http\Controllers\Rider\RiderController::class, 'markArrived'])->name('deliveries.markArrived');
    Route::post('/deliveries/{delivery}/update-status', [\App\Http\Controllers\Rider\RiderController::class, 'updateStatus'])->name('deliveries.updateStatus');
    Route::get('/remittance', [\App\Http\Controllers\Rider\RiderController::class, 'remittancePage'])->name('remittance');
    Route::post('/remittances', [\App\Http\Controllers\Rider\RiderController::class, 'submitRemittance'])->name('remittances.store');
    Route::get('/history', [\App\Http\Controllers\Rider\RiderController::class, 'history'])->name('history');

    // Notifications
    Route::post('/notifications/read-all', [\App\Http\Controllers\Customer\NotificationController::class, 'markAllAsRead'])->name('notifications.readAll');
    Route::post('/notifications/{notification}/read', [\App\Http\Controllers\Customer\NotificationController::class, 'markAsRead'])->name('notifications.read');
});
