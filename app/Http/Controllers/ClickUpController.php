<?php

namespace App\Http\Controllers;

use App\Jobs\SyncClickUpTaskJob;
use App\Models\ClickUpConnection;
use App\Models\ClickUpTaskSync;
use App\Models\ClickUpUserMapping;
use App\Services\AuditService;
use App\Services\ClickUpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ClickUpController extends Controller
{
    public function __construct(
        protected ClickUpService $clickUpService
    ) {}

    /**
     * Step 1: Initiate Admin ClickUp OAuth 2.0 flow with CSRF state token (ngrok HTTPS compatible)
     */
    public function connect(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403, 'Only Admin / Sales Head can connect ClickUp.');
        }

        if (!$this->clickUpService->isConfigured()) {
            return redirect()->route('integrations.index')
                ->withErrors(['clickup' => 'ClickUp Client ID and Client Secret must be configured in your .env file before connecting.']);
        }

        $state = Str::random(40);
        $redirectUri = $this->clickUpService->resolveRedirectUri($request);

        session(['clickup_oauth_state' => $state]);
        Cache::put('clickup_oauth_state:' . $state, [
            'admin_id' => $user->id,
            'redirect_uri' => $redirectUri,
        ], now()->addMinutes(10));

        return redirect()->away($this->clickUpService->buildAuthorizationUrl($state, $redirectUri));
    }

    /**
     * Step 2: Handle OAuth 2.0 callback, validate CSRF state, exchange code & store encrypted tokens
     */
    public function callback(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        if ($request->filled('error')) {
            $errDesc = trim((string) $request->input('error_description', $request->input('error')));
            return redirect()->route('integrations.index')
                ->withErrors(['clickup' => 'ClickUp authorization denied: ' . $errDesc]);
        }

        $expectedState = session()->pull('clickup_oauth_state');
        $incomingState = (string) $request->input('state', '');
        $cachedState = $incomingState !== '' ? Cache::pull('clickup_oauth_state:' . $incomingState) : null;

        $validSessionState = !empty($expectedState) && $incomingState !== '' && hash_equals($expectedState, $incomingState);
        $validCachedState = empty($expectedState)
            && is_array($cachedState)
            && (int) ($cachedState['admin_id'] ?? 0) === (int) $user->id;

        if (!$validSessionState && !$validCachedState) {
            return redirect()->route('integrations.index')
                ->withErrors(['clickup' => 'Invalid ClickUp OAuth state parameter (CSRF check failed). Please open the CRM via your ngrok HTTPS URL and try connecting again.']);
        }

        $code = (string) $request->input('code', '');
        if ($code === '') {
            return redirect()->route('integrations.index')
                ->withErrors(['clickup' => 'ClickUp authorization was cancelled or missing an authorization code.']);
        }

        try {
            $connection = $this->clickUpService->handleOAuthCallback($code, $user, $request);
            $msg = 'ClickUp connected successfully as ' . ($connection->clickup_username ?: 'Authorized Workspace') . '.';
            if ($connection->hasRegisteredWebhook()) {
                $msg .= ' Webhook registered automatically with HMAC-SHA256 verification.';
            }
            return redirect()->route('integrations.index')->with('success', $msg);
        } catch (\Throwable $e) {
            return redirect()->route('integrations.index')
                ->withErrors(['clickup' => $e->getMessage()]);
        }
    }

    /**
     * Disconnect ClickUp & revoke remote webhook cleanly
     */
    public function disconnect(): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $connection = ClickUpConnection::current();
        if ($connection) {
            $this->clickUpService->disconnect($connection, $user);
        }

        return redirect()->route('integrations.index')->with('success', 'ClickUp integration disconnected and tokens cleared.');
    }

    /**
     * Test live ClickUp API token and Workspace accessibility
     */
    public function testConnection(): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $result = $this->clickUpService->testConnection();

        AuditService::log('clickup_connection_tested', null, null, [
            'success' => (bool) ($result['success'] ?? false),
        ], $user);

        if (request()->wantsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }

        if ($result['success']) {
            return redirect()->route('integrations.index')->with('success', $result['message']);
        }

        return redirect()->route('integrations.index')->withErrors(['clickup' => $result['message']]);
    }

    /**
     * Dynamic AJAX loader for ClickUp Workspace -> Spaces -> Folders -> Lists & Workspace Members
     */
    public function fetchHierarchy(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $type = $request->input('type');
        $parentId = (string) $request->input('parent_id', '');

        try {
            return match ($type) {
                'workspaces' => response()->json(['success' => true, 'items' => $this->clickUpService->getWorkspaces()]),
                'spaces' => response()->json([
                    'success' => true,
                    'items' => $this->clickUpService->getSpaces($parentId),
                    'members' => $this->clickUpService->getWorkspaceMembers($parentId),
                ]),
                'folders' => response()->json([
                    'success' => true,
                    'folders' => $this->clickUpService->getFolders($parentId),
                    'folderless_lists' => $this->clickUpService->getFolderlessLists($parentId),
                ]),
                'lists' => response()->json(['success' => true, 'items' => $this->clickUpService->getListsInFolder($parentId)]),
                'list_details' => response()->json(['success' => true, 'list' => $this->clickUpService->getListDetails($parentId)]),
                default => response()->json(['success' => false, 'message' => 'Invalid hierarchy type.'], 422),
            };
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Save Workspace/Space/Folder/List selection, Event Toggles, Status Mappings & Optional Webhook Registration
     */
    public function saveConfiguration(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $connection = ClickUpConnection::current();
        if (!$connection || !$connection->isConnected()) {
            return redirect()->route('integrations.index')->withErrors(['clickup' => 'Connect ClickUp via OAuth before saving configuration.']);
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

        // Parse per-event toggles and priorities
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

        // Parse ClickUp -> CRM status mappings (enforcing only safe allowed CRM statuses!)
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

        $flashMsg = 'ClickUp workspace hierarchy, event triggers, and status mappings saved.';
        $webhookEndpoint = $this->clickUpService->resolveWebhookEndpointUrl($request);
        $hierarchyChanged = ($previousWorkspaceId !== $connection->workspace_id)
            || ($previousListId !== $connection->list_id)
            || ($connection->webhook_endpoint !== $webhookEndpoint);

        $shouldAutoRegister = $request->boolean('register_webhook')
            || ($this->clickUpService->isPublicHttpsUrl($webhookEndpoint) && (!$connection->hasRegisteredWebhook() || $hierarchyChanged));

        if ($shouldAutoRegister) {
            $whResult = $this->clickUpService->registerWebhook($connection, $webhookEndpoint, $user);
            if (!$whResult['success']) {
                return redirect()->route('integrations.index')->with('info', $flashMsg)->withErrors(['clickup' => $whResult['message']]);
            }
            $flashMsg .= ' ' . $whResult['message'];
        }

        return redirect()->route('integrations.index')->with('success', $flashMsg);
    }

    /**
     * One-click Admin action to register or refresh the ClickUp webhook immediately using existing OAuth tokens
     */
    public function registerWebhook(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $connection = ClickUpConnection::current();
        if (!$connection || !$connection->isConnected()) {
            return redirect()->route('integrations.index')
                ->withErrors(['clickup' => 'Connect ClickUp via OAuth before registering a webhook.']);
        }

        $endpoint = $this->clickUpService->resolveWebhookEndpointUrl($request);
        $result = $this->clickUpService->registerWebhook($connection, $endpoint, $user);

        if ($result['success']) {
            return redirect()->route('integrations.index')->with('success', $result['message']);
        }

        return redirect()->route('integrations.index')->withErrors(['clickup' => $result['message']]);
    }

    /**
     * Save CRM User -> ClickUp Workspace User Mappings for automated task assignment
     */
    public function saveUserMappings(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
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

        return redirect()->route('integrations.index')->with('success', "Saved ClickUp user assignment mappings ({$saved} user(s) mapped).");
    }

    /**
     * Manually retry a failed ClickUp task synchronization via Queue
     */
    public function retrySync(ClickUpTaskSync $sync): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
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
            return redirect()->route('integrations.index')
                ->withErrors(['clickup' => "Retry for task sync #{$sync->id} encountered a ClickUp error: " . $e->getMessage()]);
        }

        return redirect()->route('integrations.index')->with('success', "Queued retry for ClickUp task sync #{$sync->id} ({$sync->task_name}).");
    }

    /**
     * Inbound ClickUp Webhook Endpoint (CSRF-exempt, strictly HMAC-SHA256 X-Signature verified)
     */
    public function handleWebhook(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Signature');

        if (!$this->clickUpService->verifyWebhookSignature($rawBody, $signature)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or missing ClickUp webhook signature.',
            ], 401);
        }

        $payload = $request->json()->all();
        $result = $this->clickUpService->processWebhook($payload);

        return response()->json(array_merge(['success' => true], $result));
    }
}
