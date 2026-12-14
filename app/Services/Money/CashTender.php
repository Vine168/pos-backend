<?php

declare(strict_types=1);

namespace App\Services\Money;

use InvalidArgumentException;

/**
 * Settles a cash payment tendered in USD and/or KHR against an amount due.
 *
 * Rules (from the design spec): when riel is involved the amount owed in riel
 * is the rounded riel price the customer sees, so change is computed in riel
 * (no surprises from converting back and forth). Change is given in riel by
 * default; the cashier may give part of it as whole US dollars.
 */
final class CashTender
{
    public static function settle(
        int $dueUsdCents,
        int $tenderedUsdCents,
        int $tenderedKhr,
        ExchangeRate $rate,
        KhrRounding $rounding,
        int $changeInUsdCents = 0,
    ): CashSettlement {
        if ($dueUsdCents < 0 || $tenderedUsdCents < 0 || $tenderedKhr < 0 || $changeInUsdCents < 0) {
            throw new InvalidArgumentException('Amounts cannot be negative.');
        }

        if ($changeInUsdCents % 100 !== 0) {
            throw new InvalidArgumentException('USD change must be whole dollars.');
        }

        // Fully covered by USD notes.
        if ($tenderedUsdCents >= $dueUsdCents) {
            $changeValueCents = $tenderedUsdCents - $dueUsdCents;

            return self::withChange(
                appliedUsdCents: $dueUsdCents,
                tenderedUsdCents: $tenderedUsdCents,
                tenderedKhr: $tenderedKhr,
                changeKhrBeforeSplit: Money::add($rounding->apply(Money::usdCentsToKhr($changeValueCents, $rate)), $tenderedKhr),
                exactChangeKhr: Money::add(Money::usdCentsToKhr($changeValueCents, $rate), $tenderedKhr),
                changeInUsdCents: $changeInUsdCents,
                rate: $rate,
                rounding: $rounding,
            );
        }

        // USD covers part; the rest is owed in riel at the rounded price.
        $remainingCents = $dueUsdCents - $tenderedUsdCents;
        $exactKhr = Money::usdCentsToKhr($remainingCents, $rate);
        $dueKhr = $rounding->apply($exactKhr);

        if ($tenderedKhr < $dueKhr) {
            $creditedCents = Money::add($tenderedUsdCents, Money::khrToUsdCents($tenderedKhr, $rate));
            $creditedCents = min($creditedCents, $dueUsdCents - 1);

            return new CashSettlement(
                settlesInFull: false,
                appliedUsdCents: $creditedCents,
                keptUsdCents: $tenderedUsdCents,
                keptKhr: $tenderedKhr,
                changeUsdCents: 0,
                changeKhr: 0,
                roundingKhr: 0,
                shortUsdCents: $dueUsdCents - $creditedCents,
                shortKhr: $dueKhr - $tenderedKhr,
            );
        }

        return self::withChange(
            appliedUsdCents: $dueUsdCents,
            tenderedUsdCents: $tenderedUsdCents,
            tenderedKhr: $tenderedKhr,
            changeKhrBeforeSplit: $rounding->apply($tenderedKhr - $dueKhr),
            exactChangeKhr: $tenderedKhr - $exactKhr,
            changeInUsdCents: $changeInUsdCents,
            rate: $rate,
            rounding: $rounding,
        );
    }

    /**
     * A USD + KHR way to give the same change with fewer notes, e.g. ៛7,000 at 4,000 → $1 + ៛3,000.
     *
     * @return array{usd_cents: int, khr: int}
     */
    public static function mixedChange(int $changeKhr, ExchangeRate $rate, KhrRounding $rounding): array
    {
        $dollars = intdiv($changeKhr, $rate->khrPerUsd);

        return [
            'usd_cents' => Money::multiply($dollars, 100),
            'khr' => $rounding->apply($changeKhr - Money::multiply($dollars, $rate->khrPerUsd)),
        ];
    }

    private static function withChange(
        int $appliedUsdCents,
        int $tenderedUsdCents,
        int $tenderedKhr,
        int $changeKhrBeforeSplit,
        int $exactChangeKhr,
        int $changeInUsdCents,
        ExchangeRate $rate,
        KhrRounding $rounding,
    ): CashSettlement {
        $usdChangeAsKhr = Money::multiply(intdiv($changeInUsdCents, 100), $rate->khrPerUsd);

        if ($usdChangeAsKhr > $changeKhrBeforeSplit || $changeInUsdCents > $tenderedUsdCents + Money::khrToUsdCents($tenderedKhr, $rate)) {
            throw new InvalidArgumentException('USD change is more than the change due.');
        }

        $changeKhr = $rounding->apply($changeKhrBeforeSplit - $usdChangeAsKhr);

        return new CashSettlement(
            settlesInFull: true,
            appliedUsdCents: $appliedUsdCents,
            keptUsdCents: $tenderedUsdCents - $changeInUsdCents,
            keptKhr: $tenderedKhr - $changeKhr,
            changeUsdCents: $changeInUsdCents,
            changeKhr: $changeKhr,
            roundingKhr: $exactChangeKhr - ($changeKhr + $usdChangeAsKhr),
            shortUsdCents: 0,
            shortKhr: 0,
        );
    }
}
