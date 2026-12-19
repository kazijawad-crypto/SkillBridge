<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('milestones:detect-overdue')->daily();
Schedule::command('notifications:send-deadlines')->hourly()->withoutOverlapping();
Schedule::command('projects:refresh-risk')->hourly()->withoutOverlapping();
Schedule::command('saved-searches:send-alerts')->everyFiveMinutes()->withoutOverlapping();
