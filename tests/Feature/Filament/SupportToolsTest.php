<?php

declare(strict_types=1);

use App\Enums\SupportTicketStatus;
use App\Events\DeviceResyncRequested;
use App\Filament\Admin\Pages\Support;
use App\Filament\Admin\Resources\Tenants\Pages\ViewTenant;
use App\Http\Middleware\Panels\EnsureViewOnly;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\SupportTicket;
use App\Models\SyncError;
use App\Models\TelegramSetting;
use App\Models\User;
use App\Services\Admin\OwnerResetLink;
use App\Services\Admin\ViewAsClient;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->world = world();
    $this->tenant = $this->world->tenant;
    $this->admin = User::factory()->superAdmin()->create();
    $this->owner = User::factory()->forTenant($this->tenant)->create(['name' => 'Srey Pov', 'email' => null, 'phone' => '+85512345678']);
});

function auditActions(int $tenantId): array
{
    return tenancy()->withoutTenancy(fn () => AuditLog::query()->where('tenant_id', $tenantId)->orderBy('id')->pluck('action')->all());
}

/** A request on the test session store (the one the next HTTP calls use). */
function sessionRequest(string $method = 'GET', array $data = [], array $headers = []): Request
{
    $request = Request::create('/office', $method, $data);
    foreach ($headers as $key => $value) {
        $request->headers->set($key, $value);
    }
    $request->setLaravelSession(app('session')->driver());

    return $request;
}

it('keeps the errors a device sync was refused, for support', function () {
    $headers = deviceHeaders($this->world->device, $this->world->cashier);
    $missing = (string) Str::uuid();

    $this->postJson('/api/v1/sync', ['operations' => [
        ['op' => 'payment.create', 'order_id' => $missing, 'data' => ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 1]],
    ]], $headers)->assertOk()->assertJsonPath('results.0.code', 'NOT_FOUND');

    $error = tenancy()->withoutTenancy(fn () => SyncError::query()->sole());
    expect($error->tenant_id)->toBe($this->tenant->id)
        ->and($error->device_id)->toBe($this->world->device->id)
        ->and($error->op)->toBe('payment.create')
        ->and($error->ref)->toBe($missing)
        ->and($error->code)->toBe('NOT_FOUND');

    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    tenancy()->withoutTenancy(fn () => Livewire::test(ViewTenant::class, ['record' => $this->tenant->getRouteKey()])
        ->assertSee(__('admin.sync_errors.title'))
        ->assertSee('NOT_FOUND'));

    $this->travel(SyncError::KEEP_DAYS + 1)->days();
    $this->artisan('model:prune', ['--model' => [SyncError::class]])->assertSuccessful();
    expect(tenancy()->withoutTenancy(fn () => SyncError::query()->count()))->toBe(0);
});

it('asks one device or every device of a client to resync', function () {
    Event::fake([DeviceResyncRequested::class]);
    $other = asTenant($this->tenant, fn () => Device::factory()->create(['branch_id' => $this->world->branch->id]));
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    tenancy()->withoutTenancy(fn () => Livewire::test(ViewTenant::class, ['record' => $this->tenant->getRouteKey()])
        ->callAction('resyncAll')
        ->assertNotified(trans_choice('admin.resync.sent', 2, ['n' => 2]))
        ->call('resyncDevice', $other->id)
        ->assertNotified(trans_choice('admin.resync.sent', 1, ['n' => 1])));

    Event::assertDispatchedTimes(DeviceResyncRequested::class, 2); // one per branch for all, one for the device
    Event::assertDispatched(DeviceResyncRequested::class, fn (DeviceResyncRequested $e) => $e->broadcastAs() === 'device.resync'
        && ($e->broadcastWith()['device_id'] ?? null) === $other->id
        && $e->broadcastOn()[0]->name === "private-tenant.{$this->tenant->id}.branch.{$this->world->branch->id}");
    expect(auditActions($this->tenant->id))->toContain('admin.resync_requested');
});

it('lets support view the back office as the owner, view only, then come back', function () {
    $this->actingAs($this->admin);
    app(ViewAsClient::class)->start(sessionRequest(), $this->admin, $this->tenant);

    $this->get('/office')->assertOk()
        ->assertSee(__('admin.view_as.banner', ['shop' => $this->tenant->name, 'owner' => 'Srey Pov', 'time' => now()->addMinutes(30)->setTimezone('Asia/Phnom_Penh')->format('H:i')]));
    expect(auth()->id())->toBe($this->owner->id);

    // Reads go through with the database read only; anything that could change something is refused.
    $middleware = app(EnsureViewOnly::class);
    $middleware->handle(sessionRequest(), function () {
        expect(DB::selectOne('show default_transaction_read_only')->default_transaction_read_only)->toBe('on');

        return response('ok');
    });
    expect(DB::selectOne('show default_transaction_read_only')->default_transaction_read_only)->toBe('off');

    $livewire = fn (string $method) => sessionRequest('POST', ['components' => [['calls' => [['method' => $method, 'params' => []]]]]], ['X-Livewire' => '1']);
    expect($middleware->handle($livewire('gotoPage'), fn () => response('ok'))->getContent())->toBe('ok');
    $field = fn (string $method) => sessionRequest('POST', ['components' => [['calls' => [['method' => 'callSchemaComponentMethod', 'params' => ['form.logo', $method, []]]]]]], ['X-Livewire' => '1']);
    expect($middleware->handle($field('getUploadedFiles'), fn () => response('ok'))->getContent())->toBe('ok');
    expect(fn () => $middleware->handle($field('deleteUploadedFile'), fn () => response('ok')))->toThrow(HttpException::class);
    foreach (['mountAction', 'save', '__dispatch'] as $method) {
        expect(fn () => $middleware->handle($livewire($method), fn () => response('ok')))
            ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(403));
    }
    expect(fn () => $middleware->handle(sessionRequest('POST'), fn () => response('ok')))->toThrow(HttpException::class);

    $this->post(route('view-as.stop'))->assertRedirect(url("/admin/tenants/{$this->tenant->id}"));
    expect(auth()->id())->toBe($this->admin->id)
        ->and(ViewAsClient::active(sessionRequest()))->toBeFalse()
        ->and(auditActions($this->tenant->id))->toContain('admin.view_as_started', 'admin.view_as_stopped');
});

