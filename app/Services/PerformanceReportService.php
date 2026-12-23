<?php

namespace App\Services;

use App\Models\ContactActivity;
use App\Models\CrmNotification;
use App\Models\DealClosureRequest;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadImportRow;
use App\Models\LeadOwnershipHistory;
use App\Models\Meeting;
use App\Models\MeetingOutcome;
use App\Models\PerformanceReport;
use App\Models\ReschedulingRequest;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;

class PerformanceReportService
{
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * Resolve the CRM's configured reporting timezone cleanly.
     */
    public function getReportingTimezone(): string
    {
        $tz = trim((string) SystemSetting::get('company_timezone', config('app.timezone', 'UTC')));
        if ($tz !== '' && in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            return $tz;
        }

        return config('app.timezone', 'UTC') ?: 'UTC';
    }

    /**
     * Resolve the most recently COMPLETED daily, weekly, or monthly reporting period in the CRM reporting timezone.
     *
     * @return array{period_type: string, period_key: string, period_start_utc: Carbon, period_end_utc: Carbon, reporting_timezone: string}
     */
    public function resolveCompletedPeriod(string $periodType, ?Carbon $referenceUtc = null): array
    {
        $tz = $this->getReportingTimezone();
        $nowLocal = ($referenceUtc ? $referenceUtc->copy() : now('UTC'))->setTimezone($tz);

        return match ($periodType) {
            PerformanceReport::PERIOD_DAILY => $this->buildWindowFromLocal(
                PerformanceReport::PERIOD_DAILY,
                $nowLocal->copy()->subDay()->startOfDay(),
                $nowLocal->copy()->subDay()->endOfDay(),
                $tz
            ),
            PerformanceReport::PERIOD_WEEKLY => $this->buildWindowFromLocal(
                PerformanceReport::PERIOD_WEEKLY,
                $nowLocal->copy()->subWeek()->startOfWeek(Carbon::MONDAY)->startOfDay(),
                $nowLocal->copy()->subWeek()->endOfWeek(Carbon::SUNDAY)->endOfDay(),
                $tz
            ),
            PerformanceReport::PERIOD_MONTHLY => $this->buildWindowFromLocal(
                PerformanceReport::PERIOD_MONTHLY,
                $nowLocal->copy()->subMonthNoOverflow()->startOfMonth()->startOfDay(),
                $nowLocal->copy()->subMonthNoOverflow()->endOfMonth()->endOfDay(),
                $tz
            ),
            default => throw new \InvalidArgumentException("Unsupported performance report period '{$periodType}'."),
        };
    }

    /**
     * Resolve a specific period containing $targetDate (interpreted in the CRM reporting timezone).
     *
     * @return array{period_type: string, period_key: string, period_start_utc: Carbon, period_end_utc: Carbon, reporting_timezone: string}
     */
    public function resolvePeriodForDate(string $periodType, Carbon $targetDate): array
    {
        $tz = $this->getReportingTimezone();
        $local = $targetDate->copy()->setTimezone($tz);

        return match ($periodType) {
            PerformanceReport::PERIOD_DAILY => $this->buildWindowFromLocal(
                PerformanceReport::PERIOD_DAILY,
                $local->copy()->startOfDay(),
                $local->copy()->endOfDay(),
                $tz
            ),
            PerformanceReport::PERIOD_WEEKLY => $this->buildWindowFromLocal(
                PerformanceReport::PERIOD_WEEKLY,
                $local->copy()->startOfWeek(Carbon::MONDAY)->startOfDay(),
                $local->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay(),
                $tz
            ),
            PerformanceReport::PERIOD_MONTHLY => $this->buildWindowFromLocal(
                PerformanceReport::PERIOD_MONTHLY,
                $local->copy()->startOfMonth()->startOfDay(),
                $local->copy()->endOfMonth()->endOfDay(),
                $tz
            ),
            default => throw new \InvalidArgumentException("Unsupported performance report period '{$periodType}'."),
        };
    }

