<?php

declare(strict_types=1);

use App\Actions\QrMenu\PlaceQrOrder;
use App\Data\Pos\OrderItemInput;
use App\Enums\Module;
use App\Events\OrderCreated;
use App\Exceptions\ApiException;
use App\Filament\Office\Resources\QrCodes\Pages\ManageQrCodes;
use App\Livewire\QrMenu;
use App\Models\BranchProduct;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Product;
use App\Models\QrCode;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->world = world(['modules' => [Module::Core->value, Module::Restaurant->value, Module::QrMenu->value]]);
    $this->menu = menu($this->world);

    [$this->table, $this->qr, $this->counter] = asTenant($this->world->tenant, function () {
        $table = DiningTable::factory()->create(['branch_id' => $this->world->branch->id, 'name' => 'T5']);

        return [
            $table,
            QrCode::factory()->create(['branch_id' => $this->world->branch->id, 'table_id' => $table->id]),
            QrCode::factory()->create(['branch_id' => $this->world->branch->id, 'label' => 'Counter']),
        ];
    });
    RateLimiter::clear('qr-order:client:127.0.0.1');
});

function qrMenu(QrCode $qr): Testable
{
    return Livewire::test(QrMenu::class, ['code' => $qr->code])->call('setLocale', 'en');
}

it('shows the menu with dollar and riel prices', function () {
    $this->get("/m/{$this->qr->code}?lang=en")
        ->assertOk()
        ->assertSee('Iced latte')
        ->assertSee('$3.50')
        ->assertSee('៛14,000')
        ->assertSee('T5');
});

it('is not there for unknown or turned-off codes, suspended shops or shops without the module', function () {
    $this->get('/m/doesnotexist0000')->assertNotFound();

    asTenant($this->world->tenant, fn () => $this->counter->update(['active' => false]));
    $this->get("/m/{$this->counter->code}")->assertNotFound();

    $this->world->tenant->update(['modules' => [Module::Core->value]]);
    $this->get("/m/{$this->qr->code}")->assertNotFound();

    $this->world->tenant->update(['modules' => [Module::Core->value, Module::QrMenu->value], 'status' => 'suspended']);
    $this->get("/m/{$this->qr->code}")->assertNotFound();
});

it('hides products off the QR menu or unavailable at the branch', function () {
    asTenant($this->world->tenant, function () {
        $this->menu->croissant->update(['show_on_qr_menu' => false]);
        BranchProduct::query()->create(['branch_id' => $this->world->branch->id, 'product_id' => $this->menu->latte->id, 'available' => false]);
        Product::factory()->price(150)->create(['name' => ['en' => 'Water', 'km' => 'ទឹក']]);
    });

    $this->get("/m/{$this->qr->code}?lang=en")->assertOk()->assertSee('Water')->assertDontSee('Croissant')->assertDontSee('Iced latte');
});

