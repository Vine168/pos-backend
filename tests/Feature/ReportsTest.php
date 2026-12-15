<?php

declare(strict_types=1);

use App\Filament\Office\Pages\Dashboard;
use App\Filament\Office\Pages\Reports;
use App\Filament\Support\OfficeBranch;
use App\Models\Device;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\Reports\DashboardSummary;
use App\Services\Reports\SalesReport;
use App\Services\Reports\SalesReportCsv;
use Filament\Facades\Filament;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setTimezone('Asia/Phnom_Penh')->setTime(12, 0)->utc());
    $this->today = now()->setTimezone('Asia/Phnom_Penh')->toDateString();

    $this->world = world();
    $this->menu = menu($this->world);
    $manager = deviceHeaders($this->world->device, $this->world->manager);
    openShift($manager);

    $sell = function (array $items, array $payment, array $extra = []) use ($manager): string {
        $order = orderPayload($items, $extra);
        $this->postJson('/api/v1/orders', $order, $manager)->assertCreated();
        $this->postJson("/api/v1/orders/{$order['id']}/payments", ['id' => (string) Str::uuid()] + $payment, $manager)->assertCreated();

        return $order['id'];
    };

    // Latte ×2 ($7.00) cash; croissant ($2.00) card; latte ($3.50) cash then $1 refunded.
    $sell([line($this->menu->latte, 2)], ['method' => 'cash', 'tendered_usd_cents' => 700]);
    $sell([line($this->menu->croissant)], ['method' => 'card', 'amount_usd_cents' => 200]);
    $refunded = $sell([line($this->menu->latte)], ['method' => 'cash', 'tendered_usd_cents' => 350]);
    $this->postJson("/api/v1/orders/{$refunded}/refunds", ['id' => (string) Str::uuid(), 'amount_usd_cents' => 100, 'reason' => 'cold'], $manager)->assertCreated();

    // Open (unpaid) and voided orders are not sales.
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant, 3)]), $manager)->assertCreated();
    $void = orderPayload([line($this->menu->croissant)]);
    $this->postJson('/api/v1/orders', $void, $manager);
    $this->postJson("/api/v1/orders/{$void['id']}/void", ['reason' => 'mistake'], $manager)->assertOk();

    // Another shop's sale must never show up.
    $other = world();
    $otherHeaders = deviceHeaders($other->device, $other->manager);
    $otherMenu = menu($other);
    $o = orderPayload([line($otherMenu->latte, 10)]);
    $this->postJson('/api/v1/orders', $o, $otherHeaders);
    $this->postJson("/api/v1/orders/{$o['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 3500], $otherHeaders);
});

it('sums the day for the shop only', function () {
    $report = asTenant($this->world->tenant, fn () => new SalesReport($this->today, $this->today));

    expect(asTenant($this->world->tenant, fn () => $report->summary()))->toMatchArray([
        'orders' => 3,
        'gross_usd_cents' => 1250,
        'refunds_usd_cents' => 100,
        'net_usd_cents' => 1150,
        'average_usd_cents' => 417,
        'voided' => 1,
    ]);

    expect(asTenant($this->world->tenant, fn () => $report->byItem('en')))->toBe([
        ['product_id' => $this->menu->latte->id, 'name' => 'Iced latte', 'qty' => 3, 'sales_usd_cents' => 1050],
        ['product_id' => $this->menu->croissant->id, 'name' => 'Croissant', 'qty' => 1, 'sales_usd_cents' => 200],
    ]);

    expect(asTenant($this->world->tenant, fn () => $report->byPaymentMethod()))->toBe([
        ['method' => 'cash', 'payments' => 2, 'amount_usd_cents' => 1050],
        ['method' => 'card', 'payments' => 1, 'amount_usd_cents' => 200],
    ]);

    expect(asTenant($this->world->tenant, fn () => $report->byStaff()))->toBe([
        ['staff_id' => $this->world->manager->id, 'name' => 'Sokha', 'orders' => 3, 'sales_usd_cents' => 1250],
    ]);

    expect(asTenant($this->world->tenant, fn () => $report->daily()))->toBe([
        [
            'business_date' => $this->today, 'orders' => 3, 'gross_usd_cents' => 1250, 'discount_usd_cents' => 0, 'tax_usd_cents' => 0,
            'service_usd_cents' => 0, 'refunds_usd_cents' => 100, 'net_usd_cents' => 1150, 'khqr_usd_cents' => 0, 'cash_usd_cents' => 1050,
        ],
    ]);

    expect(asTenant($this->world->tenant, fn () => $report->bySource()))->toBe([
        ['source' => 'pos', 'orders' => 3, 'net_usd_cents' => 1150],
        ['source' => 'qr', 'orders' => 0, 'net_usd_cents' => 0],
        ['source' => 'waiter', 'orders' => 0, 'net_usd_cents' => 0],
    ])
        ->and(asTenant($this->world->tenant, fn () => array_sum(array_column($report->byCategory('en'), 'sales_usd_cents'))))->toBe(1250)
        ->and(asTenant($this->world->tenant, fn () => $report->voids()->count()))->toBe(1)
        ->and(asTenant($this->world->tenant, fn () => $report->refunds()->sum('amount_usd_cents')))->toBe(100);
});

it('filters by branch and dates', function () {
    $report = fn (string $from, string $to, ?int $branch = null) => asTenant($this->world->tenant, fn () => (new SalesReport($from, $to, $branch))->summary()['orders']);

    expect($report($this->today, $this->today, $this->world->branch->id))->toBe(3)
        ->and($report($this->today, $this->today, $this->world->branch->id + 999))->toBe(0)
        ->and($report('2000-01-01', '2000-01-31'))->toBe(0);
});