    protected function buildWindowFromLocal(string $periodType, Carbon $startLocal, Carbon $endLocal, string $tz): array
    {
        $periodKey = match ($periodType) {
            PerformanceReport::PERIOD_DAILY => $startLocal->format('Y-m-d'),
            PerformanceReport::PERIOD_WEEKLY => $startLocal->format('o-\WW'),
            PerformanceReport::PERIOD_MONTHLY => $startLocal->format('Y-m'),
        };

        return [
            'period_type' => $periodType,
            'period_key' => $periodKey,
            'period_start_utc' => $startLocal->copy()->setTimezone('UTC'),
            'period_end_utc' => $endLocal->copy()->setTimezone('UTC'),
            'reporting_timezone' => $tz,
        ];
    }

    /**
     * Generate (idempotently, strictly once per person & period) and deliver an individual Booker or Closer report.
     *
     * @return array{report: PerformanceReport, created: bool, delivered: bool}
     */
    public function generateForUser(
        User $user,
        string $periodType,
        ?array $window = null,
        bool $notifySalesHead = true
    ): array {
        $roleName = $user->role?->name;
        if (!in_array($roleName, ['booker', 'closer'], true)) {
            throw new \InvalidArgumentException('Individual periodic performance reports apply to Bookers and Closers.');
        }

        $window = $window ?? $this->resolveCompletedPeriod($periodType);

        $existing = PerformanceReport::where('user_id', $user->id)
            ->where('period_type', $window['period_type'])
            ->where('period_key', $window['period_key'])
            ->first();

        $created = false;
        if ($existing) {
            $report = $existing;
        } else {
            $metrics = $roleName === 'booker'
                ? $this->computeBookerMetrics($user, $window['period_start_utc'], $window['period_end_utc'])
                : $this->computeCloserMetrics($user, $window['period_start_utc'], $window['period_end_utc']);

            try {
                $report = PerformanceReport::create([
                    'user_id' => $user->id,
                    'role_name' => $roleName,
                    'period_type' => $window['period_type'],
                    'period_key' => $window['period_key'],
                    'period_start_utc' => $window['period_start_utc'],
                    'period_end_utc' => $window['period_end_utc'],
                    'reporting_timezone' => $window['reporting_timezone'],
                    'metrics' => $metrics,
                    'delivered_at' => null,
                ]);
                $created = true;
            } catch (QueryException $e) {
                // Concurrent worker race safety on unique(user_id, period_type, period_key)
                $report = PerformanceReport::where('user_id', $user->id)
                    ->where('period_type', $window['period_type'])
                    ->where('period_key', $window['period_key'])
                    ->firstOrFail();
            }
        }

        $delivered = false;
        if ($notifySalesHead && $report->delivered_at === null) {
            $this->deliverToSalesHead($report, $user);
            $report->update(['delivered_at' => now()]);
            $delivered = true;
        }

        return [
            'report' => $report,
            'created' => $created,
            'delivered' => $delivered,
        ];
    }

    /**
     * Automatically generate all completed daily, weekly, and/or monthly reports for every active Booker and Closer.
     * Safe to invoke repeatedly or on job retries — never creates duplicates or re-sends notifications.
     */
    public function generateAllCompletedReports(
        ?Carbon $referenceUtc = null,
        string $periodFilter = 'all',
        bool $useReferenceAsExactDate = false
    ): array {
        $periods = $periodFilter === 'all'
            ? [PerformanceReport::PERIOD_DAILY, PerformanceReport::PERIOD_WEEKLY, PerformanceReport::PERIOD_MONTHLY]
            : [$periodFilter];

        $users = User::with('role')
            ->where('status', 'active')
            ->whereHas('role', fn($q) => $q->whereIn('name', ['booker', 'closer']))
            ->orderBy('id')
            ->get();

        $summary = [
            'created' => 0,
            'skipped_existing' => 0,
            'delivered' => 0,
            'periods' => $periods,
        ];

        foreach ($periods as $periodType) {
            $window = ($useReferenceAsExactDate && $referenceUtc)
                ? $this->resolvePeriodForDate($periodType, $referenceUtc)
                : $this->resolveCompletedPeriod($periodType, $referenceUtc);

            foreach ($users as $member) {
                $result = $this->generateForUser($member, $periodType, $window, true);
                if ($result['created']) {
                    $summary['created']++;
                } else {
                    $summary['skipped_existing']++;
                }
                if ($result['delivered']) {
                    $summary['delivered']++;
                }
            }
        }

        return $summary;
    }

