@extends('layouts.app')

@section('title', 'Closer Dashboard')
@section('header_title', 'Closer Revenue Desk')
@section('header_subtitle', 'Assigned prospects, joint meetings, active deals, targets & verified rankings')

@section('content')
<x-achievement-celebration :celebrations="$celebrations ?? collect()" />

<div class="space-y-6 animate-fade-up">
    @php
        $cGam = $gamification ?? [];
        $cLvlName = $cGam['current_level']['level']->name ?? ($cGam['current_level']['snapshot_name'] ?? 'Starter');
        $cLvlIcon = $cGam['current_level']['level']->icon ?? ($cGam['current_level']['icon'] ?? 'crown');
        $cNextLvl = $cGam['next_level'] ?? null;
        $cNextAch = $cGam['next_achievement'] ?? null;
        $cRep = $closerReportMetrics ?? [];

        $cMissionsFlat = collect($cGam['missions']['daily'] ?? [])
            ->merge($cGam['missions']['weekly'] ?? [])
            ->merge($cGam['missions']['monthly'] ?? []);
        $cClosestMission = $cMissionsFlat->where('is_completed', false)->sortByDesc('progress_pct')->first()
            ?? $cMissionsFlat->first();

        $cAchItems = collect($achievements['items'] ?? []);
        $cEarned = $cAchItems->where('unlocked', true)->count();
        $cInProgress = $cAchItems->where('unlocked', false)->filter(fn($i) => ($i['current_value'] ?? 0) > 0)->count();
        $cLocked = max(0, $cAchItems->count() - $cEarned - $cInProgress);

        $cRightTarget = $cNextAch ?: $cNextLvl;
        $cRightTitle = $cNextAch
            ? $cNextAch['achievement']->title
            : ($cNextLvl ? ('To ' . $cNextLvl['level']->name) : 'All Unlocked');
        $cRightSubLabel = $cNextAch
            ? 'Next Achievement'
            : ($cNextLvl ? 'To ' . $cNextLvl['level']->name : 'Mastery');
        $cRightPct = $cRightTarget['progress_pct'] ?? 100;
        $cRightReqText = $cRightTarget['exact_requirement_text'] ?? 'All configured milestones unlocked';
        $cRightTier = $cNextLvl ? $cNextLvl['level']->name : ($cNextAch ? ($cNextAch['achievement']->color ?: 'gold') : $cLvlName);
        $cRightIcon = $cNextAch ? ($cNextAch['achievement']->icon ?: 'trophy') : ($cNextLvl ? ($cNextLvl['level']->icon ?: 'medal') : 'crown');
    @endphp

    <!-- Compact Greeting & Direct Closer Shortcuts Bar -->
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
                    <span>Closer Rank: <strong style="color: var(--text-primary);">{{ $standing['role_rank'] ? '#' . $standing['role_rank'] . ' of ' . $standing['role_total'] : 'Unranked' }}</strong></span>
                </div>
            </div>
        </div>
        <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2">
            <a href="{{ route('deals.create') }}" class="btn-primary justify-center text-xs py-2">
                <i data-lucide="badge-dollar-sign" class="w-3.5 h-3.5"></i> Submit Deal
            </a>
            <a href="{{ route('pipeline.index') }}" class="btn-secondary justify-center text-xs py-2">
                <i data-lucide="kanban" class="w-3.5 h-3.5 text-emerald-500"></i> Sales Pipeline
            </a>
            <a href="{{ route('meetings.index') }}" class="btn-secondary justify-center text-xs py-2">
                <i data-lucide="video" class="w-3.5 h-3.5 text-[#365CF5]"></i> My Meetings
            </a>
            <a href="{{ route('reports.periodic') }}" class="btn-secondary justify-center text-xs py-2">
                <i data-lucide="file-bar-chart-2" class="w-3.5 h-3.5 text-teal-500"></i> My Reports
            </a>
        </div>
    </div>

    <!-- FIRST SCREEN: 3-Column Progress-First Closer Hero Grid -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-stretch">
        <!-- 1. Dedicated MY SCORE Hero Card -->
        <div class="crm-card gam-score-hero p-4 sm:p-6 xl:col-span-5 flex flex-col justify-between gap-4 sm:gap-5">
            <div class="flex items-start justify-between gap-3 sm:gap-4">
                <div class="min-w-0 flex-1">
                    <span class="text-[11px] font-bold uppercase tracking-widest gam-accent-text block">My Score</span>
                    <div class="flex items-baseline gap-2 mt-1.5 flex-wrap">
                        <span class="font-display font-extrabold text-3xl sm:text-4xl lg:text-5xl tracking-tight leading-none" style="color: var(--text-primary);"
                              data-countup="{{ $cGam['total_score'] ?? 0 }}">{{ number_format($cGam['total_score'] ?? 0) }}</span>
                        <span class="font-display font-bold text-sm sm:text-base gam-accent-text">Points</span>
                    </div>
                    <p class="text-xs mt-2" style="color: var(--text-secondary);">
                        <strong class="gam-accent-text">+{{ number_format($cGam['month_score'] ?? 0) }} pts</strong> this month ·
                        <strong>${{ number_format($totalApprovedDealValue, 0) }}</strong> approved value
                    </p>
                </div>
                <x-crm-emblem :size="88" variant="emerald" />
            </div>

            <div class="grid grid-cols-1 min-[420px]:grid-cols-3 gap-2 sm:gap-2.5">
                <div class="p-3 rounded-xl gam-gold-tile">
                    <div class="flex items-center gap-1.5 text-amber-500 dark:text-amber-300">
                        <i data-lucide="{{ $cLvlIcon }}" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span class="font-display font-extrabold text-sm truncate">{{ $cLvlName }}</span>
                    </div>
                    <div class="text-[10px] mt-0.5 truncate" style="color: var(--text-muted);">{{ $cGam['active_profile_title'] ?? 'Current Level' }}</div>
                </div>
                <div class="p-3 rounded-xl gam-gold-tile">
                    <div class="flex items-center gap-1.5 text-amber-500 dark:text-amber-300">
                        <i data-lucide="flame" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span class="font-display font-extrabold text-sm">{{ $cGam['streak']['current_days'] ?? 0 }}d Streak</span>
                    </div>
                    <div class="text-[10px] mt-0.5" style="color: var(--text-muted);">Best: {{ $cGam['streak']['longest_days'] ?? 0 }} working days</div>
                </div>
                <div class="p-3 rounded-xl gam-emerald-tile">
                    <div class="flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400">
                        <i data-lucide="trophy" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span class="font-display font-extrabold text-sm">{{ $approvedDeals }} Won</span>
                    </div>
                    <div class="text-[10px] mt-0.5" style="color: var(--text-muted);">{{ (int) ($cRep['meetings_held'] ?? 0) }} attended (mo)</div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                <a href="{{ route('pipeline.index') }}" class="btn-primary gam-cta-primary text-xs py-2.5 justify-center">
                    <span>Open Pipeline</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                </a>
                <a href="{{ route('gamification.history') }}" class="btn-secondary text-xs py-2.5 justify-center">
                    <i data-lucide="trophy" class="w-3.5 h-3.5 text-amber-500"></i>
                    <span>Missions &amp; History</span>
                </a>
            </div>
        </div>

        <!-- 2. Center Column: Closer Level Bar + Closest Mission & Achievement States -->
        <div class="xl:col-span-4 flex flex-col gap-4">
            <div class="crm-card gam-progress-surface p-5 space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <span class="text-[10px] font-bold uppercase tracking-widest block" style="color: var(--text-muted);">Level Progress</span>
                        @if($cNextLvl)
                            <div class="font-display font-extrabold text-sm mt-1 truncate" style="color: var(--text-primary);">
                                Next: {{ $cNextLvl['level']->name }}
                            </div>
                            <div class="text-xs font-medium mt-0.5" style="color: var(--text-secondary);">
                                {{ $cNextLvl['exact_requirement_text'] }}
                            </div>
                        @else
                            <div class="font-display font-extrabold text-sm mt-1" style="color: var(--text-primary);">
                                {{ $cLvlName }} · Top Level Reached
                            </div>
                            <div class="text-xs mt-0.5" style="color: var(--text-muted);">All configured Closer levels unlocked</div>
                        @endif
                    </div>
                    <x-metal-badge :tier="$cNextLvl ? $cNextLvl['level']->name : $cLvlName"
                                   :label="$cNextLvl ? $cNextLvl['level']->name : $cLvlName"
                                   :icon="$cNextLvl ? ($cNextLvl['level']->icon ?: 'medal') : $cLvlIcon"
                                   :size="56"
                                   :locked="(bool) $cNextLvl" />
                </div>
                <div class="space-y-1.5 pt-1">
                    <div class="gam-bar-track">
                        <div class="gam-bar-fill" data-progress-width="{{ $cNextLvl ? $cNextLvl['progress_pct'] : 100 }}%"></div>
                    </div>
                    <div class="flex items-center justify-between text-[11px]" style="color: var(--text-muted);">
                        <span>{{ $cNextLvl ? number_format($cNextLvl['current_count'], 0) . ' / ' . number_format($cNextLvl['threshold'], 0) : 'Complete' }}</span>
                        <span class="font-bold gam-accent-text">{{ $cNextLvl ? $cNextLvl['progress_pct'] : 100 }}%</span>
                    </div>
                </div>

                @php $cRet = $cGam['retention'] ?? null; @endphp
                @if(!empty($cRet) && ($cRet['has_rule'] ?? false))
                    @php
                        $cRetBadgeClass = match($cRet['status'] ?? '') {
                            'retained' => 'badge-emerald',
                            'at_risk', 'demoted' => 'badge-amber',
                            default => 'badge-blue',
                        };
                        $cRetBadgeLabel = match($cRet['status'] ?? '') {
                            'retained' => 'Retained',
                            'at_risk' => 'At Risk',
                            'demoted' => 'Stepped Down',
                            default => ($cRet['is_grace_month'] ?? false) ? 'New Tier' : 'Consistency',
                        };
                    @endphp
                    <div class="pt-2.5 mt-1 border-t crm-border space-y-1.5">
                        <div class="flex items-center justify-between gap-2 text-[11px]">
                            <span class="font-bold flex items-center gap-1" style="color: var(--text-secondary);">
                                <i data-lucide="shield-check" class="w-3.5 h-3.5 gam-accent-text"></i>
                                Monthly Retention
                            </span>
                            <span class="crm-badge {{ $cRetBadgeClass }} !text-[10px]">{{ $cRetBadgeLabel }}</span>
                        </div>
                        <div class="text-[11px] leading-snug" style="color: var(--text-muted);">{{ $cRet['status_text'] }}</div>
                        @if(($cRet['required_value'] ?? 0) > 0)
                            <div class="gam-bar-track !h-1.5">
                                <div class="gam-bar-fill {{ ($cRet['status'] ?? '') === 'retained' ? 'bg-emerald-500' : '' }}" data-progress-width="{{ $cRet['progress_pct'] ?? 0 }}%"></div>
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            <div class="crm-card p-5 flex-1 flex flex-col justify-between gap-3.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10px] font-bold uppercase tracking-widest" style="color: var(--text-muted);">Closest Active Mission</span>
                    <a href="{{ route('gamification.history') }}" class="text-[11px] font-semibold gam-accent-text hover:underline">All Missions &rarr;</a>
                </div>

                @if($cClosestMission)
                    @php $ccmUrl = route('gamification.missions.show', $cClosestMission['id']) . '?user_id=' . auth()->id(); @endphp
                    <button type="button" onclick="window.openMissionDetailModal('{{ $ccmUrl }}')"
                            class="w-full text-left p-3.5 rounded-xl border crm-border crm-subtle hover:border-emerald-500/45 transition cursor-pointer space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <span class="crm-badge {{ $cClosestMission['is_completed'] ? 'badge-emerald' : 'badge-amber' }} !text-[10px]">
                                    {{ ucfirst($cClosestMission['period_type']) }} · {{ $cClosestMission['is_completed'] ? 'Completed' : 'In Progress' }}
                                </span>
                                <div class="font-display font-bold text-sm mt-1 truncate" style="color: var(--text-primary);">{{ $cClosestMission['title'] }}</div>
                            </div>
                            @if(($cClosestMission['reward_points'] ?? 0) > 0)
                                <span class="crm-badge badge-amber !text-[10px] flex-shrink-0">+{{ $cClosestMission['reward_points'] }} pts</span>
                            @endif
                        </div>
                        <div class="gam-bar-track !h-2">
                            <div class="gam-bar-fill" data-progress-width="{{ $cClosestMission['progress_pct'] }}%"></div>
                        </div>
                        <div class="flex items-center justify-between text-[11px]" style="color: var(--text-muted);">
                            <span>{{ $cClosestMission['exact_requirement_text'] }}</span>
                            <span class="font-bold gam-accent-text">{{ $cClosestMission['progress_pct'] }}%</span>
                        </div>
                    </button>
                @else
                    <div class="p-3 rounded-xl crm-subtle border border-dashed crm-border text-xs text-center" style="color: var(--text-muted);">
                        No active Closer missions configured yet.
                    </div>
                @endif

                <div class="grid grid-cols-3 gap-2 pt-1 text-center">
                    <a href="{{ route('achievements.index') }}" class="p-2 rounded-xl crm-subtle border crm-border hover:border-emerald-500/40 transition">
                        <div class="font-display font-extrabold text-sm text-emerald-500">{{ $cEarned }}</div>
                        <div class="text-[10px] font-semibold" style="color: var(--text-muted);">Earned</div>
                    </a>
                    <a href="{{ route('achievements.index') }}" class="p-2 rounded-xl crm-subtle border crm-border hover:border-amber-500/40 transition">
                        <div class="font-display font-extrabold text-sm text-amber-500">{{ $cInProgress }}</div>
                        <div class="text-[10px] font-semibold" style="color: var(--text-muted);">In Progress</div>
                    </a>
                    <a href="{{ route('achievements.index') }}" class="p-2 rounded-xl crm-subtle border crm-border hover:border-slate-500/40 transition">
                        <div class="font-display font-extrabold text-sm" style="color: var(--text-secondary);">{{ $cLocked }}</div>
                        <div class="text-[10px] font-semibold" style="color: var(--text-muted);">Locked</div>
                    </a>
                </div>
            </div>
        </div>

        <!-- 3. Dedicated NEXT ACHIEVEMENT Panel with Segmented Ring -->
        <div class="crm-card gam-progress-surface p-5 xl:col-span-3 flex flex-col justify-between gap-4">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[10px] font-bold uppercase tracking-widest gam-accent-text flex items-center gap-1.5">
                    <i data-lucide="sparkles" class="w-3.5 h-3.5"></i> Next Achievement
                </span>
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider gam-metal-pill-gold">
                    <i data-lucide="crown" class="w-3 h-3"></i> {{ $cLvlName }}
                </span>
            </div>

            <div class="flex flex-col items-center text-center">
                <x-segmented-ring :percentage="$cRightPct" :size="154" :topLabel="$cRightSubLabel" />
                <h3 class="font-display font-extrabold text-sm mt-2 truncate max-w-full" style="color: var(--text-primary);">{{ $cRightTitle }}</h3>
                <p class="text-xs font-medium mt-0.5" style="color: var(--text-secondary);">{{ $cRightReqText }}</p>
            </div>

            <div class="space-y-2.5 pt-2 border-t crm-border">
                <div class="flex items-center justify-between gap-2.5 p-2.5 rounded-xl crm-subtle border crm-border">
                    <x-metal-badge :tier="$cRightTier" :label="$cNextAch ? 'BADGE' : $cRightTier" :icon="$cRightIcon" :size="38" :locked="(bool) $cRightTarget" />
                    <div class="min-w-0 flex-1">
                        <div class="text-[11px] font-bold truncate" style="color: var(--text-primary);">{{ $cNextAch ? $cNextAch['achievement']->title : ($cNextLvl ? $cNextLvl['level']->name . ' Tier' : 'Mastery') }}</div>
                        <div class="text-[10px]" style="color: var(--text-muted);">
                            {{ $cNextAch ? ('+' . $cNextAch['achievement']->points . ' pts reward') : ($cNextLvl && $cNextLvl['level']->bonus_points ? ('+' . $cNextLvl['level']->bonus_points . ' pts bonus') : 'Verified Closer progress') }}
                        </div>
                    </div>
                    <a href="{{ route('achievements.index') }}" class="text-[11px] font-bold gam-accent-text hover:underline flex-shrink-0">View</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Reconciled Monthly Closer Activity Strip (Distinct Icon Tiles) -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        <div class="crm-card p-3.5 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider block truncate" style="color: var(--text-muted);">Assigned Meetings</span>
                <div class="font-display font-extrabold text-xl mt-0.5 gam-accent-text" data-countup="{{ (int) ($cRep['assigned_meetings'] ?? 0) }}">{{ (int) ($cRep['assigned_meetings'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">{{ (int) ($cRep['client_no_shows'] ?? 0) }} no-show</span>
            </div>
            <div class="w-9 h-9 rounded-xl gam-icon-tile-primary flex items-center justify-center flex-shrink-0"><i data-lucide="video" class="w-4 h-4"></i></div>
        </div>
        <div class="crm-card p-3.5 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider block truncate" style="color: var(--text-muted);">Meetings Attended</span>
                <div class="font-display font-extrabold text-xl mt-0.5 text-emerald-500" data-countup="{{ (int) ($cRep['meetings_held'] ?? 0) }}">{{ (int) ($cRep['meetings_held'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">Verified held calls</span>
            </div>
            <div class="w-9 h-9 rounded-xl bg-emerald-500/12 text-emerald-500 flex items-center justify-center flex-shrink-0"><i data-lucide="user-check" class="w-4 h-4"></i></div>
        </div>
        <div class="crm-card p-3.5 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider block truncate" style="color: var(--text-muted);">Completed Follow-Ups</span>
                <div class="font-display font-extrabold text-xl mt-0.5 text-teal-500" data-countup="{{ (int) ($cRep['follow_ups_completed'] ?? 0) }}">{{ (int) ($cRep['follow_ups_completed'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">Of {{ (int) ($cRep['follow_ups_total'] ?? 0) }} tasks</span>
            </div>
            <div class="w-9 h-9 rounded-xl bg-teal-500/12 text-teal-500 flex items-center justify-center flex-shrink-0"><i data-lucide="check-circle-2" class="w-4 h-4"></i></div>
        </div>
        <div class="crm-card p-3.5 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider block truncate" style="color: var(--text-muted);">Follow-Up Meetings</span>
                <div class="font-display font-extrabold text-xl mt-0.5 text-purple-500" data-countup="{{ (int) ($cRep['follow_up_meetings_booked'] ?? 0) }}">{{ (int) ($cRep['follow_up_meetings_booked'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">Demos &amp; proposals</span>
            </div>
            <div class="w-9 h-9 rounded-xl gam-icon-tile-secondary flex items-center justify-center flex-shrink-0"><i data-lucide="calendar-plus" class="w-4 h-4"></i></div>
        </div>
        <div class="crm-card p-3.5 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider block truncate" style="color: var(--text-muted);">Approved Deals (Mo)</span>
                <div class="font-display font-extrabold text-xl mt-0.5 text-amber-500" data-countup="{{ (int) ($cRep['deals_approved'] ?? 0) }}">{{ (int) ($cRep['deals_approved'] ?? 0) }}</div>
                <span class="text-[10px]" style="color: var(--text-muted);">Verified wins</span>
            </div>
            <div class="w-9 h-9 rounded-xl bg-amber-500/12 text-amber-500 flex items-center justify-center flex-shrink-0"><i data-lucide="badge-dollar-sign" class="w-4 h-4"></i></div>
        </div>
    </div>

    <!-- Pending Qualification Reviews Action Card (Closer Pre-Meeting Check) -->
    @if(isset($pendingQualificationReviews) && $pendingQualificationReviews->isNotEmpty())
        <div class="crm-card p-5 border-amber-300 dark:border-amber-800/70 bg-amber-50/40 dark:bg-amber-950/20 space-y-3.5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-xl bg-amber-500 text-white flex items-center justify-center flex-shrink-0 shadow-md shadow-amber-500/25">
                        <i data-lucide="clipboard-check" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="font-display font-extrabold text-base">
                                {{ $pendingQualificationReviews->count() }} Assigned {{ \Illuminate\Support\Str::plural('Booking', $pendingQualificationReviews->count()) }} Awaiting Your Qualification Review
                            </h2>
                            <span class="crm-badge badge-amber">Pre-Meeting Check</span>
                        </div>
                        <p class="text-xs mt-0.5" style="color: var(--text-secondary);">
                            Inspect client &amp; Booker details before your call — click <strong>Qualify</strong> to credit the Booker or request Urgent Admin Disqualification with a reason.
                        </p>
                    </div>
                </div>
                <a href="{{ route('meetings.qualifications.index') }}" class="btn-secondary text-xs py-2 flex-shrink-0">
                    Open Review Queue &rarr;
                </a>
            </div>
            @php $closerViewerTz = auth()->user()->timezone ?: 'UTC'; @endphp
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($pendingQualificationReviews->take(3) as $pq)
                    <div class="p-3.5 rounded-xl border crm-border flex flex-col justify-between gap-2.5" style="background-color: var(--bg-card);">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <a href="{{ route('meetings.show', $pq->id) }}" class="font-display font-bold text-sm hover:text-[#365CF5] truncate">{{ $pq->lead?->business_name ?? 'Lead #' . $pq->lead_id }}</a>
                                <span class="crm-badge badge-amber !text-[10px]">Pending</span>
                            </div>
                            <div class="text-[11px] mt-1" style="color: var(--text-muted);">
                                Booked by <strong><x-user-name :user="$pq->bookedBy" role="booker" size="xs" fallback="N/A" /></strong> · {{ $pq->scheduled_start_utc->copy()->setTimezone($closerViewerTz)->format('M d, g:i A T') }}
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <form method="POST" action="{{ route('meetings.qualify', $pq->id) }}" class="inline">
                                @csrf
                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer transition">
                                    <i data-lucide="check-circle-2" class="w-3 h-3"></i> Qualify
                                </button>
                            </form>
                            <a href="{{ route('meetings.show', $pq->id) }}" class="btn-secondary !py-1 !px-2.5 text-[11px]">Inspect Details</a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Primary Closer KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="crm-card crm-card-hover p-5">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Approved Deal Value</p>
                    <h3 class="font-display font-extrabold text-3xl mt-1.5 text-emerald-600 dark:text-emerald-400"
                        data-countup="{{ $totalApprovedDealValue }}" data-prefix="$" data-decimals="0">${{ number_format($totalApprovedDealValue, 0) }}</h3>
                    <p class="text-xs mt-2 flex items-center gap-1.5" style="color: var(--text-secondary);">
                        <span class="crm-badge badge-emerald">{{ $approvedDeals }} Deals Won</span>
                        <span>{{ $closureRequestsPending }} Pending</span>
                    </p>
                </div>
                <div class="w-11 h-11 rounded-2xl bg-emerald-500/12 text-emerald-500 flex items-center justify-center">
                    <i data-lucide="badge-dollar-sign" class="w-5 h-5"></i>
                </div>
            </div>
        </div>

        <div class="crm-card crm-card-hover p-5">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Active Pipeline</p>
                    <h3 class="font-display font-extrabold text-3xl mt-1.5" data-countup="{{ $activePipeline }}">{{ $activePipeline }}</h3>
                    <p class="text-xs mt-2 flex items-center gap-1.5" style="color: var(--text-secondary);">
                        <span class="crm-badge badge-blue">{{ $totalAssignedClients }} Assigned</span>
                        <span>{{ $activeNegotiations }} Negotiating</span>
                    </p>
                </div>
                <div class="w-11 h-11 rounded-2xl gam-icon-tile-primary flex items-center justify-center">
                    <i data-lucide="kanban" class="w-5 h-5"></i>
                </div>
            </div>
        </div>

        <div class="crm-card crm-card-hover p-5">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Meetings Schedule</p>
                    <h3 class="font-display font-extrabold text-3xl mt-1.5 text-purple-600 dark:text-purple-400" data-countup="{{ $upcomingMeetings }}">{{ $upcomingMeetings }}</h3>
                    <p class="text-xs mt-2 flex items-center gap-1.5" style="color: var(--text-secondary);">
                        <span class="crm-badge badge-purple">{{ $todaysMeetings }} Today</span>
                        <span>{{ $completedMeetings }} Completed · {{ $followUpMeetingsCount }} Follow-ups</span>
                    </p>
                </div>
                <div class="w-11 h-11 rounded-2xl gam-icon-tile-secondary flex items-center justify-center">
                    <i data-lucide="video" class="w-5 h-5"></i>
                </div>
            </div>
        </div>

        <div class="crm-card crm-card-hover p-5">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Demos & Proposals</p>
                    <h3 class="font-display font-extrabold text-3xl mt-1.5" data-countup="{{ $demosRequested + $proposalsSent }}">{{ $demosRequested + $proposalsSent }}</h3>
                    <p class="text-xs mt-2 flex items-center gap-1.5" style="color: var(--text-secondary);">
                        <span class="crm-badge badge-teal">{{ $demosRequested }} Demos</span>
                        <span class="crm-badge badge-amber">{{ $proposalsSent }} Proposals</span>
                    </p>
                </div>
                <div class="w-11 h-11 rounded-2xl bg-[#13B8A6]/12 text-[#13B8A6] flex items-center justify-center">
                    <i data-lucide="presentation" class="w-5 h-5"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Real Charts: Monthly Approved Revenue + Active Pipeline Funnel -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-7">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base">Monthly Revenue & Deals Trend</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Admin-approved deal closures over the last 6 months</p>
                </div>
                <a href="{{ route('performance.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">My Performance &rarr;</a>
            </div>
            <div id="closer-revenue-chart" class="min-h-[260px]"></div>
        </div>

        <div class="crm-card p-5 lg:col-span-5">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base">Pipeline Stage Distribution</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Your assigned clients across sales stages</p>
                </div>
            </div>
            <div id="closer-funnel-chart" class="min-h-[260px]"></div>
        </div>
    </div>

    <!-- Active & Completed Closer Missions + Activity Calendar -->
    @if(!empty($gamification))
        <x-mission-board :missions="$gamification['missions'] ?? []" :userId="auth()->id()" :hasConfiguredRules="$gamification['has_configured_rules'] ?? true" />
        <x-activity-calendar :calendar="$gamification['activity_calendar'] ?? []" :streak="$gamification['streak'] ?? []" :userId="auth()->id()" />
    @endif

    <!-- Upcoming Meetings + Active Targets + Pending Follow-Ups -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Upcoming Joint Meetings -->
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h3 class="font-display font-bold text-sm">Upcoming Joint Meetings</h3>
                <a href="{{ route('meetings.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">All Meetings</a>
            </div>
            <div class="divide-y crm-border" data-mobile-load-more="4">
                @php $viewerTz = auth()->user()->timezone ?: 'UTC'; @endphp
                @forelse($schedule as $m)
                    @php $mClientTz = $m->client_timezone ?: 'UTC'; @endphp
                    <a href="{{ route('meetings.show', $m->id) }}" class="block p-4 hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate">{{ $m->lead?->business_name }}</span>
                            <div class="flex items-center gap-1 flex-shrink-0">
                                <span class="crm-badge {{ $m->qualification_badge_class }} !text-[10px]">{{ $m->qualification_label }}</span>
                                <span class="crm-badge {{ $m->is_first_meeting ? 'badge-blue' : 'badge-purple' }} !text-[10px]">{{ $m->is_first_meeting ? '1st Call' : 'Follow-up' }}</span>
                            </div>
                        </div>
                        <div class="text-xs mt-1" style="color: var(--text-muted);">
                            <strong class="text-[#365CF5] dark:text-blue-400">Your Time: {{ $m->scheduled_start_utc->copy()->setTimezone($viewerTz)->format('M d, g:i A T') }}</strong> · Booked by <x-user-name :user="$m->bookedBy" role="booker" size="xs" fallback="N/A" />
                        </div>
                        @if($mClientTz !== $viewerTz)
                            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">
                                Client ({{ $mClientTz }}): {{ $m->scheduled_start_utc->copy()->setTimezone($mClientTz)->format('M d, g:i A T') }}
                            </div>
                        @endif
                    </a>
                @empty
                    <div class="p-6 text-center text-xs" style="color: var(--text-muted);">No upcoming confirmed meetings.</div>
                @endforelse
            </div>
        </div>

        <!-- Closer Active Targets -->
        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-display font-bold text-sm flex items-center gap-1.5">
                    <i data-lucide="target" class="w-4 h-4 text-teal-500"></i> Active Targets
                </h3>
                <a href="{{ route('targets.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">All</a>
            </div>
            <div class="space-y-3">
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
                            <span>{{ $target->unit === 'currency' ? '$' . number_format($p['current'], 0) : $p['current'] }} / {{ $target->unit === 'currency' ? '$' . number_format($p['target'], 0) : $p['target'] }}</span>
                            <span>Ends {{ $target->period_end->format('M d') }}</span>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-center py-6" style="color: var(--text-muted);">No active targets assigned yet.</p>
                @endforelse
            </div>
        </div>

        <!-- Pending Follow-Up Tasks -->
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h3 class="font-display font-bold text-sm">Follow-up Tasks ({{ $followUpsDue }} Due)</h3>
                <a href="{{ route('pipeline.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Pipeline</a>
            </div>
            <div class="divide-y crm-border">
                @forelse($pendingTasks as $task)
                    <div class="p-4 hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition flex items-start justify-between gap-3">
                        <a href="{{ route('leads.show', $task->lead_id) }}" class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-semibold text-sm truncate">{{ $task->title }}</span>
                                <span class="crm-badge badge-amber !text-[10px]">{{ ucfirst($task->task_type) }}</span>
                            </div>
                            <div class="text-xs mt-1" style="color: var(--text-muted);">
                                {{ $task->lead?->business_name }} · Due {{ $task->due_date->format('M d, g:i A') }}
                            </div>
                        </a>
                        <form method="POST" action="{{ route('followups.complete', $task->id) }}" class="flex-shrink-0">
                            @csrf
                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer transition" title="Mark follow-up completed">
                                <i data-lucide="check" class="w-3 h-3"></i> Done
                            </button>
                        </form>
                    </div>
                @empty
                    <div class="p-6 text-center text-xs" style="color: var(--text-muted);">No pending follow-up tasks.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const closerCharts = @json($charts);

    window.renderCrmChart('#closer-revenue-chart', (t) => ({
        chart: { type: 'area', height: 260 },
        series: [
            { name: 'Approved Value ($)', data: closerCharts.monthly_trend.revenue },
            { name: 'Deals Won', type: 'line', data: closerCharts.monthly_trend.deals }
        ],
        colors: t.themeName === 'gamification' ? ['#60A5FA', '#F5C76B'] : ['#13B8A6', '#7C5CFC'],
        stroke: { curve: 'smooth', width: [2.5, 2.5] },
        fill: { type: ['gradient', 'solid'], gradient: { opacityFrom: 0.35, opacityTo: 0.03 } },
        xaxis: { categories: closerCharts.monthly_trend.labels, labels: { style: { colors: t.textColor, fontSize: '11px' } } },
        yaxis: [
            { labels: { style: { colors: t.textColor }, formatter: (v) => '$' + Math.round(v).toLocaleString() } },
            { opposite: true, labels: { style: { colors: t.textColor }, formatter: (v) => Math.round(v) } }
        ],
        grid: { borderColor: t.gridColor, strokeDashArray: 4 },
        legend: { labels: { colors: t.textColor } },
        tooltip: { theme: t.mode },
        dataLabels: { enabled: false }
    }));

    window.renderCrmChart('#closer-funnel-chart', (t) => ({
        chart: { type: 'bar', height: 260 },
        series: [{ name: 'Clients', data: closerCharts.pipeline_funnel.counts }],
        colors: t.themeName === 'gamification' ? ['#60A5FA'] : ['#365CF5'],
        plotOptions: { bar: { horizontal: true, borderRadius: 5, barHeight: '60%' } },
        xaxis: { categories: closerCharts.pipeline_funnel.labels, labels: { style: { colors: t.textColor }, formatter: (v) => Math.round(v) } },
        yaxis: { labels: { style: { colors: t.textColor, fontSize: '11px' } } },
        grid: { borderColor: t.gridColor, strokeDashArray: 4 },
        tooltip: { theme: t.mode },
        dataLabels: { enabled: false }
    }));
});
</script>
@endpush
