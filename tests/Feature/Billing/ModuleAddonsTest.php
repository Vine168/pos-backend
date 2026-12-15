<?php

declare(strict_types=1);

use App\Actions\Billing\ChangePlan;
use App\Actions\Billing\MarkInvoicePaid;
use App\Actions\Billing\StartSubscription;
use App\Actions\Billing\SwitchAddon;
use App\Enums\BillingInterval;
use App\Enums\Module;
use App\Filament\Admin\Resources\Plans\Pages\ManagePlans;
use App\Filament\Office\Pages\Subscription as SubscriptionPage;
use App\Models\AuditLog;
use App\Models\ModulePrice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Services\Admin\ClientHealth;
use App\Services\Onboarding\SetupWizard;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Asia/Phnom_Penh'));
    $this->world = world();
    $this->tenant = $this->world->tenant;
    $this->starter = Plan::factory()->create(['code' => 'starter', 'name' => ['en' => 'Starter', 'km' => 'ចាប់ផ្ដើម'], 'price_usd_cents' => 1500, 'modules' => ['core', 'cafe']]);
    $this->admin = User::factory()->superAdmin()->create();
    $this->owner = User::factory()->forTenant($this->tenant)->create(['locale' => 'en']);
});

function addonInvoices(): Illuminate\Support\Collection
{
    return tenancy()->withoutTenancy(fn () => SubscriptionInvoice::query()->orderBy('period_start')->get());
}

function addonSubscription(): Subscription
{
    return tenancy()->withoutTenancy(fn () => Subscription::query()->with('plan')->sole());
}

it('lets the platform admin price a module as an add-on', function () {
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    tenancy()->withoutTenancy(fn () => Livewire::test(ManagePlans::class)
        ->assertSee(__('admin.plans.not_sold'))
        ->callAction(TestAction::make('modulePrice')->arguments(['module' => 'qr_menu']), ['price_usd_cents' => '5.00', 'active' => true])
        ->assertHasNoActionErrors()
        ->assertNotified(__('admin.plans.price_saved'))
        ->assertSee('$5.00'));

    $price = ModulePrice::query()->sole();
    expect($price->module)->toBe(Module::QrMenu)->and($price->price_usd_cents)->toBe(500)->and($price->active)->toBeTrue();
});

it('adds an add-on from the billing page and bills it on the next invoice, no part-month charge', function () {
    ModulePrice::query()->create(['module' => 'qr_menu', 'price_usd_cents' => 500]);
    app(StartSubscription::class)->handle($this->tenant, $this->starter);
    app(MarkInvoicePaid::class)->handle(addonInvoices()->sole(), $this->admin, 'cash', null, CarbonImmutable::now());

    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($this->owner);
    tenancy()->set($this->tenant->id);

    Livewire::test(SubscriptionPage::class)
        ->assertSee(__('billing.addons.title'))
        ->assertSee('$15.00') // next payment before the add-on
        ->callAction(TestAction::make('addon')->arguments(['module' => 'qr_menu', 'on' => true]))
        ->assertNotified(__('billing.addons.added', ['module' => Module::QrMenu->label()]))
        ->assertSee('$20.00');

    $tenant = $this->tenant->fresh();
    expect($tenant->addon_modules)->toBe(['qr_menu'])
        ->and($tenant->hasModule(Module::QrMenu))->toBeTrue()
        ->and(SetupWizard::planAllows($tenant->load('subscription.plan'), Module::QrMenu))->toBeTrue()
        ->and(addonInvoices()->sole()->amount_usd_cents)->toBe(1500) // this month's invoice is untouched
        ->and(AuditLog::query()->where('action', 'module.addon_on')->sole()->data)->toMatchArray(['module' => 'qr_menu', 'price_usd_cents' => 500]);

    $this->artisan('pos:run-billing', ['--date' => '2027-02-10'])->assertSuccessful();
    $next = addonInvoices()->last();
    expect($next->amount_usd_cents)->toBe(2000)
        ->and($next->lines)->toHaveCount(2)
        ->and($next->lines[1])->toMatchArray(['kind' => 'addon', 'module' => 'qr_menu', 'amount_usd_cents' => 500])
        ->and($next->summary('en'))->toBe('Starter + QR menu');

    // MRR counts it while the shop pays.
    expect(ClientHealth::mrr(addonSubscription(), $tenant->addon_modules))->toBe(2000);

    // Off: stops at once, not on the invoice after.
    Livewire::test(SubscriptionPage::class)->callAction(TestAction::make('addon')->arguments(['module' => 'qr_menu', 'on' => false]));
    expect($this->tenant->fresh()->addon_modules)->toBe([])->and($this->tenant->fresh()->hasModule(Module::QrMenu))->toBeFalse();
    $this->artisan('pos:run-billing', ['--date' => '2027-03-10'])->assertSuccessful();
    expect(addonInvoices()->last()->amount_usd_cents)->toBe(1500);
});

