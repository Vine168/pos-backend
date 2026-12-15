<?php

declare(strict_types=1);

use App\Filament\Office\Pages\BusinessSettings;
use App\Filament\Office\Pages\Dashboard;
use App\Filament\Office\Pages\QrMenuSettings;
use App\Filament\Office\Resources\StockItems\Pages\ListStockItems;
use App\Models\ExchangeRate;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

// BO-States: the shared empty, no-permission, no-results and undo states.

beforeEach(function () {
    $this->world = world();
    $this->owner = User::factory()->forTenant($this->world->tenant)->create(['locale' => 'en', 'name' => 'Sokha']);
    $this->actingAs($this->owner);
    Filament::setCurrentPanel(Filament::getPanel('office'));
    tenancy()->set($this->world->tenant->id);
});

it('greets the first day with no sales and the way to set up a register', function () {
    Livewire::test(Dashboard::class)
        ->assertSee('No sales yet today')
        ->assertSee('Set up a register')
        ->assertSee('See yesterday');
});

it('tells a manager who they are and whom to ask on a page that is not theirs', function () {
    $this->actingAs(User::factory()->forTenant($this->world->tenant)->manager()->create(['name' => 'Sreypov', 'locale' => 'en']));

    $this->get(QrMenuSettings::getUrl())
        ->assertForbidden()
        ->assertSee('Sreypov (Manager)')
        ->assertSee('Ask Sokha to change your role')
        ->assertSee('Back to Home');
});

it('offers to add a stock item that the search did not find', function () {
    Livewire::test(ListStockItems::class)
        ->searchTable('oat milk')
        ->assertSee('No stock item called “oat milk”', false)
        ->assertSee('Add “oat milk”', false)
        ->callTableAction('clearSearch')
        ->assertSet('tableSearch', '');
});

it('can undo a rate change by putting the previous rate back', function () {
    menu($this->world);
    $before = ExchangeRate::current()?->usd_to_khr;

    Livewire::test(BusinessSettings::class)
        ->fillForm(['rate' => 4050])
        ->call('save')
        ->assertNotified('$1 = ៛4,050')
        ->dispatch('undo-rate', rate: 4050, before: $before)
        ->assertSet('data.rate', $before);

    expect(ExchangeRate::current()?->usd_to_khr)->toBe($before)
        ->and(ExchangeRate::query()->count())->toBe(3);
});
