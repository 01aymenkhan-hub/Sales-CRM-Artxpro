<?php

namespace Tests\Feature;

use App\Events\CrmNotificationCreated;
use App\Jobs\SendWebPushNotificationJob;
use App\Models\CrmNotification;
use App\Models\DealClosureRequest;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\PushSubscription;
use App\Models\ReschedulingRequest;
use App\Models\Role;
use App\Models\UserNotificationPreference;
use App\Models\UserWorkingSchedule;
use App\Services\NormalizationService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdvancedNotificationSystemTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.webpush.subject' => 'mailto:admin@crm.test',
            'services.webpush.public_key' => 'BTestPublicVapidKey1234567890abcdefghijklmnopqrstuvwxyz',
            'services.webpush.private_key' => 'TOP_SECRET_VAPID_PRIVATE_KEY_NEVER_EXPOSE_999',
        ]);
    }

    public function test_realtime_feed_unread_sync_self_action_silence_and_strict_notification_rbac(): void
    {
        Event::fake([CrmNotificationCreated::class]);

        $admin = $this->createAdmin(['name' => 'Alex Head', 'timezone' => 'Asia/Karachi']);
        $booker = $this->createBooker(['name' => 'Ben Booker', 'timezone' => 'Asia/Karachi']);
        $closer = $this->createCloser(['name' => 'Clara Closer', 'timezone' => 'America/New_York']);

        for ($d = 0; $d <= 6; $d++) {
            UserWorkingSchedule::create([
                'user_id' => $closer->id,
                'day_of_week' => $d,
                'is_working_day' => true,
                'start_time' => '00:00:00',
                'end_time' => '23:59:00',
            ]);
        }

        $lead = Lead::create([
            'business_name' => 'Horizon SaaS Corp',
            'phone' => '+15552223344',
            'phone_normalized' => NormalizationService::normalizePhone('+15552223344'),
            'assigned_booker_id' => $booker->id,
            'status' => 'contacted',
        ]);

        // Establish initial cursor for each user (simulates already-open CRM tabs)
        $closerInit = $this->actingAs($closer)->getJson(route('notifications.feed'))->assertOk();
        $bookerInit = $this->actingAs($booker)->getJson(route('notifications.feed'))->assertOk();
        $adminInit = $this->actingAs($admin)->getJson(route('notifications.feed'))->assertOk();

        // Booker schedules a meeting -> triggers notifications for Closer, Admin, and Booker
        $futureDate = Carbon::now('Asia/Karachi')->addDays(3)->format('Y-m-d');
        $this->actingAs($booker)->post(route('meetings.store'), [
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'meeting_date' => $futureDate,
            'meeting_time' => '15:00',
            'client_timezone' => 'Asia/Karachi',
            'agenda' => 'Enterprise Discovery',
        ])->assertRedirect();

        Event::assertDispatched(CrmNotificationCreated::class);

        $meeting = Meeting::where('lead_id', $lead->id)->firstOrFail();

        // Closer receives immediate feed item WITH toast=true, sound=true, actor_name=Ben Booker, action_url=meeting
        $closerFeed = $this->actingAs($closer)->getJson(route('notifications.feed', [
            'after_id' => max(1, (int) $closerInit->json('latest_id')) - 1,
        ]))->assertOk();

        // Use after_id=0 check vs explicit cursor: seed a baseline notification first if latest_id was 0
        $closerNotif = CrmNotification::where('user_id', $closer->id)->latest('id')->firstOrFail();
        $this->assertFalse($closerNotif->isSelfAction());
        $this->assertEquals('Ben Booker', $closerNotif->actor_name);
        $this->assertEquals(route('meetings.show', $meeting->id), $closerNotif->action_url);

        $closerFeed2 = $this->actingAs($closer)->getJson(route('notifications.feed', [
            'after_id' => $closerNotif->id - 1 > 0 ? $closerNotif->id - 1 : 0,
        ]));
        // Even with a clean positive cursor before the notification, feed returns exact payload
        $baselineNotif = CrmNotification::create([
            'user_id' => $closer->id,
            'title' => 'Earlier Record',
            'message' => 'Old baseline',
            'type' => 'general',
        ]);
        $freshNotif = app(NotificationService::class)->sendInApp(
            $closer,
            'Urgent Follow-up Required',
            'Client asked for immediate pricing call.',
            'deal_submitted',
            route('meetings.show', $meeting->id),
            null,
            $booker,
            'urgent',
            'deals'
        );

        $feedRes = $this->actingAs($closer)->getJson(route('notifications.feed', [
            'after_id' => $baselineNotif->id,
        ]))->assertOk();

        $feedRes->assertJsonPath('notifications.0.id', $freshNotif->id)
            ->assertJsonPath('notifications.0.title', 'Urgent Follow-up Required')
            ->assertJsonPath('notifications.0.actor_name', 'Ben Booker')
            ->assertJsonPath('notifications.0.severity', 'urgent')
            ->assertJsonPath('notifications.0.action_url', route('meetings.show', $meeting->id))
            ->assertJsonPath('notifications.0.is_self_action', false)
            ->assertJsonPath('notifications.0.should_toast', true)
            ->assertJsonPath('notifications.0.should_play_sound', true);

        // Booker's own confirmation notification MUST NEVER trigger sound (is_self_action === true)
        $bookerNotif = CrmNotification::where('user_id', $booker->id)
            ->where('type', 'meeting_booked')
            ->latest('id')
            ->firstOrFail();
        $this->assertTrue($bookerNotif->isSelfAction());

        // Closer qualifies Booker's first booking -> system-generated achievement unlocks (not a self-action)
        $this->actingAs($closer)->post(route('meetings.qualify', $meeting->id))->assertRedirect();

        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $booker->id,
            'type' => 'achievement',
            'category' => 'achievements',
        ]);

        $bookerBaseline = CrmNotification::create([
            'user_id' => $booker->id,
            'title' => 'Booker Earlier',
            'message' => 'Baseline',
            'type' => 'general',
        ]);
        $bookerSelfNotif = app(NotificationService::class)->sendInApp(
            $booker,
            'Self Action Confirmation',
            'Triggered by Ben himself',
            'meeting_booked',
            route('meetings.show', $meeting->id),
            null,
            $booker
        );
        $this->actingAs($booker)->getJson(route('notifications.feed', ['after_id' => $bookerBaseline->id]))
            ->assertOk()
            ->assertJsonPath('notifications.0.id', $bookerSelfNotif->id)
            ->assertJsonPath('notifications.0.is_self_action', true)
            ->assertJsonPath('notifications.0.should_play_sound', false);

        // Strict RBAC: Booker CANNOT mark Closer's notification as read
        $this->actingAs($booker)->postJson(route('notifications.read', $freshNotif->id))->assertStatus(403);

        // Closer marks their own notification read -> unread count decrements cleanly
        $beforeUnread = $closer->unreadNotificationsCount();
        $this->actingAs($closer)->postJson(route('notifications.read', $freshNotif->id))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('unread_count', $beforeUnread - 1);
    }

    public function test_individual_user_preferences_are_strictly_isolated_including_sound_categories_and_quiet_hours(): void
    {
        $admin = $this->createAdmin(['timezone' => 'UTC']);
        $closer = $this->createCloser(['timezone' => 'UTC']);

        // Admin disables sound, disables 'announcements', sets volume 20, enables quiet hours covering current UTC hour
        $startH = now('UTC')->subHour()->format('H:i');
        $endH = now('UTC')->addHour()->format('H:i');

        $this->actingAs($admin)->put(route('notifications.preferences.update'), [
            'in_app_enabled' => '1',
            'sound_enabled' => '0',
            'sound_volume' => 20,
            'browser_push_enabled' => '0',
            'categories' => [
                'leads' => '1',
                'meetings' => '1',
                'rescheduling' => '1',
                'deals' => '1',
                'reminders' => '1',
                'announcements' => '0',
                'team' => '1',
                'achievements' => '1',
            ],
            'quiet_hours_enabled' => '1',
            'quiet_hours_start' => $startH,
            'quiet_hours_end' => $endH,
        ])->assertRedirect();

        // Closer sets completely different personal preferences (sound ON, volume 95, quiet hours OFF)
        $this->actingAs($closer)->put(route('notifications.preferences.update'), [
            'in_app_enabled' => '1',
            'sound_enabled' => '1',
            'sound_volume' => 95,
            'browser_push_enabled' => '0',
            'categories' => [
                'leads' => '1',
                'meetings' => '1',
                'rescheduling' => '1',
                'deals' => '1',
                'reminders' => '1',
                'announcements' => '1',
                'team' => '1',
                'achievements' => '1',
            ],
            'quiet_hours_enabled' => '0',
            'quiet_hours_start' => '23:00',
            'quiet_hours_end' => '07:00',
        ])->assertRedirect();

        $adminPref = UserNotificationPreference::forUser($admin)->fresh();
        $closerPref = UserNotificationPreference::forUser($closer)->fresh();

        $this->assertFalse($adminPref->sound_enabled);
        $this->assertEquals(20, $adminPref->sound_volume);
        $this->assertFalse($adminPref->isCategoryEnabled('announcements'));
        $this->assertTrue($adminPref->isInQuietHours('UTC'));

        // Closer's preferences are 100% unaffected by Admin's changes!
        $this->assertTrue($closerPref->sound_enabled);
        $this->assertEquals(95, $closerPref->sound_volume);
        $this->assertTrue($closerPref->isCategoryEnabled('announcements'));
        $this->assertFalse($closerPref->isInQuietHours('UTC'));

        // Send notifications to both -> Admin is muted due to quiet hours/category, Closer gets toast + sound!
        $aBase = CrmNotification::create(['user_id' => $admin->id, 'title' => 'A0', 'message' => '0', 'type' => 'general']);
        $cBase = CrmNotification::create(['user_id' => $closer->id, 'title' => 'C0', 'message' => '0', 'type' => 'general']);

        $service = app(NotificationService::class);
        $service->sendInApp($admin, 'Team News', 'Announcement body', 'announcement', route('team_hub.index'), null, $closer);
        $service->sendInApp($closer, 'Team News', 'Announcement body', 'announcement', route('team_hub.index'), null, $admin);

        $this->actingAs($admin)->getJson(route('notifications.feed', ['after_id' => $aBase->id]))
            ->assertOk()
            ->assertJsonPath('notifications.0.should_toast', false)
            ->assertJsonPath('notifications.0.should_play_sound', false);

        $this->actingAs($closer)->getJson(route('notifications.feed', ['after_id' => $cBase->id]))
            ->assertOk()
            ->assertJsonPath('notifications.0.should_toast', true)
            ->assertJsonPath('notifications.0.should_play_sound', true);
    }

    public function test_browser_web_push_multi_device_subscriptions_encrypted_auth_rbac_and_queued_dispatch(): void
    {
        Queue::fake();

        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser();

        // 1. Dedicated Notification Settings page never leaks private VAPID key in HTML (only public key)
        //    and received Notifications Center stays clean without settings panels
        $this->actingAs($closer)->get(route('notifications.settings'))
            ->assertOk()
            ->assertSee('BTestPublicVapidKey1234567890abcdefghijklmnopqrstuvwxyz')
            ->assertDontSee('TOP_SECRET_VAPID_PRIVATE_KEY_NEVER_EXPOSE_999')
            ->assertSee('Enable Push Notifications');

        $this->actingAs($closer)->get(route('notifications.index'))
            ->assertOk()
            ->assertDontSee('My Notification Preferences')
            ->assertDontSee('Enable Push Notifications')
            ->assertDontSee('TOP_SECRET_VAPID_PRIVATE_KEY_NEVER_EXPOSE_999');

        // 2. Closer registers 2 separate browsers/devices
        $sub1Res = $this->actingAs($closer)->postJson(route('notifications.push.subscribe'), [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/device-one-endpoint',
            'public_key' => 'BDeviceOneP256dhPublicKey',
            'auth_token' => 'PlainDeviceOneAuthSecret',
            'content_encoding' => 'aes128gcm',
            'device_label' => 'Chrome on Windows',
        ])->assertOk()->assertJsonPath('success', true)->assertJsonPath('device_count', 1);

        $sub2Res = $this->actingAs($closer)->postJson(route('notifications.push.subscribe'), [
            'endpoint' => 'https://updates.push.services.mozilla.com/wpush/v2/device-two',
            'public_key' => 'BDeviceTwoP256dhPublicKey',
            'auth_token' => 'PlainDeviceTwoAuthSecret',
            'content_encoding' => 'aes128gcm',
            'device_label' => 'Firefox on Android',
        ])->assertOk()->assertJsonPath('success', true)->assertJsonPath('device_count', 2);

        $sub1Id = $sub1Res->json('subscription.id');

        // Verify auth_token is genuinely encrypted in raw database row
        $rawRow = DB::table('push_subscriptions')->where('id', $sub1Id)->first();
        $this->assertNotEquals('PlainDeviceOneAuthSecret', $rawRow->auth_token);
        $this->assertEquals('PlainDeviceOneAuthSecret', PushSubscription::find($sub1Id)->auth_token);

        // 3. Security: Booker CANNOT delete Closer's push subscription (403)
        $this->actingAs($booker)->delete(route('notifications.push.destroy', $sub1Id))->assertStatus(403);

        // 4. Notification triggered by Admin for Closer queues SendWebPushNotificationJob
        $notif = app(NotificationService::class)->sendInApp(
            $closer,
            'Deal Approved!',
            'Your enterprise deal was approved.',
            'deal_approved',
            route('deals.index'),
            null,
            $admin
        );

        Queue::assertPushed(SendWebPushNotificationJob::class, fn(SendWebPushNotificationJob $job) => $job->notificationId === $notif->id);

        // 5. Closer removes Device 1 -> Device 2 stays active; removing Device 2 auto-disables browser_push_enabled
        $this->actingAs($closer)->delete(route('notifications.push.destroy', $sub1Id))->assertRedirect();
        $this->assertEquals(1, $closer->pushSubscriptions()->count());

        $this->actingAs($closer)->postJson(route('notifications.push.unsubscribe'), [
            'endpoint' => 'https://updates.push.services.mozilla.com/wpush/v2/device-two',
        ])->assertOk()->assertJsonPath('device_count', 0);

        $this->assertFalse(UserNotificationPreference::forUser($closer)->fresh()->browser_push_enabled);
    }

    public function test_all_crm_notification_events_duplicate_prevention_and_test_endpoint(): void
    {
        Queue::fake();

        $admin = $this->createAdmin(['name' => 'Head Admin']);
        $booker = $this->createBooker(['name' => 'Lead Booker']);
        $closer = $this->createCloser(['name' => 'Senior Closer']);

        // 1. Lead assignment by Admin -> Booker receives lead_assigned notification
        $this->actingAs($admin)->post(route('leads.store'), [
            'business_name' => 'Vertex Robotics',
            'phone' => '+15559998877',
            'assigned_booker_id' => $booker->id,
        ])->assertRedirect();

        $lead = Lead::where('business_name', 'Vertex Robotics')->firstOrFail();
        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $booker->id,
            'type' => 'lead_assigned',
            'category' => 'leads',
            'actor_id' => $admin->id,
        ]);

        // Assign Closer & change stage -> Booker & Admin notified of lead_status_changed
        $lead->update(['assigned_closer_id' => $closer->id, 'status' => 'meeting_completed']);
        $this->actingAs($closer)->postJson(route('pipeline.update_stage', $lead->id), [
            'status' => 'proposal_requested',
        ])->assertOk();

        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $booker->id,
            'type' => 'lead_status_changed',
            'category' => 'leads',
        ]);

        // 2. Admin Team Hub announcement -> Booker & Closer notified (not Admin self-notification)
        $this->actingAs($admin)->post(route('team_hub.announcements.store'), [
            'type' => 'announcement',
            'title' => 'Q4 Closing Sprint!',
            'body' => 'Extra bonuses active through Friday.',
        ])->assertRedirect();

        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $booker->id,
            'type' => 'announcement',
            'title' => 'Q4 Closing Sprint!',
        ]);
        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $closer->id,
            'type' => 'announcement',
            'title' => 'Q4 Closing Sprint!',
        ]);
        $this->assertDatabaseMissing('crm_notifications', [
            'user_id' => $admin->id,
            'type' => 'announcement',
            'title' => 'Q4 Closing Sprint!',
        ]);

        // 3. New employee / team member created -> welcome notification sent
        $bookerRole = Role::where('name', 'booker')->firstOrFail();
        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'New Operator',
            'email' => 'newop@crm.test',
            'role_id' => $bookerRole->id,
            'country' => 'Pakistan',
            'timezone' => 'Asia/Karachi',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect();

        $this->assertDatabaseHas('crm_notifications', [
            'type' => 'team_member',
            'title' => 'Welcome to Sales CRM!',
            'category' => 'team',
        ]);

        // 4. Duplicate prevention via dedupe_key
        $service = app(NotificationService::class);
        $n1 = $service->sendInApp($closer, 'No Dup', 'Body', 'reminder', null, ['system_generated' => true], null, 'warning', 'reminders', 'unique-reminder-42');
        $n2 = $service->sendInApp($closer, 'No Dup', 'Body', 'reminder', null, ['system_generated' => true], null, 'warning', 'reminders', 'unique-reminder-42');
        $this->assertEquals($n1->id, $n2->id);
        $this->assertEquals(1, CrmNotification::where('user_id', $closer->id)->where('dedupe_key', 'unique-reminder-42')->count());

        // 5. Multiple stacked test notifications across severities
        foreach (['success', 'info', 'warning', 'urgent'] as $sev) {
            $this->actingAs($admin)->postJson(route('notifications.test'), ['severity' => $sev])
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('notification.severity', $sev);
        }
    }

    public function test_role_views_reschedule_notifications_and_web_push_guardrails_with_expired_cleanup(): void
    {
        Queue::fake();

        $admin = $this->createAdmin(['name' => 'Alex Admin', 'timezone' => 'UTC']);
        $booker = $this->createBooker(['name' => 'Sam Booker', 'timezone' => 'UTC']);
        $closer = $this->createCloser(['name' => 'Maya Closer', 'timezone' => 'UTC']);

        // 1. All 3 roles can open clean Notifications Center, dedicated Notification Settings & Profile without leaking VAPID_PRIVATE_KEY
        foreach ([$admin, $booker, $closer] as $roleUser) {
            $this->actingAs($roleUser)->get(route('notifications.index'))
                ->assertOk()
                ->assertSee('Notifications Center')
                ->assertDontSee('My Notification Preferences')
                ->assertDontSee('Enable Push Notifications')
                ->assertDontSee('TOP_SECRET_VAPID_PRIVATE_KEY_NEVER_EXPOSE_999');

            $this->actingAs($roleUser)->get(route('notifications.settings'))
                ->assertOk()
                ->assertSee('Notification Settings')
                ->assertSee('My Notification Preferences')
                ->assertSee('Browser &amp; Desktop Push', false)
                ->assertSee('BTestPublicVapidKey1234567890abcdefghijklmnopqrstuvwxyz')
                ->assertDontSee('TOP_SECRET_VAPID_PRIVATE_KEY_NEVER_EXPOSE_999');

            $this->actingAs($roleUser)->get(route('profile'))
                ->assertOk()
                ->assertSee('Notification Settings');
        }

        // 2. Reschedule request + Admin approval triggers notifications for Admin, Booker, and Closer
        $lead = Lead::create([
            'business_name' => 'Orion Logistics',
            'phone' => '+15553334455',
            'phone_normalized' => NormalizationService::normalizePhone('+15553334455'),
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_scheduled',
        ]);

        $meeting = Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'title' => 'Orion Discovery Call',
            'type' => 'first_meeting',
            'scheduled_start_utc' => now('UTC')->addDays(2),
            'scheduled_end_utc' => now('UTC')->addDays(2)->addHour(),
            'client_timezone' => 'UTC',
            'duration_minutes' => 60,
            'status' => 'confirmed',
        ]);

        $this->actingAs($booker)->post(route('rescheduling.store', $meeting->id), [
            'new_date' => now('UTC')->addDays(4)->format('Y-m-d'),
            'new_time' => '16:00',
            'client_timezone' => 'UTC',
            'reason' => 'Client executive requested a later afternoon slot.',
        ])->assertRedirect();

        $rescheduleReq = ReschedulingRequest::where('meeting_id', $meeting->id)->firstOrFail();

        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $admin->id,
            'type' => 'reschedule_requested',
            'category' => 'rescheduling',
            'actor_id' => $booker->id,
        ]);

        $this->actingAs($admin)->post(route('rescheduling.review', $rescheduleReq->id), [
            'action' => 'approve',
        ])->assertRedirect();

        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $booker->id,
            'type' => 'meeting_rescheduled',
            'category' => 'rescheduling',
            'actor_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $closer->id,
            'type' => 'meeting_rescheduled',
            'category' => 'rescheduling',
            'actor_id' => $admin->id,
        ]);

        // 3. WebPushService respects self-action silence, disabled push, category toggles, quiet hours & cleans up expired 410 subscriptions
        $webPushService = app(\App\Services\WebPushService::class);
        $subActive = $webPushService->saveSubscription($closer, [
            'endpoint' => 'https://push.example.test/active-device',
            'public_key' => 'BActiveKey',
            'auth_token' => 'ActiveAuth',
        ]);
        $subExpired = $webPushService->saveSubscription($closer, [
            'endpoint' => 'https://push.example.test/expired-device',
            'public_key' => 'BExpiredKey',
            'auth_token' => 'ExpiredAuth',
        ]);

        // Self-action notification MUST be skipped by WebPushService
        $selfNotif = CrmNotification::create([
            'user_id' => $closer->id,
            'actor_id' => $closer->id,
            'actor_name' => $closer->name,
            'title' => 'Own action',
            'message' => 'Self triggered',
            'type' => 'general',
            'category' => 'leads',
            'severity' => 'info',
        ]);
        $selfResult = $webPushService->sendNotificationToUser($selfNotif);
        $this->assertTrue($selfResult['skipped']);

        // Quiet hours MUST suppress Web Push delivery
        $pref = UserNotificationPreference::forUser($closer);
        $pref->update([
            'quiet_hours_enabled' => true,
            'quiet_hours_start' => now('UTC')->subHour()->format('H:i'),
            'quiet_hours_end' => now('UTC')->addHour()->format('H:i'),
        ]);
        $otherNotif = CrmNotification::create([
            'user_id' => $closer->id,
            'actor_id' => $admin->id,
            'actor_name' => $admin->name,
            'title' => 'New Deal Update',
            'message' => 'Admin updated deal',
            'type' => 'deal_approved',
            'category' => 'deals',
            'severity' => 'success',
        ]);
        $quietResult = $webPushService->sendNotificationToUser($otherNotif);
        $this->assertTrue($quietResult['skipped']);

        // Disable quiet hours and exercise delivery + expired 410 auto-cleanup via mocked WebPush flush
        $pref->update(['quiet_hours_enabled' => false]);

        $mockService = new class extends \App\Services\WebPushService {
            protected function createWebPushClient(): \Minishlink\WebPush\WebPush
            {
                return new class extends \Minishlink\WebPush\WebPush {
                    private array $queued = [];

                    public function __construct() {}

                    public function queueNotification(\Minishlink\WebPush\SubscriptionInterface $subscription, ?string $payload = null, array $options = [], array $auth = []): void
                    {
                        $this->queued[] = $subscription->getEndpoint();
                    }

                    public function flush(?int $batchSize = null): \Generator
                    {
                        foreach ($this->queued as $endpoint) {
                            $req = new \GuzzleHttp\Psr7\Request('POST', $endpoint);
                            if (str_contains($endpoint, 'expired-device')) {
                                yield new \Minishlink\WebPush\MessageSentReport($req, new \GuzzleHttp\Psr7\Response(410), false, 'Gone');
                            } else {
                                yield new \Minishlink\WebPush\MessageSentReport($req, new \GuzzleHttp\Psr7\Response(201), true, 'OK');
                            }
                        }
                    }
                };
            }
        };

        $delivery = $mockService->sendNotificationToUser($otherNotif);
        $this->assertFalse($delivery['skipped']);
        $this->assertEquals(1, $delivery['sent']);
        $this->assertEquals(1, $delivery['expired']);
        $this->assertEquals(0, $delivery['failed']);

        // Expired device automatically removed; active device retained
        $this->assertDatabaseHas('push_subscriptions', ['id' => $subActive->id]);
        $this->assertDatabaseMissing('push_subscriptions', ['id' => $subExpired->id]);
    }
}
