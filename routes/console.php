<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The daily automatic backup: checked every minute, runs once its time has come
// (Backup & Restore > schedule). Needs `php artisan schedule:work` running on the
// store computer (README, Installing at the store).
Schedule::command('okaynauto:backup')->everyMinute()->withoutOverlapping();
