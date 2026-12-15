<?php

declare(strict_types=1);

use App\Actions\Billing\ExtendInvoiceDue;
use App\Actions\Billing\ExtendTrial;
use App\Actions\Billing\StartSubscription;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Filament\Admin\Resources\SubscriptionInvoices\Pages\ListSubscriptionInvoices;
use App\Filament\Admin\Resources\Tenants\Pages\ViewTenant;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\TelegramSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Asia/Phnom_Penh'));
    $this->world = world();
    $this->tenant = $this->world->tenant;
    $this->plan = Plan::factory()->create(['code' => 'starter', 'price_usd_cents' => 1500, 'modules' => ['core', 'cafe']]);
    $this->admin = User::factory()->superAdmin()->create();
});

function theInvoice(): SubscriptionInvoice
{
    return tenancy()->withoutTenancy(fn () => SubscriptionInvoice::query()->with('subscription', 'tenant')->sole());
}

function theSubscription(): Subscription
{
    return tenancy()->withoutTenancy(fn () => Subscription::query()->sole());
}

it('extends a trial, and the first invoice comes later', function () {
    $this->plan->update(['trial_days' => 14]);
    app(StartSubscription::class)->handle($this->tenant, $this->plan->fresh());

    app(ExtendTrial::class)->handle(theSubscription(), 7, 'Opening was delayed', $this->admin);

    expect(theSubscription()->trial_ends_at->toDateString())->toBe('2027-01-31')
        ->and(theSubscription()->current_period_end->toDateString())->toBe('2027-01-31');

    $this->artisan('pos:run-billing', ['--date' => '2027-01-24'])->assertSuccessful();
    expect(tenancy()->withoutTenancy(fn () => SubscriptionInvoice::query()->count()))->toBe(0)
        ->and(theSubscription()->status)->toBe(SubscriptionStatus::Trialing);

    $this->artisan('pos:run-billing', ['--date' => '2027-01-31'])->assertSuccessful();
    expect(theInvoice()->period_start->toDateString())->toBe('2027-01-31');

    $log = tenancy()->withoutTenancy(fn () => AuditLog::query()->where('action', 'subscription.trial_extended')->sole());
    expect($log->data)->toMatchArray(['days' => 7, 'reason' => 'Opening was delayed']);

    expect(fn () => app(ExtendTrial::class)->handle(theSubscription(), 7, 'again', $this->admin))->toThrow(InvalidArgumentException::class);
});

it('moves an invoice due date, and a shop suspended for it can sell again', function () {
    app(StartSubscription::class)->handle($this->tenant, $this->plan);
    $this->artisan('pos:run-billing', ['--date' => '2027-01-25'])->assertSuccessful(); // due 17 Jan + 7 days grace
    expect($this->tenant->fresh()->status)->toBe(TenantStatus::Suspended);

    $this->travelTo(CarbonImmutable::parse('2027-01-25 10:00', 'Asia/Phnom_Penh'));
    app(ExtendInvoiceDue::class)->handle(theInvoice(), 7, 'Paying on Friday', $this->admin);

    expect(theInvoice()->due_on->toDateString())->toBe('2027-02-01') // from today, as it was overdue
        ->and($this->tenant->fresh()->status)->toBe(TenantStatus::Active)
        ->and(theSubscription()->status)->toBe(SubscriptionStatus::Active);
    expect(fn () => app(ExtendInvoiceDue::class)->handle(theInvoice(), 31, 'too long', $this->admin))->toThrow(InvalidArgumentException::class);
});

it('offers both on the admin pages', function () {
    $this->plan->update(['trial_days' => 14]);
    app(StartSubscription::class)->handle($this->tenant, $this->plan->fresh());
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    tenancy()->withoutTenancy(fn () => Livewire::test(ViewTenant::class, ['record' => $this->tenant->getRouteKey()])
        ->callAction('extendTrial', ['days' => 14, 'reason' => 'Friend of the team'])
        ->assertHasNoActionErrors());
    expect(theSubscription()->trial_ends_at->toDateString())->toBe('2027-02-07');

    $this->travelTo(CarbonImmutable::parse('2027-02-07 10:00', 'Asia/Phnom_Penh'));
    $this->artisan('pos:run-billing')->assertSuccessful();

    tenancy()->withoutTenancy(fn () => Livewire::test(ListSubscriptionInvoices::class)
        ->callTableAction('extendDue', theInvoice(), ['days' => 3, 'reason' => 'Bank holiday'])
        ->assertHasNoTableActionErrors());
    expect(theInvoice()->due_on->toDateString())->toBe('2027-02-17');
});

it('reminds overdue invoices on days 1, 3 and 7, once a day', function () {
    config(['services.telegram.bot_token' => '123:secret-token']);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    app(StartSubscription::class)->handle($this->tenant, $this->plan); // due 17 Jan
    asTenant($this->tenant, fn () => TelegramSetting::query()->create(['branch_id' => $this->world->branch->id, 'chat_id' => '-1001', 'enabled' => true]));

    foreach (['2027-01-17' => 0, '2027-01-18' => 1, '2027-01-19' => 1, '2027-01-20' => 2, '2027-01-24' => 3] as $date => $expected) {
        $this->travelTo(CarbonImmutable::parse("{$date} 09:00", 'Asia/Phnom_Penh'));
        $this->artisan('pos:send-invoice-reminders')->assertSuccessful();
        $this->artisan('pos:send-invoice-reminders')->assertSuccessful(); // twice the same day: still once
        expect(theInvoice()->reminders_sent)->toBe($expected, "on {$date}");
    }

    Http::assertSentCount(3);
});
