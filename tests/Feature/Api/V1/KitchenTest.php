<?php

declare(strict_types=1);

use App\Events\KitchenUpdated;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\OrderItem;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->world = world();
    $this->menu = menu($this->world);
    $this->pos = deviceHeaders($this->world->device, $this->world->cashier);
    $this->kitchen = deviceHeaders(asTenant($this->world->tenant, fn () => Device::factory()->create(['branch_id' => $this->world->branch->id, 'type' => 'kitchen'])));
});

/** Creates and sends an order with a latte ×2 and a croissant; returns the payload + response json. */
function sentOrder(array $headers, $menu, array $extra = []): array
{
    $payload = orderPayload([line($menu->latte, 2, ['notes' => 'less ice']), line($menu->croissant)], ['send_to_kitchen' => true] + $extra);
    $json = test()->postJson('/api/v1/orders', $payload, $headers)->assertCreated()->json('data');

    return [$payload, $json];
}

function kitchenStatus(array $headers, array $itemIds, string $status): Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/v1/kitchen/items/status', ['item_ids' => $itemIds, 'status' => $status], $headers);
}

it('shows sent lines on the kitchen screen, without prices', function () {
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)]), $this->pos)->assertCreated(); // not sent
    [$payload] = sentOrder($this->pos, $this->menu);

    $this->getJson('/api/v1/kitchen/tickets', $this->kitchen)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.order_id', $payload['id'])
        ->assertJsonPath('data.0.items.0.name.en', 'Iced latte')
        ->assertJsonPath('data.0.items.0.qty', 2)
        ->assertJsonPath('data.0.items.0.notes', 'less ice')
        ->assertJsonPath('data.0.items.0.kitchen_status', 'sent')
        ->assertJsonPath('data.0.table', null)
        ->assertJsonMissingPath('data.0.items.0.total_usd_cents');

    expect(asTenant($this->world->tenant, fn () => OrderItem::query()->whereNotNull('sent_at')->count()))->toBe(2);
});

it('moves lines along and broadcasts it, without touching the order version', function () {
    Event::fake([KitchenUpdated::class]);
    [$payload, $order] = sentOrder($this->pos, $this->menu);
    $ids = array_column($payload['items'], 'id');

    kitchenStatus($this->kitchen, [$ids[0]], 'preparing')->assertOk()->assertJsonPath('data.0.kitchen_status', 'preparing');
    kitchenStatus($this->kitchen, $ids, 'ready')->assertOk()->assertJsonCount(2, 'data');
    kitchenStatus($this->kitchen, [$ids[1]], 'served')->assertOk();

    $this->getJson('/api/v1/kitchen/tickets', $this->kitchen)
        ->assertJsonCount(1, 'data.0.items')
        ->assertJsonPath('data.0.items.0.kitchen_status', 'ready');

    Event::assertDispatchedTimes(KitchenUpdated::class, 3);
    Event::assertDispatched(KitchenUpdated::class, fn (KitchenUpdated $e) => $e->broadcastAs() === 'kitchen.updated'
        && $e->payload['order']['id'] === $payload['id'] && count($e->payload['items']) === 2);

    $this->getJson("/api/v1/orders/{$payload['id']}", $this->pos)->assertJsonPath('data.version', $order['version']);

    // Same status again: nothing changes, nothing is broadcast.
    kitchenStatus($this->kitchen, [$ids[1]], 'served')->assertOk();
    Event::assertDispatchedTimes(KitchenUpdated::class, 3);
});

it('keeps kitchen progress when the POS saves the order again', function () {
    [$payload, $order] = sentOrder($this->pos, $this->menu);
    kitchenStatus($this->kitchen, [$payload['items'][0]['id']], 'preparing')->assertOk();

    $payload['version'] = $order['version'];
    $payload['items'][] = line($this->menu->croissant);

    $this->postJson('/api/v1/orders', $payload, $this->pos)
        ->assertOk()
        ->assertJsonPath('data.items.0.kitchen_status', 'preparing')
        ->assertJsonPath('data.items.0.sent_at', $order['items'][0]['sent_at'])
        ->assertJsonPath('data.items.2.kitchen_status', 'sent');
});

