<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Data\NewTenant;
use App\Enums\Module;
use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Onboards a shop: tenant + owner login + first branch + starting exchange rate.
 * Self-signed-up shops (`needsSetup`) start in the setup wizard.
 */
final readonly class CreateTenant
{
    public function __construct(private TenantContext $tenancy) {}

    public function handle(NewTenant $data): Tenant
    {
        return DB::transaction(function () use ($data): Tenant {
            $modules = array_values(array_unique(array_merge(
                [Module::Core->value],
                array_map(fn (Module $m): string => $m->value, $data->modules),
            )));

            $tenant = Tenant::query()->create([
                'name' => $data->name,
                'slug' => $data->slug,
                'business_type' => $data->businessType,
                'modules' => $modules,
                'status' => TenantStatus::Active,
                'onboarded_at' => $data->needsSetup ? null : Date::now(),
            ]);

            User::query()->create([
                'tenant_id' => $tenant->id,
                'name' => $data->ownerName,
                'email' => $data->ownerEmail,
                'phone' => $data->ownerPhone,
                'phone_verified_at' => $data->ownerPhone !== null ? Date::now() : null,
                'password' => $data->ownerPassword,
                'role' => UserRole::Owner,
            ]);

            $this->tenancy->run($tenant->id, function () use ($data): void {
                Branch::query()->create(['name' => $data->branchName]);
                ExchangeRate::query()->create([
                    'usd_to_khr' => $data->usdToKhr ?? (int) config('pos.default_usd_to_khr'),
                    'effective_from' => Date::now(),
                ]);
            });

            return $tenant;
        });
    }
}
