<?php

namespace App\Services;

use App\Jobs\SyncClickUpTaskJob;
use App\Models\ClickUpConnection;
use App\Models\ClickUpTaskSync;
use App\Models\ClickUpUserMapping;
use App\Models\DealClosureRequest;
use App\Models\FollowUp;
use App\Models\IntegrationLog;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ClickUpService
{
    public function isConfigured(): bool
    {
        return !empty(trim((string) config('services.clickup.client_id')))
            && !empty(trim((string) config('services.clickup.client_secret')));
    }

    public function apiBaseUrl(): string
    {
        return rtrim((string) config('services.clickup.api_base_url', 'https://api.clickup.com/api/v2'), '/');
    }

    /**
     * Resolve the exact ClickUp OAuth Redirect URI.
     * - Uses CLICKUP_REDIRECT_URI from .env when explicitly set to an HTTPS / public URL (e.g. ngrok or production).
     * - Automatically adapts to an active ngrok HTTPS tunnel host when accessed over HTTPS reverse proxy.
     */
    public function resolveRedirectUri(?Request $request = null): string
    {
        $configured = trim((string) config('services.clickup.redirect_uri', ''));
        $req = $request ?? (app()->bound('request') ? request() : null);

        if ($this->isPublicHttpsUrl($configured)) {
            return $configured;
        }

        if ($req) {
            $forwardedProto = strtolower((string) $req->header('X-Forwarded-Proto', ''));
            $rawHost = trim((string) ($req->header('X-Forwarded-Host') ?: $req->getHost()));
            $host = preg_match('/^[a-z0-9.-]+(?::\d{1,5})?$/i', $rawHost) ? $rawHost : '';
            $isHttpsProxy = $req->isSecure() || $forwardedProto === 'https';
            $isLocalHost = in_array(strtolower($host), ['localhost', '127.0.0.1', '::1', ''], true);

            if ($isHttpsProxy && !$isLocalHost) {
                return 'https://' . rtrim($host, '/') . '/integrations/clickup/callback';
            }
        }

        return $configured !== '' ? $configured : route('integrations.clickup.callback');
    }

    /**
     * Resolve the public HTTPS ClickUp Webhook Endpoint URL (/webhooks/clickup).
     * Automatically derives the ngrok / public HTTPS origin from the active HTTPS proxy or CLICKUP_REDIRECT_URI in .env.
     */
    public function resolveWebhookEndpointUrl(?Request $request = null): string
    {
        $req = $request ?? (app()->bound('request') ? request() : null);
        if ($req) {
            $forwardedProto = strtolower((string) $req->header('X-Forwarded-Proto', ''));
            $rawHost = trim((string) ($req->header('X-Forwarded-Host') ?: $req->getHost()));
            $host = preg_match('/^[a-z0-9.-]+(?::\d{1,5})?$/i', $rawHost) ? $rawHost : '';
            $isHttpsProxy = $req->isSecure() || $forwardedProto === 'https';
            $isLocalHost = in_array(strtolower($host), ['localhost', '127.0.0.1', '::1', ''], true);

            if ($isHttpsProxy && !$isLocalHost) {
                return 'https://' . rtrim($host, '/') . '/webhooks/clickup';
            }
        }

        $configuredRedirect = trim((string) config('services.clickup.redirect_uri', ''));
        if ($this->isPublicHttpsUrl($configuredRedirect)) {
            $parts = parse_url($configuredRedirect);
            if (!empty($parts['scheme']) && !empty($parts['host'])) {
                $port = !empty($parts['port']) ? ':' . $parts['port'] : '';
                return $parts['scheme'] . '://' . $parts['host'] . $port . '/webhooks/clickup';
            }
        }

        $appUrl = rtrim(trim((string) config('app.url', '')), '/');
        if ($this->isPublicHttpsUrl($appUrl)) {
            return $appUrl . '/webhooks/clickup';
        }

        return route('webhooks.clickup');
    }

    public function isPublicHttpsUrl(string $url): bool
    {
        if ($url === '' || !str_starts_with($url, 'https://')) {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return $host !== '' && !in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    public function buildAuthorizationUrl(string $state, ?string $redirectUri = null): string
    {
        $base = (string) config('services.clickup.oauth_authorize_url', 'https://app.clickup.com/api');
        $params = http_build_query([
            'client_id' => trim((string) config('services.clickup.client_id')),
            'redirect_uri' => $redirectUri ?: $this->resolveRedirectUri(),
            'state' => $state,
        ]);

        return "{$base}?{$params}";
    }

    /**
     * Exchange OAuth authorization code for encrypted access token and initialize workspace metadata
     */
    public function handleOAuthCallback(string $code, User $admin, ?Request $request = null): ClickUpConnection
    {
        $response = Http::timeout(20)
            ->acceptJson()
            ->post($this->apiBaseUrl() . '/oauth/token', [
                'client_id' => trim((string) config('services.clickup.client_id')),
                'client_secret' => trim((string) config('services.clickup.client_secret')),
                'code' => $code,
            ]);

        if (!$response->successful() || empty($response->json('access_token'))) {
            $this->logApi('oauth_token_exchange', 'failure', ['code_present' => true], $response->json(), $response->body());
            throw new RuntimeException('ClickUp OAuth token exchange failed: ' . ($response->json('err') ?? $response->body()));
        }

        $tokenData = $response->json();
        $accessToken = (string) $tokenData['access_token'];
        $refreshToken = $tokenData['refresh_token'] ?? null;
        $expiresIn = isset($tokenData['expires_in']) ? now()->addSeconds((int) $tokenData['expires_in']) : null;

        // Fetch authenticated ClickUp user profile
        $cuUser = $this->fetchAuthenticatedUser($accessToken);

        // Fetch workspaces to pre-select if exactly one exists
        $workspaces = $this->fetchWorkspacesWithToken($accessToken);
        $defaultWorkspace = count($workspaces) === 1 ? $workspaces[0] : null;

        $connection = ClickUpConnection::current() ?? new ClickUpConnection();

        $defaultEvents = [];
        foreach (ClickUpConnection::SUPPORTED_EVENTS as $key => $meta) {
            $defaultEvents[$key] = [
                'enabled' => $meta['default_enabled'],
                'priority' => $meta['default_priority'],
            ];
        }

        $workspaceIds = array_map(fn($w) => (string) ($w['id'] ?? ''), $workspaces);
        $keepExistingHierarchy = !empty($connection->workspace_id)
            && (empty($workspaceIds) || in_array((string) $connection->workspace_id, $workspaceIds, true));

        $connection->fill([
            'connected_by' => $admin->id,
            'clickup_user_id' => isset($cuUser['id']) ? (string) $cuUser['id'] : null,
            'clickup_username' => $cuUser['username'] ?? null,
            'clickup_email' => $cuUser['email'] ?? null,
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'token_expires_at' => $expiresIn,
            'workspace_id' => $keepExistingHierarchy ? $connection->workspace_id : ($defaultWorkspace['id'] ?? null),
            'workspace_name' => $keepExistingHierarchy ? $connection->workspace_name : ($defaultWorkspace['name'] ?? null),
            'space_id' => $keepExistingHierarchy ? $connection->space_id : null,
            'space_name' => $keepExistingHierarchy ? $connection->space_name : null,
            'folder_id' => $keepExistingHierarchy ? $connection->folder_id : null,
            'folder_name' => $keepExistingHierarchy ? $connection->folder_name : null,
            'list_id' => $keepExistingHierarchy ? $connection->list_id : null,
            'list_name' => $keepExistingHierarchy ? $connection->list_name : null,
            'status' => 'connected',
            'last_tested_at' => now(),
            'last_error' => null,
            'event_settings' => $connection->event_settings ?: $defaultEvents,
            'status_mappings' => $connection->status_mappings ?: ClickUpConnection::DEFAULT_STATUS_MAPPINGS,
        ]);
        $connection->save();

        $this->logApi('oauth_connected', 'success', ['admin' => $admin->email], [
            'clickup_user' => $connection->clickup_username,
            'workspaces_found' => count($workspaces),
        ]);

        AuditService::log('clickup_connected', $connection, null, [
            'connected_by' => $admin->name,
            'clickup_user' => $connection->clickup_username,
            'workspace' => $connection->workspace_name,
        ], $admin);

        // Automatically register ClickUp webhook when a Workspace and public HTTPS endpoint (e.g. ngrok/production) are available
        $webhookEndpoint = $this->resolveWebhookEndpointUrl($request);
        if (!empty($connection->workspace_id) && $this->isPublicHttpsUrl($webhookEndpoint)) {
            try {
                $this->registerWebhook($connection, $webhookEndpoint, $admin);
            } catch (\Throwable $e) {
                $this->logApi('webhook_auto_register', 'failure', ['endpoint' => $webhookEndpoint], null, $e->getMessage());
            }
        }

        return $connection->fresh();
    }

    /**
     * Test live ClickUp API authorization and workspace visibility
     */
    public function testConnection(?ClickUpConnection $connection = null): array
    {
        $connection = $connection ?? ClickUpConnection::current();
        if (!$connection || empty($connection->access_token)) {
            return [
                'success' => false,
                'message' => 'ClickUp is not connected. Please authorize via OAuth first.',
            ];
        }

        try {
            $userRes = $this->authorizedRequest($connection)->get($this->apiBaseUrl() . '/user');
            if ($this->checkRevokedToken($connection, $userRes)) {
                return [
                    'success' => false,
                    'status' => 'revoked',
                    'message' => 'ClickUp authorization token was expired or revoked. Please reconnect ClickUp.',
                ];
            }

            if (!$userRes->successful()) {
                $err = $userRes->json('err') ?? $userRes->body();
                $connection->update(['last_tested_at' => now(), 'last_error' => $err]);
                $this->logApi('test_connection', 'failure', null, $userRes->json(), $err);
                return ['success' => false, 'message' => 'ClickUp API error: ' . $err];
            }

            $teamsRes = $this->authorizedRequest($connection)->get($this->apiBaseUrl() . '/team');
            $workspaces = $teamsRes->successful() ? ($teamsRes->json('teams') ?? []) : [];
            $cuUser = $userRes->json('user') ?? [];

            $connection->update([
                'status' => 'connected',
                'clickup_user_id' => isset($cuUser['id']) ? (string) $cuUser['id'] : $connection->clickup_user_id,
                'clickup_username' => $cuUser['username'] ?? $connection->clickup_username,
                'clickup_email' => $cuUser['email'] ?? $connection->clickup_email,
                'last_tested_at' => now(),
                'last_error' => null,
            ]);

            $this->logApi('test_connection', 'success', null, [
                'clickup_user' => $connection->clickup_username,
                'workspaces_count' => count($workspaces),
            ]);

            return [
                'success' => true,
                'user' => $cuUser,
                'workspaces' => $workspaces,
                'message' => 'Connected to ClickUp as ' . ($cuUser['username'] ?? 'Authorized User') . ' (' . count($workspaces) . ' workspace(s) available).',
            ];
        } catch (\Throwable $e) {
            $connection->update(['last_tested_at' => now(), 'last_error' => $e->getMessage()]);
            $this->logApi('test_connection', 'failure', null, null, $e->getMessage());
            return ['success' => false, 'message' => 'ClickUp connection failed: ' . $e->getMessage()];
        }
    }

    /**
     * Disconnect ClickUp cleanly, remove remote webhook if present, and wipe encrypted tokens
     */
    public function disconnect(ClickUpConnection $connection, User $admin): void
    {
        if (!empty($connection->webhook_id) && !empty($connection->access_token)) {
            try {
                $this->authorizedRequest($connection)
                    ->delete($this->apiBaseUrl() . '/webhook/' . $connection->webhook_id);
            } catch (\Throwable $e) {
                $this->logApi('webhook_delete', 'failure', ['webhook_id' => $connection->webhook_id], null, $e->getMessage());
            }
        }

        $oldWorkspace = $connection->workspace_name;
        $connection->update([
            'access_token' => null,
            'refresh_token' => null,
            'token_expires_at' => null,
            'webhook_id' => null,
            'webhook_secret' => null,
            'webhook_endpoint' => null,
            'status' => 'disconnected',
            'last_error' => null,
        ]);

        $this->logApi('oauth_disconnected', 'success', ['admin' => $admin->email, 'workspace' => $oldWorkspace]);
        AuditService::log('clickup_disconnected', $connection, ['workspace' => $oldWorkspace], ['status' => 'disconnected'], $admin);
    }

    /**
     * Hierarchy Discovery Endpoints (Workspaces, Spaces, Folders, Lists, Members, List Statuses)
     */
    public function getWorkspaces(?ClickUpConnection $connection = null): array
    {
        $connection = $connection ?? ClickUpConnection::current();
        if (!$connection || !$connection->isConnected()) {
            return [];
        }

        $res = $this->authorizedRequest($connection)->get($this->apiBaseUrl() . '/team');
        if ($this->checkRevokedToken($connection, $res) || !$res->successful()) {
            return [];
        }

        return $res->json('teams') ?? [];
    }

    public function getWorkspaceMembers(string $workspaceId, ?ClickUpConnection $connection = null): array
    {
        $workspaces = $this->getWorkspaces($connection);
        foreach ($workspaces as $team) {
            if ((string) ($team['id'] ?? '') === (string) $workspaceId) {
                return array_values(array_filter(array_map(function ($m) {
                    $u = $m['user'] ?? $m;
                    return [
                        'id' => isset($u['id']) ? (string) $u['id'] : null,
                        'username' => $u['username'] ?? ($u['email'] ?? 'Member'),
                        'email' => $u['email'] ?? null,
                    ];
                }, $team['members'] ?? []), fn($u) => !empty($u['id'])));
            }
        }

        return [];
    }

    public function getSpaces(string $workspaceId, ?ClickUpConnection $connection = null): array
    {
        $connection = $connection ?? ClickUpConnection::current();
        if (!$connection || !$connection->isConnected()) {
            return [];
        }

        $res = $this->authorizedRequest($connection)
            ->get($this->apiBaseUrl() . "/team/{$workspaceId}/space", ['archived' => 'false']);

        if ($this->checkRevokedToken($connection, $res) || !$res->successful()) {
            return [];
        }

        return $res->json('spaces') ?? [];
    }

    public function getFolders(string $spaceId, ?ClickUpConnection $connection = null): array
    {
        $connection = $connection ?? ClickUpConnection::current();
        if (!$connection || !$connection->isConnected()) {
            return [];
        }

        $res = $this->authorizedRequest($connection)
            ->get($this->apiBaseUrl() . "/space/{$spaceId}/folder", ['archived' => 'false']);

        if ($this->checkRevokedToken($connection, $res) || !$res->successful()) {
            return [];
        }

        return $res->json('folders') ?? [];
    }

    public function getListsInFolder(string $folderId, ?ClickUpConnection $connection = null): array
    {
        $connection = $connection ?? ClickUpConnection::current();
        if (!$connection || !$connection->isConnected()) {
            return [];
        }

        $res = $this->authorizedRequest($connection)
            ->get($this->apiBaseUrl() . "/folder/{$folderId}/list", ['archived' => 'false']);

        if ($this->checkRevokedToken($connection, $res) || !$res->successful()) {
            return [];
        }

        return $res->json('lists') ?? [];
    }

    public function getFolderlessLists(string $spaceId, ?ClickUpConnection $connection = null): array
    {
        $connection = $connection ?? ClickUpConnection::current();
        if (!$connection || !$connection->isConnected()) {
            return [];
        }

        $res = $this->authorizedRequest($connection)
            ->get($this->apiBaseUrl() . "/space/{$spaceId}/list", ['archived' => 'false']);

        if ($this->checkRevokedToken($connection, $res) || !$res->successful()) {
            return [];
        }

        return $res->json('lists') ?? [];
    }

    public function getListDetails(string $listId, ?ClickUpConnection $connection = null): array
    {
        $connection = $connection ?? ClickUpConnection::current();
        if (!$connection || !$connection->isConnected()) {
            return [];
        }

        $res = $this->authorizedRequest($connection)
            ->get($this->apiBaseUrl() . "/list/{$listId}");

        if ($this->checkRevokedToken($connection, $res) || !$res->successful()) {
            return [];
        }

        return $res->json() ?? [];
    }

    /**
     * Register ClickUp Webhook for task status synchronization, store returned encrypted secret,
     * and confirm Registered status ONLY after ClickUp returns HTTP 2xx with a valid webhook ID and secret.
     */
    public function registerWebhook(ClickUpConnection $connection, ?string $endpointUrl = null, ?User $actor = null): array
    {
        if (!$connection->isConnected() || empty($connection->workspace_id)) {
            return ['success' => false, 'message' => 'Select a ClickUp Workspace before registering a webhook.'];
        }

        $endpointUrl = trim((string) ($endpointUrl ?: $this->resolveWebhookEndpointUrl()));
        if ($endpointUrl === '') {
            return ['success' => false, 'message' => 'A valid public HTTPS webhook endpoint URL is required.'];
        }

        // Remove previous registered CRM webhook cleanly if re-registering
        if (!empty($connection->webhook_id)) {
            try {
                $this->authorizedRequest($connection)
                    ->delete($this->apiBaseUrl() . '/webhook/' . $connection->webhook_id);
            } catch (\Throwable $e) {
                // Safe ignore on stale remote webhook
            }
        }

        // Clean up any stale remote webhook in this workspace pointing to the same CRM webhook path
        try {
            $existingRes = $this->authorizedRequest($connection)
                ->get($this->apiBaseUrl() . "/team/{$connection->workspace_id}/webhook");
            if ($existingRes->successful()) {
                foreach ($existingRes->json('webhooks') ?? [] as $remoteWh) {
                    $remoteId = (string) ($remoteWh['id'] ?? '');
                    $remoteEndpoint = (string) ($remoteWh['endpoint'] ?? '');
                    if (
                        $remoteId !== ''
                        && $remoteId !== (string) $connection->webhook_id
                        && ($remoteEndpoint === $endpointUrl || str_ends_with($remoteEndpoint, '/webhooks/clickup'))
                    ) {
                        $this->authorizedRequest($connection)
                            ->delete($this->apiBaseUrl() . '/webhook/' . $remoteId);
                    }
                }
            }
        } catch (\Throwable $e) {
            // Non-fatal pre-cleanup
        }

        $body = [
            'endpoint' => $endpointUrl,
            'events' => ['taskStatusUpdated', 'taskUpdated'],
        ];
        if (!empty($connection->list_id)) {
            $body['list_id'] = (int) $connection->list_id;
        } elseif (!empty($connection->space_id)) {
            $body['space_id'] = (int) $connection->space_id;
        }

        $res = $this->authorizedRequest($connection)
            ->post($this->apiBaseUrl() . "/team/{$connection->workspace_id}/webhook", $body);

        if ($this->checkRevokedToken($connection, $res)) {
            return ['success' => false, 'message' => 'ClickUp authorization expired/revoked. Please reconnect.'];
        }

        if (!$res->successful()) {
            $err = $res->json('err') ?? $res->body();
            $connection->update(['last_error' => 'Webhook registration failed: ' . $err]);
            $this->logApi('webhook_register', 'failure', $body, $res->json(), (string) $err);
            return ['success' => false, 'message' => 'Failed to register ClickUp webhook: ' . $err];
        }

        $webhookData = is_array($res->json('webhook')) ? $res->json('webhook') : [];
        $webhookId = trim((string) ($res->json('id') ?? ($webhookData['id'] ?? '')));
        $secret = trim((string) ($webhookData['secret'] ?? ($res->json('secret') ?? '')));

        // Strict guarantee: NEVER mark Registered unless ClickUp returned BOTH a valid webhook ID and HMAC signing secret!
        if ($webhookId === '' || $secret === '') {
            $err = 'ClickUp API response did not include both a webhook ID and HMAC signing secret.';
            $connection->update([
                'webhook_id' => null,
                'webhook_secret' => null,
                'last_error' => $err,
            ]);
            $this->logApi('webhook_register', 'failure', $body, $res->json(), $err);
            return ['success' => false, 'message' => $err];
        }

        $connection->update([
            'webhook_id' => $webhookId,
            'webhook_secret' => $secret,
            'webhook_endpoint' => $endpointUrl,
            'last_error' => null,
        ]);

        $this->logApi('webhook_register', 'success', ['endpoint' => $endpointUrl], ['webhook_id' => $webhookId]);

        AuditService::log('clickup_webhook_registered', $connection, null, [
            'webhook_id' => $webhookId,
            'endpoint' => $endpointUrl,
            'workspace' => $connection->workspace_name ?: $connection->workspace_id,
        ], $actor);

        return [
            'success' => true,
            'webhook_id' => $webhookId,
            'endpoint' => $endpointUrl,
            'message' => 'ClickUp webhook registered securely with HMAC-SHA256 verification.',
        ];
    }

    /**
     * Non-blocking CRM Event Entrypoint: prepares idempotent sync record & dispatches queued job
     */
    public function dispatchEvent(string $eventType, Model $entity, array $context = []): ?ClickUpTaskSync
    {
        try {
            $connection = ClickUpConnection::current();
            if (!$connection || !$connection->isReadyForTasks()) {
                return null;
            }

            if (!$connection->isEventEnabled($eventType)) {
                return null;
            }

            $payload = $this->buildTaskPayload($eventType, $entity, $connection, $context);
            $entityClass = class_basename($entity);
            $entityId = $entity->getKey();

            // If a meeting is rescheduled and already has a synced ClickUp task, update THAT existing task!
            if ($eventType === 'meeting_rescheduled' && $entity instanceof Meeting) {
                $existingMeetingSync = ClickUpTaskSync::where('entity_type', 'Meeting')
                    ->where('entity_id', $entity->id)
                    ->whereNotNull('clickup_task_id')
                    ->orderByDesc('id')
                    ->first();

                if ($existingMeetingSync) {
                    $existingMeetingSync->update([
                        'event_type' => 'meeting_rescheduled',
                        'task_name' => $payload['name'],
                        'due_date_utc' => $payload['due_date_carbon'],
                        'priority' => $payload['priority'],
                        'assigned_clickup_user_ids' => $payload['assignees'],
                        'payload_snapshot' => $payload['api_body'],
                        'sync_status' => 'pending',
                        'last_error' => null,
                    ]);
                    SyncClickUpTaskJob::dispatch($existingMeetingSync->id);
                    return $existingMeetingSync;
                }
            }

            // Deterministic idempotency key prevents duplicate ClickUp tasks on retries or double-clicks
            $idempotencyKey = $context['idempotency_key']
                ?? strtolower("{$eventType}:{$entityClass}:{$entityId}");

            $existing = ClickUpTaskSync::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                // Already synced -> idempotent no-op (prevents duplicates)
                if ($existing->sync_status === 'synced') {
                    return $existing;
                }
                // Pending/failed -> refresh payload and queue retry
                $existing->update([
                    'task_name' => $payload['name'],
                    'due_date_utc' => $payload['due_date_carbon'],
                    'priority' => $payload['priority'],
                    'assigned_clickup_user_ids' => $payload['assignees'],
                    'payload_snapshot' => $payload['api_body'],
                    'sync_status' => 'pending',
                    'last_error' => null,
                ]);
                SyncClickUpTaskJob::dispatch($existing->id);
                return $existing;
            }

            $sync = ClickUpTaskSync::create([
                'idempotency_key' => $idempotencyKey,
                'event_type' => $eventType,
                'entity_type' => $entityClass,
                'entity_id' => $entityId,
                'lead_id' => $payload['lead_id'],
                'clickup_list_id' => $connection->list_id,
                'task_name' => $payload['name'],
                'priority' => $payload['priority'],
                'due_date_utc' => $payload['due_date_carbon'],
                'assigned_clickup_user_ids' => $payload['assignees'],
                'payload_snapshot' => $payload['api_body'],
                'sync_status' => 'pending',
                'attempts' => 0,
            ]);

            SyncClickUpTaskJob::dispatch($sync->id);
            return $sync;
        } catch (\Throwable $e) {
            // Strict non-blocking guarantee: ClickUp failure NEVER disrupts CRM lead/meeting/deal operations
            $this->logApi($eventType, 'failure', ['entity' => class_basename($entity), 'id' => $entity->getKey()], null, $e->getMessage());
            return null;
        }
    }

    /**
     * Executed by SyncClickUpTaskJob: creates or updates task in ClickUp and confirms success only on HTTP 2xx
     *
     * @throws RuntimeException on transient errors so Laravel Queue can retry with backoff
     */
    public function executeSync(ClickUpTaskSync $sync): bool
    {
        $connection = ClickUpConnection::current();
        if (!$connection || !$connection->isReadyForTasks()) {
            $sync->update([
                'sync_status' => 'failed',
                'last_error' => 'ClickUp is disconnected or target List is not configured.',
            ]);
            return false;
        }

        $sync->increment('attempts');
        $body = $sync->payload_snapshot ?? [];
        $listId = $sync->clickup_list_id ?: $connection->list_id;

        try {
            // Update existing ClickUp task if already created (prevents duplicate creation!)
            if (!empty($sync->clickup_task_id)) {
                $updateBody = [
                    'name' => $body['name'] ?? $sync->task_name,
                    'description' => $body['description'] ?? '',
                    'priority' => $body['priority'] ?? $sync->priority,
                ];
                if (!empty($body['due_date'])) {
                    $updateBody['due_date'] = $body['due_date'];
                    $updateBody['due_date_time'] = true;
                }
                if (!empty($body['assignees'])) {
                    $updateBody['assignees'] = ['add' => $body['assignees']];
                }

                $response = $this->authorizedRequest($connection)
                    ->put($this->apiBaseUrl() . "/task/{$sync->clickup_task_id}", $updateBody);
            } else {
                $response = $this->authorizedRequest($connection)
                    ->post($this->apiBaseUrl() . "/list/{$listId}/task", $body);
            }

            if ($this->checkRevokedToken($connection, $response)) {
                $msg = 'ClickUp OAuth authorization revoked or expired (HTTP 401). Reconnect required.';
                $sync->update(['sync_status' => 'failed', 'last_error' => $msg]);
                $this->logApi($sync->event_type, 'failure', $body, $response->json(), $msg);
                return false;
            }

            if ($response->successful() && !empty($response->json('id'))) {
                $data = $response->json();
                $sync->update([
                    'clickup_task_id' => (string) $data['id'],
                    'clickup_task_url' => $data['url'] ?? $sync->clickup_task_url,
                    'clickup_status' => $data['status']['status'] ?? $sync->clickup_status,
                    'sync_status' => 'synced',
                    'last_error' => null,
                    'last_synced_at' => now(),
                ]);

                $connection->update([
                    'last_synced_at' => now(),
                    'last_error' => null,
                ]);

                $this->logApi($sync->event_type, 'success', [
                    'sync_id' => $sync->id,
                    'list_id' => $listId,
                    'task_name' => $sync->task_name,
                ], [
                    'clickup_task_id' => $data['id'],
                    'clickup_task_url' => $data['url'] ?? null,
                ]);

                return true;
            }

            $errorText = $response->json('err') ?? $response->body();
            $isTransient = $response->status() >= 500 || $response->status() === 429;

            $sync->update([
                'sync_status' => $isTransient ? 'retrying' : 'failed',
                'last_error' => "HTTP {$response->status()}: {$errorText}",
            ]);

            $this->logApi($sync->event_type, $isTransient ? 'retry' : 'failure', [
                'sync_id' => $sync->id,
                'list_id' => $listId,
            ], $response->json(), $errorText);

            if ($isTransient) {
                throw new RuntimeException("Transient ClickUp API error (HTTP {$response->status()}): {$errorText}");
            }

            return false;
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $sync->update([
                'sync_status' => 'retrying',
                'last_error' => 'Network timeout / unreachable: ' . $e->getMessage(),
            ]);
            $this->logApi($sync->event_type, 'retry', ['sync_id' => $sync->id], null, $e->getMessage());
            throw new RuntimeException('ClickUp network error: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Build privacy-safe, rich ClickUp task payload for any of the 8 CRM events
     */
    public function buildTaskPayload(string $eventType, Model $entity, ClickUpConnection $connection, array $context = []): array
    {
        $lead = null;
        $booker = null;
        $closer = null;
        $salesHead = null;
        $dueDate = null;
        $recordRef = '';
        $recordUrl = route('dashboard');
        $notes = '';
        $eventLabel = ClickUpConnection::SUPPORTED_EVENTS[$eventType]['label'] ?? ucwords(str_replace('_', ' ', $eventType));

        if ($entity instanceof Meeting) {
            $entity->loadMissing(['lead.assignedBooker', 'lead.assignedCloser', 'bookedBy', 'closer', 'salesHead', 'outcome']);
            $lead = $entity->lead;
            $booker = $entity->bookedBy ?? $lead?->assignedBooker;
            $closer = $entity->closer ?? $lead?->assignedCloser;
            $salesHead = $entity->salesHead ?? User::whereHas('role', fn($q) => $q->where('name', 'admin'))->first();
            $dueDate = $entity->scheduled_start_utc;
            $recordRef = 'MEETING #' . $entity->id;
            $recordUrl = route('meetings.show', $entity->id);
            $notes = trim(implode("\n", array_filter([
                $entity->agenda ? "Agenda: {$entity->agenda}" : null,
                $entity->notes ? "Notes: {$entity->notes}" : null,
                $entity->outcome?->outcome_notes ? "Outcome Notes: {$entity->outcome->outcome_notes}" : null,
                $context['notes'] ?? null,
            ])));
        } elseif ($entity instanceof DealClosureRequest) {
            $entity->loadMissing(['lead.assignedBooker', 'lead.assignedCloser', 'closer', 'adminReviewedByUser']);
            $lead = $entity->lead;
            $booker = $lead?->assignedBooker;
            $closer = $entity->closer ?? $lead?->assignedCloser;
            $salesHead = $entity->adminReviewedByUser ?? User::whereHas('role', fn($q) => $q->where('name', 'admin'))->first();
            $dueDate = $entity->expected_start_date ? Carbon::parse($entity->expected_start_date) : now()->addDays(2);
            $recordRef = 'DEAL #' . $entity->id . ' (v' . $entity->current_version . ')';
            $recordUrl = route('deals.show', $entity->id);
            $notes = trim(implode("\n", array_filter([
                "Deal Title: {$entity->deal_title}",
                "Deal Amount: {$entity->currency} " . number_format((float) $entity->deal_amount, 2),
                "Services: {$entity->services_sold}",
                "Payment Terms: {$entity->payment_terms}",
                $entity->admin_review_notes ? "Admin Review: {$entity->admin_review_notes}" : null,
            ])));
        } elseif ($entity instanceof FollowUp) {
            $entity->loadMissing(['lead.assignedBooker', 'lead.assignedCloser', 'assignedUser']);
            $lead = $entity->lead;
            $booker = $lead?->assignedBooker;
            $closer = $lead?->assignedCloser ?? ($entity->assignedUser?->isCloser() ? $entity->assignedUser : null);
            $salesHead = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->first();
            $dueDate = $entity->due_date;
            $recordRef = 'FOLLOW-UP #' . $entity->id;
            $recordUrl = $lead ? route('leads.show', $lead->id) : route('dashboard');
            $notes = trim(implode("\n", array_filter([
                "Follow-up Title: {$entity->title}",
                "Task Type: " . ucfirst($entity->task_type),
                $entity->description ?: null,
            ])));
        } elseif ($entity instanceof Lead) {
            $entity->loadMissing(['assignedBooker', 'assignedCloser']);
            $lead = $entity;
            $booker = $lead->assignedBooker;
            $closer = $lead->assignedCloser;
            $salesHead = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->first();
            $dueDate = $lead->next_follow_up_date ?? now()->addDays(2);
            $recordRef = 'LEAD #' . $lead->id;
            $recordUrl = route('leads.show', $lead->id);
            $notes = $context['notes'] ?? ($lead->notes ?: 'Triggered from CRM pipeline status update.');
        }

        $businessName = $lead?->business_name ?? 'CRM Prospect';
        $taskName = "[{$eventLabel}] {$businessName}";
        $priority = $connection->priorityForEvent($eventType);

        // Build structured description (Strict privacy: never include sensitive phone numbers or personal emails!)
        $lines = [
            "CRM Event: {$eventLabel}",
            "Client / Business: {$businessName}",
        ];
        if ($connection->include_contact_name && !empty($lead?->client_name)) {
            $lines[] = "Client Contact Name: {$lead->client_name}";
        }
        $lines[] = 'Meeting / Follow-up Date (UTC): ' . ($dueDate ? $dueDate->copy()->setTimezone('UTC')->format('Y-m-d H:i') . ' UTC' : 'Not scheduled');
        $lines[] = 'Assigned Booker: ' . ($booker?->name ?? 'Unassigned');
        $lines[] = 'Assigned Closer: ' . ($closer?->name ?? 'Unassigned');
        $lines[] = 'Sales Head: ' . ($salesHead?->name ?? 'Sales Head');
        $lines[] = "Task Type: {$eventLabel}";
        $lines[] = 'CRM Lead ID: #' . ($lead?->id ?? 'N/A');
        $lines[] = "CRM Record Reference: {$recordRef}";
        $lines[] = "CRM Record Link: {$recordUrl}";
        if ($notes !== '') {
            $lines[] = '';
            $lines[] = 'Relevant Notes:';
            $lines[] = $notes;
        }

        // Resolve ClickUp user assignees via CRM <-> ClickUp user mappings
        $assigneeCrmUserIds = [];
        if ($eventType === 'deal_closure_submitted' && $salesHead) {
            $assigneeCrmUserIds[] = $salesHead->id;
        }
        if ($closer) {
            $assigneeCrmUserIds[] = $closer->id;
        } elseif ($booker) {
            $assigneeCrmUserIds[] = $booker->id;
        }
        if (in_array($eventType, ['first_meeting_booked', 'followup_meeting_scheduled', 'meeting_rescheduled', 'deal_approved'], true) && $salesHead) {
            $assigneeCrmUserIds[] = $salesHead->id;
        }

        $clickUpAssignees = ClickUpUserMapping::whereIn('user_id', array_unique($assigneeCrmUserIds))
            ->pluck('clickup_user_id')
            ->map(fn($id) => is_numeric($id) ? (int) $id : $id)
            ->values()
            ->toArray();

        $apiBody = [
            'name' => $taskName,
            'description' => implode("\n", $lines),
            'priority' => $priority,
            'tags' => ['sales-crm', str_replace('_', '-', $eventType)],
        ];

        if (!empty($clickUpAssignees)) {
            $apiBody['assignees'] = $clickUpAssignees;
        }

        if ($dueDate instanceof Carbon) {
            $apiBody['due_date'] = $dueDate->copy()->setTimezone('UTC')->getTimestampMs();
            $apiBody['due_date_time'] = true;
        }

        return [
            'name' => $taskName,
            'lead_id' => $lead?->id,
            'priority' => $priority,
            'due_date_carbon' => $dueDate,
            'assignees' => $clickUpAssignees,
            'api_body' => $apiBody,
        ];
    }

    /**
     * Verify ClickUp Webhook X-Signature using HMAC-SHA256 (Timing-attack safe)
     */
    public function verifyWebhookSignature(string $rawBody, ?string $signatureHeader, ?ClickUpConnection $connection = null): bool
    {
        if (empty($signatureHeader)) {
            return false;
        }

        $connection = $connection ?? ClickUpConnection::current();
        $secret = $connection?->webhook_secret ?: config('services.clickup.webhook_secret');
        if (empty($secret)) {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, (string) $secret);
        return hash_equals($expected, strtolower(trim($signatureHeader)));
    }

    /**
     * Process verified ClickUp webhook event while strictly preserving CRM as primary source of truth
     */
    public function processWebhook(array $payload): array
    {
        $event = $payload['event'] ?? '';
        $taskId = (string) ($payload['task_id'] ?? '');

        if ($taskId === '') {
            return ['handled' => false, 'reason' => 'Missing task_id in webhook payload.'];
        }

        $sync = ClickUpTaskSync::with('lead')->where('clickup_task_id', $taskId)->first();
        if (!$sync) {
            $this->logApi('webhook_ignored', 'success', ['event' => $event, 'task_id' => $taskId], null, 'No matching CRM task sync record.');
            return ['handled' => false, 'reason' => 'Task not linked to any CRM record.'];
        }

        $newStatus = null;
        $newStatusType = null;
        foreach ($payload['history_items'] ?? [] as $item) {
            if (($item['field'] ?? '') === 'status' && isset($item['after']['status'])) {
                $newStatus = strtolower(trim((string) $item['after']['status']));
                $newStatusType = strtolower(trim((string) ($item['after']['type'] ?? '')));
                break;
            }
        }

        if ($newStatus === null) {
            $sync->update(['last_webhook_at' => now()]);
            return ['handled' => true, 'updated_crm' => false, 'reason' => 'Non-status update recorded.'];
        }

        $oldClickUpStatus = $sync->clickup_status;
        $sync->update([
            'clickup_status' => $newStatus,
            'last_webhook_at' => now(),
        ]);

        $connection = ClickUpConnection::current();
        $mappings = $connection ? $connection->getEffectiveStatusMappings() : ClickUpConnection::DEFAULT_STATUS_MAPPINGS;
        $normalizedMappings = [];
        foreach ($mappings as $cuKey => $crmVal) {
            $normalizedMappings[strtolower(trim((string) $cuKey))] = trim((string) $crmVal);
        }

        $mappedCrmStatus = $normalizedMappings[$newStatus] ?? null;
        $crmUpdated = false;
        $governanceMessage = null;

        // Governance Rule: NEVER allow ClickUp to mark a CRM deal as approved/won, set DNC, or alter ownership/attendance!
        $forbiddenStatuses = ['deal_won', 'admin_approved', 'dnc', 'closure_pending'];
        if ($mappedCrmStatus && in_array($mappedCrmStatus, $forbiddenStatuses, true)) {
            $governanceMessage = "Blocked unsafe status '{$mappedCrmStatus}': CRM Admin approval is mandatory.";
            $this->logApi('webhook_governance_blocked', 'success', [
                'task_id' => $taskId,
                'clickup_status' => $newStatus,
                'attempted_crm_status' => $mappedCrmStatus,
            ], null, $governanceMessage);
            return ['handled' => true, 'updated_crm' => false, 'reason' => $governanceMessage];
        }

        // Update linked FollowUp completion if ClickUp task closed
        if ($sync->entity_type === 'FollowUp' && in_array($newStatusType, ['closed', 'done'], true)) {
            $followUp = FollowUp::find($sync->entity_id);
            if ($followUp && $followUp->status !== 'completed') {
                $followUp->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                    'outcome_notes' => trim(($followUp->outcome_notes ? $followUp->outcome_notes . "\n" : '') . "Marked complete via ClickUp webhook (Task #{$taskId})."),
                ]);
                $crmUpdated = true;
                AuditService::log('clickup_webhook_followup_completed', $followUp, null, [
                    'clickup_task_id' => $taskId,
                    'clickup_status' => $newStatus,
                ]);
            }
        }

        // Update linked Lead status ONLY if mapped to an allowed workflow status AND lead is not locked in deal_won/closure_pending/dnc
        if (
            $mappedCrmStatus
            && array_key_exists($mappedCrmStatus, ClickUpConnection::ALLOWED_WEBHOOK_CRM_STATUSES)
            && $sync->lead
            && !in_array($sync->lead->status, ['deal_won', 'closure_pending', 'dnc'], true)
        ) {
            $oldLeadStatus = $sync->lead->status;
            if ($oldLeadStatus !== $mappedCrmStatus) {
                $sync->lead->update(['status' => $mappedCrmStatus]);
                $crmUpdated = true;

                AuditService::log('clickup_webhook_status_synced', $sync->lead, [
                    'status' => $oldLeadStatus,
                    'clickup_status' => $oldClickUpStatus,
                ], [
                    'status' => $mappedCrmStatus,
                    'clickup_status' => $newStatus,
                    'clickup_task_id' => $taskId,
                ]);
            }
        }

        $this->logApi('webhook_task_status_updated', 'success', [
            'task_id' => $taskId,
            'clickup_status' => $newStatus,
            'mapped_crm_status' => $mappedCrmStatus,
            'crm_updated' => $crmUpdated,
        ]);

        return [
            'handled' => true,
            'updated_crm' => $crmUpdated,
            'clickup_status' => $newStatus,
            'mapped_crm_status' => $mappedCrmStatus,
        ];
    }

    protected function authorizedRequest(ClickUpConnection $connection)
    {
        return Http::timeout(20)
            ->acceptJson()
            ->withToken((string) $connection->access_token);
    }

    protected function fetchAuthenticatedUser(string $token): array
    {
        $res = Http::timeout(15)->acceptJson()->withToken($token)->get($this->apiBaseUrl() . '/user');
        return $res->successful() ? ($res->json('user') ?? []) : [];
    }

    protected function fetchWorkspacesWithToken(string $token): array
    {
        $res = Http::timeout(15)->acceptJson()->withToken($token)->get($this->apiBaseUrl() . '/team');
        return $res->successful() ? ($res->json('teams') ?? []) : [];
    }

    protected function checkRevokedToken(ClickUpConnection $connection, Response $response): bool
    {
        if ($response->status() === 401 || str_contains((string) $response->json('ECODE'), 'OAUTH_')) {
            $connection->update([
                'status' => 'revoked',
                'last_error' => 'Authorization expired or revoked (HTTP ' . $response->status() . '). Please reconnect ClickUp.',
            ]);
            return true;
        }

        return false;
    }

    protected function logApi(string $eventName, string $status, ?array $payload = null, ?array $response = null, ?string $errorMessage = null): void
    {
        IntegrationLog::create([
            'service' => 'clickup',
            'event_name' => $eventName,
            'status' => $status,
            'payload' => $payload,
            'response' => $response,
            'error_message' => $errorMessage,
        ]);
    }
}
