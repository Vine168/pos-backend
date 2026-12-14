<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\StockMovements;

use App\Enums\Module;
use App\Enums\StockMovementType;
use App\Filament\Office\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\Support\Fields;
use App\Filament\Support\RequiresModule;
use App\Filament\Support\TranslatedLabels;
use App\Models\StockMovement;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** The stock ledger, read-only. */
class StockMovementResource extends Resource
{
    use RequiresModule;
    use TranslatedLabels;

    protected static ?string $model = StockMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?int $navigationSort = 61;

    protected static function labelKey(): string
    {
        return 'stock_movement';
    }

    protected static function navigationGroupKey(): string
    {
        return 'stock';
    }

    protected static function requiredModule(): Module
    {
        return Module::Retail;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'product', 'variant', 'user', 'staff', 'order']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('office.stock.when'))->dateTime(timezone: 'Asia/Phnom_Penh')->sortable(),
                TextColumn::make('product')->label(__('office.stock.product'))
                    ->state(fn (StockMovement $record): string => trim($record->product->translate('name').' '.($record->variant?->translate('name') ?? ''))),
                TextColumn::make('branch.name')->label(Fields::label('branch')),
                TextColumn::make('type')->label(__('office.stock.type'))->badge(),
                TextColumn::make('qty_change')->label(__('office.stock.change'))
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? '+'.$state : (string) $state)
                    ->color(fn (int $state): string => $state < 0 ? 'danger' : 'success'),
                TextColumn::make('qty_after')->label(__('office.stock.after')),
                Fields::usdColumn('unit_cost_usd_cents')->label(__('office.stock.unit_cost'))->placeholder('—'),
                TextColumn::make('by')->label(__('office.stock.by'))
                    ->state(fn (StockMovement $record): ?string => $record->user->name ?? $record->staff->name ?? null)
                    ->placeholder('—'),
                TextColumn::make('reference')->label(__('office.stock.reference'))
                    ->state(fn (StockMovement $record): ?string => $record->order?->displayNumber() ?? $record->note)
                    ->placeholder('—')->wrap(),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label(Fields::label('branch'))->relationship('branch', 'name'),
                SelectFilter::make('type')->label(__('office.stock.type'))->options(StockMovementType::class),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListStockMovements::route('/')];
    }
}
