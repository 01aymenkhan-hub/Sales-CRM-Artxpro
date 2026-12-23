@extends('layouts.app')

@section('title', 'My Performance')
@section('header_title', 'My Performance Analytics')
@section('header_subtitle', 'Period-over-period growth comparison, target progress, conversion rate & verified history')

@section('content')
<x-achievement-celebration :celebrations="$celebrations ?? collect()" />

<div class="space-y-6 animate-fade-up">
    <!-- Period & User Selector Bar -->
    <div class="crm-filter-panel p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex flex-wrap items-center gap-2">
            @foreach(['current_week' => 'This Week', 'previous_week' => 'Last Week', 'current_month' => 'This Month', 'previous_month' => 'Last Month'] as $pKey => $pLabel)
                <a href="{{ route('performance.index', ['period' => $pKey, 'user_id' => request('user_id')]) }}"
                   class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition border {{ $report['period'] === $pKey ? 'gam-tab-active' : 'crm-border gam-tab-idle' }}"
                   style="{{ $report['period'] !== $pKey ? 'background-color: var(--bg-card); color: var(--text-secondary);' : '' }}">
                    {{ $pLabel }}
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('performance.index') }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="period" value="custom">
            @if(auth()->user()->isAdmin() && $teamUsers->isNotEmpty())
                <select name="user_id" onchange="this.form.period.value='{{ $report['period'] }}'; this.form.submit();" class="crm-select !w-auto text-xs py-1.5">
                    <option value="">Inspecting: {{ $targetUser->clean_name }}</option>
                    @foreach($teamUsers as $u)
                        @php
                            $uRole = \App\Models\User::roleBadgeMeta($u->role?->name, $u->name)['label'];
                            $uDisplay = $u->clean_name . ' · ' . $uRole;
                        @endphp
                        <option value="{{ $u->id }}" {{ $targetUser->id === $u->id ? 'selected' : '' }}>{{ $uDisplay }}</option>
                    @endforeach
                </select>
            @endif
            <input type="date" name="start_date" value="{{ $report['start']->toDateString() }}" class="crm-input !w-auto text-xs py-1.5">
            <span class="text-xs" style="color: var(--text-muted);">to</span>
            <input type="date" name="end_date" value="{{ $report['end']->toDateString() }}" class="crm-input !w-auto text-xs py-1.5">
            <button type="submit" class="btn-primary text-xs py-1.5 px-3">Filter</button>
        </form>
    </div>

    <!-- Personal KPI Cards with Period-over-Period Growth Deltas -->
    @php
        $curr = $report['current'];
        $prev = $report['previous'];
        $growth = $report['growth'];
        $standing = $report['standing'];
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        @if($targetUser->isCloser())
            @php
                $cards = [
                    ['Approved Revenue', '$' . number_format($curr['approved_deal_value'], 0), $growth['approved_deal_value'], 'badge-dollar-sign', 'text-emerald-500'],
                    ['Approved Deals Won', $curr['deals_won'], $growth['deals_won'], 'trophy', 'text-[#365CF5]'],
                    ['Meetings Attended', $curr['meetings_attended'], $growth['meetings_attended'], 'video', 'text-purple-500'],
                    ['Follow-up Calls', $curr['followup_meetings'], $growth['followup_meetings'], 'calendar-plus', 'text-teal-500'],
                    ['Win Conversion', $curr['conversion_rate'] . '%', $growth['conversion_rate'], 'trending-up', 'text-amber-500'],
                ];
            @endphp
        @else
            @php
                $cards = [
                    ['Meetings Booked', $curr['meetings_booked'], $growth['meetings_booked'], 'calendar-check', 'text-[#365CF5]'],
                    ['Leads Acquired', $curr['leads_added'], $growth['leads_added'], 'users', 'text-teal-500'],
                    ['Leads Contacted', $curr['leads_contacted'], $growth['leads_contacted'], 'phone-call', 'text-purple-500'],
                    ['Follow-ups Done', $curr['followups_completed'], $growth['followups_completed'], 'check-circle-2', 'text-emerald-500'],
                    ['Booking Conv.', $curr['conversion_rate'] . '%', $growth['conversion_rate'], 'trending-up', 'text-amber-500'],
                ];
            @endphp
        @endif

        @foreach($cards as [$label, $val, $delta, $icon, $iconColor])
            <div class="crm-card crm-card-hover p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold" style="color: var(--text-muted);">{{ $label }}</span>
                    <i data-lucide="{{ $icon }}" class="w-4 h-4 {{ $iconColor }}"></i>
                </div>
                <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);">{{ $val }}</div>
                <div class="mt-2 flex items-center gap-1.5 text-[11px]">
                    <span class="crm-badge {{ $delta >= 0 ? 'badge-emerald' : 'badge-rose' }}">
                        {{ $delta >= 0 ? '+' : '' }}{{ $delta }}%
                    </span>
                    <span style="color: var(--text-muted);">vs prior period</span>
                </div>
            </div>
        @endforeach
    </div>

    <!-- Trend Chart + Leaderboard Position & Achievements -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-8">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base">Performance Trend — {{ $report['period_label'] }}</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Verified activity breakdown over selected window</p>
                </div>
            </div>
            <div id="my-performance-chart" class="min-h-[280px]"></div>
        </div>

        <div class="space-y-5 lg:col-span-4">
            <!-- Leaderboard Standing Card -->
            <div class="crm-card gam-spotlight-dark p-5 bg-gradient-to-br from-[#0F1A38] to-[#1E3168] text-white border-0">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-amber-300">Leaderboard Position</span>
                    <a href="{{ route('leaderboard.index') }}" class="text-xs text-blue-200 hover:text-white underline">View Board</a>
                </div>
                <div class="grid grid-cols-2 gap-4 mt-4">
                    <div class="p-3 rounded-xl bg-white/10">
                        <div class="text-[11px] text-blue-200">{{ ucfirst($standing['role_board']) }} Rank</div>
                        <div class="font-display font-extrabold text-2xl mt-0.5">{{ $standing['role_rank'] ? '#' . $standing['role_rank'] : '—' }}</div>
                        <div class="text-[10px] text-blue-200/80">of {{ $standing['role_total'] }} peers</div>
                    </div>
                    <div class="p-3 rounded-xl bg-white/10">
                        <div class="text-[11px] text-blue-200">Overall Team</div>
                        <div class="font-display font-extrabold text-2xl mt-0.5">{{ $standing['overall_rank'] ? '#' . $standing['overall_rank'] : '—' }}</div>
                        <div class="text-[10px] text-amber-300">Score: {{ $standing['performance_score'] }}</div>
                    </div>
                </div>
            </div>

            <!-- Achievements Summary -->
            <div class="crm-card p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-display font-bold text-sm">Earned Achievements</h3>
                    <a href="{{ route('achievements.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">All ({{ $report['achievements']['unlocked_count'] }}/{{ $report['achievements']['total_count'] }})</a>
                </div>
                <div class="flex flex-wrap gap-2">
                    @forelse($report['achievements']['items']->where('unlocked', true) as $badge)
                        <span class="crm-badge badge-purple">
                            <i data-lucide="{{ $badge['achievement']->icon }}" class="w-3.5 h-3.5"></i>
                            {{ $badge['achievement']->title }}
                        </span>
                    @empty
                        <p class="text-xs" style="color: var(--text-muted);">No achievements unlocked yet. Keep hitting verified milestones!</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Active Targets + Missed Targets + Activity History -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-6 space-y-5">
            <div>
                <h3 class="font-display font-bold text-base mb-3">Active Target Progress</h3>
                <div class="space-y-3">
                    @forelse($report['active_targets'] as $t)
                        @php $p = $t->progress; @endphp
                        <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                            <div class="flex justify-between text-xs font-semibold mb-1.5">
                                <span>{{ $t->title }}</span>
                                <span class="{{ $p['is_achieved'] ? 'text-emerald-500' : 'gam-accent-text' }}">{{ $p['percentage'] }}%</span>
                            </div>
                            <div class="gam-bar-track !h-2">
                                <div class="gam-bar-fill {{ $p['is_achieved'] ? 'bg-emerald-500' : '' }}" data-progress-width="{{ $p['capped_percentage'] }}%"></div>
                            </div>
                            <div class="flex justify-between text-[11px] mt-1" style="color: var(--text-muted);">
                                <span>{{ $p['current'] }} / {{ $p['target'] }}</span>
                                <span>Ends {{ $t->period_end->format('M d, Y') }}</span>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs" style="color: var(--text-muted);">No active targets in progress.</p>
                    @endforelse
                </div>
            </div>

            @if($report['missed_targets']->isNotEmpty())
                <div class="pt-4 border-t crm-border">
                    <h3 class="font-display font-bold text-sm text-rose-500 mb-3 flex items-center gap-1.5">
                        <i data-lucide="alert-triangle" class="w-4 h-4"></i> Missed Past Targets ({{ $report['missed_targets']->count() }})
                    </h3>
                    <div class="space-y-2.5">
                        @foreach($report['missed_targets'] as $mt)
                            @php $p = $mt->progress; @endphp
                            <div class="p-3 rounded-xl bg-rose-50/60 dark:bg-rose-950/25 border border-rose-200 dark:border-rose-900/60 flex items-center justify-between text-xs">
                                <div>
                                    <div class="font-semibold text-rose-900 dark:text-rose-200">{{ $mt->title }}</div>
                                    <div class="text-[11px] text-rose-700/80 dark:text-rose-300/80">Ended {{ $mt->period_end->format('M d, Y') }}</div>
                                </div>
                                <span class="font-bold text-rose-600 dark:text-rose-400">{{ $p['current'] }}/{{ $p['target'] }} ({{ $p['percentage'] }}%)</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="crm-card overflow-hidden lg:col-span-6">
            <div class="p-4 border-b crm-border">
                <h3 class="font-display font-bold text-base">Recent Activity History</h3>
            </div>
            <div class="divide-y crm-border max-h-[420px] overflow-y-auto">
                @forelse($report['recent_activities'] as $act)
                    <div class="p-4 flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="crm-badge badge-blue">{{ ucfirst(str_replace('_', ' ', $act->activity_type)) }}</span>
                                <span class="font-semibold text-sm truncate">{{ $act->lead?->business_name ?? 'Lead' }}</span>
                            </div>
                            <p class="text-xs mt-1" style="color: var(--text-secondary);">{{ $act->notes }}</p>
                        </div>
                        <span class="text-[11px] flex-shrink-0" style="color: var(--text-muted);">{{ $act->contact_date?->format('M d, g:i A') }}</span>
                    </div>
                @empty
                    <div class="p-8 text-center text-xs" style="color: var(--text-muted);">No contact activities logged in this period.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const trend = @json($report['trend']);
    const isCloser = @json($targetUser->isCloser());

    window.renderCrmChart('#my-performance-chart', (t) => ({
        chart: { type: 'area', height: 280 },
        series: [
            { name: isCloser ? 'Approved Deal Value ($)' : 'Meetings Booked', data: trend.primary },
            { name: isCloser ? 'Meetings Attended' : 'Leads Added', type: 'line', data: trend.secondary }
        ],
        colors: t.themeName === 'gamification' ? ['#60A5FA', '#F5C76B'] : ['#365CF5', '#13B8A6'],
        stroke: { curve: 'smooth', width: [2.5, 2.5] },
        fill: { type: ['gradient', 'solid'], gradient: { opacityFrom: 0.3, opacityTo: 0.03 } },
        xaxis: { categories: trend.labels, labels: { style: { colors: t.textColor, fontSize: '11px' } } },
        yaxis: { labels: { style: { colors: t.textColor }, formatter: (v) => Math.round(v).toLocaleString() } },
        grid: { borderColor: t.gridColor, strokeDashArray: 4 },
        legend: { labels: { colors: t.textColor } },
        tooltip: { theme: t.mode },
        dataLabels: { enabled: false }
    }));
});
</script>
@endpush
