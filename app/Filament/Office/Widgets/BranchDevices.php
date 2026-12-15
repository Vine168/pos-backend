<?php

declare(strict_types=1);

namespace App\Filament\Office\Widgets;

use App\Actions\Devices\GeneratePairingCode;
use App\Actions\Devices\RevokeDevice;
use App\Enums\DeviceType;
use App\Filament\Support\Fields;
use App\Filament\Support\OfficeBranch;
use App\Models\Branch;
use App\Models\Device;
use App\Models\User;
use App\Services\Billing\PlanLimits;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** BO-Branches: the shop's devices, with pairing and removing. */
class BranchDevices extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Device::query()
                ->with('branch:id,name')
                ->whereNull('revoked_at')
                ->when(OfficeBranch::id() !== null, fn (Builder $q) => $q->where('branch_id', OfficeBranch::id()))
                ->orderBy('branch_id')->orderBy('name'))
            ->heading(fn (): string => $this->heading())
            ->paginated(false)
            ->emptyStateHeading(__('branches.device.empty'))
            ->emptyStateDescription(__('branches.device.empty_body'))
            ->headerActions([$this->addAction()])
            ->columns([
                TextColumn::make('name')->label(Fields::label('name'))->weight('semibold'),
                TextColumn::make('branch.name')->label(Fields::label('branch')),
                TextColumn::make('type')->label(__('branches.device.used_as')),
                TextColumn::make('hardware')->label(__('branches.device.hardware'))
                    ->state(fn (Device $record): string => $record->hardware() ?? '—'),
                TextColumn::make('last_seen_at')->label(__('branches.device.last_sync'))
                    ->state(fn (Device $record): string => $record->isPaired() && $record->last_seen_at !== null
                        ? $record->last_seen_at->diffForHumans()
                        : __('branches.device.not_set_up'))
                    ->color(fn (Device $record): ?string => $record->isPaired() ? null : 'gray'),
                TextColumn::make('status')->label(Fields::label('status'))->badge()
                    ->state(fn (Device $record): string => match (true) {
                        $record->isOnline() => __('branches.device.online'),
                        $record->isPaired() => __('branches.device.offline'),
                        default => __('branches.device.unpaired'),
                    })
                    ->color(fn (Device $record): string => match (true) {
                        $record->isOnline() => 'success',
                        $record->isPaired() => 'warning',
                        default => 'gray',
                    })
                    ->icon(fn (Device $record): Heroicon => match (true) {
                        $record->isOnline() => Heroicon::Check,
                        $record->isPaired() => Heroicon::OutlinedSignalSlash,
                        default => Heroicon::OutlinedLink,
                    }),
            ])
            ->recordActions([
                $this->pairAction(),
                ActionGroup::make([
                    EditAction::make()->schema($this->fields()),
                    $this->revokeAction(),
                ])->label(__('branches.device.more'))->icon(Heroicon::EllipsisHorizontal)->iconButton(),
            ]);
    }

    private function heading(): string
    {
        $user = auth()->user();
        $usage = $user instanceof User && $user->tenant !== null ? PlanLimits::usage($user->tenant)['devices'] : ['used' => 0, 'max' => null];

        return $usage['max'] === null
            ? __('branches.device.heading_unlimited', ['used' => $usage['used']])
            : __('branches.device.heading', ['used' => $usage['used'], 'max' => $usage['max']]);
    }

    /** @return list<\Filament\Schemas\Components\Component|\Filament\Forms\Components\Field> */
    private function fields(): array
    {
        return [
            TextInput::make('name')->label(Fields::label('name'))->required()->maxLength(255),
            Select::make('branch_id')->label(Fields::label('branch'))
                ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all())
                ->default(fn (): ?int => OfficeBranch::id() ?? (Branch::query()->count() === 1 ? Branch::query()->value('id') : null))
                ->required(),
            Select::make('type')->label(__('branches.device.used_as'))->options(DeviceType::class)->default(DeviceType::Pos)->required(),
        ];
    }

    private function addAction(): CreateAction
    {
        return CreateAction::make('addDevice')
            ->model(Device::class)
            ->label(__('branches.device.add'))
            ->icon(Heroicon::Plus)
            ->color('gray')
            ->schema($this->fields())
            ->before(function (CreateAction $action): void {
                $user = auth()->user();

                if ($user instanceof User && $user->tenant !== null && ! PlanLimits::canAddDevice($user->tenant)) {
                    Notification::make()->danger()
                        ->title(__('errors.plan_limit_reached', ['what' => __('billing.devices')]))
                        ->send();
                    $action->halt();
                }
            })
            ->successNotification(null)
            ->after(fn (Device $record) => $this->showCode($record));
    }

    private function pairAction(): Action
    {
        return Action::make('pairingCode')
            ->label(__('office.devices.pair'))
            ->icon(Heroicon::OutlinedQrCode)
            ->link()
            ->requiresConfirmation(fn (Device $record): bool => $record->isPaired())
            ->action(fn (Device $record) => $this->showCode($record));
    }

    private function showCode(Device $device): void
    {
        $code = app(GeneratePairingCode::class)->handle($device);

        Notification::make()
            ->title(__('office.devices.pair_title', ['name' => $device->name]))
            ->body(__('office.devices.pair_body', ['code' => $code, 'minutes' => config('pos.pairing_code_ttl_minutes')]))
            ->success()
            ->persistent()
            ->send();
    }

    private function revokeAction(): Action
    {
        return Action::make('revoke')
            ->label(__('office.devices.revoke'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(__('office.devices.revoke_body'))
            ->action(function (Device $record): void {
                $user = auth()->user();
                app(RevokeDevice::class)->handle($record, $user instanceof User ? $user : null);

                Notification::make()->title(__('office.devices.revoked'))->success()->send();
            });
    }
}
