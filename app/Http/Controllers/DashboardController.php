<?php

namespace App\Http\Controllers;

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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        protected PerformanceService $performanceService,
        protected TargetService $targetService,
        protected LeaderboardService $leaderboardService,
        protected AchievementService $achievementService,
        protected GamificationService $gamificationService,
        protected PerformanceReportService $performanceReportService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();

        if ($user->isAdmin()) {
            return $this->adminDashboard($request, $user);
        } elseif ($user->isBooker()) {
            return $this->bookerDashboard($request, $user);
        } else {
            return $this->closerDashboard($request, $user);
        }
    }

    protected function adminDashboard(Request $request, User $admin): View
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

        // Users & Team KPIs
        $totalBookers = User::whereHas('role', fn($q) => $q->where('name', 'booker'))->count();
        $totalClosers = User::whereHas('role', fn($q) => $q->where('name', 'closer'))->count();
        $activeUsers = User::where('status', 'active')->count();

        // Lead KPIs
        $totalLeads = Lead::count();
        $activeLeads = Lead::whereNotIn('status', ['not_interested', 'dnc', 'deal_lost'])->count();

        // Meeting KPIs
        $meetingsToday = Meeting::whereDate('scheduled_start_utc', $today)->where('status', 'confirmed')->count();
        $upcomingMeetings = Meeting::where('scheduled_start_utc', '>=', now())->where('status', 'confirmed')->count();
        $completedMeetings = Meeting::where('status', 'completed')->count();
        $cancelledMeetings = Meeting::where('status', 'cancelled')->count();
        $clientNoShows = Meeting::whereHas('attendance', fn($q) => $q->where('overall_status', 'client_no_show'))->count();

        // Pipeline & Closure KPIs
        $followUpsDue = FollowUp::where('status', 'pending')->whereDate('due_date', '<=', $today)->count();
        $activeDeals = Lead::whereIn('status', ['interested', 'follow_up_required', 'demo_requested', 'demo_scheduled', 'proposal_requested', 'proposal_sent', 'negotiation'])->count();
        $proposalsPending = Lead::whereIn('status', ['proposal_requested', 'proposal_sent'])->count();
        $closureRequestsPending = DealClosureRequest::whereIn('status', ['pending_admin', 'resubmitted'])->count();
        $approvedDeals = DealClosureRequest::where('status', 'admin_approved')->count();
        $totalApprovedDealValue = (float) DealClosureRequest::where('status', 'admin_approved')->sum('deal_amount');

        // Registries
        $dncRecordsCount = DncRecord::where('is_active', true)->count();
        $notInterestedRecordsCount = Lead::where('status', 'not_interested')->where('not_interested_expires_at', '>', now())->count();
        $alreadyClientsCount = AlreadyClient::count();

        // Real Chart Data
        $charts = $this->performanceService->getAdminChartData($startDate, $endDate);

        // Top Performers & Target Achievement Stats
        $topPerformers = $this->leaderboardService->getOverallLeaderboard(now()->startOfMonth(), now()->endOfMonth(), 'monthly')->take(5);
        $activeTargets = Target::with('user')->where('status', 'active')->orderBy('period_end')->get()->map(function ($t) {
            $t->setAttribute('progress', $this->targetService->evaluateTarget($t));
            return $t;
        });
        $targetsAchievedCount = $activeTargets->filter(fn($t) => $t->progress['is_achieved'])->count();

        // Recent items
        $recentMeetings = Meeting::with(['lead', 'closer', 'bookedBy'])
            ->orderBy('scheduled_start_utc', 'desc')
            ->limit(6)
            ->get();

        $recentLeads = Lead::with(['assignedBooker', 'assignedCloser'])
            ->orderBy('created_at', 'desc')
            ->limit(6)
            ->get();

        $pendingClosures = DealClosureRequest::with(['lead', 'closer'])
            ->whereIn('status', ['pending_admin', 'resubmitted'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        // Urgent Disqualification Approvals awaiting Admin decision
        $urgentDisqualifications = Meeting::with(['lead', 'bookedBy', 'closer', 'disqualificationRequestedByUser'])
            ->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFICATION_PENDING)
            ->orderBy('disqualification_requested_at', 'asc')
            ->limit(6)
            ->get();
        $urgentDisqualificationCount = Meeting::where('qualification_status', Meeting::QUALIFICATION_DISQUALIFICATION_PENDING)->count();

        // Live Activity Logs across Bookers, Closers & Admin's own actions
        $recentActivityLogs = AuditLog::with('user.role')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        // Team Performance by Role, Person & Date Period (reconciling 100% with PerformanceReportService!)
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
            if ($member->isBooker()) {
                $this->gamificationService->evaluateClosedMonthRetentionForUser($member);
                $rep = $this->performanceReportService->computeBookerMetrics($member, $startDate, $endDate);
                $bookerTeamRows->push([
                    'user' => $member,
                    'metrics' => $rep,
                    'score' => (int) ($rep['gamification']['total_score'] ?? 0),
                    'period_points' => (int) ($rep['gamification']['points_earned'] ?? 0),
                    'level' => $rep['gamification']['current_level'] ?? 'Starter',
                    'streak' => (int) ($rep['gamification']['streak_days'] ?? 0),
                ]);
            } elseif ($member->isCloser()) {
                $this->gamificationService->evaluateClosedMonthRetentionForUser($member);
                $rep = $this->performanceReportService->computeCloserMetrics($member, $startDate, $endDate);
                $closerTeamRows->push([
                    'user' => $member,
                    'metrics' => $rep,
                    'score' => (int) ($rep['gamification']['total_score'] ?? 0),
                    'period_points' => (int) ($rep['gamification']['points_earned'] ?? 0),
                    'level' => $rep['gamification']['current_level'] ?? 'Starter',
                    'streak' => (int) ($rep['gamification']['streak_days'] ?? 0),
                ]);
            }
        }

        // Top Booker & Top Closer strictly based on their respective role metrics
        $topBooker = $bookerTeamRows
            ->sortByDesc(fn($r) => ($r['metrics']['meetings_qualified'] * 1000) + ($r['metrics']['meetings_booked'] * 100) + ($r['metrics']['logged_calls'] * 5) + $r['period_points'])
            ->first();
        $topCloser = $closerTeamRows
            ->sortByDesc(fn($r) => ($r['metrics']['deals_approved'] * 100000) + ($r['metrics']['approved_revenue'] ?? 0) + ($r['metrics']['meetings_held'] * 50) + $r['period_points'])
            ->first();

        // Recent Team Achievements, Level Unlocks & Mission Completions
        $recentGamificationUnlocks = collect()
            ->merge(
                UserLevelUnlock::with('user.role')->orderByDesc('unlocked_at')->limit(6)->get()->map(fn($u) => [
                    'kind' => 'Level Up',
                    'user' => $u->user,
                    'title' => $u->level_name_snapshot . ($u->badge_name_snapshot ? ' · ' . $u->badge_name_snapshot : ''),
                    'points' => (int) $u->points_awarded,
                    'icon' => $u->icon_snapshot ?: 'crown',
                    'at' => $u->unlocked_at,
                ])
            )
            ->merge(
                UserMissionCompletion::with('user.role')->orderByDesc('completed_at')->limit(6)->get()->map(fn($mc) => [
                    'kind' => ucfirst($mc->period_type) . ' Mission',
                    'user' => $mc->user,
                    'title' => $mc->mission_title_snapshot,
                    'points' => (int) $mc->points_awarded,
                    'icon' => 'target',
                    'at' => $mc->completed_at,
                ])
            )
            ->merge(
                UserAchievement::with(['user.role', 'achievement'])->orderByDesc('unlocked_at')->limit(6)->get()->map(fn($ua) => [
                    'kind' => 'Achievement',
                    'user' => $ua->user,
                    'title' => $ua->title_snapshot ?: ($ua->achievement?->title ?? 'Achievement'),
                    'points' => (int) ($ua->points_snapshot ?? $ua->achievement?->points ?? 0),
                    'icon' => $ua->achievement?->icon ?: 'trophy',
                    'at' => $ua->unlocked_at,
                ])
            )
            ->sortByDesc('at')
            ->take(8)
            ->values();

        return view('dashboards.admin', compact(
            'range',
            'roleFilter',
            'personFilter',
            'teamMembers',
            'bookerTeamRows',
            'closerTeamRows',
            'topBooker',
            'topCloser',
            'recentGamificationUnlocks',
            'totalLeads',
            'activeLeads',
            'totalBookers',
            'totalClosers',
            'activeUsers',
            'meetingsToday',
            'upcomingMeetings',
            'completedMeetings',
            'cancelledMeetings',
            'clientNoShows',
            'followUpsDue',
            'activeDeals',
            'proposalsPending',
            'closureRequestsPending',
            'approvedDeals',
            'totalApprovedDealValue',
            'dncRecordsCount',
            'notInterestedRecordsCount',
            'alreadyClientsCount',
            'recentMeetings',
            'recentLeads',
            'pendingClosures',
            'urgentDisqualifications',
            'urgentDisqualificationCount',
            'recentActivityLogs',
            'charts',
            'topPerformers',
            'activeTargets',
            'targetsAchievedCount'
        ));
    }

    protected function bookerDashboard(Request $request, User $user): View
    {
        $totalLeads = Lead::where('assigned_booker_id', $user->id)->count();
        $newLeads = Lead::where('assigned_booker_id', $user->id)->where('status', 'new')->count();
        $activeLeads = Lead::where('assigned_booker_id', $user->id)
            ->whereNotIn('status', ['not_interested', 'dnc', 'deal_lost'])
            ->count();

        $leadsContacted = Lead::where('assigned_booker_id', $user->id)
            ->whereNotNull('last_contact_date')
            ->count();

        $meetingsBooked = Meeting::where('booked_by_id', $user->id)->countsForBookerProgress()->count();
        $bookingQualificationCounts = [
            'total' => Meeting::where('booked_by_id', $user->id)->count(),
            'qualified' => Meeting::where('booked_by_id', $user->id)->countsForBookerProgress()->count(),
            'pending_review' => Meeting::where('booked_by_id', $user->id)->where('status', '!=', 'cancelled')->where('qualification_status', Meeting::QUALIFICATION_PENDING_REVIEW)->count(),
            'pending_admin' => Meeting::where('booked_by_id', $user->id)->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFICATION_PENDING)->count(),
            'disqualified' => Meeting::where('booked_by_id', $user->id)->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFIED)->count(),
        ];
        $upcomingMeetings = Meeting::where('booked_by_id', $user->id)
            ->where('scheduled_start_utc', '>=', now())
            ->where('status', 'confirmed')
            ->count();

        $completedMeetings = Meeting::where('booked_by_id', $user->id)
            ->where('status', 'completed')
            ->count();

        $clientNoShows = Meeting::where('booked_by_id', $user->id)
            ->whereHas('attendance', fn($q) => $q->where('overall_status', 'client_no_show'))
            ->count();

        $followUpsCount = FollowUp::where('assigned_to', $user->id)->where('status', 'pending')->count();
        $conversionRate = $totalLeads > 0 ? round(($meetingsBooked / $totalLeads) * 100, 1) : 0.0;

        $pendingReschedules = ReschedulingRequest::where('requested_by', $user->id)
            ->where('status', 'pending_admin')
            ->count();

        $weeklyBooked = Meeting::where('booked_by_id', $user->id)
            ->countsForBookerProgress()
            ->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])
            ->count();

        $monthlyBooked = Meeting::where('booked_by_id', $user->id)
            ->countsForBookerProgress()
            ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->count();

        // Leads near ownership expiry (within 10 days)
        $leadsNearExpiry = Lead::where('assigned_booker_id', $user->id)
            ->whereNotNull('ownership_expires_at')
            ->whereBetween('ownership_expires_at', [now(), now()->addDays(10)])
            ->orderBy('ownership_expires_at', 'asc')
            ->limit(6)
            ->get();

        $myMeetings = Meeting::with(['lead', 'closer'])
            ->where('booked_by_id', $user->id)
            ->orderBy('scheduled_start_utc', 'desc')
            ->limit(6)
            ->get();

        $myLeads = Lead::where('assigned_booker_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->limit(6)
            ->get();

        // Real Charts, Targets, Leaderboard Position, Gamification Summary & Reconciled Report Metrics
        $this->gamificationService->evaluateClosedMonthRetentionForUser($user);
        $charts = $this->performanceService->getBookerChartData($user);
        $activeTargets = $this->targetService->getTargetsForUser($user, true);
        $standing = $this->leaderboardService->getUserStanding($user, now()->startOfMonth(), now()->endOfMonth(), 'monthly');
        $achievements = $this->achievementService->getUserAchievementShowcase($user);
        $gamification = $this->gamificationService->getUserGamificationSummary($user, $request->input('month'));
        $celebrations = $this->gamificationService->popAllUnseenCelebrations($user);

        // Reconciled metrics for current month matching Periodic Reports
        $monthWin = $this->gamificationService->resolveCurrentPeriodWindow('monthly');
        $bookerReportMetrics = $this->performanceReportService->computeBookerMetrics($user, $monthWin['start_utc'], $monthWin['end_utc']);

        $pendingTasks = FollowUp::with('lead')
            ->where('assigned_to', $user->id)
            ->where('status', 'pending')
            ->orderBy('due_date', 'asc')
            ->limit(6)
            ->get();

        return view('dashboards.booker', compact(
            'totalLeads',
            'newLeads',
            'activeLeads',
            'leadsContacted',
            'meetingsBooked',
            'bookingQualificationCounts',
            'upcomingMeetings',
            'completedMeetings',
            'clientNoShows',
            'followUpsCount',
            'conversionRate',
            'weeklyBooked',
            'monthlyBooked',
            'pendingReschedules',
            'leadsNearExpiry',
            'myMeetings',
            'myLeads',
            'pendingTasks',
            'charts',
            'activeTargets',
            'standing',
            'achievements',
            'gamification',
            'bookerReportMetrics',
            'celebrations'
        ));
    }

    protected function closerDashboard(Request $request, User $user): View
    {
        $today = Carbon::today();

        $totalAssignedClients = Lead::where('assigned_closer_id', $user->id)->count();
        $activePipeline = Lead::where('assigned_closer_id', $user->id)
            ->whereNotIn('status', ['deal_won', 'deal_lost', 'not_interested', 'dnc'])
            ->count();

        $todaysMeetings = Meeting::where('closer_id', $user->id)
            ->whereDate('scheduled_start_utc', $today)
            ->where('status', 'confirmed')
            ->count();

        $upcomingMeetings = Meeting::where('closer_id', $user->id)
            ->where('scheduled_start_utc', '>=', now())
            ->where('status', 'confirmed')
            ->count();

        $completedMeetings = Meeting::where('closer_id', $user->id)
            ->where('status', 'completed')
            ->count();

        $followUpMeetingsCount = Meeting::where('closer_id', $user->id)
            ->where('is_first_meeting', false)
            ->where('status', '!=', 'cancelled')
            ->count();

        $clientNoShows = Meeting::where('closer_id', $user->id)
            ->whereHas('attendance', fn($q) => $q->where('overall_status', 'client_no_show'))
            ->count();

        $cancelledMeetings = Meeting::where('closer_id', $user->id)
            ->where('status', 'cancelled')
            ->count();

        $followUpsDue = FollowUp::where('assigned_to', $user->id)
            ->where('status', 'pending')
            ->whereDate('due_date', '<=', $today)
            ->count();

        $demosRequested = Lead::where('assigned_closer_id', $user->id)->whereIn('status', ['demo_requested', 'demo_scheduled'])->count();
        $proposalsSent = Lead::where('assigned_closer_id', $user->id)->whereIn('status', ['proposal_requested', 'proposal_sent'])->count();
        $activeNegotiations = Lead::where('assigned_closer_id', $user->id)->where('status', 'negotiation')->count();

        $closureRequestsPending = DealClosureRequest::where('closer_id', $user->id)
            ->whereIn('status', ['pending_admin', 'resubmitted'])
            ->count();

        $approvedDeals = DealClosureRequest::where('closer_id', $user->id)
            ->where('status', 'admin_approved')
            ->count();

        $totalApprovedDealValue = (float) DealClosureRequest::where('closer_id', $user->id)
            ->where('status', 'admin_approved')
            ->sum('deal_amount');

        $pendingQualificationReviews = Meeting::with(['lead', 'bookedBy'])
            ->where('closer_id', $user->id)
            ->where('status', 'confirmed')
            ->where('qualification_status', Meeting::QUALIFICATION_PENDING_REVIEW)
            ->orderBy('scheduled_start_utc', 'asc')
            ->limit(6)
            ->get();

        $schedule = Meeting::with(['lead', 'bookedBy'])
            ->where('closer_id', $user->id)
            ->where('scheduled_start_utc', '>=', now())
            ->where('status', 'confirmed')
            ->orderBy('scheduled_start_utc', 'asc')
            ->limit(6)
            ->get();

        $pendingTasks = FollowUp::with('lead')
            ->where('assigned_to', $user->id)
            ->where('status', 'pending')
            ->orderBy('due_date', 'asc')
            ->limit(6)
            ->get();

        // Real Charts, Targets, Leaderboard Position, Gamification Summary & Reconciled Report Metrics
        $this->gamificationService->evaluateClosedMonthRetentionForUser($user);
        $charts = $this->performanceService->getCloserChartData($user);
        $activeTargets = $this->targetService->getTargetsForUser($user, true);
        $standing = $this->leaderboardService->getUserStanding($user, now()->startOfMonth(), now()->endOfMonth(), 'monthly');
        $achievements = $this->achievementService->getUserAchievementShowcase($user);
        $gamification = $this->gamificationService->getUserGamificationSummary($user, $request->input('month'));
        $celebrations = $this->gamificationService->popAllUnseenCelebrations($user);

        // Reconciled metrics for current month matching Periodic Reports
        $monthWin = $this->gamificationService->resolveCurrentPeriodWindow('monthly');
        $closerReportMetrics = $this->performanceReportService->computeCloserMetrics($user, $monthWin['start_utc'], $monthWin['end_utc']);

        return view('dashboards.closer', compact(
            'totalAssignedClients',
            'activePipeline',
            'todaysMeetings',
            'upcomingMeetings',
            'completedMeetings',
            'followUpMeetingsCount',
            'clientNoShows',
            'cancelledMeetings',
            'followUpsDue',
            'demosRequested',
            'proposalsSent',
            'activeNegotiations',
            'closureRequestsPending',
            'approvedDeals',
            'totalApprovedDealValue',
            'pendingQualificationReviews',
            'schedule',
            'pendingTasks',
            'charts',
            'activeTargets',
            'standing',
            'achievements',
            'gamification',
            'closerReportMetrics',
            'celebrations'
        ));
    }
}
