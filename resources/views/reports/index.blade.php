@extends('layouts.app')

@section('title', 'Reports & Exports')
@section('header_title', 'Performance Reports & Exports')
@section('header_subtitle', 'Real database analytics with audited CSV & printable PDF executive exports')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Date Filter & Export Toolbar -->
    <div class="crm-filter-panel p-5 flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <form method="GET" action="{{ route('reports.index') }}" class="flex flex-wrap items-center gap-2.5">
            <div class="flex items-center gap-2">
                <label class="text-xs font-semibold" style="color: var(--text-muted);">From</label>
                <input type="date" name="start_date" value="{{ $startDate->toDateString() }}" class="crm-input !w-auto text-xs py-1.5">
            </div>
            <div class="flex items-center gap-2">
                <label class="text-xs font-semibold" style="color: var(--text-muted);">To</label>
                <input type="date" name="end_date" value="{{ $endDate->toDateString() }}" class="crm-input !w-auto text-xs py-1.5">
            </div>
            <button type="submit" class="btn-primary text-xs py-2">Apply Range</button>
        </form>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('reports.periodic') }}" class="btn-secondary text-xs py-2 border-[#365CF5]/40 text-[#365CF5]">
                <i data-lucide="calendar-range" class="w-4 h-4"></i> Daily / Weekly / Monthly Reports
            </a>
            <a href="{{ route('reports.print', ['start_date' => $startDate->toDateString(), 'end_date' => $endDate->toDateString()]) }}" target="_blank" class="btn-secondary text-xs py-2">
                <i data-lucide="printer" class="w-4 h-4 text-[#365CF5]"></i> Print / Save PDF
            </a>

            <!-- Multi-Report CSV Export Dropdown Form -->
            <form method="GET" action="{{ route('reports.export') }}" class="flex items-center gap-1.5">
                <input type="hidden" name="start_date" value="{{ $startDate->toDateString() }}">
                <input type="hidden" name="end_date" value="{{ $endDate->toDateString() }}">
                <select name="type" class="crm-select !w-auto text-xs py-2">
                    @if(auth()->user()->isAdmin() || auth()->user()->isCloser())
                        <option value="closers">Closer Performance CSV</option>
                    @endif
                    @if(auth()->user()->isAdmin() || auth()->user()->isBooker())
                        <option value="bookers">Booker Performance CSV</option>
                    @endif
                    <option value="leads">Leads Report CSV</option>
                    <option value="meetings">Meetings & Attendance CSV</option>
                    @if(auth()->user()->isAdmin() || auth()->user()->isCloser())
                        <option value="deals">Deal Closures CSV</option>
                    @endif
                    <option value="leaderboard">Leaderboard CSV</option>
                    @if(auth()->user()->isAdmin())
                        <option value="targets">Targets Achievement CSV</option>
                        <option value="dnc">Global DNC Registry CSV</option>
                        <option value="already_clients">Already Clients CSV</option>
                    @endif
                </select>
                <button type="submit" class="btn-success text-xs py-2">
                    <i data-lucide="download" class="w-4 h-4"></i> Export CSV
                </button>
            </form>
        </div>
    </div>

    <!-- Overall Summary KPIs -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="crm-card p-5">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Leads in Period</span>
            <div class="font-display font-extrabold text-3xl mt-1" data-countup="{{ $overallStats['total_leads'] }}">{{ $overallStats['total_leads'] }}</div>
        </div>
        <div class="crm-card p-5">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Verified Meetings</span>
            <div class="font-display font-extrabold text-3xl mt-1 text-[#365CF5]" data-countup="{{ $overallStats['total_meetings'] }}">{{ $overallStats['total_meetings'] }}</div>
        </div>
        <div class="crm-card p-5">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Approved Deals Won</span>
            <div class="font-display font-extrabold text-3xl mt-1 text-purple-600 dark:text-purple-400" data-countup="{{ $overallStats['total_deals_won'] }}">{{ $overallStats['total_deals_won'] }}</div>
        </div>
        <div class="crm-card p-5">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Approved Revenue</span>
            <div class="font-display font-extrabold text-3xl mt-1 text-emerald-600 dark:text-emerald-400" data-countup="{{ $overallStats['total_revenue'] }}" data-prefix="$" data-decimals="0">${{ number_format($overallStats['total_revenue'], 0) }}</div>
        </div>
    </div>

    <!-- Real Visual Analytics Chart -->
    @if(auth()->user()->isAdmin())
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-base mb-1">Booker Outreach vs Meetings Booked</h3>
                <p class="text-xs mb-4" style="color: var(--text-muted);">Selected window comparison across active Bookers</p>
                <div id="report-booker-chart" class="min-h-[260px]"></div>
            </div>
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-base mb-1">Closer Approved Revenue</h3>
                <p class="text-xs mb-4" style="color: var(--text-muted);">Admin-approved revenue generated by each Closer</p>
                <div id="report-closer-chart" class="min-h-[260px]"></div>
            </div>
        </div>
    @endif

    <!-- Booker Performance Breakdown Table -->
    @if($bookers->isNotEmpty())
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h3 class="font-display font-bold text-sm">Meeting Booker Performance Report</h3>
                <span class="text-xs" style="color: var(--text-muted);">{{ $startDate->format('M d, Y') }} – {{ $endDate->format('M d, Y') }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Booker</th>
                            <th>Leads Added</th>
                            <th>Contacted</th>
                            <th>Meetings Booked</th>
                            <th>Meetings Held</th>
                            <th>No-Shows</th>
                            <th>Conversion %</th>
                        </tr>
                    </thead>
                    <tbody data-mobile-load-more="4">
                        @foreach($bookers as $b)
                            <tr>
                                <td class="font-semibold"><x-user-name :user="$b['user']" role="booker" size="xs" /></td>
                                <td>{{ $b['total_leads'] }}</td>
                                <td>{{ $b['contacted_leads'] }}</td>
                                <td class="font-bold text-[#365CF5]">{{ $b['meetings_booked'] }}</td>
                                <td class="text-emerald-600 dark:text-emerald-400 font-semibold">{{ $b['meetings_held'] }}</td>
                                <td class="text-rose-500">{{ $b['no_shows'] }} ({{ $b['no_show_rate'] }}%)</td>
                                <td><span class="crm-badge badge-teal">{{ $b['conversion_rate'] }}%</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- Closer Performance Breakdown Table -->
    @if($closers->isNotEmpty())
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h3 class="font-display font-bold text-sm">Closer Performance & Revenue Report</h3>
                <span class="text-xs" style="color: var(--text-muted);">Deals count only after Admin approval</span>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Closer</th>
                            <th>1st Meetings</th>
                            <th>Follow-ups</th>
                            <th>Held</th>
                            <th>Submitted</th>
                            <th>Approved Won</th>
                            <th>Approved Revenue</th>
                            <th>Close Rate %</th>
                        </tr>
                    </thead>
                    <tbody data-mobile-load-more="4">
                        @foreach($closers as $c)
                            <tr>
                                <td class="font-semibold"><x-user-name :user="$c['user']" role="closer" size="xs" /></td>
                                <td>{{ $c['first_meetings'] }}</td>
                                <td>{{ $c['follow_up_meetings'] }}</td>
                                <td>{{ $c['meetings_held'] }}</td>
                                <td>{{ $c['deals_submitted'] }}</td>
                                <td class="font-bold text-emerald-600 dark:text-emerald-400">{{ $c['deals_approved'] }}</td>
                                <td class="font-display font-extrabold text-emerald-600 dark:text-emerald-400">${{ number_format($c['total_revenue'], 2) }}</td>
                                <td><span class="crm-badge badge-purple">{{ $c['deal_conversion_rate'] }}%</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
@if(auth()->user()->isAdmin())
<script>
document.addEventListener('DOMContentLoaded', function() {
    const rCharts = @json($charts);

    if (rCharts.booker_comparison && rCharts.booker_comparison.labels.length) {
        window.renderCrmChart('#report-booker-chart', (t) => ({
            chart: { type: 'bar', height: 260 },
            series: [
                { name: 'Leads Added', data: rCharts.booker_comparison.leads },
                { name: 'Meetings Booked', data: rCharts.booker_comparison.booked }
            ],
            colors: ['#365CF5', '#13B8A6'],
            plotOptions: { bar: { borderRadius: 5, columnWidth: '50%' } },
            xaxis: { categories: rCharts.booker_comparison.labels, labels: { style: { colors: t.textColor, fontSize: '11px' } } },
            yaxis: { labels: { style: { colors: t.textColor }, formatter: (v) => Math.round(v) } },
            grid: { borderColor: t.gridColor, strokeDashArray: 4 },
            legend: { labels: { colors: t.textColor } },
            tooltip: { theme: t.mode },
            dataLabels: { enabled: false }
        }));
    }

    if (rCharts.closer_comparison && rCharts.closer_comparison.labels.length) {
        window.renderCrmChart('#report-closer-chart', (t) => ({
            chart: { type: 'bar', height: 260 },
            series: [{ name: 'Approved Revenue ($)', data: rCharts.closer_comparison.revenue }],
            colors: ['#7C5CFC'],
            plotOptions: { bar: { borderRadius: 6, columnWidth: '45%' } },
            xaxis: { categories: rCharts.closer_comparison.labels, labels: { style: { colors: t.textColor, fontSize: '11px' } } },
            yaxis: { labels: { style: { colors: t.textColor }, formatter: (v) => '$' + Math.round(v).toLocaleString() } },
            grid: { borderColor: t.gridColor, strokeDashArray: 4 },
            tooltip: { theme: t.mode },
            dataLabels: { enabled: false }
        }));
    }
});
</script>
@endif
@endpush
