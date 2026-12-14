<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\Device;
use App\Models\ExchangeRate;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Staff;
use App\Models\Tenant;
use App\Services\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\PosMenu;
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

/**
 * A small menu in the world's tenant: an iced latte ($3.50) with a Large variant
 * (+$0.50) and an optional toppings group (pearl +$0.25, jelly +$0.30), and a
 * croissant ($2.00).
 */
function menu(TestWorld $world): PosMenu
{
    return asTenant($world->tenant, function (): PosMenu {
        $latte = Product::factory()->price(350)->create(['name' => ['en' => 'Iced latte', 'km' => 'ឡាតេទឹកកក']]);
        $large = ProductVariant::factory()->create(['product_id' => $latte->id, 'name' => ['en' => 'Large', 'km' => 'ធំ'], 'price_delta_usd_cents' => 50]);
        $toppings = ModifierGroup::factory()->create();
        $pearl = Modifier::factory()->create(['modifier_group_id' => $toppings->id, 'price_usd_cents' => 25]);
        $jelly = Modifier::factory()->create(['modifier_group_id' => $toppings->id, 'name' => ['en' => 'Jelly', 'km' => 'ចាហួយ'], 'price_usd_cents' => 30]);
        $latte->modifierGroups()->attach($toppings->id);
        $croissant = Product::factory()->price(200)->create(['name' => ['en' => 'Croissant', 'km' => 'នំក្រូសង់']]);

        return new PosMenu($latte, $large, $toppings, $pearl, $jelly, $croissant);
    });
}

/**
 * One order line for the API.
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function line(Product $product, int $qty = 1, array $extra = []): array
{
    return ['id' => (string) Str::uuid(), 'product_id' => $product->id, 'qty' => $qty] + $extra;
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function orderPayload(array $items, array $extra = []): array
{
    return ['id' => (string) Str::uuid(), 'items' => $items] + $extra;
}

/**
 * Opens a shift on the device through the API and returns its id.
 *
 * @param  array<string, string>  $headers  device + staff headers
 */
function openShift(array $headers, int $usdCents = 0, int $khr = 0): string
{
    $id = (string) Str::uuid();

    test()->postJson('/api/v1/shifts', ['id' => $id, 'opening_cash_usd_cents' => $usdCents, 'opening_cash_khr' => $khr], $headers)->assertCreated();

    return $id;
}
