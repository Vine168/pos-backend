<?php

declare(strict_types=1);

namespace App\Services\Money;

/**
 * Computes order totals. The only place order math happens.
 *
 *   subtotal  = Σ (unit + modifiers) × qty
 *   discount  = order discount, spread over lines by their gross (parts sum exactly)
 *   service   = service charge % of (subtotal − discount)
 *   tax       = inclusive:  (net + service) × rate / (100% + rate)   (already inside the prices)
 *               exclusive:  (net + service) × rate                    (added on top)
 *   total     = net + service (+ tax when exclusive)
 *   total_khr = total converted at the order's rate, rounded by the shop's riel rule
 */
final class OrderCalculator
{
    /**
     * @param  list<OrderLine>  $lines
     */
    public static function calculate(
        array $lines,
        ?OrderDiscount $discount,
        int $serviceChargeBp,
        int $taxRateBp,
        bool $taxInclusive,
        ExchangeRate $rate,
        KhrRounding $rounding,
    ): OrderTotals {
        $gross = array_map(fn (OrderLine $line): int => $line->grossCents(), $lines);
        $subtotal = Money::sum($gross);

        $discountCents = $discount?->amountFor($subtotal) ?? 0;
        $lineDiscounts = $discountCents === 0 || $subtotal === 0
            ? array_fill(0, count($lines), 0)
            : Money::allocate($discountCents, $gross);

        $net = $subtotal - $discountCents;
        $service = Money::percentage($net, $serviceChargeBp);
        $taxable = Money::add($net, $service);

        $tax = $taxInclusive
            ? Money::divide(Money::multiply($taxable, $taxRateBp), Money::add(10_000, $taxRateBp))
            : Money::percentage($taxable, $taxRateBp);

        $total = $taxInclusive ? $taxable : Money::add($taxable, $tax);

        return new OrderTotals(
            subtotalCents: $subtotal,
            discountCents: $discountCents,
            serviceCents: $service,
            taxCents: $tax,
            totalCents: $total,
            totalKhr: $rounding->apply(Money::usdCentsToKhr($total, $rate)),
            lineGrossCents: array_values($gross),
            lineDiscountCents: array_values($lineDiscounts),
        );
    }
}
