<?php

declare(strict_types=1);

namespace App\Services\Time;

use Carbon\CarbonInterface;

/**
 * A branch's weekly opening hours: weekday key (mon … sun) → open / close as
 * "HH:MM" in the branch's own time, or null when closed that day. A close at
 * or before the open time runs past midnight (18:00–02:00).
 */
final class OpeningHours
{
    public const array DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /** @param  array<string, mixed>|null  $hours */
    public function __construct(private readonly ?array $hours) {}

    /** Hours were never set: the branch counts as always open. */
    public function isUnset(): bool
    {
        return $this->hours === null;
    }

    /** @return array{open: string, close: string}|null */
    public function on(string $day): ?array
    {
        $slot = $this->hours[$day] ?? null;

        if (! is_array($slot) || ! is_string($slot['open'] ?? null) || ! is_string($slot['close'] ?? null)) {
            return null;
        }

        return ['open' => $slot['open'], 'close' => $slot['close']];
    }

    public static function dayOf(CarbonInterface $local): string
    {
        return self::DAYS[$local->dayOfWeekIso - 1];
    }

    /** "06:30–21:30", or null when closed that day. */
    public function label(string $day): ?string
    {
        $slot = $this->on($day);

        return $slot === null ? null : $slot['open'].'–'.$slot['close'];
    }

    /** @param  CarbonInterface  $local  a time in the branch's timezone */
    public function isOpenAt(CarbonInterface $local): bool
    {
        if ($this->isUnset()) {
            return true;
        }

        $time = $local->format('H:i');
        $today = $this->on(self::dayOf($local));

        if ($today !== null) {
            $overnight = $today['close'] <= $today['open'];
            if ($time >= $today['open'] && ($overnight || $time < $today['close'])) {
                return true;
            }
        }

        // Still inside yesterday's late hours (e.g. 01:00 after an 18:00–02:00 day).
        $yesterday = $this->on(self::dayOf($local->copy()->subDay()));

        return $yesterday !== null && $yesterday['close'] <= $yesterday['open'] && $time < $yesterday['close'];
    }

    /**
     * When it opens next after $local (only looked for within a week), as a
     * time in the branch's timezone; null if it is never open.
     */
    public function nextOpening(CarbonInterface $local): ?CarbonInterface
    {
        for ($i = 0; $i <= 7; $i++) {
            $date = $local->copy()->addDays($i);
            $slot = $this->on(self::dayOf($date));

            if ($slot === null) {
                continue;
            }

            [$h, $m] = array_map('intval', explode(':', $slot['open']));
            $opens = $date->copy()->setTime($h, $m);

            if ($opens->greaterThan($local)) {
                return $opens;
            }
        }

        return null;
    }
}
