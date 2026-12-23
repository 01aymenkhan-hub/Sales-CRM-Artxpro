<?php

namespace Database\Seeders;

use App\Models\AlreadyClient;
use App\Models\ContactActivity;
use App\Models\DealClosureRequest;
use App\Models\DealClosureVersion;
use App\Models\Lead;
use App\Models\LeadOwnershipHistory;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\MeetingOutcome;
use App\Models\Role;
use App\Models\Target;
use App\Models\User;
use App\Models\UserWorkingSchedule;
use App\Services\AchievementService;
use App\Services\LeaderboardService;
use App\Services\NormalizationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoTeamSeeder extends Seeder
{
    /**
     * Add multiple realistic demo Bookers and Closers (idempotent & non-destructive).
     * Existing users, leads, meetings, and deals are never modified or deleted.
     */
    public function run(): void
    {
        $admin = User::where('email', 'admin@crm.test')->first();
        $bookerRole = Role::where('name', 'booker')->first();
        $closerRole = Role::where('name', 'closer')->first();

        if (!$admin || !$bookerRole || !$closerRole) {
            $this->command?->error('Required roles or Admin account not found.');
            return;
        }

        // ------------------------------------------------------------------
        // 1. MULTIPLE DEMO BOOKERS (Password: Password123!)
        // ------------------------------------------------------------------
        $bookersData = [
            [
                'email' => 'usman.booker@crm.test',
                'name' => 'Usman Tariq (Booker)',
                'phone' => '+92-300-5550201',
                'country' => 'Pakistan',
                'timezone' => 'Asia/Karachi',
            ],
            [
                'email' => 'ayesha.booker@crm.test',
                'name' => 'Ayesha Khan (Booker)',
                'phone' => '+92-321-5550202',
                'country' => 'Pakistan',
                'timezone' => 'Asia/Karachi',
            ],
            [
                'email' => 'liam.booker@crm.test',
                'name' => 'Liam Carter (Booker)',
                'phone' => '+44-20-7946-0203',
                'country' => 'United Kingdom',
                'timezone' => 'Europe/London',
            ],
            [
                'email' => 'maya.booker@crm.test',
                'name' => 'Maya Patel (Booker)',
                'phone' => '+1-416-555-0204',
                'country' => 'Canada',
                'timezone' => 'America/Toronto',
            ],
        ];

        $bookers = [];
        foreach ($bookersData as $b) {
            $bookers[$b['email']] = User::firstOrCreate(
                ['email' => $b['email']],
                [
                    'role_id' => $bookerRole->id,
                    'name' => $b['name'],
                    'phone' => $b['phone'],
                    'status' => 'active',
                    'country' => $b['country'],
                    'timezone' => $b['timezone'],
                    'theme_preference' => 'light',
                    'password' => Hash::make('Password123!'),
                ]
            );
        }

        // ------------------------------------------------------------------
        // 2. MULTIPLE DEMO CLOSERS (Password: Password123!)
        // ------------------------------------------------------------------
        $closersData = [
            [
                'email' => 'hamza.closer@crm.test',
                'name' => 'Hamza Siddiqui (Closer)',
                'phone' => '+92-300-5550301',
                'country' => 'Pakistan',
                'timezone' => 'Asia/Karachi',
                'schedule_mode' => '24_7',
            ],
            [
                'email' => 'daniel.closer@crm.test',
                'name' => 'Daniel Brooks (Closer)',
                'phone' => '+44-20-7946-0302',
                'country' => 'United Kingdom',
                'timezone' => 'Europe/London',
                'schedule_mode' => '24_7',
            ],
            [
                'email' => 'zainab.closer@crm.test',
                'name' => 'Zainab Malik (Closer)',
                'phone' => '+971-50-555-0303',
                'country' => 'United Arab Emirates',
                'timezone' => 'Asia/Dubai',
                'schedule_mode' => '24_7',
            ],
            [
                'email' => 'marcus.closer@crm.test',
                'name' => 'Marcus Reed (Closer)',
                'phone' => '+1-416-555-0304',
                'country' => 'Canada',
                'timezone' => 'America/Toronto',
                'schedule_mode' => 'business_hours',
            ],
        ];

        $closers = [];
        foreach ($closersData as $c) {
            $user = User::firstOrCreate(
                ['email' => $c['email']],
                [
                    'role_id' => $closerRole->id,
                    'name' => $c['name'],
                    'phone' => $c['phone'],
                    'status' => 'active',
                    'country' => $c['country'],
                    'timezone' => $c['timezone'],
                    'theme_preference' => 'light',
                    'password' => Hash::make('Password123!'),
                ]
            );
            $closers[$c['email']] = $user;

            for ($day = 0; $day <= 6; $day++) {
                if ($c['schedule_mode'] === '24_7') {
                    UserWorkingSchedule::firstOrCreate(
                        ['user_id' => $user->id, 'day_of_week' => $day],
                        [
                            'is_working_day' => true,
                            'start_time' => '00:00:00',
                            'end_time' => '23:59:00',
                            'break_start_time' => null,
                            'break_end_time' => null,
                        ]
                    );
                } else {
                    $isWeekday = ($day >= 1 && $day <= 5);
                    UserWorkingSchedule::firstOrCreate(
                        ['user_id' => $user->id, 'day_of_week' => $day],
                        [
                            'is_working_day' => $isWeekday,
                            'start_time' => '09:00:00',
                            'end_time' => '17:00:00',
                            'break_start_time' => $isWeekday ? '13:00:00' : null,
                            'break_end_time' => $isWeekday ? '14:00:00' : null,
                        ]
                    );
                }
            }
        }

        $usman = $bookers['usman.booker@crm.test'];
        $ayesha = $bookers['ayesha.booker@crm.test'];
        $liam = $bookers['liam.booker@crm.test'];
        $maya = $bookers['maya.booker@crm.test'];

        $hamza = $closers['hamza.closer@crm.test'];
        $daniel = $closers['daniel.closer@crm.test'];
        $zainab = $closers['zainab.closer@crm.test'];
        $marcus = $closers['marcus.closer@crm.test'];

        // ------------------------------------------------------------------
        // 3. SAMPLE LEADS, MULTI-TIMEZONE MEETINGS & DEALS FOR LEADERBOARD DEMO
        // ------------------------------------------------------------------
        $makeLead = function (array $attrs, User $ownerBooker): Lead {
            $phoneNorm = NormalizationService::normalizePhone($attrs['phone']);
            $domain = !empty($attrs['website']) ? NormalizationService::extractDomain($attrs['website']) : null;
            $createdAt = $attrs['created_at'] ?? now()->subDays(6);
            unset($attrs['created_at']);

            $lead = Lead::firstOrCreate(
                ['phone_normalized' => $phoneNorm],
                array_merge([
                    'phone_normalized' => $phoneNorm,
                    'website_domain' => $domain,
                    'assigned_booker_id' => $ownerBooker->id,
                    'ownership_started_at' => $createdAt,
                    'ownership_expires_at' => (clone $createdAt)->addMonths(2),
                    'lead_source' => 'Outbound Prospecting',
                ], $attrs)
            );

            LeadOwnershipHistory::firstOrCreate(
                ['lead_id' => $lead->id, 'user_id' => $ownerBooker->id],
                ['started_at' => $createdAt, 'reason' => 'initial_import']
            );

            return $lead;
        };

        // Lead 1: Canada Client booked by Usman (Pakistan) with Daniel Brooks (UK Closer)
        $leadCanada = $makeLead([
            'business_name' => 'Northstar Freight Canada Ltd',
            'phone' => '+1 (416) 555-8201',
            'client_name' => 'Graham Mitchell',
            'email' => 'gmitchell@northstarfreight.test',
            'website' => 'https://northstarfreight.test',
            'country' => 'Canada',
            'city' => 'Toronto',
            'industry' => 'Freight & Logistics',
            'assigned_closer_id' => $daniel->id,
            'status' => 'meeting_scheduled',
            'last_contact_date' => now()->subHours(5),
            'next_follow_up_date' => now()->addDays(2),
            'notes' => 'Canada prospect scheduled with UK Closer — great cross-timezone demo.',
            'created_at' => now()->subDays(5),
        ], $usman);

        // Lead 2: Pakistan Enterprise Client won by Hamza Siddiqui (Pakistan Closer)
        $leadPakWon = $makeLead([
            'business_name' => 'Indus Digital Commerce Pvt Ltd',
            'phone' => '+92 300 5558202',
            'client_name' => 'Bilal Mahmood',
            'email' => 'bilal@indusdigital.test',
            'website' => 'https://indusdigital.test',
            'country' => 'Pakistan',
            'city' => 'Lahore',
            'industry' => 'E-Commerce & SaaS',
            'assigned_closer_id' => $hamza->id,
            'status' => 'deal_won',
            'last_contact_date' => now()->subDays(2),
            'notes' => 'Enterprise regional CRM package approved.',
            'created_at' => now()->subDays(16),
        ], $usman);

        // Lead 3: UAE Client won by Zainab Malik (UAE Closer), booked by Ayesha
        $leadUaeWon = $makeLead([
            'business_name' => 'Crescent Gulf Properties',
            'phone' => '+971 50 5558203',
            'client_name' => 'Tariq Al-Mansoor',
            'email' => 'tariq@crescentgulf.test',
            'website' => 'https://crescentgulf.test',
            'country' => 'United Arab Emirates',
            'city' => 'Dubai',
            'industry' => 'Real Estate',
            'assigned_closer_id' => $zainab->id,
            'status' => 'deal_won',
            'last_contact_date' => now()->subDays(3),
            'notes' => 'Dubai brokerage team onboarded onto Sales CRM.',
            'created_at' => now()->subDays(19),
        ], $ayesha);

        // Lead 4: UK Client in negotiation with Daniel Brooks, booked by Liam
        $leadUkNeg = $makeLead([
            'business_name' => 'Thames FinOps Advisory',
            'phone' => '+44 20 7946 8204',
            'client_name' => 'Charlotte Hughes',
            'email' => 'chughes@thamesfinops.test',
            'country' => 'United Kingdom',
            'city' => 'London',
            'industry' => 'Financial Advisory',
            'assigned_closer_id' => $daniel->id,
            'status' => 'negotiation',
            'last_contact_date' => now()->subDay(),
            'next_follow_up_date' => now()->addDays(2),
            'notes' => 'Reviewing enterprise SLA and annual contract.',
            'created_at' => now()->subDays(10),
        ], $liam);

        // Lead 5: Canada Client scheduled with Marcus Reed, booked by Maya
        $leadCanDemo = $makeLead([
            'business_name' => 'MapleTech Robotics Corp',
            'phone' => '+1 (604) 555-8205',
            'client_name' => 'Hannah Tremblay',
            'email' => 'htremblay@mapletech.test',
            'country' => 'Canada',
            'city' => 'Vancouver',
            'industry' => 'Robotics',
            'assigned_closer_id' => $marcus->id,
            'status' => 'demo_scheduled',
            'last_contact_date' => now()->subHours(10),
            'next_follow_up_date' => now()->addDays(3),
            'notes' => 'Technical demo lined up with Marcus Reed.',
            'created_at' => now()->subDays(7),
        ], $maya);

        // Fresh booker prospecting leads for each new booker
        $makeLead([
            'business_name' => 'Karachi MedTech Labs',
            'phone' => '+92 321 5558206',
            'client_name' => 'Dr. Salman Raza',
            'country' => 'Pakistan',
            'city' => 'Karachi',
            'status' => 'contacted',
            'last_contact_date' => now()->subHours(4),
            'created_at' => now()->subDays(2),
        ], $ayesha);

        $makeLead([
            'business_name' => 'Caledonia Energy Systems',
            'phone' => '+44 131 555 8207',
            'client_name' => 'Callum Reid',
            'country' => 'United Kingdom',
            'city' => 'Edinburgh',
            'status' => 'new',
            'created_at' => now()->subDay(),
        ], $liam);

        $makeLead([
            'business_name' => 'Ontario AgriSupply Group',
            'phone' => '+1 (905) 555-8208',
            'client_name' => 'Chloe Bouchard',
            'country' => 'Canada',
            'city' => 'Ottawa',
            'status' => 'contacted',
            'last_contact_date' => now()->subHours(8),
            'created_at' => now()->subDays(3),
        ], $maya);

        // Contact activities
        $activities = [
            [$leadCanada, $usman, 'call', 'Meeting Booked', 'Qualified Toronto fleet team and booked discovery with Daniel (UK).'],
            [$leadPakWon, $hamza, 'call', 'Closed Won', 'Signed 12-month enterprise license for Lahore HQ.'],
            [$leadUaeWon, $zainab, 'whatsapp', 'Closed Won', 'Contract approved for Dubai brokerage sales team.'],
            [$leadUkNeg, $daniel, 'email', 'Proposal Follow-up', 'Shared customized UK enterprise pricing sheet.'],
            [$leadCanDemo, $maya, 'call', 'Demo Scheduled', 'Confirmed technical demo with MapleTech VP Engineering.'],
        ];
        foreach ($activities as [$l, $actor, $type, $outcome, $note]) {
            ContactActivity::firstOrCreate(
                ['lead_id' => $l->id, 'user_id' => $actor->id, 'notes' => $note],
                ['activity_type' => $type, 'outcome' => $outcome, 'contact_date' => now()->subDay()]
            );
        }

        // Cross-Timezone Meetings
        $makeMeeting = function (Lead $lead, User $bookedBy, User $assignedCloser, array $attrs, ?array $att = null, ?array $out = null) use ($admin): Meeting {
            $meeting = Meeting::firstOrCreate(
                ['lead_id' => $lead->id, 'title' => $attrs['title']],
                array_merge([
                    'booked_by_id' => $bookedBy->id,
                    'closer_id' => $assignedCloser->id,
                    'sales_head_id' => $admin->id,
                    'duration_minutes' => 60,
                    'closer_timezone' => $assignedCloser->timezone ?: 'UTC',
                    'zoom_join_url' => 'https://zoom.us/j/' . rand(81000000000, 89999999999),
                    'is_first_meeting' => true,
                ], $attrs)
            );

            if ($att) {
                MeetingAttendance::updateOrCreate(
                    ['meeting_id' => $meeting->id],
                    array_merge(['recorded_by' => $assignedCloser->id], $att)
                );
            }
            if ($out) {
                MeetingOutcome::updateOrCreate(
                    ['meeting_id' => $meeting->id],
                    array_merge(['lead_id' => $lead->id, 'closer_id' => $assignedCloser->id, 'recorded_at' => $meeting->scheduled_end_utc], $out)
                );
            }

            return $meeting;
        };

        // Upcoming cross-timezone meeting: Canada client + UK Closer + Pakistan Booker
        $makeMeeting($leadCanada, $usman, $daniel, [
            'title' => 'First Consultation: Northstar Freight Canada',
            'agenda' => 'Cross-border freight sales pipeline & CRM integration',
            'scheduled_start_utc' => now()->addDays(2)->setTime(15, 0), // 10:00 AM Toronto / 3:00 PM UK / 8:00 PM Pakistan
            'scheduled_end_utc' => now()->addDays(2)->setTime(16, 0),
            'client_timezone' => 'America/Toronto',
            'status' => 'confirmed',
        ]);

        // Upcoming demo: Canada client + Canada Closer (Marcus)
        $makeMeeting($leadCanDemo, $maya, $marcus, [
            'title' => 'Technical Demo: MapleTech Robotics Corp',
            'agenda' => 'Custom CRM automation & ClickUp workflow walkthrough',
            'scheduled_start_utc' => now()->addDays(3)->setTime(18, 0),
            'scheduled_end_utc' => now()->addDays(3)->setTime(19, 0),
            'client_timezone' => 'America/Vancouver',
            'status' => 'confirmed',
            'is_first_meeting' => false,
        ]);

        // Completed meetings for Hamza & Zainab (so leaderboard has rich podium competition!)
        $makeMeeting($leadPakWon, $usman, $hamza, [
            'title' => 'First Consultation: Indus Digital Commerce',
            'agenda' => 'Enterprise CRM rollout for Lahore & Karachi teams',
            'scheduled_start_utc' => now()->subDays(9)->setTime(10, 0), // 3:00 PM PKT
            'scheduled_end_utc' => now()->subDays(9)->setTime(11, 0),
            'client_timezone' => 'Asia/Karachi',
            'status' => 'completed',
        ], [
            'overall_status' => 'meeting_held', 'client_attended' => true, 'closer_attended' => true, 'sales_head_attended' => true,
        ], [
            'outcome' => 'deal_won', 'outcome_notes' => 'Approved full annual plan on first consultation.',
        ]);

        $makeMeeting($leadUaeWon, $ayesha, $zainab, [
            'title' => 'First Consultation: Crescent Gulf Properties',
            'agenda' => 'Brokerage lead routing & multi-agent calendar sync',
            'scheduled_start_utc' => now()->subDays(11)->setTime(11, 0), // 3:00 PM Dubai / 4:00 PM PKT
            'scheduled_end_utc' => now()->subDays(11)->setTime(12, 0),
            'client_timezone' => 'Asia/Dubai',
            'status' => 'completed',
        ], [
            'overall_status' => 'meeting_held', 'client_attended' => true, 'closer_attended' => true, 'sales_head_attended' => true,
        ], [
            'outcome' => 'deal_won', 'outcome_notes' => 'Signed 12-month enterprise brokerage deal.',
        ]);

        $makeMeeting($leadUkNeg, $liam, $daniel, [
            'title' => 'First Consultation: Thames FinOps Advisory',
            'agenda' => 'Advisory pipeline governance & compliance DNC checks',
            'scheduled_start_utc' => now()->subDays(4)->setTime(14, 0),
            'scheduled_end_utc' => now()->subDays(4)->setTime(15, 0),
            'client_timezone' => 'Europe/London',
            'status' => 'completed',
        ], [
            'overall_status' => 'meeting_held', 'client_attended' => true, 'closer_attended' => true, 'sales_head_attended' => true,
        ], [
            'outcome' => 'negotiation', 'outcome_notes' => 'Client finalizing annual seat count.',
        ]);

        // Approved Deals for Hamza & Zainab (gives real Top-3 Closer Leaderboard!)
        $approvedDate1 = now()->subDays(5);
        $dealPak = DealClosureRequest::firstOrCreate(
            ['lead_id' => $leadPakWon->id, 'deal_title' => 'Indus Digital Enterprise CRM Rollout'],
            [
                'closer_id' => $hamza->id,
                'description' => 'Full multi-office CRM setup for Lahore & Karachi sales teams.',
                'services_sold' => 'Enterprise CRM Setup, ClickUp Sync & 12-Month SLA',
                'deal_amount' => 22000.00,
                'currency' => 'USD',
                'pricing_breakdown' => [
                    ['item' => 'Enterprise Setup & Migration', 'quantity' => 1, 'unit_price' => 7000, 'total' => 7000],
                    ['item' => 'Annual Team License', 'quantity' => 1, 'unit_price' => 15000, 'total' => 15000],
                ],
                'payment_terms' => '50% Upfront, 50% Go-Live',
                'expected_start_date' => now()->addDays(5)->toDateString(),
                'project_timeline' => '6 Weeks',
                'status' => 'admin_approved',
                'admin_reviewed_by' => $admin->id,
                'admin_review_notes' => 'Contract & initial payment verified.',
                'admin_reviewed_at' => $approvedDate1,
                'current_version' => 1,
            ]
        );
        DealClosureVersion::firstOrCreate(
            ['deal_closure_request_id' => $dealPak->id, 'version_number' => 1],
            [
                'submitted_by' => $hamza->id, 'deal_amount' => 22000, 'currency' => 'USD',
                'pricing_breakdown' => $dealPak->pricing_breakdown, 'services_sold' => $dealPak->services_sold,
                'payment_terms' => $dealPak->payment_terms, 'status_at_version' => 'admin_approved',
            ]
        );
        AlreadyClient::firstOrCreate(
            ['lead_id' => $leadPakWon->id],
            [
                'deal_closure_request_id' => $dealPak->id, 'business_name' => $leadPakWon->business_name,
                'client_name' => $leadPakWon->client_name, 'phone' => $leadPakWon->phone,
                'phone_normalized' => $leadPakWon->phone_normalized, 'email' => $leadPakWon->email,
                'website' => $leadPakWon->website, 'website_domain' => $leadPakWon->website_domain,
                'approved_deal_amount' => 22000.00, 'currency' => 'USD', 'approved_by' => $admin->id,
                'approved_at' => $approvedDate1, 'notes' => 'Approved regional enterprise contract.',
            ]
        );

        $approvedDate2 = now()->subDays(7);
        $dealUae = DealClosureRequest::firstOrCreate(
            ['lead_id' => $leadUaeWon->id, 'deal_title' => 'Crescent Gulf Brokerage Suite'],
            [
                'closer_id' => $zainab->id,
                'description' => '30-agent real estate pipeline & multi-timezone calendar platform.',
                'services_sold' => 'Brokerage CRM Deployment + VIP Support',
                'deal_amount' => 28500.00,
                'currency' => 'USD',
                'pricing_breakdown' => [
                    ['item' => 'Brokerage Onboarding', 'quantity' => 1, 'unit_price' => 8500, 'total' => 8500],
                    ['item' => '30-Agent Annual Suite', 'quantity' => 1, 'unit_price' => 20000, 'total' => 20000],
                ],
                'payment_terms' => '100% Annual Upfront',
                'expected_start_date' => now()->addDays(4)->toDateString(),
                'project_timeline' => '5 Weeks',
                'status' => 'admin_approved',
                'admin_reviewed_by' => $admin->id,
                'admin_review_notes' => 'Wire confirmed.',
                'admin_reviewed_at' => $approvedDate2,
                'current_version' => 1,
            ]
        );
        DealClosureVersion::firstOrCreate(
            ['deal_closure_request_id' => $dealUae->id, 'version_number' => 1],
            [
                'submitted_by' => $zainab->id, 'deal_amount' => 28500, 'currency' => 'USD',
                'pricing_breakdown' => $dealUae->pricing_breakdown, 'services_sold' => $dealUae->services_sold,
                'payment_terms' => $dealUae->payment_terms, 'status_at_version' => 'admin_approved',
            ]
        );
        AlreadyClient::firstOrCreate(
            ['lead_id' => $leadUaeWon->id],
            [
                'deal_closure_request_id' => $dealUae->id, 'business_name' => $leadUaeWon->business_name,
                'client_name' => $leadUaeWon->client_name, 'phone' => $leadUaeWon->phone,
                'phone_normalized' => $leadUaeWon->phone_normalized, 'email' => $leadUaeWon->email,
                'website' => $leadUaeWon->website, 'website_domain' => $leadUaeWon->website_domain,
                'approved_deal_amount' => 28500.00, 'currency' => 'USD', 'approved_by' => $admin->id,
                'approved_at' => $approvedDate2, 'notes' => 'Approved UAE brokerage contract.',
            ]
        );

        // Monthly targets for new demo reps
        $mStart = now()->startOfMonth()->toDateString();
        $mEnd = now()->endOfMonth()->toDateString();
        $extraTargets = [
            ['Monthly Discovery Meetings (Usman)', 'individual', $usman->id, 'meetings_booked', 8, 'count'],
            ['Monthly Discovery Meetings (Ayesha)', 'individual', $ayesha->id, 'meetings_booked', 8, 'count'],
            ['Monthly Approved Revenue (Hamza)', 'individual', $hamza->id, 'approved_deal_value', 30000, 'currency'],
            ['Monthly Approved Revenue (Zainab)', 'individual', $zainab->id, 'approved_deal_value', 35000, 'currency'],
        ];
        foreach ($extraTargets as [$title, $scope, $uid, $metric, $val, $unit]) {
            Target::firstOrCreate(
                ['title' => $title, 'period_start' => $mStart],
                [
                    'scope_type' => $scope,
                    'user_id' => $uid,
                    'role_name' => null,
                    'metric' => $metric,
                    'period_type' => 'monthly',
                    'period_end' => $mEnd,
                    'target_value' => $val,
                    'unit' => $unit,
                    'status' => 'active',
                    'created_by' => $admin->id,
                ]
            );
        }

        // Refresh Leaderboard Snapshots & Achievements across all team members
        app(LeaderboardService::class)->captureSnapshots('weekly', now());
        app(LeaderboardService::class)->captureSnapshots('monthly', now());
        app(AchievementService::class)->evaluateAllUsers();

        $this->command?->info('DemoTeamSeeder completed: added 4 demo Bookers and 4 demo Closers with schedules & sample activity.');
    }
}
