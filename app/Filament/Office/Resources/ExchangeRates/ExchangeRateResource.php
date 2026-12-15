<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\ExchangeRates;

use App\Filament\Office\Resources\ExchangeRates\Pages\ManageExchangeRates;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\ExchangeRate;
use BackedEnum;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Rates are history: a change is a new row, never an edit, so past orders and
 * reports keep the rate they were made with.
 */
class ExchangeRateResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = ExchangeRate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static ?int $navigationSort = 43;

    /** Reached from Settings › Currency & rate ("History"). */
    protected static bool $shouldRegisterNavigation = false;

    protected static function labelKey(): string
    {
        return 'exchange_rate';
    }

    protected static function navigationGroupKey(): string
    {
        return 'settings';
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('usd_to_khr')->label(Fields::label('usd_to_khr'))
                ->prefix('$1 = ៛')->integer()->minValue(1000)->maxValue(10000)->required()
                ->default(fn (): int => ExchangeRate::current()->usd_to_khr ?? (int) config('pos.default_usd_to_khr')),
            DateTimePicker::make('effective_from')->label(Fields::label('effective_from'))
                ->default(now())->seconds(false)->required()
                ->timezone(config('app.display_timezone')),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('effective_from', 'desc')
            ->columns([
                TextColumn::make('usd_to_khr')->label(Fields::label('usd_to_khr'))
                    ->formatStateUsing(fn (int $state): string => '$1 = ៛'.number_format($state)),
                TextColumn::make('effective_from')->label(Fields::label('effective_from'))
                    ->dateTime('Y-m-d H:i', config('app.display_timezone'))->sortable(),
                TextColumn::make('creator.name')->label(Fields::label('created_by'))->placeholder('—'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageExchangeRates::route('/')];
    }
}
