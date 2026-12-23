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
use App\Models\WhatsAppMessage;
use Carbon\Carbon;
use Illuminate\Database\QueryException;

class PerformanceReportService
{
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    public function getReportingTimezone(): string
    {
        $tz = trim((string) SystemSetting::get('company_timezone', config('app.timezone', 'Asia/Karachi')));
        if ($tz !== '' && in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            return $tz;
        }

        return 'Asia/Karachi';
    }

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

    public function generateForUser(
        User $user,
        string $periodType,
        ?array $window = null,
        bool $notifySalesHead = true
    ): array {
        $roleName = $user->role?->name;
        if ($roleName !== 'sales_person') {
            throw new \InvalidArgumentException('Individual periodic performance reports apply to Sales Persons.');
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
            $metrics = $this->computeSalesPersonMetrics($user, $window['period_start_utc'], $window['period_end_utc']);

            try {
                $report = PerformanceReport::create([
                    'user_id' => $user->id,
                    'role_name' => 'sales_person',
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
            ->whereHas('role', fn($q) => $q->where('name', 'sales_person'))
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
     * Unified Day-Shift Sales Person periodic report metrics (zero gamification, zero qualification review).
     */
    public function computeSalesPersonMetrics(User $person, Carbon $startUtc, Carbon $endUtc): array
    {
        $importedLeadIds = LeadImportRow::where('status', 'imported')
            ->whereNotNull('lead_id')
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->whereHas('batch', fn($q) => $q->where('user_id', $person->id))
            ->pluck('lead_id')
            ->unique();

        $historyAssignedIds = LeadOwnershipHistory::where('user_id', $person->id)
            ->whereBetween('started_at', [$startUtc, $endUtc])
            ->pluck('lead_id');

        $directCreatedIds = Lead::where(fn($q) => $q->where('assigned_sales_person_id', $person->id)->orWhere('assigned_booker_id', $person->id))
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->pluck('id');

        $assignedLeadIds = $historyAssignedIds->merge($directCreatedIds)->unique();
        $importedOrAssignedCount = $importedLeadIds->merge($assignedLeadIds)->unique()->count();

        $activities = ContactActivity::where('user_id', $person->id)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->get(['id', 'lead_id', 'activity_type', 'outcome', 'notes']);

        $loggedCalls = $activities->where('activity_type', 'call')->count();
        $loggedEmails = $activities->where('activity_type', 'email')->count();
        $whatsappMessagesSent = WhatsAppMessage::where('sent_by_user_id', $person->id)
            ->where('direction', 'outbound')
            ->whereBetween('sent_at', [$startUtc, $endUtc])
            ->count();

        $statusChanges = $activities->where('activity_type', 'status_change');
        $statusOutcomes = [];
        foreach ($statusChanges as $act) {
            $label = $this->extractStatusOutcomeLabel($act->outcome);
            $statusOutcomes[$label] = ($statusOutcomes[$label] ?? 0) + 1;
        }
        arsort($statusOutcomes);

        $clientResponses = $activities->filter(function ($act) {
            return in_array($act->outcome, ['client_response', 'Interested Details Saved'], true)
                || ($act->activity_type === 'note' && str_starts_with((string) $act->notes, 'Customer Response:'));
        })->count();

        $meetingsBooked = Meeting::where(fn($q) => $q->where('sales_person_id', $person->id)->orWhere('booked_by_id', $person->id))
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->get(['id', 'lead_id', 'meeting_mode']);

        $meetingsHeld = Meeting::where(fn($q) => $q->where('sales_person_id', $person->id)->orWhere('closer_id', $person->id))
            ->where('status', '!=', 'cancelled')
            ->whereBetween('scheduled_start_utc', [$startUtc, $endUtc])
            ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held')->orWhere('closer_attended', true))
            ->count();

        $meetingsRescheduled = ReschedulingRequest::where('requested_by', $person->id)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        $meetingsCancelled = Meeting::where('cancelled_by', $person->id)
            ->where('status', 'cancelled')
            ->whereBetween('updated_at', [$startUtc, $endUtc])
            ->count();

        $followUpsCompleted = FollowUp::where('assigned_to', $person->id)
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$startUtc, $endUtc])
            ->count();

        $wonDealsQuery = DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $person->id)->orWhere('closer_id', $person->id))
            ->won()
            ->whereBetween('won_at', [$startUtc, $endUtc]);

        $dealsSubmitted = DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $person->id)->orWhere('closer_id', $person->id))
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        $dealsWon = (clone $wonDealsQuery)->count();
        $totalRevenue = (float) (clone $wonDealsQuery)->sum('deal_amount');
        $newClientRevenue = (float) (clone $wonDealsQuery)->where('client_type', 'new_client')->sum('deal_amount');
        $existingClientRevenue = (float) (clone $wonDealsQuery)->where('client_type', 'existing_client')->sum('deal_amount');

        $workedLeadIds = $activities
            ->reject(fn($a) => $a->activity_type === 'other' && $a->outcome === 'phone_copied')
            ->pluck('lead_id')
            ->merge($meetingsBooked->pluck('lead_id'))
            ->filter()
            ->unique();

        return [
            'leads_imported' => $importedLeadIds->count(),
            'leads_assigned' => $assignedLeadIds->count(),
            'leads_imported_or_assigned' => $importedOrAssignedCount,
            'leads_worked' => $workedLeadIds->count(),
            'logged_calls' => $loggedCalls,
            'logged_emails' => $loggedEmails,
            'whatsapp_messages_sent' => $whatsappMessagesSent,
            'client_responses' => $clientResponses,
            'status_changes' => $statusChanges->count(),
            'status_outcomes' => $statusOutcomes,
            'meetings_booked' => $meetingsBooked->count(),
            'online_meetings_booked' => $meetingsBooked->where('meeting_mode', 'online')->count(),
            'physical_meetings_booked' => $meetingsBooked->where('meeting_mode', 'physical')->count(),
            'meetings_held' => $meetingsHeld,
            'meetings_rescheduled' => $meetingsRescheduled,
            'meetings_cancelled' => $meetingsCancelled,
            'follow_ups_completed' => $followUpsCompleted,
            'deals_submitted' => $dealsSubmitted,
            'deals_won' => $dealsWon,
            'deals_approved' => $dealsWon,
            'approved_revenue' => round($totalRevenue, 2),
            'new_client_revenue' => round($newClientRevenue, 2),
            'existing_client_revenue' => round($existingClientRevenue, 2),
        ];
    }

    protected function deliverToSalesHead(PerformanceReport $report, User $member): void
    {
        $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))
            ->where('status', 'active')
            ->get();

        $periodTitle = ucfirst($report->period_type);
        $metrics = $report->metrics ?? [];

        $summaryLine = sprintf(
            '%d leads, %d calls, %d WA msgs, %d meetings booked, %d held, %d deals won.',
            (int) ($metrics['leads_imported_or_assigned'] ?? 0),
            (int) ($metrics['logged_calls'] ?? 0),
            (int) ($metrics['whatsapp_messages_sent'] ?? 0),
            (int) ($metrics['meetings_booked'] ?? 0),
            (int) ($metrics['meetings_held'] ?? 0),
            (int) ($metrics['deals_won'] ?? 0)
        );

        $reportUrl = route('reports.periodic.show', $report->id);

        foreach ($admins as $admin) {
            $dedupeKey = "perf_report:{$report->period_type}:{$report->period_key}:user:{$member->id}:admin:{$admin->id}";

            if (CrmNotification::where('user_id', $admin->id)->where('dedupe_key', $dedupeKey)->exists()) {
                continue;
            }

            $this->notificationService->sendInApp(
                $admin,
                "{$periodTitle} Performance Report: {$member->name} ({$report->period_label})",
                "{$member->name} — {$summaryLine}",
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
                'reports',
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
