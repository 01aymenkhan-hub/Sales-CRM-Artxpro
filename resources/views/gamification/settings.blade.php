@extends('layouts.app')

@section('title', 'Gamification Settings')
@section('header_title', 'Gamification Settings & Rules')
@section('header_subtitle', 'Configure role-specific levels, badges, profile titles, activity scoring, missions & internal rewards for Bookers and Closers')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Top Role Tabs & Starter Rules Control -->
    <div class="crm-card p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="inline-flex rounded-xl border crm-border p-1 crm-subtle" role="tablist" aria-label="Role Rules Selector">
            <a href="{{ route('gamification.settings', ['role' => 'booker']) }}"
               class="px-4 py-2 rounded-lg text-xs font-bold inline-flex items-center gap-2 transition {{ $roleTab === 'booker' ? 'gam-tab-active' : 'hover:opacity-90' }}"
               style="{{ $roleTab !== 'booker' ? 'color: var(--text-secondary);' : '' }}">
                <i data-lucide="phone-call" class="w-4 h-4"></i> Booker Rules
            </a>
            <a href="{{ route('gamification.settings', ['role' => 'closer']) }}"
               class="px-4 py-2 rounded-lg text-xs font-bold inline-flex items-center gap-2 transition {{ $roleTab === 'closer' ? 'gam-tab-active-alt' : 'hover:opacity-90' }}"
               style="{{ $roleTab !== 'closer' ? 'color: var(--text-secondary);' : '' }}">
                <i data-lucide="badge-dollar-sign" class="w-4 h-4"></i> Closer Rules
            </a>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('gamification.history') }}" class="btn-secondary text-xs py-2">
                <i data-lucide="history" class="w-4 h-4 gam-accent-text"></i> Staff Points &amp; History
            </a>
            <form method="POST" action="{{ route('gamification.settings.seed_defaults') }}" class="inline">
                @csrf
                <button type="submit" class="btn-secondary text-xs py-2 border-amber-400/50 text-amber-700 dark:text-amber-300">
                    <i data-lucide="sparkles" class="w-4 h-4 text-amber-500"></i> Load Recommended Starter Rules
                </button>
            </form>
        </div>
    </div>

    <!-- Helpful Empty Setup State when no rules exist yet -->
    @if(!$hasAnyRules || ($levels->isEmpty() && $missions->isEmpty() && $pointRules->isEmpty()))
        <div class="crm-card gam-progress-surface p-8 border-2 border-dashed border-emerald-500/40 text-center space-y-3">
            <div class="w-14 h-14 mx-auto rounded-2xl gam-icon-tile-primary flex items-center justify-center">
                <i data-lucide="trophy" class="w-7 h-7"></i>
            </div>
            <h2 class="font-display font-extrabold text-lg">Set Up {{ ucfirst($roleTab) }} Gamification Rules</h2>
            <p class="text-xs max-w-xl mx-auto leading-relaxed" style="color: var(--text-secondary);">
                No active levels, missions, or scoring rules are configured for <strong>{{ ucfirst($roleTab) }}s</strong> yet.
                Load recommended starter templates (Silver, Gold, Platinum, Expert — fully editable) in one click, or create custom rules below.
            </p>
            <div class="pt-2">
                <form method="POST" action="{{ route('gamification.settings.seed_defaults') }}" class="inline">
                    @csrf
                    <button type="submit" class="btn-primary text-xs">
                        <i data-lucide="sparkles" class="w-4 h-4"></i> Load Recommended Starter Rules
                    </button>
                </form>
            </div>
        </div>
    @endif

    <!-- SECTION 1: LEVELS, BADGES, PROFILE TITLES & REWARDS -->
    <div class="crm-card p-5 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b crm-border">
            <div>
                <h2 class="font-display font-bold text-base flex items-center gap-2">
                    <i data-lucide="crown" class="w-4 h-4 text-amber-500"></i>
                    {{ ucfirst($roleTab) }} Levels, Badges &amp; Profile Titles ({{ $levels->count() }})
                </h2>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">
                    Every label, threshold, icon, color, profile title, and internal reward is editable. Previously earned history is preserved automatically when you edit a rule.
                </p>
            </div>
        </div>

        <!-- Add New Level Form -->
        <form method="POST" action="{{ route('gamification.settings.levels.store') }}" class="p-4 rounded-2xl crm-subtle border crm-border space-y-3">
            @csrf
            <input type="hidden" name="role_name" value="{{ $roleTab }}">
            <div class="text-xs font-display font-bold flex items-center gap-1.5 gam-accent-text">
                <i data-lucide="plus-circle" class="w-4 h-4"></i> Add New {{ ucfirst($roleTab) }} Level
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <div>
                    <label class="crm-label">Level Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" required placeholder="e.g., Silver, Gold, Pro" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Order <span class="text-rose-500">*</span></label>
                    <input type="number" name="display_order" required min="1" value="{{ $levels->count() + 1 }}" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Qualifying Metric <span class="text-rose-500">*</span></label>
                    <select name="metric_key" required class="crm-select text-xs py-1.5">
                        @foreach($levelMetrics as $mKey => $mMeta)
                            <option value="{{ $mKey }}">{{ $mMeta['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Threshold <span class="text-rose-500">*</span></label>
                    <input type="number" step="0.01" min="1" name="threshold_value" required placeholder="10" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Monthly Retain Metric</label>
                    <select name="retention_metric_key" class="crm-select text-xs py-1.5">
                        <option value="">Same as Unlock Metric</option>
                        @foreach($levelMetrics as $mKey => $mMeta)
                            <option value="{{ $mKey }}">{{ $mMeta['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Monthly Retain Target <span class="text-[10px] font-normal" style="color: var(--text-muted);">(0 = None)</span></label>
                    <input type="number" step="0.01" min="0" name="retention_threshold" placeholder="e.g., 5/mo" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Bonus Points</label>
                    <input type="number" min="0" name="bonus_points" value="100" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Badge Name</label>
                    <input type="text" name="badge_name" placeholder="e.g., Gold Pipeline Builder" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Profile Title</label>
                    <input type="text" name="profile_title" placeholder="e.g., Gold Setter" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Internal Reward (Optional)</label>
                    <input type="text" name="reward_label" placeholder="e.g., Team Spotlight / Bonus" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Icon</label>
                    <select name="icon" class="crm-select text-xs py-1.5">
                        @foreach($iconOptions as $ic)
                            <option value="{{ $ic }}">{{ $ic }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Badge Color</label>
                    <div class="flex items-center gap-2">
                        <select name="color" class="crm-select text-xs py-1.5">
                            @foreach($colorOptions as $cl)
                                <option value="{{ $cl }}">{{ ucfirst($cl) }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn-primary text-xs py-1.5 px-3">Add</button>
                    </div>
                </div>
            </div>
        </form>

        @if($levels->isNotEmpty())
            <div class="space-y-2.5">
                @foreach($levels as $lvl)
                    <div class="p-3.5 rounded-xl border crm-border" style="background-color: var(--bg-card);">
                        <form method="POST" action="{{ route('gamification.settings.levels.update', $lvl->id) }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-end">
                            @csrf
                            @method('PUT')
                            <div class="lg:col-span-2">
                                <label class="crm-label !text-[10px]">Level Name &amp; Order</label>
                                <div class="flex items-center gap-1.5">
                                    <input type="text" name="name" value="{{ $lvl->name }}" required class="crm-input text-xs py-1">
                                    <input type="number" min="1" name="display_order" value="{{ $lvl->display_order }}" required class="crm-input text-xs py-1 !w-14 text-center flex-shrink-0" title="Display Order">
                                </div>
                            </div>
                            <div class="lg:col-span-2">
                                <label class="crm-label !text-[10px]">Unlock Metric &amp; Threshold</label>
                                <div class="space-y-1">
                                    <select name="metric_key" class="crm-select text-xs py-1">
                                        @foreach($levelMetrics as $mKey => $mMeta)
                                            <option value="{{ $mKey }}" {{ $lvl->metric_key === $mKey ? 'selected' : '' }}>{{ $mMeta['label'] }}</option>
                                        @endforeach
                                    </select>
                                    <input type="number" step="0.01" min="1" name="threshold_value" value="{{ (float) $lvl->threshold_value }}" required class="crm-input text-xs py-1" title="Unlock Threshold">
                                </div>
                            </div>
                            <div class="lg:col-span-2">
                                <label class="crm-label !text-[10px]">Monthly Retention (Consistency)</label>
                                <div class="space-y-1">
                                    <select name="retention_metric_key" class="crm-select text-[11px] py-1">
                                        <option value="">Same as Unlock Metric</option>
                                        @foreach($levelMetrics as $mKey => $mMeta)
                                            <option value="{{ $mKey }}" {{ $lvl->retention_metric_key === $mKey ? 'selected' : '' }}>{{ $mMeta['label'] }}</option>
                                        @endforeach
                                    </select>
                                    <input type="number" step="0.01" min="0" name="retention_threshold" value="{{ $lvl->retention_threshold !== null ? (float) $lvl->retention_threshold : '' }}" placeholder="No decay (0)" class="crm-input text-[11px] py-1" title="Monthly required progress to retain this level">
                                </div>
                            </div>
                            <div class="lg:col-span-2">
                                <label class="crm-label !text-[10px]">Badge &amp; Profile Title</label>
                                <input type="text" name="badge_name" value="{{ $lvl->badge_name }}" placeholder="Badge name" class="crm-input text-xs py-1 mb-1">
                                <input type="text" name="profile_title" value="{{ $lvl->profile_title }}" placeholder="Profile title" class="crm-input text-[11px] py-1">
                            </div>
                            <div class="lg:col-span-2">
                                <label class="crm-label !text-[10px]">Reward &amp; Bonus Pts</label>
                                <input type="text" name="reward_label" value="{{ $lvl->reward_label }}" placeholder="Optional reward" class="crm-input text-[11px] py-1 mb-1">
                                <input type="number" min="0" name="bonus_points" value="{{ $lvl->bonus_points }}" class="crm-input text-[11px] py-1" title="Bonus Points">
                            </div>
                            <div class="lg:col-span-2 flex items-center justify-end gap-1.5">
                                <label class="inline-flex items-center gap-1 text-[11px] font-semibold mr-1 cursor-pointer">
                                    <input type="checkbox" name="is_active" value="1" {{ $lvl->is_active ? 'checked' : '' }} class="rounded text-[#365CF5]">
                                    <span>Active</span>
                                </label>
                                <button type="submit" class="btn-secondary !py-1 !px-2.5 text-xs">Save</button>
                                <button type="submit" form="delete-level-{{ $lvl->id }}" class="btn-danger !py-1 !px-2 text-xs" onclick="return confirm('Remove this level? Existing unlocked history is preserved.')" title="Delete level">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </div>
                        </form>
                        <form id="delete-level-{{ $lvl->id }}" method="POST" action="{{ route('gamification.settings.levels.destroy', $lvl->id) }}" class="hidden">
                            @csrf
                            @method('DELETE')
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- SECTION 2: DAILY, WEEKLY & MONTHLY MISSIONS -->
    <div class="crm-card p-5 space-y-5">
        <div class="pb-3 border-b crm-border">
            <h2 class="font-display font-bold text-base flex items-center gap-2">
                <i data-lucide="target" class="w-4 h-4 gam-accent-text"></i>
                {{ ucfirst($roleTab) }} Daily, Weekly &amp; Monthly Missions ({{ $missions->count() }})
            </h2>
            <p class="text-xs mt-0.5" style="color: var(--text-muted);">Configure period targets, qualifying CRM activities, bonus points, badges, titles &amp; internal rewards.</p>
        </div>

        <form method="POST" action="{{ route('gamification.settings.missions.store') }}" class="p-4 rounded-2xl crm-subtle border crm-border space-y-3">
            @csrf
            <input type="hidden" name="role_name" value="{{ $roleTab }}">
            <div class="text-xs font-display font-bold flex items-center gap-1.5 gam-accent-text">
                <i data-lucide="plus-circle" class="w-4 h-4"></i> Add New {{ ucfirst($roleTab) }} Mission
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <div>
                    <label class="crm-label">Period <span class="text-rose-500">*</span></label>
                    <select name="period_type" required class="crm-select text-xs py-1.5">
                        <option value="daily">Daily</option>
                        <option value="weekly">Weekly</option>
                        <option value="monthly">Monthly</option>
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label class="crm-label">Mission Title <span class="text-rose-500">*</span></label>
                    <input type="text" name="title" required placeholder="e.g., Daily 10 Prospect Calls" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Qualifying Activity <span class="text-rose-500">*</span></label>
                    <select name="event_key" required class="crm-select text-xs py-1.5">
                        @foreach($missionEventCatalog as $eKey => $eMeta)
                            <option value="{{ $eKey }}">{{ $eMeta['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Target Count <span class="text-rose-500">*</span></label>
                    <input type="number" step="1" min="1" name="target_value" required value="5" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Reward Points <span class="text-rose-500">*</span></label>
                    <input type="number" min="0" name="reward_points" required value="100" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Badge Name (Optional)</label>
                    <input type="text" name="badge_name" placeholder="e.g., Daily Hustler" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Profile Title (Optional)</label>
                    <input type="text" name="profile_title" placeholder="Optional profile title" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Internal Reward (Optional)</label>
                    <input type="text" name="reward_label" placeholder="Optional internal reward" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Description &amp; Action</label>
                    <div class="flex items-center gap-2">
                        <input type="text" name="description" placeholder="Short mission goal" class="crm-input text-xs py-1.5">
                        <button type="submit" class="btn-primary text-xs py-1.5 px-3">Add</button>
                    </div>
                </div>
            </div>
        </form>

        @if($missions->isNotEmpty())
            <div class="space-y-2.5">
                @foreach($missions as $ms)
                    <div class="p-3.5 rounded-xl border crm-border" style="background-color: var(--bg-card);">
                        <form method="POST" action="{{ route('gamification.settings.missions.update', $ms->id) }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-end">
                            @csrf
                            @method('PUT')
                            <div class="lg:col-span-1">
                                <label class="crm-label !text-[10px]">Period</label>
                                <select name="period_type" class="crm-select text-xs py-1">
                                    <option value="daily" {{ $ms->period_type === 'daily' ? 'selected' : '' }}>Daily</option>
                                    <option value="weekly" {{ $ms->period_type === 'weekly' ? 'selected' : '' }}>Weekly</option>
                                    <option value="monthly" {{ $ms->period_type === 'monthly' ? 'selected' : '' }}>Monthly</option>
                                </select>
                            </div>
                            <div class="lg:col-span-3">
                                <label class="crm-label !text-[10px]">Title &amp; Description</label>
                                <input type="text" name="title" value="{{ $ms->title }}" required class="crm-input text-xs py-1 mb-1">
                                <input type="text" name="description" value="{{ $ms->description }}" placeholder="Description" class="crm-input text-[11px] py-1">
                            </div>
                            <div class="lg:col-span-2">
                                <label class="crm-label !text-[10px]">Qualifying Activity</label>
                                <select name="event_key" class="crm-select text-xs py-1">
                                    @foreach($missionEventCatalog as $eKey => $eMeta)
                                        <option value="{{ $eKey }}" {{ $ms->event_key === $eKey ? 'selected' : '' }}>{{ $eMeta['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="lg:col-span-1">
                                <label class="crm-label !text-[10px]">Target</label>
                                <input type="number" step="1" min="1" name="target_value" value="{{ (float) $ms->target_value }}" required class="crm-input text-xs py-1">
                            </div>
                            <div class="lg:col-span-1">
                                <label class="crm-label !text-[10px]">Pts</label>
                                <input type="number" min="0" name="reward_points" value="{{ $ms->reward_points }}" required class="crm-input text-xs py-1">
                            </div>
                            <div class="lg:col-span-2">
                                <label class="crm-label !text-[10px]">Badge / Reward</label>
                                <input type="text" name="badge_name" value="{{ $ms->badge_name }}" placeholder="Badge name" class="crm-input text-[11px] py-1 mb-1">
                                <input type="text" name="reward_label" value="{{ $ms->reward_label }}" placeholder="Internal reward" class="crm-input text-[11px] py-1">
                                <input type="hidden" name="profile_title" value="{{ $ms->profile_title }}">
                            </div>
                            <div class="lg:col-span-2 flex items-center justify-end gap-1.5">
                                <label class="inline-flex items-center gap-1 text-[11px] font-semibold mr-1 cursor-pointer">
                                    <input type="checkbox" name="is_active" value="1" {{ $ms->is_active ? 'checked' : '' }} class="rounded text-[#365CF5]">
                                    <span>Active</span>
                                </label>
                                <button type="submit" class="btn-secondary !py-1 !px-2.5 text-xs">Save</button>
                                <button type="submit" form="delete-mission-{{ $ms->id }}" class="btn-danger !py-1 !px-2 text-xs" onclick="return confirm('Delete this mission? Past completions are preserved.')" title="Delete mission">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </div>
                        </form>
                        <form id="delete-mission-{{ $ms->id }}" method="POST" action="{{ route('gamification.settings.missions.destroy', $ms->id) }}" class="hidden">
                            @csrf
                            @method('DELETE')
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- SECTION 3: ACTIVITY SCORING (POINTS PER QUALIFYING EVENT) -->
    <div class="crm-card p-5 space-y-4">
        <div class="pb-3 border-b crm-border">
            <h2 class="font-display font-bold text-base flex items-center gap-2">
                <i data-lucide="zap" class="w-4 h-4 text-teal-500"></i>
                {{ ucfirst($roleTab) }} Activity Scoring Rules ({{ $pointRules->count() }})
            </h2>
            <p class="text-xs mt-0.5" style="color: var(--text-muted);">
                Define points awarded server-side for each distinct CRM activity (logged calls, phone copies, board moves, bookings, outcomes, deals) and whether it counts toward work streaks.
            </p>
        </div>

        <form method="POST" action="{{ route('gamification.settings.point_rules.store') }}" class="p-4 rounded-2xl crm-subtle border crm-border grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            @csrf
            <input type="hidden" name="role_name" value="{{ $roleTab }}">
            <div class="lg:col-span-2">
                <label class="crm-label">Activity Event</label>
                <select name="event_key" required class="crm-select text-xs py-1.5">
                    @foreach($pointEventCatalog as $eKey => $eMeta)
                        <option value="{{ $eKey }}">{{ $eMeta['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="crm-label">Display Label</label>
                <input type="text" name="label" required placeholder="e.g., Logged Discovery Call" class="crm-input text-xs py-1.5">
            </div>
            <div>
                <label class="crm-label">Points</label>
                <input type="number" min="0" name="points" required value="10" class="crm-input text-xs py-1.5">
            </div>
            <div class="flex items-center justify-between gap-2">
                <label class="inline-flex items-center gap-1.5 text-xs font-medium cursor-pointer">
                    <input type="checkbox" name="counts_for_streak" value="1" checked class="rounded text-[#365CF5]">
                    <span>Streak</span>
                </label>
                <button type="submit" class="btn-primary text-xs py-1.5 px-3">Save Rule</button>
            </div>
        </form>

        @if($pointRules->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Event Key</th>
                            <th>Label</th>
                            <th>Points</th>
                            <th>Counts for Streak</th>
                            <th>Active</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($pointRules as $pr)
                            <tr>
                                <form method="POST" action="{{ route('gamification.settings.point_rules.update', $pr->id) }}">
                                    @csrf
                                    @method('PUT')
                                    <td class="font-mono text-xs">{{ $pr->event_key }}</td>
                                    <td><input type="text" name="label" value="{{ $pr->label }}" class="crm-input text-xs py-1"></td>
                                    <td><input type="number" min="0" name="points" value="{{ $pr->points }}" class="crm-input !w-24 text-xs py-1"></td>
                                    <td><input type="checkbox" name="counts_for_streak" value="1" {{ $pr->counts_for_streak ? 'checked' : '' }} class="rounded text-teal-500"></td>
                                    <td><input type="checkbox" name="is_active" value="1" {{ $pr->is_active ? 'checked' : '' }} class="rounded text-[#365CF5]"></td>
                                    <td class="text-right"><button type="submit" class="btn-secondary !py-1 !px-2.5 text-xs">Update</button></td>
                                </form>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <!-- SECTION 4: ACHIEVEMENT BADGES & INTERNAL REWARDS -->
    <div class="crm-card p-5 space-y-4">
        <div class="pb-3 border-b crm-border">
            <h2 class="font-display font-bold text-base flex items-center gap-2">
                <i data-lucide="award" class="w-4 h-4 text-purple-500"></i>
                Achievements, Profile Titles &amp; Internal Rewards ({{ $achievements->count() }})
            </h2>
        </div>

        <form method="POST" action="{{ route('gamification.settings.achievements.store') }}" class="p-4 rounded-2xl crm-subtle border crm-border grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
            @csrf
            <input type="hidden" name="category" value="{{ $roleTab }}">
            <div>
                <label class="crm-label">Badge Title *</label>
                <input type="text" name="title" required placeholder="e.g., 10x Closer" class="crm-input text-xs py-1.5">
            </div>
            <div>
                <label class="crm-label">Description *</label>
                <input type="text" name="description" required placeholder="Requirement summary" class="crm-input text-xs py-1.5">
            </div>
            <div>
                <label class="crm-label">Qualifying Metric *</label>
                <select name="metric_key" required class="crm-select text-xs py-1.5">
                    <option value="total_meetings_booked">Qualified Meetings Booked</option>
                    <option value="booker_conversion_master">Booker Conversion Rate (%)</option>
                    <option value="total_deals_won">Admin-Approved Deals Won</option>
                    <option value="total_approved_revenue">Admin-Approved Revenue ($)</option>
                    <option value="followups_completed">Completed Follow-Ups</option>
                    <option value="targets_completed">Completed Targets</option>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="crm-label">Threshold *</label>
                    <input type="number" step="0.01" min="1" name="threshold_value" required value="5" class="crm-input text-xs py-1.5">
                </div>
                <div>
                    <label class="crm-label">Points *</label>
                    <input type="number" min="0" name="points" required value="150" class="crm-input text-xs py-1.5">
                </div>
            </div>
            <div class="flex items-end gap-2">
                <div class="flex-1">
                    <label class="crm-label">Profile Title / Reward</label>
                    <input type="text" name="reward_label" placeholder="Optional reward" class="crm-input text-xs py-1.5">
                </div>
                <button type="submit" class="btn-primary text-xs py-1.5 px-3">Create</button>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Badge &amp; Description</th>
                        <th>Threshold</th>
                        <th>Points</th>
                        <th>Profile Title &amp; Internal Reward</th>
                        <th>Active</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($achievements as $ach)
                        <tr>
                            <form method="POST" action="{{ route('achievements.rule.update', $ach->id) }}">
                                @csrf
                                @method('PUT')
                                <td>
                                    <input type="text" name="title" value="{{ $ach->title }}" class="crm-input text-xs py-1 mb-1">
                                    <input type="text" name="description" value="{{ $ach->description }}" class="crm-input text-[11px] py-1">
                                </td>
                                <td><input type="number" step="0.01" min="1" name="threshold_value" value="{{ (float) $ach->threshold_value }}" class="crm-input !w-24 text-xs py-1"></td>
                                <td><input type="number" min="0" name="points" value="{{ $ach->points }}" class="crm-input !w-20 text-xs py-1"></td>
                                <td>
                                    <input type="text" name="profile_title" value="{{ $ach->profile_title }}" placeholder="Profile title" class="crm-input text-[11px] py-1 mb-1">
                                    <input type="text" name="reward_label" value="{{ $ach->reward_label }}" placeholder="Internal reward" class="crm-input text-[11px] py-1">
                                </td>
                                <td><input type="checkbox" name="is_active" value="1" {{ $ach->is_active ? 'checked' : '' }} class="rounded text-[#365CF5]"></td>
                                <td class="text-right"><button type="submit" class="btn-secondary !py-1 !px-2.5 text-xs">Save</button></td>
                            </form>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- SECTION 5: TRACEABLE RULE REVISION LOG -->
    <div class="crm-card p-5 space-y-3">
        <h2 class="font-display font-bold text-sm flex items-center gap-2">
            <i data-lucide="scroll-text" class="w-4 h-4 gam-accent-text"></i> Traceable Rule Change History (Latest 25)
        </h2>
        <div class="overflow-x-auto">
            <table class="crm-table text-xs">
                <thead>
                    <tr>
                        <th>Effective Time</th>
                        <th>Admin</th>
                        <th>Rule Type</th>
                        <th>Action</th>
                        <th>Summary</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($revisions as $rev)
                        <tr>
                            <td class="whitespace-nowrap">{{ $rev->effective_at?->copy()->setTimezone(auth()->user()->timezone ?: 'UTC')->format('M d, Y g:i A T') }}</td>
                            <td class="font-semibold"><x-user-name :user="$rev->changedByUser" role="admin" size="xs" fallback="System" /></td>
                            <td><span class="crm-badge badge-slate">{{ ucwords(str_replace('_', ' ', $rev->rule_type)) }} #{{ $rev->rule_id }}</span></td>
                            <td><span class="crm-badge {{ $rev->action === 'deleted' ? 'badge-rose' : ($rev->action === 'created' ? 'badge-emerald' : 'badge-blue') }}">{{ ucfirst($rev->action) }}</span></td>
                            <td class="max-w-md truncate" style="color: var(--text-secondary);">
                                {{ $rev->new_values['name'] ?? $rev->new_values['title'] ?? $rev->new_values['label'] ?? ($rev->old_values['name'] ?? $rev->old_values['title'] ?? 'Rule change recorded') }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-6" style="color: var(--text-muted);">No rule modifications logged yet. Every Admin edit is automatically recorded here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
