@extends('layouts.app')

@section('title', ucfirst($report->period_type) . ' Performance Report — ' . ($report->user?->clean_name ?? 'Team Member'))
@section('header_title', ucfirst($report->period_type) . ' ' . ucfirst($report->role_name) . ' Performance Report')
@section('header_subtitle', ($report->user?->clean_name ?? 'Team Member') . ' · ' . $report->period_label . ' (' . $report->reporting_timezone . ')')

@section('content')
@php
    $m = $report->metrics ?? [];
    $tz = $report->reporting_timezone ?: 'UTC';
    $statusOutcomes = $m['status_outcomes'] ?? [];
    $meetingOutcomes = $m['meeting_outcomes'] ?? [];
@endphp
<div class="max-w-5xl mx-auto space-y-6 animate-fade-up">
    <!-- Report Header Strip -->
    <div class="crm-card p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h2 class="font-display font-extrabold text-xl"><x-user-name :user="$report->user" :role="$report->role_name" size="sm" /></h2>
                <span class="crm-badge badge-teal">{{ ucfirst($report->period_type) }} · {{ $report->period_label }}</span>
            </div>
            <p class="text-xs mt-1.5" style="color: var(--text-muted);">
                Window ({{ $tz }}):
                <strong>{{ $report->period_start_utc->copy()->setTimezone($tz)->format('M d, Y g:i A') }}</strong>
                to
                <strong>{{ $report->period_end_utc->copy()->setTimezone($tz)->format('M d, Y g:i A T') }}</strong>
            </p>
        </div>
        <a href="{{ route('reports.periodic') }}" class="btn-secondary text-xs">
            &larr; Back to Periodic Reports
        </a>
    </div>

    @if($report->role_name === 'booker')
        <!-- Booker KPI Grid -->
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
            <div class="crm-card p-4">
                <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Leads Imported / Assigned</span>
                <div class="font-display font-extrabold text-2xl mt-1">{{ (int) ($m['leads_imported_or_assigned'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">{{ (int) ($m['leads_imported'] ?? 0) }} imported · {{ (int) ($m['leads_assigned'] ?? 0) }} assigned</span>
            </div>
            <div class="crm-card p-4">
                <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Leads Worked</span>
                <div class="font-display font-extrabold text-2xl mt-1 text-[#365CF5]">{{ (int) ($m['leads_worked'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">Distinct prospects</span>
            </div>
            <div class="crm-card p-4">
                <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Logged Calls</span>
                <div class="font-display font-extrabold text-2xl mt-1 text-teal-600 dark:text-teal-400">{{ (int) ($m['logged_calls'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">Separate from copies/status</span>
            </div>
            <div class="crm-card p-4">
                <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Client Responses</span>
                <div class="font-display font-extrabold text-2xl mt-1 text-purple-600 dark:text-purple-400">{{ (int) ($m['client_responses'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">Captured responses</span>
            </div>
            <div class="crm-card p-4">
                <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Meetings Booked</span>
                <div class="font-display font-extrabold text-2xl mt-1 text-emerald-600 dark:text-emerald-400">{{ (int) ($m['meetings_booked'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">New bookings only</span>
            </div>
            <div class="crm-card p-4">
                <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Reschedules / Cancels</span>
                <div class="font-display font-extrabold text-2xl mt-1 text-amber-600 dark:text-amber-400">
                    {{ (int) ($m['meetings_rescheduled'] ?? 0) }} / {{ (int) ($m['meetings_cancelled'] ?? 0) }}
                </div>
                <span class="text-[10px]" style="color: var(--text-muted);">Tracked separately</span>
            </div>
        </div>
    @else
        <!-- Closer KPI Grid -->
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
            <div class="crm-card p-4">
                <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Assigned Leads</span>
                <div class="font-display font-extrabold text-2xl mt-1">{{ (int) ($m['assigned_leads'] ?? 0) }}</div>
            </div>
            <div class="crm-card p-4">
                <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Assigned Meetings</span>
                <div class="font-display font-extrabold text-2xl mt-1 text-[#365CF5]">{{ (int) ($m['assigned_meetings'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">{{ (int) ($m['meetings_held'] ?? 0) }} held · {{ (int) ($m['client_no_shows'] ?? 0) }} no-show</span>
            </div>
            <div class="crm-card p-4">
                <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Logged Calls</span>
                <div class="font-display font-extrabold text-2xl mt-1 text-teal-600 dark:text-teal-400">{{ (int) ($m['logged_calls'] ?? 0) }}</div>
            </div>
            <div class="crm-card p-4">
                <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Follow-ups</span>
                <div class="font-display font-extrabold text-2xl mt-1">{{ (int) ($m['follow_ups_total'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">{{ (int) ($m['follow_ups_completed'] ?? 0) }} completed · {{ (int) ($m['follow_up_meetings_booked'] ?? 0) }} booked</span>
            </div>
            <div class="crm-card p-4">
                <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Client Responses</span>
                <div class="font-display font-extrabold text-2xl mt-1 text-purple-600 dark:text-purple-400">{{ (int) ($m['client_responses'] ?? 0) }}</div>
            </div>
            <div class="crm-card p-4">
                <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Reschedules / Cancels</span>
                <div class="font-display font-extrabold text-2xl mt-1 text-amber-600 dark:text-amber-400">
                    {{ (int) ($m['meetings_rescheduled'] ?? 0) }} / {{ (int) ($m['meetings_cancelled'] ?? 0) }}
                </div>
                <span class="text-[10px]" style="color: var(--text-muted);">Tracked separately</span>
            </div>
        </div>
    @endif

    <!-- Status Outcomes & Meeting Outcomes Breakdown -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="crm-card p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="font-display font-bold text-sm">Status Outcomes</h3>
                <span class="crm-badge badge-slate">{{ (int) ($m['status_changes'] ?? 0) }} total status change(s)</span>
            </div>
            @if(!empty($statusOutcomes))
                <div class="space-y-2">
                    @foreach($statusOutcomes as $label => $count)
                        <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border text-xs">
                            <span class="font-semibold">{{ $label }}</span>
                            <span class="crm-badge badge-blue">{{ $count }}</span>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-xs py-4 text-center" style="color: var(--text-muted);">No status changes recorded in this period.</p>
            @endif
        </div>

        <div class="crm-card p-5 space-y-3">
            <h3 class="font-display font-bold text-sm">
                {{ $report->role_name === 'booker' ? 'Meeting Activity Breakdown' : 'Meeting & Deal Outcomes' }}
            </h3>
            @if($report->role_name === 'booker')
                <div class="space-y-2 text-xs">
                    <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                        <span>New Meetings Booked</span>
                        <strong class="text-emerald-600 dark:text-emerald-400">{{ (int) ($m['meetings_booked'] ?? 0) }}</strong>
                    </div>
                    @if(array_key_exists('meetings_qualified', $m))
                        <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                            <span>Qualified Bookings (Counted in Targets)</span>
                            <strong class="text-emerald-600 dark:text-emerald-400">{{ (int) ($m['meetings_qualified'] ?? 0) }}</strong>
                        </div>
                        <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                            <span>Pending Closer Review / Disqualified</span>
                            <strong>{{ (int) ($m['meetings_pending_review'] ?? 0) }} pending · <span class="text-rose-600 dark:text-rose-400">{{ (int) ($m['meetings_disqualified'] ?? 0) }} disqualified</span></strong>
                        </div>
                    @endif
                    <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                        <span>Sales Head Fallback Bookings</span>
                        <strong>{{ (int) ($m['sales_head_fallback_bookings'] ?? 0) }}</strong>
                    </div>
                    <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                        <span>Reschedule Requests Submitted</span>
                        <strong class="text-amber-600 dark:text-amber-400">{{ (int) ($m['meetings_rescheduled'] ?? 0) }}</strong>
                    </div>
                    @if(array_key_exists('phone_copies', $m))
                        <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                            <span>Phone Numbers Copied (Tracked Separately from Calls)</span>
                            <strong>{{ (int) ($m['phone_copies'] ?? 0) }}</strong>
                        </div>
                    @endif
                    <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                        <span>Meetings Cancelled</span>
                        <strong class="text-rose-600 dark:text-rose-400">{{ (int) ($m['meetings_cancelled'] ?? 0) }}</strong>
                    </div>
                </div>
            @else
                <div class="space-y-2 text-xs">
                    <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                        <span>Meetings Held / Client No-Shows</span>
                        <strong>{{ (int) ($m['meetings_held'] ?? 0) }} / {{ (int) ($m['client_no_shows'] ?? 0) }}</strong>
                    </div>
                    <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                        <span>Follow-up Meetings Booked</span>
                        <strong class="text-emerald-600 dark:text-emerald-400">{{ (int) ($m['follow_up_meetings_booked'] ?? 0) }}</strong>
                    </div>
                    <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                        <span>Deals Submitted / Admin Approved</span>
                        <strong>{{ (int) ($m['deals_submitted'] ?? 0) }} / {{ (int) ($m['deals_approved'] ?? 0) }}</strong>
                    </div>
                    @foreach($meetingOutcomes as $oLabel => $oCount)
                        <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                            <span>Outcome: {{ $oLabel }}</span>
                            <span class="crm-badge badge-purple">{{ $oCount }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <!-- Period Gamification Progress (Reconciles Directly with Dashboards & Points History) -->
    @if(!empty($m['gamification']) && is_array($m['gamification']))
        @php $g = $m['gamification']; @endphp
        <div class="crm-card p-5 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <h3 class="font-display font-bold text-sm flex items-center gap-2">
                    <i data-lucide="trophy" class="w-4 h-4 text-amber-500"></i> Gamification Progress ({{ ucfirst($report->period_type) }})
                </h3>
                <span class="crm-badge badge-amber">Level: {{ $g['current_level'] ?? 'Starter' }}</span>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                <div class="p-3 rounded-xl crm-subtle border crm-border">
                    <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Points Earned (Period)</span>
                    <strong class="font-display font-extrabold text-lg text-amber-600 dark:text-amber-400">+{{ number_format((int) ($g['points_earned'] ?? 0)) }}</strong>
                </div>
                <div class="p-3 rounded-xl crm-subtle border crm-border">
                    <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Cumulative Score</span>
                    <strong class="font-display font-extrabold text-lg text-[#365CF5]">{{ number_format((int) ($g['total_score'] ?? 0)) }} pts</strong>
                </div>
                <div class="p-3 rounded-xl crm-subtle border crm-border">
                    <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Missions Completed</span>
                    <strong class="font-display font-extrabold text-lg text-emerald-600 dark:text-emerald-400">{{ (int) ($g['missions_completed'] ?? 0) }}</strong>
                </div>
                <div class="p-3 rounded-xl crm-subtle border crm-border">
                    <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Work Streak</span>
                    <strong class="font-display font-extrabold text-lg text-orange-500">{{ (int) ($g['streak_days'] ?? 0) }} day(s)</strong>
                </div>
            </div>
            @if(!empty($g['levels_unlocked']) || !empty($g['achievements_unlocked']))
                <div class="flex flex-wrap items-center gap-2 pt-2 border-t crm-border text-xs">
                    @foreach(($g['levels_unlocked'] ?? []) as $lu)
                        <span class="crm-badge badge-purple">Level Unlocked: {{ $lu }}</span>
                    @endforeach
                    @foreach(($g['achievements_unlocked'] ?? []) as $au)
                        <span class="crm-badge badge-emerald">Achievement: {{ $au }}</span>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
</div>
@endsection
