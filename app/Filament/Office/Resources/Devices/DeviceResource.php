<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Devices;

use App\Actions\Devices\GeneratePairingCode;
use App\Actions\Devices\RevokeDevice;
use App\Enums\DeviceType;
use App\Filament\Office\Resources\Devices\Pages\ManageDevices;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Branch;
use App\Models\Device;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DeviceResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = Device::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDeviceTablet;

    protected static ?int $navigationSort = 42;

    protected static function labelKey(): string
    {
        return 'device';
    }

    protected static function navigationGroupKey(): string
    {
        return 'branches';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(Fields::label('name'))->required()->maxLength(255),
            Select::make('branch_id')->label(Fields::label('branch'))
                ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all())
                ->required(),
            Select::make('type')->label(Fields::label('type'))->options(DeviceType::class)->default(DeviceType::Pos)->required(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(Fields::label('name'))->searchable(),
                TextColumn::make('branch.name')->label(Fields::label('branch')),
                TextColumn::make('type')->label(Fields::label('type'))->badge(),
                TextColumn::make('state')->label(Fields::label('status'))->badge()
                    ->state(fn (Device $record): string => match (true) {
                        $record->isRevoked() => __('office.devices.state_revoked'),
                        $record->paired_at !== null => __('office.devices.state_paired'),
                        default => __('office.devices.state_unpaired'),
                    })
                    ->color(fn (Device $record): string => match (true) {
                        $record->isRevoked() => 'gray',
                        $record->paired_at !== null => 'success',
                        default => 'warning',
                    }),
                TextColumn::make('last_seen_at')->label(Fields::label('last_seen_at'))->since()->placeholder('—'),
            ])
            ->recordActions([
                Action::make('pairingCode')
                    ->label(__('office.devices.pair'))
                    ->icon(Heroicon::OutlinedQrCode)
                    ->requiresConfirmation(fn (Device $record): bool => $record->isPaired())
                    ->action(function (Device $record): void {
                        $code = app(GeneratePairingCode::class)->handle($record);

                        Notification::make()
                            ->title(__('office.devices.pair_title', ['name' => $record->name]))
                            ->body(__('office.devices.pair_body', ['code' => $code, 'minutes' => config('pos.pairing_code_ttl_minutes')]))
                            ->success()
                            ->persistent()
                            ->send();
                    }),
                EditAction::make(),
                Action::make('revoke')
                    ->label(__('office.devices.revoke'))
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('office.devices.revoke_body'))
                    ->visible(fn (Device $record): bool => ! $record->isRevoked())
                    ->action(function (Device $record): void {
                        $user = auth()->user();
                        app(RevokeDevice::class)->handle($record, $user instanceof User ? $user : null);

                        Notification::make()->title(__('office.devices.revoked'))->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDevices::route('/')];
    }
}
