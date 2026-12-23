@extends('layouts.app')

@section('title', 'Periodic Performance Reports')
@section('header_title', 'Daily, Weekly & Monthly Performance Reports')
@section('header_subtitle', auth()->user()->isAdmin() ? 'Automated individual Booker & Closer reports filtered by person and period (' . $reportingTz . ')' : 'Your automated individual daily, weekly, and monthly performance summaries (' . $reportingTz . ')')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Filter & Generation Bar -->
    <div class="crm-filter-panel p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <form method="GET" action="{{ route('reports.periodic') }}" class="flex flex-wrap items-center gap-2.5 flex-1">
            @if(auth()->user()->isAdmin() && $teamMembers->isNotEmpty())
                <select name="user_id" class="crm-select !w-auto text-xs py-2" aria-label="Filter by Person">
                    <option value="">All Team Members</option>
                    @foreach($teamMembers as $member)
                        @php
                            $mRole = \App\Models\User::roleBadgeMeta($member->role?->name, $member->name)['label'];
                            $mDisplay = $member->clean_name . ' · ' . $mRole;
                        @endphp
                        <option value="{{ $member->id }}" {{ (string) request('user_id') === (string) $member->id ? 'selected' : '' }}>
                            {{ $mDisplay }}
                        </option>
                    @endforeach
                </select>

                <select name="role" class="crm-select !w-auto text-xs py-2" aria-label="Filter by Role">
                    <option value="">All Roles</option>
                    <option value="booker" {{ request('role') === 'booker' ? 'selected' : '' }}>Bookers</option>
                    <option value="closer" {{ request('role') === 'closer' ? 'selected' : '' }}>Closers</option>
                </select>
            @endif

            <select name="period_type" class="crm-select !w-auto text-xs py-2" aria-label="Filter by Period">
                <option value="">All Periods</option>
                <option value="daily" {{ request('period_type') === 'daily' ? 'selected' : '' }}>Daily</option>
                <option value="weekly" {{ request('period_type') === 'weekly' ? 'selected' : '' }}>Weekly</option>
                <option value="monthly" {{ request('period_type') === 'monthly' ? 'selected' : '' }}>Monthly</option>
            </select>

            <button type="submit" class="btn-primary text-xs py-2">Filter</button>
            @if(request()->anyFilled(['user_id', 'role', 'period_type']))
                <a href="{{ route('reports.periodic') }}" class="btn-secondary text-xs py-2">Reset</a>
            @endif
        </form>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('reports.index') }}" class="btn-secondary text-xs py-2">
                <i data-lucide="bar-chart-3" class="w-4 h-4"></i> Overview Reports
            </a>
            @if(auth()->user()->isAdmin())
                <form method="POST" action="{{ route('reports.periodic.generate') }}">
                    @csrf
                    <button type="submit" class="btn-primary text-xs py-2">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Sync Completed Reports
                    </button>
                </form>
            @endif
        </div>
    </div>

    <!-- Reports Table -->
    <div class="crm-card overflow-hidden">
        <div class="p-4 border-b crm-border flex items-center justify-between">
            <h3 class="font-display font-bold text-sm">Generated Performance Reports</h3>
            <span class="text-xs" style="color: var(--text-muted);">Reporting Timezone: <strong>{{ $reportingTz }}</strong></span>
        </div>

        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Person &amp; Role</th>
                        <th>Period</th>
                        <th>Key Activity Totals</th>
                        <th>Calls &amp; Responses</th>
                        <th>Bookings / Reschedules / Cancels</th>
                        <th class="text-right">Report</th>
                    </tr>
                </thead>
                <tbody data-mobile-load-more="4">
                    @forelse($reports as $report)
                        @php
                            $m = $report->metrics ?? [];
                            $periodBadge = match($report->period_type) {
                                'daily' => 'badge-blue',
                                'weekly' => 'badge-teal',
                                'monthly' => 'badge-purple',
                                default => 'badge-slate',
                            };
                        @endphp
                        <tr>
                            <td>
                                <div class="font-display font-bold text-sm"><x-user-name :user="$report->user" :role="$report->role_name" size="xs" fallback="User" /></div>
                            </td>
                            <td>
                                <span class="crm-badge {{ $periodBadge }}">{{ ucfirst($report->period_type) }}</span>
                                <div class="text-xs font-semibold mt-1">{{ $report->period_label }}</div>
                                <div class="text-[10px]" style="color: var(--text-muted);">{{ $report->reporting_timezone }}</div>
                            </td>
                            <td class="text-xs">
                                @if($report->role_name === 'booker')
                                    <div>Leads Imported/Assigned: <strong>{{ (int) ($m['leads_imported_or_assigned'] ?? 0) }}</strong></div>
                                    <div style="color: var(--text-muted);">Leads Worked: <strong>{{ (int) ($m['leads_worked'] ?? 0) }}</strong> · Status Changes: <strong>{{ (int) ($m['status_changes'] ?? 0) }}</strong></div>
                                @else
                                    <div>Assigned Meetings: <strong>{{ (int) ($m['assigned_meetings'] ?? 0) }}</strong> · Leads: <strong>{{ (int) ($m['assigned_leads'] ?? 0) }}</strong></div>
                                    <div style="color: var(--text-muted);">Held: <strong>{{ (int) ($m['meetings_held'] ?? 0) }}</strong> · Follow-ups: <strong>{{ (int) ($m['follow_ups_total'] ?? 0) }}</strong></div>
                                @endif
                            </td>
                            <td class="text-xs">
                                <div>Logged Calls: <strong class="text-[#365CF5]">{{ (int) ($m['logged_calls'] ?? 0) }}</strong></div>
                                <div style="color: var(--text-muted);">Client Responses: <strong>{{ (int) ($m['client_responses'] ?? 0) }}</strong></div>
                            </td>
                            <td class="text-xs">
                                @if($report->role_name === 'booker')
                                    <div>Booked: <strong class="text-emerald-600 dark:text-emerald-400">{{ (int) ($m['meetings_booked'] ?? 0) }}</strong></div>
                                @else
                                    <div>Follow-up Booked: <strong class="text-emerald-600 dark:text-emerald-400">{{ (int) ($m['follow_up_meetings_booked'] ?? 0) }}</strong></div>
                                @endif
                                <div style="color: var(--text-muted);">
                                    Reschedules: <strong>{{ (int) ($m['meetings_rescheduled'] ?? 0) }}</strong> · Cancels: <strong>{{ (int) ($m['meetings_cancelled'] ?? 0) }}</strong>
                                </div>
                            </td>
                            <td class="text-right">
                                <a href="{{ route('reports.periodic.show', $report->id) }}" class="btn-secondary text-xs py-1 px-2.5">
                                    View Details &rarr;
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-12 text-xs" style="color: var(--text-muted);">
                                No periodic reports match the selected filters yet. Reports are generated automatically after each completed daily, weekly, and monthly period.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($reports->hasPages())
            <div class="p-4 border-t crm-border">{{ $reports->links() }}</div>
        @endif
    </div>
</div>
@endsection
