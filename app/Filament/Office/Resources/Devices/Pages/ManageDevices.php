<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Devices\Pages;

use App\Filament\Office\Resources\Devices\DeviceResource;
use App\Models\User;
use App\Services\Billing\PlanLimits;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageDevices extends ManageRecords
{
    protected static string $resource = DeviceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->before(function (CreateAction $action): void {
                $user = auth()->user();

                if ($user instanceof User && $user->tenant !== null && ! PlanLimits::canAddDevice($user->tenant)) {
                    Notification::make()->danger()
                        ->title(__('errors.plan_limit_reached', ['what' => __('billing.devices')]))
                        ->send();
                    $action->halt();
                }
            }),
        ];
    }
}
