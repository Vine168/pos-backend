<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Suppliers;

use App\Enums\PurchaseOrderStatus;
use App\Filament\Office\Resources\Suppliers\Pages\ManageSuppliers;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Supplier;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Who the shop buys stock from: contact, Telegram, payment terms, lead time. */
class SupplierResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 4;

    protected static function labelKey(): string
    {
        return 'supplier';
    }

    protected static function navigationGroupKey(): string
    {
        return 'stock';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('inventory.supplier_name'))->required()->maxLength(255),
            Grid::make(2)->schema([
                TextInput::make('contact_name')->label(__('inventory.suppliers.contact'))->maxLength(255),
                TextInput::make('phone')->label(Fields::label('phone'))->tel()->maxLength(32),
                TextInput::make('telegram')->label(__('inventory.suppliers.telegram'))
                    ->helperText(__('inventory.suppliers.telegram_help'))
                    ->prefix('@')->maxLength(64)
                    ->regex('/^@?[A-Za-z][A-Za-z0-9_]{3,31}$/')
                    ->dehydrateStateUsing(fn (?string $state): ?string => blank($state) ? null : ltrim($state, '@')),
                TextInput::make('lead_time_days')->label(__('inventory.suppliers.lead_time'))
                    ->integer()->minValue(0)->maxValue(365)->suffix(__('inventory.suppliers.days')),
            ]),
            TextInput::make('payment_terms')->label(__('inventory.suppliers.terms'))
                ->placeholder(__('inventory.suppliers.terms_placeholder'))->maxLength(255),
            Textarea::make('notes')->label(__('inventory.adjust.note'))->rows(2)->maxLength(1000),
            Toggle::make('active')->label(Fields::label('active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withCount(['stockItems', 'purchaseOrders as open_orders_count' => fn (Builder $q) => $q->whereIn('status', [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Sent])]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('inventory.supplier_name'))->weight('semibold')->searchable()->sortable()
                    ->description(fn (Supplier $record): ?string => $record->contact_name),
                TextColumn::make('phone')->label(Fields::label('phone'))->placeholder('—')
                    ->description(fn (Supplier $record): ?string => $record->telegram ? '@'.$record->telegram : null),
                TextColumn::make('payment_terms')->label(__('inventory.suppliers.terms'))->placeholder('—')->color('gray'),
                TextColumn::make('lead_time_days')->label(__('inventory.suppliers.lead_time'))->placeholder('—')
                    ->formatStateUsing(fn (int $state): string => trans_choice('inventory.supplier_lead', $state, ['n' => $state])),
                TextColumn::make('stock_items_count')->label(__('inventory.suppliers.items'))->alignEnd(),
                TextColumn::make('open_orders_count')->label(__('inventory.cards.orders'))->alignEnd(),
                IconColumn::make('active')->label(Fields::label('active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuppliers::route('/')];
    }
}
