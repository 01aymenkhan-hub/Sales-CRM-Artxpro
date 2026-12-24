<?php

namespace Tests\Feature;

use App\Jobs\SendSlackNotificationJob;
use App\Mail\ClientMeetingBookedMail;
use App\Mail\MeetingInvitedMail;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MeetingArtifact;
use App\Models\MeetingAttendance;
use App\Models\MeetingParticipant;
use App\Models\ReschedulingRequest;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserCalendarConnection;
use App\Services\GoogleCalendarService;
use Database\Seeders\PipelineStageSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GoogleMeetIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $head;
    protected User $hamza;
    protected User $ayesha;
    protected Lead $hamzaLead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, PipelineStageSeeder::class, SystemSettingSeeder::class]);

        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $spRole = Role::where('name', 'sales_person')->firstOrFail();

        $this->head = User::create([
            'name' => 'Mehmood Head',
            'email' => 'head@artxpro.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $adminRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->hamza = User::create([
            'name' => 'Hamza Sales',
            'email' => 'hamza@artxpro.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $spRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->ayesha = User::create([
            'name' => 'Ayesha Sales',
            'email' => 'ayesha@artxpro.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $spRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->hamzaLead = Lead::create([
            'business_name' => 'Apex Digital Studio',
            'client_name' => 'Bilal Raza',
            'phone' => '+923001112233',
            'phone_normalized' => '+923001112233',
            'email' => 'bilal@apexdigital.pk',
            'assigned_sales_person_id' => $this->hamza->id,
            'assigned_booker_id' => $this->hamza->id,
            'status' => 'new',
        ]);

        config()->set('services.google.client_id', 'test-google-client-id.apps.googleusercontent.com');
        config()->set('services.google.client_secret', 'test-google-client-secret');
        config()->set('services.google.redirect_uri', 'http://localhost/integrations/google/callback');
        config()->set('services.google.workspace_artifacts_enabled', false);
    }

    protected function createGoogleConnection(User $user, string $email, bool $withMeetScopes = true, bool $expired = false): UserCalendarConnection
    {
        $scopes = [
            'openid',
            'email',
            'profile',
            UserCalendarConnection::SCOPE_CALENDAR_EVENTS,
        ];
        if ($withMeetScopes) {
            $scopes[] = UserCalendarConnection::SCOPE_MEET_SPACE_CREATED;
            $scopes[] = UserCalendarConnection::SCOPE_MEET_SPACE_READONLY;
        }

        return UserCalendarConnection::create([
            'user_id' => $user->id,
            'provider' => 'google',
            'google_email' => $email,
            'access_token' => 'ya29.test-access-token-' . $user->id,
            'refresh_token' => '1//test-refresh-token-' . $user->id,
            'token_expires_at' => $expired ? now()->subMinutes(10) : now()->addHour(),
            'calendar_id' => 'primary',
            'granted_scopes' => implode(' ', $scopes),
            'calendar_authorized' => true,
            'meet_authorized' => $withMeetScopes,
            'reauthorization_required' => !$withMeetScopes,
            'sync_status' => 'connected',
            'last_synced_at' => now(),
        ]);
    }

    public function test_google_oauth_connect_scopes_state_csrf_reauth_test_and_disconnect_revoke(): void
    {
        // Legacy Zoom routes are completely removed
        $this->actingAs($this->head)->post('/integrations/zoom/connect')->assertStatus(404);
        $this->actingAs($this->head)->post('/integrations/zoom/test')->assertStatus(404);

        // 1. OAuth initiation sets CSRF state and requests Calendar + Meet scopes
        $redirect = $this->actingAs($this->hamza)->get('/integrations/google/connect');
        $redirect->assertRedirect();
        $location = (string) $redirect->headers->get('Location');

        $this->assertStringContainsString('accounts.google.com/o/oauth2/v2/auth', $location);
        $this->assertStringContainsString(urlencode(UserCalendarConnection::SCOPE_CALENDAR_EVENTS), $location);
        $this->assertStringContainsString(urlencode(UserCalendarConnection::SCOPE_MEET_SPACE_CREATED), $location);
        $this->assertStringContainsString(urlencode(UserCalendarConnection::SCOPE_MEET_SPACE_READONLY), $location);
        $this->assertStringContainsString('access_type=offline', $location);
        $this->assertStringContainsString('prompt=consent', $location);
        $this->assertStringNotContainsString('drive.readonly', $location); // Free Gmail minimal scopes

        parse_str((string) parse_url($location, PHP_URL_QUERY), $queryParams);
        $state = $queryParams['state'] ?? '';
        $this->assertNotEmpty($state);

        // 2. Invalid CSRF state is rejected
        $this->actingAs($this->hamza)
            ->get('/integrations/google/callback?state=tampered-state&code=fake-code')
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHasErrors('google');

        // 3 & 4. Sequence: first callback grants Calendar-only scope (triggers reauth); Reconnect grants full Meet scopes!
        Http::fake([
            'oauth2.googleapis.com/token' => Http::sequence()
                ->push([
                    'access_token' => 'ya29.calendar-only-token',
                    'refresh_token' => '1//refresh-calendar-only',
                    'expires_in' => 3600,
                    'scope' => 'openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/userinfo.profile https://www.googleapis.com/auth/calendar.events',
                ], 200)
                ->push([
                    'access_token' => 'ya29.full-meet-token',
                    'refresh_token' => '1//refresh-full-meet',
                    'expires_in' => 3600,
                    'scope' => GoogleCalendarService::OAUTH_SCOPES,
                ], 200),
            'www.googleapis.com/oauth2/v2/userinfo' => Http::response([
                'email' => 'hamza.personal@gmail.com',
            ], 200),
            'oauth2.googleapis.com/tokeninfo*' => Http::sequence()
                ->push(['scope' => 'openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/userinfo.profile https://www.googleapis.com/auth/calendar.events'], 200)
                ->push(['scope' => GoogleCalendarService::OAUTH_SCOPES], 200)
                ->push(['scope' => GoogleCalendarService::OAUTH_SCOPES], 200),
            'www.googleapis.com/calendar/v3/calendars/primary/events?*' => Http::response(['items' => []], 200),
            'meet.googleapis.com/v2/conferenceRecords?*' => Http::sequence()
                ->push(['error' => ['status' => 'PERMISSION_DENIED', 'message' => 'Request had insufficient authentication scopes.']], 403)
                ->push(['conferenceRecords' => []], 200)
                ->push(['conferenceRecords' => []], 200),
            'oauth2.googleapis.com/revoke' => Http::response([], 200),
        ]);

        $r2 = $this->actingAs($this->hamza)->get('/integrations/google/connect');
        parse_str((string) parse_url((string) $r2->headers->get('Location'), PHP_URL_QUERY), $q2);

        $this->actingAs($this->hamza)
            ->get('/integrations/google/callback?state=' . $q2['state'] . '&code=valid-code-1')
            ->assertRedirect(route('integrations.index'));

        $conn = $this->hamza->fresh()->calendarConnection;
        $this->assertNotNull($conn);
        $this->assertEquals('hamza.personal@gmail.com', $conn->google_email);
        $this->assertTrue($conn->calendar_authorized);
        $this->assertFalse($conn->meet_authorized);
        $this->assertTrue($conn->reauthorization_required);

        // Encrypted token storage check (raw DB column must NOT contain plaintext token)
        $rawRow = DB::table('user_calendar_connections')->where('id', $conn->id)->first();
        $this->assertNotEquals('ya29.calendar-only-token', $rawRow->access_token);
        $this->assertArrayNotHasKey('access_token', $conn->toArray());
        $this->assertArrayNotHasKey('refresh_token', $conn->toArray());

        // 4. Reconnect grants full Meet scopes and clears reauthorization flag
        $r3 = $this->actingAs($this->hamza)->get('/integrations/google/reconnect');
        $loc3 = (string) $r3->headers->get('Location');
        $this->assertStringContainsString('login_hint=' . urlencode('hamza.personal@gmail.com'), $loc3);
        parse_str((string) parse_url($loc3, PHP_URL_QUERY), $q3);

        $this->actingAs($this->hamza)
            ->get('/integrations/google/callback?state=' . $q3['state'] . '&code=valid-code-2')
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHas('success');

        $conn->refresh();
        $this->assertTrue($conn->meet_authorized);
        $this->assertFalse($conn->reauthorization_required);

        // 5. Test Connection button verifies Calendar & Meet status
        $this->actingAs($this->hamza)
            ->post('/integrations/google/test')
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHas('success');

        // 6. Integrations UI renders combined Google Calendar & Meet panel with email and ZERO raw tokens
        $page = $this->actingAs($this->hamza)->get('/integrations');
        $page->assertOk()
            ->assertSee('Google Calendar &amp; Google Meet', false)
            ->assertSee('hamza.personal@gmail.com')
            ->assertSee('Calendar Verified')
            ->assertSee('Google Meet Verified')
            ->assertSee('All Required Scopes Verified')
            ->assertDontSee('ya29.full-meet-token')
            ->assertDontSee('1//refresh-full-meet')
            ->assertDontSee('Zoom Online Meetings');

        // Confirm calendars.get (which caused 403 insufficient scopes) is NEVER called!
        Http::assertNotSent(fn($req) => preg_match('#calendar/v3/calendars/primary(\?|$)#', $req->url()) === 1);
        Http::assertSent(fn($req) => str_contains($req->url(), 'calendar/v3/calendars/primary/events'));
        Http::assertSent(fn($req) => str_contains($req->url(), 'meet.googleapis.com/v2/conferenceRecords'));

        // 7. Disconnect revokes token upstream and removes record
        $this->actingAs($this->hamza)
            ->post('/integrations/google/disconnect')
            ->assertRedirect(route('integrations.index'));

        $this->assertNull($this->hamza->fresh()->calendarConnection);
        Http::assertSent(fn($req) => str_contains($req->url(), 'oauth2.googleapis.com/revoke'));
    }

    public function test_automatic_token_refresh_and_invalid_grant_handling(): void
    {
        $conn = $this->createGoogleConnection($this->hamza, 'hamza@gmail.com', true, true);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::sequence()
                ->push([
                    'access_token' => 'ya29.refreshed-token-xyz',
                    'expires_in' => 3600,
                    'scope' => GoogleCalendarService::OAUTH_SCOPES,
                ], 200)
                ->push([
                    'error' => 'invalid_grant',
                    'error_description' => 'Token has been expired or revoked.',
                ], 400),
        ]);

        $svc = app(GoogleCalendarService::class);
        $token = $svc->getValidAccessToken($conn);

        $this->assertEquals('ya29.refreshed-token-xyz', $token);
        $this->assertEquals('connected', $conn->fresh()->sync_status);

        // Now expire again and simulate revoked grant (`invalid_grant`)
        $conn->update(['token_expires_at' => now()->subMinutes(5)]);

        $failedToken = $svc->getValidAccessToken($conn);
        $this->assertNull($failedToken);
        $conn->refresh();
        $this->assertEquals('error', $conn->sync_status);
        $this->assertTrue($conn->reauthorization_required);
        $this->assertEquals('invalid_grant', $conn->last_sync_error_code);
    }

    public function test_online_meeting_validates_google_connection_creates_meet_async_prevents_duplicates_and_notifies(): void
    {
        Mail::fake();
        SystemSetting::set('slack_enabled', '1', 'slack');
        SystemSetting::set('slack_webhook_url', 'https://hooks.slack.com/services/T00/B00/XXX', 'slack');
        Queue::fake([SendSlackNotificationJob::class]);

        $date = now('Asia/Karachi')->addDays(2)->format('Y-m-d');

        // 1. Booking online meeting without ANY connected Google account fails clearly
        $this->actingAs($this->hamza)
            ->post('/meetings', [
                'lead_id' => $this->hamzaLead->id,
                'meeting_mode' => 'online',
                'sales_head_id' => $this->head->id,
                'sales_person_id' => $this->hamza->id,
                'meeting_date' => $date,
                'meeting_time' => '11:00',
                'duration_minutes' => 60,
                'client_timezone' => 'Asia/Karachi',
                'agenda' => 'Website redesign scoping call',
            ])
            ->assertSessionHasErrors('meeting_mode');

        $this->assertEquals(0, Meeting::count());

        // 2. Connect Hamza's Google Account and book online meeting (with async pending -> poll success!)
        $this->createGoogleConnection($this->hamza, 'hamza@gmail.com', true);

        Http::fake([
            'www.googleapis.com/calendar/v3/calendars/primary/events?*' => Http::response([
                'id' => 'gcal_evt_1001',
                'htmlLink' => 'https://calendar.google.com/calendar/event?eid=1001',
                'conferenceData' => [
                    'createRequest' => [
                        'requestId' => 'artxpro-meeting-1',
                        'status' => ['statusCode' => 'pending'],
                    ],
                ],
            ], 200),
            'www.googleapis.com/calendar/v3/calendars/primary/events/gcal_evt_1001' => Http::response([
                'id' => 'gcal_evt_1001',
                'htmlLink' => 'https://calendar.google.com/calendar/event?eid=1001',
                'hangoutLink' => 'https://meet.google.com/abc-defg-hij',
                'conferenceData' => [
                    'conferenceId' => 'abc-defg-hij',
                    'createRequest' => [
                        'status' => ['statusCode' => 'success'],
                    ],
                    'entryPoints' => [
                        ['entryPointType' => 'video', 'uri' => 'https://meet.google.com/abc-defg-hij'],
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($this->hamza)
            ->post('/meetings', [
                'lead_id' => $this->hamzaLead->id,
                'meeting_mode' => 'online',
                'sales_head_id' => $this->head->id,
                'sales_person_id' => $this->hamza->id,
                'meeting_date' => $date,
                'meeting_time' => '11:00',
                'duration_minutes' => 60,
                'client_timezone' => 'Asia/Karachi',
                'agenda' => 'Website redesign scoping call',
                'invitees' => [
                    ['email' => 'dev@artxpro.test', 'name' => 'Zain Dev', 'role_label' => 'Developer'],
                ],
            ])
            ->assertRedirect();

        $meeting = Meeting::firstOrFail();
        $this->assertEquals(Meeting::PROVIDER_GOOGLE_MEET, $meeting->meeting_provider);
        $this->assertEquals($this->hamza->id, $meeting->organizer_user_id);
        $this->assertEquals('gcal_evt_1001', $meeting->google_event_id_closer);
        $this->assertEquals('https://meet.google.com/abc-defg-hij', $meeting->google_meet_url);
        $this->assertEquals('abc-defg-hij', $meeting->google_meet_code);
        $this->assertEquals('created', $meeting->google_meet_status);
        $this->assertEquals('synced', $meeting->google_sync_status);

        // Verify conferenceDataVersion=1 and hangoutsMeet createRequest were sent
        Http::assertSent(function ($req) {
            return $req->method() === 'POST'
                && str_contains($req->url(), 'conferenceDataVersion=1')
                && str_contains($req->url(), 'sendUpdates=all')
                && data_get($req->data(), 'conferenceData.createRequest.conferenceSolutionKey.type') === 'hangoutsMeet';
        });

        // Verify emails & Slack contain Google Meet link (no Zoom)
        Mail::assertSent(ClientMeetingBookedMail::class, function ($mail) {
            return $mail->hasTo('bilal@apexdigital.pk')
                && $mail->meeting->google_meet_url === 'https://meet.google.com/abc-defg-hij';
        });
        Mail::assertSent(MeetingInvitedMail::class, 3); // Head + Hamza + Zain Dev
        Queue::assertPushed(SendSlackNotificationJob::class, function ($job) {
            $json = json_encode($job->blocks, JSON_UNESCAPED_SLASHES);
            return str_contains($json, 'https://meet.google.com/abc-defg-hij')
                && str_contains($json, 'Google Meet')
                && !str_contains($json, 'Zoom');
        });

        // Join endpoint redirects directly to Google Meet
        $this->actingAs($this->hamza)
            ->get(route('meetings.join', $meeting->id))
            ->assertRedirect('https://meet.google.com/abc-defg-hij');

        // Duplicate prevention: overlapping booking for same lead is rejected
        $this->actingAs($this->hamza)
            ->post('/meetings', [
                'lead_id' => $this->hamzaLead->id,
                'meeting_mode' => 'online',
                'sales_head_id' => $this->head->id,
                'sales_person_id' => $this->hamza->id,
                'meeting_date' => $date,
                'meeting_time' => '11:30',
                'duration_minutes' => 30,
                'client_timezone' => 'Asia/Karachi',
                'agenda' => 'Duplicate attempt',
            ])
            ->assertSessionHasErrors('meeting_time');

        $this->assertEquals(1, Meeting::count());
    }

    public function test_rescheduling_preserves_google_meet_link_and_cancellation_syncs_google_calendar_and_slack(): void
    {
        Mail::fake();
        SystemSetting::set('slack_enabled', '1', 'slack');
        SystemSetting::set('slack_webhook_url', 'https://hooks.slack.com/services/T00/B00/XXX', 'slack');
        Queue::fake([SendSlackNotificationJob::class]);

        $this->createGoogleConnection($this->hamza, 'hamza@gmail.com', true);
        $start = now('Asia/Karachi')->addDays(2)->setTime(11, 0)->setTimezone('UTC');

        $meeting = Meeting::create([
            'lead_id' => $this->hamzaLead->id,
            'booked_by_id' => $this->hamza->id,
            'sales_person_id' => $this->hamza->id,
            'closer_id' => $this->hamza->id,
            'sales_head_id' => $this->head->id,
            'organizer_user_id' => $this->hamza->id,
            'meeting_mode' => 'online',
            'meeting_provider' => Meeting::PROVIDER_GOOGLE_MEET,
            'title' => 'Discovery Call',
            'agenda' => 'Scope review',
            'scheduled_start_utc' => $start,
            'scheduled_end_utc' => $start->copy()->addHour(),
            'duration_minutes' => 60,
            'client_timezone' => 'Asia/Karachi',
            'closer_timezone' => 'Asia/Karachi',
            'google_event_id_closer' => 'gcal_evt_resched_1',
            'google_meet_url' => 'https://meet.google.com/keep-this-lnk',
            'google_meet_code' => 'keep-this-lnk',
            'google_meet_status' => 'created',
            'status' => 'confirmed',
        ]);

        $reschedReq = ReschedulingRequest::create([
            'meeting_id' => $meeting->id,
            'requested_by' => $this->hamza->id,
            'requested_start_utc' => $start->copy()->addHours(2),
            'requested_end_utc' => $start->copy()->addHours(3),
            'client_timezone' => 'Asia/Karachi',
            'reason' => 'Client requested moving 2 hours later.',
            'status' => 'pending_admin',
        ]);

        Http::fake([
            'www.googleapis.com/calendar/v3/calendars/primary/events/gcal_evt_resched_1*' => Http::response([
                'id' => 'gcal_evt_resched_1',
                'hangoutLink' => 'https://meet.google.com/keep-this-lnk',
            ], 200),
        ]);

        $this->actingAs($this->head)
            ->post(route('rescheduling.review', $reschedReq->id), ['action' => 'approve'])
            ->assertRedirect();

        $meeting->refresh();
        $this->assertEquals('https://meet.google.com/keep-this-lnk', $meeting->google_meet_url);

        // PATCH must NOT send a fresh conferenceData.createRequest when Meet link already exists
        Http::assertSent(function ($req) {
            return $req->method() === 'PATCH'
                && str_contains($req->url(), 'events/gcal_evt_resched_1')
                && !isset($req->data()['conferenceData']);
        });

        // Cancel meeting -> deletes Calendar event & dispatches Slack cancellation
        $this->actingAs($this->hamza)
            ->post(route('meetings.cancel', $meeting->id), ['cancellation_reason' => 'Client postponed to next quarter'])
            ->assertRedirect();

        $this->assertEquals('cancelled', $meeting->fresh()->status);
        Http::assertSent(fn($req) => $req->method() === 'DELETE' && str_contains($req->url(), 'events/gcal_evt_resched_1'));
        Queue::assertPushed(SendSlackNotificationJob::class, fn($job) => $job->eventName === 'meeting_cancelled');
    }

    public function test_meet_api_participant_sync_no_fake_attendance_and_workspace_recording_notice(): void
    {
        $this->createGoogleConnection($this->hamza, 'hamza@gmail.com', true);
        $pastStart = now()->subHours(2);

        $meeting = Meeting::create([
            'lead_id' => $this->hamzaLead->id,
            'booked_by_id' => $this->hamza->id,
            'sales_person_id' => $this->hamza->id,
            'closer_id' => $this->hamza->id,
            'sales_head_id' => $this->head->id,
            'organizer_user_id' => $this->hamza->id,
            'meeting_mode' => 'online',
            'meeting_provider' => Meeting::PROVIDER_GOOGLE_MEET,
            'title' => 'Completed Slot Call',
            'agenda' => 'Technical Q&A',
            'scheduled_start_utc' => $pastStart,
            'scheduled_end_utc' => $pastStart->copy()->addHour(),
            'duration_minutes' => 60,
            'client_timezone' => 'Asia/Karachi',
            'closer_timezone' => 'Asia/Karachi',
            'google_meet_url' => 'https://meet.google.com/xyz-uvwx-rst',
            'google_meet_code' => 'xyz-uvwx-rst',
            'google_meet_status' => 'created',
            'status' => 'confirmed',
        ]);

        MeetingAttendance::create([
            'meeting_id' => $meeting->id,
            'overall_status' => 'pending',
            'closer_attended' => false,
            'sales_head_attended' => false,
            'client_attended' => false,
            'recorded_by' => $this->hamza->id,
        ]);

        Http::fake([
            'meet.googleapis.com/v2/spaces/xyz-uvwx-rst' => Http::response([
                'name' => 'spaces/SPACE_999',
                'meetingCode' => 'xyz-uvwx-rst',
            ], 200),
            'meet.googleapis.com/v2/conferenceRecords?*' => Http::response([
                'conferenceRecords' => [
                    [
                        'name' => 'conferenceRecords/CONF_123',
                        'startTime' => $pastStart->toIso8601String(),
                        'endTime' => $pastStart->copy()->addMinutes(42)->toIso8601String(),
                    ],
                ],
            ], 200),
            'meet.googleapis.com/v2/conferenceRecords/CONF_123/participants*' => Http::response([
                'participants' => [
                    [
                        'name' => 'conferenceRecords/CONF_123/participants/P1',
                        'signedinUser' => ['displayName' => 'Hamza Sales'],
                        'earliestStartTime' => $pastStart->toIso8601String(),
                        'latestEndTime' => $pastStart->copy()->addMinutes(42)->toIso8601String(),
                    ],
                    [
                        'name' => 'conferenceRecords/CONF_123/participants/P2',
                        'anonymousUser' => ['displayName' => 'Bilal Raza (Client)'],
                        'earliestStartTime' => $pastStart->copy()->addMinutes(2)->toIso8601String(),
                        'latestEndTime' => $pastStart->copy()->addMinutes(40)->toIso8601String(),
                    ],
                ],
            ], 200),
        ]);

        // Another Sales Person (Ayesha) is strictly blocked from accessing or syncing Hamza's meeting
        $this->actingAs($this->ayesha)->post(route('meetings.sync_meet', $meeting->id))->assertStatus(403);

        // Hamza syncs genuine Google Meet API participants
        $this->actingAs($this->hamza)
            ->post(route('meetings.sync_meet', $meeting->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $meeting->refresh();
        $this->assertEquals(42, $meeting->actual_duration_minutes);
        $this->assertEquals(2, MeetingParticipant::where('meeting_id', $meeting->id)->count());
        $this->assertEquals(0, MeetingArtifact::where('meeting_id', $meeting->id)->count()); // Zero dummy recordings/transcripts!

        // Attendance must STILL be pending (never auto-marked attended simply because time passed!)
        $this->assertEquals('pending', $meeting->attendance->fresh()->overall_status);

        // Meeting detail UI displays participants & exact Workspace unsupported message
        $this->actingAs($this->hamza)
            ->get(route('meetings.show', $meeting->id))
            ->assertOk()
            ->assertSee('Hamza Sales')
            ->assertSee('Bilal Raza (Client)')
            ->assertSee('42 min')
            ->assertSee(MeetingArtifact::WORKSPACE_REQUIRED_MESSAGE);
    }

    public function test_historical_zoom_meeting_records_are_preserved_and_user_isolation_enforced(): void
    {
        $start = now('Asia/Karachi')->subDays(3)->setTime(14, 0)->setTimezone('UTC');
        $legacyZoom = Meeting::create([
            'lead_id' => $this->hamzaLead->id,
            'booked_by_id' => $this->hamza->id,
            'sales_person_id' => $this->hamza->id,
            'closer_id' => $this->hamza->id,
            'sales_head_id' => $this->head->id,
            'meeting_mode' => 'online',
            'meeting_provider' => Meeting::PROVIDER_ZOOM,
            'title' => 'Legacy Zoom Discovery Call',
            'agenda' => 'Historical call before Google Meet migration',
            'scheduled_start_utc' => $start,
            'scheduled_end_utc' => $start->copy()->addHour(),
            'duration_minutes' => 60,
            'client_timezone' => 'Asia/Karachi',
            'closer_timezone' => 'Asia/Karachi',
            'zoom_meeting_id' => '9988776655',
            'zoom_join_url' => 'https://zoom.us/j/9988776655',
            'status' => 'confirmed',
        ]);

        $this->assertTrue($legacyZoom->isLegacyZoom());
        $this->assertEquals('https://zoom.us/j/9988776655', $legacyZoom->effective_join_url);

        // Sales Head & Hamza can view & open historical Zoom link; Ayesha is blocked (403)
        $this->actingAs($this->head)
            ->get(route('meetings.show', $legacyZoom->id))
            ->assertOk()
            ->assertSee('Historical Zoom Link (Preserved)')
            ->assertSee('https://zoom.us/j/9988776655');

        $this->actingAs($this->hamza)
            ->get(route('meetings.join', $legacyZoom->id))
            ->assertRedirect('https://zoom.us/j/9988776655');

        $this->actingAs($this->ayesha)
            ->get(route('meetings.show', $legacyZoom->id))
            ->assertStatus(403);
    }

    public function test_followup_meeting_uses_own_sales_person_google_account_and_handles_api_failure_gracefully(): void
    {
        Mail::fake();
        $this->createGoogleConnection($this->hamza, 'hamza.work@gmail.com', true);
        $this->createGoogleConnection($this->ayesha, 'ayesha.work@gmail.com', true);

        $date = now('Asia/Karachi')->addDays(4)->format('Y-m-d');

        Http::fake([
            'www.googleapis.com/calendar/v3/calendars/primary/events?*' => Http::sequence()
                ->push([
                    'id' => 'gcal_fu_2001',
                    'hangoutLink' => 'https://meet.google.com/fup-call-xyz',
                    'htmlLink' => 'https://calendar.google.com/calendar/event?eid=fu2001',
                ], 200)
                ->push(['error' => ['message' => 'Google Calendar temporary outage']], 500),
        ]);

        // 1. Hamza books follow-up -> uses Hamza's token ONLY, generates Google Meet link
        $this->actingAs($this->hamza)
            ->post(route('meetings.followup.store', $this->hamzaLead->id), [
                'meeting_mode' => 'online',
                'meeting_type' => 'proposal',
                'sales_head_id' => $this->head->id,
                'meeting_date' => $date,
                'meeting_time' => '15:00',
                'duration_minutes' => 45,
                'client_timezone' => 'Asia/Karachi',
                'agenda' => 'Walk through custom pricing proposal',
            ])
            ->assertRedirect();

        $fu = Meeting::where('is_first_meeting', false)->firstOrFail();
        $this->assertEquals($this->hamza->id, $fu->organizer_user_id);
        $this->assertEquals('https://meet.google.com/fup-call-xyz', $fu->google_meet_url);
        $this->assertEquals('created', $fu->google_meet_status);

        Http::assertSent(fn($req) => $req->hasHeader('Authorization', 'Bearer ya29.test-access-token-' . $this->hamza->id));

        // 2. API 500 failure on a second lead's booking fails gracefully without 500 crash
        $lead2 = Lead::create([
            'business_name' => 'Lahore Textiles',
            'client_name' => 'Salman Khan',
            'phone' => '+923007778899',
            'phone_normalized' => '+923007778899',
            'assigned_sales_person_id' => $this->ayesha->id,
            'assigned_booker_id' => $this->ayesha->id,
            'status' => 'new',
        ]);

        $this->actingAs($this->ayesha)
            ->post('/meetings', [
                'lead_id' => $lead2->id,
                'meeting_mode' => 'online',
                'sales_head_id' => $this->head->id,
                'sales_person_id' => $this->ayesha->id,
                'meeting_date' => $date,
                'meeting_time' => '16:30',
                'duration_minutes' => 30,
                'client_timezone' => 'Asia/Karachi',
                'agenda' => 'API failure resilience test',
            ])
            ->assertRedirect();

        $failedMeeting = Meeting::where('lead_id', $lead2->id)->firstOrFail();
        $this->assertEquals('failed', $failedMeeting->google_meet_status);
        $this->assertStringContainsString('temporary outage', (string) $failedMeeting->google_meet_error);
    }

    public function test_independent_connection_test_reports_calendar_verified_when_meet_api_is_disabled(): void
    {
        $conn = $this->createGoogleConnection($this->hamza, 'hamza.partial@gmail.com', true);

        Http::fake([
            'oauth2.googleapis.com/tokeninfo*' => Http::response(['scope' => GoogleCalendarService::OAUTH_SCOPES], 200),
            'www.googleapis.com/calendar/v3/calendars/primary/events?*' => Http::response(['items' => []], 200),
            'meet.googleapis.com/v2/conferenceRecords?*' => Http::response([
                'error' => [
                    'code' => 403,
                    'status' => 'PERMISSION_DENIED',
                    'message' => 'Google Meet REST API has not been used in project 12345 before or it is disabled.',
                    'details' => [
                        ['reason' => 'SERVICE_DISABLED'],
                    ],
                ],
            ], 403),
        ]);

        $this->actingAs($this->hamza)
            ->post('/integrations/google/test')
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHasErrors('google');

        $conn->refresh();
        $this->assertEquals('verified', $conn->calendar_test_status);
        $this->assertTrue($conn->hasCalendarVerified());
        $this->assertEquals('error', $conn->meet_test_status);
        $this->assertFalse($conn->hasMeetVerified());
        $this->assertFalse($conn->isFullyVerified());
        $this->assertFalse($conn->reauthorization_required); // API disabled in GCP, not missing OAuth consent
        $this->assertStringContainsString('API is not enabled in your Google Cloud project', (string) $conn->meet_last_error);

        // UI truthfully shows Calendar Verified + Google Meet Error and NEVER shows "All Required Scopes Verified"
        $this->actingAs($this->hamza)
            ->get('/integrations')
            ->assertOk()
            ->assertSee('Calendar Verified')
            ->assertSee('Google Meet Error')
            ->assertSee('API is not enabled in your Google Cloud project')
            ->assertDontSee('All Required Scopes Verified');
    }
}
