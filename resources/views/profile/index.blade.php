@extends('layouts.app')

@section('title', 'My Profile')
@section('header_title', 'My Account & Preferences')
@section('header_subtitle', 'Update your profile, appearance color mode, Light / Dark theme & password')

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
                        <span class="crm-badge badge-emerald">{{ ucfirst($user->status) }}</span>
                        <span class="text-xs" style="color: var(--text-muted);">Member since {{ $user->created_at->format('M Y') }}</span>
                    </div>
                </div>
            </div>
        </div>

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
            </div>

            <!-- Appearance: Light / Dark Mode + Premium Color Shades -->
            @php
                $currentTheme = old('theme_preference', $user->effectiveTheme());
                $currentPalette = old('color_palette', $user->effectiveColorPalette());
                $palettes = \App\Models\User::COLOR_PALETTES;
            @endphp
            <div class="pt-5 border-t crm-border space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="font-display font-bold text-sm flex items-center gap-2" style="color: var(--text-primary);">
                            <i data-lucide="palette" class="w-4 h-4" style="color: var(--primary);"></i>
                            Appearance &amp; Color Mode
                        </h3>
                        <p class="text-xs mt-0.5" style="color: var(--text-muted);">
                            Personalize your workspace with Light or Dark mode and a modern color shade — changes preview and save instantly.
                        </p>
                    </div>
                    <span id="appearance-save-badge" class="hidden crm-badge badge-emerald text-[10px]">✓ Saved</span>
                </div>

                <!-- Light / Dark Mode Cards -->
                <input type="hidden" id="theme_preference" name="theme_preference" value="{{ $currentTheme }}">
                <div class="grid grid-cols-2 gap-3">
                    <button type="button" data-appearance-theme="light" onclick="selectAppearanceTheme('light')"
                            class="appearance-theme-card p-3.5 rounded-xl border text-left flex items-center gap-3 transition-all cursor-pointer {{ $currentTheme === 'light' ? 'ring-2 ring-[var(--primary)] border-[var(--primary)]' : 'crm-border hover:border-slate-400' }}"
                            style="background-color: var(--bg-card-subtle);">
                        <span class="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-500 inline-flex items-center justify-center flex-shrink-0">
                            <i data-lucide="sun" class="w-4 h-4"></i>
                        </span>
                        <div class="min-w-0">
                            <div class="text-xs font-bold" style="color: var(--text-primary);">Light Mode</div>
                            <div class="text-[11px]" style="color: var(--text-muted);">Crisp bright workspace</div>
                        </div>
                    </button>

                    <button type="button" data-appearance-theme="dark" onclick="selectAppearanceTheme('dark')"
                            class="appearance-theme-card p-3.5 rounded-xl border text-left flex items-center gap-3 transition-all cursor-pointer {{ $currentTheme === 'dark' ? 'ring-2 ring-[var(--primary)] border-[var(--primary)]' : 'crm-border hover:border-slate-400' }}"
                            style="background-color: var(--bg-card-subtle);">
                        <span class="w-9 h-9 rounded-xl bg-indigo-500/15 text-indigo-400 inline-flex items-center justify-center flex-shrink-0">
                            <i data-lucide="moon" class="w-4 h-4"></i>
                        </span>
                        <div class="min-w-0">
                            <div class="text-xs font-bold" style="color: var(--text-primary);">Dark Mode</div>
                            <div class="text-[11px]" style="color: var(--text-muted);">Low-glare dark workspace</div>
                        </div>
                    </button>
                </div>

                <!-- 7 Modern Aesthetic Color Shades -->
                <input type="hidden" id="color_palette" name="color_palette" value="{{ $currentPalette }}">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    @foreach($palettes as $key => $meta)
                        @php $isSelected = $currentPalette === $key; @endphp
                        <button type="button"
                                data-palette-key="{{ $key }}"
                                onclick="selectAppearancePalette('{{ $key }}')"
                                class="appearance-palette-card group p-3 rounded-xl border text-left transition-all cursor-pointer {{ $isSelected ? 'ring-2 ring-[var(--primary)] border-[var(--primary)]' : 'crm-border hover:border-slate-400' }}"
                                style="background-color: var(--bg-card-subtle);">
                            <!-- Mini Workspace Preview Strip -->
                            <div class="h-11 rounded-lg overflow-hidden border border-black/10 dark:border-white/10 flex mb-2.5">
                                <div class="w-1/4 h-full flex flex-col justify-between p-1.5" style="background: {{ $meta['sidebar'] }};">
                                    <span class="w-2.5 h-2.5 rounded-sm block" style="background: {{ $meta['primary'] }};"></span>
                                    <span class="w-full h-1 rounded-full bg-white/25 block"></span>
                                </div>
                                <div class="flex-1 h-full p-2 flex flex-col justify-between" style="background: {{ $meta['surface'] }};">
                                    <div class="flex items-center justify-between">
                                        <span class="w-10 h-1.5 rounded-full bg-slate-800/20 block"></span>
                                        <span class="w-6 h-2.5 rounded-sm block" style="background: {{ $meta['primary'] }};"></span>
                                    </div>
                                    <div class="h-3.5 rounded bg-white border border-slate-200/80 shadow-2xs"></div>
                                </div>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-xs font-bold truncate" style="color: var(--text-primary);">{{ $meta['label'] }}</div>
                                    <div class="text-[10.5px] truncate" style="color: var(--text-muted);">{{ $meta['tagline'] }}</div>
                                </div>
                                <span class="palette-check w-5 h-5 rounded-full inline-flex items-center justify-center text-[11px] font-bold flex-shrink-0 {{ $isSelected ? 'text-white' : 'opacity-0' }}"
                                      style="background: {{ $meta['primary'] }};">✓</span>
                            </div>
                        </button>
                    @endforeach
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
                <span class="crm-badge {{ $user->isAdmin() ? 'badge-blue' : 'badge-emerald' }} self-start sm:self-auto">
                    {{ $user->isAdmin() ? 'Sales Head Day Shift' : 'Sales Person Day Shift' }}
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

