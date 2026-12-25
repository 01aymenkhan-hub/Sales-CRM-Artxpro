<?php

namespace App\Services;

use App\Models\IntegrationLog;
use App\Models\Meeting;
use App\Models\User;
use App\Models\UserCalendarConnection;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GoogleCalendarService
{
    public const REQUIRED_SCOPES = [
        UserCalendarConnection::SCOPE_OPENID,
        UserCalendarConnection::SCOPE_USERINFO_EMAIL,
        UserCalendarConnection::SCOPE_USERINFO_PROFILE,
        UserCalendarConnection::SCOPE_CALENDAR_EVENTS,
        UserCalendarConnection::SCOPE_MEET_SPACE_CREATED,
        UserCalendarConnection::SCOPE_MEET_SPACE_READONLY,
    ];

    public const OAUTH_SCOPES = 'openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/userinfo.profile https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/meetings.space.created https://www.googleapis.com/auth/meetings.space.readonly';

    public function isConfigured(): bool
    {
        return !empty(trim((string) config('services.google.client_id')))
            && !empty(trim((string) config('services.google.client_secret')));
    }

    /**
     * @return array<int, string>
     */
    public function getRequestedScopes(): array
    {
        $scopes = self::REQUIRED_SCOPES;

        // Modular future-ready Workspace Drive scopes are ONLY included when explicitly activated
        if (config('services.google.workspace_artifacts_enabled')) {
            foreach ((array) config('services.google.future_workspace_drive_scopes', []) as $extra) {
                if (is_string($extra) && trim($extra) !== '') {
                    $scopes[] = trim($extra);
                }
            }
        }

        return array_values(array_unique($scopes));
    }

    public function resolveRedirectUri(?Request $request = null): string
    {
        $configured = trim((string) config('services.google.redirect_uri', ''));
        $req = $request ?? (app()->bound('request') ? request() : null);

        $isConfiguredPublicHttps = $configured !== ''
            && str_starts_with($configured, 'https://')
            && !str_contains($configured, 'localhost')
            && !str_contains($configured, '127.0.0.1');

        if ($isConfiguredPublicHttps) {
            return $configured;
        }

        if ($req) {
            $forwardedProto = strtolower((string) $req->header('X-Forwarded-Proto', ''));
            $rawHost = trim((string) ($req->header('X-Forwarded-Host') ?: $req->getHost()));
            $host = preg_match('/^[a-z0-9.-]+(?::\d{1,5})?$/i', $rawHost) ? $rawHost : '';
            $isHttpsProxy = $req->isSecure() || $forwardedProto === 'https';
            $isLocalHost = in_array(strtolower($host), ['localhost', '127.0.0.1', '::1', ''], true);

            if ($isHttpsProxy && !$isLocalHost) {
                return 'https://' . rtrim($host, '/') . '/integrations/google/callback';
            }
        }

        return $configured !== '' ? $configured : route('integrations.google.callback');
    }

    public function getAuthUrl(?string $state = null, ?string $redirectUri = null, ?string $loginHint = null): string
    {
        $clientId = trim((string) config('services.google.client_id'));
        $resolvedRedirect = $redirectUri ?: $this->resolveRedirectUri();

        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $resolvedRedirect,
            'response_type' => 'code',
            'scope' => implode(' ', $this->getRequestedScopes()),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
        ];

        if (!empty($state)) {
            $params['state'] = $state;
        }
        if (!empty($loginHint)) {
            $params['login_hint'] = trim($loginHint);
        }

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    }

    public function handleCallback(string $code, User $user, ?string $redirectUri = null): bool
    {
        try {
            $clientId = trim((string) config('services.google.client_id'));
            $clientSecret = trim((string) config('services.google.client_secret'));
            $resolvedRedirect = $redirectUri ?: $this->resolveRedirectUri();

            $response = Http::timeout(20)->asForm()->post('https://oauth2.googleapis.com/token', [
                'code' => $code,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri' => $resolvedRedirect,
                'grant_type' => 'authorization_code',
            ]);

            if (!$response->successful() || empty($response->json('access_token'))) {
                $errCode = (string) ($response->json('error') ?? ('http_' . $response->status()));
                $err = (string) ($response->json('error_description') ?? $response->json('error') ?? 'Token exchange failed');
                Log::error('Google OAuth token exchange failed', ['user_id' => $user->id, 'error' => $errCode]);
                IntegrationLog::create([
                    'service' => 'google_calendar',
                    'event_name' => 'oauth_token_exchange',
                    'status' => 'failure',
                    'payload' => ['user_id' => $user->id],
                    'response' => ['error' => $errCode],
                    'error_message' => $err,
                ]);
                return false;
            }

            $data = $response->json();
            $accessToken = (string) $data['access_token'];
            $expiresIn = (int) ($data['expires_in'] ?? 3600);

            $existing = UserCalendarConnection::where('user_id', $user->id)
                ->where('provider', 'google')
                ->first();
            $refreshToken = !empty($data['refresh_token'])
                ? (string) $data['refresh_token']
                : $existing?->refresh_token;

            // Resolve actually granted scopes from Google token response (or tokeninfo fallback)
            $grantedScopesRaw = trim((string) ($data['scope'] ?? ''));
            if ($grantedScopesRaw === '') {
                $infoRes = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', [
                    'access_token' => $accessToken,
                ]);
                if ($infoRes->successful()) {
                    $grantedScopesRaw = trim((string) $infoRes->json('scope', ''));
                }
            }

            $scopeList = array_values(array_unique(array_filter(preg_split('/[\s,]+/', $grantedScopesRaw) ?: [])));
            $calendarAuthorized = in_array(UserCalendarConnection::SCOPE_CALENDAR_EVENTS, $scopeList, true);
            $meetCreatedAuthorized = in_array(UserCalendarConnection::SCOPE_MEET_SPACE_CREATED, $scopeList, true);
            $meetReadAuthorized = in_array(UserCalendarConnection::SCOPE_MEET_SPACE_READONLY, $scopeList, true);
            $meetAuthorized = $meetCreatedAuthorized && $meetReadAuthorized;
            $reauthRequired = !$calendarAuthorized || !$meetAuthorized || empty($refreshToken);

            $profileResponse = Http::timeout(15)->withToken($accessToken)->get('https://www.googleapis.com/oauth2/v2/userinfo');
            $googleEmail = ($profileResponse->successful() ? ($profileResponse->json('email') ?? null) : null)
                ?: ($existing?->google_email ?: $user->email);

            UserCalendarConnection::updateOrCreate(
                ['user_id' => $user->id, 'provider' => 'google'],
                [
                    'google_email' => $googleEmail,
                    'access_token' => $accessToken,
                    'refresh_token' => $refreshToken,
                    'token_expires_at' => now()->addSeconds($expiresIn),
                    'calendar_id' => $existing?->calendar_id ?: 'primary',
                    'granted_scopes' => implode(' ', $scopeList),
                    'calendar_authorized' => $calendarAuthorized,
                    'calendar_test_status' => $calendarAuthorized ? 'not_tested' : 'error',
                    'calendar_last_error' => $calendarAuthorized ? null : 'Google Calendar events scope was not granted during OAuth authorization.',
                    'meet_authorized' => $meetAuthorized,
                    'meet_test_status' => $meetAuthorized ? 'not_tested' : 'error',
                    'meet_last_error' => $meetAuthorized ? null : 'Google Meet scopes (meetings.space.created / meetings.space.readonly) were not fully granted.',
                    'reauthorization_required' => $reauthRequired,
                    'sync_status' => $calendarAuthorized ? 'connected' : 'error',
                    'last_synced_at' => now(),
                    'last_tested_at' => null,
                    'last_error' => $calendarAuthorized
                        ? ($meetAuthorized ? null : 'Google Calendar scope granted, but Google Meet scopes were not fully granted. Reconnect to grant Meet permissions.')
                        : 'Google Calendar permission was not granted during authorization.',
                    'last_sync_error_code' => $calendarAuthorized ? ($meetAuthorized ? null : 'missing_meet_scopes') : 'missing_calendar_scope',
                ]
            );

            IntegrationLog::create([
                'service' => 'google_calendar',
                'event_name' => 'oauth_connected',
                'status' => 'success',
                'payload' => [
                    'user_id' => $user->id,
                    'google_email' => $googleEmail,
                    'calendar_authorized' => $calendarAuthorized,
                    'meet_authorized' => $meetAuthorized,
                ],
            ]);

            return true;
        } catch (Exception $e) {
            Log::error('Google OAuth Exception: ' . $e->getMessage());
            IntegrationLog::create([
                'service' => 'google_calendar',
                'event_name' => 'oauth_connected',
                'status' => 'failure',
                'payload' => ['user_id' => $user->id],
                'error_message' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function getValidAccessToken(UserCalendarConnection $conn): ?string
    {
        $token = $conn->access_token;
        if (empty($token) || $conn->isExpired()) {
            return $this->refreshAccessToken($conn);
        }

        return $token;
    }

    public function refreshAccessToken(UserCalendarConnection $conn): ?string
    {
        if (empty($conn->refresh_token)) {
            $conn->update([
                'sync_status' => 'error',
                'reauthorization_required' => true,
                'last_sync_error_code' => 'missing_refresh_token',
                'last_error' => 'No refresh token stored. Please reconnect your Google account.',
            ]);
            return null;
        }

        try {
            $response = Http::timeout(20)->asForm()->post('https://oauth2.googleapis.com/token', [
                'client_id' => trim((string) config('services.google.client_id')),
                'client_secret' => trim((string) config('services.google.client_secret')),
                'refresh_token' => $conn->refresh_token,
                'grant_type' => 'refresh_token',
            ]);

            if ($response->successful() && !empty($response->json('access_token'))) {
                $data = $response->json();
                $update = [
                    'access_token' => (string) $data['access_token'],
                    'token_expires_at' => now()->addSeconds((int) ($data['expires_in'] ?? 3600)),
                    'sync_status' => 'connected',
                    'last_error' => null,
                    'last_sync_error_code' => null,
                ];
                if (!empty($data['refresh_token'])) {
                    $update['refresh_token'] = (string) $data['refresh_token'];
                }
                if (!empty($data['scope'])) {
                    $scopes = array_values(array_unique(array_filter(preg_split('/[\s,]+/', (string) $data['scope']) ?: [])));
                    $update['granted_scopes'] = implode(' ', $scopes);
                    $update['calendar_authorized'] = in_array(UserCalendarConnection::SCOPE_CALENDAR_EVENTS, $scopes, true);
                    $update['meet_authorized'] = in_array(UserCalendarConnection::SCOPE_MEET_SPACE_CREATED, $scopes, true)
                        && in_array(UserCalendarConnection::SCOPE_MEET_SPACE_READONLY, $scopes, true);
                    $update['reauthorization_required'] = !$update['calendar_authorized'] || !$update['meet_authorized'];
                }

                $conn->update($update);
                return (string) $data['access_token'];
            }

            $errCode = (string) ($response->json('error') ?? ('http_' . $response->status()));
            $err = (string) ($response->json('error_description') ?? $response->json('error') ?? 'Token refresh failed');
            $isRevoked = in_array($errCode, ['invalid_grant', 'unauthorized_client'], true);

            $conn->update([
                'sync_status' => 'error',
                'reauthorization_required' => $isRevoked ? true : $conn->reauthorization_required,
                'last_sync_error_code' => $errCode,
                'last_error' => $isRevoked
                    ? 'Google authorization expired or was revoked. Click Reconnect Account to authorize again.'
                    : ('Token refresh failed (' . $response->status() . '): ' . $err),
            ]);

            IntegrationLog::create([
                'service' => 'google_calendar',
                'event_name' => 'token_refresh',
                'status' => 'failure',
                'payload' => ['user_id' => $conn->user_id],
                'response' => ['error' => $errCode, 'http_status' => $response->status()],
                'error_message' => $err,
            ]);
        } catch (Exception $e) {
            $conn->update([
                'sync_status' => 'error',
                'last_sync_error_code' => 'network_error',
                'last_error' => $e->getMessage(),
            ]);
            IntegrationLog::create([
                'service' => 'google_calendar',
                'event_name' => 'token_refresh',
                'status' => 'failure',
                'payload' => ['user_id' => $conn->user_id],
                'error_message' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * Securely revoke Google OAuth token upstream (best-effort) and remove local encrypted credentials.
     */
    public function revokeAndDisconnect(UserCalendarConnection $conn): bool
    {
        $tokenToRevoke = $conn->refresh_token ?: $conn->access_token;
        $revoked = false;

        if (!empty($tokenToRevoke)) {
            try {
                $res = Http::timeout(10)->asForm()->post('https://oauth2.googleapis.com/revoke', [
                    'token' => $tokenToRevoke,
                ]);
                $revoked = $res->successful();
            } catch (Exception $e) {
                Log::warning('Google OAuth token revocation request failed (local connection still removed)', [
                    'user_id' => $conn->user_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        IntegrationLog::create([
            'service' => 'google_calendar',
            'event_name' => 'oauth_disconnected',
            'status' => 'success',
            'payload' => ['user_id' => $conn->user_id, 'revoked_upstream' => $revoked],
        ]);

        $conn->delete();

        return true;
    }

    /**
     * Independently verify live Google Calendar API (events.list — covered by calendar.events)
     * and Google Meet REST API v2 (conferenceRecords.list — covered by meetings.space.readonly / meetings.space.created),
     * plus inspect actual live OAuth scopes from tokeninfo without exposing any credentials.
     *
     * Note: Does NOT call calendars.get (which requires broader calendar/calendar.readonly scopes) and
     * does NOT test Google Workspace-only recording/transcription endpoints.
     *
     * @return array{
     *     ok: bool,
     *     message: string,
     *     calendar_ok: bool,
     *     calendar_error: ?string,
     *     meet_ok: bool,
     *     meet_error: ?string,
     *     meet_authorized: bool,
     *     reauth_required: bool,
     *     granted_scopes: array<int, string>,
     *     missing_scopes: array<int, string>
     * }
     */
    public function testConnection(UserCalendarConnection $conn): array
    {
        $token = $this->getValidAccessToken($conn);
        if (!$token) {
            $err = $conn->last_error ?: 'Unable to obtain a valid Google access token. Please reconnect your Google account.';
            $conn->update([
                'calendar_test_status' => 'error',
                'calendar_last_error' => $err,
                'meet_test_status' => 'error',
                'meet_last_error' => $err,
                'last_tested_at' => now(),
            ]);

            return [
                'ok' => false,
                'message' => $err,
                'calendar_ok' => false,
                'calendar_error' => $err,
                'meet_ok' => false,
                'meet_error' => $err,
                'meet_authorized' => false,
                'reauth_required' => true,
                'granted_scopes' => $conn->granted_scopes_list,
                'missing_scopes' => $conn->missing_required_scopes,
            ];
        }

        // Step 1: Inspect live tokeninfo scopes so we never trust stale stored scope flags
        $grantedScopes = $conn->granted_scopes_list;
        try {
            $infoRes = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', ['access_token' => $token]);
            if ($infoRes->successful() && $infoRes->json('scope')) {
                $grantedScopes = array_values(array_unique(array_filter(
                    preg_split('/[\s,]+/', (string) $infoRes->json('scope')) ?: []
                )));
                $conn->granted_scopes = implode(' ', $grantedScopes);
            }
        } catch (Exception $e) {
            // Proceed to live endpoint verification; tokeninfo failure shouldn't mask actual API tests
        }

        $hasCalendarScope = in_array(UserCalendarConnection::SCOPE_CALENDAR_EVENTS, $grantedScopes, true);
        $hasMeetCreatedScope = in_array(UserCalendarConnection::SCOPE_MEET_SPACE_CREATED, $grantedScopes, true);
        $hasMeetReadScope = in_array(UserCalendarConnection::SCOPE_MEET_SPACE_READONLY, $grantedScopes, true);
        $hasMeetScopes = $hasMeetCreatedScope && $hasMeetReadScope;

        // Step 2: Independently test Google Calendar API using events.list (covered by calendar.events)
        $calendarOk = false;
        $calendarError = null;
        $calendarErrCode = null;
        $calendarNeedsReauth = !$hasCalendarScope;

        try {
            $calendarId = urlencode($conn->calendar_id ?: 'primary');
            $calUrl = "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events?" . http_build_query([
                'maxResults' => 1,
                'singleEvents' => 'true',
                'timeMin' => now()->toRfc3339String(),
            ]);

            $calRes = Http::timeout(15)->withToken($token)->get($calUrl);
            if ($calRes->status() === 401) {
                $newToken = $this->refreshAccessToken($conn);
                if ($newToken) {
                    $token = $newToken;
                    $calRes = Http::timeout(15)->withToken($token)->get($calUrl);
                }
            }
            if (in_array($calRes->status(), [429, 503], true)) {
                usleep(300000);
                $calRes = Http::timeout(15)->withToken($token)->get($calUrl);
            }

            if ($calRes->successful()) {
                $calendarOk = true;
            } else {
                $calendarErrCode = $this->extractGoogleErrorCode($calRes->json(), $calRes->status());
                $calendarError = $this->formatGoogleApiError('Google Calendar (events.list)', $calRes->json(), $calRes->status());
                $calendarNeedsReauth = $calendarNeedsReauth || $this->isScopeOrAuthError($calRes->json(), $calRes->status());
            }

            IntegrationLog::create([
                'service' => 'google_calendar',
                'event_name' => 'connection_test_events_list',
                'status' => $calendarOk ? 'success' : 'failure',
                'payload' => ['user_id' => $conn->user_id, 'endpoint' => 'calendar.v3.events.list'],
                'response' => ['http_status' => $calRes->status(), 'error_code' => $calendarErrCode],
                'error_message' => $calendarError,
            ]);
        } catch (Exception $e) {
            $calendarErrCode = 'network_error';
            $calendarError = 'Google Calendar test error: ' . $e->getMessage();
        }

        // Step 3: Independently test Google Meet REST API v2 using conferenceRecords.list (covered by meetings.space.readonly)
        // Does NOT test Workspace-only recordings/transcripts endpoints.
        $meetOk = false;
        $meetError = null;
        $meetErrCode = null;
        $meetNeedsReauth = !$hasMeetScopes;

        try {
            $meetUrl = 'https://meet.googleapis.com/v2/conferenceRecords?' . http_build_query(['pageSize' => 1]);
            $meetRes = Http::timeout(15)->withToken($token)->get($meetUrl);

            if ($meetRes->status() === 401) {
                $newToken = $this->refreshAccessToken($conn);
                if ($newToken) {
                    $token = $newToken;
                    $meetRes = Http::timeout(15)->withToken($token)->get($meetUrl);
                }
            }
            if (in_array($meetRes->status(), [429, 503], true)) {
                usleep(300000);
                $meetRes = Http::timeout(15)->withToken($token)->get($meetUrl);
            }

            if ($meetRes->successful()) {
                $meetOk = true;
            } else {
                $meetErrCode = $this->extractGoogleErrorCode($meetRes->json(), $meetRes->status());
                $meetError = $this->formatGoogleApiError('Google Meet API (conferenceRecords.list)', $meetRes->json(), $meetRes->status());
                $meetNeedsReauth = $meetNeedsReauth || $this->isScopeOrAuthError($meetRes->json(), $meetRes->status());
            }

            IntegrationLog::create([
                'service' => 'google_meet',
                'event_name' => 'connection_test_conference_records',
                'status' => $meetOk ? 'success' : 'failure',
                'payload' => ['user_id' => $conn->user_id, 'endpoint' => 'meet.v2.conferenceRecords.list'],
                'response' => ['http_status' => $meetRes->status(), 'error_code' => $meetErrCode],
                'error_message' => $meetError,
            ]);
        } catch (Exception $e) {
            $meetErrCode = 'network_error';
            $meetError = 'Google Meet API test error: ' . $e->getMessage();
        }

        // Step 4: Persist strictly factual independent statuses
        $reauthRequired = $calendarNeedsReauth || $meetNeedsReauth || empty($conn->refresh_token);
        $combinedErrors = array_values(array_filter([$calendarError, $meetError]));
        $overallSyncStatus = $calendarOk ? 'connected' : 'error';

        $conn->fill([
            'granted_scopes' => implode(' ', $grantedScopes),
            'calendar_authorized' => $hasCalendarScope && $calendarOk,
            'calendar_test_status' => $calendarOk ? 'verified' : 'error',
            'calendar_last_error' => $calendarError,
            'meet_authorized' => $hasMeetScopes && $meetOk,
            'meet_test_status' => $meetOk ? 'verified' : 'error',
            'meet_last_error' => $meetError,
            'reauthorization_required' => $reauthRequired,
            'sync_status' => $overallSyncStatus,
            'last_tested_at' => now(),
            'last_synced_at' => $calendarOk ? now() : $conn->last_synced_at,
            'last_error' => !empty($combinedErrors) ? implode(' | ', $combinedErrors) : null,
            'last_sync_error_code' => $calendarErrCode ?: $meetErrCode,
        ])->save();

        $email = $conn->google_email ?: 'Google Account';
        $allOk = $calendarOk && $meetOk && !$reauthRequired;

        if ($allOk) {
            $msg = "Google Calendar & Google Meet verified successfully ({$email}). Both live API checks passed.";
        } elseif ($calendarOk && !$meetOk) {
            $msg = "Google Calendar verified ({$email}), but Google Meet API check failed: {$meetError}";
        } elseif (!$calendarOk && $meetOk) {
            $msg = "Google Meet API verified ({$email}), but Google Calendar check failed: {$calendarError}";
        } else {
            $msg = 'Google connection test failed: ' . implode(' | ', $combinedErrors);
        }

        return [
            'ok' => $allOk,
            'message' => $msg,
            'calendar_ok' => $calendarOk,
            'calendar_error' => $calendarError,
            'meet_ok' => $meetOk,
            'meet_error' => $meetError,
            'meet_authorized' => $hasMeetScopes && $meetOk,
            'reauth_required' => $reauthRequired,
            'granted_scopes' => $grantedScopes,
            'missing_scopes' => $conn->missing_required_scopes,
        ];
    }

    protected function extractGoogleErrorCode(?array $json, int $httpStatus): string
    {
        if ($httpStatus === 429) {
            return 'rate_limited';
        }
        $reason = $json['error']['errors'][0]['reason']
            ?? $json['error']['details'][0]['reason']
            ?? $json['error']['status']
            ?? null;

        return is_string($reason) && $reason !== '' ? strtolower($reason) : ('http_' . $httpStatus);
    }

    protected function isScopeOrAuthError(?array $json, int $httpStatus): bool
    {
        if ($httpStatus === 401) {
            return true;
        }
        if ($httpStatus !== 403) {
            return false;
        }
        $raw = strtolower(json_encode($json ?? []));
        // SERVICE_DISABLED / accessNotConfigured means API needs enabling in GCP Console, not missing user OAuth consent
        if (str_contains($raw, 'service_disabled') || str_contains($raw, 'accessnotconfigured') || str_contains($raw, 'has not been used in project')) {
            return false;
        }
        return str_contains($raw, 'insufficient') || str_contains($raw, 'scope') || str_contains($raw, 'permission');
    }

    protected function formatGoogleApiError(string $label, ?array $json, int $httpStatus): string
    {
        $rawMsg = (string) ($json['error']['message'] ?? ('HTTP ' . $httpStatus));
        $rawJson = strtolower(json_encode($json ?? []));

        if (str_contains($rawJson, 'service_disabled') || str_contains($rawJson, 'accessnotconfigured') || str_contains($rawJson, 'has not been used in project')) {
            return "{$label}: API is not enabled in your Google Cloud project. Enable it in Google Cloud Console -> APIs & Services -> Library. ({$rawMsg})";
        }
        if (str_contains($rawJson, 'insufficient') || str_contains($rawJson, 'insufficientpermissions')) {
            return "{$label}: Insufficient OAuth scopes on this token. Click Reconnect Account to grant updated permissions. ({$rawMsg})";
        }

        return "{$label} failed (HTTP {$httpStatus}): {$rawMsg}";
    }

    /**
     * Resolve the single primary meeting organizer + their active Google Calendar connection.
     * Ensures ONE authoritative Calendar event + ONE unique Google Meet link is created,
     * with all other participants (Sales Head, Sales Person, Client, Invitees) added as attendees.
     *
     * @return array{user: ?User, connection: ?UserCalendarConnection, slot: string}
     */
    public function resolveOrganizerConnection(Meeting $meeting): array
    {
        $meeting->loadMissing(['organizer.calendarConnection', 'salesPerson.calendarConnection', 'closer.calendarConnection', 'salesHead.calendarConnection', 'bookedBy.calendarConnection']);

        // 1. Respect existing organizer on updates/reschedules so we PATCH the exact same event & preserve Meet link
        if ($meeting->organizer && $meeting->organizer->calendarConnection?->isUsableForOnlineMeetings()) {
            $slot = ($meeting->salesHead && $meeting->organizer->id === $meeting->salesHead->id) ? 'saleshead' : 'closer';
            return [
                'user' => $meeting->organizer,
                'connection' => $meeting->organizer->calendarConnection,
                'slot' => $slot,
            ];
        }

        // 2. Assigned Sales Person (standard organizer)
        $salesPerson = $meeting->salesPerson ?? $meeting->closer;
        if ($salesPerson && $salesPerson->calendarConnection?->isUsableForOnlineMeetings()) {
            return [
                'user' => $salesPerson,
                'connection' => $salesPerson->calendarConnection,
                'slot' => 'closer',
            ];
        }

        // 3. Mandatory Sales Head fallback
        if ($meeting->salesHead && $meeting->salesHead->calendarConnection?->isUsableForOnlineMeetings()) {
            return [
                'user' => $meeting->salesHead,
                'connection' => $meeting->salesHead->calendarConnection,
                'slot' => 'saleshead',
            ];
        }

        // 4. Booking user fallback
        if ($meeting->bookedBy && $meeting->bookedBy->calendarConnection?->isUsableForOnlineMeetings()) {
            return [
                'user' => $meeting->bookedBy,
                'connection' => $meeting->bookedBy->calendarConnection,
                'slot' => 'booker',
            ];
        }

        return [
            'user' => $salesPerson ?? $meeting->salesHead ?? $meeting->bookedBy,
            'connection' => null,
            'slot' => 'closer',
        ];
    }

    /**
     * Validate whether the organizer(s) for a proposed online meeting have a usable Google connection.
     *
     * @return array{ok: bool, organizer: ?User, connection: ?UserCalendarConnection, message: ?string}
     */
    public function validateOrganizerForOnlineBooking(?User $salesPerson, ?User $salesHead): array
    {
        $salesPerson?->loadMissing('calendarConnection');
        $salesHead?->loadMissing('calendarConnection');

        if ($salesPerson && $salesPerson->calendarConnection?->isUsableForOnlineMeetings()) {
            return ['ok' => true, 'organizer' => $salesPerson, 'connection' => $salesPerson->calendarConnection, 'message' => null];
        }

        if ($salesHead && $salesHead->calendarConnection?->isUsableForOnlineMeetings()) {
            return ['ok' => true, 'organizer' => $salesHead, 'connection' => $salesHead->calendarConnection, 'message' => null];
        }

        $targetName = $salesPerson?->clean_name ?: ($salesHead?->clean_name ?: 'the meeting organizer');
        return [
            'ok' => false,
            'organizer' => $salesPerson ?? $salesHead,
            'connection' => null,
            'message' => "Google Account required for online Google Meet meetings: {$targetName} (or Sales Head) must connect their Google Account in Integrations first.",
        ];
    }

    /**
     * Synchronize a meeting (Online Google Meet OR Physical) with Google Calendar.
     * - For Online Google Meet meetings, automatically provisions a unique Google Meet link via
     *   conferenceData.createRequest (conferenceDataVersion=1) and preserves it on reschedules.
     * - Sends Google Calendar invitations to all attendees (sendUpdates=all).
     * - Prevents duplicate events & duplicate Meet links via deterministic requestId and event PATCHing.
     */
    public function syncMeeting(Meeting $meeting): bool
    {
        $meeting->load(['lead', 'invitees', 'salesPerson', 'closer', 'salesHead', 'organizer', 'bookedBy']);

        $resolved = $this->resolveOrganizerConnection($meeting);
        $organizer = $resolved['user'];
        $conn = $resolved['connection'];
        $slot = $resolved['slot'];

        if (!$conn) {
            $errMsg = 'No connected Google Account available for the meeting organizer or Sales Head.';
            $updates = [
                'google_sync_status' => 'failed',
                'google_sync_error' => $errMsg,
            ];
            if ($meeting->isGoogleMeet() && empty($meeting->google_meet_url)) {
                $updates['google_meet_status'] = 'failed';
                $updates['google_meet_error'] = $errMsg;
            }
            $meeting->update($updates);

            IntegrationLog::create([
                'service' => 'google_calendar',
                'event_name' => 'meeting_sync',
                'status' => 'failure',
                'payload' => ['meeting_id' => $meeting->id, 'meeting_mode' => $meeting->meeting_mode],
                'error_message' => $errMsg,
            ]);

            return false;
        }

        // Persist actual connected organizer_user_id and deterministic requestId BEFORE calling Google API
        $needsSave = false;
        if ($organizer && (int) $meeting->organizer_user_id !== (int) $organizer->id) {
            $meeting->organizer_user_id = $organizer->id;
            $needsSave = true;
        }
        if ($meeting->isGoogleMeet() && empty($meeting->google_meet_request_id)) {
            $meeting->google_meet_request_id = 'artxpro-meeting-' . $meeting->id;
            $needsSave = true;
        }
        if ($needsSave) {
            $meeting->save();
        }

        $existingEventId = match ($slot) {
            'saleshead' => $meeting->google_event_id_saleshead ?: $meeting->google_event_id_closer,
            'booker' => $meeting->google_event_id_booker ?: $meeting->google_event_id_closer,
            default => $meeting->google_event_id_closer ?: $meeting->google_event_id_saleshead,
        };

        $result = $this->createOrUpdateEvent($conn, $meeting, $existingEventId);

        if (!$result['ok']) {
            $meeting->google_sync_status = 'failed';
            $meeting->google_sync_error = $result['error'] ?? 'Google Calendar event sync failed.';
            if ($meeting->isGoogleMeet() && empty($meeting->google_meet_url)) {
                $meeting->google_meet_status = 'failed';
                $meeting->google_meet_error = $meeting->google_sync_error;
            }
            $meeting->save();

            IntegrationLog::create([
                'service' => 'google_calendar',
                'event_name' => 'meeting_sync',
                'status' => 'failure',
                'payload' => [
                    'meeting_id' => $meeting->id,
                    'organizer_id' => $organizer?->id,
                    'meeting_mode' => $meeting->meeting_mode,
                ],
                'error_message' => $meeting->google_sync_error,
            ]);

            return false;
        }

        // Store primary Calendar Event ID
        if ($slot === 'saleshead') {
            $meeting->google_event_id_saleshead = $result['event_id'];
        } elseif ($slot === 'booker') {
            $meeting->google_event_id_booker = $result['event_id'];
        } else {
            $meeting->google_event_id_closer = $result['event_id'];
        }

        $meeting->google_sync_status = 'synced';
        $meeting->google_sync_error = null;
        if (!empty($result['html_link'])) {
            $meeting->google_calendar_html_link = $result['html_link'];
        }

        // Store Google Meet conference data when provisioned
        if ($meeting->isGoogleMeet()) {
            if (!empty($result['meet_url'])) {
                $meeting->meeting_provider = Meeting::PROVIDER_GOOGLE_MEET;
                $meeting->google_meet_url = $result['meet_url'];
                $meeting->google_meet_code = $result['meet_code'] ?: Meeting::extractMeetCodeFromUrl($result['meet_url']);
                $meeting->google_meet_conference_id = $result['conference_id'] ?: $meeting->google_meet_conference_id;
                $meeting->google_meet_status = 'created';
                $meeting->google_meet_error = null;
            } elseif (($result['conference_status'] ?? null) === 'pending') {
                $meeting->google_meet_status = 'creating';
                $meeting->google_meet_error = 'Google Meet conference creation is still pending asynchronously. Click Retry Sync in a moment.';
            } elseif (empty($meeting->google_meet_url)) {
                $meeting->google_meet_status = 'failed';
                $meeting->google_meet_error = $result['conference_error'] ?: 'Google Calendar event was created, but Google did not return a Meet link.';
            }
        }

        $meeting->save();

        IntegrationLog::create([
            'service' => 'google_calendar',
            'event_name' => $meeting->isGoogleMeet() ? 'calendar_and_meet_sync' : 'meeting_sync',
            'status' => 'success',
            'payload' => [
                'meeting_id' => $meeting->id,
                'organizer_id' => $organizer?->id,
                'meeting_mode' => $meeting->meeting_mode,
                'event_id' => $result['event_id'],
                'meet_status' => $meeting->google_meet_status,
                'has_meet_url' => !empty($meeting->google_meet_url),
            ],
        ]);

        return true;
    }

    /**
     * Cancel / remove the Google Calendar event when a meeting is cancelled in CRM.
     */
    public function cancelMeetingEvent(Meeting $meeting): bool
    {
        $meeting->loadMissing(['organizer.calendarConnection', 'salesPerson.calendarConnection', 'salesHead.calendarConnection', 'bookedBy.calendarConnection']);

        $candidates = [
            ['conn' => $meeting->organizer?->calendarConnection, 'event_id' => $meeting->google_event_id_closer ?: ($meeting->google_event_id_saleshead ?: $meeting->google_event_id_booker)],
            ['conn' => $meeting->salesPerson?->calendarConnection, 'event_id' => $meeting->google_event_id_closer],
            ['conn' => $meeting->salesHead?->calendarConnection, 'event_id' => $meeting->google_event_id_saleshead],
            ['conn' => $meeting->bookedBy?->calendarConnection, 'event_id' => $meeting->google_event_id_booker],
        ];

        $deletedKeys = [];
        $ok = true;

        foreach ($candidates as $item) {
            $conn = $item['conn'];
            $eventId = $item['event_id'];
            if (!$conn || !$eventId || !$conn->isUsableForOnlineMeetings()) {
                continue;
            }
            $dedupeKey = $conn->id . ':' . $eventId;
            if (isset($deletedKeys[$dedupeKey])) {
                continue;
            }
            $deletedKeys[$dedupeKey] = true;

            $token = $this->getValidAccessToken($conn);
            if (!$token) {
                $ok = false;
                continue;
            }

            $calendarId = urlencode($conn->calendar_id ?: 'primary');
            $url = "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events/" . urlencode($eventId) . '?sendUpdates=all';

            try {
                $res = Http::timeout(15)->withToken($token)->delete($url);
                if ($res->status() === 401) {
                    $newToken = $this->refreshAccessToken($conn);
                    if ($newToken) {
                        $res = Http::timeout(15)->withToken($newToken)->delete($url);
                    }
                }
                // 204 No Content or 410 Gone (already deleted) are both clean success states
                if (!$res->successful() && $res->status() !== 410 && $res->status() !== 404) {
                    $ok = false;
                    Log::warning('Google Calendar event cancellation failed', [
                        'meeting_id' => $meeting->id,
                        'http_status' => $res->status(),
                    ]);
                } else {
                    $conn->update(['last_synced_at' => now()]);
                }
            } catch (Exception $e) {
                $ok = false;
                Log::warning('Google Calendar event cancellation exception: ' . $e->getMessage());
            }
        }

        if (!empty($deletedKeys)) {
            IntegrationLog::create([
                'service' => 'google_calendar',
                'event_name' => 'meeting_cancelled',
                'status' => $ok ? 'success' : 'failure',
                'payload' => ['meeting_id' => $meeting->id],
            ]);
        }

        return $ok;
    }

    /**
     * Create or update a Google Calendar event (with conferenceDataVersion=1 for Google Meet).
     * Handles async conferenceData pending status cleanly without creating duplicate events.
     *
     * @return array{ok: bool, event_id: ?string, html_link: ?string, meet_url: ?string, meet_code: ?string, conference_id: ?string, conference_status: ?string, conference_error: ?string, error: ?string}
     */
    protected function createOrUpdateEvent(
        UserCalendarConnection $conn,
        Meeting $meeting,
        ?string $existingEventId = null
    ): array {
        $token = $this->getValidAccessToken($conn);
        if (!$token) {
            return $this->eventFailure($conn->last_error ?: 'Unable to refresh Google OAuth token.');
        }

        $salesPerson = $meeting->salesPerson ?? $meeting->closer;
        $businessName = $meeting->lead?->business_name ?? 'Client';
        $cleanTitle = trim((string) $meeting->title);
        $eventSummary = ($cleanTitle !== '' && stripos($cleanTitle, $businessName) === false)
            ? "{$cleanTitle} — {$businessName}"
            : ($cleanTitle ?: "Meeting — {$businessName}");

        $modeLabel = $meeting->isPhysical()
            ? 'Physical Meeting'
            : ($meeting->isLegacyZoom() ? 'Online Meeting (Zoom)' : 'Online Meeting (Google Meet)');

        $contactLine = e((string) ($meeting->lead?->client_name ?? 'N/A'))
            . ($meeting->lead?->phone ? ' (' . e($meeting->lead->phone) . ')' : '');

        // Ordered Participant List: Sales Head at top with position, then Sales Person, then Invited Members (email + position)
        $attendeeLines = [];
        if ($meeting->salesHead) {
            $attendeeLines[] = '• ' . e($meeting->salesHead->clean_name) . ' — <i>Sales Head</i>'
                . ($meeting->salesHead->email ? ' (' . e($meeting->salesHead->email) . ')' : '');
        }
        if ($salesPerson && (!$meeting->salesHead || $salesPerson->id !== $meeting->salesHead->id)) {
            $attendeeLines[] = '• ' . e($salesPerson->clean_name) . ' — <i>Sales Person</i>'
                . ($salesPerson->email ? ' (' . e($salesPerson->email) . ')' : '');
        }
        foreach ($meeting->invitees as $invitee) {
            if (empty($invitee->email)) {
                continue;
            }
            $pos = trim((string) ($invitee->role_label ?: 'Team Member'));
            $invLabel = !empty($invitee->name)
                ? e($invitee->name) . ' (' . e($invitee->email) . ')'
                : e($invitee->email);
            $attendeeLines[] = '• ' . $invLabel . ' — <i>' . e($pos) . '</i>';
        }
        if ($meeting->lead?->client_name || $meeting->lead?->email) {
            $clientPos = $meeting->lead?->designation ?: 'Client';
            $clientLabel = e($meeting->lead?->client_name ?: $businessName)
                . ($meeting->lead?->email ? ' (' . e($meeting->lead->email) . ')' : '');
            $attendeeLines[] = '• ' . $clientLabel . ' — <i>' . e($clientPos) . '</i>';
        }

        $descLines = [
            '<b>SalesCRM ArtxPro</b> · ' . e($modeLabel),
            '',
            '<b>Client:</b> ' . e($businessName),
            '<b>Contact:</b> ' . $contactLine,
        ];

        $location = null;
        if ($meeting->isPhysical()) {
            $location = trim($meeting->location_address . ($meeting->location_details ? ' (' . $meeting->location_details . ')' : ''));
            $locHtml = e($location);
            if ($meeting->effective_maps_url) {
                $locHtml .= ' · <a href="' . e($meeting->effective_maps_url) . '">Open in Google Maps</a>';
            }
            $descLines[] = '<b>Location:</b> ' . $locHtml;
        } elseif ($meeting->isLegacyZoom() && $meeting->zoom_join_url) {
            $location = $meeting->zoom_join_url;
            $descLines[] = '<b>Meeting Link:</b> <a href="' . e($meeting->zoom_join_url) . '">Join Meeting</a>';
        } elseif (!empty($meeting->google_meet_url)) {
            $descLines[] = '<b>Google Meet:</b> <a href="' . e($meeting->google_meet_url) . '">Join Google Meet</a>';
        }

        if (!empty($attendeeLines)) {
            $descLines[] = '';
            $descLines[] = '<b>Attendees:</b><br>' . implode('<br>', $attendeeLines);
        }

        $descLines[] = '';
        $descLines[] = '<b>Agenda:</b><br>' . nl2br(e(trim((string) ($meeting->agenda ?: 'Sales Consultation'))));
        $description = implode('<br>', $descLines);

        $payload = [
            'summary' => $eventSummary,
            'description' => $description,
            'start' => [
                'dateTime' => $meeting->scheduled_start_utc->toRfc3339String(),
                'timeZone' => $meeting->client_timezone ?: 'Asia/Karachi',
            ],
            'end' => [
                'dateTime' => $meeting->scheduled_end_utc->toRfc3339String(),
                'timeZone' => $meeting->client_timezone ?: 'Asia/Karachi',
            ],
            'extendedProperties' => [
                'private' => [
                    'crm_meeting_id' => (string) $meeting->id,
                    'crm_source' => 'salescrm_artxpro',
                ],
            ],
        ];

        if ($location) {
            $payload['location'] = $location;
        }

        // Request Google Meet conference generation ONLY for Google Meet online meetings that don't yet have a link.
        // Preserves existing Meet links untouched during rescheduling!
        $requestingMeetConference = $meeting->isGoogleMeet() && empty($meeting->google_meet_url);
        if ($requestingMeetConference) {
            $payload['conferenceData'] = [
                'createRequest' => [
                    'requestId' => $meeting->google_meet_request_id ?: ('artxpro-meeting-' . $meeting->id),
                    'conferenceSolutionKey' => [
                        'type' => 'hangoutsMeet',
                    ],
                ],
            ];
        }

        // Ordered & deduplicated attendees: Sales Head first (top), Sales Person, Invited Members (with position), then Client
        $rawAttendees = [];

        if ($meeting->salesHead?->email) {
            $rawAttendees[] = [
                'email' => $meeting->salesHead->email,
                'displayName' => $meeting->salesHead->clean_name . ' (Sales Head)',
            ];
        }

        if ($salesPerson?->email) {
            $rawAttendees[] = [
                'email' => $salesPerson->email,
                'displayName' => $salesPerson->clean_name . ' (Sales Person)',
            ];
        }

        foreach ($meeting->invitees as $invitee) {
            if (!empty($invitee->email)) {
                $pos = trim((string) ($invitee->role_label ?: 'Team Member'));
                $base = !empty($invitee->name) ? trim((string) $invitee->name) : trim((string) $invitee->email);
                $rawAttendees[] = [
                    'email' => $invitee->email,
                    'displayName' => "{$base} ({$pos})",
                ];
            }
        }

        if ($meeting->lead?->email) {
            $clientBase = $meeting->lead->client_name ?: $meeting->lead->business_name;
            $clientPos = $meeting->lead->designation ?: 'Client';
            $rawAttendees[] = [
                'email' => $meeting->lead->email,
                'displayName' => "{$clientBase} ({$clientPos})",
            ];
        }

        $deduped = [];
        foreach ($rawAttendees as $att) {
            $key = strtolower(trim($att['email']));
            if ($key !== '' && !isset($deduped[$key])) {
                $deduped[$key] = $att;
            }
        }
        $payload['attendees'] = array_values($deduped);

        $calendarId = urlencode($conn->calendar_id ?: 'primary');
        $query = http_build_query([
            'conferenceDataVersion' => 1,
            'sendUpdates' => 'all',
        ]);

        $url = $existingEventId
            ? "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events/" . urlencode($existingEventId) . "?{$query}"
            : "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events?{$query}";

        try {
            $response = $this->sendCalendarRequest($token, $existingEventId ? 'patch' : 'post', $url, $payload);

            // Auto-refresh token once on 401
            if ($response->status() === 401) {
                $newToken = $this->refreshAccessToken($conn);
                if ($newToken) {
                    $token = $newToken;
                    $response = $this->sendCalendarRequest($token, $existingEventId ? 'patch' : 'post', $url, $payload);
                }
            }

            // Transient rate-limit / 503 single backoff retry
            if (in_array($response->status(), [429, 503], true)) {
                usleep(350000);
                $response = $this->sendCalendarRequest($token, $existingEventId ? 'patch' : 'post', $url, $payload);
            }

            // If PATCH returned 404 (event deleted manually in Google Calendar), re-create cleanly once
            if ($existingEventId && $response->status() === 404) {
                $createUrl = "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events?{$query}";
                $response = $this->sendCalendarRequest($token, 'post', $createUrl, $payload);
            }

            if (!$response->successful()) {
                $errMsg = (string) ($response->json('error.message') ?? ('Google Calendar API error (HTTP ' . $response->status() . ')'));
                if ($response->status() === 403) {
                    $conn->update([
                        'sync_status' => 'error',
                        'reauthorization_required' => true,
                        'last_sync_error_code' => 'insufficient_permissions',
                        'last_error' => $errMsg,
                    ]);
                } elseif ($response->status() === 429) {
                    $conn->update([
                        'last_sync_error_code' => 'rate_limited',
                        'last_error' => 'Google Calendar API rate limit reached. Please retry in a moment.',
                    ]);
                }
                Log::warning('Google Calendar Event Sync Failed', ['meeting_id' => $meeting->id, 'status' => $response->status()]);
                return $this->eventFailure($errMsg);
            }

            $eventData = $response->json() ?? [];
            $eventId = (string) ($eventData['id'] ?? $existingEventId ?? '');
            $conference = $this->extractConferenceInfo($eventData);

            // Handle asynchronous conference creation (`statusCode === 'pending'`) safely without creating duplicates
            if ($requestingMeetConference && empty($conference['meet_url']) && $conference['status'] === 'pending' && $eventId !== '') {
                $getUrl = "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events/" . urlencode($eventId);
                for ($attempt = 0; $attempt < 3; $attempt++) {
                    usleep(250000);
                    $pollRes = Http::timeout(15)->withToken($token)->get($getUrl);
                    if ($pollRes->successful()) {
                        $eventData = $pollRes->json() ?? $eventData;
                        $conference = $this->extractConferenceInfo($eventData);
                        if (!empty($conference['meet_url']) || $conference['status'] !== 'pending') {
                            break;
                        }
                    }
                }
            }

            $conn->update([
                'last_synced_at' => now(),
                'last_error' => null,
                'last_sync_error_code' => null,
                'sync_status' => 'connected',
            ]);

            return [
                'ok' => true,
                'event_id' => $eventId ?: null,
                'html_link' => $eventData['htmlLink'] ?? null,
                'meet_url' => $conference['meet_url'] ?: $meeting->google_meet_url,
                'meet_code' => $conference['meet_code'] ?: $meeting->google_meet_code,
                'conference_id' => $conference['conference_id'] ?: $meeting->google_meet_conference_id,
                'conference_status' => $conference['status'],
                'conference_error' => $conference['error'],
                'error' => null,
            ];
        } catch (Exception $e) {
            Log::warning('Google Calendar Event Sync Exception: ' . $e->getMessage());
            return $this->eventFailure($e->getMessage());
        }
    }

    protected function sendCalendarRequest(string $token, string $method, string $url, array $payload)
    {
        $http = Http::timeout(20)->withToken($token);
        return $method === 'patch'
            ? $http->patch($url, $payload)
            : $http->post($url, $payload);
    }

    /**
     * Extract Google Meet join URI, conference code, and async creation status from Google Calendar event payload.
     *
     * @return array{meet_url: ?string, meet_code: ?string, conference_id: ?string, status: ?string, error: ?string}
     */
    protected function extractConferenceInfo(array $eventData): array
    {
        $meetUrl = !empty($eventData['hangoutLink']) ? trim((string) $eventData['hangoutLink']) : null;
        $confData = is_array($eventData['conferenceData'] ?? null) ? $eventData['conferenceData'] : [];

        if (!$meetUrl && !empty($confData['entryPoints']) && is_array($confData['entryPoints'])) {
            foreach ($confData['entryPoints'] as $entry) {
                if (($entry['entryPointType'] ?? null) === 'video' && !empty($entry['uri'])) {
                    $meetUrl = trim((string) $entry['uri']);
                    break;
                }
            }
        }

        $conferenceId = !empty($confData['conferenceId']) ? (string) $confData['conferenceId'] : null;
        $meetCode = Meeting::extractMeetCodeFromUrl($meetUrl) ?: $conferenceId;
        $statusCode = $confData['createRequest']['status']['statusCode'] ?? ($meetUrl ? 'success' : null);

        $error = null;
        if ($statusCode === 'failure') {
            $error = 'Google Calendar reported conference creation failure for this event.';
        }

        return [
            'meet_url' => $meetUrl,
            'meet_code' => $meetCode,
            'conference_id' => $conferenceId,
            'status' => $statusCode,
            'error' => $error,
        ];
    }

    protected function eventFailure(string $error): array
    {
        return [
            'ok' => false,
            'event_id' => null,
            'html_link' => null,
            'meet_url' => null,
            'meet_code' => null,
            'conference_id' => null,
            'conference_status' => 'failure',
            'conference_error' => $error,
            'error' => $error,
        ];
    }
}
