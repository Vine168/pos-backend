<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Illuminate\Contracts\Support\Htmlable;

/** BO-Menu-Structure: categories and modifier groups share one title and note. */
trait StructureSectionHeading
{
    public function getTitle(): string|Htmlable
    {
        return __('products.structure.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('products.structure.sync_note');
    }
}
