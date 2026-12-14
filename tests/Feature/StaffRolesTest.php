<?php

declare(strict_types=1);

use App\Enums\StaffRole;
use App\Filament\Office\Pages\Subscription;
use App\Filament\Office\Resources\Staff\Pages\ManageStaff;
use App\Filament\Office\Resources\Staff\StaffResource;
use App\Models\Staff;
use App\Models\StaffSession;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;

beforeEach(function () {
    $this->world = world();
    $this->menu = menu($this->world);
    [$this->waiter, $this->cook] = asTenant($this->world->tenant, fn () => [
        Staff::factory()->create(['name' => 'Dara W', 'role' => StaffRole::Waiter]),
        Staff::factory()->create(['name' => 'Mony K', 'role' => StaffRole::Kitchen]),
    ]);
});

it('keeps kitchen staff off the till', function () {
    $this->postJson('/api/v1/staff/pin-login', ['staff_id' => $this->cook->id, 'pin' => '1234'], deviceHeaders($this->world->device))
        ->assertJsonPath('code', 'STAFF_NOT_ALLOWED_HERE');
});

it('needs a manager for any discount a waiter gives', function () {
    $headers = deviceHeaders($this->world->device, $this->waiter);

    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant, 5)], ['discount' => ['type' => 'percent', 'value' => 500, 'reason' => 'regular']]), $headers)
        ->assertStatus(403)->assertJsonPath('code', 'MANAGER_APPROVAL_REQUIRED');

    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant, 5)], [
        'discount' => ['type' => 'percent', 'value' => 500, 'reason' => 'regular'],
        'approval' => ['staff_id' => $this->world->manager->id, 'pin' => '9999'],
    ]), $headers)->assertCreated()->assertJsonPath('data.discount.approved_by', $this->world->manager->id);
});

it('lets cashiers but not waiters close the shift', function () {
    $cashier = deviceHeaders($this->world->device, $this->world->cashier);
    $shift = openShift($cashier);

    $this->postJson("/api/v1/shifts/{$shift}/close", ['counted_cash_usd_cents' => 0, 'counted_cash_khr' => 0], deviceHeaders($this->world->device, $this->waiter))
        ->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');

    $this->postJson("/api/v1/shifts/{$shift}/close", ['counted_cash_usd_cents' => 0, 'counted_cash_khr' => 0], deviceHeaders($this->world->device, $this->world->cashier))->assertOk();
});

it('leaves staff and billing to the owner', function () {
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $manager = User::factory()->manager()->forTenant($this->world->tenant)->create();
    $this->actingAs($manager);
    tenancy()->set($this->world->tenant->id);

    expect(StaffResource::canAccess())->toBeFalse()->and(Subscription::canAccess())->toBeFalse();
    $this->get(StaffResource::getUrl())->assertForbidden();
});

it('lists staff with when they were last active and the role table', function () {
    asTenant($this->world->tenant, fn () => StaffSession::query()->forceCreate([
        'tenant_id' => $this->world->tenant->id, 'device_id' => $this->world->device->id, 'staff_id' => $this->world->cashier->id,
        'token_hash' => str_repeat('a', 64), 'started_at' => Date::now(), 'last_activity_at' => Date::now(),
    ]));
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs(User::factory()->forTenant($this->world->tenant)->create());
    tenancy()->set($this->world->tenant->id);

    Livewire::test(ManageStaff::class)
        ->assertOk()
        ->assertSee(__('staff.list', ['n' => 4]))
        ->assertSee(__('staff.today_at', ['time' => now($this->world->tenant->timezone)->format('H:i')]))
        ->assertSee(__('staff.never'))
        ->assertSee(__('staff.perm.title'))
        ->assertSee(__('staff.perm.up_to', ['pct' => '10']));
});
