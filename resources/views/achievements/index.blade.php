@extends('layouts.app')

@section('title', 'Achievements & Badges')
@section('header_title', 'Achievements & Milestones')
@section('header_subtitle', 'Automatically unlocked badges awarded strictly for verified CRM milestones')

@section('content')
<x-achievement-celebration :celebrations="$celebrations ?? collect()" />

<div class="space-y-6 animate-fade-up">
    <!-- Summary Progress Banner -->
    @php
        $achTotal = max(1, (int) ($showcase['total_count'] ?? 1));
        $achPct = round(((int) ($showcase['unlocked_count'] ?? 0) / $achTotal) * 100, 1);
    @endphp
    <div class="crm-card gam-score-hero p-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-5">
            <div class="flex items-center gap-4">
                <x-crm-emblem :size="74" variant="gold" />
                <div>
                    <span class="text-[11px] font-bold uppercase tracking-widest text-amber-500">Gamified Recognition</span>
                    <h2 class="font-display font-extrabold text-2xl mt-0.5" style="color: var(--text-primary);">{{ $showcase['unlocked_count'] }} of {{ $showcase['total_count'] }} Achievements Unlocked</h2>
                    <p class="text-xs mt-1" style="color: var(--text-secondary);">Badges unlock automatically from verified meetings, targets, and Admin-approved deals.</p>
                </div>
            </div>
            <div class="flex items-center gap-4">
                <x-segmented-ring :percentage="$achPct" :size="112" topLabel="Earned" accent="gold" />
                <div class="px-5 py-3 rounded-2xl gam-gold-tile text-center">
                    <div class="text-[10px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">Badge Points</div>
                    <div class="font-display font-extrabold text-2xl text-amber-500" data-countup="{{ $showcase['total_points'] }}">{{ $showcase['total_points'] }}</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Achievements Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
        @foreach($showcase['items'] as $item)
            @php
                $ach = $item['achievement'];
                $unlocked = $item['unlocked'];
                $inProg = !$unlocked && ($item['current_value'] ?? 0) > 0;
            @endphp
            <div class="crm-card crm-card-hover p-5 flex flex-col justify-between {{ $unlocked ? 'gam-progress-surface border-amber-400/50' : '' }}">
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <x-metal-badge :tier="$unlocked ? ($ach->color ?: 'gold') : 'silver'"
                                       :label="$unlocked ? 'EARNED' : ($inProg ? 'ACTIVE' : 'LOCKED')"
                                       :icon="$ach->icon ?: 'trophy'"
                                       :size="56"
                                       :locked="!$unlocked" />
                        <div class="flex items-center gap-1.5 flex-wrap justify-end">
                            <span class="crm-badge {{ $unlocked ? 'badge-emerald' : ($inProg ? 'badge-amber' : 'badge-slate') }}">
                                @if($unlocked)
                                    <i data-lucide="check" class="w-3 h-3"></i> Earned
                                @elseif($inProg)
                                    <i data-lucide="loader" class="w-3 h-3"></i> In Progress
                                @else
                                    <i data-lucide="lock" class="w-3 h-3"></i> Locked
                                @endif
                            </span>
                            <span class="crm-badge badge-amber">+{{ $ach->points }} pts</span>
                        </div>
                    </div>

                    <h3 class="font-display font-bold text-base mt-3.5" style="color: var(--text-primary);">{{ $ach->title }}</h3>
                    <p class="text-xs mt-1 leading-relaxed" style="color: var(--text-secondary);">{{ $ach->description }}</p>
                    @if($ach->profile_title || $ach->reward_label)
                        <div class="flex flex-wrap gap-1.5 mt-2.5">
                            @if($ach->profile_title)
                                <span class="crm-badge badge-purple !text-[10px]">Title: {{ $ach->profile_title }}</span>
                            @endif
                            @if($ach->reward_label)
                                <span class="crm-badge badge-teal !text-[10px]">Reward: {{ $ach->reward_label }}</span>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="mt-4 pt-3.5 border-t crm-border">
                    <div class="flex items-center justify-between text-xs mb-2">
                        <span style="color: var(--text-muted);">
                            @if($unlocked)
                                Earned {{ $item['unlocked_at']->format('M d, Y') }}
                            @else
                                {{ number_format($item['current_value'], 0) }} of {{ number_format($item['threshold_value'], 0) }} · {{ number_format(max(0, $item['threshold_value'] - $item['current_value']), 0) }} to unlock
                            @endif
                        </span>
                        <span class="font-bold {{ $unlocked ? 'text-emerald-500' : 'gam-accent-text' }}">{{ $item['progress_pct'] }}%</span>
                    </div>
                    <div class="gam-bar-track">
                        <div class="gam-bar-fill" data-progress-width="{{ $item['progress_pct'] }}%"></div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <!-- Recent Team Unlocks -->
    <div class="crm-card p-5">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-display font-bold text-base">Recent Company-Wide Unlocks</h2>
            <a href="{{ route('team_hub.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Team Hub &rarr;</a>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
            @forelse($recentTeamUnlocks as $ua)
                <div class="p-3.5 rounded-xl crm-subtle border crm-border flex items-center gap-3">
                    <x-avatar :user="$ua->user" size="sm" />
                    <div class="min-w-0 flex-1">
                        <div class="text-xs font-bold truncate" style="color: var(--text-primary);"><x-user-name :user="$ua->user" size="xs" /></div>
                        <div class="text-[11px] truncate text-[#365CF5] font-semibold">{{ $ua->achievement?->title }} (+{{ $ua->achievement?->points }} pts)</div>
                        <div class="text-[10px]" style="color: var(--text-muted);">{{ $ua->unlocked_at->diffForHumans() }}</div>
                    </div>
                </div>
            @empty
                <p class="text-xs col-span-full text-center py-6" style="color: var(--text-muted);">No achievements unlocked across the team yet.</p>
            @endforelse
        </div>
    </div>

    <!-- Admin Rule Management -->
    @if(auth()->user()->isAdmin() && $allRules->isNotEmpty())
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border">
                <h2 class="font-display font-bold text-sm">Admin: Achievement Rules & Thresholds</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Achievement</th>
                            <th>Role</th>
                            <th>Threshold</th>
                            <th>Points</th>
                            <th>Active</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($allRules as $rule)
                            <tr>
                                <form method="POST" action="{{ route('achievements.rule.update', $rule->id) }}">
                                    @csrf
                                    @method('PUT')
                                    <td>
                                        <input type="text" name="title" value="{{ $rule->title }}" class="crm-input text-xs py-1.5 mb-1">
                                        <input type="text" name="description" value="{{ $rule->description }}" class="crm-input text-[11px] py-1">
                                    </td>
                                    <td><span class="crm-badge badge-slate">{{ ucfirst($rule->category) }}</span></td>
                                    <td><input type="number" step="0.01" min="1" name="threshold_value" value="{{ $rule->threshold_value }}" class="crm-input !w-28 text-xs py-1.5"></td>
                                    <td><input type="number" min="10" name="points" value="{{ $rule->points }}" class="crm-input !w-24 text-xs py-1.5"></td>
                                    <td>
                                        <input type="checkbox" name="is_active" value="1" {{ $rule->is_active ? 'checked' : '' }} class="rounded text-[#365CF5]">
                                    </td>
                                    <td class="text-right">
                                        <button type="submit" class="btn-secondary text-xs py-1.5 px-3">Save</button>
                                    </td>
                                </form>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
