<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class DefaultAdminService
{
    public const SETTING_DEFAULT_ADMIN_ID = 'default_admin_user_id';
    public const SETTING_MUST_CHANGE_PREFIX = 'must_change_password_user_';
    public const SETTING_GROUP = 'security';

    /**
     * Predefined default administrator credentials.
     * Password meets Password::defaults(): min 8 chars, mixed case, number, symbol.
     */
    public static function defaultName(): string
    {
        return (string) env('DEFAULT_ADMIN_NAME', 'System Administrator');
    }

    public static function defaultEmail(): string
    {
        return strtolower(trim((string) env('DEFAULT_ADMIN_EMAIL', 'sysadmin@dairybox.com')));
    }

    public static function defaultPassword(): string
    {
        return (string) env('DEFAULT_ADMIN_PASSWORD', 'DairyBox@2026!');
    }

    public static function defaultPhone(): string
    {
        return (string) env('DEFAULT_ADMIN_PHONE', '09170000001');
    }

    /**
     * Automatically create the default admin account if it does not yet exist.
     * Guarantees only one account is created and existing records remain untouched.
     */
    public static function ensureDefaultAdminExists(): ?User
    {
        if (!Schema::hasTable('users')) {
            return null;
        }

        $email = self::defaultEmail();
        $hasSettings = Schema::hasTable('settings');

        return DB::transaction(function () use ($email, $hasSettings) {
            if ($hasSettings) {
                $recordedId = Setting::where('key', self::SETTING_DEFAULT_ADMIN_ID)->value('value');
                if ($recordedId) {
                    $recordedUser = User::find((int) $recordedId);
                    if ($recordedUser && $recordedUser->role === 'admin') {
                        return $recordedUser;
                    }
                }
            }

            $existing = User::where('email', $email)->first();
            if ($existing) {
                if ($hasSettings) {
                    Setting::updateOrCreate(
                        ['key' => self::SETTING_DEFAULT_ADMIN_ID],
                        [
                            'value' => (string) $existing->id,
                            'type' => 'integer',
                            'group' => self::SETTING_GROUP,
                        ]
                    );
                }
                return $existing;
            }

            $admin = User::create([
                'name' => self::defaultName(),
                'email' => $email,
                'email_verified_at' => now(),
                'password' => Hash::make(self::defaultPassword()),
                'phone' => self::defaultPhone(),
                'role' => 'admin',
                'status' => 'active',
            ]);

            if ($hasSettings) {
                Setting::updateOrCreate(
                    ['key' => self::SETTING_DEFAULT_ADMIN_ID],
                    [
                        'value' => (string) $admin->id,
                        'type' => 'integer',
                        'group' => self::SETTING_GROUP,
                    ]
                );

                self::markMustChangePassword($admin);
            }

            if (Schema::hasTable('audit_logs')) {
                AuditLog::create([
                    'user_id' => $admin->id,
                    'action' => 'DEFAULT_ADMIN_PROVISIONED',
                    'details' => "Default administrator account ({$email}) provisioned automatically with mandatory first-login password change.",
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);
            }

            return $admin;
        });
    }

    public static function markMustChangePassword(User $user): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        Setting::updateOrCreate(
            ['key' => self::SETTING_MUST_CHANGE_PREFIX . $user->id],
            [
                'value' => '1',
                'type' => 'boolean',
                'group' => self::SETTING_GROUP,
            ]
        );
    }

    public static function mustChangePassword(?User $user): bool
    {
        if (!$user || $user->role !== 'admin' || !Schema::hasTable('settings')) {
            return false;
        }

        $flag = Setting::where('key', self::SETTING_MUST_CHANGE_PREFIX . $user->id)->value('value');

        return $flag === '1' || $flag === 'true' || $flag === true;
    }

    public static function clearMustChangePassword(User $user): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        Setting::where('key', self::SETTING_MUST_CHANGE_PREFIX . $user->id)->delete();
    }
}
