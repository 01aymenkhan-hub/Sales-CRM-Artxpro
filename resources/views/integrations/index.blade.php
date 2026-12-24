@extends('layouts.app')

@section('title', 'Integrations')
@section('header_title', 'Integrations & Connected Channels')
@section('header_subtitle', 'Google Calendar & Google Meet, Slack Team Channel, Google Maps Places, WhatsApp & Paid Ads')

@section('content')
<div class="space-y-6">
    <!-- Row 1: Google Calendar & Google Meet + WhatsApp Control Center (Clean balanced cards) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <!-- Combined Google Calendar & Google Meet Card (Minimal & Clean) -->
        <div class="crm-card p-5 flex flex-col justify-between gap-4">
            <div class="space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="flex items-center gap-3">
                        <span class="w-10 h-10 rounded-xl bg-blue-500/15 text-[#365CF5] flex items-center justify-center flex-shrink-0">
                            <i data-lucide="video" class="w-5 h-5"></i>
                        </span>
                        <div>
                            <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Google Calendar &amp; Google Meet</h2>
                            <p class="text-xs" style="color: var(--text-muted);">Syncs events &amp; auto-generates Google Meet links</p>
                        </div>
                    </div>

                    @if($googleConnection && $googleConnection->isFullyVerified())
                        <span class="crm-badge badge-emerald">Connected</span>
                    @elseif($googleConnection && ($googleConnection->calendar_test_status === 'error' || $googleConnection->meet_test_status === 'error' || $googleConnection->sync_status === 'error'))
                        <span class="crm-badge badge-rose">Connection Error</span>
                    @elseif($googleConnection && $googleConnection->needsReauthorization())
                        <span class="crm-badge badge-amber">Reconnect Required</span>
                    @elseif($googleConnection)
                        <span class="crm-badge badge-emerald">Connected</span>
                    @else
                        <span class="crm-badge badge-slate">Not Connected</span>
                    @endif
                </div>

                @if($googleConnection)
                    <div class="p-3 rounded-xl crm-subtle border crm-border flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="font-bold truncate" style="color: var(--text-primary);">{{ $googleConnection->google_email ?: auth()->user()->email }}</div>
                            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">
                                Last synced: {{ $googleConnection->last_synced_at ? $googleConnection->last_synced_at->timezone('Asia/Karachi')->format('M d, g:i A') . ' PKT' : 'Never' }}
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="crm-badge text-[10px] {{ $googleConnection->hasCalendarVerified() ? 'badge-emerald' : ($googleConnection->calendar_test_status === 'error' ? 'badge-rose' : 'badge-amber') }}">
                                {{ $googleConnection->hasCalendarVerified() ? 'Calendar Verified' : ($googleConnection->calendar_test_status === 'error' ? 'Calendar Error' : 'Calendar Pending') }}
                            </span>
                            <span class="crm-badge text-[10px] {{ $googleConnection->hasMeetVerified() ? 'badge-blue' : ($googleConnection->meet_test_status === 'error' ? 'badge-rose' : 'badge-amber') }}">
                                {{ $googleConnection->hasMeetVerified() ? 'Google Meet Verified' : ($googleConnection->meet_test_status === 'error' ? 'Google Meet Error' : 'Meet Pending') }}
                            </span>
                        </div>
                    </div>

                    @if($googleConnection->calendar_last_error || $googleConnection->meet_last_error || $googleConnection->last_error)
                        <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-xs text-rose-700 dark:text-rose-300 space-y-1">
                            @if($googleConnection->calendar_last_error)
                                <div>{{ $googleConnection->calendar_last_error }}</div>
                            @endif
                            @if($googleConnection->meet_last_error)
                                <div>{{ $googleConnection->meet_last_error }}</div>
                            @endif
                            @if(!$googleConnection->calendar_last_error && !$googleConnection->meet_last_error && $googleConnection->last_error)
                                <div>{{ $googleConnection->last_error }}</div>
                            @endif
                        </div>
                    @endif
                @else
                    <p class="text-xs leading-relaxed" style="color: var(--text-secondary);">
                        Connect your Google Account once to automatically sync meetings to Google Calendar and generate Google Meet links.
                    </p>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-2 pt-3 border-t crm-border">
                @if($googleConnection)
                    <form method="POST" action="{{ route('integrations.google.test') }}">
                        @csrf
                        <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">
                            <i data-lucide="activity" class="w-3.5 h-3.5"></i> Test Connection
                        </button>
                    </form>
                    @if($googleConnection->needsReauthorization() || $googleConnection->calendar_test_status === 'error' || $googleConnection->meet_test_status === 'error')
                        <a href="{{ route('integrations.google.reconnect') }}" class="btn-secondary text-xs py-2 px-4">
                            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Reconnect
                        </a>
                    @endif
                    <form method="POST" action="{{ route('integrations.google.disconnect') }}" onsubmit="return confirm('Disconnect your Google Account? Existing meetings will remain in CRM history.');">
                        @csrf
                        <button type="submit" class="btn-danger text-xs py-2 px-4 cursor-pointer">
                            <i data-lucide="unlink" class="w-3.5 h-3.5"></i> Disconnect
                        </button>
                    </form>
                @else
                    <a href="{{ route('integrations.google.connect') }}" class="btn-primary text-xs py-2 px-4">
                        <i data-lucide="link" class="w-3.5 h-3.5"></i> Connect Google Account
                    </a>
                @endif
            </div>
        </div>

        <!-- WhatsApp Control Center Card (Untouched) -->
        <div class="crm-card p-5 flex flex-col justify-between gap-4">
            <div>
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="w-10 h-10 rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                            <i data-lucide="message-circle" class="w-5 h-5"></i>
                        </span>
                        <div>
                            <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Official Meta WhatsApp Cloud API</h2>
                            <p class="text-xs" style="color: var(--text-muted);">Per-Sales-Person Inbox · Sandbox Ready Now</p>
                        </div>
                    </div>
                    <span class="crm-badge {{ ($whatsAppAccount?->mode ?? 'sandbox') === 'official' ? 'badge-emerald' : 'badge-amber' }}">
                        {{ ($whatsAppAccount?->mode ?? 'sandbox') === 'official' ? 'Official Live' : 'Sandbox Mode' }}
                    </span>
                </div>
                <p class="text-xs mt-3 leading-relaxed" style="color: var(--text-secondary);">
                    Supports full 2-way CRM messaging, voice notes, call recordings, labels, quick replies, and Meta Coexistence phone echo sync. Plug in your Meta Business credentials anytime when ready.
                </p>
                <div class="mt-3 p-2.5 rounded-xl bg-slate-100 dark:bg-slate-900 text-[11px] font-mono break-all" style="color: var(--text-secondary);">
                    Webhook URL: {{ url('/webhooks/whatsapp') }}
                </div>
            </div>
            <div class="pt-3 border-t crm-border">
                <a href="{{ route('whatsapp.index') }}" class="btn-success text-xs py-2 px-4">
                    <i data-lucide="external-link" class="w-3.5 h-3.5"></i> Open WhatsApp Control Center
                </a>
            </div>
        </div>
    </div>

    @if(auth()->user()->isAdmin())
    <!-- Row 2: Clean Status-Only Cards for Slack, Google Maps Places & Team Google Connections -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Slack Shared Channel (Env-Managed, Clean Status + Test/Disconnect) -->
        @php
            $slackConfigured = (bool) ($slackConfig['configured'] ?? false);
            $slackConnected = $slackConfigured && (bool) ($slackConfig['enabled'] ?? false);
        @endphp
        <div class="crm-card p-5 flex flex-col justify-between gap-4">
            <div class="space-y-2.5">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="w-10 h-10 rounded-xl bg-purple-500/15 text-purple-600 dark:text-purple-400 flex items-center justify-center flex-shrink-0">
                            <i data-lucide="hash" class="w-5 h-5"></i>
                        </span>
                        <div>
                            <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Slack Team Channel</h2>
                            <p class="text-xs" style="color: var(--text-muted);">{{ $slackConfig['channel_name'] ?? '#sales-day-shift' }}</p>
                        </div>
                    </div>
                    <span class="crm-badge {{ $slackConnected ? 'badge-emerald' : 'badge-slate' }}">
                        {{ $slackConnected ? 'Connected' : 'Not Connected' }}
                    </span>
                </div>
                <p class="text-xs leading-relaxed" style="color: var(--text-secondary);">
                    Sends automated alerts for Google Meet &amp; Physical meetings, reminders, deal closures, paid ad leads, and daily EOD reports.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 pt-3 border-t crm-border">
                @if($slackConnected)
                    <form method="POST" action="{{ route('integrations.slack.test') }}">
                        @csrf
                        <button type="submit" class="btn-primary text-xs py-2 px-3.5 cursor-pointer">
                            <i data-lucide="activity" class="w-3.5 h-3.5"></i> Test Connection
                        </button>
                    </form>
                    <form method="POST" action="{{ route('integrations.slack.update') }}">
                        @csrf
                        <input type="hidden" name="slack_enabled" value="0">
                        <button type="submit" class="btn-danger text-xs py-2 px-3.5 cursor-pointer">
                            <i data-lucide="unlink" class="w-3.5 h-3.5"></i> Disconnect
                        </button>
                    </form>
                @elseif($slackConfigured)
                    <form method="POST" action="{{ route('integrations.slack.update') }}">
                        @csrf
                        <input type="hidden" name="slack_enabled" value="1">
                        <button type="submit" class="btn-primary text-xs py-2 px-3.5 cursor-pointer">
                            <i data-lucide="link" class="w-3.5 h-3.5"></i> Connect Slack
                        </button>
                    </form>
                    <form method="POST" action="{{ route('integrations.slack.test') }}">
                        @csrf
                        <button type="submit" class="btn-secondary text-xs py-2 px-3.5 cursor-pointer">Test Connection</button>
                    </form>
                @else
                    <span class="text-xs" style="color: var(--text-muted);">Configured via server environment variables.</span>
                @endif
            </div>
        </div>

        <!-- Google Maps Places (Env-Managed, Clean Status Only — No Raw API Key Exposed) -->
        <div class="crm-card p-5 flex flex-col justify-between gap-4">
            <div class="space-y-2.5">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="w-10 h-10 rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center flex-shrink-0">
                            <i data-lucide="map-pin" class="w-5 h-5"></i>
                        </span>
                        <div>
                            <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Google Maps Places</h2>
                            <p class="text-xs" style="color: var(--text-muted);">Physical meeting locations</p>
                        </div>
                    </div>
                    <span class="crm-badge {{ $googleMapsConfigured ? 'badge-emerald' : 'badge-slate' }}">
                        {{ $googleMapsConfigured ? 'Connected' : 'Not Connected' }}
                    </span>
                </div>
                <p class="text-xs leading-relaxed" style="color: var(--text-secondary);">
                    Enables live Places address autocomplete and Google Maps directions links when scheduling Physical Meetings.
                </p>
            </div>

            <div class="pt-3 border-t crm-border text-xs" style="color: var(--text-muted);">
                {{ $googleMapsConfigured ? 'Active via server environment configuration.' : 'Smart Maps links work automatically; add API key in server environment for autocomplete.' }}
            </div>
        </div>

        <!-- Team Google Connections (Compact Status Overview) -->
        <div class="crm-card p-5 space-y-3">
            <div class="flex items-center gap-2.5">
                <span class="w-10 h-10 rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-400 flex items-center justify-center flex-shrink-0">
                    <i data-lucide="users" class="w-5 h-5"></i>
                </span>
                <div>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Team Google Status</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Per-member Google connections</p>
                </div>
            </div>

            <div class="space-y-2">
                @foreach($teamGoogleConnections as $member)
                    @php $mConn = $member->calendarConnection; @endphp
                    <div class="p-2.5 rounded-xl border crm-border flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="font-bold truncate" style="color: var(--text-primary);">{{ $member->clean_name }}</div>
                            <div class="text-[11px] truncate" style="color: var(--text-muted);">{{ $mConn?->google_email ?: $member->short_role_label }}</div>
                        </div>
                        @if($mConn && $mConn->isFullyVerified())
                            <span class="crm-badge badge-emerald text-[10px] flex-shrink-0">Connected</span>
                        @elseif($mConn && ($mConn->calendar_test_status === 'error' || $mConn->meet_test_status === 'error' || $mConn->sync_status === 'error'))
                            <span class="crm-badge badge-rose text-[10px] flex-shrink-0">Error</span>
                        @elseif($mConn)
                            <span class="crm-badge badge-amber text-[10px] flex-shrink-0">Reconnect</span>
                        @else
                            <span class="crm-badge badge-slate text-[10px] flex-shrink-0">Not Connected</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- Row 3: Paid Ads Lead Ingestion Sources (Untouched as requested) -->
    <div class="crm-card p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Paid Ads Lead Ingestion Webhooks</h2>
                <p class="text-xs" style="color: var(--text-muted);">Leads from Facebook, Instagram, Google Ads &amp; Website flow straight into the Sales Head Distribution Pool (or auto-split equally).</p>
            </div>
            <a href="{{ route('leads.distribution') }}" class="btn-secondary text-xs py-1.5 px-3">Open Distribution Pool</a>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            @foreach($adSources as $src)
                @php
                    $hookUrl = match($src->provider) {
                        'meta_ads' => url('/webhooks/leads/meta'),
                        'google_ads' => url('/webhooks/leads/google'),
                        default => url('/webhooks/leads/generic'),
                    };
                @endphp
                <form method="POST" action="{{ route('integrations.ad_sources.update', $src->id) }}" class="p-4 rounded-xl border crm-border space-y-3">
                    @csrf
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-sm" style="color: var(--text-primary);">{{ $src->display_name }}</span>
                        <label class="inline-flex items-center gap-1.5 text-xs font-semibold cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" {{ $src->is_active ? 'checked' : '' }}> Active
                        </label>
                    </div>
                    <code class="block text-[10px] p-2 rounded-lg bg-slate-100 dark:bg-slate-900 break-all">{{ $hookUrl }}</code>
                    <div>
                        <label class="crm-label">Distribution Mode</label>
                        <select name="auto_distribute_mode" class="crm-select text-xs">
                            <option value="manual" {{ $src->auto_distribute_mode === 'manual' ? 'selected' : '' }}>Sales Head Pool (Manual / Equal Split)</option>
                            <option value="equal_round_robin" {{ $src->auto_distribute_mode === 'equal_round_robin' ? 'selected' : '' }}>Auto Round-Robin Split Immediately</option>
                        </select>
                    </div>
                    <div>
                        <label class="crm-label">{{ $src->provider === 'meta_ads' ? 'Verify Token' : 'Webhook Secret / Key' }}</label>
                        <input type="text" name="{{ $src->provider === 'meta_ads' ? 'verify_token' : 'webhook_secret' }}"
                               value="{{ $src->provider === 'meta_ads' ? $src->verify_token : '' }}"
                               placeholder="Leave blank to keep existing" class="crm-input text-xs">
                    </div>
                    <button type="submit" class="btn-secondary w-full text-xs py-1.5 cursor-pointer">Save Source Config</button>
                </form>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
