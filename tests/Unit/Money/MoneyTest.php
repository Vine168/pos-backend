<?php

declare(strict_types=1);

use App\Enums\RoundingMode;
use App\Services\Money\ExchangeRate;
use App\Services\Money\KhrRounding;
use App\Services\Money\Money;

describe('divide', function () {
    it('rounds with each mode', function (int $n, int $d, RoundingMode $mode, int $expected) {
        expect(Money::divide($n, $d, $mode))->toBe($expected);
    })->with([
        'exact' => [1000, 100, RoundingMode::HalfUp, 10],
        'below half, half up' => [1049, 100, RoundingMode::HalfUp, 10],
        'exact half, half up' => [1050, 100, RoundingMode::HalfUp, 11],
        'above half, half up' => [1051, 100, RoundingMode::HalfUp, 11],
        'tiny remainder, up' => [1001, 100, RoundingMode::Up, 11],
        'exact, up' => [1000, 100, RoundingMode::Up, 10],
        'large remainder, down' => [1099, 100, RoundingMode::Down, 10],
        'odd denominator half' => [3, 2, RoundingMode::HalfUp, 2],
        'odd denominator below half' => [4, 3, RoundingMode::HalfUp, 1],
        'odd denominator above half' => [5, 3, RoundingMode::HalfUp, 2],
        'zero' => [0, 7, RoundingMode::Up, 0],
    ]);

    it('is symmetric for negative amounts', function (RoundingMode $mode) {
        foreach ([1049, 1050, 1051, 1001, 1099] as $n) {
            expect(Money::divide(-$n, 100, $mode))->toBe(-Money::divide($n, 100, $mode));
        }
    })->with(RoundingMode::cases());

    it('handles a negative denominator', function () {
        expect(Money::divide(1050, -100))->toBe(-11);
    });

    it('rejects division by zero', function () {
        Money::divide(1, 0);
    })->throws(InvalidArgumentException::class);
});

describe('currency conversion', function () {
    it('converts USD cents to riel', function (int $cents, int $rate, int $riel) {
        expect(Money::usdCentsToKhr($cents, ExchangeRate::of($rate)))->toBe($riel);
    })->with([
        '$3.50 at 4000' => [350, 4000, 14_000],
        '$3.50 at 4100' => [350, 4100, 14_350],
        '$0.01 at 4100' => [1, 4100, 41],
        '$0.01 at 4012 rounds 40.12 down' => [1, 4012, 40],
        '$0.05 at 4010 rounds 200.5 up' => [5, 4010, 201],
        'refund -$3.50 at 4100' => [-350, 4100, -14_350],
        'zero' => [0, 4100, 0],
    ]);

    it('converts riel to USD cents', function (int $riel, int $rate, int $cents) {
        expect(Money::khrToUsdCents($riel, ExchangeRate::of($rate)))->toBe($cents);
    })->with([
        '៛14,000 at 4000' => [14_000, 4000, 350],
        '៛10,000 at 4100 = 243.90 cents' => [10_000, 4100, 244],
        '៛100 at 4000 = 2.5 cents' => [100, 4000, 3],
        '៛-100 at 4000' => [-100, 4000, -3],
    ]);

    it('rejects a non-positive exchange rate', function (int $rate) {
        ExchangeRate::of($rate);
    })->throws(InvalidArgumentException::class)->with([0, -4000]);
});

describe('riel rounding', function () {
    it('rounds to the shop unit', function (int $riel, int $unit, RoundingMode $mode, int $expected) {
        expect((new KhrRounding($unit, $mode))->apply($riel))->toBe($expected);
    })->with([
        '14,350 → 14,400 (100, half up)' => [14_350, 100, RoundingMode::HalfUp, 14_400],
        '14,349 → 14,300 (100, half up)' => [14_349, 100, RoundingMode::HalfUp, 14_300],
        '14,350 → 14,500 (500, half up)' => [14_350, 500, RoundingMode::HalfUp, 14_500],
        '14,249 → 14,000 (500, half up)' => [14_249, 500, RoundingMode::HalfUp, 14_000],
        '14,500 → 15,000 (1000, half up)' => [14_500, 1000, RoundingMode::HalfUp, 15_000],
        '14,001 → 14,100 (100, up)' => [14_001, 100, RoundingMode::Up, 14_100],
        '14,099 → 14,000 (100, down)' => [14_099, 100, RoundingMode::Down, 14_000],
        'already a multiple' => [14_000, 1000, RoundingMode::Up, 14_000],
        'negative mirrors positive' => [-14_350, 100, RoundingMode::HalfUp, -14_400],
        'unit 1 is a no-op' => [14_351, 1, RoundingMode::HalfUp, 14_351],
    ]);

    it('defaults to the nearest ៛100, halves up', function () {
        $rounding = KhrRounding::default();

        expect($rounding->unit)->toBe(100)
            ->and($rounding->mode)->toBe(RoundingMode::HalfUp);
    });

    it('rejects units outside the allowed set', function (int $unit) {
        new KhrRounding($unit);
    })->throws(InvalidArgumentException::class)->with([0, -100, 50, 250]);
});

