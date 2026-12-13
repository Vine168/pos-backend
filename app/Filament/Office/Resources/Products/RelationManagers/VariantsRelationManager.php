<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Products\RelationManagers;

use App\Filament\Support\Fields;
use App\Models\ProductVariant;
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

class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('office.resources.variant.plural');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Fields::translatable('name'),
            Fields::usd('price_delta_usd_cents')->default('0.00'),
            Fields::khr('price_delta_khr'),
            TextInput::make('sku')->label(Fields::label('sku'))->maxLength(64),
            TextInput::make('barcode')->label(Fields::label('barcode'))->maxLength(64),
            TextInput::make('sort')->label(Fields::label('sort'))->integer()->default(0),
            Toggle::make('active')->label(Fields::label('active'))->default(true),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('office.resources.variant.singular'))
            ->columns([
                Fields::nameColumn(),
                Fields::usdColumn('price_delta_usd_cents'),
                IconColumn::make('active')->label(Fields::label('active'))->boolean(),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->recordTitle(fn (ProductVariant $record): string => (string) $record->translate('name'));
    }
}
