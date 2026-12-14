<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Shifts\Pages;

use App\Filament\Office\Resources\Shifts\ShiftResource;
use Filament\Resources\Pages\ListRecords;

class ListShifts extends ListRecords
{
    protected static string $resource = ShiftResource::class;
}
