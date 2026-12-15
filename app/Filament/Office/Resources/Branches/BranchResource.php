<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Branches;

use App\Filament\Office\Resources\Branches\Pages\ManageBranches;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Branch;
use BackedEnum;
use DateTimeZone;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BranchResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = Branch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 40;

    protected static function labelKey(): string
    {
        return 'branch';
    }

    protected static function navigationGroupKey(): string
    {
        return 'branches';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::fields())->columns(2);
    }

    /** @return list<\Filament\Forms\Components\Field> */
    public static function fields(): array
    {
        return [
            TextInput::make('name')->label(Fields::label('name'))->required()->maxLength(255),
            TextInput::make('phone')->label(Fields::label('phone'))->tel()->maxLength(32),
            TextInput::make('address')->label(Fields::label('address'))->maxLength(255)->columnSpanFull(),
            TimePicker::make('business_day_cutoff')->label(Fields::label('business_day_cutoff'))->seconds(false)->default('04:00')->required(),
            Select::make('timezone')->label(Fields::label('timezone'))
                ->options(fn (): array => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()))
                ->searchable()
                ->placeholder('Asia/Phnom_Penh'),
            Textarea::make('receipt_header')->label(Fields::label('receipt_header'))->rows(2),
            Textarea::make('receipt_footer')->label(Fields::label('receipt_footer'))->rows(2),
            Toggle::make('active')->label(Fields::label('active'))->default(true),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(Fields::label('name'))->searchable(),
                TextColumn::make('phone')->label(Fields::label('phone')),
                TextColumn::make('business_day_cutoff')->label(Fields::label('business_day_cutoff'))->formatStateUsing(fn (?string $state): string => substr((string) $state, 0, 5)),
                IconColumn::make('active')->label(Fields::label('active'))->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBranches::route('/')];
    }
}
