<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ContactActivity;
use App\Models\DailySalesReport;
use App\Models\DealClosureRequest;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\ProjectUpdate;
use App\Models\User;
use App\Models\WhatsAppMessage;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Compiles, drafts, notifies, and submits automated End-of-Day (6:30 PM PKT) Daily Sales Reports.
 * Strictly activity-driven (works on any active workday including weekend overtime; skips inactive days).
 */
class DailyReportService
{
    public const TIMEZONE = 'Asia/Karachi';

    public function __construct(
        protected NotificationService $notificationService,
        protected SlackService $slackService
    ) {}

    /**
     * Check whether a Sales Person had ANY logged CRM activity on a given PKT date.
     */
    public function hasActivityOnDate(User $user, Carbon $pktDate): bool
    {
        [$startUtc, $endUtc] = $this->pktDateRangeUtc($pktDate);

        if (ContactActivity::where('user_id', $user->id)->whereBetween('created_at', [$startUtc, $endUtc])->exists()) {
            return true;
        }
        if (WhatsAppMessage::where('sent_by_user_id', $user->id)->where('direction', 'outbound')->whereBetween('sent_at', [$startUtc, $endUtc])->exists()) {
            return true;
        }
        if (Meeting::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('booked_by_id', $user->id))->whereBetween('created_at', [$startUtc, $endUtc])->exists()) {
            return true;
        }
        if (DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id))->whereBetween('created_at', [$startUtc, $endUtc])->exists()) {
            return true;
        }
        if (Lead::where(fn($q) => $q->where('assigned_sales_person_id', $user->id)->orWhere('assigned_booker_id', $user->id))->whereBetween('created_at', [$startUtc, $endUtc])->exists()) {
            return true;
        }
        if (FollowUp::where('assigned_to', $user->id)->whereBetween('updated_at', [$startUtc, $endUtc])->exists()) {
            return true;
        }
        if (ProjectUpdate::where('user_id', $user->id)->whereBetween('created_at', [$startUtc, $endUtc])->exists()) {
            return true;
        }
        if (AuditLog::where('user_id', $user->id)->whereBetween('created_at', [$startUtc, $endUtc])->exists()) {
            return true;
        }

        return false;
    }

    /**
     * Auto-compute all 13 Day-Shift Daily Sales Report fields strictly from CRM + WhatsApp logs.
     *
     * @return array<string, int>
     */
    public function computeAutoMetrics(User $user, Carbon $pktDate): array
    {
        [$startUtc, $endUtc] = $this->pktDateRangeUtc($pktDate);

        // WhatsApp follow-ups: outbound CRM/echo WhatsApp messages + contact_activities of type whatsapp
        $waOutboundChats = WhatsAppMessage::where('sent_by_user_id', $user->id)
            ->where('direction', 'outbound')
            ->whereBetween('sent_at', [$startUtc, $endUtc])
            ->distinct('conversation_id')
            ->count('conversation_id');

        $waLoggedActivities = ContactActivity::where('user_id', $user->id)
            ->where('activity_type', 'whatsapp')
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        $whatsappFollowups = max($waOutboundChats, $waLoggedActivities);

        // Calls
        $calls = ContactActivity::where('user_id', $user->id)
            ->where('activity_type', 'call')
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        // Emails
        $emails = ContactActivity::where('user_id', $user->id)
            ->where('activity_type', 'email')
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        // Meetings Scheduled (created today, non-cancelled)
        $meetingsScheduled = Meeting::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('booked_by_id', $user->id))
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        // Meetings Attended / Done (scheduled today and held)
        $meetingsAttended = Meeting::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id))
            ->where('status', '!=', 'cancelled')
            ->whereBetween('scheduled_start_utc', [$startUtc, $endUtc])
            ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held')->orWhere('closer_attended', true))
            ->count();

        // Proposals (proposal follow-ups + status changes to proposal_sent/requested + deals submitted today)
        $proposalFollowUps = FollowUp::where(fn($q) => $q->where('assigned_to', $user->id)->orWhere('created_by', $user->id))
            ->where('task_type', 'proposal')
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        $proposalStatusMoves = ContactActivity::where('user_id', $user->id)
            ->where('activity_type', 'status_change')
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->where(fn($q) => $q->where('outcome', 'like', '%Proposal Sent%')->orWhere('outcome', 'like', '%proposal_sent%'))
            ->count();

        $dealsSubmitted = DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id))
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        $proposals = max($dealsSubmitted, $proposalFollowUps + $proposalStatusMoves);

        // Contracts (Deals Won today via payment receipt confirmation)
        $contracts = DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id))
            ->won()
            ->whereBetween('won_at', [$startUtc, $endUtc])
            ->count();

        return [
            'linkedin_followups' => 0,
            'linkedin_connections' => 0,
            'whatsapp_followups' => $whatsappFollowups,
            'calls' => $calls,
            'emails' => $emails,
            'meetings_attended' => $meetingsAttended,
            'meetings_scheduled' => $meetingsScheduled,
            'proposals' => $proposals,
            'tender' => 0,
            'contract' => $contracts,
            'whatsapp_channel_update' => 0,
            'whatsapp_story_update' => 0,
            'sales_letters' => 0,
        ];
    }

    /**
     * Generate or refresh a DRAFT Daily Sales Report for a specific user & PKT date.
     * Never overwrites a report that has already been submitted!
     */
    public function generateDraftForUser(
        User $user,
        ?Carbon $pktDate = null,
        string $source = 'auto_630pm',
        bool $notifyUser = true
    ): DailySalesReport {
        $date = ($pktDate ? $pktDate->copy() : now(self::TIMEZONE))->setTimezone(self::TIMEZONE)->startOfDay();
        $dateStr = $date->toDateString();

        $existing = DailySalesReport::where('user_id', $user->id)
            ->whereDate('report_date', $dateStr)
            ->first();

        $autoMetrics = $this->computeAutoMetrics($user, $date);

        if ($existing) {
            if ($existing->isSubmitted()) {
                return $existing;
            }

            // Merge fresh auto metrics into draft without erasing user's manual edits on manual fields
            $currentFinal = $existing->final_metrics ?? $autoMetrics;
            foreach (DailySalesReport::CORE_FIELDS as $key => $meta) {
                if ($meta['auto'] && ($currentFinal[$key] ?? 0) === ($existing->auto_metrics[$key] ?? 0)) {
                    $currentFinal[$key] = $autoMetrics[$key];
                } elseif (!array_key_exists($key, $currentFinal)) {
                    $currentFinal[$key] = $autoMetrics[$key];
                }
            }

            $existing->update([
                'auto_metrics' => $autoMetrics,
                'final_metrics' => $currentFinal,
                'generated_at' => now(),
            ]);

            if ($notifyUser && !$existing->reminder_sent_at) {
                $this->notificationService->notifyDailyReportDraftReady($existing);
                $existing->update(['reminder_sent_at' => now()]);
            }

            return $existing->fresh();
        }

        $report = DailySalesReport::create([
            'user_id' => $user->id,
            'report_date' => $dateStr,
            'status' => DailySalesReport::STATUS_DRAFT,
            'generation_mode' => $source === 'manual' ? 'manual' : 'auto',
            'auto_metrics' => $autoMetrics,
            'final_metrics' => $autoMetrics,
            'custom_addons' => [],
            'generated_at' => now(),
            'reminder_sent_at' => $notifyUser ? now() : null,
        ]);

        if ($notifyUser) {
            $this->notificationService->notifyDailyReportDraftReady($report);
        }

        return $report;
    }

    /**
     * Run at 6:30 PM PKT daily — generates drafts ONLY for Sales Persons who had activity today.
     *
     * @return array{generated: int, skipped_no_activity: int}
     */
    public function generateAutoEodDrafts(?Carbon $pktDate = null): array
    {
        $date = ($pktDate ? $pktDate->copy() : now(self::TIMEZONE))->setTimezone(self::TIMEZONE)->startOfDay();

        $salesPersons = User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))
            ->where('status', 'active')
            ->get();

        $generated = 0;
        $skipped = 0;

        foreach ($salesPersons as $person) {
            if (!$this->hasActivityOnDate($person, $date)) {
                $skipped++;
                continue;
            }

            $this->generateDraftForUser($person, $date, 'auto_630pm', true);
            $generated++;
        }

        return ['generated' => $generated, 'skipped_no_activity' => $skipped];
    }

    /**
     * Save manual edits + custom off-system entries onto a draft report.
     */
    public function saveEdits(DailySalesReport $report, array $metricsInput, array $customEntries, ?string $notes = null): DailySalesReport
    {
        $cleanFinal = [];
        foreach (DailySalesReport::CORE_FIELDS as $key => $meta) {
            $cleanFinal[$key] = max(0, (int) ($metricsInput[$key] ?? 0));
        }

        $cleanCustom = [];
        foreach ($customEntries as $entry) {
            $label = trim((string) ($entry['label'] ?? $entry['title'] ?? ''));
            $value = trim((string) ($entry['value'] ?? $entry['notes'] ?? ''));
            if ($label !== '') {
                $cleanCustom[] = [
                    'title' => $label,
                    'notes' => $value !== '' ? $value : 'Done',
                    'label' => $label,
                    'value' => $value !== '' ? $value : 'Done',
                ];
            }
        }

        $report->update([
            'final_metrics' => $cleanFinal,
            'custom_addons' => $cleanCustom,
            'summary_notes' => $notes !== null ? trim($notes) : $report->summary_notes,
        ]);

        return $report->fresh();
    }

    /**
     * Explicitly submit the report to Sales Head (and Slack channel) — NEVER auto-submitted without user review.
     */
    public function submitReport(DailySalesReport $report, User $actor): DailySalesReport
    {
        $report->update([
            'status' => DailySalesReport::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        $fresh = $report->fresh(['user']);
        $this->notificationService->notifyDailyReportSubmitted($fresh, $actor);
        $this->slackService->notifyDailyReportSubmitted($fresh);

        AuditService::log('daily_sales_report_submitted', $fresh, null, [
            'report_date' => $fresh->report_date->toDateString(),
            'final_metrics' => $fresh->final_metrics,
        ], $actor);

        return $fresh;
    }

    /**
     * Find any unsubmitted Draft reports for a user (including forgotten previous-day drafts on next login/refresh!).
     */
    public function getPendingDraftsForUser(User $user): Collection
    {
        return DailySalesReport::where('user_id', $user->id)
            ->where('status', DailySalesReport::STATUS_DRAFT)
            ->orderByDesc('report_date')
            ->get();
    }

    protected function pktDateRangeUtc(Carbon $pktDate): array
    {
        $localStart = $pktDate->copy()->setTimezone(self::TIMEZONE)->startOfDay();
        $localEnd = $pktDate->copy()->setTimezone(self::TIMEZONE)->endOfDay();

        return [
            $localStart->copy()->setTimezone('UTC'),
            $localEnd->copy()->setTimezone('UTC'),
        ];
    }
}
