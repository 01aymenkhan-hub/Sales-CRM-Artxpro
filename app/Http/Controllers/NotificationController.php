<?php

namespace App\Http\Controllers;

use App\Models\CrmNotification;
use App\Models\PushSubscription;
use App\Models\UserNotificationPreference;
use App\Services\AuditService;
use App\Services\NotificationService;
use App\Services\WebPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function __construct(
        protected NotificationService $notificationService,
        protected WebPushService $webPushService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();
        $query = $user->notifications()->with('actor');

        if ($request->filled('filter') && $request->input('filter') === 'unread') {
            $query->whereNull('read_at');
        }
        if ($request->filled('category') && array_key_exists($request->input('category'), CrmNotification::CATEGORIES)) {
            $query->where('category', $request->input('category'));
        }

        $notifications = $query->paginate(20)->withQueryString();
        $categories = CrmNotification::CATEGORIES;
        $unreadCount = $user->unreadNotificationsCount();

        return view('notifications.index', compact(
            'notifications',
            'categories',
            'unreadCount'
        ));
    }

    /**
     * Dedicated Notification Settings page (In-App Toasts, Sound, Browser Push, Categories & Quiet Hours)
     */
    public function settings(): View
    {
        $user = Auth::user();
        $preference = UserNotificationPreference::forUser($user);
        $pushSubscriptions = $user->pushSubscriptions()->get();
        $vapidPublicKey = $this->webPushService->publicKey();
        $vapidConfigured = $this->webPushService->isConfigured();
        $categories = CrmNotification::CATEGORIES;

        return view('notifications.settings', compact(
            'preference',
            'pushSubscriptions',
            'vapidPublicKey',
            'vapidConfigured',
            'categories'
        ));
    }

    /**
     * Lightweight, cursor-based real-time notification feed for bottom-right toasts, sound, and bell sync.
     * Strictly scoped to the authenticated user.
     */
    public function feed(Request $request): JsonResponse
    {
        $user = Auth::user();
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

        return response()->json([
            'latest_id' => $latestId,
            'unread_count' => $unreadCount,
            'notifications' => $items,
            'preferences' => $pref->toFrontendArray($tz),
        ]);
    }

    public function markAsRead(CrmNotification $notification): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        if ($notification->user_id !== $user->id) {
            abort(403);
        }

        $notification->markAsRead();

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'unread_count' => $user->unreadNotificationsCount(),
            ]);
        }

        if ($notification->action_url) {
            return redirect($notification->action_url);
        }

        return back()->with('success', 'Notification marked as read.');
    }

    public function markAllAsRead(): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        $user->notifications()->whereNull('read_at')->update(['read_at' => now()]);

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'unread_count' => 0,
            ]);
        }

        return back()->with('success', 'All notifications marked as read.');
    }

    public function unreadCount(): JsonResponse
    {
        $user = Auth::user();
        return response()->json([
            'count' => $user->unreadNotificationsCount(),
        ]);
    }

    /**
     * Update authenticated user's isolated notification preferences
     */
    public function updatePreferences(Request $request): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        $validated = $request->validate([
            'in_app_enabled' => ['nullable', 'boolean'],
            'sound_enabled' => ['nullable', 'boolean'],
            'sound_volume' => ['required', 'integer', 'min:0', 'max:100'],
            'browser_push_enabled' => ['nullable', 'boolean'],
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
            'browser_push_enabled' => $request->boolean('browser_push_enabled'),
            'categories' => $categories,
            'quiet_hours_enabled' => $request->boolean('quiet_hours_enabled'),
            'quiet_hours_start' => ($validated['quiet_hours_start'] ?? null) ?: '22:00',
            'quiet_hours_end' => ($validated['quiet_hours_end'] ?? null) ?: '08:00',
        ]);

        AuditService::log('notification_preferences_updated', $pref, null, [
            'sound_enabled' => $pref->sound_enabled,
            'browser_push_enabled' => $pref->browser_push_enabled,
            'quiet_hours_enabled' => $pref->quiet_hours_enabled,
        ], $user);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Your notification preferences have been saved.',
                'preferences' => $pref->fresh()->toFrontendArray($user->timezone),
            ]);
        }

        return back()->with('success', 'Your notification preferences have been updated.');
    }

    /**
     * Store or refresh a browser Web Push subscription for the authenticated user
     */
    public function subscribePush(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$this->webPushService->isConfigured()) {
            return response()->json([
                'success' => false,
                'message' => 'Web Push VAPID keys are not configured on the server.',
            ], 422);
        }

        $validated = $request->validate([
            'endpoint' => ['required', 'url', 'max:2000'],
            'public_key' => ['required', 'string', 'max:500'],
            'auth_token' => ['required', 'string', 'max:500'],
            'content_encoding' => ['nullable', 'string', 'in:aes128gcm,aesgcm'],
            'device_label' => ['nullable', 'string', 'max:150'],
        ]);

        if (!$this->webPushService->isValidPushEndpoint($validated['endpoint'])) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or disallowed Web Push endpoint URL. Only trusted HTTPS push endpoints are permitted.',
            ], 422);
        }

        $sub = $this->webPushService->saveSubscription($user, $validated, $request->userAgent());

        AuditService::log('browser_push_enabled', $sub, null, [
            'device' => $sub->device_label,
        ], $user);

        return response()->json([
            'success' => true,
            'message' => 'Browser push notifications enabled for this device.',
            'subscription' => [
                'id' => $sub->id,
                'device_label' => $sub->device_label,
                'created_at' => $sub->created_at?->diffForHumans(),
            ],
            'device_count' => $user->pushSubscriptions()->count(),
        ]);
    }

    /**
     * Unsubscribe current browser endpoint for the authenticated user
     */
    public function unsubscribePush(Request $request): JsonResponse
    {
        $user = Auth::user();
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

        return response()->json([
            'success' => true,
            'deleted' => $deleted,
            'device_count' => $user->pushSubscriptions()->count(),
            'message' => 'Browser push subscription removed for this device.',
        ]);
    }

    /**
     * Remove a specific connected browser/device subscription (strictly owner-scoped)
     */
    public function destroyPushSubscription(PushSubscription $subscription): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        if ($subscription->user_id !== $user->id) {
            abort(403, 'Unauthorized to manage another user\'s push subscription.');
        }

        $deviceLabel = $subscription->device_label;
        $this->webPushService->removeSubscription($user, null, $subscription->id);

        AuditService::log('browser_push_disabled', null, null, [
            'device' => $deviceLabel,
        ], $user);

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Device push subscription removed.');
    }

    /**
     * Trigger a real test notification (Toast + Sound + Browser Push) for the authenticated user
     */
    public function sendTest(Request $request): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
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

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'notification' => $notif->toFrontendPayload($user->timezone),
                'unread_count' => $user->unreadNotificationsCount(),
            ]);
        }

        return back()->with('success', 'Test notification dispatched!');
    }
}
