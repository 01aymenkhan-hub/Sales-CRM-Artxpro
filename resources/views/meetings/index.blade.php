@extends('layouts.app')

@section('title', 'Meetings (Online & Physical)')
@section('header_title', 'Meetings — Online (Google Meet) & Physical')
@section('header_subtitle', 'All meetings include Sales Head · Track Google Meet links, locations, invitees & outcomes')

@section('content')
<div class="space-y-6">
    <!-- Mode Summary Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="crm-card p-4"><div class="text-xs font-bold uppercase" style="color: var(--text-muted);">Total Meetings</div><div class="font-display font-extrabold text-2xl mt-1">{{ $modeSummary['total'] }}</div></div>
        <div class="crm-card p-4 border-l-4 border-l-[#365CF5]"><div class="text-xs font-bold uppercase text-[#365CF5]">Online (Google Meet)</div><div class="font-display font-extrabold text-2xl mt-1">{{ $modeSummary['online'] }}</div></div>
        <div class="crm-card p-4 border-l-4 border-l-amber-500"><div class="text-xs font-bold uppercase text-amber-600">Physical (In-Person)</div><div class="font-display font-extrabold text-2xl mt-1">{{ $modeSummary['physical'] }}</div></div>
        <div class="crm-card p-4 border-l-4 border-l-emerald-500"><div class="text-xs font-bold uppercase text-emerald-600">Upcoming Confirmed</div><div class="font-display font-extrabold text-2xl mt-1">{{ $modeSummary['upcoming'] }}</div></div>
    </div>

    <!-- Filter Bar -->
    <div class="crm-card p-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('meetings.index') }}" class="flex flex-wrap items-center gap-2.5 flex-1">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search company, location, client..." class="crm-input text-xs w-full sm:w-64">
            <select name="meeting_mode" class="crm-select text-xs w-auto">
                <option value="">All Modes</option>
                <option value="online" {{ request('meeting_mode') === 'online' ? 'selected' : '' }}>Online (Google Meet)</option>
                <option value="physical" {{ request('meeting_mode') === 'physical' ? 'selected' : '' }}>Physical</option>
            </select>
            <select name="status" class="crm-select text-xs w-auto">
                <option value="">All Statuses</option>
                <option value="confirmed" {{ request('status') === 'confirmed' ? 'selected' : '' }}>Confirmed</option>
                <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Completed</option>
                <option value="rescheduled" {{ request('status') === 'rescheduled' ? 'selected' : '' }}>Rescheduled</option>
                <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
            </select>
            <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Filter</button>
            <a href="{{ route('meetings.index') }}" class="btn-secondary text-xs py-2 px-3">Reset</a>
        </form>

        <a href="{{ route('meetings.create') }}" class="btn-primary text-xs py-2 px-4">
            <i data-lucide="calendar-plus" class="w-4 h-4"></i> Book Meeting
        </a>
    </div>

    <!-- Meetings Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Meeting &amp; Client</th>
                        <th>Mode &amp; Location / Link</th>
                        <th>Date &amp; Time (PKT)</th>
                        <th>Participants</th>
                        <th>Status / Outcome</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($meetings as $meeting)
                        <tr>
                            <td>
                                <a href="{{ route('meetings.show', $meeting->id) }}" class="font-bold text-sm hover:text-[#365CF5]" style="color: var(--text-primary);">
                                    {{ $meeting->title }}
                                </a>
                                <div class="text-xs" style="color: var(--text-muted);">
                                    {{ $meeting->lead?->business_name }} · {{ $meeting->lead?->client_name }}
                                </div>
                            </td>
                            <td>
                                @if($meeting->meeting_mode === 'physical')
                                    <span class="crm-badge badge-amber text-[10px]">Physical</span>
                                    <div class="text-xs mt-1 truncate max-w-[220px]" style="color: var(--text-primary);">{{ $meeting->location_address }}</div>
                                    @if($meeting->effective_maps_url)
                                        <a href="{{ $meeting->effective_maps_url }}" target="_blank" class="text-[11px] font-semibold text-[#365CF5] hover:underline">Open Google Maps ↗</a>
                                    @endif
                                @else
                                    <span class="crm-badge {{ $meeting->isLegacyZoom() ? 'badge-slate' : 'badge-blue' }} text-[10px]">
                                        {{ $meeting->isLegacyZoom() ? 'Zoom (Historical)' : 'Google Meet' }}
                                    </span>
                                    @if($meeting->effective_join_url && $meeting->status === 'confirmed')
                                        <div class="mt-1 flex items-center gap-2">
                                            <a href="{{ route('meetings.join', $meeting->id) }}" target="_blank" rel="noopener" class="text-[11px] font-semibold text-emerald-600 hover:underline">
                                                {{ $meeting->isLegacyZoom() ? 'Join Zoom ↗' : 'Join Google Meet ↗' }}
                                            </a>
                                            <button type="button" onclick="navigator.clipboard.writeText(@js($meeting->effective_join_url)); this.textContent='Copied!'; setTimeout(()=>this.textContent='Copy',1500);" class="text-[10px] font-semibold text-[#365CF5] hover:underline cursor-pointer">Copy</button>
                                        </div>
                                    @elseif($meeting->status === 'confirmed')
                                        <div class="text-[11px] mt-1" style="color: var(--text-muted);">Meet link pending</div>
                                    @endif
                                @endif
                            </td>
                            <td class="text-xs font-semibold">
                                {{ $meeting->scheduled_start_utc?->copy()->timezone('Asia/Karachi')->format('D, M d, Y') }}
                                <div class="text-[11px]" style="color: var(--text-muted);">
                                    {{ $meeting->scheduled_start_utc?->copy()->timezone('Asia/Karachi')->format('h:i A') }} PKT ({{ $meeting->duration_minutes }}m)
                                </div>
                            </td>
                            <td class="text-xs">
                                <div><strong>Head:</strong> {{ $meeting->salesHead?->name ?? 'N/A' }}</div>
                                <div style="color: var(--text-muted);"><strong>Sales:</strong> {{ $meeting->salesPerson?->name ?? $meeting->closer?->name ?? '—' }}</div>
                                @if($meeting->invitees->isNotEmpty())
                                    <div class="text-[10px] text-[#365CF5] font-semibold">+ {{ $meeting->invitees->count() }} Invited Member(s)</div>
                                @endif
                            </td>
                            <td>
                                <span class="crm-badge {{ $meeting->status === 'confirmed' ? 'badge-blue' : ($meeting->status === 'completed' ? 'badge-emerald' : 'badge-rose') }} text-[10px]">
                                    {{ ucfirst($meeting->status) }}
                                </span>
                                @if($meeting->outcome)
                                    <div class="text-[11px] mt-1 font-semibold" style="color: var(--text-secondary);">
                                        {{ ucwords(str_replace('_', ' ', $meeting->outcome->outcome)) }}
                                    </div>
                                @endif
                            </td>
                            <td class="text-right">
                                <a href="{{ route('meetings.show', $meeting->id) }}" class="btn-secondary text-xs py-1.5 px-3">Manage</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-10 text-sm" style="color: var(--text-muted);">No meetings found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($meetings->hasPages())
            <div class="p-4 border-t crm-border">{{ $meetings->links() }}</div>
        @endif
    </div>
</div>
@endsection
