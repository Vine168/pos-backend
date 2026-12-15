<?php

declare(strict_types=1);

use App\Actions\Billing\StartSubscription;
use App\Enums\SupportTicketStatus;
use App\Filament\Admin\Pages\Support;
use App\Filament\Admin\Pages\Usage;
use App\Filament\Admin\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Admin\Resources\Plans\Pages\ManagePlans;
use App\Filament\Admin\Resources\SubscriptionInvoices\Pages\ListSubscriptionInvoices;
use App\Filament\Admin\Resources\Tenants\Pages\ListTenants;
use App\Filament\Admin\Resources\Tenants\Pages\ViewTenant;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Plan;
use App\Models\SubscriptionInvoice;
use App\Models\SupportTicket;
use App\Models\TelegramSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Admin\ClientHealth;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Asia/Phnom_Penh'));
    $this->world = world(['name' => 'Mlob Cafe']);
    $this->tenant = $this->world->tenant;
    $this->starter = Plan::factory()->create(['code' => 'starter', 'name' => ['en' => 'Starter'], 'price_usd_cents' => 2900, 'modules' => ['core', 'cafe']]);
    $this->admin = User::factory()->superAdmin()->create();
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/** Sees a device as synced just now. */
function synced(Device $device): void
{
    tenancy()->withoutTenancy(fn () => $device->forceFill(['last_seen_at' => now()])->save());
}

it('opens on the clients list', function () {
    $this->get('/admin')->assertRedirect(TenantResource::getUrl());
    $this->get(TenantResource::getUrl())->assertOk()->assertSee(__('admin.clients.title'));
});

it('shows each client’s health, most urgent first', function () {
    $quiet = Tenant::factory()->create(['name' => 'Quiet Shop']);
    $new = Tenant::factory()->create(['name' => 'New Shop', 'onboarded_at' => null]);
    synced($this->world->device);

    $health = tenancy()->withoutTenancy(function () use ($quiet) {
        asTenant($quiet, fn () => Device::factory()->create(['last_seen_at' => now()->subHours(30)]));
        $tenants = Tenant::query()->with('subscription.plan')->get();

        return new ClientHealth($tenants);
    });

    $byName = tenancy()->withoutTenancy(fn () => Tenant::query()->with('subscription.plan')->get()->keyBy('name'));
    expect($health->health($byName['Mlob Cafe'])['key'])->toBe(ClientHealth::HEALTHY)
        ->and($health->health($byName['Quiet Shop']))->toMatchArray(['key' => ClientHealth::NOT_SYNCING, 'label' => 'Not syncing 30 h'])
        ->and($health->health($byName['New Shop'])['key'])->toBe(ClientHealth::SETUP);

    tenancy()->withoutTenancy(fn () => Livewire::test(ListTenants::class)
        ->assertCanSeeTableRecords([$this->tenant, $quiet, $new])
        ->set('activeTab', 'attention')
        ->assertCanSeeTableRecords([$quiet, $new])
        ->assertCanNotSeeTableRecords([$this->tenant])
        ->set('activeTab', 'not_syncing')
        ->assertCanSeeTableRecords([$quiet])
        ->assertCanNotSeeTableRecords([$new, $this->tenant]));
});

it('counts past-due clients and monthly revenue', function () {
    app(StartSubscription::class)->handle($this->tenant, $this->starter);
    $this->travelTo(CarbonImmutable::parse('2027-01-25 10:00', 'Asia/Phnom_Penh'));

    tenancy()->withoutTenancy(function () {
        $health = new ClientHealth(Tenant::query()->with('subscription.plan')->get());
        $tenant = Tenant::query()->with('subscription.plan')->find($this->tenant->id);

        expect($health->health($tenant)['key'])->toBe(ClientHealth::PAST_DUE)
            ->and(ClientHealth::mrr($tenant->subscription))->toBe(2900);

        Livewire::test(ListTenants::class)->set('activeTab', 'past_due')->assertCanSeeTableRecords([$this->tenant]);
    });
});

it('shows one client: devices, invoices, modules and activity', function () {
    app(StartSubscription::class)->handle($this->tenant, $this->starter);

    tenancy()->withoutTenancy(fn () => Livewire::test(ViewTenant::class, ['record' => $this->tenant->getRouteKey()])
        ->assertOk()
        ->assertSee('Mlob Cafe')
        ->assertSee($this->world->device->name)
        ->assertSee(SubscriptionInvoice::query()->sole()->number)
        ->assertSee(__('admin.client.modules')));
});

