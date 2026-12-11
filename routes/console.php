<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Alerts: new ones every hour (urgent ones are emailed at once), one summary email each morning.
// Production: a cron line runs `php artisan schedule:run` every minute. Locally: `php artisan schedule:work`.
Schedule::command('crm:alerts')->hourly()->withoutOverlapping();
Schedule::command('crm:alerts --summary')->dailyAt(config('crm.alerts.summary_time'))->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::command('crm:monthly-report')->monthlyOn(config('crm.monthly_report.day'), config('crm.monthly_report.time'))->timezone('Asia/Kolkata')->withoutOverlapping();
// Housekeeping: abandoned import files, old sign-in codes, expired trusted devices (C-5).
Schedule::command('crm:cleanup')->dailyAt('02:30')->timezone('Asia/Kolkata')->withoutOverlapping();
