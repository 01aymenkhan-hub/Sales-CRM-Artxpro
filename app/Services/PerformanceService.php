<?php

namespace App\Services;

use App\Models\ContactActivity;
use App\Models\DealClosureRequest;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\PipelineStage;
use App\Models\User;
use Carbon\Carbon;

class PerformanceService
{
    public function __construct(
        protected TargetService $targetService,
        protected LeaderboardService $leaderboardService,
        protected AchievementService $achievementService
    ) {}

    /**
     * Real database charts for Admin Dashboard
     */
    public function getAdminChartData(Carbon $start, Carbon $end): array
    {
        // 1. Weekly/Monthly Revenue & Deals Trend (last 6 months or selected range)
        $months = collect();
        $cursor = now()->subMonths(5)->startOfMonth();
        for ($i = 0; $i < 6; $i++) {
            $mStart = $cursor->copy()->startOfMonth();
            $mEnd = $cursor->copy()->endOfMonth();
            $rev = (float) DealClosureRequest::where('status', 'admin_approved')
                ->whereBetween('admin_reviewed_at', [$mStart, $mEnd])
                ->sum('deal_amount');
            $deals = DealClosureRequest::where('status', 'admin_approved')
                ->whereBetween('admin_reviewed_at', [$mStart, $mEnd])
                ->count();
            $meetings = Meeting::where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_start_utc', [$mStart, $mEnd])
                ->count();

            $months->push([
                'label' => $mStart->format('M Y'),
                'revenue' => round($rev, 2),
                'deals' => $deals,
                'meetings' => $meetings,
            ]);
            $cursor->addMonth();
        }

        // 2. Pipeline Distribution (Donut / Horizontal Bar)
        $stages = PipelineStage::orderBy('sort_order')->get();
        $pipelineLabels = [];
        $pipelineCounts = [];
        $pipelineColors = [];
        foreach ($stages as $stage) {
            $statusKey = str_replace('-', '_', $stage->slug);
            $cnt = Lead::where('status', $statusKey)->count();
            if ($cnt > 0) {
                $pipelineLabels[] = $stage->name;
                $pipelineCounts[] = $cnt;
                $pipelineColors[] = $stage->color_hex ?: '#365CF5';
            }
        }
        // Include 'new' & 'contacted' if present
        $newCnt = Lead::where('status', 'new')->count();
        $contactedCnt = Lead::where('status', 'contacted')->count();
        if ($newCnt > 0) {
            array_unshift($pipelineLabels, 'New Leads');
            array_unshift($pipelineCounts, $newCnt);
            array_unshift($pipelineColors, '#365CF5');
        }
        if ($contactedCnt > 0) {
            array_splice($pipelineLabels, $newCnt > 0 ? 1 : 0, 0, ['Contacted']);
            array_splice($pipelineCounts, $newCnt > 0 ? 1 : 0, 0, [$contactedCnt]);
            array_splice($pipelineColors, $newCnt > 0 ? 1 : 0, 0, ['#7C5CFC']);
        }

        // 3. Weekly Meeting Attendance Breakdown (last 6 weeks: Held, No-Show, Cancelled)
        $weeks = collect();
        $wCursor = now()->subWeeks(5)->startOfWeek();
        for ($w = 0; $w < 6; $w++) {
            $ws = $wCursor->copy()->startOfWeek();
            $we = $wCursor->copy()->endOfWeek();

            $held = Meeting::whereBetween('scheduled_start_utc', [$ws, $we])
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held'))
                ->count();
            $noShow = Meeting::whereBetween('scheduled_start_utc', [$ws, $we])
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'client_no_show'))
                ->count();
            $cancelled = Meeting::whereBetween('scheduled_start_utc', [$ws, $we])
                ->where('status', 'cancelled')
                ->count();

