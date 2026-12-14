<?php

declare(strict_types=1);

use App\Events\OrderCreated;
use App\Events\OrderUpdated;
use App\Events\PaymentConfirmed;
use App\Models\Branch;
use App\Models\Device;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->world = world();
    $this->menu = menu($this->world);
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);
    $this->channel = "tenant.{$this->world->tenant->id}.branch.{$this->world->branch->id}";
});

it('broadcasts order and payment changes to the branch channel', function () {
    Event::fake([OrderCreated::class, OrderUpdated::class, PaymentConfirmed::class]);

    $order = orderPayload([line($this->menu->croissant)]);
    $this->postJson('/api/v1/orders', $order, $this->headers)->assertCreated();
    $order['items'][] = line($this->menu->croissant);
    $this->postJson('/api/v1/orders', $order, $this->headers)->assertOk();
    $this->postJson("/api/v1/orders/{$order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 400], $this->headers)->assertCreated();

    Event::assertDispatched(OrderCreated::class, fn (OrderCreated $e) => $e->payload['order']['id'] === $order['id']
        && $e->broadcastAs() === 'order.created'
        && $e->broadcastOn()[0]->name === 'private-'.$this->channel);
    Event::assertDispatched(OrderUpdated::class, fn (OrderUpdated $e) => $e->payload['order']['status'] === 'paid');
    Event::assertDispatched(PaymentConfirmed::class, fn (PaymentConfirmed $e) => $e->payload['payment']['amount_usd_cents'] === 400);
});

it('lets a device subscribe to its own branch channel only', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    app(BroadcastManager::class)->forgetDrivers();
    require base_path('routes/channels.php');

    $auth = fn (string $channel, array $headers) => $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-'.$channel], $headers);
    $device = deviceHeaders($this->world->device);

    $auth($this->channel, $device)->assertOk()->assertJsonStructure(['auth']);

    $otherBranch = asTenant($this->world->tenant, fn () => Branch::factory()->create());
    $auth("tenant.{$this->world->tenant->id}.branch.{$otherBranch->id}", $device)->assertForbidden();

    $other = world();
    $auth($this->channel, deviceHeaders($other->device))->assertForbidden();

    $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-'.$this->channel])->assertUnauthorized();

    $revoked = asTenant($this->world->tenant, fn () => Device::factory()->create(['branch_id' => $this->world->branch->id]));
    $revokedHeaders = deviceHeaders($revoked);
    asTenant($this->world->tenant, fn () => $revoked->forceFill(['revoked_at' => now()])->save());
    $auth($this->channel, $revokedHeaders)->assertStatus(401);
});
