<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('scans:recover-stale')->everyTenMinutes()->withoutOverlapping();
Schedule::command('discovery:prune-candidates')->dailyAt('03:15');
