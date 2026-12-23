<?php

namespace App\Console\Commands;

use App\Services\DailyReportService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateDailyEodReports extends Command
{
    protected $signature = 'crm:generate-daily-eod-reports {--date= : Optional YYYY-MM-DD date in Asia/Karachi}';
    protected $description = 'Generate activity-driven 6:30 PM PKT End-of-Day Draft Daily Sales Reports for active Sales Persons';

    public function handle(DailyReportService $dailyReportService): int
    {
        $dateOpt = $this->option('date');
        $pktDate = $dateOpt
            ? Carbon::parse($dateOpt, DailyReportService::TIMEZONE)
            : now(DailyReportService::TIMEZONE);

        $result = $dailyReportService->generateAutoEodDrafts($pktDate);

        $this->info(sprintf(
            'Daily EOD Reports (%s PKT): %d draft(s) generated/refreshed, %d user(s) skipped (no CRM activity today).',
            $pktDate->toDateString(),
            $result['generated'],
            $result['skipped_no_activity']
        ));

        return Command::SUCCESS;
    }
}
