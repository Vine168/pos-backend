<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\ModifierGroups;

use App\Filament\Office\Resources\ModifierGroups\Pages\CreateModifierGroup;
use App\Filament\Office\Resources\ModifierGroups\Pages\EditModifierGroup;
use App\Filament\Office\Resources\ModifierGroups\Pages\ListModifierGroups;
use App\Filament\Office\Resources\ModifierGroups\RelationManagers\ModifiersRelationManager;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\ModifierGroup;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ModifierGroupResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = ModifierGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?int $navigationSort = 3;

    /** The count shows on the section tab (BO-Products). */
    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::query()->count();
    }

    protected static function labelKey(): string
    {
        return 'modifier_group';
    }

    protected static function navigationGroupKey(): string
    {
        return 'menu';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Fields::translatable('name'),
            TextInput::make('min_select')->label(Fields::label('min_select'))->integer()->minValue(0)->default(0)->required(),
            TextInput::make('max_select')->label(Fields::label('max_select'))->integer()->minValue(1)->default(1)->required()
                ->gte('min_select'),
            Toggle::make('required')->label(Fields::label('required')),
            TextInput::make('sort')->label(Fields::label('sort'))->integer()->default(0),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                Fields::nameColumn(),
                TextColumn::make('modifiers_count')->counts('modifiers')->label(__('office.resources.modifier.plural')),
                TextColumn::make('min_select')->label(Fields::label('min_select')),
                TextColumn::make('max_select')->label(Fields::label('max_select')),
                IconColumn::make('required')->label(Fields::label('required'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getRelations(): array
    {
        return [ModifiersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListModifierGroups::route('/'),
            'create' => CreateModifierGroup::route('/create'),
            'edit' => EditModifierGroup::route('/{record}/edit'),
        ];
    }
}
