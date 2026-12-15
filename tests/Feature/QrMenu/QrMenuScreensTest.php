<?php

declare(strict_types=1);

use App\Enums\Module;
use App\Enums\OrderStatus;
use App\Livewire\QrMenu;
use App\Models\BranchProduct;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Order;
use App\Models\QrCode;
use App\Services\Time\OpeningHours;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00', 'Asia/Phnom_Penh'));
    $this->world = world(['name' => 'Mlob Cafe', 'modules' => [Module::Core->value, Module::Cafe->value, Module::QrMenu->value], 'timezone' => 'Asia/Phnom_Penh']);
    $this->menu = menu($this->world);
    $this->counter = asTenant($this->world->tenant, fn () => QrCode::factory()->create(['branch_id' => $this->world->branch->id, 'label' => 'Counter', 'kind' => QrCode::KIND_COUNTER]));
    RateLimiter::clear('qr-order:client:127.0.0.1');
});

function screens(QrCode $qr, ?string $lang = 'en'): \Livewire\Features\SupportTesting\Testable
{
    $test = Livewire::test(QrMenu::class, ['code' => $qr->code]);

    return $lang === null ? $test : $test->call('setLocale', $lang);
}

function hoursEveryDay(object $world, string $open, string $close): void
{
    asTenant($world->tenant, fn () => $world->branch->forceFill(['timezone' => 'Asia/Phnom_Penh', 'opening_hours' => array_fill_keys(OpeningHours::DAYS, ['open' => $open, 'close' => $close])])->save());
}

it('opens on a language choice the first time, then the menu', function () {
    hoursEveryDay($this->world, '06:30', '21:30');

    screens($this->counter, null)
        ->assertSet('screen', 'landing')
        ->assertSee('Mlob Cafe')
        ->assertSee('បើករហូតដល់ 21:30') // in the shop's language until one is chosen
        ->set('locale', 'en')
        ->assertSee('Open until 21:30')
        ->assertSee('ខ្មែរ')
        ->assertSee('English')
        ->assertDontSee('中文')
        ->set('locale', 'en')
        ->call('start')
        ->assertSet('screen', 'menu')
        ->assertSee('Search the menu')
        ->assertSee('Iced latte')
        ->assertSee('ឡាតេទឹកកក'); // the Khmer name under the English one

    expect(session('qr.locale'))->toBe('en');
    // Next scan: straight to the menu.
    Livewire::test(QrMenu::class, ['code' => $this->counter->code])->assertSet('screen', 'menu')->assertSet('locale', 'en');
});

it('shows Chinese when the shop turns it on, with English for names not translated', function () {
    $this->world->tenant->update(['qr_settings' => ['languages' => ['km', 'en', 'zh']]]);
    asTenant($this->world->tenant, fn () => $this->menu->latte->update(['name' => ['en' => 'Iced latte', 'km' => 'ឡាតេទឹកកក', 'zh' => '冰拿铁']]));

    screens($this->counter, 'zh')
        ->assertSet('locale', 'zh')
        ->assertSee('搜索菜单')
        ->assertSee('冰拿铁')
        ->assertSee('Croissant');

    // Not offered: the shop's language.
    $this->world->tenant->update(['qr_settings' => ['languages' => ['km', 'en']]]);
    screens($this->counter, 'zh')->assertSet('locale', 'km'); // the shop's language
});

it('finds dishes by name in either language', function () {
    screens($this->counter)
        ->set('search', 'croiss')
        ->assertSee('Croissant')
        ->assertDontSee('Iced latte')
        ->set('search', 'ឡាតេ')
        ->assertSee('Iced latte')
        ->set('search', 'pizza')
        ->assertSee('Nothing on the menu matches “pizza”.', false);
});

