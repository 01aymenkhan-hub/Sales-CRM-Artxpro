<?php

namespace App\Http\Controllers;

use App\Models\AlreadyClient;
use App\Models\AuditLog;
use App\Models\ClientProject;
use App\Models\DailySalesReport;
use App\Models\DealClosureRequest;
use App\Models\DncRecord;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\ReschedulingRequest;
use App\Models\SystemSetting;
use App\Models\Target;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\WhatsAppConversation;
use App\Services\AchievementService;
use App\Services\DailyReportService;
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
        protected PerformanceReportService $performanceReportService,
        protected DailyReportService $dailyReportService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();

        if ($user->isAdmin()) {
            return $this->adminDashboard($request, $user);
        }

        return $this->salesPersonDashboard($request, $user);
    }

    protected function adminDashboard(Request $request, User $admin): View
    {
        $today = Carbon::today('Asia/Karachi');
        $range = $request->input('range', '30d');
        [$startDate, $endDate] = match ($range) {
            'today' => [now('Asia/Karachi')->startOfDay()->setTimezone('UTC'), now('Asia/Karachi')->endOfDay()->setTimezone('UTC')],
            '7d' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
            '90d' => [now()->subDays(89)->startOfDay(), now()->endOfDay()],
            'month' => [now()->startOfMonth(), now()->endOfMonth()],
            'all' => [Carbon::create(2020, 1, 1), now()->endOfDay()],
            default => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
        };
        $personFilter = $request->filled('user_id') ? (int) $request->input('user_id') : null;
        $currency = SystemSetting::get('default_currency', 'PKR');

        // Team KPIs
        $totalSalesPersons = User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->count();
        $activeUsers = User::where('status', 'active')->count();

        // Lead & Distribution Pool KPIs
        $totalLeads = Lead::count();
        $activeLeads = Lead::whereNotIn('status', ['not_interested', 'dnc', 'deal_lost'])->count();
        $unassignedPoolCount = Lead::where('lead_pool_status', 'unassigned')
            ->whereNull('assigned_sales_person_id')
            ->whereNotIn('status', ['dnc', 'deal_won'])
            ->count();

        // Meeting KPIs (Online + Physical)
        $meetingsToday = Meeting::whereDate('scheduled_start_utc', now()->toDateString())->where('status', 'confirmed')->count();
        $upcomingMeetings = Meeting::where('scheduled_start_utc', '>=', now())->where('status', 'confirmed')->count();
        $physicalMeetingsUpcoming = Meeting::where('scheduled_start_utc', '>=', now())->where('status', 'confirmed')->where('meeting_mode', 'physical')->count();
        $onlineMeetingsUpcoming = Meeting::where('scheduled_start_utc', '>=', now())->where('status', 'confirmed')->where('meeting_mode', 'online')->count();
        $completedMeetings = Meeting::where('status', 'completed')->count();

        // Revenue KPIs (New Client vs Existing Client Upsell Split!)
        $awaitingReceiptDeals = DealClosureRequest::whereIn('status', ['awaiting_payment_receipt', 'pending_admin', 'resubmitted'])->count();
        $wonDealsCount = DealClosureRequest::won()->count();
        $totalWonRevenue = (float) DealClosureRequest::won()->sum('deal_amount');
        $newClientRevenue = (float) DealClosureRequest::won()->where('client_type', 'new_client')->sum('deal_amount');
        $existingClientRevenue = (float) DealClosureRequest::won()->where('client_type', 'existing_client')->sum('deal_amount');

        // Client Projects & Daily Reports KPIs (with Health Visibility!)
        $activeProjects = ClientProject::with(['milestones', 'cycles', 'alreadyClient'])
            ->where('status', 'active')
            ->get();
        $activeProjectsCount = $activeProjects->count();
        $delayedProjectsCount = $activeProjects->filter(fn($p) => $p->health['key'] === ClientProject::HEALTH_DELAYED)->count();
        $projectsNeedingUpdateCount = $activeProjects->filter(fn($p) => $p->needsClientUpdate(7))->count();
        $todaySubmittedReports = DailySalesReport::whereDate('report_date', $today->toDateString())
            ->where('status', DailySalesReport::STATUS_SUBMITTED)
            ->count();
        $todayDraftReports = DailySalesReport::whereDate('report_date', $today->toDateString())
            ->where('status', DailySalesReport::STATUS_DRAFT)
            ->count();

        $followUpsDue = FollowUp::where('status', 'pending')->whereDate('due_date', '<=', now()->toDateString())->count();
        $dncRecordsCount = DncRecord::where('is_active', true)->count();
        $alreadyClientsCount = AlreadyClient::count();

        // Charts & Leaderboard
        $charts = $this->performanceService->getAdminChartData($startDate, $endDate);
        $topPerformers = $this->leaderboardService->getSalesPersonLeaderboard(now()->startOfMonth(), now()->endOfMonth(), 'monthly')->take(5);

        $activeTargets = Target::with('user')->where('status', 'active')->orderBy('period_end')->get()->map(function ($t) {
            $t->setAttribute('progress', $this->targetService->evaluateTarget($t));
            return $t;
        });
        $targetsAchievedCount = $activeTargets->filter(fn($t) => $t->progress['is_achieved'])->count();

        // Recent items
        $recentMeetings = Meeting::with(['lead', 'salesPerson', 'closer', 'salesHead'])
            ->orderBy('scheduled_start_utc', 'desc')
            ->limit(6)
            ->get();

        $recentLeads = Lead::with(['assignedSalesPerson', 'service'])
            ->orderBy('created_at', 'desc')
            ->limit(6)
            ->get();

        $pendingReceiptList = DealClosureRequest::with(['lead', 'salesPerson', 'closer', 'service'])
            ->whereIn('status', ['awaiting_payment_receipt', 'pending_admin', 'resubmitted'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        $recentDailyReports = DailySalesReport::with('user')
            ->orderByDesc('report_date')
            ->orderByDesc('submitted_at')
            ->limit(6)
            ->get();

        $recentActivityLogs = AuditLog::with('user.role')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        // Unified Sales Team Performance Table
        $teamMembers = User::with('role')
            ->where('status', 'active')
            ->whereHas('role', fn($q) => $q->where('name', 'sales_person'))
            ->orderBy('name')
            ->get();

        $filteredMembers = $personFilter
            ? $teamMembers->filter(fn(User $m) => (int) $m->id === $personFilter)->values()
            : $teamMembers;

        $salesTeamRows = $filteredMembers->map(function (User $member) use ($startDate, $endDate) {
            return [
                'user' => $member,
                'metrics' => $this->performanceReportService->computeSalesPersonMetrics($member, $startDate, $endDate),
            ];
        });

        $topSalesPerson = $salesTeamRows
            ->sortByDesc(fn($r) => ($r['metrics']['deals_won'] * 100000) + ($r['metrics']['approved_revenue'] ?? 0) + ($r['metrics']['meetings_booked'] * 50))
            ->first();

        $recentMilestones = UserAchievement::with(['user.role', 'achievement'])
            ->orderByDesc('unlocked_at')
            ->limit(6)
            ->get();

        return view('dashboards.admin', compact(
            'currency',
            'range',
            'personFilter',
            'teamMembers',
            'salesTeamRows',
            'topSalesPerson',
            'recentMilestones',
            'totalSalesPersons',
            'activeUsers',
            'totalLeads',
            'activeLeads',
            'unassignedPoolCount',
            'meetingsToday',
            'upcomingMeetings',
            'physicalMeetingsUpcoming',
            'onlineMeetingsUpcoming',
            'completedMeetings',
            'awaitingReceiptDeals',
            'wonDealsCount',
            'totalWonRevenue',
            'newClientRevenue',
            'existingClientRevenue',
            'activeProjectsCount',
            'delayedProjectsCount',
            'projectsNeedingUpdateCount',
            'todaySubmittedReports',
            'todayDraftReports',
            'followUpsDue',
            'dncRecordsCount',
            'alreadyClientsCount',
            'recentMeetings',
            'recentLeads',
            'pendingReceiptList',
            'recentDailyReports',
            'recentActivityLogs',
            'charts',
            'topPerformers',
            'activeTargets',
            'targetsAchievedCount'
        ));
    }

    protected function salesPersonDashboard(Request $request, User $user): View
    {
        $currency = SystemSetting::get('default_currency', 'PKR');
        $todayPkt = now('Asia/Karachi')->toDateString();

        // Leads
        $myLeadQuery = Lead::where(fn($q) => $q->where('assigned_sales_person_id', $user->id)->orWhere('assigned_booker_id', $user->id));
        $totalLeads = (clone $myLeadQuery)->count();
        $newLeads = (clone $myLeadQuery)->where('status', 'new')->count();
        $activeLeads = (clone $myLeadQuery)->whereNotIn('status', ['not_interested', 'dnc', 'deal_lost'])->count();

        // Meetings (Online & Physical)
        $myMeetingQuery = Meeting::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('booked_by_id', $user->id)->orWhere('closer_id', $user->id));
        $meetingsBooked = (clone $myMeetingQuery)->where('status', '!=', 'cancelled')->count();
        $upcomingMeetings = (clone $myMeetingQuery)->where('scheduled_start_utc', '>=', now())->where('status', 'confirmed')->count();
        $todaysMeetings = (clone $myMeetingQuery)->whereDate('scheduled_start_utc', now()->toDateString())->where('status', 'confirmed')->count();

        // Deals & New vs Existing Revenue Split
        $myDealQuery = DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id));
        $dealsAwaitingReceipt = (clone $myDealQuery)->whereIn('status', ['awaiting_payment_receipt', 'pending_admin', 'resubmitted'])->count();
        $dealsWon = (clone $myDealQuery)->won()->count();
        $totalWonRevenue = (float) (clone $myDealQuery)->won()->sum('deal_amount');
        $newClientRevenue = (float) (clone $myDealQuery)->won()->where('client_type', 'new_client')->sum('deal_amount');
        $existingClientRevenue = (float) (clone $myDealQuery)->won()->where('client_type', 'existing_client')->sum('deal_amount');

        // Already Clients, Active Projects & WhatsApp Unread
        $myClientsCount = AlreadyClient::where('owner_sales_person_id', $user->id)->count();
        $activeProjectsCount = ClientProject::where('owner_sales_person_id', $user->id)->where('status', 'active')->count();
        $unreadWhatsAppCount = (int) WhatsAppConversation::whereHas('account', fn($q) => $q->where('user_id', $user->id))->sum('unread_count');

        // Follow-ups & Daily EOD Report Status
        $followUpsDue = FollowUp::where('assigned_to', $user->id)->where('status', 'pending')->whereDate('due_date', '<=', now()->toDateString())->count();
        $todayDailyReport = DailySalesReport::where('user_id', $user->id)->whereDate('report_date', $todayPkt)->first();
        $pendingDraftReports = $this->dailyReportService->getPendingDraftsForUser($user);

        // Lists
        $schedule = Meeting::with(['lead', 'salesHead'])
            ->where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id)->orWhere('booked_by_id', $user->id))
            ->where('scheduled_start_utc', '>=', now())
            ->where('status', 'confirmed')
            ->orderBy('scheduled_start_utc', 'asc')
            ->limit(6)
            ->get();

        $myLeads = (clone $myLeadQuery)->with('service')->orderBy('created_at', 'desc')->limit(6)->get();
        $myActiveProjects = ClientProject::with(['alreadyClient', 'service', 'milestones', 'cycles'])
            ->where('owner_sales_person_id', $user->id)
            ->where('status', 'active')
            ->orderBy('updated_at', 'desc')
            ->limit(5)
            ->get();
        $myDelayedProjectsCount = $myActiveProjects->filter(fn($p) => $p->health['key'] === ClientProject::HEALTH_DELAYED)->count();
        $myProjectsNeedingUpdateCount = $myActiveProjects->filter(fn($p) => $p->needsClientUpdate(7))->count();

        $pendingTasks = FollowUp::with('lead')
            ->where('assigned_to', $user->id)
            ->where('status', 'pending')
            ->orderBy('due_date', 'asc')
            ->limit(6)
            ->get();

        $pendingReschedules = ReschedulingRequest::where('requested_by', $user->id)->where('status', 'pending_admin')->count();

        // Charts, Targets, Leaderboard & Point-Free Milestones
        $charts = $this->performanceService->getSalesPersonChartData($user);
        $activeTargets = $this->targetService->getTargetsForUser($user, true);
        $standing = $this->leaderboardService->getUserStanding($user, now()->startOfMonth(), now()->endOfMonth(), 'monthly');
        $achievements = $this->achievementService->getUserAchievementShowcase($user);

        return view('dashboards.sales_person', compact(
            'currency',
            'totalLeads',
            'newLeads',
            'activeLeads',
            'meetingsBooked',
            'upcomingMeetings',
            'todaysMeetings',
            'dealsAwaitingReceipt',
            'dealsWon',
            'totalWonRevenue',
            'newClientRevenue',
            'existingClientRevenue',
            'myClientsCount',
            'activeProjectsCount',
            'unreadWhatsAppCount',
            'followUpsDue',
            'todayDailyReport',
            'pendingDraftReports',
            'schedule',
            'myLeads',
            'myActiveProjects',
            'myDelayedProjectsCount',
            'myProjectsNeedingUpdateCount',
            'pendingTasks',
            'pendingReschedules',
            'charts',
            'activeTargets',
            'standing',
            'achievements'
        ));
    }
}
