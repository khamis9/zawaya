<?php

use Illuminate\Support\Facades\Schedule;

/*
| The schedule runs in Lebanon's time (Asia/Beirut), whatever the server's clock.
| Production needs one cron entry: `* * * * * php artisan schedule:run`
| (locally: `php artisan schedule:work`), plus a queue worker for the
| notifications it sends.
*/

Schedule::command('notifications:deliveries-tomorrow')
    ->dailyAt('18:00')
    ->timezone('Asia/Beirut')
    ->withoutOverlapping();

Schedule::command('notifications:deliveries-overdue')
    ->dailyAt('08:00')
    ->timezone('Asia/Beirut')
    ->withoutOverlapping();

// Housekeeping: read notifications are kept 90 days, failed jobs 30.
Schedule::command('notifications:prune')
    ->dailyAt('03:00')
    ->timezone('Asia/Beirut')
    ->withoutOverlapping();

Schedule::command('queue:prune-failed', ['--hours' => 24 * 30])
    ->dailyAt('03:15')
    ->timezone('Asia/Beirut')
    ->withoutOverlapping();

// Sunday night: the plan for the week that starts tomorrow.
Schedule::command('weekly-plan:generate')
    ->weeklyOn(0, '22:00')
    ->timezone('Asia/Beirut')
    ->withoutOverlapping();
