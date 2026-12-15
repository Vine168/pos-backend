<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Telegram end-of-day summaries (each branch at its own local time).
Schedule::command('pos:send-daily-summaries')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// SaaS billing: renew periods, issue invoices, past due / suspend after the grace period.
Schedule::command('pos:run-billing')->dailyAt('00:30')->timezone((string) config('billing.timezone'))->withoutOverlapping()->onOneServer();

// "Sold out today" items go back on sale at the branch's next business day.
Schedule::command('pos:clear-sold-out')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// BO-QR-Settings: cancel QR orders nobody accepted in time.
Schedule::command('pos:reject-waiting-qr-orders')->everyMinute()->withoutOverlapping()->onOneServer();
