<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Products\RelationManagers;

use App\Filament\Support\Fields;
use App\Models\Branch;
use App\Models\BranchProduct;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * Per-branch availability, sold-out flag and price override. No row = sold at the normal price.
 */
class BranchSettingsRelationManager extends RelationManager
{
    protected static string $relationship = 'branchSettings';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('office.resources.branch_setting.plural');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('branch_id')->label(Fields::label('branch'))
                ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all())
                ->required()
                ->unique(table: 'branch_product', column: 'branch_id', ignoreRecord: true, modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('product_id', $this->getOwnerRecord()->getKey())),
            Toggle::make('available')->label(Fields::label('available'))->default(true),
            Toggle::make('sold_out')->label(Fields::label('sold_out')),
            Fields::usd('price_usd_cents_override', required: false),
            Fields::khr('price_khr_override'),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('office.resources.branch_setting.singular'))
            ->columns([
                TextColumn::make('branch.name')->label(Fields::label('branch')),
                IconColumn::make('available')->label(Fields::label('available'))->boolean(),
                IconColumn::make('sold_out')->label(Fields::label('sold_out'))->boolean(),
                Fields::usdColumn('price_usd_cents_override'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->recordTitle(fn (BranchProduct $record): string => $record->branch->name);
    }
}
