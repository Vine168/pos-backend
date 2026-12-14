<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\ModifierGroups\Pages;

use App\Filament\Office\Resources\ModifierGroups\ModifierGroupResource;
use App\Filament\Support\StructureSectionHeading;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditModifierGroup extends EditRecord
{
    use StructureSectionHeading;

    protected static string $resource = ModifierGroupResource::class;

    public static bool $formActionsAreSticky = true;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ModifierGroupResource::applyPick($data, (string) ($this->data['pick'] ?? 'one'));
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
