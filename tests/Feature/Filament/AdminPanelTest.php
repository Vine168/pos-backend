<?php

declare(strict_types=1);

use App\Filament\Admin\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Admin\Resources\Tenants\Pages\ListTenants;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('is only for super admins', function () {
    $owner = User::factory()->create();

    $this->actingAs($owner)->get('/admin')->assertForbidden();
    $this->actingAs($this->admin)->get('/admin')->assertRedirect('/admin/tenants');
    $this->actingAs($this->admin)->get('/admin/tenants')->assertOk();
    $this->actingAs($this->admin)->get('/admin/users')->assertOk();
});

it('lists tenants across the platform', function () {
    $a = world(['name' => 'Shop A']);
    $b = world(['name' => 'Shop B']);

    $this->actingAs($this->admin);
    tenancy()->withoutTenancy(fn () => Livewire::test(ListTenants::class)->assertCanSeeTableRecords([$a->tenant, $b->tenant]));
});

it('onboards a tenant with owner, branch and starting rate', function () {
    $this->actingAs($this->admin);

    tenancy()->withoutTenancy(fn () => Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Brown Coffee BKK',
            'slug' => 'brown-bkk',
            'business_type' => 'cafe',
            'modules' => ['cafe', 'qr_menu'],
            'owner_name' => 'Srey',
            'owner_email' => 'owner@brown.test',
            'owner_password' => 'very-secret-1',
        ])
        ->call('create')
        ->assertHasNoFormErrors());

    $tenant = Tenant::query()->where('slug', 'brown-bkk')->firstOrFail();
    expect($tenant->modules)->toBe(['core', 'cafe', 'qr_menu'])
        ->and(User::query()->where('email', 'owner@brown.test')->value('tenant_id'))->toBe($tenant->id)
        ->and(asTenant($tenant, fn () => Branch::query()->count()))->toBe(1)
        ->and(asTenant($tenant, fn () => ExchangeRate::current()?->usd_to_khr))->toBe(4000);
});

it('suspends and reactivates a tenant', function () {
    $w = world();
    $this->actingAs($this->admin);

    tenancy()->withoutTenancy(fn () => Livewire::test(ListTenants::class)->callTableAction('suspend', $w->tenant));
    expect($w->tenant->fresh()?->isActive())->toBeFalse();

    tenancy()->withoutTenancy(fn () => Livewire::test(ListTenants::class)->callTableAction('activate', $w->tenant));
    expect($w->tenant->fresh()?->isActive())->toBeTrue();
});

it('has login pages for both panels', function () {
    $this->get('/admin/login')->assertOk();
    $this->get('/office/login')->assertOk();
});
