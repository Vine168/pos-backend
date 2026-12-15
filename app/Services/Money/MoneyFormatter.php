<?php

declare(strict_types=1);

namespace App\Services\Money;

/**
 * Formats amounts the way the design spec shows them (receipts, Telegram, panels):
 *   USD: "$3.50", negatives "−$1.00" (U+2212 minus sign, no brackets)
 *   KHR: "៛14,000" — comma groups, no decimals, rounded by the shop's rule
 *   Both: "$3.50 · ៛14,000"
 */
final class MoneyFormatter
{
    private const string MINUS = "\u{2212}";

    public static function usd(int $cents): string
    {
        $sign = $cents < 0 ? self::MINUS : '';
        $absolute = abs($cents);

        return sprintf('%s$%s.%02d', $sign, number_format(intdiv($absolute, 100)), $absolute % 100);
    }

    /** "$29" for whole dollars, "$29.50" otherwise (prices and totals in the admin). */
    public static function usdShort(int $cents): string
    {
        return $cents % 100 === 0 ? str_replace('.00', '', self::usd($cents)) : self::usd($cents);
    }

    public static function khr(int $riel): string
    {
        $sign = $riel < 0 ? self::MINUS : '';

        return $sign.'៛'.number_format(abs($riel));
    }

    public static function dual(int $usdCents, ExchangeRate $rate, ?KhrRounding $rounding = null): string
    {
        $riel = ($rounding ?? KhrRounding::default())->apply(Money::usdCentsToKhr($usdCents, $rate));

        return self::usd($usdCents).' · '.self::khr($riel);
    }
}
