<?php

namespace App\Http\Controllers;

use App\Models\AdLeadSource;
use App\Models\IntegrationLog;
use App\Models\SystemSetting;
use App\Models\WhatsAppAccount;
use App\Services\AuditService;
use App\Services\GoogleCalendarService;
use App\Services\SlackService;
use App\Services\ZoomService;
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
        protected ZoomService $zoomService,
        protected SlackService $slackService
    ) {}

    public function index(): View
    {
        $user = Auth::user();

        // Google Calendar is unlocked for BOTH Sales Head and Sales Person!
        $googleConnection = $user->calendarConnection;
        $googleConfigured = $this->googleService->isConfigured();
        $googleRedirectUri = $this->googleService->resolveRedirectUri(request());

        $settings = [];
        $zoomSummary = null;
        $slackConfig = [];
        $adSources = collect();
        $recentLogs = collect();
        $whatsAppAccount = WhatsAppAccount::where('user_id', $user->id)->first();
        $googleMapsApiKey = '';

        if ($user->isAdmin()) {
            $zoomSummary = $this->zoomService->getConnectionSummary();
            $settings = [
                'zoom_account_id' => SystemSetting::get('zoom_account_id', ''),
                'zoom_client_id' => SystemSetting::get('zoom_client_id', ''),
                'zoom_waiting_room' => SystemSetting::get('zoom_waiting_room', '1'),
                'zoom_mute_upon_entry' => SystemSetting::get('zoom_mute_upon_entry', '1'),
                'zoom_join_before_host' => SystemSetting::get('zoom_join_before_host', '0'),
            ];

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

            $googleMapsApiKey = (string) (SystemSetting::get('google_maps_api_key') ?: config('services.google_maps.api_key', ''));
            $adSources = AdLeadSource::orderBy('id')->get();
            $recentLogs = IntegrationLog::orderByDesc('created_at')->limit(20)->get();
        }

        return view('integrations.index', compact(
            'googleConnection',
            'googleConfigured',
            'googleRedirectUri',
            'zoomSummary',
            'settings',
            'slackConfig',
            'adSources',
            'recentLogs',
            'whatsAppAccount',
            'googleMapsApiKey'
        ));
    }

    public function connectGoogle(Request $request): RedirectResponse
    {
        if (!$this->googleService->isConfigured()) {
            return redirect()->route('integrations.index')
                ->withErrors(['google' => 'Google Client ID and Client Secret must be configured in your .env file before connecting.']);
        }

        $user = Auth::user();
        $state = Str::random(40);
        $redirectUri = $this->googleService->resolveRedirectUri($request);

        session(['google_oauth_state' => $state]);
        Cache::put('google_oauth_state:' . $state, [
            'user_id' => $user->id,
            'redirect_uri' => $redirectUri,
        ], now()->addMinutes(10));

        return redirect()->away($this->googleService->getAuthUrl($state, $redirectUri));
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
            AuditService::log('google_calendar_connected', null, null, ['user' => $user->name], $user);
            return redirect()->route('integrations.index')->with('success', 'Google Calendar connected successfully!');
        }

        return redirect()->route('integrations.index')->withErrors(['google' => 'Failed to connect Google Calendar.']);
    }

    public function disconnectGoogle(): RedirectResponse
    {
        $user = Auth::user();
        $conn = $user->calendarConnection;
        if ($conn) {
            $conn->delete();
            AuditService::log('google_calendar_disconnected', null, null, null, $user);
        }

        return redirect()->route('integrations.index')->with('success', 'Google Calendar disconnected.');
    }

    public function connectZoom(): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $result = $this->zoomService->connectAndTest($user, false);
        return $result['success']
            ? redirect()->route('integrations.index')->with('success', $result['message'])
            : redirect()->route('integrations.index')->withErrors(['zoom' => $result['message']]);
    }

    public function testZoom(): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $result = $this->zoomService->connectAndTest($user, true);
        return $result['success']
            ? redirect()->route('integrations.index')->with('success', $result['message'])
            : redirect()->route('integrations.index')->withErrors(['zoom' => $result['message']]);
    }

    public function disconnectZoom(): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $this->zoomService->disconnect($user);
        return redirect()->route('integrations.index')->with('success', 'Zoom integration disconnected.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'zoom_account_id' => ['nullable', 'string', 'max:150'],
            'zoom_client_id' => ['nullable', 'string', 'max:150'],
            'zoom_client_secret' => ['nullable', 'string', 'max:255'],
        ]);

        foreach (['zoom_account_id', 'zoom_client_id', 'zoom_client_secret'] as $key) {
            $val = trim((string) ($validated[$key] ?? ''));
            if ($val !== '') {
                SystemSetting::set($key, $val, 'integrations');
            }
        }

        SystemSetting::set('zoom_waiting_room', $request->boolean('zoom_waiting_room') ? '1' : '0', 'integrations');
        SystemSetting::set('zoom_mute_upon_entry', $request->boolean('zoom_mute_upon_entry') ? '1' : '0', 'integrations');
        SystemSetting::set('zoom_join_before_host', $request->boolean('zoom_join_before_host') ? '1' : '0', 'integrations');

        AuditService::log('zoom_settings_updated', null, null, [], $user);

        return back()->with('success', 'Zoom settings saved.');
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

        SystemSetting::set('slack_enabled', $request->boolean('slack_enabled') ? '1' : '0', 'slack');
        foreach (['meeting_scheduled', 'meeting_reminder', 'deal_updates', 'ad_leads', 'daily_reports'] as $evt) {
            SystemSetting::set('slack_event_' . $evt, $request->boolean('slack_event_' . $evt) ? '1' : '0', 'slack');
        }

        AuditService::log('slack_settings_updated', null, null, [
            'enabled' => $request->boolean('slack_enabled'),
            'channel' => $this->slackService->getChannelName(),
        ], $user);

        return back()->with('success', 'Slack team channel integration settings saved.');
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
                ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "Test alert sent by *{$user->name}*. This shared channel will receive Meeting Scheduled, Reminders, Deal Closures, Paid Ad Leads, and Daily Report alerts."]],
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
