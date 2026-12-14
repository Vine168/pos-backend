<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\StockLevels;

use App\Enums\Module;
use App\Enums\StockMovementType;
use App\Filament\Office\Resources\StockLevels\Pages\ManageStockLevels;
use App\Filament\Support\Fields;
use App\Filament\Support\RequiresModule;
use App\Filament\Support\TranslatedLabels;
use App\Models\StockLevel;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockLevelResource extends Resource
{
    use RequiresModule;
    use TranslatedLabels;

    protected static ?string $model = StockLevel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 60;

    protected static function labelKey(): string
    {
        return 'stock_level';
    }

    protected static function navigationGroupKey(): string
    {
        return 'stock';
    }

    protected static function requiredModule(): Module
    {
        return Module::Retail;
    }

    public static function getNavigationBadge(): ?string
    {
        $low = StockLevel::query()->low()->count();

        return $low > 0 ? (string) $low : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    /** Only the low-stock threshold is edited directly; quantities change through movements. */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('low_stock_threshold')->label(__('office.stock.threshold'))
                ->helperText(__('office.stock.threshold_help'))
                ->integer()->minValue(0)->maxValue(100_000),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'product', 'variant']))
            ->defaultSort('qty')
            ->columns([
                TextColumn::make('product')->label(__('office.stock.product'))
                    ->state(fn (StockLevel $record): string => trim($record->product->translate('name').' '.($record->variant?->translate('name') ?? '')))
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('product', fn ($q) => $q
                        ->whereRaw("name->>'en' ilike ?", ['%'.$search.'%'])
                        ->orWhereRaw("name->>'km' ilike ?", ['%'.$search.'%'])
                        ->orWhere('sku', 'ilike', '%'.$search.'%')
                        ->orWhere('barcode', $search))),
                TextColumn::make('branch.name')->label(Fields::label('branch')),
                TextColumn::make('qty')->label(__('office.stock.in_stock'))->sortable()->badge()
                    ->color(fn (StockLevel $record): string => match (true) {
                        $record->qty < 0 => 'danger',
                        $record->isLow() => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('low_stock_threshold')->label(__('office.stock.threshold'))->placeholder('—'),
                TextColumn::make('updated_at')->label(__('office.stock.updated'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label(Fields::label('branch'))->relationship('branch', 'name'),
                Filter::make('low')->label(__('office.stock.low_only'))
                    ->query(fn (Builder $query) => $query->whereNotNull('low_stock_threshold')->whereColumn('qty', '<=', 'low_stock_threshold')),
            ])
            ->recordActions([
                StockActions::forLevel(StockMovementType::Receive),
                StockActions::forLevel(StockMovementType::Count),
                StockActions::forLevel(StockMovementType::Adjust),
                EditAction::make()->label(__('office.stock.threshold')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageStockLevels::route('/')];
    }
}