    /**
     * Compute individual Booker metrics strictly from existing activity, import, ownership, and meeting history.
     * Credits the Booker who performed each action; separates logged calls from phone copies & status-only changes;
     * separates reschedules & cancellations from new bookings.
     */
    public function computeBookerMetrics(User $booker, Carbon $startUtc, Carbon $endUtc): array
    {
        // 1. Leads imported by this Booker in period
        $importedLeadIds = LeadImportRow::where('status', 'imported')
            ->whereNotNull('lead_id')
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->whereHas('batch', fn($q) => $q->where('user_id', $booker->id))
            ->pluck('lead_id')
            ->unique();

        // 2. Leads assigned to this Booker in period (via ownership history or direct lead creation)
        $historyAssignedIds = LeadOwnershipHistory::where('user_id', $booker->id)
            ->whereBetween('started_at', [$startUtc, $endUtc])
            ->pluck('lead_id');

        $directCreatedIds = Lead::where('assigned_booker_id', $booker->id)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->pluck('id');

        $assignedLeadIds = $historyAssignedIds->merge($directCreatedIds)->unique();
        $importedOrAssignedCount = $importedLeadIds->merge($assignedLeadIds)->unique()->count();

        // 3. Activities performed by this Booker in period
        $activities = ContactActivity::where('user_id', $booker->id)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->get(['id', 'lead_id', 'activity_type', 'outcome', 'notes']);

        // Logged calls counted STRICTLY as activity_type = 'call' (never phone copies or status-only changes)
        $loggedCalls = $activities->where('activity_type', 'call')->count();

        // Status-only changes & status outcome breakdown
        $statusChanges = $activities->where('activity_type', 'status_change');
        $statusOutcomes = [];
        foreach ($statusChanges as $act) {
            $label = $this->extractStatusOutcomeLabel($act->outcome);
            $statusOutcomes[$label] = ($statusOutcomes[$label] ?? 0) + 1;
        }
        arsort($statusOutcomes);

        // Client responses recorded by this Booker (Interested client responses / response notes)
        $clientResponses = $activities->filter(function ($act) {
            if (in_array($act->outcome, ['client_response', 'Interested Details Saved'], true)) {
                return true;
            }
            return $act->activity_type === 'note' && str_starts_with((string) $act->notes, 'Customer Response:');
        })->count();

        // 4. New meetings booked by this Booker (counted strictly after Meeting record creation)
        $newMeetingsBooked = Meeting::where('booked_by_id', $booker->id)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->get(['id', 'lead_id', 'assigned_to_sales_head', 'qualification_status']);

        $meetingsBookedCount = $newMeetingsBooked->count();
        $meetingsQualifiedCount = $newMeetingsBooked->where('qualification_status', Meeting::QUALIFICATION_QUALIFIED)->count();
        $meetingsPendingReviewCount = $newMeetingsBooked->where('qualification_status', Meeting::QUALIFICATION_PENDING_REVIEW)->count();
        $meetingsDisqualifiedCount = $newMeetingsBooked->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFIED)->count();
        $salesHeadFallbackBookings = $newMeetingsBooked->where('assigned_to_sales_head', true)->count();

