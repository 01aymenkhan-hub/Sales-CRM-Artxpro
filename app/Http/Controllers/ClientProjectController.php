<?php

namespace App\Http\Controllers;

use App\Models\ClientProject;
use App\Models\ProjectMilestone;
use App\Models\Service;
use App\Models\User;
use App\Services\AuditService;
use App\Services\ClientProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Post-Close Client Project & Delivery Workspace:
 * Tracks Milestone-based projects (Website/App/Branding) AND Recurring Retainers (SEO/Marketing Weekly/Monthly).
 */
class ClientProjectController extends Controller
{
    public function __construct(
        protected ClientProjectService $projectService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();

        $query = ClientProject::with(['alreadyClient', 'service', 'owner', 'deal'])
            ->withCount(['milestones', 'updates']);

        if ($user->isSalesPerson()) {
            $query->where('owner_sales_person_id', $user->id);
        } elseif ($user->isAdmin() && $request->filled('sales_person_id')) {
            $query->where('owner_sales_person_id', (int) $request->input('sales_person_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('delivery_type')) {
            $query->where('delivery_type', $request->input('delivery_type'));
        }
        if ($request->filled('client_type')) {
            $query->where('client_type', $request->input('client_type'));
        }
        if ($request->filled('search')) {
            $s = trim((string) $request->input('search'));
            $query->where(function ($q) use ($s) {
                $q->where('project_title', 'LIKE', "%{$s}%")
                  ->orWhere('assigned_team_member', 'LIKE', "%{$s}%")
                  ->orWhereHas('alreadyClient', fn($cq) => $cq->where('business_name', 'LIKE', "%{$s}%"));
            });
        }

        $projects = $query->orderByDesc('updated_at')->paginate(15)->withQueryString();

        $salesPersons = $user->isAdmin()
            ? User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->orderBy('name')->get()
            : collect();

        $statsBase = ClientProject::query();
        if ($user->isSalesPerson()) {
            $statsBase->where('owner_sales_person_id', $user->id);
        }
        $stats = [
            'active' => (clone $statsBase)->where('status', 'active')->count(),
            'milestone_projects' => (clone $statsBase)->where('delivery_type', ClientProject::DELIVERY_PROJECT)->count(),
            'retainers' => (clone $statsBase)->where('delivery_type', ClientProject::DELIVERY_RETAINER)->count(),
            'completed' => (clone $statsBase)->where('status', 'completed')->count(),
        ];

        return view('projects.index', compact('projects', 'salesPersons', 'stats'));
    }

    public function show(ClientProject $project): View
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (int) $project->owner_sales_person_id !== (int) $user->id) {
            abort(403, 'Unauthorized access to this client project.');
        }

        $project->load([
            'alreadyClient.owner',
            'service',
            'owner',
            'deal.paymentReceiptDocument',
            'milestones',
            'updates.user',
            'updates.document',
            'updates.milestone',
        ]);

        return view('projects.show', compact('project'));
    }

    public function update(Request $request, ClientProject $project): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (int) $project->owner_sales_person_id !== (int) $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'project_title' => ['required', 'string', 'max:255'],
            'assigned_team_member' => ['nullable', 'string', 'max:150'],
            'assigned_team_role' => ['nullable', 'string', 'max:100'],
            'delivery_type' => ['required', 'in:project_milestone,recurring_retainer'],
            'retainer_cadence' => ['nullable', 'in:weekly,monthly'],
            'status' => ['required', 'in:active,on_hold,completed,cancelled'],
            'progress_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'start_date' => ['nullable', 'date'],
            'expected_end_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $project->update([
            'project_title' => trim($validated['project_title']),
            'assigned_team_member' => !empty($validated['assigned_team_member']) ? trim($validated['assigned_team_member']) : null,
            'assigned_team_role' => !empty($validated['assigned_team_role']) ? trim($validated['assigned_team_role']) : null,
            'delivery_type' => $validated['delivery_type'],
            'retainer_cadence' => $validated['delivery_type'] === ClientProject::DELIVERY_RETAINER
                ? ($validated['retainer_cadence'] ?: 'monthly')
                : null,
            'status' => $validated['status'],
            'progress_percent' => $validated['progress_percent'] ?? $project->progress_percent,
            'start_date' => $validated['start_date'] ?? $project->start_date,
            'expected_end_date' => $validated['expected_end_date'] ?? $project->expected_end_date,
            'notes' => $validated['notes'] ?? $project->notes,
        ]);

        AuditService::log('client_project_updated', $project, null, [
            'status' => $project->status,
            'assigned_team_member' => $project->assigned_team_member,
            'progress' => $project->progress_percent,
        ], $user);

        return back()->with('success', 'Client project details updated.');
    }

    public function storeMilestone(Request $request, ClientProject $project): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (int) $project->owner_sales_person_id !== (int) $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date'],
            'status' => ['nullable', 'in:pending,in_progress,review,completed'],
            'developer_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->projectService->addMilestone($project, $validated, $user);

        return back()->with('success', 'Milestone added to project.');
    }

    public function updateMilestone(Request $request, ClientProject $project, ProjectMilestone $milestone): RedirectResponse
    {
        $user = Auth::user();
        if ((int) $milestone->client_project_id !== (int) $project->id) {
            abort(404);
        }
        if (!$user->isAdmin() && (int) $project->owner_sales_person_id !== (int) $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:pending,in_progress,review,completed'],
            'developer_notes' => ['nullable', 'string', 'max:2000'],
            'mark_client_notified' => ['nullable', 'boolean'],
        ]);

        $this->projectService->updateMilestone($milestone, $validated, $user);

        return back()->with('success', 'Milestone status updated.');
    }

    public function storeUpdate(Request $request, ClientProject $project): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (int) $project->owner_sales_person_id !== (int) $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'update_type' => ['required', 'in:milestone_update,weekly_report,monthly_report,developer_followup,client_whatsapp_update'],
            'project_milestone_id' => ['nullable', 'integer', 'exists:project_milestones,id'],
            'period_label' => ['nullable', 'string', 'max:80'],
            'summary' => ['required', 'string', 'max:4000'],
            'progress_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'shared_in_client_group' => ['nullable', 'boolean'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,webp,zip', 'max:20480'],
        ]);

        $this->projectService->logUpdate($project, $validated, $user, $request->file('attachment'));

        return back()->with('success', 'Progress / client update logged successfully.');
    }
}