it('places an open QR order on the table, priced by the server', function () {
    Event::fake([OrderCreated::class]);

    qrMenu($this->qr)
        ->call('pick', $this->menu->latte->id)
        ->set('pickVariant', $this->menu->large->id)
        ->call('toggleModifier', $this->menu->pearl->id, $this->menu->toppings->id, 2)
        ->set('pickQty', 2)
        ->set('pickNotes', 'less sugar')
        ->call('addToCart')
        ->assertSet('error', null)
        ->call('pick', $this->menu->croissant->id)
        ->call('addToCart')
        ->assertSee('$10.50') // (3.50 + 0.50 + 0.25) × 2 + 2.00
        ->set('notes', 'by the window')
        ->call('placeOrder')
        ->assertSet('error', null)
        ->assertSet('cart', [])
        ->assertSee('Order #001')
        ->assertSee('Waiting for staff');

    $order = asTenant($this->world->tenant, fn () => Order::query()->with('items.modifiers')->sole());

    expect($order->source->value)->toBe('qr')
        ->and($order->status->value)->toBe('open')
        ->and($order->type->value)->toBe('dine_in')
        ->and($order->table_id)->toBe($this->table->id)
        ->and($order->qr_code_id)->toBe($this->qr->id)
        ->and($order->device_id)->toBeNull()
        ->and($order->staff_id)->toBeNull()
        ->and($order->total_usd_cents)->toBe(1050)
        ->and($order->total_khr)->toBe(42000)
        ->and($order->notes)->toBe('by the window')
        ->and($order->items)->toHaveCount(2)
        ->and($order->items[0]->notes)->toBe('less sugar')
        ->and($order->items[0]->modifiers)->toHaveCount(1)
        ->and($order->items[0]->kitchen_status->value)->toBe('pending');

    Event::assertDispatched(OrderCreated::class, fn (OrderCreated $e) => $e->payload['order']['source'] === 'qr' && $e->payload['order']['table_id'] === $this->table->id);

    // Staff see it on the POS and send it to the kitchen.
    $pos = deviceHeaders($this->world->device, $this->world->cashier);
    $json = $this->getJson('/api/v1/orders?source=qr', $pos)->assertOk()->assertJsonCount(1, 'data')->json('data.0');
    $this->getJson('/api/v1/orders?source=pos', $pos)->assertOk()->assertJsonCount(0, 'data');

    $this->postJson('/api/v1/orders', [
        'id' => $order->id, 'version' => $json['version'], 'type' => 'dine_in', 'table_id' => $this->table->id, 'send_to_kitchen' => true,
        'items' => array_map(fn (array $i) => [
            'id' => $i['id'], 'product_id' => $i['product_id'], 'variant_id' => $i['variant_id'], 'qty' => $i['qty'],
            'notes' => $i['notes'], 'modifier_ids' => array_column($i['modifiers'], 'modifier_id'),
        ], $json['items']),
    ], $pos)->assertOk()->assertJsonPath('data.status', 'sent')->assertJsonPath('data.total_usd_cents', 1050);
});

it('shows the customer how the order is going', function () {
    qrMenu($this->counter)->call('pick', $this->menu->croissant->id)->call('addToCart')->call('placeOrder')
        ->assertSee('Waiting for staff');

    $order = asTenant($this->world->tenant, fn () => Order::query()->with('items')->sole());
    expect($order->type->value)->toBe('takeaway')->and($order->table_id)->toBeNull();

    asTenant($this->world->tenant, fn () => $order->items()->update(['kitchen_status' => 'ready', 'sent_at' => now()]));
    expect(QrMenu::customerStatus($order->load('items')))->toBe('ready');
});

it('never takes hidden or foreign products from the page', function () {
    $hidden = asTenant($this->world->tenant, fn () => Product::factory()->price(100)->create(['show_on_qr_menu' => false]));
    $foreign = asTenant(world()->tenant, fn () => Product::factory()->price(1)->create());

    foreach ([$hidden->id, $foreign->id] as $productId) {
        qrMenu($this->qr)->call('pick', $productId)->call('addToCart')
            ->assertSet('cart', [])
            ->assertNotSet('error', null);
    }

    // A tampered cart line is dropped before anything is ordered.
    qrMenu($this->qr)
        ->set('cart', ['x' => ['product_id' => $hidden->id, 'variant_id' => null, 'modifier_ids' => [], 'qty' => 1, 'notes' => '']])
        ->assertSet('cart', [])
        ->call('placeOrder');

    expect(asTenant($this->world->tenant, fn () => Order::query()->count()))->toBe(0);
});

it('checks required options', function () {
    asTenant($this->world->tenant, fn () => $this->menu->toppings->update(['required' => true, 'min_select' => 1]));

    qrMenu($this->qr)->call('pick', $this->menu->latte->id)->call('addToCart')->assertSet('cart', [])->assertNotSet('error', null);
});

