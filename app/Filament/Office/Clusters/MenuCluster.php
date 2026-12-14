<?php

declare(strict_types=1);

namespace App\Filament\Office\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/** Back office section "Products & menu": its pages show as tabs. */
class MenuCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'menu';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function getNavigationLabel(): string
    {
        return __('office.nav.menu');
    }

    public static function getClusterBreadcrumb(): ?string
    {
        return __('office.nav.menu');
    }
}
