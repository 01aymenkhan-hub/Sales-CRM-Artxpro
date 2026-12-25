<div class="space-y-4">
    <!-- Milestones Toolbar -->
    <div class="crm-card p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <div>
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">
                    Milestones ({{ $completedMsCount }}/{{ $totalMsCount }} completed · {{ $project->progress_percent }}%)
                </h3>
                <p class="text-xs" style="color: var(--text-muted);">
                    Click any milestone to open its detail drawer, update deadlines, notes, or client notification status.
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <!-- Weighted Progress Toggle -->
            <form method="POST" action="{{ route('projects.weighted_progress', $project->id) }}" class="inline">
                @csrf
                <input type="hidden" name="use_weighted_progress" value="{{ $project->use_weighted_progress ? 0 : 1 }}">
                <button type="submit" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer" title="Switch between equal milestone weights and custom milestone weights">
                    <i data-lucide="scale" class="w-3.5 h-3.5"></i>
                    {{ $project->use_weighted_progress ? 'Weighted: ON' : 'Weighted: OFF' }}
                </button>
            </form>

            <!-- Quick Apply Template -->
            @if($availableTemplates->isNotEmpty())
                <button type="button" onclick="openProjectModal('apply-template-modal')" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">
                    <i data-lucide="layout-template" class="w-3.5 h-3.5"></i> Load Template
                </button>
            @endif

            <button type="button" onclick="openProjectModal('add-milestone-modal')" class="btn-primary text-xs py-1.5 px-3.5 cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i> Add Milestone
            </button>
        </div>
    </div>

    <!-- Clean Scannable Milestone List (ClickUp / Linear style — NO cluttered inline forms!) -->
    @if($activeMilestones->isEmpty())
        <div class="crm-card p-10 text-center space-y-3">
            <i data-lucide="flag" class="w-10 h-10 mx-auto opacity-30" style="color: var(--text-muted);"></i>
            <h4 class="font-display font-bold text-sm" style="color: var(--text-primary);">No Milestones Yet</h4>
            <p class="text-xs max-w-md mx-auto" style="color: var(--text-muted);">
                Add milestones individually or load a starter template for {{ $project->service?->name ?? 'this service' }}.
            </p>
            <div class="flex items-center justify-center gap-2">
                <button type="button" onclick="openProjectModal('add-milestone-modal')" class="btn-primary text-xs py-2 px-4 cursor-pointer">+ Add Milestone</button>
                @if($availableTemplates->isNotEmpty())
                    <button type="button" onclick="openProjectModal('apply-template-modal')" class="btn-secondary text-xs py-2 px-4 cursor-pointer">Load Template</button>
                @endif
            </div>
        </div>
    @else
        <div class="crm-card divide-y crm-border overflow-hidden">
            @foreach($activeMilestones as $idx => $ms)
                @php
                    $isDone = $ms->status === 'completed';
                    $isOverdue = $ms->is_overdue;
                    $msPayload = [
                        'id' => $ms->id,
                        'title' => $ms->title,
                        'description' => $ms->description ?? '',
                        'assigned_to_name' => $ms->assigned_to_name ?? '',
                        'due_date' => $ms->due_date?->format('Y-m-d') ?? '',
                        'status' => $ms->status,
                        'weight' => $ms->weight ?: 1,
                        'developer_notes' => $ms->developer_notes ?? '',
                        'client_notified_at' => $ms->client_notified_at?->copy()->timezone('Asia/Karachi')->format('M d, Y h:i A') ?? '',
                        'client_approval_required' => (bool) $ms->client_approval_required,
                        'client_approved_at' => $ms->client_approved_at?->copy()->timezone('Asia/Karachi')->format('M d, Y') ?? '',
                        'update_url' => route('projects.milestones.update', [$project->id, $ms->id]),
                        'delete_url' => route('projects.milestones.destroy', [$project->id, $ms->id]),
                    ];
                @endphp
                <div class="p-4 flex flex-wrap items-center justify-between gap-3 hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors">
                    <!-- Left: Order + Quick Complete + Main Info (opens Drawer on click) -->
                    <div class="flex items-start gap-3 min-w-0 flex-1">
                        <!-- Reorder arrows -->
                        <div class="flex flex-col items-center gap-0.5 pt-0.5 flex-shrink-0">
                            @if($idx > 0)
                                <form method="POST" action="{{ route('projects.milestones.reorder', $project->id) }}">
                                    @csrf
                                    <input type="hidden" name="milestone_id" value="{{ $ms->id }}">
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit" class="p-0.5 rounded hover:bg-slate-200 dark:hover:bg-slate-700 cursor-pointer" title="Move up" style="color: var(--text-muted);">
                                        <i data-lucide="chevron-up" class="w-3.5 h-3.5"></i>
                                    </button>
                                </form>
                            @endif
                            @if($idx < $activeMilestones->count() - 1)
                                <form method="POST" action="{{ route('projects.milestones.reorder', $project->id) }}">
                                    @csrf
                                    <input type="hidden" name="milestone_id" value="{{ $ms->id }}">
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit" class="p-0.5 rounded hover:bg-slate-200 dark:hover:bg-slate-700 cursor-pointer" title="Move down" style="color: var(--text-muted);">
                                        <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
                                    </button>
                                </form>
                            @endif
                        </div>

                        <!-- 1-Click Complete Toggle -->
                        <form method="POST" action="{{ route('projects.milestones.update', [$project->id, $ms->id]) }}" class="pt-0.5 flex-shrink-0">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="status" value="{{ $isDone ? 'in_progress' : 'completed' }}">
                            <input type="hidden" name="log_to_timeline" value="1">
                            <button type="submit"
                                    title="{{ $isDone ? 'Reopen milestone' : 'Mark as completed' }}"
                                    class="w-5 h-5 rounded-full border-2 flex items-center justify-center transition-colors cursor-pointer {{ $isDone ? 'bg-emerald-500 border-emerald-500 text-white' : 'border-slate-300 dark:border-slate-600 hover:border-[#365CF5]' }}">
                                @if($isDone)
                                    <i data-lucide="check" class="w-3 h-3"></i>
                                @endif
                            </button>
                        </form>

                        <!-- Clickable Summary -> Opens Detail Drawer -->
                        <div class="min-w-0 flex-1 cursor-pointer" onclick='openMilestoneDrawer(@json($msPayload))'>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-display font-bold text-sm {{ $isDone ? 'line-through opacity-65' : '' }}" style="color: var(--text-primary);">
                                    {{ $ms->title }}
                                </span>
                                <span class="crm-badge {{ $isOverdue ? 'badge-rose' : $ms->status_badge_class }} text-[10px]">
                                    {{ $isOverdue ? 'Overdue · ' . $ms->status_label : $ms->status_label }}
                                </span>
                                @if($project->use_weighted_progress)
                                    <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800" style="color: var(--text-muted);">Wt: {{ $ms->weight }}</span>
                                @endif
                                @if($ms->client_notified_at)
                                    <span class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">✓ Client Notified</span>
                                @endif
                            </div>

                            @if($ms->description)
                                <p class="text-xs mt-0.5 line-clamp-1" style="color: var(--text-muted);">{{ $ms->description }}</p>
                            @endif
                            @if($ms->developer_notes)
                                <p class="text-xs mt-1 text-[#365CF5] line-clamp-1">Latest note: {{ $ms->developer_notes }}</p>
                            @endif
                        </div>
                    </div>

                    <!-- Right: Assignee, Due Date, Quick Start/Done & Drawer Trigger -->
                    <div class="flex flex-wrap items-center gap-2.5 flex-shrink-0">
                        <div class="text-right text-xs hidden sm:block">
                            <div class="font-semibold" style="color: var(--text-secondary);">{{ $ms->assigned_to_name ?: ($project->assigned_team_member ?: 'Unassigned') }}</div>
                            @if($ms->due_date)
                                <div class="text-[11px] {{ $isOverdue ? 'text-rose-600 dark:text-rose-400 font-bold' : '' }}" style="{{ $isOverdue ? '' : 'color: var(--text-muted);' }}">
                                    Due {{ $ms->due_date->format('M d, Y') }}
                                </div>
                            @endif
                        </div>

                        @if($ms->status === 'pending')
                            <form method="POST" action="{{ route('projects.milestones.update', [$project->id, $ms->id]) }}">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="status" value="in_progress">
                                <input type="hidden" name="log_to_timeline" value="1">
                                <button type="submit" class="btn-secondary text-xs py-1.5 px-2.5 cursor-pointer">Start</button>
                            </form>
                        @endif

                        <button type="button" onclick='openMilestoneDrawer(@json($msPayload))' class="btn-secondary text-xs py-1.5 px-2.5 cursor-pointer">
                            Details
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

