@extends('layouts.app')

@section('title', 'My Performance')
@section('header_title', 'My Performance Analytics')
@section('header_subtitle', 'Period-over-period growth comparison, New vs Existing revenue split, target progress & milestones')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Period & User Selector Bar -->
    <div class="crm-card p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            @foreach(['current_week' => 'This Week', 'previous_week' => 'Last Week', 'current_month' => 'This Month', 'previous_month' => 'Last Month'] as $pKey => $pLabel)
                <a href="{{ route('performance.index', ['period' => $pKey, 'user_id' => request('user_id')]) }}"
                   class="px-3 py-1.5 h-9 inline-flex items-center rounded-xl text-xs font-semibold transition border whitespace-nowrap {{ $report['period'] === $pKey ? 'bg-[#365CF5] text-white border-[#365CF5]' : 'crm-border hover:border-[#365CF5]/50' }}"
                   style="{{ $report['period'] !== $pKey ? 'background-color: var(--bg-card-subtle); color: var(--text-secondary);' : '' }}">
                    {{ $pLabel }}
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('performance.index') }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="period" value="custom">
            @if(auth()->user()->isAdmin() && $teamUsers->isNotEmpty())
                <select name="user_id" onchange="this.form.period.value='{{ $report['period'] }}'; this.form.submit();" class="crm-select !w-auto text-xs py-2 h-9">
                    <option value="">Inspecting: {{ $targetUser->clean_name }}</option>
                    @foreach($teamUsers as $u)
                        <option value="{{ $u->id }}" {{ $targetUser->id === $u->id ? 'selected' : '' }}>{{ $u->clean_name }} · {{ $u->short_role_label }}</option>
                    @endforeach
                </select>
            @endif
            <div class="inline-flex items-center gap-1.5">
                <input type="date" name="start_date" value="{{ $report['start']->toDateString() }}" class="crm-input !w-auto text-xs py-2 h-9">
                <span class="text-xs" style="color: var(--text-muted);">to</span>
                <input type="date" name="end_date" value="{{ $report['end']->toDateString() }}" class="crm-input !w-auto text-xs py-2 h-9">
            </div>
            <button type="submit" class="btn-primary text-xs py-2 px-3.5 h-9 cursor-pointer">Filter</button>
        </form>
    </div>

    <!-- Personal KPI Cards with New vs Existing Revenue Split -->
    @php
        $curr = $report['current'];
        $growth = $report['growth'];
        $standing = $report['standing'];
        $currency = \App\Models\SystemSetting::get('default_currency', 'PKR');
        $cards = [
            ['Total Won Revenue', $currency . ' ' . number_format($curr['approved_deal_value'] ?? 0, 0), $growth['approved_deal_value'] ?? 0, 'banknote', 'text-emerald-500'],
            ['New Client Revenue', $currency . ' ' . number_format($curr['new_client_revenue'] ?? 0, 0), $growth['new_client_revenue'] ?? 0, 'user-plus', 'text-[#365CF5]'],
            ['Existing Client Upsell', $currency . ' ' . number_format($curr['existing_client_revenue'] ?? 0, 0), $growth['existing_client_revenue'] ?? 0, 'repeat', 'text-teal-500'],
            ['Deals Won', $curr['deals_won'] ?? 0, $growth['deals_won'] ?? 0, 'trophy', 'text-amber-500'],
            ['Meetings Booked / Held', ($curr['meetings_booked'] ?? 0) . ' / ' . ($curr['meetings_attended'] ?? 0), $growth['meetings_booked'] ?? 0, 'calendar-check', 'text-sky-500'],
        ];
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        @foreach($cards as [$label, $val, $delta, $icon, $iconColor])
            <div class="crm-card crm-card-hover p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold" style="color: var(--text-muted);">{{ $label }}</span>
                    <i data-lucide="{{ $icon }}" class="w-4 h-4 {{ $iconColor }}"></i>
                </div>
                <div class="font-display font-extrabold text-xl mt-2" style="color: var(--text-primary);">{{ $val }}</div>
                <div class="mt-2 flex items-center gap-1.5 text-[11px]">
                    <span class="crm-badge {{ $delta >= 0 ? 'badge-emerald' : 'badge-rose' }}">
                        {{ $delta >= 0 ? '+' : '' }}{{ $delta }}%
                    </span>
                    <span style="color: var(--text-muted);">vs prior period</span>
                </div>
            </div>
        @endforeach
    </div>

    <!-- Trend Chart + Leaderboard Standing & Milestones -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-8">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base">Performance Trend — {{ $report['period_label'] }}</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Verified revenue &amp; meetings over selected window</p>
                </div>
            </div>
            <div id="my-performance-chart" class="min-h-[280px]"></div>
        </div>

        <div class="space-y-5 lg:col-span-4">
            <div class="crm-card p-5 bg-gradient-to-br from-[#0F1A38] to-[#1E3168] text-white border-0">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-amber-300">Leaderboard Standing</span>
                    <a href="{{ route('leaderboard.index') }}" class="text-xs text-blue-200 hover:text-white underline">View Board</a>
                </div>
                <div class="grid grid-cols-2 gap-4 mt-4">
                    <div class="p-3 rounded-xl bg-white/10">
                        <div class="text-[11px] text-blue-200">Sales Team Rank</div>
                        <div class="font-display font-extrabold text-2xl mt-0.5">{{ ($standing['role_rank'] ?? null) ? '#' . $standing['role_rank'] : '—' }}</div>
                        <div class="text-[10px] text-blue-200/80">of {{ $standing['role_total'] ?? 0 }} reps</div>
                    </div>
                    <div class="p-3 rounded-xl bg-white/10">
                        <div class="text-[11px] text-blue-200">Performance Index</div>
                        <div class="font-display font-extrabold text-2xl mt-0.5">{{ $standing['performance_score'] ?? 0 }}</div>
                        <div class="text-[10px] text-amber-300">Verified metrics</div>
                    </div>
                </div>
            </div>

            <div class="crm-card p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-display font-bold text-sm">Unlocked Milestones</h3>
                    <a href="{{ route('achievements.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">All ({{ $report['achievements']['unlocked_count'] }}/{{ $report['achievements']['total_count'] }})</a>
                </div>
                <div class="flex flex-wrap gap-2">
                    @forelse($report['achievements']['items']->where('unlocked', true) as $badge)
                        <span class="crm-badge badge-blue">
                            <i data-lucide="{{ $badge['achievement']->icon }}" class="w-3.5 h-3.5"></i>
                            {{ $badge['achievement']->title }}
                        </span>
                    @empty
                        <p class="text-xs" style="color: var(--text-muted);">Milestones unlock automatically as you book meetings and close deals.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Active Targets & Recent Activity -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-6 space-y-4">
            <h3 class="font-display font-bold text-base">Active Target Progress</h3>
            <div class="space-y-3">
                @forelse($report['active_targets'] as $t)
                    @php $p = $t->progress; @endphp
                    <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                        <div class="flex justify-between text-xs font-semibold mb-1.5">
                            <span>{{ $t->title }}</span>
                            <span class="{{ $p['is_achieved'] ? 'text-emerald-500' : 'text-[#365CF5]' }}">{{ $p['percentage'] }}%</span>
                        </div>
                        <div class="h-2 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                            <div class="h-full rounded-full {{ $p['is_achieved'] ? 'bg-emerald-500' : 'bg-[#365CF5]' }}" style="width: {{ min(100, (int) $p['capped_percentage']) }}%"></div>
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

        <div class="crm-card overflow-hidden lg:col-span-6">
            <div class="p-4 border-b crm-border">
                <h3 class="font-display font-bold text-base">Recent Activity History</h3>
            </div>
            <div class="divide-y crm-border max-h-[380px] overflow-y-auto">
                @forelse($report['recent_activities'] as $act)
                    <div class="p-4 flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="crm-badge badge-blue">{{ ucfirst(str_replace('_', ' ', $act->activity_type)) }}</span>
                                <span class="font-semibold text-sm truncate">{{ $act->lead?->business_name ?? 'Lead' }}</span>
                            </div>
                            <p class="text-xs mt-1" style="color: var(--text-secondary);">{{ $act->notes }}</p>
                        </div>
                        <span class="text-[11px] flex-shrink-0" style="color: var(--text-muted);">{{ $act->contact_date?->copy()->timezone('Asia/Karachi')->format('M d, g:i A') }}</span>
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
    const currency = @json($currency);

    window.renderCrmChart('#my-performance-chart', (t) => ({
        chart: { type: 'area', height: 280 },
        series: [
            { name: 'Won Revenue (' + currency + ')', data: trend.primary || [] },
            { name: 'Meetings Booked', type: 'line', data: trend.secondary || [] }
        ],
        colors: ['#365CF5', '#13B8A6'],
        stroke: { curve: 'smooth', width: [2.5, 2.5] },
        fill: { type: ['gradient', 'solid'], gradient: { opacityFrom: 0.3, opacityTo: 0.03 } },
        xaxis: { categories: trend.labels || [], labels: { style: { colors: t.textColor, fontSize: '11px' } } },
        yaxis: { labels: { style: { colors: t.textColor }, formatter: (v) => Math.round(v).toLocaleString() } },
        grid: { borderColor: t.gridColor, strokeDashArray: 4 },
        legend: { labels: { colors: t.textColor } },
        tooltip: { theme: t.mode },
        dataLabels: { enabled: false }
    }));
});
</script>
@endpush
