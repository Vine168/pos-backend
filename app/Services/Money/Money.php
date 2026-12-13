<?php

declare(strict_types=1);

namespace App\Services\Money;

use App\Enums\RoundingMode;
use InvalidArgumentException;
use OverflowException;

/**
 * The only place money arithmetic happens. Integers only:
 *   - USD amounts are integer cents
 *   - KHR amounts are integer riel
 * No floats are ever used. Every operation that can overflow a 64-bit int
 * throws instead of silently turning into a float.
 */
final class Money
{
    /**
     * Convert USD cents to riel at the given rate, rounded to the whole riel.
     * Apply KhrRounding afterwards for display or cash.
     */
    public static function usdCentsToKhr(int $usdCents, ExchangeRate $rate, RoundingMode $mode = RoundingMode::HalfUp): int
    {
        return self::divide(self::multiply($usdCents, $rate->khrPerUsd), 100, $mode);
    }

    /**
     * Convert riel to USD cents at the given rate, rounded to the whole cent.
     */
    public static function khrToUsdCents(int $riel, ExchangeRate $rate, RoundingMode $mode = RoundingMode::HalfUp): int
    {
        return self::divide(self::multiply($riel, 100), $rate->khrPerUsd, $mode);
    }

    /**
     * Round an amount to a multiple of `unit` (e.g. riel to the nearest ៛100).
     */
    public static function roundToUnit(int $amount, int $unit, RoundingMode $mode = RoundingMode::HalfUp): int
    {
        if ($unit <= 0) {
            throw new InvalidArgumentException('Rounding unit must be positive.');
        }

        return self::multiply(self::divide($amount, $unit, $mode), $unit);
    }

    /**
     * A percentage of an amount, with the rate in basis points (1% = 100 bp, 10% = 1000 bp).
     */
    public static function percentage(int $amount, int $basisPoints, RoundingMode $mode = RoundingMode::HalfUp): int
    {
        return self::divide(self::multiply($amount, $basisPoints), 10_000, $mode);
    }

    /**
     * Split an amount across weights so the parts always add up to the exact
     * total (largest-remainder method; ties go to the earliest weight).
     * Used e.g. to spread an order discount across its lines.
     *
     * @param  list<int>  $weights  non-negative, at least one positive
     * @return list<int>
     */
    public static function allocate(int $amount, array $weights): array
    {
        if ($weights === []) {
            throw new InvalidArgumentException('Allocation needs at least one weight.');
        }

        $totalWeight = 0;
        foreach ($weights as $weight) {
            if ($weight < 0) {
                throw new InvalidArgumentException('Allocation weights cannot be negative.');
            }
            $totalWeight = self::add($totalWeight, $weight);
        }

        if ($totalWeight === 0) {
            throw new InvalidArgumentException('Allocation needs at least one positive weight.');
        }

        $sign = $amount < 0 ? -1 : 1;
        $absolute = self::absolute($amount);

        $parts = [];
        $remainders = [];
        $allocated = 0;

        foreach ($weights as $index => $weight) {
            $product = self::multiply($absolute, $weight);
            $parts[$index] = intdiv($product, $totalWeight);
            $remainders[$index] = $product % $totalWeight;
            $allocated += $parts[$index];
        }

        // Hand out the leftover units to the largest remainders (stable for ties).
        $order = array_keys($remainders);
        usort($order, fn (int $a, int $b): int => [$remainders[$b], $a] <=> [$remainders[$a], $b]);

        for ($i = 0, $left = $absolute - $allocated; $left > 0; $i++, $left--) {
            $parts[$order[$i]]++;
        }

        return array_map(fn (int $part): int => $part * $sign, $parts);
    }

    /**
     * Parse a typed dollar amount ("2.5", "2.50", "-1", "1,250.00") into cents
     * without floats. Returns null if it is not a valid amount.
     */
    public static function parseUsd(string $input): ?int
    {
        $clean = str_replace([',', '$', ' ', "\u{2212}"], ['', '', '', '-'], trim($input));

        if (preg_match('/^(-?)(\d{1,12})(?:\.(\d{1,2}))?$/', $clean, $m) !== 1) {
            return null;
        }

        $cents = self::add(self::multiply((int) $m[2], 100), (int) str_pad($m[3] ?? '', 2, '0'));

        return $m[1] === '-' ? -$cents : $cents;
    }

    /**
     * Cents as a plain decimal string for inputs ("2.50", "-1.05").
     */
    public static function centsToDecimalString(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = self::absolute($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }

    /**
     * @param  iterable<int>  $amounts
     */
    public static function sum(iterable $amounts): int
    {
        $total = 0;
        foreach ($amounts as $amount) {
            $total = self::add($total, $amount);
        }

        return $total;
    }

    public static function add(int $a, int $b): int
    {
        if (($b > 0 && $a > PHP_INT_MAX - $b) || ($b < 0 && $a < PHP_INT_MIN - $b)) {
            throw new OverflowException('Money amount overflow.');
        }

        return $a + $b;
    }

    public static function multiply(int $a, int $b): int
    {
        // Bounds are checked before multiplying (intdiv truncates toward zero,
        // which gives the exact limit for every sign combination).
        $overflows = $a > 0
            ? ($b > 0 ? $a > intdiv(PHP_INT_MAX, $b) : $b < intdiv(PHP_INT_MIN, $a))
            : ($b > 0 ? $a < intdiv(PHP_INT_MIN, $b) : ($a !== 0 && $b < intdiv(PHP_INT_MAX, $a)));

        if ($overflows) {
            throw new OverflowException('Money amount overflow.');
        }

        return $a * $b;
    }

    /**
     * Integer division with explicit, sign-symmetric rounding.
     */
    public static function divide(int $numerator, int $denominator, RoundingMode $mode = RoundingMode::HalfUp): int
    {
        if ($denominator === 0) {
            throw new InvalidArgumentException('Division by zero.');
        }

        if ($denominator < 0) {
            $numerator = self::multiply($numerator, -1);
            $denominator = self::multiply($denominator, -1);
        }

        $sign = $numerator < 0 ? -1 : 1;
        $absolute = self::absolute($numerator);

        $quotient = intdiv($absolute, $denominator);
        $remainder = $absolute % $denominator;

        $roundAway = match ($mode) {
            RoundingMode::Down => false,
            RoundingMode::Up => $remainder > 0,
            // remainder >= denominator / 2, written without division to stay exact
            RoundingMode::HalfUp => $remainder >= $denominator - $remainder,
        };

        return ($quotient + ($roundAway ? 1 : 0)) * $sign;
    }

    private static function absolute(int $amount): int
    {
        if ($amount === PHP_INT_MIN) {
            throw new OverflowException('Money amount overflow.');
        }

        return abs($amount);
    }
}
