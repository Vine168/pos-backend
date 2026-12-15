<?php

declare(strict_types=1);

use App\Filament\Office\Pages\BusinessSettings;
use App\Filament\Office\Resources\Categories\Pages\ManageCategories;
use App\Filament\Office\Resources\ExchangeRates\Pages\ManageExchangeRates;
use App\Filament\Office\Resources\Products\Pages\CreateProduct;
use App\Filament\Office\Resources\Products\Pages\EditProduct;
use App\Filament\Office\Resources\Products\Pages\ListProducts;
use App\Filament\Office\Resources\Staff\Pages\ManageStaff;
use App\Filament\Office\Widgets\BranchDevices;
use App\Models\Category;
use App\Models\Device;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\Staff;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->a = world(['name' => 'Shop A']);
    $this->b = world(['name' => 'Shop B']);
    $this->owner = User::factory()->forTenant($this->a->tenant)->create();

    [$this->aProduct, $this->bProduct] = [
        asTenant($this->a->tenant, fn () => Product::factory()->create(['name' => ['en' => 'A latte', 'km' => 'A']])),
        asTenant($this->b->tenant, fn () => Product::factory()->create(['name' => ['en' => 'B secret', 'km' => 'B']])),
    ];

    Filament::setCurrentPanel(Filament::getPanel('office'));
});

/** Sign in as the A owner, the way /office does (tenant set by the panel middleware). */
function actingAsOwner(User $owner): void
{
    test()->actingAs($owner);
    tenancy()->set((int) $owner->tenant_id);
}

describe('access', function () {
    it('lets owners and managers in, keeps others out', function () {
        $this->actingAs($this->owner)->get('/office')->assertOk();

        $manager = User::factory()->manager()->forTenant($this->a->tenant)->create();
        $this->actingAs($manager)->get('/office')->assertOk();

        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->get('/office')->assertForbidden();
    });

    it('locks out users of a suspended tenant', function () {
        $this->a->tenant->update(['status' => 'suspended']);

        $this->actingAs($this->owner)->get('/office')->assertForbidden();
    });

    it('redirects guests to the login page', function () {
        $this->get('/office')->assertRedirect('/office/login');
    });

    it('only owners see business settings', function () {
        $manager = User::factory()->manager()->forTenant($this->a->tenant)->create();
        $this->actingAs($manager)->get('/office/settings/business')->assertForbidden();
        $this->actingAs($this->owner)->get('/office/settings/business')->assertOk();
    });
});

describe('tenant isolation', function () {
    it('lists only the own tenant products', function () {
        actingAsOwner($this->owner);

        Livewire::test(ListProducts::class)
            ->assertCanSeeTableRecords([$this->aProduct])
            ->assertCanNotSeeTableRecords([$this->bProduct]);
    });

    it('returns 404 for another tenant record URL', function () {
        $this->actingAs($this->owner)->get("/office/menu/products/{$this->bProduct->id}/edit")->assertNotFound();
        $this->actingAs($this->owner)->get("/office/menu/products/{$this->aProduct->id}/edit")->assertOk();
    });

    it('renders every office page without leaking the other tenant', function (string $url) {
        $response = $this->actingAs($this->owner)->get($url)->assertOk();

        expect($response->getContent())->not->toContain('B secret')->not->toContain('Shop B');
    })->with(['/office', '/office/menu/products', '/office/menu/categories', '/office/menu/modifier-groups', '/office/branches/branches', '/office/staff', '/office/settings/exchange-rates', '/office/settings/business']);
});

describe('catalog', function () {
    it('creates a product with dollar input stored as cents', function () {
        actingAsOwner($this->owner);
        $category = Category::factory()->create(['name' => ['en' => 'Coffee', 'km' => 'កាហ្វេ']]);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => ['en' => 'Mocha', 'km' => 'ម៉ូកា'],
                'category_id' => $category->id,
                'price_usd_cents' => '2.75',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::query()->where('name->en', 'Mocha')->firstOrFail();
        expect($product->price_usd_cents)->toBe(275)->and($product->tenant_id)->toBe($this->a->tenant->id);
    });

    it('rejects invalid dollar amounts', function () {
        actingAsOwner($this->owner);

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => ['en' => 'Bad'], 'price_usd_cents' => '2.555'])
            ->call('create')
            ->assertHasFormErrors(['price_usd_cents']);
    });

    it('shows the stored cents as dollars when editing', function () {
        actingAsOwner($this->owner);

        Livewire::test(EditProduct::class, ['record' => $this->aProduct->getRouteKey()])
            ->assertSchemaStateSet(['price_usd_cents' => App\Services\Money\Money::centsToDecimalString($this->aProduct->price_usd_cents)]);
    });

    it('creates categories in the current tenant', function () {
        actingAsOwner($this->owner);

        Livewire::test(ManageCategories::class)
            ->callAction('create', ['name' => ['en' => 'Tea', 'km' => 'តែ'], 'sort' => 1, 'active' => true])
            ->assertHasNoActionErrors();

        expect(Category::query()->where('name->en', 'Tea')->value('tenant_id'))->toBe($this->a->tenant->id);
    });
});

describe('staff and devices', function () {
    it('hashes the PIN when creating staff', function () {
        actingAsOwner($this->owner);

        Livewire::test(ManageStaff::class)
            ->callAction('create', ['name' => 'Vanna', 'role' => 'cashier', 'pin' => '4321', 'active' => true])
            ->assertHasNoActionErrors();

        $staff = Staff::query()->where('name', 'Vanna')->firstOrFail();
        expect(Hash::check('4321', $staff->pin_hash))->toBeTrue()
            ->and($staff->pin_hash)->not->toBe('4321');
    });

    it('generates a pairing code that pairs the device', function () {
        actingAsOwner($this->owner);
        $device = Device::factory()->unpaired()->create(['branch_id' => $this->a->branch->id]);

        Livewire::test(BranchDevices::class)
            ->callTableAction('pairingCode', $device)
            ->assertNotified();

        expect($device->fresh()?->pairing_code_hash)->not->toBeNull();
    });

    it('revokes a device', function () {
        actingAsOwner($this->owner);

        Livewire::test(BranchDevices::class)->callTableAction('revoke', $this->a->device);

        expect($this->a->device->fresh()?->revoked_at)->not->toBeNull();
    });
});

describe('exchange rates and settings', function () {
    it('adds a new rate instead of editing history', function () {
        actingAsOwner($this->owner);

        Livewire::test(ManageExchangeRates::class)
            ->callAction('create', ['usd_to_khr' => 4100, 'effective_from' => now()->toDateTimeString()])
            ->assertHasNoActionErrors();

        expect(ExchangeRate::query()->count())->toBe(2)
            ->and(ExchangeRate::current()?->usd_to_khr)->toBe(4100)
            ->and(ExchangeRate::query()->latestFirst()->first()?->created_by)->toBe($this->owner->id);
    });

    it('saves business settings with percentages as basis points', function () {
        actingAsOwner($this->owner);

        Livewire::test(BusinessSettings::class)
            ->fillForm(['vat_registered' => true, 'tax_rate_bp' => '10', 'service_on' => true, 'service_charge_bp' => '2.5', 'khr_rounding_unit' => 500])
            ->call('save')
            ->assertHasNoFormErrors();

        $tenant = $this->a->tenant->fresh();
        expect($tenant?->tax_rate_bp)->toBe(1000)
            ->and($tenant?->service_charge_bp)->toBe(250)
            ->and($tenant?->khr_rounding_unit)->toBe(500)
            ->and($tenant?->modules)->toBe($this->a->tenant->modules);
    });
});
