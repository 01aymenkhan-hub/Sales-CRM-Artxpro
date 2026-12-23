<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\AlreadyClient;
use App\Models\AuditLog;
use App\Models\DealClosureRequest;
use App\Models\DncRecord;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\ReschedulingRequest;
use App\Models\Target;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserLevelUnlock;
use App\Models\UserMissionCompletion;
use App\Services\AchievementService;
use App\Services\GamificationService;
use App\Services\LeaderboardService;
use App\Services\PerformanceReportService;
use App\Services\PerformanceService;
use App\Services\TargetService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends ApiController
{
    public function __construct(
        protected PerformanceService $performanceService,
        protected TargetService $targetService,
        protected LeaderboardService $leaderboardService,
        protected AchievementService $achievementService,
        protected GamificationService $gamificationService,
        protected PerformanceReportService $performanceReportService
    ) {}

    /**
     * Role-aware dashboard KPIs, charts, targets, recent activity & gamification summary.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();

        if ($user->isAdmin()) {
            return $this->ok($this->adminPayload($request));
        }

        if ($user->isBooker()) {
            return $this->ok($this->bookerPayload($request, $user));
        }

        return $this->ok($this->closerPayload($request, $user));
    }

    protected function adminPayload(Request $request): array
    {
        $today = Carbon::today();
        $range = $request->input('range', '30d');
        [$startDate, $endDate] = match ($range) {
            'today' => [now()->startOfDay(), now()->endOfDay()],
            '7d' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
            '90d' => [now()->subDays(89)->startOfDay(), now()->endOfDay()],
            'month' => [now()->startOfMonth(), now()->endOfMonth()],
            'all' => [Carbon::create(2020, 1, 1), now()->endOfDay()],
            default => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
        };

        $roleFilter = in_array($request->input('role'), ['all', 'booker', 'closer'], true)
            ? $request->input('role')
            : 'all';
        $personFilter = $request->filled('user_id') ? (int) $request->input('user_id') : null;
        $admin = $this->currentUser();

        $activeTargets = Target::with('user')->where('status', 'active')->orderBy('period_end')->get()->map(function (Target $t) {
            return [
                'id' => $t->id,
                'title' => $t->title,
                'scope_type' => $t->scope_type,
                'role_name' => $t->role_name,
                'metric' => $t->metric,
                'metric_label' => $t->metricLabel(),
                'period_type' => $t->period_type,
                'period_start' => $t->period_start?->toDateString(),
                'period_end' => $t->period_end?->toDateString(),
                'target_value' => (float) $t->target_value,
                'unit' => $t->unit,
                'user' => $t->user ? ['id' => $t->user->id, 'name' => $t->user->name] : null,
                'progress' => $this->targetService->evaluateTarget($t),
            ];
        });

        $teamMembers = User::with('role')
            ->where('status', 'active')
            ->whereHas('role', fn($q) => $q->whereIn('name', ['booker', 'closer']))
            ->orderBy('name')
            ->get();

        $filteredMembers = $teamMembers->filter(function (User $member) use ($roleFilter, $personFilter) {
            if ($roleFilter !== 'all' && $member->role?->name !== $roleFilter) {
                return false;
            }
            if ($personFilter && (int) $member->id !== $personFilter) {
                return false;
            }
            return true;
        })->values();

        $bookerTeamRows = collect();
        $closerTeamRows = collect();
        foreach ($filteredMembers as $member) {
            $this->gamificationService->evaluateClosedMonthRetentionForUser($member);
            if ($member->isBooker()) {
                $rep = $this->performanceReportService->computeBookerMetrics($member, $startDate, $endDate);
                $bookerTeamRows->push([
                    'user' => ['id' => $member->id, 'name' => $member->name, 'email' => $member->email],
                    'metrics' => $rep,
                    'score' => (int) ($rep['gamification']['total_score'] ?? 0),
                    'period_points' => (int) ($rep['gamification']['points_earned'] ?? 0),
                    'level' => $rep['gamification']['current_level'] ?? 'Starter',
                    'streak' => (int) ($rep['gamification']['streak_days'] ?? 0),
                ]);
            } elseif ($member->isCloser()) {
                $rep = $this->performanceReportService->computeCloserMetrics($member, $startDate, $endDate);
                $closerTeamRows->push([
                    'user' => ['id' => $member->id, 'name' => $member->name, 'email' => $member->email],
                    'metrics' => $rep,
                    'score' => (int) ($rep['gamification']['total_score'] ?? 0),
                    'period_points' => (int) ($rep['gamification']['points_earned'] ?? 0),
                    'level' => $rep['gamification']['current_level'] ?? 'Starter',
                    'streak' => (int) ($rep['gamification']['streak_days'] ?? 0),
                ]);
            }
        }

        $topBooker = $bookerTeamRows
            ->sortByDesc(fn($r) => ($r['metrics']['meetings_qualified'] * 1000) + ($r['metrics']['meetings_booked'] * 100) + ($r['metrics']['logged_calls'] * 5) + $r['period_points'])
            ->first();
        $topCloser = $closerTeamRows
            ->sortByDesc(fn($r) => ($r['metrics']['deals_approved'] * 100000) + ($r['metrics']['approved_revenue'] ?? 0) + ($r['metrics']['meetings_held'] * 50) + $r['period_points'])
            ->first();

        $recentGamificationUnlocks = collect()
            ->merge(UserLevelUnlock::with('user.role')->orderByDesc('unlocked_at')->limit(6)->get()->map(fn($u) => [
                'kind' => 'level_up',
                'user' => $u->user ? ['id' => $u->user->id, 'name' => $u->user->name, 'role' => $u->user->role?->name] : null,
                'title' => $u->level_name_snapshot . ($u->badge_name_snapshot ? ' · ' . $u->badge_name_snapshot : ''),
                'points' => (int) $u->points_awarded,
                'icon' => $u->icon_snapshot ?: 'crown',
                'at' => $u->unlocked_at?->toIso8601String(),
            ]))
            ->merge(UserMissionCompletion::with('user.role')->orderByDesc('completed_at')->limit(6)->get()->map(fn($mc) => [
                'kind' => 'mission',
                'user' => $mc->user ? ['id' => $mc->user->id, 'name' => $mc->user->name, 'role' => $mc->user->role?->name] : null,
                'title' => $mc->mission_title_snapshot,
                'points' => (int) $mc->points_awarded,
                'icon' => 'target',
                'at' => $mc->completed_at?->toIso8601String(),
            ]))
            ->merge(UserAchievement::with(['user.role', 'achievement'])->orderByDesc('unlocked_at')->limit(6)->get()->map(fn($ua) => [
                'kind' => 'achievement',
                'user' => $ua->user ? ['id' => $ua->user->id, 'name' => $ua->user->name, 'role' => $ua->user->role?->name] : null,
                'title' => $ua->title_snapshot ?: ($ua->achievement?->title ?? 'Achievement'),
                'points' => (int) ($ua->points_snapshot ?? $ua->achievement?->points ?? 0),
                'icon' => $ua->achievement?->icon ?: 'trophy',
                'at' => $ua->unlocked_at?->toIso8601String(),
            ]))
            ->sortByDesc('at')
            ->take(8)
            ->values()
            ->all();

        $leadStats = Lead::query()->selectRaw("
            COUNT(*) as total_leads,
            SUM(CASE WHEN status NOT IN ('not_interested', 'dnc', 'deal_lost') THEN 1 ELSE 0 END) as active_leads,
            SUM(CASE WHEN status IN ('interested', 'follow_up_required', 'demo_requested', 'demo_scheduled', 'proposal_requested', 'proposal_sent', 'negotiation') THEN 1 ELSE 0 END) as active_deals,
            SUM(CASE WHEN status IN ('proposal_requested', 'proposal_sent') THEN 1 ELSE 0 END) as proposals_pending,
            SUM(CASE WHEN status = 'not_interested' AND not_interested_expires_at > ? THEN 1 ELSE 0 END) as not_interested_records_count
        ", [now()])->first();

        $meetingStats = Meeting::query()->selectRaw("
            SUM(CASE WHEN DATE(scheduled_start_utc) = ? AND status = 'confirmed' THEN 1 ELSE 0 END) as meetings_today,
            SUM(CASE WHEN scheduled_start_utc >= ? AND status = 'confirmed' THEN 1 ELSE 0 END) as upcoming_meetings,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_meetings,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_meetings,
            SUM(CASE WHEN qualification_status = ? THEN 1 ELSE 0 END) as urgent_disqualification_count
        ", [$today->toDateString(), now(), Meeting::QUALIFICATION_DISQUALIFICATION_PENDING])->first();

        $dealStats = DealClosureRequest::query()->selectRaw("
            SUM(CASE WHEN status IN ('pending_admin', 'resubmitted') THEN 1 ELSE 0 END) as closure_requests_pending,
            SUM(CASE WHEN status = 'admin_approved' THEN 1 ELSE 0 END) as approved_deals,
            COALESCE(SUM(CASE WHEN status = 'admin_approved' THEN deal_amount ELSE 0 END), 0) as total_approved_deal_value
        ")->first();

        $userStats = User::query()->leftJoin('roles', 'roles.id', '=', 'users.role_id')->selectRaw("
            SUM(CASE WHEN roles.name = 'booker' THEN 1 ELSE 0 END) as total_bookers,
            SUM(CASE WHEN roles.name = 'closer' THEN 1 ELSE 0 END) as total_closers,
            SUM(CASE WHEN users.status = 'active' THEN 1 ELSE 0 END) as active_users
        ")->first();

        return [
            'role' => 'admin',
            'filters' => [
                'range' => $range,
                'role' => $roleFilter,
                'user_id' => $personFilter,
            ],
            'kpis' => [
                'total_leads' => (int) ($leadStats->total_leads ?? 0),
                'active_leads' => (int) ($leadStats->active_leads ?? 0),
                'total_bookers' => (int) ($userStats->total_bookers ?? 0),
                'total_closers' => (int) ($userStats->total_closers ?? 0),
                'active_users' => (int) ($userStats->active_users ?? 0),
                'meetings_today' => (int) ($meetingStats->meetings_today ?? 0),
                'upcoming_meetings' => (int) ($meetingStats->upcoming_meetings ?? 0),
                'completed_meetings' => (int) ($meetingStats->completed_meetings ?? 0),
                'cancelled_meetings' => (int) ($meetingStats->cancelled_meetings ?? 0),
                'client_no_shows' => Meeting::whereHas('attendance', fn($q) => $q->where('overall_status', 'client_no_show'))->count(),
                'follow_ups_due' => FollowUp::where('status', 'pending')->whereDate('due_date', '<=', $today)->count(),
                'active_deals' => (int) ($leadStats->active_deals ?? 0),
                'proposals_pending' => (int) ($leadStats->proposals_pending ?? 0),
                'closure_requests_pending' => (int) ($dealStats->closure_requests_pending ?? 0),
                'approved_deals' => (int) ($dealStats->approved_deals ?? 0),
                'total_approved_deal_value' => (float) ($dealStats->total_approved_deal_value ?? 0),
                'dnc_records_count' => DncRecord::where('is_active', true)->count(),
                'not_interested_records_count' => (int) ($leadStats->not_interested_records_count ?? 0),
                'already_clients_count' => AlreadyClient::count(),
                'targets_achieved_count' => $activeTargets->filter(fn($t) => !empty($t['progress']['is_achieved']))->count(),
                'urgent_disqualification_count' => (int) ($meetingStats->urgent_disqualification_count ?? 0),
            ],
            'charts' => $this->performanceService->getAdminChartData($startDate, $endDate),
            'top_performers' => $this->leaderboardService->getOverallLeaderboard(now()->startOfMonth(), now()->endOfMonth(), 'monthly')
                ->take(5)
                ->map(fn($r) => collect($r)->except(['user'])->all())
                ->values()
                ->all(),
            'active_targets' => $activeTargets->values()->all(),
            'recent_meetings' => Meeting::with(['lead', 'closer', 'bookedBy', 'salesHead'])
                ->orderBy('scheduled_start_utc', 'desc')
                ->limit(6)
                ->get()
                ->map(fn(Meeting $m) => $this->serializeMeeting($m, $admin))
                ->values()
                ->all(),
            'recent_leads' => Lead::with(['assignedBooker', 'assignedCloser', 'callingColumn', 'additionalPhones'])
                ->orderBy('created_at', 'desc')
                ->limit(6)
                ->get()
                ->map(fn(Lead $l) => $this->serializeLead($l, $admin))
                ->values()
                ->all(),
            'pending_closures' => DealClosureRequest::with(['lead', 'closer'])
                ->whereIn('status', ['pending_admin', 'resubmitted'])
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get()
                ->map(fn(DealClosureRequest $d) => $this->serializeDeal($d))
                ->values()
                ->all(),
            'urgent_disqualifications' => Meeting::with(['lead', 'bookedBy', 'closer', 'disqualificationRequestedByUser'])
                ->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFICATION_PENDING)
                ->orderBy('disqualification_requested_at', 'asc')
                ->limit(6)
                ->get()
                ->map(fn(Meeting $m) => $this->serializeMeeting($m, $admin))
                ->values()
                ->all(),
            'recent_activity_logs' => AuditLog::with('user.role')
                ->orderBy('created_at', 'desc')
                ->limit(10)
                ->get()
                ->map(fn(AuditLog $log) => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'action_label' => $log->action_label,
                    'summary' => $log->summary,
                    'entity_type' => $log->entity_type,
                    'entity_id' => $log->entity_id,
                    'user' => $log->user ? ['id' => $log->user->id, 'name' => $log->user->name, 'role' => $log->user->role?->name] : null,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'team_members' => $teamMembers->map(fn(User $u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role?->name])->values()->all(),
            'booker_team_rows' => $bookerTeamRows->values()->all(),
            'closer_team_rows' => $closerTeamRows->values()->all(),
            'top_booker' => $topBooker,
            'top_closer' => $topCloser,
            'recent_gamification_unlocks' => $recentGamificationUnlocks,
        ];
    }

    protected function bookerPayload(Request $request, User $user): array
    {
        $totalLeads = Lead::where('assigned_booker_id', $user->id)->count();
        $meetingsBooked = Meeting::where('booked_by_id', $user->id)->countsForBookerProgress()->count();

        $this->gamificationService->evaluateClosedMonthRetentionForUser($user);
        $monthWin = $this->gamificationService->resolveCurrentPeriodWindow('monthly');

        return [
            'role' => 'booker',
            'kpis' => [
                'total_leads' => $totalLeads,
                'new_leads' => Lead::where('assigned_booker_id', $user->id)->where('status', 'new')->count(),
                'active_leads' => Lead::where('assigned_booker_id', $user->id)->whereNotIn('status', ['not_interested', 'dnc', 'deal_lost'])->count(),
                'leads_contacted' => Lead::where('assigned_booker_id', $user->id)->whereNotNull('last_contact_date')->count(),
                'meetings_booked' => $meetingsBooked,
                'upcoming_meetings' => Meeting::where('booked_by_id', $user->id)->where('scheduled_start_utc', '>=', now())->where('status', 'confirmed')->count(),
                'completed_meetings' => Meeting::where('booked_by_id', $user->id)->where('status', 'completed')->count(),
                'client_no_shows' => Meeting::where('booked_by_id', $user->id)->whereHas('attendance', fn($q) => $q->where('overall_status', 'client_no_show'))->count(),
                'follow_ups_count' => FollowUp::where('assigned_to', $user->id)->where('status', 'pending')->count(),
                'conversion_rate' => $totalLeads > 0 ? round(($meetingsBooked / $totalLeads) * 100, 1) : 0.0,
                'weekly_booked' => Meeting::where('booked_by_id', $user->id)->countsForBookerProgress()->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->count(),
                'monthly_booked' => Meeting::where('booked_by_id', $user->id)->countsForBookerProgress()->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->count(),
                'pending_reschedules' => ReschedulingRequest::where('requested_by', $user->id)->where('status', 'pending_admin')->count(),
            ],
            'booking_qualification_counts' => [
                'total' => Meeting::where('booked_by_id', $user->id)->count(),
                'qualified' => $meetingsBooked,
                'pending_review' => Meeting::where('booked_by_id', $user->id)->where('status', '!=', 'cancelled')->where('qualification_status', Meeting::QUALIFICATION_PENDING_REVIEW)->count(),
                'pending_admin' => Meeting::where('booked_by_id', $user->id)->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFICATION_PENDING)->count(),
                'disqualified' => Meeting::where('booked_by_id', $user->id)->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFIED)->count(),
            ],
            'leads_near_expiry' => Lead::where('assigned_booker_id', $user->id)
                ->whereNotNull('ownership_expires_at')
                ->whereBetween('ownership_expires_at', [now(), now()->addDays(10)])
                ->orderBy('ownership_expires_at', 'asc')
                ->limit(6)
                ->get()
                ->map(fn(Lead $l) => $this->serializeLead($l, $user))
                ->values()
                ->all(),
            'my_meetings' => Meeting::with(['lead', 'closer', 'salesHead'])
                ->where('booked_by_id', $user->id)
                ->orderBy('scheduled_start_utc', 'desc')
                ->limit(6)
                ->get()
                ->map(fn(Meeting $m) => $this->serializeMeeting($m, $user))
                ->values()
                ->all(),
            'my_leads' => Lead::where('assigned_booker_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->limit(6)
                ->get()
                ->map(fn(Lead $l) => $this->serializeLead($l, $user))
                ->values()
                ->all(),
            'pending_tasks' => FollowUp::with('lead:id,business_name')
                ->where('assigned_to', $user->id)
                ->where('status', 'pending')
                ->orderBy('due_date', 'asc')
                ->limit(6)
                ->get()
                ->map(fn(FollowUp $f) => [
                    'id' => $f->id,
                    'lead_id' => $f->lead_id,
                    'business_name' => $f->lead?->business_name,
                    'task_type' => $f->task_type,
                    'title' => $f->title,
                    'status' => $f->status,
                    'due_date' => $f->due_date?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'charts' => $this->performanceService->getBookerChartData($user),
            'active_targets' => $this->targetService->getTargetsForUser($user, true)->values()->all(),
            'standing' => $this->leaderboardService->getUserStanding($user, now()->startOfMonth(), now()->endOfMonth(), 'monthly'),
            'achievements' => $this->achievementService->getUserAchievementShowcase($user),
            'gamification' => $this->gamificationService->getUserGamificationSummary($user, $request->input('month')),
            'report_metrics' => $this->performanceReportService->computeBookerMetrics($user, $monthWin['start_utc'], $monthWin['end_utc']),
            'celebrations' => $this->gamificationService->popAllUnseenCelebrations($user)->values()->all(),
        ];
    }

    protected function closerPayload(Request $request, User $user): array
    {
        $today = Carbon::today();
        $this->gamificationService->evaluateClosedMonthRetentionForUser($user);
        $monthWin = $this->gamificationService->resolveCurrentPeriodWindow('monthly');

        return [
            'role' => 'closer',
            'kpis' => [
                'total_assigned_clients' => Lead::where('assigned_closer_id', $user->id)->count(),
                'active_pipeline' => Lead::where('assigned_closer_id', $user->id)->whereNotIn('status', ['deal_won', 'deal_lost', 'not_interested', 'dnc'])->count(),
                'todays_meetings' => Meeting::where('closer_id', $user->id)->whereDate('scheduled_start_utc', $today)->where('status', 'confirmed')->count(),
                'upcoming_meetings' => Meeting::where('closer_id', $user->id)->where('scheduled_start_utc', '>=', now())->where('status', 'confirmed')->count(),
                'completed_meetings' => Meeting::where('closer_id', $user->id)->where('status', 'completed')->count(),
                'follow_up_meetings_count' => Meeting::where('closer_id', $user->id)->where('is_first_meeting', false)->where('status', '!=', 'cancelled')->count(),
                'client_no_shows' => Meeting::where('closer_id', $user->id)->whereHas('attendance', fn($q) => $q->where('overall_status', 'client_no_show'))->count(),
                'cancelled_meetings' => Meeting::where('closer_id', $user->id)->where('status', 'cancelled')->count(),
                'follow_ups_due' => FollowUp::where('assigned_to', $user->id)->where('status', 'pending')->whereDate('due_date', '<=', $today)->count(),
                'demos_requested' => Lead::where('assigned_closer_id', $user->id)->whereIn('status', ['demo_requested', 'demo_scheduled'])->count(),
                'proposals_sent' => Lead::where('assigned_closer_id', $user->id)->whereIn('status', ['proposal_requested', 'proposal_sent'])->count(),
                'active_negotiations' => Lead::where('assigned_closer_id', $user->id)->where('status', 'negotiation')->count(),
                'closure_requests_pending' => DealClosureRequest::where('closer_id', $user->id)->whereIn('status', ['pending_admin', 'resubmitted'])->count(),
                'approved_deals' => DealClosureRequest::where('closer_id', $user->id)->where('status', 'admin_approved')->count(),
                'total_approved_deal_value' => (float) DealClosureRequest::where('closer_id', $user->id)->where('status', 'admin_approved')->sum('deal_amount'),
            ],
            'pending_qualification_reviews' => Meeting::with(['lead', 'bookedBy', 'salesHead'])
                ->where('closer_id', $user->id)
                ->where('status', 'confirmed')
                ->where('qualification_status', Meeting::QUALIFICATION_PENDING_REVIEW)
                ->orderBy('scheduled_start_utc', 'asc')
                ->limit(6)
                ->get()
                ->map(fn(Meeting $m) => $this->serializeMeeting($m, $user))
                ->values()
                ->all(),
            'schedule' => Meeting::with(['lead', 'bookedBy', 'salesHead'])
                ->where('closer_id', $user->id)
                ->where('scheduled_start_utc', '>=', now())
                ->where('status', 'confirmed')
                ->orderBy('scheduled_start_utc', 'asc')
                ->limit(6)
                ->get()
                ->map(fn(Meeting $m) => $this->serializeMeeting($m, $user))
                ->values()
                ->all(),
            'pending_tasks' => FollowUp::with('lead:id,business_name')
                ->where('assigned_to', $user->id)
                ->where('status', 'pending')
                ->orderBy('due_date', 'asc')
                ->limit(6)
                ->get()
                ->map(fn(FollowUp $f) => [
                    'id' => $f->id,
                    'lead_id' => $f->lead_id,
                    'business_name' => $f->lead?->business_name,
                    'task_type' => $f->task_type,
                    'title' => $f->title,
                    'status' => $f->status,
                    'due_date' => $f->due_date?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'charts' => $this->performanceService->getCloserChartData($user),
            'active_targets' => $this->targetService->getTargetsForUser($user, true)->values()->all(),
            'standing' => $this->leaderboardService->getUserStanding($user, now()->startOfMonth(), now()->endOfMonth(), 'monthly'),
            'achievements' => $this->achievementService->getUserAchievementShowcase($user),
            'gamification' => $this->gamificationService->getUserGamificationSummary($user, $request->input('month')),
            'report_metrics' => $this->performanceReportService->computeCloserMetrics($user, $monthWin['start_utc'], $monthWin['end_utc']),
            'celebrations' => $this->gamificationService->popAllUnseenCelebrations($user)->values()->all(),
        ];
    }
}
