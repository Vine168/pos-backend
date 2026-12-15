<?php

declare(strict_types=1);

use App\Actions\Billing\ChangePlan;
use App\Actions\Billing\MarkInvoicePaid;
use App\Actions\Billing\StartSubscription;
use App\Enums\SuspensionReason;
use App\Filament\Admin\Resources\SubscriptionInvoices\Pages\ListSubscriptionInvoices;
use App\Filament\Admin\Resources\Tenants\Pages\ListTenants;
use App\Filament\Office\Widgets\BranchDevices;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Asia/Phnom_Penh'));
    $this->world = world();
    $this->tenant = $this->world->tenant;
    $this->starter = Plan::factory()->create(['code' => 'starter', 'price_usd_cents' => 1500, 'modules' => ['core', 'cafe', 'qr_menu'], 'max_devices' => 2]);
    $this->admin = User::factory()->superAdmin()->create();
});

/** Runs the daily billing as the scheduler would, on a given day. */
function billOn(string $date): void
{
    test()->artisan('pos:run-billing', ['--date' => $date])->assertSuccessful()->run();
}

function subscription(): Subscription
{
    return tenancy()->withoutTenancy(fn () => Subscription::query()->with('plan')->sole());
}

/** @return Illuminate\Support\Collection<int, SubscriptionInvoice> */
function invoices(): Illuminate\Support\Collection
{
    return tenancy()->withoutTenancy(fn () => SubscriptionInvoice::query()->orderBy('period_start')->get());
}

it('starts a plan: modules, first period and its invoice', function () {
    app(StartSubscription::class)->handle($this->tenant, $this->starter);

    $sub = subscription();
    expect($sub->status->value)->toBe('active')
        ->and($sub->current_period_start->toDateString())->toBe('2027-01-10')
        ->and($sub->current_period_end->toDateString())->toBe('2027-02-10')
        ->and($this->tenant->fresh()->modules)->toBe(['core', 'cafe', 'qr_menu']);

    $invoice = invoices()->sole();
    expect($invoice->number)->toMatch('/^SUB-\d{6}$/')
        ->and($invoice->amount_usd_cents)->toBe(1500)
        ->and($invoice->status->value)->toBe('open')
        ->and($invoice->due_on->toDateString())->toBe('2027-01-17')
        ->and($invoice->plan_name['en'])->toBe('Starter');
});

it('goes past due, suspends the shop after the grace period, and restarts it when paid', function () {
    app(StartSubscription::class)->handle($this->tenant, $this->starter);
    $headers = deviceHeaders($this->world->device);

    billOn('2027-01-17'); // due today: fine
    expect(subscription()->status->value)->toBe('active');

    billOn('2027-01-18');
    expect(subscription()->status->value)->toBe('past_due')
        ->and($this->tenant->fresh()->isActive())->toBeTrue();

    billOn('2027-01-24'); // 7 days past due: still in grace
    expect(subscription()->status->value)->toBe('past_due');

    billOn('2027-01-25');
    expect(subscription()->status->value)->toBe('suspended')
        ->and($this->tenant->fresh()->suspension_reason)->toBe(SuspensionReason::Billing);
    $this->getJson('/api/v1/bootstrap', $headers)->assertStatus(403)->assertJsonPath('code', 'TENANT_SUSPENDED');

    app(MarkInvoicePaid::class)->handle(invoices()->sole(), $this->admin, 'aba', 'TRX 1234', CarbonImmutable::now());

    expect(subscription()->status->value)->toBe('active')
        ->and($this->tenant->fresh()->isActive())->toBeTrue()
        ->and(invoices()->sole()->status->value)->toBe('paid')
        ->and(invoices()->sole()->marked_paid_by)->toBe($this->admin->id);
    $this->getJson('/api/v1/bootstrap', $headers)->assertOk();

    $log = tenancy()->withoutTenancy(fn () => AuditLog::query()->where('action', 'subscription_invoice.marked_paid')->sole());
    expect($log->tenant_id)->toBe($this->tenant->id)->and($log->data['reference'])->toBe('TRX 1234');
});

