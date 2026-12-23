<?php

namespace App\Http\Controllers\Api\V1;

use App\Jobs\SyncClickUpTaskJob;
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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class IntegrationController extends ApiController
{
    public function __construct(
        protected GoogleCalendarService $googleService,
        protected ZoomService $zoomService,
        protected ClickUpService $clickUpService
    ) {}

    /**
     * Integrations hub status across Google Calendar (user-level), Zoom, and ClickUp (Admin).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $googleConnection = $user->isBooker() ? null : $user->calendarConnection;

        $payload = [
            'google' => [
                'allowed' => !$user->isBooker(),
                'configured' => !$user->isBooker() && $this->googleService->isConfigured(),
                'connected' => (bool) $googleConnection,
                'redirect_uri' => $this->googleService->resolveRedirectUri($request),
                'connection' => $googleConnection ? [
                    'provider' => $googleConnection->provider,
                    'calendar_id' => $googleConnection->calendar_id,
                    'sync_enabled' => (bool) $googleConnection->sync_enabled,
                    'last_synced_at' => $googleConnection->last_synced_at?->toIso8601String(),
                ] : null,
            ],
        ];

        if ($user->isAdmin()) {
            $clickUpConnection = ClickUpConnection::with('connectedByUser:id,name,email')->orderByDesc('id')->first();
            $clickUpWorkspaces = [];
            $clickUpSpaces = [];
            $clickUpFolders = [];
            $clickUpLists = [];
            $clickUpMembers = [];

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
                    // Fail-safe status serialization
                }
            }

            $payload['zoom'] = [
                'summary' => $this->zoomService->getConnectionSummary(),
                'settings' => [
                    'zoom_account_id' => SystemSetting::get('zoom_account_id', ''),
                    'zoom_client_id' => SystemSetting::get('zoom_client_id', ''),
                    'zoom_waiting_room' => SystemSetting::get('zoom_waiting_room', '1') === '1',
                    'zoom_mute_upon_entry' => SystemSetting::get('zoom_mute_upon_entry', '1') === '1',
                    'zoom_join_before_host' => SystemSetting::get('zoom_join_before_host', '0') === '1',
                ],
            ];

            $payload['clickup'] = [
                'configured' => $this->clickUpService->isConfigured(),
                'connected' => (bool) ($clickUpConnection && $clickUpConnection->isConnected()),
                'redirect_uri' => $this->clickUpService->resolveRedirectUri($request),
                'webhook_endpoint' => $this->clickUpService->resolveWebhookEndpointUrl($request),
                'connection' => $clickUpConnection,
                'supported_events' => ClickUpConnection::SUPPORTED_EVENTS,
                'allowed_webhook_statuses' => ClickUpConnection::ALLOWED_WEBHOOK_CRM_STATUSES,
                'workspaces' => $clickUpWorkspaces,
                'spaces' => $clickUpSpaces,
                'folders' => $clickUpFolders,
                'lists' => $clickUpLists,
                'members' => $clickUpMembers,
                'crm_users' => User::with('role')->where('status', 'active')->orderBy('name')->get()->map(fn(User $u) => $this->serializeUser($u))->values(),
                'user_mappings' => ClickUpUserMapping::all()->keyBy('user_id'),
                'sync_stats' => [
                    'total' => ClickUpTaskSync::count(),
                    'synced' => ClickUpTaskSync::where('sync_status', 'synced')->count(),
                    'failed' => ClickUpTaskSync::where('sync_status', 'failed')->count(),
                    'pending' => ClickUpTaskSync::whereIn('sync_status', ['pending', 'retrying'])->count(),
                ],
                'recent_syncs' => ClickUpTaskSync::with('lead:id,business_name,status')->orderByDesc('created_at')->limit(25)->get(),
                'error_logs' => IntegrationLog::where('service', 'clickup')->whereIn('status', ['failure', 'retry'])->orderByDesc('created_at')->limit(20)->get(),
            ];
        }

        return $this->ok($payload);
    }

    /**
     * Step 1 Google OAuth for Closer/Admin: returns OAuth URL + state token.
     */
    public function connectGoogle(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if ($user->isBooker()) {
            return $this->fail('Bookers use the built-in CRM Calendar. Google Calendar connection is reserved for Closers and Sales Head.', 403);
        }

        if (!$this->googleService->isConfigured()) {
            return $this->fail('Google Client ID and Client Secret must be configured in your .env file before connecting.', 422);
        }

        $state = Str::random(40);
        $redirectUri = $request->input('redirect_uri') ?: $this->googleService->resolveRedirectUri($request);

        Cache::put('google_oauth_state:' . $state, [
            'user_id' => $user->id,
            'redirect_uri' => $redirectUri,
        ], now()->addMinutes(10));

        return $this->ok([
            'auth_url' => $this->googleService->getAuthUrl($state, $redirectUri),
            'state' => $state,
            'redirect_uri' => $redirectUri,
        ]);
    }

    /**
     * Step 2 Google OAuth callback handler for API clients (`code` + `state`).
     */
    public function googleCallback(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if ($user->isBooker()) {
            return $this->fail('Bookers use the built-in CRM Calendar.', 403);
        }

        $validated = $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        $cachedState = Cache::pull('google_oauth_state:' . $validated['state']);
        if (!is_array($cachedState) || (int) ($cachedState['user_id'] ?? 0) !== (int) $user->id) {
            return $this->fail('Invalid or expired Google OAuth state token.', 422);
        }

        $redirectUri = (string) ($cachedState['redirect_uri'] ?? $this->googleService->resolveRedirectUri($request));
        $success = $this->googleService->handleCallback($validated['code'], $user, $redirectUri);

        if ($success) {
            AuditService::log('google_calendar_connected', null, null, [
                'user' => $user->name,
                'role' => $user->role?->name,
            ], $user);

            return $this->ok(null, 'Google Calendar connected successfully.');
        }

        return $this->fail('Failed to connect Google Calendar. Please check credentials or try again.', 422);
    }

    public function disconnectGoogle(): JsonResponse
    {
        $user = $this->currentUser();
        if ($user->isBooker()) {
            return $this->fail('Bookers use the built-in CRM Calendar.', 403);
        }

        $conn = $user->calendarConnection;
        if ($conn) {
            $conn->delete();
            AuditService::log('google_calendar_disconnected', null, null, null, $user);
        }

        return $this->ok(null, 'Google Calendar disconnected.');
    }

    public function connectZoom(): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $result = $this->zoomService->connectAndTest($user, false);
        if (!empty($result['success'])) {
            return $this->ok($result, $result['message']);
        }

        return $this->fail($result['message'] ?? 'Failed to connect Zoom.', 422);
    }

    public function testZoom(): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $result = $this->zoomService->connectAndTest($user, true);
        AuditService::log('zoom_connection_tested', null, null, [
            'success' => (bool) ($result['success'] ?? false),
        ], $user);

        if (!empty($result['success'])) {
            return $this->ok($result, $result['message']);
        }

        return $this->fail($result['message'] ?? 'Zoom test failed.', 422);
    }

    public function disconnectZoom(): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $this->zoomService->disconnect($user);

        return $this->ok(null, 'Zoom integration disconnected.');
    }

    public function updateZoomSettings(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $validated = $request->validate([
            'zoom_account_id' => ['nullable', 'string', 'max:150'],
            'zoom_client_id' => ['nullable', 'string', 'max:150'],
            'zoom_client_secret' => ['nullable', 'string', 'max:255'],
            'zoom_waiting_room' => ['nullable', 'boolean'],
            'zoom_mute_upon_entry' => ['nullable', 'boolean'],
            'zoom_join_before_host' => ['nullable', 'boolean'],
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

        AuditService::log('integration_settings_updated', null, null, [
            'waiting_room' => $request->boolean('zoom_waiting_room'),
            'mute_upon_entry' => $request->boolean('zoom_mute_upon_entry'),
            'join_before_host' => $request->boolean('zoom_join_before_host'),
        ], $user);

        return $this->ok(null, 'Zoom meeting options and settings saved.');
    }

    public function connectClickUp(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Only Admin / Sales Head can connect ClickUp.', 403);
        }

        if (!$this->clickUpService->isConfigured()) {
            return $this->fail('ClickUp Client ID and Client Secret must be configured in your .env file before connecting.', 422);
        }

        $state = Str::random(40);
        $redirectUri = $request->input('redirect_uri') ?: $this->clickUpService->resolveRedirectUri($request);

        Cache::put('clickup_oauth_state:' . $state, [
            'admin_id' => $user->id,
            'redirect_uri' => $redirectUri,
        ], now()->addMinutes(10));

        return $this->ok([
            'auth_url' => $this->clickUpService->buildAuthorizationUrl($state, $redirectUri),
            'state' => $state,
            'redirect_uri' => $redirectUri,
        ]);
    }

    public function clickUpCallback(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $validated = $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        $cachedState = Cache::pull('clickup_oauth_state:' . $validated['state']);
        if (!is_array($cachedState) || (int) ($cachedState['admin_id'] ?? 0) !== (int) $user->id) {
            return $this->fail('Invalid or expired ClickUp OAuth state token.', 422);
        }

        try {
            $connection = $this->clickUpService->handleOAuthCallback($validated['code'], $user, $request);

            return $this->ok([
                'connection' => $connection,
            ], 'ClickUp connected successfully as ' . ($connection->clickup_username ?: 'Authorized Workspace') . '.');
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }

    public function disconnectClickUp(): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $connection = ClickUpConnection::current();
        if ($connection) {
            $this->clickUpService->disconnect($connection, $user);
        }

        return $this->ok(null, 'ClickUp integration disconnected and tokens cleared.');
    }

    public function testClickUp(): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $result = $this->clickUpService->testConnection();
        AuditService::log('clickup_connection_tested', null, null, [
            'success' => (bool) ($result['success'] ?? false),
        ], $user);

        if (!empty($result['success'])) {
            return $this->ok($result, $result['message']);
        }

        return $this->fail($result['message'] ?? 'ClickUp connection test failed.', 422);
    }

    public function fetchClickUpHierarchy(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $type = $request->input('type');
        $parentId = (string) $request->input('parent_id', '');

        try {
            return match ($type) {
                'workspaces' => $this->ok(['items' => $this->clickUpService->getWorkspaces()]),
                'spaces' => $this->ok([
                    'items' => $this->clickUpService->getSpaces($parentId),
                    'members' => $this->clickUpService->getWorkspaceMembers($parentId),
                ]),
                'folders' => $this->ok([
                    'folders' => $this->clickUpService->getFolders($parentId),
                    'folderless_lists' => $this->clickUpService->getFolderlessLists($parentId),
                ]),
                'lists' => $this->ok(['items' => $this->clickUpService->getListsInFolder($parentId)]),
                'list_details' => $this->ok(['list' => $this->clickUpService->getListDetails($parentId)]),
                default => $this->fail('Invalid hierarchy type.', 422),
            };
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage(), 500);
        }
    }

    public function saveClickUpConfiguration(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $connection = ClickUpConnection::current();
        if (!$connection || !$connection->isConnected()) {
            return $this->fail('Connect ClickUp via OAuth before saving configuration.', 422);
        }

        $validated = $request->validate([
            'workspace_id' => ['required', 'string', 'max:80'],
            'workspace_name' => ['nullable', 'string', 'max:255'],
            'space_id' => ['required', 'string', 'max:80'],
            'space_name' => ['nullable', 'string', 'max:255'],
            'folder_id' => ['nullable', 'string', 'max:80'],
            'folder_name' => ['nullable', 'string', 'max:255'],
            'list_id' => ['required', 'string', 'max:80'],
            'list_name' => ['nullable', 'string', 'max:255'],
            'include_contact_name' => ['nullable', 'boolean'],
            'events' => ['nullable', 'array'],
            'status_map_cu' => ['nullable', 'array'],
            'status_map_crm' => ['nullable', 'array'],
            'register_webhook' => ['nullable', 'boolean'],
        ]);

        $eventSettings = [];
        $submittedEvents = $request->input('events', []);
        foreach (ClickUpConnection::SUPPORTED_EVENTS as $eventKey => $meta) {
            $ev = $submittedEvents[$eventKey] ?? [];
            $priority = (int) ($ev['priority'] ?? $meta['default_priority']);
            $eventSettings[$eventKey] = [
                'enabled' => !empty($ev['enabled']),
                'priority' => ($priority >= 1 && $priority <= 4) ? $priority : $meta['default_priority'],
            ];
        }

        $statusMappings = [];
        $cuKeys = $request->input('status_map_cu', []);
        $crmVals = $request->input('status_map_crm', []);
        foreach ($cuKeys as $idx => $cuStatus) {
            $cuClean = strtolower(trim((string) $cuStatus));
            $crmClean = trim((string) ($crmVals[$idx] ?? ''));
            if ($cuClean !== '' && array_key_exists($crmClean, ClickUpConnection::ALLOWED_WEBHOOK_CRM_STATUSES)) {
                $statusMappings[$cuClean] = $crmClean;
            }
        }

        $previousWorkspaceId = $connection->workspace_id;
        $previousListId = $connection->list_id;

        $connection->update([
            'workspace_id' => $validated['workspace_id'],
            'workspace_name' => $validated['workspace_name'] ?? $connection->workspace_name,
            'space_id' => $validated['space_id'],
            'space_name' => $validated['space_name'] ?? $connection->space_name,
            'folder_id' => $validated['folder_id'] ?: null,
            'folder_name' => $validated['folder_id'] ? ($validated['folder_name'] ?? null) : null,
            'list_id' => $validated['list_id'],
            'list_name' => $validated['list_name'] ?? $connection->list_name,
            'include_contact_name' => $request->boolean('include_contact_name'),
            'event_settings' => $eventSettings,
            'status_mappings' => !empty($statusMappings) ? $statusMappings : ClickUpConnection::DEFAULT_STATUS_MAPPINGS,
        ]);

        AuditService::log('clickup_configuration_updated', $connection, null, [
            'workspace' => $connection->workspace_name ?: $connection->workspace_id,
            'space' => $connection->space_name ?: $connection->space_id,
            'list' => $connection->list_name ?: $connection->list_id,
            'events_enabled' => collect($eventSettings)->filter(fn($e) => $e['enabled'])->keys()->values()->toArray(),
        ], $user);

        $msg = 'ClickUp workspace hierarchy, event triggers, and status mappings saved.';
        $webhookEndpoint = $this->clickUpService->resolveWebhookEndpointUrl($request);
        $hierarchyChanged = ($previousWorkspaceId !== $connection->workspace_id)
            || ($previousListId !== $connection->list_id)
            || ($connection->webhook_endpoint !== $webhookEndpoint);

        $shouldAutoRegister = $request->boolean('register_webhook')
            || ($this->clickUpService->isPublicHttpsUrl($webhookEndpoint) && (!$connection->hasRegisteredWebhook() || $hierarchyChanged));

        $webhookResult = null;
        if ($shouldAutoRegister) {
            $webhookResult = $this->clickUpService->registerWebhook($connection, $webhookEndpoint, $user);
        }

        return $this->ok([
            'connection' => $connection->fresh(),
            'webhook_result' => $webhookResult,
        ], $msg);
    }

    public function registerClickUpWebhook(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $connection = ClickUpConnection::current();
        if (!$connection || !$connection->isConnected()) {
            return $this->fail('Connect ClickUp via OAuth before registering a webhook.', 422);
        }

        $endpoint = $this->clickUpService->resolveWebhookEndpointUrl($request);
        $result = $this->clickUpService->registerWebhook($connection, $endpoint, $user);

        if (!empty($result['success'])) {
            return $this->ok($result, $result['message']);
        }

        return $this->fail($result['message'] ?? 'Failed to register ClickUp webhook.', 422);
    }

    public function saveClickUpUserMappings(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $mappings = $request->input('mappings', []);
        $saved = 0;

        foreach ($mappings as $crmUserId => $data) {
            $cuId = trim((string) ($data['clickup_user_id'] ?? ''));
            if ($cuId === '') {
                ClickUpUserMapping::where('user_id', (int) $crmUserId)->delete();
                continue;
            }

            ClickUpUserMapping::updateOrCreate(
                ['user_id' => (int) $crmUserId],
                [
                    'clickup_user_id' => $cuId,
                    'clickup_username' => trim((string) ($data['clickup_username'] ?? '')) ?: null,
                    'clickup_email' => trim((string) ($data['clickup_email'] ?? '')) ?: null,
                ]
            );
            $saved++;
        }

        AuditService::log('clickup_user_mappings_updated', null, null, ['mapped_users' => $saved], $user);

        return $this->ok(['mapped_users' => $saved], "Saved ClickUp user assignment mappings ({$saved} user(s) mapped).");
    }

    public function retryClickUpSync(ClickUpTaskSync $sync): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $sync->update([
            'sync_status' => 'pending',
            'last_error' => null,
        ]);

        AuditService::log('clickup_sync_retried', $sync, null, [
            'task_name' => $sync->task_name,
        ], $user);

        try {
            SyncClickUpTaskJob::dispatch($sync->id);
        } catch (\Throwable $e) {
            return $this->fail("Retry for task sync #{$sync->id} encountered a ClickUp error: " . $e->getMessage(), 500);
        }

        return $this->ok($sync->fresh(), "Queued retry for ClickUp task sync #{$sync->id} ({$sync->task_name}).");
    }
}
