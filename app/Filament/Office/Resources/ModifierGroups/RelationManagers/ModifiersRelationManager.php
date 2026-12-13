<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\ModifierGroups\RelationManagers;

use App\Filament\Support\Fields;
use App\Models\Modifier;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ModifiersRelationManager extends RelationManager
{
    protected static string $relationship = 'modifiers';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('office.resources.modifier.plural');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Fields::translatable('name'),
            Fields::usd('price_usd_cents')->default('0.00'),
            Fields::khr('price_khr'),
            TextInput::make('sort')->label(Fields::label('sort'))->integer()->default(0),
            Toggle::make('active')->label(Fields::label('active'))->default(true),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('office.resources.modifier.singular'))
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                Fields::nameColumn(),
                Fields::usdColumn('price_usd_cents'),
                IconColumn::make('active')->label(Fields::label('active'))->boolean(),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->recordTitle(fn (Modifier $record): string => (string) $record->translate('name'));
    }
}
