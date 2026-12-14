<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Orders;

use App\Enums\OrderStatus;
use App\Filament\Office\Resources\Orders\Pages\ListOrders;
use App\Filament\Office\Resources\Orders\Pages\ViewOrder;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\Money\MoneyFormatter;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Orders are read-only in the back office: they are made, paid, voided and
 * refunded on the POS, where staff and manager approvals are checked.
 */
class OrderResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?int $navigationSort = 10;

    protected static function labelKey(): string
    {
        return 'order';
    }

    protected static function navigationGroupKey(): string
    {
        return 'sales';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $tz = (string) config('app.display_timezone');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch', 'staff']))
            ->defaultSort('opened_at', 'desc')
            ->columns([
                TextColumn::make('number')->label(Fields::label('number'))
                    ->formatStateUsing(fn (Order $record): string => $record->displayNumber()),
                TextColumn::make('business_date')->label(Fields::label('business_date'))->date('Y-m-d')->sortable(),
                TextColumn::make('opened_at')->label(Fields::label('opened_at'))->dateTime('H:i', $tz),
                TextColumn::make('branch.name')->label(Fields::label('branch')),
                TextColumn::make('staff.name')->label(Fields::label('staff'))->placeholder('—'),
                TextColumn::make('type')->label(Fields::label('type'))->badge(),
                TextColumn::make('status')->label(Fields::label('status'))->badge()
                    ->color(fn (OrderStatus $state): string => self::statusColor($state)),
                Fields::usdColumn('total_usd_cents'),
                Fields::khrColumn('total_khr'),
            ])
            ->filters([
                SelectFilter::make('status')->label(Fields::label('status'))->options(OrderStatus::class),
                SelectFilter::make('branch_id')->label(Fields::label('branch'))->relationship('branch', 'name'),
                Filter::make('business_date')
                    ->schema([DatePicker::make('date')->label(Fields::label('business_date'))])
                    ->query(fn (Builder $query, array $data) => $query->when($data['date'] ?? null, fn (Builder $q, string $date) => $q->whereDate('business_date', $date))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = (string) config('app.display_timezone');
        $usd = fn (mixed $state): string => is_numeric($state) ? MoneyFormatter::usd((int) $state) : '—';

        return $schema->components([
            Section::make()->schema([
                Grid::make(4)->schema([
                    TextEntry::make('number')->label(Fields::label('number'))->state(fn (Order $record): string => $record->displayNumber()),
                    TextEntry::make('status')->label(Fields::label('status'))->badge()
                        ->color(fn (OrderStatus $state): string => self::statusColor($state)),
                    TextEntry::make('business_date')->label(Fields::label('business_date'))->date('Y-m-d'),
                    TextEntry::make('opened_at')->label(Fields::label('opened_at'))->dateTime('Y-m-d H:i', $tz),
                    TextEntry::make('branch.name')->label(Fields::label('branch')),
                    TextEntry::make('staff.name')->label(Fields::label('staff'))->placeholder('—'),
                    TextEntry::make('type')->label(Fields::label('type')),
                    TextEntry::make('exchange_rate_snapshot')->label(Fields::label('exchange_rate'))
                        ->formatStateUsing(fn (int $state): string => '$1 = ៛'.number_format($state)),
                ]),
            ]),
            Section::make(Fields::label('items'))->schema([
                RepeatableEntry::make('items')->hiddenLabel()->schema([
                    TextEntry::make('name')->label(Fields::label('name'))
                        ->state(fn (OrderItem $record): string => trim($record->translate('name').' '.($record->variant_name !== null ? '('.$record->translate('variant_name').')' : ''))),
                    TextEntry::make('qty')->label(Fields::label('qty')),
                    TextEntry::make('unit_price_usd_cents')->label(Fields::label('unit_price_usd_cents'))->formatStateUsing($usd)
                        ->helperText(fn (OrderItem $record): ?string => $record->price_overridden ? __('office.orders.price_overridden', ['price' => MoneyFormatter::usd($record->catalog_unit_price_usd_cents)]) : null),
                    TextEntry::make('modifiers_usd_cents')->label(Fields::label('modifiers'))->formatStateUsing($usd),
                    TextEntry::make('total_usd_cents')->label(Fields::label('line_total'))->formatStateUsing($usd),
                ])->columns(5),
            ]),
            Section::make(Fields::label('total_usd_cents'))->schema([
                Grid::make(4)->schema([
                    TextEntry::make('subtotal_usd_cents')->label(Fields::label('subtotal_usd_cents'))->formatStateUsing($usd),
                    TextEntry::make('discount_usd_cents')->label(Fields::label('discount_usd_cents'))->formatStateUsing($usd)
                        ->helperText(fn (Order $record): ?string => $record->discount_reason),
                    TextEntry::make('service_usd_cents')->label(Fields::label('service_usd_cents'))->formatStateUsing($usd),
                    TextEntry::make('tax_usd_cents')->label(Fields::label('tax_usd_cents'))->formatStateUsing($usd),
                    TextEntry::make('total_usd_cents')->label(Fields::label('total_usd_cents'))
                        ->formatStateUsing(fn (Order $record): string => MoneyFormatter::usd($record->total_usd_cents).' · '.MoneyFormatter::khr($record->total_khr)),
                    TextEntry::make('paid_usd_cents')->label(Fields::label('paid_usd_cents'))->formatStateUsing($usd),
                    TextEntry::make('refunded_usd_cents')->label(Fields::label('refunded_usd_cents'))->formatStateUsing($usd),
                    TextEntry::make('void_reason')->label(Fields::label('void_reason'))->placeholder('—'),
                ]),
            ]),
            Section::make(Fields::label('payments'))->schema([
                RepeatableEntry::make('payments')->hiddenLabel()->schema([
                    TextEntry::make('method')->label(Fields::label('method')),
                    TextEntry::make('status')->label(Fields::label('status'))->badge(),
                    TextEntry::make('amount_usd_cents')->label(Fields::label('amount_usd_cents'))->formatStateUsing($usd),
                    TextEntry::make('tendered')->label(Fields::label('tendered'))
                        ->state(fn (Payment $record): string => self::cash($record->tendered_usd_cents, $record->tendered_khr)),
                    TextEntry::make('change')->label(Fields::label('change'))
                        ->state(fn (Payment $record): string => self::cash($record->change_usd_cents, $record->change_khr)),
                    TextEntry::make('confirmed_at')->label(Fields::label('confirmed_at'))->dateTime('H:i', $tz)->placeholder('—'),
                ])->columns(6),
            ]),
        ]);
    }

    /** Cash in two currencies, e.g. "$5.00 + ៛10,000". */
    public static function cash(int $usdCents, int $khr): string
    {
        $parts = array_filter([
            $usdCents !== 0 ? MoneyFormatter::usd($usdCents) : null,
            $khr !== 0 ? MoneyFormatter::khr($khr) : null,
        ]);

        return $parts === [] ? '—' : implode(' + ', $parts);
    }

    public static function statusColor(OrderStatus $status): string
    {
        return match ($status) {
            OrderStatus::Paid => 'success',
            OrderStatus::Open, OrderStatus::Sent => 'warning',
            OrderStatus::Voided, OrderStatus::Refunded => 'danger',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}
