<?php

namespace App\Http\Controllers;

use App\Models\AlreadyClient;
use App\Models\DealClosureRequest;
use App\Models\DncRecord;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\PerformanceReport;
use App\Models\SystemSetting;
use App\Models\Target;
use App\Models\User;
use App\Services\AuditService;
use App\Services\LeaderboardService;
use App\Services\PerformanceReportService;
use App\Services\PerformanceService;
use App\Services\SpreadsheetImportService;
use App\Services\TargetService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        protected PerformanceService $performanceService,
        protected TargetService $targetService,
        protected LeaderboardService $leaderboardService,
        protected PerformanceReportService $performanceReportService
    ) {}

    protected function parseDateOrDefault(?string $raw, Carbon $default, bool $endOfDay = false): Carbon
    {
        if (empty($raw)) {
            return $default;
        }
        try {
            $parsed = Carbon::parse($raw);
            return $endOfDay ? $parsed->endOfDay() : $parsed->startOfDay();
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public function index(Request $request): View
    {
        $user = Auth::user();
        $currency = SystemSetting::get('default_currency', 'PKR');

        $startDate = $this->parseDateOrDefault($request->input('start_date'), now()->subDays(30)->startOfDay(), false);
        $endDate = $this->parseDateOrDefault($request->input('end_date'), now()->endOfDay(), true);

        // Unified Sales Person Performance Breakdown (with New vs Existing Client Revenue Split)
        $teamQuery = User::whereHas('role', fn($q) => $q->where('name', 'sales_person'));
        if ($user->isSalesPerson()) {
            $teamQuery->where('id', $user->id);
        }

        $salesTeamStats = $teamQuery->orderBy('name')->get()->map(function (User $person) use ($startDate, $endDate) {
            $totalLeads = Lead::where(fn($q) => $q->where('assigned_sales_person_id', $person->id)->orWhere('assigned_booker_id', $person->id))
                ->whereBetween('created_at', [$startDate, $endDate])->count();

            $meetingsBooked = Meeting::where(fn($q) => $q->where('sales_person_id', $person->id)->orWhere('booked_by_id', $person->id))
                ->where('status', '!=', 'cancelled')
                ->whereBetween('created_at', [$startDate, $endDate])->count();

            $meetingsHeld = Meeting::where(fn($q) => $q->where('sales_person_id', $person->id)->orWhere('closer_id', $person->id))
                ->whereBetween('scheduled_start_utc', [$startDate, $endDate])
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held')->orWhere('closer_attended', true))
                ->count();

            $wonQuery = DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $person->id)->orWhere('closer_id', $person->id))
                ->won()
                ->whereBetween('won_at', [$startDate, $endDate]);

            $dealsWon = (clone $wonQuery)->count();
            $totalRevenue = (float) (clone $wonQuery)->sum('deal_amount');
            $newClientRevenue = (float) (clone $wonQuery)->where('client_type', 'new_client')->sum('deal_amount');
            $existingClientRevenue = (float) (clone $wonQuery)->where('client_type', 'existing_client')->sum('deal_amount');

            return [
                'user' => $person,
                'total_leads' => $totalLeads,
                'meetings_booked' => $meetingsBooked,
                'meetings_held' => $meetingsHeld,
                'deals_won' => $dealsWon,
                'total_revenue' => round($totalRevenue, 2),
                'new_client_revenue' => round($newClientRevenue, 2),
                'existing_client_revenue' => round($existingClientRevenue, 2),
                'conversion_rate' => $totalLeads > 0 ? round(($meetingsBooked / $totalLeads) * 100, 1) : 0.0,
            ];
        });

        // Role-scoped Totals
        $leadScope = Lead::whereBetween('created_at', [$startDate, $endDate]);
        $meetingScope = Meeting::where('status', '!=', 'cancelled')->whereBetween('scheduled_start_utc', [$startDate, $endDate]);
        $dealScope = DealClosureRequest::won()->whereBetween('won_at', [$startDate, $endDate]);

        if ($user->isSalesPerson()) {
            $leadScope->where(fn($q) => $q->where('assigned_sales_person_id', $user->id)->orWhere('assigned_booker_id', $user->id));
            $meetingScope->where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('booked_by_id', $user->id));
            $dealScope->where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id));
        }

        $overallStats = [
            'total_leads' => $leadScope->count(),
            'total_meetings' => $meetingScope->count(),
            'total_deals_won' => $dealScope->count(),
            'total_revenue' => (float) (clone $dealScope)->sum('deal_amount'),
            'new_client_revenue' => (float) (clone $dealScope)->where('client_type', 'new_client')->sum('deal_amount'),
            'existing_client_revenue' => (float) (clone $dealScope)->where('client_type', 'existing_client')->sum('deal_amount'),
            'dnc_active' => DncRecord::where('is_active', true)->count(),
            'already_clients' => $user->isAdmin()
                ? AlreadyClient::count()
                : AlreadyClient::where('owner_sales_person_id', $user->id)->count(),
        ];

        $charts = $user->isAdmin()
            ? $this->performanceService->getAdminChartData($startDate, $endDate)
            : $this->performanceService->getSalesPersonChartData($user);

        return view('reports.index', compact('salesTeamStats', 'overallStats', 'startDate', 'endDate', 'charts', 'currency'));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $user = Auth::user();
        $type = $request->input('type', 'sales_team');
        $allowedTypes = ['sales_team', 'leads', 'meetings', 'deals', 'dnc', 'already_clients', 'targets', 'leaderboard'];
        if (!in_array($type, $allowedTypes, true)) {
            $type = 'sales_team';
        }

        if (in_array($type, ['dnc', 'targets'], true) && !$user->isAdmin()) {
            abort(403, 'Only Sales Head can export this report.');
        }

        $startDate = $this->parseDateOrDefault($request->input('start_date'), now()->subDays(30)->startOfDay(), false);
        $endDate = $this->parseDateOrDefault($request->input('end_date'), now()->endOfDay(), true);

        $filename = "salescrm_artxpro_{$type}_" . now()->format('Y-m-d') . '.csv';

        AuditService::log('report_exported', null, null, [
            'report_type' => $type,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'exported_by' => $user->name,
        ], $user);

        return response()->streamDownload(function () use ($type, $user, $startDate, $endDate) {
            $handle = fopen('php://output', 'w');
            $esc = fn($v) => SpreadsheetImportService::escapeForCsvExport((string) $v);

            if ($type === 'leads') {
                fputcsv($handle, ['Company Name', 'Lead Name', 'Designation', 'Contact Number', 'Email', 'Source', 'Client Type', 'Status', 'Sales Person', 'Created At']);
                $q = Lead::with('assignedSalesPerson')->whereBetween('created_at', [$startDate, $endDate]);
                if ($user->isSalesPerson()) {
                    $q->where(fn($s) => $s->where('assigned_sales_person_id', $user->id)->orWhere('assigned_booker_id', $user->id));
                }
                foreach ($q->cursor() as $l) {
                    fputcsv($handle, [
                        $esc($l->business_name),
                        $esc($l->client_name),
                        $esc($l->designation),
                        $esc($l->phone),
                        $esc($l->email),
                        $esc($l->source_of_lead),
                        $esc($l->client_type),
                        $esc($l->status),
                        $esc($l->assignedSalesPerson?->name ?? 'Pool'),
                        $l->created_at?->toDateTimeString(),
                    ]);
                }
            } elseif ($type === 'meetings') {
                fputcsv($handle, ['Title', 'Mode', 'Company', 'Sales Person', 'Sales Head', 'Start (PKT)', 'Location / Zoom', 'Status', 'Attendance']);
                $q = Meeting::with(['lead', 'salesPerson', 'salesHead', 'attendance'])->whereBetween('scheduled_start_utc', [$startDate, $endDate]);
                if ($user->isSalesPerson()) {
                    $q->where(fn($s) => $s->where('sales_person_id', $user->id)->orWhere('booked_by_id', $user->id));
                }
                foreach ($q->cursor() as $m) {
                    fputcsv($handle, [
                        $esc($m->title),
                        $esc(ucfirst($m->meeting_mode ?: 'online')),
                        $esc($m->lead?->business_name),
                        $esc(($m->salesPerson ?? $m->closer)?->name),
                        $esc($m->salesHead?->name),
                        $m->getLocalStart('Asia/Karachi')->format('Y-m-d g:i A'),
                        $esc($m->isPhysical() ? $m->location_address : ($m->zoom_join_url ?: 'Zoom')),
                        $esc($m->status),
                        $esc($m->attendance?->overall_status ?? 'pending'),
                    ]);
                }
            } elseif ($type === 'deals') {
                fputcsv($handle, ['Deal Title', 'Company', 'Client Type', 'Service', 'Sales Person', 'Amount', 'Currency', 'Status', 'Won At']);
                $q = DealClosureRequest::with(['lead', 'salesPerson', 'service'])->whereBetween('created_at', [$startDate, $endDate]);
                if ($user->isSalesPerson()) {
                    $q->where(fn($s) => $s->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id));
                }
                foreach ($q->cursor() as $d) {
                    fputcsv($handle, [
                        $esc($d->deal_title),
                        $esc($d->lead?->business_name),
                        $esc($d->client_type),
                        $esc($d->service?->name ?? 'General'),
                        $esc(($d->salesPerson ?? $d->closer)?->name),
                        number_format((float) $d->deal_amount, 2, '.', ''),
                        $esc($d->currency),
                        $esc($d->status),
                        $d->won_at?->toDateTimeString() ?? 'Awaiting Receipt',
                    ]);
                }
            } elseif ($type === 'dnc') {
                fputcsv($handle, ['Company Name', 'Phone', 'Email', 'Reason', 'Added By', 'Added At']);
                foreach (DncRecord::with('addedByUser')->where('is_active', true)->cursor() as $dnc) {
                    fputcsv($handle, [$esc($dnc->business_name), $esc($dnc->phone), $esc($dnc->email), $esc($dnc->reason), $esc($dnc->addedByUser?->name), $dnc->added_at?->toDateTimeString()]);
                }
            } elseif ($type === 'already_clients') {
                fputcsv($handle, ['Company Name', 'Client Name', 'Owner', 'Phone', 'Email', 'Lifetime Revenue', 'Currency']);
                $q = AlreadyClient::with('owner');
                if ($user->isSalesPerson()) {
                    $q->where('owner_sales_person_id', $user->id);
                }
                foreach ($q->cursor() as $ac) {
                    fputcsv($handle, [$esc($ac->business_name), $esc($ac->client_name), $esc($ac->owner?->name), $esc($ac->phone), $esc($ac->email), number_format($ac->totalLifetimeValue(), 2, '.', ''), $esc($ac->currency)]);
                }
            } elseif ($type === 'targets') {
                fputcsv($handle, ['Target Title', 'Scope', 'Metric', 'Period', 'Target Value', 'Current Value', 'Completion (%)', 'Status']);
                foreach (Target::orderBy('period_end', 'desc')->get() as $t) {
                    $eval = $this->targetService->evaluateTarget($t);
                    fputcsv($handle, [$esc($t->title), $esc($t->scope_type), $esc($t->metricLabel()), $t->period_start->format('Y-m-d') . ' to ' . $t->period_end->format('Y-m-d'), $eval['target'], $eval['current'], $eval['percentage'] . '%', $esc($t->status)]);
                }
            } elseif ($type === 'leaderboard') {
                fputcsv($handle, ['Rank', 'Sales Person', 'Performance Score', 'Target Completion (%)', 'Revenue Won', 'Deals & Meetings']);
                foreach ($this->leaderboardService->getSalesPersonLeaderboard($startDate, $endDate) as $row) {
                    fputcsv($handle, [$row['rank'], $esc($row['name']), $row['performance_score'], $row['target_completion_pct'] . '%', $esc($row['primary_metric_value']), $esc($row['secondary_metric_value'])]);
                }
            } else {
                fputcsv($handle, ['Sales Person', 'Email', 'Leads', 'Meetings Booked', 'Meetings Held', 'Deals Won', 'New Client Revenue', 'Existing Client Revenue', 'Total Revenue']);
                $q = User::whereHas('role', fn($q) => $q->where('name', 'sales_person'));
                if ($user->isSalesPerson()) {
                    $q->where('id', $user->id);
                }
                foreach ($q->get() as $p) {
                    $leads = Lead::where(fn($s) => $s->where('assigned_sales_person_id', $p->id)->orWhere('assigned_booker_id', $p->id))->whereBetween('created_at', [$startDate, $endDate])->count();
                    $booked = Meeting::where(fn($s) => $s->where('sales_person_id', $p->id)->orWhere('booked_by_id', $p->id))->where('status', '!=', 'cancelled')->whereBetween('created_at', [$startDate, $endDate])->count();
                    $held = Meeting::where(fn($s) => $s->where('sales_person_id', $p->id)->orWhere('closer_id', $p->id))->whereBetween('scheduled_start_utc', [$startDate, $endDate])->whereHas('attendance', fn($a) => $a->where('overall_status', 'meeting_held')->orWhere('closer_attended', true))->count();
                    $wonQ = DealClosureRequest::where(fn($s) => $s->where('sales_person_id', $p->id)->orWhere('closer_id', $p->id))->won()->whereBetween('won_at', [$startDate, $endDate]);
                    $won = (clone $wonQ)->count();
                    $newRev = (float) (clone $wonQ)->where('client_type', 'new_client')->sum('deal_amount');
                    $exRev = (float) (clone $wonQ)->where('client_type', 'existing_client')->sum('deal_amount');
                    fputcsv($handle, [$esc($p->name), $esc($p->email), $leads, $booked, $held, $won, number_format($newRev, 2, '.', ''), number_format($exRev, 2, '.', ''), number_format($newRev + $exRev, 2, '.', '')]);
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function printReport(Request $request): View
    {
        $user = Auth::user();
        $currency = SystemSetting::get('default_currency', 'PKR');
        $startDate = $this->parseDateOrDefault($request->input('start_date'), now()->subDays(30)->startOfDay(), false);
        $endDate = $this->parseDateOrDefault($request->input('end_date'), now()->endOfDay(), true);

        AuditService::log('report_printed', null, null, [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ], $user);

        $leadScope = Lead::whereBetween('created_at', [$startDate, $endDate]);
        $meetingScope = Meeting::where('status', '!=', 'cancelled')->whereBetween('scheduled_start_utc', [$startDate, $endDate]);
        $dealScope = DealClosureRequest::won()->whereBetween('won_at', [$startDate, $endDate]);

        if ($user->isSalesPerson()) {
            $leadScope->where(fn($q) => $q->where('assigned_sales_person_id', $user->id)->orWhere('assigned_booker_id', $user->id));
            $meetingScope->where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('booked_by_id', $user->id));
            $dealScope->where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id));
        }

        $overallBoard = $this->leaderboardService->getSalesPersonLeaderboard($startDate, $endDate);
        $totalLeads = $leadScope->count();
        $totalMeetings = $meetingScope->count();
        $approvedDeals = $dealScope->count();
        $approvedRevenue = (float) (clone $dealScope)->sum('deal_amount');
        $newClientRevenue = (float) (clone $dealScope)->where('client_type', 'new_client')->sum('deal_amount');
        $existingClientRevenue = (float) (clone $dealScope)->where('client_type', 'existing_client')->sum('deal_amount');

        return view('reports.print', compact('startDate', 'endDate', 'overallBoard', 'totalLeads', 'totalMeetings', 'approvedDeals', 'approvedRevenue', 'newClientRevenue', 'existingClientRevenue', 'currency'));
    }

    public function periodicIndex(Request $request): View
    {
        $user = Auth::user();
        $reportingTz = $this->performanceReportService->getReportingTimezone();

        $query = PerformanceReport::with('user.role')
            ->orderByDesc('period_start_utc')
            ->orderBy('user_id');

        if (!$user->isAdmin()) {
            $query->where('user_id', $user->id);
        } elseif ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

        if ($request->filled('period_type') && in_array($request->input('period_type'), [
            PerformanceReport::PERIOD_DAILY,
            PerformanceReport::PERIOD_WEEKLY,
            PerformanceReport::PERIOD_MONTHLY,
        ], true)) {
            $query->where('period_type', $request->input('period_type'));
        }

        $reports = $query->paginate(20)->withQueryString();

        $teamMembers = $user->isAdmin()
            ? User::with('role')->whereHas('role', fn($q) => $q->where('name', 'sales_person'))->orderBy('name')->get()
            : collect();

        return view('reports.periodic', compact('reports', 'teamMembers', 'reportingTz'));
    }

    public function periodicShow(PerformanceReport $report): View
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (int) $report->user_id !== (int) $user->id) {
            abort(403, 'You can only view your own performance reports.');
        }

        $report->load('user.role');
        return view('reports.periodic_show', compact('report'));
    }

    public function generatePeriodic(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $period = $request->input('period', 'all');
        if (!in_array($period, ['all', PerformanceReport::PERIOD_DAILY, PerformanceReport::PERIOD_WEEKLY, PerformanceReport::PERIOD_MONTHLY], true)) {
            $period = 'all';
        }

        $summary = $this->performanceReportService->generateAllCompletedReports(null, $period);

        AuditService::log('periodic_reports_generated', null, null, [
            'period' => $period,
            'created' => $summary['created'],
            'skipped_existing' => $summary['skipped_existing'],
            'delivered' => $summary['delivered'],
        ], $user);

        return redirect()->route('reports.periodic')
            ->with('success', "Periodic reports synced: {$summary['created']} created, {$summary['skipped_existing']} already existed, {$summary['delivered']} delivered.");
    }
}
