<?php

namespace Tests\Feature;

use App\Models\CrmNotification;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Target;
use App\Models\UserWorkingSchedule;
use App\Services\LeaderboardService;
use App\Services\NormalizationService;
use App\Services\PerformanceService;
use App\Services\TargetService;
use Carbon\Carbon;
use Tests\TestCase;

class MeetingQualificationWorkflowTest extends TestCase
{
    private function seedCloserSchedule(int $closerId): void
    {
        for ($d = 0; $d <= 6; $d++) {
            UserWorkingSchedule::create([
                'user_id' => $closerId,
                'day_of_week' => $d,
                'is_working_day' => true,
                'start_time' => '08:00:00',
                'end_time' => '20:00:00',
            ]);
        }
    }

    public function test_booker_booking_starts_pending_review_and_only_counts_in_targets_after_closer_qualifies(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker(['name' => 'Sarah Booker']);
        $closer = $this->createCloser(['name' => 'Liam Closer', 'timezone' => 'America/New_York']);
        $this->seedCloserSchedule($closer->id);

        $target = Target::create([
            'title' => 'Monthly Qualified Bookings',
            'scope_type' => 'individual',
            'user_id' => $booker->id,
            'metric' => 'meetings_booked',
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_value' => 5,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $lead = Lead::create([
            'business_name' => 'Apex Dental Studio',
            'client_name' => 'Dr. Maya Patel',
            'phone' => '+15557001122',
            'phone_normalized' => NormalizationService::normalizePhone('+15557001122'),
            'customer_response' => 'Interested in full SEO & paid ads package.',
            'assigned_booker_id' => $booker->id,
            'status' => 'interested',
        ]);

        // Booker books first meeting
        $this->actingAs($booker)->post(route('meetings.store'), [
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'meeting_date' => Carbon::now('America/New_York')->addDays(2)->format('Y-m-d'),
            'meeting_time' => '11:00',
            'client_timezone' => 'America/New_York',
            'agenda' => 'SEO & Google Ads discovery consultation',
            'notes' => 'Client wants 30+ new patients/month',
        ])->assertRedirect();

        $meeting = Meeting::where('lead_id', $lead->id)->firstOrFail();
        $this->assertEquals(Meeting::QUALIFICATION_PENDING_REVIEW, $meeting->qualification_status);
        $this->assertEquals('confirmed', $meeting->status);

        // Does NOT count toward Booker targets, performance or leaderboard yet!
        /** @var TargetService $targetService */
        $targetService = app(TargetService::class);
        $this->assertEquals(0.0, $targetService->evaluateTarget($target)['current']);

        /** @var LeaderboardService $leaderboardService */
        $leaderboardService = app(LeaderboardService::class);
        $rowBefore = $leaderboardService->getBookerLeaderboard(now()->startOfMonth(), now()->endOfMonth())
            ->firstWhere('user_id', $booker->id);
        $this->assertEquals(0, $rowBefore['metrics']['meetings_booked']);

        // Closer inspects meeting page: sees client details, Booker details & future Call Recording section
        $showRes = $this->actingAs($closer)->get(route('meetings.show', $meeting->id));
        $showRes->assertStatus(200);
        $showRes->assertSee('Apex Dental Studio');
        $showRes->assertSee('Dr. Maya Patel');
        $showRes->assertSee('Sarah Booker');
        $showRes->assertSee('Booker Call Recording');
        $showRes->assertSee('Future Feature Ready');
        $showRes->assertSee('Mark as Qualified');
        $showRes->assertSee('Request Disqualification');

        // Closer marks meeting directly as Qualified
        $this->actingAs($closer)->post(route('meetings.qualify', $meeting->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $meeting->refresh();
        $this->assertEquals(Meeting::QUALIFICATION_QUALIFIED, $meeting->qualification_status);
        $this->assertEquals($closer->id, $meeting->qualification_reviewed_by);
        $this->assertNotNull($meeting->qualification_reviewed_at);

        // Immediately counts in Booker targets, leaderboard, performance & unlocks first-booking achievement!
        $this->assertEquals(1.0, $targetService->evaluateTarget($target)['current']);

        $rowAfter = $leaderboardService->getBookerLeaderboard(now()->startOfMonth(), now()->endOfMonth())
            ->firstWhere('user_id', $booker->id);
        $this->assertEquals(1, $rowAfter['metrics']['meetings_booked']);

        /** @var PerformanceService $perfService */
        $perfService = app(PerformanceService::class);
        $perf = $perfService->getUserPerformanceReport($booker, 'current_month');
        $this->assertEquals(1, $perf['current']['meetings_booked']);

        // Booker received Qualified notification
        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $booker->id,
            'type' => 'meeting_qualified',
        ]);
    }

