@extends('layouts.app')

@section('title', $project->project_title)
@section('header_title', $project->project_title)
@section('header_subtitle', ($project->alreadyClient?->business_name ?? 'Client') . ' · ' . ($project->service?->name ?? 'Client Delivery'))

@section('content')
@php
    $health = $project->health;
    $completedMsCount = $activeMilestones->where('status', 'completed')->count();
    $totalMsCount = $activeMilestones->count();
    $tabs = [
        'overview' => ['label' => 'Overview', 'icon' => 'layout-dashboard', 'count' => null],
        'milestones' => ['label' => 'Milestones', 'icon' => 'flag', 'count' => $totalMsCount],
        'updates' => ['label' => 'Progress Updates', 'icon' => 'activity', 'count' => $internalUpdates->count()],
        'communication' => ['label' => 'Client Communication', 'icon' => 'message-square', 'count' => $clientUpdates->count()],
        'files' => ['label' => 'Files & Reports', 'icon' => 'folder-open', 'count' => $projectFiles->count()],
        'settings' => ['label' => 'Project Settings', 'icon' => 'settings', 'count' => null],
    ];
@endphp

<div class="space-y-5">
    <!-- Breadcrumb & Back Link -->
    <div class="flex items-center justify-between gap-2 text-xs" style="color: var(--text-muted);">
        <div class="flex items-center gap-1.5 min-w-0">
            <a href="{{ route('projects.index') }}" class="hover:text-[#365CF5] font-semibold">Client Projects</a>
            <span>/</span>
            <a href="{{ route('already_clients.show', $project->already_client_id) }}" class="hover:text-[#365CF5] truncate">{{ $project->alreadyClient?->business_name }}</a>
            <span>/</span>
            <span class="font-semibold truncate" style="color: var(--text-primary);">{{ $project->project_title }}</span>
        </div>
    </div>

    <!-- Clean Full-Width Workspace Header -->
    <div class="crm-card p-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-2 min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="crm-badge {{ $health['badge_class'] }} inline-flex items-center gap-1.5" title="{{ $health['reason'] }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $health['dot_class'] }}"></span>
                        {{ $health['label'] }}
                    </span>
                    <span class="crm-badge {{ $project->status === 'active' ? 'badge-blue' : ($project->status === 'completed' ? 'badge-emerald' : 'badge-slate') }}">
                        {{ ucwords(str_replace('_', ' ', $project->status)) }}
                    </span>
                    <span class="crm-badge badge-slate">
                        {{ $project->service?->name ?? ($project->isRetainer() ? 'Recurring Service' : 'Milestone Project') }}
                    </span>
                    @if($project->isRetainer())
                        <span class="crm-badge badge-amber">
                            {{ ucfirst($project->retainer_cadence ?: 'Monthly') }} Cycle
                        </span>
                    @endif
                </div>

                <h2 class="font-display font-extrabold text-xl sm:text-2xl tracking-tight" style="color: var(--text-primary);">
                    {{ $project->project_title }}
                </h2>

                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs" style="color: var(--text-muted);">
                    <span>
                        Client:
                        <a href="{{ route('already_clients.show', $project->already_client_id) }}" class="font-semibold text-[#365CF5] hover:underline">
                            {{ $project->alreadyClient?->business_name }}
                        </a>
                    </span>
                    <span>Sales Owner: <strong style="color: var(--text-primary);">{{ $project->owner?->clean_name }}</strong></span>
                    <span>Delivery Team: <strong style="color: var(--text-primary);">{{ $project->assigned_team_member ?: 'Not Assigned' }}</strong></span>
                    @if($project->deal)
                        <span>Contract: <strong class="text-emerald-600 dark:text-emerald-400">{{ $project->deal->currency }} {{ number_format((float) $project->deal->deal_amount, 0) }}</strong></span>
                    @endif
                </div>
            </div>

            <!-- Primary Quick Actions + Contextual Menu -->
            <div class="flex flex-wrap items-center gap-2 flex-shrink-0">
                @if($project->alreadyClient?->lead_id)
                    <a href="{{ route('whatsapp.open_lead', $project->alreadyClient->lead_id) }}" class="btn-success text-xs py-2 px-3.5">
                        <i data-lucide="message-circle" class="w-3.5 h-3.5"></i> Client WhatsApp
                    </a>
                @endif

                <button type="button" onclick="openProjectModal('add-update-modal')" class="btn-primary text-xs py-2 px-3.5 cursor-pointer">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i> Add Update
                </button>

                <!-- Contextual Secondary Actions Menu -->
                <div class="relative" id="project-actions-menu-wrap">
                    <button type="button" onclick="document.getElementById('project-actions-menu').classList.toggle('hidden')"
                            class="btn-secondary text-xs py-2 px-2.5 cursor-pointer" title="More actions" aria-label="More actions">
                        <i data-lucide="more-horizontal" class="w-4 h-4"></i>
                    </button>
                    <div id="project-actions-menu" class="hidden absolute right-0 mt-1.5 w-52 rounded-xl border crm-border shadow-lg py-1.5 z-30" style="background-color: var(--bg-card);">
                        @if($project->deal?->paymentReceiptDocument)
                            <a href="{{ route('documents.download', $project->deal->paymentReceiptDocument->id) }}" class="flex items-center gap-2 px-3.5 py-2 text-xs hover:bg-slate-100 dark:hover:bg-slate-800" style="color: var(--text-primary);">
                                <i data-lucide="receipt" class="w-3.5 h-3.5 text-emerald-500"></i> Download Payment Receipt
                            </a>
                        @endif
                        <a href="{{ route('already_clients.show', $project->already_client_id) }}" class="flex items-center gap-2 px-3.5 py-2 text-xs hover:bg-slate-100 dark:hover:bg-slate-800" style="color: var(--text-primary);">
                            <i data-lucide="building-2" class="w-3.5 h-3.5 text-[#365CF5]"></i> Open Client Profile
                        </a>
                        @if($project->deal)
                            <a href="{{ route('deals.show', $project->deal->id) }}" class="flex items-center gap-2 px-3.5 py-2 text-xs hover:bg-slate-100 dark:hover:bg-slate-800" style="color: var(--text-primary);">
                                <i data-lucide="badge-dollar-sign" class="w-3.5 h-3.5 text-amber-500"></i> View Linked Deal
                            </a>
                        @endif
                        @if($project->status !== 'completed')
                            <form method="POST" action="{{ route('projects.update', $project->id) }}" onsubmit="return confirm('Mark this entire project as Completed?')">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="project_title" value="{{ $project->project_title }}">
                                <input type="hidden" name="delivery_type" value="{{ $project->delivery_type }}">
                                <input type="hidden" name="retainer_cadence" value="{{ $project->retainer_cadence }}">
                                <input type="hidden" name="status" value="completed">
                                <input type="hidden" name="tab" value="overview">
                                <button type="submit" class="w-full text-left flex items-center gap-2 px-3.5 py-2 text-xs text-emerald-600 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/30 cursor-pointer">
                                    <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> Mark Project Completed
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <!-- Clean 6-Tab Workspace Navigation Bar -->
        <nav class="mt-5 pt-3 border-t crm-border flex items-center gap-1 overflow-x-auto no-scrollbar" aria-label="Project Workspace Tabs">
            @foreach($tabs as $tabKey => $tabMeta)
                @php $isCurrent = $activeTab === $tabKey; @endphp
                <a href="{{ route('projects.show', ['project' => $project->id, 'tab' => $tabKey]) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold whitespace-nowrap transition-all {{ $isCurrent ? 'bg-[#365CF5] text-white shadow-xs' : 'hover:bg-slate-100 dark:hover:bg-slate-800/70' }}"
                   style="{{ $isCurrent ? '' : 'color: var(--text-secondary);' }}">
                    <i data-lucide="{{ $tabMeta['icon'] }}" class="w-3.5 h-3.5"></i>
                    <span>{{ $tabMeta['label'] }}</span>
                    @if($tabMeta['count'] !== null)
                        <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $isCurrent ? 'bg-white/20 text-white' : 'bg-slate-200/80 dark:bg-slate-800 text-slate-600 dark:text-slate-300' }}">
                            {{ $tabMeta['count'] }}
                        </span>
                    @endif
                </a>
            @endforeach
        </nav>
    </div>

    <!-- Active Tab Panel (Only the selected tab is rendered!) -->
    <div>
        @if($activeTab === 'overview')
            @include('projects.partials.tab_overview')
        @elseif($activeTab === 'milestones')
            @include('projects.partials.tab_milestones')
        @elseif($activeTab === 'updates')
            @include('projects.partials.tab_updates')
        @elseif($activeTab === 'communication')
            @include('projects.partials.tab_communication')
        @elseif($activeTab === 'files')
            @include('projects.partials.tab_files')
        @elseif($activeTab === 'settings')
            @include('projects.partials.tab_settings')
        @endif
    </div>
