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
