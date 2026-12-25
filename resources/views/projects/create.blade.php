@extends('layouts.app')

@section('title', 'New Client Project')
@section('header_title', 'Set Up Client Project')
@section('header_subtitle', 'Launch a milestone project or recurring service using a template or custom structure')

@section('content')
@php
    $templatesJson = $sharedTemplates->concat($myTemplates)->map(fn($t) => [
        'id' => $t->id,
        'name' => $t->name,
        'scope' => $t->scope,
        'service_id' => $t->service_id,
        'delivery_type' => $t->delivery_type,
        'retainer_cadence' => $t->retainer_cadence,
        'description' => $t->description,
        'milestones' => $t->normalizedMilestones(),
    ])->values();

    $dealsJson = $wonDeals->map(fn($d) => [
        'id' => $d->id,
        'client_id' => $d->already_client_id,
        'client_name' => $d->alreadyClient?->business_name ?? $d->lead?->business_name,
        'service_id' => $d->service_id,
        'title' => $d->deal_title,
        'delivery_type' => $d->delivery_type ?: 'project_milestone',
        'retainer_cadence' => $d->retainer_cadence ?: 'monthly',
        'client_type' => $d->client_type ?: 'new_client',
        'amount' => $d->currency . ' ' . number_format((float) $d->deal_amount, 0),
        'notes' => $d->notes ?? '',
    ])->values();
@endphp

