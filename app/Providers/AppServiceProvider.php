<?php

namespace App\Providers;

use App\Mail\Transport\BrevoTransport;
use App\Mail\Transport\GmailAppsScriptTransport;
use App\Models\Order;
use App\Models\Delivery;
use App\Models\Reservation;
use App\Models\AppNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register HTTPS-based mail drivers (work on Render free tier where SMTP ports are blocked)
        Mail::extend('brevo', function (array $config = []) {
            return new BrevoTransport((string) ($config['key'] ?? config('services.brevo.key', '')));
        });

        Mail::extend('gmail_script', function (array $config = []) {
            return new GmailAppsScriptTransport(
                (string) ($config['url'] ?? config('services.gmail_script.url', '')),
                (string) ($config['secret'] ?? config('services.gmail_script.secret', ''))
            );
        });

        // Define system-wide strong password defaults
        Password::defaults(function () {
            return Password::min(8)
                ->letters()
                ->mixedCase()
                ->numbers()
                ->symbols();
        });

        View::composer('layouts.admin', function ($view) {
            try {
                $pendingOrdersCount = Order::where('order_status', 'Pending')->count();
                $sidebarOrdersCount = Order::whereIn('order_status', ['Pending', 'Confirmed'])->count();
            } catch (\Throwable $e) {
                $pendingOrdersCount = 0;
                $sidebarOrdersCount = 0;
            }

            try {
                $arrivedDeliveriesCount = Delivery::where('delivery_status', 'Out for Delivery')
                    ->whereNotNull('arrived_at')
                    ->count();
            } catch (\Throwable $e) {
                $arrivedDeliveriesCount = 0;
            }

            try {
                $userId = auth()->id();
                $adminNotifCount = $userId ? AppNotification::where('user_id', $userId)->where('is_read', false)->count() : 0;
                $adminNotifications = $userId ? AppNotification::where('user_id', $userId)->latest()->take(30)->get() : collect();
            } catch (\Throwable $e) {
                $userId = null;
                $adminNotifCount = 0;
                $adminNotifications = collect();
            }

            try {
                $unremittedOrders = Order::where('order_type', 'Delivery')
                    ->whereRaw("LOWER(payment_method) = 'cod'")
                    ->whereNull('remittance_id')
                    ->whereIn('order_status', ['Delivered', 'Delivered - Pending Remittance'])
                    ->get();

                $collectibleOrders = $unremittedOrders->filter(fn ($o) => $o->collectibleCodAmount() > 0);
                $pendingFleetCash = (float) $collectibleOrders->sum(fn ($o) => $o->collectibleCodAmount());
                $pendingRemittanceRidersCount = $collectibleOrders->pluck('rider_id')->filter()->unique()->count();

                // Single source of truth matching actual pending remittance submissions + rider-delivered reserved orders awaiting confirmation
                $pendingRemittancesCount = \App\Models\RiderRemittance::pendingActionCount();
            } catch (\Throwable $e) {
                $pendingFleetCash = 0;
                $pendingRemittanceRidersCount = 0;
                $pendingRemittancesCount = 0;
            }

            try {
                \App\Services\ExpiryNotificationService::checkAndNotify();
            } catch (\Throwable $e) {
                // Ignore transient check errors
            }

            try {
                $activeReservationsCount = Reservation::whereIn('status', [
                    Reservation::STATUS_PENDING,
                    Reservation::STATUS_CONFIRMED,
                    Reservation::STATUS_READY,
                    Reservation::STATUS_OUT_FOR_DELIVERY,
                ])->count();
            } catch (\Throwable $e) {
                $activeReservationsCount = 0;
            }

            $view->with([
                'pendingOrdersCount' => $pendingOrdersCount,
                'sidebarOrdersCount' => $sidebarOrdersCount,
                'arrivedDeliveriesCount' => $arrivedDeliveriesCount,
                'pendingFleetCash' => $pendingFleetCash,
                'pendingRemittanceRidersCount' => $pendingRemittanceRidersCount,
                'pendingRemittancesCount' => $pendingRemittancesCount,
                'activeReservationsCount' => $activeReservationsCount,
                'adminNotifCount' => $adminNotifCount,
                'adminNotifications' => $adminNotifications,
            ]);
        });
    }
}
