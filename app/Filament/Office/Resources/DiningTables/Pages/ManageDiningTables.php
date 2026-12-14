<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\DiningTables\Pages;

use App\Filament\Office\Resources\DiningTables\DiningTableResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDiningTables extends ManageRecords
{
    protected static string $resource = DiningTableResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
