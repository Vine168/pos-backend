<?php

declare(strict_types=1);

use App\Enums\StockUnit;
use App\Filament\Office\Resources\Products\Pages\CreateProduct;
use App\Filament\Office\Resources\Products\Pages\EditProduct;
use App\Filament\Office\Resources\Products\ProductForm;
use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\RecipeLine;
use App\Models\StockItem;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    ProductForm::flush();
    $this->world = world();
    $this->menu = menu($this->world);
    $this->owner = User::factory()->forTenant($this->world->tenant)->create(['name' => 'Sokha']);
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($this->owner);
    tenancy()->set($this->world->tenant->id);

    $this->milk = StockItem::query()->create(['name' => ['en' => 'Fresh milk'], 'unit' => StockUnit::Ml, 'unit_cost_usd_cents' => 185]);
    $this->cup = StockItem::query()->create(['name' => ['en' => 'Cup'], 'unit' => StockUnit::Pcs, 'unit_cost_usd_cents' => 10]);
});

it('shows sizes at their full price and the item header', function () {
    $component = Livewire::test(EditProduct::class, ['record' => $this->menu->latte->getRouteKey()])
        ->assertOk()
        ->assertSee('Iced latte')
        ->assertSee(__('products.edit.sold_today', ['n' => 0]));

    expect(array_values($component->get('data.modifier_groups')))->toBe([['id' => (string) $this->menu->toppings->id]]);
    expect(array_values($component->get('data.sizes')))->toEqual([
        ['id' => $this->menu->large->id, 'name_en' => 'Large', 'name_km' => 'ធំ', 'price' => '4.00'],
    ]);
});

it('saves sizes, groups in order, the recipe and branch prices', function () {
    $second = ModifierGroup::factory()->create(['name' => ['en' => 'Sugar']]);
    $other = Branch::factory()->create(['name' => 'BKK1']);

    $component = Livewire::test(EditProduct::class, ['record' => $this->menu->latte->getRouteKey()]);
    $largeKey = array_key_first($component->get('data.sizes'));

    $component
        ->set('data.name.zh', '冰拿铁')
        ->set('data.sizes', [
            'medium' => ['id' => null, 'name_en' => 'Medium', 'name_km' => 'មធ្យម', 'price' => '2.25'],
            $largeKey => ['id' => $this->menu->large->id, 'name_en' => 'Large', 'name_km' => 'ធំ', 'price' => '2.75'],
        ])
        ->set('data.modifier_groups', ['a' => ['id' => (string) $second->id], 'b' => ['id' => (string) $this->menu->toppings->id]])
        ->set('data.recipe', [
            'x' => ['variant_id' => 'all', 'stock_item_id' => (string) $this->milk->id, 'qty' => 120],
            'y' => ['variant_id' => 'all', 'stock_item_id' => (string) $this->cup->id, 'qty' => 1],
            'z' => ['variant_id' => (string) $this->menu->large->id, 'stock_item_id' => (string) $this->milk->id, 'qty' => 180],
        ])
        ->set("data.branches.{$other->id}.price", '2.50')
        ->set("data.branches.{$this->world->branch->id}.available", false)
        ->call('save')
        ->assertHasNoFormErrors();

    $latte = $this->menu->latte->refresh()->load(['variants', 'modifierGroups', 'recipeLines', 'branchSettings']);
    expect($latte->price_usd_cents)->toBe(225)
        ->and($latte->name['zh'])->toBe('冰拿铁')
        ->and($latte->variants->pluck('price_delta_usd_cents', 'name.en')->all())->toBe(['Medium' => 0, 'Large' => 50])
        ->and($latte->modifierGroups->sortBy('pivot.sort')->pluck('id')->values()->all())->toBe([$second->id, $this->menu->toppings->id])
        ->and($latte->recipeLines)->toHaveCount(3)
        ->and(RecipeLine::query()->where('variant_id', $this->menu->large->id)->value('qty'))->toBe(180)
        ->and($latte->branchSettings->firstWhere('branch_id', $other->id)->price_usd_cents_override)->toBe(250)
        ->and($latte->branchSettings->firstWhere('branch_id', $this->world->branch->id)->available)->toBeFalse();

    // Medium uses the every-size lines, Large its own.
    expect(ProductForm::recipeCost([
        ['variant_id' => 'all', 'stock_item_id' => $this->milk->id, 'qty' => 120],
        ['variant_id' => 'all', 'stock_item_id' => $this->cup->id, 'qty' => 1],
        ['variant_id' => (string) $this->menu->large->id, 'stock_item_id' => $this->milk->id, 'qty' => 180],
    ], $this->menu->large->id))->toBe(33)
        ->and(ProductForm::costLabel(32, 225))->toBe('$0.32 · 86%');
});

it('marks an item sold out until the business day ends, and back', function () {
    Livewire::test(EditProduct::class, ['record' => $this->menu->croissant->getRouteKey()])
        ->set('data.sold_out_today', true)
        ->set('data.send_to_kitchen', false)
        ->call('save')
        ->assertHasNoFormErrors();

    $setting = BranchProduct::query()->where('product_id', $this->menu->croissant->id)->sole();
    expect($setting->sold_out)->toBeTrue()
        ->and($setting->sold_out_until?->isFuture())->toBeTrue()
        ->and($this->menu->croissant->refresh()->send_to_kitchen)->toBeFalse();

    Livewire::test(EditProduct::class, ['record' => $this->menu->croissant->getRouteKey()])
        ->assertSchemaStateSet(['sold_out_today' => true])
        ->set('data.sold_out_today', false)
        ->call('save');

    expect(BranchProduct::query()->where('product_id', $this->menu->croissant->id)->exists())->toBeFalse();
});

it('creates an item with sizes', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => ['en' => 'Brown sugar tea', 'km' => 'តែស្ករត្នោត'],
            'sizes' => [
                ['id' => null, 'name_en' => 'Medium', 'name_km' => null, 'price' => '2.25'],
                ['id' => null, 'name_en' => 'Large', 'name_km' => null, 'price' => '2.75'],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $tea = Product::query()->where('name->en', 'Brown sugar tea')->with('variants')->sole();
    expect($tea->price_usd_cents)->toBe(225)->and($tea->variants->pluck('price_delta_usd_cents')->all())->toBe([0, 50]);
});

it('duplicates an item hidden, with its sizes and recipe', function () {
    RecipeLine::query()->create(['product_id' => $this->menu->latte->id, 'variant_id' => $this->menu->large->id, 'stock_item_id' => $this->milk->id, 'qty' => 200]);

    Livewire::test(EditProduct::class, ['record' => $this->menu->latte->getRouteKey()])
        ->callAction('duplicate');

    $copy = Product::query()->where('name->en', 'Iced latte (copy)')->with(['variants', 'recipeLines', 'modifierGroups'])->sole();
    expect($copy->active)->toBeFalse()
        ->and($copy->variants)->toHaveCount(1)
        ->and($copy->recipeLines->sole()->variant_id)->toBe($copy->variants->sole()->id)
        ->and($copy->modifierGroups->pluck('id')->all())->toBe([$this->menu->toppings->id]);
});
