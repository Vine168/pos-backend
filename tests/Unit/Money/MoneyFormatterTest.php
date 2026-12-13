<?php

declare(strict_types=1);

use App\Enums\RoundingMode;
use App\Services\Money\ExchangeRate;
use App\Services\Money\KhrRounding;
use App\Services\Money\MoneyFormatter;

it('formats USD', function (int $cents, string $expected) {
    expect(MoneyFormatter::usd($cents))->toBe($expected);
})->with([
    [350, '$3.50'],
    [5, '$0.05'],
    [0, '$0.00'],
    [123_456_789, '$1,234,567.89'],
    [-100, "\u{2212}\$1.00"],
]);

it('formats KHR', function (int $riel, string $expected) {
    expect(MoneyFormatter::khr($riel))->toBe($expected);
})->with([
    [14_000, '៛14,000'],
    [0, '៛0'],
    [1_000_000, '៛1,000,000'],
    [-7_000, "\u{2212}៛7,000"],
]);

it('formats both currencies on one line, rounding riel by the shop rule', function () {
    $rate = ExchangeRate::of(4100);

    expect(MoneyFormatter::dual(350, ExchangeRate::of(4000)))->toBe('$3.50 · ៛14,000')
        ->and(MoneyFormatter::dual(350, $rate))->toBe('$3.50 · ៛14,400')
        ->and(MoneyFormatter::dual(350, $rate, new KhrRounding(100, RoundingMode::Down)))->toBe('$3.50 · ៛14,300')
        ->and(MoneyFormatter::dual(350, $rate, new KhrRounding(1000)))->toBe('$3.50 · ៛14,000');
});
