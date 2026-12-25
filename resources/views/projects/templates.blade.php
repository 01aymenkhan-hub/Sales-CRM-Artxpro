@extends('layouts.app')

@section('title', 'Project Templates')
@section('header_title', 'Service Project Templates')
@section('header_subtitle', 'Reusable starter workflows for Websites, SEO, Social Media, Paid Ads & custom delivery')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('projects.index') }}" class="btn-secondary text-xs py-2 px-3">
            <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Back to Projects
        </a>
        <div class="flex items-center gap-2">
            <button type="button" onclick="openCreateTemplateModal()" class="btn-primary text-xs py-2 px-4 cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i> New Template
            </button>
        </div>
    </div>

    <!-- Shared Team Templates -->
    <div class="space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="font-display font-bold text-sm uppercase tracking-wider" style="color: var(--text-muted);">
                Shared Templates ({{ $sharedTemplates->count() }})
            </h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach($sharedTemplates as $tpl)
                <div class="crm-card p-5 flex flex-col justify-between gap-4">
                    <div class="space-y-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                    <span class="crm-badge {{ $tpl->delivery_type === 'recurring_retainer' ? 'badge-amber' : 'badge-blue' }} text-[10px]">
                                        {{ $tpl->delivery_type === 'recurring_retainer' ? 'Recurring · ' . ucfirst($tpl->retainer_cadence ?: 'Monthly') : 'Milestone Project' }}
                                    </span>
                                    @if($tpl->service)
                                        <span class="crm-badge badge-slate text-[10px]">{{ $tpl->service->name }}</span>
                                    @endif
                                </div>
                                <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">{{ $tpl->name }}</h3>
                            </div>
                        </div>

                        @if($tpl->description)
                            <p class="text-xs" style="color: var(--text-muted);">{{ $tpl->description }}</p>
                        @endif

                        <ol class="space-y-1.5 pt-2 border-t crm-border">
                            @foreach($tpl->normalizedMilestones() as $i => $ms)
                                <li class="flex items-center justify-between gap-2 text-xs">
                                    <span class="truncate" style="color: var(--text-secondary);">
                                        <span class="font-bold text-[#365CF5]">{{ $i + 1 }}.</span> {{ $ms['title'] }}
                                    </span>
                                    <span class="text-[10px] font-semibold flex-shrink-0" style="color: var(--text-muted);">+{{ $ms['relative_days'] }}d</span>
                                </li>
                            @endforeach
                        </ol>
                    </div>

                    <div class="pt-3 border-t crm-border flex items-center justify-between gap-2">
                        <form method="POST" action="{{ route('project_templates.duplicate', $tpl->id) }}">
                            @csrf
                            <button type="submit" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">
                                <i data-lucide="copy" class="w-3.5 h-3.5"></i> Duplicate to My Templates
                            </button>
                        </form>
                        @if($tpl->canEdit(auth()->user()))
                            <form method="POST" action="{{ route('project_templates.destroy', $tpl->id) }}" onsubmit="return confirm('Remove this template? Existing projects keep their own snapshot.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-500/10 cursor-pointer" title="Remove template">
                                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- My Personal Templates -->
    <div class="space-y-3">
        <h2 class="font-display font-bold text-sm uppercase tracking-wider" style="color: var(--text-muted);">
            My Templates ({{ $myTemplates->count() }})
        </h2>

        @if($myTemplates->isEmpty())
            <div class="crm-card p-8 text-center text-xs" style="color: var(--text-muted);">
                No personal templates yet. Duplicate any Shared Template above or click <strong>New Template</strong> to create your own reusable workflow.
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                @foreach($myTemplates as $tpl)
                    <div class="crm-card p-5 flex flex-col justify-between gap-4">
                        <div class="space-y-2.5">
                            <div class="flex items-center gap-1.5">
                                <span class="crm-badge badge-indigo text-[10px]">Personal</span>
                                <span class="crm-badge {{ $tpl->delivery_type === 'recurring_retainer' ? 'badge-amber' : 'badge-blue' }} text-[10px]">
                                    {{ $tpl->delivery_type === 'recurring_retainer' ? 'Recurring' : 'Milestones' }}
                                </span>
                            </div>
                            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">{{ $tpl->name }}</h3>
                            @if($tpl->description)
                                <p class="text-xs" style="color: var(--text-muted);">{{ $tpl->description }}</p>
                            @endif
                            <ol class="space-y-1.5 pt-2 border-t crm-border">
                                @foreach($tpl->normalizedMilestones() as $i => $ms)
                                    <li class="flex items-center justify-between gap-2 text-xs">
                                        <span class="truncate" style="color: var(--text-secondary);">
                                            <span class="font-bold text-[#365CF5]">{{ $i + 1 }}.</span> {{ $ms['title'] }}
                                        </span>
                                        <span class="text-[10px] font-semibold" style="color: var(--text-muted);">+{{ $ms['relative_days'] }}d</span>
                                    </li>
                                @endforeach
                            </ol>
                        </div>

                        <div class="pt-3 border-t crm-border flex items-center justify-between gap-2">
                            <a href="{{ route('projects.create') }}" class="btn-primary text-xs py-1.5 px-3">Use Template</a>
                            <form method="POST" action="{{ route('project_templates.destroy', $tpl->id) }}" onsubmit="return confirm('Delete this personal template?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-500/10 cursor-pointer" title="Delete">
                                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