it('renews each period once, at the price of the plan then', function () {
    app(StartSubscription::class)->handle($this->tenant, $this->starter);
    app(MarkInvoicePaid::class)->handle(invoices()->sole(), $this->admin, 'cash', null, CarbonImmutable::now());

    billOn('2027-02-09');
    expect(invoices())->toHaveCount(1);

    $pro = Plan::factory()->create(['code' => 'pro', 'price_usd_cents' => 3900, 'modules' => ['core', 'retail'], 'max_devices' => null]);
    app(ChangePlan::class)->handle(subscription(), $pro);
    expect($this->tenant->fresh()->modules)->toBe(['core', 'retail']);

    billOn('2027-02-10');
    billOn('2027-02-10');
    billOn('2027-02-11');

    expect(invoices())->toHaveCount(2)
        ->and(invoices()[1]->amount_usd_cents)->toBe(3900)
        ->and(invoices()[1]->period_start->toDateString())->toBe('2027-02-10')
        ->and(invoices()[1]->due_on->toDateString())->toBe('2027-02-17')
        ->and(subscription()->current_period_end->toDateString())->toBe('2027-03-10');

    // A missed month of runs catches up period by period.
    billOn('2027-04-12');
    expect(invoices())->toHaveCount(4)->and(subscription()->status->value)->toBe('suspended');
});

it('starts with a free trial, then bills', function () {
    $trial = Plan::factory()->create(['trial_days' => 14, 'price_usd_cents' => 1000]);
    app(StartSubscription::class)->handle($this->tenant, $trial);

    expect(subscription()->status->value)->toBe('trialing')->and(invoices())->toHaveCount(0);

    billOn('2027-01-23');
    expect(subscription()->status->value)->toBe('trialing');

    billOn('2027-01-24');
    expect(subscription()->status->value)->toBe('active')
        ->and(invoices()->sole()->period_start->toDateString())->toBe('2027-01-24');
});

it('never bills a free plan, and ends a cancelled subscription at period end', function () {
    $free = Plan::factory()->create(['price_usd_cents' => 0]);
    app(StartSubscription::class)->handle($this->tenant, $free);
    billOn('2027-03-15');
    expect(invoices())->toHaveCount(0)->and(subscription()->status->value)->toBe('active');

    tenancy()->withoutTenancy(fn () => subscription()->update(['cancel_at_period_end' => true]));
    billOn('2027-04-10');

    expect(subscription()->status->value)->toBe('cancelled')
        ->and($this->tenant->fresh()->suspension_reason)->toBe(SuspensionReason::Cancelled);
});

it('does not lift a suspension made by an admin when an invoice is paid', function () {
    app(StartSubscription::class)->handle($this->tenant, $this->starter);
    $this->tenant->suspend(SuspensionReason::Manual);

    app(MarkInvoicePaid::class)->handle(invoices()->sole(), $this->admin, 'cash', null, CarbonImmutable::now());

    expect($this->tenant->fresh()->isActive())->toBeFalse()->and($this->tenant->fresh()->suspension_reason)->toBe(SuspensionReason::Manual);
});

it('keeps devices within the plan', function () {
    app(StartSubscription::class)->handle($this->tenant, $this->starter); // max 2 devices; the world has 1

    $owner = User::factory()->forTenant($this->tenant)->create();
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($owner);
    tenancy()->set($this->tenant->id);

    Livewire::test(BranchDevices::class)
        ->callAction(TestAction::make('addDevice')->table(), ['branch_id' => $this->world->branch->id, 'name' => 'Bar tablet', 'type' => 'pos'])
        ->assertHasNoActionErrors()
        ->callAction(TestAction::make('addDevice')->table(), ['branch_id' => $this->world->branch->id, 'name' => 'One too many', 'type' => 'pos']);

    expect(Device::query()->count())->toBe(2);

    // A removed device does not count; pairing it again needs a free slot.
    $removed = Device::query()->where('name', 'Bar tablet')->sole();
    $removed->forceFill(['revoked_at' => now()])->save();
    Device::factory()->create(['branch_id' => $this->world->branch->id]);
    $code = app(App\Actions\Devices\GeneratePairingCode::class)->handle($removed);
    tenancy()->forget();

    $this->postJson('/api/v1/devices/pair', ['code' => $code, 'device_name' => 'iPad'])
        ->assertStatus(403)->assertJsonPath('code', 'PLAN_LIMIT_REACHED');
});

