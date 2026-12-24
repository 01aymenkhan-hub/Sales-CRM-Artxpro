@extends('layouts.app')

@section('title', $meeting->title)
@section('header_title', $meeting->title)
@section('header_subtitle', ($meeting->lead?->business_name ?? 'Meeting') . ' · ' . ($meeting->isPhysical() ? 'Physical In-Person Meeting' : ($meeting->isLegacyZoom() ? 'Historical Zoom Meeting' : 'Online Google Meet')))

@section('content')
<div class="space-y-6">
    <!-- Top Meeting Summary Banner -->
    <div class="crm-card p-5 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2 mb-2">
                @if($meeting->isPhysical())
                    <span class="crm-badge badge-amber">Physical Meeting</span>
                @elseif($meeting->isLegacyZoom())
                    <span class="crm-badge badge-slate">Zoom (Historical Record)</span>
                @else
                    <span class="crm-badge badge-blue">Online Meeting (Google Meet)</span>
                @endif

                <span class="crm-badge {{ $meeting->status === 'confirmed' ? 'badge-emerald' : ($meeting->status === 'cancelled' ? 'badge-rose' : 'badge-slate') }}">
                    {{ ucfirst($meeting->status) }}
                </span>

                @if($meeting->google_sync_status === 'synced')
                    <span class="crm-badge badge-emerald">Calendar Synced</span>
                @elseif($meeting->google_sync_status === 'failed')
                    <span class="crm-badge badge-rose">Calendar Sync Failed</span>
                @endif
            </div>
            <h2 class="font-display font-extrabold text-xl" style="color: var(--text-primary);">{{ $meeting->title }}</h2>
            <p class="text-xs mt-1" style="color: var(--text-muted);">
                {{ $meeting->scheduled_start_utc?->copy()->timezone('Asia/Karachi')->format('l, M d, Y · h:i A') }} – {{ $meeting->scheduled_end_utc?->copy()->timezone('Asia/Karachi')->format('h:i A') }} PKT ({{ $meeting->duration_minutes }} min)
                @if($meeting->client_timezone && $meeting->client_timezone !== 'Asia/Karachi')
                    · Client TZ: {{ $meeting->getLocalStart($meeting->client_timezone)->format('M d, h:i A T') }}
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($meeting->isPhysical() && $meeting->effective_maps_url)
                <a href="{{ $meeting->effective_maps_url }}" target="_blank" rel="noopener" class="btn-primary text-xs py-2 px-4">
                    <i data-lucide="map-pin" class="w-4 h-4"></i> Open Google Maps Directions
                </a>
            @elseif($canJoinMeeting && $hasJoinLink && $meeting->status === 'confirmed')
                <a href="{{ route('meetings.join', $meeting->id) }}" target="_blank" rel="noopener" class="btn-primary text-xs py-2 px-4">
                    <i data-lucide="video" class="w-4 h-4"></i> {{ $meeting->isLegacyZoom() ? 'Join Historical Zoom' : 'Join Google Meet' }}
                </a>
                <button type="button" onclick="copyMeetingLink(@js($meeting->effective_join_url), this)" class="btn-secondary text-xs py-2 px-3 cursor-pointer">
                    <i data-lucide="copy" class="w-3.5 h-3.5"></i> <span>Copy Link</span>
                </button>
            @endif
            @if($meeting->status === 'confirmed')
                <a href="{{ route('rescheduling.create', $meeting->id) }}" class="btn-secondary text-xs py-2 px-3">Reschedule</a>
            @endif
            @if($meeting->lead)
                <a href="{{ route('meetings.followup.create', $meeting->lead_id) }}" class="btn-secondary text-xs py-2 px-3">Book Follow-up</a>
                <a href="{{ route('deals.create', ['lead_id' => $meeting->lead_id]) }}" class="btn-success text-xs py-2 px-3.5">Submit Deal</a>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left: Conference / Location Details, Participants, Invitees & Agenda -->
        <div class="lg:col-span-5 space-y-5">
            @if($meeting->isPhysical())
                <div class="crm-card p-5 border-l-4 border-l-amber-500">
                    <h3 class="font-display font-bold text-sm mb-2 flex items-center gap-1.5" style="color: var(--text-primary);">
                        <i data-lucide="map-pinned" class="w-4 h-4 text-amber-500"></i> Physical Venue Details
                    </h3>
                    <p class="text-sm font-semibold" style="color: var(--text-primary);">{{ $meeting->location_address }}</p>
                    @if($meeting->location_details)
                        <p class="text-xs mt-1" style="color: var(--text-secondary);"><strong>Floor / Department:</strong> {{ $meeting->location_details }}</p>
                    @endif
                    @if($meeting->effective_maps_url)
                        <a href="{{ $meeting->effective_maps_url }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-bold text-[#365CF5] hover:underline mt-2">
                            Launch Google Maps ↗
                        </a>
                    @endif
                </div>
            @elseif($meeting->isLegacyZoom())
                <!-- Preserved Historical Zoom Record -->
                <div class="crm-card p-5 border-l-4 border-l-slate-400 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="font-display font-bold text-sm flex items-center gap-1.5" style="color: var(--text-primary);">
                            <i data-lucide="archive" class="w-4 h-4 text-slate-500"></i> Historical Zoom Link (Preserved)
                        </h3>
                        <span class="crm-badge badge-slate text-[10px]">Legacy Zoom</span>
                    </div>
                    <p class="text-xs" style="color: var(--text-muted);">
                        This meeting was originally created on Zoom before migrating to Google Meet. The historical record and link are preserved intact.
                    </p>
                    @if($meeting->zoom_join_url)
                        <div class="p-2.5 rounded-xl bg-slate-100 dark:bg-slate-900 text-xs font-mono break-all" style="color: var(--text-secondary);">
                            {{ $meeting->zoom_join_url }}
                        </div>
                        <div class="flex flex-wrap gap-2 pt-1">
                            @if($canJoinMeeting)
                                <a href="{{ route('meetings.join', $meeting->id) }}" target="_blank" rel="noopener" class="btn-secondary text-xs py-1.5 px-3">Open Link ↗</a>
                            @endif
                            <button type="button" onclick="copyMeetingLink(@js($meeting->zoom_join_url), this)" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">
                                <i data-lucide="copy" class="w-3.5 h-3.5"></i> <span>Copy Link</span>
                            </button>
                        </div>
                    @endif
                </div>
            @else
                <!-- Google Meet & Calendar Conference Card -->
                <div class="crm-card p-5 border-l-4 border-l-[#365CF5] space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="font-display font-bold text-sm flex items-center gap-1.5" style="color: var(--text-primary);">
                            <i data-lucide="video" class="w-4 h-4 text-[#365CF5]"></i> Google Meet &amp; Calendar Conference
                        </h3>
                        <span class="crm-badge {{ $meeting->google_meet_status === 'created' ? 'badge-emerald' : ($meeting->google_meet_status === 'failed' ? 'badge-rose' : 'badge-amber') }} text-[10px]">
                            {{ ucfirst(str_replace('_', ' ', $meeting->google_meet_status ?: 'pending')) }}
                        </span>
                    </div>

                    @if($meeting->google_meet_url)
                        <div class="p-3 rounded-xl bg-blue-500/10 border border-blue-500/25 space-y-2">
                            <div class="text-xs font-mono font-semibold break-all text-[#365CF5] dark:text-blue-300">
                                {{ $meeting->google_meet_url }}
                            </div>
                            @if($meeting->google_meet_code)
                                <div class="text-[11px]" style="color: var(--text-muted);">
                                    Meeting Code: <strong style="color: var(--text-primary);">{{ $meeting->google_meet_code }}</strong>
                                </div>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if($canJoinMeeting && $meeting->status === 'confirmed')
                                <a href="{{ route('meetings.join', $meeting->id) }}" target="_blank" rel="noopener" class="btn-primary text-xs py-1.5 px-3.5">
                                    <i data-lucide="video" class="w-3.5 h-3.5"></i> Join Google Meet
                                </a>
                            @endif
                            <button type="button" onclick="copyMeetingLink(@js($meeting->google_meet_url), this)" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">
                                <i data-lucide="copy" class="w-3.5 h-3.5"></i> <span>Copy Meet Link</span>
                            </button>
                            @if($meeting->google_calendar_html_link)
                                <a href="{{ $meeting->google_calendar_html_link }}" target="_blank" rel="noopener" class="btn-secondary text-xs py-1.5 px-3">
                                    <i data-lucide="calendar" class="w-3.5 h-3.5"></i> Google Calendar ↗
                                </a>
                            @endif
                        </div>
                    @else
                        <div class="p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-xs text-amber-800 dark:text-amber-200 space-y-1">
                            <div class="font-bold">Google Meet link not provisioned yet.</div>
                            @if($meeting->google_meet_error || $meeting->google_sync_error)
                                <div>{{ $meeting->google_meet_error ?: $meeting->google_sync_error }}</div>
                            @else
                                <div>Connect the organizer's Google Account in Integrations and retry sync to generate the Google Meet conference link.</div>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <form method="POST" action="{{ route('meetings.sync_meet', $meeting->id) }}">
                                @csrf
                                <button type="submit" class="btn-primary text-xs py-1.5 px-3.5 cursor-pointer">
                                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Retry Google Meet Sync
                                </button>
                            </form>
                            <a href="{{ route('integrations.index') }}" class="btn-secondary text-xs py-1.5 px-3">Google Settings</a>
                        </div>
                    @endif
                </div>
            @endif

            <!-- CRM Participants & External Invitees -->
            <div class="crm-card p-5 space-y-3 text-xs">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Participants &amp; Invited Members</h3>
                <div class="space-y-2">
                    <div class="flex justify-between py-1.5 border-b crm-border">
                        <span style="color: var(--text-muted);">Meeting Organizer</span>
                        <span class="font-bold">{{ ($meeting->organizer ?? $meeting->salesPerson ?? $meeting->salesHead)?->name ?? 'N/A' }}</span>
                    </div>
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

                @php
                    $isLogMailer = config('mail.default') === 'log';
                    $calendarSynced = $meeting->google_sync_status === 'synced';
                @endphp

                <div class="pt-3 border-t crm-border space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">
                            Invited Members ({{ $meeting->invitees->count() }})
                        </div>
                        @if($meeting->status !== 'cancelled')
                            <button type="button" onclick="document.getElementById('inline-add-invitee-form').classList.toggle('hidden')" class="text-[11px] font-bold text-[#365CF5] hover:underline cursor-pointer">
                                + Invite Member
                            </button>
                        @endif
                    </div>

                    @if($meeting->invitees->isNotEmpty())
                        <div class="space-y-1.5">
                            @foreach($meeting->invitees as $inv)
                                <div class="p-2.5 rounded-lg border crm-border flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1">
                                            <span class="font-semibold truncate" style="color: var(--text-primary);">{{ $inv->name ?: $inv->email }}</span>
                                            <span class="text-[10px] crm-badge badge-slate">{{ $inv->role_label ?: 'Team Member' }}</span>
                                        </div>
                                        <div class="text-[10px] truncate mt-0.5" style="color: var(--text-muted);">{{ $inv->email }}</div>
                                    </div>
                                    <div class="flex items-center gap-2 flex-shrink-0">
                                        @if($inv->notified_at)
                                            <span class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">✓ Email Sent</span>
                                        @elseif($calendarSynced)
                                            <span class="text-[10px] font-bold text-[#365CF5]">✓ Calendar Invite</span>
                                        @else
                                            <span class="text-[10px] font-semibold text-amber-600">Saved</span>
                                        @endif

                                        @if($meeting->status !== 'cancelled')
                                            <form method="POST" action="{{ route('meetings.invitees.destroy', [$meeting->id, $inv->id]) }}" onsubmit="return confirm('Remove this invited member?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-rose-500 hover:text-rose-700 text-xs font-bold px-1 cursor-pointer" title="Remove">✕</button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-[11px]" style="color: var(--text-muted);">No additional members invited yet. Click <strong>+ Invite Member</strong> to add a Developer, Marketing, or Designer.</p>
                    @endif

                    @if($meeting->status !== 'cancelled')
                        <form id="inline-add-invitee-form" method="POST" action="{{ route('meetings.invitees.store', $meeting->id) }}" class="{{ $errors->has('invitee_email') ? '' : 'hidden' }} p-3 rounded-xl crm-subtle border crm-border space-y-2">
                            @csrf
                            <input type="email" name="invitee_email" value="{{ old('invitee_email') }}" required placeholder="member@artxpro.com" class="crm-input text-xs">
                            <div class="grid grid-cols-2 gap-2">
                                <input type="text" name="invitee_name" value="{{ old('invitee_name') }}" placeholder="Name (Optional)" class="crm-input text-xs">
                                <input type="text" name="invitee_role" value="{{ old('invitee_role') }}" placeholder="Role (Developer / Mkt)" class="crm-input text-xs">
                            </div>
                            <button type="submit" class="btn-primary text-xs py-1.5 px-3.5 w-full cursor-pointer">Send Meeting Invite</button>
                        </form>
                    @endif

                    @if($isLogMailer && $meeting->invitees->isNotEmpty())
                        <div class="p-2 rounded-lg bg-amber-500/10 border border-amber-500/25 text-[10.5px] text-amber-800 dark:text-amber-200">
                            {{ $calendarSynced ? 'Google Calendar invitation sent automatically via Google. Configure SMTP (MAIL_MAILER=smtp) in server environment to also send custom CRM HTML emails.' : 'Custom CRM email delivery requires SMTP (MAIL_MAILER=smtp) in server environment variables.' }}
                        </div>
                    @endif
                </div>
            </div>

            <!-- Agenda & Notes -->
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

            @if($meeting->reschedulingRequests->isNotEmpty())
                <div class="crm-card p-5 text-xs space-y-2.5">
                    <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Meeting History &amp; Rescheduling</h3>
                    @foreach($meeting->reschedulingRequests as $req)
                        <a href="{{ route('rescheduling.show', $req->id) }}" class="block p-2.5 rounded-xl border crm-border hover:border-[#365CF5]/50">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold">{{ $req->requestedBy?->name ?? 'User' }}</span>
                                <span class="crm-badge badge-slate text-[10px]">{{ ucwords(str_replace('_', ' ', $req->status)) }}</span>
                            </div>
                            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">
                                Requested: {{ $req->requested_start_utc?->copy()->timezone('Asia/Karachi')->format('M d, Y h:i A') }} PKT
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif

            @if($meeting->status === 'confirmed')
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm text-rose-600 mb-2">Cancel Meeting</h3>
                <p class="text-[11px] mb-2.5" style="color: var(--text-muted);">Cancelling removes the synced Google Calendar event and notifies attendees.</p>
                <form method="POST" action="{{ route('meetings.cancel', $meeting->id) }}" class="space-y-2.5">
                    @csrf
                    <input type="text" name="cancellation_reason" required placeholder="Reason for cancelling..." class="crm-input text-xs">
                    <button type="submit" class="btn-danger text-xs py-2 px-4 cursor-pointer">Cancel Meeting</button>
                </form>
            </div>
            @endif
        </div>

        <!-- Right: Verified Google Meet Session & Participants + Future-Ready Recording/Transcription + Attendance & Outcome -->
        <div class="lg:col-span-7 space-y-5">
            @if($meeting->isGoogleMeet())
                <!-- Verified Google Meet Session & Participant Activity -->
                <div class="crm-card p-5 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="font-display font-bold text-base flex items-center gap-2" style="color: var(--text-primary);">
                                <i data-lucide="users-round" class="w-4 h-4 text-[#365CF5]"></i> Google Meet Session &amp; Participants
                            </h3>
                            <p class="text-xs" style="color: var(--text-muted);">Verified session timing and participant join/leave data retrieved via Google Meet API.</p>
                        </div>
                        @if($meeting->google_meet_url)
                            <form method="POST" action="{{ route('meetings.sync_meet', $meeting->id) }}">
                                @csrf
                                <button type="submit" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">
                                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Sync Meet Data
                                </button>
                            </form>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                        <div class="p-3 rounded-xl crm-subtle border crm-border">
                            <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Actual Duration</div>
                            <div class="font-display font-bold text-sm mt-0.5" style="color: var(--text-primary);">
                                {{ $meeting->actual_duration_minutes ? $meeting->actual_duration_minutes . ' min' : 'Not recorded yet' }}
                            </div>
                        </div>
                        <div class="p-3 rounded-xl crm-subtle border crm-border">
                            <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Actual Start / End</div>
                            <div class="font-semibold mt-0.5" style="color: var(--text-primary);">
                                @if($meeting->actual_started_at)
                                    {{ $meeting->actual_started_at->copy()->timezone('Asia/Karachi')->format('h:i A') }}
                                    –
                                    {{ $meeting->actual_ended_at ? $meeting->actual_ended_at->copy()->timezone('Asia/Karachi')->format('h:i A') : 'In Progress' }}
                                @else
                                    —
                                @endif
                            </div>
                        </div>
                        <div class="p-3 rounded-xl crm-subtle border crm-border">
                            <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Verified Participants</div>
                            <div class="font-display font-bold text-sm mt-0.5" style="color: var(--text-primary);">
                                {{ $meeting->participants->count() }}
                            </div>
                        </div>
                    </div>

                    @if($meeting->participants->isNotEmpty())
                        <div class="overflow-x-auto border crm-border rounded-xl">
                            <table class="crm-table text-xs">
                                <thead>
                                    <tr>
                                        <th>Participant</th>
                                        <th>Type</th>
                                        <th>Joined (PKT)</th>
                                        <th>Left (PKT)</th>
                                        <th class="text-right">Duration</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($meeting->participants as $p)
                                        <tr>
                                            <td class="font-semibold">{{ $p->display_name ?: ($p->email ?: 'Participant') }}</td>
                                            <td><span class="crm-badge badge-slate text-[10px]">{{ ucwords(str_replace('_', ' ', $p->participant_type)) }}</span></td>
                                            <td>{{ $p->joined_at ? $p->joined_at->copy()->timezone('Asia/Karachi')->format('h:i:s A') : '—' }}</td>
                                            <td>{{ $p->left_at ? $p->left_at->copy()->timezone('Asia/Karachi')->format('h:i:s A') : '—' }}</td>
                                            <td class="text-right font-semibold">{{ $p->formatted_duration }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="p-3 rounded-xl crm-subtle border crm-border text-xs" style="color: var(--text-muted);">
                            {{ $meeting->meet_metadata_note ?: 'No Google Meet participant records synced yet. Meetings are never marked attended solely because their scheduled end time has passed.' }}
                        </div>
                    @endif
                </div>

                <!-- Future-Ready Recording & Transcription Architecture Panel -->
                <div class="crm-card p-5 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="font-display font-bold text-base flex items-center gap-2" style="color: var(--text-primary);">
                                <i data-lucide="disc-2" class="w-4 h-4 text-purple-500"></i> Meeting Recordings &amp; Transcripts
                            </h3>
                            <p class="text-xs" style="color: var(--text-muted);">Future-ready architecture for Google Workspace playback, downloads &amp; speaker-identified transcripts</p>
                        </div>
                        <form method="POST" action="{{ route('meetings.recording_consent', $meeting->id) }}" class="flex items-center gap-2">
                            @csrf
                            <input type="hidden" name="recording_consent_required" value="{{ $artifactsVm['consent_required'] ? '0' : '1' }}">
                            <button type="submit" class="crm-badge {{ $artifactsVm['consent_required'] ? 'badge-emerald' : 'badge-slate' }} cursor-pointer text-[10px]" title="Toggle participant recording consent policy">
                                <i data-lucide="shield-check" class="w-3 h-3"></i>
                                Consent Policy: {{ $artifactsVm['consent_required'] ? 'Required' : 'Optional' }}
                            </button>
                        </form>
                    </div>

                    @if(!$artifactsVm['has_recordings'] && !$artifactsVm['has_transcripts'])
                        <div class="p-4 rounded-xl border border-dashed crm-border crm-subtle flex items-start gap-3">
                            <span class="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center flex-shrink-0">
                                <i data-lucide="lock" class="w-4 h-4"></i>
                            </span>
                            <div class="space-y-1 text-xs">
                                <div class="font-bold" style="color: var(--text-primary);">
                                    {{ $artifactsVm['unsupported_message'] }}
                                </div>
                                <p style="color: var(--text-muted);">
                                    Standard free Gmail accounts do not support native Google Meet cloud recording or transcription. When upgraded to an eligible Google Workspace plan, recordings (playback &amp; download) and timestamped speaker transcripts will appear here automatically.
                                </p>
                            </div>
                        </div>
                    @else
                        <!-- Future Workspace Recordings -->
                        @if($artifactsVm['has_recordings'])
                            <div class="space-y-2">
                                <div class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Recordings</div>
                                @foreach($artifactsVm['recordings'] as $rec)
                                    <div class="p-3 rounded-xl border crm-border flex flex-wrap items-center justify-between gap-2 text-xs">
                                        <div>
                                            <div class="font-bold" style="color: var(--text-primary);">{{ $rec->title ?: 'Meeting Recording' }}</div>
                                            <div style="color: var(--text-muted);">{{ $rec->started_at?->timezone('Asia/Karachi')->format('M d, Y h:i A') }} PKT</div>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            @if($rec->playback_url)
                                                <a href="{{ $rec->playback_url }}" target="_blank" rel="noopener" class="btn-primary text-xs py-1.5 px-3">Play Recording</a>
                                            @endif
                                            @if($rec->download_url)
                                                <a href="{{ $rec->download_url }}" target="_blank" rel="noopener" class="btn-secondary text-xs py-1.5 px-3">Download</a>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <!-- Future Workspace Speaker-Identified Timestamped Transcripts -->
                        @if($artifactsVm['has_transcripts'])
                            <div class="space-y-2">
                                <div class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Timestamped Transcripts</div>
                                @foreach($artifactsVm['transcripts'] as $tr)
                                    <div class="p-3 rounded-xl border crm-border space-y-2 text-xs">
                                        <div class="flex items-center justify-between">
                                            <span class="font-bold" style="color: var(--text-primary);">{{ $tr->title ?: 'Meeting Transcript' }}</span>
                                            @if($tr->download_url)
                                                <a href="{{ $tr->download_url }}" target="_blank" rel="noopener" class="text-[#365CF5] font-semibold hover:underline">Open Document ↗</a>
                                            @endif
                                        </div>
                                        @if(!empty($tr->entries_json))
                                            <div class="max-h-56 overflow-y-auto space-y-1.5 pt-1">
                                                @foreach($tr->entries_json as $entry)
                                                    <div class="p-2 rounded-lg crm-subtle">
                                                        <span class="font-bold text-[#365CF5]">{{ $entry['speaker'] ?? 'Speaker' }}</span>
                                                        @if(!empty($entry['start_time']))
                                                            <span class="text-[10px] ml-1" style="color: var(--text-muted);">{{ \Carbon\Carbon::parse($entry['start_time'])->timezone('Asia/Karachi')->format('h:i:s A') }}</span>
                                                        @endif
                                                        <div class="mt-0.5" style="color: var(--text-secondary);">{{ $entry['text'] ?? '' }}</div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endif
                </div>
            @endif

            <!-- Record Attendance & Meeting Outcome (Manual Verification — Never Auto-Completed on Time Passing) -->
            <div class="crm-card p-6">
                <h3 class="font-display font-bold text-base mb-1" style="color: var(--text-primary);">Meeting Attendance &amp; Outcome</h3>
                <p class="text-xs mb-4" style="color: var(--text-muted);">Verify actual attendance and log the outcome after the meeting concludes.</p>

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
                            <input type="checkbox" name="sales_head_attended" value="1" {{ ($meeting->attendance?->sales_head_attended ?? false) ? 'checked' : '' }} class="rounded text-[#365CF5]">
                            Sales Head Attended
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
                            <input type="checkbox" name="closer_attended" value="1" {{ ($meeting->attendance?->closer_attended ?? false) ? 'checked' : '' }} class="rounded text-[#365CF5]">
                            Sales Person Attended
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
                            <input type="checkbox" name="client_attended" value="1" {{ ($meeting->attendance?->client_attended ?? false) ? 'checked' : '' }} class="rounded text-[#365CF5]">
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

@push('scripts')
<script>
function copyMeetingLink(url, btn) {
    if (!url) return;
    navigator.clipboard.writeText(url).then(() => {
        const span = btn?.querySelector('span');
        if (span) {
            const orig = span.textContent;
            span.textContent = 'Copied!';
            setTimeout(() => { span.textContent = orig; }, 1800);
        }
    });
}
</script>
@endpush
