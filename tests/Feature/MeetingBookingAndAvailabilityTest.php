<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Meeting;
use App\Models\ReschedulingRequest;
use App\Models\UserWorkingSchedule;
use App\Services\CloserAvailabilityService;
use App\Services\NormalizationService;
use Carbon\Carbon;
use Tests\TestCase;

class MeetingBookingAndAvailabilityTest extends TestCase
{
    protected CloserAvailabilityService $availabilityService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->availabilityService = app(CloserAvailabilityService::class);
    }

    public function test_closer_availability_engine_respects_working_hours_and_lunch_break(): void
    {
        $closer = $this->createCloser(['timezone' => 'America/New_York']);

        // Monday is day 1
        UserWorkingSchedule::create([
            'user_id' => $closer->id,
            'day_of_week' => 1, // Monday
            'is_working_day' => true,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'break_start_time' => '13:00:00',
            'break_end_time' => '14:00:00',
        ]);

        // Next Monday
        $nextMonday = Carbon::now('America/New_York')->next(Carbon::MONDAY);

        // 1. Working hours test (10:00 AM NY) -> Available
        $slot1Start = Carbon::parse($nextMonday->toDateString() . ' 10:00:00', 'America/New_York')->setTimezone('UTC');
        $slot1End = $slot1Start->copy()->addHour();
        $this->assertTrue($this->availabilityService->isCloserAvailable($closer, $slot1Start, $slot1End));

        // 2. Lunch break overlap test (13:30 NY) -> Unavailable
        $slot2Start = Carbon::parse($nextMonday->toDateString() . ' 13:30:00', 'America/New_York')->setTimezone('UTC');
        $slot2End = $slot2Start->copy()->addHour();
        $this->assertFalse($this->availabilityService->isCloserAvailable($closer, $slot2Start, $slot2End));

        // 3. After hours test (18:00 NY) -> Unavailable
        $slot3Start = Carbon::parse($nextMonday->toDateString() . ' 18:00:00', 'America/New_York')->setTimezone('UTC');
        $slot3End = $slot3Start->copy()->addHour();
        $this->assertFalse($this->availabilityService->isCloserAvailable($closer, $slot3Start, $slot3End));

        // 4. Sunday (Non-working day) -> Unavailable
        $nextSunday = Carbon::now('America/New_York')->next(Carbon::SUNDAY);
        $slot4Start = Carbon::parse($nextSunday->toDateString() . ' 10:00:00', 'America/New_York')->setTimezone('UTC');
        $slot4End = $slot4Start->copy()->addHour();
        $this->assertFalse($this->availabilityService->isCloserAvailable($closer, $slot4Start, $slot4End));
    }

    public function test_booker_can_book_first_meeting_with_available_closer(): void
    {
        $booker = $this->createBooker();
        $closer = $this->createCloser(['timezone' => 'America/New_York']);
        $admin = $this->createAdmin();

        // Configure Closer Working Schedule for all days of week
        for ($d = 0; $d <= 6; $d++) {
            UserWorkingSchedule::create([
                'user_id' => $closer->id,
                'day_of_week' => $d,
                'is_working_day' => true,
                'start_time' => '08:00:00',
                'end_time' => '20:00:00',
                'break_start_time' => '13:00:00',
                'break_end_time' => '14:00:00',
            ]);
        }

        $lead = Lead::create([
            'business_name' => 'Solar Solutions Ltd',
            'phone' => '+15556667777',
            'phone_normalized' => NormalizationService::normalizePhone('+15556667777'),
            'assigned_booker_id' => $booker->id,
            'status' => 'contacted',
        ]);

        $futureDate = Carbon::now('America/New_York')->addDays(3)->format('Y-m-d');

        $response = $this->actingAs($booker)->post(route('meetings.store'), [
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'meeting_date' => $futureDate,
            'meeting_time' => '10:00',
            'client_timezone' => 'America/New_York',
            'agenda' => 'Initial CRM discovery call',
        ]);

        $response->assertRedirect();
        
        $meeting = Meeting::where('lead_id', $lead->id)->first();
        $this->assertNotNull($meeting);
        $this->assertEquals($booker->id, $meeting->booked_by_id);
        $this->assertEquals($closer->id, $meeting->closer_id);
        $this->assertEquals($admin->id, $meeting->sales_head_id);
        $this->assertTrue((bool)$meeting->is_first_meeting);

        $lead->refresh();
        $this->assertEquals('meeting_scheduled', $lead->status);
        $this->assertEquals($closer->id, $lead->assigned_closer_id);

        $this->assertDatabaseHas('meeting_attendances', [
            'meeting_id' => $meeting->id,
        ]);
    }

    public function test_booker_cannot_directly_reschedule_must_submit_reschedule_request(): void
    {
        $booker = $this->createBooker();
        $closer = $this->createCloser();
        $admin = $this->createAdmin();

        $lead = Lead::create([
            'business_name' => 'Alpha Dynamics',
            'phone' => '+15557778888',
            'phone_normalized' => NormalizationService::normalizePhone('+15557778888'),
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_scheduled',
        ]);

        $meeting = Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'scheduled_start_utc' => now()->addDays(2),
            'scheduled_end_utc' => now()->addDays(2)->addHour(),
            'status' => 'confirmed',
            'title' => 'Alpha Dynamics Demo',
        ]);

        $newDate = now()->addDays(4)->format('Y-m-d');

        $response = $this->actingAs($booker)->post(route('rescheduling.store', $meeting), [
            'new_date' => $newDate,
            'new_time' => '11:00',
            'client_timezone' => 'America/New_York',
            'reason' => 'Client has a company-wide town hall conflicting with original slot.',
        ]);

        $response->assertRedirect(route('meetings.show', $meeting->id));

        $this->assertDatabaseHas('rescheduling_requests', [
            'meeting_id' => $meeting->id,
            'requested_by' => $booker->id,
            'status' => 'pending_admin',
        ]);

        // Current meeting time and status remain unchanged until Admin decides
        $meeting->refresh();
        $this->assertEquals('confirmed', $meeting->status);
    }

    public function test_admin_can_approve_rescheduling_request(): void
    {
        $booker = $this->createBooker();
        $closer = $this->createCloser();
        $admin = $this->createAdmin();

        $lead = Lead::create([
            'business_name' => 'Beta Systems',
            'phone' => '+15558889999',
            'phone_normalized' => NormalizationService::normalizePhone('+15558889999'),
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_scheduled',
        ]);

        $originalStart = now()->addDays(2);
        $meeting = Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'scheduled_start_utc' => $originalStart,
            'scheduled_end_utc' => $originalStart->copy()->addHour(),
            'status' => 'confirmed',
            'title' => 'Beta Systems Call',
        ]);

        $requestedStart = now()->addDays(5);
        $rescheduleRequest = ReschedulingRequest::create([
            'meeting_id' => $meeting->id,
            'requested_by' => $booker->id,
            'requested_start_utc' => $requestedStart,
            'requested_end_utc' => $requestedStart->copy()->addHour(),
            'client_timezone' => 'America/New_York',
            'reason' => 'Client requested Friday morning',
            'status' => 'pending_admin',
        ]);

        // Admin approves request
        $response = $this->actingAs($admin)->post(route('rescheduling.review', $rescheduleRequest), [
            'action' => 'approve',
        ]);

        $response->assertRedirect();

        $rescheduleRequest->refresh();
        $this->assertEquals('admin_approved', $rescheduleRequest->status);
        $this->assertEquals($admin->id, $rescheduleRequest->reviewed_by);

        $meeting->refresh();
        $this->assertEquals($requestedStart->toDateTimeString(), $meeting->scheduled_start_utc->toDateTimeString());
    }

    public function test_closer_can_schedule_followup_meeting_directly(): void
    {
        $booker = $this->createBooker();
        $closer = $this->createCloser(['timezone' => 'America/New_York']);
        $admin = $this->createAdmin();

        for ($d = 0; $d <= 6; $d++) {
            UserWorkingSchedule::create([
                'user_id' => $closer->id,
                'day_of_week' => $d,
                'is_working_day' => true,
                'start_time' => '08:00:00',
                'end_time' => '20:00:00',
            ]);
        }

        $lead = Lead::create([
            'business_name' => 'Gamma Enterprises',
            'phone' => '+15559990000',
            'phone_normalized' => NormalizationService::normalizePhone('+15559990000'),
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_completed',
        ]);

        $futureDate = Carbon::now('America/New_York')->addDays(4)->format('Y-m-d');

        $response = $this->actingAs($closer)->post(route('meetings.followup.store', $lead), [
            'meeting_date' => $futureDate,
            'meeting_time' => '14:00',
            'client_timezone' => 'America/New_York',
            'meeting_type' => 'demo',
            'agenda' => 'Detailed technical architecture review & proposal presentation',
        ]);

        $response->assertRedirect();

        $followupMeeting = Meeting::where('lead_id', $lead->id)->where('is_first_meeting', false)->first();
        $this->assertNotNull($followupMeeting);
        $this->assertEquals($closer->id, $followupMeeting->closer_id);
        $this->assertEquals($admin->id, $followupMeeting->sales_head_id);
    }

    public function test_password_toggle_icons_and_pakistan_timezone_are_present_across_screens(): void
    {
        $admin = $this->createAdmin(['timezone' => 'Asia/Karachi']);
        $booker = $this->createBooker(['timezone' => 'Asia/Karachi']);
        $closer = $this->createCloser(['timezone' => 'Europe/London']);

        // Login page has show/hide password toggle
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('data-password-toggle="password"', false);

        // User edit & create pages have show/hide on reset & confirm password + Pakistan timezone
        $this->actingAs($admin)->get(route('users.edit', $closer->id))
            ->assertOk()
            ->assertSee('data-password-toggle="password"', false)
            ->assertSee('data-password-toggle="password_confirmation"', false)
            ->assertSee('Pakistan — Asia/Karachi (PKT, UTC+05:00)', false);

        $this->actingAs($admin)->get(route('users.create'))
            ->assertOk()
            ->assertSee('data-password-toggle="password"', false)
            ->assertSee('data-password-toggle="password_confirmation"', false)
            ->assertSee('Pakistan — Asia/Karachi (PKT, UTC+05:00)', false);

        // Profile page has show/hide on password & confirm + Pakistan timezone
        $this->actingAs($booker)->get(route('profile'))
            ->assertOk()
            ->assertSee('data-password-toggle="password"', false)
            ->assertSee('data-password-toggle="password_confirmation"', false)
            ->assertSee('Pakistan — Asia/Karachi (PKT, UTC+05:00)', false);

        // Book First Meeting screen includes Pakistan timezone & Choose Closer dropdown
        $this->actingAs($booker)->get(route('meetings.create'))
            ->assertOk()
            ->assertSee('Pakistan — Asia/Karachi (PKT, UTC+05:00)', false)
            ->assertSee('Choose Closer')
            ->assertSee('closerDropdownTrigger', false);
    }

    public function test_check_availability_returns_all_closers_with_available_not_available_tags_next_available_time_and_24_7_support(): void
    {
        $booker = $this->createBooker(['timezone' => 'Asia/Karachi']);
        $closer247 = $this->createCloser(['name' => 'Alpha AlwaysFree Closer', 'timezone' => 'Asia/Karachi']);
        $closerBusy = $this->createCloser(['name' => 'Beta Restricted Closer', 'timezone' => 'America/Los_Angeles']);

        // Closer 1: 24/7 available all 7 days with no break
        for ($d = 0; $d <= 6; $d++) {
            UserWorkingSchedule::create([
                'user_id' => $closer247->id,
                'day_of_week' => $d,
                'is_working_day' => true,
                'start_time' => '00:00:00',
                'end_time' => '23:59:00',
                'break_start_time' => null,
                'break_end_time' => null,
            ]);
        }

        // Closer 2: Standard Mon-Fri 09:00-17:00 LA time (with lunch break 13:00-14:00)
        for ($d = 0; $d <= 6; $d++) {
            $isWeekday = ($d >= 1 && $d <= 5);
            UserWorkingSchedule::create([
                'user_id' => $closerBusy->id,
                'day_of_week' => $d,
                'is_working_day' => $isWeekday,
                'start_time' => '09:00:00',
                'end_time' => '17:00:00',
                'break_start_time' => $isWeekday ? '13:00:00' : null,
                'break_end_time' => $isWeekday ? '14:00:00' : null,
            ]);
        }

        // Pick next Monday at 23:30 Asia/Karachi (crosses midnight in Karachi AND is 10:30 AM LA -> wait, pick 15:00 PKT = 02:00 AM LA so Beta is outside working hours!)
        $nextMonday = Carbon::now('Asia/Karachi')->next(Carbon::MONDAY);

        // Verify 24/7 closer handles midnight-crossing slot (23:30 - 00:30 PKT)
        $midnightStartUtc = Carbon::parse($nextMonday->toDateString() . ' 23:30:00', 'Asia/Karachi')->setTimezone('UTC');
        $this->assertTrue($this->availabilityService->isCloserAvailable($closer247, $midnightStartUtc, $midnightStartUtc->copy()->addHour()));

        // Query checkAvailability at 15:00 PKT (Asia/Karachi) -> Alpha is Available, Beta is Not Available (02:00 AM LA) with Next Available time!
        $res = $this->actingAs($booker)->postJson(route('meetings.check_availability'), [
            'meeting_date' => $nextMonday->format('Y-m-d'),
            'meeting_time' => '15:00',
            'client_timezone' => 'Asia/Karachi',
            'duration_minutes' => 60,
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('available_count', 1)
            ->assertJsonPath('unavailable_count', 1)
            ->assertJsonPath('viewer_timezone', 'Asia/Karachi');

        $allClosers = collect($res->json('all_closers'));
        $this->assertCount(2, $allClosers);

        $alpha = $allClosers->firstWhere('closer_id', $closer247->id);
        $beta = $allClosers->firstWhere('closer_id', $closerBusy->id);

        $this->assertTrue($alpha['available']);
        $this->assertEquals('Available', $alpha['status_label']);
        $this->assertEquals('24/7 Available', $alpha['working_hours_label']);

        $this->assertFalse($beta['available']);
        $this->assertEquals('Not Available', $beta['status_label']);
        $this->assertEquals('Outside working hours', $beta['reason']);
        $this->assertNotEmpty($beta['next_available_client']);
        $this->assertNotEmpty($beta['next_available_closer']);
        $this->assertNotEmpty($beta['next_available_viewer']);
    }

    public function test_meetings_display_viewer_own_timezone_alongside_client_and_closer_timezones(): void
    {
        // Closer in UK books meeting in Canada timezone; Admin & Booker are in Pakistan (Asia/Karachi)
        $admin = $this->createAdmin(['timezone' => 'Asia/Karachi']);
        $booker = $this->createBooker(['timezone' => 'Asia/Karachi']);
        $closer = $this->createCloser(['timezone' => 'Europe/London']);

        $lead = Lead::create([
            'business_name' => 'Maple Leaf Logistics Canada',
            'phone' => '+14165550199',
            'phone_normalized' => NormalizationService::normalizePhone('+14165550199'),
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_scheduled',
        ]);

        // 10:00 AM America/Toronto on a future date -> UTC -> 3:00 PM Europe/London -> 8:00 PM Asia/Karachi (PKT)
        $clientStart = Carbon::parse('2026-12-10 10:00:00', 'America/Toronto');
        $startUtc = $clientStart->copy()->setTimezone('UTC');
        $endUtc = $startUtc->copy()->addHour();

        $meeting = Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'title' => 'Canada Discovery Call',
            'scheduled_start_utc' => $startUtc,
            'scheduled_end_utc' => $endUtc,
            'duration_minutes' => 60,
            'client_timezone' => 'America/Toronto',
            'closer_timezone' => 'Europe/London',
            'status' => 'confirmed',
            'is_first_meeting' => true,
        ]);

        $expectedPkStart = $startUtc->copy()->setTimezone('Asia/Karachi')->format('g:i A');
        $expectedUkStart = $startUtc->copy()->setTimezone('Europe/London')->format('g:i A');
        $expectedCaStart = $startUtc->copy()->setTimezone('America/Toronto')->format('g:i A');

        // Admin in Pakistan sees full Canada & UK schedule PLUS their own Pakistan local time
        $this->actingAs($admin)->get(route('meetings.show', $meeting->id))
            ->assertOk()
            ->assertSee('Your Local Time (Pakistan (Asia/Karachi))')
            ->assertSee($expectedPkStart)
            ->assertSee('America/Toronto')
            ->assertSee($expectedCaStart)
            ->assertSee('Europe/London')
            ->assertSee($expectedUkStart);

        // Booker in Pakistan sees their own Pakistan local time alongside Client & Closer times on meetings list
        $this->actingAs($booker)->get(route('meetings.index'))
            ->assertOk()
            ->assertSee('Pakistan (Asia/Karachi)')
            ->assertSee($expectedPkStart)
            ->assertSee('America/Toronto');

        // Closer in UK sees their own UK local time on meetings.show
        $this->actingAs($closer)->get(route('meetings.show', $meeting->id))
            ->assertOk()
            ->assertSee('Your Local Time (Europe/London)')
            ->assertSee($expectedUkStart);
    }
}
