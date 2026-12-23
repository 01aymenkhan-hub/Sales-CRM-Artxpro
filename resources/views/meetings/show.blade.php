@extends('layouts.app')

@section('title', $meeting->title)
@section('header_title', $meeting->title)
@section('header_subtitle', ($meeting->lead?->business_name ?? 'Meeting') . ' · ' . ($meeting->meeting_mode === 'physical' ? 'Physical In-Person Meeting' : 'Online Zoom Meeting'))

@section('content')
<div class="space-y-6">
    <!-- Top Meeting Summary Banner -->
    <div class="crm-card p-5 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2 mb-2">
                <span class="crm-badge {{ $meeting->meeting_mode === 'physical' ? 'badge-amber' : 'badge-blue' }}">
                    {{ $meeting->meeting_mode === 'physical' ? 'Physical Meeting' : 'Online Meeting (Zoom)' }}
                </span>
                <span class="crm-badge {{ $meeting->status === 'confirmed' ? 'badge-emerald' : ($meeting->status === 'cancelled' ? 'badge-rose' : 'badge-slate') }}">
                    {{ ucfirst($meeting->status) }}
                </span>
            </div>
            <h2 class="font-display font-extrabold text-xl" style="color: var(--text-primary);">{{ $meeting->title }}</h2>
            <p class="text-xs mt-1" style="color: var(--text-muted);">
                {{ $meeting->scheduled_start_utc?->copy()->timezone('Asia/Karachi')->format('l, M d, Y · h:i A') }} – {{ $meeting->scheduled_end_utc?->copy()->timezone('Asia/Karachi')->format('h:i A') }} PKT ({{ $meeting->duration_minutes }} min)
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($meeting->meeting_mode === 'physical' && $meeting->effective_maps_url)
                <a href="{{ $meeting->effective_maps_url }}" target="_blank" rel="noopener" class="btn-primary text-xs py-2 px-4">
                    <i data-lucide="map-pin" class="w-4 h-4"></i> Open Google Maps Directions
                </a>
            @elseif($canJoinMeeting && $hasZoomLink && $meeting->status === 'confirmed')
                <a href="{{ route('meetings.join', $meeting->id) }}" target="_blank" class="btn-primary text-xs py-2 px-4">
                    <i data-lucide="video" class="w-4 h-4"></i> Join Zoom Meeting
                </a>
            @endif
            @if($meeting->status === 'confirmed')
                <a href="{{ route('rescheduling.create', $meeting->id) }}" class="btn-secondary text-xs py-2 px-3">Reschedule</a>
            @endif
            @if($meeting->lead)
                <a href="{{ route('deals.create', ['lead_id' => $meeting->lead_id]) }}" class="btn-success text-xs py-2 px-3.5">Submit Deal</a>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left: Details, Location/Zoom, Participants & Invitees -->
        <div class="lg:col-span-5 space-y-5">
            @if($meeting->meeting_mode === 'physical')
                <div class="crm-card p-5 border-l-4 border-l-amber-500">
                    <h3 class="font-display font-bold text-sm mb-2 flex items-center gap-1.5" style="color: var(--text-primary);">
                        <i data-lucide="map-pinned" class="w-4 h-4 text-amber-500"></i> Physical Venue Details
                    </h3>
                    <p class="text-sm font-semibold" style="color: var(--text-primary);">{{ $meeting->location_address }}</p>
                    @if($meeting->location_details)
                        <p class="text-xs mt-1" style="color: var(--text-secondary);"><strong>Floor / Department:</strong> {{ $meeting->location_details }}</p>
                    @endif
                    @if($meeting->effective_maps_url)
                        <a href="{{ $meeting->effective_maps_url }}" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-[#365CF5] hover:underline mt-2">
                            Launch Google Maps ↗
                        </a>
                    @endif
                </div>
            @endif

            <div class="crm-card p-5 space-y-3 text-xs">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Participants &amp; Invited Members</h3>
                <div class="space-y-2">
                    <div class="flex justify-between py-1.5 border-b crm-border">
                        <span style="color: var(--text-muted);">Sales Head (Mandatory)</span>
                        <span class="font-bold">{{ $meeting->salesHead?->name ?? 'N/A' }}</span>
                    </div>
                    <div class="flex justify-between py-1.5 border-b crm-border">
                        <span style="color: var(--text-muted);">Sales Person</span>
                        <span class="font-bold">{{ $meeting->salesPerson?->name ?? $meeting->closer?->name ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between py-1.5 border-b crm-border">
                        <span style="color: var(--text-muted);">Client Contact</span>
                        <a href="{{ route('leads.show', $meeting->lead_id) }}" class="font-bold text-[#365CF5] hover:underline">
                            {{ $meeting->lead?->business_name }} ({{ $meeting->lead?->client_name }})
                        </a>
                    </div>
                </div>

                @if($meeting->invitees->isNotEmpty())
                    <div class="pt-2">
                        <div class="text-[11px] font-bold uppercase tracking-wider mb-2" style="color: var(--text-muted);">Invited Members (Email Sent)</div>
                        <div class="space-y-1.5">
                            @foreach($meeting->invitees as $inv)
                                <div class="p-2 rounded-lg border crm-border flex items-center justify-between gap-2">
                                    <div>
                                        <span class="font-semibold" style="color: var(--text-primary);">{{ $inv->name ?: $inv->email }}</span>
                                        <span class="text-[10px] ml-1 crm-badge badge-slate">{{ $inv->role_label ?: 'Team' }}</span>
                                        <div class="text-[10px]" style="color: var(--text-muted);">{{ $inv->email }}</div>
                                    </div>
                                    @if($inv->invite_sent_at)
                                        <span class="text-[10px] font-bold text-emerald-600">✓ Sent</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <div class="crm-card p-5 text-xs space-y-2">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Meeting Agenda</h3>
                <p class="whitespace-pre-line text-sm" style="color: var(--text-secondary);">{{ $meeting->agenda }}</p>
                @if($meeting->notes)
                    <div class="pt-2 border-t crm-border">
                        <span class="font-bold" style="color: var(--text-muted);">Internal Notes:</span>
                        <p class="mt-1 whitespace-pre-line">{{ $meeting->notes }}</p>
                    </div>
                @endif
            </div>

            @if($meeting->status === 'confirmed')
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm text-rose-600 mb-2">Cancel Meeting</h3>
                <form method="POST" action="{{ route('meetings.cancel', $meeting->id) }}" class="space-y-2.5">
                    @csrf
                    <input type="text" name="cancellation_reason" required placeholder="Reason for cancelling..." class="crm-input text-xs">
                    <button type="submit" class="btn-danger text-xs py-2 px-4 cursor-pointer">Cancel Meeting</button>
                </form>
            </div>
            @endif
        </div>

        <!-- Right: Record Attendance & Meeting Outcome (Accessible to BOTH Sales Person & Sales Head) -->
        <div class="lg:col-span-7">
            <div class="crm-card p-6">
                <h3 class="font-display font-bold text-base mb-1" style="color: var(--text-primary);">Meeting Attendance &amp; Outcome</h3>
                <p class="text-xs mb-4" style="color: var(--text-muted);">Log attendance and next action after the meeting concludes.</p>

                <form method="POST" action="{{ route('meetings.outcome', $meeting->id) }}" class="space-y-4">
                    @csrf

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="crm-label">Attendance Status *</label>
                            <select name="attendance_status" required class="crm-select text-xs">
                                @foreach(['meeting_held' => 'Meeting Held', 'client_no_show' => 'Client No-Show', 'closer_did_not_join' => 'Sales Person Absent', 'sales_head_did_not_join' => 'Sales Head Absent', 'rescheduled' => 'Rescheduled', 'cancelled' => 'Cancelled'] as $val => $lbl)
                                    <option value="{{ $val }}" {{ ($meeting->attendance?->overall_status ?? 'meeting_held') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="crm-label">Meeting Outcome *</label>
                            <select name="outcome" required class="crm-select text-xs">
                                @foreach(['interested' => 'Interested', 'proposal_requested' => 'Proposal Requested', 'demo_requested' => 'Demo Requested', 'follow_up_required' => 'Follow-up Required', 'negotiation' => 'Negotiation', 'deal_won' => 'Ready to Submit Deal', 'not_interested' => 'Not Interested (2-mo hold)', 'deal_lost' => 'Deal Lost', 'client_no_show' => 'Client No-Show', 'client_requested_reschedule' => 'Client Requested Reschedule'] as $val => $lbl)
                                    <option value="{{ $val }}" {{ ($meeting->outcome?->outcome ?? 'interested') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-4 py-1">
                        <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
                            <input type="checkbox" name="sales_head_attended" value="1" {{ ($meeting->attendance?->sales_head_attended ?? true) ? 'checked' : '' }} class="rounded text-[#365CF5]">
                            Sales Head Attended
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
                            <input type="checkbox" name="closer_attended" value="1" {{ ($meeting->attendance?->closer_attended ?? true) ? 'checked' : '' }} class="rounded text-[#365CF5]">
                            Sales Person Attended
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
                            <input type="checkbox" name="client_attended" value="1" {{ ($meeting->attendance?->client_attended ?? true) ? 'checked' : '' }} class="rounded text-[#365CF5]">
                            Client Attended
                        </label>
                    </div>

                    <div>
                        <label class="crm-label">Outcome Summary &amp; Discussion Notes *</label>
                        <textarea name="outcome_notes" rows="3" required placeholder="What was agreed? Pricing discussed? Proposal scope?" class="crm-input text-xs">{{ old('outcome_notes', $meeting->outcome?->outcome_notes) }}</textarea>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="crm-label">Next Action</label>
                            <input type="text" name="next_action" value="{{ old('next_action', $meeting->outcome?->next_action) }}" placeholder="Send proposal PDF by tomorrow" class="crm-input text-xs">
                        </div>
                        <div>
                            <label class="crm-label">Next Follow-up Date/Time</label>
                            <input type="datetime-local" name="next_follow_up_at" value="{{ old('next_follow_up_at', $meeting->outcome?->next_follow_up_at?->format('Y-m-d\TH:i')) }}" class="crm-input text-xs">
                        </div>
                    </div>

                    <button type="submit" class="btn-primary text-xs py-2.5 px-6 cursor-pointer">
                        <i data-lucide="check-circle" class="w-4 h-4"></i> Save Meeting Outcome
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
