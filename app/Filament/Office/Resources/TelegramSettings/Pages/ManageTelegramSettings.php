<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\TelegramSettings\Pages;

use App\Filament\Office\Resources\TelegramSettings\TelegramSettingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTelegramSettings extends ManageRecords
{
    protected static string $resource = TelegramSettingResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
