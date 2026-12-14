<?php

declare(strict_types=1);

use App\Filament\Office\Pages\Reports;
use App\Filament\Office\Widgets\TodayStats;
use App\Filament\Office\Widgets\WeekSalesChart;
use App\Models\User;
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
        ['business_date' => $this->today, 'orders' => 3, 'gross_usd_cents' => 1250, 'refunds_usd_cents' => 100, 'net_usd_cents' => 1150],
    ]);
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

it('shows the reports page and dashboard widgets to the office', function () {
    $owner = User::factory()->forTenant($this->world->tenant)->create();
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($owner);
    tenancy()->set($this->world->tenant->id);

    Livewire::test(Reports::class)
        ->assertOk()
        ->assertSee('$11.50')
        ->assertSee('Iced latte')
        ->set('filters.from', '2000-01-01')
        ->set('filters.to', '2000-01-02')
        ->assertSee(__('reports.empty'))
        ->callAction('export_payments')
        ->assertFileDownloaded('sales-payments-2000-01-01-to-2000-01-02.csv');

    Livewire::test(TodayStats::class)->assertOk()->assertSee('$11.50');
    Livewire::test(WeekSalesChart::class)->assertOk();

    $this->get('/office/reports')->assertOk();
    $this->get('/office')->assertOk();
});
