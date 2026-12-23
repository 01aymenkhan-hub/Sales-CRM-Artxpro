@extends('layouts.app')

@section('title', 'Company Leaderboard')
@section('header_title', 'Performance Leaderboard')
@section('header_subtitle', 'Verified CRM activity rankings — normalized role scoring across Bookers and Closers')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Board Switcher & Period Filter Bar -->
    <div class="crm-filter-panel p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <!-- 3 Board Views -->
        <div class="inline-flex p-1 rounded-xl crm-subtle border crm-border self-start">
            @foreach(['overall' => ['Overall Team', 'layers'], 'booker' => ['Bookers', 'calendar-check'], 'closer' => ['Closers', 'badge-dollar-sign']] as $bKey => [$bLabel, $bIcon])
                <a href="{{ route('leaderboard.index', ['board' => $bKey, 'period' => $period, 'start_date' => request('start_date'), 'end_date' => request('end_date')]) }}"
                   class="px-3.5 py-2 rounded-lg text-xs font-bold inline-flex items-center gap-1.5 transition-all {{ $board === $bKey ? 'gam-tab-active' : 'hover:opacity-90' }}"
                   style="{{ $board !== $bKey ? 'color: var(--text-secondary);' : '' }}">
                    <i data-lucide="{{ $bIcon }}" class="w-3.5 h-3.5"></i>
                    <span>{{ $bLabel }}</span>
                </a>
            @endforeach
        </div>

        <!-- Period Filters + Admin Snapshot -->
        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('leaderboard.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="board" value="{{ $board }}">
                <select name="period" onchange="if(this.value !== 'custom') this.form.submit(); else document.getElementById('custom-dates-lb').classList.remove('hidden');" class="crm-select !w-auto text-xs py-2">
                    <option value="weekly" {{ $period === 'weekly' ? 'selected' : '' }}>This Week</option>
                    <option value="monthly" {{ $period === 'monthly' ? 'selected' : '' }}>This Month</option>
                    <option value="previous_month" {{ $period === 'previous_month' ? 'selected' : '' }}>Previous Month</option>
                    <option value="custom" {{ $period === 'custom' ? 'selected' : '' }}>Custom Range</option>
                </select>
                <div id="custom-dates-lb" class="flex items-center gap-1.5 {{ $period === 'custom' ? '' : 'hidden' }}">
                    <input type="date" name="start_date" value="{{ request('start_date', $start->toDateString()) }}" class="crm-input !w-auto text-xs py-1.5">
                    <span class="text-xs" style="color: var(--text-muted);">to</span>
                    <input type="date" name="end_date" value="{{ request('end_date', $end->toDateString()) }}" class="crm-input !w-auto text-xs py-1.5">
                    <button type="submit" class="btn-primary text-xs py-1.5 px-3">Apply</button>
                </div>
            </form>

            @if(auth()->user()->isAdmin())
                <form method="POST" action="{{ route('leaderboard.snapshot') }}" class="inline">
                    @csrf
                    <input type="hidden" name="period_type" value="{{ $period === 'weekly' ? 'weekly' : 'monthly' }}">
                    <button type="submit" class="btn-secondary text-xs py-2" title="Record official snapshot & evaluate Top Booker / Top Closer awards">
                        <i data-lucide="camera" class="w-3.5 h-3.5 text-amber-500"></i> Capture Snapshot
                    </button>
                </form>
            @endif
        </div>
    </div>

    <!-- Period Banner + Current User Standing -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-1">
        <div class="flex items-center gap-2 text-xs font-semibold" style="color: var(--text-secondary);">
            <i data-lucide="calendar" class="w-4 h-4 text-[#365CF5]"></i>
            <span>Ranking Window: <strong style="color: var(--text-primary);">{{ $periodLabel }}</strong></span>
            @if($board === 'overall')
                <span class="crm-badge badge-purple ml-1">Normalized Role Performance Score</span>
            @endif
        </div>
        @if($myEntry)
            <div class="inline-flex items-center gap-2.5 px-3.5 py-1.5 rounded-full text-xs font-semibold gam-standing-pill">
                <i data-lucide="user-check" class="w-3.5 h-3.5"></i>
                <span>Your Standing: <strong>#{{ $myEntry['rank'] }}</strong> · Score {{ $myEntry['performance_score'] }}</span>
            </div>
        @endif
    </div>

    <!-- Top-3 Podium Showcase -->
    @if($podium->isNotEmpty())
        <div class="grid grid-cols-2 md:grid-cols-3 gap-3 sm:gap-5 items-end pt-2">
            @php
                // Visual order: #2 (left md:order-1), #1 (top mobile / center md:order-2), #3 (right md:order-3)
                $podiumOrder = collect([
                    $podium->get(1),
                    $podium->get(0),
                    $podium->get(2),
                ])->filter();
            @endphp
            @foreach($podiumOrder as $entry)
                @php
                    $isFirst = $entry['rank'] === 1;
                    $tierName = match($entry['rank']) {
                        1 => 'gold',
                        2 => 'silver',
                        default => 'bronze',
                    };
                    $orderClass = $entry['rank'] === 1
                        ? 'col-span-2 order-first md:col-span-1 md:order-2'
                        : ($entry['rank'] === 2 ? 'col-span-1 order-2 md:order-1' : 'col-span-1 order-3 md:order-3');
                    $roleMeta = \App\Models\User::roleBadgeMeta($entry['role_key'] ?? null, $entry['name']);
                    $cleanPodiumName = \App\Models\User::stripRoleSuffix($entry['name']) ?: $entry['name'];
                @endphp
                <div class="{{ $orderClass }} crm-card crm-card-hover p-4 sm:p-6 text-center relative overflow-hidden {{ $isFirst ? 'gam-score-hero md:-translate-y-3 border-amber-400/50 ring-1 ring-amber-400/30' : 'gam-progress-surface' }} {{ $entry['user_id'] === auth()->id() ? 'ring-2 ring-emerald-500' : '' }}">
                    @if($isFirst)
                        <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-amber-400 via-yellow-300 to-amber-500"></div>
                    @endif
                    <div class="flex justify-center mb-2">
                        <x-metal-badge :tier="$tierName" :label="$isFirst ? 'RANK #1' : ('RANK #' . $entry['rank'])" :icon="$isFirst ? 'crown' : 'medal'" :size="$isFirst ? 52 : 44" />
                    </div>
                    <div class="flex justify-center mb-2.5">
                        <x-avatar :user="$entry['user']" :size="$isFirst ? 'xl' : 'lg'" ring />
                    </div>
                    <h3 class="font-display font-bold text-sm sm:text-base truncate" style="color: var(--text-primary);">{{ $cleanPodiumName }}</h3>
                    <div class="mt-1 flex justify-center">
                        <span class="crm-role-pill crm-role-pill--xs {{ $roleMeta['pill_class'] }}">{{ $roleMeta['label'] }}</span>
                    </div>

                    <div class="mt-4 pt-4 border-t crm-border grid grid-cols-2 gap-2 text-center">
                        <div>
                            <div class="text-[11px]" style="color: var(--text-muted);">Score</div>
                            <div class="font-display font-extrabold text-xl gam-accent-text" data-countup="{{ $entry['performance_score'] }}">{{ $entry['performance_score'] }}</div>
                        </div>
                        <div>
                            <div class="text-[11px]" style="color: var(--text-muted);">{{ $entry['primary_metric_label'] }}</div>
                            <div class="font-display font-extrabold text-lg" style="color: var(--text-primary);">{{ $entry['primary_metric_value'] }}</div>
                        </div>
                    </div>
                    <div class="text-[11px] mt-2" style="color: var(--text-muted);">{{ $entry['secondary_metric_value'] }} · {{ $entry['target_completion_pct'] }}% target</div>
                </div>
            @endforeach
        </div>
    @endif

    <!-- Full Verified Rankings (Mobile Card View + Desktop Table) -->
    <div class="crm-card overflow-hidden">
        <div class="p-4 border-b crm-border flex flex-col sm:flex-row sm:items-center justify-between gap-1.5">
            <h2 class="font-display font-bold text-sm" style="color: var(--text-primary);">Complete Rankings ({{ $entries->count() }} Active Members)</h2>
            <span class="text-[11px]" style="color: var(--text-muted);">Only verified meetings &amp; Admin-approved deals count</span>
        </div>

        <!-- Mobile Card List (< md): Zero overlap between role pill and score -->
        <div class="md:hidden divide-y crm-border" data-mobile-load-more="4">
            @forelse($entries as $row)
                @php
                    $isMe = $row['user_id'] === auth()->id();
                    $rMeta = \App\Models\User::roleBadgeMeta($row['role_key'] ?? null, $row['name']);
                    $cleanRowName = \App\Models\User::stripRoleSuffix($row['name']) ?: $row['name'];
                @endphp
                <div class="p-3.5 flex items-center gap-3 {{ $isMe ? 'gam-me-row' : '' }}">
                    <span class="w-8 h-8 rounded-xl flex-shrink-0 inline-flex items-center justify-center font-display font-extrabold text-xs
                        {{ $row['rank'] === 1 ? 'bg-amber-400/20 text-amber-600 dark:text-amber-300' : ($row['rank'] === 2 ? 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200' : ($row['rank'] === 3 ? 'bg-orange-400/20 text-orange-600 dark:text-orange-300' : 'crm-subtle')) }}">
                        #{{ $row['rank'] }}
                    </span>
                    <x-avatar :user="$row['user']" size="sm" />
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="font-display font-bold text-sm truncate" style="color: var(--text-primary);">{{ $cleanRowName }}</span>
                            <span class="crm-role-pill crm-role-pill--xs {{ $rMeta['pill_class'] }}">{{ $rMeta['label'] }}</span>
                            @if($isMe)<span class="crm-badge badge-blue !text-[9px] !py-0 !px-1.5">You</span>@endif
                        </div>
                        <div class="text-[11px] mt-0.5 truncate" style="color: var(--text-muted);">
                            {{ $row['primary_metric_label'] }}: {{ $row['primary_metric_value'] }} · Target {{ $row['target_completion_pct'] }}%
                        </div>
                    </div>
                    <div class="text-right flex-shrink-0 pl-1">
                        <div class="font-display font-extrabold text-sm gam-accent-text whitespace-nowrap">{{ $row['performance_score'] }}</div>
                        <div class="text-[10px]" style="color: var(--text-muted);">pts</div>
                    </div>
                </div>
            @empty
                <div data-load-more-empty class="p-8 text-center text-xs" style="color: var(--text-muted);">No active Bookers or Closers to rank for this period.</div>
            @endforelse
        </div>

        <div class="hidden md:block overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th class="w-20">Rank</th>
                        <th>Team Member</th>
                        <th>Role</th>
                        <th>Verified Performance</th>
                        <th>Target Achievement</th>
                        <th class="text-right">Score</th>
                        <th class="text-right">Movement</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($entries as $row)
                        @php
                            $isMe = $row['user_id'] === auth()->id();
                            $rMeta = \App\Models\User::roleBadgeMeta($row['role_key'] ?? null, $row['name']);
                            $cleanRowName = \App\Models\User::stripRoleSuffix($row['name']) ?: $row['name'];
                        @endphp
                        <tr class="{{ $isMe ? 'gam-me-row' : '' }}">
                            <td>
                                <span class="w-8 h-8 rounded-xl inline-flex items-center justify-center font-display font-extrabold text-xs
                                    {{ $row['rank'] === 1 ? 'bg-amber-400/20 text-amber-600 dark:text-amber-300' : ($row['rank'] === 2 ? 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200' : ($row['rank'] === 3 ? 'bg-orange-400/20 text-orange-600 dark:text-orange-300' : 'crm-subtle')) }}">
                                    #{{ $row['rank'] }}
                                </span>
                            </td>
                            <td>
                                <div class="flex items-center gap-3">
                                    <x-avatar :user="$row['user']" size="sm" />
                                    <div>
                                        <div class="font-semibold text-sm flex items-center gap-2" style="color: var(--text-primary);">
                                            <span>{{ $cleanRowName }}</span>
                                            @if($isMe)<span class="crm-badge badge-blue text-[10px]">You</span>@endif
                                        </div>
                                        <div class="text-[11px]" style="color: var(--text-muted);">{{ $row['user']->country ?? 'Global' }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="crm-role-pill {{ $rMeta['pill_class'] }}">{{ $rMeta['label'] }}</span>
                            </td>
                            <td>
                                <div class="font-semibold text-sm" style="color: var(--text-primary);">{{ $row['primary_metric_label'] }}: {{ $row['primary_metric_value'] }}</div>
                                <div class="text-xs" style="color: var(--text-muted);">{{ $row['secondary_metric_value'] }}</div>
                            </td>
                            <td class="min-w-[160px]">
                                <div class="flex items-center justify-between text-xs mb-1">
                                    <span class="font-semibold">{{ $row['target_completion_pct'] }}%</span>
                                </div>
                                <div class="gam-bar-track !h-2">
                                    <div class="gam-bar-fill {{ $row['target_completion_pct'] >= 100 ? 'bg-emerald-500' : '' }}"
                                         data-progress-width="{{ min(100, $row['target_completion_pct']) }}%"></div>
                                </div>
                            </td>
                            <td class="text-right">
                                <span class="font-display font-extrabold text-base gam-accent-text">{{ $row['performance_score'] }}</span>
                            </td>
                            <td class="text-right">
                                @if($row['rank_change'] > 0)
                                    <span class="crm-badge badge-emerald"><i data-lucide="arrow-up-right" class="w-3 h-3"></i> +{{ $row['rank_change'] }}</span>
                                @elseif($row['rank_change'] < 0)
                                    <span class="crm-badge badge-rose"><i data-lucide="arrow-down-right" class="w-3 h-3"></i> {{ $row['rank_change'] }}</span>
                                @else
                                    <span class="crm-badge badge-slate"><i data-lucide="minus" class="w-3 h-3"></i> 0</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-10 text-sm" style="color: var(--text-muted);">No active Bookers or Closers to rank for this period.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Historical Snapshots Archive -->
    @if($historicalSnapshots->isNotEmpty())
        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Historical Leaderboard Snapshots</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Recorded top-3 podium finishers from past periods</p>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4" data-mobile-load-more="3">
                @foreach($historicalSnapshots as $groupKey => $snaps)
                    @php $first = $snaps->first(); @endphp
                    <div class="p-4 rounded-xl crm-subtle border crm-border">
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-xs font-bold uppercase tracking-wider text-[#365CF5]">{{ ucfirst($first->period_type) }} Snapshot</span>
                            <span class="text-xs" style="color: var(--text-muted);">{{ $first->period_start->format('M d') }} – {{ $first->period_end->format('M d, Y') }}</span>
                        </div>
                        <div class="space-y-2">
                            @foreach($snaps as $snap)
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <div class="flex items-center gap-2 min-w-0 flex-1">
                                        <span class="font-bold w-5 flex-shrink-0">#{{ $snap->rank_position }}</span>
                                        <x-user-name :user="$snap->user" size="xs" fallback="User" />
                                    </div>
                                    <span class="font-bold text-[#365CF5] flex-shrink-0">{{ $snap->performance_score }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection
