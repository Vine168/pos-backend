<?php

declare(strict_types=1);

use App\Enums\DiscountType;
use App\Enums\RoundingMode;
use App\Services\Money\ExchangeRate;
use App\Services\Money\KhrRounding;
use App\Services\Money\OrderCalculator;
use App\Services\Money\OrderDiscount;
use App\Services\Money\OrderLine;

function calc(array $lines, ?OrderDiscount $discount = null, int $service = 0, int $tax = 0, bool $inclusive = true, int $rate = 4000, ?KhrRounding $rounding = null)
{
    return OrderCalculator::calculate(
        array_map(fn (array $l) => new OrderLine(...$l), $lines),
        $discount, $service, $tax, $inclusive, ExchangeRate::of($rate), $rounding ?? KhrRounding::default(),
    );
}

it('sums lines with modifiers and quantities', function () {
    // latte $2.75 + pearls $0.50, ×2  ;  croissant $1.75 ×1
    $t = calc([[275, 50, 2], [175, 0, 1]]);

    expect($t->subtotalCents)->toBe(825)
        ->and($t->totalCents)->toBe(825)
        ->and($t->lineTotalsCents())->toBe([650, 175])
        ->and($t->totalKhr)->toBe(33_000);
});

it('applies a percentage discount spread exactly over the lines', function () {
    $t = calc([[333, 0, 1], [333, 0, 1], [334, 0, 1]], new OrderDiscount(DiscountType::Percent, 1000));

    expect($t->discountCents)->toBe(100)
        ->and(array_sum($t->lineDiscountCents))->toBe(100)
        ->and($t->totalCents)->toBe(900)
        ->and(array_sum($t->lineTotalsCents()))->toBe(900);
});

it('caps a fixed discount at the subtotal', function () {
    $t = calc([[200, 0, 1]], new OrderDiscount(DiscountType::Amount, 500));

    expect($t->discountCents)->toBe(200)->and($t->totalCents)->toBe(0)->and($t->totalKhr)->toBe(0);
});

it('adds service charge on the discounted amount', function () {
    $t = calc([[1000, 0, 1]], new OrderDiscount(DiscountType::Amount, 100), service: 500);

    expect($t->serviceCents)->toBe(45)->and($t->totalCents)->toBe(945);
});

it('extracts inclusive tax without changing the total', function () {
    // $11.00 including 10% VAT → tax = 1100 × 10/110 = 100
    $t = calc([[1100, 0, 1]], tax: 1000, inclusive: true);

    expect($t->taxCents)->toBe(100)->and($t->totalCents)->toBe(1100);
});

it('adds exclusive tax on top, including on the service charge', function () {
    // $10.00 + 5% service = 10.50 ; + 10% VAT = 1.05 → 11.55
    $t = calc([[1000, 0, 1]], service: 500, tax: 1000, inclusive: false);

    expect($t->serviceCents)->toBe(50)->and($t->taxCents)->toBe(105)->and($t->totalCents)->toBe(1155);
});

it('rounds the riel total by the shop rule', function () {
    // $3.50 at 4,100 = ៛14,350
    expect(calc([[350, 0, 1]], rate: 4100)->totalKhr)->toBe(14_400)
        ->and(calc([[350, 0, 1]], rate: 4100, rounding: new KhrRounding(100, RoundingMode::Down))->totalKhr)->toBe(14_300)
        ->and(calc([[350, 0, 1]], rate: 4100, rounding: new KhrRounding(500))->totalKhr)->toBe(14_500)
        ->and(calc([[350, 0, 1]], rate: 4100, rounding: new KhrRounding(1))->totalKhr)->toBe(14_350);
});

it('handles an empty order', function () {
    $t = calc([], new OrderDiscount(DiscountType::Percent, 5000));

    expect($t->subtotalCents)->toBe(0)->and($t->discountCents)->toBe(0)->and($t->totalCents)->toBe(0);
});

it('reports a fixed discount as basis points for approval limits', function () {
    expect((new OrderDiscount(DiscountType::Amount, 150))->basisPointsOf(1000))->toBe(1500)
        ->and((new OrderDiscount(DiscountType::Percent, 1200))->basisPointsOf(1000))->toBe(1200);
});

it('rejects invalid lines and discounts', function () {
    expect(fn () => new OrderLine(100, 0, 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new OrderDiscount(DiscountType::Percent, 10_001))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new OrderDiscount(DiscountType::Amount, -1))->toThrow(InvalidArgumentException::class);
});
