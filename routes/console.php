<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Telegram end-of-day summaries (each branch at its own local time).
Schedule::command('pos:send-daily-summaries')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// SaaS billing: renew periods, issue invoices, past due / suspend after the grace period.
Schedule::command('pos:run-billing')->dailyAt('00:30')->timezone((string) config('billing.timezone'))->withoutOverlapping()->onOneServer();
