<?php

declare(strict_types=1);

namespace App\Services\Billing;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** "Today" for billing: a calendar day in the billing time zone. */
final class BillingClock
{
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('billing.timezone'))->startOfDay();
    }

    /** A calendar day (a "Y-m-d" string or a date cast) as midnight in the billing time zone. */
    public static function date(mixed $value): CarbonImmutable
    {
        $day = $value instanceof DateTimeInterface ? $value->format('Y-m-d') : (string) $value;

        return CarbonImmutable::createFromFormat('!Y-m-d', substr($day, 0, 10), (string) config('billing.timezone'));
    }
}
