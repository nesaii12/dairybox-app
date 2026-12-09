<?php

namespace App\Console\Commands;

use App\Services\DefaultAdminService;
use Illuminate\Console\Command;

class EnsureDefaultAdminCommand extends Command
{
    protected $signature = 'app:ensure-default-admin';

    protected $description = 'Create the default administrator account in the existing database if it does not yet exist.';

    public function handle(): int
    {
        $admin = DefaultAdminService::ensureDefaultAdminExists();

        if (!$admin) {
            $this->warn('Users table not initialized yet; skipped.');
            return self::SUCCESS;
        }

        $this->info("Default admin ready: {$admin->email} (ID: {$admin->id}, must change password: " . (DefaultAdminService::mustChangePassword($admin) ? 'yes' : 'no') . ').');

        return self::SUCCESS;
    }
}
