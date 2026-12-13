<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Device;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Staff;
use App\Models\Tenant;
use Database\Seeders\DatabaseSeeder;

it('seeds a usable demo café that the API can bootstrap', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class); // idempotent

    $tenant = Tenant::query()->where('slug', 'kafe-mekong')->firstOrFail();

    asTenant($tenant, function () {
        expect(Category::query()->count())->toBe(4)
            ->and(Product::query()->count())->toBe(15)
            ->and(ModifierGroup::query()->pluck('name')->map(fn (array $n) => $n['en'])->sort()->values()->all())->toBe(['Ice', 'Sugar', 'Toppings'])
            ->and(Staff::query()->count())->toBe(4)
            ->and(Product::query()->where('name->en', 'Iced latte')->firstOrFail()->variants()->count())->toBe(2);
    });

    $device = asTenant($tenant, fn () => Device::query()->where('name', 'Counter iPad')->firstOrFail());

    $this->getJson('/api/v1/bootstrap', deviceHeaders($device))
        ->assertOk()
        ->assertJsonPath('exchange_rate.usd_to_khr', 4100)
        ->assertJsonPath('categories.0.name.km', 'កាហ្វេ')
        ->assertJsonCount(15, 'products')
        ->assertJsonCount(3, 'staff'); // Vuthy works at the other branch
});
