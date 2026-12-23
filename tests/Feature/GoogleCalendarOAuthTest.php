<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Meeting;
use App\Models\UserCalendarConnection;
use App\Services\GoogleCalendarService;
use App\Services\NormalizationService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleCalendarOAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'test-google-client-id.apps.googleusercontent.com',
            'services.google.client_secret' => 'test-google-client-secret',
            'services.google.redirect_uri' => 'https://shallot-rented-slogan.ngrok-free.dev/integrations/google/callback',
        ]);
    }

    public function test_google_oauth_connect_scopes_state_csrf_and_per_user_encrypted_tokens(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser();

        // Google OAuth Redirect URI must NOT be displayed on the frontend Integrations screen
        $this->actingAs($admin)->get(route('integrations.index'))
            ->assertOk()
            ->assertDontSee('Google OAuth Redirect URI')
            ->assertSee('Zoom Meeting API (Server-to-Server OAuth)');

        // 1. Connect generates valid Google OAuth URL with offline access, consent, calendar.events + email + profile scopes & CSRF state
        $connectRes = $this->actingAs($closer)->get(route('integrations.google.connect'));
        $connectRes->assertRedirect();
        $location = (string) $connectRes->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        $this->assertStringContainsString('redirect_uri=' . urlencode('https://shallot-rented-slogan.ngrok-free.dev/integrations/google/callback'), $location);
        $this->assertStringContainsString('access_type=offline', $location);
        $this->assertStringContainsString('prompt=consent', $location);
        $this->assertStringContainsString(urlencode('https://www.googleapis.com/auth/calendar.events'), $location);
        $this->assertStringContainsString('state=', $location);

        $state = session('google_oauth_state');
        $this->assertNotEmpty($state);

        // 2. Tampered state is rejected
        $this->actingAs($closer)
            ->withSession(['google_oauth_state' => $state])
            ->get(route('integrations.google.callback', ['code' => 'auth_code', 'state' => 'bad_state']))
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHasErrors(['google']);

        $this->assertDatabaseCount('user_calendar_connections', 0);

        // 3. Valid callback exchanges code, fetches userinfo email, and stores encrypted tokens per user
        //    Sequence: 1st call returns access+refresh tokens; 2nd call (reconnect) omits refresh_token -> MUST preserve existing!
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()
                ->push([
                    'access_token' => 'ya29.closer_plain_access_token',
                    'refresh_token' => '1//closer_plain_refresh_token',
                    'expires_in' => 3600,
                    'token_type' => 'Bearer',
                ], 200)
                ->push([
                    'access_token' => 'ya29.closer_second_access_token',
                    'expires_in' => 3600,
                    'token_type' => 'Bearer',
                ], 200),
            'https://www.googleapis.com/oauth2/v2/userinfo' => Http::response([
                'email' => 'closer.personal@gmail.com',
            ], 200),
        ]);

        $this->actingAs($closer)
            ->withSession(['google_oauth_state' => $state])
            ->get(route('integrations.google.callback', ['code' => 'valid_google_code', 'state' => $state]))
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHas('success');

        $closerConn = $closer->fresh()->calendarConnection;
        $this->assertNotNull($closerConn);
        $this->assertEquals('closer.personal@gmail.com', $closerConn->google_email);
        $this->assertEquals('ya29.closer_plain_access_token', $closerConn->access_token);
        $this->assertEquals('1//closer_plain_refresh_token', $closerConn->refresh_token);
        $this->assertEquals('connected', $closerConn->sync_status);

        // Verify raw DB tokens are genuinely encrypted (never plaintext)
        $rawRow = DB::table('user_calendar_connections')->where('id', $closerConn->id)->first();
        $this->assertNotEquals('ya29.closer_plain_access_token', $rawRow->access_token);
        $this->assertNotEquals('1//closer_plain_refresh_token', $rawRow->refresh_token);

        // Verify connected Gmail displays accurately in Integrations UI (not hardcoded fallback)
        $this->actingAs($closer)->get(route('integrations.index'))
            ->assertOk()
            ->assertSee('closer.personal@gmail.com')
            ->assertDontSee('ya29.closer_plain_access_token');

        // Verify per-user isolation: Booker has NO connection even though Closer is connected
        $this->assertNull($booker->fresh()->calendarConnection);

        // 4. Reconnect without refresh_token in Google response preserves existing encrypted refresh_token!
        $this->actingAs($closer)
            ->withSession(['google_oauth_state' => 'reauth_state_123'])
            ->get(route('integrations.google.callback', ['code' => 'reauth_code', 'state' => 'reauth_state_123']))
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHas('success');

        $closerConn->refresh();
        $this->assertEquals('ya29.closer_second_access_token', $closerConn->access_token);
        $this->assertEquals('1//closer_plain_refresh_token', $closerConn->refresh_token);
    }

    public function test_expired_google_token_automatically_refreshes_and_syncs_meeting_and_handles_revoked_grant(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser();

        $conn = UserCalendarConnection::create([
            'user_id' => $closer->id,
            'provider' => 'google',
            'google_email' => 'closer@gmail.com',
            'access_token' => 'ya29.expired_token',
            'refresh_token' => '1//valid_refresh_token',
            'token_expires_at' => now()->subMinutes(5),
            'calendar_id' => 'primary',
            'sync_status' => 'connected',
        ]);

        $lead = Lead::create([
            'business_name' => 'Summit Tech Group',
            'phone' => '+15554443322',
            'phone_normalized' => NormalizationService::normalizePhone('+15554443322'),
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_scheduled',
        ]);

        $meeting = Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'title' => 'First Consultation: Summit Tech Group',
            'agenda' => 'CRM Discovery',
            'scheduled_start_utc' => now()->addDays(2),
            'scheduled_end_utc' => now()->addDays(2)->addHour(),
            'duration_minutes' => 60,
            'client_timezone' => 'Asia/Karachi',
            'closer_timezone' => 'America/New_York',
            'status' => 'confirmed',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()
                ->push([
                    'access_token' => 'ya29.fresh_refreshed_token',
                    'expires_in' => 3600,
                ], 200)
                ->push([
                    'error' => 'invalid_grant',
                    'error_description' => 'Token has been expired or revoked.',
                ], 400),
            'https://www.googleapis.com/calendar/v3/calendars/primary/events' => Http::response([
                'id' => 'gcal_evt_9988',
            ], 200),
        ]);

        $service = app(GoogleCalendarService::class);
        $ok = $service->syncMeeting($meeting);

        $this->assertTrue($ok);
        $conn->refresh();
        $this->assertEquals('ya29.fresh_refreshed_token', $conn->access_token);
        $this->assertFalse($conn->isExpired());
        $meeting->refresh();
        $this->assertEquals('gcal_evt_9988', $meeting->google_event_id_closer);

        // Verify attendees array is numerically indexed JSON array (even when lead->email is null)
        Http::assertSent(function (HttpRequest $req) {
            if (!str_contains($req->url(), '/calendars/primary/events')) {
                return false;
            }
            $attendees = $req->data()['attendees'] ?? [];
            return array_is_list($attendees) && count($attendees) === 2;
        });

        // Simulate revoked refresh_token -> marks connection sync_status='error' with error details
        $failedRefresh = $service->refreshAccessToken($conn);
        $this->assertNull($failedRefresh);
        $conn->refresh();
        $this->assertEquals('error', $conn->sync_status);
        $this->assertStringContainsString('expired or revoked', (string) $conn->last_error);
    }

    public function test_zoom_integration_connect_test_disconnect_options_and_rbac(): void
    {
        config([
            'services.zoom.account_id' => 'zoom_acct_1234567890',
            'services.zoom.client_id' => 'zoom_client_abcdef1234',
            'services.zoom.client_secret' => 'zoom_super_secret_never_leak',
        ]);

        $admin = $this->createAdmin();
        $booker = $this->createBooker();

        // Booker cannot access Zoom admin routes
        $this->actingAs($booker)->post(route('integrations.zoom.connect'))->assertStatus(403);
        $this->actingAs($booker)->post(route('integrations.zoom.test'))->assertStatus(403);
        $this->actingAs($booker)->post(route('integrations.zoom.disconnect'))->assertStatus(403);

        Http::fake([
            'https://zoom.us/oauth/token' => Http::response([
                'access_token' => 'zoom_s2s_token_xyz',
                'token_type' => 'bearer',
                'expires_in' => 3600,
            ], 200),
            'https://api.zoom.us/v2/users/me' => Http::response([
                'email' => 'host@salescrm.test',
                'first_name' => 'Alex',
                'last_name' => 'Mercer',
            ], 200),
        ]);

        // 1. Connect Zoom verifies live S2S token & host profile
        $this->actingAs($admin)->post(route('integrations.zoom.connect'))
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHas('success');

        // UI shows Connected status, host email, Test/Reconnect/Disconnect buttons, and NEVER leaks secret
        $this->actingAs($admin)->get(route('integrations.index'))
            ->assertOk()
            ->assertSee('Auto-Provisioning Active')
            ->assertSee('host@salescrm.test')
            ->assertSee('zoom••••7890')
            ->assertDontSee('zoom_super_secret_never_leak');

        // 2. Test Connection succeeds
        $this->actingAs($admin)->post(route('integrations.zoom.test'))
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHas('success');

        // 3. Save Zoom meeting options
        $this->actingAs($admin)->post(route('integrations.settings.update'), [
            'zoom_waiting_room' => '1',
            'zoom_mute_upon_entry' => '0',
            'zoom_join_before_host' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        // 4. Disconnect Zoom clears status & disables provisioning until reconnected
        $this->actingAs($admin)->post(route('integrations.zoom.disconnect'))
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHas('success');

        $this->actingAs($admin)->get(route('integrations.index'))
            ->assertOk()
            ->assertSee('Connect Zoom')
            ->assertDontSee('Auto-Provisioning Active');
    }
}
