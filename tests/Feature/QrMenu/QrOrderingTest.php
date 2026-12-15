<?php

declare(strict_types=1);

use App\Actions\QrMenu\PlaceQrOrder;
use App\Data\Pos\OrderItemInput;
use App\Enums\ErrorCode;
use App\Enums\Module;
use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Filament\Office\Pages\QrMenuSettings;
use App\Filament\Office\Resources\QrCodes\Pages\PrintQrCodes;
use App\Models\Branch;
use App\Models\Order;
use App\Models\QrCode;
use App\Models\User;
use App\Services\QrMenu\QrOrdering;
use App\Services\Time\OpeningHours;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->world = world(['modules' => [Module::Core->value, Module::QrMenu->value], 'timezone' => 'Asia/Phnom_Penh']);
    $this->menu = menu($this->world);
    $this->qr = asTenant($this->world->tenant, fn () => QrCode::factory()->create(['branch_id' => $this->world->branch->id, 'label' => 'Table 5']));
    RateLimiter::clear('qr-order:client:10.0.0.9');
});

function placeQr(QrCode $qr, object $menu, object $tenant): Order
{
    return asTenant($tenant, fn () => app(PlaceQrOrder::class)->handle(
        $qr->fresh(), (string) Str::uuid(), [new OrderItemInput((string) Str::uuid(), $menu->croissant->id, null, 1, null, false, [], null)], null, '10.0.0.9',
    ));
}

it('takes QR orders only when the branch is on, open, and not about to close', function () {
    $this->world->tenant->update(['qr_settings' => ['stop_before_close' => 15]]);
    $branch = asTenant($this->world->tenant, function (): Branch {
        $this->world->branch->forceFill(['timezone' => 'Asia/Phnom_Penh', 'opening_hours' => array_fill_keys(OpeningHours::DAYS, ['open' => '07:00', 'close' => '21:00'])])->save();

        return Branch::query()->with('tenant')->findOrFail($this->world->branch->id);
    });
    $at = fn (string $time) => Carbon::parse("2026-12-15 {$time}", 'Asia/Phnom_Penh');

    expect(QrOrdering::isTakingOrders($branch, $at('20:40')))->toBeTrue()
        ->and(QrOrdering::isTakingOrders($branch, $at('20:50')))->toBeFalse()
        ->and(QrOrdering::isTakingOrders($branch, $at('06:59')))->toBeFalse();

    asTenant($this->world->tenant, fn () => $branch->forceFill(['qr_ordering' => false])->save());
    expect(QrOrdering::isTakingOrders($branch, $at('12:00')))->toBeFalse();
});

it('refuses QR orders while ordering is closed', function () {
    asTenant($this->world->tenant, fn () => $this->world->branch->forceFill(['qr_ordering' => false])->save());

    try {
        placeQr($this->qr, $this->menu, $this->world->tenant);
        $this->fail('The order went through.');
    } catch (ApiException $e) {
        expect($e->errorCode)->toBe(ErrorCode::QrOrderingClosed);
    }
});

it('rejects QR orders nobody accepted in time, and only those', function () {
    $this->world->tenant->update(['qr_settings' => ['accept_mode' => 'manual', 'auto_reject_minutes' => 10]]);
    $old = placeQr($this->qr, $this->menu, $this->world->tenant);
    asTenant($this->world->tenant, fn () => $old->forceFill(['opened_at' => Date::now()->subMinutes(11)])->save());
    RateLimiter::clear('qr-order:client:10.0.0.9');
    $recent = placeQr($this->qr, $this->menu, $this->world->tenant);

    $this->artisan('pos:reject-waiting-qr-orders')->assertSuccessful();

    asTenant($this->world->tenant, function () use ($old, $recent): void {
        expect($old->fresh()->status)->toBe(OrderStatus::Voided)
            ->and($old->fresh()->void_reason)->not->toBeEmpty()
            ->and($recent->fresh()->status)->toBe(OrderStatus::Open);
    });
});

it('darkens an accent that is too light for white text', function () {
    expect(QrOrdering::usableAccent('#1F3399'))->toBe('#1F3399')
        ->and(QrOrdering::usableAccent('#F5C542'))->not->toBe('#F5C542');
});

describe('back office', function () {
    beforeEach(function () {
        Filament::setCurrentPanel(Filament::getPanel('office'));
        $this->owner = User::factory()->forTenant($this->world->tenant)->create(['locale' => 'en']);
        $this->actingAs($this->owner);
        tenancy()->set($this->world->tenant->id);
    });

    it('saves the QR ordering settings and makes a counter code for a branch turned on', function () {
        $second = Branch::factory()->create(['name' => 'Riverside', 'qr_ordering' => false]);

        Livewire::test(QrMenuSettings::class)
            ->assertSee($this->qr->url().'?preview=1', false)
            ->fillForm([
                'pay_mode' => 'counter',
                'accept_mode' => 'manual',
                'auto_reject_minutes' => '5',
                'stop_before_close' => '30',
                'languages' => ['en', 'zh'],
                'accent' => '#1f3399',
                'branches' => ['b'.$this->world->branch->id => false, 'b'.$second->id => true],
            ])
            ->assertSee('have no Chinese name yet')
            ->call('save')
            ->assertHasNoFormErrors();

        expect(QrOrdering::settings($this->world->tenant->fresh()))->toMatchArray([
            'pay_mode' => 'counter', 'accept_mode' => 'manual', 'auto_reject_minutes' => 5,
            'stop_before_close' => 30, 'languages' => ['km', 'en', 'zh'], 'accent' => '#1F3399',
        ])
            ->and($this->world->branch->fresh()->qr_ordering)->toBeFalse()
            ->and($second->fresh()->qr_ordering)->toBeTrue()
            ->and(QrCode::query()->where('branch_id', $second->id)->sole()->kind)->toBe(QrCode::KIND_COUNTER);
    });

    it('cannot turn on paying first until KHQR is live', function () {
        Livewire::test(QrMenuSettings::class)
            ->fillForm(['pay_mode' => 'now'])
            ->call('save')
            ->assertHasFormErrors(['pay_mode']);
    });

    it('keeps QR ordering settings for the owner', function () {
        $this->actingAs(User::factory()->forTenant($this->world->tenant)->manager()->create());

        $this->get(QrMenuSettings::getUrl())->assertForbidden();
    });

    it('prints a table tent for each chosen code', function () {
        $counter = QrCode::factory()->create(['branch_id' => $this->world->branch->id, 'kind' => QrCode::KIND_COUNTER, 'label' => 'Counter']);

        Livewire::withQueryParams(['ids' => (string) $this->qr->id])
            ->test(PrintQrCodes::class)
            ->assertSee('Scan to order')
            ->assertSee('ស្កែនដើម្បីកម្មង់')
            ->assertSee('Table 5')
            ->assertSee('Code T-'.str_pad((string) $this->qr->id, 2, '0', STR_PAD_LEFT), false)
            ->assertDontSee('Counter')
            ->set('languages', ['en'])
            ->assertDontSee('ស្កែនដើម្បីកម្មង់');

        $this->get(PrintQrCodes::getUrl(['ids' => (string) $counter->id]))->assertOk()->assertSee('take away at the counter');
    });
});