            $weeks->push([
                'label' => $ws->format('M d'),
                'held' => $held,
                'no_show' => $noShow,
                'cancelled' => $cancelled,
            ]);
            $wCursor->addWeek();
        }

        // 4. Booker vs Closer Comparison (within selected date range)
        $bookers = User::whereHas('role', fn($q) => $q->where('name', 'booker'))->where('status', 'active')->get();
        $bookerComp = [
            'labels' => $bookers->pluck('name')->values()->toArray(),
            'leads' => $bookers->map(fn($b) => Lead::where('assigned_booker_id', $b->id)->whereBetween('created_at', [$start, $end])->count())->values()->toArray(),
            'booked' => $bookers->map(fn($b) => Meeting::where('booked_by_id', $b->id)->countsForBookerProgress()->whereBetween('created_at', [$start, $end])->count())->values()->toArray(),
        ];

        $closers = User::whereHas('role', fn($q) => $q->where('name', 'closer'))->where('status', 'active')->get();
        $closerComp = [
            'labels' => $closers->pluck('name')->values()->toArray(),
            'deals' => $closers->map(fn($c) => DealClosureRequest::where('closer_id', $c->id)->where('status', 'admin_approved')->whereBetween('admin_reviewed_at', [$start, $end])->count())->values()->toArray(),
            'revenue' => $closers->map(fn($c) => round((float)DealClosureRequest::where('closer_id', $c->id)->where('status', 'admin_approved')->whereBetween('admin_reviewed_at', [$start, $end])->sum('deal_amount'), 2))->values()->toArray(),
        ];

        return [
            'revenue_trend' => [
                'labels' => $months->pluck('label')->toArray(),
                'revenue' => $months->pluck('revenue')->toArray(),
                'deals' => $months->pluck('deals')->toArray(),
                'meetings' => $months->pluck('meetings')->toArray(),
            ],
            'pipeline' => [
                'labels' => $pipelineLabels,
                'counts' => $pipelineCounts,
                'colors' => $pipelineColors,
            ],
            'attendance_weekly' => [
                'labels' => $weeks->pluck('label')->toArray(),
                'held' => $weeks->pluck('held')->toArray(),
                'no_show' => $weeks->pluck('no_show')->toArray(),
                'cancelled' => $weeks->pluck('cancelled')->toArray(),
            ],
            'booker_comparison' => $bookerComp,
            'closer_comparison' => $closerComp,
        ];
    }

    /**
     * Real database charts for Booker Dashboard
     */
    public function getBookerChartData(User $booker): array
    {
        $weeks = collect();
        $cursor = now()->subWeeks(7)->startOfWeek();
        for ($i = 0; $i < 8; $i++) {
            $ws = $cursor->copy()->startOfWeek();
            $we = $cursor->copy()->endOfWeek();

            $leads = Lead::where('assigned_booker_id', $booker->id)->whereBetween('created_at', [$ws, $we])->count();
            $booked = Meeting::where('booked_by_id', $booker->id)->countsForBookerProgress()->whereBetween('created_at', [$ws, $we])->count();
            $conv = $leads > 0 ? round(($booked / $leads) * 100, 1) : 0;

            $weeks->push([
                'label' => $ws->format('M d'),
                'leads' => $leads,
                'booked' => $booked,
                'conversion' => $conv,
            ]);
            $cursor->addWeek();
        }

        $statusGroups = Lead::where('assigned_booker_id', $booker->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        $statusLabels = array_map(fn($s) => ucwords(str_replace('_', ' ', $s)), array_keys($statusGroups));
        $statusCounts = array_values($statusGroups);

        return [
            'weekly_trend' => [
                'labels' => $weeks->pluck('label')->toArray(),
                'leads' => $weeks->pluck('leads')->toArray(),
                'booked' => $weeks->pluck('booked')->toArray(),
                'conversion' => $weeks->pluck('conversion')->toArray(),
            ],
            'lead_status' => [
                'labels' => $statusLabels,
                'counts' => $statusCounts,
            ],
        ];
    }

    /**
     * Real database charts for Closer Dashboard
     */
    public function getCloserChartData(User $closer): array
    {
        $months = collect();
        $cursor = now()->subMonths(5)->startOfMonth();
        for ($i = 0; $i < 6; $i++) {
            $ms = $cursor->copy()->startOfMonth();
            $me = $cursor->copy()->endOfMonth();

            $rev = (float) DealClosureRequest::where('closer_id', $closer->id)
                ->where('status', 'admin_approved')
                ->whereBetween('admin_reviewed_at', [$ms, $me])
                ->sum('deal_amount');
            $deals = DealClosureRequest::where('closer_id', $closer->id)
                ->where('status', 'admin_approved')
                ->whereBetween('admin_reviewed_at', [$ms, $me])
                ->count();
            $meetings = Meeting::where('closer_id', $closer->id)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_start_utc', [$ms, $me])
                ->count();

            $months->push([
                'label' => $ms->format('M Y'),
                'revenue' => round($rev, 2),
                'deals' => $deals,
                'meetings' => $meetings,
            ]);
            $cursor->addMonth();
        }

        $pipelineStages = [
            'meeting_scheduled' => 'Scheduled',
            'interested' => 'Interested',
            'follow_up_required' => 'Follow-up',
            'demo_requested' => 'Demo Req',
            'demo_scheduled' => 'Demo Sched',
            'proposal_sent' => 'Proposal Sent',
            'negotiation' => 'Negotiation',
            'closure_pending' => 'Closure Pending',
            'deal_won' => 'Won',
        ];

        $pLabels = [];
        $pCounts = [];
        foreach ($pipelineStages as $key => $label) {
            $cnt = Lead::where('assigned_closer_id', $closer->id)->where('status', $key)->count();
            $pLabels[] = $label;
            $pCounts[] = $cnt;
        }

        return [
            'monthly_trend' => [
                'labels' => $months->pluck('label')->toArray(),
                'revenue' => $months->pluck('revenue')->toArray(),
                'deals' => $months->pluck('deals')->toArray(),
                'meetings' => $months->pluck('meetings')->toArray(),
            ],
            'pipeline_funnel' => [
                'labels' => $pLabels,
                'counts' => $pCounts,
            ],
        ];
    }

    /**
     * Comprehensive My Performance analytics with Current vs Previous period growth comparison
     */
    public function getUserPerformanceReport(User $user, string $period = 'current_month', ?string $customStart = null, ?string $customEnd = null): array
    {
        [$start, $end, $prevStart, $prevEnd, $periodLabel] = match ($period) {
            'current_week' => [
                now()->startOfWeek(),
                now()->endOfWeek(),
                now()->subWeek()->startOfWeek(),
                now()->subWeek()->endOfWeek(),
                'Current Week',
            ],
            'previous_week' => [
                now()->subWeek()->startOfWeek(),
                now()->subWeek()->endOfWeek(),
                now()->subWeeks(2)->startOfWeek(),
                now()->subWeeks(2)->endOfWeek(),
                'Previous Week',
            ],
            'previous_month' => [
                now()->subMonthNoOverflow()->startOfMonth(),
                now()->subMonthNoOverflow()->endOfMonth(),
                now()->subMonthsNoOverflow(2)->startOfMonth(),
                now()->subMonthsNoOverflow(2)->endOfMonth(),
                now()->subMonthNoOverflow()->format('F Y'),
            ],
            'custom' => (function () use ($customStart, $customEnd) {
                $s = $customStart ? Carbon::parse($customStart)->startOfDay() : now()->startOfMonth();
                $e = $customEnd ? Carbon::parse($customEnd)->endOfDay() : now()->endOfDay();
                $days = max(1, $s->diffInDays($e) + 1);
                return [
                    $s,
                    $e,
                    $s->copy()->subDays($days),
                    $s->copy()->subSecond(),
                    $s->format('M d, Y') . ' – ' . $e->format('M d, Y'),
                ];
            })(),
            default => [
                now()->startOfMonth(),
                now()->endOfMonth(),
                now()->subMonthNoOverflow()->startOfMonth(),
                now()->subMonthNoOverflow()->endOfMonth(),
                now()->format('F Y'),
            ],
        };

        $currentStats = $this->computePeriodSnapshot($user, $start, $end);
        $previousStats = $this->computePeriodSnapshot($user, $prevStart, $prevEnd);

        // Compute growth % deltas cleanly
        $growth = [];
        foreach ($currentStats as $key => $val) {
            $prev = $previousStats[$key] ?? 0;
            if ($prev > 0) {
                $growth[$key] = round((($val - $prev) / $prev) * 100, 1);
            } else {
                $growth[$key] = $val > 0 ? 100.0 : 0.0;
            }
        }

        // Daily activity trend within selected period (capped cleanly into <= 14 buckets)
        $trendLabels = [];
        $trendPrimary = [];
        $trendSecondary = [];
        $totalDays = max(1, (int)$start->diffInDays($end) + 1);
        $stepDays = $totalDays > 14 ? (int)ceil($totalDays / 10) : 1;
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            $bucketStart = $cursor->copy()->startOfDay();
            $bucketEnd = $cursor->copy()->addDays($stepDays - 1)->endOfDay();
            if ($bucketEnd->gt($end)) {
                $bucketEnd = $end->copy();
            }

            $trendLabels[] = $stepDays > 1
                ? $bucketStart->format('M d')
                : $bucketStart->format('D d');

            if ($user->isCloser()) {
                $trendPrimary[] = round((float)DealClosureRequest::where('closer_id', $user->id)
                    ->where('status', 'admin_approved')
                    ->whereBetween('admin_reviewed_at', [$bucketStart, $bucketEnd])
                    ->sum('deal_amount'), 2);
                $trendSecondary[] = Meeting::where('closer_id', $user->id)
                    ->where('status', '!=', 'cancelled')
                    ->whereBetween('scheduled_start_utc', [$bucketStart, $bucketEnd])
                    ->count();
            } else {
                $trendPrimary[] = Meeting::where('booked_by_id', $user->id)
                    ->countsForBookerProgress()
                    ->whereBetween('created_at', [$bucketStart, $bucketEnd])
                    ->count();
                $trendSecondary[] = Lead::where('assigned_booker_id', $user->id)
                    ->whereBetween('created_at', [$bucketStart, $bucketEnd])
                    ->count();
            }

            $cursor->addDays($stepDays);
        }

        // Targets (active & missed)
        $allUserTargets = $this->targetService->getTargetsForUser($user, false);
        $activeTargets = $allUserTargets->filter(fn($t) => $t->status === 'active' && !$t->progress['is_missed']);
        $missedTargets = $allUserTargets->filter(fn($t) => $t->progress['is_missed']);

        // Recent verified activity history
        $recentActivities = ContactActivity::with('lead')
            ->where('user_id', $user->id)
            ->whereBetween('contact_date', [$start, $end])
            ->orderBy('contact_date', 'desc')
            ->limit(15)
            ->get();

        $standing = $this->leaderboardService->getUserStanding($user, $start, $end, str_contains($period, 'week') ? 'weekly' : 'monthly');
        $achievements = $this->achievementService->getUserAchievementShowcase($user);

        return [
            'period' => $period,
            'period_label' => $periodLabel,
            'start' => $start,
            'end' => $end,
            'current' => $currentStats,
            'previous' => $previousStats,
            'growth' => $growth,
            'trend' => [
                'labels' => $trendLabels,
                'primary' => $trendPrimary,
                'secondary' => $trendSecondary,
            ],
            'active_targets' => $activeTargets,
            'missed_targets' => $missedTargets,
            'recent_activities' => $recentActivities,
            'standing' => $standing,
            'achievements' => $achievements,
        ];
    }

    protected function computePeriodSnapshot(User $user, Carbon $start, Carbon $end): array
    {
        if ($user->isCloser()) {
            $meetingsAttended = Meeting::where('closer_id', $user->id)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_start_utc', [$start, $end])
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held')->orWhere('closer_attended', true))
                ->count();

            $followUps = Meeting::where('closer_id', $user->id)
                ->where('is_first_meeting', false)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('created_at', [$start, $end])
                ->count();

            $dealsWon = DealClosureRequest::where('closer_id', $user->id)
                ->where('status', 'admin_approved')
                ->whereBetween('admin_reviewed_at', [$start, $end])
                ->count();

            $approvedValue = round((float)DealClosureRequest::where('closer_id', $user->id)
                ->where('status', 'admin_approved')
                ->whereBetween('admin_reviewed_at', [$start, $end])
                ->sum('deal_amount'), 2);

            $conversion = $meetingsAttended > 0 ? round(($dealsWon / $meetingsAttended) * 100, 1) : 0.0;

            return [
                'meetings_attended' => $meetingsAttended,
                'followup_meetings' => $followUps,
                'deals_won' => $dealsWon,
                'approved_deal_value' => $approvedValue,
                'conversion_rate' => $conversion,
            ];
        }

        // Booker (or Admin viewing own activity)
        $leads = Lead::where('assigned_booker_id', $user->id)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $contacted = Lead::where('assigned_booker_id', $user->id)
            ->whereNotNull('last_contact_date')
            ->whereBetween('last_contact_date', [$start, $end])
            ->count();

        $meetingsBooked = Meeting::where('booked_by_id', $user->id)
            ->countsForBookerProgress()
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $followUpsDone = FollowUp::where('assigned_to', $user->id)
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$start, $end])
            ->count();

        $conversion = $leads > 0 ? round(($meetingsBooked / $leads) * 100, 1) : 0.0;

        return [
            'leads_added' => $leads,
            'leads_contacted' => $contacted,
            'meetings_booked' => $meetingsBooked,
            'followups_completed' => $followUpsDone,
            'conversion_rate' => $conversion,
        ];
    }
}
