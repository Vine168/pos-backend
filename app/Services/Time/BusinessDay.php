<?php

declare(strict_types=1);

namespace App\Services\Time;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Maps a moment (stored UTC) to the branch's business day: in the branch's
 * local time, anything before the cutoff (e.g. 04:00) belongs to the day before.
 */
final class BusinessDay
{
    public static function for(DateTimeInterface $moment, string $timezone, string $cutoff = '04:00'): CarbonImmutable
    {
        $local = CarbonImmutable::instance($moment)->setTimezone($timezone);
        [$hour, $minute] = array_map('intval', array_pad(explode(':', $cutoff), 2, '0'));

        $boundary = $local->setTime($hour, $minute);

        return ($local->lt($boundary) ? $local->subDay() : $local)->startOfDay();
    }

    /**
     * The UTC window [start, end) of a business date for a branch.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function window(string $date, string $timezone, string $cutoff = '04:00'): array
    {
        [$hour, $minute] = array_map('intval', array_pad(explode(':', $cutoff), 2, '0'));
        $start = CarbonImmutable::parse($date, $timezone)->setTime($hour, $minute);

        return [$start->utc(), $start->addDay()->utc()];
    }
}
