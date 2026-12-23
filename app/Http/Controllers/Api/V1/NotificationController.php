<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\CrmNotification;
use App\Models\MobilePushToken;
use App\Models\PushSubscription;
use App\Models\UserNotificationPreference;
use App\Services\AuditService;
use App\Services\MobilePushService;
use App\Services\NotificationService;
use App\Services\WebPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends ApiController
{
    public function __construct(
        protected NotificationService $notificationService,
        protected WebPushService $webPushService,
        protected MobilePushService $mobilePushService
    ) {}

    /**
     * Paginated notification center for authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $tz = $user->timezone ?: 'UTC';
        $query = $user->notifications()->with('actor');

        if ($request->input('filter') === 'unread') {
            $query->whereNull('read_at');
        }
        if ($request->filled('category') && array_key_exists($request->input('category'), CrmNotification::CATEGORIES)) {
            $query->where('category', $request->input('category'));
        }

        $perPage = min(100, max(5, (int) $request->integer('per_page', 20)));
        $paginator = $query->paginate($perPage);

        return $this->paginated(
            $paginator,
            fn(CrmNotification $n) => $n->toFrontendPayload($tz),
            'Notifications retrieved.',
            [
                'unread_count' => $user->unreadNotificationsCount(),
                'categories' => CrmNotification::CATEGORIES,
                'severities' => CrmNotification::SEVERITIES,
            ]
        );
    }

    /**
     * Cursor-based polling feed for toast, chime, and badge sync.
     */
    public function feed(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $pref = UserNotificationPreference::forUser($user);
        $tz = $user->timezone ?: 'UTC';
        $afterId = max(0, (int) $request->input('after_id', 0));
        $latestId = (int) (CrmNotification::where('user_id', $user->id)->max('id') ?? 0);
        $unreadCount = $user->unreadNotificationsCount();
        $inQuietHours = $pref->isInQuietHours($tz);

        $items = [];
        if ($afterId > 0 && $latestId > $afterId) {
            $newNotifs = CrmNotification::with('actor')
                ->where('user_id', $user->id)
                ->where('id', '>', $afterId)
                ->orderBy('id', 'asc')
                ->limit(10)
                ->get();

            foreach ($newNotifs as $notif) {
                $payload = $notif->toFrontendPayload($tz);
                $isForceTest = !empty($notif->data['force_test']);
                $categoryEnabled = $pref->isCategoryEnabled($notif->category ?: 'general');
                $isSelfAction = $notif->isSelfAction();

                $shouldToast = $isForceTest || ($pref->in_app_enabled && $categoryEnabled && !$inQuietHours);
                $shouldPlaySound = $shouldToast
                    && $pref->sound_enabled
                    && $pref->sound_volume > 0
                    && ($isForceTest || !$isSelfAction);

                $payload['should_toast'] = $shouldToast;
                $payload['should_play_sound'] = $shouldPlaySound;
                $items[] = $payload;
            }
        }

        return $this->ok([
            'latest_id' => $latestId,
            'unread_count' => $unreadCount,
            'notifications' => $items,
            'preferences' => $pref->toFrontendArray($tz),
        ]);
    }

    public function unreadCount(): JsonResponse
    {
        $user = $this->currentUser();

        return $this->ok([
            'count' => $user->unreadNotificationsCount(),
        ]);
    }

    public function markAsRead(CrmNotification $notification): JsonResponse
    {
        $user = $this->currentUser();
        if ((int) $notification->user_id !== (int) $user->id) {
            return $this->fail('Unauthorized.', 403);
        }

        $notification->markAsRead();

        return $this->ok([
            'notification_id' => $notification->id,
            'unread_count' => $user->unreadNotificationsCount(),
        ], 'Notification marked as read.');
    }

    public function markAllAsRead(): JsonResponse
    {
        $user = $this->currentUser();
        $user->notifications()->whereNull('read_at')->update(['read_at' => now()]);

        return $this->ok([
            'unread_count' => 0,
        ], 'All notifications marked as read.');
    }

    /**
     * Retrieve current user's notification preferences and registered push subscriptions.
     */
    public function settings(): JsonResponse
    {
        $user = $this->currentUser();
        $tz = $user->timezone ?: 'UTC';
        $preference = UserNotificationPreference::forUser($user);

        return $this->ok([
            'preferences' => $preference->toFrontendArray($tz),
            'categories' => CrmNotification::CATEGORIES,
            'vapid_configured' => $this->webPushService->isConfigured(),
            'vapid_public_key' => $this->webPushService->publicKey(),
            'push_subscriptions' => $user->pushSubscriptions()->get()->map(fn(PushSubscription $sub) => [
                'id' => $sub->id,
                'endpoint' => $sub->endpoint,
                'device_label' => $sub->device_label,
                'content_encoding' => $sub->content_encoding,
                'created_at' => $sub->created_at?->toIso8601String(),
                'last_used_at' => $sub->last_used_at?->toIso8601String(),
            ])->values(),
            'mobile_push_configured' => $this->mobilePushService->isConfigured(),
            'mobile_push_devices' => $user->mobilePushTokens()->where('is_active', true)->get()->map(fn(MobilePushToken $token) => [
                'id' => $token->id,
                'platform' => $token->platform,
                'device_id' => $token->device_id,
                'device_name' => $token->device_name,
                'app_version' => $token->app_version,
                'created_at' => $token->created_at?->toIso8601String(),
                'last_used_at' => $token->last_used_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $validated = $request->validate([
            'in_app_enabled' => ['nullable', 'boolean'],
            'sound_enabled' => ['nullable', 'boolean'],
            'sound_volume' => ['required', 'integer', 'min:0', 'max:100'],
            'browser_push_enabled' => ['nullable', 'boolean'],
            'mobile_push_enabled' => ['nullable', 'boolean'],
            'categories' => ['nullable', 'array'],
            'quiet_hours_enabled' => ['nullable', 'boolean'],
            'quiet_hours_start' => ['nullable', 'date_format:H:i'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i'],
        ]);

        $submittedCategories = $request->input('categories', []);
        $categories = [];
        foreach (array_keys(CrmNotification::CATEGORIES) as $key) {
            $categories[$key] = !empty($submittedCategories[$key]);
        }

        $pref = UserNotificationPreference::forUser($user);
        $pref->update([
            'in_app_enabled' => $request->boolean('in_app_enabled'),
            'sound_enabled' => $request->boolean('sound_enabled'),
            'sound_volume' => (int) $validated['sound_volume'],
            'browser_push_enabled' => $request->has('browser_push_enabled')
                ? $request->boolean('browser_push_enabled')
                : $pref->browser_push_enabled,
            'mobile_push_enabled' => $request->has('mobile_push_enabled')
                ? $request->boolean('mobile_push_enabled')
                : $pref->mobile_push_enabled,
            'categories' => $categories,
            'quiet_hours_enabled' => $request->boolean('quiet_hours_enabled'),
            'quiet_hours_start' => ($validated['quiet_hours_start'] ?? null) ?: '22:00',
            'quiet_hours_end' => ($validated['quiet_hours_end'] ?? null) ?: '08:00',
        ]);

        AuditService::log('notification_preferences_updated', $pref, null, [
            'sound_enabled' => $pref->sound_enabled,
            'browser_push_enabled' => $pref->browser_push_enabled,
            'mobile_push_enabled' => $pref->mobile_push_enabled,
            'quiet_hours_enabled' => $pref->quiet_hours_enabled,
        ], $user);

        return $this->ok([
            'preferences' => $pref->fresh()->toFrontendArray($user->timezone),
        ], 'Your notification preferences have been saved.');
    }

    public function subscribePush(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$this->webPushService->isConfigured()) {
            return $this->fail('Web Push VAPID keys are not configured on the server.', 422);
        }

        $validated = $request->validate([
            'endpoint' => ['required', 'url', 'max:2000'],
            'public_key' => ['required', 'string', 'max:500'],
            'auth_token' => ['required', 'string', 'max:500'],
            'content_encoding' => ['nullable', 'string', 'in:aes128gcm,aesgcm'],
            'device_label' => ['nullable', 'string', 'max:150'],
        ]);

        if (!$this->webPushService->isValidPushEndpoint($validated['endpoint'])) {
            return $this->fail('Invalid or disallowed Web Push endpoint URL. Only trusted HTTPS push endpoints are permitted.', 422);
        }

        $sub = $this->webPushService->saveSubscription($user, $validated, $request->userAgent());

        AuditService::log('browser_push_enabled', $sub, null, [
            'device' => $sub->device_label,
        ], $user);

        return $this->ok([
            'subscription' => [
                'id' => $sub->id,
                'device_label' => $sub->device_label,
                'created_at' => $sub->created_at?->toIso8601String(),
            ],
            'device_count' => $user->pushSubscriptions()->count(),
        ], 'Browser push notifications enabled for this device.');
    }

    public function unsubscribePush(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $validated = $request->validate([
            'endpoint' => ['nullable', 'string', 'max:2000'],
            'subscription_id' => ['nullable', 'integer'],
        ]);

        $deleted = $this->webPushService->removeSubscription(
            $user,
            $validated['endpoint'] ?? null,
            isset($validated['subscription_id']) ? (int) $validated['subscription_id'] : null
        );

        if ($deleted > 0) {
            AuditService::log('browser_push_disabled', null, null, [
                'removed_count' => $deleted,
            ], $user);
        }

        return $this->ok([
            'deleted' => $deleted,
            'device_count' => $user->pushSubscriptions()->count(),
        ], 'Browser push subscription removed for this device.');
    }

    public function destroyPushSubscription(PushSubscription $subscription): JsonResponse
    {
        $user = $this->currentUser();
        if ((int) $subscription->user_id !== (int) $user->id) {
            return $this->fail('Unauthorized to manage another user\'s push subscription.', 403);
        }

        $deviceLabel = $subscription->device_label;
        $this->webPushService->removeSubscription($user, null, $subscription->id);

        AuditService::log('browser_push_disabled', null, null, [
            'device' => $deviceLabel,
        ], $user);

        return $this->ok(null, 'Device push subscription removed.');
    }

    public function registerMobilePush(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $validated = $request->validate([
            'expo_push_token' => ['required', 'string', 'max:255'],
            'platform' => ['nullable', 'in:android,ios,unknown'],
            'device_id' => ['nullable', 'string', 'max:128'],
            'device_name' => ['nullable', 'string', 'max:150'],
            'app_version' => ['nullable', 'string', 'max:40'],
            'enable_preference' => ['nullable', 'boolean'],
        ]);

        if (!$this->mobilePushService->isValidExpoPushToken($validated['expo_push_token'])) {
            return $this->fail('Invalid Expo push token format.', 422);
        }

        $record = $this->mobilePushService->registerToken($user, $validated);
        $pref = UserNotificationPreference::forUser($user);

        AuditService::log('mobile_push_enabled', $record, null, [
            'platform' => $record->platform,
            'device_name' => $record->device_name,
        ], $user);

        return $this->ok([
            'device' => [
                'id' => $record->id,
                'platform' => $record->platform,
                'device_id' => $record->device_id,
                'device_name' => $record->device_name,
                'app_version' => $record->app_version,
                'last_used_at' => $record->last_used_at?->toIso8601String(),
                'created_at' => $record->created_at?->toIso8601String(),
            ],
            'preferences' => $pref->toFrontendArray($user->timezone),
        ], 'Mobile device registered for push notifications.');
    }

    public function unregisterMobilePush(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $validated = $request->validate([
            'expo_push_token' => ['nullable', 'string', 'max:255'],
            'device_id' => ['nullable', 'string', 'max:128'],
            'disable_preference' => ['nullable', 'boolean'],
        ]);

        if (empty($validated['expo_push_token']) && empty($validated['device_id'])) {
            return $this->fail('Either expo_push_token or device_id is required.', 422);
        }

        $removed = $this->mobilePushService->unregisterToken(
            $user,
            $validated['expo_push_token'] ?? null,
            $validated['device_id'] ?? null
        );

        $pref = UserNotificationPreference::forUser($user);
        if ($request->boolean('disable_preference', false)) {
            $pref->update(['mobile_push_enabled' => false]);
            $pref = $pref->fresh();
        }

        AuditService::log('mobile_push_unregistered', null, null, [
            'removed_count' => $removed,
            'disable_preference' => $request->boolean('disable_preference', false),
        ], $user);

        return $this->ok([
            'removed' => $removed,
            'preferences' => $pref->toFrontendArray($user->timezone),
        ], 'Mobile push registration removed for this device.');
    }

    public function destroyMobilePushToken(MobilePushToken $tokenRecord): JsonResponse
    {
        $user = $this->currentUser();
        if ((int) $tokenRecord->user_id !== (int) $user->id) {
            return $this->fail('Unauthorized to manage another user\'s mobile push device.', 403);
        }

        $deviceName = $tokenRecord->device_name ?: $tokenRecord->platform;
        $tokenRecord->delete();

        AuditService::log('mobile_push_device_removed', null, null, [
            'device' => $deviceName,
        ], $user);

        return $this->ok(null, 'Mobile push device removed.');
    }

    public function sendTest(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $severity = in_array($request->input('severity'), CrmNotification::SEVERITIES, true)
            ? $request->input('severity')
            : 'info';

        $notif = $this->notificationService->sendInApp(
            $user,
            'CRM Notification Test (' . ucfirst($severity) . ')',
            'Your real-time toast, notification chime, and browser push pipeline are working cleanly!',
            'general',
            route('notifications.index'),
            ['force_test' => true, 'system_generated' => true],
            null,
            $severity,
            'general'
        );

        return $this->ok([
            'notification' => $notif->toFrontendPayload($user->timezone),
            'unread_count' => $user->unreadNotificationsCount(),
        ], 'Test notification dispatched.');
    }
}
