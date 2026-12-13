<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\Device;
use App\Models\ExchangeRate;
use App\Models\Staff;
use App\Models\Tenant;
use App\Services\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\TestWorld;

/*
| Feature tests boot the full application and run against a fresh PostgreSQL
| schema (see phpunit.xml). Unit tests are plain PHP and never touch the DB.
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

function tenancy(): TenantContext
{
    return app(TenantContext::class);
}

/**
 * Run a callback as a tenant (for creating test data); restores the context afterwards.
 *
 * @template T
 *
 * @param  callable(): T  $callback
 * @return T
 */
function asTenant(Tenant|int $tenant, callable $callback): mixed
{
    return tenancy()->run($tenant instanceof Tenant ? $tenant->id : $tenant, $callback);
}

/**
 * A tenant with one branch, a paired POS device, a cashier and a manager (PIN 1234 / 9999)
 * and an exchange rate of 4,000. Leaves no tenant in context.
 *
 * @param  array<string, mixed>  $tenantAttributes
 */
function world(array $tenantAttributes = []): TestWorld
{
    $tenant = Tenant::factory()->create($tenantAttributes);

    return asTenant($tenant, function () use ($tenant): TestWorld {
        $branch = Branch::factory()->create(['name' => 'Main']);
        $device = Device::factory()->create(['branch_id' => $branch->id]);
        $cashier = Staff::factory()->create(['name' => 'Dara', 'branch_id' => $branch->id]);
        $manager = Staff::factory()->manager()->withPin('9999')->create(['name' => 'Sokha']);
        $rate = ExchangeRate::factory()->create(['usd_to_khr' => 4000]);

        return new TestWorld($tenant, $branch, $device, $cashier, $manager, $rate);
    });
}

/**
 * Headers for a device request (and optionally a signed-in staff member).
 *
 * @return array<string, string>
 */
function deviceHeaders(Device $device, ?Staff $staff = null): array
{
    $headers = ['Authorization' => 'Bearer '.asTenant($device->tenant_id, fn () => $device->createToken('test')->plainTextToken)];

    if ($staff !== null) {
        $headers['X-Staff-Token'] = asTenant($device->tenant_id, fn () => app(App\Actions\Staff\LoginStaffWithPin::class)
            ->handle($device, $staff->id, $staff->isManager() ? '9999' : '1234')->plainTextToken);
    }

    return $headers;
}
