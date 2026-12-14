<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Filament\Office\Clusters\BranchesCluster;
use App\Filament\Office\Clusters\MenuCluster;
use App\Filament\Office\Clusters\SalesCluster;
use App\Filament\Office\Clusters\SettingsCluster;
use App\Filament\Office\Clusters\StockCluster;

/**
 * Resource labels from lang/{locale}/office.php, and the back office section
 * (cluster) the resource sits in. A key with no section ("staff") puts the
 * resource in the sidebar by itself.
 */
trait TranslatedLabels
{
    abstract protected static function labelKey(): string;

    abstract protected static function navigationGroupKey(): string;

    public static function getModelLabel(): string
    {
        return __('office.resources.'.static::labelKey().'.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('office.resources.'.static::labelKey().'.plural');
    }

    /** Sentence case as written in the lang file ("Stock levels", not "Stock Levels"). */
    public static function getNavigationLabel(): string
    {
        return static::getPluralModelLabel();
    }

    public static function getCluster(): ?string
    {
        return match (static::navigationGroupKey()) {
            'sales' => SalesCluster::class,
            'menu' => MenuCluster::class,
            'stock' => StockCluster::class,
            'branches' => BranchesCluster::class,
            'settings' => SettingsCluster::class,
            default => null,
        };
    }
}
