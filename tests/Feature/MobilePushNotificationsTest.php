<?php

namespace Tests\Feature;

use App\Jobs\SendMobilePushNotificationJob;
use App\Jobs\SendWebPushNotificationJob;
use App\Models\ApiToken;
use App\Models\CrmNotification;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MobilePushDelivery;
use App\Models\MobilePushToken;
use App\Models\PipelineStage;
use App\Models\PushSubscription;
use App\Models\ReschedulingRequest;
use App\Models\UserNotificationPreference;
use App\Services\MobilePushService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MobilePushNotificationsTest extends TestCase
{
    public function test_mobile_push_token_registration_multi_device_refresh_account_switch_and_logout_cleanup(): void
    {
        $booker = $this->createBooker(['name' => 'Booker Alpha']);
        $closer = $this->createCloser(['name' => 'Closer Beta']);

        $bookerToken = ApiToken::issueFor($booker)['plain_text_token'];
        $closerToken = ApiToken::issueFor($closer)['plain_text_token'];

        // Invalid token format must be rejected
        $this->withHeader('Authorization', 'Bearer ' . $bookerToken)
            ->postJson('/api/v1/notifications/mobile-push/register', [
                'expo_push_token' => 'not-a-valid-token',
                'platform' => 'android',
            ])
            ->assertStatus(422);

        // Register Device 1 & enable preference
        $res1 = $this->withHeader('Authorization', 'Bearer ' . $bookerToken)
            ->postJson('/api/v1/notifications/mobile-push/register', [
                'expo_push_token' => 'ExponentPushToken[bookerDev1InitialToken01]',
                'platform' => 'android',
                'device_id' => 'physical-phone-1',
                'device_name' => 'Pixel 8 Pro',
                'app_version' => '1.0.0',
                'enable_preference' => true,
            ]);

        $res1->assertOk()
            ->assertJsonPath('data.preferences.mobile_push_enabled', true)
            ->assertJsonPath('data.device.platform', 'android');

        // Register Device 2 on the same account (multiple devices supported)
        $this->withHeader('Authorization', 'Bearer ' . $bookerToken)
            ->postJson('/api/v1/notifications/mobile-push/register', [
                'expo_push_token' => 'ExponentPushToken[bookerDev2TabletToken02]',
                'platform' => 'ios',
                'device_id' => 'physical-tablet-2',
                'device_name' => 'iPad Air',
            ])
            ->assertOk();

        $this->assertSame(2, MobilePushToken::where('user_id', $booker->id)->count());

        // Settings response returns sanitized device metadata and never leaks raw push token
        $settingsRes = $this->withHeader('Authorization', 'Bearer ' . $bookerToken)
            ->getJson('/api/v1/notifications/settings')
            ->assertOk()
            ->assertJsonPath('data.mobile_push_configured', true)
            ->assertJsonPath('data.preferences.mobile_push_enabled', true);

        $this->assertCount(2, $settingsRes->json('data.mobile_push_devices'));
        $this->assertStringNotContainsString('ExponentPushToken[bookerDev1InitialToken01]', $settingsRes->getContent());

        // Token rotation on Device 1 removes stale rotated token without dropping Device 2
        $this->withHeader('Authorization', 'Bearer ' . $bookerToken)
            ->postJson('/api/v1/notifications/mobile-push/register', [
                'expo_push_token' => 'ExponentPushToken[bookerDev1RotatedToken03]',
                'platform' => 'android',
                'device_id' => 'physical-phone-1',
                'device_name' => 'Pixel 8 Pro',
            ])
            ->assertOk();

        $this->assertSame(2, MobilePushToken::where('user_id', $booker->id)->count());
        $this->assertDatabaseMissing('mobile_push_tokens', [
            'token_hash' => MobilePushToken::hashFor('ExponentPushToken[bookerDev1InitialToken01]'),
        ]);

        // Account switch: Closer logs in on physical-phone-1 with the same token
        $this->withHeader('Authorization', 'Bearer ' . $closerToken)
            ->postJson('/api/v1/notifications/mobile-push/register', [
                'expo_push_token' => 'ExponentPushToken[bookerDev1RotatedToken03]',
                'platform' => 'android',
                'device_id' => 'physical-phone-1',
                'enable_preference' => true,
            ])
            ->assertOk();

        $this->assertSame(1, MobilePushToken::where('user_id', $booker->id)->count());
        $this->assertSame(1, MobilePushToken::where('user_id', $closer->id)->count());

        // Cross-user deletion must be forbidden
        $bookerDeviceId = MobilePushToken::where('user_id', $booker->id)->value('id');
        $this->withHeader('Authorization', 'Bearer ' . $closerToken)
            ->deleteJson("/api/v1/notifications/mobile-push/{$bookerDeviceId}")
            ->assertStatus(403);

        // Logout unregister stops device pushes while preserving Closer's mobile_push_enabled preference
        $this->withHeader('Authorization', 'Bearer ' . $closerToken)
            ->postJson('/api/v1/notifications/mobile-push/unregister', [
                'device_id' => 'physical-phone-1',
                'disable_preference' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.removed', 1)
            ->assertJsonPath('data.preferences.mobile_push_enabled', true);

        $this->assertSame(0, MobilePushToken::where('user_id', $closer->id)->count());
    }

    public function test_mobile_push_delivery_uses_same_notification_id_sanitizes_lock_screen_and_targets_recipients(): void
    {
        $sentRequests = [];
        Http::fake(function (ClientRequest $request) use (&$sentRequests) {
            $payload = $request->data();
            $sentRequests[] = $payload;

            $tickets = array_map(
                fn($_, $idx) => ['status' => 'ok', 'id' => 'expo-ticket-' . $idx],
                $payload,
                array_keys($payload)
            );

            return Http::response(['data' => $tickets], 200);
        });

        $admin = $this->createAdmin(['name' => 'Sales Head']);
        $booker = $this->createBooker(['name' => 'Booker Sam']);
        $closer = $this->createCloser(['name' => 'Closer Mia']);

        $pushService = app(MobilePushService::class);
        foreach ([
            [$admin, 'ExponentPushToken[adminToken001]', 'dev-admin'],
            [$booker, 'ExponentPushToken[bookerToken001]', 'dev-booker'],
            [$closer, 'ExponentPushToken[closerToken001]', 'dev-closer'],
        ] as [$user, $token, $devId]) {
            $pushService->registerToken($user, [
                'expo_push_token' => $token,
                'platform' => 'android',
                'device_id' => $devId,
                'enable_preference' => true,
            ]);
        }

        $stage = PipelineStage::first();
        $lead = Lead::create([
            'business_name' => 'Confidential Health Systems LLC',
            'phone' => '+15559876543',
            'phone_normalized' => '15559876543',
            'client_name' => 'Dr. Evelyn Vance',
            'email' => 'evelyn@secret.test',
            'country' => 'United States',
            'status' => 'new',
            'calling_column_id' => $stage?->id,
            'assigned_booker_id' => $booker->id,
        ]);

        $notifications = app(NotificationService::class);
        $notifications->notifyLeadAssigned($lead, $booker, $admin, 'Booker');

        $bookerNotif = CrmNotification::where('user_id', $booker->id)->latest('id')->first();
        $this->assertNotNull($bookerNotif);

        $this->assertCount(1, $sentRequests);
        $leadPush = $sentRequests[0][0];
        $this->assertSame('ExponentPushToken[bookerToken001]', $leadPush['to']);
        $this->assertSame('default', $leadPush['sound']);
        $this->assertSame($bookerNotif->id, $leadPush['data']['notification_id']);
        $this->assertSame('LeadDetail', $leadPush['data']['target_screen']);
        $this->assertSame(['leadId' => $lead->id], $leadPush['data']['target_params']);

        // Lock-screen preview must NOT contain sensitive lead, phone, or client details
        $this->assertStringNotContainsString('Confidential Health Systems', $leadPush['title'] . ' ' . $leadPush['body']);
        $this->assertStringNotContainsString('+15559876543', $leadPush['title'] . ' ' . $leadPush['body']);
        $this->assertStringNotContainsString('Evelyn', $leadPush['title'] . ' ' . $leadPush['body']);

        // Meeting assignment notification goes to assigned Closer with MeetingDetail target
        $meeting = Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'assigned_to_sales_head' => false,
            'title' => 'Private Architecture Discovery',
            'scheduled_start_utc' => Carbon::now('UTC')->addDay(),
            'scheduled_end_utc' => Carbon::now('UTC')->addDay()->addMinutes(45),
            'duration_minutes' => 45,
            'client_timezone' => 'America/New_York',
            'closer_timezone' => 'America/New_York',
            'status' => 'scheduled',
            'is_first_meeting' => true,
            'qualification_status' => Meeting::QUALIFICATION_PENDING_REVIEW,
        ]);

        $notifications->notifyMeetingScheduled($meeting);

        $closerPushRequest = collect($sentRequests)->flatten(1)->firstWhere('to', 'ExponentPushToken[closerToken001]');
        $this->assertNotNull($closerPushRequest);
        $this->assertSame('MeetingDetail', $closerPushRequest['data']['target_screen']);
        $this->assertSame(['meetingId' => $meeting->id], $closerPushRequest['data']['target_params']);
        $this->assertStringNotContainsString('Confidential Health Systems', $closerPushRequest['title'] . ' ' . $closerPushRequest['body']);

        // Reschedule request notification goes to Sales Head / Admin without leaking confidential reason
        $sentRequests = [];
        $resched = ReschedulingRequest::create([
            'meeting_id' => $meeting->id,
            'requested_by' => $booker->id,
            'requested_start_utc' => Carbon::now('UTC')->addDays(2),
            'requested_end_utc' => Carbon::now('UTC')->addDays(2)->addMinutes(45),
            'client_timezone' => 'America/New_York',
            'reason' => 'Executive hospitalized unexpectedly ($120,000 deal at risk)',
            'status' => 'pending_admin',
        ]);

        $notifications->notifyRescheduleRequested($resched);

        $adminPushRequest = collect($sentRequests)->flatten(1)->firstWhere('to', 'ExponentPushToken[adminToken001]');
        $this->assertNotNull($adminPushRequest);
        $this->assertSame('Rescheduling', $adminPushRequest['data']['target_screen']);
        $this->assertStringNotContainsString('hospitalized', $adminPushRequest['title'] . ' ' . $adminPushRequest['body']);
        $this->assertStringNotContainsString('120,000', $adminPushRequest['title'] . ' ' . $adminPushRequest['body']);
    }

    public function test_mobile_push_retries_are_idempotent_per_device_and_invalid_tokens_are_removed(): void
    {
        $user = $this->createBooker();
        $pushService = app(MobilePushService::class);

        $tokenValid = $pushService->registerToken($user, [
            'expo_push_token' => 'ExponentPushToken[multiValidDevice01]',
            'platform' => 'android',
            'device_id' => 'dev-valid-1',
            'enable_preference' => true,
        ]);
        $tokenRetry = $pushService->registerToken($user, [
            'expo_push_token' => 'ExponentPushToken[multiRetryDevice02]',
            'platform' => 'ios',
            'device_id' => 'dev-retry-2',
            'enable_preference' => true,
        ]);
        $tokenDead = $pushService->registerToken($user, [
            'expo_push_token' => 'ExponentPushToken[multiDeadDevice03]',
            'platform' => 'android',
            'device_id' => 'dev-dead-3',
            'enable_preference' => true,
        ]);

        $notification = CrmNotification::create([
            'user_id' => $user->id,
            'title' => 'Queue Retry Test',
            'message' => 'Internal inbox text',
            'type' => 'general',
            'severity' => 'info',
            'category' => 'leads',
            'action_url' => route('notifications.index'),
        ]);

        $callPayloads = [];
        $callIndex = 0;

        Http::fake(function (ClientRequest $request) use (&$callPayloads, &$callIndex) {
            $callIndex++;
            $payload = $request->data();
            $callPayloads[] = $payload;

            if ($callIndex === 1) {
                // Attempt 1: device 1 succeeds, device 2 rate-limited (retryable), device 3 invalid token (DeviceNotRegistered)
                return Http::response([
                    'data' => [
                        ['status' => 'ok', 'id' => 'ticket-valid-1'],
                        ['status' => 'error', 'message' => 'Rate limited', 'details' => ['error' => 'MessageRateExceeded']],
                        ['status' => 'error', 'message' => 'Device is not registered', 'details' => ['error' => 'DeviceNotRegistered']],
                    ],
                ], 200);
            }

            // Attempt 2: only the failed retryable device should be targeted
            return Http::response([
                'data' => [
                    ['status' => 'ok', 'id' => 'ticket-retry-2'],
                ],
            ], 200);
        });

        // Simulate first queue attempt directly via service so exception doesn't swallow result summary
        $firstRun = $pushService->sendNotification($notification);

        $this->assertSame(1, $firstRun['sent']);
        $this->assertSame(1, $firstRun['failed']);
        $this->assertSame(1, $firstRun['invalid_removed']);
        $this->assertTrue($firstRun['should_retry']);

        // Invalid token must have been deleted automatically
        $this->assertNull(MobilePushToken::find($tokenDead->id));

        // Simulate retry via SendMobilePushNotificationJob
        (new SendMobilePushNotificationJob($notification->id))->handle($pushService);

        $this->assertCount(2, $callPayloads);
        // Retry call MUST only target tokenRetry; tokenValid must NOT receive a duplicate push
        $this->assertCount(1, $callPayloads[1]);
        $this->assertSame('ExponentPushToken[multiRetryDevice02]', $callPayloads[1][0]['to']);

        // Only 1 CrmNotification inbox entry exists
        $this->assertSame(1, CrmNotification::where('user_id', $user->id)->count());

        // Both active tokens now have sent deliveries
        $this->assertDatabaseHas('mobile_push_deliveries', [
            'notification_id' => $notification->id,
            'mobile_push_token_id' => $tokenValid->id,
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('mobile_push_deliveries', [
            'notification_id' => $notification->id,
            'mobile_push_token_id' => $tokenRetry->id,
            'status' => 'sent',
        ]);
    }

    public function test_preferences_quiet_hours_self_action_deactivation_and_web_push_coexistence(): void
    {
        Http::fake();
        Queue::fake();

        $admin = $this->createAdmin();
        $booker = $this->createBooker(['timezone' => 'UTC']);
        $adminApiToken = ApiToken::issueFor($admin)['plain_text_token'];

        $pushService = app(MobilePushService::class);
        $pushService->registerToken($booker, [
            'expo_push_token' => 'ExponentPushToken[prefGuardToken01]',
            'platform' => 'android',
            'device_id' => 'dev-pref-1',
            'enable_preference' => false,
        ]);

        // Also attach a Web Push subscription to prove Web CRM flow stays intact
        PushSubscription::create([
            'user_id' => $booker->id,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/example-web-sub',
            'endpoint_hash' => hash('sha256', 'https://fcm.googleapis.com/fcm/send/example-web-sub'),
            'public_key' => 'BWebPublicKeySampleValue',
            'auth_token' => 'AuthTokenSampleValue',
            'content_encoding' => 'aes128gcm',
        ]);

        $notifications = app(NotificationService::class);

        // 1. Mobile push disabled -> inbox created, Web Push queued if browser enabled, Mobile Push NOT queued
        $pref = UserNotificationPreference::forUser($booker);
        $pref->update(['browser_push_enabled' => true, 'mobile_push_enabled' => false]);

        $notifications->sendInApp(
            $booker,
            'Preference Test',
            'Body text',
            'lead_assigned',
            route('notifications.index'),
            [],
            $admin,
            'info',
            'leads'
        );

        $this->assertSame(1, $booker->unreadNotificationsCount());
        Queue::assertPushed(SendWebPushNotificationJob::class, 1);
        Queue::assertNotPushed(SendMobilePushNotificationJob::class);

        // 2. Enable mobile push but disable 'leads' category -> still not queued
        $pref->update([
            'mobile_push_enabled' => true,
            'categories' => array_merge($pref->effectiveCategories(), ['leads' => false]),
        ]);

        $notifications->sendInApp(
            $booker,
            'Lead Category Suppressed',
            'Body text',
            'lead_assigned',
            route('notifications.index'),
            [],
            $admin,
            'info',
            'leads'
        );
        Queue::assertNotPushed(SendMobilePushNotificationJob::class);

        // 3. Re-enable category and turn on 24h quiet hours -> still not queued
        $nowUtc = Carbon::now('UTC');
        $pref->update([
            'categories' => array_merge($pref->effectiveCategories(), ['leads' => true]),
            'quiet_hours_enabled' => true,
            'quiet_hours_start' => $nowUtc->copy()->subHour()->format('H:i'),
            'quiet_hours_end' => $nowUtc->copy()->addHour()->format('H:i'),
        ]);

        $notifications->sendInApp(
            $booker,
            'Quiet Hours Suppressed',
            'Body text',
            'lead_assigned',
            route('notifications.index'),
            [],
            $admin,
            'info',
            'leads'
        );
        Queue::assertNotPushed(SendMobilePushNotificationJob::class);

        // 4. Disable quiet hours; self-action by booker on booker is still suppressed
        $pref->update(['quiet_hours_enabled' => false]);
        $notifications->sendInApp(
            $booker,
            'Self Action',
            'Body text',
            'lead_assigned',
            route('notifications.index'),
            [],
            $booker,
            'info',
            'leads'
        );
        Queue::assertNotPushed(SendMobilePushNotificationJob::class);

        // 5. Force test dispatches BOTH Web Push & Mobile Push without breaking Web CRM
        $notifications->sendInApp(
            $booker,
            'CRM Notification Test (Info)',
            'Test message',
            'general',
            route('notifications.index'),
            ['force_test' => true, 'system_generated' => true],
            null,
            'info',
            'general'
        );
        Queue::assertPushed(SendMobilePushNotificationJob::class, 1);
        Queue::assertPushed(SendWebPushNotificationJob::class, 2);

        // 6. Admin deactivates Booker account -> mobile push tokens immediately revoked
        $this->withHeader('Authorization', 'Bearer ' . $adminApiToken)
            ->putJson("/api/v1/users/{$booker->id}", [
                'name' => $booker->name,
                'email' => $booker->email,
                'country' => $booker->country,
                'timezone' => $booker->timezone,
                'status' => 'inactive',
            ])
            ->assertOk();

        $this->assertSame(0, MobilePushToken::where('user_id', $booker->id)->count());
    }
}