it('cannot switch to another shop by changing the code', function () {
    $other = world(['modules' => [Module::Core->value, Module::QrMenu->value]]);
    $otherQr = asTenant($other->tenant, fn () => QrCode::factory()->create(['branch_id' => $other->branch->id]));

    expect(fn () => qrMenu($this->qr)->set('code', $otherQr->code))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('limits orders per visitor and is idempotent by order id', function () {
    RateLimiter::clear('qr-order:client:10.0.0.1');
    $place = fn (string $id) => asTenant($this->world->tenant, fn () => app(PlaceQrOrder::class)->handle(
        $this->qr->fresh(), $id, [new OrderItemInput((string) Str::uuid(), $this->menu->croissant->id, null, 1, null, false, [], null)], null, '10.0.0.1',
    ));

    $id = (string) Str::uuid();
    expect($place($id)->id)->toBe($place($id)->id);

    for ($i = 0; $i < 4; $i++) {
        $place((string) Str::uuid());
    }

    expect(fn () => $place((string) Str::uuid()))->toThrow(ApiException::class);
    expect(asTenant($this->world->tenant, fn () => Order::query()->count()))->toBe(5);
});

it('lets the office make QR codes for its tables, only with the module', function () {
    $owner = User::factory()->forTenant($this->world->tenant)->create();
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($owner);
    tenancy()->set($this->world->tenant->id);
    $oldCode = $this->counter->code;

    $patio = asTenant($this->world->tenant, fn () => DiningTable::factory()->create(['branch_id' => $this->world->branch->id, 'name' => 'Table 2']));

    Livewire::test(ManageQrCodes::class)
        ->assertCanSeeTableRecords([$this->qr, $this->counter])
        ->callAction('addTables', ['branch_id' => $this->world->branch->id, 'from' => 1, 'to' => 3])
        ->assertHasNoActionErrors()
        ->callAction('addTables', ['branch_id' => $this->world->branch->id, 'from' => 2, 'to' => 4])
        ->callAction('addCounter', ['branch_id' => $this->world->branch->id, 'label' => 'Terrace'])
        ->callTableAction('regenerate', $this->counter)
        ->callTableAction('show', $this->qr)
        ->assertSee('<svg', false);

    $made = QrCode::query()->where('label', 'Table 2')->sole();
    expect($made->code)->toMatch('/^[a-z0-9]{20}$/')
        ->and($made->table_id)->toBe($patio->id)
        ->and($made->kind)->toBe(QrCode::KIND_TABLE)
        ->and(QrCode::query()->where('label', 'like', 'Table %')->count())->toBe(4)
        ->and(QrCode::query()->where('label', 'Terrace')->value('kind'))->toBe(QrCode::KIND_COUNTER)
        ->and($this->counter->fresh()->code)->not->toBe($oldCode);

    $this->get("/m/{$oldCode}")->assertNotFound();

    $this->world->tenant->update(['modules' => [Module::Core->value]]);
    $this->actingAs($owner->fresh());
    $this->get('/office/settings/qr-codes')->assertForbidden();
});

it('sends QR orders straight to the kitchen when the shop accepts them automatically', function () {
    $this->world->tenant->update(['qr_settings' => ['pay_mode' => 'counter', 'accept_mode' => 'auto']]);
    RateLimiter::clear('qr-order:client:10.0.0.2');

    $order = asTenant($this->world->tenant, fn () => app(PlaceQrOrder::class)->handle(
        $this->qr->fresh(), (string) Str::uuid(), [new OrderItemInput((string) Str::uuid(), $this->menu->croissant->id, null, 1, null, false, [], null)], null, '10.0.0.2',
    ));

    expect($order->status->value)->toBe('sent')
        ->and($order->sent_at)->not->toBeNull()
        ->and(asTenant($this->world->tenant, fn () => $order->items()->first()->kitchen_status->value))->toBe('sent');
});
