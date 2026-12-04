<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Dispatcher checks every 30 seconds; per-source intervals, locks and caps decide what really runs.
// Seeded sources are disabled, so nothing runs until an admin enables a source.
Illuminate\Support\Facades\Schedule::command('sources:dispatch')->everyThirtySeconds()->withoutOverlapping();
Illuminate\Support\Facades\Schedule::command('jobs:expire')->dailyAt('03:30')->withoutOverlapping();

// Notifications: user-facing digests and follow-up reminders. Mail goes through the configured mailer (log until SMTP is supplied).
Illuminate\Support\Facades\Schedule::command('notifications:send --kind=daily')->dailyAt('08:00')->withoutOverlapping();
Illuminate\Support\Facades\Schedule::command('notifications:send --kind=weekly')->weeklyOn(1, '08:00')->withoutOverlapping();
Illuminate\Support\Facades\Schedule::command('notifications:send --kind=followups')->dailyAt('07:30')->withoutOverlapping();
Illuminate\Support\Facades\Schedule::command('notifications:send --kind=alerts-daily')->dailyAt('08:10')->withoutOverlapping();
Illuminate\Support\Facades\Schedule::command('notifications:send --kind=alerts-weekly')->weeklyOn(1, '08:10')->withoutOverlapping();
Illuminate\Support\Facades\Schedule::command('notifications:send --kind=watch-alerts')->dailyAt('08:20')->withoutOverlapping();
Illuminate\Support\Facades\Schedule::command('notifications:send --kind=interviews')->hourly()->withoutOverlapping();
