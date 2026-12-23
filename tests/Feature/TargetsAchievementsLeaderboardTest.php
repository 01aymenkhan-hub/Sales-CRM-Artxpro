<?php

namespace Tests\Feature;

use App\Models\DealClosureRequest;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\Target;
use App\Models\UserWorkingSchedule;
use App\Services\LeaderboardService;
use App\Services\NormalizationService;
use Carbon\Carbon;
use Tests\TestCase;

class TargetsAchievementsLeaderboardTest extends TestCase
{
    public function test_admin_can_create_and_edit_targets_preserving_immutable_history(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();

        // Non-admin blocked from creating targets
        $this->actingAs($booker)->post(route('targets.store'), [
            'title' => 'Unauthorized Self Target',
            'scope_type' => 'individual',
            'user_id' => $booker->id,
            'metric' => 'meetings_booked',
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_value' => 10,
        ])->assertStatus(403);

        // Admin creates target
        $this->actingAs($admin)->post(route('targets.store'), [
            'title' => 'Monthly Discovery Bookings',
            'scope_type' => 'individual',
            'user_id' => $booker->id,
            'metric' => 'meetings_booked',
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_value' => 20,
        ])->assertRedirect(route('targets.index'));

        $target = Target::first();
        $this->assertNotNull($target);
        $this->assertEquals(20.00, (float)$target->target_value);

        // Admin edits target -> immutable TargetHistory snapshot created automatically!
        $this->actingAs($admin)->put(route('targets.update', $target->id), [
            'title' => 'Monthly Discovery Bookings (Updated)',
            'target_value' => 25,
            'period_end' => now()->endOfMonth()->toDateString(),
            'status' => 'active',
        ])->assertRedirect();

        $this->assertDatabaseHas('target_histories', [
            'target_id' => $target->id,
            'target_value_snapshot' => 20.00,
            'event_type' => 'target_modified',
        ]);
    }

