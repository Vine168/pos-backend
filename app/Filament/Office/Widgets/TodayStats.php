<?php

declare(strict_types=1);

namespace App\Filament\Office\Widgets;

use App\Models\Shift;
use App\Models\User;
use App\Services\Money\MoneyFormatter;
use App\Services\Reports\SalesReport;
use App\Services\Reports\ShopDay;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TodayStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isTenantUser();
    }

    /** @return list<Stat> */
    protected function getStats(): array
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->tenant === null) {
            return [];
        }

        $today = ShopDay::today($user->tenant);
        $summary = (new SalesReport($today, $today))->summary();

        return [
            Stat::make(__('reports.sales_today'), MoneyFormatter::usd($summary['net_usd_cents']))
                ->description($today)
                ->color('success'),
            Stat::make(__('reports.orders_today'), number_format($summary['orders'])),
            Stat::make(__('reports.average_today'), MoneyFormatter::usd($summary['average_usd_cents'])),
            Stat::make(__('reports.open_shifts'), (string) Shift::query()->whereNull('closed_at')->count()),
        ];
    }
}
