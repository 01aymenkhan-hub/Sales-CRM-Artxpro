@extends('layouts.app')

@section('title', 'Integrations')
@section('header_title', 'Integrations & Connected Channels')
@section('header_subtitle', 'Unified Google Calendar & Google Meet (All Team), WhatsApp Cloud API, Slack Shared Channel, Google Maps Places & Paid Ads')

@section('content')
<div class="space-y-6">
    <!-- Row 1: Combined Google Calendar & Google Meet Panel (Single OAuth per user) + WhatsApp Control Center -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
        <!-- Combined Google Calendar & Google Meet Integration Panel -->
        <div class="crm-card p-5 xl:col-span-7 flex flex-col justify-between gap-4">
            <div class="space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="w-11 h-11 rounded-xl bg-blue-500/15 text-[#365CF5] flex items-center justify-center flex-shrink-0">
                            <i data-lucide="video" class="w-5 h-5"></i>
                        </span>
                        <div>
                            <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Google Calendar &amp; Google Meet</h2>
                            <p class="text-xs" style="color: var(--text-muted);">Single per-user Google OAuth · Automatic Meet links, Calendar sync &amp; attendee invites</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5">
                        @if($googleConnection)
                            @if($googleConnection->hasCalendarVerified())
                                <span class="crm-badge badge-emerald">Calendar Verified</span>
                            @elseif($googleConnection->calendar_test_status === 'error')
                                <span class="crm-badge badge-rose">Calendar Error</span>
                            @elseif($googleConnection->hasCalendarScope())
                                <span class="crm-badge badge-amber">Calendar Unverified</span>
                            @else
                                <span class="crm-badge badge-rose">Calendar Scope Missing</span>
                            @endif

                            @if($googleConnection->hasMeetVerified())
                                <span class="crm-badge badge-blue">Google Meet Verified</span>
                            @elseif($googleConnection->meet_test_status === 'error')
                                <span class="crm-badge badge-rose">Google Meet Error</span>
                            @elseif($googleConnection->hasMeetScopes())
                                <span class="crm-badge badge-amber">Google Meet Unverified</span>
                            @else
                                <span class="crm-badge badge-amber">Meet Reauth Needed</span>
                            @endif
                        @else
                            <span class="crm-badge badge-slate">Not Connected</span>
                        @endif
                    </div>
                </div>

                @if(!$googleConfigured)
                    <div class="p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-xs text-amber-800 dark:text-amber-200 flex items-start gap-2">
                        <i data-lucide="alert-triangle" class="w-4 h-4 mt-0.5 flex-shrink-0"></i>
                        <div>
                            <strong>Google OAuth credentials not detected in environment.</strong> Configure <code>GOOGLE_CLIENT_ID</code> and <code>GOOGLE_CLIENT_SECRET</code> in your server environment variables, then connect your account here.
                        </div>
                    </div>
                @endif

                @if($googleConnection)
                    <!-- Connected Account Metadata Grid -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3.5 rounded-xl crm-subtle border crm-border text-xs">
                        <div class="min-w-0">
                            <div class="text-[10px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">Connected Google Account</div>
                            <div class="font-bold mt-0.5 truncate" style="color: var(--text-primary);" title="{{ $googleConnection->google_email }}">
                                {{ $googleConnection->google_email ?: auth()->user()->email }}
                            </div>
                            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">Calendar: {{ $googleConnection->calendar_id ?: 'primary' }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">Last Successful Sync</div>
                            <div class="font-semibold mt-0.5" style="color: var(--text-primary);">
                                {{ $googleConnection->last_synced_at ? $googleConnection->last_synced_at->timezone('Asia/Karachi')->format('M d, g:i A') . ' PKT' : 'Never' }}
                            </div>
                            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">
                                Tested: {{ $googleConnection->last_tested_at ? $googleConnection->last_tested_at->diffForHumans() : 'Not tested' }}
                            </div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">Permission Status</div>
                            @if($googleConnection->isFullyVerified())
                                <div class="font-semibold mt-0.5 text-emerald-600 dark:text-emerald-400">All Required Scopes Verified</div>
                            @elseif($googleConnection->needsReauthorization())
                                <div class="font-semibold mt-0.5 text-amber-600 dark:text-amber-400">Reauthorization Needed</div>
                            @elseif($googleConnection->calendar_test_status === 'error' || $googleConnection->meet_test_status === 'error')
                                <div class="font-semibold mt-0.5 text-rose-600 dark:text-rose-400">API Verification Error</div>
                            @else
                                <div class="font-semibold mt-0.5 text-amber-600 dark:text-amber-400">Pending Live Verification</div>
                            @endif
                            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">
                                Refresh Token: {{ !empty($googleConnection->refresh_token) ? 'Stored (Encrypted)' : 'Missing' }}
                            </div>
                        </div>
                    </div>

                    <!-- Independent Google Calendar vs Google Meet Live Verification Status -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs">
                        <div class="p-3 rounded-xl border crm-border {{ $googleConnection->hasCalendarVerified() ? 'bg-emerald-500/5 border-emerald-500/30' : ($googleConnection->calendar_test_status === 'error' ? 'bg-rose-500/5 border-rose-500/30' : 'crm-subtle') }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold" style="color: var(--text-primary);">Google Calendar API</span>
                                <span class="crm-badge text-[10px] {{ $googleConnection->hasCalendarVerified() ? 'badge-emerald' : ($googleConnection->calendar_test_status === 'error' ? 'badge-rose' : 'badge-amber') }}">
                                    {{ $googleConnection->hasCalendarVerified() ? 'Verified' : ($googleConnection->calendar_test_status === 'error' ? 'Failed' : 'Not Verified') }}
                                </span>
                            </div>
                            <div class="text-[11px] mt-1" style="color: var(--text-muted);">
                                @if($googleConnection->calendar_last_error)
                                    <span class="text-rose-700 dark:text-rose-300 break-words">{{ $googleConnection->calendar_last_error }}</span>
                                @elseif($googleConnection->hasCalendarVerified())
                                    Verified via Calendar <code>events.list</code> (<code>calendar.events</code>).
                                @else
                                    Click <strong>Test Connection</strong> to verify Calendar API access.
                                @endif
                            </div>
                        </div>

                        <div class="p-3 rounded-xl border crm-border {{ $googleConnection->hasMeetVerified() ? 'bg-blue-500/5 border-blue-500/30' : ($googleConnection->meet_test_status === 'error' ? 'bg-rose-500/5 border-rose-500/30' : 'crm-subtle') }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold" style="color: var(--text-primary);">Google Meet REST API</span>
                                <span class="crm-badge text-[10px] {{ $googleConnection->hasMeetVerified() ? 'badge-blue' : ($googleConnection->meet_test_status === 'error' ? 'badge-rose' : 'badge-amber') }}">
                                    {{ $googleConnection->hasMeetVerified() ? 'Verified' : ($googleConnection->meet_test_status === 'error' ? 'Failed' : 'Not Verified') }}
                                </span>
                            </div>
                            <div class="text-[11px] mt-1" style="color: var(--text-muted);">
                                @if($googleConnection->meet_last_error)
                                    <span class="text-rose-700 dark:text-rose-300 break-words">{{ $googleConnection->meet_last_error }}</span>
                                @elseif($googleConnection->hasMeetVerified())
                                    Verified via Meet <code>conferenceRecords.list</code> (<code>meetings.space.*</code>).
                                @else
                                    Click <strong>Test Connection</strong> to verify Meet API access.
                                @endif
                            </div>
                        </div>
                    </div>

                    @if($googleConnection->needsReauthorization())
                        <div class="p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-xs text-amber-800 dark:text-amber-200 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-start gap-2">
                                <i data-lucide="shield-alert" class="w-4 h-4 mt-0.5 flex-shrink-0"></i>
                                <div>
                                    <span>Reauthorization required to grant missing permissions or restore offline token refresh.</span>
                                    @if(!empty($googleConnection->missing_required_scopes))
                                        <div class="mt-1 font-mono text-[10px]">Missing: {{ implode(', ', $googleConnection->missing_required_scopes) }}</div>
                                    @endif
                                </div>
                            </div>
                            <a href="{{ route('integrations.google.reconnect') }}" class="btn-primary text-xs py-1.5 px-3">Reconnect Account</a>
                        </div>
                    @endif

                    @if($googleConnection->last_error && !$googleConnection->calendar_last_error && !$googleConnection->meet_last_error)
                        <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-xs text-rose-700 dark:text-rose-300 flex items-start gap-2">
                            <i data-lucide="x-circle" class="w-4 h-4 mt-0.5 flex-shrink-0"></i>
                            <div class="min-w-0 break-words">
                                <strong>Last Integration Error:</strong> {{ $googleConnection->last_error }}
                            </div>
                        </div>
                    @endif
                @else
                    <p class="text-xs leading-relaxed" style="color: var(--text-secondary);">
                        Connect your Google Account once to enable both <strong>Google Calendar synchronization</strong> and automatic <strong>Google Meet link generation</strong> for every online Day-Shift meeting, including attendee invites for Sales Head, clients, and developers/marketing members.
                    </p>
                @endif

                <!-- Permission Scope Status Checklist + Actual Granted Scopes -->
                <div class="space-y-2">
                    <div class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">Required OAuth Scope Permissions</div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        @foreach($googleScopeStatus as $item)
                            <div class="p-2.5 rounded-xl border crm-border text-xs flex items-start gap-2">
                                <span class="mt-0.5 flex-shrink-0 {{ $item['verified'] ? 'text-emerald-600 dark:text-emerald-400' : ($item['granted'] ? 'text-amber-500' : 'text-slate-400') }}">
                                    <i data-lucide="{{ $item['verified'] ? 'check-circle-2' : ($item['granted'] ? 'clock' : 'circle') }}" class="w-4 h-4"></i>
                                </span>
                                <div class="min-w-0">
                                    <div class="font-semibold leading-snug" style="color: var(--text-primary);">{{ $item['label'] }}</div>
                                    <div class="text-[10px] font-semibold mt-0.5 {{ $item['verified'] ? 'text-emerald-600 dark:text-emerald-400' : ($item['granted'] ? 'text-amber-600 dark:text-amber-400' : 'text-rose-600 dark:text-rose-400') }}">
                                        {{ $item['verified'] ? 'Granted & API Verified' : ($item['granted'] ? 'Granted (Unverified / API Error)' : 'Not Granted') }}
                                    </div>
                                    <div class="text-[10px] leading-snug mt-0.5" style="color: var(--text-muted);">{{ $item['purpose'] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if($googleConnection && !empty($googleConnection->granted_scopes_list))
                        <details class="text-[11px] rounded-xl border crm-border p-2.5 crm-subtle">
                            <summary class="cursor-pointer font-semibold" style="color: var(--text-secondary);">
                                View Actual Granted Google OAuth Scopes ({{ count($googleConnection->granted_scopes_list) }})
                            </summary>
                            <div class="flex flex-wrap gap-1.5 mt-2">
                                @foreach($googleConnection->granted_scopes_list as $scopeStr)
                                    <code class="text-[10px] px-2 py-0.5 rounded-md bg-slate-200/70 dark:bg-slate-800 break-all">{{ $scopeStr }}</code>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </div>

                <!-- Callback URL & Workspace Recording Info -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-[11px]">
                    <div class="p-2.5 rounded-xl bg-slate-100 dark:bg-slate-900 font-mono break-all" style="color: var(--text-secondary);">
                        <span class="font-sans font-bold uppercase text-[10px] block mb-0.5" style="color: var(--text-muted);">OAuth Callback URL</span>
                        {{ $googleRedirectUri }}
                    </div>
                    <div class="p-2.5 rounded-xl crm-subtle border crm-border" style="color: var(--text-secondary);">
                        <span class="font-bold uppercase text-[10px] block mb-0.5" style="color: var(--text-muted);">Recording &amp; Transcription Notice</span>
                        Recording and transcription require an eligible Google Workspace subscription. Standard free Gmail accounts support Calendar sync &amp; Google Meet links.
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex flex-wrap items-center gap-2 pt-3 border-t crm-border">
                @if($googleConnection)
                    <form method="POST" action="{{ route('integrations.google.test') }}">
                        @csrf
                        <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">
                            <i data-lucide="activity" class="w-3.5 h-3.5"></i> Test Connection
                        </button>
                    </form>
                    <a href="{{ route('integrations.google.reconnect') }}" class="btn-secondary text-xs py-2 px-4">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Reconnect Account
                    </a>
                    <form method="POST" action="{{ route('integrations.google.disconnect') }}" onsubmit="return confirm('Disconnect your Google Account and revoke stored tokens? Existing meetings will stay in CRM history.');">
                        @csrf
                        <button type="submit" class="btn-danger text-xs py-2 px-4 cursor-pointer">
                            <i data-lucide="unlink" class="w-3.5 h-3.5"></i> Disconnect Account
                        </button>
                    </form>
                @else
                    <a href="{{ route('integrations.google.connect') }}" class="btn-primary text-xs py-2.5 px-5">
                        <i data-lucide="link" class="w-3.5 h-3.5"></i> Connect Google Account
                    </a>
                @endif
            </div>
        </div>

        <!-- WhatsApp Control Center Card -->
        <div class="crm-card p-5 xl:col-span-5 flex flex-col justify-between gap-4">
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
    <!-- Row 2: Slack Single Shared Team Channel + Team Google Account Status Overview -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <!-- Slack Single Shared Channel -->
        <div class="crm-card p-5 space-y-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-10 h-10 rounded-xl bg-purple-500/15 text-purple-600 dark:text-purple-400 flex items-center justify-center">
                        <i data-lucide="hash" class="w-5 h-5"></i>
                    </span>
                    <div>
                        <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Slack Team Channel Alerts</h2>
                        <p class="text-xs" style="color: var(--text-muted);">Single shared channel for Sales Head &amp; Sales Persons (Google Meet + Physical)</p>
                    </div>
                </div>
                <span class="crm-badge {{ ($slackConfig['enabled'] ?? false) && ($slackConfig['configured'] ?? false) ? 'badge-emerald' : 'badge-slate' }}">
                    {{ ($slackConfig['enabled'] ?? false) && ($slackConfig['configured'] ?? false) ? 'Active' : 'Inactive' }}
                </span>
            </div>

            <form method="POST" action="{{ route('integrations.slack.update') }}" class="space-y-3">
                @csrf
                <label class="inline-flex items-center gap-2 text-xs font-bold cursor-pointer">
                    <input type="checkbox" name="slack_enabled" value="1" {{ ($slackConfig['enabled'] ?? false) ? 'checked' : '' }} class="rounded text-[#365CF5]">
                    Enable Slack Team Notifications
                </label>

                <div>
                    <label class="crm-label">Incoming Webhook URL {{ ($slackConfig['has_webhook'] ?? false) ? '(Saved — leave blank to keep)' : '' }}</label>
                    <input type="url" name="slack_webhook_url" placeholder="https://hooks.slack.com/services/..." class="crm-input text-xs">
                </div>

                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="crm-label">Or Bot Token (xoxb-...)</label>
                        <input type="password" name="slack_bot_token" placeholder="{{ ($slackConfig['has_bot_token'] ?? false) ? '•••••••• (Saved)' : 'xoxb-...' }}" class="crm-input text-xs">
                    </div>
                    <div>
                        <label class="crm-label">Channel ID / Name</label>
                        <input type="text" name="slack_channel_name" value="{{ $slackConfig['channel_name'] ?? '#sales-day-shift' }}" class="crm-input text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2 pt-1 text-xs">
                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="slack_event_meeting_scheduled" value="1" {{ ($slackConfig['event_meeting_scheduled'] ?? true) ? 'checked' : '' }}> Google Meet &amp; Physical Bookings</label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="slack_event_meeting_reminder" value="1" {{ ($slackConfig['event_meeting_reminder'] ?? true) ? 'checked' : '' }}> Meeting Reminders</label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="slack_event_deal_updates" value="1" {{ ($slackConfig['event_deal_updates'] ?? true) ? 'checked' : '' }}> Deal Submitted / Won</label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="slack_event_ad_leads" value="1" {{ ($slackConfig['event_ad_leads'] ?? true) ? 'checked' : '' }}> Paid Ad Leads</label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer col-span-2"><input type="checkbox" name="slack_event_daily_reports" value="1" {{ ($slackConfig['event_daily_reports'] ?? true) ? 'checked' : '' }}> Daily 6:30 PM EOD Reports Submitted</label>
                </div>

                <div class="flex flex-wrap items-center gap-2 pt-2">
                    <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Save Slack Settings</button>
                    <button type="submit" formaction="{{ route('integrations.slack.test') }}" class="btn-secondary text-xs py-2 px-3 cursor-pointer">Send Test Alert</button>
                </div>
            </form>
        </div>

        <!-- Team Individual Google Calendar & Google Meet Connections (Sales Head Oversight) -->
        <div class="crm-card p-5 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <span class="w-10 h-10 rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-400 flex items-center justify-center">
                        <i data-lucide="users" class="w-5 h-5"></i>
                    </span>
                    <div>
                        <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Team Google Connections</h2>
                        <p class="text-xs" style="color: var(--text-muted);">Each team member connects their own Google account individually</p>
                    </div>
                </div>
            </div>

            <div class="space-y-2.5">
                @foreach($teamGoogleConnections as $member)
                    @php $mConn = $member->calendarConnection; @endphp
                    <div class="p-3 rounded-xl border crm-border flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="font-bold flex items-center gap-1.5" style="color: var(--text-primary);">
                                <span>{{ $member->clean_name }}</span>
                                <span class="crm-badge badge-slate text-[10px]">{{ $member->short_role_label }}</span>
                            </div>
                            <div class="text-[11px] truncate mt-0.5" style="color: var(--text-muted);">
                                {{ $mConn?->google_email ?: 'Not connected yet' }}
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            @if($mConn)
                                <span class="crm-badge {{ $mConn->hasCalendarVerified() ? 'badge-emerald' : ($mConn->calendar_test_status === 'error' ? 'badge-rose' : 'badge-amber') }} text-[10px]">
                                    {{ $mConn->hasCalendarVerified() ? 'Calendar Verified' : ($mConn->calendar_test_status === 'error' ? 'Calendar Error' : 'Calendar Unverified') }}
                                </span>
                                <span class="crm-badge {{ $mConn->hasMeetVerified() ? 'badge-blue' : ($mConn->meet_test_status === 'error' ? 'badge-rose' : 'badge-amber') }} text-[10px]">
                                    {{ $mConn->hasMeetVerified() ? 'Meet Verified' : ($mConn->meet_test_status === 'error' ? 'Meet Error' : 'Meet Reauth') }}
                                </span>
                            @else
                                <span class="crm-badge badge-slate text-[10px]">Disconnected</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- Row 3: Google Maps Places Autocomplete API Key -->
    <div class="crm-card p-5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <div>
                <h2 class="font-display font-bold text-base flex items-center gap-2" style="color: var(--text-primary);">
                    <i data-lucide="map-pin" class="w-4 h-4 text-amber-500"></i> Google Maps Places Autocomplete (Physical Meetings)
                </h2>
                <p class="text-xs" style="color: var(--text-muted);">Optional API key to enable live Places dropdown when booking Physical Meetings (smart Maps URLs work automatically even without a key).</p>
            </div>
        </div>
        <form method="POST" action="{{ route('integrations.maps.update') }}" class="flex flex-wrap items-center gap-3">
            @csrf
            <input type="text" name="google_maps_api_key" value="{{ $googleMapsApiKey }}" placeholder="AIzaSy..." class="crm-input text-xs flex-1 min-w-[260px]">
            <button type="submit" class="btn-primary text-xs py-2 px-5 cursor-pointer">Save Maps API Key</button>
        </form>
    </div>

    <!-- Row 4: Paid Ads Lead Ingestion Sources (Meta FB/IG, Google Ads, Generic Webhook) -->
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
