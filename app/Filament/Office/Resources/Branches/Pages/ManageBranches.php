<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Branches\Pages;

use App\Filament\Office\Resources\Branches\BranchResource;
use App\Models\User;
use App\Services\Billing\PlanLimits;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageBranches extends ManageRecords
{
    protected static string $resource = BranchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->before(function (CreateAction $action): void {
                $user = auth()->user();

                if ($user instanceof User && $user->tenant !== null && ! PlanLimits::canAddBranch($user->tenant)) {
                    Notification::make()->danger()
                        ->title(__('errors.plan_limit_reached', ['what' => __('billing.branches')]))
                        ->send();
                    $action->halt();
                }
            }),
        ];
    }
}
