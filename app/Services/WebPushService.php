<?php

namespace App\Services;

use App\Models\CrmNotification;
use App\Models\IntegrationLog;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\UserNotificationPreference;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushService
{
    public function isConfigured(): bool
    {
        return !empty(trim((string) config('services.webpush.public_key')))
            && !empty(trim((string) config('services.webpush.private_key')));
    }

    /**
     * Public VAPID key ONLY (private key is NEVER exposed to frontend or API responses)
     */
    public function publicKey(): ?string
    {
        $key = trim((string) config('services.webpush.public_key', ''));
        return $key !== '' ? $key : null;
    }

    /**
     * Strictly validate Web Push endpoint URL to prevent SSRF against internal/loopback/private/metadata targets.
     */
    public function isValidPushEndpoint(string $endpoint): bool
    {
        $parts = parse_url(trim($endpoint));
        if (!$parts || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        // Block localhost, raw IP literals, and internal hostnames
        if (
            in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || filter_var($host, FILTER_VALIDATE_IP) !== false
        ) {
            return false;
        }

        // Standard well-known browser Web Push service domains
        $trustedSuffixes = [
            'fcm.googleapis.com',
            'android.googleapis.com',
            'push.services.mozilla.com',
            'notify.windows.com',
            'push.apple.com',
            'push.samsungosp.com',
            'push.opera.com',
            'push.brave.com',
        ];
        foreach ($trustedSuffixes as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                return true;
            }
        }

        // Allow RFC 2606 .test domains ONLY in automated testing environment
        if (app()->environment('testing') && str_ends_with($host, '.test')) {
            return true;
        }

        // For any other HTTPS push host, resolve DNS and block all private/reserved/loopback/link-local IPs
        $ips = @gethostbynamel($host);
        if (!$ips || empty($ips)) {
            return false;
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Securely save or refresh a browser/device push subscription for the authenticated user
     */
    public function saveSubscription(User $user, array $data, ?string $userAgent = null): PushSubscription
    {
        $endpoint = trim((string) $data['endpoint']);
        $endpointHash = hash('sha256', $endpoint);
        $publicKey = trim((string) $data['public_key']);
        $authToken = trim((string) $data['auth_token']);
        $encoding = trim((string) ($data['content_encoding'] ?? 'aes128gcm')) ?: 'aes128gcm';
        $deviceLabel = trim((string) ($data['device_label'] ?? '')) ?: $this->inferDeviceLabel($userAgent);

        $subscription = PushSubscription::updateOrCreate(
            ['endpoint_hash' => $endpointHash],
            [
                'user_id' => $user->id,
                'endpoint' => $endpoint,
                'public_key' => $publicKey,
                'auth_token' => $authToken,
                'content_encoding' => $encoding,
                'device_label' => substr($deviceLabel, 0, 150),
                'user_agent' => $userAgent ? substr($userAgent, 0, 255) : null,
                'last_used_at' => now(),
                'failed_attempts' => 0,
            ]
        );

        // Automatically enable browser_push_enabled on user's preference when they explicitly subscribe
        $pref = UserNotificationPreference::forUser($user);
        if (!$pref->browser_push_enabled) {
            $pref->update(['browser_push_enabled' => true]);
        }

        return $subscription;
    }

    /**
     * Remove a subscription strictly scoped to the owning user
     */
    public function removeSubscription(User $user, ?string $endpoint = null, ?int $subscriptionId = null): int
    {
        $query = PushSubscription::where('user_id', $user->id);

        if ($subscriptionId !== null) {
            $query->where('id', $subscriptionId);
        } elseif ($endpoint !== null && trim($endpoint) !== '') {
            $query->where('endpoint_hash', hash('sha256', trim($endpoint)));
        } else {
            return 0;
        }

        $deleted = $query->delete();

        if (PushSubscription::where('user_id', $user->id)->count() === 0) {
            $pref = UserNotificationPreference::forUser($user);
            $pref->update(['browser_push_enabled' => false]);
        }

        return $deleted;
    }

    /**
     * Deliver real RFC 8291 + VAPID Web Push notifications to all active devices of the notification recipient
     */
    public function sendNotificationToUser(CrmNotification $notification): array
    {
        $user = $notification->user;
        if (!$user || !$this->isConfigured()) {
            return ['sent' => 0, 'failed' => 0, 'expired' => 0, 'skipped' => true];
        }

        $isForceTest = !empty($notification->data['force_test']);

        // Never push notifications generated by the user's own action (except explicit Test Push)
        if (!$isForceTest && $notification->isSelfAction()) {
            return ['sent' => 0, 'failed' => 0, 'expired' => 0, 'skipped' => true];
        }

        $pref = UserNotificationPreference::forUser($user);
        if (!$isForceTest) {
            if (!$pref->browser_push_enabled) {
                return ['sent' => 0, 'failed' => 0, 'expired' => 0, 'skipped' => true];
            }
            if (!$pref->isCategoryEnabled($notification->category ?: 'general')) {
                return ['sent' => 0, 'failed' => 0, 'expired' => 0, 'skipped' => true];
            }
            if ($pref->isInQuietHours($user->timezone)) {
                return ['sent' => 0, 'failed' => 0, 'expired' => 0, 'skipped' => true];
            }
        }

        $subscriptions = PushSubscription::where('user_id', $user->id)->get();
        if ($subscriptions->isEmpty()) {
            return ['sent' => 0, 'failed' => 0, 'expired' => 0, 'skipped' => true];
        }

        $payload = json_encode([
            'notification_id' => $notification->id,
            'title' => $notification->title,
            'body' => $notification->message,
            'severity' => $notification->severity ?: 'info',
            'category' => $notification->category ?: 'general',
            'actor_name' => $notification->actor_name,
            'url' => $notification->action_url ?: route('notifications.index'),
            'tag' => 'crm-notif-' . $notification->id,
            'timestamp' => $notification->created_at?->getTimestampMs() ?? now()->getTimestampMs(),
            'unread_count' => $user->unreadNotificationsCount(),
        ]);

        $sent = 0;
        $failed = 0;
        $expired = 0;

        try {
            $webPush = $this->createWebPushClient();

            $subMap = [];
            foreach ($subscriptions as $sub) {
                $subMap[$sub->endpoint] = $sub;
                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $sub->endpoint,
                        'publicKey' => $sub->public_key,
                        'authToken' => (string) $sub->auth_token,
                        'contentEncoding' => $sub->content_encoding ?: 'aes128gcm',
                    ]),
                    $payload,
                    [
                        'TTL' => 3600,
                        'urgency' => $notification->severity === 'urgent' ? 'high' : 'normal',
                        'topic' => 'crm-' . $notification->id,
                    ]
                );
            }

            foreach ($webPush->flush() as $report) {
                $endpoint = $report->getRequest()->getUri()->__toString();
                /** @var PushSubscription|null $model */
                $model = $subMap[$endpoint] ?? PushSubscription::where('endpoint_hash', hash('sha256', $endpoint))->first();

                if ($report->isSuccess()) {
                    $sent++;
                    if ($model) {
                        $model->update(['last_used_at' => now(), 'failed_attempts' => 0]);
                    }
                } elseif ($report->isSubscriptionExpired()) {
                    $expired++;
                    if ($model) {
                        $model->delete();
                    }
                } else {
                    $failed++;
                    $reason = $report->getReason();
                    if ($model) {
                        $model->increment('failed_attempts');
                        if ($model->failed_attempts >= 10) {
                            $model->delete();
                        }
                    }
                    IntegrationLog::create([
                        'service' => 'web_push',
                        'event_name' => 'push_delivery',
                        'status' => 'failure',
                        'payload' => [
                            'user_id' => $user->id,
                            'notification_id' => $notification->id,
                        ],
                        'error_message' => (string) $reason,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            $failed++;
            Log::warning('Web Push Delivery Exception: ' . $e->getMessage());
            IntegrationLog::create([
                'service' => 'web_push',
                'event_name' => 'push_delivery',
                'status' => 'failure',
                'payload' => ['user_id' => $user->id, 'notification_id' => $notification->id],
                'error_message' => $e->getMessage(),
            ]);
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'expired' => $expired,
            'skipped' => false,
        ];
    }

    protected function createWebPushClient(): WebPush
    {
        $subject = trim((string) config('services.webpush.subject', 'mailto:admin@crm.test'));
        if (!str_starts_with($subject, 'mailto:') && !str_starts_with($subject, 'https://')) {
            $subject = 'mailto:admin@crm.test';
        }

        return new WebPush([
            'VAPID' => [
                'subject' => $subject,
                'publicKey' => trim((string) config('services.webpush.public_key')),
                'privateKey' => trim((string) config('services.webpush.private_key')),
            ],
        ]);
    }

    protected function inferDeviceLabel(?string $ua): string
    {
        if (!$ua) {
            return 'Web Browser';
        }

        $browser = 'Browser';
        if (str_contains($ua, 'Edg/')) {
            $browser = 'Microsoft Edge';
        } elseif (str_contains($ua, 'OPR/') || str_contains($ua, 'Opera')) {
            $browser = 'Opera';
        } elseif (str_contains($ua, 'Chrome/')) {
            $browser = 'Google Chrome';
        } elseif (str_contains($ua, 'Firefox/')) {
            $browser = 'Mozilla Firefox';
        } elseif (str_contains($ua, 'Safari/')) {
            $browser = 'Apple Safari';
        }

        $os = 'Desktop';
        if (str_contains($ua, 'Android')) {
            $os = 'Android';
        } elseif (str_contains($ua, 'iPhone') || str_contains($ua, 'iPad')) {
            $os = 'iOS';
        } elseif (str_contains($ua, 'Windows')) {
            $os = 'Windows';
        } elseif (str_contains($ua, 'Mac OS X')) {
            $os = 'macOS';
        } elseif (str_contains($ua, 'Linux')) {
            $os = 'Linux';
        }

        return "{$browser} on {$os}";
    }
}
