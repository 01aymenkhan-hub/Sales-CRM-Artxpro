<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\AuditService;
use App\Services\ClickUpService;
use App\Services\NotificationService;
use App\Services\NotInterestedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PipelineController extends Controller
{
    public function __construct(
        protected NotInterestedService $notInterestedService,
        protected ClickUpService $clickUpService,
        protected NotificationService $notificationService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();

        $query = Lead::with(['assignedBooker', 'assignedCloser', 'dealClosureRequests'])
            ->whereNotIn('status', ['dnc']);

        if ($user->isCloser()) {
            $query->where('assigned_closer_id', $user->id);
        }

        // Filter by Closer (Admin only)
        if ($user->isAdmin() && $request->filled('closer_id')) {
            $query->where('assigned_closer_id', $request->input('closer_id'));
        }

        // Filter by Booker (Admin only)
        if ($user->isAdmin() && $request->filled('booker_id')) {
            $query->where('assigned_booker_id', $request->input('booker_id'));
        }

        $viewMode = $request->input('view', 'kanban'); // 'kanban' or 'table'
        $stages = PipelineStage::orderBy('sort_order')->get();

        if ($viewMode === 'table') {
            if ($request->filled('stage')) {
                $query->where('status', $request->input('stage'));
            }
            $leads = $query->orderBy('updated_at', 'desc')->paginate(20)->withQueryString();
        } else {
            // Group leads by stage for Kanban
            $allLeads = $query->orderBy('updated_at', 'desc')->get();
            $kanbanColumns = [];
            foreach ($stages as $stage) {
                // Map slug to lead status
                $statusKey = str_replace('-', '_', $stage->slug);
                $kanbanColumns[$stage->slug] = [
                    'stage' => $stage,
                    'statusKey' => $statusKey,
                    'leads' => $allLeads->filter(fn($l) => $l->status === $statusKey),
                ];
            }
            $leads = $kanbanColumns;
        }

        $closers = $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'closer'))->get() : collect();
        $bookers = $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'booker'))->get() : collect();

        return view('pipeline.index', compact('leads', 'stages', 'viewMode', 'closers', 'bookers'));
    }

    /**
     * Update lead pipeline stage (AJAX or form POST)
     */
    public function updateStage(Request $request, Lead $lead): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canAccessLead($lead)) {
            abort(403);
        }

        $validated = $request->validate([
            'status' => ['required', 'string'],
        ]);

        $newStatus = str_replace('-', '_', $validated['status']);

        // Terminal & compliance-locked leads cannot be moved out of DNC or Deal Won by non-Admins
        if (!$user->isAdmin() && in_array($lead->status, ['dnc', 'deal_won'], true)) {
            $msg = 'Leads in DNC or Deal Won status are locked and cannot be moved directly on the pipeline.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            return back()->withErrors(['status' => $msg]);
        }

        // Protection: Deal Won can ONLY be reached through Admin Deal Closure approval!
        if ($newStatus === 'deal_won' && !$lead->alreadyClientRecord()->exists()) {
            $msg = 'Cannot move directly to Deal Won: A Deal Closure Request must be submitted by the Closer and approved by Admin.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->withErrors(['status' => $msg]);
        }

        // Strict allow-list against valid pipeline stages (block arbitrary strings & direct dnc bypass)
        $validPipelineStatuses = [
            'new', 'contacted', 'meeting_scheduled', 'meeting_completed', 'interested',
            'follow_up_required', 'demo_requested', 'demo_scheduled', 'proposal_requested',
            'proposal_sent', 'negotiation', 'closure_pending', 'deal_won', 'deal_lost', 'not_interested',
        ];
        if (!in_array($newStatus, $validPipelineStatuses, true)) {
            $msg = 'Invalid pipeline stage selected.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->withErrors(['status' => $msg]);
        }

        $oldStatus = $lead->status;

        if ($newStatus === 'not_interested') {
            $this->notInterestedService->markNotInterested($lead, $user, 'Moved to Not Interested on Sales Pipeline');
        } else {
            $lead->update(['status' => $newStatus]);
        }

        AuditService::log('pipeline_stage_changed', $lead, ['status' => $oldStatus], ['status' => $newStatus], $user);
        $this->notificationService->notifyLeadStatusChanged($lead, $oldStatus, $newStatus, $user);

        if (in_array($newStatus, ['demo_requested', 'proposal_requested'], true)) {
            $this->clickUpService->dispatchEvent($newStatus, $lead, [
                'notes' => 'Moved to ' . ucwords(str_replace('_', ' ', $newStatus)) . ' on Sales Pipeline by ' . $user->name,
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Pipeline stage updated successfully.',
                'lead_id' => $lead->id,
                'new_status' => $newStatus,
            ]);
        }

        return back()->with('success', 'Pipeline stage updated successfully.');
    }
}
