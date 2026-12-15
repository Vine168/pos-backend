<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\StockItems;

use App\Enums\StockUnit;
use App\Filament\Office\Pages\StockAdjustments;
use App\Filament\Office\Resources\StockItems\Pages\ListStockItems;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Services\Money\MoneyFormatter;
use App\Services\Stock\InventoryStats;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * BO-Inventory "Stock levels": every stock item with what the branch has, when
 * to reorder, how long it lasts and from whom it comes.
 */
class StockItemResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = StockItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'items';

    protected static function labelKey(): string
    {
        return 'stock_item';
    }

    protected static function navigationGroupKey(): string
    {
        return 'stock';
    }

    public static function form(Schema $schema): Schema
    {
        $unit = fn (Get $get): StockUnit => StockUnit::tryFrom((string) $get('unit')) ?? StockUnit::Pcs;

        return $schema->components([
            Fields::translatable('name'),
            Grid::make(3)->schema([
                Select::make('unit')->label(__('inventory.unit'))
                    ->options(collect(StockUnit::cases())->mapWithKeys(fn (StockUnit $u): array => [$u->value => $u->label()])->all())
                    ->default(StockUnit::Pcs->value)->required()->live()
                    ->disabledOn('edit')
                    ->helperText(fn (string $operation): ?string => $operation === 'edit' ? __('inventory.unit_fixed') : null),
                TextInput::make('unit_cost_usd_cents')->label(fn (Get $get): string => __('inventory.cost_per', ['unit' => $unit($get)->displayUnit()]))
                    ->prefix('$')->numeric()->minValue(0)->step(0.01)
                    ->formatStateUsing(fn (?int $state): ?string => $state === null ? null : number_format($state / 100, 2, '.', ''))
                    ->dehydrateStateUsing(fn (mixed $state): ?int => blank($state) ? null : (int) round((float) $state * 100)),
                TextInput::make('reorder_point')->label(__('inventory.reorder_at'))
                    ->numeric()->minValue(0)
                    ->suffix(fn (Get $get): string => $unit($get)->displayUnit())
                    ->formatStateUsing(fn (?int $state, ?StockItem $record): ?string => $state === null ? null : (string) ($state / ($record->unit ?? StockUnit::Pcs)->factor()))
                    ->dehydrateStateUsing(fn (mixed $state, Get $get): ?int => blank($state) ? null : $unit($get)->toBase($state)),
            ]),
            Grid::make(2)->schema([
                Select::make('supplier_id')->label(__('inventory.supplier'))
                    ->options(fn (): array => Supplier::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->createOptionForm([TextInput::make('name')->label(__('inventory.supplier_name'))->required()->maxLength(255)])
                    ->createOptionUsing(fn (array $data): int => Supplier::query()->create($data)->id),
                Toggle::make('made_in_house')->label(__('inventory.made_in_house'))->inline(false),
            ]),
            Toggle::make('active')->label(Fields::label('active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query, ListStockItems $livewire): Builder => $query
                ->leftJoin('stock_item_levels as level', fn ($join) => $join
                    ->on('level.stock_item_id', '=', 'stock_items.id')
                    ->where('level.branch_id', '=', $livewire->branchId()))
                ->select('stock_items.*')
                ->selectRaw('coalesce(level.qty, 0) as on_hand, coalesce(level.reorder_point, stock_items.reorder_point) as reorder_at, level.expires_on as level_expires_on')
                ->with('supplier'))
            ->defaultSort('sort')
            ->searchPlaceholder(__('inventory.search'))
            // BO-States "No search results": offer to add what was searched for.
            ->emptyStateHeading(fn (ListStockItems $livewire): string => filled($livewire->getTableSearch())
                ? __('inventory.no_match', ['name' => $livewire->getTableSearch()])
                : __('inventory.empty'))
            ->emptyStateDescription(__('inventory.no_match_help'))
            ->emptyStateActions([
                CreateAction::make('addSearched')
                    ->label(fn (ListStockItems $livewire): string => filled($livewire->getTableSearch())
                        ? __('inventory.add_named', ['name' => $livewire->getTableSearch()])
                        : __('inventory.add_item'))
                    ->fillForm(fn (ListStockItems $livewire): array => ['name' => ['en' => (string) $livewire->getTableSearch()]]),
                Action::make('clearSearch')->label(__('inventory.clear_search'))->color('gray')
                    ->visible(fn (ListStockItems $livewire): bool => filled($livewire->getTableSearch()))
                    ->action(fn (ListStockItems $livewire) => $livewire->resetTableSearch()),
            ])
            ->columns([
                TextColumn::make('name')->label(__('products.item'))
                    ->state(fn (StockItem $record): string => (string) $record->translate('name', 'en'))
                    ->description(fn (StockItem $record): ?string => ($km = $record->translate('name', 'km')) !== $record->translate('name', 'en') ? $km : null)
                    ->weight('semibold')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q
                        ->whereRaw("stock_items.name->>'en' ilike ?", ['%'.$search.'%'])
                        ->orWhereRaw("stock_items.name->>'km' ilike ?", ['%'.$search.'%']))),
                TextColumn::make('on_hand')->label(__('inventory.on_hand'))
                    ->state(fn (StockItem $record): string => $record->format((int) $record->getAttribute('on_hand')))
                    ->weight('semibold')->alignEnd(),
                TextColumn::make('reorder_at')->label(__('inventory.reorder_at'))
                    ->state(fn (StockItem $record): string => $record->getAttribute('reorder_at') === null ? '—' : $record->format((int) $record->getAttribute('reorder_at')))
                    ->alignEnd()->color('gray'),
                TextColumn::make('lasts')->label(__('inventory.lasts'))
                    ->state(fn (StockItem $record, ListStockItems $livewire): string => self::lasts($livewire->stats(), $record))
                    ->alignEnd(),
                TextColumn::make('supplier.name')->label(__('inventory.supplier'))
                    ->state(fn (StockItem $record): string => $record->made_in_house ? __('inventory.made_in_house') : ($record->supplier->name ?? '—'))
                    ->color('gray'),
                TextColumn::make('status')->label(__('products.status'))
                    ->state(fn (StockItem $record): string => self::status($record))
                    ->formatStateUsing(fn (string $state, StockItem $record): string => self::statusLabel($state, $record))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'low' => 'danger',
                        'expiring' => 'warning',
                        'inactive' => 'gray',
                        default => 'success',
                    })
                    ->icon(fn (string $state): Heroicon => match ($state) {
                        'low' => Heroicon::OutlinedExclamationTriangle,
                        'expiring' => Heroicon::OutlinedClock,
                        'inactive' => Heroicon::XMark,
                        default => Heroicon::OutlinedCheckCircle,
                    }),
            ])
            ->filters([
                Filter::make('attention')->label(__('inventory.low_and_expiring'))->toggle()
                    ->query(fn (Builder $query): Builder => $query->where(fn (Builder $q) => $q
                        ->whereRaw('coalesce(level.qty, 0) <= coalesce(level.reorder_point, stock_items.reorder_point)')
                        ->orWhere(fn (Builder $e) => $e->whereNotNull('level.expires_on')
                            ->where('level.expires_on', '<=', CarbonImmutable::today()->addDays(InventoryStats::EXPIRY_DAYS)->toDateString())
                            ->where('level.qty', '>', 0)))),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordActions([
                Action::make('adjust')->label(__('inventory.adjust_action'))->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                    ->color('gray')
                    ->url(fn (StockItem $record, ListStockItems $livewire): string => StockAdjustments::getUrl(['item' => $record->id, 'branch' => $livewire->branchId()])),
                ActionGroup::make([
                    Action::make('expiry')->label(__('inventory.expiry'))->icon(Heroicon::OutlinedCalendar)
                        ->color('gray')
                        ->schema([DatePicker::make('expires_on')->label(__('inventory.expires_on'))->native(false)])
                        ->fillForm(fn (StockItem $record): array => ['expires_on' => $record->getAttribute('level_expires_on')])
                        ->action(fn (StockItem $record, array $data, ListStockItems $livewire) => $livewire->setExpiry($record, $data['expires_on'] ?? null)),
                    EditAction::make(),
                    DeleteAction::make(),
                ])->color('gray'),
            ]);
    }

    public static function status(StockItem $item): string
    {
        if (! $item->active) {
            return 'inactive';
        }

        $reorder = $item->getAttribute('reorder_at');
        $onHand = (int) $item->getAttribute('on_hand');

        if ($reorder !== null && $onHand <= (int) $reorder) {
            return 'low';
        }

        $expires = $item->getAttribute('level_expires_on');

        if ($expires !== null && $onHand > 0 && CarbonImmutable::parse($expires)->lessThanOrEqualTo(CarbonImmutable::today()->addDays(InventoryStats::EXPIRY_DAYS))) {
            return 'expiring';
        }

        return 'ok';
    }

    private static function statusLabel(string $state, StockItem $item): string
    {
        if ($state !== 'expiring') {
            return __('inventory.statuses.'.$state);
        }

        $date = CarbonImmutable::parse((string) $item->getAttribute('level_expires_on'));

        return $date->isToday() || $date->isPast()
            ? __('inventory.expires_today')
            : __('inventory.expires_on_day', ['day' => $date->translatedFormat('D')]);
    }

    private static function lasts(InventoryStats $stats, StockItem $item): string
    {
        $days = $stats->lastsDays((int) $item->getAttribute('on_hand'), $item->id);

        return match (true) {
            $days === null => '—',
            $days < 1 => __('inventory.lasts_under_day'),
            default => trans_choice('inventory.lasts_days', (int) round($days), ['n' => (int) round($days)]),
        };
    }

    /** "$1.85 / L" */
    public static function costLabel(StockItem $item): string
    {
        return $item->unit_cost_usd_cents === null ? '—' : MoneyFormatter::usd($item->unit_cost_usd_cents).' / '.$item->unit->displayUnit();
    }

    public static function getPages(): array
    {
        return ['index' => ListStockItems::route('/')];
    }
}