    public function test_closer_disqualification_requires_reason_triggers_urgent_admin_approval_and_admin_approve_disqualifies_lead(): void
    {
        $admin = $this->createAdmin(['name' => 'Head Admin']);
        $booker = $this->createBooker(['name' => 'Bilal Booker']);
        $closer = $this->createCloser(['name' => 'Zain Closer', 'timezone' => 'America/New_York']);
        $otherCloser = $this->createCloser(['name' => 'Other Closer', 'timezone' => 'America/New_York']);
        $this->seedCloserSchedule($closer->id);

        $lead = Lead::create([
            'business_name' => 'Mismatch Bakery LLC',
            'client_name' => 'John Baker',
            'phone' => '+15557002233',
            'phone_normalized' => NormalizationService::normalizePhone('+15557002233'),
            'assigned_booker_id' => $booker->id,
            'status' => 'interested',
        ]);

        $this->actingAs($booker)->post(route('meetings.store'), [
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'meeting_date' => Carbon::now('America/New_York')->addDays(3)->format('Y-m-d'),
            'meeting_time' => '14:00',
            'client_timezone' => 'America/New_York',
        ])->assertRedirect();

        $meeting = Meeting::where('lead_id', $lead->id)->firstOrFail();

        // Unassigned closer blocked (403)
        $this->actingAs($otherCloser)->post(route('meetings.disqualify_request', $meeting->id), [
            'disqualification_reason' => 'Trying to disqualify someone else booking.',
        ])->assertStatus(403);

        // Missing or too-short reason fails validation
        $this->actingAs($closer)->post(route('meetings.disqualify_request', $meeting->id), [
            'disqualification_reason' => 'Short',
        ])->assertSessionHasErrors('disqualification_reason');

        // Valid reason -> enters URGENT Admin Approval mode; lead NOT disqualified yet!
        $reason = 'Client thought we provide free printing services; Booker did not explain our paid digital marketing package.';
        $this->actingAs($closer)->post(route('meetings.disqualify_request', $meeting->id), [
            'disqualification_reason' => $reason,
        ])->assertRedirect()->assertSessionHas('info');

        $meeting->refresh();
        $lead->refresh();
        $this->assertEquals(Meeting::QUALIFICATION_DISQUALIFICATION_PENDING, $meeting->qualification_status);
        $this->assertEquals($reason, $meeting->disqualification_reason);
        $this->assertEquals('confirmed', $meeting->status);
        $this->assertNotEquals('disqualified', $lead->status, 'Lead must NOT be disqualified until Admin approves.');

        // Admin received URGENT notification
        $adminUrgentNotif = CrmNotification::where('user_id', $admin->id)
            ->where('type', 'disqualification_requested')
            ->first();
        $this->assertNotNull($adminUrgentNotif);
        $this->assertEquals('urgent', $adminUrgentNotif->severity);

        // Booker also received notification that booking is under Admin review
        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $booker->id,
            'type' => 'disqualification_requested',
            'severity' => 'warning',
        ]);

        // Closer & Booker cannot approve/reject (403)
        $this->actingAs($closer)->post(route('meetings.disqualification_review', $meeting->id), [
            'decision' => 'approve',
        ])->assertStatus(403);
        $this->actingAs($booker)->post(route('meetings.disqualification_review', $meeting->id), [
            'decision' => 'reject',
        ])->assertStatus(403);

        // Admin dashboard displays URGENT Disqualification banner
        $adminDash = $this->actingAs($admin)->get(route('dashboard'));
        $adminDash->assertStatus(200);
        $adminDash->assertSee('URGENT:');
        $adminDash->assertSee('Mismatch Bakery LLC');

        // Admin APPROVES disqualification
        $this->actingAs($admin)->post(route('meetings.disqualification_review', $meeting->id), [
            'decision' => 'approve',
            'admin_notes' => 'Reviewed call context — clear mismatch of expectations.',
        ])->assertRedirect()->assertSessionHas('success');

        $meeting->refresh();
        $lead->refresh();
        $this->assertEquals(Meeting::QUALIFICATION_DISQUALIFIED, $meeting->qualification_status);
        $this->assertEquals('cancelled', $meeting->status);
        $this->assertEquals('approved', $meeting->qualification_admin_decision);
        $this->assertEquals($admin->id, $meeting->qualification_admin_by);
        $this->assertEquals('disqualified', $lead->status);

        // Excluded from Booker targets & leaderboard
        $target = Target::create([
            'title' => 'Booker Target Check',
            'scope_type' => 'individual',
            'user_id' => $booker->id,
            'metric' => 'meetings_booked',
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_value' => 5,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);
        $this->assertEquals(0.0, app(TargetService::class)->evaluateTarget($target)['current']);

        // Both Booker and Closer receive decision notifications
        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $booker->id,
            'type' => 'meeting_disqualified',
        ]);
        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $closer->id,
            'type' => 'meeting_disqualified',
        ]);
    }

    public function test_admin_rejecting_disqualification_marks_meeting_qualified_and_credits_booker(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser(['timezone' => 'America/New_York']);
        $this->seedCloserSchedule($closer->id);

        $lead = Lead::create([
            'business_name' => 'Solid Prospect Corp',
            'phone' => '+15557003344',
            'phone_normalized' => NormalizationService::normalizePhone('+15557003344'),
            'assigned_booker_id' => $booker->id,
            'status' => 'interested',
        ]);

        $this->actingAs($booker)->post(route('meetings.store'), [
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'meeting_date' => Carbon::now('America/New_York')->addDays(4)->format('Y-m-d'),
            'meeting_time' => '15:00',
            'client_timezone' => 'America/New_York',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $meeting = Meeting::where('lead_id', $lead->id)->firstOrFail();

        $this->actingAs($closer)->post(route('meetings.disqualify_request', $meeting->id), [
            'disqualification_reason' => 'Uncertain if prospect has full annual budget ready today.',
        ])->assertRedirect();

        // Admin REJECTS disqualification -> becomes Qualified and credits Booker!
        $this->actingAs($admin)->post(route('meetings.disqualification_review', $meeting->id), [
            'decision' => 'reject',
            'admin_notes' => 'Prospect fits our ICP and requested a walkthrough — proceed with call.',
        ])->assertRedirect()->assertSessionHas('success');

        $meeting->refresh();
        $lead->refresh();
        $this->assertEquals(Meeting::QUALIFICATION_QUALIFIED, $meeting->qualification_status);
        $this->assertEquals('confirmed', $meeting->status);
        $this->assertEquals('rejected', $meeting->qualification_admin_decision);
        $this->assertNotEquals('disqualified', $lead->status);

        $this->assertEquals(1, Meeting::where('booked_by_id', $booker->id)->countsForBookerProgress()->count());
        $this->assertTrue(
            $booker->userAchievements()->whereHas('achievement', fn($q) => $q->where('slug', 'first-booking'))->exists(),
            'Booker should unlock First Booking when Admin rejects disqualification and marks meeting Qualified.'
        );

        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $booker->id,
            'type' => 'disqualification_rejected',
        ]);
        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $closer->id,
            'type' => 'disqualification_rejected',
        ]);
    }

    public function test_booker_qualification_tracker_shows_all_statuses_and_never_leaks_zoom_links(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser();

        $lead = Lead::create([
            'business_name' => 'Tracker Client Co',
            'phone' => '+15557004455',
            'phone_normalized' => NormalizationService::normalizePhone('+15557004455'),
            'assigned_booker_id' => $booker->id,
            'status' => 'meeting_scheduled',
        ]);

        $secretZoomUrl = 'https://zoom.us/j/998877665544?pwd=TOPSECRETBOOKERNOJOIN';

        Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'title' => 'Qualified Meeting One',
            'scheduled_start_utc' => now()->addDays(2),
            'scheduled_end_utc' => now()->addDays(2)->addHour(),
            'status' => 'confirmed',
            'qualification_status' => Meeting::QUALIFICATION_QUALIFIED,
            'zoom_join_url' => $secretZoomUrl,
        ]);

        Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'title' => 'Pending Closer Review Meeting',
            'scheduled_start_utc' => now()->addDays(3),
            'scheduled_end_utc' => now()->addDays(3)->addHour(),
            'status' => 'confirmed',
            'qualification_status' => Meeting::QUALIFICATION_PENDING_REVIEW,
            'zoom_join_url' => $secretZoomUrl,
        ]);

        Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'title' => 'Pending Admin Disq Meeting',
            'scheduled_start_utc' => now()->addDays(4),
            'scheduled_end_utc' => now()->addDays(4)->addHour(),
            'status' => 'confirmed',
            'qualification_status' => Meeting::QUALIFICATION_DISQUALIFICATION_PENDING,
            'disqualification_reason' => 'Service mismatch explanation for Admin review.',
            'zoom_join_url' => $secretZoomUrl,
        ]);

        Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'title' => 'Disqualified Meeting Four',
            'scheduled_start_utc' => now()->addDays(5),
            'scheduled_end_utc' => now()->addDays(5)->addHour(),
            'status' => 'cancelled',
            'qualification_status' => Meeting::QUALIFICATION_DISQUALIFIED,
            'disqualification_reason' => 'Approved invalid prospect.',
            'zoom_join_url' => $secretZoomUrl,
        ]);

        // Booker views Booking Qualification Status Tracker
        $trackerRes = $this->actingAs($booker)->get(route('meetings.qualifications.index'));
        $trackerRes->assertStatus(200);
        $trackerRes->assertSee('My Booking Qualification Status');
        $trackerRes->assertSee('Qualified (Counted)');
        $trackerRes->assertSee('Pending Closer Review');
        $trackerRes->assertSee('Disqualification Pending Admin');
        $trackerRes->assertSee('Disqualified');
        $trackerRes->assertSee('Service mismatch explanation for Admin review.');
        $trackerRes->assertDontSee($secretZoomUrl);

        // Booker dashboard also renders qualification tracker cleanly
        $dashRes = $this->actingAs($booker)->get(route('dashboard'));
        $dashRes->assertStatus(200);
        $dashRes->assertSee('My Booking Qualification Tracker');
        $dashRes->assertDontSee($secretZoomUrl);
    }

    public function test_closer_can_inspect_call_recording_and_transcript_when_present(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser();

        $lead = Lead::create([
            'business_name' => 'Audio Verified Clinic',
            'phone' => '+15557005566',
            'phone_normalized' => NormalizationService::normalizePhone('+15557005566'),
            'assigned_booker_id' => $booker->id,
            'status' => 'meeting_scheduled',
        ]);

        $meeting = Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'title' => 'Discovery with Audio',
            'scheduled_start_utc' => now()->addDays(2),
            'scheduled_end_utc' => now()->addDays(2)->addHour(),
            'status' => 'confirmed',
            'qualification_status' => Meeting::QUALIFICATION_PENDING_REVIEW,
            'call_recording_url' => 'https://cdn.example.com/recordings/call-8821.mp3',
            'call_transcript' => "Booker: We help clinics scale local SEO.\nClient: Great, let's meet Thursday!",
        ]);

        $res = $this->actingAs($closer)->get(route('meetings.show', $meeting->id));
        $res->assertStatus(200);
        $res->assertSee('https://cdn.example.com/recordings/call-8821.mp3');
        $res->assertSee('We help clinics scale local SEO.');
        $res->assertSee('Attached');
    }
}
