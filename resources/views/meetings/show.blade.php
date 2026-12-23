@extends('layouts.app')

@section('title', 'Meeting: ' . $meeting->lead->business_name)
@section('header_title', 'Consultation Details')
@section('header_subtitle', $meeting->title)

@section('content')
<div class="max-w-5xl mx-auto space-y-6 animate-fade-up">
    <!-- Meeting Overview Header Card -->
    <div class="crm-card p-4 sm:p-6">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h2 class="font-display font-extrabold text-xl sm:text-2xl">{{ $meeting->title }}</h2>
                    <span class="crm-badge {{ $meeting->status === 'confirmed' ? 'badge-emerald' : ($meeting->status === 'completed' ? 'badge-blue' : 'badge-rose') }}">
                        {{ ucfirst($meeting->status) }}
                    </span>
                    <span class="crm-badge {{ $meeting->qualification_badge_class }}">
                        @if($meeting->isDisqualificationPendingAdmin())
                            <i data-lucide="alert-triangle" class="w-3 h-3"></i>
                        @elseif($meeting->isQualified())
                            <i data-lucide="shield-check" class="w-3 h-3"></i>
                        @elseif($meeting->isPendingQualificationReview())
                            <i data-lucide="hourglass" class="w-3 h-3"></i>
                        @else
                            <i data-lucide="x-octagon" class="w-3 h-3"></i>
                        @endif
                        {{ $meeting->qualification_label }}
                    </span>
                </div>
                <div class="text-xs mt-1.5" style="color: var(--text-secondary);">
                    Prospect: <a href="{{ route('leads.show', $meeting->lead_id) }}" class="text-[#365CF5] font-bold hover:underline">{{ $meeting->lead->business_name }}</a>
                    · <span class="font-mono">{{ $meeting->lead->phone }}</span>
                    @if($meeting->lead->client_name) · {{ $meeting->lead->client_name }} @endif
                </div>
            </div>

            @php
                $canCancelMeeting = $meeting->status === 'confirmed' && (
                    auth()->user()->isAdmin()
                    || (auth()->user()->isBooker() && (int) $meeting->booked_by_id === (int) auth()->id())
                    || (auth()->user()->isCloser() && $meeting->closer_id !== null && (int) $meeting->closer_id === (int) auth()->id())
                );
            @endphp
            <div class="flex flex-wrap items-center gap-2">
                @if((auth()->user()->isBooker() || auth()->user()->isAdmin()) && $meeting->status === 'confirmed')
                    <a href="{{ route('rescheduling.create', $meeting->id) }}" class="btn-secondary text-xs py-2 border-amber-300 text-amber-700 dark:text-amber-300">
                        <i data-lucide="clock" class="w-4 h-4"></i> Request Reschedule
                    </a>
                @endif
                @if($canCancelMeeting)
                    <button type="button" onclick="document.getElementById('cancelMeetingBox')?.classList.toggle('hidden')" class="btn-danger text-xs py-2">
                        <i data-lucide="x-circle" class="w-4 h-4"></i> Cancel Meeting
                    </button>
                @endif
                @if(auth()->user()->isCloser() || auth()->user()->isAdmin())
                    <a href="{{ route('meetings.followup.create', $meeting->lead_id) }}" class="btn-purple text-xs py-2">
                        <i data-lucide="calendar-plus" class="w-4 h-4"></i> Schedule Follow-up
                    </a>
                @endif
            </div>
        </div>

        @if($canCancelMeeting)
            <div id="cancelMeetingBox" class="hidden mt-4 p-4 rounded-2xl bg-rose-50/80 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/60">
                <form method="POST" action="{{ route('meetings.cancel', $meeting->id) }}" class="space-y-3">
                    @csrf
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-display font-bold text-xs text-rose-700 dark:text-rose-300">Cancel Confirmed Meeting</span>
                        <span class="text-[11px]" style="color: var(--text-muted);">Lead stays locked in Book Meeting</span>
                    </div>
                    <textarea name="cancellation_reason" rows="2" required minlength="3" placeholder="Provide cancellation reason..." class="crm-input text-xs"></textarea>
                    <div class="flex justify-end gap-2">
                        <button type="button" onclick="document.getElementById('cancelMeetingBox')?.classList.add('hidden')" class="btn-secondary text-xs py-1.5">Close</button>
                        <button type="submit" class="btn-danger text-xs py-1.5">Confirm Cancellation</button>
                    </div>
                </form>
            </div>
        @endif

        @if($meeting->status === 'cancelled' && $meeting->cancellation_reason)
            <div class="mt-4 p-3.5 rounded-xl bg-rose-50/80 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/60 text-xs text-rose-800 dark:text-rose-200">
                <strong>Cancellation Reason:</strong> {{ $meeting->cancellation_reason }}
            </div>
        @endif

        <!-- Attribution & Attendees Strip -->
        <div class="grid grid-cols-1 min-[420px]:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6 pt-5 border-t crm-border text-xs">
            <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Booked By (Attribution)</span>
                <div class="font-display font-bold text-sm mt-1"><x-user-name :user="$meeting->bookedBy" role="booker" size="xs" fallback="System" /></div>
                <span class="text-[10px]" style="color: var(--text-muted);">Booking creator · Not attendee</span>
            </div>
            @if($meeting->assigned_to_sales_head || !$meeting->closer)
                <div class="p-3.5 rounded-xl bg-amber-50/60 dark:bg-amber-950/25 border border-amber-300/70 dark:border-amber-800/60 min-[420px]:col-span-2">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-300 block">Assigned To Sales Head (Fallback)</span>
                    <div class="font-display font-bold text-sm mt-1"><x-user-name :user="$meeting->salesHead" role="admin" size="xs" fallback="Sales Head" /></div>
                    <span class="text-[10px]" style="color: var(--text-muted);">Sole internal attendee — no Closer was available for this slot</span>
                </div>
            @else
                <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                    <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Assigned Closer (Attendee)</span>
                    <div class="font-display font-bold text-sm mt-1"><x-user-name :user="$meeting->closer" role="closer" size="xs" /></div>
                    <span class="text-[10px]" style="color: var(--text-muted);">Leads consultation</span>
                </div>
                <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                    <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Sales Head (Attendee)</span>
                    <div class="font-display font-bold text-sm mt-1"><x-user-name :user="$meeting->salesHead" role="admin" size="xs" fallback="Sales Head" /></div>
                    <span class="text-[10px]" style="color: var(--text-muted);">Joint attendee</span>
                </div>
            @endif
            <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Duration &amp; Category</span>
                <div class="font-display font-bold text-sm mt-1">{{ $meeting->duration_minutes }} Minutes</div>
                <span class="text-[10px]" style="color: var(--text-muted);">{{ $meeting->is_first_meeting ? 'First Consultation' : 'Follow-up Meeting' }}</span>
            </div>
        </div>

        <!-- Multi-Timezone Display (Personalized Viewer Timezone + Client / Closer / Sales Head) -->
        @php
            $viewerTz = auth()->user()->timezone ?: 'UTC';
            $viewerTzLabel = \App\Support\TimezoneHelper::friendlyName($viewerTz);
            $clientTz = $meeting->client_timezone ?: 'UTC';
            $closerTz = $meeting->closer_timezone ?: ($meeting->closer?->timezone ?: 'UTC');
            $headTz = $meeting->salesHead?->timezone ?: 'UTC';
        @endphp
        <div class="mt-4 p-4 rounded-2xl bg-[#365CF5]/[0.07] dark:bg-[#365CF5]/15 border border-[#365CF5]/30 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-[#365CF5] text-white flex items-center justify-center flex-shrink-0 shadow-xs">
                    <i data-lucide="clock" class="w-4 h-4"></i>
                </span>
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-wider text-[#365CF5] dark:text-blue-300 block">
                        Your Local Time ({{ $viewerTzLabel }})
                    </span>
                    <div class="font-display font-extrabold text-sm mt-0.5">
                        {{ \App\Support\TimezoneHelper::formatRange($meeting->scheduled_start_utc, $meeting->scheduled_end_utc, $viewerTz, true) }}
                    </div>
                </div>
            </div>
            <span class="crm-badge badge-blue self-start sm:self-center">Personalized to Your Profile TZ</span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-3 p-4 rounded-2xl crm-subtle border crm-border text-xs">
            <div>
                <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Client Timezone ({{ \App\Support\TimezoneHelper::friendlyName($clientTz) }})</span>
                <div class="font-display font-bold text-sm mt-1">
                    {{ \App\Support\TimezoneHelper::formatRange($meeting->scheduled_start_utc, $meeting->scheduled_end_utc, $clientTz) }}
                </div>
            </div>
            <div>
                <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Closer Timezone ({{ \App\Support\TimezoneHelper::friendlyName($closerTz) }})</span>
                <div class="font-display font-bold text-sm mt-1 text-purple-600 dark:text-purple-400">
                    {{ \App\Support\TimezoneHelper::formatRange($meeting->scheduled_start_utc, $meeting->scheduled_end_utc, $closerTz) }}
                </div>
            </div>
            <div>
                <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Sales Head Timezone ({{ \App\Support\TimezoneHelper::friendlyName($headTz) }})</span>
                <div class="font-display font-bold text-sm mt-1 text-[#365CF5]">
                    {{ \App\Support\TimezoneHelper::formatRange($meeting->scheduled_start_utc, $meeting->scheduled_end_utc, $headTz) }}
                </div>
            </div>
        </div>

        <!-- Zoom Integration Banner (Join Link strictly restricted to Assigned Closer & Authorized Sales Head) -->
        @php
            $canJoin = $canJoinMeeting ?? auth()->user()->canJoinMeeting($meeting);
            $zoomProvisioned = $hasZoomLink ?? !empty($meeting->zoom_join_url);
        @endphp
        <div class="mt-4 p-4 rounded-2xl border crm-border flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-3.5">
                <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-[#365CF5] to-[#2748D6] text-white flex items-center justify-center flex-shrink-0 shadow-md">
                    <i data-lucide="video" class="w-5 h-5"></i>
                </div>
                <div class="min-w-0">
                    <span class="font-display font-bold text-sm block">Zoom Video Conference</span>
                    @if($canJoin)
                        @if($meeting->zoom_join_url)
                            <a href="{{ route('meetings.join', $meeting->id) }}" target="_blank" rel="noopener" class="text-xs font-semibold text-[#365CF5] hover:underline break-all">{{ $meeting->zoom_join_url }}</a>
                        @else
                            <span class="text-xs text-amber-600 dark:text-amber-400 font-medium">Zoom API credentials pending — configure in Integrations to auto-provision links.</span>
                        @endif
                    @else
                        <span class="text-xs font-medium" style="color: var(--text-secondary);">
                            @if($zoomProvisioned)
                                Conference link provisioned for assigned Closer, Sales Head &amp; Client invitation.
                            @else
                                Scheduled for assigned Closer &amp; Sales Head attendance.
                            @endif
                        </span>
                        <span class="block text-[11px] mt-0.5" style="color: var(--text-muted);">
                            Meeting join access is restricted to the assigned Closer and authorized Sales Head.
                        </span>
                    @endif
                </div>
            </div>
            @if($canJoin && $meeting->zoom_join_url)
                <a href="{{ route('meetings.join', $meeting->id) }}" target="_blank" rel="noopener" class="btn-primary text-xs">
                    <i data-lucide="external-link" class="w-3.5 h-3.5"></i> Join Zoom Call
                </a>
            @elseif(!$canJoin)
                <span class="crm-badge badge-slate self-start sm:self-center">
                    <i data-lucide="lock" class="w-3 h-3"></i> Closer &amp; Sales Head Join Only
                </span>
            @endif
        </div>
    </div>

    <!-- Meeting Qualification Status & Urgent Disqualification Approval Workflow -->
    @php
        $viewer = auth()->user();
        $isAssignedCloserOrAdmin = $viewer->isAdmin() || ($viewer->isCloser() && $meeting->closer_id !== null && (int) $meeting->closer_id === (int) $viewer->id);
        $canQualifyDirectly = $isAssignedCloserOrAdmin
            && $meeting->status === 'confirmed'
            && $meeting->isPendingQualificationReview();
        $canRequestDisqualification = $isAssignedCloserOrAdmin
            && $meeting->status === 'confirmed'
            && in_array($meeting->qualification_status, [\App\Models\Meeting::QUALIFICATION_PENDING_REVIEW, \App\Models\Meeting::QUALIFICATION_QUALIFIED], true);
        $canAdminReviewDisqualification = $viewer->isAdmin() && $meeting->isDisqualificationPendingAdmin();
    @endphp

    <div class="crm-card p-6 {{ $meeting->isDisqualificationPendingAdmin() ? 'border-2 border-rose-400 dark:border-rose-700 bg-rose-50/40 dark:bg-rose-950/20' : ($meeting->isPendingQualificationReview() ? 'border-amber-300 dark:border-amber-800/70' : '') }}">
        <div class="flex flex-col md:flex-row md:items-start justify-between gap-4">
            <div class="flex items-start gap-3.5 min-w-0">
                @if($meeting->isDisqualificationPendingAdmin())
                    <div class="w-11 h-11 rounded-2xl bg-rose-600 text-white flex items-center justify-center flex-shrink-0 shadow-md shadow-rose-600/30 animate-pulse">
                        <i data-lucide="shield-alert" class="w-5 h-5"></i>
                    </div>
                @elseif($meeting->isQualified())
                    <div class="w-11 h-11 rounded-2xl bg-emerald-600 text-white flex items-center justify-center flex-shrink-0 shadow-md shadow-emerald-600/25">
                        <i data-lucide="shield-check" class="w-5 h-5"></i>
                    </div>
                @elseif($meeting->isDisqualified())
                    <div class="w-11 h-11 rounded-2xl bg-rose-500/15 text-rose-600 dark:text-rose-400 flex items-center justify-center flex-shrink-0">
                        <i data-lucide="x-octagon" class="w-5 h-5"></i>
                    </div>
                @else
                    <div class="w-11 h-11 rounded-2xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center flex-shrink-0">
                        <i data-lucide="clipboard-check" class="w-5 h-5"></i>
                    </div>
                @endif

                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="font-display font-bold text-base">
                            @if($meeting->isDisqualificationPendingAdmin())
                                URGENT: Disqualification Approval Required
                            @elseif($meeting->isQualified())
                                Meeting Qualified — Counted in Booker Targets &amp; Progress
                            @elseif($meeting->isDisqualified())
                                Meeting &amp; Lead Disqualified (Admin Approved)
                            @else
                                Pre-Meeting Qualification Review Required
                            @endif
                        </h3>
                        <span class="crm-badge {{ $meeting->qualification_badge_class }}">{{ $meeting->qualification_label }}</span>
                    </div>

                    <p class="text-xs mt-1 leading-relaxed" style="color: var(--text-secondary);">
                        @if($meeting->isPendingQualificationReview())
                            The assigned Closer must review the client details, Booker notes, and call context below. Once marked <strong>Qualified</strong>, this booking immediately counts toward <strong>{{ $meeting->bookedBy?->clean_name ?? 'the Booker' }}</strong>'s targets, progress, and leaderboard.
                        @elseif($meeting->isQualified())
                            Verified as Qualified
                            @if($meeting->qualificationReviewedByUser)
                                by <strong>{{ $meeting->qualificationReviewedByUser->clean_name }}</strong>
                            @endif
                            @if($meeting->qualification_reviewed_at)
                                on {{ $meeting->qualification_reviewed_at->copy()->setTimezone($viewerTz)->format('M d, Y g:i A T') }}
                            @endif
                            — this booking is actively counted in Booker targets, progress, and achievements.
                            @if($meeting->qualification_admin_decision === 'rejected' && $meeting->qualificationAdminByUser)
                                <span class="block mt-1 text-emerald-700 dark:text-emerald-300 font-medium">
                                    Admin {{ $meeting->qualificationAdminByUser->clean_name }} rejected the disqualification request and confirmed this meeting as Qualified.
                                </span>
                            @endif
                        @elseif($meeting->isDisqualificationPendingAdmin())
                            <strong>{{ $meeting->disqualificationRequestedByUser?->clean_name ?? 'Assigned Closer' }}</strong> flagged this meeting as not qualified
                            @if($meeting->disqualification_requested_at)
                                ({{ $meeting->disqualification_requested_at->diffForHumans() }})
                            @endif.
                            This booking is in <strong>URGENT Admin approval mode</strong> — the lead will <strong>not</strong> be disqualified until Admin approves, and it is paused from Booker targets until resolved.
                        @elseif($meeting->isDisqualified())
                            Admin <strong>{{ $meeting->qualificationAdminByUser?->clean_name ?? 'Sales Head' }}</strong> approved disqualification
                            @if($meeting->qualification_admin_at)
                                on {{ $meeting->qualification_admin_at->copy()->setTimezone($viewerTz)->format('M d, Y g:i A T') }}
                            @endif.
                            This booking does <strong>not</strong> count toward Booker targets, progress, or leaderboard, and the lead has been marked Disqualified.
                        @endif
                    </p>
                </div>
            </div>

            <!-- Closer Direct Actions -->
            @if($canQualifyDirectly || $canRequestDisqualification)
                <div class="flex flex-wrap items-center gap-2 flex-shrink-0">
                    @if($canQualifyDirectly)
                        <form method="POST" action="{{ route('meetings.qualify', $meeting->id) }}" class="inline">
                            @csrf
                            <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1.5 shadow-sm shadow-emerald-600/30 transition cursor-pointer">
                                <i data-lucide="check-circle-2" class="w-4 h-4"></i> Mark as Qualified
                            </button>
                        </form>
                    @endif
                    @if($canRequestDisqualification)
                        <button type="button"
                                onclick="document.getElementById('disqualifyRequestBox')?.classList.toggle('hidden')"
                                class="btn-danger text-xs py-2">
                            <i data-lucide="alert-octagon" class="w-4 h-4"></i> Request Disqualification
                        </button>
                    @endif
                </div>
            @endif
        </div>

        <!-- Disqualification Reason & Admin Notes Display -->
        @if($meeting->disqualification_reason)
            <div class="mt-4 p-4 rounded-xl bg-rose-50/90 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 text-xs space-y-2">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <span class="font-display font-bold text-rose-800 dark:text-rose-200 flex items-center gap-1.5">
                        <i data-lucide="message-square-warning" class="w-4 h-4"></i>
                        Closer Disqualification Reason ({{ $meeting->disqualificationRequestedByUser?->clean_name ?? 'Closer' }})
                    </span>
                    @if($meeting->disqualification_requested_at)
                        <span class="text-[11px] text-rose-700/80 dark:text-rose-300/80">
                            {{ $meeting->disqualification_requested_at->copy()->setTimezone($viewerTz)->format('M d, Y g:i A T') }}
                        </span>
                    @endif
                </div>
                <p class="text-rose-900 dark:text-rose-100 whitespace-pre-line leading-relaxed">{{ $meeting->disqualification_reason }}</p>
            </div>
        @endif

        @if($meeting->qualification_admin_notes)
            <div class="mt-3 p-3.5 rounded-xl crm-subtle border crm-border text-xs">
                <span class="font-display font-bold block mb-1" style="color: var(--text-primary);">
                    Admin Decision Notes ({{ $meeting->qualificationAdminByUser?->clean_name ?? 'Admin' }} · {{ ucfirst((string) $meeting->qualification_admin_decision) }})
                </span>
                <p class="whitespace-pre-line" style="color: var(--text-secondary);">{{ $meeting->qualification_admin_notes }}</p>
            </div>
        @endif

        <!-- Closer Inline Form: Request Disqualification (Mandatory Reason -> Urgent Admin Approval) -->
        @if($canRequestDisqualification)
            <div id="disqualifyRequestBox" class="{{ $errors->has('disqualification_reason') ? '' : 'hidden' }} mt-4 p-4 rounded-2xl bg-rose-50/80 dark:bg-rose-950/35 border border-rose-200 dark:border-rose-800/70">
                <form method="POST" action="{{ route('meetings.disqualify_request', $meeting->id) }}" class="space-y-3">
                    @csrf
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <span class="font-display font-bold text-xs text-rose-700 dark:text-rose-300 flex items-center gap-1.5">
                            <i data-lucide="shield-alert" class="w-4 h-4"></i> Submit Disqualification Request (Sent to Admin in URGENT Mode)
                        </span>
                        <span class="text-[11px]" style="color: var(--text-muted);">Lead is disqualified only after Admin approves</span>
                    </div>
                    <div>
                        <label for="disqualification_reason" class="crm-label text-xs">
                            Why is this meeting / lead not qualified? <span class="text-rose-500">*</span>
                        </label>
                        <textarea id="disqualification_reason"
                                  name="disqualification_reason"
                                  rows="3"
                                  required
                                  minlength="10"
                                  placeholder="Explain clearly (e.g. client does not want our service, wrong prospect expectations, Booker did not explain the service accurately)..."
                                  class="crm-input text-xs">{{ old('disqualification_reason') }}</textarea>
                        @error('disqualification_reason')
                            <p class="text-xs text-rose-600 dark:text-rose-400 mt-1 font-medium">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" onclick="document.getElementById('disqualifyRequestBox')?.classList.add('hidden')" class="btn-secondary text-xs py-1.5">Cancel</button>
                        <button type="submit" class="btn-danger text-xs py-1.5">
                            <i data-lucide="send" class="w-3.5 h-3.5"></i> Send Urgent Disqualification to Admin
                        </button>
                    </div>
                </form>
            </div>
        @endif

        <!-- Admin Urgent Decision Controls -->
        @if($canAdminReviewDisqualification)
            <div class="mt-4 pt-4 border-t border-rose-200 dark:border-rose-800/60">
                <form method="POST" action="{{ route('meetings.disqualification_review', $meeting->id) }}" class="space-y-3">
                    @csrf
                    <div>
                        <label for="admin_notes" class="crm-label text-xs">Admin Decision Notes (Optional — visible to Booker &amp; Closer)</label>
                        <textarea id="admin_notes" name="admin_notes" rows="2" placeholder="Add guidance or decision reasoning for the Closer and Booker..." class="crm-input text-xs">{{ old('admin_notes') }}</textarea>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-2.5">
                        <button type="submit" name="decision" value="reject" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1.5 shadow-sm transition cursor-pointer">
                            <i data-lucide="check-circle-2" class="w-4 h-4"></i> Reject Disqualification &amp; Mark Qualified
                        </button>
                        <button type="submit" name="decision" value="approve" class="btn-danger text-xs py-2">
                            <i data-lucide="x-octagon" class="w-4 h-4"></i> Approve Disqualification (Cancel &amp; Disqualify Lead)
                        </button>
                    </div>
                </form>
            </div>
        @endif
    </div>

    <!-- Pre-Meeting Client, Booker & Call Recording Review Card -->
    <div class="crm-card p-6 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b crm-border">
            <div>
                <h3 class="font-display font-bold text-base flex items-center gap-2">
                    <i data-lucide="user-check" class="w-4 h-4 text-[#365CF5]"></i>
                    Pre-Meeting Briefing: Client, Booker &amp; Call Review
                </h3>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">
                    Inspect prospect details, Booker discovery notes, and call recordings/transcripts before qualifying or attending the consultation.
                </p>
            </div>
            <a href="{{ route('leads.show', $meeting->lead_id) }}" class="btn-secondary text-xs py-1.5">
                <i data-lucide="external-link" class="w-3.5 h-3.5"></i> Full Lead Profile
            </a>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 text-xs">
            <!-- Client Details Column -->
            <div class="p-4 rounded-2xl crm-subtle border crm-border space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-[#365CF5]">Client &amp; Prospect Details</span>
                    <span class="crm-badge badge-slate !text-[10px]">{{ ucwords(str_replace('_', ' ', (string) $meeting->lead->status)) }}</span>
                </div>

                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2.5">
                    <div>
                        <dt class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Business Name</dt>
                        <dd class="font-semibold mt-0.5">{{ $meeting->lead->business_name }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Client / Contact Name</dt>
                        <dd class="font-semibold mt-0.5">{{ $meeting->lead->client_name ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Primary Phone</dt>
                        <dd class="font-mono font-semibold mt-0.5">{{ $meeting->lead->phone }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Email</dt>
                        <dd class="mt-0.5 break-all">{{ $meeting->lead->email ?: '—' }}</dd>
                    </div>
                    @if($meeting->lead->additionalPhones && $meeting->lead->additionalPhones->isNotEmpty())
                        <div class="sm:col-span-2">
                            <dt class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Additional Phone Numbers</dt>
                            <dd class="flex flex-wrap gap-1.5 mt-1">
                                @foreach($meeting->lead->additionalPhones as $extraPhone)
                                    <span class="px-2 py-0.5 rounded-lg border crm-border font-mono text-[11px]" style="background-color: var(--bg-card);">{{ $extraPhone->phone }}</span>
                                @endforeach
                            </dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Industry / Location</dt>
                        <dd class="mt-0.5">{{ collect([$meeting->lead->industry, $meeting->lead->city, $meeting->lead->country])->filter()->implode(' · ') ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Website</dt>
                        <dd class="mt-0.5 truncate">
                            @if($meeting->lead->website)
                                <a href="{{ str_starts_with($meeting->lead->website, 'http') ? $meeting->lead->website : 'https://' . $meeting->lead->website }}" target="_blank" rel="noopener" class="text-[#365CF5] hover:underline">{{ $meeting->lead->website }}</a>
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Lead &amp; Person Source</dt>
                        <dd class="mt-0.5 flex flex-wrap gap-1.5">
                            @if($meeting->lead->source_of_lead)
                                <span class="crm-badge badge-blue !text-[10px]">Lead: {{ $meeting->lead->source_of_lead }}</span>
                            @endif
                            @if($meeting->lead->source_of_person)
                                <span class="crm-badge badge-teal !text-[10px]">Person: {{ $meeting->lead->source_of_person }}</span>
                            @endif
                            @if(!$meeting->lead->source_of_lead && !$meeting->lead->source_of_person)
                                <span style="color: var(--text-muted);">{{ $meeting->lead->lead_source ?: 'Not specified' }}</span>
                            @endif
                        </dd>
                    </div>
                </dl>

                @if($meeting->lead->customer_response)
                    <div class="pt-2.5 border-t crm-border">
                        <span class="text-[10px] font-bold uppercase block mb-1" style="color: var(--text-muted);">Client Response / Interest Notes</span>
                        <p class="whitespace-pre-line leading-relaxed" style="color: var(--text-primary);">{{ $meeting->lead->customer_response }}</p>
                    </div>
                @endif

                @if($meeting->lead->notes)
                    <div class="pt-2.5 border-t crm-border">
                        <span class="text-[10px] font-bold uppercase block mb-1" style="color: var(--text-muted);">Lead Notes</span>
                        <p class="whitespace-pre-line leading-relaxed" style="color: var(--text-secondary);">{{ $meeting->lead->notes }}</p>
                    </div>
                @endif
            </div>

            <!-- Booker Details, Call Recording & Transcript Column -->
            <div class="space-y-4">
                <!-- Booker Details & Briefing -->
                <div class="p-4 rounded-2xl crm-subtle border crm-border space-y-2.5">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-purple-600 dark:text-purple-400 block">Booker Details &amp; Booking Context</span>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div>
                            <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Booked By</span>
                            <span class="font-semibold"><x-user-name :user="$meeting->bookedBy" role="booker" size="xs" fallback="System" /></span>
                            @if($meeting->bookedBy?->email)
                                <span class="block text-[11px]" style="color: var(--text-muted);">{{ $meeting->bookedBy->email }}</span>
                            @endif
                        </div>
                        <div>
                            <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Booked On</span>
                            <span class="font-semibold">{{ $meeting->created_at?->copy()->setTimezone($viewerTz)->format('M d, Y g:i A T') }}</span>
                        </div>
                    </div>
                    @if($meeting->agenda)
                        <div class="pt-2 border-t crm-border">
                            <span class="text-[10px] font-bold uppercase block mb-0.5" style="color: var(--text-muted);">Meeting Agenda</span>
                            <p style="color: var(--text-primary);">{{ $meeting->agenda }}</p>
                        </div>
                    @endif
                    @if($meeting->notes)
                        <div class="pt-2 border-t crm-border">
                            <span class="text-[10px] font-bold uppercase block mb-0.5" style="color: var(--text-muted);">Booker Briefing Notes</span>
                            <p class="whitespace-pre-line" style="color: var(--text-secondary);">{{ $meeting->notes }}</p>
                        </div>
                    @endif
                </div>

                <!-- Call Recording & Transcript (Future Feature Ready) -->
                <div class="p-4 rounded-2xl border border-dashed border-indigo-300 dark:border-indigo-800 bg-indigo-50/40 dark:bg-indigo-950/20 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-display font-bold text-xs text-indigo-700 dark:text-indigo-300 flex items-center gap-1.5">
                            <i data-lucide="headphones" class="w-4 h-4"></i>
                            Booker Call Recording &amp; Transcript
                        </span>
                        @if($meeting->call_recording_url || $meeting->call_transcript)
                            <span class="crm-badge badge-emerald !text-[10px]">Attached</span>
                        @else
                            <span class="crm-badge badge-purple !text-[10px]">Future Feature Ready</span>
                        @endif
                    </div>

                    @if($meeting->call_recording_url)
                        <div class="space-y-1.5">
                            <audio controls class="w-full h-9">
                                <source src="{{ $meeting->call_recording_url }}">
                                Your browser does not support audio playback.
                            </audio>
                            <a href="{{ $meeting->call_recording_url }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-[11px] font-semibold text-[#365CF5] hover:underline">
                                <i data-lucide="external-link" class="w-3 h-3"></i> Open Recording Audio
                            </a>
                        </div>
                    @endif

                    @if($meeting->call_transcript)
                        <div class="p-3 rounded-xl border crm-border max-h-40 overflow-y-auto text-[11px] whitespace-pre-line leading-relaxed" style="background-color: var(--bg-card); color: var(--text-secondary);">
                            {{ $meeting->call_transcript }}
                        </div>
                    @endif

                    @if(!$meeting->call_recording_url && !$meeting->call_transcript)
                        <div class="flex items-start gap-2.5 text-[11px]" style="color: var(--text-secondary);">
                            <i data-lucide="mic" class="w-4 h-4 text-indigo-500 flex-shrink-0 mt-0.5"></i>
                            <p class="leading-relaxed">
                                No call recording or transcript is attached to this booking yet. Once telephony / AI call transcription is enabled, the Booker's discovery call audio and transcript will appear right here so the Closer can verify how the service was pitched before qualifying.
                            </p>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Recent Booker Call & Activity History + Attached Documents -->
        @php
            $recentLeadActivities = $meeting->lead->contactActivities ? $meeting->lead->contactActivities->take(5) : collect();
            $leadDocuments = $meeting->lead->documents ?? collect();
        @endphp
        @if($recentLeadActivities->isNotEmpty() || $leadDocuments->isNotEmpty())
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 pt-3 border-t crm-border text-xs">
                @if($recentLeadActivities->isNotEmpty())
                    <div>
                        <h4 class="font-display font-bold text-xs mb-2 flex items-center gap-1.5">
                            <i data-lucide="history" class="w-3.5 h-3.5 text-[#365CF5]"></i> Recent Prospect Activity ({{ $recentLeadActivities->count() }})
                        </h4>
                        <div class="space-y-2">
                            @foreach($recentLeadActivities as $act)
                                <div class="p-2.5 rounded-xl crm-subtle border crm-border">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-semibold">{{ $act->user?->clean_name ?? 'System' }} · {{ ucwords(str_replace('_', ' ', (string) $act->activity_type)) }}</span>
                                        <span class="text-[10px]" style="color: var(--text-muted);">{{ $act->contact_date?->diffForHumans() ?? $act->created_at?->diffForHumans() }}</span>
                                    </div>
                                    @if($act->notes)
                                        <p class="mt-1 text-[11px]" style="color: var(--text-secondary);">{{ \Illuminate\Support\Str::limit($act->notes, 180) }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if($leadDocuments->isNotEmpty())
                    <div>
                        <h4 class="font-display font-bold text-xs mb-2 flex items-center gap-1.5">
                            <i data-lucide="paperclip" class="w-3.5 h-3.5 text-teal-500"></i> Attached Lead Documents ({{ $leadDocuments->count() }})
                        </h4>
                        <div class="space-y-2">
                            @foreach($leadDocuments as $doc)
                                <div class="p-2.5 rounded-xl crm-subtle border crm-border flex items-center justify-between gap-2">
                                    <span class="font-medium truncate">{{ $doc->original_name }}</span>
                                    <a href="{{ route('documents.download', $doc->id) }}" class="btn-secondary !py-1 !px-2 text-[11px]">Download</a>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </div>

    <!-- Attendance & Outcome Form (Closer & Admin) -->
    @if(auth()->user()->isCloser() || auth()->user()->isAdmin())
        <div class="crm-card p-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
                <div>
                    <h3 class="font-display font-bold text-base">Meeting Attendance & Sales Outcome</h3>
                    <p class="text-xs mt-0.5" style="color: var(--text-muted);">Attendance is tracked independently from sales pipeline status. Verified outcomes update targets & achievements.</p>
                </div>
                @if($meeting->outcome)
                    <span class="crm-badge badge-purple">Outcome: {{ ucwords(str_replace('_', ' ', $meeting->outcome->outcome)) }}</span>
                @endif
            </div>

            <form action="{{ route('meetings.outcome', $meeting->id) }}" method="POST" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 p-4 rounded-xl crm-subtle border crm-border">
                    <div>
                        <label for="attendance_status" class="crm-label">Attendance Status <span class="text-rose-500">*</span></label>
                        <select id="attendance_status" name="attendance_status" required class="crm-select text-xs">
                            @foreach(['meeting_held' => 'Meeting Held', 'client_no_show' => 'Client No-Show', 'closer_did_not_join' => 'Closer Did Not Join', 'sales_head_did_not_join' => 'Sales Head Did Not Join', 'rescheduled' => 'Rescheduled', 'cancelled' => 'Cancelled'] as $aKey => $aLabel)
                                <option value="{{ $aKey }}" {{ optional($meeting->attendance)->overall_status === $aKey ? 'selected' : '' }}>{{ $aLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex flex-wrap items-center gap-5 pt-2 md:pt-6">
                        <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer">
                            <input type="checkbox" name="client_attended" value="1" {{ optional($meeting->attendance)->client_attended ? 'checked' : '' }} class="rounded text-[#365CF5]">
                            <span>Client Attended</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer">
                            <input type="checkbox" name="closer_attended" value="1" {{ (optional($meeting->attendance)->closer_attended ?? true) ? 'checked' : '' }} class="rounded text-purple-600">
                            <span>Closer Attended</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer">
                            <input type="checkbox" name="sales_head_attended" value="1" {{ (optional($meeting->attendance)->sales_head_attended ?? true) ? 'checked' : '' }} class="rounded text-teal-600">
                            <span>Sales Head Attended</span>
                        </label>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="outcome" class="crm-label">Sales Outcome <span class="text-rose-500">*</span></label>
                        <select id="outcome" name="outcome" required class="crm-select text-xs font-semibold">
                            @foreach(['interested' => 'Interested', 'follow_up_required' => 'Follow-up Required', 'demo_requested' => 'Demo Requested', 'proposal_requested' => 'Proposal Requested', 'negotiation' => 'Negotiation', 'deal_won' => 'Deal Won (Proceed to Closure Approval)', 'not_interested' => 'Not Interested (2-Month Hold)', 'deal_lost' => 'Deal Lost', 'client_no_show' => 'Client No-Show', 'client_requested_reschedule' => 'Client Requested Reschedule'] as $oKey => $oLabel)
                                <option value="{{ $oKey }}" {{ optional($meeting->outcome)->outcome === $oKey ? 'selected' : '' }}>{{ $oLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="next_action" class="crm-label">Next Action Required</label>
                        <input type="text" id="next_action" name="next_action" value="{{ old('next_action', optional($meeting->outcome)->next_action) }}" placeholder="e.g., Send custom enterprise proposal" class="crm-input text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="next_follow_up_at" class="crm-label">Next Follow-up Date & Time</label>
                        <input type="datetime-local" id="next_follow_up_at" name="next_follow_up_at" value="{{ optional($meeting->outcome)->next_follow_up_at ? optional($meeting->outcome)->next_follow_up_at->format('Y-m-d\TH:i') : '' }}" class="crm-input text-xs">
                    </div>
                    <div>
                        <label for="client_feedback" class="crm-label">Client Feedback</label>
                        <input type="text" id="client_feedback" name="client_feedback" value="{{ old('client_feedback', optional($meeting->outcome)->client_feedback) }}" placeholder="Key takeaways, objections, or budget signals..." class="crm-input text-xs">
                    </div>
                </div>

                <div>
                    <label for="outcome_notes" class="crm-label">Meeting Summary & Detailed Notes <span class="text-rose-500">*</span></label>
                    <textarea id="outcome_notes" name="outcome_notes" rows="3" required placeholder="Comprehensive meeting notes..." class="crm-input text-xs">{{ old('outcome_notes', optional($meeting->outcome)->outcome_notes) }}</textarea>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-purple">
                        <i data-lucide="check-circle-2" class="w-4 h-4"></i> Save Attendance & Outcome
                    </button>
                </div>
            </form>
        </div>
    @endif

    <!-- Rescheduling Requests History -->
    @if($meeting->reschedulingRequests->isNotEmpty())
        <div class="crm-card p-5">
            <h3 class="font-display font-bold text-sm mb-3">Rescheduling History ({{ $meeting->reschedulingRequests->count() }})</h3>
            <div class="space-y-2.5">
                @foreach($meeting->reschedulingRequests as $req)
                    <a href="{{ route('rescheduling.show', $req->id) }}" class="block p-3.5 rounded-xl crm-subtle border crm-border hover:border-[#365CF5]/40 transition text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold">Requested by {{ $req->requestedBy?->clean_name }} for {{ $req->requested_start_utc?->format('M d, Y g:i A') }} UTC</span>
                            <span class="crm-badge {{ $req->status === 'admin_approved' ? 'badge-emerald' : ($req->status === 'pending_admin' ? 'badge-amber' : 'badge-slate') }}">{{ ucwords(str_replace('_', ' ', $req->status)) }}</span>
                        </div>
                        <p class="mt-1" style="color: var(--text-muted);">{{ $req->reason }}</p>
                    </a>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection
