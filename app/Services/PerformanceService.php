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
     * Real database charts for Sales Head Dashboard (with New vs Existing Client Revenue split).
     */
    public function getAdminChartData(Carbon $start, Carbon $end): array
    {
        // 1. 6-month Revenue Trend split by New Client vs Existing Client
        $months = collect();
        $cursor = now()->subMonths(5)->startOfMonth();
        for ($i = 0; $i < 6; $i++) {
            $mStart = $cursor->copy()->startOfMonth();
            $mEnd = $cursor->copy()->endOfMonth();

            $newRev = (float) DealClosureRequest::won()
                ->where('client_type', 'new_client')
                ->whereBetween('won_at', [$mStart, $mEnd])
                ->sum('deal_amount');

            $existingRev = (float) DealClosureRequest::won()
                ->where('client_type', 'existing_client')
                ->whereBetween('won_at', [$mStart, $mEnd])
                ->sum('deal_amount');

            $deals = DealClosureRequest::won()
                ->whereBetween('won_at', [$mStart, $mEnd])
                ->count();

            $meetings = Meeting::where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_start_utc', [$mStart, $mEnd])
                ->count();

            $months->push([
                'label' => $mStart->format('M Y'),
                'revenue' => round($newRev + $existingRev, 2),
                'new_client_revenue' => round($newRev, 2),
                'existing_client_revenue' => round($existingRev, 2),
                'deals' => $deals,
                'meetings' => $meetings,
            ]);
            $cursor->addMonth();
        }

        // 2. Pipeline Distribution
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

        // 3. Weekly Meeting Attendance Breakdown (last 6 weeks)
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

        // 4. Unified Sales Team Comparison (Leads, Meetings Booked, Deals Won, Revenue)
        $team = User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        $teamComp = [
            'labels' => $team->pluck('name')->values()->toArray(),
            'leads' => $team->map(fn($u) => Lead::where(fn($q) => $q->where('assigned_sales_person_id', $u->id)->orWhere('assigned_booker_id', $u->id))->whereBetween('created_at', [$start, $end])->count())->values()->toArray(),
            'booked' => $team->map(fn($u) => Meeting::where(fn($q) => $q->where('sales_person_id', $u->id)->orWhere('booked_by_id', $u->id))->where('status', '!=', 'cancelled')->whereBetween('created_at', [$start, $end])->count())->values()->toArray(),
            'deals' => $team->map(fn($u) => DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $u->id)->orWhere('closer_id', $u->id))->won()->whereBetween('won_at', [$start, $end])->count())->values()->toArray(),
            'revenue' => $team->map(fn($u) => round((float) DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $u->id)->orWhere('closer_id', $u->id))->won()->whereBetween('won_at', [$start, $end])->sum('deal_amount'), 2))->values()->toArray(),
            'new_revenue' => $team->map(fn($u) => round((float) DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $u->id)->orWhere('closer_id', $u->id))->won()->where('client_type', 'new_client')->whereBetween('won_at', [$start, $end])->sum('deal_amount'), 2))->values()->toArray(),
            'existing_revenue' => $team->map(fn($u) => round((float) DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $u->id)->orWhere('closer_id', $u->id))->won()->where('client_type', 'existing_client')->whereBetween('won_at', [$start, $end])->sum('deal_amount'), 2))->values()->toArray(),
        ];

        // 5. Lead Source Breakdown
        $sourceCounts = Lead::whereBetween('created_at', [$start, $end])
            ->selectRaw("COALESCE(NULLIF(source_of_lead, ''), 'Manual / Other') as src, COUNT(*) as total")
            ->groupBy('src')
            ->orderByDesc('total')
            ->pluck('total', 'src')
            ->toArray();

        return [
            'revenue_trend' => [
                'labels' => $months->pluck('label')->toArray(),
                'revenue' => $months->pluck('revenue')->toArray(),
                'new_client_revenue' => $months->pluck('new_client_revenue')->toArray(),
                'existing_client_revenue' => $months->pluck('existing_client_revenue')->toArray(),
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
            'sales_team_comparison' => $teamComp,
            'lead_sources' => [
                'labels' => array_keys($sourceCounts),
                'counts' => array_values($sourceCounts),
            ],
        ];
    }

    /**
     * Unified real database charts for a Sales Person Dashboard (Revenue split + Pipeline + Weekly Activity).
     */
    public function getSalesPersonChartData(User $salesPerson): array
    {
        $months = collect();
        $cursor = now()->subMonths(5)->startOfMonth();
        for ($i = 0; $i < 6; $i++) {
            $ms = $cursor->copy()->startOfMonth();
            $me = $cursor->copy()->endOfMonth();

            $newRev = (float) DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $salesPerson->id)->orWhere('closer_id', $salesPerson->id))
                ->won()
                ->where('client_type', 'new_client')
                ->whereBetween('won_at', [$ms, $me])
                ->sum('deal_amount');

            $existingRev = (float) DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $salesPerson->id)->orWhere('closer_id', $salesPerson->id))
                ->won()
                ->where('client_type', 'existing_client')
                ->whereBetween('won_at', [$ms, $me])
                ->sum('deal_amount');

            $deals = DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $salesPerson->id)->orWhere('closer_id', $salesPerson->id))
                ->won()
                ->whereBetween('won_at', [$ms, $me])
                ->count();

            $meetings = Meeting::where(fn($q) => $q->where('sales_person_id', $salesPerson->id)->orWhere('booked_by_id', $salesPerson->id))
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_start_utc', [$ms, $me])
                ->count();

            $months->push([
                'label' => $ms->format('M Y'),
                'revenue' => round($newRev + $existingRev, 2),
                'new_client_revenue' => round($newRev, 2),
                'existing_client_revenue' => round($existingRev, 2),
                'deals' => $deals,
                'meetings' => $meetings,
            ]);
            $cursor->addMonth();
        }

        $statusGroups = Lead::where(fn($q) => $q->where('assigned_sales_person_id', $salesPerson->id)->orWhere('assigned_booker_id', $salesPerson->id))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        $statusLabels = array_map(fn($s) => ucwords(str_replace('_', ' ', $s)), array_keys($statusGroups));
        $statusCounts = array_values($statusGroups);

        return [
            'monthly_trend' => [
                'labels' => $months->pluck('label')->toArray(),
                'revenue' => $months->pluck('revenue')->toArray(),
                'new_client_revenue' => $months->pluck('new_client_revenue')->toArray(),
                'existing_client_revenue' => $months->pluck('existing_client_revenue')->toArray(),
                'deals' => $months->pluck('deals')->toArray(),
                'meetings' => $months->pluck('meetings')->toArray(),
            ],
            'lead_status' => [
                'labels' => $statusLabels,
                'counts' => $statusCounts,
            ],
        ];
    }

    /**
     * Backward compatible aliases.
     */
    public function getBookerChartData(User $user): array
    {
        return $this->getSalesPersonChartData($user);
    }

    public function getCloserChartData(User $user): array
    {
        return $this->getSalesPersonChartData($user);
    }

    /**
     * Comprehensive My Performance analytics with Current vs Previous period growth + New vs Existing Revenue split.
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

        $growth = [];
        foreach ($currentStats as $key => $val) {
            $prev = $previousStats[$key] ?? 0;
            if ($prev > 0) {
                $growth[$key] = round((($val - $prev) / $prev) * 100, 1);
            } else {
                $growth[$key] = $val > 0 ? 100.0 : 0.0;
            }
        }

        // Daily activity trend
        $trendLabels = [];
        $trendPrimary = [];
        $trendSecondary = [];
        $totalDays = max(1, (int) $start->diffInDays($end) + 1);
        $stepDays = $totalDays > 14 ? (int) ceil($totalDays / 10) : 1;
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            $bucketStart = $cursor->copy()->startOfDay();
            $bucketEnd = $cursor->copy()->addDays($stepDays - 1)->endOfDay();
            if ($bucketEnd->gt($end)) {
                $bucketEnd = $end->copy();
            }

            $trendLabels[] = $stepDays > 1 ? $bucketStart->format('M d') : $bucketStart->format('D d');

            $trendPrimary[] = round((float) DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id))
                ->won()
                ->whereBetween('won_at', [$bucketStart, $bucketEnd])
                ->sum('deal_amount'), 2);

            $trendSecondary[] = Meeting::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('booked_by_id', $user->id))
                ->where('status', '!=', 'cancelled')
                ->whereBetween('created_at', [$bucketStart, $bucketEnd])
                ->count();

            $cursor->addDays($stepDays);
        }

        $allUserTargets = $this->targetService->getTargetsForUser($user, false);
        $activeTargets = $allUserTargets->filter(fn($t) => $t->status === 'active' && !$t->progress['is_missed']);
        $missedTargets = $allUserTargets->filter(fn($t) => $t->progress['is_missed']);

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
        $leads = Lead::where(fn($q) => $q->where('assigned_sales_person_id', $user->id)->orWhere('assigned_booker_id', $user->id))
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $contacted = Lead::where(fn($q) => $q->where('assigned_sales_person_id', $user->id)->orWhere('assigned_booker_id', $user->id))
            ->whereNotNull('last_contact_date')
            ->whereBetween('last_contact_date', [$start, $end])
            ->count();

        $meetingsBooked = Meeting::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('booked_by_id', $user->id))
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $meetingsAttended = Meeting::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id))
            ->where('status', '!=', 'cancelled')
            ->whereBetween('scheduled_start_utc', [$start, $end])
            ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held')->orWhere('closer_attended', true))
            ->count();

        $followUpsDone = FollowUp::where('assigned_to', $user->id)
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$start, $end])
            ->count();

        $wonQuery = DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id))
            ->won()
            ->whereBetween('won_at', [$start, $end]);

        $dealsWon = (clone $wonQuery)->count();
        $newClientDeals = (clone $wonQuery)->where('client_type', 'new_client')->count();
        $existingClientDeals = (clone $wonQuery)->where('client_type', 'existing_client')->count();
        $totalRevenue = round((float) (clone $wonQuery)->sum('deal_amount'), 2);
        $newClientRevenue = round((float) (clone $wonQuery)->where('client_type', 'new_client')->sum('deal_amount'), 2);
        $existingClientRevenue = round((float) (clone $wonQuery)->where('client_type', 'existing_client')->sum('deal_amount'), 2);

        $conversion = $leads > 0 ? round(($meetingsBooked / $leads) * 100, 1) : 0.0;

        return [
            'leads_added' => $leads,
            'leads_contacted' => $contacted,
            'meetings_booked' => $meetingsBooked,
            'meetings_attended' => $meetingsAttended,
            'followups_completed' => $followUpsDone,
            'deals_won' => $dealsWon,
            'new_client_deals' => $newClientDeals,
            'existing_client_deals' => $existingClientDeals,
            'approved_deal_value' => $totalRevenue,
            'new_client_revenue' => $newClientRevenue,
            'existing_client_revenue' => $existingClientRevenue,
            'conversion_rate' => $conversion,
        ];
    }
}
