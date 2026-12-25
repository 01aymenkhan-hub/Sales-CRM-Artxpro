<div class="space-y-5">
    <!-- Clean Read-Only Summary by Default (Edit Toggle reveals form!) -->
    <div id="settings-readonly-panel" class="crm-card p-6 space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b crm-border">
            <div>
                <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Project Configuration</h3>
                <p class="text-xs" style="color: var(--text-muted);">Review project details, delivery cadence, assigned team, and contract reference.</p>
            </div>
            <button type="button" onclick="toggleProjectSettingsEdit(true)" class="btn-primary text-xs py-2 px-4 cursor-pointer">
                <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Edit Settings
            </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 text-xs">
            <div class="p-3.5 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Project Title</div>
                <div class="font-bold text-sm mt-1" style="color: var(--text-primary);">{{ $project->project_title }}</div>
            </div>
            <div class="p-3.5 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Client</div>
                <div class="font-bold text-sm mt-1" style="color: var(--text-primary);">{{ $project->alreadyClient?->business_name ?? 'N/A' }}</div>
            </div>
            <div class="p-3.5 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Service Category</div>
                <div class="font-bold text-sm mt-1" style="color: var(--text-primary);">{{ $project->service?->name ?? 'General Service' }}</div>
            </div>
            <div class="p-3.5 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Delivery Model</div>
                <div class="font-bold text-sm mt-1" style="color: var(--text-primary);">
                    {{ $project->isRetainer() ? 'Recurring Service (' . ucfirst($project->retainer_cadence ?: 'Monthly') . ')' : 'Milestone-Based Project' }}
                </div>
            </div>
            <div class="p-3.5 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Assigned Developer / Team</div>
                <div class="font-bold text-sm mt-1" style="color: var(--text-primary);">{{ $project->assigned_team_member ?: 'Not Assigned' }}</div>
                @if($project->assigned_team_role)
                    <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">{{ $project->assigned_team_role }}</div>
                @endif
            </div>
            <div class="p-3.5 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Sales Owner</div>
                <div class="font-bold text-sm mt-1" style="color: var(--text-primary);">{{ $project->owner?->clean_name ?? 'Unassigned' }}</div>
            </div>
            <div class="p-3.5 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Start Date</div>
                <div class="font-bold text-sm mt-1" style="color: var(--text-primary);">{{ $project->start_date?->format('M d, Y') ?? 'Not set' }}</div>
            </div>
            <div class="p-3.5 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Expected Completion</div>
                <div class="font-bold text-sm mt-1" style="color: var(--text-primary);">{{ $project->expected_end_date?->format('M d, Y') ?? 'Not set' }}</div>
            </div>
            <div class="p-3.5 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Contract Value</div>
                <div class="font-bold text-sm mt-1 text-emerald-600 dark:text-emerald-400">
                    {{ $project->deal ? ($project->deal->currency . ' ' . number_format((float) $project->deal->deal_amount, 0)) : 'No linked deal' }}
                </div>
            </div>
        </div>

        @if($project->notes)
            <div class="p-4 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                <div class="text-[10px] font-bold uppercase mb-1" style="color: var(--text-muted);">Project Scope &amp; Internal Notes</div>
                <p class="text-xs whitespace-pre-line leading-relaxed" style="color: var(--text-primary);">{{ $project->notes }}</p>
            </div>
        @endif
    </div>

    <!-- Editable Settings Form (Hidden until Edit clicked) -->
    <div id="settings-edit-panel" class="hidden crm-card p-6 space-y-5">
        <div class="flex items-center justify-between pb-4 border-b crm-border">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Edit Project Settings</h3>
            <button type="button" onclick="toggleProjectSettingsEdit(false)" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">Cancel</button>
        </div>

        <form method="POST" action="{{ route('projects.update', $project->id) }}" class="space-y-4">
            @csrf
            @method('PUT')
            <input type="hidden" name="tab" value="settings">

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <div class="sm:col-span-2">
                    <label class="crm-label">Project Title *</label>
                    <input type="text" name="project_title" value="{{ $project->project_title }}" required class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Service Category</label>
                    <select name="service_id" class="crm-select text-xs">
                        <option value="">General Service</option>
                        @foreach($services as $svc)
                            <option value="{{ $svc->id }}" {{ (int) $project->service_id === (int) $svc->id ? 'selected' : '' }}>{{ $svc->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="crm-label">Delivery Model *</label>
                    <select name="delivery_type" class="crm-select text-xs">
                        <option value="project_milestone" {{ $project->delivery_type === 'project_milestone' ? 'selected' : '' }}>Milestone-Based Project</option>
                        <option value="recurring_retainer" {{ $project->delivery_type === 'recurring_retainer' ? 'selected' : '' }}>Recurring Service</option>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Recurring Cadence</label>
                    <select name="retainer_cadence" class="crm-select text-xs">
                        <option value="">N/A</option>
                        <option value="weekly" {{ $project->retainer_cadence === 'weekly' ? 'selected' : '' }}>Weekly</option>
                        <option value="monthly" {{ $project->retainer_cadence === 'monthly' ? 'selected' : '' }}>Monthly</option>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Lifecycle Status *</label>
                    <select name="status" class="crm-select text-xs">
                        <option value="active" {{ $project->status === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="on_hold" {{ $project->status === 'on_hold' ? 'selected' : '' }}>On Hold</option>
                        <option value="completed" {{ $project->status === 'completed' ? 'selected' : '' }}>Completed</option>
                        <option value="cancelled" {{ $project->status === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                    </select>
                </div>

                <div>
                    <label class="crm-label">Assigned Developer / Team</label>
                    <input type="text" name="assigned_team_member" value="{{ $project->assigned_team_member }}" placeholder="e.g. Umar Farooq" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Department / Role</label>
                    <input type="text" name="assigned_team_role" value="{{ $project->assigned_team_role }}" placeholder="e.g. Senior Laravel Developer" class="crm-input text-xs">
                </div>
                @if(auth()->user()->isAdmin())
                    <div>
                        <label class="crm-label">Sales Owner (Sales Head Control)</label>
                        <select name="owner_sales_person_id" class="crm-select text-xs">
                            @foreach($salesPersons as $sp)
                                <option value="{{ $sp->id }}" {{ (int) $project->owner_sales_person_id === (int) $sp->id ? 'selected' : '' }}>{{ $sp->clean_name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div>
                    <label class="crm-label">Start Date</label>
                    <input type="date" name="start_date" value="{{ $project->start_date?->format('Y-m-d') }}" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Expected Completion Date</label>
                    <input type="date" name="expected_end_date" value="{{ $project->expected_end_date?->format('Y-m-d') }}" class="crm-input text-xs">
                </div>
                @if($project->isRetainer())
                    <div>
                        <label class="crm-label">Next Reporting Date</label>
                        <input type="date" name="next_reporting_date" value="{{ $project->next_reporting_date?->format('Y-m-d') }}" class="crm-input text-xs">
                    </div>
                    <div>
                        <label class="crm-label">Renewal Date</label>
                        <input type="date" name="renewal_date" value="{{ $project->renewal_date?->format('Y-m-d') }}" class="crm-input text-xs">
                    </div>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-5 pt-1">
                <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--text-secondary);">
                    <input type="checkbox" name="use_weighted_progress" value="1" {{ $project->use_weighted_progress ? 'checked' : '' }} class="rounded border-slate-300 text-[#365CF5]">
                    Use weighted milestone progress
                </label>
                <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--text-secondary);">
                    <input type="checkbox" name="pending_client_approval" value="1" {{ $project->pending_client_approval ? 'checked' : '' }} class="rounded border-slate-300 text-amber-500">
                    Waiting on pending client approval
                </label>
            </div>

            <div>
                <label class="crm-label">Project Scope &amp; Internal Notes</label>
                <textarea name="notes" rows="3" class="crm-input text-xs">{{ $project->notes }}</textarea>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t crm-border">
                <button type="button" onclick="toggleProjectSettingsEdit(false)" class="btn-secondary text-xs py-2 px-4 cursor-pointer">Cancel</button>
                <button type="submit" class="btn-primary text-xs py-2 px-5 cursor-pointer">Save Changes</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function toggleProjectSettingsEdit(editing) {
    document.getElementById('settings-readonly-panel').classList.toggle('hidden', editing);
    document.getElementById('settings-edit-panel').classList.toggle('hidden', !editing);
}
</script>
@endpush
