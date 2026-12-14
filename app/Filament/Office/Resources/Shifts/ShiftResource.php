<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Shifts;

use App\Filament\Office\Resources\Orders\OrderResource;
use App\Filament\Office\Resources\Shifts\Pages\ListShifts;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Shift;
use App\Services\Pos\ShiftCash;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Cash drawer shifts, read-only: opened and closed on the POS. Shows the
 * expected and counted cash per currency and the difference.
 */
class ShiftResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = Shift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 11;

    protected static function labelKey(): string
    {
        return 'shift';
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
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch', 'device', 'opener', 'closer']))
            ->defaultSort('opened_at', 'desc')
            ->columns([
                TextColumn::make('business_date')->label(Fields::label('business_date'))->date('Y-m-d')->sortable(),
                TextColumn::make('branch.name')->label(Fields::label('branch')),
                TextColumn::make('device.name')->label(Fields::label('device')),
                TextColumn::make('opener.name')->label(Fields::label('opened_by')),
                TextColumn::make('opened_at')->label(Fields::label('opened_at'))->dateTime('Y-m-d H:i', $tz),
                TextColumn::make('closed_at')->label(Fields::label('closed_at'))->dateTime('H:i', $tz)->placeholder(__('office.shifts.open')),
                TextColumn::make('expected')->label(Fields::label('expected_cash'))
                    ->state(function (Shift $record): string {
                        $expected = $record->isOpen()
                            ? ShiftCash::expected($record)
                            : ['usd_cents' => (int) $record->expected_cash_usd_cents, 'khr' => (int) $record->expected_cash_khr];

                        return OrderResource::cash($expected['usd_cents'], $expected['khr']);
                    }),
                TextColumn::make('counted')->label(Fields::label('counted_cash'))
                    ->state(fn (Shift $record): string => $record->isOpen() ? '—' : OrderResource::cash((int) $record->counted_cash_usd_cents, (int) $record->counted_cash_khr)),
                Fields::usdColumn('variance_total_usd_cents')
                    ->color(fn (?int $state): ?string => $state === null || $state === 0 ? null : ($state < 0 ? 'danger' : 'warning')),
                TextColumn::make('variance_note')->label(Fields::label('variance_note'))->limit(40)->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label(Fields::label('branch'))->relationship('branch', 'name'),
                TernaryFilter::make('open')->label(__('office.shifts.open'))
                    ->queries(
                        true: fn (Builder $q) => $q->whereNull('closed_at'),
                        false: fn (Builder $q) => $q->whereNotNull('closed_at'),
                    ),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListShifts::route('/')];
    }
}
