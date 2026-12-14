<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Categories\Pages;

use App\Filament\Office\Resources\Categories\CategoryResource;
use App\Filament\Support\StructureSectionHeading;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCategories extends ManageRecords
{
    use StructureSectionHeading;

    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
