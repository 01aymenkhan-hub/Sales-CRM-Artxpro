<?php

namespace Database\Seeders;

use App\Models\AlreadyClient;
use App\Models\ContactActivity;
use App\Models\CrmNotification;
use App\Models\DealClosureRequest;
use App\Models\DealClosureVersion;
use App\Models\DncRecord;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadOwnershipHistory;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\MeetingOutcome;
use App\Models\ReschedulingRequest;
use App\Models\Target;
use App\Models\TeamAnnouncement;
use App\Models\User;
use App\Services\AchievementService;
use App\Services\LeaderboardService;
use App\Services\NormalizationService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('email', 'admin@crm.test')->first();
        $booker = User::where('email', 'booker@crm.test')->first();
        $closer = User::where('email', 'closer@crm.test')->first();

        if (!$admin || !$booker || !$closer) {
            $this->command?->error('Default accounts (admin@crm.test, booker@crm.test, closer@crm.test) not found.');
            return;
        }

        // Helper to create or update lead idempotently by normalized phone
        $makeLead = function (array $attrs) use ($booker): Lead {
            $phoneNorm = NormalizationService::normalizePhone($attrs['phone']);
            $domain = !empty($attrs['website']) ? NormalizationService::extractDomain($attrs['website']) : null;
            $createdAt = $attrs['created_at'] ?? now()->subDays(10);
            unset($attrs['created_at']);

            $lead = Lead::firstOrCreate(
                ['phone_normalized' => $phoneNorm],
                array_merge([
                    'phone_normalized' => $phoneNorm,
                    'website_domain' => $domain,
                    'assigned_booker_id' => $booker->id,
                    'ownership_started_at' => $createdAt,
                    'ownership_expires_at' => (clone $createdAt)->addMonths(2),
                    'lead_source' => 'Outbound Prospecting',
                ], $attrs)
            );

            // Set historical created_at cleanly for real multi-month charts
            $lead->created_at = $createdAt;
            $lead->save();

            LeadOwnershipHistory::firstOrCreate(
                ['lead_id' => $lead->id, 'user_id' => $booker->id],
                [
                    'started_at' => $createdAt,
                    'reason' => 'initial_import',
                ]
            );

            return $lead;
        };

        // ------------------------------------------------------------------
        // 1. REALISTIC LEADS ACROSS ALL PIPELINE STAGES (FOR BOOKER & CLOSER)
        // ------------------------------------------------------------------
        $leadWon1 = $makeLead([
            'business_name' => 'Apex Cloud Logistics',
            'phone' => '+1 (212) 555-8101',
            'client_name' => 'Robert Vance',
            'email' => 'rvance@apexcloud.test',
            'website' => 'https://apexcloud.test',
            'country' => 'United States',
            'city' => 'New York',
            'industry' => 'Logistics & Supply Chain',
            'assigned_closer_id' => $closer->id,
            'status' => 'deal_won',
            'last_contact_date' => now()->subDays(32),
            'notes' => 'Enterprise fleet tracking CRM rollout approved last month.',
            'created_at' => now()->subDays(48),
        ]);

        $leadWon2 = $makeLead([
            'business_name' => 'Meridian Healthcare Group',
            'phone' => '+1 (312) 555-8102',
            'client_name' => 'Dr. Evelyn Shaw',
            'email' => 'eshaw@meridianhealth.test',
            'website' => 'https://meridianhealth.test',
            'country' => 'United States',
            'city' => 'Chicago',
            'industry' => 'Healthcare Clinics',
            'assigned_closer_id' => $closer->id,
            'status' => 'deal_won',
            'last_contact_date' => now()->subDays(4),
            'notes' => 'Multi-clinic CRM & patient intake suite signed and approved.',
            'created_at' => now()->subDays(25),
        ]);

        $leadPendingDeal = $makeLead([
            'business_name' => 'Vanguard FinTech Solutions',
            'phone' => '+1 (415) 555-8103',
            'client_name' => 'Marcus Sterling',
            'email' => 'msterling@vanguardfin.test',
            'website' => 'https://vanguardfin.test',
            'country' => 'United States',
            'city' => 'San Francisco',
            'industry' => 'Financial Technology',
            'assigned_closer_id' => $closer->id,
            'status' => 'closure_pending',
            'last_contact_date' => now()->subDay(),
            'notes' => 'Verbal approval confirmed; contract package waiting for Sales Head review.',
            'created_at' => now()->subDays(18),
        ]);

        $leadReturnedDeal = $makeLead([
            'business_name' => 'Cobalt Manufacturing Inc',
            'phone' => '+1 (512) 555-8104',
            'client_name' => 'Greg Holloway',
            'email' => 'gholloway@cobaltmfg.test',
            'website' => 'https://cobaltmfg.test',
            'country' => 'United States',
            'city' => 'Austin',
            'industry' => 'Industrial Manufacturing',
            'assigned_closer_id' => $closer->id,
            'status' => 'closure_pending',
            'last_contact_date' => now()->subDays(2),
            'notes' => 'Sales Head requested clarification on onboarding hours.',
            'created_at' => now()->subDays(21),
        ]);

        $leadNegotiation = $makeLead([
            'business_name' => 'Stratos Aviation Partners',
            'phone' => '+44 20 7946 8105',
            'client_name' => 'Oliver Grant',
            'email' => 'ogrant@stratosav.test',
            'website' => 'https://stratosav.test',
            'country' => 'United Kingdom',
            'city' => 'London',
            'industry' => 'Aviation Services',
            'assigned_closer_id' => $closer->id,
            'status' => 'negotiation',
            'last_contact_date' => now()->subDays(1),
            'next_follow_up_date' => now()->addDay(),
            'notes' => 'Negotiating annual vs quarterly billing terms.',
            'created_at' => now()->subDays(15),
        ]);

        $leadProposal = $makeLead([
            'business_name' => 'Luminary Architecture Studio',
            'phone' => '+1 (305) 555-8106',
            'client_name' => 'Sofia Alvarez',
            'email' => 'sofia@luminaryarch.test',
            'website' => 'https://luminaryarch.test',
            'country' => 'United States',
            'city' => 'Miami',
            'industry' => 'Architecture & Design',
            'assigned_closer_id' => $closer->id,
            'status' => 'proposal_sent',
            'last_contact_date' => now()->subDays(2),
            'next_follow_up_date' => now()->addDays(2),
            'notes' => 'Custom proposal ($22k) sent after technical discovery.',
            'created_at' => now()->subDays(12),
        ]);

        $leadDemo = $makeLead([
            'business_name' => 'Pulse Retail Systems',
            'phone' => '+1 (206) 555-8107',
            'client_name' => 'Nathan Cole',
            'email' => 'ncole@pulseretail.test',
            'website' => 'https://pulseretail.test',
            'country' => 'United States',
            'city' => 'Seattle',
            'industry' => 'Retail & E-Commerce',
            'assigned_closer_id' => $closer->id,
            'status' => 'demo_scheduled',
            'last_contact_date' => now()->subHours(18),
            'next_follow_up_date' => now()->addHours(3),
            'notes' => 'Live product walkthrough scheduled with VP of Sales.',
            'created_at' => now()->subDays(9),
        ]);

        $leadScheduled1 = $makeLead([
            'business_name' => 'Redline Automotive Group',
            'phone' => '+1 (404) 555-8108',
            'client_name' => 'Victor Morales',
            'email' => 'vmorales@redlineauto.test',
            'country' => 'United States',
            'city' => 'Atlanta',
            'industry' => 'Automotive Dealerships',
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_scheduled',
            'last_contact_date' => now()->subHours(8),
            'next_follow_up_date' => now()->addDays(2),
            'notes' => 'First discovery meeting booked by Ben Taylor.',
            'created_at' => now()->subDays(5),
        ]);

        $leadScheduled2 = $makeLead([
            'business_name' => 'Aurora Renewable Power',
            'phone' => '+1 (720) 555-8109',
            'client_name' => 'Claire Bennett',
            'email' => 'cbennett@aurorapower.test',
            'country' => 'United States',
            'city' => 'Denver',
            'industry' => 'Clean Energy',
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_scheduled',
            'last_contact_date' => now()->subDay(),
            'next_follow_up_date' => now()->addDays(3),
            'notes' => 'Multi-state sales team needs centralized pipeline.',
            'created_at' => now()->subDays(4),
        ]);

        $leadInterested = $makeLead([
            'business_name' => 'Kinetic Sports Media',
            'phone' => '+1 (617) 555-8110',
            'client_name' => 'Derek Lawson',
            'email' => 'dlawson@kineticsports.test',
            'country' => 'United States',
            'city' => 'Boston',
            'industry' => 'Digital Media',
            'assigned_closer_id' => $closer->id,
            'status' => 'interested',
            'last_contact_date' => now()->subDays(3),
            'notes' => 'Evaluating Q1 budget; positive first consultation.',
            'created_at' => now()->subDays(11),
        ]);

        // Booker-only active leads (including 2 nearing 2-month ownership expiry for dashboard alert!)
        $leadBookerContacted = $makeLead([
            'business_name' => 'Harborview Dental Partners',
            'phone' => '+1 (619) 555-8111',
            'client_name' => 'Dr. Amy Lin',
            'country' => 'United States',
            'city' => 'San Diego',
            'industry' => 'Dental Clinics',
            'status' => 'contacted',
            'last_contact_date' => now()->subHours(6),
            'notes' => 'Spoke with office manager; decision maker returns Monday.',
            'created_at' => now()->subDays(3),
        ]);

        $leadBookerExpiring1 = $makeLead([
            'business_name' => 'Midwest Grain & Freight',
            'phone' => '+1 (816) 555-8112',
            'client_name' => 'Tom Harris',
            'country' => 'United States',
            'city' => 'Kansas City',
            'status' => 'contacted',
            'last_contact_date' => now()->subDays(12),
            'ownership_started_at' => now()->subDays(55),
            'ownership_expires_at' => now()->addDays(5),
            'notes' => 'Follow up quickly before 2-month ownership expires.',
            'created_at' => now()->subDays(55),
        ]);

        $leadBookerNew = $makeLead([
            'business_name' => 'Evergreen Landscaping Co',
            'phone' => '+1 (503) 555-8113',
            'status' => 'new',
            'notes' => 'Fresh first lead with Business Name and Business Number only.',
            'created_at' => now()->subDay(),
        ]);

        // Not Interested (60-day global cooldown active)
        $makeLead([
            'business_name' => 'Legacy Print & Press',
            'phone' => '+1 (215) 555-8114',
            'client_name' => 'Arthur Pendelton',
            'country' => 'United States',
            'city' => 'Philadelphia',
            'status' => 'not_interested',
            'not_interested_at' => now()->subDays(10),
            'not_interested_expires_at' => now()->addDays(50),
            'not_interested_by' => $closer->id,
            'last_contact_date' => now()->subDays(10),
            'notes' => 'Locked into competitor contract until next quarter.',
            'created_at' => now()->subDays(14),
        ]);

        // ------------------------------------------------------------------
        // 2. CONTACT ACTIVITIES (FOR BOOKER, CLOSER & MY PERFORMANCE TIMELINE)
        // ------------------------------------------------------------------
        $activities = [
            [$leadPendingDeal, $closer, 'call', 'Verbal Yes', 'Confirmed final deliverables and submitted deal package to Sales Head.', now()->subDay()],
            [$leadNegotiation, $closer, 'email', 'Terms Sent', 'Sent updated annual payment schedule with 10% upfront incentive.', now()->subHours(20)],
            [$leadProposal, $closer, 'email', 'Proposal Delivered', 'Shared 14-page enterprise proposal deck and ROI calculator.', now()->subDays(2)],
            [$leadDemo, $closer, 'whatsapp', 'Confirmed Demo', 'Confirmed Zoom dial-in with VP of Sales for today.', now()->subHours(5)],
            [$leadScheduled1, $booker, 'call', 'Meeting Booked', 'Qualified 35-seat sales team; booked discovery call with Clara.', now()->subHours(8)],
            [$leadScheduled2, $booker, 'call', 'Meeting Booked', 'Booked first consultation for Aurora Renewable Power.', now()->subDay()],
            [$leadBookerContacted, $booker, 'call', 'Gatekeeper Connected', 'Left callback details with clinic director.', now()->subHours(6)],
            [$leadWon2, $booker, 'call', 'Qualified', 'Initial qualification call completed and handed over to Closer.', now()->subDays(24)],
        ];
        foreach ($activities as [$l, $actor, $type, $outcome, $note, $date]) {
            ContactActivity::firstOrCreate(
                ['lead_id' => $l->id, 'user_id' => $actor->id, 'notes' => $note],
                ['activity_type' => $type, 'outcome' => $outcome, 'contact_date' => $date]
            );
        }

        // ------------------------------------------------------------------
        // 3. MEETINGS (PAST HELD, NO-SHOW, CANCELLED, TODAY & UPCOMING)
        // ------------------------------------------------------------------
        $makeMeeting = function (Lead $lead, array $attrs, ?array $att = null, ?array $out = null) use ($admin, $booker, $closer): Meeting {
            $createdAt = $attrs['created_at'] ?? $attrs['scheduled_start_utc'];
            unset($attrs['created_at']);

            $meeting = Meeting::firstOrCreate(
                ['lead_id' => $lead->id, 'title' => $attrs['title']],
                array_merge([
                    'booked_by_id' => $booker->id,
                    'closer_id' => $closer->id,
                    'sales_head_id' => $admin->id,
                    'duration_minutes' => 60,
                    'client_timezone' => 'America/New_York',
                    'closer_timezone' => $closer->timezone ?: 'America/Los_Angeles',
                    'zoom_join_url' => 'https://zoom.us/j/' . rand(81000000000, 89999999999),
                    'is_first_meeting' => true,
                ], $attrs)
            );
            $meeting->created_at = $createdAt;
            $meeting->save();

            if ($att) {
                MeetingAttendance::updateOrCreate(
                    ['meeting_id' => $meeting->id],
                    array_merge(['recorded_by' => $closer->id], $att)
                );
            }
            if ($out) {
                MeetingOutcome::updateOrCreate(
                    ['meeting_id' => $meeting->id],
                    array_merge(['lead_id' => $lead->id, 'closer_id' => $closer->id, 'recorded_at' => $meeting->scheduled_end_utc], $out)
                );
            }

            return $meeting;
        };

        // Past Completed Meetings
        $makeMeeting($leadWon1, [
            'title' => 'First Consultation: Apex Cloud Logistics',
            'agenda' => 'Enterprise CRM workflow & fleet sales onboarding',
            'scheduled_start_utc' => now()->subDays(40)->setTime(16, 0),
            'scheduled_end_utc' => now()->subDays(40)->setTime(17, 0),
            'status' => 'completed',
            'created_at' => now()->subDays(42),
        ], [
            'overall_status' => 'meeting_held', 'client_attended' => true, 'closer_attended' => true, 'sales_head_attended' => true,
        ], [
            'outcome' => 'deal_won', 'outcome_notes' => 'Client approved scope and moved straight into formal closure.', 'client_feedback' => 'Impressed with multi-timezone booking automation.',
        ]);

        $makeMeeting($leadWon2, [
            'title' => 'First Consultation: Meridian Healthcare Group',
            'agenda' => 'Multi-clinic outreach & reporting architecture',
            'scheduled_start_utc' => now()->subDays(14)->setTime(15, 0),
            'scheduled_end_utc' => now()->subDays(14)->setTime(16, 0),
            'status' => 'completed',
            'created_at' => now()->subDays(16),
        ], [
            'overall_status' => 'meeting_held', 'client_attended' => true, 'closer_attended' => true, 'sales_head_attended' => true,
        ], [
            'outcome' => 'deal_won', 'outcome_notes' => 'Agreed on 12-month enterprise plan across 6 clinics.', 'next_action' => 'Submit closure request to Sales Head',
        ]);

        $makeMeeting($leadProposal, [
            'title' => 'First Consultation: Luminary Architecture Studio',
            'agenda' => 'Pipeline & client portal requirements',
            'scheduled_start_utc' => now()->subDays(6)->setTime(17, 0),
            'scheduled_end_utc' => now()->subDays(6)->setTime(18, 0),
            'status' => 'completed',
            'created_at' => now()->subDays(8),
        ], [
            'overall_status' => 'meeting_held', 'client_attended' => true, 'closer_attended' => true, 'sales_head_attended' => true,
        ], [
            'outcome' => 'proposal_requested', 'outcome_notes' => 'Requested formal pricing proposal for 15 seats.', 'next_action' => 'Follow up on sent proposal',
        ]);

        $makeMeeting($leadInterested, [
            'title' => 'First Consultation: Kinetic Sports Media',
            'agenda' => 'Ad sales pipeline discovery',
            'scheduled_start_utc' => now()->subDays(5)->setTime(18, 0),
            'scheduled_end_utc' => now()->subDays(5)->setTime(19, 0),
            'status' => 'completed',
            'created_at' => now()->subDays(7),
        ], [
            'overall_status' => 'client_no_show', 'client_attended' => false, 'closer_attended' => true, 'sales_head_attended' => true,
        ], [
            'outcome' => 'client_no_show', 'outcome_notes' => 'Client had an unexpected executive conflict; requested rebooking.', 'next_action' => 'Re-engage next week',
        ]);

        // Cancelled meeting (verified excluded from leaderboard!)
        $makeMeeting($leadBookerContacted, [
            'title' => 'Initial Intro: Harborview Dental Partners (Cancelled)',
            'agenda' => 'Cancelled prior to call',
            'scheduled_start_utc' => now()->subDays(3)->setTime(16, 0),
            'scheduled_end_utc' => now()->subDays(3)->setTime(17, 0),
            'status' => 'cancelled',
            'created_at' => now()->subDays(4),
        ]);

        // TODAY'S CONFIRMED FOLLOW-UP DEMO MEETING
        $todaySlot = now()->copy()->addHours(2);
        if (!$todaySlot->isSameDay(now())) {
            $todaySlot = now()->copy()->setTime(16, 0);
        }
        $makeMeeting($leadDemo, [
            'title' => 'Demo Meeting: Pulse Retail Systems',
            'agenda' => 'Live CRM & automated reporting product walkthrough',
            'scheduled_start_utc' => $todaySlot,
            'scheduled_end_utc' => $todaySlot->copy()->addHour(),
            'status' => 'confirmed',
            'is_first_meeting' => false,
            'client_timezone' => 'America/Los_Angeles',
            'created_at' => now()->subDays(2),
        ]);

        // UPCOMING CONFIRMED MEETINGS (Next few days for Calendar & Dashboards)
        $reschedMeeting = $makeMeeting($leadScheduled1, [
            'title' => 'First Consultation: Redline Automotive Group',
            'agenda' => 'Multi-dealership sales booking automation discovery',
            'scheduled_start_utc' => now()->addDays(2)->setTime(15, 0),
            'scheduled_end_utc' => now()->addDays(2)->setTime(16, 0),
            'status' => 'confirmed',
            'client_timezone' => 'America/New_York',
            'created_at' => now()->subDay(),
        ]);

        $makeMeeting($leadScheduled2, [
            'title' => 'First Consultation: Aurora Renewable Power',
            'agenda' => 'Solar sales team pipeline & quota management',
            'scheduled_start_utc' => now()->addDays(3)->setTime(17, 0),
            'scheduled_end_utc' => now()->addDays(3)->setTime(18, 0),
            'status' => 'confirmed',
            'client_timezone' => 'America/Denver',
            'created_at' => now()->subDay(),
        ]);

        $makeMeeting($leadNegotiation, [
            'title' => 'Negotiation Meeting: Stratos Aviation Partners',
            'agenda' => 'Final contract terms & implementation kickoff timeline',
            'scheduled_start_utc' => now()->addDays(1)->setTime(14, 0),
            'scheduled_end_utc' => now()->addDays(1)->setTime(15, 0),
            'status' => 'confirmed',
            'is_first_meeting' => false,
            'client_timezone' => 'Europe/London',
            'created_at' => now()->subHours(16),
        ]);

        // ------------------------------------------------------------------
        // 4. PENDING RESCHEDULING REQUEST (Booker -> Admin Demo)
        // ------------------------------------------------------------------
        ReschedulingRequest::firstOrCreate(
            ['meeting_id' => $reschedMeeting->id, 'requested_by' => $booker->id],
            [
                'requested_start_utc' => now()->addDays(4)->setTime(16, 0),
                'requested_end_utc' => now()->addDays(4)->setTime(17, 0),
                'client_timezone' => 'America/New_York',
                'reason' => 'Dealership GM has a regional audit at original slot and requested moving 2 days later.',
                'status' => 'pending_admin',
            ]
        );

        // ------------------------------------------------------------------
        // 5. FOLLOW-UP TASKS (FOR CLOSER & BOOKER)
        // ------------------------------------------------------------------
        $tasks = [
            [$leadProposal, $closer, 'proposal', 'Follow up on $22k Luminary Proposal', now(), 'pending', null],
            [$leadNegotiation, $closer, 'negotiation', 'Finalize Stratos Aviation Billing Schedule', now()->addDay(), 'pending', null],
            [$leadBookerExpiring1, $booker, 'call', 'Re-engage Midwest Grain before ownership expiry', now()->addHours(4), 'pending', null],
            [$leadWon2, $closer, 'demo', 'Completed technical demo for Meridian Healthcare', now()->subDays(8), 'completed', now()->subDays(8)],
            [$leadScheduled1, $booker, 'call', 'Completed pre-meeting confirmation call with Redline Auto', now()->subDay(), 'completed', now()->subDay()],
        ];
        foreach ($tasks as [$l, $assignee, $type, $title, $due, $status, $completedAt]) {
            FollowUp::firstOrCreate(
                ['lead_id' => $l->id, 'title' => $title],
                [
                    'assigned_to' => $assignee->id,
                    'created_by' => $assignee->id,
                    'task_type' => $type,
                    'description' => 'Demo CRM follow-up action item.',
                    'due_date' => $due,
                    'status' => $status,
                    'completed_at' => $completedAt,
                ]
            );
        }

        // ------------------------------------------------------------------
        // 6. DEAL CLOSURE REQUESTS + ALREADY CLIENTS (APPROVED, PENDING, RETURNED)
        // ------------------------------------------------------------------
        // Approved Deal 1 (Last Month)
        $deal1Date = now()->subMonthNoOverflow()->startOfMonth()->addDays(18);
        $deal1 = DealClosureRequest::firstOrCreate(
            ['lead_id' => $leadWon1->id, 'deal_title' => 'Apex Cloud Annual CRM Suite'],
            [
                'closer_id' => $closer->id,
                'description' => 'Full enterprise deployment for 40 logistics reps.',
                'services_sold' => 'Enterprise CRM Setup, Data Migration, 12-Month SLA Support',
                'deal_amount' => 18500.00,
                'currency' => 'USD',
                'pricing_breakdown' => [
                    ['item' => 'Enterprise Implementation', 'quantity' => 1, 'unit_price' => 6500, 'total' => 6500],
                    ['item' => 'Annual Managed License', 'quantity' => 12, 'unit_price' => 1000, 'total' => 12000],
                ],
                'payment_terms' => '100% Annual Upfront',
                'expected_start_date' => $deal1Date->copy()->addDays(5)->toDateString(),
                'project_timeline' => '6 Weeks',
                'status' => 'admin_approved',
                'admin_reviewed_by' => $admin->id,
                'admin_review_notes' => 'Signed MSA verified and wire transfer confirmed.',
                'admin_reviewed_at' => $deal1Date,
                'current_version' => 1,
            ]
        );
        $deal1->created_at = $deal1Date->copy()->subDays(2);
        $deal1->save();

        DealClosureVersion::firstOrCreate(
            ['deal_closure_request_id' => $deal1->id, 'version_number' => 1],
            [
                'submitted_by' => $closer->id, 'deal_amount' => 18500, 'currency' => 'USD',
                'pricing_breakdown' => $deal1->pricing_breakdown, 'services_sold' => $deal1->services_sold,
                'payment_terms' => $deal1->payment_terms, 'status_at_version' => 'admin_approved',
            ]
        );
        AlreadyClient::firstOrCreate(
            ['lead_id' => $leadWon1->id],
            [
                'deal_closure_request_id' => $deal1->id, 'business_name' => $leadWon1->business_name,
                'client_name' => $leadWon1->client_name, 'phone' => $leadWon1->phone,
                'phone_normalized' => $leadWon1->phone_normalized, 'email' => $leadWon1->email,
                'website' => $leadWon1->website, 'website_domain' => $leadWon1->website_domain,
                'approved_deal_amount' => 18500.00, 'currency' => 'USD', 'approved_by' => $admin->id,
                'approved_at' => $deal1Date, 'notes' => 'Approved enterprise contract.',
            ]
        );

        // Approved Deal 2 (This Month)
        $deal2Date = now()->subDays(4);
        $deal2 = DealClosureRequest::firstOrCreate(
            ['lead_id' => $leadWon2->id, 'deal_title' => 'Meridian Multi-Clinic Enterprise Rollout'],
            [
                'closer_id' => $closer->id,
                'description' => '6-location healthcare sales & appointment operations platform.',
                'services_sold' => '6-Clinic Deployment, Calendar Sync, Custom Analytics & Staff Training',
                'deal_amount' => 34000.00,
                'currency' => 'USD',
                'pricing_breakdown' => [
                    ['item' => 'Multi-Clinic Platform License', 'quantity' => 6, 'unit_price' => 4500, 'total' => 27000],
                    ['item' => 'Onboarding & Team Training', 'quantity' => 1, 'unit_price' => 7000, 'total' => 7000],
                ],
                'payment_terms' => '50% Upfront, 50% Go-Live',
                'expected_start_date' => now()->addDays(7)->toDateString(),
                'project_timeline' => '8 Weeks',
                'status' => 'admin_approved',
                'admin_reviewed_by' => $admin->id,
                'admin_review_notes' => 'Excellent enterprise close. Deposit cleared.',
                'admin_reviewed_at' => $deal2Date,
                'current_version' => 1,
            ]
        );
        $deal2->created_at = $deal2Date->copy()->subDays(2);
        $deal2->save();

        DealClosureVersion::firstOrCreate(
            ['deal_closure_request_id' => $deal2->id, 'version_number' => 1],
            [
                'submitted_by' => $closer->id, 'deal_amount' => 34000, 'currency' => 'USD',
                'pricing_breakdown' => $deal2->pricing_breakdown, 'services_sold' => $deal2->services_sold,
                'payment_terms' => $deal2->payment_terms, 'status_at_version' => 'admin_approved',
            ]
        );
        AlreadyClient::firstOrCreate(
            ['lead_id' => $leadWon2->id],
            [
                'deal_closure_request_id' => $deal2->id, 'business_name' => $leadWon2->business_name,
                'client_name' => $leadWon2->client_name, 'phone' => $leadWon2->phone,
                'phone_normalized' => $leadWon2->phone_normalized, 'email' => $leadWon2->email,
                'website' => $leadWon2->website, 'website_domain' => $leadWon2->website_domain,
                'approved_deal_amount' => 34000.00, 'currency' => 'USD', 'approved_by' => $admin->id,
                'approved_at' => $deal2Date, 'notes' => 'Approved 6-clinic contract.',
            ]
        );

        // Deal 3: Pending Admin Approval (for Live Admin Demo!)
        $deal3 = DealClosureRequest::firstOrCreate(
            ['lead_id' => $leadPendingDeal->id, 'deal_title' => 'Vanguard FinTech Growth Retainer'],
            [
                'closer_id' => $closer->id,
                'description' => '12-month outbound & revenue operations deployment.',
                'services_sold' => 'RevOps Architecture, Dedicated Integrations & Priority Support',
                'deal_amount' => 24500.00,
                'currency' => 'USD',
                'pricing_breakdown' => [
                    ['item' => 'RevOps Setup & Integrations', 'quantity' => 1, 'unit_price' => 9500, 'total' => 9500],
                    ['item' => 'Annual Retainer Package', 'quantity' => 1, 'unit_price' => 15000, 'total' => 15000],
                ],
                'payment_terms' => '50% Upfront, 50% Net 30',
                'expected_start_date' => now()->addDays(10)->toDateString(),
                'project_timeline' => '10 Weeks',
                'status' => 'pending_admin',
                'current_version' => 1,
            ]
        );
        DealClosureVersion::firstOrCreate(
            ['deal_closure_request_id' => $deal3->id, 'version_number' => 1],
            [
                'submitted_by' => $closer->id, 'deal_amount' => 24500, 'currency' => 'USD',
                'pricing_breakdown' => $deal3->pricing_breakdown, 'services_sold' => $deal3->services_sold,
                'payment_terms' => $deal3->payment_terms, 'status_at_version' => 'pending_admin',
            ]
        );

        // Deal 4: Returned with Questions (for Live Closer Resubmit Demo!)
        $deal4 = DealClosureRequest::firstOrCreate(
            ['lead_id' => $leadReturnedDeal->id, 'deal_title' => 'Cobalt Manufacturing CRM Modernization'],
            [
                'closer_id' => $closer->id,
                'description' => 'B2B distributor pipeline migration.',
                'services_sold' => 'CRM Migration + 20 User Seats',
                'deal_amount' => 14800.00,
                'currency' => 'USD',
                'pricing_breakdown' => [
                    ['item' => 'Migration & Setup', 'quantity' => 1, 'unit_price' => 4800, 'total' => 4800],
                    ['item' => '20 Annual Seats', 'quantity' => 20, 'unit_price' => 500, 'total' => 10000],
                ],
                'payment_terms' => 'Net 15',
                'status' => 'admin_returned',
                'admin_reviewed_by' => $admin->id,
                'admin_review_notes' => 'Please confirm whether on-site training hours are included or billed separately.',
                'admin_reviewed_at' => now()->subDay(),
                'current_version' => 1,
            ]
        );
        DealClosureVersion::firstOrCreate(
            ['deal_closure_request_id' => $deal4->id, 'version_number' => 1],
            [
                'submitted_by' => $closer->id, 'deal_amount' => 14800, 'currency' => 'USD',
                'pricing_breakdown' => $deal4->pricing_breakdown, 'services_sold' => $deal4->services_sold,
                'payment_terms' => $deal4->payment_terms, 'admin_question' => $deal4->admin_review_notes,
                'status_at_version' => 'admin_returned',
            ]
        );

        // ------------------------------------------------------------------
        // 7. GLOBAL DNC REGISTRY (2 SAMPLE BLOCKLIST RECORDS)
        // ------------------------------------------------------------------
        DncRecord::firstOrCreate(
            ['phone_normalized' => NormalizationService::normalizePhone('+1 (800) 555-9901')],
            [
                'business_name' => 'Ironclad Legal Partners',
                'phone' => '+1 (800) 555-9901',
                'email' => 'compliance@ironcladlegal.test',
                'reason' => 'Prospect explicitly requested permanent removal from all outreach.',
                'added_by' => $booker->id,
                'added_at' => now()->subDays(12),
                'is_active' => true,
            ]
        );
        DncRecord::firstOrCreate(
            ['phone_normalized' => NormalizationService::normalizePhone('+1 (800) 555-9902')],
            [
                'business_name' => 'Restricted Holdings Corp',
                'phone' => '+1 (800) 555-9902',
                'reason' => 'Executive opt-out confirmed by Sales Head.',
                'added_by' => $admin->id,
                'added_at' => now()->subDays(5),
                'is_active' => true,
            ]
        );

        // ------------------------------------------------------------------
        // 8. ACTIVE MONTHLY TARGETS (BOOKER, CLOSER & TEAM)
        // ------------------------------------------------------------------
        $mStart = now()->startOfMonth()->toDateString();
        $mEnd = now()->endOfMonth()->toDateString();

        $targets = [
            ['Monthly Discovery Meetings (Ben)', 'individual', $booker->id, null, 'meetings_booked', 'monthly', 10, 'count'],
            ['Monthly Qualified Leads (Ben)', 'individual', $booker->id, null, 'qualified_leads', 'monthly', 15, 'count'],
            ['Monthly Approved Revenue (Clara)', 'individual', $closer->id, null, 'approved_deal_value', 'monthly', 45000, 'currency'],
            ['Monthly Approved Deals Won (Clara)', 'individual', $closer->id, null, 'deals_won', 'monthly', 2, 'count'],
            ['Team Monthly Booked Meetings', 'team', null, null, 'meetings_booked', 'monthly', 12, 'count'],
        ];
        foreach ($targets as [$title, $scope, $uid, $roleName, $metric, $pType, $val, $unit]) {
            Target::firstOrCreate(
                ['title' => $title, 'period_start' => $mStart],
                [
                    'scope_type' => $scope,
                    'user_id' => $uid,
                    'role_name' => $roleName,
                    'metric' => $metric,
                    'period_type' => $pType,
                    'period_end' => $mEnd,
                    'target_value' => $val,
                    'unit' => $unit,
                    'status' => 'active',
                    'created_by' => $admin->id,
                ]
            );
        }

        // ------------------------------------------------------------------
        // 9. TEAM HUB ANNOUNCEMENTS & RECOGNITION POSTS
        // ------------------------------------------------------------------
        TeamAnnouncement::firstOrCreate(
            ['title' => 'Monthly Revenue Sprint — Finish Strong!'],
            [
                'author_id' => $admin->id,
                'type' => 'announcement',
                'body' => "Great momentum across outbound prospecting and enterprise demos this month. Keep every discovery call logged on time and update your pipeline stages right after each consultation so our real-time dashboards stay sharp.",
                'is_pinned' => true,
                'published_at' => now()->subDays(2),
            ]
        );

        TeamAnnouncement::firstOrCreate(
            ['title' => 'Shoutout to Clara Davis on Closing Enterprise Healthcare Account!'],
            [
                'author_id' => $admin->id,
                'type' => 'recognition',
                'body' => "Huge congratulations to Clara for navigating a 6-clinic enterprise deal from discovery to approved contract in under three weeks, and to Ben for booking a highly qualified first consultation!",
                'recognized_user_id' => $closer->id,
                'is_pinned' => false,
                'published_at' => now()->subDays(3),
            ]
        );

        TeamAnnouncement::firstOrCreate(
            ['title' => 'Reminder: Verify Closer Availability & Timezones Before Booking'],
            [
                'author_id' => $admin->id,
                'type' => 'target_reminder',
                'body' => "Always confirm the prospect's exact IANA timezone when scheduling discovery meetings so Zoom and Google Calendar invitations sync seamlessly across Client, Closer, and Sales Head calendars.",
                'is_pinned' => false,
                'published_at' => now()->subDay(),
            ]
        );

        // ------------------------------------------------------------------
        // 10. IN-APP NOTIFICATIONS FOR ALL 3 PROFILES
        // ------------------------------------------------------------------
        CrmNotification::firstOrCreate(
            ['user_id' => $admin->id, 'title' => 'Deal Closure Pending Review: Vanguard FinTech'],
            [
                'message' => 'Clara Davis submitted a $24,500 deal closure package for Vanguard FinTech Solutions awaiting your approval.',
                'type' => 'deal_submitted',
                'action_url' => route('deals.show', $deal3->id),
            ]
        );
        CrmNotification::firstOrCreate(
            ['user_id' => $admin->id, 'title' => 'Rescheduling Request: Redline Automotive Group'],
            [
                'message' => 'Ben Taylor requested to move the Redline Automotive discovery meeting due to a client audit.',
                'type' => 'reschedule_requested',
                'action_url' => route('rescheduling.index'),
            ]
        );
        CrmNotification::firstOrCreate(
            ['user_id' => $booker->id, 'title' => 'Lead Ownership Reminder: 5 Days Remaining'],
            [
                'message' => 'Midwest Grain & Freight is approaching the 2-month ownership threshold. Log a follow-up or book a meeting to protect ownership.',
                'type' => 'reminder',
                'action_url' => route('leads.show', $leadBookerExpiring1->id),
            ]
        );
        CrmNotification::firstOrCreate(
            ['user_id' => $closer->id, 'title' => 'Deal Returned with Question: Cobalt Manufacturing'],
            [
                'message' => 'Sales Head asked a quick clarification question on Cobalt Manufacturing ($14,800). Respond and resubmit Version 2.',
                'type' => 'deal_returned',
                'action_url' => route('deals.show', $deal4->id),
            ]
        );

        // ------------------------------------------------------------------
        // 11. AUTOMATICALLY COMPUTE VERIFIED LEADERBOARD SNAPSHOTS & ACHIEVEMENTS
        // ------------------------------------------------------------------
        /** @var LeaderboardService $lb */
        $lb = app(LeaderboardService::class);
        $lb->captureSnapshots('monthly', now()->subMonthNoOverflow());
        $lb->captureSnapshots('weekly', now());
        $lb->captureSnapshots('monthly', now());

        /** @var AchievementService $ach */
        $ach = app(AchievementService::class);
        $ach->evaluateAllUsers();

        $this->command?->info('Demo data populated cleanly across Admin, Booker, and Closer profiles!');
    }
}