it('sends the owner a reset link, and says so when the owner has no email', function () {
    Notification::fake();
    $owner = User::factory()->forTenant($this->tenant)->create(['email' => 'owner@example.test']);

    tenancy()->withoutTenancy(fn () => Livewire::test(ViewTenant::class, ['record' => $this->tenant->getRouteKey()])
        ->callAction('resetOwner')
        ->assertNotified(__('admin.client.reset_sent')));

    Notification::assertSentTo($owner, \Filament\Auth\Notifications\ResetPassword::class);
    expect(tenancy()->withoutTenancy(fn () => AuditLog::query()->where('action', 'admin.owner_reset_sent')->where('tenant_id', $this->tenant->id)->exists()))->toBeTrue();

    $owner->forceFill(['email' => null])->save();
    tenancy()->withoutTenancy(fn () => Livewire::test(ViewTenant::class, ['record' => $this->tenant->getRouteKey()])
        ->assertActionDisabled('resetOwner'));
});

it('settles a support ticket: status, note and the plan asked for', function () {
    app(StartSubscription::class)->handle($this->tenant, $this->starter);
    $bigger = Plan::factory()->create(['code' => 'pro', 'name' => ['en' => 'Pro'], 'price_usd_cents' => 4900, 'active' => true]);
    $ticket = asTenant($this->tenant, fn () => SupportTicket::query()->create([
        'kind' => SupportTicket::KIND_PLAN_CHANGE, 'source' => 'office', 'subject' => 'Move to Pro', 'body' => 'We opened a second branch.',
        'status' => SupportTicketStatus::Open, 'meta' => ['to_plan_id' => $bigger->id],
    ]));

    tenancy()->withoutTenancy(function () use ($ticket, $bigger) {
        expect(Support::getNavigationBadge())->toBe('1');

        Livewire::test(Support::class)
            ->assertSee('Move to Pro')
            ->assertSee('We opened a second branch.')
            ->call('setStatus', 'waiting')
            ->callAction('note', ['note' => 'Called the owner'])
            ->assertSee('Called the owner')
            ->callAction('applyPlan')
            ->assertNotified(__('admin.support.plan_applied'));

        expect($ticket->fresh()->status)->toBe(SupportTicketStatus::Solved)
            ->and($this->tenant->subscription()->first()->plan_id)->toBe($bigger->id)
            ->and(AuditLog::query()->where('action', 'support.note')->exists())->toBeTrue();
    });
});

it('reminds a shop of an unpaid invoice on Telegram', function () {
    config(['services.telegram.bot_token' => '123:secret-token', 'billing.payment_instructions' => 'ABA 000 000 000']);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    app(StartSubscription::class)->handle($this->tenant, $this->starter);
    $invoice = tenancy()->withoutTenancy(fn () => SubscriptionInvoice::query()->sole());

    tenancy()->withoutTenancy(fn () => Livewire::test(ListSubscriptionInvoices::class)
        ->callTableAction('remind', $invoice)
        ->assertNotified(__('admin.invoices.no_chat')));
    Http::assertNothingSent();

    asTenant($this->tenant, fn () => TelegramSetting::query()->create(['branch_id' => $this->world->branch->id, 'chat_id' => '-1001', 'enabled' => true]));
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Asia/Phnom_Penh'));

    tenancy()->withoutTenancy(fn () => Livewire::test(ListSubscriptionInvoices::class)
        ->set('activeTab', 'overdue')
        ->assertCanSeeTableRecords([$invoice])
        ->callTableAction('remind', $invoice));

    Http::assertSent(fn ($request) => $request['chat_id'] === '-1001' && str_contains($request['text'], $invoice->number) && str_contains($request['text'], 'ABA 000 000 000'));
    $invoice = tenancy()->withoutTenancy(fn () => $invoice->fresh());
    expect($invoice->reminders_sent)->toBe(1)->and($invoice->reminded_at)->not->toBeNull();
});

it('shows plans, usage and the audit log', function () {
    app(StartSubscription::class)->handle($this->tenant, $this->starter);

    tenancy()->withoutTenancy(function () {
        Livewire::test(ManagePlans::class)->assertCanSeeTableRecords([$this->starter])->assertSee(__('admin.plans.modules'));
        Livewire::test(Usage::class)->assertOk()->assertSee(__('admin.usage.features'));
        Livewire::test(ListAuditLogs::class)->assertOk();
    });

    $this->get(Usage::getUrl())->assertOk();
    $this->get(Support::getUrl())->assertOk();
});

it('keeps the admin pages from shop owners', function () {
    $owner = User::factory()->forTenant($this->tenant)->create();

    $this->actingAs($owner)->get(Usage::getUrl())->assertForbidden();
    $this->actingAs($owner)->get(Support::getUrl())->assertForbidden();
    $this->actingAs($owner)->get(TenantResource::getUrl('view', ['record' => $this->tenant]))->assertForbidden();
});
