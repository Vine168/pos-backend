<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\ModifierGroups\Pages;

use App\Filament\Office\Resources\ModifierGroups\ModifierGroupResource;
use App\Filament\Support\StructureSectionHeading;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListModifierGroups extends ListRecords
{
    use StructureSectionHeading;

    protected static string $resource = ModifierGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
