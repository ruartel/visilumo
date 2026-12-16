<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('scans:recover-stale')->everyTenMinutes()->withoutOverlapping();
Schedule::command('discovery:prune-candidates')->dailyAt('03:15');
Schedule::command('scans:schedule')->hourly()->withoutOverlapping();
Schedule::command('api:reconcile')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('visilumo:prune')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('ai:recover-stale')->everyFifteenMinutes()->withoutOverlapping();
