<?php

declare(strict_types=1);

use App\Enums\Module;
use App\Filament\Office\Resources\DiningTables\Pages\ManageDiningTables;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->world = world(['modules' => [Module::Core->value, Module::Restaurant->value]]);
    $this->menu = menu($this->world);
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);

    [$this->t1, $this->t2, $this->elsewhere] = asTenant($this->world->tenant, fn () => [
        DiningTable::factory()->create(['branch_id' => $this->world->branch->id, 'name' => 'T1', 'sort' => 1]),
        DiningTable::factory()->create(['branch_id' => $this->world->branch->id, 'name' => 'T2', 'sort' => 2]),
        DiningTable::factory()->create(['branch_id' => Branch::factory()->create()->id, 'name' => 'X1']),
    ]);
});

it('puts the branch tables in the bootstrap', function () {
    $this->getJson('/api/v1/bootstrap', deviceHeaders($this->world->device))
        ->assertOk()
        ->assertJsonCount(2, 'tables')
        ->assertJsonPath('tables.0.name', 'T1');
});

it('opens orders on a table and shows them on the floor view', function () {
    $order = orderPayload([line($this->menu->croissant)], ['type' => 'dine_in', 'table_id' => $this->t1->id]);

    $this->postJson('/api/v1/orders', $order, $this->headers)
        ->assertCreated()->assertJsonPath('data.table_id', $this->t1->id);

    $this->getJson('/api/v1/tables', deviceHeaders($this->world->device))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'T1')
        ->assertJsonPath('data.0.open_orders.0.id', $order['id'])
        ->assertJsonPath('data.1.open_orders', []);

    // Paid orders leave the table.
    $this->postJson("/api/v1/orders/{$order['id']}/payments", ['id' => (string) Illuminate\Support\Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 200], $this->headers);
    $this->getJson('/api/v1/tables', deviceHeaders($this->world->device))->assertJsonPath('data.0.open_orders', []);
});

it('refuses tables of another branch, inactive or unknown ones', function () {
    asTenant($this->world->tenant, fn () => $this->t2->update(['active' => false]));

    foreach ([$this->elsewhere->id, $this->t2->id, 999999] as $tableId) {
        $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)], ['table_id' => $tableId]), $this->headers)
            ->assertStatus(422)->assertJsonPath('code', 'TABLE_NOT_FOUND');
    }
});

it('needs the restaurant module', function () {
    asTenant($this->world->tenant, fn () => $this->world->tenant->update(['modules' => [Module::Core->value]]));

    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)], ['table_id' => $this->t1->id]), $this->headers)
        ->assertStatus(403)->assertJsonPath('code', 'MODULE_NOT_ENABLED');
    $this->getJson('/api/v1/tables', deviceHeaders($this->world->device))->assertStatus(403);
    $this->getJson('/api/v1/bootstrap', deviceHeaders($this->world->device))->assertJsonCount(0, 'tables');
});

it('lets the office manage tables only with the module, and only its own', function () {
    $owner = User::factory()->forTenant($this->world->tenant)->create();
    $other = world(['modules' => [Module::Core->value, Module::Restaurant->value]]);
    $foreign = asTenant($other->tenant, fn () => DiningTable::factory()->create(['branch_id' => $other->branch->id]));

    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($owner);
    tenancy()->set($this->world->tenant->id);

    Livewire::test(ManageDiningTables::class)
        ->assertCanSeeTableRecords([$this->t1, $this->t2])
        ->assertCanNotSeeTableRecords([$foreign])
        ->callAction('create', ['branch_id' => $this->world->branch->id, 'name' => 'T3', 'seats' => 2])
        ->assertHasNoActionErrors();

    expect(DiningTable::query()->where('name', 'T3')->exists())->toBeTrue();

    $this->world->tenant->update(['modules' => [Module::Core->value]]);
    $this->actingAs($owner->fresh());
    $this->get('/office/branches/dining-tables')->assertForbidden();
});

it('names the table on kitchen tickets', function () {
    $order = orderPayload([line($this->menu->croissant)], ['type' => 'dine_in', 'table_id' => $this->t2->id, 'send_to_kitchen' => true]);
    $this->postJson('/api/v1/orders', $order, $this->headers)->assertCreated();

    $this->getJson('/api/v1/kitchen/tickets', deviceHeaders($this->world->device))
        ->assertJsonPath('data.0.table', ['id' => $this->t2->id, 'name' => 'T2']);
});
