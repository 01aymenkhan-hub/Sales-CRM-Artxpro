@extends('layouts.app')

@section('title', 'Notification Settings')
@section('header_title', 'Notification Settings')
@section('header_subtitle', 'Manage your personal in-app toast alerts, sound volume, browser push devices, categories & quiet hours')

@section('content')
@php
    $effectiveCategories = $preference->effectiveCategories();
    $viewerTz = auth()->user()->timezone ?: 'UTC';
    $viewerTzLabel = \App\Support\TimezoneHelper::friendlyName($viewerTz);
@endphp

<div class="max-w-6xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-6 animate-fade-up">
    <!-- LEFT: Personal Notification Preferences (Isolated Per Profile) -->
    <div class="lg:col-span-7">
        <form method="POST" action="{{ route('notifications.preferences.update') }}" class="crm-card p-6 space-y-5">
            @csrf
            @method('PUT')

            <div class="flex items-center justify-between pb-3.5 border-b crm-border">
                <div>
                    <h2 class="font-display font-bold text-base">My Notification Preferences</h2>
                    <p class="text-xs mt-0.5" style="color: var(--text-muted);">Personal settings for {{ auth()->user()->clean_name }} only</p>
                </div>
                <span class="crm-badge badge-blue">Private</span>
            </div>

            <!-- Core Channel Toggles -->
            <div class="space-y-2.5">
                <label class="flex items-center justify-between p-3.5 rounded-xl crm-subtle border crm-border cursor-pointer">
                    <div>
                        <div class="text-xs font-semibold">In-App Toast Notifications</div>
                        <div class="text-[11px]" style="color: var(--text-muted);">Slide-in bottom-right Slack-style alerts</div>
                    </div>
                    <input type="checkbox" name="in_app_enabled" value="1" {{ $preference->in_app_enabled ? 'checked' : '' }} class="w-4 h-4 rounded text-[#365CF5]">
                </label>

                <label class="flex items-center justify-between p-3.5 rounded-xl crm-subtle border crm-border cursor-pointer">
                    <div>
                        <div class="text-xs font-semibold">Notification Sound</div>
                        <div class="text-[11px]" style="color: var(--text-muted);">Play subtle chime for incoming alerts (never for your own actions)</div>
                    </div>
                    <input type="checkbox" name="sound_enabled" value="1" {{ $preference->sound_enabled ? 'checked' : '' }} class="w-4 h-4 rounded text-[#365CF5]">
                </label>

                <!-- Volume Control + Preview Button -->
                <div class="p-3.5 rounded-xl crm-subtle border crm-border space-y-2">
                    <div class="flex items-center justify-between text-xs">
                        <label for="pref_sound_volume" class="font-semibold">Sound Volume</label>
                        <div class="flex items-center gap-2">
                            <span id="pref_sound_volume_label" class="font-mono font-bold text-[#365CF5]">{{ $preference->sound_volume }}%</span>
                            <button type="button" id="crm-test-sound-btn" class="btn-secondary !py-1 !px-2.5 !text-[11px]">
                                <i data-lucide="volume-2" class="w-3.5 h-3.5"></i> Test Sound
                            </button>
                        </div>
                    </div>
                    <input type="range" id="pref_sound_volume" name="sound_volume" min="0" max="100" step="5" value="{{ $preference->sound_volume }}" class="w-full accent-[#365CF5] cursor-pointer">
                </div>

                <label class="flex items-center justify-between p-3.5 rounded-xl crm-subtle border crm-border cursor-pointer">
                    <div>
                        <div class="text-xs font-semibold">Browser Push Delivery</div>
                        <div class="text-[11px]" style="color: var(--text-muted);">Master toggle for desktop push delivery across your subscribed devices</div>
                    </div>
                    <input type="checkbox" id="pref_browser_push_enabled" name="browser_push_enabled" value="1" {{ $preference->browser_push_enabled ? 'checked' : '' }} class="w-4 h-4 rounded text-[#365CF5]">
                </label>
            </div>

            <!-- Category Subscriptions -->
            <div class="space-y-2.5 pt-3 border-t crm-border">
                <div class="text-xs font-bold">Notification Categories</div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    @foreach($categories as $catKey => $catMeta)
                        <label class="flex items-start gap-2.5 p-3 rounded-xl crm-subtle border crm-border cursor-pointer">
                            <input type="checkbox" name="categories[{{ $catKey }}]" value="1" {{ !empty($effectiveCategories[$catKey]) ? 'checked' : '' }} class="w-4 h-4 mt-0.5 rounded text-[#365CF5] flex-shrink-0">
                            <div class="min-w-0">
                                <div class="text-xs font-semibold leading-tight">{{ $catMeta['label'] }}</div>
                                <div class="text-[11px] mt-0.5 leading-snug" style="color: var(--text-muted);">{{ $catMeta['description'] }}</div>
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>

            <!-- Optional Quiet Hours -->
            <div class="space-y-3 pt-3 border-t crm-border">
                <label class="flex items-center justify-between cursor-pointer">
                    <div>
                        <div class="text-xs font-bold">Quiet Hours (Optional)</div>
                        <div class="text-[11px]" style="color: var(--text-muted);">Mute toasts, sound &amp; push during off-hours ({{ $viewerTzLabel }})</div>
                    </div>
                    <input type="checkbox" name="quiet_hours_enabled" value="1" {{ $preference->quiet_hours_enabled ? 'checked' : '' }} class="w-4 h-4 rounded text-[#365CF5]">
                </label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="quiet_hours_start" class="crm-label">Start Time</label>
                        <input type="time" id="quiet_hours_start" name="quiet_hours_start" value="{{ $preference->quiet_hours_start ?: '22:00' }}" class="crm-input text-xs py-1.5">
                    </div>
                    <div>
                        <label for="quiet_hours_end" class="crm-label">End Time</label>
                        <input type="time" id="quiet_hours_end" name="quiet_hours_end" value="{{ $preference->quiet_hours_end ?: '08:00' }}" class="crm-input text-xs py-1.5">
                    </div>
                </div>
            </div>

            <div class="pt-3 border-t crm-border flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3">
                <a href="{{ route('notifications.index') }}" class="btn-secondary text-xs">
                    <i data-lucide="bell" class="w-3.5 h-3.5"></i> View Received Notifications
                </a>
                <button type="submit" class="btn-primary text-xs">
                    <i data-lucide="save" class="w-4 h-4"></i> Save My Preferences
                </button>
            </div>
        </form>
    </div>

    <!-- RIGHT: Browser / Desktop Push + Connected Devices + Live Tester -->
    <div class="lg:col-span-5 space-y-5">
        <!-- 1. Browser / Desktop Push Notifications (Web Push API + VAPID) -->
        <div class="crm-card p-6 space-y-4">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-[#365CF5] to-[#7C5CFC] text-white flex items-center justify-center flex-shrink-0 shadow-sm">
                    <i data-lucide="bell-ring" class="w-5 h-5"></i>
                </div>
                <div>
                    <h2 class="font-display font-bold text-base">Browser &amp; Desktop Push</h2>
                    <span id="crm-push-status-badge" class="crm-badge badge-slate mt-1">Checking status...</span>
                </div>
            </div>

            <p id="crm-push-status-text" class="text-xs leading-relaxed" style="color: var(--text-secondary);">
                Enable real desktop notifications powered by Web Push (VAPID) &amp; Service Worker so alerts reach you even when the CRM tab is minimized or in the background.
            </p>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button" id="crm-push-enable-btn" class="btn-primary text-xs hidden" style="display: none;">
                    <i data-lucide="bell-plus" class="w-4 h-4"></i> Enable Push Notifications
                </button>
                <button type="button" id="crm-push-disable-btn" class="btn-danger text-xs hidden" style="display: none;">
                    <i data-lucide="bell-off" class="w-4 h-4"></i> Disable on This Browser
                </button>
            </div>

            <!-- Multi-Device Subscriptions for This User Only -->
            <div class="pt-3.5 border-t crm-border space-y-2.5">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-bold">Your Connected Browsers / Devices</span>
                    <span class="crm-badge badge-slate">{{ $pushSubscriptions->count() }}</span>
                </div>
                @forelse($pushSubscriptions as $sub)
                    <div class="p-3 rounded-xl crm-subtle border crm-border flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="font-semibold truncate">{{ $sub->device_label ?: 'Web Browser' }}</div>
                            <div class="text-[11px]" style="color: var(--text-muted);">
                                {{ $sub->last_used_at ? 'Last active ' . $sub->last_used_at->diffForHumans() : 'Added ' . $sub->created_at->diffForHumans() }}
                            </div>
                        </div>
                        <form method="POST" action="{{ route('notifications.push.destroy', $sub->id) }}" onsubmit="return confirm('Remove push notifications from this device?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-rose-500 hover:underline font-semibold text-[11px] flex-shrink-0">Remove</button>
                        </form>
                    </div>
                @empty
                    <p class="text-[11px]" style="color: var(--text-muted);">No browsers subscribed yet. Click <strong>Enable Push Notifications</strong> above to subscribe this device.</p>
                @endforelse
            </div>
        </div>

        <!-- 2. Quick Live Preview Tester -->
        <div class="crm-card p-6 space-y-3">
            <div>
                <h3 class="font-display font-bold text-sm">Test Toast, Sound &amp; Browser Push</h3>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">Dispatch a live sample notification to your current session &amp; subscribed browsers.</p>
            </div>
            <div class="flex items-center gap-2">
                <select id="crm-test-notif-severity" class="crm-select text-xs py-1.5 flex-1">
                    <option value="info">Info Notification</option>
                    <option value="success">Success Notification</option>
                    <option value="warning">Warning Notification</option>
                    <option value="urgent">Urgent Alert</option>
                </select>
                <button type="button" id="crm-send-test-notif-btn" class="btn-purple text-xs py-2 px-3.5 flex-shrink-0">
                    <i data-lucide="send" class="w-3.5 h-3.5"></i> Send Test
                </button>
            </div>
        </div>
    </div>
</div>
@endsection
