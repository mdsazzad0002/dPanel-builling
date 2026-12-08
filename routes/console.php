<?php

use App\Models\ActivityLog;
use App\Models\ServerCheck;
use Illuminate\Support\Facades\Schedule;

Schedule::command('billing:check-servers')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('billing:sync-packages')->dailyAt('03:30');
Schedule::command('billing:check-payments')->everyFifteenMinutes()->withoutOverlapping(30);
Schedule::command('billing:fulfil-orders')->everyTenMinutes()->withoutOverlapping(10);
// Six hours is soon enough to see that a transfer has arrived.
Schedule::command('billing:sync-domains')->everySixHours()->withoutOverlapping(60);
// Every step happens once, so running it often only makes it punctual.
Schedule::command('billing:purge-vps')->dailyAt('04:30')->withoutOverlapping(60);
Schedule::command('billing:automate')->hourly()->withoutOverlapping(60);
Schedule::command('model:prune', ['--model' => [ServerCheck::class, ActivityLog::class]])->daily();

// One cron entry is enough: it also works through the queue.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=3')->everyMinute()->withoutOverlapping(5)->runInBackground();