        // 5. Reschedules & Cancellations tracked SEPARATELY from new bookings (credited to acting person)
        $meetingsRescheduled = ReschedulingRequest::where('requested_by', $booker->id)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        $meetingsCancelled = Meeting::where('cancelled_by', $booker->id)
            ->where('status', 'cancelled')
            ->whereBetween('updated_at', [$startUtc, $endUtc])
            ->count();

        // 6. Distinct leads worked by this Booker in period (exclude pure phone copies so worked leads reflect genuine outreach)
        $workedLeadIds = $activities
            ->reject(fn($a) => $a->activity_type === 'other' && $a->outcome === 'phone_copied')
            ->pluck('lead_id')
            ->merge($newMeetingsBooked->pluck('lead_id'))
            ->filter()
            ->unique();

        // 7. Distinct phone copies (tracked separately from logged calls & status-only moves)
        $phoneCopiesCount = $activities->filter(fn($a) => $a->activity_type === 'other' && $a->outcome === 'phone_copied')->count();

        // 8. Period Gamification progress (reconciles directly with dashboards & history)
        $gamification = app(GamificationService::class)->getPeriodGamificationSnapshot($booker, $startUtc, $endUtc);
        $phoneCopiesCount = max($phoneCopiesCount, (int) ($gamification['phone_copies'] ?? 0));

