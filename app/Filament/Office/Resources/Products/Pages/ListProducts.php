<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Products\Pages;

use App\Filament\Office\Resources\Products\ProductResource;
use App\Filament\Support\MenuSectionHeading;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

/** BO-Products: the section's title and note, then the item list. */
class ListProducts extends ListRecords
{
    use MenuSectionHeading;

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')->label(__('import.open'))->icon(Heroicon::OutlinedArrowUpTray)->color('gray')
                ->url(ProductResource::getUrl('import')),
            CreateAction::make()->label(__('products.add'))->icon(Heroicon::Plus),
        ];
    }
}
