@extends('layouts.app')

@section('title', 'Reports & Exports')
@section('header_title', 'Performance Reports & Exports')
@section('header_subtitle', 'New vs Existing Client Revenue Split, Sales Team Analytics, CSV Exports & Printable PDF')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Date Filter & Quick Actions Toolbar (Clean 2-Row Balanced Layout) -->
    <div class="crm-card p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <!-- Left: Single-Line Date Range Filter -->
            <form method="GET" action="{{ route('reports.index') }}" class="flex flex-wrap items-center gap-2">
                <div class="inline-flex items-center gap-1.5">
                    <label class="text-xs font-semibold whitespace-nowrap" style="color: var(--text-muted);">From</label>
                    <input type="date" name="start_date" value="{{ $startDate->toDateString() }}" class="crm-input !w-auto text-xs py-2 h-9">
                </div>
                <div class="inline-flex items-center gap-1.5">
                    <label class="text-xs font-semibold whitespace-nowrap" style="color: var(--text-muted);">To</label>
                    <input type="date" name="end_date" value="{{ $endDate->toDateString() }}" class="crm-input !w-auto text-xs py-2 h-9">
                </div>
                <button type="submit" class="btn-primary text-xs py-2 px-4 h-9 cursor-pointer whitespace-nowrap">Apply Range</button>
            </form>

            <!-- Right: Clean Export CSV Control -->
            <form method="GET" action="{{ route('reports.export') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="start_date" value="{{ $startDate->toDateString() }}">
                <input type="hidden" name="end_date" value="{{ $endDate->toDateString() }}">
                <select name="type" class="crm-select !w-auto min-w-[210px] text-xs py-2 h-9">
                    <option value="sales_team">Sales Team Performance CSV</option>
                    <option value="leads">Leads Report CSV</option>
                    <option value="meetings">Meetings (Online/Physical) CSV</option>
                    <option value="deals">Deals &amp; Revenue Split CSV</option>
                    <option value="leaderboard">Leaderboard CSV</option>
                    <option value="already_clients">Already Clients CSV</option>
                    @if(auth()->user()->isAdmin())
                        <option value="targets">Targets Achievement CSV</option>
                        <option value="dnc">Global DNC Registry CSV</option>
                    @endif
                </select>
                <button type="submit" class="btn-success text-xs py-2 px-4 h-9 cursor-pointer whitespace-nowrap">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i> Export CSV
                </button>
            </form>
        </div>

        <!-- Secondary Quick Links Strip -->
        <div class="pt-3 border-t crm-border flex flex-wrap items-center justify-between gap-2">
            <span class="text-[11px] font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Quick Report Views</span>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('daily_reports.index') }}" class="btn-secondary text-xs py-1.5 px-3 h-8">
                    <i data-lucide="clipboard-list" class="w-3.5 h-3.5 text-amber-500"></i> Daily 6:30 PM EOD Reports
                </a>
                <a href="{{ route('reports.periodic') }}" class="btn-secondary text-xs py-1.5 px-3 h-8">
                    <i data-lucide="calendar-range" class="w-3.5 h-3.5 text-[#365CF5]"></i> Periodic Reports
                </a>
                <a href="{{ route('reports.print', ['start_date' => $startDate->toDateString(), 'end_date' => $endDate->toDateString()]) }}" target="_blank" class="btn-secondary text-xs py-1.5 px-3 h-8">
                    <i data-lucide="printer" class="w-3.5 h-3.5 text-[#365CF5]"></i> Print / PDF
                </a>
            </div>
        </div>
    </div>

    <!-- Overall Summary KPIs (With New vs Existing Client Revenue Split) -->
    <div class="grid grid-cols-2 lg:grid-cols-6 gap-4">
        <div class="crm-card p-4">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Leads in Period</span>
            <div class="font-display font-extrabold text-2xl mt-1">{{ $overallStats['total_leads'] }}</div>
        </div>
        <div class="crm-card p-4">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Meetings</span>
            <div class="font-display font-extrabold text-2xl mt-1 text-[#365CF5]">{{ $overallStats['total_meetings'] }}</div>
        </div>
        <div class="crm-card p-4">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Deals Won</span>
            <div class="font-display font-extrabold text-2xl mt-1 text-emerald-600 dark:text-emerald-400">{{ $overallStats['total_deals_won'] }}</div>
        </div>
        <div class="crm-card p-4 border-l-4 border-l-[#365CF5]">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">New Client Rev</span>
            <div class="font-display font-extrabold text-xl mt-1 text-[#365CF5]">{{ $currency }} {{ number_format($overallStats['new_client_revenue'], 0) }}</div>
        </div>
        <div class="crm-card p-4 border-l-4 border-l-teal-500">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Existing Client Rev</span>
            <div class="font-display font-extrabold text-xl mt-1 text-teal-600 dark:text-teal-400">{{ $currency }} {{ number_format($overallStats['existing_client_revenue'], 0) }}</div>
        </div>
        <div class="crm-card p-4 border-l-4 border-l-emerald-500">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Total Revenue</span>
            <div class="font-display font-extrabold text-xl mt-1 text-emerald-600 dark:text-emerald-400">{{ $currency }} {{ number_format($overallStats['total_revenue'], 0) }}</div>
        </div>
    </div>

    @if(auth()->user()->isAdmin() && !empty($charts['sales_team_comparison']['labels']))
        <div class="crm-card p-5">
            <h3 class="font-display font-bold text-base mb-1">Sales Team Revenue Comparison (New Client vs Existing Client)</h3>
            <p class="text-xs mb-4" style="color: var(--text-muted);">Payment-receipt-verified revenue split per Sales Person</p>
            <div id="report-team-rev-chart" class="min-h-[270px]"></div>
        </div>
    @endif

    <!-- Unified Sales Team Performance Breakdown Table -->
    <div class="crm-card overflow-hidden">
        <div class="p-4 border-b crm-border flex items-center justify-between">
            <h3 class="font-display font-bold text-sm">Sales Team Performance Report</h3>
            <span class="text-xs" style="color: var(--text-muted);">{{ $startDate->format('M d, Y') }} – {{ $endDate->format('M d, Y') }}</span>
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
                        <th class="text-right">Conv. %</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($salesTeamStats as $row)
                        <tr>
                            <td class="font-semibold"><x-user-name :user="$row['user']" size="xs" /></td>
                            <td class="text-right">{{ $row['total_leads'] }}</td>
                            <td class="text-right font-semibold text-[#365CF5]">{{ $row['meetings_booked'] }}</td>
                            <td class="text-right">{{ $row['meetings_held'] }}</td>
                            <td class="text-right font-bold text-emerald-600">{{ $row['deals_won'] }}</td>
                            <td class="text-right text-xs font-semibold text-[#365CF5]">{{ $currency }} {{ number_format($row['new_client_revenue'], 0) }}</td>
                            <td class="text-right text-xs font-semibold text-teal-600">{{ $currency }} {{ number_format($row['existing_client_revenue'], 0) }}</td>
                            <td class="text-right font-extrabold text-emerald-600">{{ $currency }} {{ number_format($row['total_revenue'], 0) }}</td>
                            <td class="text-right"><span class="crm-badge badge-teal">{{ $row['conversion_rate'] }}%</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center py-8 text-xs" style="color: var(--text-muted);">No sales records in this date window.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@if(auth()->user()->isAdmin() && !empty($charts['sales_team_comparison']['labels']))
<script>
document.addEventListener('DOMContentLoaded', function() {
    const teamComp = @json($charts['sales_team_comparison']);
    const currency = @json($currency);

    window.renderCrmChart('#report-team-rev-chart', (t) => ({
        chart: { type: 'bar', height: 270, stacked: true },
        series: [
            { name: 'New Client Revenue', data: teamComp.new_revenue || [] },
            { name: 'Existing Client Upsell', data: teamComp.existing_revenue || [] }
        ],
        colors: ['#365CF5', '#13B8A6'],
        plotOptions: { bar: { borderRadius: 5, columnWidth: '45%' } },
        xaxis: { categories: teamComp.labels || [], labels: { style: { colors: t.textColor, fontSize: '11px' } } },
        yaxis: { labels: { style: { colors: t.textColor }, formatter: (v) => currency + ' ' + Math.round(v).toLocaleString() } },
        grid: { borderColor: t.gridColor, strokeDashArray: 4 },
        legend: { labels: { colors: t.textColor } },
        tooltip: { theme: t.mode },
        dataLabels: { enabled: false }
    }));
});
</script>
@endif
@endpush
