<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('crm:process-schedules')->everyTenMinutes();

// Day-Shift Automated End-of-Day Sales Reports at 6:30 PM PKT (activity-driven, drafts only)
Schedule::command('crm:generate-daily-eod-reports')
    ->dailyAt('18:30')
    ->timezone('Asia/Karachi')
    ->withoutOverlapping();

// Scheduled individual periodic performance reports (strictly idempotent per person & period)
Schedule::command('crm:generate-reports --period=daily')->hourly()->withoutOverlapping();
Schedule::command('crm:generate-reports --period=weekly')->dailyAt('00:15')->timezone('Asia/Karachi')->withoutOverlapping();
Schedule::command('crm:generate-reports --period=monthly')->dailyAt('00:25')->timezone('Asia/Karachi')->withoutOverlapping();