</div>

<!-- Compact Modal: Add Progress Update (Accessible from Header & Progress Updates Tab) -->
<div id="add-update-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card max-w-lg w-full max-h-[90vh] overflow-y-auto p-6 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Add Progress Update</h3>
            <button type="button" onclick="closeProjectModal('add-update-modal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('projects.updates.store', $project->id) }}" enctype="multipart/form-data" class="space-y-3.5">
            @csrf
            <input type="hidden" name="channel" value="internal">
            <input type="hidden" name="tab" value="updates">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="crm-label">Category *</label>
                    <select name="update_type" required class="crm-select text-xs">
                        @foreach(\App\Models\ProjectUpdate::INTERNAL_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}">{{ $tLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Related Milestone (Optional)</label>
                    <select name="project_milestone_id" class="crm-select text-xs">
                        <option value="">None / General Project</option>
                        @foreach($activeMilestones as $ms)
                            <option value="{{ $ms->id }}">{{ $ms->title }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="crm-label">Progress Summary *</label>
                <textarea name="summary" rows="3" required placeholder="What did the developer or team complete? Any blockers or next steps?" class="crm-input text-xs"></textarea>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="crm-label">Period / Label (Optional)</label>
                    <input type="text" name="period_label" placeholder="e.g. Week 2 · Sprint Update" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Attachment (Optional)</label>
                    <input type="file" name="attachment" class="crm-input text-xs py-1.5">
                </div>
            </div>
            <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer text-emerald-700 dark:text-emerald-300">
                <input type="checkbox" name="shared_in_client_group" value="1" class="rounded border-emerald-400 text-emerald-600">
                Also log as shared with client
            </label>
            <div class="flex justify-end gap-2 pt-3 border-t crm-border">
                <button type="button" onclick="closeProjectModal('add-update-modal')" class="btn-secondary text-xs py-2 px-4 cursor-pointer">Cancel</button>
                <button type="submit" class="btn-primary text-xs py-2 px-5 cursor-pointer">Save Update</button>
            </div>
        </form>
    </div>
</div>

<!-- Compact Modal: Start Next Recurring Cycle -->
@if($project->isRetainer())
<div id="next-cycle-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card max-w-md w-full p-6 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Start Next Service Cycle</h3>
            <button type="button" onclick="closeProjectModal('next-cycle-modal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <p class="text-xs" style="color: var(--text-muted);">
            This completes the current cycle while preserving all its history and creates the next {{ $project->retainer_cadence ?: 'monthly' }} cycle. The ongoing client project stays active.
        </p>
        <form method="POST" action="{{ route('projects.cycles.next', $project->id) }}" class="space-y-3.5">
            @csrf
            <input type="hidden" name="tab" value="{{ $activeTab }}">
            <div>
                <label class="crm-label">Cycle Label (Optional)</label>
                <input type="text" name="label" placeholder="Leave blank to auto-name (e.g. Cycle 2 · Jan 2027)" class="crm-input text-xs">
            </div>
            <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer" style="color: var(--text-secondary);">
                <input type="checkbox" name="clone_milestones" value="1" checked class="rounded border-slate-300 text-[#365CF5]">
                Copy recurring milestones into the new cycle
            </label>
            <div class="flex justify-end gap-2 pt-3 border-t crm-border">
                <button type="button" onclick="closeProjectModal('next-cycle-modal')" class="btn-secondary text-xs py-2 px-4 cursor-pointer">Cancel</button>
                <button type="submit" class="btn-primary text-xs py-2 px-5 cursor-pointer">Start New Cycle</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
function openProjectModal(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.remove('hidden');
    el.classList.add('flex');
}
function closeProjectModal(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.add('hidden');
    el.classList.remove('flex');
}
document.addEventListener('click', (e) => {
    const wrap = document.getElementById('project-actions-menu-wrap');
    const menu = document.getElementById('project-actions-menu');
    if (wrap && menu && !wrap.contains(e.target)) {
        menu.classList.add('hidden');
    }
});
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        document.querySelectorAll('[id$="-modal"]').forEach(m => {
            if (!m.classList.contains('hidden')) {
                m.classList.add('hidden');
                m.classList.remove('flex');
            }
        });
        if (typeof closeMilestoneDrawer === 'function') closeMilestoneDrawer();
    }
});
</script>
@endpush
