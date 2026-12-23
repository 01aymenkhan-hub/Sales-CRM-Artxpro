@extends('layouts.app')

@section('title', 'Admin Executive Dashboard')
@section('header_title', 'Executive Overview')
@section('header_subtitle', 'Company-wide pipeline velocity, verified revenue, meeting attendance & team standings')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Top Control Bar: Date Period, Role Filter, Individual Drill-Down & Admin Quick Actions -->
    <div class="crm-filter-panel p-3.5 sm:p-4 flex flex-col xl:flex-row xl:items-center justify-between gap-3.5 sm:gap-4">
        <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap items-center gap-1.5 sm:gap-2">
            @foreach(['today' => 'Today', '7d' => 'Last 7 Days', '30d' => 'Last 30 Days', 'month' => 'This Month', '90d' => 'Last 90 Days', 'all' => 'All Time'] as $key => $label)
                <a href="{{ route('dashboard', array_filter(['range' => $key, 'role' => ($roleFilter ?? 'all') !== 'all' ? $roleFilter : null, 'user_id' => $personFilter ?? null])) }}"
                   class="px-2.5 sm:px-3 py-1.5 rounded-xl text-[11px] sm:text-xs font-semibold transition-all border {{ $range === $key ? 'gam-tab-active' : 'crm-border gam-tab-idle' }}"
                   style="{{ $range !== $key ? 'background-color: var(--bg-card); color: var(--text-secondary);' : '' }}">
                    {{ $label }}
                </a>
            @endforeach

            <input type="hidden" name="range" value="{{ $range }}">
            <select name="role" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5" aria-label="Filter by Role">
                <option value="all" {{ ($roleFilter ?? 'all') === 'all' ? 'selected' : '' }}>All Roles</option>
                <option value="booker" {{ ($roleFilter ?? 'all') === 'booker' ? 'selected' : '' }}>Bookers Only</option>
                <option value="closer" {{ ($roleFilter ?? 'all') === 'closer' ? 'selected' : '' }}>Closers Only</option>
            </select>
            @if(isset($teamMembers) && $teamMembers->isNotEmpty())
                <select name="user_id" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5" aria-label="Filter by Team Member">
                    <option value="">All Team Members</option>
                    @foreach($teamMembers as $tm)
                        @php
                            $tmRole = \App\Models\User::roleBadgeMeta($tm->role?->name, $tm->name)['label'];
                            $tmDisplay = $tm->clean_name . ' · ' . $tmRole;
                        @endphp
                        <option value="{{ $tm->id }}" {{ (int) ($personFilter ?? 0) === (int) $tm->id ? 'selected' : '' }}>
                            {{ $tmDisplay }}
                        </option>
                    @endforeach
                </select>
            @endif
        </form>
        <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2">
            <a href="{{ route('gamification.settings') }}" class="btn-secondary justify-center text-center text-[11px] sm:text-xs py-2 px-2 sm:px-3 border-amber-300 text-amber-700 dark:text-amber-300 min-w-0">
                <i data-lucide="trophy" class="w-3.5 h-3.5 text-amber-500 flex-shrink-0"></i> <span class="truncate">Gamification</span>
            </a>
            <a href="{{ route('meetings.qualifications.index') }}" class="btn-secondary justify-center text-center text-[11px] sm:text-xs py-2 px-2 sm:px-3 {{ ($urgentDisqualificationCount ?? 0) > 0 ? 'border-rose-400 text-rose-700 dark:text-rose-300' : '' }} min-w-0">
                <i data-lucide="shield-alert" class="w-3.5 h-3.5 {{ ($urgentDisqualificationCount ?? 0) > 0 ? 'text-rose-500' : 'text-emerald-500' }} flex-shrink-0"></i>
                <span class="truncate">Qualifications</span>
                @if(($urgentDisqualificationCount ?? 0) > 0)
                    <span class="ml-0.5 px-1.5 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-bold flex-shrink-0">{{ $urgentDisqualificationCount }}</span>
                @endif
            </a>
            <a href="{{ route('targets.index') }}" class="btn-secondary justify-center text-center text-[11px] sm:text-xs py-2 px-2 sm:px-3 min-w-0">
                <i data-lucide="target" class="w-3.5 h-3.5 text-teal-500 flex-shrink-0"></i> <span class="truncate">Targets</span>
            </a>
            <a href="{{ route('users.create') }}" class="btn-primary justify-center text-center text-[11px] sm:text-xs py-2 px-2 sm:px-3 min-w-0">
                <i data-lucide="user-plus" class="w-3.5 h-3.5 flex-shrink-0"></i> <span class="truncate">Add Member</span>
            </a>
        </div>
    </div>

    <!-- URGENT Disqualification Approval Banner (Admin / Sales Head) -->
    @if(($urgentDisqualificationCount ?? 0) > 0 && isset($urgentDisqualifications) && $urgentDisqualifications->isNotEmpty())
        <div class="crm-card p-5 border-2 border-rose-400 dark:border-rose-700 bg-rose-50/60 dark:bg-rose-950/25 space-y-3.5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-xl bg-rose-600 text-white flex items-center justify-center flex-shrink-0 shadow-md shadow-rose-600/30 animate-pulse">
                        <i data-lucide="shield-alert" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="font-display font-extrabold text-base text-rose-800 dark:text-rose-200">
                                URGENT: {{ $urgentDisqualificationCount }} Meeting Disqualification {{ \Illuminate\Support\Str::plural('Approval', $urgentDisqualificationCount) }} Pending
                            </h2>
                            <span class="crm-badge badge-rose">Action Required</span>
                        </div>
                        <p class="text-xs text-rose-700/90 dark:text-rose-300/90 mt-0.5">
                            Closers flagged these booked meetings as unqualified. Leads stay active until you approve or reject each request.
                        </p>
                    </div>
                </div>
                <a href="{{ route('meetings.qualifications.index', ['qualification_status' => \App\Models\Meeting::QUALIFICATION_DISQUALIFICATION_PENDING]) }}" class="btn-danger text-xs py-2 flex-shrink-0">
                    Open Urgent Queue &rarr;
                </a>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($urgentDisqualifications->take(3) as $uq)
                    <a href="{{ route('meetings.show', $uq->id) }}" class="block p-3.5 rounded-xl border border-rose-200 dark:border-rose-800/70 hover:border-rose-400 transition" style="background-color: var(--bg-card);">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-display font-bold text-sm truncate">{{ $uq->lead?->business_name ?? 'Lead #' . $uq->lead_id }}</span>
                            <span class="text-[10px] font-bold text-rose-600 dark:text-rose-400 flex-shrink-0">{{ $uq->disqualification_requested_at?->diffForHumans() }}</span>
                        </div>
                        <div class="text-[11px] mt-1" style="color: var(--text-muted);">
                            Closer: <strong><x-user-name :user="$uq->disqualificationRequestedByUser ?? $uq->closer" role="closer" size="xs" fallback="Closer" /></strong> · Booker: <x-user-name :user="$uq->bookedBy" role="booker" size="xs" fallback="N/A" />
                        </div>
                        <p class="text-xs mt-1.5 text-rose-700 dark:text-rose-300 line-clamp-2">
                            "{{ \Illuminate\Support\Str::limit($uq->disqualification_reason, 110) }}"
                        </p>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @php
        $adminTeamScore = ($bookerTeamRows ?? collect())->sum('score') + ($closerTeamRows ?? collect())->sum('score');
        $adminPeriodScore = ($bookerTeamRows ?? collect())->sum('period_points') + ($closerTeamRows ?? collect())->sum('period_points');
        $activeTargetTotal = $activeTargets->count();
        $targetCompletionPct = $activeTargetTotal > 0 ? round(($targetsAchievedCount / $activeTargetTotal) * 100, 1) : 0;
    @endphp

    <!-- FIRST SCREEN: Executive 3-Column Gamification & Performance Progress Hero -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-stretch">
        <!-- 1. Executive Revenue & Team Score Hero Card -->
        <div class="crm-card gam-score-hero p-4 sm:p-6 xl:col-span-5 flex flex-col justify-between gap-4 sm:gap-5">
            <div class="flex items-start justify-between gap-3 sm:gap-4">
                <div class="min-w-0 flex-1">
                    <span class="text-[11px] font-bold uppercase tracking-widest gam-accent-text block">Verified Team Performance</span>
                    <div class="flex items-baseline gap-2 mt-1.5 flex-wrap">
                        <span class="font-display font-extrabold text-3xl sm:text-4xl lg:text-5xl tracking-tight leading-none" style="color: var(--text-primary);"
                              data-countup="{{ $totalApprovedDealValue }}" data-prefix="$" data-decimals="0">${{ number_format($totalApprovedDealValue, 0) }}</span>
                        <span class="font-display font-bold text-sm gam-accent-text">Approved</span>
                    </div>
                    <p class="text-xs mt-2" style="color: var(--text-secondary);">
                        Team Score: <strong class="gam-accent-text">{{ number_format($adminTeamScore) }} pts</strong>
                        (+{{ number_format($adminPeriodScore) }} in selected period)
                    </p>
                </div>
                <x-crm-emblem :size="86" variant="emerald" />
            </div>

            <div class="grid grid-cols-1 min-[400px]:grid-cols-3 gap-2 sm:gap-2.5">
                <div class="p-2.5 sm:p-3 rounded-xl gam-gold-tile min-w-0">
                    <div class="flex items-center gap-1.5 text-amber-500 dark:text-amber-300">
                        <i data-lucide="trophy" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span class="font-display font-extrabold text-xs sm:text-sm truncate">{{ $approvedDeals }} Won</span>
                    </div>
                    <div class="text-[10px] mt-0.5 truncate" style="color: var(--text-muted);">{{ $alreadyClientsCount }} Clients</div>
                </div>
                <div class="p-2.5 sm:p-3 rounded-xl gam-emerald-tile min-w-0">
                    <div class="flex items-center gap-1.5 text-emerald-500">
                        <i data-lucide="users" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span class="font-display font-extrabold text-xs sm:text-sm truncate">{{ $activeUsers }} Active</span>
                    </div>
                    <div class="text-[10px] mt-0.5 truncate" style="color: var(--text-muted);">{{ $totalBookers }}B · {{ $totalClosers }}C</div>
                </div>
                <div class="p-2.5 sm:p-3 rounded-xl gam-gold-tile min-w-0">
                    <div class="flex items-center gap-1.5 text-amber-500 dark:text-amber-300">
                        <i data-lucide="file-check-2" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span class="font-display font-extrabold text-xs sm:text-sm truncate">{{ $closureRequestsPending }} Pending</span>
                    </div>
                    <div class="text-[10px] mt-0.5 truncate" style="color: var(--text-muted);">Deal approvals</div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2.5">
                <a href="{{ route('calling_board.index') }}" class="btn-primary gam-cta-primary text-xs py-2.5 justify-center">
                    <i data-lucide="phone-call" class="w-3.5 h-3.5"></i>
                    <span>Calling Board</span>
                </a>
                <a href="{{ route('meetings.create') }}" class="btn-secondary text-xs py-2.5 justify-center">
                    <i data-lucide="calendar-plus" class="w-3.5 h-3.5 text-[#365CF5]"></i>
                    <span>Book Meeting</span>
                </a>
                <a href="{{ route('gamification.settings') }}" class="btn-secondary text-xs py-2.5 justify-center">
                    <i data-lucide="trophy" class="w-3.5 h-3.5 text-amber-500"></i>
                    <span>Gamification Rules</span>
                </a>
                <a href="{{ route('reports.periodic') }}" class="btn-secondary text-xs py-2.5 justify-center">
                    <i data-lucide="file-bar-chart-2" class="w-3.5 h-3.5 text-teal-500"></i>
                    <span>Team Reports</span>
                </a>
            </div>
        </div>

        <!-- 2. Center Column: Top Booker & Top Closer Role Leaders with Metallic Badges -->
        <div class="xl:col-span-4 flex flex-col gap-4">
            <div class="crm-card gam-progress-surface p-4 flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <span class="text-[10px] font-bold uppercase tracking-widest gam-accent-text block">Top Booker (Role Metrics)</span>
                    @if(!empty($topBooker))
                        <div class="font-display font-extrabold text-sm mt-1 truncate"><x-user-name :user="$topBooker['user']" role="booker" size="xs" /></div>
                        <div class="text-[11px] mt-0.5" style="color: var(--text-secondary);">
                            <strong>{{ $topBooker['metrics']['meetings_booked'] }}</strong> booked ·
                            <strong>{{ $topBooker['metrics']['logged_calls'] }}</strong> calls ·
                            <strong>{{ number_format($topBooker['score']) }}</strong> pts
                        </div>
                        <div class="text-[10px] mt-1 text-amber-500 font-semibold">Level: {{ $topBooker['level'] }} · {{ $topBooker['streak'] }}d streak</div>
                    @else
                        <div class="text-xs mt-1" style="color: var(--text-muted);">No active Booker activity in selected filter.</div>
                    @endif
                </div>
                <x-metal-badge tier="silver" :label="!empty($topBooker) ? $topBooker['level'] : 'BOOKER'" icon="phone-call" :size="52" :locked="empty($topBooker)" />
            </div>

            <div class="crm-card gam-progress-surface p-4 flex items-center justify-between gap-3 flex-1">
                <div class="min-w-0 flex-1">
                    <span class="text-[10px] font-bold uppercase tracking-widest text-amber-500 block">Top Closer (Role Metrics)</span>
                    @if(!empty($topCloser))
                        <div class="font-display font-extrabold text-sm mt-1 truncate"><x-user-name :user="$topCloser['user']" role="closer" size="xs" /></div>
                        <div class="text-[11px] mt-0.5" style="color: var(--text-secondary);">
                            <strong>{{ $topCloser['metrics']['deals_approved'] }}</strong> won ·
                            <strong>{{ $topCloser['metrics']['meetings_held'] }}</strong> held ·
                            <strong>{{ number_format($topCloser['score']) }}</strong> pts
                        </div>
                        <div class="text-[10px] mt-1 text-amber-500 font-semibold">Level: {{ $topCloser['level'] }} · {{ $topCloser['streak'] }}d streak</div>
                    @else
                        <div class="text-xs mt-1" style="color: var(--text-muted);">No active Closer activity in selected filter.</div>
                    @endif
                </div>
                <x-metal-badge tier="gold" :label="!empty($topCloser) ? $topCloser['level'] : 'CLOSER'" icon="crown" :size="52" :locked="empty($topCloser)" />
            </div>
        </div>

        <!-- 3. Right Column: Team Target Completion Segmented Ring Panel -->
        <div class="crm-card gam-progress-surface p-5 xl:col-span-3 flex flex-col justify-between gap-3">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[10px] font-bold uppercase tracking-widest gam-accent-text">Target Completion</span>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold gam-metal-pill-gold">
                    {{ $targetsAchievedCount }}/{{ $activeTargetTotal }} Hit
                </span>
            </div>
            <div class="flex flex-col items-center text-center">
                <x-segmented-ring :percentage="$targetCompletionPct" :size="146" topLabel="Targets Hit" />
                <p class="text-xs font-medium mt-1.5" style="color: var(--text-secondary);">
                    {{ $activeTargetTotal > 0 ? "{$targetsAchievedCount} of {$activeTargetTotal} active goals reached" : 'No active targets configured' }}
                </p>
            </div>
            <div class="pt-2 border-t crm-border flex items-center justify-between text-xs">
                <span style="color: var(--text-muted);">{{ ($recentGamificationUnlocks ?? collect())->count() }} recent unlocks</span>
                <a href="{{ route('targets.index') }}" class="font-bold gam-accent-text hover:underline">Manage &rarr;</a>
            </div>
        </div>
    </div>

    <!-- Primary Executive KPI Row -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <!-- Approved Deal Value -->
        <div class="crm-card crm-card-hover p-4 sm:p-5 relative overflow-hidden">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Approved Deal Value</p>
                    <h3 class="font-display font-extrabold text-2xl sm:text-3xl mt-1.5 text-emerald-600 dark:text-emerald-400"
                        data-countup="{{ $totalApprovedDealValue }}" data-prefix="$" data-decimals="0">${{ number_format($totalApprovedDealValue, 0) }}</h3>
                    <p class="text-xs mt-2 flex flex-wrap items-center gap-1.5" style="color: var(--text-secondary);">
                        <span class="crm-badge badge-emerald">{{ $approvedDeals }} Won</span>
                        <span>{{ $alreadyClientsCount }} Already Clients</span>
                    </p>
                </div>
                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#13B8A6] to-[#0D9488] text-white flex items-center justify-center flex-shrink-0 shadow-lg shadow-teal-500/25">
                    <i data-lucide="badge-dollar-sign" class="w-5 h-5"></i>
                </div>
            </div>
        </div>

        <!-- Pending Deal Approvals -->
        <div class="crm-card crm-card-hover p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Pending Closures</p>
                    <h3 class="font-display font-extrabold text-2xl sm:text-3xl mt-1.5" style="color: var(--text-primary);"
                        data-countup="{{ $closureRequestsPending }}">{{ $closureRequestsPending }}</h3>
                    <p class="text-xs mt-2 flex flex-wrap items-center gap-1.5" style="color: var(--text-secondary);">
                        <span class="crm-badge badge-amber">{{ $activeDeals }} Active Deals</span>
                        <span>{{ $proposalsPending }} Proposals</span>
                    </p>
                </div>
                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#F59E0B] to-[#D97706] text-white flex items-center justify-center flex-shrink-0 shadow-lg shadow-amber-500/25">
                    <i data-lucide="file-check-2" class="w-5 h-5"></i>
                </div>
            </div>
        </div>

        <!-- Total Leads & Active -->
        <div class="crm-card crm-card-hover p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Total CRM Leads</p>
                    <h3 class="font-display font-extrabold text-2xl sm:text-3xl mt-1.5" style="color: var(--text-primary);"
                        data-countup="{{ $totalLeads }}">{{ $totalLeads }}</h3>
                    <p class="text-xs mt-2 flex flex-wrap items-center gap-1.5" style="color: var(--text-secondary);">
                        <span class="crm-badge badge-blue">{{ $activeLeads }} Active</span>
                        <span>{{ $dncRecordsCount }} DNC</span>
                    </p>
                </div>
                <div class="w-11 h-11 rounded-2xl gam-icon-tile-solid-primary flex items-center justify-center flex-shrink-0 shadow-lg">
                    <i data-lucide="users" class="w-5 h-5"></i>
                </div>
            </div>
        </div>

        <!-- Meetings & Attendance -->
        <div class="crm-card crm-card-hover p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider" style="color: var(--text-muted);">Upcoming Meetings</p>
                    <h3 class="font-display font-extrabold text-2xl sm:text-3xl mt-1.5" style="color: var(--text-primary);"
                        data-countup="{{ $upcomingMeetings }}">{{ $upcomingMeetings }}</h3>
                    <p class="text-xs mt-2 flex flex-wrap items-center gap-1.5" style="color: var(--text-secondary);">
                        <span class="crm-badge badge-purple">{{ $meetingsToday }} Today</span>
                        <span>{{ $completedMeetings }} Held · {{ $clientNoShows }} No-Show</span>
                    </p>
                </div>
                <div class="w-11 h-11 rounded-2xl gam-icon-tile-solid-secondary flex items-center justify-center flex-shrink-0 shadow-lg">
                    <i data-lucide="video" class="w-5 h-5"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Secondary Operations & Team Strip -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5 sm:gap-3">
        <div class="crm-card p-4">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Active Team</div>
            <div class="font-display font-bold text-xl mt-1">{{ $activeUsers }}</div>
            <div class="text-[11px] mt-0.5 gam-accent-text">{{ $totalBookers }} Bookers · {{ $totalClosers }} Closers</div>
        </div>
        <div class="crm-card p-4">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Follow-ups Due</div>
            <div class="font-display font-bold text-xl mt-1 {{ $followUpsDue > 0 ? 'text-amber-500' : '' }}">{{ $followUpsDue }}</div>
            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">Scheduled tasks</div>
        </div>
        <div class="crm-card p-4">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Client No-Shows</div>
            <div class="font-display font-bold text-xl mt-1 text-rose-500">{{ $clientNoShows }}</div>
            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">{{ $cancelledMeetings }} cancelled</div>
        </div>
        <div class="crm-card p-4">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">DNC Registry</div>
            <div class="font-display font-bold text-xl mt-1">{{ $dncRecordsCount }}</div>
            <div class="text-[11px] mt-0.5 text-rose-500">Global blocklist</div>
        </div>
        <div class="crm-card p-4">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Not Interested Hold</div>
            <div class="font-display font-bold text-xl mt-1">{{ $notInterestedRecordsCount }}</div>
            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">60-day cool-down</div>
        </div>
        <div class="crm-card p-4">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Targets Hit</div>
            <div class="font-display font-bold text-xl mt-1 text-teal-500">{{ $targetsAchievedCount }}/{{ $activeTargets->count() }}</div>
            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">Active goals</div>
        </div>
    </div>

    <!-- Recent Team Gamification Achievements & Level Unlocks (Compact Strip) -->
    <div class="crm-card p-4 space-y-3">
        <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400 flex items-center gap-1.5">
                <i data-lucide="award" class="w-4 h-4"></i> Recent Team Unlocks
            </span>
            <a href="{{ route('gamification.history') }}" class="text-xs font-semibold gam-accent-text hover:underline">Missions &amp; History &rarr;</a>
        </div>
        @if(($recentGamificationUnlocks ?? collect())->isNotEmpty())
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                @foreach(($recentGamificationUnlocks ?? collect())->take(4) as $ru)
                    <div class="p-2.5 rounded-xl crm-subtle border crm-border flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <span class="font-bold block truncate"><x-user-name :user="$ru['user']" size="xs" :show-role="false" /> · {{ $ru['title'] }}</span>
                            <span class="text-[10px]" style="color: var(--text-muted);">{{ $ru['kind'] }} · {{ $ru['at']?->diffForHumans() }}</span>
                        </div>
                        @if($ru['points'] > 0)
                            <span class="crm-badge badge-amber !text-[10px] flex-shrink-0">+{{ $ru['points'] }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
        @else
            <p class="text-xs py-2" style="color: var(--text-muted);">No recent level, mission, or achievement unlocks yet — verified CRM activity unlocks milestones automatically.</p>
        @endif
    </div>

    <!-- Reconciled Team Performance Breakdown (Matches Periodic Reports & Individual Drill-Downs) -->
    @if(($bookerTeamRows ?? collect())->isNotEmpty() || ($closerTeamRows ?? collect())->isNotEmpty())
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h2 class="font-display font-bold text-base">Team Performance by Role &amp; Individual Drill-Down</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Computed from the exact same CRM activity &amp; meeting records as Periodic Performance Reports.</p>
                </div>
                <a href="{{ route('reports.periodic') }}" class="btn-secondary text-xs py-1.5">Periodic Reports &rarr;</a>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-table text-xs">
                    <thead>
                        <tr>
                            <th>Team Member</th>
                            <th>Role &amp; Level</th>
                            <th>Role Activity (Reconciled)</th>
                            <th>Score &amp; Streak</th>
                            <th class="text-right">Drill-Down</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(($bookerTeamRows ?? collect()) as $br)
                            <tr>
                                <td class="font-semibold"><x-user-name :user="$br['user']" role="booker" size="xs" /></td>
                                <td>
                                    <span class="crm-badge badge-blue !text-[10px]">Booker</span>
                                    <span class="crm-badge badge-amber !text-[10px]">{{ $br['level'] }}</span>
                                </td>
                                <td>
                                    <strong>{{ $br['metrics']['leads_imported_or_assigned'] }}</strong> leads ·
                                    <strong>{{ $br['metrics']['leads_worked'] }}</strong> worked ·
                                    <strong>{{ $br['metrics']['logged_calls'] }}</strong> calls ·
                                    <strong>{{ $br['metrics']['client_responses'] }}</strong> responses ·
                                    <strong class="text-emerald-600 dark:text-emerald-400">{{ $br['metrics']['meetings_booked'] }}</strong> booked ({{ $br['metrics']['meetings_qualified'] }} qualified)
                                </td>
                                <td><strong>{{ number_format($br['score']) }} pts</strong> <span style="color: var(--text-muted);">(+{{ $br['period_points'] }} period · {{ $br['streak'] }}d)</span></td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('performance.index', ['user_id' => $br['user']->id]) }}" class="btn-secondary !py-1 !px-2 text-[11px]">Performance</a>
                                    <a href="{{ route('gamification.history', ['user_id' => $br['user']->id]) }}" class="btn-secondary !py-1 !px-2 text-[11px]">Missions</a>
                                    <a href="{{ route('reports.periodic', ['user_id' => $br['user']->id]) }}" class="btn-secondary !py-1 !px-2 text-[11px]">Reports</a>
                                </td>
                            </tr>
                        @endforeach
                        @foreach(($closerTeamRows ?? collect()) as $cr)
                            <tr>
                                <td class="font-semibold"><x-user-name :user="$cr['user']" role="closer" size="xs" /></td>
                                <td>
                                    <span class="crm-badge badge-purple !text-[10px]">Closer</span>
                                    <span class="crm-badge badge-amber !text-[10px]">{{ $cr['level'] }}</span>
                                </td>
                                <td>
                                    <strong>{{ $cr['metrics']['assigned_meetings'] }}</strong> meetings ·
                                    <strong>{{ $cr['metrics']['meetings_held'] }}</strong> held ·
                                    <strong>{{ $cr['metrics']['follow_ups_completed'] }}</strong> follow-ups ·
                                    <strong>{{ $cr['metrics']['follow_up_meetings_booked'] }}</strong> follow-up mtgs ·
                                    <strong class="text-emerald-600 dark:text-emerald-400">{{ $cr['metrics']['deals_approved'] }}</strong> won (${{ number_format($cr['metrics']['approved_revenue'] ?? 0, 0) }})
                                </td>
                                <td><strong>{{ number_format($cr['score']) }} pts</strong> <span style="color: var(--text-muted);">(+{{ $cr['period_points'] }} period · {{ $cr['streak'] }}d)</span></td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('performance.index', ['user_id' => $cr['user']->id]) }}" class="btn-secondary !py-1 !px-2 text-[11px]">Performance</a>
                                    <a href="{{ route('gamification.history', ['user_id' => $cr['user']->id]) }}" class="btn-secondary !py-1 !px-2 text-[11px]">Missions</a>
                                    <a href="{{ route('reports.periodic', ['user_id' => $cr['user']->id]) }}" class="btn-secondary !py-1 !px-2 text-[11px]">Reports</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- Real-Data ApexCharts Row 1: Revenue Trend + Pipeline Distribution -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-8">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Revenue & Activity Velocity (6 Months)</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Admin-approved deal revenue alongside verified meetings</p>
                </div>
                <span class="crm-badge badge-blue">Live DB Data</span>
            </div>
            <div id="admin-revenue-chart" class="min-h-[290px]"></div>
        </div>

        <div class="crm-card p-5 lg:col-span-4">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Pipeline Distribution</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Leads across active stages</p>
                </div>
                <a href="{{ route('pipeline.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Kanban &rarr;</a>
            </div>
            @if(!empty($charts['pipeline']['counts']))
                <div id="admin-pipeline-chart" class="min-h-[290px]"></div>
            @else
                <div class="h-[270px] flex flex-col items-center justify-center text-center p-6">
                    <i data-lucide="pie-chart" class="w-10 h-10 text-slate-300 dark:text-slate-600 mb-2"></i>
                    <p class="text-sm font-medium" style="color: var(--text-secondary);">No pipeline leads yet</p>
                    <p class="text-xs mt-1" style="color: var(--text-muted);">Add or import leads to populate stage distribution.</p>
                </div>
            @endif
        </div>
    </div>

    <!-- Real-Data ApexCharts Row 2: Weekly Attendance + Booker/Closer Comparison -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-6">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Weekly Meeting Attendance</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Held vs Client No-Show vs Cancelled (Last 6 Weeks)</p>
                </div>
            </div>
            <div id="admin-attendance-chart" class="min-h-[260px]"></div>
        </div>

        <div class="crm-card p-5 lg:col-span-6">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Closer Revenue Comparison</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Verified approved revenue & deal count in selected range</p>
                </div>
                <a href="{{ route('reports.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Full Reports &rarr;</a>
            </div>
            @if(!empty($charts['closer_comparison']['labels']))
                <div id="admin-closer-chart" class="min-h-[260px]"></div>
            @else
                <div class="h-[260px] flex flex-col items-center justify-center text-center">
                    <i data-lucide="bar-chart-2" class="w-10 h-10 text-slate-300 dark:text-slate-600 mb-2"></i>
                    <p class="text-sm font-medium" style="color: var(--text-secondary);">No active Closers found</p>
                </div>
            @endif
        </div>
    </div>

    <!-- Top Performers Leaderboard + Active Target Progress -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Top Performers -->
        <div class="crm-card p-5 lg:col-span-6">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-2">
                    <i data-lucide="trophy" class="w-5 h-5 text-amber-500"></i>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Top Performers (This Month)</h2>
                </div>
                <a href="{{ route('leaderboard.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Full Leaderboard &rarr;</a>
            </div>
            <div class="space-y-3">
                @forelse($topPerformers as $row)
                    <div class="flex items-center justify-between gap-3 p-3 rounded-xl crm-subtle border crm-border">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="w-7 h-7 rounded-lg flex items-center justify-center font-display font-extrabold text-xs flex-shrink-0
                                {{ $row['rank'] === 1 ? 'bg-amber-400/20 text-amber-600 dark:text-amber-300' : ($row['rank'] === 2 ? 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200' : ($row['rank'] === 3 ? 'bg-orange-400/20 text-orange-600 dark:text-orange-300' : 'bg-slate-100 dark:bg-slate-800 text-slate-500')) }}">
                                #{{ $row['rank'] }}
                            </span>
                            <x-avatar :user="$row['user']" size="sm" />
                            <div class="min-w-0">
                                <div class="text-sm font-semibold truncate" style="color: var(--text-primary);">{{ $row['name'] }}</div>
                                <div class="text-[11px] truncate" style="color: var(--text-muted);">{{ $row['role'] }} · {{ $row['primary_metric_label'] }}: {{ $row['primary_metric_value'] }}</div>
                            </div>
                        </div>
                        <div class="text-right flex-shrink-0">
                            <div class="font-display font-bold text-sm text-[#365CF5]">{{ $row['performance_score'] }} pts</div>
                            <div class="text-[11px]" style="color: var(--text-muted);">{{ $row['target_completion_pct'] }}% target</div>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-center py-6" style="color: var(--text-muted);">No team members ranked yet.</p>
                @endforelse
            </div>
        </div>

        <!-- Active Targets Progress -->
        <div class="crm-card p-5 lg:col-span-6">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-2">
                    <i data-lucide="target" class="w-5 h-5 text-teal-500"></i>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Active Target Achievement</h2>
                </div>
                <a href="{{ route('targets.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Manage Targets &rarr;</a>
            </div>
            <div class="space-y-4">
                @forelse($activeTargets->take(5) as $target)
                    @php $p = $target->progress; @endphp
                    <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <div class="min-w-0">
                                <span class="text-sm font-semibold truncate block" style="color: var(--text-primary);">{{ $target->title }}</span>
                                <span class="text-[11px]" style="color: var(--text-muted);">
                                    {{ $target->scope_type === 'individual' ? ($target->user?->clean_name ?? 'Individual') : ($target->scope_type === 'role' ? ucfirst($target->role_name).'s' : 'Entire Team') }}
                                    · Ends {{ $target->period_end->format('M d') }}
                                </span>
                            </div>
                            <span class="crm-badge {{ $p['is_achieved'] ? 'badge-emerald' : 'badge-blue' }}">{{ $p['percentage'] }}%</span>
                        </div>
                        <div class="gam-bar-track !h-2">
                            <div class="gam-bar-fill {{ $p['is_achieved'] ? 'bg-emerald-500' : '' }}"
                                 data-progress-width="{{ $p['capped_percentage'] }}%"></div>
                        </div>
                        <div class="flex items-center justify-between text-[11px] mt-1.5" style="color: var(--text-muted);">
                            <span>Current: <strong style="color: var(--text-primary);">{{ $target->unit === 'currency' ? '$' . number_format($p['current'], 0) : $p['current'] }}{{ $target->unit === 'percent' ? '%' : '' }}</strong></span>
                            <span>Target: {{ $target->unit === 'currency' ? '$' . number_format($p['target'], 0) : $p['target'] }}{{ $target->unit === 'percent' ? '%' : '' }}</span>
                        </div>
                    </div>
                @empty
                    <div class="text-center py-8">
                        <i data-lucide="target" class="w-9 h-9 mx-auto text-slate-300 dark:text-slate-600 mb-2"></i>
                        <p class="text-sm font-medium" style="color: var(--text-secondary);">No active targets configured</p>
                        <a href="{{ route('targets.index') }}" class="btn-primary text-xs mt-3">Create First Target</a>
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Operational Lists: Pending Closures + Recent Meetings + Recent Leads -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Pending Deal Closures -->
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Pending Closure Reviews</h3>
                <a href="{{ route('deals.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">View All</a>
            </div>
            <div class="divide-y crm-border" data-mobile-load-more="4">
                @forelse($pendingClosures as $deal)
                    <a href="{{ route('deals.show', $deal->id) }}" class="block p-4 hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate" style="color: var(--text-primary);">{{ $deal->lead?->business_name }}</span>
                            <span class="font-display font-bold text-sm text-emerald-600 dark:text-emerald-400">{{ $deal->currency }} {{ number_format($deal->deal_amount, 0) }}</span>
                        </div>
                        <div class="flex items-center justify-between text-xs mt-1" style="color: var(--text-muted);">
                            <x-user-name prefix="Closer: " :user="$deal->closer" role="closer" size="xs" />
                            <span class="crm-badge badge-amber">{{ ucfirst(str_replace('_', ' ', $deal->status)) }}</span>
                        </div>
                    </a>
                @empty
                    <div class="p-6 text-center text-xs" style="color: var(--text-muted);">All deal closure requests are up to date.</div>
                @endforelse
            </div>
        </div>

        <!-- Recent Meetings -->
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Recent Meetings</h3>
                <a href="{{ route('meetings.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">View All</a>
            </div>
            <div class="divide-y crm-border" data-mobile-load-more="4">
                @php $viewerTz = auth()->user()->timezone ?: 'UTC'; @endphp
                @forelse($recentMeetings as $m)
                    @php $mClientTz = $m->client_timezone ?: 'UTC'; @endphp
                    <a href="{{ route('meetings.show', $m->id) }}" class="block p-4 hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate" style="color: var(--text-primary);">{{ $m->lead?->business_name }}</span>
                            <span class="crm-badge {{ $m->status === 'confirmed' ? 'badge-blue' : ($m->status === 'completed' ? 'badge-emerald' : 'badge-rose') }}">{{ ucfirst($m->status) }}</span>
                        </div>
                        <div class="text-xs mt-1" style="color: var(--text-muted);">
                            Closer: {{ $m->closer?->clean_name ?? 'N/A' }} · <strong class="text-[#365CF5] dark:text-blue-400">Your Time: {{ $m->scheduled_start_utc->copy()->setTimezone($viewerTz)->format('M d, g:i A T') }}</strong>
                        </div>
                        @if($mClientTz !== $viewerTz)
                            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">
                                Client ({{ $mClientTz }}): {{ $m->scheduled_start_utc->copy()->setTimezone($mClientTz)->format('M d, g:i A T') }}
                            </div>
                        @endif
                    </a>
                @empty
                    <div class="p-6 text-center text-xs" style="color: var(--text-muted);">No meetings scheduled yet.</div>
                @endforelse
            </div>
        </div>

        <!-- Recent Leads -->
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Newest Leads</h3>
                <a href="{{ route('leads.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">View All</a>
            </div>
            <div class="divide-y crm-border" data-mobile-load-more="4">
                @forelse($recentLeads as $l)
                    <a href="{{ route('leads.show', $l->id) }}" class="block p-4 hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate" style="color: var(--text-primary);">{{ $l->business_name }}</span>
                            <span class="crm-badge badge-slate">{{ ucfirst(str_replace('_', ' ', $l->status)) }}</span>
                        </div>
                        <div class="text-xs mt-1" style="color: var(--text-muted);">
                            Booker: {{ $l->assignedBooker?->clean_name ?? 'Unassigned' }} · {{ $l->created_at->diffForHumans() }}
                        </div>
                    </a>
                @empty
                    <div class="p-6 text-center text-xs" style="color: var(--text-muted);">No leads added yet.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Live Team & Admin Activity Log Feed -->
    <div class="crm-card overflow-hidden">
        <div class="p-4 border-b crm-border flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h3 class="font-display font-bold text-sm flex items-center gap-2" style="color: var(--text-primary);">
                    <i data-lucide="scroll-text" class="w-4 h-4 text-[#365CF5]"></i> Live Activity Log (Bookers, Closers &amp; Admin)
                </h3>
                <p class="text-[11px] mt-0.5" style="color: var(--text-muted);">Real-time audit trail of team actions and your own admin activities</p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('audit_logs.index', ['role' => 'my_activity']) }}" class="btn-secondary text-[11px] py-1 px-2.5">My Activity</a>
                <a href="{{ route('audit_logs.index', ['role' => 'booker']) }}" class="btn-secondary text-[11px] py-1 px-2.5">Bookers</a>
                <a href="{{ route('audit_logs.index', ['role' => 'closer']) }}" class="btn-secondary text-[11px] py-1 px-2.5">Closers</a>
                <a href="{{ route('audit_logs.index') }}" class="btn-primary text-[11px] py-1 px-2.5">Full Activity Logs &rarr;</a>
            </div>
        </div>
        <div class="divide-y crm-border" data-mobile-load-more="4">
            @php $adminTz = auth()->user()->timezone ?: 'UTC'; @endphp
            @forelse($recentActivityLogs as $actLog)
                @php
                    $rName = $actLog->user?->role?->name;
                    $rMeta = \App\Models\User::roleBadgeMeta($rName, $actLog->user?->name);
                    $isMe = $actLog->user_id && (int) $actLog->user_id === (int) auth()->id();
                @endphp
                <div class="px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                    <div class="flex items-center gap-2.5 min-w-0 flex-wrap">
                        <span class="font-semibold" style="color: var(--text-primary);">
                            {{ $actLog->user?->clean_name ?? 'System' }}
                        </span>
                        <span class="crm-role-pill crm-role-pill--xs {{ $rName ? $rMeta['pill_class'] : 'crm-role-pill--neutral' }}">
                            {{ $rName ? $rMeta['label'] : 'System' }}
                        </span>
                        @if($isMe)
                            <span class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-[#365CF5]/15 text-[#365CF5]">You</span>
                        @endif
                        <div class="min-w-0 w-full sm:w-auto">
                            <span class="font-semibold text-[#365CF5]">{{ $actLog->action_label }}</span>
                            @if($actLog->summary && $actLog->summary !== 'Recorded')
                                <span class="ml-1 truncate" style="color: var(--text-secondary);">— {{ $actLog->summary }}</span>
                            @endif
                        </div>
                    </div>
                    <span class="text-[11px] whitespace-nowrap flex-shrink-0" style="color: var(--text-muted);" title="{{ $actLog->created_at?->copy()->setTimezone($adminTz)->format('M d, Y g:i A T') }}">
                        {{ $actLog->created_at?->diffForHumans() }}
                    </span>
                </div>
            @empty
                <div data-load-more-empty class="p-6 text-center text-xs" style="color: var(--text-muted);">No activity recorded yet.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const adminCharts = @json($charts);

    // 1. Revenue & Activity Area/Line Chart
    window.renderCrmChart('#admin-revenue-chart', (t) => ({
        chart: { type: 'area', height: 290 },
        series: [
            { name: 'Approved Revenue ($)', type: 'area', data: adminCharts.revenue_trend.revenue },
            { name: 'Meetings Held/Booked', type: 'line', data: adminCharts.revenue_trend.meetings }
        ],
        colors: t.themeName === 'gamification' ? ['#60A5FA', '#F5C76B'] : ['#365CF5', '#13B8A6'],
        stroke: { curve: 'smooth', width: [2.5, 2.5] },
        fill: { type: ['gradient', 'solid'], gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.04 } },
        xaxis: { categories: adminCharts.revenue_trend.labels, labels: { style: { colors: t.textColor, fontSize: '11px' } } },
        yaxis: [
            { title: { text: 'Revenue ($)', style: { color: t.textColor } }, labels: { style: { colors: t.textColor }, formatter: (v) => '$' + Math.round(v).toLocaleString() } },
            { opposite: true, title: { text: 'Meetings', style: { color: t.textColor } }, labels: { style: { colors: t.textColor }, formatter: (v) => Math.round(v) } }
        ],
        grid: { borderColor: t.gridColor, strokeDashArray: 4 },
        legend: { labels: { colors: t.textColor } },
        tooltip: { theme: t.mode },
        dataLabels: { enabled: false }
    }));

    // 2. Pipeline Donut Chart
    if (adminCharts.pipeline.counts.length > 0) {
        window.renderCrmChart('#admin-pipeline-chart', (t) => ({
            chart: { type: 'donut', height: 290 },
            series: adminCharts.pipeline.counts,
            labels: adminCharts.pipeline.labels,
            colors: adminCharts.pipeline.colors,
            legend: { position: 'bottom', labels: { colors: t.textColor }, fontSize: '11px' },
            plotOptions: { pie: { donut: { size: '68%', labels: { show: true, total: { show: true, label: 'Total Leads', color: t.textColor } } } } },
            stroke: { width: 0 },
            tooltip: { theme: t.mode },
            dataLabels: { enabled: false }
        }));
    }

    // 3. Weekly Meeting Attendance Stacked Bar
    window.renderCrmChart('#admin-attendance-chart', (t) => ({
        chart: { type: 'bar', height: 260, stacked: true },
        series: [
            { name: 'Meeting Held', data: adminCharts.attendance_weekly.held },
            { name: 'Client No-Show', data: adminCharts.attendance_weekly.no_show },
            { name: 'Cancelled', data: adminCharts.attendance_weekly.cancelled }
        ],
        colors: ['#13B8A6', '#F59E0B', '#F43F5E'],
        plotOptions: { bar: { borderRadius: 6, columnWidth: '48%' } },
        xaxis: { categories: adminCharts.attendance_weekly.labels, labels: { style: { colors: t.textColor, fontSize: '11px' } } },
        yaxis: { labels: { style: { colors: t.textColor }, formatter: (v) => Math.round(v) } },
        grid: { borderColor: t.gridColor, strokeDashArray: 4 },
        legend: { labels: { colors: t.textColor } },
        tooltip: { theme: t.mode },
        dataLabels: { enabled: false }
    }));

    // 4. Closer Comparison Horizontal Bar
    if (adminCharts.closer_comparison.labels.length > 0) {
        window.renderCrmChart('#admin-closer-chart', (t) => ({
            chart: { type: 'bar', height: 260 },
            series: [{ name: 'Approved Revenue ($)', data: adminCharts.closer_comparison.revenue }],
            colors: t.themeName === 'gamification' ? ['#60A5FA'] : ['#7C5CFC'],
            plotOptions: { bar: { horizontal: true, borderRadius: 6, barHeight: '55%' } },
            xaxis: { categories: adminCharts.closer_comparison.labels, labels: { style: { colors: t.textColor }, formatter: (v) => '$' + Math.round(v).toLocaleString() } },
            yaxis: { labels: { style: { colors: t.textColor, fontSize: '11px' } } },
            grid: { borderColor: t.gridColor, strokeDashArray: 4 },
            tooltip: { theme: t.mode },
            dataLabels: { enabled: false }
        }));
    }
});
</script>
@endpush
