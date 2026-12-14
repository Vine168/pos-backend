<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\StockMovements\Pages;

use App\Filament\Office\Resources\StockMovements\StockMovementResource;
use Filament\Resources\Pages\ListRecords;

class ListStockMovements extends ListRecords
{
    protected static string $resource = StockMovementResource::class;
}
