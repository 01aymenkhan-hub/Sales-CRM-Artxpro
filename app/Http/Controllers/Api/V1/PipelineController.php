<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\AuditService;
use App\Services\ClickUpService;
use App\Services\NotificationService;
use App\Services\NotInterestedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PipelineController extends ApiController
{
    public function __construct(
        protected NotInterestedService $notInterestedService,
        protected ClickUpService $clickUpService,
        protected NotificationService $notificationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();

        $query = Lead::with(['assignedBooker', 'assignedCloser', 'callingColumn', 'dealClosureRequests'])
            ->whereNotIn('status', ['dnc']);

        if ($user->isCloser()) {
            $query->where('assigned_closer_id', $user->id);
        } elseif ($user->isBooker()) {
            $query->where('assigned_booker_id', $user->id);
        }

        if ($user->isAdmin() && $request->filled('closer_id')) {
            $query->where('assigned_closer_id', $request->input('closer_id'));
        }
        if ($user->isAdmin() && $request->filled('booker_id')) {
            $query->where('assigned_booker_id', $request->input('booker_id'));
        }

        $viewMode = $request->input('view', 'kanban');
        $stages = PipelineStage::orderBy('sort_order')->get();

        if ($viewMode === 'table') {
            if ($request->filled('stage')) {
                $query->where('status', $request->input('stage'));
            }
            $perPage = min(100, max(5, (int) $request->integer('per_page', 20)));
            $leads = $query->orderByDesc('updated_at')->paginate($perPage);

            return $this->paginated(
                $leads,
                fn(Lead $l) => $this->serializeLead($l, $user),
                'Pipeline table retrieved.',
                [
                    'view_mode' => 'table',
                    'stages' => $stages,
                    'closers' => $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'closer'))->get(['id', 'name', 'email']) : [],
                    'bookers' => $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'booker'))->get(['id', 'name', 'email']) : [],
                ]
            );
        }

        $allLeads = $query->orderByDesc('updated_at')->get();
        $kanbanColumns = [];
        foreach ($stages as $stage) {
            $statusKey = str_replace('-', '_', $stage->slug);
            $stageLeads = $allLeads->filter(fn($l) => $l->status === $statusKey)->map(fn($l) => $this->serializeLead($l, $user))->values();
            $kanbanColumns[] = [
                'stage' => $stage,
                'status_key' => $statusKey,
                'lead_count' => $stageLeads->count(),
                'leads' => $stageLeads,
            ];
        }

        return $this->ok([
            'view_mode' => 'kanban',
            'stages' => $stages,
            'columns' => $kanbanColumns,
            'closers' => $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'closer'))->get(['id', 'name', 'email']) : [],
            'bookers' => $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'booker'))->get(['id', 'name', 'email']) : [],
        ]);
    }

    public function updateStage(Request $request, Lead $lead): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->canAccessLead($lead)) {
            return $this->fail('Unauthorized.', 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'string'],
        ]);

        $newStatus = str_replace('-', '_', $validated['status']);

        if (!$user->isAdmin() && in_array($lead->status, ['dnc', 'deal_won'], true)) {
            return $this->fail('Leads in DNC or Deal Won status are locked and cannot be moved directly on the pipeline.', 403);
        }

        if ($newStatus === 'deal_won' && !$lead->alreadyClientRecord()->exists()) {
            return $this->fail('Cannot move directly to Deal Won: A Deal Closure Request must be submitted by the Closer and approved by Admin.', 422);
        }

        $validPipelineStatuses = [
            'new', 'contacted', 'meeting_scheduled', 'meeting_completed', 'interested',
            'follow_up_required', 'demo_requested', 'demo_scheduled', 'proposal_requested',
            'proposal_sent', 'negotiation', 'closure_pending', 'deal_won', 'deal_lost', 'not_interested',
        ];
        if (!in_array($newStatus, $validPipelineStatuses, true)) {
            return $this->fail('Invalid pipeline stage selected.', 422);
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

        return $this->ok([
            'lead_id' => $lead->id,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'lead' => $this->serializeLead($lead->fresh(['assignedBooker', 'assignedCloser', 'callingColumn']), $user),
        ], 'Pipeline stage updated successfully.');
    }
}
