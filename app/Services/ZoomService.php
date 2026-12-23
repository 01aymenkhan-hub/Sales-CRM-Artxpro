<?php

namespace App\Services;

use App\Models\IntegrationLog;
use App\Models\Meeting;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ZoomService
{
    /**
     * Resolve effective Zoom credentials (non-empty DB override -> .env config/services.php)
     */
    public function resolveCredentials(bool $ignoreDisconnect = false): array
    {
        $status = (string) SystemSetting::get('zoom_status', '');
        if (!$ignoreDisconnect && $status === 'disconnected') {
            return [
                'account_id' => '',
                'client_id' => '',
                'client_secret' => '',
                'disconnected' => true,
            ];
        }

        $dbAccount = trim((string) SystemSetting::get('zoom_account_id', ''));
        $dbClient = trim((string) SystemSetting::get('zoom_client_id', ''));
        $dbSecret = trim((string) SystemSetting::get('zoom_client_secret', ''));

        $accountId = $dbAccount !== '' ? $dbAccount : trim((string) config('services.zoom.account_id', ''));
        $clientId = $dbClient !== '' ? $dbClient : trim((string) config('services.zoom.client_id', ''));
        $clientSecret = $dbSecret !== '' ? $dbSecret : trim((string) config('services.zoom.client_secret', ''));

        return [
            'account_id' => $accountId,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'disconnected' => false,
        ];
    }

    public function isConfigured(): bool
    {
        $creds = $this->resolveCredentials(true);
        return $creds['account_id'] !== '' && $creds['client_id'] !== '' && $creds['client_secret'] !== '';
    }

    /**
     * Structured UI status summary for the Zoom Integration card (never exposes raw secrets)
     */
    public function getConnectionSummary(): array
    {
        $creds = $this->resolveCredentials(true);
        $configured = $creds['account_id'] !== '' && $creds['client_id'] !== '' && $creds['client_secret'] !== '';
        $storedStatus = (string) SystemSetting::get('zoom_status', '');

        if (!$configured) {
            $status = 'not_configured';
        } elseif ($storedStatus === 'connected') {
            $status = 'connected';
        } elseif ($storedStatus === 'error') {
            $status = 'error';
        } elseif ($storedStatus === 'disconnected') {
            $status = 'disconnected';
        } else {
            // Credentials exist in .env, ready to connect/verify
            $status = 'disconnected';
        }

        $lastTestedRaw = SystemSetting::get('zoom_last_tested_at');
        $lastTestedAt = null;
        if (!empty($lastTestedRaw)) {
            try {
                $lastTestedAt = Carbon::parse($lastTestedRaw);
            } catch (\Throwable $e) {
                $lastTestedAt = null;
            }
        }

        return [
            'status' => $status,
            'is_connected' => $status === 'connected',
            'configured' => $configured,
            'account_id_masked' => $this->maskValue($creds['account_id']),
            'client_id_masked' => $this->maskValue($creds['client_id']),
            'host_email' => SystemSetting::get('zoom_host_email'),
            'host_name' => SystemSetting::get('zoom_host_name'),
            'last_tested_at' => $lastTestedAt,
            'last_error' => SystemSetting::get('zoom_last_error'),
            'waiting_room' => SystemSetting::get('zoom_waiting_room', '1') === '1',
            'mute_upon_entry' => SystemSetting::get('zoom_mute_upon_entry', '1') === '1',
            'join_before_host' => SystemSetting::get('zoom_join_before_host', '0') === '1',
        ];
    }

    /**
     * Authenticate against Zoom Server-to-Server OAuth, verify token & optional host profile, and mark connected
     */
    public function connectAndTest(?User $admin = null, bool $isTestOnly = false): array
    {
        $creds = $this->resolveCredentials(true);
        if ($creds['account_id'] === '' || $creds['client_id'] === '' || $creds['client_secret'] === '') {
            SystemSetting::set('zoom_status', 'error', 'integrations');
            SystemSetting::set('zoom_last_error', 'Zoom Account ID, Client ID, and Client Secret are required in .env or settings.', 'integrations');
            return [
                'success' => false,
                'message' => 'Zoom credentials are missing. Configure ZOOM_ACCOUNT_ID, ZOOM_CLIENT_ID, and ZOOM_CLIENT_SECRET first.',
            ];
        }

        try {
            $tokenRes = Http::timeout(20)->asForm()
                ->withBasicAuth($creds['client_id'], $creds['client_secret'])
                ->post('https://zoom.us/oauth/token', [
                    'grant_type' => 'account_credentials',
                    'account_id' => $creds['account_id'],
                ]);

            if (!$tokenRes->successful() || empty($tokenRes->json('access_token'))) {
                $err = $tokenRes->json('reason') ?? $tokenRes->json('error_description') ?? $tokenRes->json('error') ?? $tokenRes->body();
                SystemSetting::set('zoom_status', 'error', 'integrations');
                SystemSetting::set('zoom_last_tested_at', now()->toIso8601String(), 'integrations');
                SystemSetting::set('zoom_last_error', 'Zoom OAuth failed (HTTP ' . $tokenRes->status() . '): ' . $err, 'integrations');

                IntegrationLog::create([
                    'service' => 'zoom',
                    'event_name' => $isTestOnly ? 'test_connection' : 'oauth_connected',
                    'status' => 'failure',
                    'response' => $tokenRes->json(),
                    'error_message' => (string) $err,
                ]);

                return [
                    'success' => false,
                    'message' => 'Zoom authentication failed: ' . $err,
                ];
            }

            $token = (string) $tokenRes->json('access_token');
            $hostEmail = null;
            $hostName = null;

            // Optional host identity lookup (succeeds if user:read scope is granted; connection still succeeds even if only meeting:write scope is enabled)
            try {
                $meRes = Http::timeout(15)->withToken($token)->get('https://api.zoom.us/v2/users/me');
                if ($meRes->successful()) {
                    $me = $meRes->json();
                    $hostEmail = $me['email'] ?? null;
                    $fullName = trim(($me['first_name'] ?? '') . ' ' . ($me['last_name'] ?? ''));
                    $hostName = $fullName !== '' ? $fullName : ($me['display_name'] ?? null);
                }
            } catch (\Throwable $e) {
                // Non-fatal: Server-to-Server apps with meeting:write scope only still work cleanly
            }

            SystemSetting::set('zoom_status', 'connected', 'integrations');
            SystemSetting::set('zoom_host_email', $hostEmail, 'integrations');
            SystemSetting::set('zoom_host_name', $hostName, 'integrations');
            SystemSetting::set('zoom_last_tested_at', now()->toIso8601String(), 'integrations');
            SystemSetting::set('zoom_last_error', null, 'integrations');

            IntegrationLog::create([
                'service' => 'zoom',
                'event_name' => $isTestOnly ? 'test_connection' : 'oauth_connected',
                'status' => 'success',
                'payload' => ['admin' => $admin?->email],
                'response' => ['host_email' => $hostEmail, 'host_name' => $hostName],
            ]);

            if (!$isTestOnly && $admin) {
                AuditService::log('zoom_connected', null, null, [
                    'host_email' => $hostEmail,
                    'account_id' => $this->maskValue($creds['account_id']),
                ], $admin);
            }

            $label = $hostEmail ?: ('Account ' . $this->maskValue($creds['account_id']));

            return [
                'success' => true,
                'host_email' => $hostEmail,
                'host_name' => $hostName,
                'message' => $isTestOnly
                    ? "Zoom connection verified successfully ({$label})."
                    : "Zoom connected and verified successfully ({$label}).",
            ];
        } catch (Exception $e) {
            SystemSetting::set('zoom_status', 'error', 'integrations');
            SystemSetting::set('zoom_last_tested_at', now()->toIso8601String(), 'integrations');
            SystemSetting::set('zoom_last_error', $e->getMessage(), 'integrations');

            IntegrationLog::create([
                'service' => 'zoom',
                'event_name' => $isTestOnly ? 'test_connection' : 'oauth_connected',
                'status' => 'failure',
                'error_message' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => 'Zoom connection error: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Disconnect Zoom integration cleanly (disables auto-provisioning and clears DB overrides without touching .env)
     */
    public function disconnect(User $admin): void
    {
        SystemSetting::set('zoom_status', 'disconnected', 'integrations');
        SystemSetting::set('zoom_host_email', null, 'integrations');
        SystemSetting::set('zoom_host_name', null, 'integrations');
        SystemSetting::set('zoom_last_error', null, 'integrations');
        SystemSetting::set('zoom_account_id', null, 'integrations');
        SystemSetting::set('zoom_client_id', null, 'integrations');
        SystemSetting::set('zoom_client_secret', null, 'integrations');

        IntegrationLog::create([
            'service' => 'zoom',
            'event_name' => 'oauth_disconnected',
            'status' => 'success',
            'payload' => ['admin' => $admin->email],
        ]);

        AuditService::log('zoom_disconnected', null, null, ['status' => 'disconnected'], $admin);
    }

    /**
     * Get Zoom Server-to-Server OAuth Access Token
     */
    protected function getAccessToken(): ?string
    {
        $creds = $this->resolveCredentials(false);
        if ($creds['disconnected'] || $creds['account_id'] === '' || $creds['client_id'] === '' || $creds['client_secret'] === '') {
            return null;
        }

        try {
            $response = Http::timeout(20)->asForm()
                ->withBasicAuth($creds['client_id'], $creds['client_secret'])
                ->post('https://zoom.us/oauth/token', [
                    'grant_type' => 'account_credentials',
                    'account_id' => $creds['account_id'],
                ]);

            if ($response->successful()) {
                return $response->json()['access_token'] ?? null;
            }

            Log::warning('Zoom Token Generation Failed: ' . $response->body());
        } catch (Exception $e) {
            Log::error('Zoom Token Exception: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Create a Zoom meeting for a confirmed CRM meeting
     */
    public function createMeeting(Meeting $meeting): bool
    {
        $token = $this->getAccessToken();

        if (!$token) {
            $meeting->update([
                'zoom_status' => 'failed',
                'zoom_error' => 'Zoom is disconnected or credentials are not authorized.',
            ]);

            IntegrationLog::create([
                'service' => 'zoom',
                'event_name' => 'meeting_create',
                'status' => 'failure',
                'payload' => ['meeting_id' => $meeting->id],
                'error_message' => 'Zoom API disconnected, missing, or invalid credentials.',
            ]);

            return false;
        }

        $waitingRoom = SystemSetting::get('zoom_waiting_room', '1') === '1';
        $muteUponEntry = SystemSetting::get('zoom_mute_upon_entry', '1') === '1';
        $joinBeforeHost = SystemSetting::get('zoom_join_before_host', '0') === '1';

        $payload = [
            'topic' => $meeting->title,
            'type' => 2, // Scheduled meeting
            'start_time' => $meeting->scheduled_start_utc->format('Y-m-d\TH:i:s\Z'),
            'duration' => $meeting->duration_minutes ?? 60,
            'timezone' => 'UTC',
            'agenda' => $meeting->agenda ?? 'Sales CRM Consultation',
            'settings' => [
                'host_video' => true,
                'participant_video' => true,
                'join_before_host' => $joinBeforeHost,
                'mute_upon_entry' => $muteUponEntry,
                'waiting_room' => $waitingRoom,
            ],
        ];

        try {
            $response = Http::timeout(20)->withToken($token)
                ->post('https://api.zoom.us/v2/users/me/meetings', $payload);

            if ($response->successful()) {
                $data = $response->json();
                $meeting->update([
                    'zoom_meeting_id' => (string) ($data['id'] ?? ''),
                    'zoom_join_url' => $data['join_url'] ?? '',
                    'zoom_start_url' => $data['start_url'] ?? '',
                    'zoom_status' => 'created',
                    'zoom_error' => null,
                ]);

                IntegrationLog::create([
                    'service' => 'zoom',
                    'event_name' => 'meeting_create',
                    'status' => 'success',
                    'payload' => ['meeting_id' => $meeting->id],
                    'response' => ['zoom_id' => $data['id'] ?? null],
                ]);

                return true;
            }

            $meeting->update([
                'zoom_status' => 'failed',
                'zoom_error' => $response->body(),
            ]);

            IntegrationLog::create([
                'service' => 'zoom',
                'event_name' => 'meeting_create',
                'status' => 'failure',
                'payload' => ['meeting_id' => $meeting->id],
                'error_message' => $response->body(),
            ]);
        } catch (Exception $e) {
            $meeting->update([
                'zoom_status' => 'failed',
                'zoom_error' => $e->getMessage(),
            ]);

            IntegrationLog::create([
                'service' => 'zoom',
                'event_name' => 'meeting_create',
                'status' => 'failure',
                'payload' => ['meeting_id' => $meeting->id],
                'error_message' => $e->getMessage(),
            ]);
        }

        return false;
    }

    protected function maskValue(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        $len = strlen($value);
        if ($len <= 8) {
            return str_repeat('•', $len);
        }
        return substr($value, 0, 4) . '••••' . substr($value, -4);
    }
}
