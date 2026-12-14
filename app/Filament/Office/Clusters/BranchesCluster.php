<?php

declare(strict_types=1);

namespace App\Filament\Office\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/** Back office section "Branches & devices": its pages show as tabs. */
class BranchesCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'branches';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function getNavigationLabel(): string
    {
        return __('office.nav.branches');
    }

    public static function getClusterBreadcrumb(): ?string
    {
        return __('office.nav.branches');
    }
}
