@extends('layouts.app')

@section('title', 'Sales Head Command Center')
@section('header_title', 'Sales Head Command Center')
@section('header_subtitle', 'Day-Shift Revenue Split, Paid Ads Distribution Pool, Meetings & Team Oversight (PKT)')

@section('content')
<div class="space-y-6">
    <!-- Filter & Quick Actions Bar -->
    <div class="crm-card p-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap items-center gap-2.5">
            <select name="range" onchange="this.form.submit()" class="crm-select text-xs py-2 w-auto min-w-[140px]">
                <option value="today" {{ $range === 'today' ? 'selected' : '' }}>Today (PKT)</option>
                <option value="7d" {{ $range === '7d' ? 'selected' : '' }}>Last 7 Days</option>
                <option value="30d" {{ $range === '30d' ? 'selected' : '' }}>Last 30 Days</option>
                <option value="month" {{ $range === 'month' ? 'selected' : '' }}>This Month</option>
                <option value="90d" {{ $range === '90d' ? 'selected' : '' }}>Last 90 Days</option>
                <option value="all" {{ $range === 'all' ? 'selected' : '' }}>All Time</option>
            </select>

            <select name="user_id" onchange="this.form.submit()" class="crm-select text-xs py-2 w-auto min-w-[180px]">
                <option value="">All Sales Persons ({{ $totalSalesPersons }})</option>
                @foreach($teamMembers as $member)
                    <option value="{{ $member->id }}" {{ (int) $personFilter === (int) $member->id ? 'selected' : '' }}>
                        {{ $member->name }}
                    </option>
                @endforeach
            </select>
        </form>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('leads.distribution') }}" class="btn-primary text-xs py-2 px-3">
                <i data-lucide="split" class="w-3.5 h-3.5"></i>
                Lead Pool ({{ $unassignedPoolCount }})
            </a>
            <a href="{{ route('daily_reports.index') }}" class="btn-secondary text-xs py-2 px-3">
                <i data-lucide="clipboard-list" class="w-3.5 h-3.5"></i>
                EOD Reports ({{ $todaySubmittedReports }} Submitted)
            </a>
            <a href="{{ route('whatsapp.index') }}" class="btn-secondary text-xs py-2 px-3">
                <i data-lucide="message-circle" class="w-3.5 h-3.5 text-emerald-500"></i>
                Team WhatsApp
            </a>
        </div>
    </div>

    <!-- Primary KPI Row (Revenue Split + Pool + Meetings) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="crm-card p-5 border-l-4 border-l-emerald-500">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Total Won Revenue</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                    <i data-lucide="banknote" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);">
                {{ $currency }} {{ number_format($totalWonRevenue, 0) }}
            </div>
            <div class="mt-2.5 flex flex-wrap items-center gap-2 text-[11px] font-semibold">
                <span class="px-2 py-0.5 rounded-md bg-blue-500/10 text-[#365CF5]">
                    New: {{ $currency }} {{ number_format($newClientRevenue, 0) }}
                </span>
                <span class="px-2 py-0.5 rounded-md bg-teal-500/10 text-teal-600 dark:text-teal-400">
                    Existing: {{ $currency }} {{ number_format($existingClientRevenue, 0) }}
                </span>
            </div>
        </div>

        <a href="{{ route('leads.distribution') }}" class="crm-card crm-card-hover p-5 border-l-4 border-l-sky-500 block">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Unassigned Ad Pool</span>
                <span class="w-9 h-9 rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-400 flex items-center justify-center">
                    <i data-lucide="split" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);">
                {{ number_format($unassignedPoolCount) }}
            </div>
            <div class="mt-2 text-xs" style="color: var(--text-muted);">
                Total Leads: <strong style="color: var(--text-primary);">{{ number_format($totalLeads) }}</strong> · Active: {{ number_format($activeLeads) }}
            </div>
        </a>

        <a href="{{ route('meetings.index') }}" class="crm-card crm-card-hover p-5 border-l-4 border-l-[#365CF5] block">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Upcoming Meetings</span>
                <span class="w-9 h-9 rounded-xl bg-[#365CF5]/15 text-[#365CF5] flex items-center justify-center">
                    <i data-lucide="calendar-check" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);">
                {{ number_format($upcomingMeetings) }}
            </div>
            <div class="mt-2 flex items-center gap-2 text-[11px] font-semibold">
                <span class="px-2 py-0.5 rounded-md bg-blue-500/10 text-[#365CF5]">Online: {{ $onlineMeetingsUpcoming }}</span>
                <span class="px-2 py-0.5 rounded-md bg-amber-500/10 text-amber-600 dark:text-amber-400">Physical: {{ $physicalMeetingsUpcoming }}</span>
                <span style="color: var(--text-muted);">Today: {{ $meetingsToday }}</span>
            </div>
        </a>

        <a href="{{ route('projects.index') }}" class="crm-card crm-card-hover p-5 border-l-4 border-l-amber-500 block">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Deals &amp; Active Projects</span>
                <span class="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                    <i data-lucide="briefcase" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);">
                {{ number_format($activeProjectsCount) }} <span class="text-sm font-semibold" style="color: var(--text-muted);">Active Projects</span>
            </div>
            <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[11px]" style="color: var(--text-muted);">
                <span>Awaiting Receipt: <strong class="text-amber-600 dark:text-amber-400">{{ $awaitingReceiptDeals }}</strong></span>
                @if(($delayedProjectsCount ?? 0) > 0)
                    <span class="px-1.5 py-0.5 rounded bg-rose-500/15 text-rose-600 dark:text-rose-400 font-bold">{{ $delayedProjectsCount }} Delayed</span>
                @endif
                @if(($projectsNeedingUpdateCount ?? 0) > 0)
                    <span class="px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-700 dark:text-amber-300 font-bold">{{ $projectsNeedingUpdateCount }} Need Update</span>
                @endif
            </div>
        </a>
    </div>

    <!-- Secondary Operations Strip -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <div class="crm-card p-3.5">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Sales Team</div>
            <div class="font-display font-bold text-lg mt-0.5" style="color: var(--text-primary);">{{ $totalSalesPersons }} <span class="text-xs font-normal" style="color: var(--text-muted);">Reps</span></div>
        </div>
        <div class="crm-card p-3.5">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Today EOD Reports</div>
            <div class="font-display font-bold text-lg mt-0.5 text-emerald-600 dark:text-emerald-400">{{ $todaySubmittedReports }} <span class="text-xs font-normal text-amber-600">/ {{ $todayDraftReports }} draft</span></div>
        </div>
        <div class="crm-card p-3.5">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Already Clients</div>
            <div class="font-display font-bold text-lg mt-0.5" style="color: var(--text-primary);">{{ $alreadyClientsCount }}</div>
        </div>
        <div class="crm-card p-3.5">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Follow-ups Due</div>
            <div class="font-display font-bold text-lg mt-0.5 text-amber-600 dark:text-amber-400">{{ $followUpsDue }}</div>
        </div>
        <div class="crm-card p-3.5">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Targets Achieved</div>
            <div class="font-display font-bold text-lg mt-0.5 text-[#365CF5]">{{ $targetsAchievedCount }} / {{ $activeTargets->count() }}</div>
        </div>
        <div class="crm-card p-3.5">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Active DNC</div>
            <div class="font-display font-bold text-lg mt-0.5 text-rose-600 dark:text-rose-400">{{ $dncRecordsCount }}</div>
        </div>
    </div>

    <!-- Charts Row: New vs Existing Revenue Trend + Lead Source Breakdown -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-8">
            <div class="flex items-center justify-between gap-2 mb-4">
                <div>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">6-Month Revenue Split: New Client vs Existing Client Upsell</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Payment-receipt-verified deals categorized for incentive calculation</p>
                </div>
                <span class="crm-badge badge-emerald">{{ $currency }}</span>
            </div>
            <div id="admin-revenue-split-chart" class="h-[290px]"></div>
        </div>

        <div class="crm-card p-5 lg:col-span-4">
            <div class="mb-4">
                <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Leads by Source</h2>
                <p class="text-xs" style="color: var(--text-muted);">Facebook, Instagram, Google Ads, Website &amp; Imports</p>
            </div>
            @if(count($charts['lead_sources']['labels'] ?? []) > 0)
                <div id="admin-lead-source-chart" class="h-[290px]"></div>
            @else
                <div class="h-[260px] flex flex-col items-center justify-center text-center" style="color: var(--text-muted);">
                    <i data-lucide="pie-chart" class="w-10 h-10 mb-2 opacity-40"></i>
                    <p class="text-sm font-medium">No leads recorded in this date range yet.</p>
                </div>
            @endif
        </div>
    </div>

    <!-- Unified Sales Team Performance Table -->
    <div class="crm-card overflow-hidden">
        <div class="p-5 border-b crm-border flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Sales Team Performance Breakdown</h2>
                <p class="text-xs" style="color: var(--text-muted);">Unified end-to-end performance (Leads, Calls, Meetings, New vs Existing Revenue)</p>
            </div>
            <a href="{{ route('reports.index') }}" class="btn-secondary text-xs py-1.5 px-3">Full Analytics Report</a>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Sales Person</th>
                        <th class="text-right">Leads</th>
                        <th class="text-right">Meetings Booked</th>
                        <th class="text-right">Meetings Held</th>
                        <th class="text-right">Deals Won</th>
                        <th class="text-right">New Client Rev</th>
                        <th class="text-right">Existing Client Rev</th>
                        <th class="text-right">Total Revenue</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($salesTeamRows as $row)
                        @php $m = $row['metrics']; @endphp
                        <tr>
                            <td>
                                <div class="flex items-center gap-2.5">
                                    <x-avatar :user="$row['user']" size="sm" />
                                    <div>
                                        <div class="font-semibold text-sm" style="color: var(--text-primary);">{{ $row['user']->name }}</div>
                                        <div class="text-[11px]" style="color: var(--text-muted);">{{ $row['user']->email }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-right font-semibold">{{ $m['leads_assigned'] ?? $m['leads_added'] ?? 0 }}</td>
                            <td class="text-right font-semibold">{{ $m['meetings_booked'] ?? 0 }}</td>
                            <td class="text-right font-semibold">{{ $m['meetings_attended'] ?? 0 }}</td>
                            <td class="text-right">
                                <span class="crm-badge badge-emerald">{{ $m['deals_won'] ?? 0 }}</span>
                            </td>
                            <td class="text-right text-xs font-semibold text-[#365CF5]">
                                {{ $currency }} {{ number_format($m['new_client_revenue'] ?? 0, 0) }}
                            </td>
                            <td class="text-right text-xs font-semibold text-teal-600 dark:text-teal-400">
                                {{ $currency }} {{ number_format($m['existing_client_revenue'] ?? 0, 0) }}
                            </td>
                            <td class="text-right font-bold" style="color: var(--text-primary);">
                                {{ $currency }} {{ number_format($m['approved_revenue'] ?? 0, 0) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-8 text-sm" style="color: var(--text-muted);">No Sales Persons active yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Bottom 3-Column Operational Feed -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Deals Awaiting Payment Receipt -->
        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Deals Awaiting Payment Receipt</h3>
                <a href="{{ route('deals.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">View all</a>
            </div>
            <div class="space-y-3">
                @forelse($pendingReceiptList as $deal)
                    <a href="{{ route('deals.show', $deal->id) }}" class="block p-3 rounded-xl border crm-border hover:border-[#365CF5]/50 transition-colors">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate" style="color: var(--text-primary);">{{ $deal->lead?->business_name ?? 'Deal #' . $deal->id }}</span>
                            <span class="crm-badge badge-amber text-[10px]">Receipt Pending</span>
                        </div>
                        <div class="mt-1 flex items-center justify-between text-xs" style="color: var(--text-muted);">
                            <span>{{ $deal->salesPerson?->name ?? $deal->closer?->name }} · {{ $deal->service?->name ?? 'Service' }}</span>
                            <strong class="text-emerald-600 dark:text-emerald-400">{{ $deal->currency }} {{ number_format($deal->deal_amount, 0) }}</strong>
                        </div>
                    </a>
                @empty
                    <p class="text-xs py-6 text-center" style="color: var(--text-muted);">No deals awaiting payment receipt.</p>
                @endforelse
            </div>
        </div>

        <!-- Recent Meetings (Online & Physical) -->
        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Recent Online &amp; Physical Meetings</h3>
                <a href="{{ route('meetings.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">View all</a>
            </div>
            <div class="space-y-3">
                @forelse($recentMeetings as $meeting)
                    <div class="p-3 rounded-xl border crm-border hover:border-[#365CF5]/50 transition-colors">
                        <a href="{{ route('meetings.show', $meeting->id) }}" class="block">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold text-sm truncate" style="color: var(--text-primary);">{{ $meeting->lead?->business_name ?? 'Meeting' }}</span>
                                <span class="crm-badge {{ $meeting->isPhysical() ? 'badge-amber' : ($meeting->isLegacyZoom() ? 'badge-slate' : 'badge-blue') }} text-[10px]">
                                    {{ $meeting->isPhysical() ? 'Physical' : ($meeting->isLegacyZoom() ? 'Zoom (Legacy)' : 'Google Meet') }}
                                </span>
                            </div>
                            <div class="mt-1 text-xs" style="color: var(--text-muted);">
                                {{ $meeting->scheduled_start_utc?->copy()->timezone('Asia/Karachi')->format('M d, h:i A') }} PKT · {{ $meeting->salesPerson?->name ?? $meeting->closer?->name }}
                            </div>
                        </a>
                        @if($meeting->isOnline() && $meeting->effective_join_url && $meeting->status === 'confirmed')
                            <div class="mt-2 pt-1.5 border-t crm-border flex items-center justify-between gap-2">
                                <a href="{{ route('meetings.join', $meeting->id) }}" target="_blank" rel="noopener" class="text-[11px] font-bold text-[#365CF5] hover:underline">
                                    {{ $meeting->isLegacyZoom() ? 'Join Zoom ↗' : 'Join Google Meet ↗' }}
                                </a>
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="text-xs py-6 text-center" style="color: var(--text-muted);">No meetings booked yet.</p>
                @endforelse
            </div>
        </div>

        <!-- Recent Daily EOD Reports -->
        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Latest Daily EOD Reports</h3>
                <a href="{{ route('daily_reports.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">View all</a>
            </div>
            <div class="space-y-3">
                @forelse($recentDailyReports as $report)
                    <a href="{{ route('daily_reports.show', $report->id) }}" class="block p-3 rounded-xl border crm-border hover:border-[#365CF5]/50 transition-colors">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate" style="color: var(--text-primary);">{{ $report->user?->name }}</span>
                            <span class="crm-badge {{ $report->isSubmitted() ? 'badge-emerald' : 'badge-amber' }} text-[10px]">
                                {{ ucfirst($report->status) }}
                            </span>
                        </div>
                        <div class="mt-1 flex items-center justify-between text-xs" style="color: var(--text-muted);">
                            <span>{{ $report->report_date->format('D, M d, Y') }}</span>
                            <span>Calls: {{ $report->metrics['calls'] ?? 0 }} · WA: {{ $report->metrics['whatsapp_followups'] ?? 0 }}</span>
                        </div>
                    </a>
                @empty
                    <p class="text-xs py-6 text-center" style="color: var(--text-muted);">No daily EOD reports generated yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const revTrend = @json($charts['revenue_trend']);
    const leadSources = @json($charts['lead_sources']);
    const currency = @json($currency);

    window.renderCrmChart('#admin-revenue-split-chart', (theme) => ({
        chart: { type: 'bar', height: 290, stacked: true },
        series: [
            { name: 'New Client Revenue', data: revTrend.new_client_revenue || [] },
            { name: 'Existing Client Upsell', data: revTrend.existing_client_revenue || [] },
        ],
        colors: ['#365CF5', '#13B8A6'],
        plotOptions: { bar: { borderRadius: 6, columnWidth: '46%' } },
        dataLabels: { enabled: false },
        xaxis: {
            categories: revTrend.labels || [],
            labels: { style: { colors: theme.textColor, fontSize: '11px' } },
        },
        yaxis: {
            labels: {
                style: { colors: theme.textColor, fontSize: '11px' },
                formatter: (v) => currency + ' ' + Math.round(v).toLocaleString(),
            },
        },
        grid: { borderColor: theme.gridColor, strokeDashArray: 4 },
        legend: { position: 'top', labels: { colors: theme.textColor } },
        tooltip: {
            theme: theme.mode,
            y: { formatter: (v) => currency + ' ' + Number(v).toLocaleString() },
        },
    }));

    if ((leadSources.labels || []).length > 0) {
        window.renderCrmChart('#admin-lead-source-chart', (theme) => ({
            chart: { type: 'donut', height: 290 },
            series: leadSources.counts || [],
            labels: leadSources.labels || [],
            colors: theme.palette,
            legend: { position: 'bottom', labels: { colors: theme.textColor } },
            dataLabels: { enabled: true, dropShadow: { enabled: false } },
            stroke: { width: 0 },
            tooltip: { theme: theme.mode },
        }));
    }
});
</script>
@endpush
