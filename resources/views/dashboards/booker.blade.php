@extends('layouts.app')

@section('title', 'Booker Dashboard')
@section('header_title', 'Meeting Booker Command Center')
@section('header_subtitle', 'Lead prospecting, booking velocity, ownership countdowns & verified rankings')

@section('content')
<x-achievement-celebration :celebrations="$celebrations ?? collect()" />

<div class="space-y-6 animate-fade-up">
    @php
        $gam = $gamification ?? [];
        $currLvlName = $gam['current_level']['level']->name ?? ($gam['current_level']['snapshot_name'] ?? 'Starter');
        $currLvlIcon = $gam['current_level']['level']->icon ?? ($gam['current_level']['icon'] ?? 'crown');
        $nextLvl = $gam['next_level'] ?? null;
        $nextAch = $gam['next_achievement'] ?? null;
        $bRep = $bookerReportMetrics ?? [];

        // Resolve Today's Closest Mission (prefer active daily -> active weekly -> active monthly -> first completed)
        $allMissionsFlat = collect($gam['missions']['daily'] ?? [])
            ->merge($gam['missions']['weekly'] ?? [])
            ->merge($gam['missions']['monthly'] ?? []);
        $closestMission = $allMissionsFlat->where('is_completed', false)->sortByDesc('progress_pct')->first()
            ?? $allMissionsFlat->first();

        // Achievement state counts (Earned / In Progress / Locked)
        $achItems = collect($achievements['items'] ?? []);
        $achEarnedCount = $achItems->where('unlocked', true)->count();
        $achInProgressCount = $achItems->where('unlocked', false)->filter(fn($i) => ($i['current_value'] ?? 0) > 0)->count();
        $achLockedCount = max(0, $achItems->count() - $achEarnedCount - $achInProgressCount);

        // Next unlock panel target (prefer Next Achievement if present, else Next Level)
        $rightTarget = $nextAch ?: $nextLvl;
        $rightTitle = $nextAch
            ? $nextAch['achievement']->title
            : ($nextLvl ? ('To ' . $nextLvl['level']->name) : 'All Unlocked');
        $rightSubLabel = $nextAch
            ? 'Next Achievement'
            : ($nextLvl ? 'To ' . $nextLvl['level']->name : 'Mastery');
        $rightPct = $rightTarget['progress_pct'] ?? 100;
        $rightReqText = $rightTarget['exact_requirement_text'] ?? 'All configured milestones unlocked';
        $rightBadgeTier = $nextLvl ? $nextLvl['level']->name : ($nextAch ? ($nextAch['achievement']->color ?: 'gold') : $currLvlName);
        $rightBadgeIcon = $nextAch ? ($nextAch['achievement']->icon ?: 'trophy') : ($nextLvl ? ($nextLvl['level']->icon ?: 'medal') : 'crown');
    @endphp

    <!-- Compact Greeting & Direct CRM Shortcuts Bar (Kept Cleanly Separate from My Score Hero) -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-9 h-9 rounded-xl gam-icon-tile-primary flex items-center justify-center flex-shrink-0">
                <i data-lucide="sparkles" class="w-4 h-4"></i>
            </div>
            <div class="min-w-0">
                <h2 class="font-display font-extrabold text-lg sm:text-xl truncate" style="color: var(--text-primary);">
                    Welcome back, <x-user-name :user="auth()->user()" :on-dark="true" size="sm" />
                </h2>
                <div class="flex flex-wrap items-center gap-2 text-xs" style="color: var(--text-muted);">
                    <span>{{ now()->setTimezone(auth()->user()->timezone ?: 'UTC')->format('D, M d, Y') }}</span>
                    <span>·</span>
                    <span>Booker Rank: <strong style="color: var(--text-primary);">{{ $standing['role_rank'] ? '#' . $standing['role_rank'] . ' of ' . $standing['role_total'] : 'Unranked' }}</strong></span>
                </div>
            </div>
        </div>
        <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2">
            <a href="{{ route('calling_board.index') }}" class="btn-primary justify-center text-xs py-2">
                <i data-lucide="phone-call" class="w-3.5 h-3.5"></i> Calling Board
            </a>
            <a href="{{ route('meetings.create') }}" class="btn-secondary justify-center text-xs py-2">
                <i data-lucide="calendar-plus" class="w-3.5 h-3.5 text-emerald-500"></i> Book Meeting
            </a>
            <a href="{{ route('leads.index') }}" class="btn-secondary justify-center text-xs py-2">
                <i data-lucide="users" class="w-3.5 h-3.5 text-[#365CF5]"></i> My Leads
            </a>
            <a href="{{ route('reports.periodic') }}" class="btn-secondary justify-center text-xs py-2">
                <i data-lucide="file-bar-chart-2" class="w-3.5 h-3.5 text-teal-500"></i> My Reports
            </a>
        </div>
    </div>

    <!-- FIRST SCREEN: 3-Column Progress-First Hero Grid (My Score Hero · Level Bar & Closest Mission · Next Achievement Ring) -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-stretch">
        <!-- 1. Dedicated MY SCORE Hero Card -->
        <div class="crm-card gam-score-hero p-4 sm:p-6 xl:col-span-5 flex flex-col justify-between gap-4 sm:gap-5">
            <div class="flex items-start justify-between gap-3 sm:gap-4">
                <div class="min-w-0 flex-1">
                    <span class="text-[11px] font-bold uppercase tracking-widest gam-accent-text block">My Score</span>
                    <div class="flex items-baseline gap-2 mt-1.5 flex-wrap">
                        <span class="font-display font-extrabold text-3xl sm:text-4xl lg:text-5xl tracking-tight leading-none" style="color: var(--text-primary);"
                              data-countup="{{ $gam['total_score'] ?? 0 }}">{{ number_format($gam['total_score'] ?? 0) }}</span>
                        <span class="font-display font-bold text-sm sm:text-base gam-accent-text">Points</span>
                    </div>
                    <p class="text-xs mt-2" style="color: var(--text-secondary);">
                        <strong class="gam-accent-text">+{{ number_format($gam['month_score'] ?? 0) }} pts</strong> this month ·
                        <strong>{{ $achEarnedCount }}</strong> earned {{ \Illuminate\Support\Str::plural('badge', $achEarnedCount) }}
                    </p>
                </div>
                <x-crm-emblem :size="88" variant="emerald" />
            </div>

            <!-- Level, Streak & Qualification Sub-Tiles -->
            <div class="grid grid-cols-1 min-[420px]:grid-cols-3 gap-2 sm:gap-2.5">
                <div class="p-3 rounded-xl gam-gold-tile">
                    <div class="flex items-center gap-1.5 text-amber-500 dark:text-amber-300">
                        <i data-lucide="{{ $currLvlIcon }}" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span class="font-display font-extrabold text-sm truncate">{{ $currLvlName }}</span>
                    </div>
                    <div class="text-[10px] mt-0.5 truncate" style="color: var(--text-muted);">{{ $gam['active_profile_title'] ?? 'Current Level' }}</div>
                </div>
                <div class="p-3 rounded-xl gam-gold-tile">
                    <div class="flex items-center gap-1.5 text-amber-500 dark:text-amber-300">
                        <i data-lucide="flame" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span class="font-display font-extrabold text-sm">{{ $gam['streak']['current_days'] ?? 0 }}d Streak</span>
                    </div>
                    <div class="text-[10px] mt-0.5" style="color: var(--text-muted);">Best: {{ $gam['streak']['longest_days'] ?? 0 }} working days</div>
                </div>
                <div class="p-3 rounded-xl gam-emerald-tile">
                    <div class="flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400">
                        <i data-lucide="zap" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span class="font-display font-extrabold text-sm">{{ (int) ($bRep['meetings_qualified'] ?? 0) }} Qualified</span>
                    </div>
                    <div class="text-[10px] mt-0.5" style="color: var(--text-muted);">{{ (int) ($bRep['logged_calls'] ?? 0) }} calls this month</div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                <a href="{{ route('calling_board.index') }}" class="btn-primary gam-cta-primary text-xs py-2.5 justify-center">
                    <span>Start Calling</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                </a>
                <a href="{{ route('gamification.history') }}" class="btn-secondary text-xs py-2.5 justify-center">
                    <i data-lucide="trophy" class="w-3.5 h-3.5 text-amber-500"></i>
                    <span>Missions &amp; History</span>
                </a>
            </div>
        </div>

        <!-- 2. Center Column: Level Progress Bar + Today's Closest Mission & Achievement States -->
        <div class="xl:col-span-4 flex flex-col gap-4">
            <!-- Level Milestone Progress Card -->
            <div class="crm-card gam-progress-surface p-5 space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <span class="text-[10px] font-bold uppercase tracking-widest block" style="color: var(--text-muted);">Level Progress</span>
                        @if($nextLvl)
                            <div class="font-display font-extrabold text-sm mt-1 truncate" style="color: var(--text-primary);">
                                Next: {{ $nextLvl['level']->name }}
                            </div>
                            <div class="text-xs font-medium mt-0.5" style="color: var(--text-secondary);">
                                {{ $nextLvl['exact_requirement_text'] }}
                            </div>
                        @else
                            <div class="font-display font-extrabold text-sm mt-1" style="color: var(--text-primary);">
                                {{ $currLvlName }} · Top Level Reached
                            </div>
                            <div class="text-xs mt-0.5" style="color: var(--text-muted);">All configured Booker levels unlocked</div>
                        @endif
                    </div>
                    <x-metal-badge :tier="$nextLvl ? $nextLvl['level']->name : $currLvlName"
                                   :label="$nextLvl ? $nextLvl['level']->name : $currLvlName"
                                   :icon="$nextLvl ? ($nextLvl['level']->icon ?: 'medal') : $currLvlIcon"
                                   :size="56"
                                   :locked="(bool) $nextLvl" />
                </div>
                <div class="space-y-1.5 pt-1">
                    <div class="gam-bar-track">
                        <div class="gam-bar-fill" data-progress-width="{{ $nextLvl ? $nextLvl['progress_pct'] : 100 }}%"></div>
                    </div>
                    <div class="flex items-center justify-between text-[11px]" style="color: var(--text-muted);">
                        <span>{{ $nextLvl ? number_format($nextLvl['current_count'], 0) . ' / ' . number_format($nextLvl['threshold'], 0) : 'Complete' }}</span>
                        <span class="font-bold gam-accent-text">{{ $nextLvl ? $nextLvl['progress_pct'] : 100 }}%</span>
                    </div>
                </div>

                @php $bRet = $gam['retention'] ?? null; @endphp
                @if(!empty($bRet) && ($bRet['has_rule'] ?? false))
                    @php
                        $retBadgeClass = match($bRet['status'] ?? '') {
                            'retained' => 'badge-emerald',
                            'at_risk', 'demoted' => 'badge-amber',
                            default => 'badge-blue',
                        };
                        $retBadgeLabel = match($bRet['status'] ?? '') {
                            'retained' => 'Retained',
                            'at_risk' => 'At Risk',
                            'demoted' => 'Stepped Down',
                            default => ($bRet['is_grace_month'] ?? false) ? 'New Tier' : 'Consistency',
                        };
                    @endphp
                    <div class="pt-2.5 mt-1 border-t crm-border space-y-1.5">
                        <div class="flex items-center justify-between gap-2 text-[11px]">
                            <span class="font-bold flex items-center gap-1" style="color: var(--text-secondary);">
                                <i data-lucide="shield-check" class="w-3.5 h-3.5 gam-accent-text"></i>
                                Monthly Retention
                            </span>
                            <span class="crm-badge {{ $retBadgeClass }} !text-[10px]">{{ $retBadgeLabel }}</span>
                        </div>
                        <div class="text-[11px] leading-snug" style="color: var(--text-muted);">{{ $bRet['status_text'] }}</div>
                        @if(($bRet['required_value'] ?? 0) > 0)
                            <div class="gam-bar-track !h-1.5">
                                <div class="gam-bar-fill {{ ($bRet['status'] ?? '') === 'retained' ? 'bg-emerald-500' : '' }}" data-progress-width="{{ $bRet['progress_pct'] ?? 0 }}%"></div>
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            <!-- Today's Closest Mission + Compact Earned / In Progress / Locked States -->
            <div class="crm-card p-5 flex-1 flex flex-col justify-between gap-3.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10px] font-bold uppercase tracking-widest" style="color: var(--text-muted);">Today's Closest Mission</span>
                    <a href="{{ route('gamification.history') }}" class="text-[11px] font-semibold gam-accent-text hover:underline">All Missions &rarr;</a>
                </div>

                @if($closestMission)
                    @php $cmUrl = route('gamification.missions.show', $closestMission['id']) . '?user_id=' . auth()->id(); @endphp
                    <button type="button" onclick="window.openMissionDetailModal('{{ $cmUrl }}')"
                            class="w-full text-left p-3.5 rounded-xl border crm-border crm-subtle hover:border-emerald-500/45 transition cursor-pointer space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <span class="crm-badge {{ $closestMission['is_completed'] ? 'badge-emerald' : 'badge-amber' }} !text-[10px]">
                                    {{ ucfirst($closestMission['period_type']) }} · {{ $closestMission['is_completed'] ? 'Completed' : 'In Progress' }}
                                </span>
                                <div class="font-display font-bold text-sm mt-1 truncate" style="color: var(--text-primary);">{{ $closestMission['title'] }}</div>
                            </div>
                            @if(($closestMission['reward_points'] ?? 0) > 0)
                                <span class="crm-badge badge-amber !text-[10px] flex-shrink-0">+{{ $closestMission['reward_points'] }} pts</span>
                            @endif
                        </div>
                        <div class="gam-bar-track !h-2">
                            <div class="gam-bar-fill" data-progress-width="{{ $closestMission['progress_pct'] }}%"></div>
                        </div>
                        <div class="flex items-center justify-between text-[11px]" style="color: var(--text-muted);">
                            <span>{{ $closestMission['exact_requirement_text'] }}</span>
                            <span class="font-bold gam-accent-text">{{ $closestMission['progress_pct'] }}%</span>
                        </div>
                    </button>
                @else
                    <div class="p-3 rounded-xl crm-subtle border border-dashed crm-border text-xs text-center" style="color: var(--text-muted);">
                        No active missions yet — real CRM activity tracks automatically once configured.
                    </div>
                @endif

                <!-- Compact Achievement State Chips (Earned / In Progress / Locked) -->
                <div class="grid grid-cols-3 gap-2 pt-1 text-center">
                    <a href="{{ route('achievements.index') }}" class="p-2 rounded-xl crm-subtle border crm-border hover:border-emerald-500/40 transition">
                        <div class="font-display font-extrabold text-sm text-emerald-500">{{ $achEarnedCount }}</div>
                        <div class="text-[10px] font-semibold" style="color: var(--text-muted);">Earned</div>
                    </a>
                    <a href="{{ route('achievements.index') }}" class="p-2 rounded-xl crm-subtle border crm-border hover:border-amber-500/40 transition">
                        <div class="font-display font-extrabold text-sm text-amber-500">{{ $achInProgressCount }}</div>
                        <div class="text-[10px] font-semibold" style="color: var(--text-muted);">In Progress</div>
                    </a>
                    <a href="{{ route('achievements.index') }}" class="p-2 rounded-xl crm-subtle border crm-border hover:border-slate-500/40 transition">
                        <div class="font-display font-extrabold text-sm" style="color: var(--text-secondary);">{{ $achLockedCount }}</div>
                        <div class="text-[10px] font-semibold" style="color: var(--text-muted);">Locked</div>
                    </a>
                </div>
            </div>
        </div>

        <!-- 3. Dedicated NEXT ACHIEVEMENT Panel with Segmented Progress Ring -->
        <div class="crm-card gam-progress-surface p-5 xl:col-span-3 flex flex-col justify-between gap-4">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[10px] font-bold uppercase tracking-widest gam-accent-text flex items-center gap-1.5">
                    <i data-lucide="sparkles" class="w-3.5 h-3.5"></i> Next Achievement
                </span>
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider gam-metal-pill-gold">
                    <i data-lucide="crown" class="w-3 h-3"></i> {{ $currLvlName }}
                </span>
            </div>

            <div class="flex flex-col items-center text-center">
                <x-segmented-ring :percentage="$rightPct" :size="154" :topLabel="$rightSubLabel" />
                <h3 class="font-display font-extrabold text-sm mt-2 truncate max-w-full" style="color: var(--text-primary);">{{ $rightTitle }}</h3>
                <p class="text-xs font-medium mt-0.5" style="color: var(--text-secondary);">{{ $rightReqText }}</p>
            </div>

            <div class="space-y-2.5 pt-2 border-t crm-border">
                <div class="flex items-center justify-between gap-2.5 p-2.5 rounded-xl crm-subtle border crm-border">
                    <x-metal-badge :tier="$rightBadgeTier" :label="$nextAch ? 'BADGE' : $rightBadgeTier" :icon="$rightBadgeIcon" :size="38" :locked="(bool) $rightTarget" />
                    <div class="min-w-0 flex-1">
                        <div class="text-[11px] font-bold truncate" style="color: var(--text-primary);">{{ $nextAch ? $nextAch['achievement']->title : ($nextLvl ? $nextLvl['level']->name . ' Tier' : 'Mastery') }}</div>
                        <div class="text-[10px]" style="color: var(--text-muted);">
                            {{ $nextAch ? ('+' . $nextAch['achievement']->points . ' pts reward') : ($nextLvl && $nextLvl['level']->bonus_points ? ('+' . $nextLvl['level']->bonus_points . ' pts bonus') : 'Verified CRM progress') }}
                        </div>
                    </div>
                    <a href="{{ route('achievements.index') }}" class="text-[11px] font-bold gam-accent-text hover:underline flex-shrink-0">View</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Reconciled Monthly Booker Activity Strip (Distinct Icon Tiles & Meaningful Accents) -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        <div class="crm-card p-3.5 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider block truncate" style="color: var(--text-muted);">Leads Imported / Assigned</span>
                <div class="font-display font-extrabold text-xl mt-0.5" data-countup="{{ (int) ($bRep['leads_imported_or_assigned'] ?? 0) }}">{{ (int) ($bRep['leads_imported_or_assigned'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">{{ (int) ($bRep['leads_imported'] ?? 0) }} imp · {{ (int) ($bRep['leads_assigned'] ?? 0) }} asgn</span>
            </div>
            <div class="w-9 h-9 rounded-xl bg-sky-500/12 text-sky-500 flex items-center justify-center flex-shrink-0"><i data-lucide="file-spreadsheet" class="w-4 h-4"></i></div>
        </div>
        <div class="crm-card p-3.5 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider block truncate" style="color: var(--text-muted);">Leads Worked (Mo)</span>
                <div class="font-display font-extrabold text-xl mt-0.5 gam-accent-text" data-countup="{{ (int) ($bRep['leads_worked'] ?? 0) }}">{{ (int) ($bRep['leads_worked'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">Distinct prospects</span>
            </div>
            <div class="w-9 h-9 rounded-xl gam-icon-tile-primary flex items-center justify-center flex-shrink-0"><i data-lucide="users" class="w-4 h-4"></i></div>
        </div>
        <div class="crm-card p-3.5 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider block truncate" style="color: var(--text-muted);">Logged Calls (Mo)</span>
                <div class="font-display font-extrabold text-xl mt-0.5 text-emerald-500" data-countup="{{ (int) ($bRep['logged_calls'] ?? 0) }}">{{ (int) ($bRep['logged_calls'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">{{ (int) ($bRep['phone_copies'] ?? 0) }} phone copies</span>
            </div>
            <div class="w-9 h-9 rounded-xl bg-emerald-500/12 text-emerald-500 flex items-center justify-center flex-shrink-0"><i data-lucide="phone-call" class="w-4 h-4"></i></div>
        </div>
        <div class="crm-card p-3.5 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider block truncate" style="color: var(--text-muted);">Client Responses</span>
                <div class="font-display font-extrabold text-xl mt-0.5 text-purple-500" data-countup="{{ (int) ($bRep['client_responses'] ?? 0) }}">{{ (int) ($bRep['client_responses'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">Interested captured</span>
            </div>
            <div class="w-9 h-9 rounded-xl gam-icon-tile-secondary flex items-center justify-center flex-shrink-0"><i data-lucide="message-square-text" class="w-4 h-4"></i></div>
        </div>
        <div class="crm-card p-3.5 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider block truncate" style="color: var(--text-muted);">Meetings Booked</span>
                <div class="font-display font-extrabold text-xl mt-0.5 text-amber-500" data-countup="{{ (int) ($bRep['meetings_booked'] ?? 0) }}">{{ (int) ($bRep['meetings_booked'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">{{ (int) ($bRep['meetings_qualified'] ?? 0) }} qualified</span>
            </div>
            <div class="w-9 h-9 rounded-xl bg-amber-500/12 text-amber-500 flex items-center justify-center flex-shrink-0"><i data-lucide="calendar-check" class="w-4 h-4"></i></div>
        </div>
    </div>

    <!-- Primary Booker KPI Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="crm-card crm-card-hover p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Assigned Leads</p>
                    <h3 class="font-display font-extrabold text-2xl sm:text-3xl mt-1.5" data-countup="{{ $totalLeads }}">{{ $totalLeads }}</h3>
                    <p class="text-xs mt-2 flex flex-wrap items-center gap-1.5" style="color: var(--text-secondary);">
                        <span class="crm-badge badge-blue">{{ $newLeads }} New</span>
                        <span>{{ $activeLeads }} Active · {{ $leadsContacted }} Contacted</span>
                    </p>
                </div>
                <div class="w-11 h-11 rounded-2xl gam-icon-tile-primary flex items-center justify-center flex-shrink-0">
                    <i data-lucide="users" class="w-5 h-5"></i>
                </div>
            </div>
        </div>

        <div class="crm-card crm-card-hover p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Qualified Bookings</p>
                    <h3 class="font-display font-extrabold text-2xl sm:text-3xl mt-1.5 gam-accent-text" data-countup="{{ $meetingsBooked }}">{{ $meetingsBooked }}</h3>
                    <p class="text-xs mt-2 flex flex-wrap items-center gap-1.5" style="color: var(--text-secondary);">
                        <span class="crm-badge badge-teal">{{ $weeklyBooked }} This Week</span>
                        <span>{{ $monthlyBooked }} This Month</span>
                    </p>
                </div>
                <div class="w-11 h-11 rounded-2xl bg-[#13B8A6]/12 text-[#13B8A6] flex items-center justify-center flex-shrink-0">
                    <i data-lucide="calendar-check" class="w-5 h-5"></i>
                </div>
            </div>
        </div>

        <div class="crm-card crm-card-hover p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Booking Conversion</p>
                    <h3 class="font-display font-extrabold text-2xl sm:text-3xl mt-1.5 text-purple-600 dark:text-purple-400" data-countup="{{ $conversionRate }}" data-suffix="%" data-decimals="1">{{ $conversionRate }}%</h3>
                    <p class="text-xs mt-2 flex flex-wrap items-center gap-1.5" style="color: var(--text-secondary);">
                        <span class="crm-badge badge-emerald">{{ $completedMeetings }} Completed</span>
                        <span>{{ $upcomingMeetings }} Upcoming</span>
                    </p>
                </div>
                <div class="w-11 h-11 rounded-2xl gam-icon-tile-secondary flex items-center justify-center flex-shrink-0">
                    <i data-lucide="trending-up" class="w-5 h-5"></i>
                </div>
            </div>
        </div>

        <div class="crm-card crm-card-hover p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Follow-ups & Alerts</p>
                    <h3 class="font-display font-extrabold text-2xl sm:text-3xl mt-1.5" data-countup="{{ $followUpsCount }}">{{ $followUpsCount }}</h3>
                    <p class="text-xs mt-2 flex flex-wrap items-center gap-1.5" style="color: var(--text-secondary);">
                        <span class="crm-badge badge-amber">{{ $pendingReschedules }} Reschedules</span>
                        <span>{{ $clientNoShows }} No-Shows</span>
                    </p>
                </div>
                <div class="w-11 h-11 rounded-2xl bg-[#F59E0B]/12 text-[#F59E0B] flex items-center justify-center flex-shrink-0">
                    <i data-lucide="clock" class="w-5 h-5"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Booking Qualification Status Strip (Live Booker Tracker) -->
    @if(!empty($bookingQualificationCounts))
        <div class="crm-card p-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
                <div class="flex flex-wrap items-center gap-2">
                    <i data-lucide="shield-check" class="w-4 h-4 text-emerald-500 flex-shrink-0"></i>
                    <h3 class="font-display font-bold text-sm">My Booking Qualification Tracker</h3>
                    <span class="text-[11px]" style="color: var(--text-muted);">(Only Qualified bookings count toward targets &amp; progress)</span>
                </div>
                <a href="{{ route('meetings.qualifications.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline flex-shrink-0">View Full Status &rarr;</a>
            </div>
            <div class="grid grid-cols-1 min-[380px]:grid-cols-2 sm:grid-cols-5 gap-2.5 text-xs">
                <a href="{{ route('meetings.qualifications.index', ['qualification_status' => 'all']) }}" class="p-3 rounded-xl crm-subtle border crm-border hover:border-[#365CF5]/50 transition">
                    <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Total Booked</span>
                    <span class="font-display font-extrabold text-lg mt-0.5 block">{{ $bookingQualificationCounts['total'] ?? 0 }}</span>
                </a>
                <a href="{{ route('meetings.qualifications.index', ['qualification_status' => \App\Models\Meeting::QUALIFICATION_QUALIFIED]) }}" class="p-3 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/25 border border-emerald-200 dark:border-emerald-800/60 hover:border-emerald-400 transition">
                    <span class="text-[10px] font-bold uppercase text-emerald-700 dark:text-emerald-300 block">Qualified (Counted)</span>
                    <span class="font-display font-extrabold text-lg mt-0.5 block text-emerald-600 dark:text-emerald-400">{{ $bookingQualificationCounts['qualified'] ?? 0 }}</span>
                </a>
                <a href="{{ route('meetings.qualifications.index', ['qualification_status' => \App\Models\Meeting::QUALIFICATION_PENDING_REVIEW]) }}" class="p-3 rounded-xl bg-amber-50/70 dark:bg-amber-950/25 border border-amber-200 dark:border-amber-800/60 hover:border-amber-400 transition">
                    <span class="text-[10px] font-bold uppercase text-amber-700 dark:text-amber-300 block">Pending Closer Review</span>
                    <span class="font-display font-extrabold text-lg mt-0.5 block text-amber-600 dark:text-amber-400">{{ $bookingQualificationCounts['pending_review'] ?? 0 }}</span>
                </a>
                <a href="{{ route('meetings.qualifications.index', ['qualification_status' => \App\Models\Meeting::QUALIFICATION_DISQUALIFICATION_PENDING]) }}" class="p-3 rounded-xl bg-rose-50/70 dark:bg-rose-950/25 border border-rose-200 dark:border-rose-800/60 hover:border-rose-400 transition">
                    <span class="text-[10px] font-bold uppercase text-rose-700 dark:text-rose-300 block">Pending Admin Approval</span>
                    <span class="font-display font-extrabold text-lg mt-0.5 block text-rose-600 dark:text-rose-400">{{ $bookingQualificationCounts['pending_admin'] ?? 0 }}</span>
                </a>
                <a href="{{ route('meetings.qualifications.index', ['qualification_status' => \App\Models\Meeting::QUALIFICATION_DISQUALIFIED]) }}" class="p-3 rounded-xl crm-subtle border crm-border hover:border-slate-400 transition">
                    <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Disqualified (Not Counted)</span>
                    <span class="font-display font-extrabold text-lg mt-0.5 block" style="color: var(--text-secondary);">{{ $bookingQualificationCounts['disqualified'] ?? 0 }}</span>
                </a>
            </div>
        </div>
    @endif

    <!-- Real Charts + Active Targets -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-8">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Weekly Outreach & Booking Trend (8 Weeks)</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Leads acquired vs verified meetings booked</p>
                </div>
                <a href="{{ route('performance.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">My Performance &rarr;</a>
            </div>
            <div id="booker-trend-chart" class="min-h-[270px]"></div>
        </div>

        <div class="crm-card p-5 lg:col-span-4 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-display font-bold text-base flex items-center gap-2" style="color: var(--text-primary);">
                        <i data-lucide="target" class="w-4 h-4 text-teal-500"></i> My Active Targets
                    </h2>
                    <a href="{{ route('targets.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">All</a>
                </div>
                <div class="space-y-3.5">
                    @forelse($activeTargets->take(4) as $target)
                        @php $p = $target->progress; @endphp
                        <div class="p-3 rounded-xl crm-subtle border crm-border">
                            <div class="flex items-center justify-between text-xs font-semibold mb-1.5">
                                <span class="truncate">{{ $target->title }}</span>
                                <span class="{{ $p['is_achieved'] ? 'text-emerald-500' : 'gam-accent-text' }}">{{ $p['percentage'] }}%</span>
                            </div>
                            <div class="gam-bar-track !h-2">
                                <div class="gam-bar-fill {{ $p['is_achieved'] ? 'bg-emerald-500' : '' }}"
                                     data-progress-width="{{ $p['capped_percentage'] }}%"></div>
                            </div>
                            <div class="flex justify-between text-[11px] mt-1" style="color: var(--text-muted);">
                                <span>{{ $p['current'] }} / {{ $p['target'] }}{{ $target->unit === 'percent' ? '%' : '' }}</span>
                                <span>Due {{ $target->period_end->format('M d') }}</span>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-center py-6" style="color: var(--text-muted);">No active targets assigned yet.</p>
                    @endforelse
                </div>
            </div>

            <!-- Achievements Quick Preview -->
            <div class="mt-5 pt-4 border-t crm-border">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold" style="color: var(--text-primary);">Recent Badges</span>
                    <a href="{{ route('achievements.index') }}" class="text-xs font-semibold text-purple-500 hover:underline">View All</a>
                </div>
                <div class="flex flex-wrap gap-2">
                    @forelse($achievements['items']->where('unlocked', true)->take(4) as $badge)
                        <span class="crm-badge badge-purple">
                            <i data-lucide="{{ $badge['achievement']->icon }}" class="w-3.5 h-3.5"></i>
                            {{ $badge['achievement']->title }}
                        </span>
                    @empty
                        <span class="text-xs" style="color: var(--text-muted);">Book your first meeting to unlock your first badge!</span>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Active & Completed Missions (Daily / Weekly / Monthly) + Activity Calendar -->
    @if(!empty($gamification))
        <x-mission-board :missions="$gamification['missions'] ?? []" :userId="auth()->id()" :hasConfiguredRules="$gamification['has_configured_rules'] ?? true" />
        <x-activity-calendar :calendar="$gamification['activity_calendar'] ?? []" :streak="$gamification['streak'] ?? []" :userId="auth()->id()" />
    @endif

    <!-- Ownership Expiry Alert + Booked Meetings + Recent Leads -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Ownership Expiry Countdown -->
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h3 class="font-display font-bold text-sm flex items-center gap-2">
                    <i data-lucide="hourglass" class="w-4 h-4 text-amber-500"></i> Ownership Expiring Soon
                </h3>
                <span class="crm-badge badge-amber">{{ $leadsNearExpiry->count() }}</span>
            </div>
            <div class="divide-y crm-border" data-mobile-load-more="4">
                @forelse($leadsNearExpiry as $lead)
                    <a href="{{ route('leads.show', $lead->id) }}" class="block p-4 hover:bg-amber-50/40 dark:hover:bg-amber-950/20 transition">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-sm">{{ $lead->business_name }}</span>
                            <span class="text-xs font-bold text-amber-600 dark:text-amber-400">{{ $lead->ownership_expires_at->diffForHumans() }}</span>
                        </div>
                        <p class="text-xs mt-1" style="color: var(--text-muted);">Add a follow-up or book a meeting to protect ownership.</p>
                    </a>
                @empty
                    <div class="p-6 text-center text-xs" style="color: var(--text-muted);">No leads expiring within the next 10 days.</div>
                @endforelse
            </div>
        </div>

        <!-- My Booked Meetings -->
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h3 class="font-display font-bold text-sm">My Booked Meetings</h3>
                <a href="{{ route('meetings.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">View All</a>
            </div>
            <div class="divide-y crm-border" data-mobile-load-more="4">
                @php $viewerTz = auth()->user()->timezone ?: 'UTC'; @endphp
                @forelse($myMeetings as $m)
                    @php $mClientTz = $m->client_timezone ?: 'UTC'; @endphp
                    <a href="{{ route('meetings.show', $m->id) }}" class="block p-4 hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate">{{ $m->lead?->business_name }}</span>
                            <div class="flex items-center gap-1 flex-shrink-0">
                                <span class="crm-badge {{ $m->qualification_badge_class }} !text-[10px]">{{ $m->qualification_label }}</span>
                                <span class="crm-badge {{ $m->status === 'confirmed' ? 'badge-blue' : ($m->status === 'completed' ? 'badge-emerald' : 'badge-rose') }} !text-[10px]">{{ ucfirst($m->status) }}</span>
                            </div>
                        </div>
                        <div class="text-xs mt-1" style="color: var(--text-muted);">
                            Assignee: <x-user-name :name="$m->assignee_display_name" :role="$m->assignee_role" size="xs" /> · <strong class="text-[#365CF5] dark:text-blue-400">Your Time: {{ $m->scheduled_start_utc->copy()->setTimezone($viewerTz)->format('M d, g:i A T') }}</strong>
                        </div>
                        @if($mClientTz !== $viewerTz)
                            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">
                                Client ({{ $mClientTz }}): {{ $m->scheduled_start_utc->copy()->setTimezone($mClientTz)->format('M d, g:i A T') }}
                            </div>
                        @endif
                    </a>
                @empty
                    <div class="p-6 text-center text-xs" style="color: var(--text-muted);">No meetings booked yet.</div>
                @endforelse
            </div>
        </div>

        <!-- My Recent Leads -->
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h3 class="font-display font-bold text-sm">My Latest Leads</h3>
                <a href="{{ route('leads.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">View All</a>
            </div>
            <div class="divide-y crm-border" data-mobile-load-more="4">
                @forelse($myLeads as $l)
                    <a href="{{ route('leads.show', $l->id) }}" class="block p-4 hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate">{{ $l->business_name }}</span>
                            <span class="crm-badge badge-slate">{{ ucfirst(str_replace('_', ' ', $l->status)) }}</span>
                        </div>
                        <div class="text-xs mt-1" style="color: var(--text-muted);">{{ $l->phone }} · {{ $l->created_at->diffForHumans() }}</div>
                    </a>
                @empty
                    <div class="p-6 text-center text-xs" style="color: var(--text-muted);">Start by adding or importing leads.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const bookerCharts = @json($charts);

    window.renderCrmChart('#booker-trend-chart', (t) => ({
        chart: { type: 'bar', height: 270 },
        series: [
            { name: 'Leads Added', type: 'column', data: bookerCharts.weekly_trend.leads },
            { name: 'Meetings Booked', type: 'line', data: bookerCharts.weekly_trend.booked }
        ],
        colors: t.themeName === 'gamification' ? ['#60A5FA', '#F5C76B'] : ['#365CF5', '#13B8A6'],
        stroke: { width: [0, 3], curve: 'smooth' },
        plotOptions: { bar: { borderRadius: 6, columnWidth: '45%' } },
        xaxis: { categories: bookerCharts.weekly_trend.labels, labels: { style: { colors: t.textColor, fontSize: '11px' } } },
        yaxis: { labels: { style: { colors: t.textColor }, formatter: (v) => Math.round(v) } },
        grid: { borderColor: t.gridColor, strokeDashArray: 4 },
        legend: { labels: { colors: t.textColor } },
        tooltip: { theme: t.mode },
        dataLabels: { enabled: false }
    }));
});
</script>
@endpush
