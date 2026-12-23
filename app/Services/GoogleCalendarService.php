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
    public const OAUTH_SCOPES = 'openid email profile https://www.googleapis.com/auth/calendar.events';

    public function isConfigured(): bool
    {
        return !empty(trim((string) config('services.google.client_id')))
            && !empty(trim((string) config('services.google.client_secret')));
    }

    /**
     * Resolve the exact Google OAuth Redirect URI.
     * Honors explicit HTTPS GOOGLE_REDIRECT_URI from .env (e.g., ngrok or production),
     * or automatically adapts to an active ngrok HTTPS reverse proxy host.
     */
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

    /**
     * Generate Google OAuth 2.0 authorization URL with offline refresh token & CSRF state
     */
    public function getAuthUrl(?string $state = null, ?string $redirectUri = null): string
    {
        $clientId = trim((string) config('services.google.client_id'));
        $resolvedRedirect = $redirectUri ?: $this->resolveRedirectUri();

        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $resolvedRedirect,
            'response_type' => 'code',
            'scope' => self::OAUTH_SCOPES,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
        ];

        if (!empty($state)) {
            $params['state'] = $state;
        }

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    }

    /**
     * Handle OAuth callback code, preserve existing refresh token on reconnect, and store encrypted credentials per user
     */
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
                $err = $response->json('error_description') ?? $response->json('error') ?? $response->body();
                Log::error('Google OAuth token exchange failed', $response->json() ?? []);
                IntegrationLog::create([
                    'service' => 'google_calendar',
                    'event_name' => 'oauth_token_exchange',
                    'status' => 'failure',
                    'payload' => ['user_id' => $user->id],
                    'response' => $response->json(),
                    'error_message' => (string) $err,
                ]);
                return false;
            }

            $data = $response->json();
            $accessToken = (string) $data['access_token'];
            $expiresIn = (int) ($data['expires_in'] ?? 3600);

            // Preserve existing refresh token if Google omits refresh_token on re-consent
            $existing = UserCalendarConnection::where('user_id', $user->id)
                ->where('provider', 'google')
                ->first();
            $refreshToken = !empty($data['refresh_token'])
                ? (string) $data['refresh_token']
                : $existing?->refresh_token;

            // Fetch user profile email
            $profileResponse = Http::timeout(15)->withToken($accessToken)->get('https://www.googleapis.com/oauth2/v2/userinfo');
            $googleEmail = ($profileResponse->successful() ? ($profileResponse->json('email') ?? null) : null) ?: $user->email;

            UserCalendarConnection::updateOrCreate(
                ['user_id' => $user->id, 'provider' => 'google'],
                [
                    'google_email' => $googleEmail,
                    'access_token' => $accessToken,
                    'refresh_token' => $refreshToken,
                    'token_expires_at' => now()->addSeconds($expiresIn),
                    'calendar_id' => $existing?->calendar_id ?: 'primary',
                    'sync_status' => 'connected',
                    'last_synced_at' => now(),
                    'last_error' => null,
                ]
            );

            IntegrationLog::create([
                'service' => 'google_calendar',
                'event_name' => 'oauth_connected',
                'status' => 'success',
                'payload' => ['user_id' => $user->id, 'google_email' => $googleEmail],
            ]);

            return true;
        } catch (Exception $e) {
            Log::error('Google Calendar OAuth Exception: ' . $e->getMessage());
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

    /**
     * Refresh expired access token and handle revoked/invalid refresh tokens cleanly
     */
    public function refreshAccessToken(UserCalendarConnection $conn): ?string
    {
        if (empty($conn->refresh_token)) {
            $conn->update([
                'sync_status' => 'error',
                'last_error' => 'No refresh token stored. Please reconnect Google Calendar.',
            ]);
            return null;
        }

        try {
            $clientId = trim((string) config('services.google.client_id'));
            $clientSecret = trim((string) config('services.google.client_secret'));

            $response = Http::timeout(20)->asForm()->post('https://oauth2.googleapis.com/token', [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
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
                ];
                if (!empty($data['refresh_token'])) {
                    $update['refresh_token'] = (string) $data['refresh_token'];
                }

                $conn->update($update);
                return (string) $data['access_token'];
            }

            $err = $response->json('error_description') ?? $response->json('error') ?? $response->body();
            $conn->update([
                'sync_status' => 'error',
                'last_error' => 'Token refresh failed (' . $response->status() . '): ' . $err,
            ]);
            IntegrationLog::create([
                'service' => 'google_calendar',
                'event_name' => 'token_refresh',
                'status' => 'failure',
                'payload' => ['user_id' => $conn->user_id],
                'response' => $response->json(),
                'error_message' => (string) $err,
            ]);
        } catch (Exception $e) {
            $conn->update([
                'sync_status' => 'error',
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
     * Synchronize a meeting with Google Calendar for assigned Closer and Sales Head.
     * Bookers use the built-in in-app CRM Calendar and are never synced to Google Calendar.
     * When Sales Head fallback applies (closer_id is null), only the Sales Head is synced once.
     */
    public function syncMeeting(Meeting $meeting): bool
    {
        $closer = $meeting->closer;
        $salesHead = $meeting->salesHead;

        $closerConn = $closer?->calendarConnection;
        $salesHeadConn = $salesHead?->calendarConnection;

        $syncedAny = false;
        $errors = [];

        // 1. Sync Closer Calendar Event (attendee) — only when a Closer is assigned and distinct from Sales Head
        if ($closer && $closerConn && $closerConn->sync_status === 'connected') {
            $eventId = $this->createOrUpdateEvent($closerConn, $meeting, 'attendee', $meeting->google_event_id_closer);
            if ($eventId) {
                $meeting->google_event_id_closer = $eventId;
                $syncedAny = true;
            } else {
                $errors[] = 'Failed to sync Closer calendar.';
            }
        }

        // 2. Sync Sales Head Calendar Event (attendee — included once even when sole internal attendee)
        if ($salesHead && $salesHeadConn && $salesHeadConn->sync_status === 'connected' && (!$closer || $closer->id !== $salesHead->id)) {
            $eventId = $this->createOrUpdateEvent($salesHeadConn, $meeting, 'attendee', $meeting->google_event_id_saleshead);
            if ($eventId) {
                $meeting->google_event_id_saleshead = $eventId;
                $syncedAny = true;
            } else {
                $errors[] = 'Failed to sync Sales Head calendar.';
            }
        }

        if (!empty($errors)) {
            $meeting->google_sync_status = 'failed';
            $meeting->google_sync_error = implode(' ', $errors);
        } elseif ($syncedAny) {
            $meeting->google_sync_status = 'synced';
            $meeting->google_sync_error = null;
        }

        $meeting->save();

        IntegrationLog::create([
            'service' => 'google_calendar',
            'event_name' => 'meeting_sync',
            'status' => empty($errors) ? 'success' : 'failure',
            'payload' => ['meeting_id' => $meeting->id, 'synced_any' => $syncedAny],
            'error_message' => empty($errors) ? null : implode(' ', $errors),
        ]);

        return empty($errors);
    }

    /**
     * Create or update calendar event on Google Calendar (with automatic 401 token refresh retry)
     */
    protected function createOrUpdateEvent(
        UserCalendarConnection $conn,
        Meeting $meeting,
        string $roleType,
        ?string $existingEventId = null
    ): ?string {
        $token = $conn->access_token;
        if (empty($token) || $conn->isExpired()) {
            $token = $this->refreshAccessToken($conn);
        }

        if (!$token) {
            return null;
        }

        $assigneeLine = $meeting->assigned_to_sales_head || !$meeting->closer
            ? 'Assigned To: Sales Head (' . ($meeting->salesHead?->name ?? 'Sales Head') . ')'
            : 'Assigned Closer: ' . $meeting->closer->name . "\nSales Head: " . ($meeting->salesHead?->name ?? 'Sales Head');

        $summary = $meeting->title;

        $description = "Sales Meeting for " . $meeting->lead->business_name . "\n"
            . "Agenda: " . $meeting->agenda . "\n"
            . "Booked By: " . $meeting->bookedBy?->name . "\n"
            . $assigneeLine . "\n";

        if ($roleType !== 'booker_info' && $meeting->zoom_join_url) {
            $description .= "Zoom Join URL: " . $meeting->zoom_join_url . "\n";
        }

        $payload = [
            'summary' => $summary,
            'description' => $description,
            'start' => [
                'dateTime' => $meeting->scheduled_start_utc->toRfc3339String(),
                'timeZone' => 'UTC',
            ],
            'end' => [
                'dateTime' => $meeting->scheduled_end_utc->toRfc3339String(),
                'timeZone' => 'UTC',
            ],
        ];

        // Attendee event: deduplicate by lowercase email so Sales Head is strictly included ONCE
        if ($roleType === 'attendee') {
            $rawAttendees = array_filter([
                $meeting->closer?->email ? ['email' => $meeting->closer->email, 'displayName' => $meeting->closer->name] : null,
                $meeting->salesHead?->email ? ['email' => $meeting->salesHead->email, 'displayName' => $meeting->salesHead->name] : null,
                $meeting->lead?->email ? ['email' => $meeting->lead->email, 'displayName' => $meeting->lead->client_name ?: $meeting->lead->business_name] : null,
            ]);
            $deduped = [];
            foreach ($rawAttendees as $att) {
                $key = strtolower(trim($att['email']));
                if ($key !== '' && !isset($deduped[$key])) {
                    $deduped[$key] = $att;
                }
            }
            $payload['attendees'] = array_values($deduped);
        }

        $calendarId = urlencode($conn->calendar_id ?: 'primary');
        $url = $existingEventId
            ? "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events/" . urlencode($existingEventId)
            : "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events";

        try {
            $response = $existingEventId
                ? Http::timeout(20)->withToken($token)->patch($url, $payload)
                : Http::timeout(20)->withToken($token)->post($url, $payload);

            // If token was unexpectedly invalidated early (401), refresh once and retry
            if ($response->status() === 401) {
                $newToken = $this->refreshAccessToken($conn);
                if ($newToken) {
                    $response = $existingEventId
                        ? Http::timeout(20)->withToken($newToken)->patch($url, $payload)
                        : Http::timeout(20)->withToken($newToken)->post($url, $payload);
                }
            }

            if ($response->successful()) {
                $conn->update(['last_synced_at' => now(), 'last_error' => null]);
                return $response->json('id') ?? $existingEventId;
            }

            Log::warning('Google Calendar Event Sync Failed: ' . $response->body());
        } catch (Exception $e) {
            Log::warning('Google Calendar Event Sync Exception: ' . $e->getMessage());
        }

        return null;
    }
}
