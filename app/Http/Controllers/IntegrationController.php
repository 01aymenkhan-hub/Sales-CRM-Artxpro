<?php

namespace App\Http\Controllers;

use App\Models\ClickUpConnection;
use App\Models\ClickUpTaskSync;
use App\Models\ClickUpUserMapping;
use App\Models\IntegrationLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditService;
use App\Services\ClickUpService;
use App\Services\GoogleCalendarService;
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
        protected ClickUpService $clickUpService
    ) {}

    public function index(): View
    {
        $user = Auth::user();
        $googleConnection = $user->isBooker() ? null : $user->calendarConnection;
        $googleConfigured = !$user->isBooker() && $this->googleService->isConfigured();
        $googleRedirectUri = $this->googleService->resolveRedirectUri(request());

        $settings = [];
        $zoomSummary = null;
        $clickUpConnection = null;
        $clickUpConfigured = false;
        $clickUpRedirectUri = $this->clickUpService->resolveRedirectUri(request());
        $clickUpWebhookEndpoint = $this->clickUpService->resolveWebhookEndpointUrl(request());
        $clickUpWorkspaces = [];
        $clickUpSpaces = [];
        $clickUpFolders = [];
        $clickUpLists = [];
        $clickUpMembers = [];
        $crmUsers = collect();
        $userMappings = collect();
        $clickUpSyncHistory = collect();
        $clickUpErrorLogs = collect();
        $clickUpSyncStats = ['total' => 0, 'synced' => 0, 'failed' => 0, 'pending' => 0];

        if ($user->isAdmin()) {
            $zoomSummary = $this->zoomService->getConnectionSummary();
            $settings = [
                'zoom_account_id' => SystemSetting::get('zoom_account_id', ''),
                'zoom_client_id' => SystemSetting::get('zoom_client_id', ''),
            ];

            $clickUpConfigured = $this->clickUpService->isConfigured();
            $clickUpConnection = ClickUpConnection::with('connectedByUser')->orderByDesc('id')->first();

            if ($clickUpConnection && $clickUpConnection->isConnected()) {
                try {
                    $clickUpWorkspaces = $this->clickUpService->getWorkspaces($clickUpConnection);
                    if (!empty($clickUpConnection->workspace_id)) {
                        $clickUpSpaces = $this->clickUpService->getSpaces($clickUpConnection->workspace_id, $clickUpConnection);
                        $clickUpMembers = $this->clickUpService->getWorkspaceMembers($clickUpConnection->workspace_id, $clickUpConnection);
                    }
                    if (!empty($clickUpConnection->space_id)) {
                        $clickUpFolders = $this->clickUpService->getFolders($clickUpConnection->space_id, $clickUpConnection);
                        $clickUpLists = !empty($clickUpConnection->folder_id)
                            ? $this->clickUpService->getListsInFolder($clickUpConnection->folder_id, $clickUpConnection)
                            : $this->clickUpService->getFolderlessLists($clickUpConnection->space_id, $clickUpConnection);
                    }
                } catch (\Throwable $e) {
                    // Fail-safe UI rendering even if ClickUp API is temporarily unreachable
                }
            }

            $crmUsers = User::with('role')->where('status', 'active')->orderBy('name')->get();
            $userMappings = ClickUpUserMapping::all()->keyBy('user_id');

            $clickUpSyncHistory = ClickUpTaskSync::with('lead')
                ->orderByDesc('created_at')
                ->limit(25)
                ->get();

            $clickUpErrorLogs = IntegrationLog::where('service', 'clickup')
                ->whereIn('status', ['failure', 'retry'])
                ->orderByDesc('created_at')
                ->limit(20)
                ->get();

            $clickUpSyncStats = [
                'total' => ClickUpTaskSync::count(),
                'synced' => ClickUpTaskSync::where('sync_status', 'synced')->count(),
                'failed' => ClickUpTaskSync::where('sync_status', 'failed')->count(),
                'pending' => ClickUpTaskSync::whereIn('sync_status', ['pending', 'retrying'])->count(),
            ];
        }

        return view('integrations.index', compact(
            'googleConnection',
            'googleConfigured',
            'googleRedirectUri',
            'zoomSummary',
            'settings',
            'clickUpConnection',
            'clickUpConfigured',
            'clickUpRedirectUri',
            'clickUpWebhookEndpoint',
            'clickUpWorkspaces',
            'clickUpSpaces',
            'clickUpFolders',
            'clickUpLists',
            'clickUpMembers',
            'crmUsers',
            'userMappings',
            'clickUpSyncHistory',
            'clickUpErrorLogs',
            'clickUpSyncStats'
        ));
    }

    public function connectGoogle(Request $request): RedirectResponse
    {
        if (Auth::user()->isBooker()) {
            abort(403, 'Bookers use the built-in CRM Calendar. Google Calendar connection is reserved for Closers and Sales Head.');
        }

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

        $authUrl = $this->googleService->getAuthUrl($state, $redirectUri);
        return redirect()->away($authUrl);
    }

    public function googleCallback(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ($user->isBooker()) {
            abort(403, 'Bookers use the built-in CRM Calendar.');
        }

        if ($request->filled('error')) {
            $errDesc = trim((string) $request->input('error_description', $request->input('error')));
            return redirect()->route('integrations.index')
                ->withErrors(['google' => 'Google authorization denied: ' . $errDesc]);
        }

        $expectedState = session()->pull('google_oauth_state');
        $incomingState = (string) $request->input('state', '');
        $cachedState = $incomingState !== '' ? Cache::pull('google_oauth_state:' . $incomingState) : null;

        $validSessionState = !empty($expectedState) && $incomingState !== '' && hash_equals($expectedState, $incomingState);
        $validCachedState = empty($expectedState)
            && is_array($cachedState)
            && (int) ($cachedState['user_id'] ?? 0) === (int) $user->id;

        if (!$validSessionState && !$validCachedState) {
            return redirect()->route('integrations.index')
                ->withErrors(['google' => 'Invalid Google OAuth state parameter (CSRF check failed). Please open the CRM via your ngrok HTTPS URL and try connecting again.']);
        }

        $code = (string) $request->input('code', '');
        if ($code === '') {
            return redirect()->route('integrations.index')->withErrors(['google' => 'Google authorization failed or was denied.']);
        }

        $redirectUri = is_array($cachedState) && !empty($cachedState['redirect_uri'])
            ? (string) $cachedState['redirect_uri']
            : $this->googleService->resolveRedirectUri($request);

        $success = $this->googleService->handleCallback($code, $user, $redirectUri);
        if ($success) {
            AuditService::log('google_calendar_connected', null, null, [
                'user' => $user->name,
                'role' => $user->role?->name,
            ], $user);
            return redirect()->route('integrations.index')->with('success', 'Google Calendar connected successfully!');
        }

        return redirect()->route('integrations.index')->withErrors(['google' => 'Failed to connect Google Calendar. Please check credentials or try again.']);
    }

    public function disconnectGoogle(): RedirectResponse
    {
        $user = Auth::user();
        if ($user->isBooker()) {
            abort(403, 'Bookers use the built-in CRM Calendar.');
        }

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
        if ($result['success']) {
            return redirect()->route('integrations.index')->with('success', $result['message']);
        }

        return redirect()->route('integrations.index')->withErrors(['zoom' => $result['message']]);
    }

    public function testZoom(): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $result = $this->zoomService->connectAndTest($user, true);
        AuditService::log('zoom_connection_tested', null, null, [
            'success' => (bool) ($result['success'] ?? false),
        ], $user);
        if ($result['success']) {
            return redirect()->route('integrations.index')->with('success', $result['message']);
        }

        return redirect()->route('integrations.index')->withErrors(['zoom' => $result['message']]);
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

        // Only save non-empty overrides so blank inputs never clobber .env credentials
        foreach (['zoom_account_id', 'zoom_client_id', 'zoom_client_secret'] as $key) {
            $val = trim((string) ($validated[$key] ?? ''));
            if ($val !== '') {
                SystemSetting::set($key, $val, 'integrations');
            }
        }

        SystemSetting::set('zoom_waiting_room', $request->boolean('zoom_waiting_room') ? '1' : '0', 'integrations');
        SystemSetting::set('zoom_mute_upon_entry', $request->boolean('zoom_mute_upon_entry') ? '1' : '0', 'integrations');
        SystemSetting::set('zoom_join_before_host', $request->boolean('zoom_join_before_host') ? '1' : '0', 'integrations');

        AuditService::log('integration_settings_updated', null, null, [
            'waiting_room' => $request->boolean('zoom_waiting_room'),
            'mute_upon_entry' => $request->boolean('zoom_mute_upon_entry'),
            'join_before_host' => $request->boolean('zoom_join_before_host'),
        ], $user);

        return back()->with('success', 'Zoom meeting options and settings saved.');
    }
}
