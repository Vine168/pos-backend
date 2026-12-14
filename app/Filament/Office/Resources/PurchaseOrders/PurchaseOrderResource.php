<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Filament\Office\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Office\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Office\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Support\TranslatedLabels;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\Money\MoneyFormatter;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** BO-PO: orders to suppliers, received into a branch's stock. */
class PurchaseOrderResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = PurchaseOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'purchase-orders';

    protected static function labelKey(): string
    {
        return 'purchase_order';
    }

    protected static function navigationGroupKey(): string
    {
        return 'stock';
    }

    public static function getNavigationBadge(): ?string
    {
        $open = PurchaseOrder::query()->whereIn('status', [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Sent])->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query, ListPurchaseOrders $livewire): Builder => $query
                ->where('branch_id', $livewire->branchId())
                ->with('supplier')
                ->withCount('lines'))
            ->defaultSort('number', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('inventory.po.number'))
                    ->formatStateUsing(fn (PurchaseOrder $record): string => $record->reference())
                    ->weight('semibold')->sortable()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('number', (int) preg_replace('/\D/', '', $search))),
                TextColumn::make('supplier.name')->label(__('inventory.supplier'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('supplier', fn (Builder $q) => $q->where('name', 'ilike', '%'.$search.'%'))),
                TextColumn::make('status')->label(__('products.status'))->badge(),
                TextColumn::make('lines_count')->label(__('inventory.po.items'))->alignEnd(),
                TextColumn::make('expected_on')->label(__('inventory.po.expected'))->date('D j M')->placeholder('—')->sortable(),
                TextColumn::make('total_usd_cents')->label(__('inventory.po.total'))->alignEnd()->weight('semibold')
                    ->formatStateUsing(fn (int $state): string => MoneyFormatter::usd($state)),
                TextColumn::make('created_at')->label(__('inventory.po.created'))->date('j M')->color('gray')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('products.status'))->options(PurchaseOrderStatus::class),
                SelectFilter::make('supplier')->label(__('inventory.supplier'))->relationship('supplier', 'name'),
            ])
            ->recordUrl(fn (PurchaseOrder $record): string => self::getUrl('view', ['record' => $record]));
    }

    /** @return array<int, string> */
    public static function supplierOptions(): array
    {
        return Supplier::query()->where('active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseOrders::route('/'),
            'create' => CreatePurchaseOrder::route('/create'),
            'view' => ViewPurchaseOrder::route('/{record}'),
        ];
    }
}
