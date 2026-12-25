<?php

namespace App\Http\Controllers;

use App\Models\AlreadyClient;
use App\Models\ClientProject;
use App\Models\DealClosureRequest;
use App\Models\ProjectMilestone;
use App\Models\ProjectTemplate;
use App\Models\ProjectUpdate;
use App\Models\Service;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Services\AuditService;
use App\Services\ClientProjectService;
use Database\Seeders\ProjectTemplateSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Redesigned Client Projects & Delivery Management Workspace:
 * - Clean List & Card views with compact health & deadline indicators
 * - Full-width 6-tab Workspace (Overview, Milestones, Progress Updates, Client Communication, Files & Reports, Project Settings)
 * - Deal-to-Project creation with Shared/My/Custom service templates
 * - Recurring Service Cycles & Automatic / Weighted progress calculation
 * - Strict backend RBAC for Sales Head & Sales Person without unnecessary approval bottlenecks
 */
class ClientProjectController extends Controller
{
    public function __construct(
        protected ClientProjectService $projectService
    ) {}

    protected function authorizeProject(ClientProject $project, User $user): void
    {
        if (!$user->isAdmin() && (int) $project->owner_sales_person_id !== (int) $user->id) {
            abort(403, 'Unauthorized access to this client project.');
        }
    }

    public function index(Request $request): View
    {
        $user = Auth::user();

        // Persist user's preferred view (list vs cards)
        if ($request->filled('view') && in_array($request->input('view'), ['list', 'cards'], true)) {
            session(['projects_preferred_view' => $request->input('view')]);
        }
        $viewMode = $request->input('view', session('projects_preferred_view', 'list'));
        if (!in_array($viewMode, ['list', 'cards'], true)) {
            $viewMode = 'list';
        }

        $baseQuery = ClientProject::with([
            'alreadyClient',
            'service',
            'owner',
            'deal',
            'milestones',
            'cycles',
            'updates' => fn($q) => $q->limit(3),
        ])->withCount(['milestones', 'updates']);

        if ($user->isSalesPerson()) {
            $baseQuery->where('owner_sales_person_id', $user->id);
        } elseif ($user->isAdmin() && $request->filled('sales_person_id')) {
            $baseQuery->where('owner_sales_person_id', (int) $request->input('sales_person_id'));
        }

        // Compute compact summary stats across all visible projects for this user (before narrow filters)
        $allVisible = (clone $baseQuery)->get();
        $stats = [
            'total' => $allVisible->count(),
            'active' => $allVisible->where('status', ClientProject::STATUS_ACTIVE)->count(),
            'on_track' => $allVisible->filter(fn($p) => $p->health['key'] === ClientProject::HEALTH_ON_TRACK)->count(),
            'at_risk' => $allVisible->filter(fn($p) => $p->health['key'] === ClientProject::HEALTH_AT_RISK)->count(),
            'delayed' => $allVisible->filter(fn($p) => $p->health['key'] === ClientProject::HEALTH_DELAYED)->count(),
            'completed' => $allVisible->where('status', ClientProject::STATUS_COMPLETED)->count(),
            'recurring' => $allVisible->filter(fn($p) => $p->isRetainer() && $p->status === ClientProject::STATUS_ACTIVE)->count(),
            'needs_update' => $allVisible->filter(fn($p) => $p->needsClientUpdate(7))->count(),
        ];

        // Apply filters
        $filtered = $allVisible;

        if ($request->filled('search')) {
            $s = mb_strtolower(trim((string) $request->input('search')));
            $filtered = $filtered->filter(function (ClientProject $p) use ($s) {
                return str_contains(mb_strtolower($p->project_title), $s)
                    || str_contains(mb_strtolower((string) $p->assigned_team_member), $s)
                    || str_contains(mb_strtolower((string) $p->alreadyClient?->business_name), $s)
                    || str_contains(mb_strtolower((string) $p->service?->name), $s)
                    || str_contains(mb_strtolower((string) $p->owner?->name), $s);
            });
        }

        if ($request->filled('status')) {
            $filtered = $filtered->where('status', $request->input('status'));
        }

        if ($request->filled('health')) {
            $healthFilter = $request->input('health');
            $filtered = $filtered->filter(fn($p) => $p->health['key'] === $healthFilter);
        }

        if ($request->filled('service_id')) {
            $filtered = $filtered->where('service_id', (int) $request->input('service_id'));
        }

        if ($request->filled('delivery_type')) {
            $filtered = $filtered->where('delivery_type', $request->input('delivery_type'));
        }

        if ($request->filled('client_type')) {
            $filtered = $filtered->where('client_type', $request->input('client_type'));
        }

        if ($request->filled('needs_update')) {
            $filtered = $filtered->filter(fn($p) => $p->needsClientUpdate(7));
        }

        if ($request->filled('deadline')) {
            $today = now('Asia/Karachi')->startOfDay();
            $deadlineFilter = $request->input('deadline');
            $filtered = $filtered->filter(function (ClientProject $p) use ($deadlineFilter, $today) {
                $dl = $p->upcoming_deadline;
                if (!$dl) {
                    return false;
                }
                $d = $dl->copy()->startOfDay();
                return match ($deadlineFilter) {
                    'overdue' => $p->status === ClientProject::STATUS_ACTIVE && $d->lt($today),
                    'this_week' => $d->gte($today) && $d->lte($today->copy()->addDays(7)),
                    'this_month' => $d->gte($today) && $d->lte($today->copy()->endOfMonth()),
                    default => true,
                };
            });
        }

        $projects = $filtered->sortByDesc('updated_at')->values();

        $salesPersons = $user->isAdmin()
            ? User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->orderBy('name')->get()
            : collect();

        $services = Service::where('is_active', true)->orderBy('name')->get();

        return view('projects.index', compact('projects', 'salesPersons', 'services', 'stats', 'viewMode'));
    }

