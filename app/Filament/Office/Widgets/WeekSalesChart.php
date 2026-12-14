<?php

declare(strict_types=1);

namespace App\Filament\Office\Widgets;

use App\Models\User;
use App\Services\Money\Money;
use App\Services\Reports\SalesReport;
use App\Services\Reports\ShopDay;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

class WeekSalesChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isTenantUser();
    }

    public function getHeading(): string
    {
        return __('reports.last_7_days');
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /** @return array<string, mixed> */
    protected function getData(): array
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant === null) {
            return ['datasets' => [], 'labels' => []];
        }

        $to = CarbonImmutable::parse(ShopDay::today($user->tenant));
        $from = $to->subDays(6);
        $byDate = collect((new SalesReport($from->toDateString(), $to->toDateString()))->daily())->keyBy('business_date');

        $labels = [];
        $values = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $labels[] = $day->format('D d');
            // Dollars as a decimal string from integer cents (Chart.js parses numeric strings; no floats).
            $values[] = Money::centsToDecimalString((int) ($byDate->get($day->toDateString())['net_usd_cents'] ?? 0));
        }

        return [
            'datasets' => [['label' => __('reports.net'), 'data' => $values, 'backgroundColor' => '#2B45C7']],
            'labels' => $labels,
        ];
    }
}