        return [
            'leads_imported' => $importedLeadIds->count(),
            'leads_assigned' => $assignedLeadIds->count(),
            'leads_imported_or_assigned' => $importedOrAssignedCount,
            'leads_worked' => $workedLeadIds->count(),
            'logged_calls' => $loggedCalls,
            'phone_copies' => $phoneCopiesCount,
            'client_responses' => $clientResponses,
            'status_changes' => $statusChanges->count(),
            'status_outcomes' => $statusOutcomes,
            'meetings_booked' => $meetingsBookedCount,
            'meetings_qualified' => $meetingsQualifiedCount,
            'meetings_pending_review' => $meetingsPendingReviewCount,
            'meetings_disqualified' => $meetingsDisqualifiedCount,
            'sales_head_fallback_bookings' => $salesHeadFallbackBookings,
            'meetings_rescheduled' => $meetingsRescheduled,
            'meetings_cancelled' => $meetingsCancelled,
            'gamification' => $gamification,
        ];
    }

    /**
     * Compute individual Closer metrics strictly from existing activity, follow-up, and meeting history.
     * Credits the Closer who performed each action; separates logged calls from status changes;
     * tracks reschedules & cancellations separately from new/follow-up bookings.
     */
    public function computeCloserMetrics(User $closer, Carbon $startUtc, Carbon $endUtc): array
    {
        // 1. Assigned leads & meetings
        $assignedLeadsCount = Lead::where('assigned_closer_id', $closer->id)
            ->whereBetween('updated_at', [$startUtc, $endUtc])
            ->count();

        $assignedMeetings = Meeting::with('attendance')
            ->where('closer_id', $closer->id)
            ->where(function ($q) use ($startUtc, $endUtc) {
                $q->whereBetween('created_at', [$startUtc, $endUtc])
                  ->orWhereBetween('scheduled_start_utc', [$startUtc, $endUtc]);
            })
            ->get();

        $assignedMeetingsCount = $assignedMeetings->count();

        // 2. Activities performed by this Closer in period
        $activities = ContactActivity::where('user_id', $closer->id)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->get(['id', 'lead_id', 'activity_type', 'outcome', 'notes']);

        // Logged calls strictly activity_type = 'call'
        $loggedCalls = $activities->where('activity_type', 'call')->count();

        // Follow-ups created or completed by this Closer in period
        $followUpsCreated = FollowUp::where('created_by', $closer->id)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        $followUpsCompleted = FollowUp::where('assigned_to', $closer->id)
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$startUtc, $endUtc])
            ->count();

        $followUpsTotal = FollowUp::where(function ($q) use ($closer, $startUtc, $endUtc) {
            $q->where(fn($a) => $a->where('created_by', $closer->id)->whereBetween('created_at', [$startUtc, $endUtc]))
              ->orWhere(fn($b) => $b->where('assigned_to', $closer->id)->whereBetween('completed_at', [$startUtc, $endUtc]))
              ->orWhere(fn($c) => $c->where('assigned_to', $closer->id)->whereBetween('created_at', [$startUtc, $endUtc]));
        })->count();

        // Status outcomes recorded by this Closer
        $statusChanges = $activities->where('activity_type', 'status_change');
        $statusOutcomes = [];
        foreach ($statusChanges as $act) {
            $label = $this->extractStatusOutcomeLabel($act->outcome);
            $statusOutcomes[$label] = ($statusOutcomes[$label] ?? 0) + 1;
        }
        arsort($statusOutcomes);

        // Meeting outcomes recorded in period
        $meetingOutcomesRows = MeetingOutcome::where('closer_id', $closer->id)
            ->whereBetween('recorded_at', [$startUtc, $endUtc])
            ->get();

        $meetingOutcomeBreakdown = [];
        foreach ($meetingOutcomesRows as $mo) {
            $label = ucwords(str_replace('_', ' ', (string) $mo->outcome));
            $meetingOutcomeBreakdown[$label] = ($meetingOutcomeBreakdown[$label] ?? 0) + 1;
        }
        arsort($meetingOutcomeBreakdown);

        // Client responses captured by this Closer (activity responses + non-empty meeting client_feedback)
        $activityResponses = $activities->filter(function ($act) {
            return in_array($act->outcome, ['client_response', 'Interested Details Saved'], true)
                || ($act->activity_type === 'note' && str_starts_with((string) $act->notes, 'Customer Response:'));
        })->count();
        $feedbackResponses = $meetingOutcomesRows->filter(fn($mo) => trim((string) $mo->client_feedback) !== '')->count();
        $clientResponses = $activityResponses + $feedbackResponses;

        // Meeting activity breakdown (held, no-shows, new follow-up bookings, reschedules, cancellations)
        $meetingsHeld = $assignedMeetings->filter(
            fn($m) => $m->scheduled_start_utc
                && $m->scheduled_start_utc->between($startUtc, $endUtc)
                && $m->attendance?->overall_status === 'meeting_held'
        )->count();

        $clientNoShows = $assignedMeetings->filter(
            fn($m) => $m->scheduled_start_utc
                && $m->scheduled_start_utc->between($startUtc, $endUtc)
                && $m->attendance?->overall_status === 'client_no_show'
        )->count();

        $followUpMeetingsBooked = Meeting::where(function ($q) use ($closer) {
            $q->where('closer_id', $closer->id)->orWhere('booked_by_id', $closer->id);
        })
            ->where('is_first_meeting', false)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        // Reschedules & Cancellations tracked SEPARATELY from bookings
        $meetingsRescheduled = ReschedulingRequest::where(function ($q) use ($closer) {
            $q->where('requested_by', $closer->id)
              ->orWhere(function ($sub) use ($closer) {
                  $sub->whereIn('status', ['admin_approved', 'booker_accepted_alternative'])
                      ->whereHas('meeting', fn($mq) => $mq->where('closer_id', $closer->id));
              });
        })
            ->whereBetween('updated_at', [$startUtc, $endUtc])
            ->count();

        $meetingsCancelled = Meeting::where('cancelled_by', $closer->id)
            ->where('status', 'cancelled')
            ->whereBetween('updated_at', [$startUtc, $endUtc])
            ->count();

        // Deals activity
        $dealsSubmitted = DealClosureRequest::where('closer_id', $closer->id)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        $dealsApproved = DealClosureRequest::where('closer_id', $closer->id)
            ->where('status', 'admin_approved')
            ->whereBetween('admin_reviewed_at', [$startUtc, $endUtc])
            ->count();

        $approvedRevenue = (float) DealClosureRequest::where('closer_id', $closer->id)
            ->where('status', 'admin_approved')
            ->whereBetween('admin_reviewed_at', [$startUtc, $endUtc])
            ->sum('deal_amount');

        $gamification = app(GamificationService::class)->getPeriodGamificationSnapshot($closer, $startUtc, $endUtc);

        return [
            'assigned_leads' => $assignedLeadsCount,
            'assigned_meetings' => $assignedMeetingsCount,
            'logged_calls' => $loggedCalls,
            'follow_ups_created' => $followUpsCreated,
            'follow_ups_completed' => $followUpsCompleted,
            'follow_ups_total' => $followUpsTotal,
            'client_responses' => $clientResponses,
            'status_changes' => $statusChanges->count(),
            'status_outcomes' => $statusOutcomes,
            'meetings_held' => $meetingsHeld,
            'client_no_shows' => $clientNoShows,
            'follow_up_meetings_booked' => $followUpMeetingsBooked,
            'meetings_rescheduled' => $meetingsRescheduled,
            'meetings_cancelled' => $meetingsCancelled,
            'meeting_outcomes' => $meetingOutcomeBreakdown,
            'deals_submitted' => $dealsSubmitted,
            'deals_approved' => $dealsApproved,
            'approved_revenue' => $approvedRevenue,
            'gamification' => $gamification,
        ];
    }

    /**
     * Deliver generated report to all active Sales Head (Admin) users strictly once via existing CRM notification flow.
     */
    protected function deliverToSalesHead(PerformanceReport $report, User $member): void
    {
        $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))
            ->where('status', 'active')
            ->get();

        $periodTitle = ucfirst($report->period_type);
        $roleLabel = ucfirst($report->role_name);
        $metrics = $report->metrics ?? [];

        $summaryLine = $report->role_name === 'booker'
            ? sprintf(
                '%d leads, %d worked, %d calls, %d responses, %d meetings booked.',
                (int) ($metrics['leads_imported_or_assigned'] ?? 0),
                (int) ($metrics['leads_worked'] ?? 0),
                (int) ($metrics['logged_calls'] ?? 0),
                (int) ($metrics['client_responses'] ?? 0),
                (int) ($metrics['meetings_booked'] ?? 0)
            )
            : sprintf(
                '%d assigned meetings, %d calls, %d follow-ups, %d held, %d deals approved.',
                (int) ($metrics['assigned_meetings'] ?? 0),
                (int) ($metrics['logged_calls'] ?? 0),
                (int) ($metrics['follow_ups_total'] ?? 0),
                (int) ($metrics['meetings_held'] ?? 0),
                (int) ($metrics['deals_approved'] ?? 0)
            );

        $reportUrl = route('reports.periodic.show', $report->id);

        foreach ($admins as $admin) {
            $dedupeKey = "perf_report:{$report->period_type}:{$report->period_key}:user:{$member->id}:admin:{$admin->id}";

            // Lifetime idempotency guard (prevents duplicates even if retried >6h later)
            if (CrmNotification::where('user_id', $admin->id)->where('dedupe_key', $dedupeKey)->exists()) {
                continue;
            }

            $this->notificationService->sendInApp(
                $admin,
                "{$periodTitle} {$roleLabel} Report: {$member->name} ({$report->period_label})",
                "{$member->name} ({$roleLabel}) — {$summaryLine}",
                'performance_report',
                $reportUrl,
                [
                    'performance_report_id' => $report->id,
                    'subject_user_id' => $member->id,
                    'period_type' => $report->period_type,
                    'period_key' => $report->period_key,
                    'system_generated' => true,
                ],
                null,
                'info',
                'general',
                $dedupeKey
            );
        }
    }

    protected function extractStatusOutcomeLabel(?string $rawOutcome): string
    {
        $raw = trim((string) $rawOutcome);
        if ($raw === '') {
            return 'Status Updated';
        }
        if (str_contains($raw, '->')) {
            $parts = explode('->', $raw);
            return trim((string) end($parts)) ?: 'Status Updated';
        }

        return ucwords(str_replace('_', ' ', $raw));
    }
}
