<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Runs a database backup requested from /admin/backups (or database:backup).
Schedule::command('database:run-backups')->everyMinute()->withoutOverlapping(120)->runInBackground();

// Nightly backup at 3am Toronto time; skipped if one is already pending or running.
Schedule::command('database:backup', ['--requested-by' => 'Nightly schedule'])->dailyAt('03:00')->timezone('America/Toronto');
