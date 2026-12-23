<?php

namespace App\Console\Commands;

use App\Jobs\SendMeetingReminderJob;
use App\Models\FollowUp;
use App\Models\MeetingReminder;
use App\Services\AchievementService;
use App\Services\GamificationService;
use App\Services\LeadOwnershipService;
use App\Services\LeaderboardService;
use App\Services\NotificationService;
use App\Services\NotInterestedService;
use App\Services\PerformanceReportService;
use Illuminate\Console\Command;

class ProcessCrmSchedules extends Command
{
    protected $signature = 'crm:process-schedules';
    protected $description = 'Process two-month ownership expiries, not-interested restriction expiries, pending meeting reminders, leaderboard snapshots, automated achievements, and periodic performance reports';

    public function handle(
        LeadOwnershipService $ownershipService,
        NotInterestedService $notInterestedService,
        LeaderboardService $leaderboardService,
        AchievementService $achievementService,
        NotificationService $notificationService,
        PerformanceReportService $performanceReportService
    ): int {
        $this->info('Starting CRM Scheduled Processing...');

        // 1. Evaluate expired Not Interested restrictions
        $releasedNI = $notInterestedService->releaseExpiredRestrictions();
        $this->info("Released {$releasedNI} expired Not Interested restrictions.");

        // 2. Evaluate expired Booker ownerships (Two-Month Rule with active activity retention)
        $releasedOwners = $ownershipService->evaluateExpiredOwnerships();
        $this->info("Evaluated two-month ownership rule. Released {$releasedOwners} unworked leads.");

        // 3. Dispatch pending meeting reminders
        $pendingReminders = MeetingReminder::where('status', 'pending')
            ->where('scheduled_at_utc', '<=', now())
            ->get();

        $reminderCount = 0;
        foreach ($pendingReminders as $reminder) {
            SendMeetingReminderJob::dispatch($reminder);
            $reminderCount++;
        }
        $this->info("Dispatched {$reminderCount} meeting reminder jobs.");

        // 3b. Send due follow-up reminders (idempotent per day via dedupe_key)
        $dueFollowUps = FollowUp::with(['lead', 'assignedUser'])
            ->where('status', 'pending')
            ->whereNotNull('due_date')
            ->where('due_date', '<=', now()->addHours(2))
            ->get();
        $fuCount = 0;
        foreach ($dueFollowUps as $fu) {
            $notificationService->notifyFollowUpReminder($fu);
            $fuCount++;
        }
        $this->info("Processed {$fuCount} due follow-up reminders.");

        // 4. Capture current weekly & monthly leaderboard snapshots
        $weeklySnaps = $leaderboardService->captureSnapshots('weekly');
        $monthlySnaps = $leaderboardService->captureSnapshots('monthly');
        $this->info("Updated leaderboard snapshots (weekly: {$weeklySnaps}, monthly: {$monthlySnaps}).");

        // 5. Automatically evaluate verified achievements, missions & levels for active Bookers & Closers
        $unlocked = $achievementService->evaluateAllUsers();
        $gamUnlocked = app(GamificationService::class)->evaluateAllUsers();
        $this->info("Evaluated achievements across team. Unlocked {$unlocked} new achievements and {$gamUnlocked} gamification milestones.");

        // 6. Generate completed daily, weekly, and monthly individual Booker & Closer reports (strictly idempotent)
        $reportSummary = $performanceReportService->generateAllCompletedReports();
        $this->info("Periodic reports: {$reportSummary['created']} created, {$reportSummary['delivered']} delivered to Sales Head.");

        $this->info('CRM Scheduled Processing Completed Successfully.');
        return Command::SUCCESS;
    }
}
