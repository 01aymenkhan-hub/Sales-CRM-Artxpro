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

            $existing = UserCalendarConnection::where('user_id', $user->id)
                ->where('provider', 'google')
                ->first();
            $refreshToken = !empty($data['refresh_token'])
                ? (string) $data['refresh_token']
                : $existing?->refresh_token;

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
     * Synchronize a meeting (Online OR Physical) with Google Calendar for BOTH Sales Person and Sales Head.
     */
    public function syncMeeting(Meeting $meeting): bool
    {
        $meeting->loadMissing(['salesPerson', 'closer', 'salesHead', 'lead', 'invitees']);

        $salesPerson = $meeting->salesPerson ?? $meeting->closer;
        $salesHead = $meeting->salesHead;

        $spConn = $salesPerson?->calendarConnection;
        $headConn = $salesHead?->calendarConnection;

        $syncedAny = false;
        $errors = [];

        // 1. Sync Sales Person Calendar Event (when distinct from Sales Head)
        if ($salesPerson && $spConn && $spConn->sync_status === 'connected' && (!$salesHead || $salesPerson->id !== $salesHead->id)) {
            $eventId = $this->createOrUpdateEvent($spConn, $meeting, $meeting->google_event_id_closer);
            if ($eventId) {
                $meeting->google_event_id_closer = $eventId;
                $syncedAny = true;
            } else {
                $errors[] = 'Failed to sync Sales Person calendar.';
            }
        }

        // 2. Sync Sales Head Calendar Event (mandatory attendee in all Day-Shift meetings)
        if ($salesHead && $headConn && $headConn->sync_status === 'connected') {
            $eventId = $this->createOrUpdateEvent($headConn, $meeting, $meeting->google_event_id_saleshead);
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
            'payload' => ['meeting_id' => $meeting->id, 'meeting_mode' => $meeting->meeting_mode, 'synced_any' => $syncedAny],
            'error_message' => empty($errors) ? null : implode(' ', $errors),
        ]);

        return empty($errors);
    }

    protected function createOrUpdateEvent(
        UserCalendarConnection $conn,
        Meeting $meeting,
        ?string $existingEventId = null
    ): ?string {
        $token = $conn->access_token;
        if (empty($token) || $conn->isExpired()) {
            $token = $this->refreshAccessToken($conn);
        }

        if (!$token) {
            return null;
        }

        $salesPerson = $meeting->salesPerson ?? $meeting->closer;
        $modeLabel = $meeting->isPhysical() ? 'Physical Meeting' : 'Online Meeting';

        $description = "SalesCRM ArtxPro — {$modeLabel}\n"
            . "Company: " . ($meeting->lead?->business_name ?? 'Client') . "\n"
            . "Contact: " . ($meeting->lead?->client_name ?? 'N/A') . " (" . ($meeting->lead?->phone ?? 'N/A') . ")\n"
            . "Sales Person: " . ($salesPerson?->name ?? 'N/A') . "\n"
            . "Sales Head: " . ($meeting->salesHead?->name ?? 'Sales Head') . "\n"
            . "Agenda: " . ($meeting->agenda ?: 'Sales Consultation') . "\n";

        $location = null;
        if ($meeting->isPhysical()) {
            $location = trim($meeting->location_address . ($meeting->location_details ? ' (' . $meeting->location_details . ')' : ''));
            $description .= "\nLocation: {$location}\n";
            if ($meeting->effective_maps_url) {
                $description .= "Google Maps: " . $meeting->effective_maps_url . "\n";
            }
        } elseif ($meeting->zoom_join_url) {
            $location = $meeting->zoom_join_url;
            $description .= "\nZoom Join URL: " . $meeting->zoom_join_url . "\n";
        }

        $payload = [
            'summary' => '[' . ($meeting->isPhysical() ? 'Physical' : 'Online') . '] ' . $meeting->title,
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

        if ($location) {
            $payload['location'] = $location;
        }

        // Deduplicate all attendees: Sales Person, Sales Head, Client, and External Invited Members
        $rawAttendees = array_filter([
            $salesPerson?->email ? ['email' => $salesPerson->email, 'displayName' => $salesPerson->name] : null,
            $meeting->salesHead?->email ? ['email' => $meeting->salesHead->email, 'displayName' => $meeting->salesHead->name] : null,
            $meeting->lead?->email ? ['email' => $meeting->lead->email, 'displayName' => $meeting->lead->client_name ?: $meeting->lead->business_name] : null,
        ]);

        foreach ($meeting->invitees as $invitee) {
            if (!empty($invitee->email)) {
                $rawAttendees[] = [
                    'email' => $invitee->email,
                    'displayName' => $invitee->name ?: $invitee->email,
                ];
            }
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
        $url = $existingEventId
            ? "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events/" . urlencode($existingEventId)
            : "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events";

        try {
            $response = $existingEventId
                ? Http::timeout(20)->withToken($token)->patch($url, $payload)
                : Http::timeout(20)->withToken($token)->post($url, $payload);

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
