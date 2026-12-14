<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\PurchaseOrders\Pages;

use App\Actions\Inventory\PurchaseOrders;
use App\Enums\StockUnit;
use App\Filament\Office\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Support\InventorySection;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Money\Money;
use App\Services\Money\MoneyFormatter;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * New purchase order: pick the supplier and its low items fill in, topped up
 * to twice their reorder point; edit quantities and costs, then save a draft.
 */
class CreatePurchaseOrder extends CreateRecord
{
    use InventorySection;

    protected static string $resource = PurchaseOrderResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string|Htmlable
    {
        return __('inventory.po.new');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->branch()?->name;
    }

    protected function getHeaderActions(): array
    {
        return array_values(array_filter([$this->branchAction()]));
    }

    protected function fillForm(): void
    {
        $supplier = request()->integer('supplier');
        $this->form->fill($supplier > 0 && Supplier::query()->whereKey($supplier)->exists() ? self::suggested($this->branchId(), $supplier) : []);
    }

    /** @return array<string, mixed> */
    private static function suggested(int $branchId, int $supplierId): array
    {
        $supplier = Supplier::query()->find($supplierId);
        $lines = app(PurchaseOrders::class)->suggest($branchId, $supplierId);
        $items = StockItem::query()->whereKey(array_column($lines, 'stock_item_id'))->get()->keyBy('id');

        return [
            'supplier_id' => $supplierId,
            'expected_on' => $supplier?->lead_time_days !== null ? Carbon::today()->addDays($supplier->lead_time_days)->toDateString() : null,
            'lines' => array_map(fn (array $l): array => [
                'stock_item_id' => $l['stock_item_id'],
                'qty' => $items->get($l['stock_item_id'])?->unit->displayQty($l['qty']),
                'cost' => Money::centsToDecimalString($l['unit_cost_usd_cents']),
            ], $lines),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $unit = fn (Get $get): StockUnit => StockItem::query()->find($get('stock_item_id'))->unit ?? StockUnit::Pcs;

        return $schema->components([
            Section::make()->columnSpanFull()->schema([
                Grid::make(2)->schema([
                    Select::make('supplier_id')->label(__('inventory.supplier'))
                        ->options(PurchaseOrderResource::supplierOptions())
                        ->required()->searchable()->live()
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            if ($state === null) {
                                return;
                            }
                            $fill = self::suggested($this->branchId(), (int) $state);
                            $set('expected_on', $fill['expected_on']);
                            $set('lines', $fill['lines']);
                        }),
                    DatePicker::make('expected_on')->label(__('inventory.po.expected'))->native(false)->minDate(today()),
                ]),
                Text::make(__('inventory.po.suggested_note'))->color('gray'),
                Repeater::make('lines')->label(__('inventory.po.items'))
                    ->schema([
                        Select::make('stock_item_id')->label(__('inventory.item'))
                            ->options(fn (): array => StockItem::query()->where('active', true)->orderBy('sort')->get()->mapWithKeys(fn (StockItem $i): array => [$i->id => (string) $i->translate('name')])->all())
                            ->required()->searchable()->live()->distinct()
                            ->afterStateUpdated(fn (?string $state, Set $set) => $set('cost', ($c = StockItem::query()->find($state)?->unit_cost_usd_cents) !== null ? Money::centsToDecimalString($c) : null)),

                        TextInput::make('qty')->label(__('inventory.po.qty'))
                            ->numeric()->minValue(0.001)->required()->live(onBlur: true)
                            ->suffix(fn (Get $get): string => $unit($get)->displayUnit()),
                        TextInput::make('cost')->label(fn (Get $get): string => __('inventory.cost_per', ['unit' => $unit($get)->displayUnit()]))
                            ->prefix('$')->numeric()->minValue(0)->required()->live(onBlur: true),
                    ])
                    ->table([
                        TableColumn::make(__('inventory.item'))->width('50%'),
                        TableColumn::make(__('inventory.po.qty')),
                        TableColumn::make(__('inventory.po.unit_cost')),
                    ])
                    ->minItems(1)
                    ->defaultItems(1)
                    ->addActionLabel(__('inventory.adjust.add_item'))
                    ->reorderable(false),
                Text::make(fn (Get $get): string => __('inventory.po.total_is', ['total' => MoneyFormatter::usd(self::total($get('lines') ?? []))]))->weight('semibold'),
                Textarea::make('note')->label(__('inventory.adjust.note'))->rows(2)->maxLength(1000),
            ]),
        ]);
    }

    /** @param array<array-key, array{stock_item_id?: mixed, qty?: mixed, cost?: mixed}> $lines */
    private static function total(array $lines): int
    {
        $items = StockItem::query()->whereKey(array_filter(array_column($lines, 'stock_item_id')))->get()->keyBy('id');
        $sum = 0;

        foreach ($lines as $line) {
            $item = $items->get($line['stock_item_id'] ?? 0);
            if ($item instanceof StockItem && is_numeric($line['qty'] ?? null) && is_numeric($line['cost'] ?? null)) {
                $sum += $item->unit->cost($item->unit->toBase($line['qty']), (int) round((float) $line['cost'] * 100));
            }
        }

        return $sum;
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        $items = StockItem::query()->whereKey(array_column($data['lines'], 'stock_item_id'))->get()->keyBy('id');
        $user = auth()->user();

        return app(PurchaseOrders::class)->create(
            $this->branchId(),
            (int) $data['supplier_id'],
            array_values(array_map(fn (array $l): array => [
                'stock_item_id' => (int) $l['stock_item_id'],
                'qty' => $items->get($l['stock_item_id'])?->unit->toBase($l['qty']) ?? 0,
                'unit_cost_usd_cents' => (int) round((float) $l['cost'] * 100),
            ], $data['lines'])),
            $user instanceof User ? $user : null,
            $data['expected_on'] ?? null,
            ($data['note'] ?? null) ?: null,
        );
    }
}
