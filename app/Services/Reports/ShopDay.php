<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Tenant;
use App\Services\Time\BusinessDay;
use Illuminate\Support\Facades\Date;

/**
 * "Today" for shop-wide screens: the business date in the shop's time zone
 * with the default 04:00 cutoff (branches may differ slightly).
 */
final class ShopDay
{
    public static function today(Tenant $tenant): string
    {
        return BusinessDay::for(Date::now(), $tenant->timezone)->toDateString();
    }
}