<div class="max-w-5xl mx-auto space-y-5">
    <div class="flex items-center justify-between">
        <a href="{{ route('projects.index') }}" class="btn-secondary text-xs py-1.5 px-3">
            <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Back to Projects
        </a>
        <a href="{{ route('project_templates.index') }}" class="btn-secondary text-xs py-1.5 px-3">
            <i data-lucide="layout-template" class="w-3.5 h-3.5"></i> Manage Templates
        </a>
    </div>

    <form method="POST" action="{{ route('projects.store') }}" class="space-y-5" id="create-project-form">
        @csrf

        <!-- Step 1: Client & Deal Reuse -->
        <div class="crm-card p-5 space-y-4">
            <div class="flex items-center gap-2 pb-3 border-b crm-border">
                <span class="w-6 h-6 rounded-full bg-[#365CF5] text-white text-xs font-bold inline-flex items-center justify-center">1</span>
                <div>
                    <h2 class="font-display font-bold text-sm" style="color: var(--text-primary);">Client &amp; Service Details</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Select a closed deal to auto-fill details, or pick an existing client directly.</p>
                </div>
            </div>

            @if($wonDeals->isNotEmpty())
                <div>
                    <label class="crm-label">Auto-Fill from Closed Deal (Optional)</label>
                    <select id="deal-picker" name="deal_closure_request_id" class="crm-select text-xs">
                        <option value="">— Select a Won Deal to auto-fill client, service &amp; scope —</option>
                        @foreach($wonDeals as $deal)
                            <option value="{{ $deal->id }}" {{ ($selectedDeal && $selectedDeal->id === $deal->id) ? 'selected' : '' }}>
                                {{ $deal->alreadyClient?->business_name ?? $deal->lead?->business_name }} — {{ $deal->deal_title }} ({{ $deal->currency }} {{ number_format((float) $deal->deal_amount, 0) }})
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="crm-label">Client *</label>
                    <select id="client-select" name="already_client_id" required class="crm-select text-xs">
                        <option value="">Select Client...</option>
                        @foreach($clients as $cl)
                            <option value="{{ $cl->id }}" {{ (int) old('already_client_id', $selectedClient?->id) === (int) $cl->id ? 'selected' : '' }}>
                                {{ $cl->business_name }}{{ $cl->client_name ? ' (' . $cl->client_name . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Service *</label>
                    <select id="service-select" name="service_id" class="crm-select text-xs">
                        <option value="">Select Service...</option>
                        @foreach($services as $svc)
                            <option value="{{ $svc->id }}" {{ (int) old('service_id', $selectedDeal?->service_id) === (int) $svc->id ? 'selected' : '' }}>
                                {{ $svc->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="crm-label">Project Title *</label>
                    <input type="text" id="project-title-input" name="project_title" required
                           value="{{ old('project_title', $selectedDeal?->deal_title) }}"
                           placeholder="e.g. Corporate Website Redesign / Monthly SEO Retainer"
                           class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Delivery Model *</label>
                    <select id="delivery-type-select" name="delivery_type" required class="crm-select text-xs">
                        <option value="project_milestone" {{ old('delivery_type', $selectedDeal?->delivery_type) !== 'recurring_retainer' ? 'selected' : '' }}>Milestone-Based Project</option>
                        <option value="recurring_retainer" {{ old('delivery_type', $selectedDeal?->delivery_type) === 'recurring_retainer' ? 'selected' : '' }}>Recurring Service (Weekly / Monthly)</option>
                    </select>
                </div>
                <div id="cadence-wrap" class="{{ old('delivery_type', $selectedDeal?->delivery_type) === 'recurring_retainer' ? '' : 'opacity-60' }}">
                    <label class="crm-label">Service Cadence</label>
                    <select id="cadence-select" name="retainer_cadence" class="crm-select text-xs">
                        <option value="monthly" {{ old('retainer_cadence', $selectedDeal?->retainer_cadence) !== 'weekly' ? 'selected' : '' }}>Monthly Cycle</option>
                        <option value="weekly" {{ old('retainer_cadence', $selectedDeal?->retainer_cadence) === 'weekly' ? 'selected' : '' }}>Weekly Cycle</option>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Assigned Developer / Team</label>
                    <input type="text" name="assigned_team_member" value="{{ old('assigned_team_member') }}" placeholder="e.g. Umar Farooq / SEO Team" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Department / Role</label>
                    <input type="text" name="assigned_team_role" value="{{ old('assigned_team_role') }}" placeholder="e.g. Web Developer / SMM Manager" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Start Date</label>
                    <input type="date" id="start-date-input" name="start_date" value="{{ old('start_date', now('Asia/Karachi')->toDateString()) }}" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Expected Completion Date</label>
                    <input type="date" name="expected_end_date" value="{{ old('expected_end_date') }}" class="crm-input text-xs">
                </div>
                @if(auth()->user()->isAdmin())
                    <div>
                        <label class="crm-label">Sales Owner</label>
                        <select name="owner_sales_person_id" class="crm-select text-xs">
                            <option value="">Client's Default Owner</option>
                            @foreach($salesPersons as $sp)
                                <option value="{{ $sp->id }}" {{ (int) old('owner_sales_person_id') === (int) $sp->id ? 'selected' : '' }}>{{ $sp->clean_name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>
        </div>

        <!-- Step 2: Choose Template (Shared / My Templates / Custom) -->
        <div class="crm-card p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b crm-border">
                <div class="flex items-center gap-2">
                    <span class="w-6 h-6 rounded-full bg-[#365CF5] text-white text-xs font-bold inline-flex items-center justify-center">2</span>
                    <div>
                        <h2 class="font-display font-bold text-sm" style="color: var(--text-primary);">Workflow Template &amp; Milestones</h2>
                        <p class="text-xs" style="color: var(--text-muted);">Start from a Shared Template, My Templates, or build a Custom Project from scratch.</p>
                    </div>
                </div>
                <div class="inline-flex p-0.5 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                    <button type="button" data-tpl-tab="shared" onclick="switchTemplateTab('shared')" class="tpl-tab-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-[#365CF5] text-white cursor-pointer">Shared Templates ({{ $sharedTemplates->count() }})</button>
                    <button type="button" data-tpl-tab="personal" onclick="switchTemplateTab('personal')" class="tpl-tab-btn px-3 py-1.5 rounded-lg text-xs font-semibold cursor-pointer" style="color: var(--text-muted);">My Templates ({{ $myTemplates->count() }})</button>
                    <button type="button" data-tpl-tab="custom" onclick="switchTemplateTab('custom')" class="tpl-tab-btn px-3 py-1.5 rounded-lg text-xs font-semibold cursor-pointer" style="color: var(--text-muted);">Custom Project</button>
                </div>
            </div>

            <input type="hidden" id="selected-template-id" name="project_template_id" value="">

            <div id="tpl-panel-shared" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($sharedTemplates as $tpl)
                    <button type="button" onclick="selectTemplate({{ $tpl->id }}, this)"
                            class="tpl-card text-left p-3.5 rounded-xl border crm-border hover:border-[#365CF5] transition-all cursor-pointer"
                            style="background-color: var(--bg-card-subtle);">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-xs" style="color: var(--text-primary);">{{ $tpl->name }}</span>
                            <span class="crm-badge {{ $tpl->delivery_type === 'recurring_retainer' ? 'badge-amber' : 'badge-blue' }} text-[10px]">
                                {{ $tpl->delivery_type === 'recurring_retainer' ? 'Recurring' : 'Milestones' }}
                            </span>
                        </div>
                        <p class="text-[11px] mt-1 line-clamp-2" style="color: var(--text-muted);">{{ $tpl->description }}</p>
                        <div class="text-[10px] font-semibold mt-2 text-[#365CF5]">{{ count($tpl->normalizedMilestones()) }} starter milestones</div>
                    </button>
                @endforeach
            </div>

            <div id="tpl-panel-personal" class="hidden grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @forelse($myTemplates as $tpl)
                    <button type="button" onclick="selectTemplate({{ $tpl->id }}, this)"
                            class="tpl-card text-left p-3.5 rounded-xl border crm-border hover:border-[#365CF5] transition-all cursor-pointer"
                            style="background-color: var(--bg-card-subtle);">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-xs" style="color: var(--text-primary);">{{ $tpl->name }}</span>
                            <span class="crm-badge badge-slate text-[10px]">Personal</span>
                        </div>
                        <p class="text-[11px] mt-1 line-clamp-2" style="color: var(--text-muted);">{{ $tpl->description ?: 'Custom personal workflow' }}</p>
                        <div class="text-[10px] font-semibold mt-2 text-[#365CF5]">{{ count($tpl->normalizedMilestones()) }} milestones</div>
                    </button>
                @empty
                    <div class="sm:col-span-3 p-6 text-center rounded-xl border border-dashed crm-border text-xs" style="color: var(--text-muted);">
                        You haven't created any personal templates yet. Use Shared Templates or create your own in <a href="{{ route('project_templates.index') }}" class="text-[#365CF5] font-semibold hover:underline">Templates</a>.
                    </div>
                @endforelse
            </div>

            <div id="tpl-panel-custom" class="hidden p-3.5 rounded-xl border crm-border text-xs" style="background-color: var(--bg-card-subtle); color: var(--text-secondary);">
                Custom Project mode — add any milestones you need below (or leave blank to add them later).
            </div>

            <!-- Interactive Milestone Builder -->
            <div class="pt-3 border-t crm-border space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-3">
                        <h3 class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Project Milestones</h3>
                        <label class="inline-flex items-center gap-1.5 text-xs font-medium cursor-pointer" style="color: var(--text-secondary);">
                            <input type="checkbox" name="use_weighted_progress" value="1" class="rounded border-slate-300 text-[#365CF5]">
                            Use weighted milestone progress
                        </label>
                    </div>
                    <button type="button" onclick="addBuilderMilestone()" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i> Add Milestone
                    </button>
                </div>

                <div id="milestone-builder-rows" class="space-y-2"></div>
            </div>

            <div>
                <label class="crm-label">Project Scope / Internal Notes (Optional)</label>
                <textarea id="project-notes-input" name="notes" rows="2" placeholder="Key deliverables, client expectations, or handover notes..." class="crm-input text-xs">{{ old('notes', $selectedDeal?->notes) }}</textarea>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('projects.index') }}" class="btn-secondary text-xs py-2.5 px-4">Cancel</a>
            <button type="submit" class="btn-primary text-xs py-2.5 px-6 cursor-pointer">
                <i data-lucide="rocket" class="w-4 h-4"></i> Activate Client Project
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
const TEMPLATES_DATA = @json($templatesJson);
const DEALS_DATA = @json($dealsJson);
let msBuilderIdx = 0;

function switchTemplateTab(tab) {
    ['shared', 'personal', 'custom'].forEach((t) => {
        const panel = document.getElementById(`tpl-panel-${t}`);
        if (panel) panel.classList.toggle('hidden', t !== tab);
    });
    document.querySelectorAll('.tpl-tab-btn').forEach((btn) => {
        const active = btn.dataset.tplTab === tab;
        btn.className = active
            ? 'tpl-tab-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-[#365CF5] text-white cursor-pointer'
            : 'tpl-tab-btn px-3 py-1.5 rounded-lg text-xs font-semibold cursor-pointer';
        btn.style.color = active ? '' : 'var(--text-muted)';
    });
    if (tab === 'custom') {
        document.getElementById('selected-template-id').value = '';
        document.querySelectorAll('.tpl-card').forEach(c => c.classList.remove('ring-2', 'ring-[#365CF5]', 'border-[#365CF5]'));
    }
}

function addDaysIso(baseDateStr, days) {
    const d = baseDateStr ? new Date(baseDateStr + 'T00:00:00') : new Date();
    d.setDate(d.getDate() + (parseInt(days, 10) || 7));
    return d.toISOString().slice(0, 10);
}

function addBuilderMilestone(m = {}) {
    const wrap = document.getElementById('milestone-builder-rows');
    const idx = msBuilderIdx++;
    const div = document.createElement('div');
    div.className = 'grid grid-cols-1 sm:grid-cols-12 gap-2 items-center p-2.5 rounded-xl border crm-border';
    div.style.backgroundColor = 'var(--bg-card-subtle)';
    div.innerHTML = `
        <input type="text" name="milestones[${idx}][title]" value="${escapeHtml(m.title || '')}" placeholder="Milestone title *" class="crm-input text-xs sm:col-span-4">
        <input type="text" name="milestones[${idx}][assigned_to_name]" value="${escapeHtml(m.assigned_to_name || m.default_role || '')}" placeholder="Assignee / Team" class="crm-input text-xs sm:col-span-3">
        <input type="date" name="milestones[${idx}][due_date]" value="${escapeHtml(m.due_date || '')}" class="crm-input text-xs sm:col-span-3">
        <input type="number" min="1" max="100" name="milestones[${idx}][weight]" value="${m.weight || 1}" title="Weight" placeholder="Wt" class="crm-input text-xs sm:col-span-1 text-center">
        <button type="button" onclick="this.parentElement.remove()" class="p-2 rounded-lg text-rose-500 hover:bg-rose-500/10 sm:col-span-1 cursor-pointer text-xs font-bold" title="Remove">✕</button>
        <input type="hidden" name="milestones[${idx}][description]" value="${escapeHtml(m.description || '')}">
    `;
    wrap.appendChild(div);
}

function escapeHtml(str) {
    return String(str).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function selectTemplate(id, btnEl) {
    const tpl = TEMPLATES_DATA.find(t => Number(t.id) === Number(id));
    if (!tpl) return;

    document.getElementById('selected-template-id').value = tpl.id;
    document.querySelectorAll('.tpl-card').forEach(c => c.classList.remove('ring-2', 'ring-[#365CF5]', 'border-[#365CF5]'));
    if (btnEl) btnEl.classList.add('ring-2', 'ring-[#365CF5]', 'border-[#365CF5]');

    if (tpl.delivery_type) {
        document.getElementById('delivery-type-select').value = tpl.delivery_type;
    }
    if (tpl.retainer_cadence) {
        document.getElementById('cadence-select').value = tpl.retainer_cadence;
    }
    if (tpl.service_id && !document.getElementById('service-select').value) {
        document.getElementById('service-select').value = tpl.service_id;
    }

    const startVal = document.getElementById('start-date-input').value;
    const wrap = document.getElementById('milestone-builder-rows');
    wrap.innerHTML = '';
    msBuilderIdx = 0;

    (tpl.milestones || []).forEach((m) => {
        addBuilderMilestone({
            title: m.title,
            description: m.description,
            assigned_to_name: m.default_role || '',
            due_date: addDaysIso(startVal, m.relative_days || 7),
            weight: m.weight || 1,
        });
    });
}

const dealPicker = document.getElementById('deal-picker');
if (dealPicker) {
    dealPicker.addEventListener('change', () => {
        const deal = DEALS_DATA.find(d => Number(d.id) === Number(dealPicker.value));
        if (!deal) return;
        if (deal.client_id) document.getElementById('client-select').value = deal.client_id;
        if (deal.service_id) document.getElementById('service-select').value = deal.service_id;
        if (deal.title) document.getElementById('project-title-input').value = deal.title;
        if (deal.delivery_type) document.getElementById('delivery-type-select').value = deal.delivery_type;
        if (deal.retainer_cadence) document.getElementById('cadence-select').value = deal.retainer_cadence;
        if (deal.notes) document.getElementById('project-notes-input').value = deal.notes;
    });
}
</script>
@endpush
