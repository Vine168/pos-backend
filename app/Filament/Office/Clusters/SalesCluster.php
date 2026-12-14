<?php

declare(strict_types=1);

namespace App\Filament\Office\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/** Back office section "Sales & reports": its pages show as tabs. */
class SalesCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'sales';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function getNavigationLabel(): string
    {
        return __('office.nav.sales');
    }

    public static function getClusterBreadcrumb(): ?string
    {
        return __('office.nav.sales');
    }
}