it('refuses lines that are not with this kitchen', function () {
    $open = orderPayload([line($this->menu->croissant)]);
    $this->postJson('/api/v1/orders', $open, $this->pos)->assertCreated();

    $other = world();
    $otherMenu = menu($other);
    [$foreign] = sentOrder(deviceHeaders($other->device, $other->cashier), $otherMenu);

    foreach ([$open['items'][0]['id'], $foreign['items'][0]['id'], (string) Str::uuid()] as $id) {
        kitchenStatus($this->kitchen, [$id], 'ready')->assertStatus(422)->assertJsonPath('code', 'KITCHEN_ITEM_UNAVAILABLE');
    }

    kitchenStatus($this->kitchen, [$open['items'][0]['id']], 'cancelled')->assertStatus(422)->assertJsonValidationErrors('status');
    $this->getJson('/api/v1/kitchen/tickets', $this->kitchen)->assertJsonCount(0, 'data');
});

it('drops voided orders and forgotten tickets, keeps paid ones until served', function () {
    [$voided] = sentOrder($this->pos, $this->menu);
    [$paid, $paidOrder] = sentOrder($this->pos, $this->menu);

    $this->postJson("/api/v1/orders/{$voided['id']}/void", ['reason' => 'walked out', 'approval' => ['staff_id' => $this->world->manager->id, 'pin' => '9999']], $this->pos)->assertOk();
    $this->postJson("/api/v1/orders/{$paid['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => $paidOrder['total_usd_cents']], $this->pos)->assertCreated();

    $this->getJson('/api/v1/kitchen/tickets', $this->kitchen)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.order_id', $paid['id'])
        ->assertJsonPath('data.0.status', 'paid');

    $this->travel(13)->hours();
    $this->getJson('/api/v1/kitchen/tickets', $this->kitchen)->assertJsonCount(0, 'data');
});

describe('sent lines', function () {
    beforeEach(function () {
        [$this->payload, $order] = sentOrder($this->pos, $this->menu);
        $this->payload['version'] = $order['version'];
        $this->approval = ['staff_id' => $this->world->manager->id, 'pin' => '9999'];
    });

    it('cannot change (add a new line instead)', function (Closure $change) {
        $payload = $this->payload;
        $payload['items'][0] = $change($payload['items'][0], $this->menu);

        $this->postJson('/api/v1/orders', $payload + ['approval' => $this->approval], $this->pos)
            ->assertStatus(422)
            ->assertJsonPath('code', 'ITEM_ALREADY_SENT')
            ->assertJsonValidationErrors('items.0');
    })->with([
        'more qty' => [fn (array $l) => ['qty' => 3] + $l],
        'other product' => [fn (array $l, $menu) => ['product_id' => $menu->croissant->id] + $l],
        'other variant' => [fn (array $l, $menu) => ['variant_id' => $menu->large->id] + $l],
        'options' => [fn (array $l, $menu) => ['modifier_ids' => [$menu->pearl->id]] + $l],
        'notes' => [fn (array $l) => ['notes' => 'no ice'] + $l],
    ]);

    it('can be removed or reduced only with a manager, and it is audited', function () {
        $payload = $this->payload;
        $payload['items'][0]['qty'] = 1;   // latte 2 → 1
        unset($payload['items'][1]);       // croissant removed
        $payload['items'] = array_values($payload['items']);

        $this->postJson('/api/v1/orders', $payload, $this->pos)
            ->assertStatus(403)->assertJsonPath('code', 'MANAGER_APPROVAL_REQUIRED');

        $this->postJson('/api/v1/orders', $payload + ['approval' => $this->approval], $this->pos)
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.qty', 1)
            ->assertJsonPath('data.total_usd_cents', 350);

        $logs = asTenant($this->world->tenant, fn () => AuditLog::query()->where('action', 'order.item_voided')->orderBy('id')->get());
        expect($logs)->toHaveCount(2)
            ->and($logs[0]->data['qty'])->toBe(1)
            ->and($logs[0]->data['remaining_qty'])->toBe(1)
            ->and($logs[1]->data['qty'])->toBe(1)
            ->and($logs[1]->data['remaining_qty'])->toBe(0)
            ->and($logs[0]->approved_by_staff_id)->toBe($this->world->manager->id);
    });

    it('may be resent unchanged without approval', function () {
        $this->postJson('/api/v1/orders', $this->payload, $this->pos)->assertOk();
        expect(asTenant($this->world->tenant, fn () => AuditLog::query()->where('action', 'order.item_voided')->count()))->toBe(0);
    });
});

it('keeps items that skip the kitchen off its tickets', function () {
    asTenant($this->world->tenant, fn () => $this->menu->croissant->update(['send_to_kitchen' => false]));
    sentOrder($this->pos, $this->menu);

    $this->getJson('/api/v1/kitchen/tickets', $this->kitchen)
        ->assertOk()
        ->assertJsonCount(1, 'data.0.items')
        ->assertJsonPath('data.0.items.0.name.en', 'Iced latte');
});
