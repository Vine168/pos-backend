<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Illuminate\Contracts\Support\Htmlable;

/**
 * Lists in "Products & menu" share the section's title and sync note; the
 * tabs below say which list it is (BO-Products, BO-Menu-Structure).
 */
trait MenuSectionHeading
{
    public function getTitle(): string|Htmlable
    {
        return __('office.nav.menu');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('products.sync_note');
    }
}