it('starts with the default options chosen, keeps a required single choice, and edits a line', function () {
    $sugar = asTenant($this->world->tenant, function () {
        $group = ModifierGroup::factory()->create(['name' => ['en' => 'Sugar'], 'min_select' => 1, 'max_select' => 1, 'required' => true]);
        $half = Modifier::factory()->create(['modifier_group_id' => $group->id, 'name' => ['en' => '50%'], 'price_usd_cents' => 0, 'is_default' => true]);
        $full = Modifier::factory()->create(['modifier_group_id' => $group->id, 'name' => ['en' => '100%'], 'price_usd_cents' => 0]);
        $this->menu->latte->modifierGroups()->attach($group->id);

        return [$group, $half, $full];
    });
    [$group, $half, $full] = $sugar;

    $page = screens($this->counter)
        ->call('pick', $this->menu->latte->id)
        ->assertSet('pickVariant', $this->menu->large->id) // its first size
        ->assertSet('pickModifiers', [$half->id])
        ->call('toggleModifier', $half->id, $group->id)
        ->assertSet('pickModifiers', [$half->id]) // stays chosen
        ->call('toggleModifier', $full->id, $group->id)
        ->assertSet('pickModifiers', [$full->id])
        ->call('stepPick', 1)
        ->assertSee('$8.00') // (3.50 + 0.50) × 2, live
        ->call('addToCart')
        ->assertSet('error', null);

    $key = array_key_first($page->get('cart'));
    $page->call('show', 'cart')
        ->assertSee('100%')
        ->call('edit', $key)
        ->assertSet('editing', $key)
        ->assertSet('pickQty', 2)
        ->call('stepPick', 1)
        ->call('addToCart')
        ->assertCount('cart', 1)
        ->assertSee('$12.00'); // (3.50 + 0.50) × 3
});

it('shows sold-out dishes, refuses them, and tells the customer when one sells out in the cart', function () {
    $page = screens($this->counter)->call('pick', $this->menu->croissant->id)->call('addToCart')->call('pick', $this->menu->latte->id)->call('addToCart');
    expect($page->get('cart'))->toHaveCount(2);

    asTenant($this->world->tenant, fn () => BranchProduct::query()->create(['branch_id' => $this->world->branch->id, 'product_id' => $this->menu->croissant->id, 'sold_out' => true]));

    $page->call('show', 'cart')
        ->assertSee('Croissant just sold out.')
        ->assertSee('We removed it.')
        ->assertCount('cart', 1)
        ->call('show', 'menu')
        ->assertSee('Sold out')
        ->call('pick', $this->menu->croissant->id)
        ->call('addToCart')
        ->assertCount('cart', 1)
        ->assertNotSet('error', null);
});

it('lets the customer look at the menu but not order while the shop is closed', function () {
    hoursEveryDay($this->world, '06:30', '10:00');

    screens($this->counter, null)
        ->set('locale', 'en')
        ->assertSee('Mlob Cafe is closed')
        ->assertSee('QR ordering opens at')
        ->assertSee('06:30 – 10:00')
        ->call('start')
        ->assertSee('Closed now')
        ->assertSee('Iced latte')
        ->call('pick', $this->menu->croissant->id)
        ->call('addToCart')
        ->assertSet('cart', [])
        ->assertSet('error', __('qr.closed.cannot_order', locale: 'en'));
});

it('follows the order: number to pay at the counter, ready for pickup, or the reason it was not taken', function () {
    $page = screens($this->counter)->call('pick', $this->menu->croissant->id)->call('addToCart')->call('placeOrder')
        ->assertSet('screen', 'order')
        ->assertSee('Order sent · pay at the counter')
        ->assertSee('Your number')
        ->assertSee('$2.00');

    $order = asTenant($this->world->tenant, fn () => Order::query()->with('items')->sole());
    asTenant($this->world->tenant, fn () => $order->items()->update(['kitchen_status' => 'ready', 'kitchen_updated_at' => now()]));
    $page->call('$refresh')->assertSee('Ready — collect at the counter')->assertSee((string) $order->number);

    asTenant($this->world->tenant, fn () => $order->forceFill(['status' => OrderStatus::Voided, 'voided_at' => now(), 'void_reason' => 'Out of fresh milk until 11:00'])->save());
    $page->call('$refresh')
        ->assertSee('The shop couldn’t take this order', false)
        ->assertSee('Out of fresh milk until 11:00')
        ->assertSee('Nothing was charged.')
        ->call('show', 'menu')
        ->assertSee('Not accepted');
});

it('explains a code that no longer works', function () {
    $this->get('/m/replacedcode00001')->assertNotFound()->assertSee('កូដ QR នេះលែងប្រើបានហើយ');

    asTenant($this->world->tenant, fn () => $this->counter->update(['active' => false]));
    $this->get("/m/{$this->counter->code}?lang=en")->assertNotFound()->assertSee('This QR code no longer works');
});
