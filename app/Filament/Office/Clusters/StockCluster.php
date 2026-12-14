<?php

declare(strict_types=1);

namespace App\Filament\Office\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/** Back office section "Inventory": its pages show as tabs. */
class StockCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'stock';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function getNavigationLabel(): string
    {
        return __('office.nav.stock');
    }

    public static function getClusterBreadcrumb(): ?string
    {
        return __('office.nav.stock');
    }
}