    public function test_achievements_unlock_automatically_on_verified_meeting_booking_and_deal_approval(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser(['timezone' => 'America/New_York']);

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
            'business_name' => 'Achiever Corp',
            'phone' => '+15556112233',
            'phone_normalized' => NormalizationService::normalizePhone('+15556112233'),
            'assigned_booker_id' => $booker->id,
            'status' => 'contacted',
        ]);

        // 1. Booker books first meeting -> starts in pending_review (does NOT unlock First Booking until Closer qualifies!)
        $this->actingAs($booker)->post(route('meetings.store'), [
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'meeting_date' => Carbon::now('America/New_York')->addDays(2)->format('Y-m-d'),
            'meeting_time' => '10:00',
            'client_timezone' => 'America/New_York',
        ])->assertRedirect();

        $meeting = Meeting::where('lead_id', $lead->id)->firstOrFail();
        $this->assertEquals(Meeting::QUALIFICATION_PENDING_REVIEW, $meeting->qualification_status);
        $this->assertFalse(
            $booker->userAchievements()->whereHas('achievement', fn($q) => $q->where('slug', 'first-booking'))->exists(),
            'Pending-review booking must NOT unlock First Booking until Closer qualifies it.'
        );

        // Assigned Closer marks meeting Qualified -> 'First Booking' achievement automatically unlocks!
        $this->actingAs($closer)->post(route('meetings.qualify', $meeting->id))->assertRedirect();

        $this->assertTrue(
            $booker->userAchievements()->whereHas('achievement', fn($q) => $q->where('slug', 'first-booking'))->exists(),
            'Booker should automatically unlock First Booking achievement once Closer marks it Qualified.'
        );

        // 2. Closer submits deal closure -> NOT unlocked yet until Admin approves!
        $deal = DealClosureRequest::create([
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'deal_title' => 'Achiever Enterprise Deal',
            'services_sold' => 'Enterprise Suite',
            'deal_amount' => 60000.00,
            'currency' => 'USD',
            'payment_terms' => 'Annual Upfront',
            'status' => 'pending_admin',
            'current_version' => 1,
        ]);

        $this->assertFalse(
            $closer->userAchievements()->whereHas('achievement', fn($q) => $q->where('slug', 'first-win'))->exists(),
            'Unapproved deal must NOT unlock First Win.'
        );

        // 3. Admin approves deal -> 'First Win' AND 'Deal Champion' ($50k+) automatically unlock!
        $this->actingAs($admin)->post(route('deals.review', $deal->id), [
            'action' => 'approve',
            'admin_notes' => 'Signed MSA and deposit received.',
        ])->assertRedirect();

        $this->assertTrue(
            $closer->userAchievements()->whereHas('achievement', fn($q) => $q->where('slug', 'first-win'))->exists(),
            'Closer should unlock First Win upon Admin approval.'
        );
        $this->assertTrue(
            $closer->userAchievements()->whereHas('achievement', fn($q) => $q->where('slug', 'deal-champion'))->exists(),
            'Closer should unlock Deal Champion upon $60k Admin-approved deal.'
        );
    }

    public function test_leaderboard_counts_only_verified_activities_and_excludes_cancelled_and_unapproved_and_private_client_info(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker(['name' => 'Verified Booker']);
        $closer = $this->createCloser(['name' => 'Verified Closer']);

        $secretClientName = 'ULTRA_CONFIDENTIAL_SECRET_CORP_999';
        $lead = Lead::create([
            'business_name' => $secretClientName,
            'phone' => '+15559110000',
            'phone_normalized' => NormalizationService::normalizePhone('+15559110000'),
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_scheduled',
        ]);

        // 1 confirmed meeting + 1 cancelled meeting (cancelled must NOT count!)
        $validMeeting = Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'title' => 'Valid Call',
            'scheduled_start_utc' => now(),
            'scheduled_end_utc' => now()->addHour(),
            'status' => 'completed',
        ]);
        MeetingAttendance::create([
            'meeting_id' => $validMeeting->id,
            'overall_status' => 'meeting_held',
            'closer_attended' => true,
            'sales_head_attended' => true,
            'client_attended' => true,
            'recorded_by' => $closer->id,
        ]);

        Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'title' => 'Cancelled Call',
            'scheduled_start_utc' => now(),
            'scheduled_end_utc' => now()->addHour(),
            'status' => 'cancelled',
        ]);

        // 1 unapproved deal ($99,000 pending) + 1 approved deal ($15,000)
        DealClosureRequest::create([
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'deal_title' => 'Unapproved Big Deal',
            'services_sold' => 'Pending',
            'deal_amount' => 99000,
            'currency' => 'USD',
            'payment_terms' => 'Net 30',
            'status' => 'pending_admin',
            'current_version' => 1,
        ]);

        DealClosureRequest::create([
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'deal_title' => 'Approved Deal',
            'services_sold' => 'Core Package',
            'deal_amount' => 15000,
            'currency' => 'USD',
            'payment_terms' => 'Upfront',
            'status' => 'admin_approved',
            'admin_reviewed_by' => $admin->id,
            'admin_reviewed_at' => now(),
            'current_version' => 1,
        ]);

        /** @var LeaderboardService $lb */
        $lb = app(LeaderboardService::class);
        $bookerBoard = $lb->getBookerLeaderboard(now()->startOfMonth(), now()->endOfMonth());
        $closerBoard = $lb->getCloserLeaderboard(now()->startOfMonth(), now()->endOfMonth());

        $bRow = $bookerBoard->firstWhere('user_id', $booker->id);
        $this->assertEquals(1, $bRow['metrics']['meetings_booked'], 'Cancelled meeting must NOT count toward Booker meetings.');

        $cRow = $closerBoard->firstWhere('user_id', $closer->id);
        $this->assertEquals(1, $cRow['metrics']['deals_won'], 'Only Admin-approved deal should count.');
        $this->assertEquals(15000.0, $cRow['metrics']['approved_deal_value'], 'Unapproved $99k deal must NOT count in revenue.');

        // Render Leaderboard page and verify confidential client name is NEVER leaked!
        $res = $this->actingAs($booker)->get(route('leaderboard.index', ['board' => 'overall']));
        $res->assertStatus(200);
        $res->assertSee('Verified Booker');
        $res->assertSee('Verified Closer');
        $res->assertDontSee($secretClientName);
    }

    public function test_my_performance_and_team_hub_respect_permissions(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker(['name' => 'Booker Alpha']);
        $closer = $this->createCloser(['name' => 'Closer Beta']);

        // Booker accesses own My Performance cleanly (even if passing ?user_id=closer, backend forces own user!)
        $perfRes = $this->actingAs($booker)->get(route('performance.index', ['user_id' => $closer->id]));
        $perfRes->assertStatus(200);
        $perfRes->assertSee('My Performance Analytics');

        // Booker cannot publish Team Hub announcements (403)
        $this->actingAs($booker)->post(route('team_hub.announcements.store'), [
            'type' => 'announcement',
            'title' => 'Unauthorized Post',
            'body' => 'Should be blocked',
        ])->assertStatus(403);

        // Admin publishes announcement -> visible to all team members
        $this->actingAs($admin)->post(route('team_hub.announcements.store'), [
            'type' => 'recognition',
            'title' => 'Shoutout to Our Top Closer!',
            'body' => 'Incredible quarter closing enterprise logos!',
            'recognized_user_id' => $closer->id,
            'is_pinned' => 1,
        ])->assertRedirect();

        $hubRes = $this->actingAs($booker)->get(route('team_hub.index'));
        $hubRes->assertStatus(200);
        $hubRes->assertSee('Shoutout to Our Top Closer!');
    }
}