@push('scripts')
<script>
const APPEARANCE_ENDPOINTS = {
    theme: @json(route('theme.toggle')),
    palette: @json(route('theme.palette')),
};
let appearanceSavedTimer = null;

function flashAppearanceSaved() {
    const badge = document.getElementById('appearance-save-badge');
    if (!badge) return;
    badge.classList.remove('hidden');
    if (appearanceSavedTimer) clearTimeout(appearanceSavedTimer);
    appearanceSavedTimer = setTimeout(() => badge.classList.add('hidden'), 2200);
}

function selectAppearanceTheme(theme) {
    document.getElementById('theme_preference').value = theme;
    document.documentElement.setAttribute('data-theme', theme);
    document.documentElement.classList.toggle('dark', theme === 'dark');

    document.querySelectorAll('.appearance-theme-card').forEach((card) => {
        const active = card.dataset.appearanceTheme === theme;
        card.classList.toggle('ring-2', active);
        card.classList.toggle('ring-[var(--primary)]', active);
        card.classList.toggle('border-[var(--primary)]', active);
    });

    document.querySelectorAll('[data-theme-select]').forEach((btn) => {
        btn.setAttribute('aria-pressed', btn.dataset.themeSelect === theme ? 'true' : 'false');
    });

    fetch(APPEARANCE_ENDPOINTS.theme, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json',
        },
        body: JSON.stringify({ theme }),
    }).then(() => flashAppearanceSaved()).catch(() => {});
}

function selectAppearancePalette(palette) {
    document.getElementById('color_palette').value = palette;
    document.documentElement.setAttribute('data-accent', palette);

    document.querySelectorAll('.appearance-palette-card').forEach((card) => {
        const active = card.dataset.paletteKey === palette;
        card.classList.toggle('ring-2', active);
        card.classList.toggle('ring-[var(--primary)]', active);
        card.classList.toggle('border-[var(--primary)]', active);
        const check = card.querySelector('.palette-check');
        if (check) {
            check.classList.toggle('opacity-0', !active);
            check.classList.toggle('text-white', active);
        }
    });

    fetch(APPEARANCE_ENDPOINTS.palette, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json',
        },
        body: JSON.stringify({ color_palette: palette }),
    }).then(() => flashAppearanceSaved()).catch(() => {});
}
</script>
@endpush
