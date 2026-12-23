@extends('layouts.app')

@section('title', ucfirst($report->period_type) . ' Performance Report — ' . ($report->user?->clean_name ?? 'Team Member'))
@section('header_title', ucfirst($report->period_type) . ' Sales Performance Report')
@section('header_subtitle', ($report->user?->clean_name ?? 'Team Member') . ' · ' . $report->period_label . ' (' . $report->reporting_timezone . ')')

@section('content')
@php
    $m = $report->metrics ?? [];
    $tz = $report->reporting_timezone ?: 'Asia/Karachi';
    $statusOutcomes = $m['status_outcomes'] ?? [];
    $meetingOutcomes = $m['meeting_outcomes'] ?? [];
    $currency = \App\Models\SystemSetting::get('default_currency', 'PKR');
@endphp
<div class="max-w-5xl mx-auto space-y-6 animate-fade-up">
    <div class="crm-card p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h2 class="font-display font-extrabold text-xl"><x-user-name :user="$report->user" size="sm" /></h2>
                <span class="crm-badge badge-teal">{{ ucfirst($report->period_type) }} · {{ $report->period_label }}</span>
            </div>
            <p class="text-xs mt-1.5" style="color: var(--text-muted);">
                Window ({{ $tz }}):
                <strong>{{ $report->period_start_utc->copy()->setTimezone($tz)->format('M d, Y g:i A') }}</strong>
                to
                <strong>{{ $report->period_end_utc->copy()->setTimezone($tz)->format('M d, Y g:i A T') }}</strong>
            </p>
        </div>
        <a href="{{ route('reports.periodic') }}" class="btn-secondary text-xs">&larr; Back to Periodic Reports</a>
    </div>

    <!-- Unified Sales Person KPI Grid -->
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
        <div class="crm-card p-4">
            <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Leads Assigned</span>
            <div class="font-display font-extrabold text-2xl mt-1">{{ (int) ($m['leads_assigned'] ?? $m['assigned_leads'] ?? 0) }}</div>
        </div>
        <div class="crm-card p-4">
            <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Logged Calls</span>
            <div class="font-display font-extrabold text-2xl mt-1 text-teal-600 dark:text-teal-400">{{ (int) ($m['logged_calls'] ?? 0) }}</div>
        </div>
        <div class="crm-card p-4">
            <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Meetings Booked</span>
            <div class="font-display font-extrabold text-2xl mt-1 text-[#365CF5]">{{ (int) ($m['meetings_booked'] ?? 0) }}</div>
        </div>
        <div class="crm-card p-4">
            <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Meetings Held</span>
            <div class="font-display font-extrabold text-2xl mt-1">{{ (int) ($m['meetings_attended'] ?? $m['meetings_held'] ?? 0) }}</div>
        </div>
        <div class="crm-card p-4">
            <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Deals Won</span>
            <div class="font-display font-extrabold text-2xl mt-1 text-emerald-600">{{ (int) ($m['deals_won'] ?? $m['deals_approved'] ?? 0) }}</div>
        </div>
        <div class="crm-card p-4">
            <span class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Total Revenue</span>
            <div class="font-display font-extrabold text-lg mt-1 text-emerald-600">{{ $currency }} {{ number_format((float) ($m['approved_revenue'] ?? 0), 0) }}</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="crm-card p-5 space-y-3">
            <h3 class="font-display font-bold text-sm">Revenue Split (New vs Existing Clients)</h3>
            <div class="space-y-2 text-xs">
                <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                    <span>New Client Revenue</span>
                    <strong class="text-[#365CF5]">{{ $currency }} {{ number_format((float) ($m['new_client_revenue'] ?? 0), 0) }}</strong>
                </div>
                <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                    <span>Existing Client Upsell Revenue</span>
                    <strong class="text-teal-600">{{ $currency }} {{ number_format((float) ($m['existing_client_revenue'] ?? 0), 0) }}</strong>
                </div>
            </div>
        </div>

        <div class="crm-card p-5 space-y-3">
            <h3 class="font-display font-bold text-sm">Status &amp; Meeting Outcomes</h3>
            @forelse($statusOutcomes as $label => $count)
                <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border text-xs">
                    <span class="font-semibold">{{ $label }}</span>
                    <span class="crm-badge badge-blue">{{ $count }}</span>
                </div>
            @empty
                <p class="text-xs py-4 text-center" style="color: var(--text-muted);">No status transitions logged in this window.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