<!-- Add Milestone Modal -->
<div id="add-milestone-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card max-w-lg w-full p-6 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Add Milestone</h3>
            <button type="button" onclick="closeProjectModal('add-milestone-modal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('projects.milestones.store', $project->id) }}" class="space-y-3.5">
            @csrf
            <div>
                <label class="crm-label">Milestone Name *</label>
                <input type="text" name="title" required placeholder="e.g. UI/UX Design Approval" class="crm-input text-xs">
            </div>
            <div>
                <label class="crm-label">Short Description</label>
                <textarea name="description" rows="2" placeholder="Deliverables expected for this stage..." class="crm-input text-xs"></textarea>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="crm-label">Assigned Person / Team</label>
                    <input type="text" name="assigned_to_name" value="{{ $project->assigned_team_member }}" placeholder="e.g. Umar Farooq" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Due Date</label>
                    <input type="date" name="due_date" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Weight (1–100)</label>
                    <input type="number" name="weight" min="1" max="100" value="1" class="crm-input text-xs">
                </div>
            </div>
            <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--text-secondary);">
                <input type="checkbox" name="client_approval_required" value="1" class="rounded border-slate-300 text-[#365CF5]">
                Requires client approval before sign-off
            </label>
            <div class="flex justify-end gap-2 pt-3 border-t crm-border">
                <button type="button" onclick="closeProjectModal('add-milestone-modal')" class="btn-secondary text-xs py-2 px-4 cursor-pointer">Cancel</button>
                <button type="submit" class="btn-primary text-xs py-2 px-5 cursor-pointer">Create Milestone</button>
            </div>
        </form>
    </div>
</div>

<!-- Apply Template Modal -->
@if($availableTemplates->isNotEmpty())
<div id="apply-template-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card max-w-md w-full p-6 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Load Milestones from Template</h3>
            <button type="button" onclick="closeProjectModal('apply-template-modal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('projects.apply_template', $project->id) }}" class="space-y-4">
            @csrf
            <div>
                <label class="crm-label">Choose Template *</label>
                <select name="project_template_id" required class="crm-select text-xs">
                    @foreach($availableTemplates as $tpl)
                        <option value="{{ $tpl->id }}">[{{ ucfirst($tpl->scope) }}] {{ $tpl->name }} ({{ count($tpl->normalizedMilestones()) }} milestones)</option>
                    @endforeach
                </select>
                <p class="text-[11px] mt-1.5" style="color: var(--text-muted);">Adds template milestones to this project without removing existing milestones.</p>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t crm-border">
                <button type="button" onclick="closeProjectModal('apply-template-modal')" class="btn-secondary text-xs py-2 px-4 cursor-pointer">Cancel</button>
                <button type="submit" class="btn-primary text-xs py-2 px-5 cursor-pointer">Apply Template</button>
            </div>
        </form>
    </div>
</div>
@endif

<!-- ClickUp / Linear-Style Milestone Detail Slide-Over Side Drawer -->
<div id="milestone-drawer-backdrop" onclick="closeMilestoneDrawer()" class="fixed inset-0 z-50 hidden bg-slate-950/50 backdrop-blur-xs"></div>
<aside id="milestone-drawer" class="fixed inset-y-0 right-0 z-50 w-full max-w-md transform translate-x-full transition-transform duration-200 ease-out border-l crm-border shadow-2xl flex flex-col" style="background-color: var(--bg-card);">
    <div class="px-5 py-4 border-b crm-border flex items-center justify-between gap-2">
        <div>
            <div class="text-[10px] font-bold uppercase tracking-wider text-[#365CF5]">Milestone Details</div>
            <h3 id="drawer-ms-heading" class="font-display font-bold text-base truncate" style="color: var(--text-primary);">Milestone</h3>
        </div>
        <button type="button" onclick="closeMilestoneDrawer()" class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>
    </div>

    <form id="drawer-ms-form" method="POST" action="" class="flex-1 overflow-y-auto p-5 space-y-4">
        @csrf
        @method('PUT')
        <input type="hidden" name="tab" value="milestones">

        <div>
            <label class="crm-label">Milestone Name *</label>
            <input type="text" id="drawer-ms-title" name="title" required class="crm-input text-xs">
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="crm-label">Status *</label>
                <select id="drawer-ms-status" name="status" required class="crm-select text-xs">
                    @foreach(\App\Models\ProjectMilestone::STATUSES as $stKey => $stLabel)
                        <option value="{{ $stKey }}">{{ $stLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="crm-label">Due Date</label>
                <input type="date" id="drawer-ms-due" name="due_date" class="crm-input text-xs">
            </div>
        </div>

        <div class="grid grid-cols-3 gap-3">
            <div class="col-span-2">
                <label class="crm-label">Assigned Person / Team</label>
                <input type="text" id="drawer-ms-assignee" name="assigned_to_name" class="crm-input text-xs">
            </div>
            <div>
                <label class="crm-label">Weight</label>
                <input type="number" id="drawer-ms-weight" name="weight" min="1" max="100" class="crm-input text-xs">
            </div>
        </div>

        <div>
            <label class="crm-label">Description</label>
            <textarea id="drawer-ms-desc" name="description" rows="2" class="crm-input text-xs"></textarea>
        </div>

        <div>
            <label class="crm-label">Latest Developer / Progress Note</label>
            <textarea id="drawer-ms-notes" name="developer_notes" rows="3" placeholder="Adding or updating this note automatically logs to the Progress Timeline..." class="crm-input text-xs"></textarea>
        </div>

        <div class="p-3 rounded-xl border crm-border space-y-2" style="background-color: var(--bg-card-subtle);">
            <label class="flex items-center gap-2 text-xs font-semibold cursor-pointer text-emerald-700 dark:text-emerald-300">
                <input type="checkbox" name="mark_client_notified" value="1" class="rounded border-emerald-400 text-emerald-600">
                Record that Client was updated about this milestone
            </label>
            <div id="drawer-ms-notified-meta" class="text-[11px] hidden" style="color: var(--text-muted);"></div>
            <label class="flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--text-secondary);">
                <input type="checkbox" id="drawer-ms-approval-req" name="client_approval_required" value="1" class="rounded border-slate-300 text-[#365CF5]">
                Client approval required
            </label>
        </div>

        <div class="flex items-center justify-between gap-2 pt-3 border-t crm-border">
            <button type="button" onclick="submitMilestoneDelete()" class="text-xs font-semibold text-rose-600 hover:underline cursor-pointer">
                Delete Milestone
            </button>
            <div class="flex items-center gap-2">
                <button type="button" onclick="closeMilestoneDrawer()" class="btn-secondary text-xs py-2 px-3.5 cursor-pointer">Cancel</button>
                <button type="submit" class="btn-primary text-xs py-2 px-5 cursor-pointer">Save Changes</button>
            </div>
        </div>
    </form>

    <form id="drawer-ms-delete-form" method="POST" action="" class="hidden">
        @csrf
        @method('DELETE')
    </form>
</aside>

@push('scripts')
<script>
function openMilestoneDrawer(ms) {
    document.getElementById('drawer-ms-heading').textContent = ms.title;
    document.getElementById('drawer-ms-form').action = ms.update_url;
    document.getElementById('drawer-ms-delete-form').action = ms.delete_url;
    document.getElementById('drawer-ms-title').value = ms.title || '';
    document.getElementById('drawer-ms-status').value = ms.status || 'pending';
    document.getElementById('drawer-ms-due').value = ms.due_date || '';
    document.getElementById('drawer-ms-assignee').value = ms.assigned_to_name || '';
    document.getElementById('drawer-ms-weight').value = ms.weight || 1;
    document.getElementById('drawer-ms-desc').value = ms.description || '';
    document.getElementById('drawer-ms-notes').value = ms.developer_notes || '';
    document.getElementById('drawer-ms-approval-req').checked = !!ms.client_approval_required;

    const notifMeta = document.getElementById('drawer-ms-notified-meta');
    if (ms.client_notified_at) {
        notifMeta.textContent = 'Last client notification: ' + ms.client_notified_at + ' PKT';
        notifMeta.classList.remove('hidden');
    } else {
        notifMeta.classList.add('hidden');
    }

    document.getElementById('milestone-drawer-backdrop').classList.remove('hidden');
    document.getElementById('milestone-drawer').classList.remove('translate-x-full');
}

function closeMilestoneDrawer() {
    const bd = document.getElementById('milestone-drawer-backdrop');
    const dr = document.getElementById('milestone-drawer');
    if (bd) bd.classList.add('hidden');
    if (dr) dr.classList.add('translate-x-full');
}

function submitMilestoneDelete() {
    if (confirm('Remove this milestone? Project progress will be recalculated automatically.')) {
        document.getElementById('drawer-ms-delete-form').submit();
    }
}
</script>
@endpush
