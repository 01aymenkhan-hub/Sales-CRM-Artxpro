<?php

namespace App\Console\Commands;

use App\Models\PerformanceReport;
use App\Services\PerformanceReportService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GeneratePerformanceReports extends Command
{
    protected $signature = 'crm:generate-reports
        {--period=all : Report period to generate (daily, weekly, monthly, or all)}
        {--date= : Optional reference date (YYYY-MM-DD in CRM reporting timezone) to generate that exact period}';

    protected $description = 'Generate individual daily, weekly, and monthly Booker & Closer performance reports and deliver them once to Sales Head';

    public function handle(PerformanceReportService $reportService): int
    {
        $period = strtolower(trim((string) $this->option('period')));
        $allowed = ['all', PerformanceReport::PERIOD_DAILY, PerformanceReport::PERIOD_WEEKLY, PerformanceReport::PERIOD_MONTHLY];

        if (!in_array($period, $allowed, true)) {
            $this->error("Invalid --period '{$period}'. Allowed: all, daily, weekly, monthly.");
            return Command::FAILURE;
        }

        $dateOpt = trim((string) $this->option('date'));
        $referenceUtc = null;
        $useExactDate = false;

        if ($dateOpt !== '') {
            try {
                $tz = $reportService->getReportingTimezone();
                $referenceUtc = Carbon::createFromFormat('Y-m-d', $dateOpt, $tz)->startOfDay()->setTimezone('UTC');
                $useExactDate = true;
            } catch (\Throwable $e) {
                $this->error("Invalid --date '{$dateOpt}'. Expected format YYYY-MM-DD.");
                return Command::FAILURE;
            }
        }

        $summary = $reportService->generateAllCompletedReports($referenceUtc, $period, $useExactDate);

        $this->info(sprintf(
            'Performance reports processed [%s] (TZ: %s): %d created, %d already existed, %d delivered to Sales Head.',
            implode(', ', $summary['periods']),
            $reportService->getReportingTimezone(),
            $summary['created'],
            $summary['skipped_existing'],
            $summary['delivered']
        ));

        return Command::SUCCESS;
    }
}
