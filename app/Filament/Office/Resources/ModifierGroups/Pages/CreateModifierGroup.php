<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\ModifierGroups\Pages;

use App\Filament\Office\Resources\ModifierGroups\ModifierGroupResource;
use App\Filament\Support\StructureSectionHeading;
use App\Models\ModifierGroup;
use Filament\Resources\Pages\CreateRecord;

class CreateModifierGroup extends CreateRecord
{
    use StructureSectionHeading;

    protected static string $resource = ModifierGroupResource::class;

    protected static bool $canCreateAnother = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['sort'] = (int) ModifierGroup::query()->max('sort') + 1;

        return ModifierGroupResource::applyPick($data, (string) ($this->data['pick'] ?? 'one'));
    }
}
