<?php

namespace App\Services;

use App\Models\CrmNotification;
use App\Models\IntegrationLog;
use App\Models\MobilePushDelivery;
use App\Models\MobilePushToken;
use App\Models\User;
use App\Models\UserNotificationPreference;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MobilePushService
{
    public const MAX_BATCH_SIZE = 100;

    public function endpoint(): string
    {
        return trim((string) config('services.expo_push.endpoint', 'https://exp.host/--/api/v2/push/send'));
    }

    public function isConfigured(): bool
    {
        $endpoint = $this->endpoint();
        return $endpoint !== '' && filter_var($endpoint, FILTER_VALIDATE_URL) !== false;
    }

    public function isValidExpoPushToken(string $token): bool
    {
        return (bool) preg_match('/^(ExponentPushToken|ExpoPushToken)\[[A-Za-z0-9+_\-\/=]{6,220}\]$/', trim($token));
    }

    /**
     * Register or refresh a device Expo push token for the authenticated CRM user.
     * Supports multiple devices per user, token rotation on the same device, and
     * atomic reassignment when a different CRM user signs in on the same phone.
     */
    public function registerToken(User $user, array $payload): MobilePushToken
    {
        $rawToken = trim((string) ($payload['expo_push_token'] ?? ''));
        if (!$this->isValidExpoPushToken($rawToken)) {
            throw new \InvalidArgumentException('Invalid Expo push token format.');
        }

        $tokenHash = MobilePushToken::hashFor($rawToken);
        $deviceId = isset($payload['device_id']) && trim((string) $payload['device_id']) !== ''
            ? substr(trim((string) $payload['device_id']), 0, 128)
            : null;
        $platform = strtolower(trim((string) ($payload['platform'] ?? 'unknown')));
        if (!in_array($platform, ['android', 'ios', 'unknown'], true)) {
            $platform = 'unknown';
        }
        $deviceName = isset($payload['device_name']) && trim((string) $payload['device_name']) !== ''
            ? substr(trim((string) $payload['device_name']), 0, 150)
            : null;
        $appVersion = isset($payload['app_version']) && trim((string) $payload['app_version']) !== ''
            ? substr(trim((string) $payload['app_version']), 0, 40)
            : null;

        return DB::transaction(function () use ($user, $rawToken, $tokenHash, $deviceId, $platform, $deviceName, $appVersion, $payload) {
            // Clean up any older rotated token from the exact same physical device
            if ($deviceId !== null) {
                MobilePushToken::where('device_id', $deviceId)
                    ->where('token_hash', '!=', $tokenHash)
                    ->delete();
            }

            $existing = MobilePushToken::where('token_hash', $tokenHash)->first();

            if ($existing) {
                $existing->update([
                    'user_id' => $user->id,
                    'expo_push_token' => $rawToken,
                    'platform' => $platform,
                    'device_id' => $deviceId ?? $existing->device_id,
                    'device_name' => $deviceName ?? $existing->device_name,
                    'app_version' => $appVersion ?? $existing->app_version,
                    'is_active' => true,
                    'failed_attempts' => 0,
                    'last_error' => null,
                    'last_used_at' => now(),
                ]);

                $record = $existing->fresh();
            } else {
                $record = MobilePushToken::create([
                    'user_id' => $user->id,
                    'expo_push_token' => $rawToken,
                    'token_hash' => $tokenHash,
                    'platform' => $platform,
                    'device_id' => $deviceId,
                    'device_name' => $deviceName,
                    'app_version' => $appVersion,
                    'is_active' => true,
                    'failed_attempts' => 0,
                    'last_error' => null,
                    'last_used_at' => now(),
                ]);
            }

            if (array_key_exists('enable_preference', $payload)) {
                $pref = UserNotificationPreference::forUser($user);
                $pref->update(['mobile_push_enabled' => (bool) $payload['enable_preference']]);
            }

            return $record;
        });
    }

    /**
     * Unregister a token or physical device binding for the given user (e.g. on logout).
     */
    public function unregisterToken(User $user, ?string $expoPushToken = null, ?string $deviceId = null): int
    {
        $query = MobilePushToken::where('user_id', $user->id);

        if ($expoPushToken !== null && trim($expoPushToken) !== '') {
            $query->where('token_hash', MobilePushToken::hashFor($expoPushToken));
        } elseif ($deviceId !== null && trim($deviceId) !== '') {
            $query->where('device_id', substr(trim($deviceId), 0, 128));
        } else {
            return 0;
        }

        return $query->delete();
    }

    /**
     * Dispatch a saved CrmNotification to all eligible registered mobile devices
     * for the recipient with strict per-device idempotency across retries.
     *
     * @return array{sent:int, skipped:int, failed:int, invalid_removed:int, should_retry:bool}
     */
    public function sendNotification(CrmNotification $notification): array
    {
        $summary = [
            'sent' => 0,
            'skipped' => 0,
            'failed' => 0,
            'invalid_removed' => 0,
            'should_retry' => false,
        ];

        if (!$this->isConfigured()) {
            return $summary;
        }

        $user = $notification->user;
        if (!$user || $user->status !== 'active') {
            return $summary;
        }

        $data = is_array($notification->data) ? $notification->data : [];
        $isForceTest = !empty($data['force_test']);

        if (!$isForceTest) {
            if ($notification->isSelfAction()) {
                return $summary;
            }

            $pref = UserNotificationPreference::forUser($user);
            if (!$pref->mobile_push_enabled) {
                return $summary;
            }

            $category = $notification->category ?: 'general';
            if ($category !== 'general' && !$pref->isCategoryEnabled($category)) {
                return $summary;
            }

            if ($pref->isInQuietHours($user->timezone)) {
                return $summary;
            }
        }

        $tokens = MobilePushToken::where('user_id', $user->id)
            ->where('is_active', true)
            ->orderByDesc('updated_at')
            ->get();

        if ($tokens->isEmpty()) {
            return $summary;
        }

        $claims = [];
        foreach ($tokens as $token) {
            $delivery = $this->claimDelivery($notification->id, $token->id);
            if (!$delivery) {
                $summary['skipped']++;
                continue;
            }

            $claims[] = [
                'token' => $token,
                'delivery' => $delivery,
            ];
        }

        if ($claims === []) {
            return $summary;
        }

        $preview = $notification->safeMobilePreview();
        $target = $notification->mobileDeepLinkTarget();
        $unreadCount = max(0, $user->unreadNotificationsCount());
        $channelId = (string) config('services.expo_push.channel_id', 'crm-alerts');
        $priority = $notification->severity === 'urgent' ? 'high' : 'default';

        foreach (array_chunk($claims, self::MAX_BATCH_SIZE) as $chunk) {
            $messages = [];
            foreach ($chunk as $item) {
                /** @var MobilePushToken $token */
                $token = $item['token'];
                $messages[] = [
                    'to' => $token->expo_push_token,
                    'title' => $preview['title'],
                    'body' => $preview['body'],
                    'sound' => 'default',
                    'badge' => $unreadCount,
                    'channelId' => $channelId,
                    'priority' => $priority,
                    'data' => [
                        'notification_id' => (int) $notification->id,
                        'type' => (string) ($notification->type ?: 'general'),
                        'category' => (string) ($notification->category ?: 'general'),
                        'severity' => (string) ($notification->severity ?: 'info'),
                        'target_screen' => $target['screen'],
                        'target_params' => $target['params'],
                        'action_url' => (string) ($notification->action_url ?: ''),
                        'created_at_iso' => $notification->created_at?->toIso8601String(),
                    ],
                ];
            }

            $this->dispatchChunk($notification, $chunk, $messages, $summary);
        }

        return $summary;
    }

    /**
     * Atomically claim a (notification_id, mobile_push_token_id) delivery row so
     * queue retries and concurrent jobs never send a duplicate push to the same device.
     */
    protected function claimDelivery(int $notificationId, int $tokenId): ?MobilePushDelivery
    {
        return DB::transaction(function () use ($notificationId, $tokenId) {
            $delivery = MobilePushDelivery::where('notification_id', $notificationId)
                ->where('mobile_push_token_id', $tokenId)
                ->lockForUpdate()
                ->first();

            if (!$delivery) {
                $delivery = MobilePushDelivery::create([
                    'notification_id' => $notificationId,
                    'mobile_push_token_id' => $tokenId,
                    'status' => 'processing',
                    'attempts' => 1,
                ]);

                return $delivery;
            }

            if (in_array($delivery->status, ['sent', 'processing', 'invalid_token'], true)) {
                return null;
            }

            if ($delivery->attempts >= 3) {
                return null;
            }

            $delivery->update([
                'status' => 'processing',
                'attempts' => $delivery->attempts + 1,
            ]);

            return $delivery;
        });
    }

    /**
     * @param array<int, array{token:MobilePushToken, delivery:MobilePushDelivery}> $chunk
     * @param array<int, array<string, mixed>> $messages
     * @param array{sent:int, skipped:int, failed:int, invalid_removed:int, should_retry:bool} $summary
     */
    protected function dispatchChunk(CrmNotification $notification, array $chunk, array $messages, array &$summary): void
    {
        $headers = [
            'Accept' => 'application/json',
            'Accept-Encoding' => 'gzip, deflate',
            'Content-Type' => 'application/json',
        ];

        $accessToken = trim((string) config('services.expo_push.access_token', ''));
        if ($accessToken !== '') {
            $headers['Authorization'] = 'Bearer ' . $accessToken;
        }

        try {
            $timeout = max(5, (int) config('services.expo_push.timeout', 15));
            $response = Http::timeout($timeout)
                ->withHeaders($headers)
                ->post($this->endpoint(), $messages);
        } catch (\Throwable $e) {
            $errorMsg = substr($e->getMessage(), 0, 500);
            foreach ($chunk as $item) {
                $this->markTransientFailure($item['token'], $item['delivery'], $errorMsg, true, $summary);
            }
            $this->logError('send_transport_exception', $notification->id, $errorMsg);
            return;
        }

        if (!$response->successful()) {
            $status = $response->status();
            $retryable = $status >= 500 || $status === 429 || $status === 408;
            $errorMsg = 'Expo Push HTTP ' . $status . ': ' . substr($response->body(), 0, 350);

            foreach ($chunk as $item) {
                $this->markTransientFailure($item['token'], $item['delivery'], $errorMsg, $retryable, $summary);
            }
            $this->logError('send_http_error', $notification->id, $errorMsg);
            return;
        }

        $tickets = $response->json('data');
        if (!is_array($tickets)) {
            $errorMsg = 'Unexpected Expo Push response payload.';
            foreach ($chunk as $item) {
                $this->markTransientFailure($item['token'], $item['delivery'], $errorMsg, true, $summary);
            }
            $this->logError('send_invalid_response', $notification->id, $errorMsg);
            return;
        }

        foreach ($chunk as $index => $item) {
            /** @var MobilePushToken $token */
            $token = $item['token'];
            /** @var MobilePushDelivery $delivery */
            $delivery = $item['delivery'];
            $ticket = $tickets[$index] ?? null;

            if (!is_array($ticket)) {
                $this->markTransientFailure($token, $delivery, 'Missing ticket for device in Expo response.', true, $summary);
                continue;
            }

            if (($ticket['status'] ?? null) === 'ok') {
                $delivery->update([
                    'status' => 'sent',
                    'ticket_id' => isset($ticket['id']) ? substr((string) $ticket['id'], 0, 120) : null,
                    'sent_at' => now(),
                    'last_error' => null,
                ]);
                $token->update([
                    'last_used_at' => now(),
                    'failed_attempts' => 0,
                    'last_error' => null,
                ]);
                $summary['sent']++;
                continue;
            }

            $errorCode = (string) ($ticket['details']['error'] ?? '');
            $rawMessage = (string) ($ticket['message'] ?? ($errorCode ?: 'Expo ticket error'));
            $errorMsg = substr($rawMessage, 0, 500);

            if ($this->isPermanentInvalidTokenError($errorCode, $rawMessage)) {
                $this->logError('invalid_token_removed', $notification->id, $errorMsg, [
                    'token_id' => $token->id,
                    'platform' => $token->platform,
                    'error_code' => $errorCode,
                ]);
                // Deleting the token cascades stale delivery rows and prevents future sends to this dead token
                $token->delete();
                $summary['invalid_removed']++;
                continue;
            }

            $retryable = $errorCode !== 'InvalidCredentials' && $errorCode !== 'MessageTooBig';
            $this->markTransientFailure($token, $delivery, $errorMsg, $retryable, $summary);

            if ($errorCode === 'InvalidCredentials') {
                $this->logError('invalid_push_credentials', $notification->id, $errorMsg, [
                    'platform' => $token->platform,
                ]);
            }
        }
    }

    protected function isPermanentInvalidTokenError(string $errorCode, string $message): bool
    {
        if (in_array($errorCode, ['DeviceNotRegistered', 'MismatchSenderId'], true)) {
            return true;
        }

        $lower = strtolower($message);
        return str_contains($lower, 'not a valid expo push token')
            || str_contains($lower, 'unregistered')
            || str_contains($lower, 'invalid push token');
    }

    /**
     * @param array{sent:int, skipped:int, failed:int, invalid_removed:int, should_retry:bool} $summary
     */
    protected function markTransientFailure(
        MobilePushToken $token,
        MobilePushDelivery $delivery,
        string $errorMsg,
        bool $retryable,
        array &$summary
    ): void {
        $delivery->update([
            'status' => 'failed',
            'last_error' => $errorMsg,
        ]);

        $token->update([
            'failed_attempts' => $token->failed_attempts + 1,
            'last_error' => $errorMsg,
        ]);

        $summary['failed']++;
        if ($retryable && $delivery->attempts < 3) {
            $summary['should_retry'] = true;
        }
    }

    protected function logError(string $event, int $notificationId, string $message, array $context = []): void
    {
        try {
            IntegrationLog::create([
                'service' => 'expo_push',
                'event_name' => $event,
                'status' => 'error',
                'payload' => array_merge(['notification_id' => $notificationId], $context),
                'error_message' => $message,
            ]);
        } catch (\Throwable $e) {
            Log::warning('MobilePushService failure log error', [
                'event' => $event,
                'notification_id' => $notificationId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
