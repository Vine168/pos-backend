<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\StockLevels;

use App\Enums\StockMovementType;
use App\Filament\Support\Fields;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Services\Stock\StockLedger;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/** Receiving, adjusting and counting stock from the office (each writes a stock movement). */
final class StockActions
{
    /** Header action: receive or adjust any tracked product at a branch. */
    public static function change(StockMovementType $type): Action
    {
        return Action::make($type->value)
            ->label(__('office.stock.'.$type->value))
            ->icon($type === StockMovementType::Receive ? Heroicon::OutlinedArrowDownTray : Heroicon::OutlinedAdjustmentsHorizontal)
            ->schema([
                Select::make('branch_id')->label(Fields::label('branch'))
                    ->options(fn () => Branch::query()->orderBy('name')->pluck('name', 'id'))
                    ->required(),
                Select::make('product_id')->label(__('office.stock.product'))
                    ->options(fn () => Product::query()->where('track_stock', true)->orderBy('sort')->get()->mapWithKeys(fn (Product $p): array => [$p->id => $p->translate('name')]))
                    ->searchable()
                    ->required()
                    ->live(),
                Select::make('variant_id')->label(__('office.stock.variant'))
                    ->options(fn (Get $get) => ProductVariant::query()->where('product_id', $get('product_id'))->orderBy('sort')->get()->mapWithKeys(fn (ProductVariant $v): array => [$v->id => $v->translate('name')]))
                    ->visible(fn (Get $get): bool => ProductVariant::query()->where('product_id', $get('product_id'))->exists()),
                ...self::qtyFields($type),
            ])
            ->action(function (array $data) use ($type): void {
                self::apply($type, (int) $data['branch_id'], (int) $data['product_id'], isset($data['variant_id']) ? (int) $data['variant_id'] : null, $data);
            });
    }

    /** Row action on a stock level. */
    public static function forLevel(StockMovementType $type): Action
    {
        return Action::make('level_'.$type->value)
            ->label(__('office.stock.'.$type->value))
            ->icon(match ($type) {
                StockMovementType::Receive => Heroicon::OutlinedArrowDownTray,
                StockMovementType::Count => Heroicon::OutlinedClipboardDocumentCheck,
                default => Heroicon::OutlinedAdjustmentsHorizontal,
            })
            ->schema(self::qtyFields($type))
            ->fillForm(fn (StockLevel $record): array => $type === StockMovementType::Count ? ['qty' => $record->qty] : [])
            ->action(fn (StockLevel $record, array $data) => self::apply($type, $record->branch_id, $record->product_id, $record->variant_id, $data));
    }

    /** @return list<TextInput> */
    private static function qtyFields(StockMovementType $type): array
    {
        return array_values(array_filter([
            TextInput::make('qty')
                ->label(__('office.stock.qty_'.$type->value))
                ->helperText($type === StockMovementType::Adjust ? __('office.stock.adjust_help') : null)
                ->integer()
                ->required()
                ->minValue(match ($type) {
                    StockMovementType::Receive, StockMovementType::Return => 1,
                    StockMovementType::Count => 0,
                    default => -100_000,
                })
                ->maxValue(100_000)
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($type): void {
                    if ($type === StockMovementType::Adjust && (int) $value === 0) {
                        $fail(__('office.stock.adjust_zero'));
                    }
                }),
            $type === StockMovementType::Receive ? Fields::usd('unit_cost_usd_cents', required: false)->label(__('office.stock.unit_cost')) : null,
            TextInput::make('note')->label(__('office.stock.note'))->maxLength(255)->required($type === StockMovementType::Adjust),
        ]));
    }

    /** @param array<string, mixed> $data */
    private static function apply(StockMovementType $type, int $branchId, int $productId, ?int $variantId, array $data): void
    {
        $ledger = app(StockLedger::class);
        $details = [
            'note' => isset($data['note']) && $data['note'] !== '' ? (string) $data['note'] : null,
            'user_id' => auth()->id(),
        ];
        $qty = (int) $data['qty'];

        $movement = match ($type) {
            StockMovementType::Count => $ledger->count($branchId, $productId, $variantId, $qty, $details),
            StockMovementType::Receive => $ledger->move($branchId, $productId, $variantId, $qty, $type, $details + [
                'unit_cost_usd_cents' => isset($data['unit_cost_usd_cents']) ? (int) $data['unit_cost_usd_cents'] : null,
            ]),
            default => $ledger->move($branchId, $productId, $variantId, $qty, $type, $details),
        };

        Notification::make()->success()
            ->title(__('office.stock.saved', ['qty' => $movement->qty_after]))
            ->send();
    }
}
