@extends('layouts.app')

@section('title', 'Client Projects & Delivery')
@section('header_title', 'Client Projects & Post-Close Delivery')
@section('header_subtitle', 'Track Website/App milestones & SEO/Marketing weekly/monthly reports and client WhatsApp group updates')

@section('content')
<div class="space-y-6">
    <!-- Stats Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="crm-card p-4 border-l-4 border-l-[#365CF5]">
            <div class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Active Projects</div>
            <div class="font-display font-extrabold text-2xl mt-1" style="color: var(--text-primary);">{{ $stats['active'] }}</div>
        </div>
        <div class="crm-card p-4 border-l-4 border-l-sky-500">
            <div class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Milestone Projects</div>
            <div class="font-display font-extrabold text-2xl mt-1" style="color: var(--text-primary);">{{ $stats['milestone_projects'] }}</div>
        </div>
        <div class="crm-card p-4 border-l-4 border-l-amber-500">
            <div class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Recurring Retainers</div>
            <div class="font-display font-extrabold text-2xl mt-1" style="color: var(--text-primary);">{{ $stats['retainers'] }}</div>
        </div>
        <div class="crm-card p-4 border-l-4 border-l-emerald-500">
            <div class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Completed</div>
            <div class="font-display font-extrabold text-2xl mt-1 text-emerald-600 dark:text-emerald-400">{{ $stats['completed'] }}</div>
        </div>
    </div>

    <!-- Filters -->
    <div class="crm-card p-4">
        <form method="GET" action="{{ route('projects.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search client, project, developer..." class="crm-input text-xs lg:col-span-2">

            <select name="status" class="crm-select text-xs">
                <option value="">All Statuses</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="on_hold" {{ request('status') === 'on_hold' ? 'selected' : '' }}>On Hold</option>
                <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Completed</option>
                <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
            </select>

            <select name="delivery_type" class="crm-select text-xs">
                <option value="">All Delivery Models</option>
                <option value="project_milestone" {{ request('delivery_type') === 'project_milestone' ? 'selected' : '' }}>Milestone Project</option>
                <option value="recurring_retainer" {{ request('delivery_type') === 'recurring_retainer' ? 'selected' : '' }}>Recurring Retainer</option>
            </select>

            <select name="client_type" class="crm-select text-xs">
                <option value="">New &amp; Existing Clients</option>
                <option value="new_client" {{ request('client_type') === 'new_client' ? 'selected' : '' }}>New Client</option>
                <option value="existing_client" {{ request('client_type') === 'existing_client' ? 'selected' : '' }}>Existing Client Upsell</option>
            </select>

            @if(auth()->user()->isAdmin())
                <select name="sales_person_id" class="crm-select text-xs">
                    <option value="">All Sales Persons</option>
                    @foreach($salesPersons as $sp)
                        <option value="{{ $sp->id }}" {{ (int) request('sales_person_id') === (int) $sp->id ? 'selected' : '' }}>{{ $sp->name }}</option>
                    @endforeach
                </select>
            @endif

            <div class="flex items-center gap-2 {{ auth()->user()->isAdmin() ? 'lg:col-span-6 justify-end' : '' }}">
                <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Filter</button>
                <a href="{{ route('projects.index') }}" class="btn-secondary text-xs py-2 px-3">Reset</a>
            </div>
        </form>
    </div>

    <!-- Projects Cards / Table -->
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @forelse($projects as $project)
            <div class="crm-card crm-card-hover p-5 flex flex-col justify-between gap-4">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5 mb-1.5">
                                <span class="crm-badge {{ $project->delivery_type === 'recurring_retainer' ? 'badge-amber' : 'badge-blue' }} text-[10px]">
                                    {{ $project->delivery_type === 'recurring_retainer' ? 'Retainer · ' . ucfirst($project->retainer_cadence ?: 'Monthly') : 'Milestone Project' }}
                                </span>
                                <span class="crm-badge {{ $project->client_type === 'existing_client' ? 'badge-emerald' : 'badge-slate' }} text-[10px]">
                                    {{ $project->client_type === 'existing_client' ? 'Existing Client' : 'New Client' }}
                                </span>
                            </div>
                            <a href="{{ route('projects.show', $project->id) }}" class="font-display font-bold text-base hover:text-[#365CF5] block truncate" style="color: var(--text-primary);">
                                {{ $project->project_title }}
                            </a>
                            <div class="text-xs mt-0.5" style="color: var(--text-muted);">
                                Client: <strong style="color: var(--text-secondary);">{{ $project->alreadyClient?->business_name ?? 'N/A' }}</strong>
                                @if($project->service) · {{ $project->service->name }} @endif
                            </div>
                        </div>
                        <span class="crm-badge {{ $project->status === 'active' ? 'badge-emerald' : ($project->status === 'completed' ? 'badge-blue' : 'badge-amber') }} text-[10px]">
                            {{ ucwords(str_replace('_', ' ', $project->status)) }}
                        </span>
                    </div>

                    <div class="mt-4">
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span style="color: var(--text-muted);">Delivery Progress</span>
                            <span class="font-bold text-[#365CF5]">{{ $project->progress_percent }}%</span>
                        </div>
                        <div class="h-2 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                            <div class="h-full rounded-full bg-gradient-to-r from-[#365CF5] to-emerald-500" style="width: {{ $project->progress_percent }}%"></div>
                        </div>
                    </div>

                    <div class="mt-4 grid grid-cols-2 gap-2 text-xs">
                        <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-900/60 border crm-border">
                            <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Assigned To</div>
                            <div class="font-semibold truncate mt-0.5" style="color: var(--text-primary);">
                                {{ $project->assigned_team_member ?: 'Not Assigned Yet' }}
                            </div>
                            @if($project->assigned_team_role)
                                <div class="text-[10px]" style="color: var(--text-muted);">{{ $project->assigned_team_role }}</div>
                            @endif
                        </div>
                        <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-900/60 border crm-border">
                            <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Client WA Update</div>
                            <div class="font-semibold truncate mt-0.5" style="color: var(--text-primary);">
                                {{ $project->last_client_update_at ? $project->last_client_update_at->copy()->timezone('Asia/Karachi')->format('M d, h:i A') : 'Not Updated Yet' }}
                            </div>
                            <div class="text-[10px]" style="color: var(--text-muted);">{{ $project->updates_count }} update(s)</div>
                        </div>
                    </div>
                </div>

                <div class="pt-3 border-t crm-border flex items-center justify-between gap-2">
                    <div class="text-xs" style="color: var(--text-muted);">
                        Owner: <strong style="color: var(--text-primary);">{{ $project->owner?->name }}</strong>
                        @if($project->deal)
                            · {{ $project->deal->currency }} {{ number_format($project->deal->deal_amount, 0) }}
                        @endif
                    </div>
                    <a href="{{ route('projects.show', $project->id) }}" class="btn-primary text-xs py-1.5 px-3">
                        Open Workspace
                    </a>
                </div>
            </div>
        @empty
            <div class="md:col-span-2 xl:col-span-3 crm-card p-12 text-center">
                <i data-lucide="briefcase" class="w-12 h-12 mx-auto mb-3 opacity-35" style="color: var(--text-muted);"></i>
                <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">No Client Projects Found</h3>
                <p class="text-xs mt-1 max-w-md mx-auto" style="color: var(--text-muted);">
                    When a Sales Person attaches a Client Payment Receipt to close a Deal as Won, its Client Project is automatically created here for milestone &amp; retainer delivery tracking.
                </p>
            </div>
        @endforelse
    </div>

    @if($projects->hasPages())
        <div>{{ $projects->links() }}</div>
    @endif
</div>
@endsection
