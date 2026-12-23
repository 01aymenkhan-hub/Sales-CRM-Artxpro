@extends('layouts.app')

@section('title', 'Missions, Levels & Points History')
@section('header_title', 'Missions, Levels & Points History')
@section('header_subtitle', 'Track your score, level progression, daily/weekly/monthly missions, work streak, activity calendar & earned badges')

@section('content')
<x-achievement-celebration :celebrations="$celebrations ?? collect()" />

<div class="space-y-6 animate-fade-up">
    @if(auth()->user()->isAdmin() && $teamUsers->isNotEmpty())
        <div class="crm-filter-panel p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <form method="GET" action="{{ route('gamification.history') }}" class="flex flex-wrap items-center gap-3">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-xl gam-icon-tile-primary inline-flex items-center justify-center flex-shrink-0">
                        <i data-lucide="users" class="w-4 h-4"></i>
                    </span>
                    <label for="user_id" class="text-xs font-bold tracking-wide" style="color: var(--text-secondary);">Inspect Team Member:</label>
                </div>
                <select id="user_id" name="user_id" onchange="this.form.submit()" class="crm-select w-full sm:!w-auto text-xs py-1.5 sm:min-w-[215px]">
                    @foreach($teamUsers as $tm)
                        @php
                            $tmRole = \App\Models\User::roleBadgeMeta($tm->role?->name, $tm->name)['label'];
                            $tmDisplay = $tm->clean_name . ' · ' . $tmRole;
                        @endphp
                        <option value="{{ $tm->id }}" {{ (int) $targetUser->id === (int) $tm->id ? 'selected' : '' }}>
                            {{ $tmDisplay }}
                        </option>
                    @endforeach
                </select>
            </form>
            <a href="{{ route('gamification.settings') }}" class="btn-primary text-xs py-2">
                <i data-lucide="settings-2" class="w-4 h-4"></i> Gamification Settings
            </a>
        </div>
    @endif

    <!-- Score, Level, Streak & Next Unlock Banner -->
    @php
        $currLvlName = $summary['current_level']['level']->name ?? ($summary['current_level']['snapshot_name'] ?? 'Starter');
        $nextLvl = $summary['next_level'];
        $nextAch = $summary['next_achievement'];
    @endphp
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-stretch">
        <div class="crm-card gam-score-hero p-4 sm:p-6 xl:col-span-5 flex flex-col justify-between gap-4">
            <div class="flex items-start justify-between gap-3 sm:gap-4">
                <div class="min-w-0 flex-1">
                    <span class="text-[11px] font-bold uppercase tracking-widest gam-accent-text block"><x-user-name :user="$targetUser" size="xs" /> · Score</span>
                    <div class="flex items-baseline gap-2 mt-1.5 flex-wrap">
                        <span class="font-display font-extrabold text-3xl sm:text-4xl lg:text-5xl leading-none" style="color: var(--text-primary);"
                              data-countup="{{ $summary['total_score'] }}">{{ number_format($summary['total_score']) }}</span>
                        <span class="font-display font-bold text-sm sm:text-base gam-accent-text">Points</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 mt-2.5">
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase gam-metal-pill-gold">
                            <i data-lucide="crown" class="w-3 h-3"></i> {{ $currLvlName }}
                        </span>
                        @if($summary['active_profile_title'])
                            <span class="crm-badge badge-emerald !text-[10px]">{{ $summary['active_profile_title'] }}</span>
                        @endif
                    </div>
                </div>
                <x-crm-emblem :size="82" variant="emerald" />
            </div>

            <div class="grid grid-cols-1 min-[420px]:grid-cols-3 gap-2.5">
                <div class="p-2.5 rounded-xl gam-gold-tile">
                    <div class="font-display font-extrabold text-sm text-amber-500">{{ $summary['streak']['current_days'] }}d</div>
                    <div class="text-[10px]" style="color: var(--text-muted);">Work Streak</div>
                </div>
                <div class="p-2.5 rounded-xl gam-emerald-tile">
                    <div class="font-display font-extrabold text-sm gam-accent-text">+{{ number_format($summary['month_score'] ?? 0) }}</div>
                    <div class="text-[10px]" style="color: var(--text-muted);">This Month</div>
                </div>
                <div class="p-2.5 rounded-xl gam-gold-tile">
                    <div class="font-display font-extrabold text-sm text-amber-500">{{ $summary['earned_badges']->count() }}</div>
                    <div class="text-[10px]" style="color: var(--text-muted);">Earned Badges</div>
                </div>
            </div>
        </div>

        <div class="xl:col-span-7 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="crm-card gam-progress-surface p-4 sm:p-5 flex flex-col sm:flex-row items-center text-center sm:text-left gap-4">
                @if($nextLvl)
                    <x-segmented-ring :percentage="$nextLvl['progress_pct']" :size="126" :topLabel="'To ' . $nextLvl['level']->name" />
                    <div class="min-w-0 flex-1">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-amber-500 block">Next Level</span>
                        <div class="font-display font-extrabold text-base mt-0.5">{{ $nextLvl['level']->name }}</div>
                        <div class="text-xs font-medium mt-1" style="color: var(--text-secondary);">{{ $nextLvl['exact_requirement_text'] }}</div>
                        @if($nextLvl['level']->badge_name)
                            <div class="text-[11px] gam-accent-text font-semibold mt-1">Unlocks: {{ $nextLvl['level']->badge_name }}</div>
                        @endif
                    </div>
                @else
                    <x-metal-badge :tier="$currLvlName" :label="$currLvlName" icon="crown" :size="64" />
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-amber-500 block">Level Mastery</span>
                        <div class="font-display font-extrabold text-sm mt-0.5">{{ $summary['staged_levels']->isEmpty() ? 'No levels configured yet' : 'Top configured level reached!' }}</div>
                    </div>
                @endif
            </div>

            <div class="crm-card gam-progress-surface p-5 flex items-center gap-4">
                @if($nextAch)
                    <x-segmented-ring :percentage="$nextAch['progress_pct']" :size="126" topLabel="Achievement" accent="gold" />
                    <div class="min-w-0 flex-1">
                        <span class="text-[10px] font-bold uppercase tracking-wider gam-accent-text block">Next Achievement</span>
                        <div class="font-display font-extrabold text-base mt-0.5 truncate">{{ $nextAch['achievement']->title }}</div>
                        <div class="text-xs font-medium mt-1" style="color: var(--text-secondary);">{{ $nextAch['exact_requirement_text'] }}</div>
                        <div class="text-[11px] text-amber-500 font-semibold mt-1">+{{ $nextAch['achievement']->points }} pts reward</div>
                    </div>
                @else
                    <x-metal-badge tier="gold" label="COMPLETE" icon="trophy" :size="64" />
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-500 block">Achievements</span>
                        <div class="font-display font-extrabold text-sm mt-0.5">All configured achievements unlocked!</div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Staged Milestone Level Rail -->
    @if($summary['staged_levels']->isNotEmpty())
        @php $ret = $summary['retention'] ?? null; @endphp
        <div class="crm-card p-4 sm:p-5 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <h3 class="font-display font-bold text-base flex items-center gap-2">
                    <i data-lucide="award" class="w-4 h-4 text-amber-500 flex-shrink-0"></i>
                    <span>Staged Level Progression &amp; Monthly Consistency</span>
                </h3>
                @if(!empty($ret) && ($ret['has_rule'] ?? false))
                    @php
                        $rBadge = match($ret['status'] ?? '') {
                            'retained' => 'badge-emerald',
                            'at_risk', 'demoted' => 'badge-amber',
                            default => 'badge-blue',
                        };
                    @endphp
                    <span class="crm-badge {{ $rBadge }} !text-[11px] self-start sm:self-auto max-w-full">
                        <i data-lucide="shield-check" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span>{{ $ret['status_text'] }}</span>
                    </span>
                @endif
            </div>

            @if(!empty($ret) && !empty($ret['reclaim_level']))
                <div class="p-3.5 rounded-xl border border-amber-400/45 bg-amber-50/70 dark:bg-amber-950/25 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                    <div>
                        <span class="font-display font-bold text-amber-800 dark:text-amber-300">
                            Stepped Down from {{ $ret['reclaim_level']['level_name'] }}
                        </span>
                        <span class="block mt-0.5" style="color: var(--text-secondary);">
                            Hit <strong>{{ number_format($ret['reclaim_level']['required_value'], 0) }} {{ $ret['reclaim_level']['unit'] }}</strong> this month
                            ({{ number_format($ret['reclaim_level']['current_value'], 0) }} / {{ number_format($ret['reclaim_level']['required_value'], 0) }}) to automatically restore {{ $ret['reclaim_level']['level_name'] }}.
                        </span>
                    </div>
                    <span class="crm-badge badge-amber font-bold flex-shrink-0">{{ $ret['reclaim_level']['progress_pct'] }}% to Reclaim</span>
                </div>
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                @foreach($summary['staged_levels'] as $st)
                    @php
                        $lvl = $st['level'];
                        $isDemoted = (bool) ($st['is_demoted'] ?? false);
                        $badgeStatusClass = $st['unlocked'] ? 'badge-emerald' : ($isDemoted ? 'badge-amber' : 'badge-slate');
                        $badgeStatusLabel = $st['unlocked'] ? 'Active' : ($isDemoted ? 'Stepped Down' : ($st['progress_pct'] . '%'));
                    @endphp
                    <div class="p-4 rounded-2xl border crm-border {{ $st['unlocked'] ? 'gam-progress-surface border-amber-400/50' : ($isDemoted ? 'crm-subtle border-amber-400/40' : 'crm-subtle') }} space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <x-metal-badge :tier="$lvl->name" :label="$lvl->name" :icon="$lvl->icon ?: 'award'" :size="48" :locked="!$st['unlocked']" />
                            <span class="crm-badge {{ $badgeStatusClass }} !text-[10px]">
                                {{ $badgeStatusLabel }}
                            </span>
                        </div>
                        <div>
                            <div class="font-display font-extrabold text-sm">{{ $lvl->name }}</div>
                            <div class="text-[11px] font-medium mt-0.5" style="color: var(--text-secondary);">{{ $st['exact_requirement_text'] }}</div>
                            @if($lvl->requiresRetention())
                                <div class="text-[10px] mt-0.5" style="color: var(--text-muted);">
                                    Monthly Retain: <strong>{{ fmod((float) $lvl->retention_threshold, 1.0) === 0.0 ? number_format((float) $lvl->retention_threshold, 0) : number_format((float) $lvl->retention_threshold, 1) }}</strong> {{ $lvl->retention_metric_unit }}/mo
                                </div>
                            @endif
                            @if($lvl->badge_name || $lvl->profile_title)
                                <div class="text-[10px] mt-1 gam-accent-text font-semibold">
                                    {{ collect([$lvl->badge_name, $lvl->profile_title ? 'Title: ' . $lvl->profile_title : null])->filter()->implode(' · ') }}
                                </div>
                            @endif
                            @if($lvl->reward_label)
                                <div class="text-[10px] mt-0.5 text-amber-500 font-semibold">Reward: {{ $lvl->reward_label }}</div>
                            @endif
                        </div>
                        <div class="gam-bar-track !h-2">
                            <div class="gam-bar-fill" data-progress-width="{{ $st['progress_pct'] }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Active & Completed Missions Board -->
    <x-mission-board :missions="$summary['missions']" :userId="$targetUser->id" :hasConfiguredRules="$summary['has_configured_rules']" />

    <!-- Interactive Activity Calendar & Work Streak -->
    <x-activity-calendar :calendar="$summary['activity_calendar']" :streak="$summary['streak']" :userId="$targetUser->id" />

    <!-- Earned Badges, Profile Titles & Rewards Showcase -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="crm-card p-5 space-y-3">
            <h3 class="font-display font-bold text-sm flex items-center gap-2"><i data-lucide="medal" class="w-4 h-4 text-amber-500"></i> Earned Badges ({{ $summary['earned_badges']->count() }})</h3>
            <div class="flex flex-wrap gap-2">
                @forelse($summary['earned_badges'] as $b)
                    <span class="crm-badge badge-amber gam-badge-art">
                        <i data-lucide="{{ $b['icon'] }}" class="w-3.5 h-3.5"></i> {{ $b['name'] }}
                    </span>
                @empty
                    <p class="text-xs" style="color: var(--text-muted);">Complete missions or reach level milestones to earn profile badges.</p>
                @endforelse
            </div>
        </div>
        <div class="crm-card p-5 space-y-3">
            <h3 class="font-display font-bold text-sm flex items-center gap-2"><i data-lucide="sparkles" class="w-4 h-4 text-purple-500"></i> Profile Titles ({{ $summary['earned_titles']->count() }})</h3>
            <div class="flex flex-wrap gap-2">
                @forelse($summary['earned_titles'] as $t)
                    <span class="crm-badge badge-purple">{{ $t['title'] }}</span>
                @empty
                    <p class="text-xs" style="color: var(--text-muted);">No profile titles earned yet.</p>
                @endforelse
            </div>
        </div>
        <div class="crm-card p-5 space-y-3">
            <h3 class="font-display font-bold text-sm flex items-center gap-2"><i data-lucide="gift" class="w-4 h-4 text-teal-500"></i> Unlocked Internal Rewards ({{ $summary['earned_rewards']->count() }})</h3>
            <div class="space-y-1.5">
                @forelse($summary['earned_rewards'] as $r)
                    <div class="p-2 rounded-xl crm-subtle border crm-border text-xs flex items-center justify-between gap-2">
                        <span class="font-semibold">{{ $r['reward'] }}</span>
                        <span class="text-[10px]" style="color: var(--text-muted);">{{ $r['source'] }}</span>
                    </div>
                @empty
                    <p class="text-xs" style="color: var(--text-muted);">No internal rewards unlocked yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Immutable Points & Achievements History Ledger -->
    <div class="crm-card overflow-hidden">
        <div class="p-5 border-b crm-border flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h3 class="font-display font-bold text-base">Points &amp; Achievements History</h3>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">Server-verified chronological ledger of qualifying activities, points earned, and unlocked levels, badges, titles &amp; rewards.</p>
            </div>
            <form method="GET" action="{{ route('gamification.history') }}" class="flex items-center gap-2">
                @if(auth()->user()->isAdmin())
                    <input type="hidden" name="user_id" value="{{ $targetUser->id }}">
                @endif
                <select name="event_key" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5">
                    <option value="">All Qualifying Activities</option>
                    @foreach(\App\Models\GamificationPointRule::EVENT_CATALOG as $ek => $em)
                        <option value="{{ $ek }}" {{ $eventFilter === $ek ? 'selected' : '' }}>{{ $em['label'] }}</option>
                    @endforeach
                    <option value="mission_completed" {{ $eventFilter === 'mission_completed' ? 'selected' : '' }}>Mission Completed Bonus</option>
                    <option value="level_unlocked" {{ $eventFilter === 'level_unlocked' ? 'selected' : '' }}>Level Unlocked Bonus</option>
                    <option value="level_retained" {{ $eventFilter === 'level_retained' ? 'selected' : '' }}>Monthly Level Retained</option>
                    <option value="level_demoted" {{ $eventFilter === 'level_demoted' ? 'selected' : '' }}>Level Stepped Down (Retention)</option>
                    <option value="level_regained" {{ $eventFilter === 'level_regained' ? 'selected' : '' }}>Level Restored (Consistency)</option>
                    <option value="achievement_unlocked" {{ $eventFilter === 'achievement_unlocked' ? 'selected' : '' }}>Achievement Unlocked Bonus</option>
                </select>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table text-xs">
                <thead>
                    <tr>
                        <th>Date &amp; Time</th>
                        <th>Qualifying Activity</th>
                        <th>Points Earned</th>
                        <th>Unlocked Award / Details</th>
                    </tr>
                </thead>
                <tbody>
                    @php $viewerTz = auth()->user()->timezone ?: 'UTC'; @endphp
                    @forelse($events as $ev)
                        <tr>
                            <td class="whitespace-nowrap font-medium">{{ $ev->occurred_at?->copy()->setTimezone($viewerTz)->format('M d, Y g:i A T') }}</td>
                            <td>
                                <span class="font-bold block">{{ $ev->event_label }}</span>
                                <span class="text-[11px]" style="color: var(--text-muted);">{{ $ev->summary }}</span>
                            </td>
                            <td>
                                @if($ev->points > 0)
                                    <span class="crm-badge badge-amber font-bold">+{{ $ev->points }} pts</span>
                                @else
                                    <span class="crm-badge badge-slate">Tracked (0 pts)</span>
                                @endif
                            </td>
                            <td>
                                @php $meta = $ev->metadata ?? []; @endphp
                                <div class="flex flex-wrap gap-1">
                                    @if(!empty($meta['level_name']))
                                        <span class="crm-badge badge-purple !text-[10px]">Level: {{ $meta['level_name'] }}</span>
                                    @endif
                                    @if(!empty($meta['badge_name']))
                                        <span class="crm-badge badge-amber !text-[10px]">Badge: {{ $meta['badge_name'] }}</span>
                                    @endif
                                    @if(!empty($meta['profile_title']))
                                        <span class="crm-badge badge-blue !text-[10px]">Title: {{ $meta['profile_title'] }}</span>
                                    @endif
                                    @if(!empty($meta['reward_label']))
                                        <span class="crm-badge badge-emerald !text-[10px]">Reward: {{ $meta['reward_label'] }}</span>
                                    @endif
                                    @if(empty($meta['level_name']) && empty($meta['badge_name']) && empty($meta['profile_title']) && empty($meta['reward_label']))
                                        <span style="color: var(--text-muted);">—</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center py-10" style="color: var(--text-muted);">No gamification events recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($events->hasPages())
            <div class="p-4 border-t crm-border">{{ $events->links() }}</div>
        @endif
    </div>
</div>
@endsection
