<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\StockLevels\Pages;

use App\Enums\StockMovementType;
use App\Filament\Office\Resources\StockLevels\StockActions;
use App\Filament\Office\Resources\StockLevels\StockLevelResource;
use Filament\Resources\Pages\ManageRecords;

class ManageStockLevels extends ManageRecords
{
    protected static string $resource = StockLevelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            StockActions::change(StockMovementType::Receive),
            StockActions::change(StockMovementType::Return)->color('gray'),
            StockActions::change(StockMovementType::Adjust)->color('gray'),
        ];
    }
}
