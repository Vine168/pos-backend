<?php

declare(strict_types=1);

namespace App\Filament\Support;

/**
 * Resource labels and navigation group from lang/{locale}/office.php.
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

    public static function getNavigationGroup(): ?string
    {
        return __('office.nav.'.static::navigationGroupKey());
    }
}
