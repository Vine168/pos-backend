<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Telegram end-of-day summaries (each branch at its own local time).
Schedule::command('pos:send-daily-summaries')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