    /**
     * Deal-to-Project & New Client Project Setup Wizard.
     */
    public function create(Request $request): View
    {
        $user = Auth::user();

        if (ProjectTemplate::count() === 0) {
            app(ProjectTemplateSeeder::class)->run();
        }

        $clientsQuery = AlreadyClient::with('owner')->orderBy('business_name');
        if ($user->isSalesPerson()) {
            $clientsQuery->where('owner_sales_person_id', $user->id);
        }
        $clients = $clientsQuery->get();

        // Eligible closed-won deals (auto-fill client, service, contract value, payment ref)
        $dealsQuery = DealClosureRequest::with(['alreadyClient', 'service', 'lead'])
            ->won()
            ->orderByDesc('won_at');
        if ($user->isSalesPerson()) {
            $dealsQuery->where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id));
        }
        $wonDeals = $dealsQuery->limit(50)->get();

        $selectedDeal = $request->filled('deal_id')
            ? $wonDeals->firstWhere('id', (int) $request->input('deal_id'))
            : null;
        $selectedClient = $request->filled('client_id')
            ? $clients->firstWhere('id', (int) $request->input('client_id'))
            : ($selectedDeal?->alreadyClient ?? null);

        $services = Service::where('is_active', true)->orderBy('name')->get();
        $sharedTemplates = ProjectTemplate::with('service')
            ->where('scope', ProjectTemplate::SCOPE_SHARED)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $myTemplates = ProjectTemplate::with('service')
            ->where('scope', ProjectTemplate::SCOPE_PERSONAL)
            ->where('created_by', $user->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $salesPersons = $user->isAdmin()
            ? User::whereHas('role', fn($q) => $q->whereIn('name', ['sales_person', 'admin']))->where('status', 'active')->orderBy('name')->get()
            : collect();

        return view('projects.create', compact(
            'clients',
            'wonDeals',
            'selectedDeal',
            'selectedClient',
            'services',
            'sharedTemplates',
            'myTemplates',
            'salesPersons'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'already_client_id' => ['required', 'integer', 'exists:already_clients,id'],
            'deal_closure_request_id' => ['nullable', 'integer', 'exists:deal_closure_requests,id'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'project_template_id' => ['nullable', 'integer', 'exists:project_templates,id'],
            'owner_sales_person_id' => ['nullable', 'integer', 'exists:users,id'],
            'project_title' => ['required', 'string', 'max:255'],
            'client_type' => ['nullable', 'in:new_client,existing_client'],
            'delivery_type' => ['required', 'in:project_milestone,recurring_retainer'],
            'retainer_cadence' => ['nullable', 'in:weekly,monthly'],
            'assigned_team_member' => ['nullable', 'string', 'max:150'],
            'assigned_team_role' => ['nullable', 'string', 'max:100'],
            'use_weighted_progress' => ['nullable', 'boolean'],
            'start_date' => ['nullable', 'date'],
            'expected_end_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'milestones' => ['nullable', 'array', 'max:30'],
            'milestones.*.title' => ['nullable', 'string', 'max:255'],
            'milestones.*.description' => ['nullable', 'string', 'max:1000'],
            'milestones.*.assigned_to_name' => ['nullable', 'string', 'max:150'],
            'milestones.*.due_date' => ['nullable', 'date'],
            'milestones.*.weight' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        // Enforce strict client ownership for Sales Persons
        $client = AlreadyClient::findOrFail($validated['already_client_id']);
        if (!$client->isOwnedBy($user)) {
            abort(403, 'You can only create projects for your own assigned clients.');
        }

        $project = $this->projectService->createProject($validated, $user);

        return redirect()->route('projects.show', ['project' => $project->id, 'tab' => 'overview'])
            ->with('success', "Project \"{$project->project_title}\" activated and ready for delivery tracking.");
    }

    public function show(Request $request, ClientProject $project): View
    {
        $user = Auth::user();
        $this->authorizeProject($project, $user);

        if (ProjectTemplate::count() === 0) {
            app(ProjectTemplateSeeder::class)->run();
        }

        $project->load([
            'alreadyClient.owner',
            'alreadyClient.lead',
            'service',
            'template',
            'owner',
            'deal.paymentReceiptDocument',
            'milestones.updates.user',
            'cycles.milestones',
            'updates.user',
            'updates.document',
            'updates.milestone',
        ]);

        // Ensure recurring projects always have an active cycle for clean cycle tracking
        if ($project->isRetainer() && $project->cycles->isEmpty() && $project->status === ClientProject::STATUS_ACTIVE) {
            $this->projectService->ensureActiveCycle($project);
            $project->load('cycles.milestones');
        }

        $validTabs = ['overview', 'milestones', 'updates', 'communication', 'files', 'settings'];
        $activeTab = $request->input('tab', 'overview');
        if (!in_array($activeTab, $validTabs, true)) {
            $activeTab = 'overview';
        }

        // Separate Internal Progress Updates vs Client Communication cleanly
        $internalUpdates = $project->updates->filter(fn(ProjectUpdate $u) => !$u->isClientFacing() || $u->update_type === 'milestone_progress')->values();
        $clientUpdates = $project->updates->filter(fn(ProjectUpdate $u) => $u->isClientFacing())->values();

        // Official WhatsApp messages synced for this client's lead (read-only reference if available)
        $syncedWhatsAppMessages = collect();
        if ($project->alreadyClient?->lead_id) {
            $waConvo = WhatsAppConversation::with(['messages' => fn($q) => $q->latest()->limit(6)])
                ->where('lead_id', $project->alreadyClient->lead_id)
                ->first();
            if ($waConvo) {
                $syncedWhatsAppMessages = $waConvo->messages;
            }
        }

        // Categorized Files & Reports Vault
        $projectFiles = $this->projectService->getProjectFiles($project);
        $fileCategories = ClientProjectService::FILE_CATEGORIES;

        // Templates available to apply if user wants to load milestones quickly
        $availableTemplates = ProjectTemplate::accessibleBy($user)
            ->orderBy('scope')
            ->orderBy('name')
            ->get();

        $services = Service::where('is_active', true)->orderBy('name')->get();
        $salesPersons = $user->isAdmin()
            ? User::whereHas('role', fn($q) => $q->whereIn('name', ['sales_person', 'admin']))->where('status', 'active')->orderBy('name')->get()
            : collect();

        $activeCycle = $project->activeCycle();
        $activeMilestones = $project->activeMilestones();

        return view('projects.show', compact(
            'project',
            'activeTab',
            'activeCycle',
            'activeMilestones',
            'internalUpdates',
            'clientUpdates',
            'syncedWhatsAppMessages',
            'projectFiles',
            'fileCategories',
            'availableTemplates',
            'services',
            'salesPersons'
        ));
    }

    public function update(Request $request, ClientProject $project): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeProject($project, $user);

        $validated = $request->validate([
            'project_title' => ['required', 'string', 'max:255'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'owner_sales_person_id' => ['nullable', 'integer', 'exists:users,id'],
            'assigned_team_member' => ['nullable', 'string', 'max:150'],
            'assigned_team_role' => ['nullable', 'string', 'max:100'],
            'delivery_type' => ['required', 'in:project_milestone,recurring_retainer'],
            'retainer_cadence' => ['nullable', 'in:weekly,monthly'],
            'status' => ['required', 'in:active,on_hold,completed,cancelled'],
            'progress_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'use_weighted_progress' => ['nullable', 'boolean'],
            'start_date' => ['nullable', 'date'],
            'expected_end_date' => ['nullable', 'date'],
            'next_reporting_date' => ['nullable', 'date'],
            'renewal_date' => ['nullable', 'date'],
            'pending_client_approval' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $payload = [
            'project_title' => trim($validated['project_title']),
            'service_id' => array_key_exists('service_id', $validated) ? ($validated['service_id'] ?: $project->service_id) : $project->service_id,
            'assigned_team_member' => !empty($validated['assigned_team_member']) ? trim($validated['assigned_team_member']) : null,
            'assigned_team_role' => !empty($validated['assigned_team_role']) ? trim($validated['assigned_team_role']) : null,
            'delivery_type' => $validated['delivery_type'],
            'retainer_cadence' => $validated['delivery_type'] === ClientProject::DELIVERY_RETAINER
                ? ($validated['retainer_cadence'] ?: 'monthly')
                : null,
            'status' => $validated['status'],
            'use_weighted_progress' => $request->has('use_weighted_progress') ? (bool) $request->boolean('use_weighted_progress') : $project->use_weighted_progress,
            'start_date' => $validated['start_date'] ?? $project->start_date,
            'expected_end_date' => $validated['expected_end_date'] ?? $project->expected_end_date,
            'next_reporting_date' => array_key_exists('next_reporting_date', $validated) ? $validated['next_reporting_date'] : $project->next_reporting_date,
            'renewal_date' => array_key_exists('renewal_date', $validated) ? $validated['renewal_date'] : $project->renewal_date,
            'pending_client_approval' => $request->has('pending_client_approval') ? (bool) $request->boolean('pending_client_approval') : $project->pending_client_approval,
            'notes' => $validated['notes'] ?? $project->notes,
        ];

        // Only Sales Head can reassign project ownership
        if ($user->isAdmin() && !empty($validated['owner_sales_person_id'])) {
            $payload['owner_sales_person_id'] = (int) $validated['owner_sales_person_id'];
        }

        if ($validated['status'] === ClientProject::STATUS_COMPLETED) {
            $payload['completed_at'] = $project->completed_at ?? now();
            $payload['progress_percent'] = 100;
        } elseif ($project->activeMilestones()->isEmpty() && isset($validated['progress_percent'])) {
            $payload['progress_percent'] = (int) $validated['progress_percent'];
        }

        $project->update($payload);

        // Recalculate automatically if project has milestones and is not manually completed
        if ($project->status !== ClientProject::STATUS_COMPLETED && $project->activeMilestones()->isNotEmpty()) {
            $project->recalculateMilestoneProgress();
        }

        AuditService::log('client_project_updated', $project, null, [
            'status' => $project->status,
            'assigned_team_member' => $project->assigned_team_member,
            'progress' => $project->progress_percent,
        ], $user);

        $tab = $request->input('tab', 'settings');
        return redirect()->route('projects.show', ['project' => $project->id, 'tab' => $tab])
            ->with('success', 'Project settings updated.');
    }

    public function toggleWeightedProgress(Request $request, ClientProject $project): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeProject($project, $user);

        $enabled = $request->boolean('use_weighted_progress');
        $project->update(['use_weighted_progress' => $enabled]);
        $project->recalculateMilestoneProgress();

        return redirect()->route('projects.show', ['project' => $project->id, 'tab' => 'milestones'])
            ->with('success', $enabled ? 'Weighted milestone progress enabled.' : 'Standard equal-weight milestone progress enabled.');
    }

    public function applyTemplate(Request $request, ClientProject $project): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeProject($project, $user);

        $validated = $request->validate([
            'project_template_id' => ['required', 'integer', 'exists:project_templates,id'],
        ]);

        $template = ProjectTemplate::accessibleBy($user)->findOrFail($validated['project_template_id']);
        $count = $this->projectService->applyTemplateToProject($project, $template, $user);

        return redirect()->route('projects.show', ['project' => $project->id, 'tab' => 'milestones'])
            ->with('success', "Applied template \"{$template->name}\" ({$count} milestones added).");
    }

    public function storeMilestone(Request $request, ClientProject $project): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeProject($project, $user);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'assigned_to_name' => ['nullable', 'string', 'max:150'],
            'due_date' => ['nullable', 'date'],
            'status' => ['nullable', 'in:pending,in_progress,review,completed,on_hold'],
            'weight' => ['nullable', 'integer', 'min:1', 'max:100'],
            'developer_notes' => ['nullable', 'string', 'max:2000'],
            'client_approval_required' => ['nullable', 'boolean'],
        ]);

        $this->projectService->addMilestone($project, $validated, $user);

        return redirect()->route('projects.show', ['project' => $project->id, 'tab' => 'milestones'])
            ->with('success', 'Milestone added to project.');
    }

    public function updateMilestone(Request $request, ClientProject $project, ProjectMilestone $milestone): RedirectResponse
    {
        $user = Auth::user();
        if ((int) $milestone->client_project_id !== (int) $project->id) {
            abort(404);
        }
        $this->authorizeProject($project, $user);

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'assigned_to_name' => ['nullable', 'string', 'max:150'],
            'due_date' => ['nullable', 'date'],
            'status' => ['required', 'in:pending,in_progress,review,completed,on_hold'],
            'weight' => ['nullable', 'integer', 'min:1', 'max:100'],
            'developer_notes' => ['nullable', 'string', 'max:2000'],
            'progress_note' => ['nullable', 'string', 'max:2000'],
            'mark_client_notified' => ['nullable', 'boolean'],
            'client_approval_required' => ['nullable', 'boolean'],
            'mark_client_approved' => ['nullable', 'boolean'],
            'log_to_timeline' => ['nullable', 'boolean'],
        ]);

        $this->projectService->updateMilestone($milestone, $validated, $user);

        $tab = $request->input('tab', 'milestones');
        return redirect()->route('projects.show', ['project' => $project->id, 'tab' => $tab])
            ->with('success', 'Milestone updated.');
    }

    public function reorderMilestones(Request $request, ClientProject $project): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeProject($project, $user);

        $validated = $request->validate([
            'milestone_id' => ['required', 'integer'],
            'direction' => ['required', 'in:up,down'],
        ]);

        $ordered = $project->activeMilestones()->pluck('id')->all();
        $idx = array_search((int) $validated['milestone_id'], $ordered, true);
        if ($idx !== false) {
            $swapIdx = $validated['direction'] === 'up' ? $idx - 1 : $idx + 1;
            if (isset($ordered[$swapIdx])) {
                [$ordered[$idx], $ordered[$swapIdx]] = [$ordered[$swapIdx], $ordered[$idx]];
                $this->projectService->reorderMilestones($project, $ordered, $user);
            }
        }

        return redirect()->route('projects.show', ['project' => $project->id, 'tab' => 'milestones']);
    }

    public function destroyMilestone(Request $request, ClientProject $project, ProjectMilestone $milestone): RedirectResponse
    {
        $user = Auth::user();
        if ((int) $milestone->client_project_id !== (int) $project->id) {
            abort(404);
        }
        $this->authorizeProject($project, $user);

        $this->projectService->deleteMilestone($milestone, $user);

        return redirect()->route('projects.show', ['project' => $project->id, 'tab' => 'milestones'])
            ->with('success', 'Milestone removed and progress recalculated.');
    }

    public function startNextCycle(Request $request, ClientProject $project): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeProject($project, $user);

        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:120'],
            'clone_milestones' => ['nullable', 'boolean'],
        ]);

        $cycle = $this->projectService->startNextCycle(
            $project,
            $user,
            $validated['label'] ?? null,
            $request->boolean('clone_milestones', true)
        );

        return redirect()->route('projects.show', ['project' => $project->id, 'tab' => $request->input('tab', 'overview')])
            ->with('success', "Started new service cycle: {$cycle->label}. Previous cycle history preserved.");
    }

    public function storeUpdate(Request $request, ClientProject $project): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeProject($project, $user);

        $validated = $request->validate([
            'update_type' => ['required', 'in:developer_followup,team_update,milestone_progress,milestone_update,client_feedback,approval_received,issue_delay,project_completion,weekly_report,monthly_report,client_whatsapp_update'],
            'channel' => ['nullable', 'in:internal,client'],
            'project_milestone_id' => ['nullable', 'integer', 'exists:project_milestones,id'],
            'period_label' => ['nullable', 'string', 'max:80'],
            'summary' => ['required', 'string', 'max:4000'],
            'progress_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'shared_in_client_group' => ['nullable', 'boolean'],
            'next_followup_at' => ['nullable', 'date'],
            'file_category' => ['nullable', 'string', 'max:40'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,webp,zip', 'max:20480'],
        ]);

        $this->projectService->logUpdate($project, $validated, $user, $request->file('attachment'));

        $defaultTab = ($validated['channel'] ?? null) === ProjectUpdate::CHANNEL_CLIENT ? 'communication' : 'updates';
        $tab = $request->input('tab', $defaultTab);

        return redirect()->route('projects.show', ['project' => $project->id, 'tab' => $tab])
            ->with('success', 'Update logged successfully.');
    }

    public function storeFile(Request $request, ClientProject $project): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeProject($project, $user);

        $validated = $request->validate([
            'document' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,webp,zip', 'max:20480'],
            'category' => ['required', 'in:' . implode(',', array_keys(ClientProjectService::FILE_CATEGORIES))],
        ]);

        $this->projectService->storeProjectFile($project, $request->file('document'), $validated['category'], $user);

        return redirect()->route('projects.show', ['project' => $project->id, 'tab' => 'files'])
            ->with('success', 'File uploaded to project vault.');
    }
}
