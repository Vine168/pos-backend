<?php

declare(strict_types=1);

use App\Filament\Office\Resources\Branches\Pages\ManageBranches;
use App\Filament\Office\Widgets\BranchDevices;
use App\Filament\Office\Widgets\BranchPrinters;
use App\Models\Device;
use App\Models\Printer;
use App\Models\User;
use App\Services\Time\OpeningHours;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;

beforeEach(function () {
    $this->world = world();
    $this->actingAs(User::factory()->forTenant($this->world->tenant)->create());
    Filament::setCurrentPanel(Filament::getPanel('office'));
    tenancy()->set($this->world->tenant->id);
});

it('knows when a branch is open, overnight hours included', function () {
    $hours = new OpeningHours([
        'mon' => ['open' => '06:30', 'close' => '21:30'],
        'tue' => ['open' => '18:00', 'close' => '02:00'],
        'wed' => null, 'thu' => null, 'fri' => null, 'sat' => null, 'sun' => null,
    ]);
    $at = fn (string $time) => CarbonImmutable::parse($time, 'Asia/Phnom_Penh');

    expect($hours->isOpenAt($at('2026-12-14 06:29')))->toBeFalse() // Monday
        ->and($hours->isOpenAt($at('2026-12-14 06:30')))->toBeTrue()
        ->and($hours->isOpenAt($at('2026-12-14 21:30')))->toBeFalse()
        ->and($hours->isOpenAt($at('2026-12-15 23:00')))->toBeTrue() // Tuesday night
        ->and($hours->isOpenAt($at('2026-12-16 01:59')))->toBeTrue() // still Tuesday's hours
        ->and($hours->isOpenAt($at('2026-12-16 02:00')))->toBeFalse()
        ->and($hours->nextOpening($at('2026-12-16 10:00'))?->format('D H:i'))->toBe('Mon 06:30')
        ->and($hours->label('mon'))->toBe('06:30–21:30')
        ->and((new OpeningHours(null))->isOpenAt($at('2026-12-14 03:00')))->toBeTrue();
});

it('shows a card per branch with its devices, hours and today’s sales', function () {
    $this->world->branch->forceFill(['address' => 'St 315', 'opening_hours' => array_fill_keys(OpeningHours::DAYS, ['open' => '06:30', 'close' => '21:30'])])->save();
    $this->world->device->forceFill(['last_seen_at' => Date::now()])->save();
    Device::factory()->create(['branch_id' => $this->world->branch->id, 'last_seen_at' => Date::now()->subHours(2)]);

    Livewire::test(ManageBranches::class)
        ->assertSee($this->world->branch->name)
        ->assertSee('St 315 · 06:30–21:30')
        ->assertSee(trans_choice('branches.card.offline', 1, ['n' => 1]))
        ->assertSee(__('branches.card.today', ['amount' => '$0.00']));
});

it('saves opening hours per day, or none', function () {
    $branch = $this->world->branch;
    $days = [];
    foreach (OpeningHours::DAYS as $day) {
        $days[$day] = ['on' => $day !== 'sun', 'open' => '07:00', 'close' => $day === 'sat' ? '22:00' : '21:30'];
    }

    Livewire::test(ManageBranches::class)
        ->callAction(TestAction::make('branchHours')->arguments(['branch' => $branch->id]), ['limited' => true, 'days' => $days])
        ->assertHasNoActionErrors();

    $branch->refresh();
    expect($branch->opening_hours['sat'])->toBe(['open' => '07:00', 'close' => '22:00'])
        ->and($branch->opening_hours['sun'])->toBeNull();

    Livewire::test(ManageBranches::class)
        ->callAction(TestAction::make('branchHours')->arguments(['branch' => $branch->id]), ['limited' => false]);

    expect($branch->refresh()->opening_hours)->toBeNull();
});

it('reads the device system and app version from pairing', function () {
    $device = new Device(['meta' => ['platform' => 'Mozilla/5.0 (Linux; Android 13; SM-X200)', 'app_version' => '2.4.1']]);

    expect($device->hardware())->toBe('Android 13 · v2.4.1')
        ->and((new Device(['meta' => null]))->hardware())->toBeNull();
});

it('shows the devices and the plan in the devices table', function () {
    $this->world->device->forceFill(['last_seen_at' => Date::now()])->save();

    Livewire::test(BranchDevices::class)
        ->assertSee($this->world->device->name)
        ->assertSee(__('branches.device.online'));
});

it('adds and edits a printer', function () {
    Livewire::test(BranchPrinters::class)
        ->callAction(TestAction::make('addPrinter')->table(), [
            'branch_id' => $this->world->branch->id, 'name' => 'XP-80 LAN', 'connection' => 'wifi', 'address' => '192.168.0.21',
            'prints' => 'both', 'paper_width' => '80', 'auto_print' => true, 'active' => true,
        ])
        ->assertHasNoActionErrors();

    $printer = Printer::query()->sole();
    expect($printer->address)->toBe('192.168.0.21')->and($printer->paper_width)->toBe(80);

    Livewire::test(BranchPrinters::class)
        ->assertSee('Wi-Fi / LAN 192.168.0.21')
        ->callAction(TestAction::make('editPrinter')->table($printer), [
            'branch_id' => $this->world->branch->id, 'name' => 'XP-80 LAN', 'connection' => 'bluetooth', 'address' => '192.168.0.21',
            'prints' => 'kitchen', 'paper_width' => '80', 'auto_print' => false, 'active' => false,
        ])
        ->assertHasNoActionErrors();

    $printer->refresh();
    expect($printer->connection->value)->toBe('bluetooth')
        ->and($printer->address)->toBeNull()
        ->and($printer->active)->toBeFalse();
});
