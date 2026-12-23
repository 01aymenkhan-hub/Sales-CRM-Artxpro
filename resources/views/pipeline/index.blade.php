@extends('layouts.app')

@section('title', 'Sales Pipeline')
@section('header_title', 'Visual Sales Pipeline')
@section('header_subtitle', 'Track active deals across Kanban & Table views — Deal Won requires Admin closure approval')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Filter & View Switcher Bar -->
    <div class="crm-filter-panel p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="inline-flex p-1 rounded-xl crm-subtle border crm-border self-start">
            <a href="{{ route('pipeline.index', array_merge(request()->query(), ['view' => 'kanban'])) }}"
               class="px-3.5 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1.5 transition {{ $viewMode === 'kanban' ? 'gam-tab-active' : 'gam-tab-idle' }}"
               style="{{ $viewMode !== 'kanban' ? 'color: var(--text-secondary);' : '' }}">
                <i data-lucide="kanban" class="w-3.5 h-3.5"></i> Kanban Board
            </a>
            <a href="{{ route('pipeline.index', array_merge(request()->query(), ['view' => 'table'])) }}"
               class="px-3.5 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1.5 transition {{ $viewMode === 'table' ? 'gam-tab-active' : 'gam-tab-idle' }}"
               style="{{ $viewMode !== 'table' ? 'color: var(--text-secondary);' : '' }}">
                <i data-lucide="table-2" class="w-3.5 h-3.5"></i> Table View
            </a>
        </div>

        <form method="GET" action="{{ route('pipeline.index') }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="view" value="{{ $viewMode }}">
            @if(auth()->user()->isAdmin())
                <select name="closer_id" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5">
                    <option value="">All Closers</option>
                    @foreach($closers as $c)
                        <option value="{{ $c->id }}" {{ request('closer_id') == $c->id ? 'selected' : '' }}>{{ $c->clean_name }}</option>
                    @endforeach
                </select>
                <select name="booker_id" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5">
                    <option value="">All Bookers</option>
                    @foreach($bookers as $b)
                        <option value="{{ $b->id }}" {{ request('booker_id') == $b->id ? 'selected' : '' }}>{{ $b->clean_name }}</option>
                    @endforeach
                </select>
            @endif
            <a href="{{ route('deals.create') }}" class="btn-purple w-full sm:w-auto justify-center text-xs py-2">
                <i data-lucide="badge-dollar-sign" class="w-4 h-4"></i> Submit Deal Closure
            </a>
        </form>
    </div>

    @if($viewMode === 'kanban')
        <!-- Horizontal Scrollable Kanban Columns -->
        <div class="flex gap-3 sm:gap-4 overflow-x-auto pb-4">
            @foreach($leads as $slug => $col)
                @php $stage = $col['stage']; $colLeads = $col['leads']; @endphp
                <div class="w-[84vw] max-w-[305px] sm:w-[295px] flex-shrink-0 crm-card flex flex-col max-h-[65dvh] sm:max-h-[70vh]">
                    <div class="p-3.5 border-b crm-border flex items-center justify-between" style="border-top: 3px solid {{ $stage->color_hex ?: '#365CF5' }}; border-top-left-radius: 1rem; border-top-right-radius: 1rem;">
                        <h3 class="font-display font-bold text-xs uppercase tracking-wider truncate">{{ $stage->name }}</h3>
                        <span class="crm-badge badge-slate">{{ $colLeads->count() }}</span>
                    </div>

                    <div class="p-3 space-y-3 overflow-y-auto flex-1">
                        @forelse($colLeads as $item)
                            <div class="p-3.5 rounded-xl crm-subtle border crm-border hover:border-[#365CF5]/50 transition space-y-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <a href="{{ route('leads.show', $item->id) }}" class="font-display font-bold text-sm hover:text-[#365CF5] leading-snug">{{ $item->business_name }}</a>
                                </div>
                                <div class="text-[11px]" style="color: var(--text-muted);">
                                    {{ $item->client_name ?: $item->phone }}
                                    @if($item->assignedCloser) · Closer: {{ $item->assignedCloser->clean_name }} @endif
                                </div>

                                <form method="POST" action="{{ route('pipeline.update_stage', $item->id) }}">
                                    @csrf
                                    <select name="status" onchange="this.form.submit()" class="crm-select text-[11px] py-1">
                                        @foreach($stages as $stOption)
                                            @php $stVal = str_replace('-', '_', $stOption->slug); @endphp
                                            <option value="{{ $stVal }}" {{ $item->status === $stVal ? 'selected' : '' }}>Move: {{ $stOption->name }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            </div>
                        @empty
                            <div class="py-8 text-center text-[11px]" style="color: var(--text-muted);">No prospects in this stage</div>
                        @endforelse
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <!-- Table View -->
        <div class="crm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Client / Business</th>
                            <th>Assigned Closer</th>
                            <th>Booker</th>
                            <th>Current Stage</th>
                            <th>Update Stage</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody data-mobile-load-more="4">
                        @forelse($leads as $item)
                            <tr>
                                <td>
                                    <a href="{{ route('leads.show', $item->id) }}" class="font-display font-bold text-sm hover:text-[#365CF5]">{{ $item->business_name }}</a>
                                    <span class="block text-xs" style="color: var(--text-muted);">{{ $item->phone }}</span>
                                </td>
                                <td class="text-xs font-medium">@if($item->assignedCloser)<x-user-name :user="$item->assignedCloser" role="closer" size="xs" />@else — @endif</td>
                                <td class="text-xs">@if($item->assignedBooker)<x-user-name :user="$item->assignedBooker" role="booker" size="xs" />@else — @endif</td>
                                <td><span class="crm-badge badge-blue">{{ ucwords(str_replace('_', ' ', $item->status)) }}</span></td>
                                <td>
                                    <form method="POST" action="{{ route('pipeline.update_stage', $item->id) }}">
                                        @csrf
                                        <select name="status" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1">
                                            @foreach($stages as $stOption)
                                                @php $stVal = str_replace('-', '_', $stOption->slug); @endphp
                                                <option value="{{ $stVal }}" {{ $item->status === $stVal ? 'selected' : '' }}>{{ $stOption->name }}</option>
                                            @endforeach
                                        </select>
                                    </form>
                                </td>
                                <td class="text-right">
                                    <a href="{{ route('leads.show', $item->id) }}" class="btn-secondary text-xs py-1 px-2.5">Profile</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center py-10 text-sm" style="color: var(--text-muted);">No pipeline records found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if(method_exists($leads, 'hasPages') && $leads->hasPages())
                <div class="p-4 border-t crm-border">{{ $leads->links() }}</div>
            @endif
        </div>
    @endif
</div>
@endsection
