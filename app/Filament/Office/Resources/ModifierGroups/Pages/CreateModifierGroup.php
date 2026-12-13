<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\ModifierGroups\Pages;

use App\Filament\Office\Resources\ModifierGroups\ModifierGroupResource;
use Filament\Resources\Pages\CreateRecord;

class CreateModifierGroup extends CreateRecord
{
    protected static string $resource = ModifierGroupResource::class;
}