it('bills an add-on 12 times on a yearly plan', function () {
    ModulePrice::query()->create(['module' => 'retail', 'price_usd_cents' => 400]);
    $yearly = Plan::factory()->create(['price_usd_cents' => 15000, 'interval' => BillingInterval::Year, 'modules' => ['core', 'cafe']]);
    app(StartSubscription::class)->handle($this->tenant, $yearly);
    app(MarkInvoicePaid::class)->handle(addonInvoices()->sole(), $this->admin, 'cash', null, CarbonImmutable::now());
    app(SwitchAddon::class)->handle($this->tenant, Module::Retail, true, $this->owner);

    expect(ClientHealth::mrr(addonSubscription(), ['retail']))->toBe(1250 + 400);
    $this->artisan('pos:run-billing', ['--date' => '2028-01-10'])->assertSuccessful();
    expect(addonInvoices()->last()->amount_usd_cents)->toBe(15000 + 4800);
});

it('refuses add-ons the plan includes, that are not offered, or without a subscription', function () {
    ModulePrice::query()->create(['module' => 'cafe', 'price_usd_cents' => 300]);
    ModulePrice::query()->create(['module' => 'retail', 'price_usd_cents' => 400, 'active' => false]);
    $switch = app(SwitchAddon::class);

    expect(fn () => $switch->handle($this->tenant, Module::QrMenu, true, $this->owner))->toThrow(InvalidArgumentException::class);
    app(StartSubscription::class)->handle($this->tenant, $this->starter);
    expect(fn () => $switch->handle($this->tenant, Module::Cafe, true, $this->owner))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $switch->handle($this->tenant, Module::Retail, true, $this->owner))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $switch->handle($this->tenant, Module::QrMenu, true, $this->owner))->toThrow(InvalidArgumentException::class);

    // Managers don't see billing at all.
    $manager = User::factory()->forTenant($this->tenant)->manager()->create();
    $this->actingAs($manager)->get('/office/settings/subscription')->assertForbidden();
});

it('drops an add-on the new plan includes, and keeps the others', function () {
    ModulePrice::query()->create(['module' => 'qr_menu', 'price_usd_cents' => 500]);
    ModulePrice::query()->create(['module' => 'retail', 'price_usd_cents' => 400]);
    app(StartSubscription::class)->handle($this->tenant, $this->starter);
    app(SwitchAddon::class)->handle($this->tenant, Module::QrMenu, true, $this->owner);
    app(SwitchAddon::class)->handle($this->tenant, Module::Retail, true, $this->owner);

    $pro = Plan::factory()->create(['price_usd_cents' => 3900, 'modules' => ['core', 'cafe', 'qr_menu']]);
    app(ChangePlan::class)->handle(addonSubscription(), $pro);

    $tenant = $this->tenant->fresh();
    expect($tenant->addon_modules)->toBe(['retail'])
        ->and($tenant->modules)->toEqualCanonicalizing(['core', 'cafe', 'qr_menu', 'retail']);
});

it('shows add-on prices in the settings modules list', function () {
    ModulePrice::query()->create(['module' => 'qr_menu', 'price_usd_cents' => 500]);
    app(StartSubscription::class)->handle($this->tenant, $this->starter);

    $this->actingAs($this->owner)->get('/office/settings/business')
        ->assertOk()
        ->assertSee(__('settings.modules.addon_price', ['price' => '$5.00']));
});