it('shows the owner their plan and invoices, and only the subscription page while suspended for billing', function () {
    app(StartSubscription::class)->handle($this->tenant, $this->starter);
    $other = world();
    app(StartSubscription::class)->handle($other->tenant, $this->starter);
    $mine = invoices()->firstWhere('tenant_id', $this->tenant->id);
    $theirs = invoices()->firstWhere('tenant_id', $other->tenant->id);
    config(['billing.payment_instructions' => 'ABA 000 111 222']);

    $owner = User::factory()->forTenant($this->tenant)->create(['locale' => 'en']);
    $manager = User::factory()->forTenant($this->tenant)->manager()->create();

    $this->actingAs($owner)->get('/office/settings/subscription')
        ->assertOk()->assertSee('Starter')->assertSee($mine->number)->assertDontSee($theirs->number)->assertSee('ABA 000 111 222');

    billOn('2027-01-25');
    expect($this->tenant->fresh()->isSuspendedForBilling())->toBeTrue();

    $this->actingAs($owner->fresh())->get('/office')->assertRedirect('/office/settings/subscription');
    $this->actingAs($owner->fresh())->get('/office/menu/products')->assertRedirect('/office/settings/subscription');
    $this->actingAs($owner->fresh())->get('/office/settings/subscription')->assertOk()->assertSee('suspended');
    $this->actingAs($manager->fresh())->get('/office')->assertForbidden();
});

it('lets the platform admin bill shops', function () {
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    tenancy()->withoutTenancy(fn () => Livewire::test(ListTenants::class)
        ->callTableAction('subscribe', $this->tenant, ['plan_id' => $this->starter->id])
        ->assertHasNoTableActionErrors());

    $invoice = invoices()->sole();

    tenancy()->withoutTenancy(fn () => Livewire::test(ListSubscriptionInvoices::class)
        ->assertCanSeeTableRecords([$invoice])
        ->callTableAction('markPaid', $invoice, ['method' => 'bank_transfer', 'reference' => 'ACLEDA 99', 'paid_on' => '2027-01-10'])
        ->assertHasNoTableActionErrors());

    expect(invoices()->sole()->status->value)->toBe('paid')->and(invoices()->sole()->paid_reference)->toBe('ACLEDA 99');
});

it('lets the owner ask for another plan and cancel at the period end', function () {
    $subscription = app(StartSubscription::class)->handle($this->tenant, $this->starter);
    $owner = User::factory()->forTenant($this->tenant)->create();
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($owner);
    tenancy()->set($this->tenant->id);
    $bigger = Plan::factory()->create(['price_usd_cents' => $this->starter->price_usd_cents + 1000, 'active' => true]);

    Livewire::test(App\Filament\Office\Pages\Subscription::class)
        ->callAction(TestAction::make('requestPlan')->arguments(['plan' => $bigger->id]))
        ->assertNotified(__('billing.request_sent'))
        ->assertSee(__('billing.requested'));

    $ticket = App\Models\SupportTicket::query()->sole();
    expect($ticket->kind)->toBe('plan_change')
        ->and($ticket->meta['to_plan_id'])->toBe($bigger->id)
        ->and($subscription->fresh()->plan_id)->toBe($this->starter->id);

    Livewire::test(App\Filament\Office\Pages\Subscription::class)->callAction('cancel');
    expect($subscription->fresh()->cancel_at_period_end)->toBeTrue();

    Livewire::test(App\Filament\Office\Pages\Subscription::class)->callAction('keep');
    expect($subscription->fresh()->cancel_at_period_end)->toBeFalse();
});
