<?php

namespace App\Http\Controllers;

use App\Models\AdLeadSource;
use App\Models\IntegrationLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserCalendarConnection;
use App\Models\WhatsAppAccount;
use App\Services\AuditService;
use App\Services\GoogleCalendarService;
use App\Services\SlackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

class IntegrationController extends Controller
{
    public function __construct(
        protected GoogleCalendarService $googleService,
        protected SlackService $slackService
    ) {}

    public function index(): View
    {
        $user = Auth::user();

        // Unified Google Calendar & Google Meet OAuth is individual per user (Sales Head & Sales Persons)
        $googleConnection = $user->calendarConnection;
        $googleConfigured = $this->googleService->isConfigured();
        $googleRedirectUri = $this->googleService->resolveRedirectUri(request());

        $googleScopeStatus = [
            [
                'key' => 'calendar',
                'label' => 'Google Calendar Events',
                'scope' => UserCalendarConnection::SCOPE_CALENDAR_EVENTS,
                'purpose' => 'Create, update, cancel events & generate Meet links (events.list / events.insert)',
                'granted' => (bool) $googleConnection?->hasScope(UserCalendarConnection::SCOPE_CALENDAR_EVENTS),
                'verified' => (bool) $googleConnection?->hasCalendarVerified(),
            ],
            [
                'key' => 'meet_created',
                'label' => 'Google Meet Spaces (Created)',
                'scope' => UserCalendarConnection::SCOPE_MEET_SPACE_CREATED,
                'purpose' => 'Manage Meet spaces created by this account',
                'granted' => (bool) $googleConnection?->hasScope(UserCalendarConnection::SCOPE_MEET_SPACE_CREATED),
                'verified' => (bool) $googleConnection?->hasMeetVerified(),
            ],
            [
                'key' => 'meet_readonly',
                'label' => 'Google Meet Space & Participant Read',
                'scope' => UserCalendarConnection::SCOPE_MEET_SPACE_READONLY,
                'purpose' => 'Read verified session timing & participant join/leave logs (conferenceRecords.list)',
                'granted' => (bool) $googleConnection?->hasScope(UserCalendarConnection::SCOPE_MEET_SPACE_READONLY),
                'verified' => (bool) $googleConnection?->hasMeetVerified(),
            ],
        ];

        $slackConfig = [];
        $adSources = collect();
        $recentLogs = collect();
        $teamGoogleConnections = collect();
        $whatsAppAccount = WhatsAppAccount::where('user_id', $user->id)->first();
        $googleMapsApiKey = '';

        if ($user->isAdmin()) {
            $slackConfig = [
                'enabled' => (string) SystemSetting::get('slack_enabled', '0') === '1',
                'configured' => $this->slackService->isConfigured(),
                'channel_name' => $this->slackService->getChannelName(),
                'channel_id' => $this->slackService->getChannelId(),
                'has_webhook' => $this->slackService->getWebhookUrl() !== '',
                'has_bot_token' => $this->slackService->getBotToken() !== '',
                'event_meeting_scheduled' => (string) SystemSetting::get('slack_event_meeting_scheduled', '1') === '1',
                'event_meeting_reminder' => (string) SystemSetting::get('slack_event_meeting_reminder', '1') === '1',
                'event_deal_updates' => (string) SystemSetting::get('slack_event_deal_updates', '1') === '1',
                'event_ad_leads' => (string) SystemSetting::get('slack_event_ad_leads', '1') === '1',
                'event_daily_reports' => (string) SystemSetting::get('slack_event_daily_reports', '1') === '1',
            ];

            $teamGoogleConnections = User::with(['role', 'calendarConnection'])
                ->where('status', 'active')
                ->orderBy('name')
                ->get();

            $googleMapsConfigured = trim((string) (SystemSetting::get('google_maps_api_key') ?: config('services.google_maps.api_key', ''))) !== '';
            $adSources = AdLeadSource::orderBy('id')->get();
            $recentLogs = IntegrationLog::orderByDesc('created_at')->limit(20)->get();
        } else {
            $googleMapsConfigured = false;
        }

        return view('integrations.index', compact(
            'googleConnection',
            'googleConfigured',
            'googleRedirectUri',
            'googleScopeStatus',
            'teamGoogleConnections',
            'slackConfig',
            'adSources',
            'recentLogs',
            'whatsAppAccount',
            'googleMapsConfigured'
        ));
    }

