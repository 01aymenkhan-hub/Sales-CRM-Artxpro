<?php

namespace App\Http\Controllers;

use App\Models\AlreadyClient;
use App\Models\DealClosureRequest;
use App\Models\DncRecord;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\PerformanceReport;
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

        $startDate = $this->parseDateOrDefault($request->input('start_date'), now()->subDays(30)->startOfDay(), false);
        $endDate = $this->parseDateOrDefault($request->input('end_date'), now()->endOfDay(), true);

        // 1. Booker Performance Stats
        $bookersQuery = User::whereHas('role', fn($q) => $q->where('name', 'booker'));
        if ($user->isBooker()) {
            $bookersQuery->where('id', $user->id);
        } elseif ($user->isCloser()) {
            $bookersQuery->whereRaw('1 = 0');
        }

        $bookers = $bookersQuery->get()->map(function ($booker) use ($startDate, $endDate) {
            $totalLeads = Lead::where('assigned_booker_id', $booker->id)->whereBetween('created_at', [$startDate, $endDate])->count();
            $contacted = Lead::where('assigned_booker_id', $booker->id)->whereNotNull('last_contact_date')->whereBetween('created_at', [$startDate, $endDate])->count();
            $meetingsBooked = Meeting::where('booked_by_id', $booker->id)->where('status', '!=', 'cancelled')->whereBetween('created_at', [$startDate, $endDate])->count();
            $meetingsHeld = Meeting::where('booked_by_id', $booker->id)
                ->whereBetween('scheduled_start_utc', [$startDate, $endDate])
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held'))
                ->count();
            $noShows = Meeting::where('booked_by_id', $booker->id)
                ->whereBetween('scheduled_start_utc', [$startDate, $endDate])
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'client_no_show'))
                ->count();

            $convRate = $totalLeads > 0 ? round(($meetingsBooked / $totalLeads) * 100, 1) : 0;
            $noShowRate = $meetingsBooked > 0 ? round(($noShows / $meetingsBooked) * 100, 1) : 0;

            return [
                'user' => $booker,
                'total_leads' => $totalLeads,
                'contacted_leads' => $contacted,
                'meetings_booked' => $meetingsBooked,
                'meetings_held' => $meetingsHeld,
                'no_shows' => $noShows,
                'conversion_rate' => $convRate,
                'no_show_rate' => $noShowRate,
            ];
        });

        // 2. Closer Performance Stats
        $closersQuery = User::whereHas('role', fn($q) => $q->where('name', 'closer'));
        if ($user->isCloser()) {
            $closersQuery->where('id', $user->id);
        } elseif ($user->isBooker()) {
            $closersQuery->whereRaw('1 = 0');
        }

        $closers = $closersQuery->get()->map(function ($closer) use ($startDate, $endDate) {
            $firstMeetings = Meeting::where('closer_id', $closer->id)
                ->where('is_first_meeting', true)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_start_utc', [$startDate, $endDate])
                ->count();

            $followUpMeetings = Meeting::where('closer_id', $closer->id)
                ->where('is_first_meeting', false)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_start_utc', [$startDate, $endDate])
                ->count();

            $meetingsHeld = Meeting::where('closer_id', $closer->id)
                ->whereBetween('scheduled_start_utc', [$startDate, $endDate])
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held'))
                ->count();

            $noShows = Meeting::where('closer_id', $closer->id)
                ->whereBetween('scheduled_start_utc', [$startDate, $endDate])
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'client_no_show'))
                ->count();

            $dealsSubmitted = DealClosureRequest::where('closer_id', $closer->id)
                ->whereBetween('created_at', [$startDate, $endDate])
                ->count();

            $dealsApproved = DealClosureRequest::where('closer_id', $closer->id)
                ->where('status', 'admin_approved')
                ->whereBetween('admin_reviewed_at', [$startDate, $endDate])
                ->count();

            $totalRevenue = (float) DealClosureRequest::where('closer_id', $closer->id)
                ->where('status', 'admin_approved')
                ->whereBetween('admin_reviewed_at', [$startDate, $endDate])
                ->sum('deal_amount');

            $dealConversion = $firstMeetings > 0 ? round(($dealsApproved / $firstMeetings) * 100, 1) : 0;

            return [
                'user' => $closer,
                'first_meetings' => $firstMeetings,
                'follow_up_meetings' => $followUpMeetings,
                'meetings_held' => $meetingsHeld,
                'no_shows' => $noShows,
                'deals_submitted' => $dealsSubmitted,
                'deals_approved' => $dealsApproved,
                'total_revenue' => $totalRevenue,
                'deal_conversion_rate' => $dealConversion,
            ];
        });

        // 3. Role-scoped Totals
        $leadScope = Lead::whereBetween('created_at', [$startDate, $endDate]);
        $meetingScope = Meeting::where('status', '!=', 'cancelled')->whereBetween('scheduled_start_utc', [$startDate, $endDate]);
        $dealScope = DealClosureRequest::where('status', 'admin_approved')->whereBetween('admin_reviewed_at', [$startDate, $endDate]);

        if ($user->isBooker()) {
            $leadScope->where('assigned_booker_id', $user->id);
            $meetingScope->where('booked_by_id', $user->id);
            $dealScope->whereRaw('1 = 0');
        } elseif ($user->isCloser()) {
            $leadScope->where('assigned_closer_id', $user->id);
            $meetingScope->where('closer_id', $user->id);
            $dealScope->where('closer_id', $user->id);
        }

        $overallStats = [
            'total_leads' => $leadScope->count(),
            'total_meetings' => $meetingScope->count(),
            'total_deals_won' => $dealScope->count(),
            'total_revenue' => (float) (clone $dealScope)->sum('deal_amount'),
            'dnc_active' => DncRecord::where('is_active', true)->count(),
            'already_clients' => AlreadyClient::count(),
        ];

        $charts = $user->isAdmin()
            ? $this->performanceService->getAdminChartData($startDate, $endDate)
            : ($user->isCloser()
                ? $this->performanceService->getCloserChartData($user)
                : $this->performanceService->getBookerChartData($user));

        return view('reports.index', compact('bookers', 'closers', 'overallStats', 'startDate', 'endDate', 'charts'));
    }

    /**
     * Formula-safe CSV export with role scoping, date filters, and mandatory Audit Logging
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $user = Auth::user();
        $defaultType = $user->isBooker() ? 'bookers' : 'closers';
        $type = $request->input('type', $defaultType);
        $allowedTypes = ['bookers', 'closers', 'leads', 'meetings', 'deals', 'dnc', 'already_clients', 'targets', 'leaderboard'];
        if (!in_array($type, $allowedTypes, true)) {
            $type = $defaultType;
        }

        // Sensitive company-wide registry exports require Admin
        if (in_array($type, ['dnc', 'already_clients', 'targets'], true) && !$user->isAdmin()) {
            abort(403, 'Only Admin / Sales Head can export this sensitive report.');
        }

        // Prevent cross-role data leakage
        if ($user->isBooker() && in_array($type, ['closers', 'deals'], true)) {
            abort(403, 'Bookers cannot export Closer performance or Deal revenue reports.');
        }
        if ($user->isCloser() && $type === 'bookers') {
            abort(403, 'Closers cannot export Booker performance reports.');
        }

        $startDate = $this->parseDateOrDefault($request->input('start_date'), now()->subDays(30)->startOfDay(), false);
        $endDate = $this->parseDateOrDefault($request->input('end_date'), now()->endOfDay(), true);

        $filename = "sales_crm_{$type}_report_" . now()->format('Y-m-d') . '.csv';

        AuditService::log('report_exported', null, null, [
            'report_type' => $type,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'exported_by' => $user->name,
        ], $user);

        return response()->streamDownload(function () use ($type, $user, $startDate, $endDate) {
            $handle = fopen('php://output', 'w');
            $esc = fn($v) => SpreadsheetImportService::escapeForCsvExport((string)$v);

            if ($type === 'bookers') {
                fputcsv($handle, ['Booker Name', 'Email', 'Total Leads', 'Meetings Booked', 'Meetings Held', 'Client No-Shows', 'Conversion Rate (%)']);
                $q = User::whereHas('role', fn($q) => $q->where('name', 'booker'));
                if ($user->isBooker()) {
                    $q->where('id', $user->id);
                }
                foreach ($q->get() as $b) {
                    $total = Lead::where('assigned_booker_id', $b->id)->whereBetween('created_at', [$startDate, $endDate])->count();
                    $booked = Meeting::where('booked_by_id', $b->id)->where('status', '!=', 'cancelled')->whereBetween('created_at', [$startDate, $endDate])->count();
                    $held = Meeting::where('booked_by_id', $b->id)->whereBetween('scheduled_start_utc', [$startDate, $endDate])->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held'))->count();
                    $noShows = Meeting::where('booked_by_id', $b->id)->whereBetween('scheduled_start_utc', [$startDate, $endDate])->whereHas('attendance', fn($q) => $q->where('overall_status', 'client_no_show'))->count();
                    $conv = $total > 0 ? round(($booked / $total) * 100, 1) : 0;
                    fputcsv($handle, [$esc($b->name), $esc($b->email), $total, $booked, $held, $noShows, $conv . '%']);
                }
            } elseif ($type === 'leads') {
                fputcsv($handle, ['Business Name', 'Client Name', 'Phone', 'Email', 'Status', 'Booker', 'Closer', 'Created At']);
                $q = Lead::with(['assignedBooker', 'assignedCloser'])->whereBetween('created_at', [$startDate, $endDate]);
                if ($user->isBooker()) {
                    $q->where('assigned_booker_id', $user->id);
                } elseif ($user->isCloser()) {
                    $q->where('assigned_closer_id', $user->id);
                }
                foreach ($q->cursor() as $l) {
                    fputcsv($handle, [
                        $esc($l->business_name),
                        $esc($l->client_name),
                        $esc($l->phone),
                        $esc($l->email),
                        $esc($l->status),
                        $esc($l->assignedBooker?->name ?? 'Unassigned'),
                        $esc($l->assignedCloser?->name ?? 'Unassigned'),
                        $l->created_at?->toDateTimeString(),
                    ]);
                }
            } elseif ($type === 'meetings') {
                fputcsv($handle, ['Title', 'Business Name', 'Booked By', 'Closer', 'Start (UTC)', 'Status', 'Attendance', 'Outcome']);
                $q = Meeting::with(['lead', 'bookedBy', 'closer', 'attendance', 'outcome'])->whereBetween('scheduled_start_utc', [$startDate, $endDate]);
                if ($user->isBooker()) {
                    $q->where('booked_by_id', $user->id);
                } elseif ($user->isCloser()) {
                    $q->where('closer_id', $user->id);
                }
                foreach ($q->cursor() as $m) {
                    fputcsv($handle, [
                        $esc($m->title),
                        $esc($m->lead?->business_name),
                        $esc($m->bookedBy?->name),
                        $esc($m->closer?->name),
                        $m->scheduled_start_utc?->toDateTimeString(),
                        $esc($m->status),
                        $esc($m->attendance?->overall_status ?? 'pending'),
                        $esc($m->outcome?->outcome ?? 'pending'),
                    ]);
                }
            } elseif ($type === 'deals') {
                fputcsv($handle, ['Deal Title', 'Client Business', 'Closer', 'Amount', 'Currency', 'Status', 'Reviewed At']);
                $q = DealClosureRequest::with(['lead', 'closer'])->whereBetween('created_at', [$startDate, $endDate]);
                if ($user->isCloser()) {
                    $q->where('closer_id', $user->id);
                } elseif ($user->isBooker()) {
                    $q->whereRaw('1 = 0');
                }
                foreach ($q->cursor() as $d) {
                    fputcsv($handle, [
                        $esc($d->deal_title),
                        $esc($d->lead?->business_name),
                        $esc($d->closer?->name),
                        number_format((float)$d->deal_amount, 2, '.', ''),
                        $esc($d->currency),
                        $esc($d->status),
                        $d->admin_reviewed_at?->toDateTimeString() ?? 'Pending',
                    ]);
                }
            } elseif ($type === 'dnc') {
                fputcsv($handle, ['Business Name', 'Phone', 'Email', 'Reason', 'Added By', 'Added At']);
                foreach (DncRecord::with('addedByUser')->where('is_active', true)->cursor() as $dnc) {
                    fputcsv($handle, [$esc($dnc->business_name), $esc($dnc->phone), $esc($dnc->email), $esc($dnc->reason), $esc($dnc->addedByUser?->name), $dnc->added_at?->toDateTimeString()]);
                }
            } elseif ($type === 'already_clients') {
                fputcsv($handle, ['Business Name', 'Client Name', 'Phone', 'Email', 'Approved Amount', 'Currency', 'Approved At']);
                foreach (AlreadyClient::cursor() as $ac) {
                    fputcsv($handle, [$esc($ac->business_name), $esc($ac->client_name), $esc($ac->phone), $esc($ac->email), number_format((float)$ac->approved_deal_amount, 2, '.', ''), $esc($ac->currency), $ac->approved_at?->toDateTimeString()]);
                }
            } elseif ($type === 'targets') {
                fputcsv($handle, ['Target Title', 'Scope', 'Metric', 'Period', 'Target Value', 'Current Value', 'Completion (%)', 'Status']);
                foreach (Target::orderBy('period_end', 'desc')->get() as $t) {
                    $eval = $this->targetService->evaluateTarget($t);
                    fputcsv($handle, [$esc($t->title), $esc($t->scope_type), $esc($t->metricLabel()), $t->period_start->format('Y-m-d') . ' to ' . $t->period_end->format('Y-m-d'), $eval['target'], $eval['current'], $eval['percentage'] . '%', $esc($t->status)]);
                }
            } elseif ($type === 'leaderboard') {
                fputcsv($handle, ['Rank', 'Name', 'Role', 'Performance Score', 'Target Completion (%)', 'Key Metric']);
                foreach ($this->leaderboardService->getOverallLeaderboard($startDate, $endDate) as $row) {
                    fputcsv($handle, [$row['rank'], $esc($row['name']), $esc($row['role']), $row['performance_score'], $row['target_completion_pct'] . '%', $esc($row['primary_metric_label'] . ': ' . $row['primary_metric_value'])]);
                }
            } else {
                // closers default
                fputcsv($handle, ['Closer Name', 'Email', 'First Meetings', 'Follow-up Meetings', 'Meetings Held', 'Deals Submitted', 'Deals Approved', 'Revenue ($)', 'Conversion (%)']);
                $q = User::whereHas('role', fn($q) => $q->where('name', 'closer'));
                if ($user->isCloser()) {
                    $q->where('id', $user->id);
                }
                foreach ($q->get() as $c) {
                    $first = Meeting::where('closer_id', $c->id)->where('is_first_meeting', true)->where('status', '!=', 'cancelled')->whereBetween('scheduled_start_utc', [$startDate, $endDate])->count();
                    $follow = Meeting::where('closer_id', $c->id)->where('is_first_meeting', false)->where('status', '!=', 'cancelled')->whereBetween('scheduled_start_utc', [$startDate, $endDate])->count();
                    $held = Meeting::where('closer_id', $c->id)->whereBetween('scheduled_start_utc', [$startDate, $endDate])->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held'))->count();
                    $sub = DealClosureRequest::where('closer_id', $c->id)->whereBetween('created_at', [$startDate, $endDate])->count();
                    $app = DealClosureRequest::where('closer_id', $c->id)->where('status', 'admin_approved')->whereBetween('admin_reviewed_at', [$startDate, $endDate])->count();
                    $rev = DealClosureRequest::where('closer_id', $c->id)->where('status', 'admin_approved')->whereBetween('admin_reviewed_at', [$startDate, $endDate])->sum('deal_amount');
                    $conv = $first > 0 ? round(($app / $first) * 100, 1) : 0;
                    fputcsv($handle, [$esc($c->name), $esc($c->email), $first, $follow, $held, $sub, $app, number_format((float)$rev, 2, '.', ''), $conv . '%']);
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Printable PDF-ready executive report view (strictly role-scoped)
     */
    public function printReport(Request $request): View
    {
        $user = Auth::user();
        $startDate = $this->parseDateOrDefault($request->input('start_date'), now()->subDays(30)->startOfDay(), false);
        $endDate = $this->parseDateOrDefault($request->input('end_date'), now()->endOfDay(), true);

        AuditService::log('report_printed', null, null, [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ], $user);

        $leadScope = Lead::whereBetween('created_at', [$startDate, $endDate]);
        $meetingScope = Meeting::where('status', '!=', 'cancelled')->whereBetween('scheduled_start_utc', [$startDate, $endDate]);
        $dealScope = DealClosureRequest::where('status', 'admin_approved')->whereBetween('admin_reviewed_at', [$startDate, $endDate]);

        if ($user->isBooker()) {
            $leadScope->where('assigned_booker_id', $user->id);
            $meetingScope->where('booked_by_id', $user->id);
            $dealScope->whereRaw('1 = 0');
            $overallBoard = $this->leaderboardService->getBookerLeaderboard($startDate, $endDate);
        } elseif ($user->isCloser()) {
            $leadScope->where('assigned_closer_id', $user->id);
            $meetingScope->where('closer_id', $user->id);
            $dealScope->where('closer_id', $user->id);
            $overallBoard = $this->leaderboardService->getCloserLeaderboard($startDate, $endDate);
        } else {
            $overallBoard = $this->leaderboardService->getOverallLeaderboard($startDate, $endDate);
        }

        $totalLeads = $leadScope->count();
        $totalMeetings = $meetingScope->count();
        $approvedDeals = $dealScope->count();
        $approvedRevenue = (float) (clone $dealScope)->sum('deal_amount');

        return view('reports.print', compact('startDate', 'endDate', 'overallBoard', 'totalLeads', 'totalMeetings', 'approvedDeals', 'approvedRevenue'));
    }

    /**
     * Individual Daily, Weekly & Monthly Performance Reports
     * - Bookers & Closers can view ONLY their own reports
     * - Sales Head (Admin) can view all team reports filtered by person, role, and period
     */
    public function periodicIndex(Request $request): View
    {
        $user = Auth::user();
        $reportingTz = $this->performanceReportService->getReportingTimezone();

        $query = PerformanceReport::with('user.role')
            ->orderByDesc('period_start_utc')
            ->orderBy('role_name')
            ->orderBy('user_id');

        if (!$user->isAdmin()) {
            $query->where('user_id', $user->id);
        } else {
            if ($request->filled('user_id')) {
                $query->where('user_id', (int) $request->input('user_id'));
            }
            if ($request->filled('role') && in_array($request->input('role'), ['booker', 'closer'], true)) {
                $query->where('role_name', $request->input('role'));
            }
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
            ? User::with('role')
                ->whereHas('role', fn($q) => $q->whereIn('name', ['booker', 'closer']))
                ->orderBy('name')
                ->get()
            : collect();

        return view('reports.periodic', compact('reports', 'teamMembers', 'reportingTz'));
    }

    /**
     * Detailed view of a single individual periodic performance report (strictly permission-checked)
     */
    public function periodicShow(PerformanceReport $report): View
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (int) $report->user_id !== (int) $user->id) {
            abort(403, 'You can only view your own performance reports.');
        }

        $report->load('user.role');
        return view('reports.periodic_show', compact('report'));
    }

    /**
     * Sales Head (Admin) on-demand trigger for completed daily/weekly/monthly reports (strictly idempotent)
     */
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
            ->with('success', "Periodic reports synced: {$summary['created']} new report(s) created, {$summary['skipped_existing']} already existed, {$summary['delivered']} delivered via notifications.");
    }
}
