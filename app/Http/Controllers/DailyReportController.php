<?php

namespace App\Http\Controllers;

use App\Models\DailySalesReport;
use App\Models\User;
use App\Services\DailyReportService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Automated 6:30 PM PKT Day-Shift Daily Sales Reports.
 * - Sales Person: Auto-drafted at 6:30 PM PKT (or manually triggered anytime for half-days),
 *   editable 13 core fields + custom off-system add-ons, explicit Submit, and 1-click Share to WhatsApp / PNG Card.
 * - Sales Head: Full oversight of all submitted & draft team reports.
 */
class DailyReportController extends Controller
{
    public function __construct(
        protected DailyReportService $dailyReportService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();
        $todayPkt = now(DailyReportService::TIMEZONE)->toDateString();

        $query = DailySalesReport::with('user')->orderByDesc('report_date')->orderByDesc('updated_at');

        if ($user->isSalesPerson()) {
            $query->where('user_id', $user->id);
        } elseif ($user->isAdmin()) {
            if ($request->filled('user_id')) {
                $query->where('user_id', (int) $request->input('user_id'));
            }
            if ($request->filled('status') && in_array($request->input('status'), ['draft', 'submitted'], true)) {
                $query->where('status', $request->input('status'));
            }
            if ($request->filled('date')) {
                $query->whereDate('report_date', $request->input('date'));
            }
        }

        $reports = $query->paginate(20)->withQueryString();
        $todayReport = DailySalesReport::where('user_id', $user->id)->whereDate('report_date', $todayPkt)->first();
        $pendingDrafts = $this->dailyReportService->getPendingDraftsForUser($user);

        $salesPersons = $user->isAdmin()
            ? User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->orderBy('name')->get()
            : collect();

        $coreFields = DailySalesReport::CORE_FIELDS;

        return view('daily_reports.index', compact(
            'reports',
            'todayReport',
            'todayPkt',
            'pendingDrafts',
            'salesPersons',
            'coreFields'
        ));
    }

    /**
     * Manual / Half-day trigger: Generate or refresh today's (or chosen date's) draft immediately from CRM logs!
     */
    public function generateNow(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $dateInput = $request->input('report_date');
        $pktDate = $dateInput
            ? Carbon::parse($dateInput, DailyReportService::TIMEZONE)
            : now(DailyReportService::TIMEZONE);

        $report = $this->dailyReportService->generateDraftForUser($user, $pktDate, 'manual', false);

        return redirect()->route('daily_reports.show', $report->id)
            ->with('success', 'Daily Sales Report compiled from CRM & WhatsApp logs! Review, add off-system items, and submit.');
    }

    public function show(DailySalesReport $dailyReport): View
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (int) $dailyReport->user_id !== (int) $user->id) {
            abort(403, 'You can only view your own Daily Sales Reports.');
        }

        $dailyReport->load('user.role');
        $coreFields = DailySalesReport::CORE_FIELDS;
        $canEdit = (int) $dailyReport->user_id === (int) $user->id || $user->isAdmin();
        $whatsappText = $dailyReport->formatForWhatsApp();

        return view('daily_reports.show', compact('dailyReport', 'coreFields', 'canEdit', 'whatsappText'));
    }

    /**
     * Save Draft edits OR Explicitly Submit Report to Sales Head + Slack!
     */
    public function update(Request $request, DailySalesReport $dailyReport): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (int) $dailyReport->user_id !== (int) $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'metrics' => ['required', 'array'],
            'metrics.*' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'custom_entries' => ['nullable', 'array', 'max:25'],
            'custom_entries.*.label' => ['nullable', 'string', 'max:120'],
            'custom_entries.*.value' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'action' => ['required', 'in:save_draft,submit'],
        ]);

        $this->dailyReportService->saveEdits(
            $dailyReport,
            $validated['metrics'],
            $validated['custom_entries'] ?? [],
            $validated['notes'] ?? null
        );

        if ($validated['action'] === 'submit') {
            $this->dailyReportService->submitReport($dailyReport->fresh(), $user);
            return redirect()->route('daily_reports.show', $dailyReport->id)
                ->with('success', 'Daily Sales Report submitted to Sales Head! You can now share it to your WhatsApp group in 1 click.');
        }

        return redirect()->route('daily_reports.show', $dailyReport->id)
            ->with('success', 'Draft saved. Remember to click "Submit Daily Report" once finalized.');
    }

    /**
     * Mark report as shared to WhatsApp Group (for CRM tracking).
     */
    public function markShared(DailySalesReport $dailyReport): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (int) $dailyReport->user_id !== (int) $user->id) {
            abort(403);
        }

        $dailyReport->update(['shared_whatsapp_at' => now()]);

        return back()->with('success', 'Marked as shared to WhatsApp Group.');
    }
}
