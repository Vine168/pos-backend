<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Local/demo data only. Never run in production.
     *
     * Platform admin: admin@pos.test / password  (/admin)
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command->warn('Seeders are for local/demo environments only.');

            return;
        }

        User::query()->firstOrCreate(['email' => 'admin@pos.test'], [
            'name' => 'Platform Admin',
            'password' => 'password',
            'role' => UserRole::SuperAdmin,
            'tenant_id' => null,
        ]);

        $this->call(DemoCafeSeeder::class);
    }
}
