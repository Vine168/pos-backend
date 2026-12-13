<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Services\Money\Money;
use App\Services\Money\MoneyFormatter;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared form fields / columns for the panels.
 */
final class Fields
{
    /** Translated label from lang/{locale}/office.php `fields`. */
    public static function label(string $key): string
    {
        return __('office.fields.'.$key);
    }

    /**
     * English + Khmer inputs for a jsonb translatable column ({"en": "...", "km": "..."}).
     */
    public static function translatable(string $name, bool $required = true, bool $textarea = false): Grid
    {
        $input = fn (string $locale): TextInput => TextInput::make("{$name}.{$locale}")
            ->label(self::label($name).' ('.strtoupper($locale).')')
            ->maxLength($textarea ? 1000 : 255);

        return Grid::make(2)->schema([
            $input('en')->required($required),
            $input('km'),
        ]);
    }

    /**
     * A USD amount typed in dollars ("2.50"), stored as integer cents.
     */
    public static function usd(string $name, bool $required = true): TextInput
    {
        return TextInput::make($name)
            ->label(self::label($name))
            ->prefix('$')
            ->required($required)
            ->formatStateUsing(fn (mixed $state): ?string => is_int($state) ? Money::centsToDecimalString($state) : (is_numeric($state) ? Money::centsToDecimalString((int) $state) : null))
            ->dehydrateStateUsing(fn (mixed $state): ?int => is_string($state) && $state !== '' ? Money::parseUsd($state) : null)
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && $value !== '' && Money::parseUsd($value) === null) {
                    $fail(__('office.validation.usd'));
                }
            });
    }

    /**
     * A percentage typed as "10" or "2.5", stored as integer basis points (10% = 1000).
     */
    public static function percent(string $name, string $labelKey): TextInput
    {
        return TextInput::make($name)
            ->label(self::label($labelKey))
            ->suffix('%')
            ->required()
            ->formatStateUsing(fn (mixed $state): string => is_numeric($state) ? rtrim(rtrim(Money::centsToDecimalString((int) $state), '0'), '.') : '0')
            ->dehydrateStateUsing(fn (mixed $state): int => is_string($state) ? (Money::parseUsd($state) ?? 0) : 0)
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                $bp = is_string($value) ? Money::parseUsd($value) : null;
                if ($bp === null || $bp < 0 || $bp > 10_000) {
                    $fail(__('office.validation.percent'));
                }
            });
    }

    /**
     * A riel amount (whole riel).
     */
    public static function khr(string $name, bool $required = false): TextInput
    {
        return TextInput::make($name)
            ->label(self::label($name))
            ->prefix('៛')
            ->integer()
            ->required($required);
    }

    public static function nameColumn(string $name = 'name'): TextColumn
    {
        return TextColumn::make($name)
            ->label(self::label($name))
            ->state(fn (Model $record): ?string => method_exists($record, 'translate') ? $record->translate($name) : null)
            ->searchable(query: fn ($query, string $search) => $query->where(fn ($q) => $q
                ->whereRaw("{$name}->>'en' ilike ?", ['%'.$search.'%'])
                ->orWhereRaw("{$name}->>'km' ilike ?", ['%'.$search.'%'])));
    }

    public static function usdColumn(string $name): TextColumn
    {
        return TextColumn::make($name)
            ->label(self::label($name))
            ->formatStateUsing(fn (mixed $state): string => is_numeric($state) ? MoneyFormatter::usd((int) $state) : '—')
            ->alignEnd()
            ->sortable();
    }

    public static function khrColumn(string $name): TextColumn
    {
        return TextColumn::make($name)
            ->label(self::label($name))
            ->formatStateUsing(fn (mixed $state): string => is_numeric($state) ? MoneyFormatter::khr((int) $state) : '—')
            ->alignEnd();
    }
}
