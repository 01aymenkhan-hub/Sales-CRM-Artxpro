@extends('layouts.app')

@section('title', 'Leads & Prospects')
@section('header_title', 'Leads & Prospects')
@section('header_subtitle', 'Search, filter, track ownership protection & initiate client meetings')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Top Filter & Action Bar -->
    <div class="crm-filter-panel p-4">
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
            <form method="GET" action="{{ route('leads.index') }}" class="flex flex-wrap items-center gap-2 flex-1">
                <div class="relative w-full sm:w-auto sm:flex-1 sm:min-w-[160px]">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                        <i data-lucide="search" class="w-4 h-4"></i>
                    </span>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Search business, phone, city, area or category..." class="crm-input !pl-9 text-xs py-2">
                </div>

                <select name="status" class="crm-select !w-auto text-xs py-2" aria-label="Status Filter">
                    <option value="">All Statuses</option>
                    @foreach(['new','contacted','meeting_scheduled','meeting_completed','interested','follow_up_required','demo_requested','demo_scheduled','proposal_requested','proposal_sent','negotiation','closure_pending','deal_won','deal_lost','not_interested','dnc'] as $st)
                        <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $st)) }}</option>
                    @endforeach
                </select>

                <!-- Campaign/Category Filter populated from actual Lead List values -->
                <select name="category" class="crm-select !w-auto text-xs py-2 sm:max-w-[200px]" aria-label="Category Filter">
                    <option value="">All Categories</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat }}" {{ request('category') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                    @endforeach
                </select>

                <!-- Date Added / Imported Filter -->
                <input type="date"
                       name="date"
                       value="{{ request('date') }}"
                       class="crm-input !w-auto text-xs py-1.5"
                       title="Filter by Date Added / Imported"
                       aria-label="Date Added Filter">

                <!-- Sort By Dropdown (Exact Order: Area, City, Country, Industry) -->
                <select name="sort_by" class="crm-select !w-auto text-xs py-2" aria-label="Sort By" onchange="this.form.submit()">
                    <option value="">Sort By</option>
                    <option value="area" {{ request('sort_by') === 'area' ? 'selected' : '' }}>Area</option>
                    <option value="city" {{ request('sort_by') === 'city' ? 'selected' : '' }}>City</option>
                    <option value="country" {{ request('sort_by') === 'country' ? 'selected' : '' }}>Country</option>
                    <option value="industry" {{ request('sort_by') === 'industry' ? 'selected' : '' }}>Industry</option>
                </select>

                @if(auth()->user()->isAdmin() && isset($bookers))
                    <select name="booker_id" class="crm-select !w-auto text-xs py-2" aria-label="Booker Filter">
                        <option value="">All Bookers</option>
                        @foreach($bookers as $b)
                            <option value="{{ $b->id }}" {{ request('booker_id') == $b->id ? 'selected' : '' }}>{{ $b->clean_name }}</option>
                        @endforeach
                    </select>
                @endif

                <button type="submit" class="btn-primary text-xs py-2">Filter</button>
                @if(request()->anyFilled(['search', 'status', 'category', 'date', 'sort_by', 'booker_id', 'closer_id']))
                    <a href="{{ route('leads.index') }}" class="btn-secondary text-xs py-2">Reset</a>
                @endif
            </form>

            @if(!auth()->user()->isCloser())
                <div class="flex items-center gap-2 flex-shrink-0">
                    <a href="{{ route('leads.import') }}" class="btn-secondary text-xs py-2">
                        <i data-lucide="file-spreadsheet" class="w-4 h-4 text-emerald-500"></i> Import CSV / Excel
                    </a>
                </div>
            @endif
        </div>
    </div>

    <!-- Leads Data Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Business & Category</th>
                        <th>Phone & Location</th>
                        <th>Status & Calling</th>
                        <th>Owner (Booker)</th>
                        <th>Assigned Closer</th>
                        <th>Added / Ownership</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody data-mobile-load-more="4">
                    @forelse($leads as $lead)
                        @php
                            $stBadge = match($lead->status) {
                                'deal_won' => 'badge-emerald',
                                'dnc', 'deal_lost' => 'badge-rose',
                                'meeting_scheduled', 'demo_scheduled' => 'badge-blue',
                                'negotiation', 'proposal_sent', 'closure_pending' => 'badge-purple',
                                'follow_up_required', 'demo_requested', 'proposal_requested' => 'badge-amber',
                                'interested' => 'badge-teal',
                                default => 'badge-slate',
                            };
                            $locationParts = array_filter([$lead->location, $lead->city, $lead->country]);
                            $viewerTz = auth()->user()->timezone ?: config('app.timezone', 'UTC');
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('leads.show', $lead->id) }}" class="font-display font-bold text-sm hover:text-[#365CF5] block">
                                    {{ $lead->business_name }}
                                </a>
                                <div class="flex flex-wrap items-center gap-1.5 mt-0.5 text-xs" style="color: var(--text-muted);">
                                    @if($lead->industry)
                                        <span class="crm-badge badge-slate !text-[10px] !py-0.5 !px-1.5">{{ $lead->industry }}</span>
                                    @elseif($lead->client_name)
                                        <span>{{ $lead->client_name }}</span>
                                    @else
                                        <span>Prospect</span>
                                    @endif
                                    @if($lead->source_of_lead)
                                        <span class="text-[11px]">· {{ $lead->source_of_lead }}</span>
                                    @endif
                                    @if($lead->source_of_person)
                                        <span class="text-[11px]">({{ $lead->source_of_person }})</span>
                                    @endif
                                </div>
                            </td>
                            <td>
                                <div class="font-mono text-xs font-medium">{{ $lead->phone }}</div>
                                @if(!empty($locationParts))
                                    <div class="text-[11px]" style="color: var(--text-muted);">{{ implode(', ', $locationParts) }}</div>
                                @elseif($lead->email)
                                    <div class="text-[11px]" style="color: var(--text-muted);">{{ $lead->email }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="flex flex-col items-start gap-1">
                                    <span class="crm-badge {{ $stBadge }}">{{ ucwords(str_replace('_', ' ', $lead->status)) }}</span>
                                    @if($lead->callingColumn)
                                        <span class="text-[10px] font-semibold" style="color: var(--text-muted);">Board: {{ $lead->callingColumn->name }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="text-xs font-medium"><x-user-name :user="$lead->assignedBooker" role="booker" size="xs" fallback="Unassigned" /></td>
                            <td class="text-xs">@if($lead->assignedCloser)<x-user-name :user="$lead->assignedCloser" role="closer" size="xs" />@else — @endif</td>
                            <td class="text-xs">
                                <div class="font-medium">{{ $lead->created_at?->copy()->setTimezone($viewerTz)->format('M d, Y') }}</div>
                                @if($lead->ownership_expires_at)
                                    <div class="text-[10px] {{ $lead->ownership_expires_at->isPast() ? 'text-rose-500 font-semibold' : '' }}" style="{{ !$lead->ownership_expires_at->isPast() ? 'color: var(--text-muted);' : '' }}">
                                        Exp: {{ $lead->ownership_expires_at->format('M d, Y') }}
                                    </div>
                                @endif
                            </td>
                            <td class="text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('leads.show', $lead->id) }}" class="btn-secondary text-xs py-1 px-2.5">Profile</a>
                                    @if(!auth()->user()->isCloser() && !$lead->isDnc() && !$lead->isAlreadyClient())
                                        <a href="{{ route('meetings.create', ['lead_id' => $lead->id]) }}" class="p-1.5 rounded-lg bg-[#365CF5]/10 text-[#365CF5] hover:bg-[#365CF5] hover:text-white transition" title="Book First Meeting">
                                            <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-12">
                                <i data-lucide="users" class="w-10 h-10 mx-auto text-slate-300 dark:text-slate-600 mb-2"></i>
                                <p class="text-sm font-semibold">No leads found matching your filters</p>
                                @if(!auth()->user()->isCloser())
                                    <div class="mt-3 flex justify-center gap-2">
                                        <a href="{{ route('leads.create') }}" class="btn-primary text-xs">Add Lead</a>
                                        <a href="{{ route('leads.import') }}" class="btn-secondary text-xs">Import Spreadsheet</a>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($leads->hasPages())
            <div class="p-4 border-t crm-border">{{ $leads->links() }}</div>
        @endif
    </div>
</div>
@endsection
