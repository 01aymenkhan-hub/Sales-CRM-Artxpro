@extends('layouts.app')

@section('title', 'Client Projects')
@section('header_title', 'Client Projects')
@section('header_subtitle', 'Delivery workspace for milestone projects and recurring client services')

@section('content')
<div class="space-y-5">
    <!-- Top Header Actions & Compact 8-Metric Health Strip -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            @php
                $statPills = [
                    ['label' => 'Total', 'value' => $stats['total'], 'url' => route('projects.index', ['view' => $viewMode]), 'active' => !request()->hasAny(['status','health','delivery_type','needs_update']), 'tone' => 'slate'],
                    ['label' => 'Active', 'value' => $stats['active'], 'url' => route('projects.index', ['status' => 'active', 'view' => $viewMode]), 'active' => request('status') === 'active', 'tone' => 'blue'],
                    ['label' => 'On Track', 'value' => $stats['on_track'], 'url' => route('projects.index', ['health' => 'on_track', 'view' => $viewMode]), 'active' => request('health') === 'on_track', 'tone' => 'emerald'],
                    ['label' => 'At Risk', 'value' => $stats['at_risk'], 'url' => route('projects.index', ['health' => 'at_risk', 'view' => $viewMode]), 'active' => request('health') === 'at_risk', 'tone' => 'amber'],
                    ['label' => 'Delayed', 'value' => $stats['delayed'], 'url' => route('projects.index', ['health' => 'delayed', 'view' => $viewMode]), 'active' => request('health') === 'delayed', 'tone' => 'rose'],
                    ['label' => 'Completed', 'value' => $stats['completed'], 'url' => route('projects.index', ['status' => 'completed', 'view' => $viewMode]), 'active' => request('status') === 'completed', 'tone' => 'indigo'],
                    ['label' => 'Recurring', 'value' => $stats['recurring'], 'url' => route('projects.index', ['delivery_type' => 'recurring_retainer', 'view' => $viewMode]), 'active' => request('delivery_type') === 'recurring_retainer', 'tone' => 'teal'],
                    ['label' => 'Needs Update', 'value' => $stats['needs_update'], 'url' => route('projects.index', ['needs_update' => 1, 'view' => $viewMode]), 'active' => request()->boolean('needs_update'), 'tone' => 'amber'],
                ];
            @endphp
            @foreach($statPills as $pill)
                <a href="{{ $pill['url'] }}"
                   class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs font-semibold transition-all {{ $pill['active'] ? 'border-[#365CF5] bg-[#365CF5]/10 text-[#365CF5]' : 'crm-border hover:border-[#365CF5]/50' }}"
                   style="{{ $pill['active'] ? '' : 'background-color: var(--bg-card); color: var(--text-secondary);' }}">
                    <span>{{ $pill['label'] }}</span>
                    <span class="px-1.5 py-0.5 rounded-md text-[11px] font-bold
                        {{ $pill['tone'] === 'rose' && $pill['value'] > 0 ? 'bg-rose-500/15 text-rose-600 dark:text-rose-400' :
                           ($pill['tone'] === 'amber' && $pill['value'] > 0 ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' :
                           ($pill['tone'] === 'emerald' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' :
                           'bg-slate-200/70 dark:bg-slate-800 text-slate-700 dark:text-slate-300')) }}">
                        {{ $pill['value'] }}
                    </span>
                </a>
            @endforeach
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('project_templates.index') }}" class="btn-secondary text-xs py-2 px-3">
                <i data-lucide="layout-template" class="w-3.5 h-3.5"></i> Templates
            </a>
            <a href="{{ route('projects.create') }}" class="btn-primary text-xs py-2 px-3.5">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i> New Project
            </a>
        </div>
    </div>

    <!-- Search, Filters & View Switcher -->
    <div class="crm-card p-3.5">
        <form method="GET" action="{{ route('projects.index') }}" class="flex flex-wrap items-center gap-2.5">
            <input type="hidden" name="view" value="{{ $viewMode }}">

            <div class="relative flex-1 min-w-[210px]">
                <i data-lucide="search" class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2" style="color: var(--text-muted);"></i>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Search project, client, service, developer..."
                       class="crm-input text-xs pl-8 py-2">
            </div>

            <select name="status" class="crm-select text-xs py-2 w-auto min-w-[125px]">
                <option value="">All Statuses</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="on_hold" {{ request('status') === 'on_hold' ? 'selected' : '' }}>On Hold</option>
                <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Completed</option>
                <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
            </select>

            <select name="health" class="crm-select text-xs py-2 w-auto min-w-[120px]">
                <option value="">All Health</option>
                <option value="on_track" {{ request('health') === 'on_track' ? 'selected' : '' }}>On Track</option>
                <option value="at_risk" {{ request('health') === 'at_risk' ? 'selected' : '' }}>At Risk</option>
                <option value="delayed" {{ request('health') === 'delayed' ? 'selected' : '' }}>Delayed</option>
                <option value="on_hold" {{ request('health') === 'on_hold' ? 'selected' : '' }}>On Hold</option>
                <option value="completed" {{ request('health') === 'completed' ? 'selected' : '' }}>Completed</option>
            </select>

            <select name="service_id" class="crm-select text-xs py-2 w-auto min-w-[140px]">
                <option value="">All Services</option>
                @foreach($services as $svc)
                    <option value="{{ $svc->id }}" {{ (int) request('service_id') === (int) $svc->id ? 'selected' : '' }}>{{ $svc->name }}</option>
                @endforeach
            </select>

            <select name="deadline" class="crm-select text-xs py-2 w-auto min-w-[130px]">
                <option value="">Any Deadline</option>
                <option value="overdue" {{ request('deadline') === 'overdue' ? 'selected' : '' }}>Overdue</option>
                <option value="this_week" {{ request('deadline') === 'this_week' ? 'selected' : '' }}>Due This Week</option>
                <option value="this_month" {{ request('deadline') === 'this_month' ? 'selected' : '' }}>Due This Month</option>
            </select>

            @if(auth()->user()->isAdmin())
                <select name="sales_person_id" class="crm-select text-xs py-2 w-auto min-w-[140px]">
                    <option value="">All Sales Owners</option>
                    @foreach($salesPersons as $sp)
                        <option value="{{ $sp->id }}" {{ (int) request('sales_person_id') === (int) $sp->id ? 'selected' : '' }}>{{ $sp->clean_name }}</option>
                    @endforeach
                </select>
            @endif

            <button type="submit" class="btn-primary text-xs py-2 px-3.5 cursor-pointer">Apply</button>
            @if(request()->hasAny(['search','status','health','service_id','delivery_type','deadline','sales_person_id','needs_update']))
                <a href="{{ route('projects.index', ['view' => $viewMode]) }}" class="btn-secondary text-xs py-2 px-2.5">Reset</a>
            @endif

            <!-- Persisted List / Card View Switcher -->
            <div class="inline-flex items-center p-0.5 rounded-xl border crm-border ml-auto" style="background-color: var(--bg-card-subtle);">
                <a href="{{ route('projects.index', array_merge(request()->query(), ['view' => 'list'])) }}"
                   class="px-2.5 py-1.5 rounded-lg text-xs font-semibold inline-flex items-center gap-1 transition-colors {{ $viewMode === 'list' ? 'bg-[#365CF5] text-white shadow-xs' : '' }}"
                   style="{{ $viewMode === 'list' ? '' : 'color: var(--text-muted);' }}"
                   title="List View">
                    <i data-lucide="list" class="w-3.5 h-3.5"></i> List
                </a>
                <a href="{{ route('projects.index', array_merge(request()->query(), ['view' => 'cards'])) }}"
                   class="px-2.5 py-1.5 rounded-lg text-xs font-semibold inline-flex items-center gap-1 transition-colors {{ $viewMode === 'cards' ? 'bg-[#365CF5] text-white shadow-xs' : '' }}"
                   style="{{ $viewMode === 'cards' ? '' : 'color: var(--text-muted);' }}"
                   title="Card View">
                    <i data-lucide="layout-grid" class="w-3.5 h-3.5"></i> Cards
                </a>
            </div>
        </form>
    </div>

    @if($projects->isEmpty())
        <div class="crm-card p-12 text-center">
            <i data-lucide="briefcase" class="w-11 h-11 mx-auto mb-3 opacity-30" style="color: var(--text-muted);"></i>
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">No Client Projects Found</h3>
            <p class="text-xs mt-1 max-w-md mx-auto" style="color: var(--text-muted);">
                Projects are created automatically when a deal closes with a payment receipt, or you can set up a new service project directly.
            </p>
            <div class="mt-4">
                <a href="{{ route('projects.create') }}" class="btn-primary text-xs py-2 px-4">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i> Create Client Project
                </a>
            </div>
        </div>
    @elseif($viewMode === 'list')
        <!-- Clean Scannable Monday/Linear-Style List View -->
        <div class="crm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Project &amp; Client</th>
                            <th>Service &amp; Team</th>
                            <th>Status &amp; Health</th>
                            <th class="min-w-[140px]">Progress</th>
                            <th>Next Milestone &amp; Deadline</th>
                            <th>Last Client Update</th>
                            <th>Next Action</th>
                            <th class="text-right">Open</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($projects as $project)
                            @php
                                $health = $project->health;
                                $currentMs = $project->current_milestone;
                                $deadline = $project->upcoming_deadline;
                                $isOverdueDl = $deadline && $project->status === 'active' && $deadline->copy()->startOfDay()->lt(now('Asia/Karachi')->startOfDay());
                            @endphp
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors">
                                <td>
                                    <a href="{{ route('projects.show', $project->id) }}" class="font-display font-bold text-sm hover:text-[#365CF5] block" style="color: var(--text-primary);">
                                        {{ $project->project_title }}
                                    </a>
                                    <div class="text-xs mt-0.5 flex flex-wrap items-center gap-1.5" style="color: var(--text-muted);">
                                        <span>{{ $project->alreadyClient?->business_name ?? 'Client' }}</span>
                                        <span>·</span>
                                        <span>{{ $project->owner?->clean_name ?? 'Unassigned' }}</span>
                                    </div>
                                </td>
                                <td>
                                    <div class="text-xs font-semibold" style="color: var(--text-primary);">
                                        {{ $project->service?->name ?? ($project->isRetainer() ? 'Recurring Service' : 'Milestone Project') }}
                                    </div>
                                    <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">
                                        {{ $project->assigned_team_member ?: 'Unassigned' }}
                                        @if($project->assigned_team_role) · {{ $project->assigned_team_role }} @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="flex flex-col items-start gap-1">
                                        <span class="crm-badge {{ $health['badge_class'] }} text-[10px] inline-flex items-center gap-1" title="{{ $health['reason'] }}">
                                            <span class="w-1.5 h-1.5 rounded-full {{ $health['dot_class'] }}"></span>
                                            {{ $health['label'] }}
                                        </span>
                                        <span class="text-[11px]" style="color: var(--text-muted);">
                                            {{ ucwords(str_replace('_', ' ', $project->status)) }}
                                            @if($project->isRetainer()) · {{ ucfirst($project->retainer_cadence ?: 'Monthly') }} @endif
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div class="flex items-center justify-between text-xs mb-1">
                                        <span class="font-bold" style="color: var(--text-primary);">{{ $project->progress_percent }}%</span>
                                        @php $activeMs = $project->activeMilestones(); @endphp
                                        @if($activeMs->isNotEmpty())
                                            <span class="text-[10px]" style="color: var(--text-muted);">
                                                {{ $activeMs->where('status', 'completed')->count() }}/{{ $activeMs->count() }} done
                                            </span>
                                        @endif
                                    </div>
                                    <div class="h-1.5 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                                        <div class="h-full rounded-full transition-all duration-300 {{ $health['key'] === 'delayed' ? 'bg-rose-500' : ($health['key'] === 'at_risk' ? 'bg-amber-500' : ($project->progress_percent >= 100 ? 'bg-emerald-500' : 'bg-[#365CF5]')) }}"
                                             style="width: {{ $project->progress_percent }}%"></div>
                                    </div>
                                </td>
                                <td>
                                    @if($currentMs)
                                        <div class="text-xs font-semibold truncate max-w-[190px]" style="color: var(--text-primary);">{{ $currentMs->title }}</div>
                                    @else
                                        <div class="text-xs" style="color: var(--text-muted);">{{ $project->status === 'completed' ? 'All complete' : 'No active milestone' }}</div>
                                    @endif
                                    @if($deadline)
                                        <div class="text-[11px] font-semibold mt-0.5 {{ $isOverdueDl ? 'text-rose-600 dark:text-rose-400' : '' }}" style="{{ $isOverdueDl ? '' : 'color: var(--text-muted);' }}">
                                            {{ $isOverdueDl ? 'Overdue · ' : 'Due ' }}{{ $deadline->format('M d, Y') }}
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @if($project->last_client_update_at)
                                        <div class="text-xs font-medium {{ $project->needsClientUpdate(7) ? 'text-amber-600 dark:text-amber-400' : '' }}" style="{{ $project->needsClientUpdate(7) ? '' : 'color: var(--text-primary);' }}">
                                            {{ $project->last_client_update_at->copy()->timezone('Asia/Karachi')->format('M d, Y') }}
                                        </div>
                                        <div class="text-[10px]" style="color: var(--text-muted);">{{ $project->last_client_update_at->diffForHumans() }}</div>
                                    @else
                                        <span class="text-xs font-semibold text-amber-600 dark:text-amber-400">Not updated yet</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="text-xs max-w-[200px] truncate" style="color: var(--text-secondary);" title="{{ $project->next_required_action }}">
                                        {{ $project->next_required_action }}
                                    </div>
                                </td>
                                <td class="text-right">
                                    <a href="{{ route('projects.show', $project->id) }}" class="btn-secondary text-xs py-1.5 px-3">
                                        Open
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <!-- Clean Asana-Style Card View -->
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach($projects as $project)
                @php
                    $health = $project->health;
                    $currentMs = $project->current_milestone;
                    $deadline = $project->upcoming_deadline;
                    $activeMs = $project->activeMilestones();
                @endphp
                <div class="crm-card crm-card-hover p-5 flex flex-col justify-between gap-4">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                    <span class="crm-badge {{ $health['badge_class'] }} text-[10px] inline-flex items-center gap-1" title="{{ $health['reason'] }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $health['dot_class'] }}"></span>
                                        {{ $health['label'] }}
                                    </span>
                                    <span class="crm-badge badge-slate text-[10px]">
                                        {{ $project->isRetainer() ? 'Recurring · ' . ucfirst($project->retainer_cadence ?: 'Monthly') : 'Milestone' }}
                                    </span>
                                </div>
                                <a href="{{ route('projects.show', $project->id) }}" class="font-display font-bold text-base hover:text-[#365CF5] block truncate" style="color: var(--text-primary);">
                                    {{ $project->project_title }}
                                </a>
                                <div class="text-xs mt-0.5 truncate" style="color: var(--text-muted);">
                                    <strong style="color: var(--text-secondary);">{{ $project->alreadyClient?->business_name ?? 'Client' }}</strong>
                                    @if($project->service) · {{ $project->service->name }} @endif
                                </div>
                            </div>
                        </div>

                        <div>
                            <div class="flex items-center justify-between text-xs mb-1">
                                <span style="color: var(--text-muted);">
                                    @if($activeMs->isNotEmpty())
                                        {{ $activeMs->where('status', 'completed')->count() }} of {{ $activeMs->count() }} milestones
                                    @else
                                        Progress
                                    @endif
                                </span>
                                <span class="font-bold" style="color: var(--text-primary);">{{ $project->progress_percent }}%</span>
                            </div>
                            <div class="h-1.5 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                                <div class="h-full rounded-full transition-all duration-300 {{ $health['key'] === 'delayed' ? 'bg-rose-500' : ($health['key'] === 'at_risk' ? 'bg-amber-500' : ($project->progress_percent >= 100 ? 'bg-emerald-500' : 'bg-[#365CF5]')) }}"
                                     style="width: {{ $project->progress_percent }}%"></div>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div class="p-2.5 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Next Milestone</div>
                                <div class="font-semibold truncate mt-0.5" style="color: var(--text-primary);">{{ $currentMs?->title ?? 'None pending' }}</div>
                                @if($deadline)
                                    <div class="text-[10px] mt-0.5" style="color: var(--text-muted);">Due {{ $deadline->format('M d, Y') }}</div>
                                @endif
                            </div>
                            <div class="p-2.5 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Delivery Team</div>
                                <div class="font-semibold truncate mt-0.5" style="color: var(--text-primary);">{{ $project->assigned_team_member ?: 'Unassigned' }}</div>
                                <div class="text-[10px] truncate mt-0.5" style="color: var(--text-muted);">
                                    Client upd: {{ $project->last_client_update_at ? $project->last_client_update_at->diffForHumans() : 'Never' }}
                                </div>
                            </div>
                        </div>

                        <div class="text-xs px-2.5 py-2 rounded-lg border crm-border flex items-center gap-2" style="color: var(--text-secondary);">
                            <i data-lucide="arrow-right-circle" class="w-3.5 h-3.5 text-[#365CF5] flex-shrink-0"></i>
                            <span class="truncate">{{ $project->next_required_action }}</span>
                        </div>
                    </div>

                    <div class="pt-3 border-t crm-border flex items-center justify-between gap-2">
                        <div class="text-xs truncate" style="color: var(--text-muted);">
                            Owner: <strong style="color: var(--text-primary);">{{ $project->owner?->clean_name }}</strong>
                        </div>
                        <a href="{{ route('projects.show', $project->id) }}" class="btn-primary text-xs py-1.5 px-3 flex-shrink-0">
                            Open Workspace
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
