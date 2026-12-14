<?php

declare(strict_types=1);

use App\Services\Time\BusinessDay;
use Carbon\CarbonImmutable;

it('puts sales before the cutoff on the previous business day', function (string $utc, string $expected) {
    expect(BusinessDay::for(CarbonImmutable::parse($utc, 'UTC'), 'Asia/Phnom_Penh', '04:00')->toDateString())->toBe($expected);
})->with([
    'noon local' => ['2026-12-14 05:00:00', '2026-12-14'],     // 12:00 Phnom Penh
    '01:30 local' => ['2026-12-14 18:30:00', '2026-12-14'],    // 01:30 on the 15th local
    '03:59 local' => ['2026-12-14 20:59:00', '2026-12-14'],
    '04:00 local' => ['2026-12-14 21:00:00', '2026-12-15'],
    'just after midnight UTC' => ['2026-12-15 00:10:00', '2026-12-15'], // 07:10 local
]);

it('returns the UTC window of a business day', function () {
    [$start, $end] = BusinessDay::window('2026-12-14', 'Asia/Phnom_Penh', '04:00');

    expect($start->toIso8601ZuluString())->toBe('2026-12-13T21:00:00Z')
        ->and($end->toIso8601ZuluString())->toBe('2026-12-14T21:00:00Z');
});