<!-- Create Template Modal -->
<div id="create-template-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Create Project Template</h3>
            <button type="button" onclick="closeCreateTemplateModal()" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('project_templates.store') }}" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="sm:col-span-2">
                    <label class="crm-label">Template Name *</label>
                    <input type="text" name="name" required placeholder="e.g. E-Commerce Shopify Launch" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Service Category</label>
                    <select name="service_id" class="crm-select text-xs">
                        <option value="">Any Service</option>
                        @foreach($services as $svc)
                            <option value="{{ $svc->id }}">{{ $svc->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Template Visibility *</label>
                    <select name="scope" required class="crm-select text-xs">
                        <option value="personal">My Template (Only Me)</option>
                        <option value="shared">Shared Template (All Team)</option>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Delivery Model *</label>
                    <select name="delivery_type" required class="crm-select text-xs">
                        <option value="project_milestone">Milestone-Based Project</option>
                        <option value="recurring_retainer">Recurring Service</option>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Recurring Cadence</label>
                    <select name="retainer_cadence" class="crm-select text-xs">
                        <option value="monthly">Monthly</option>
                        <option value="weekly">Weekly</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="crm-label">Short Description</label>
                    <input type="text" name="description" placeholder="Brief summary of when to use this workflow..." class="crm-input text-xs">
                </div>
            </div>

            <div class="pt-2 border-t crm-border space-y-2.5">
                <div class="flex items-center justify-between">
                    <label class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Starter Milestones</label>
                    <button type="button" onclick="addTplMilestoneRow()" class="btn-secondary text-xs py-1 px-2.5 cursor-pointer">+ Add Row</button>
                </div>
                <div id="tpl-milestone-rows" class="space-y-2"></div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t crm-border">
                <button type="button" onclick="closeCreateTemplateModal()" class="btn-secondary text-xs py-2 px-4 cursor-pointer">Cancel</button>
                <button type="submit" class="btn-primary text-xs py-2 px-5 cursor-pointer">Save Template</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
let tplMsIdx = 0;
function openCreateTemplateModal() {
    const modal = document.getElementById('create-template-modal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    const wrap = document.getElementById('tpl-milestone-rows');
    if (wrap.children.length === 0) {
        addTplMilestoneRow('Discovery & Kickoff', 3, 20);
        addTplMilestoneRow('Core Execution', 14, 50);
        addTplMilestoneRow('Review & Handover', 21, 30);
    }
}
function closeCreateTemplateModal() {
    const modal = document.getElementById('create-template-modal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}
function addTplMilestoneRow(title = '', days = 7, weight = 1) {
    const wrap = document.getElementById('tpl-milestone-rows');
    const idx = tplMsIdx++;
    const div = document.createElement('div');
    div.className = 'grid grid-cols-12 gap-2 items-center';
    div.innerHTML = `
        <input type="text" name="milestones[${idx}][title]" value="${title}" placeholder="Milestone name *" class="crm-input text-xs col-span-6">
        <input type="number" min="1" max="365" name="milestones[${idx}][relative_days]" value="${days}" title="Days from start" placeholder="Days" class="crm-input text-xs col-span-2 text-center">
        <input type="number" min="1" max="100" name="milestones[${idx}][weight]" value="${weight}" title="Weight" placeholder="Wt" class="crm-input text-xs col-span-2 text-center">
        <button type="button" onclick="this.parentElement.remove()" class="col-span-2 text-xs font-bold text-rose-500 hover:bg-rose-500/10 py-1.5 rounded-lg cursor-pointer">Remove</button>
    `;
    wrap.appendChild(div);
}
</script>
@endpush
