<?php

declare(strict_types=1);

use App\Filament\Office\Resources\Orders\Pages\ListOrders;
use App\Filament\Office\Resources\Orders\Pages\ViewOrder;
use App\Filament\Office\Resources\Shifts\Pages\ListShifts;
use App\Models\Order;
use App\Models\Shift;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->a = world(['name' => 'Shop A']);
    $this->b = world(['name' => 'Shop B']);

    foreach ([$this->a, $this->b] as $world) {
        $headers = deviceHeaders($world->device, $world->manager);
        $menu = menu($world);
        $shift = openShift($headers, 1000, 50000);
        $order = orderPayload([line($menu->latte)]);
        $this->postJson('/api/v1/orders', $order, $headers)->assertCreated();
        $this->postJson("/api/v1/orders/{$order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'cash', 'tendered_usd_cents' => 500], $headers)->assertCreated();
        $this->postJson("/api/v1/shifts/{$shift}/close", ['counted_cash_usd_cents' => 1500, 'counted_cash_khr' => 44000], $headers)->assertOk();
    }

    $this->owner = User::factory()->forTenant($this->a->tenant)->create();
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($this->owner);
    tenancy()->set($this->a->tenant->id);
});

it('lists the shop orders only and shows one', function () {
    $mine = Order::query()->sole();
    $theirs = tenancy()->run($this->b->tenant->id, fn () => Order::query()->sole());

    Livewire::test(ListOrders::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs]);

    Livewire::test(ViewOrder::class, ['record' => $mine->getRouteKey()])
        ->assertOk()
        ->assertSee('Iced latte')
        ->assertSee('$3.50');

    $this->get('/office/sales/orders/'.$theirs->getRouteKey())->assertNotFound();
});

it('lists the shop shifts with their cash', function () {
    $mine = Shift::query()->sole();
    $theirs = tenancy()->run($this->b->tenant->id, fn () => Shift::query()->sole());

    Livewire::test(ListShifts::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs]);
});

it('has no create or edit for orders', function () {
    $this->get('/office/sales/orders/create')->assertNotFound();
});