describe('percentage', function () {
    it('applies basis points', function (int $amount, int $bp, int $expected) {
        expect(Money::percentage($amount, $bp))->toBe($expected);
    })->with([
        '10% of $3.50' => [350, 1000, 35],
        '15% of $3.33 = 49.95 cents' => [333, 1500, 50],
        '12.5% of $1.00' => [100, 1250, 13],
        '0%' => [999, 0, 0],
        '100%' => [999, 10_000, 999],
    ]);
});

describe('allocate', function () {
    it('splits so the parts always sum to the total', function (int $amount, array $weights, array $expected) {
        $parts = Money::allocate($amount, $weights);

        expect($parts)->toBe($expected)
            ->and(array_sum($parts))->toBe($amount);
    })->with([
        'even' => [300, [1, 1, 1], [100, 100, 100]],
        'one cent left over goes to the first' => [100, [1, 1, 1], [34, 33, 33]],
        'two cents left over' => [101, [1, 1, 1], [34, 34, 33]],
        'by line totals' => [100, [350, 250, 400], [35, 25, 40]],
        'largest remainder wins' => [10, [1, 2], [3, 7]],
        'zero weight gets nothing' => [100, [1, 0, 1], [50, 0, 50]],
        'negative amount' => [-100, [1, 1, 1], [-34, -33, -33]],
        'zero amount' => [0, [1, 2], [0, 0]],
    ]);

    it('rejects invalid weights', function (array $weights) {
        Money::allocate(100, $weights);
    })->throws(InvalidArgumentException::class)->with([
        'empty' => [[]],
        'all zero' => [[0, 0]],
        'negative' => [[1, -1]],
    ]);
});

describe('overflow safety', function () {
    it('throws instead of turning into a float', function () {
        expect(fn () => Money::add(PHP_INT_MAX, 1))->toThrow(OverflowException::class)
            ->and(fn () => Money::multiply(PHP_INT_MAX, 2))->toThrow(OverflowException::class)
            ->and(fn () => Money::sum([PHP_INT_MAX, 1]))->toThrow(OverflowException::class)
            ->and(fn () => Money::usdCentsToKhr(PHP_INT_MAX, ExchangeRate::of(4100)))->toThrow(OverflowException::class)
            ->and(fn () => Money::divide(PHP_INT_MIN, 1))->toThrow(OverflowException::class);
    });

    it('sums integers', function () {
        expect(Money::sum([350, 250, -100]))->toBe(500)
            ->and(Money::sum([]))->toBe(0);
    });
});

describe('overflow boundaries', function () {
    it('allows results right at the 64-bit limits', function () {
        expect(Money::add(PHP_INT_MAX - 1, 1))->toBe(PHP_INT_MAX)
            ->and(Money::add(PHP_INT_MIN + 1, -1))->toBe(PHP_INT_MIN)
            ->and(Money::multiply(intdiv(PHP_INT_MAX, 2), 2))->toBe(intdiv(PHP_INT_MAX, 2) * 2)
            ->and(Money::multiply(-1, PHP_INT_MAX))->toBe(-PHP_INT_MAX)
            ->and(Money::multiply(0, PHP_INT_MIN))->toBe(0)
            ->and(Money::multiply(PHP_INT_MIN, 1))->toBe(PHP_INT_MIN);
    });

    it('detects overflow for every sign combination', function (int $a, int $b) {
        expect(fn () => Money::multiply($a, $b))->toThrow(OverflowException::class);
    })->with([
        '+ × +' => [PHP_INT_MAX, 2],
        '+ × −' => [2, PHP_INT_MIN],
        '− × +' => [PHP_INT_MIN, 2],
        '− × −' => [PHP_INT_MIN, -1],
        '− × − large' => [-3_037_000_500, -3_037_000_500],
    ]);
});

describe('parsing typed USD', function () {
    it('parses dollars into cents without floats', function (string $input, ?int $cents) {
        expect(Money::parseUsd($input))->toBe($cents);
    })->with([
        ['2.50', 250], ['2.5', 250], ['2', 200], ['0.05', 5], ['$1,250.00', 125_000],
        ['-1.05', -105], ["\u{2212}1.00", -100], [' 3.10 ', 310], ['0.29', 29], ['1.15', 115],
        ['2.555', null], ['abc', null], ['', null], ['1.2.3', null],
    ]);

    it('prints cents as a decimal string', function (int $cents, string $out) {
        expect(Money::centsToDecimalString($cents))->toBe($out);
    })->with([[250, '2.50'], [5, '0.05'], [-105, '-1.05'], [0, '0.00']]);
});
