<?php

declare(strict_types=1);

use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Staff;

beforeEach(function () {
    $this->world = world();
    $this->headers = deviceHeaders($this->world->device);

    [$this->category, $this->product, $this->group] = asTenant($this->world->tenant, function () {
        $category = Category::factory()->create(['name' => ['en' => 'Coffee', 'km' => 'កាហ្វេ']]);
        $product = Product::factory()->price(250)->create(['category_id' => $category->id, 'name' => ['en' => 'Iced latte', 'km' => 'ឡាតេទឹកកក']]);
        ProductVariant::factory()->create(['product_id' => $product->id]);
        $group = ModifierGroup::factory()->create();
        Modifier::factory()->count(2)->create(['modifier_group_id' => $group->id]);
        $product->modifierGroups()->attach($group->id);

        return [$category, $product, $group];
    });
});

it('returns everything the POS needs', function () {
    $response = $this->getJson('/api/v1/bootstrap', $this->headers)->assertOk();

    $response
        ->assertJsonPath('full', true)
        ->assertJsonPath('tenant.id', $this->world->tenant->id)
        ->assertJsonPath('tenant.khr_rounding.unit', 100)
        ->assertJsonPath('branch.id', $this->world->branch->id)
        ->assertJsonPath('branch.business_day_cutoff', '04:00')
        ->assertJsonPath('device.id', $this->world->device->id)
        ->assertJsonPath('exchange_rate.usd_to_khr', 4000)
        ->assertJsonPath('categories.0.name.km', 'កាហ្វេ')
        ->assertJsonPath('products.0.price_usd_cents', 250)
        ->assertJsonPath('products.0.variants.0.price_delta_usd_cents', 50)
        ->assertJsonPath('products.0.modifier_group_ids', [$this->group->id])
        ->assertJsonCount(2, 'modifier_groups.0.modifiers')
        ->assertJsonPath('tables', [])
        ->assertJsonCount(2, 'staff');

    expect(json_encode($response->json('staff')))->not->toContain('pin');
});

it('uses the latest effective exchange rate, ignoring future ones', function () {
    asTenant($this->world->tenant, function () {
        ExchangeRate::factory()->create(['usd_to_khr' => 4100, 'effective_from' => now()->subMinute()]);
        ExchangeRate::factory()->create(['usd_to_khr' => 4200, 'effective_from' => now()->addDay()]);
    });

    $this->getJson('/api/v1/bootstrap', $this->headers)->assertJsonPath('exchange_rate.usd_to_khr', 4100);
});

it('applies branch overrides and sold-out flags', function () {
    asTenant($this->world->tenant, fn () => BranchProduct::query()->create([
        'branch_id' => $this->world->branch->id,
        'product_id' => $this->product->id,
        'sold_out' => true,
        'price_usd_cents_override' => 300,
    ]));

    $this->getJson('/api/v1/bootstrap', $this->headers)
        ->assertJsonPath('products.0.price_usd_cents', 300)
        ->assertJsonPath('products.0.base_price_usd_cents', 250)
        ->assertJsonPath('products.0.sold_out', true)
        ->assertJsonPath('products.0.available', true);
});

it('full sync leaves out inactive and deleted records', function () {
    asTenant($this->world->tenant, function () {
        Product::factory()->create(['active' => false]);
        Product::factory()->create()->delete();
        Staff::factory()->inactive()->create();
    });

    $this->getJson('/api/v1/bootstrap', $this->headers)
        ->assertJsonCount(1, 'products')
        ->assertJsonCount(2, 'staff');
});

it('delta sync returns only changes and deleted ids', function () {
    $first = $this->getJson('/api/v1/bootstrap', $this->headers)->json('server_time');
    $this->travel(5)->seconds();

    $newProduct = asTenant($this->world->tenant, function () {
        $this->category->delete();
        $this->product->variants()->first()?->update(['price_delta_usd_cents' => 75]);

        return Product::factory()->create();
    });

    $delta = $this->getJson('/api/v1/bootstrap?updated_since='.urlencode($first), $this->headers)
        ->assertOk()
        ->assertJsonPath('full', false);

    expect(collect($delta->json('products'))->pluck('id')->sort()->values()->all())
        ->toBe(collect([$this->product->id, $newProduct->id])->sort()->values()->all())
        ->and($delta->json('deleted.categories'))->toBe([$this->category->id])
        ->and($delta->json('modifier_groups'))->toBe([])
        ->and($delta->json('staff'))->toBe([]);
});

it('a modifier change marks its group as changed', function () {
    $first = $this->getJson('/api/v1/bootstrap', $this->headers)->json('server_time');
    $this->travel(5)->seconds();

    asTenant($this->world->tenant, fn () => $this->group->modifiers()->first()?->update(['price_usd_cents' => 50]));

    $this->getJson('/api/v1/bootstrap?updated_since='.urlencode($first), $this->headers)
        ->assertJsonCount(1, 'modifier_groups')
        ->assertJsonPath('modifier_groups.0.id', $this->group->id);
});

it('requires a device token', function () {
    $this->getJson('/api/v1/bootstrap')->assertStatus(401)->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('validates updated_since', function () {
    $this->getJson('/api/v1/bootstrap?updated_since=yesterday-ish', $this->headers)
        ->assertStatus(422)->assertJsonValidationErrors(['updated_since']);
});

it('sends which option is the shop default', function () {
    asTenant($this->world->tenant, fn () => $this->group->modifiers()->orderBy('sort')->orderBy('id')->first()->update(['is_default' => true]));

    $this->getJson('/api/v1/bootstrap', $this->headers)
        ->assertOk()
        ->assertJsonPath('modifier_groups.0.modifiers.0.is_default', true)
        ->assertJsonPath('modifier_groups.0.modifiers.1.is_default', false);
});

it('sends the receipt template and which name comes first', function () {
    $this->world->tenant->update(['receipt' => ['paper_width' => 80, 'footer' => 'See you'], 'preferences' => ['names_first' => 'en']]);

    $this->getJson('/api/v1/bootstrap', $this->headers)
        ->assertOk()
        ->assertJsonPath('tenant.receipt.paper_width', 80)
        ->assertJsonPath('tenant.receipt.footer', 'See you')
        ->assertJsonPath('tenant.receipt.show_riel', true)
        ->assertJsonPath('tenant.names_first', 'en');
});
