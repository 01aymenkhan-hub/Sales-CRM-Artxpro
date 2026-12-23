@extends('layouts.app')

@section('title', 'Integrations')
@section('header_title', 'Connected Integrations')
@section('header_subtitle', 'Personal Google Calendar OAuth sync, Zoom API provisioning & ClickUp OAuth 2.0 task automation')

@section('content')
@php
    $cuSupportedEvents = \App\Models\ClickUpConnection::SUPPORTED_EVENTS;
    $cuAllowedStatuses = \App\Models\ClickUpConnection::ALLOWED_WEBHOOK_CRM_STATUSES;
    $cuPriorityLabels = [
        1 => 'Urgent',
        2 => 'High',
        3 => 'Normal',
        4 => 'Low',
    ];
    $cuStatusMappings = $clickUpConnection
        ? $clickUpConnection->getEffectiveStatusMappings()
        : \App\Models\ClickUpConnection::DEFAULT_STATUS_MAPPINGS;
@endphp

<div class="max-w-6xl mx-auto space-y-6 animate-fade-up">
    <!-- 1. Calendar Integration: Closers & Sales Head use Google Calendar OAuth; Bookers use Built-in CRM Calendar -->
    @if(auth()->user()->isBooker())
        <div class="crm-card p-6">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="flex items-start gap-4">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-[#365CF5] to-[#13B8A6] text-white flex items-center justify-center shadow-lg flex-shrink-0">
                        <i data-lucide="calendar-days" class="w-6 h-6"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="font-display font-bold text-lg">In-App CRM Calendar</h2>
                            <span class="crm-badge badge-emerald"><i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> Built-In &amp; Active</span>
                        </div>
                        <p class="text-xs mt-1 max-w-2xl" style="color: var(--text-secondary);">
                            Bookers manage all booked consultations, scheduled dates and times, latest meeting statuses, and booking notifications directly inside the CRM Calendar using your configured timezone ({{ auth()->user()->timezone ?: 'UTC' }}). External Google Calendar connection is not required.
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <a href="{{ route('calendar.index') }}" class="btn-primary text-xs">
                        <i data-lucide="calendar-days" class="w-4 h-4"></i> Open CRM Calendar
                    </a>
                </div>
            </div>
        </div>
    @else
        <div class="crm-card p-6 space-y-4">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="flex items-start gap-4">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-[#365CF5] to-[#13B8A6] text-white flex items-center justify-center shadow-lg flex-shrink-0">
                        <i data-lucide="calendar-check" class="w-6 h-6"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="font-display font-bold text-lg">Google Calendar Personal Sync</h2>
                            @if($googleConnection && $googleConnection->sync_status === 'connected')
                                <span class="crm-badge badge-emerald"><i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> Connected</span>
                            @elseif($googleConnection && $googleConnection->sync_status === 'error')
                                <span class="crm-badge badge-rose"><i data-lucide="alert-triangle" class="w-3.5 h-3.5"></i> Reconnect Required</span>
                            @else
                                <span class="crm-badge badge-amber">Not Connected</span>
                            @endif
                        </div>
                        <p class="text-xs mt-1 max-w-2xl" style="color: var(--text-secondary);">
                            Closers and Admin/Sales Head connect their own Google account via encrypted OAuth to receive official calendar attendee invites and automatic Zoom join links.
                        </p>
                        @if($googleConnection)
                            <div class="text-xs mt-2 font-mono text-emerald-600 dark:text-emerald-400">
                                Account: {{ $googleConnection->google_email ?? 'Google Workspace' }} · Calendar ID: {{ $googleConnection->calendar_id ?? 'primary' }}
                                @if($googleConnection->last_synced_at)
                                    · Last Sync: {{ $googleConnection->last_synced_at->diffForHumans() }}
                                @endif
                            </div>
                            @if($googleConnection->last_error)
                                <div class="text-xs mt-1.5 text-rose-600 dark:text-rose-400">
                                    <strong>Sync Notice:</strong> {{ $googleConnection->last_error }}
                                </div>
                            @endif
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 flex-shrink-0">
                    @if($googleConnection)
                        <a href="{{ route('integrations.google.connect') }}" class="btn-secondary text-xs">
                            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Reconnect
                        </a>
                        <form method="POST" action="{{ route('integrations.google.disconnect') }}" onsubmit="return confirm('Disconnect your personal Google Calendar?')">
                            @csrf
                            <button type="submit" class="btn-danger text-xs">Disconnect Google</button>
                        </form>
                    @else
                        <a href="{{ route('integrations.google.connect') }}" class="btn-primary text-xs">
                            <i data-lucide="link" class="w-4 h-4"></i> Connect Google Calendar
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <!-- Admin-Only Integrations: Zoom Meeting API & Complete ClickUp OAuth 2.0 Automation Suite -->
    @if(auth()->user()->isAdmin())
        <!-- 2. Zoom Meeting API (Server-to-Server OAuth) Card -->
        @php
            $zoom = $zoomSummary ?? [
                'status' => 'not_configured',
                'is_connected' => false,
                'configured' => false,
                'account_id_masked' => null,
                'client_id_masked' => null,
                'host_email' => null,
                'host_name' => null,
                'last_tested_at' => null,
                'last_error' => null,
                'waiting_room' => true,
                'mute_upon_entry' => true,
                'join_before_host' => false,
            ];
        @endphp
        <div id="zoom-integration" class="crm-card p-6 space-y-5">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="flex items-start gap-4">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-[#2D8CFF] to-[#365CF5] text-white flex items-center justify-center shadow-lg flex-shrink-0">
                        <i data-lucide="video" class="w-6 h-6"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="font-display font-bold text-lg">Zoom Meeting API (Server-to-Server OAuth)</h2>
                            @if($zoom['status'] === 'connected')
                                <span class="crm-badge badge-emerald">
                                    <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> Connected
                                </span>
                                <span class="crm-badge badge-blue">
                                    <i data-lucide="zap" class="w-3 h-3"></i> Auto-Provisioning Active
                                </span>
                            @elseif($zoom['status'] === 'error')
                                <span class="crm-badge badge-rose">
                                    <i data-lucide="alert-triangle" class="w-3.5 h-3.5"></i> Connection Error
                                </span>
                            @elseif(!$zoom['configured'])
                                <span class="crm-badge badge-amber">
                                    <i data-lucide="settings" class="w-3.5 h-3.5"></i> Env Config Needed
                                </span>
                            @else
                                <span class="crm-badge badge-amber">Disconnected</span>
                            @endif
                        </div>
                        <p class="text-xs mt-1 max-w-2xl" style="color: var(--text-secondary);">
                            Automatically provisions live Zoom join &amp; host URLs for first consultations, follow-up sessions, and rescheduled meetings.
                            Credentials are read from your server <code class="font-mono">.env</code> and secrets are never exposed in frontend code.
                        </p>

                        @if($zoom['is_connected'])
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs mt-2.5">
                                @if($zoom['host_email'])
                                    <span class="font-mono text-emerald-600 dark:text-emerald-400">
                                        Host: {{ $zoom['host_name'] ? $zoom['host_name'] . ' (' . $zoom['host_email'] . ')' : $zoom['host_email'] }}
                                    </span>
                                @endif
                                @if($zoom['account_id_masked'])
                                    <span class="font-mono" style="color: var(--text-secondary);">
                                        Account ID: <strong>{{ $zoom['account_id_masked'] }}</strong>
                                    </span>
                                @endif
                            </div>
                        @elseif($zoom['configured'] && $zoom['account_id_masked'])
                            <div class="text-xs mt-2 font-mono" style="color: var(--text-muted);">
                                Credentials detected in .env (Account: {{ $zoom['account_id_masked'] }}) — click <strong>Connect Zoom</strong> to verify &amp; activate.
                            </div>
                        @endif

                        @if($zoom['last_tested_at'])
                            <div class="text-[11px] mt-1.5" style="color: var(--text-muted);">
                                Last Verified: {{ $zoom['last_tested_at']->diffForHumans() }}
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Zoom Action Controls (Matching Google Calendar & ClickUp) -->
                <div class="flex flex-wrap items-center gap-2 flex-shrink-0">
                    @if($zoom['is_connected'])
                        <form method="POST" action="{{ route('integrations.zoom.test') }}">
                            @csrf
                            <button type="submit" class="btn-secondary text-xs">
                                <i data-lucide="activity" class="w-4 h-4"></i> Test Connection
                            </button>
                        </form>
                        <form method="POST" action="{{ route('integrations.zoom.connect') }}">
                            @csrf
                            <button type="submit" class="btn-secondary text-xs">
                                <i data-lucide="refresh-cw" class="w-4 h-4"></i> Reconnect
                            </button>
                        </form>
                        <form method="POST" action="{{ route('integrations.zoom.disconnect') }}" onsubmit="return confirm('Disconnect Zoom Meeting API? New meetings will pause automatic Zoom link creation until reconnected.')">
                            @csrf
                            <button type="submit" class="btn-danger text-xs">
                                <i data-lucide="unlink" class="w-4 h-4"></i> Disconnect
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('integrations.zoom.connect') }}">
                            @csrf
                            <button type="submit" class="btn-primary text-xs">
                                <i data-lucide="link-2" class="w-4 h-4"></i>
                                {{ $zoom['status'] === 'error' ? 'Reconnect Zoom' : 'Connect Zoom' }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            @if(!$zoom['configured'])
                <div class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 text-xs text-amber-900 dark:text-amber-200">
                    <div class="font-bold flex items-center gap-2 mb-1">
                        <i data-lucide="key-round" class="w-4 h-4 text-amber-500"></i>
                        Environment Configuration Required
                    </div>
                    <p>
                        Set <code class="font-mono font-semibold">ZOOM_ACCOUNT_ID</code>, <code class="font-mono font-semibold">ZOOM_CLIENT_ID</code>, and
                        <code class="font-mono font-semibold">ZOOM_CLIENT_SECRET</code> in your <code class="font-mono">.env</code> file (or enter optional overrides below), then click <strong>Connect Zoom</strong>.
                    </p>
                </div>
            @endif

            @if($zoom['last_error'])
                <div class="p-3.5 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/60 text-xs text-rose-800 dark:text-rose-200 flex items-start gap-2.5">
                    <i data-lucide="alert-octagon" class="w-4 h-4 text-rose-500 flex-shrink-0 mt-0.5"></i>
                    <div>
                        <span class="font-bold">Last Zoom API Notice:</span> {{ $zoom['last_error'] }}
                    </div>
                </div>
            @endif

            <!-- Zoom Meeting Options & Optional Credential Overrides -->
            <form method="POST" action="{{ route('integrations.settings.update') }}" class="pt-4 border-t crm-border space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <label class="flex items-center justify-between gap-3 p-3 rounded-xl crm-subtle border crm-border cursor-pointer">
                        <div>
                            <div class="text-xs font-semibold">Waiting Room</div>
                            <div class="text-[11px]" style="color: var(--text-muted);">Hold prospects until host admits</div>
                        </div>
                        <input type="checkbox" name="zoom_waiting_room" value="1" {{ $zoom['waiting_room'] ? 'checked' : '' }} class="w-4 h-4 rounded text-[#365CF5]">
                    </label>
                    <label class="flex items-center justify-between gap-3 p-3 rounded-xl crm-subtle border crm-border cursor-pointer">
                        <div>
                            <div class="text-xs font-semibold">Mute Upon Entry</div>
                            <div class="text-[11px]" style="color: var(--text-muted);">Mute participants on join</div>
                        </div>
                        <input type="checkbox" name="zoom_mute_upon_entry" value="1" {{ $zoom['mute_upon_entry'] ? 'checked' : '' }} class="w-4 h-4 rounded text-[#365CF5]">
                    </label>
                    <label class="flex items-center justify-between gap-3 p-3 rounded-xl crm-subtle border crm-border cursor-pointer">
                        <div>
                            <div class="text-xs font-semibold">Join Before Host</div>
                            <div class="text-[11px]" style="color: var(--text-muted);">Allow early room entry</div>
                        </div>
                        <input type="checkbox" name="zoom_join_before_host" value="1" {{ $zoom['join_before_host'] ? 'checked' : '' }} class="w-4 h-4 rounded text-[#365CF5]">
                    </label>
                </div>

                <details class="rounded-xl crm-subtle border crm-border p-3.5 text-xs">
                    <summary class="font-semibold cursor-pointer select-none flex items-center justify-between" style="color: var(--text-secondary);">
                        <span>Optional: Override Zoom Server-to-Server Credentials (leave blank to use .env)</span>
                        <span class="text-[11px] font-normal" style="color: var(--text-muted);">Click to expand</span>
                    </summary>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-3.5 pt-3 border-t crm-border">
                        <div>
                            <label class="crm-label">Zoom Account ID</label>
                            <input type="text" name="zoom_account_id" value="{{ $settings['zoom_account_id'] ?? '' }}" placeholder="{{ $zoom['account_id_masked'] ? 'Using .env (' . $zoom['account_id_masked'] . ')' : 'Enter Account ID' }}" class="crm-input text-xs font-mono">
                        </div>
                        <div>
                            <label class="crm-label">Zoom Client ID</label>
                            <input type="text" name="zoom_client_id" value="{{ $settings['zoom_client_id'] ?? '' }}" placeholder="{{ $zoom['client_id_masked'] ? 'Using .env (' . $zoom['client_id_masked'] . ')' : 'Enter Client ID' }}" class="crm-input text-xs font-mono">
                        </div>
                        <div>
                            <label class="crm-label">Zoom Client Secret</label>
                            <input type="password" name="zoom_client_secret" value="" autocomplete="new-password" placeholder="Leave blank to keep existing" class="crm-input text-xs font-mono">
                        </div>
                    </div>
                </details>

                <div class="flex items-center justify-end">
                    <button type="submit" class="btn-secondary text-xs">
                        <i data-lucide="save" class="w-3.5 h-3.5"></i> Save Zoom Options
                    </button>
                </div>
            </form>
        </div>

        <!-- 3. ClickUp OAuth 2.0 Connection Header Card -->
        <div id="clickup-integration" class="crm-card p-6 space-y-5">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="flex items-start gap-4">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-[#7C5CFC] via-[#5B6CFA] to-[#F43F5E] text-white flex items-center justify-center shadow-lg flex-shrink-0">
                        <i data-lucide="check-square" class="w-6 h-6"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="font-display font-bold text-lg">ClickUp Integration (OAuth 2.0)</h2>
                            @if($clickUpConnection && $clickUpConnection->isConnected())
                                <span class="crm-badge badge-emerald">
                                    <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> Connected
                                </span>
                            @elseif($clickUpConnection && $clickUpConnection->status === 'revoked')
                                <span class="crm-badge badge-rose">
                                    <i data-lucide="alert-triangle" class="w-3.5 h-3.5"></i> Revoked / Expired
                                </span>
                            @elseif(!$clickUpConfigured)
                                <span class="crm-badge badge-amber">
                                    <i data-lucide="settings" class="w-3.5 h-3.5"></i> Env Config Needed
                                </span>
                            @else
                                <span class="crm-badge badge-amber">Disconnected</span>
                            @endif

                            @if($clickUpConnection && $clickUpConnection->isReadyForTasks())
                                <span class="crm-badge badge-blue">
                                    <i data-lucide="zap" class="w-3 h-3"></i> Task Automation Active
                                </span>
                            @endif
                        </div>
                        <p class="text-xs mt-1 max-w-2xl" style="color: var(--text-secondary);">
                            Automatically create and update queued ClickUp tasks for meetings, demos, proposals, reschedules, follow-ups, and deals.
                            OAuth credentials are read exclusively from environment variables and tokens are stored encrypted at rest.
                        </p>

                        @if($clickUpConnection && ($clickUpConnection->clickup_username || $clickUpConnection->workspace_name))
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs mt-2.5">
                                @if($clickUpConnection->clickup_username)
                                    <span class="font-mono text-emerald-600 dark:text-emerald-400">
                                        User: {{ $clickUpConnection->clickup_username }}@if($clickUpConnection->clickup_email) ({{ $clickUpConnection->clickup_email }})@endif
                                    </span>
                                @endif
                                @if($clickUpConnection->workspace_name)
                                    <span class="font-mono" style="color: var(--text-secondary);">
                                        Workspace: <strong>{{ $clickUpConnection->workspace_name }}</strong>
                                    </span>
                                @endif
                                @if($clickUpConnection->list_name)
                                    <span class="font-mono" style="color: var(--text-secondary);">
                                        Target List: <strong>{{ $clickUpConnection->list_name }}</strong>
                                    </span>
                                @endif
                            </div>
                        @endif

                        @if($clickUpConnection && ($clickUpConnection->last_tested_at || $clickUpConnection->last_synced_at))
                            <div class="flex flex-wrap items-center gap-4 text-[11px] mt-1.5" style="color: var(--text-muted);">
                                @if($clickUpConnection->last_tested_at)
                                    <span>Last Verified: {{ $clickUpConnection->last_tested_at->diffForHumans() }}</span>
                                @endif
                                @if($clickUpConnection->last_synced_at)
                                    <span>Last Task Sync: {{ $clickUpConnection->last_synced_at->diffForHumans() }}</span>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>

                <!-- OAuth Action Controls -->
                <div class="flex flex-wrap items-center gap-2 flex-shrink-0">
                    @if($clickUpConnection && $clickUpConnection->isConnected())
                        <form method="POST" action="{{ route('integrations.clickup.test') }}">
                            @csrf
                            <button type="submit" class="btn-secondary text-xs">
                                <i data-lucide="activity" class="w-4 h-4"></i> Test Connection
                            </button>
                        </form>
                        <a href="{{ route('integrations.clickup.connect') }}" class="btn-secondary text-xs">
                            <i data-lucide="refresh-cw" class="w-4 h-4"></i> Reauthorize
                        </a>
                        <form method="POST" action="{{ route('integrations.clickup.disconnect') }}" onsubmit="return confirm('Disconnect ClickUp? Remote webhooks will be removed and stored OAuth tokens will be wiped. Historical sync logs are preserved.')">
                            @csrf
                            <button type="submit" class="btn-danger text-xs">
                                <i data-lucide="unlink" class="w-4 h-4"></i> Disconnect
                            </button>
                        </form>
                    @else
                        <a href="{{ route('integrations.clickup.connect') }}" class="btn-purple text-xs">
                            <i data-lucide="link-2" class="w-4 h-4"></i>
                            {{ $clickUpConnection && $clickUpConnection->status === 'revoked' ? 'Reconnect ClickUp' : 'Connect ClickUp' }}
                        </a>
                    @endif
                </div>
            </div>

            <!-- ClickUp OAuth 2.0 Redirect URI (ngrok HTTPS Compatible) -->
            @php
                $cuRedirectUri = $clickUpRedirectUri ?? route('integrations.clickup.callback');
                $cuIsHttps = str_starts_with($cuRedirectUri, 'https://');
            @endphp
            <div class="p-4 rounded-xl crm-subtle border crm-border text-xs space-y-2">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-bold">ClickUp OAuth Redirect URI</span>
                        @if($cuIsHttps)
                            <span class="crm-badge badge-emerald">HTTPS Ready</span>
                        @else
                            <span class="crm-badge badge-amber">Local HTTP — Use ngrok HTTPS URL</span>
                        @endif
                    </div>
                    <button type="button"
                            onclick="navigator.clipboard?.writeText('{{ $cuRedirectUri }}').then(() => { this.textContent = 'Copied!'; setTimeout(() => this.textContent = 'Copy Redirect URI', 1800); })"
                            class="btn-secondary text-[11px] py-1 px-2.5 self-start sm:self-auto">
                        Copy Redirect URI
                    </button>
                </div>
                <div class="p-2.5 rounded-lg border crm-border font-mono text-[11px] break-all select-all" style="background-color: var(--bg-card);">
                    {{ $cuRedirectUri }}
                </div>
                <p class="text-[11px]" style="color: var(--text-muted);">
                    Register this exact Redirect URI in your ClickUp OAuth App settings. For local ngrok testing, start <code class="font-mono">ngrok http 8000</code>, set <code class="font-mono">CLICKUP_REDIRECT_URI=https://&lt;your-ngrok-domain&gt;/integrations/clickup/callback</code> in <code class="font-mono">.env</code>, and open the CRM through your ngrok HTTPS URL before clicking <strong>Connect ClickUp</strong>.
                </p>
            </div>

            @if(!$clickUpConfigured)
                <div class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 text-xs text-amber-900 dark:text-amber-200">
                    <div class="font-bold flex items-center gap-2 mb-1">
                        <i data-lucide="key-round" class="w-4 h-4 text-amber-500"></i>
                        Environment Configuration Required
                    </div>
                    <p>
                        Set <code class="font-mono font-semibold">CLICKUP_CLIENT_ID</code>, <code class="font-mono font-semibold">CLICKUP_CLIENT_SECRET</code>, and
                        <code class="font-mono font-semibold">CLICKUP_REDIRECT_URI</code> in your server <code class="font-mono">.env</code> file before initiating OAuth.
                    </p>
                </div>
            @endif

            @if($clickUpConnection && $clickUpConnection->last_error)
                <div class="p-3.5 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/60 text-xs text-rose-800 dark:text-rose-200 flex items-start gap-2.5">
                    <i data-lucide="alert-octagon" class="w-4 h-4 text-rose-500 flex-shrink-0 mt-0.5"></i>
                    <div>
                        <span class="font-bold">Last ClickUp API Notice:</span> {{ $clickUpConnection->last_error }}
                    </div>
                </div>
            @endif
        </div>

        <!-- 4. ClickUp Workspace Hierarchy, Event Mapping, Status Mapping & Webhook Settings (Visible when Connected) -->
        @if($clickUpConnection && $clickUpConnection->isConnected())
            <form method="POST" action="{{ route('integrations.clickup.config') }}" class="space-y-6">
                @csrf

                <!-- 4A. Workspace / Space / Folder / List Hierarchy Selector -->
                <div class="crm-card p-6 space-y-5">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b crm-border">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-[#7C5CFC]/12 text-[#7C5CFC] flex items-center justify-center">
                                <i data-lucide="folder-tree" class="w-5 h-5"></i>
                            </div>
                            <div>
                                <h3 class="font-display font-bold text-base">Target Workspace, Space, Folder & List</h3>
                                <p class="text-xs" style="color: var(--text-muted);">Choose the destination ClickUp hierarchy where automated CRM tasks will be created</p>
                            </div>
                        </div>
                        <button type="button" id="cu-refresh-hierarchy" class="btn-secondary text-xs self-start sm:self-auto">
                            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Reload from ClickUp
                        </button>
                    </div>

                    <div id="cu-hierarchy-status" class="hidden text-xs px-3 py-2 rounded-lg crm-subtle border crm-border" style="color: var(--text-secondary);"></div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                        <!-- Workspace -->
                        <div>
                            <label for="cu_workspace_id" class="crm-label">Workspace <span class="text-rose-500">*</span></label>
                            <select name="workspace_id" id="cu_workspace_id" required class="crm-select text-xs">
                                <option value="">-- Select Workspace --</option>
                                @foreach($clickUpWorkspaces as $ws)
                                    @php $wsId = (string) ($ws['id'] ?? ''); $wsName = $ws['name'] ?? $wsId; @endphp
                                    <option value="{{ $wsId }}" data-name="{{ $wsName }}" {{ (string) $clickUpConnection->workspace_id === $wsId ? 'selected' : '' }}>
                                        {{ $wsName }}
                                    </option>
                                @endforeach
                                @if($clickUpConnection->workspace_id && !collect($clickUpWorkspaces)->contains(fn($w) => (string) ($w['id'] ?? '') === (string) $clickUpConnection->workspace_id))
                                    <option value="{{ $clickUpConnection->workspace_id }}" data-name="{{ $clickUpConnection->workspace_name }}" selected>
                                        {{ $clickUpConnection->workspace_name ?: $clickUpConnection->workspace_id }} (Saved)
                                    </option>
                                @endif
                            </select>
                            <input type="hidden" name="workspace_name" id="cu_workspace_name" value="{{ $clickUpConnection->workspace_name }}">
                        </div>

                        <!-- Space -->
                        <div>
                            <label for="cu_space_id" class="crm-label">Space <span class="text-rose-500">*</span></label>
                            <select name="space_id" id="cu_space_id" required class="crm-select text-xs">
                                <option value="">-- Select Space --</option>
                                @foreach($clickUpSpaces as $sp)
                                    @php $spId = (string) ($sp['id'] ?? ''); $spName = $sp['name'] ?? $spId; @endphp
                                    <option value="{{ $spId }}" data-name="{{ $spName }}" {{ (string) $clickUpConnection->space_id === $spId ? 'selected' : '' }}>
                                        {{ $spName }}
                                    </option>
                                @endforeach
                                @if($clickUpConnection->space_id && !collect($clickUpSpaces)->contains(fn($s) => (string) ($s['id'] ?? '') === (string) $clickUpConnection->space_id))
                                    <option value="{{ $clickUpConnection->space_id }}" data-name="{{ $clickUpConnection->space_name }}" selected>
                                        {{ $clickUpConnection->space_name ?: $clickUpConnection->space_id }} (Saved)
                                    </option>
                                @endif
                            </select>
                            <input type="hidden" name="space_name" id="cu_space_name" value="{{ $clickUpConnection->space_name }}">
                        </div>

                        <!-- Folder (Optional — Folderless Lists Supported) -->
                        <div>
                            <label for="cu_folder_id" class="crm-label">Folder <span class="text-[10px] font-normal" style="color: var(--text-muted);">(Optional)</span></label>
                            <select name="folder_id" id="cu_folder_id" class="crm-select text-xs">
                                <option value="" data-name="">Folderless Lists (Direct in Space)</option>
                                @foreach($clickUpFolders as $fl)
                                    @php $flId = (string) ($fl['id'] ?? ''); $flName = $fl['name'] ?? $flId; @endphp
                                    <option value="{{ $flId }}" data-name="{{ $flName }}" {{ (string) $clickUpConnection->folder_id === $flId ? 'selected' : '' }}>
                                        {{ $flName }}
                                    </option>
                                @endforeach
                                @if($clickUpConnection->folder_id && !collect($clickUpFolders)->contains(fn($f) => (string) ($f['id'] ?? '') === (string) $clickUpConnection->folder_id))
                                    <option value="{{ $clickUpConnection->folder_id }}" data-name="{{ $clickUpConnection->folder_name }}" selected>
                                        {{ $clickUpConnection->folder_name ?: $clickUpConnection->folder_id }} (Saved)
                                    </option>
                                @endif
                            </select>
                            <input type="hidden" name="folder_name" id="cu_folder_name" value="{{ $clickUpConnection->folder_name }}">
                        </div>

                        <!-- List -->
                        <div>
                            <label for="cu_list_id" class="crm-label">Target List <span class="text-rose-500">*</span></label>
                            <select name="list_id" id="cu_list_id" required class="crm-select text-xs">
                                <option value="">-- Select Target List --</option>
                                @foreach($clickUpLists as $ls)
                                    @php $lsId = (string) ($ls['id'] ?? ''); $lsName = $ls['name'] ?? $lsId; @endphp
                                    <option value="{{ $lsId }}" data-name="{{ $lsName }}" {{ (string) $clickUpConnection->list_id === $lsId ? 'selected' : '' }}>
                                        {{ $lsName }}
                                    </option>
                                @endforeach
                                @if($clickUpConnection->list_id && !collect($clickUpLists)->contains(fn($l) => (string) ($l['id'] ?? '') === (string) $clickUpConnection->list_id))
                                    <option value="{{ $clickUpConnection->list_id }}" data-name="{{ $clickUpConnection->list_name }}" selected>
                                        {{ $clickUpConnection->list_name ?: $clickUpConnection->list_id }} (Saved)
                                    </option>
                                @endif
                            </select>
                            <input type="hidden" name="list_name" id="cu_list_name" value="{{ $clickUpConnection->list_name }}">
                        </div>
                    </div>

                    <!-- Privacy & Data Minimization Toggle -->
                    <label class="flex items-center justify-between p-3.5 rounded-xl crm-subtle border crm-border cursor-pointer">
                        <div>
                            <div class="text-sm font-semibold">Include Client Contact Name in ClickUp Tasks</div>
                            <div class="text-xs mt-0.5" style="color: var(--text-muted);">
                                When enabled, the prospect's contact name is appended alongside the business name. Client phone numbers and personal emails are <strong>never</strong> transmitted to ClickUp.
                            </div>
                        </div>
                        <input type="checkbox" name="include_contact_name" value="1" {{ $clickUpConnection->include_contact_name ? 'checked' : '' }} class="w-4 h-4 rounded text-[#365CF5] ml-4 flex-shrink-0">
                    </label>
                </div>

                <!-- 4B. Event-to-Task Automation Preferences & Priority Mapping -->
                <div class="crm-card overflow-hidden">
                    <div class="p-6 pb-4 border-b crm-border flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-[#365CF5]/12 text-[#365CF5] flex items-center justify-center">
                            <i data-lucide="workflow" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <h3 class="font-display font-bold text-base">CRM Event-to-Task Automation Mapping</h3>
                            <p class="text-xs" style="color: var(--text-muted);">Enable or disable automatic queued ClickUp task creation per sales workflow event and configure ClickUp priority</p>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="crm-table">
                            <thead>
                                <tr>
                                    <th class="w-16">Active</th>
                                    <th>CRM Event Trigger</th>
                                    <th>Description</th>
                                    <th class="w-44">ClickUp Priority</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($cuSupportedEvents as $eventKey => $meta)
                                    @php
                                        $isEnabled = $clickUpConnection->isEventEnabled($eventKey);
                                        $priority = $clickUpConnection->priorityForEvent($eventKey);
                                    @endphp
                                    <tr>
                                        <td>
                                            <input type="checkbox"
                                                   name="events[{{ $eventKey }}][enabled]"
                                                   value="1"
                                                   {{ $isEnabled ? 'checked' : '' }}
                                                   class="w-4 h-4 rounded text-[#365CF5]">
                                        </td>
                                        <td>
                                            <div class="font-semibold text-xs">{{ $meta['label'] }}</div>
                                            <div class="text-[11px] font-mono" style="color: var(--text-muted);">{{ $eventKey }}</div>
                                        </td>
                                        <td class="text-xs" style="color: var(--text-secondary);">{{ $meta['description'] }}</td>
                                        <td>
                                            <select name="events[{{ $eventKey }}][priority]" class="crm-select text-xs py-1.5">
                                                @foreach($cuPriorityLabels as $pVal => $pLabel)
                                                    <option value="{{ $pVal }}" {{ $priority === $pVal ? 'selected' : '' }}>
                                                        P{{ $pVal }} — {{ $pLabel }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- 4C. ClickUp -> CRM Status Synchronization & Webhook Security -->
                <div class="crm-card p-6 space-y-5">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b crm-border">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-[#13B8A6]/12 text-[#13B8A6] flex items-center justify-center">
                                <i data-lucide="arrow-left-right" class="w-5 h-5"></i>
                            </div>
                            <div>
                                <h3 class="font-display font-bold text-base">ClickUp &rarr; CRM Status Mapping & Webhooks</h3>
                                <p class="text-xs" style="color: var(--text-muted);">Map ClickUp task statuses to safe CRM pipeline stages via HMAC-SHA256 verified webhooks</p>
                            </div>
                        </div>
                        <button type="button" id="cu-add-status-row" class="btn-secondary text-xs self-start sm:self-auto">
                            <i data-lucide="plus" class="w-3.5 h-3.5"></i> Add Status Mapping
                        </button>
                    </div>

                    <!-- Source-of-Truth Governance Callout -->
                    <div class="p-3.5 rounded-xl bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800/60 text-xs text-blue-900 dark:text-blue-200 flex items-start gap-2.5">
                        <i data-lucide="shield-check" class="w-4 h-4 text-[#365CF5] flex-shrink-0 mt-0.5"></i>
                        <div>
                            <strong>CRM Source-of-Truth Protection:</strong> ClickUp webhooks can update safe sales progress stages and mark synced follow-ups complete,
                            but ClickUp can <strong>never</strong> independently approve or mark a CRM deal as Won, modify DNC records, alter lead ownership, or override meeting attendance.
                        </div>
                    </div>

                    <div id="cu-status-mappings-container" class="space-y-2.5">
                        @foreach($cuStatusMappings as $cuStatus => $crmStatus)
                            <div class="cu-status-row grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center">
                                <div class="sm:col-span-5">
                                    <input type="text" name="status_map_cu[]" value="{{ $cuStatus }}" placeholder="ClickUp status (e.g., in progress)" class="crm-input text-xs">
                                </div>
                                <div class="sm:col-span-1 text-center text-xs font-bold" style="color: var(--text-muted);">&rarr;</div>
                                <div class="sm:col-span-5">
                                    <select name="status_map_crm[]" class="crm-select text-xs">
                                        @foreach($cuAllowedStatuses as $stKey => $stLabel)
                                            <option value="{{ $stKey }}" {{ $crmStatus === $stKey ? 'selected' : '' }}>{{ $stLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="sm:col-span-1 flex justify-end">
                                    <button type="button" class="cu-remove-status-row p-2 rounded-lg text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40" title="Remove mapping">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <!-- Webhook Endpoint & Automatic Registration Status -->
                    @php
                        $cuWebhookUrl = $clickUpConnection->webhook_endpoint ?: ($clickUpWebhookEndpoint ?? route('webhooks.clickup'));
                        $cuWebhookRegistered = $clickUpConnection->hasRegisteredWebhook();
                    @endphp
                    <div class="p-4 rounded-xl crm-subtle border crm-border space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-xs font-bold flex items-center gap-2 flex-wrap">
                                    <span>Inbound ClickUp Webhook Endpoint (HMAC-SHA256 Verified)</span>
                                    @if($cuWebhookRegistered)
                                        <span class="crm-badge badge-emerald max-w-full min-w-0">
                                            <i data-lucide="check-circle-2" class="w-3 h-3 flex-shrink-0"></i>
                                            <span class="truncate">Registered (#{{ $clickUpConnection->webhook_id }})</span>
                                        </span>
                                    @else
                                        <span class="crm-badge badge-slate">Not Registered</span>
                                    @endif
                                </div>
                                <div class="text-[11px] font-mono mt-1 break-all" style="color: var(--text-muted);">
                                    POST {{ $cuWebhookUrl }}
                                </div>
                                @if($cuWebhookRegistered)
                                    <div class="text-[11px] text-emerald-600 dark:text-emerald-400 mt-1">
                                        Encrypted HMAC-SHA256 signing secret stored securely · Automatically kept in sync when configuration changes.
                                    </div>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-3 flex-shrink-0">
                                <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
                                    <input type="checkbox" name="register_webhook" value="1" {{ !$cuWebhookRegistered ? 'checked' : '' }} class="w-4 h-4 rounded text-[#365CF5]">
                                    <span>{{ $cuWebhookRegistered ? 'Re-register on Save' : 'Auto-register on Save' }}</span>
                                </label>
                                <button type="submit"
                                        formaction="{{ route('integrations.clickup.webhook.register') }}"
                                        formnovalidate
                                        class="btn-secondary text-xs py-1.5 px-3">
                                    <i data-lucide="webhook" class="w-3.5 h-3.5"></i>
                                    {{ $cuWebhookRegistered ? 'Refresh Webhook' : 'Register Webhook Now' }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end pt-2 border-t crm-border">
                        <button type="submit" class="btn-primary text-xs px-5">
                            <i data-lucide="save" class="w-4 h-4"></i> Save ClickUp Configuration
                        </button>
                    </div>
                </div>
            </form>

            <!-- 5. CRM User <-> ClickUp User Assignment Mapping -->
            <form method="POST" action="{{ route('integrations.clickup.user_mappings') }}" class="crm-card overflow-hidden">
                @csrf
                <div class="p-6 pb-4 border-b crm-border flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-[#F59E0B]/12 text-[#F59E0B] flex items-center justify-center">
                            <i data-lucide="users" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <h3 class="font-display font-bold text-base">CRM User &harr; ClickUp Assignee Mapping</h3>
                            <p class="text-xs" style="color: var(--text-muted);">Map CRM Bookers, Closers & Sales Head to ClickUp Workspace members for automatic task assignment</p>
                        </div>
                    </div>
                    <button type="submit" class="btn-primary text-xs self-start sm:self-auto">
                        <i data-lucide="user-check" class="w-4 h-4"></i> Save User Mappings
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="crm-table">
                        <thead>
                            <tr>
                                <th>CRM User</th>
                                <th>Role</th>
                                <th>ClickUp Member Assignment</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($crmUsers as $crmUser)
                                @php $existingMap = $userMappings->get($crmUser->id); @endphp
                                <tr>
                                    <td>
                                        <div class="font-semibold text-xs"><x-user-name :user="$crmUser" size="xs" :show-role="false" /></div>
                                        <div class="text-[11px]" style="color: var(--text-muted);">{{ $crmUser->email }}</div>
                                    </td>
                                    <td>
                                        <span class="crm-role-pill {{ \App\Models\User::roleBadgeMeta($crmUser->role?->name, $crmUser->name)['pill_class'] }}">
                                            {{ $crmUser->short_role_label }}
                                        </span>
                                    </td>
                                    <td>
                                        @if(!empty($clickUpMembers))
                                            <select name="mappings[{{ $crmUser->id }}][clickup_user_id]"
                                                    class="crm-select text-xs cu-member-select"
                                                    data-user-id="{{ $crmUser->id }}">
                                                <option value="" data-username="" data-email="">-- Unmapped --</option>
                                                @foreach($clickUpMembers as $member)
                                                    <option value="{{ $member['id'] }}"
                                                            data-username="{{ $member['username'] }}"
                                                            data-email="{{ $member['email'] ?? '' }}"
                                                            {{ $existingMap && (string) $existingMap->clickup_user_id === (string) $member['id'] ? 'selected' : '' }}>
                                                        {{ $member['username'] }}@if(!empty($member['email'])) ({{ $member['email'] }})@endif — #{{ $member['id'] }}
                                                    </option>
                                                @endforeach
                                                @if($existingMap && !collect($clickUpMembers)->contains(fn($m) => (string) $m['id'] === (string) $existingMap->clickup_user_id))
                                                    <option value="{{ $existingMap->clickup_user_id }}"
                                                            data-username="{{ $existingMap->clickup_username }}"
                                                            data-email="{{ $existingMap->clickup_email }}"
                                                            selected>
                                                        {{ $existingMap->clickup_username ?: 'ClickUp User' }} (#{{ $existingMap->clickup_user_id }})
                                                    </option>
                                                @endif
                                            </select>
                                            <input type="hidden" id="cu_map_username_{{ $crmUser->id }}" name="mappings[{{ $crmUser->id }}][clickup_username]" value="{{ $existingMap->clickup_username ?? '' }}">
                                            <input type="hidden" id="cu_map_email_{{ $crmUser->id }}" name="mappings[{{ $crmUser->id }}][clickup_email]" value="{{ $existingMap->clickup_email ?? '' }}">
                                        @else
                                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                <input type="text"
                                                       name="mappings[{{ $crmUser->id }}][clickup_user_id]"
                                                       value="{{ $existingMap->clickup_user_id ?? '' }}"
                                                       placeholder="ClickUp User ID (e.g., 8123456)"
                                                       class="crm-input text-xs font-mono">
                                                <input type="text"
                                                       name="mappings[{{ $crmUser->id }}][clickup_username]"
                                                       value="{{ $existingMap->clickup_username ?? '' }}"
                                                       placeholder="ClickUp Username (optional)"
                                                       class="crm-input text-xs">
                                                <input type="hidden" name="mappings[{{ $crmUser->id }}][clickup_email]" value="{{ $existingMap->clickup_email ?? '' }}">
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </form>
        @endif

        <!-- 6. ClickUp Task Sync History & Error Logs (Always visible to Admin so audit/history is preserved) -->
        <div class="crm-card overflow-hidden">
            <div class="p-6 pb-4 border-b crm-border flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-slate-500/12 text-slate-600 dark:text-slate-300 flex items-center justify-center">
                        <i data-lucide="history" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h3 class="font-display font-bold text-base">ClickUp Sync History & Diagnostics</h3>
                        <p class="text-xs" style="color: var(--text-muted);">Idempotent queued task creation log with manual retry & webhook status trace</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="crm-badge badge-slate">Total: {{ $clickUpSyncStats['total'] }}</span>
                    <span class="crm-badge badge-emerald">Synced: {{ $clickUpSyncStats['synced'] }}</span>
                    <span class="crm-badge badge-amber">Queued / Retrying: {{ $clickUpSyncStats['pending'] }}</span>
                    <span class="crm-badge badge-rose">Failed: {{ $clickUpSyncStats['failed'] }}</span>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>Event</th>
                            <th>Task & CRM Record</th>
                            <th>Sync Status</th>
                            <th>ClickUp Status</th>
                            <th>Attempts</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($clickUpSyncHistory as $sync)
                            <tr>
                                <td class="text-xs font-mono whitespace-nowrap" style="color: var(--text-muted);">
                                    {{ $sync->created_at->format('Y-m-d H:i') }}
                                </td>
                                <td class="whitespace-nowrap">
                                    <span class="crm-badge badge-blue font-mono text-[11px]">{{ $sync->event_type }}</span>
                                </td>
                                <td>
                                    <div class="font-semibold text-xs">{{ $sync->task_name }}</div>
                                    <div class="text-[11px] mt-0.5 flex items-center gap-2 flex-wrap" style="color: var(--text-muted);">
                                        <span>{{ $sync->entity_type }} #{{ $sync->entity_id }}</span>
                                        @if($sync->lead)
                                            <span>·</span>
                                            <a href="{{ route('leads.show', $sync->lead->id) }}" class="text-[#365CF5] hover:underline">
                                                {{ $sync->lead->business_name }}
                                            </a>
                                        @endif
                                    </div>
                                    @if($sync->last_error)
                                        <div class="text-[11px] text-rose-500 mt-1 max-w-md truncate" title="{{ $sync->last_error }}">
                                            {{ $sync->last_error }}
                                        </div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">
                                    @if($sync->sync_status === 'synced')
                                        <span class="crm-badge badge-emerald">Synced</span>
                                    @elseif($sync->sync_status === 'failed')
                                        <span class="crm-badge badge-rose">Failed</span>
                                    @else
                                        <span class="crm-badge badge-amber">{{ ucfirst($sync->sync_status) }}</span>
                                    @endif
                                </td>
                                <td class="text-xs whitespace-nowrap">
                                    @if($sync->clickup_status)
                                        <span class="crm-badge badge-purple">{{ ucwords($sync->clickup_status) }}</span>
                                    @else
                                        <span style="color: var(--text-muted);">—</span>
                                    @endif
                                </td>
                                <td class="text-xs font-mono">{{ $sync->attempts }}</td>
                                <td class="text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-2">
                                        @if($sync->clickup_task_url)
                                            <a href="{{ $sync->clickup_task_url }}" target="_blank" rel="noopener noreferrer" class="btn-secondary text-[11px] py-1 px-2.5">
                                                <i data-lucide="external-link" class="w-3.5 h-3.5"></i> Task
                                            </a>
                                        @endif
                                        @if($sync->sync_status !== 'synced')
                                            <form method="POST" action="{{ route('integrations.clickup.retry', $sync->id) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="btn-primary text-[11px] py-1 px-2.5">
                                                    <i data-lucide="rotate-cw" class="w-3.5 h-3.5"></i> Retry
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-8 text-xs" style="color: var(--text-muted);">
                                    No ClickUp tasks synced yet. Once connected and configured with a target List, CRM events will appear here automatically.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($clickUpErrorLogs->isNotEmpty())
                <div class="p-6 border-t crm-border space-y-3">
                    <h4 class="font-display font-bold text-sm flex items-center gap-2 text-rose-600 dark:text-rose-400">
                        <i data-lucide="alert-circle" class="w-4 h-4"></i> Recent ClickUp API Error & Retry Logs
                    </h4>
                    <div class="space-y-2">
                        @foreach($clickUpErrorLogs as $errLog)
                            <div class="p-3 rounded-xl crm-subtle border crm-border text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <span class="font-mono text-[11px]" style="color: var(--text-muted);">{{ $errLog->created_at->format('Y-m-d H:i:s') }}</span>
                                    <span class="crm-badge {{ $errLog->status === 'retry' ? 'badge-amber' : 'badge-rose' }} ml-1.5">{{ strtoupper($errLog->status) }}</span>
                                    <span class="font-semibold ml-1.5">{{ $errLog->event_name }}</span>
                                    <div class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 break-words">{{ $errLog->error_message }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif
</div>

@if(auth()->user()->isAdmin() && $clickUpConnection && $clickUpConnection->isConnected())
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const hierarchyUrl = @json(route('integrations.clickup.hierarchy'));
    const wsSelect = document.getElementById('cu_workspace_id');
    const wsName = document.getElementById('cu_workspace_name');
    const spSelect = document.getElementById('cu_space_id');
    const spName = document.getElementById('cu_space_name');
    const flSelect = document.getElementById('cu_folder_id');
    const flName = document.getElementById('cu_folder_name');
    const lsSelect = document.getElementById('cu_list_id');
    const lsName = document.getElementById('cu_list_name');
    const statusBox = document.getElementById('cu-hierarchy-status');
    const refreshBtn = document.getElementById('cu-refresh-hierarchy');

    let cachedFolderlessLists = [];

    function showStatus(msg) {
        if (!statusBox) return;
        statusBox.textContent = msg;
        statusBox.classList.remove('hidden');
    }

    function hideStatus() {
        if (!statusBox) return;
        statusBox.classList.add('hidden');
    }

    function syncHiddenName(selectEl, hiddenEl) {
        if (!selectEl || !hiddenEl) return;
        const opt = selectEl.options[selectEl.selectedIndex];
        hiddenEl.value = opt ? (opt.dataset.name || opt.textContent.trim()) : '';
    }

    function populateSelect(selectEl, items, placeholder, preserveValue = '') {
        selectEl.innerHTML = '';
        const firstOpt = document.createElement('option');
        firstOpt.value = '';
        firstOpt.dataset.name = '';
        firstOpt.textContent = placeholder;
        selectEl.appendChild(firstOpt);

        items.forEach(item => {
            const opt = document.createElement('option');
            opt.value = String(item.id);
            opt.dataset.name = item.name || String(item.id);
            opt.textContent = item.name || String(item.id);
            if (preserveValue && String(item.id) === String(preserveValue)) {
                opt.selected = true;
            }
            selectEl.appendChild(opt);
        });
    }

    async function fetchHierarchy(type, parentId = '') {
        const url = new URL(hierarchyUrl, window.location.origin);
        url.searchParams.set('type', type);
        if (parentId) url.searchParams.set('parent_id', parentId);

        const res = await fetch(url.toString(), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!res.ok) throw new Error('Failed to load ClickUp ' + type);
        return res.json();
    }

    if (wsSelect) {
        wsSelect.addEventListener('change', async () => {
            syncHiddenName(wsSelect, wsName);
            const wsId = wsSelect.value;
            populateSelect(spSelect, [], '-- Select Space --');
            populateSelect(flSelect, [], 'Folderless Lists (Direct in Space)');
            populateSelect(lsSelect, [], '-- Select Target List --');
            spName.value = '';
            flName.value = '';
            lsName.value = '';
            if (!wsId) return;

            try {
                showStatus('Loading Spaces from ClickUp...');
                const data = await fetchHierarchy('spaces', wsId);
                populateSelect(spSelect, data.items || [], '-- Select Space --');
                hideStatus();
            } catch (e) {
                showStatus('Unable to load Spaces: ' + e.message);
            }
        });
    }

    if (spSelect) {
        spSelect.addEventListener('change', async () => {
            syncHiddenName(spSelect, spName);
            const spId = spSelect.value;
            populateSelect(flSelect, [], 'Folderless Lists (Direct in Space)');
            populateSelect(lsSelect, [], '-- Select Target List --');
            flName.value = '';
            lsName.value = '';
            if (!spId) return;

            try {
                showStatus('Loading Folders & Lists from ClickUp...');
                const data = await fetchHierarchy('folders', spId);
                populateSelect(flSelect, data.folders || [], 'Folderless Lists (Direct in Space)');
                cachedFolderlessLists = data.folderless_lists || [];
                populateSelect(lsSelect, cachedFolderlessLists, '-- Select Target List --');
                hideStatus();
            } catch (e) {
                showStatus('Unable to load Folders/Lists: ' + e.message);
            }
        });
    }

    if (flSelect) {
        flSelect.addEventListener('change', async () => {
            syncHiddenName(flSelect, flName);
            const flId = flSelect.value;
            lsName.value = '';
            if (!flId) {
                populateSelect(lsSelect, cachedFolderlessLists, '-- Select Target List --');
                return;
            }

            try {
                showStatus('Loading Folder Lists from ClickUp...');
                const data = await fetchHierarchy('lists', flId);
                populateSelect(lsSelect, data.items || [], '-- Select Target List --');
                hideStatus();
            } catch (e) {
                showStatus('Unable to load Lists: ' + e.message);
            }
        });
    }

    if (lsSelect) {
        lsSelect.addEventListener('change', () => syncHiddenName(lsSelect, lsName));
    }

    if (refreshBtn) {
        refreshBtn.addEventListener('click', async () => {
            try {
                showStatus('Refreshing Workspaces from ClickUp...');
                const currentWs = wsSelect.value;
                const data = await fetchHierarchy('workspaces');
                populateSelect(wsSelect, data.items || [], '-- Select Workspace --', currentWs);
                syncHiddenName(wsSelect, wsName);
                hideStatus();
            } catch (e) {
                showStatus('Refresh failed: ' + e.message);
            }
        });
    }

    // Dynamic Status Mapping Rows
    const statusContainer = document.getElementById('cu-status-mappings-container');
    const addStatusBtn = document.getElementById('cu-add-status-row');
    const allowedStatuses = @json($cuAllowedStatuses);

    function bindRemoveButtons() {
        document.querySelectorAll('.cu-remove-status-row').forEach(btn => {
            btn.onclick = () => {
                const rows = statusContainer.querySelectorAll('.cu-status-row');
                if (rows.length > 1) {
                    btn.closest('.cu-status-row').remove();
                }
            };
        });
    }
    bindRemoveButtons();

    if (addStatusBtn && statusContainer) {
        addStatusBtn.addEventListener('click', () => {
            const row = document.createElement('div');
            row.className = 'cu-status-row grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center';
            const optionsHtml = Object.entries(allowedStatuses)
                .map(([k, v]) => `<option value="${k}">${v}</option>`)
                .join('');
            row.innerHTML = `
                <div class="sm:col-span-5">
                    <input type="text" name="status_map_cu[]" value="" placeholder="ClickUp status (e.g., proposal sent)" class="crm-input text-xs">
                </div>
                <div class="sm:col-span-1 text-center text-xs font-bold" style="color: var(--text-muted);">&rarr;</div>
                <div class="sm:col-span-5">
                    <select name="status_map_crm[]" class="crm-select text-xs">${optionsHtml}</select>
                </div>
                <div class="sm:col-span-1 flex justify-end">
                    <button type="button" class="cu-remove-status-row p-2 rounded-lg text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40" title="Remove mapping">&times;</button>
                </div>
            `;
            statusContainer.appendChild(row);
            bindRemoveButtons();
        });
    }

    // Sync hidden username/email when selecting ClickUp Workspace member
    document.querySelectorAll('.cu-member-select').forEach(sel => {
        sel.addEventListener('change', () => {
            const uid = sel.dataset.userId;
            const opt = sel.options[sel.selectedIndex];
            const unEl = document.getElementById('cu_map_username_' + uid);
            const emEl = document.getElementById('cu_map_email_' + uid);
            if (unEl) unEl.value = opt ? (opt.dataset.username || '') : '';
            if (emEl) emEl.value = opt ? (opt.dataset.email || '') : '';
        });
    });
});
</script>
@endpush
@endif
@endsection
