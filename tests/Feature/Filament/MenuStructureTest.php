<?php

declare(strict_types=1);

use App\Filament\Office\Resources\Categories\Pages\ManageCategories;
use App\Filament\Office\Resources\ModifierGroups\ModifierGroupResource;
use App\Filament\Office\Resources\ModifierGroups\Pages\CreateModifierGroup;
use App\Filament\Office\Resources\ModifierGroups\Pages\EditModifierGroup;
use App\Filament\Office\Resources\ModifierGroups\Pages\ListModifierGroups;
use App\Models\ModifierGroup;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->world = world();
    $this->menu = menu($this->world);
    $this->actingAs(User::factory()->forTenant($this->world->tenant)->create());
    Filament::setCurrentPanel(Filament::getPanel('office'));
    tenancy()->set($this->world->tenant->id);
});

it('maps "customer must pick" to min, max and required', function () {
    expect(ModifierGroupResource::pickOf(1, 1, true))->toBe('one')
        ->and(ModifierGroupResource::pickOf(0, 1, false))->toBe('up_to_one')
        ->and(ModifierGroupResource::pickOf(0, 3, false))->toBe('many')
        ->and(ModifierGroupResource::pickOf(1, 3, true))->toBe('required_many')
        ->and(ModifierGroupResource::applyPick(['max_select' => 3], 'many'))->toMatchArray(['min_select' => 0, 'max_select' => 3, 'required' => false])
        ->and(ModifierGroupResource::applyPick(['max_select' => 3], 'one'))->toMatchArray(['min_select' => 1, 'max_select' => 1, 'required' => true]);
});

it('creates a group with its options and a default', function () {
    Livewire::test(CreateModifierGroup::class)
        ->assertSee(__('products.structure.title'))
        ->fillForm([
            'name' => ['en' => 'Sugar level', 'km' => 'កម្រិតស្ករ'],
            'pick' => 'one',
            'modifiers' => [
                ['name' => ['en' => '50%'], 'price_usd_cents' => '0.00', 'is_default' => false],
                ['name' => ['en' => '70%'], 'price_usd_cents' => '0.00', 'is_default' => true],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $group = ModifierGroup::query()->where('name->en', 'Sugar level')->with('modifiers')->sole();
    expect([$group->min_select, $group->max_select, $group->required])->toBe([1, 1, true])
        ->and($group->modifiers->pluck('name.en')->all())->toBe(['50%', '70%'])
        ->and($group->modifiers->where('is_default', true)->pluck('name.en')->all())->toBe(['70%']);
});

it('allows only as many defaults as can be picked', function () {
    Livewire::test(CreateModifierGroup::class)
        ->fillForm([
            'name' => ['en' => 'Ice'],
            'pick' => 'one',
            'modifiers' => [
                ['name' => ['en' => 'Less'], 'price_usd_cents' => '0.00', 'is_default' => true],
                ['name' => ['en' => 'Normal'], 'price_usd_cents' => '0.00', 'is_default' => true],
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['modifiers']);
});

it('edits a group and lists groups and categories with their counts', function () {
    Livewire::test(EditModifierGroup::class, ['record' => $this->menu->toppings->getRouteKey()])
        ->assertOk()
        ->assertSee(trans_choice('products.structure.used_by', 1, ['n' => 1]))
        ->assertSchemaStateSet(['pick' => ModifierGroupResource::pickOf($this->menu->toppings->min_select, $this->menu->toppings->max_select, $this->menu->toppings->required)])
        ->fillForm(['pick' => 'many', 'max_select' => 2])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->menu->toppings->refresh()->max_select)->toBe(2);

    Livewire::test(ListModifierGroups::class)->assertCanSeeTableRecords([$this->menu->toppings])->assertSee(trans_choice('products.structure.options_count', 2, ['n' => 2]));
    Livewire::test(ManageCategories::class)->assertOk()->assertSee(__('products.structure.drag_note'));
});
