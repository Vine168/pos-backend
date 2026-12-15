<?php

declare(strict_types=1);

use App\Enums\Module;
use App\Events\TableCalled;
use App\Http\Controllers\ReceiptController;
use App\Livewire\QrMenu;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\QrCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00', 'Asia/Phnom_Penh'));
    $this->world = world(['name' => 'Mlob Cafe', 'modules' => [Module::Core->value, Module::Restaurant->value, Module::QrMenu->value]]);
    $this->menu = menu($this->world);
    [$this->table, $this->qr, $this->counter] = asTenant($this->world->tenant, function () {
        $table = DiningTable::factory()->create(['branch_id' => $this->world->branch->id, 'name' => 'T5']);

        return [
            $table,
            QrCode::factory()->create(['branch_id' => $this->world->branch->id, 'table_id' => $table->id]),
            QrCode::factory()->create(['branch_id' => $this->world->branch->id, 'label' => 'Counter', 'kind' => QrCode::KIND_COUNTER]),
        ];
    });
    RateLimiter::clear('qr-order:client:127.0.0.1');
    RateLimiter::clear('qr-call-ip:'.sha1('127.0.0.1'));
});

function tablePage(QrCode $qr): mixed
{
    return Livewire::test(QrMenu::class, ['code' => $qr->code])->call('setLocale', 'en');
}

it('calls staff and asks for the bill from the table, once every two minutes each', function () {
    Event::fake([TableCalled::class]);

    $page = tablePage($this->qr)->call('pick', $this->menu->croissant->id)->call('addToCart')->call('placeOrder')
        ->assertSee(__('qr.call.staff', locale: 'en'))
        ->assertSee(__('qr.call.bill', locale: 'en'))
        ->call('callStaff')->assertSet('called', __('qr.call.staff_sent', locale: 'en'))
        ->call('callStaff')->assertSet('called', __('qr.call.staff_already', locale: 'en'))
        ->call('requestBill')->assertSet('called', __('qr.call.bill_sent', locale: 'en'));

    Event::assertDispatchedTimes(TableCalled::class, 2);
    Event::assertDispatched(TableCalled::class, fn (TableCalled $e) => $e->broadcastAs() === 'table.called'
        && $e->broadcastWith()['kind'] === 'bill'
        && $e->broadcastWith()['place'] === 'T5'
        && $e->broadcastWith()['table_id'] === $this->table->id
        && $e->broadcastOn()[0]->name === "private-tenant.{$this->world->tenant->id}.branch.{$this->world->branch->id}");

    $this->travel(CallTableSeconds() + 1)->seconds();
    $page->call('callStaff')->assertSet('called', __('qr.call.staff_sent', locale: 'en'));
    Event::assertDispatchedTimes(TableCalled::class, 3);
});

function CallTableSeconds(): int
{
    return App\Actions\QrMenu\CallTable::TABLE_SECONDS;
}

it('keeps one phone from flooding the staff, and counter codes cannot call', function () {
    Event::fake([TableCalled::class]);
    $tables = asTenant($this->world->tenant, fn () => collect(range(1, 12))->map(fn (int $i) => QrCode::factory()->create([
        'branch_id' => $this->world->branch->id,
        'table_id' => DiningTable::factory()->create(['branch_id' => $this->world->branch->id, 'name' => "X{$i}"])->id,
    ])));

    foreach ($tables as $qr) {
        tablePage($qr)->call('callStaff');
    }
    Event::assertDispatchedTimes(TableCalled::class, App\Actions\QrMenu\CallTable::IP_PER_HOUR);

    tablePage($this->counter)->call('callStaff')->assertSet('called', __('qr.call.unavailable', locale: 'en'));
});

it('links the e-receipt once the order is paid', function () {
    $headers = deviceHeaders($this->world->device, $this->world->cashier);
    openShift($headers);
    $page = tablePage($this->qr)->call('pick', $this->menu->croissant->id)->call('addToCart')->call('placeOrder')
        ->assertDontSee(__('qr.receipt.get', locale: 'en'));
    $order = asTenant($this->world->tenant, fn () => Order::query()->sole());

    // Not paid yet: the receipt page says so.
    $this->get(ReceiptController::url($order, 'en'))->assertNotFound()->assertSee(__('qr.receipt.not_paid', locale: 'en'));

    $this->postJson("/api/v1/orders/{$order->id}/payments", ['id' => (string) Str::uuid(), 'method' => 'cash', 'tendered_usd_cents' => 500], $headers)->assertSuccessful();

    $page->call('$refresh')->assertSee(__('qr.receipt.get', locale: 'en'));
    $this->get(ReceiptController::url($order->fresh(), 'en'))->assertOk()
        ->assertSee('Mlob Cafe')
        ->assertSee($order->displayNumber())
        ->assertSee('Croissant')
        ->assertSee('$2.00')
        ->assertSee(__('qr.receipt.paid_by', ['method' => 'Cash'], 'en'))
        ->assertSee(__('qr.receipt.change', locale: 'en'));

    // Only the signed link opens it.
    $this->get("/r/{$order->id}")->assertForbidden();
});
