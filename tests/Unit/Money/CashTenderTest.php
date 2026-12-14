<?php

declare(strict_types=1);

use App\Enums\RoundingMode;
use App\Services\Money\CashTender;
use App\Services\Money\ExchangeRate;
use App\Services\Money\KhrRounding;

function settle(int $due, int $usd, int $khr, int $rate = 4000, ?KhrRounding $r = null, int $changeUsd = 0)
{
    return CashTender::settle($due, $usd, $khr, ExchangeRate::of($rate), $r ?? KhrRounding::default(), $changeUsd);
}

it('gives riel change for a USD payment', function () {
    // $3.50, customer gives $5 → $1.50 = ៛6,000
    $s = settle(350, 500, 0);

    expect($s->settlesInFull)->toBeTrue()
        ->and($s->appliedUsdCents)->toBe(350)
        ->and($s->changeKhr)->toBe(6_000)
        ->and($s->keptUsdCents)->toBe(500)
        ->and($s->keptKhr)->toBe(-6_000)
        ->and($s->roundingKhr)->toBe(0);
});

it('uses the rounded riel price when paying in riel', function () {
    // $3.50 at 4,100 = ៛14,350 → customer owes ៛14,400; pays ៛20,000 → change ៛5,600
    $s = settle(350, 0, 20_000, 4100);

    expect($s->settlesInFull)->toBeTrue()
        ->and($s->changeKhr)->toBe(5_600)
        ->and($s->keptKhr)->toBe(14_400)
        ->and($s->roundingKhr)->toBe(50);
});

it('accepts the exact rounded riel price', function () {
    expect(settle(350, 0, 14_400, 4100)->settlesInFull)->toBeTrue()
        ->and(settle(350, 0, 14_400, 4100)->changeKhr)->toBe(0)
        ->and(settle(350, 0, 14_300, 4100)->settlesInFull)->toBeFalse();
});

it('settles a USD + riel mix', function () {
    // $3.50 at 4,000: $3 + ៛4,000 → $0.50 = ៛2,000 owed → change ៛2,000
    $s = settle(350, 300, 4_000);

    expect($s->settlesInFull)->toBeTrue()->and($s->changeKhr)->toBe(2_000)->and($s->keptUsdCents)->toBe(300)->and($s->keptKhr)->toBe(2_000);
});

it('records a partial payment and what is still owed', function () {
    $s = settle(1000, 500, 8_000); // $5 + ៛8,000 ($2) on a $10 bill

    expect($s->settlesInFull)->toBeFalse()
        ->and($s->appliedUsdCents)->toBe(700)
        ->and($s->shortUsdCents)->toBe(300)
        ->and($s->shortKhr)->toBe(12_000)
        ->and($s->changeKhr)->toBe(0);
});

it('can give part of the change in whole dollars', function () {
    // $3.00 due, ៛20,000 tendered at 4,000 → change ៛8,000 → $1 + ៛4,000
    $s = settle(300, 0, 20_000, changeUsd: 100);

    expect($s->changeUsdCents)->toBe(100)->and($s->changeKhr)->toBe(4_000)->and($s->keptUsdCents)->toBe(-100)->and($s->keptKhr)->toBe(16_000);
});

it('refuses more USD change than is due', function () {
    settle(300, 0, 13_000, changeUsd: 100); // change is only ៛1,000
})->throws(InvalidArgumentException::class);

it('rejects negative amounts and fractional dollar change', function () {
    expect(fn () => settle(-1, 0, 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => settle(100, 500, 0, changeUsd: 150))->toThrow(InvalidArgumentException::class);
});

it('suggests a USD + KHR mix with fewer notes', function () {
    expect(CashTender::mixedChange(7_000, ExchangeRate::of(4000), KhrRounding::default()))->toBe(['usd_cents' => 100, 'khr' => 3_000])
        ->and(CashTender::mixedChange(3_000, ExchangeRate::of(4000), KhrRounding::default()))->toBe(['usd_cents' => 0, 'khr' => 3_000]);
});

it('follows the shop rounding mode for change', function () {
    // $1.01 change at 4,100 = ៛4,141 → down: ៛4,100, up: ៛4,200
    expect(settle(399, 500, 0, 4100, new KhrRounding(100, RoundingMode::Down))->changeKhr)->toBe(4_100)
        ->and(settle(399, 500, 0, 4100, new KhrRounding(100, RoundingMode::Up))->changeKhr)->toBe(4_200);
});