    public function connectGoogle(Request $request): RedirectResponse
    {
        return $this->beginGoogleOAuth($request, false);
    }

    public function reconnectGoogle(Request $request): RedirectResponse
    {
        return $this->beginGoogleOAuth($request, true);
    }

    protected function beginGoogleOAuth(Request $request, bool $isReconnect): RedirectResponse
    {
        if (!$this->googleService->isConfigured()) {
            return redirect()->route('integrations.index')
                ->withErrors(['google' => 'Google Client ID and Client Secret must be configured in your environment before connecting.']);
        }

        $user = Auth::user();
        $state = Str::random(40);
        $redirectUri = $this->googleService->resolveRedirectUri($request);
        $loginHint = $isReconnect ? ($user->calendarConnection?->google_email ?: $user->email) : null;

        session(['google_oauth_state' => $state]);
        Cache::put('google_oauth_state:' . $state, [
            'user_id' => $user->id,
            'redirect_uri' => $redirectUri,
            'reconnect' => $isReconnect,
        ], now()->addMinutes(10));

        return redirect()->away($this->googleService->getAuthUrl($state, $redirectUri, $loginHint));
    }

    public function googleCallback(Request $request): RedirectResponse
    {
        $user = Auth::user();

        if ($request->filled('error')) {
            return redirect()->route('integrations.index')
                ->withErrors(['google' => 'Google authorization denied: ' . $request->input('error_description', $request->input('error'))]);
        }

        $expectedState = session()->pull('google_oauth_state');
        $incomingState = (string) $request->input('state', '');
        $cachedState = $incomingState !== '' ? Cache::pull('google_oauth_state:' . $incomingState) : null;

        $validSessionState = !empty($expectedState) && $incomingState !== '' && hash_equals($expectedState, $incomingState);
        $validCachedState = empty($expectedState) && is_array($cachedState) && (int) ($cachedState['user_id'] ?? 0) === (int) $user->id;

        if (!$validSessionState && !$validCachedState) {
            return redirect()->route('integrations.index')->withErrors(['google' => 'Invalid Google OAuth state (CSRF verification failed).']);
        }

        $code = (string) $request->input('code', '');
        if ($code === '') {
            return redirect()->route('integrations.index')->withErrors(['google' => 'Google authorization code missing.']);
        }

        $redirectUri = is_array($cachedState) && !empty($cachedState['redirect_uri'])
            ? (string) $cachedState['redirect_uri']
            : $this->googleService->resolveRedirectUri($request);

        if ($this->googleService->handleCallback($code, $user, $redirectUri)) {
            $conn = $user->calendarConnection()->first();
            $testResult = $conn ? $this->googleService->testConnection($conn) : null;
            $conn?->refresh();

            AuditService::log('google_account_connected', null, null, [
                'user' => $user->name,
                'calendar_ok' => (bool) ($testResult['calendar_ok'] ?? false),
                'meet_ok' => (bool) ($testResult['meet_ok'] ?? false),
                'reauth_required' => (bool) ($testResult['reauth_required'] ?? false),
            ], $user);

            if ($testResult && $testResult['ok']) {
                return redirect()->route('integrations.index')->with('success', $testResult['message']);
            }

            if ($testResult && $testResult['calendar_ok'] && !$testResult['meet_ok']) {
                return redirect()->route('integrations.index')->withErrors(['google' => $testResult['message']]);
            }

            if ($conn && $conn->needsReauthorization()) {
                return redirect()->route('integrations.index')
                    ->withErrors(['google' => $testResult['message'] ?? 'Google account connected, but additional permissions are required. Click Reconnect Account.']);
            }

            return redirect()->route('integrations.index')
                ->withErrors(['google' => $testResult['message'] ?? 'Google account connected, but live API verification reported an error.']);
        }

        return redirect()->route('integrations.index')->withErrors(['google' => 'Failed to connect Google Account. Check OAuth credentials and redirect URI.']);
    }

    public function testGoogle(): RedirectResponse
    {
        $user = Auth::user();
        $conn = $user->calendarConnection;

        if (!$conn) {
            return redirect()->route('integrations.index')
                ->withErrors(['google' => 'Connect your Google Account first before testing the connection.']);
        }

        $result = $this->googleService->testConnection($conn);

        AuditService::log('google_connection_tested', null, null, [
            'user' => $user->name,
            'ok' => $result['ok'],
            'calendar_ok' => $result['calendar_ok'],
            'meet_ok' => $result['meet_ok'],
        ], $user);

        if (!$result['ok']) {
            return redirect()->route('integrations.index')->withErrors(['google' => $result['message']]);
        }

        return redirect()->route('integrations.index')->with('success', $result['message']);
    }

