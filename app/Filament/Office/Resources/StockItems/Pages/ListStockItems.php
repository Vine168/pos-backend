<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\StockItems\Pages;

use App\Enums\StockAdjustmentReason;
use App\Filament\Office\Pages\StockAdjustments;
use App\Filament\Office\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Office\Resources\StockItems\StockItemResource;
use App\Filament\Support\InventorySection;
use App\Models\StockItem;
use App\Models\StockItemLevel;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;

/** BO-Inventory: four numbers for the branch, then every stock item. */
class ListStockItems extends ListRecords
{
    use InventorySection;

    protected static string $resource = StockItemResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        $branch = $this->branch();
        $count = $this->stats()->lastCount();

        if ($count?->counted_at === null) {
            return $branch?->name;
        }

        return __('inventory.last_count', [
            'branch' => $branch?->name,
            'date' => $count->counted_at->timezone($branch?->effectiveTimezone() ?? config('app.timezone'))->translatedFormat('D j M'),
            'name' => $count->counter->name ?? '—',
        ]);
    }

    public function setExpiry(StockItem $item, ?string $date): void
    {
        $level = StockItemLevel::query()->firstOrNew(['branch_id' => $this->branchId(), 'stock_item_id' => $item->id]);
        $level->expires_on = $date === null ? null : Carbon::parse($date);
        $level->save();
    }

    protected function getHeaderActions(): array
    {
        $low = $this->stats()->low();

        return array_values(array_filter([
            $this->branchAction(),
            Action::make('count')->label(__('inventory.stock_count'))->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')
                ->url(StockAdjustments::getUrl(['branch' => $this->branchId(), 'reason' => StockAdjustmentReason::Count->value])),
            $low->isEmpty() ? null : Action::make('order')
                ->label(trans_choice('inventory.order_low', $low->count(), ['n' => $low->count()]))
                ->icon(Heroicon::OutlinedShoppingCart)
                ->url(PurchaseOrderResource::getUrl('create', ['branch' => $this->branchId(), 'supplier' => $low->map(fn (StockItemLevel $l) => $l->stockItem->supplier_id)->filter()->first()])),
            CreateAction::make()->label(__('inventory.add_item'))->icon(Heroicon::Plus)->color($low->isEmpty() ? 'primary' : 'gray'),
        ]));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('pos.office.inventory.cards')->viewData(fn (): array => ['stats' => $this->stats()]),
            EmbeddedTable::make(),
            View::make('pos.office.inventory.note'),
        ]);
    }
}
