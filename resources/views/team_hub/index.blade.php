@extends('layouts.app')

@section('title', 'Team Hub')
@section('header_title', 'Sales Team Hub')
@section('header_subtitle', 'Company highlights, top performers, monthly winners, achievements & official updates')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Weekly & Monthly Spotlights Banner -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
        <!-- Weekly Top Booker -->
        <div class="crm-card gam-spotlight-dark p-5 bg-gradient-to-br from-[#0F1A38] to-[#134E4A] text-white border-0">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold uppercase tracking-widest text-teal-300">Weekly Top Booker</span>
                <i data-lucide="calendar-check" class="w-5 h-5 text-teal-300"></i>
            </div>
            @if($topBooker)
                <div class="flex items-center gap-3 mt-4">
                    <x-avatar :user="$topBooker['user']" size="lg" ring />
                    <div class="min-w-0">
                        <div class="font-display font-bold text-lg truncate">{{ $topBooker['name'] }}</div>
                        <div class="text-xs text-teal-100/90">{{ $topBooker['primary_metric_label'] }}: <strong>{{ $topBooker['primary_metric_value'] }}</strong> · Score {{ $topBooker['performance_score'] }}</div>
                    </div>
                </div>
            @else
                <p class="text-xs text-teal-100/80 mt-4">Booker standings update automatically as meetings are booked.</p>
            @endif
        </div>

        <!-- Weekly Top Closer -->
        <div class="crm-card gam-spotlight-dark p-5 bg-gradient-to-br from-[#0F1A38] to-[#3B267D] text-white border-0">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold uppercase tracking-widest text-purple-300">Weekly Top Closer</span>
                <i data-lucide="trophy" class="w-5 h-5 text-amber-300"></i>
            </div>
            @if($topCloser)
                <div class="flex items-center gap-3 mt-4">
                    <x-avatar :user="$topCloser['user']" size="lg" ring />
                    <div class="min-w-0">
                        <div class="font-display font-bold text-lg truncate">{{ $topCloser['name'] }}</div>
                        <div class="text-xs text-purple-100/90">{{ $topCloser['primary_metric_label'] }}: <strong>{{ $topCloser['primary_metric_value'] }}</strong> · Score {{ $topCloser['performance_score'] }}</div>
                    </div>
                </div>
            @else
                <p class="text-xs text-purple-100/80 mt-4">Closer standings update automatically when deals are approved.</p>
            @endif
        </div>

        <!-- Monthly Hall of Fame -->
        <div class="crm-card gam-spotlight-dark p-5 bg-gradient-to-br from-[#172554] to-[#2748D6] text-white border-0">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold uppercase tracking-widest text-amber-300">Monthly Winners</span>
                <i data-lucide="crown" class="w-5 h-5 text-amber-300"></i>
            </div>
            <div class="mt-3 space-y-2 text-xs">
                <div class="flex items-center justify-between p-2 rounded-lg bg-white/10">
                    <span class="text-blue-100">Top Booker</span>
                    <strong class="truncate ml-2">{{ $monthlyBookerWinner?->user?->clean_name ?? 'In Progress' }}</strong>
                </div>
                <div class="flex items-center justify-between p-2 rounded-lg bg-white/10">
                    <span class="text-blue-100">Top Closer</span>
                    <strong class="truncate ml-2">{{ $monthlyCloserWinner?->user?->clean_name ?? 'In Progress' }}</strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Two-Column Hub Layout -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left 7 cols: Announcements, Recognition Posts & Updates -->
        <div class="lg:col-span-7 space-y-5">
            @if(auth()->user()->isAdmin())
                <div class="crm-card p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="font-display font-bold text-base flex items-center gap-2">
                            <i data-lucide="megaphone" class="w-4 h-4 text-[#365CF5]"></i> Post to Team Hub
                        </h2>
                        <span class="text-[11px]" style="color: var(--text-muted);">Admin Announcement & Recognition</span>
                    </div>
                    <form method="POST" action="{{ route('team_hub.announcements.store') }}" class="space-y-3">
                        @csrf
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="crm-label">Post Type</label>
                                <select name="type" class="crm-select text-xs">
                                    <option value="announcement">Official Announcement</option>
                                    <option value="recognition">Team Recognition Shoutout</option>
                                    <option value="update">Team Update</option>
                                    <option value="target_reminder">Target Reminder</option>
                                    <option value="monthly_winner">Monthly Winner Spotlight</option>
                                </select>
                            </div>
                            <div>
                                <label class="crm-label">Recognize Member (Optional)</label>
                                <select name="recognized_user_id" class="crm-select text-xs">
                                    <option value="">None</option>
                                    @foreach($teamMembers as $tm)
                                        <option value="{{ $tm->id }}">{{ $tm->clean_name }} · {{ $tm->short_role_label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="crm-label">Headline</label>
                            <input type="text" name="title" required placeholder="e.g., Q4 Target Sprint Kickoff or Shoutout to Clara!" class="crm-input text-sm">
                        </div>
                        <div>
                            <label class="crm-label">Message (Do not include confidential client contacts)</label>
                            <textarea name="body" rows="3" required placeholder="Share team updates, milestones, or recognition..." class="crm-input text-sm"></textarea>
                        </div>
                        <div class="flex items-center justify-between pt-1">
                            <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--text-secondary);">
                                <input type="checkbox" name="is_pinned" value="1" class="rounded text-[#365CF5]">
                                Pin to top of Team Hub
                            </label>
                            <button type="submit" class="btn-primary text-xs">
                                <i data-lucide="send" class="w-3.5 h-3.5"></i> Publish Post
                            </button>
                        </div>
                    </form>
                </div>
            @endif

            <!-- Feed -->
            <div class="space-y-4">
                @forelse($announcements as $post)
                    @php
                        $badgeMap = [
                            'announcement' => ['badge-blue', 'megaphone', 'Announcement'],
                            'recognition' => ['badge-purple', 'sparkles', 'Recognition'],
                            'update' => ['badge-teal', 'bell-ring', 'Team Update'],
                            'target_reminder' => ['badge-amber', 'target', 'Target Reminder'],
                            'monthly_winner' => ['badge-emerald', 'crown', 'Monthly Winner'],
                        ];
                        [$bClass, $bIcon, $bLabel] = $badgeMap[$post->type] ?? ['badge-slate', 'info', 'Post'];
                    @endphp
                    <div class="crm-card p-5 {{ $post->is_pinned ? 'border-[#365CF5]/40' : '' }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <x-avatar :user="$post->author" size="md" />
                                <div>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-semibold text-sm"><x-user-name :user="$post->author" size="xs" /></span>
                                        <span class="crm-badge {{ $bClass }}">
                                            <i data-lucide="{{ $bIcon }}" class="w-3 h-3"></i> {{ $bLabel }}
                                        </span>
                                        @if($post->is_pinned)
                                            <span class="crm-badge badge-amber"><i data-lucide="pin" class="w-3 h-3"></i> Pinned</span>
                                        @endif
                                    </div>
                                    <span class="text-[11px]" style="color: var(--text-muted);">{{ $post->published_at?->diffForHumans() }}</span>
                                </div>
                            </div>
                            @if(auth()->user()->isAdmin())
                                <form method="POST" action="{{ route('team_hub.announcements.destroy', $post->id) }}" onsubmit="return confirm('Delete this Team Hub post?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                </form>
                            @endif
                        </div>

                        <h3 class="font-display font-bold text-base mt-3.5" style="color: var(--text-primary);">{{ $post->title }}</h3>
                        <p class="text-sm mt-1.5 whitespace-pre-line leading-relaxed" style="color: var(--text-secondary);">{{ $post->body }}</p>

                        @if($post->recognizedUser)
                            <div class="mt-3.5 p-3 rounded-xl bg-purple-50 dark:bg-purple-950/30 border border-purple-200/70 dark:border-purple-800/50 flex items-center gap-2.5">
                                <x-avatar :user="$post->recognizedUser" size="sm" />
                                <div class="text-xs">
                                    <span class="font-bold text-purple-700 dark:text-purple-300">Spotlight on <x-user-name :user="$post->recognizedUser" size="xs" /></span>
                                </div>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="crm-card p-10 text-center">
                        <i data-lucide="sparkles" class="w-10 h-10 mx-auto text-slate-300 dark:text-slate-600 mb-2"></i>
                        <h3 class="font-display font-bold text-sm">No Announcements Yet</h3>
                        <p class="text-xs mt-1" style="color: var(--text-muted);">Official updates, recognition shoutouts, and target reminders will appear here.</p>
                    </div>
                @endforelse
            </div>
        </div>

        <!-- Right 5 cols: Leaderboard Snapshot, Recent Achievements, Target Reminders, New Members -->
        <div class="lg:col-span-5 space-y-5">
            <!-- Overall Top 5 Snapshot -->
            <div class="crm-card p-5">
                <div class="flex items-center justify-between mb-3.5">
                    <h3 class="font-display font-bold text-sm flex items-center gap-2">
                        <i data-lucide="trophy" class="w-4 h-4 text-amber-500"></i> Monthly Leaderboard Snapshot
                    </h3>
                    <a href="{{ route('leaderboard.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Full Board &rarr;</a>
                </div>
                <div class="space-y-2.5">
                    @forelse($topOverall as $entry)
                        <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="font-display font-extrabold text-xs w-6 text-center text-[#365CF5]">#{{ $entry['rank'] }}</span>
                                <x-avatar :user="$entry['user']" size="sm" />
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold truncate">{{ $entry['name'] }}</div>
                                    <div class="text-[10px]" style="color: var(--text-muted);">{{ $entry['role'] }}</div>
                                </div>
                            </div>
                            <span class="font-display font-bold text-xs text-[#365CF5]">{{ $entry['performance_score'] }} pts</span>
                        </div>
                    @empty
                        <p class="text-xs text-center py-4" style="color: var(--text-muted);">No leaderboard activity yet.</p>
                    @endforelse
                </div>
            </div>

            <!-- Recent Team Achievements -->
            <div class="crm-card p-5">
                <div class="flex items-center justify-between mb-3.5">
                    <h3 class="font-display font-bold text-sm flex items-center gap-2">
                        <i data-lucide="award" class="w-4 h-4 text-purple-500"></i> Recent Achievements
                    </h3>
                    <a href="{{ route('achievements.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Badges &rarr;</a>
                </div>
                <div class="space-y-2.5">
                    @forelse($recentAchievements as $ua)
                        <div class="flex items-center gap-3 p-2.5 rounded-xl crm-subtle border crm-border">
                            <div class="w-8 h-8 rounded-lg bg-purple-500/15 text-purple-500 flex items-center justify-center flex-shrink-0">
                                <i data-lucide="{{ $ua->achievement?->icon ?? 'award' }}" class="w-4 h-4"></i>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="text-xs font-semibold truncate">{{ $ua->user?->clean_name }} unlocked <span class="text-purple-600 dark:text-purple-400">{{ $ua->achievement?->title }}</span></div>
                                <div class="text-[10px]" style="color: var(--text-muted);">{{ $ua->unlocked_at->diffForHumans() }} · +{{ $ua->achievement?->points }} pts</div>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-center py-4" style="color: var(--text-muted);">Achievements appear automatically as the team reaches milestones.</p>
                    @endforelse
                </div>
            </div>

            <!-- Target Reminders -->
            @if($upcomingTargetReminders->isNotEmpty())
                <div class="crm-card p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="font-display font-bold text-sm flex items-center gap-2">
                            <i data-lucide="target" class="w-4 h-4 text-teal-500"></i> Active Target Reminders
                        </h3>
                        <a href="{{ route('targets.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Targets</a>
                    </div>
                    <div class="space-y-3">
                        @foreach($upcomingTargetReminders as $t)
                            @php $p = $t->progress; @endphp
                            <div>
                                <div class="flex justify-between text-xs font-medium mb-1">
                                    <span class="truncate">{{ $t->title }}</span>
                                    <span class="font-bold text-[#365CF5]">{{ $p['percentage'] }}%</span>
                                </div>
                                <div class="crm-progress-track">
                                    <div class="crm-progress-fill bg-teal-500" data-progress-width="{{ $p['capped_percentage'] }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- New Team Members -->
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-3 flex items-center gap-2">
                    <i data-lucide="users" class="w-4 h-4 text-sky-500"></i> Team Roster Highlights
                </h3>
                <div class="space-y-2.5" data-mobile-load-more="4">
                    @foreach($newMembers as $member)
                        <div class="flex items-center justify-between gap-2 text-xs">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <x-avatar :user="$member" size="sm" />
                                <div class="min-w-0">
                                    <div class="font-semibold"><x-user-name :user="$member" size="xs" /></div>
                                    <div class="text-[10px]" style="color: var(--text-muted);">{{ $member->country ?? 'Global' }}</div>
                                </div>
                            </div>
                            <span class="text-[10px] flex-shrink-0" style="color: var(--text-muted);">Joined {{ $member->created_at->format('M Y') }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
