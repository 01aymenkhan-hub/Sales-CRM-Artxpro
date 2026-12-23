<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('crm:process-schedules')->everyTenMinutes();

// Scheduled individual performance reports (strictly idempotent per person & period in CRM reporting timezone)
Schedule::command('crm:generate-reports --period=daily')->hourly()->withoutOverlapping();
Schedule::command('crm:generate-reports --period=weekly')->dailyAt('00:15')->withoutOverlapping();
Schedule::command('crm:generate-reports --period=monthly')->dailyAt('00:25')->withoutOverlapping();
