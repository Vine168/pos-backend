<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\TelegramSettings;

use App\Filament\Office\Resources\TelegramSettings\Pages\ManageTelegramSettings;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Branch;
use App\Models\TelegramSetting;
use App\Models\User;
use App\Services\Telegram\TelegramClient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use RuntimeException;

/**
 * Per-branch Telegram chat for the end-of-day sales summary.
 */
class TelegramSettingResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = TelegramSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?int $navigationSort = 48;

    protected static function labelKey(): string
    {
        return 'telegram_setting';
    }

    protected static function navigationGroupKey(): string
    {
        return 'settings';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isOwner();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('branch_id')->label(Fields::label('branch'))
                ->options(fn () => Branch::query()->orderBy('name')->pluck('name', 'id'))
                ->required()
                ->unique(ignoreRecord: true),
            TextInput::make('chat_id')->label(Fields::label('chat_id'))
                ->helperText(__('office.telegram.chat_id_hint'))
                ->required()->maxLength(64)->regex('/^(-?\d+|@[A-Za-z0-9_]{5,})$/'),
            TimePicker::make('daily_summary_time')->label(Fields::label('daily_summary_time'))->seconds(false)->required()->default('22:00'),
            Toggle::make('enabled')->label(Fields::label('enabled'))->default(true),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('branch'))
            ->columns([
                TextColumn::make('branch.name')->label(Fields::label('branch')),
                TextColumn::make('chat_id')->label(Fields::label('chat_id')),
                TextColumn::make('daily_summary_time')->label(Fields::label('daily_summary_time'))
                    ->formatStateUsing(fn (string $state): string => substr($state, 0, 5)),
                IconColumn::make('enabled')->label(Fields::label('enabled'))->boolean(),
                TextColumn::make('last_summary_for')->label(Fields::label('last_summary_for'))->date('Y-m-d')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('test')
                    ->label(__('office.telegram.send_test'))
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->action(function (TelegramSetting $record, TelegramClient $telegram): void {
                        try {
                            $telegram->sendMessage($record->chat_id, e(__('telegram.test_message', [
                                'shop' => $record->branch->tenant->name,
                                'branch' => $record->branch->name,
                            ], $record->branch->tenant->locale)));

                            Notification::make()->success()->title(__('office.telegram.test_sent'))->send();
                        } catch (RuntimeException) {
                            Notification::make()->danger()->title(__('office.telegram.test_failed'))->send();
                        }
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTelegramSettings::route('/')];
    }
}
