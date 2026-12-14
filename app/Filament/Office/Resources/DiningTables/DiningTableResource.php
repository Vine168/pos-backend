<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\DiningTables;

use App\Enums\Module;
use App\Filament\Office\Resources\DiningTables\Pages\ManageDiningTables;
use App\Filament\Support\Fields;
use App\Filament\Support\RequiresModule;
use App\Filament\Support\TranslatedLabels;
use App\Models\Branch;
use App\Models\DiningTable;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DiningTableResource extends Resource
{
    use RequiresModule;
    use TranslatedLabels;

    protected static ?string $model = DiningTable::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?int $navigationSort = 41;

    protected static function labelKey(): string
    {
        return 'dining_table';
    }

    protected static function navigationGroupKey(): string
    {
        return 'branches';
    }

    protected static function requiredModule(): Module
    {
        return Module::Restaurant;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('branch_id')->label(Fields::label('branch'))
                ->options(fn () => Branch::query()->orderBy('name')->pluck('name', 'id'))
                ->required(),
            TextInput::make('name')->label(Fields::label('name'))->required()->maxLength(64),
            TextInput::make('floor')->label(Fields::label('floor'))->maxLength(64),
            TextInput::make('seats')->label(Fields::label('seats'))->integer()->minValue(1)->maxValue(100),
            TextInput::make('sort')->label(Fields::label('sort'))->integer()->default(0),
            Toggle::make('active')->label(Fields::label('active'))->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('branch'))
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label(Fields::label('name'))->searchable(),
                TextColumn::make('branch.name')->label(Fields::label('branch')),
                TextColumn::make('floor')->label(Fields::label('floor'))->placeholder('—'),
                TextColumn::make('seats')->label(Fields::label('seats'))->placeholder('—'),
                IconColumn::make('active')->label(Fields::label('active'))->boolean(),
            ])
            ->filters([SelectFilter::make('branch_id')->label(Fields::label('branch'))->relationship('branch', 'name')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDiningTables::route('/')];
    }
}
