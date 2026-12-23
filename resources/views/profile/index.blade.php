@extends('layouts.app')

@section('title', 'My Profile')
@section('header_title', 'My Account & Preferences')
@section('header_subtitle', 'Update your profile photo, timezone, password, earned badges & saved Light / Dark / Gamification theme')

@section('content')
<div class="max-w-3xl mx-auto space-y-6 animate-fade-up">
    <div class="crm-card p-6 sm:p-8">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-5 pb-6 border-b crm-border mb-6">
            <div class="flex items-center gap-5">
                <x-avatar :user="$user" size="xl" ring />
                <div>
                    <h2 class="font-display font-extrabold text-xl"><x-user-name :user="$user" size="sm" /></h2>
                    <div class="flex flex-wrap items-center gap-2 mt-1">
                        <span class="crm-badge badge-blue">{{ $user->role?->display_name }}</span>
                        @if(!empty($gamificationSummary['active_profile_title']))
                            <span class="crm-badge badge-purple gam-badge-art">
                                <i data-lucide="sparkles" class="w-3 h-3"></i> {{ $gamificationSummary['active_profile_title'] }}
                            </span>
                        @endif
                        @php $pLvl = $gamificationSummary['current_level']['level']->name ?? ($gamificationSummary['current_level']['snapshot_name'] ?? null); @endphp
                        @if($pLvl)
                            <span class="crm-badge badge-amber">Level: {{ $pLvl }}</span>
                        @endif
                        <span class="crm-badge badge-emerald">{{ ucfirst($user->status) }}</span>
                        <span class="text-xs" style="color: var(--text-muted);">Member since {{ $user->created_at->format('M Y') }}</span>
                    </div>
                </div>
            </div>
            @if(!empty($gamificationSummary))
                <div class="px-4 py-2.5 rounded-2xl crm-subtle border crm-border text-center flex-shrink-0">
                    <div class="text-[10px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">My Score</div>
                    <div class="font-display font-extrabold text-xl text-[#365CF5]">{{ number_format($gamificationSummary['total_score'] ?? 0) }} <span class="text-xs font-semibold">pts</span></div>
                </div>
            @endif
        </div>

        <!-- Earned Profile Badges, Titles & Rewards -->
        @if(!empty($gamificationSummary) && ($gamificationSummary['earned_badges']->isNotEmpty() || $gamificationSummary['earned_titles']->isNotEmpty()))
            <div class="mb-6 p-4 rounded-2xl crm-subtle border crm-border space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-display font-bold flex items-center gap-1.5">
                        <i data-lucide="award" class="w-4 h-4 text-amber-500"></i> Earned Profile Badges &amp; Titles
                    </span>
                    <a href="{{ route('gamification.history') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Full History &rarr;</a>
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach($gamificationSummary['earned_badges']->take(8) as $badge)
                        <span class="crm-badge badge-amber gam-badge-art">
                            <i data-lucide="{{ $badge['icon'] }}" class="w-3 h-3"></i> {{ $badge['name'] }}
                        </span>
                    @endforeach
                </div>
            </div>
        @endif

        <form action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf
            @method('PUT')

            <div class="p-4 rounded-xl crm-subtle border crm-border">
                <label for="avatar" class="crm-label">Profile Photo (Displayed on Leaderboards, Team Hub & Profile)</label>
                <input type="file" name="avatar" id="avatar" accept="image/png,image/jpeg,image/webp" class="crm-input text-xs py-1.5">
                <span class="text-[11px] block mt-1" style="color: var(--text-muted);">JPG, PNG, or WebP up to 3 MB.</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="name" class="crm-label">Full Name <span class="text-rose-500">*</span></label>
                    <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Work Email (Read-only)</label>
                    <input type="email" value="{{ $user->email }}" disabled class="crm-input opacity-70 cursor-not-allowed">
                </div>
                <div>
                    <label for="phone" class="crm-label">Phone Number</label>
                    <input type="text" id="phone" name="phone" value="{{ old('phone', $user->phone) }}" class="crm-input">
                </div>
                <div>
                    <label for="country" class="crm-label">Country <span class="text-rose-500">*</span></label>
                    <input type="text" id="country" name="country" value="{{ old('country', $user->country) }}" required class="crm-input">
                </div>
                <div>
                    <label for="timezone" class="crm-label">IANA Timezone <span class="text-rose-500">*</span></label>
                    <select id="timezone" name="timezone" required class="crm-select">
                        @include('partials.timezone-options', ['selected' => old('timezone', $user->timezone)])
                    </select>
                </div>
                <div>
                    <label for="theme_preference" class="crm-label">Saved Theme Preference</label>
                    <select id="theme_preference" name="theme_preference" class="crm-select">
                        <option value="light" {{ old('theme_preference', $user->theme_preference) === 'light' ? 'selected' : '' }}>Light Theme (Default)</option>
                        <option value="dark" {{ old('theme_preference', $user->theme_preference) === 'dark' ? 'selected' : '' }}>Dark Theme</option>
                        <option value="gamification" {{ old('theme_preference', $user->theme_preference) === 'gamification' ? 'selected' : '' }}>Gamification Theme</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-4 border-t crm-border">
                <div>
                    <label for="password" class="crm-label">New Password (Optional)</label>
                    <div class="relative">
                        <input type="password" id="password" name="password" autocomplete="new-password" placeholder="Min 8 characters" class="crm-input !pr-10">
                        <button type="button" data-password-toggle="password" aria-label="Show password" aria-pressed="false" title="Show password"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors">
                            <i data-lucide="eye" data-eye-show class="w-4 h-4"></i>
                            <i data-lucide="eye-off" data-eye-hide class="w-4 h-4 hidden"></i>
                        </button>
                    </div>
                </div>
                <div>
                    <label for="password_confirmation" class="crm-label">Confirm New Password</label>
                    <div class="relative">
                        <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" placeholder="••••••••" class="crm-input !pr-10">
                        <button type="button" data-password-toggle="password_confirmation" aria-label="Show password" aria-pressed="false" title="Show password"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors">
                            <i data-lucide="eye" data-eye-show class="w-4 h-4"></i>
                            <i data-lucide="eye-off" data-eye-hide class="w-4 h-4 hidden"></i>
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex justify-end pt-3 border-t crm-border">
                <button type="submit" class="btn-primary">
                    <i data-lucide="save" class="w-4 h-4"></i> Save Profile Changes
                </button>
            </div>
        </form>
    </div>

    <!-- Assigned Working Schedule & Holidays (Meeting Bookers & Closers) -->
    @if($user->hasWorkingSchedule() && isset($schedules) && $schedules->isNotEmpty())
        <div class="crm-card p-6 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b crm-border">
                <div>
                    <h3 class="font-display font-bold text-sm flex items-center gap-2">
                        <i data-lucide="calendar-clock" class="w-4 h-4 text-[#365CF5]"></i>
                        My Working Schedule ({{ $user->timezone }})
                    </h3>
                    <p class="text-xs mt-0.5" style="color: var(--text-muted);">
                        Configured by Admin / Sales Head in Team &amp; User Management.
                    </p>
                </div>
                <span class="crm-badge {{ $user->isCloser() ? 'badge-purple' : 'badge-teal' }} self-start sm:self-auto">
                    {{ $user->isCloser() ? 'Closer Shifts' : 'Booker Shifts' }}
                </span>
            </div>

            @php $dayNames = \App\Models\UserWorkingSchedule::DAY_NAMES; @endphp
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                @foreach($schedules as $sched)
                    <div class="flex items-center justify-between px-3.5 py-2.5 rounded-xl crm-subtle border crm-border text-xs">
                        <span class="font-display font-bold">{{ $dayNames[$sched->day_of_week] ?? 'Day ' . $sched->day_of_week }}</span>
                        @if($sched->is_working_day)
                            <div class="text-right">
                                <span class="font-semibold text-[#365CF5]">
                                    {{ substr((string) $sched->start_time, 0, 5) }} – {{ substr((string) $sched->end_time, 0, 5) }}
                                </span>
                                @if($sched->break_start_time && $sched->break_end_time)
                                    <div class="text-[10.5px]" style="color: var(--text-muted);">
                                        Break {{ substr((string) $sched->break_start_time, 0, 5) }}–{{ substr((string) $sched->break_end_time, 0, 5) }}
                                    </div>
                                @endif
                            </div>
                        @else
                            <span class="crm-badge badge-rose">Day Off</span>
                        @endif
                    </div>
                @endforeach
            </div>

            @if(isset($overrides) && $overrides->isNotEmpty())
                <div class="pt-3 border-t crm-border space-y-2">
                    <div class="text-xs font-display font-bold">Scheduled Holidays &amp; Overrides</div>
                    @foreach($overrides->take(5) as $ov)
                        <div class="flex items-center justify-between px-3 py-2 rounded-xl crm-subtle border crm-border text-xs">
                            <span class="font-mono font-bold">{{ \Carbon\Carbon::parse($ov->date)->format('M d, Y') }}</span>
                            <div class="flex items-center gap-2">
                                <span class="crm-badge {{ $ov->is_available ? 'badge-emerald' : 'badge-rose' }}">
                                    {{ $ov->is_available ? 'Custom Hours' : 'Holiday / Off' }}
                                </span>
                                @if($ov->reason)
                                    <span style="color: var(--text-muted);">{{ $ov->reason }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    <!-- Quick Link to Personal Notification Preferences, Sound & Browser Push -->
    <div class="crm-card p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-[#365CF5]/12 text-[#365CF5] flex items-center justify-center flex-shrink-0">
                <i data-lucide="bell-ring" class="w-5 h-5"></i>
            </div>
            <div>
                <h3 class="font-display font-bold text-sm">Notification Preferences, Sound &amp; Browser Push</h3>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">
                    Manage your personal in-app toast alerts, Slack-like chime volume, desktop push subscriptions, categories &amp; quiet hours.
                </p>
            </div>
        </div>
        <a href="{{ route('notifications.settings') }}" class="btn-secondary text-xs flex-shrink-0">
            Notification Settings &rarr;
        </a>
    </div>
</div>
@endsection
