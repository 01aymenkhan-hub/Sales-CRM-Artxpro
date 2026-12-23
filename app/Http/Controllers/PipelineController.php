<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\AuditService;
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
        protected NotificationService $notificationService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();

        $query = Lead::with(['assignedSalesPerson', 'service', 'dealClosureRequests'])
            ->whereNotIn('status', ['dnc']);

        if ($user->isSalesPerson()) {
            $query->where(fn($q) => $q->where('assigned_sales_person_id', $user->id)->orWhere('assigned_booker_id', $user->id));
        } elseif ($user->isAdmin() && $request->filled('sales_person_id')) {
            $spId = (int) $request->input('sales_person_id');
            $query->where(fn($q) => $q->where('assigned_sales_person_id', $spId)->orWhere('assigned_booker_id', $spId));
        }

        if ($request->filled('client_type') && in_array($request->input('client_type'), ['new_client', 'existing_client'], true)) {
            $query->where('client_type', $request->input('client_type'));
        }

        $viewMode = $request->input('view', 'kanban');
        $stages = PipelineStage::orderBy('sort_order')->get();

        if ($viewMode === 'table') {
            if ($request->filled('stage')) {
                $query->where('status', $request->input('stage'));
            }
            $leads = $query->orderBy('updated_at', 'desc')->paginate(20)->withQueryString();
        } else {
            $allLeads = $query->orderBy('updated_at', 'desc')->get();
            $kanbanColumns = [];
            foreach ($stages as $stage) {
                $statusKey = str_replace('-', '_', $stage->slug);
                $kanbanColumns[$stage->slug] = [
                    'stage' => $stage,
                    'statusKey' => $statusKey,
                    'leads' => $allLeads->filter(fn($l) => $l->status === $statusKey),
                ];
            }
            $leads = $kanbanColumns;
        }

        $salesPersons = $user->isAdmin()
            ? User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->orderBy('name')->get()
            : collect();

        return view('pipeline.index', compact('leads', 'stages', 'viewMode', 'salesPersons'));
    }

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

        if (!$user->isAdmin() && in_array($lead->status, ['dnc', 'deal_won'], true)) {
            $msg = 'Leads in DNC or Deal Won status are locked and cannot be moved directly on the pipeline.';
            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], 403)
                : back()->withErrors(['status' => $msg]);
        }

        // Strict Payment-Receipt Gate: Deal Won is ONLY achieved after attaching a Client Payment Receipt!
        if ($newStatus === 'deal_won' && !$lead->dealClosureRequests()->won()->exists()) {
            $msg = 'Cannot move directly to Deal Won: Submit the Deal and attach the Client Payment Receipt to officially close & win this deal.';
            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->withErrors(['status' => $msg]);
        }

        $validPipelineStatuses = [
            'new', 'contacted', 'meeting_scheduled', 'meeting_completed', 'interested',
            'follow_up_required', 'demo_requested', 'demo_scheduled', 'proposal_requested',
            'proposal_sent', 'negotiation', 'closure_pending', 'deal_won', 'deal_lost', 'not_interested',
        ];
        if (!in_array($newStatus, $validPipelineStatuses, true)) {
            $msg = 'Invalid pipeline stage selected.';
            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->withErrors(['status' => $msg]);
        }

        $oldStatus = $lead->status;

        if ($newStatus === 'not_interested') {
            $this->notInterestedService->markNotInterested($lead, $user, 'Moved to Not Interested on Sales Pipeline');
        } else {
            $lead->update(['status' => $newStatus]);
        }

        AuditService::log('pipeline_stage_changed', $lead, ['status' => $oldStatus], ['status' => $newStatus], $user);
        $this->notificationService->notifyLeadStatusChanged($lead, $oldStatus, $newStatus, $user);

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
