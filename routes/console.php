<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Telegram end-of-day summaries (each branch at its own local time).
Schedule::command('pos:send-daily-summaries')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// SaaS billing: renew periods, issue invoices, past due / suspend after the grace period.
Schedule::command('pos:run-billing')->dailyAt('00:30')->timezone((string) config('billing.timezone'))->withoutOverlapping()->onOneServer();

// Admin-Subscriptions: overdue invoices reminded on days 1, 3 and 7 after the due date.
Schedule::command('pos:send-invoice-reminders')->dailyAt('09:00')->timezone((string) config('billing.timezone'))->withoutOverlapping()->onOneServer();

// "Sold out today" items go back on sale at the branch's next business day.
Schedule::command('pos:clear-sold-out')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// BO-QR-Settings: cancel QR orders nobody accepted in time.
Schedule::command('pos:reject-waiting-qr-orders')->everyMinute()->withoutOverlapping()->onOneServer();

// Admin-Client sync errors: kept 30 days.
Schedule::command('model:prune', ['--model' => [App\Models\SyncError::class]])->dailyAt('03:30')->onOneServer();
