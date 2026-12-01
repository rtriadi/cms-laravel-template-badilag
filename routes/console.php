<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Dijalankan oleh cron `php artisan schedule:run` yang dijelaskan di README.
// Backup harian memakai mode database saja agar ringkas di shared hosting; aktifkan BACKUP_WEEKLY_FULL=true di .env untuk arsip berkas mingguan.
Schedule::command('backup:run --only-db --disable-notifications')->dailyAt('02:00')->withoutOverlapping();
if ((bool) config('satker.backup.weekly_full', false)) {
    Schedule::command('backup:run --disable-notifications')->weeklyOn(0, '02:15')->withoutOverlapping();
}
Schedule::command('backup:clean --disable-notifications')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('cms:prune-trash')->dailyAt('03:15')->withoutOverlapping();
Schedule::command('cms:sync-sipeta')->dailyAt('03:45')->withoutOverlapping();
Schedule::command('activitylog:clean')->weeklyOn(1, '03:30')->withoutOverlapping();
Schedule::command('cms:check-update')->twiceDaily(4, 16)->withoutOverlapping();
Schedule::command('cms:process-update-queue')->everyMinute()->withoutOverlapping(15);
Schedule::command('cms:process-update-queue --auto')->dailyAt('02:30')->withoutOverlapping(15);