it('exports CSV with dollars as decimals', function () {
    $csv = asTenant($this->world->tenant, function () {
        $response = SalesReportCsv::download(new SalesReport($this->today, $this->today), 'items');
        ob_start();
        $response->sendContent();

        return ob_get_clean();
    });

    expect($csv)->toStartWith("\xEF\xBB\xBF")
        ->toContain('"Iced latte",3,10.50')
        ->toContain('Croissant,1,2.00');
});

it('shows the reports page and the dashboard to the office', function () {
    $owner = User::factory()->forTenant($this->world->tenant)->create();
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($owner);
    tenancy()->set($this->world->tenant->id);

    Livewire::test(Reports::class)
        ->assertOk()
        ->assertSee('$11.50')
        ->assertSee('Sales summary')
        ->call('show', 'refunds')
        ->assertSee('Voided orders')
        ->call('show', 'shifts')
        ->call('show', 'tax')
        ->call('show', 'items')
        ->assertSee('Iced latte')
        ->call('show', 'nonsense')
        ->assertSet('report', 'summary')
        ->set('to', '2026-01-02')
        ->set('from', '2026-01-01')
        ->assertSee(__('reports.empty'))
        ->callAction('export_payments')
        ->assertFileDownloaded('sales-payments-2026-01-01-to-2026-01-02.csv');

    Livewire::test(Dashboard::class)
        ->assertOk()
        ->assertSee('$11.50')
        ->assertSee('Iced latte')
        ->call('setPeriod', '7d')
        ->assertSet('period', '7d')
        ->call('setPeriod', 'bogus')
        ->assertSet('period', 'today')
        ->set('date', '2999-01-01')
        ->assertSet('date', $this->today)
        ->call('export')
        ->assertFileDownloaded("sales-daily-{$this->today}-to-{$this->today}.csv");

    $this->get('/office/sales/reports')->assertOk();
    $this->get('/office')->assertOk()->assertSee('$11.50');
});

it('sums the dashboard against the same weekday last week', function () {
    $summary = asTenant($this->world->tenant, fn () => new DashboardSummary($this->world->tenant, 'today', $this->today));

    expect($summary->compareFrom)->toBe(now()->setTimezone('Asia/Phnom_Penh')->subWeek()->toDateString())
        ->and($summary->isSingleDay())->toBeTrue();

    expect(asTenant($this->world->tenant, fn () => $summary->kpis()))->toMatchArray([
        'net' => 1150,
        'net_before' => 0,
        'orders' => 3,
        'refunds' => 100,
        'refunds_count' => 1,
        'voids' => 1,
    ]);

    // $7.00 + $3.50 cash paid in dollars, $2.00 card.
    expect(asTenant($this->world->tenant, fn () => $summary->payments()))->toBe([
        ['key' => 'khqr', 'amount' => 0, 'share' => 0],
        ['key' => 'cash_usd', 'amount' => 1050, 'share' => 84],
        ['key' => 'cash_khr', 'amount' => 0, 'share' => 0],
        ['key' => 'card', 'amount' => 200, 'share' => 16],
    ]);

    $items = asTenant($this->world->tenant, fn () => $summary->topItems());
    expect($items[0])->toMatchArray(['name_en' => 'Iced latte', 'qty' => 3, 'sales' => 1050, 'change' => null]);

    $sources = collect(asTenant($this->world->tenant, fn () => $summary->bySource()))->keyBy('key');
    expect($sources['pos'])->toMatchArray(['orders' => 3, 'amount' => 1150, 'share' => 100])
        ->and($sources['qr'])->toMatchArray(['orders' => 0, 'amount' => 0]);

    // Sales land in the 12:00 bar (shop time).
    $noon = collect(asTenant($this->world->tenant, fn () => $summary->trend()))->firstWhere('label', '12');
    expect($noon['now'])->toBe(1150);

    $branches = asTenant($this->world->tenant, fn () => $summary->branches());
    expect($branches)->toHaveCount(1)
        ->and($branches[0])->toMatchArray(['sales' => 1150, 'orders' => 3]);
});

it('raises low stock and offline devices on the dashboard', function () {
    asTenant($this->world->tenant, function () {
        StockLevel::query()->forceCreate([
            'branch_id' => $this->world->branch->id,
            'product_id' => $this->menu->croissant->id,
            'qty' => 2,
            'low_stock_threshold' => 5,
        ]);
        Device::query()->whereKey($this->world->device->id)->update(['last_seen_at' => now()->subHours(2)]);
    });

    $alerts = asTenant($this->world->tenant, fn () => (new DashboardSummary($this->world->tenant, 'today', $this->today))->alerts());

    expect($alerts['low_stock'])->toMatchArray(['name' => 'Croissant', 'qty' => 2, 'more' => 0])
        ->and($alerts['offline']['device'])->toBe($this->world->device->name)
        ->and($alerts['variance'])->toBeNull();
});

it('keeps the sidebar branch to the shop', function () {
    $other = world();

    asTenant($this->world->tenant, function () use ($other) {
        OfficeBranch::set($other->branch->id);
        expect(OfficeBranch::id())->toBeNull();

        OfficeBranch::set($this->world->branch->id);
        expect(OfficeBranch::id())->toBe($this->world->branch->id);
    });
});
