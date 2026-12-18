<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Requires Laravel scheduler cron (`* * * * * php artisan schedule:run`) on VPS/hosting.
// On shared hosting without cron daemon access, invoke `php artisan billing:process-cycles` manually.
Schedule::command('billing:process-cycles')->hourly()->withoutOverlapping();