it('ends the view by itself after 30 minutes', function () {
    $this->actingAs($this->admin);
    app(ViewAsClient::class)->start(sessionRequest(), $this->admin, $this->tenant);

    $this->travel(31)->minutes();
    $this->get('/office')->assertRedirect(url("/admin/tenants/{$this->tenant->id}"));
    expect(auth()->id())->toBe($this->admin->id);
});

it('starts the view from the client page, and only for a platform admin', function () {
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    tenancy()->withoutTenancy(fn () => Livewire::test(ViewTenant::class, ['record' => $this->tenant->getRouteKey()])
        ->callAction('viewAs')
        ->assertRedirect(Filament::getPanel('office')->getUrl()));

    $manager = User::factory()->forTenant($this->tenant)->manager()->create();
    expect(fn () => app(ViewAsClient::class)->start(sessionRequest(), $manager, $this->tenant))->toThrow(InvalidArgumentException::class);
});

it('gives support a one-use reset link for an owner without email', function () {
    $link = OwnerResetLink::make($this->owner);

    $this->get($link)->assertOk()->assertSee(__('admin.reset_link.lead', ['name' => 'Srey Pov']));
    $this->post($link, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
    $this->post($link, ['password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])->assertRedirect(url('/office/login'));

    expect(Hash::check('new-password-1', $this->owner->fresh()->password))->toBeTrue()
        ->and(auditActions($this->tenant->id))->toContain('user.password_reset');

    // Used once: the same link no longer works. Nor does a tampered or old one.
    $this->get($link)->assertOk()->assertSee(__('admin.reset_link.invalid_title'));
    $this->post($link, ['password' => 'another-pass-2', 'password_confirmation' => 'another-pass-2'])->assertOk();
    expect(Hash::check('new-password-1', $this->owner->fresh()->password))->toBeTrue();
    $this->get(str_replace('f=', 'f=x', OwnerResetLink::make($this->owner->fresh())))->assertForbidden();
    $fresh = OwnerResetLink::make($this->owner->fresh());
    $this->travel(61)->minutes();
    $this->get($fresh)->assertForbidden();
});

it('shows the reset link in the client page', function () {
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    tenancy()->withoutTenancy(fn () => Livewire::test(ViewTenant::class, ['record' => $this->tenant->getRouteKey()])
        ->mountAction('resetLink')
        ->assertActionMounted('resetLink')
        ->assertActionDataSet(fn (array $data): bool => str_contains((string) $data['link'], '/office/set-password/'.$this->owner->id)));
    expect(auditActions($this->tenant->id))->toContain('admin.owner_reset_link');
});

it('replies to a ticket on the shop Telegram chats', function () {
    config(['services.telegram.bot_token' => '123:secret-token']);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    $ticket = asTenant($this->tenant, fn () => SupportTicket::query()->create([
        'kind' => 'question', 'source' => 'office', 'subject' => 'Printer', 'body' => 'It does not print.', 'status' => SupportTicketStatus::Open,
    ]));
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    tenancy()->withoutTenancy(fn () => Livewire::test(Support::class, ['ticket' => $ticket->id])->assertActionDisabled('reply'));

    asTenant($this->tenant, fn () => TelegramSetting::query()->create(['branch_id' => $this->world->branch->id, 'chat_id' => '-1001', 'enabled' => true]));
    tenancy()->withoutTenancy(fn () => Livewire::test(Support::class, ['ticket' => $ticket->id])
        ->callAction('reply', ['text' => 'Turn it off and on, then press Test print.'])
        ->assertNotified(__('admin.support.reply_sent'))
        ->assertSee('Turn it off and on'));

    Http::assertSent(fn ($request) => $request['chat_id'] === '-1001' && str_contains($request['text'], 'Turn it off and on'));
    $ticket = tenancy()->withoutTenancy(fn () => $ticket->fresh());
    expect($ticket->status)->toBe(SupportTicketStatus::Waiting)
        ->and($ticket->meta['replies'][0]['text'])->toBe('Turn it off and on, then press Test print.')
        ->and(auditActions($this->tenant->id))->toContain('support.replied');
});

it('guards the real request: the web group (Livewire updates) and the office pages, not Livewire persistent middleware', function () {
    expect(app(Illuminate\Routing\Router::class)->getMiddlewareGroups()['web'])->toContain(EnsureViewOnly::class)
        ->and(Filament::getPanel('office')->getMiddleware())->toContain(EnsureViewOnly::class)
        ->and(Filament::getPanel('office')->getAuthMiddleware())->not->toContain(EnsureViewOnly::class);
});