    public function disconnectGoogle(): RedirectResponse
    {
        $user = Auth::user();
        $conn = $user->calendarConnection;
        if ($conn) {
            $this->googleService->revokeAndDisconnect($conn);
            AuditService::log('google_account_disconnected', null, null, ['user' => $user->name], $user);
        }

        return redirect()->route('integrations.index')->with('success', 'Google Calendar & Google Meet disconnected and tokens revoked.');
    }

    /**
     * Save Single Shared Slack Channel settings (Sales Head + Sales Persons).
     */
    public function updateSlack(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'slack_webhook_url' => ['nullable', 'url', 'max:500'],
            'slack_bot_token' => ['nullable', 'string', 'max:255'],
            'slack_channel_id' => ['nullable', 'string', 'max:80'],
            'slack_channel_name' => ['nullable', 'string', 'max:80'],
        ]);

        foreach (['slack_webhook_url', 'slack_bot_token', 'slack_channel_id', 'slack_channel_name'] as $key) {
            $val = trim((string) ($validated[$key] ?? ''));
            if ($val !== '') {
                SystemSetting::set($key, $val, 'slack');
            }
        }

        $enabled = $request->boolean('slack_enabled');
        SystemSetting::set('slack_enabled', $enabled ? '1' : '0', 'slack');

        if ($request->boolean('update_events')) {
            foreach (['meeting_scheduled', 'meeting_reminder', 'deal_updates', 'ad_leads', 'daily_reports'] as $evt) {
                SystemSetting::set('slack_event_' . $evt, $request->boolean('slack_event_' . $evt) ? '1' : '0', 'slack');
            }
        }

        AuditService::log('slack_settings_updated', null, null, [
            'enabled' => $enabled,
            'channel' => $this->slackService->getChannelName(),
        ], $user);

        return back()->with('success', $enabled ? 'Slack Team Channel connected.' : 'Slack Team Channel disconnected.');
    }

    public function testSlack(): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $result = $this->slackService->sendNow(
            'test_alert',
            'SalesCRM ArtxPro Slack connection test successful!',
            [
                ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => '✅ SalesCRM ArtxPro — Slack Connected']],
                ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "Test alert sent by *{$user->name}*. This shared channel will receive Google Meet & Physical Meeting alerts, Reminders, Deal Closures, Paid Ad Leads, and Daily Report alerts."]],
            ]
        );

        return $result['ok']
            ? back()->with('success', $result['message'])
            : back()->withErrors(['slack' => $result['message']]);
    }

    public function updateGoogleMaps(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'google_maps_api_key' => ['nullable', 'string', 'max:255'],
        ]);

        SystemSetting::set('google_maps_api_key', trim((string) ($validated['google_maps_api_key'] ?? '')), 'integrations');
        AuditService::log('google_maps_settings_updated', null, null, ['configured' => !empty($validated['google_maps_api_key'])], $user);

        return back()->with('success', 'Google Maps Places API key updated.');
    }

    public function updateAdSource(Request $request, AdLeadSource $adLeadSource): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'auto_distribute_mode' => ['required', 'in:manual,equal_round_robin'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'verify_token' => ['nullable', 'string', 'max:120'],
            'access_token' => ['nullable', 'string', 'max:500'],
        ]);

        $updates = [
            'is_active' => $request->boolean('is_active'),
            'auto_distribute_mode' => $validated['auto_distribute_mode'],
        ];
        if (!empty($validated['webhook_secret'])) {
            $updates['webhook_secret'] = trim($validated['webhook_secret']);
        }
        if (!empty($validated['verify_token'])) {
            $updates['verify_token'] = trim($validated['verify_token']);
        }
        if (!empty($validated['access_token'])) {
            $updates['access_token'] = trim($validated['access_token']);
        }

        $adLeadSource->update($updates);
        AuditService::log('ad_lead_source_updated', $adLeadSource, null, ['provider' => $adLeadSource->provider, 'mode' => $adLeadSource->auto_distribute_mode], $user);

        return back()->with('success', "{$adLeadSource->display_name} settings updated.");
    }
}
