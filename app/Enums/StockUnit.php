<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The base unit a stock item is counted in. Quantities are whole base units
 * (120 ml, 60 g, 1 pcs); ml and g show as L and kg from 1,000 up, and costs
 * are per display unit (per L, per kg, per pcs) as suppliers quote them.
 */
enum StockUnit: string implements HasLabel
{
    case Ml = 'ml';
    case G = 'g';
    case Pcs = 'pcs';
    case Can = 'can';
    case Bottle = 'bottle';
    case Bag = 'bag';
    case Box = 'box';
    case Pack = 'pack';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }

    /** Base units in one display unit: 1 L = 1,000 ml. */
    public function factor(): int
    {
        return match ($this) {
            self::Ml, self::G => 1000,
            default => 1,
        };
    }

    /** Short name of the unit costs and orders use: L, kg, pcs … */
    public function displayUnit(): string
    {
        return __('enums.StockUnit.display.'.$this->value);
    }

    public function baseUnit(): string
    {
        return __('enums.StockUnit.short.'.$this->value);
    }

    /** "6 L", "120 ml", "1.2 kg", "14 can". */
    public function format(int $qty): string
    {
        $factor = $this->factor();

        if ($factor > 1 && abs($qty) >= $factor) {
            $value = rtrim(rtrim(number_format($qty / $factor, 2, '.', ','), '0'), '.');

            return ($qty < 0 ? "\u{2212}".ltrim($value, '-') : $value).' '.$this->displayUnit();
        }

        return ($qty < 0 ? "\u{2212}".number_format(abs($qty)) : number_format($qty)).' '.$this->baseUnit();
    }

    /** Cost of $qty base units at $unitCost cents per display unit, rounded to the cent. */
    public function cost(int $qty, ?int $unitCostUsdCents): int
    {
        if ($unitCostUsdCents === null) {
            return 0;
        }

        return (int) round($qty * $unitCostUsdCents / $this->factor());
    }

    /** $qty base units as a plain number in display units: 20000 ml → "20". */
    public function displayQty(int $qty): string
    {
        return rtrim(rtrim(number_format($qty / $this->factor(), 3, '.', ''), '0'), '.');
    }

    /** A quantity typed in display units ("1.5" L) as base units (1,500 ml). */
    public function toBase(float|int|string $displayQty): int
    {
        return (int) round((float) $displayQty * $this->factor());
    }

    public function label(): string
    {
        return __('enums.StockUnit.label.'.$this->value);
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
