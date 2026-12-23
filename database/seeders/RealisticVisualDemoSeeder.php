<?php

namespace Database\Seeders;

use App\Models\AlreadyClient;
use App\Models\AuditLog;
use App\Models\CallingBoardColumn;
use App\Models\ContactActivity;
use App\Models\DealClosureRequest;
use App\Models\DealClosureVersion;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadOwnershipHistory;
use App\Models\LeadPhone;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\MeetingOutcome;
use App\Models\Role;
use App\Models\Target;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserLevelUnlock;
use App\Models\UserMissionCompletion;
use App\Models\UserWorkingSchedule;
use App\Services\AchievementService;
use App\Services\GamificationService;
use App\Services\LeaderboardService;
use App\Services\NormalizationService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RealisticVisualDemoSeeder extends Seeder
{
    /**
     * Seeds realistic, date-relative showcase CRM data (idempotent & non-destructive).
     * Makes Booker, Closer, and Admin dashboards, Calling Board, Calendar, Activity Heatmap,
     * Qualification Tracker, Missions, Levels, Targets, Charts, and Leaderboard feel genuinely alive.
     */
    public function run(): void
    {
        $adminRole = Role::where('name', 'admin')->first();
        $bookerRole = Role::where('name', 'booker')->first();
        $closerRole = Role::where('name', 'closer')->first();

        if (!$adminRole || !$bookerRole || !$closerRole) {
            $this->command?->error('Required roles not found. Run RoleSeeder first.');
            return;
        }

        // Ensure default Calling Board columns exist
        $columns = CallingBoardColumn::ordered()->keyBy('system_key');
        $colId = fn(string $key): ?int => $columns->get($key)?->id;

        // ------------------------------------------------------------------
        // 1. ENSURE FULL DEMO TEAM & WORKING SCHEDULES (Mon-Fri / 24_7)
        // ------------------------------------------------------------------
        $admin = User::where('email', 'admin@crm.test')->first()
            ?? User::create([
                'role_id' => $adminRole->id,
                'name' => 'Alex Mercer (Sales Head)',
                'email' => 'admin@crm.test',
                'phone' => '+1-555-0100',
                'status' => 'active',
                'country' => 'United States',
                'timezone' => 'America/New_York',
                'theme_preference' => 'gamification',
                'password' => Hash::make('Password123!'),
            ]);

        $ben = User::where('email', 'booker@crm.test')->first()
            ?? User::create([
                'role_id' => $bookerRole->id,
                'name' => 'Ben Taylor (Booker)',
                'email' => 'booker@crm.test',
                'phone' => '+1-555-0200',
                'status' => 'active',
                'country' => 'United States',
                'timezone' => 'America/Chicago',
                'theme_preference' => 'gamification',
                'password' => Hash::make('Password123!'),
            ]);

        $clara = User::where('email', 'closer@crm.test')->first()
            ?? User::create([
                'role_id' => $closerRole->id,
                'name' => 'Clara Davis (Closer)',
                'email' => 'closer@crm.test',
                'phone' => '+1-555-0300',
                'status' => 'active',
                'country' => 'United States',
                'timezone' => 'America/Los_Angeles',
                'theme_preference' => 'gamification',
                'password' => Hash::make('Password123!'),
            ]);

        $extraReps = [
            ['usman.booker@crm.test', 'Usman Tariq (Booker)', $bookerRole->id, '+92-300-5550201', 'Pakistan', 'Asia/Karachi'],
            ['ayesha.booker@crm.test', 'Ayesha Khan (Booker)', $bookerRole->id, '+92-321-5550202', 'Pakistan', 'Asia/Karachi'],
            ['liam.booker@crm.test', 'Liam Carter (Booker)', $bookerRole->id, '+44-20-7946-0203', 'United Kingdom', 'Europe/London'],
            ['maya.booker@crm.test', 'Maya Patel (Booker)', $bookerRole->id, '+1-416-555-0204', 'Canada', 'America/Toronto'],
            ['hamza.closer@crm.test', 'Hamza Siddiqui (Closer)', $closerRole->id, '+92-300-5550301', 'Pakistan', 'Asia/Karachi'],
            ['daniel.closer@crm.test', 'Daniel Brooks (Closer)', $closerRole->id, '+44-20-7946-0302', 'United Kingdom', 'Europe/London'],
            ['zainab.closer@crm.test', 'Zainab Malik (Closer)', $closerRole->id, '+971-50-555-0303', 'United Arab Emirates', 'Asia/Dubai'],
            ['marcus.closer@crm.test', 'Marcus Reed (Closer)', $closerRole->id, '+1-416-555-0304', 'Canada', 'America/Toronto'],
        ];

        $reps = [
            'ben' => $ben,
            'clara' => $clara,
        ];
        foreach ($extraReps as [$email, $name, $roleId, $phone, $country, $tz]) {
            $key = explode('.', $email)[0];
            $reps[$key] = User::firstOrCreate(
                ['email' => $email],
                [
                    'role_id' => $roleId,
                    'name' => $name,
                    'phone' => $phone,
                    'status' => 'active',
                    'country' => $country,
                    'timezone' => $tz,
                    'theme_preference' => 'light',
                    'password' => Hash::make('Password123!'),
                ]
            );
        }

        // Guarantee every Booker and Closer has a working schedule (so Work Streaks compute accurately!)
        foreach (array_merge([$admin], array_values($reps)) as $u) {
            if (!UserWorkingSchedule::where('user_id', $u->id)->exists()) {
                for ($d = 0; $d <= 6; $d++) {
                    $weekday = ($d >= 1 && $d <= 5);
                    UserWorkingSchedule::create([
                        'user_id' => $u->id,
                        'day_of_week' => $d,
                        'is_working_day' => $weekday,
                        'start_time' => '09:00:00',
                        'end_time' => '18:00:00',
                        'break_start_time' => $weekday ? '13:00:00' : null,
                        'break_end_time' => $weekday ? '14:00:00' : null,
                    ]);
                }
            }
        }

        $now = now('UTC');

        // Helper: find last N working dates (Mon-Fri, plus today if today is a weekday)
        $workingDays = [];
        $cursor = $now->copy()->startOfDay();
        while (count($workingDays) < 10) {
            if ($cursor->dayOfWeekIso <= 5) {
                $workingDays[] = $cursor->copy();
            }
            $cursor->subDay();
        }
        // $workingDays[0] is today (or most recent weekday), [1] is previous working day, etc.

        // Helper: idempotent lead creation with exact created_at & secondary phones
        $makeLead = function (array $attrs, User $booker, ?User $closer = null, ?string $secondaryPhone = null) use ($colId, $now): Lead {
            $phoneNorm = NormalizationService::normalizePhone($attrs['phone']);
            $domain = !empty($attrs['website']) ? NormalizationService::extractDomain($attrs['website']) : null;
            $createdAt = ($attrs['created_at'] ?? $now->copy()->subDays(4))->copy();
            $callingKey = $attrs['calling_key'] ?? CallingBoardColumn::SYSTEM_NEW_LEADS;
            unset($attrs['created_at'], $attrs['calling_key']);

            $lead = Lead::firstOrCreate(
                ['phone_normalized' => $phoneNorm],
                array_merge([
                    'phone_normalized' => $phoneNorm,
                    'website_domain' => $domain,
                    'assigned_booker_id' => $booker->id,
                    'assigned_closer_id' => $closer?->id,
                    'calling_column_id' => $colId($callingKey),
                    'calling_status_updated_at' => $createdAt->copy()->addHours(2),
                    'ownership_started_at' => $createdAt,
                    'ownership_expires_at' => $attrs['ownership_expires_at'] ?? $createdAt->copy()->addMonths(2),
                    'lead_source' => $attrs['source_of_lead'] ?? 'LinkedIn',
                    'source_of_lead' => $attrs['source_of_lead'] ?? 'LinkedIn',
                    'source_of_person' => $attrs['source_of_person'] ?? 'Myself',
                ], $attrs)
            );

            if ($lead->wasRecentlyCreated) {
                $lead->timestamps = false;
                $lead->created_at = $createdAt;
                $lead->updated_at = $attrs['last_contact_date'] ?? $createdAt;
                $lead->saveQuietly();
                $lead->timestamps = true;
            }

            LeadOwnershipHistory::firstOrCreate(
                ['lead_id' => $lead->id, 'user_id' => $booker->id],
                ['started_at' => $createdAt, 'reason' => 'initial_import']
            );

            if ($secondaryPhone) {
                $secNorm = NormalizationService::normalizePhone($secondaryPhone);
                LeadPhone::firstOrCreate(
                    ['lead_id' => $lead->id, 'phone_normalized' => $secNorm],
                    ['phone' => $secondaryPhone, 'label' => 'Direct Mobile', 'added_by' => $booker->id]
                );
            }

            return $lead;
        };

        // ------------------------------------------------------------------
        // 2. CURATED SHOWCASE LEADS (CALLING BOARD + CLOSER PIPELINE + EXPIRING OWNERSHIP)
        // ------------------------------------------------------------------
        $showcaseLeads = [];

        // A. Ben Taylor's Current-Month Calling Board & Active Pipeline Leads
        $showcaseLeads['aurora'] = $makeLead([
            'business_name' => 'Aurora Cloud Logistics',
            'client_name' => 'Rachel Thornton',
            'phone' => '+1 (312) 555-9101',
            'email' => 'rthornton@auroracloud.test',
            'website' => 'https://auroracloud.test',
            'country' => 'United States',
            'city' => 'Chicago',
            'industry' => 'Supply Chain SaaS',
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Myself',
            'status' => 'meeting_scheduled',
            'calling_key' => CallingBoardColumn::SYSTEM_BOOK_MEETING,
            'customer_response' => 'VP Operations wants a full demo for 45 dispatch seats and HubSpot migration.',
            'notes' => 'High-intent Q1 rollout; budget approved at $24k/yr.',
            'last_contact_date' => $now->copy()->subHours(3),
            'next_follow_up_date' => $now->copy()->addHours(4),
            'created_at' => $now->copy()->subDays(2),
        ], $ben, $clara, '+1 (312) 555-9191');

        $showcaseLeads['summit'] = $makeLead([
            'business_name' => 'Summit Dental Partners',
            'client_name' => 'Dr. Ethan Brooks',
            'phone' => '+1 (512) 555-9102',
            'email' => 'ebrooks@summitdental.test',
            'website' => 'https://summitdental.test',
            'country' => 'United States',
            'city' => 'Austin',
            'industry' => 'Healthcare Multi-Clinic',
            'source_of_lead' => 'Google',
            'source_of_person' => 'Sales Head',
            'status' => 'meeting_scheduled',
            'calling_key' => CallingBoardColumn::SYSTEM_BOOK_MEETING,
            'customer_response' => 'Managing 8 clinics; needs centralized patient acquisition CRM & call tracking.',
            'notes' => 'Booked discovery with Clara; awaiting Closer qualification review.',
            'last_contact_date' => $now->copy()->subHours(5),
            'next_follow_up_date' => $now->copy()->addDay(),
            'created_at' => $now->copy()->subDays(3),
        ], $ben, $clara, '+1 (512) 555-9192');

        $showcaseLeads['veridian'] = $makeLead([
            'business_name' => 'Veridian Solar Grid Inc',
            'client_name' => 'Marcus Vance',
            'phone' => '+1 (480) 555-9103',
            'email' => 'mvance@veridiansolar.test',
            'website' => 'https://veridiansolar.test',
            'country' => 'United States',
            'city' => 'Phoenix',
            'industry' => 'Clean Energy',
            'source_of_lead' => 'Facebook',
            'source_of_person' => 'Myself',
            'status' => 'meeting_scheduled',
            'calling_key' => CallingBoardColumn::SYSTEM_BOOK_MEETING,
            'customer_response' => 'Looking to replace legacy spreadsheets for 20 regional field reps.',
            'notes' => 'Second pending Closer qualification review with sample call transcript.',
            'last_contact_date' => $now->copy()->subHours(7),
            'next_follow_up_date' => $now->copy()->addDays(2),
            'created_at' => $now->copy()->subDays(4),
        ], $ben, $clara);

        $showcaseLeads['kestrel'] = $makeLead([
            'business_name' => 'Kestrel Retail Ventures',
            'client_name' => 'Derek Lawson',
            'phone' => '+1 (646) 555-9104',
            'email' => 'dlawson@kestrelretail.test',
            'country' => 'United States',
            'city' => 'New York',
            'industry' => 'Retail',
            'source_of_lead' => 'Instagram',
            'source_of_person' => 'Myself',
            'status' => 'meeting_scheduled',
            'calling_key' => CallingBoardColumn::SYSTEM_BOOK_MEETING,
            'customer_response' => 'Asked about free promotional landing page during booking call.',
            'notes' => 'Closer flagged for urgent Admin disqualification approval.',
            'last_contact_date' => $now->copy()->subHours(9),
            'created_at' => $now->copy()->subDays(5),
        ], $ben, $clara);

        $showcaseLeads['pixelcraft'] = $makeLead([
            'business_name' => 'PixelCraft Print Shop',
            'client_name' => 'Toby Grant',
            'phone' => '+1 (303) 555-9105',
            'email' => 'tgrant@pixelcraft.test',
            'country' => 'United States',
            'city' => 'Denver',
            'industry' => 'Local Printing',
            'source_of_lead' => 'Facebook',
            'source_of_person' => 'Myself',
            'status' => 'contacted',
            'calling_key' => CallingBoardColumn::SYSTEM_NOT_INTERESTED,
            'notes' => 'Disqualified after Admin review — micro business outside ICP.',
            'last_contact_date' => $now->copy()->subDays(3),
            'created_at' => $now->copy()->subDays(6),
        ], $ben, $clara);

        // Interested / Proposal / VM / Call Failed / New Leads on Ben's Calling Board (incl. 2 near ownership expiry!)
        $showcaseLeads['cobalt'] = $makeLead([
            'business_name' => 'Cobalt FinTech Solutions',
            'client_name' => 'Priya Nair',
            'phone' => '+1 (415) 555-9106',
            'email' => 'pnair@cobaltfintech.test',
            'website' => 'https://cobaltfintech.test',
            'country' => 'United States',
            'city' => 'San Francisco',
            'industry' => 'FinTech',
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Owner',
            'status' => 'contacted',
            'calling_key' => CallingBoardColumn::SYSTEM_INTERESTED,
            'customer_response' => 'Very interested in automated outbound pipeline + ClickUp task sync. Call back Thursday 2 PM.',
            'document_link' => 'https://docs.google.com/presentation/d/demo-cobalt-deck',
            'last_contact_date' => $now->copy()->subHours(2),
            'next_follow_up_date' => $now->copy()->addDays(2),
            'created_at' => $now->copy()->subDays(1),
        ], $ben, null, '+1 (415) 555-9196');

        $showcaseLeads['harbor'] = $makeLead([
            'business_name' => 'HarborView Medical Billing',
            'client_name' => 'Sandra Lopez',
            'phone' => '+1 (305) 555-9107',
            'email' => 'slopez@harborviewmed.test',
            'country' => 'United States',
            'city' => 'Miami',
            'industry' => 'Healthcare IT',
            'source_of_lead' => 'Google',
            'source_of_person' => 'Myself',
            'status' => 'contacted',
            'calling_key' => CallingBoardColumn::SYSTEM_SEND_PROPOSAL,
            'customer_response' => 'Requested overview PDF and tiered seat pricing before booking CTO call.',
            'last_contact_date' => $now->copy()->subHours(4),
            'next_follow_up_date' => $now->copy()->addDay(),
            'created_at' => $now->copy()->subDays(2),
        ], $ben);

        $showcaseLeads['redwood'] = $makeLead([
            'business_name' => 'Redwood Precision Manufacturing',
            'client_name' => 'Victor Morales',
            'phone' => '+1 (503) 555-9108',
            'email' => 'vmorales@redwoodmfg.test',
            'country' => 'United States',
            'city' => 'Portland',
            'industry' => 'Manufacturing',
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Sales Head',
            'status' => 'contacted',
            'calling_key' => CallingBoardColumn::SYSTEM_VM,
            'notes' => 'Left concise voicemail referencing Q1 distributor sales acceleration.',
            'ownership_expires_at' => $now->copy()->addDays(4), // Triggers Booker Ownership Expiring Soon card!
            'last_contact_date' => $now->copy()->subDays(1),
            'created_at' => $now->copy()->subDays(56),
        ], $ben);

        $showcaseLeads['ironbridge'] = $makeLead([
            'business_name' => 'Ironbridge Commercial Insurance',
            'client_name' => 'Natalie Ross',
            'phone' => '+1 (617) 555-9109',
            'email' => 'nross@ironbridgeins.test',
            'country' => 'United States',
            'city' => 'Boston',
            'industry' => 'Commercial Insurance',
            'source_of_lead' => 'Google',
            'source_of_person' => 'Myself',
            'status' => 'contacted',
            'calling_key' => CallingBoardColumn::SYSTEM_EMAIL,
            'notes' => 'Sent case study email; needs follow-up call within 6 days to keep ownership.',
            'ownership_expires_at' => $now->copy()->addDays(6), // Triggers Booker Ownership Expiring Soon card!
            'last_contact_date' => $now->copy()->subDays(2),
            'created_at' => $now->copy()->subDays(54),
        ], $ben);

        $showcaseLeads['vanguard'] = $makeLead([
            'business_name' => 'Vanguard Fleet Telemetry',
            'client_name' => 'Kevin Patel',
            'phone' => '+1 (214) 555-9110',
            'email' => 'kpatel@vanguardfleet.test',
            'country' => 'United States',
            'city' => 'Dallas',
            'industry' => 'IoT & Fleet',
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Myself',
            'status' => 'new',
            'calling_key' => CallingBoardColumn::SYSTEM_NEW_LEADS,
            'notes' => 'Fresh Q4 outbound import — 65-person sales org.',
            'created_at' => $now->copy()->subHours(6),
        ], $ben);

        $showcaseLeads['solaris'] = $makeLead([
            'business_name' => 'Solaris BioDiagnostics',
            'client_name' => 'Dr. Hannah Cho',
            'phone' => '+1 (858) 555-9111',
            'email' => 'hcho@solarisbio.test',
            'country' => 'United States',
            'city' => 'San Diego',
            'industry' => 'Biotech',
            'source_of_lead' => 'Google',
            'source_of_person' => 'Owner',
            'status' => 'new',
            'calling_key' => CallingBoardColumn::SYSTEM_CALL_FAILED,
            'notes' => 'Busy line on first dial; retry tomorrow morning PST.',
            'created_at' => $now->copy()->subHours(8),
        ], $ben);

        // B. Clara Davis's Active Pipeline & Won Deals Across Last 6 Months (Lights Up Closer & Admin Charts!)
        $showcaseLeads['meridian'] = $makeLead([
            'business_name' => 'Meridian Health Analytics',
            'client_name' => 'Olivia Carter',
            'phone' => '+1 (404) 555-9112',
            'email' => 'ocarter@meridianhealth.test',
            'website' => 'https://meridianhealth.test',
            'country' => 'United States',
            'city' => 'Atlanta',
            'industry' => 'Healthcare Analytics',
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Myself',
            'status' => 'deal_won',
            'calling_key' => CallingBoardColumn::SYSTEM_BOOK_MEETING,
            'notes' => 'Closed this month — 40 seats + custom reporting dashboard.',
            'last_contact_date' => $now->copy()->subDays(2),
            'created_at' => $now->copy()->subDays(11),
        ], $ben, $clara);

        $showcaseLeads['helix'] = $makeLead([
            'business_name' => 'Helix Cyber Defense',
            'client_name' => 'Jordan Blake',
            'phone' => '+1 (206) 555-9113',
            'email' => 'jblake@helixcyber.test',
            'website' => 'https://helixcyber.test',
            'country' => 'United States',
            'city' => 'Seattle',
            'industry' => 'Cybersecurity',
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Sales Head',
            'status' => 'proposal_sent',
            'calling_key' => CallingBoardColumn::SYSTEM_BOOK_MEETING,
            'notes' => 'Pending Admin approval on $18,500 enterprise proposal.',
            'last_contact_date' => $now->copy()->subHours(6),
            'next_follow_up_date' => $now->copy()->addDays(1),
            'created_at' => $now->copy()->subDays(14),
        ], $ben, $clara);

        $showcaseLeads['strata'] = $makeLead([
            'business_name' => 'Strata Construction Group',
            'client_name' => 'Greg Holloway',
            'phone' => '+1 (713) 555-9114',
            'email' => 'gholloway@strataconstruct.test',
            'website' => 'https://strataconstruct.test',
            'country' => 'United States',
            'city' => 'Houston',
            'industry' => 'Commercial Construction',
            'source_of_lead' => 'Google',
            'source_of_person' => 'Myself',
            'status' => 'negotiation',
            'calling_key' => CallingBoardColumn::SYSTEM_BOOK_MEETING,
            'notes' => 'Legal reviewing SLA; follow-up negotiation meeting scheduled tomorrow.',
            'last_contact_date' => $now->copy()->subHours(5),
            'next_follow_up_date' => $now->copy()->addDay(),
            'created_at' => $now->copy()->subDays(18),
        ], $reps['usman'], $clara);

        $showcaseLeads['atlas_med'] = $makeLead([
            'business_name' => 'Atlas MedSupply Corp',
            'client_name' => 'Rebecca Shaw',
            'phone' => '+1 (612) 555-9115',
            'email' => 'rshaw@atlasmed.test',
            'website' => 'https://atlasmed.test',
            'country' => 'United States',
            'city' => 'Minneapolis',
            'industry' => 'Medical Distribution',
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Myself',
            'status' => 'demo_scheduled',
            'calling_key' => CallingBoardColumn::SYSTEM_BOOK_MEETING,
            'notes' => 'Follow-up technical demo booked with IT director.',
            'last_contact_date' => $now->copy()->subHours(8),
            'next_follow_up_date' => $now->copy()->addDays(2),
            'created_at' => $now->copy()->subDays(9),
        ], $reps['ayesha'], $clara);

        // Historical won leads across previous months (for smooth 6-month revenue trend curve!)
        $histSpecs = [
            ['clara_m1', 'Apex Industrial Robotics', 'Claire Bennett', '+1 (412) 555-9121', $ben, $clara, 24000, 35],
            ['clara_m2', 'Beacon Freight Systems', 'Samir Kapoor', '+1 (904) 555-9122', $ben, $clara, 31500, 68],
            ['clara_m3', 'Crestline Energy Partners', 'Trevor Vance', '+1 (720) 555-9123', $reps['liam'], $clara, 19500, 102],
            ['hamza_cur', 'SilkRoad B2B Payments', 'Faisal Qureshi', '+92 300 5559124', $reps['usman'], $reps['hamza'], 26000, 4],
            ['zainab_cur', 'Emirates Smart Mobility', 'Nadia Al-Hashimi', '+971 50 5559125', $reps['ayesha'], $reps['zainab'], 34000, 3],
            ['daniel_cur', 'Mayfair Wealth Tech Ltd', 'Oliver Bennett', '+44 20 7946 9126', $reps['liam'], $reps['daniel'], 21500, 6],
            ['marcus_cur', 'TrueNorth Cloud ERP', 'Sophie Gagnon', '+1 (514) 555-9127', $reps['maya'], $reps['marcus'], 18000, 5],
        ];

        foreach ($histSpecs as [$key, $biz, $client, $phone, $booker, $closer, $amount, $daysAgo]) {
            $showcaseLeads[$key] = $makeLead([
                'business_name' => $biz,
                'client_name' => $client,
                'phone' => $phone,
                'email' => strtolower(str_replace(' ', '.', $client)) . '@demo-client.test',
                'website' => 'https://' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $biz)) . '.test',
                'country' => $closer->country ?? 'United States',
                'city' => 'Metro HQ',
                'industry' => 'B2B Enterprise',
                'source_of_lead' => 'LinkedIn',
                'source_of_person' => 'Myself',
                'status' => 'deal_won',
                'calling_key' => CallingBoardColumn::SYSTEM_BOOK_MEETING,
                'notes' => 'Verified enterprise client closed via Sales CRM.',
                'last_contact_date' => $now->copy()->subDays($daysAgo),
                'created_at' => $now->copy()->subDays($daysAgo + 9),
            ], $booker, $closer);
        }

        // Extra current-month lead for Daniel's pending deal closure
        $showcaseLeads['albion'] = $makeLead([
            'business_name' => 'Albion Logistics UK',
            'client_name' => 'Arthur Pendelton',
            'phone' => '+44 20 7946 9128',
            'email' => 'apendelton@albionlogistics.test',
            'country' => 'United Kingdom',
            'city' => 'London',
            'industry' => 'Logistics',
            'source_of_lead' => 'Google',
            'source_of_person' => 'Sales Head',
            'status' => 'proposal_sent',
            'calling_key' => CallingBoardColumn::SYSTEM_BOOK_MEETING,
            'notes' => 'Submitted $14,200 closure request awaiting Admin sign-off.',
            'last_contact_date' => $now->copy()->subHours(7),
            'created_at' => $now->copy()->subDays(8),
        ], $reps['liam'], $reps['daniel']);

        // ------------------------------------------------------------------
        // 3. MEETINGS ACROSS ALL QUALIFICATION & ATTENDANCE STATES
        // ------------------------------------------------------------------
        $makeMeeting = function (
            Lead $lead,
            User $booker,
            User $closer,
            array $attrs,
            ?array $attendance = null,
            ?array $outcome = null
        ) use ($admin, $now): Meeting {
            $createdAt = ($attrs['created_at'] ?? $now->copy()->subDays(2))->copy();
            unset($attrs['created_at']);

            $meeting = Meeting::firstOrCreate(
                ['lead_id' => $lead->id, 'title' => $attrs['title']],
                array_merge([
                    'booked_by_id' => $booker->id,
                    'closer_id' => $closer->id,
                    'sales_head_id' => $admin->id,
                    'assigned_to_sales_head' => false,
                    'duration_minutes' => 45,
                    'client_timezone' => 'America/New_York',
                    'closer_timezone' => $closer->timezone ?: 'UTC',
                    'status' => 'confirmed',
                    'qualification_status' => Meeting::QUALIFICATION_QUALIFIED,
                    'qualification_reviewed_by' => $closer->id,
                    'qualification_reviewed_at' => $createdAt->copy()->addHour(),
                    'is_first_meeting' => true,
                    'zoom_join_url' => 'https://zoom.us/j/' . (88000000000 + ($lead->id * 137)),
                    'zoom_status' => 'created',
                ], $attrs)
            );

            if ($meeting->wasRecentlyCreated) {
                $meeting->timestamps = false;
                $meeting->created_at = $createdAt;
                $meeting->updated_at = $createdAt;
                $meeting->saveQuietly();
                $meeting->timestamps = true;
            }

            if ($attendance) {
                MeetingAttendance::updateOrCreate(
                    ['meeting_id' => $meeting->id],
                    array_merge(['recorded_by' => $closer->id], $attendance)
                );
            }
            if ($outcome) {
                MeetingOutcome::updateOrCreate(
                    ['meeting_id' => $meeting->id],
                    array_merge([
                        'lead_id' => $lead->id,
                        'closer_id' => $closer->id,
                        'recorded_at' => $meeting->scheduled_end_utc,
                    ], $outcome)
                );
            }

            return $meeting;
        };

        // 3A. Upcoming TODAY & NEXT 3 DAYS (Qualified + Pending Closer Review + Urgent Disqualification)
        $mAurora = $makeMeeting($showcaseLeads['aurora'], $ben, $clara, [
            'title' => 'Discovery Call: Aurora Cloud Logistics',
            'agenda' => '45-seat dispatch pipeline migration & executive analytics demo',
            'scheduled_start_utc' => $now->copy()->addHours(3)->setMinute(0)->setSecond(0),
            'scheduled_end_utc' => $now->copy()->addHours(3)->setMinute(45)->setSecond(0),
            'client_timezone' => 'America/Chicago',
            'status' => 'confirmed',
            'qualification_status' => Meeting::QUALIFICATION_QUALIFIED,
            'call_transcript' => "Booker (Ben): Hi Rachel, thanks for speaking today — you mentioned wanting dispatch visibility across 45 reps?\nClient (Rachel): Yes, our Q1 budget of $24k is already approved if we can migrate cleanly from HubSpot.",
            'created_at' => $now->copy()->subDay(),
        ]);

        // Pending Closer Qualification Review #1 (shows live on Clara's Pre-Meeting Check card!)
        $makeMeeting($showcaseLeads['summit'], $ben, $clara, [
            'title' => 'Discovery Call: Summit Dental Partners',
            'agenda' => 'Multi-clinic patient referral pipeline & reporting walkthrough',
            'scheduled_start_utc' => $now->copy()->addDay()->setTime(16, 0),
            'scheduled_end_utc' => $now->copy()->addDay()->setTime(16, 45),
            'client_timezone' => 'America/Chicago',
            'status' => 'confirmed',
            'qualification_status' => Meeting::QUALIFICATION_PENDING_REVIEW,
            'qualification_reviewed_by' => null,
            'qualification_reviewed_at' => null,
            'call_transcript' => "Booker (Ben): Dr. Brooks, you mentioned managing 8 dental practices across Austin?\nClient (Dr. Brooks): Correct — our regional coordinators drop leads in spreadsheets today. Happy to meet Clara tomorrow to inspect pricing and onboarding timelines.",
            'created_at' => $now->copy()->subHours(6),
        ]);

        // Pending Closer Qualification Review #2
        $makeMeeting($showcaseLeads['veridian'], $ben, $clara, [
            'title' => 'Discovery Call: Veridian Solar Grid Inc',
            'agenda' => 'Field sales CRM rollout for 20 solar consultants',
            'scheduled_start_utc' => $now->copy()->addDays(2)->setTime(17, 30),
            'scheduled_end_utc' => $now->copy()->addDays(2)->setTime(18, 15),
            'client_timezone' => 'America/Phoenix',
            'status' => 'confirmed',
            'qualification_status' => Meeting::QUALIFICATION_PENDING_REVIEW,
            'qualification_reviewed_by' => null,
            'qualification_reviewed_at' => null,
            'call_transcript' => "Booker (Ben): Marcus, we can automate your calling board and ClickUp installation tasks.\nClient (Marcus): Sounds promising — let's review enterprise seat tiers on Wednesday.",
            'created_at' => $now->copy()->subHours(9),
        ]);

        // URGENT Disqualification Pending Admin Approval (shows on Admin's URGENT Banner + Booker Qualification Tracker!)
        $makeMeeting($showcaseLeads['kestrel'], $ben, $clara, [
            'title' => 'Discovery Call: Kestrel Retail Ventures',
            'agenda' => 'Inbound lead follow-up discussion',
            'scheduled_start_utc' => $now->copy()->addDays(2)->setTime(19, 0),
            'scheduled_end_utc' => $now->copy()->addDays(2)->setTime(19, 45),
            'client_timezone' => 'America/New_York',
            'status' => 'confirmed',
            'qualification_status' => Meeting::QUALIFICATION_DISQUALIFICATION_PENDING,
            'qualification_reviewed_by' => null,
            'qualification_reviewed_at' => null,
            'disqualification_reason' => 'Prospect thought this call was for a free promotional Shopify landing page build rather than our B2B Sales CRM platform; monthly software budget is under $300.',
            'disqualification_requested_by' => $clara->id,
            'disqualification_requested_at' => $now->copy()->subHours(2),
            'call_transcript' => "Booker (Ben): We can help grow your online store leads.\nClient (Derek): Great, as long as there's a free website redesign trial first.",
            'created_at' => $now->copy()->subDays(2),
        ]);

        // Already Disqualified Meeting (gives Booker real count across all 4 qualification states!)
        $makeMeeting($showcaseLeads['pixelcraft'], $ben, $clara, [
            'title' => 'Discovery Call: PixelCraft Print Shop',
            'agenda' => 'Local print shop outreach',
            'scheduled_start_utc' => $now->copy()->subDays(2)->setTime(18, 0),
            'scheduled_end_utc' => $now->copy()->subDays(2)->setTime(18, 45),
            'client_timezone' => 'America/Denver',
            'status' => 'cancelled',
            'qualification_status' => Meeting::QUALIFICATION_DISQUALIFIED,
            'disqualification_reason' => 'Single-person print shop outside B2B sales team ICP.',
            'disqualification_requested_by' => $clara->id,
            'disqualification_requested_at' => $now->copy()->subDays(3),
            'qualification_admin_decision' => 'approved',
            'qualification_admin_notes' => 'Confirmed outside ICP; removed from Booker qualified count.',
            'qualification_admin_by' => $admin->id,
            'qualification_admin_at' => $now->copy()->subDays(3)->addHours(1),
            'created_at' => $now->copy()->subDays(4),
        ]);

        // Closer Follow-Up Meetings Scheduled (Today / Tomorrow — lights up Closer's Follow-Up Meetings KPI & Upcoming Schedule!)
        $mStrataFu = $makeMeeting($showcaseLeads['strata'], $reps['usman'], $clara, [
            'title' => 'Negotiation Follow-Up: Strata Construction Group',
            'agenda' => 'Final SLA terms & Q1 implementation kickoff schedule',
            'scheduled_start_utc' => $now->copy()->addHours(5)->setMinute(0)->setSecond(0),
            'scheduled_end_utc' => $now->copy()->addHours(5)->setMinute(45)->setSecond(0),
            'client_timezone' => 'America/Chicago',
            'status' => 'confirmed',
            'is_first_meeting' => false,
            'created_at' => $now->copy()->subDays(1),
        ]);

        $mAtlasDemo = $makeMeeting($showcaseLeads['atlas_med'], $reps['ayesha'], $clara, [
            'title' => 'Technical Demo: Atlas MedSupply Corp',
            'agenda' => 'Deep-dive security & ERP webhook sync with IT Director',
            'scheduled_start_utc' => $now->copy()->addDay()->setTime(18, 30),
            'scheduled_end_utc' => $now->copy()->addDay()->setTime(19, 15),
            'client_timezone' => 'America/Chicago',
            'status' => 'confirmed',
            'is_first_meeting' => false,
            'created_at' => $now->copy()->subDays(1),
        ]);

        // 3B. Completed Held Meetings & 1 No-Show across recent weeks (fills Admin Attendance Stacked Chart + Booker/Closer monthly KPIs!)
        $completedMeetingsSpec = [
            [$showcaseLeads['meridian'], $ben, $clara, 'First Consultation: Meridian Health Analytics', 5, 'meeting_held', 'deal_won', 'Signed $32,000 annual agreement on call.'],
            [$showcaseLeads['helix'], $ben, $clara, 'First Consultation: Helix Cyber Defense', 3, 'meeting_held', 'proposal_requested', 'Sent $18,500 enterprise cybersecurity CRM proposal.'],
            [$showcaseLeads['strata'], $reps['usman'], $clara, 'First Consultation: Strata Construction Group', 4, 'meeting_held', 'negotiation', 'Moved to contract redline stage.'],
            [$showcaseLeads['hamza_cur'], $reps['usman'], $reps['hamza'], 'First Consultation: SilkRoad B2B Payments', 4, 'meeting_held', 'deal_won', 'Approved 25-seat annual rollout.'],
            [$showcaseLeads['zainab_cur'], $reps['ayesha'], $reps['zainab'], 'First Consultation: Emirates Smart Mobility', 3, 'meeting_held', 'deal_won', 'Enterprise mobility fleet CRM approved.'],
            [$showcaseLeads['daniel_cur'], $reps['liam'], $reps['daniel'], 'First Consultation: Mayfair Wealth Tech Ltd', 6, 'meeting_held', 'deal_won', 'UK advisory pipeline deployed.'],
            [$showcaseLeads['marcus_cur'], $reps['maya'], $reps['marcus'], 'First Consultation: TrueNorth Cloud ERP', 5, 'meeting_held', 'deal_won', 'Canadian ERP partner closed.'],
            [$showcaseLeads['albion'], $reps['liam'], $reps['daniel'], 'First Consultation: Albion Logistics UK', 2, 'meeting_held', 'proposal_requested', 'Submitted $14,200 proposal for Admin review.'],
            [$showcaseLeads['solaris'], $ben, $clara, 'Discovery Attempt: Solaris BioDiagnostics', 10, 'client_no_show', 'client_no_show', 'Client missed Zoom due to lab conflict; reschedule queued.'],
        ];

        $createdCompletedMeetings = [];
        foreach ($completedMeetingsSpec as [$lead, $booker, $closer, $title, $daysAgo, $attStatus, $outcomeKey, $notes]) {
            $start = $now->copy()->subDays($daysAgo)->setTime(15, 0);
            $createdCompletedMeetings[] = $makeMeeting(
                $lead,
                $booker,
                $closer,
                [
                    'title' => $title,
                    'agenda' => 'B2B CRM architecture & revenue workflow alignment',
                    'scheduled_start_utc' => $start,
                    'scheduled_end_utc' => $start->copy()->addMinutes(45),
                    'status' => 'completed',
                    'qualification_status' => Meeting::QUALIFICATION_QUALIFIED,
                    'created_at' => $start->copy()->subDays(2),
                ],
                [
                    'overall_status' => $attStatus,
                    'client_attended' => $attStatus === 'meeting_held',
                    'closer_attended' => true,
                    'sales_head_attended' => false,
                ],
                [
                    'outcome' => $outcomeKey,
                    'outcome_notes' => $notes,
                ]
            );
        }

        // ------------------------------------------------------------------
        // 4. APPROVED DEALS (6-MONTH CURVE + CURRENT MONTH) & PENDING APPROVALS
        // ------------------------------------------------------------------
        $makeApprovedDeal = function (Lead $lead, User $closer, string $title, float $amount, Carbon $approvedAt) use ($admin): DealClosureRequest {
            $deal = DealClosureRequest::firstOrCreate(
                ['lead_id' => $lead->id, 'deal_title' => $title],
                [
                    'closer_id' => $closer->id,
                    'description' => "Verified multi-seat Sales CRM deployment for {$lead->business_name}.",
                    'services_sold' => 'Enterprise Sales CRM, Gamification Suite & Onboarding',
                    'deal_amount' => $amount,
                    'currency' => 'USD',
                    'pricing_breakdown' => [
                        ['item' => 'Onboarding & Data Migration', 'quantity' => 1, 'unit_price' => round($amount * 0.25, 2), 'total' => round($amount * 0.25, 2)],
                        ['item' => 'Annual Enterprise License', 'quantity' => 1, 'unit_price' => round($amount * 0.75, 2), 'total' => round($amount * 0.75, 2)],
                    ],
                    'payment_terms' => '50% Upfront, 50% Go-Live',
                    'expected_start_date' => $approvedAt->copy()->addDays(7)->toDateString(),
                    'project_timeline' => '4 Weeks',
                    'status' => 'admin_approved',
                    'admin_reviewed_by' => $admin->id,
                    'admin_review_notes' => 'Signed MSA & initial wire verified.',
                    'admin_reviewed_at' => $approvedAt,
                    'current_version' => 1,
                ]
            );

            if ($deal->wasRecentlyCreated) {
                $deal->timestamps = false;
                $deal->created_at = $approvedAt->copy()->subDay();
                $deal->updated_at = $approvedAt;
                $deal->saveQuietly();
                $deal->timestamps = true;
            }

            DealClosureVersion::firstOrCreate(
                ['deal_closure_request_id' => $deal->id, 'version_number' => 1],
                [
                    'submitted_by' => $closer->id,
                    'deal_amount' => $amount,
                    'currency' => 'USD',
                    'pricing_breakdown' => $deal->pricing_breakdown,
                    'services_sold' => $deal->services_sold,
                    'payment_terms' => $deal->payment_terms,
                    'status_at_version' => 'admin_approved',
                ]
            );

            AlreadyClient::firstOrCreate(
                ['lead_id' => $lead->id],
                [
                    'deal_closure_request_id' => $deal->id,
                    'business_name' => $lead->business_name,
                    'client_name' => $lead->client_name,
                    'phone' => $lead->phone,
                    'phone_normalized' => $lead->phone_normalized,
                    'email' => $lead->email,
                    'website' => $lead->website,
                    'website_domain' => $lead->website_domain,
                    'approved_deal_amount' => $amount,
                    'currency' => 'USD',
                    'approved_by' => $admin->id,
                    'approved_at' => $approvedAt,
                    'notes' => 'Verified approved client contract.',
                ]
            );

            return $deal;
        };

        $approvedDeals = [
            $makeApprovedDeal($showcaseLeads['meridian'], $clara, 'Meridian Health Enterprise CRM', 32000, $now->copy()->subDays(2)),
            $makeApprovedDeal($showcaseLeads['clara_m1'], $clara, 'Apex Robotics Annual Suite', 24000, $now->copy()->subDays(35)),
            $makeApprovedDeal($showcaseLeads['clara_m2'], $clara, 'Beacon Freight Global Rollout', 31500, $now->copy()->subDays(68)),
            $makeApprovedDeal($showcaseLeads['clara_m3'], $clara, 'Crestline Energy Sales Hub', 19500, $now->copy()->subDays(102)),
            $makeApprovedDeal($showcaseLeads['hamza_cur'], $reps['hamza'], 'SilkRoad B2B Payments CRM', 26000, $now->copy()->subDays(3)),
            $makeApprovedDeal($showcaseLeads['zainab_cur'], $reps['zainab'], 'Emirates Smart Mobility Suite', 34000, $now->copy()->subDays(2)),
            $makeApprovedDeal($showcaseLeads['daniel_cur'], $reps['daniel'], 'Mayfair Wealth Tech Advisory CRM', 21500, $now->copy()->subDays(5)),
            $makeApprovedDeal($showcaseLeads['marcus_cur'], $reps['marcus'], 'TrueNorth Cloud ERP Sales Desk', 18000, $now->copy()->subDays(4)),
        ];

        // 2 Pending Admin Approval Deal Closures
        foreach ([
            [$showcaseLeads['helix'], $clara, 'Helix Cyber Defense 30-Seat License', 18500],
            [$showcaseLeads['albion'], $reps['daniel'], 'Albion Logistics UK Pipeline Suite', 14200],
        ] as [$lead, $closer, $title, $amount]) {
            $pendingDeal = DealClosureRequest::firstOrCreate(
                ['lead_id' => $lead->id, 'deal_title' => $title],
                [
                    'closer_id' => $closer->id,
                    'description' => "Ready-to-sign enterprise agreement submitted by {$closer->name}.",
                    'services_sold' => 'Enterprise CRM + ClickUp Workflow Sync',
                    'deal_amount' => $amount,
                    'currency' => 'USD',
                    'pricing_breakdown' => [
                        ['item' => 'Enterprise Annual Plan', 'quantity' => 1, 'unit_price' => $amount, 'total' => $amount],
                    ],
                    'payment_terms' => 'Net 15 upon signature',
                    'expected_start_date' => $now->copy()->addDays(10)->toDateString(),
                    'project_timeline' => '4 Weeks',
                    'status' => 'pending_admin',
                    'current_version' => 1,
                ]
            );
            DealClosureVersion::firstOrCreate(
                ['deal_closure_request_id' => $pendingDeal->id, 'version_number' => 1],
                [
                    'submitted_by' => $closer->id,
                    'deal_amount' => $amount,
                    'currency' => 'USD',
                    'pricing_breakdown' => $pendingDeal->pricing_breakdown,
                    'services_sold' => $pendingDeal->services_sold,
                    'payment_terms' => $pendingDeal->payment_terms,
                    'status_at_version' => 'pending_admin',
                ]
            );
        }

        // ------------------------------------------------------------------
        // 5. FOLLOW-UP TASKS (PENDING DUE + COMPLETED TODAY/THIS WEEK)
        // ------------------------------------------------------------------
        $followUpsData = [
            // Pending tasks for Clara Davis (shows live on Closer Dashboard!)
            [$showcaseLeads['strata'], $clara, $clara, 'negotiation', 'Send revised enterprise SLA redlines', $now->copy()->addHours(6), 'pending', null],
            [$showcaseLeads['helix'], $clara, $clara, 'proposal', 'Confirm procurement PO number with Helix CFO', $now->copy()->addDay(), 'pending', null],
            [$showcaseLeads['atlas_med'], $clara, $clara, 'demo', 'Prepare ERP webhook sandbox for IT Director demo', $now->copy()->addDays(2), 'pending', null],
            // Pending tasks for Ben Taylor
            [$showcaseLeads['cobalt'], $ben, $ben, 'call', 'Callback Priya Nair (Cobalt FinTech) re: CTO intro', $now->copy()->addDay(), 'pending', null],
            [$showcaseLeads['harbor'], $ben, $ben, 'follow_up', 'Follow up on pricing sheet sent to HarborView Medical', $now->copy()->addHours(18), 'pending', null],
            // Completed follow-ups TODAY & THIS WEEK for Clara (lights up Daily Follow-Up Discipline 2/3 & Completed Follow-Ups KPI!)
            [$showcaseLeads['meridian'], $clara, $clara, 'follow_up', 'Finalize Meridian onboarding handoff checklist', $now->copy()->subHours(4), 'completed', $now->copy()->subHours(2)],
            [$showcaseLeads['strata'], $clara, $clara, 'proposal', 'Review security questionnaire with Strata legal', $now->copy()->subHours(6), 'completed', $now->copy()->subHours(3)],
            [$showcaseLeads['helix'], $clara, $clara, 'call', 'Recap discovery requirements with Helix VP Sales', $now->copy()->subDays(2), 'completed', $now->copy()->subDays(2)],
            [$showcaseLeads['atlas_med'], $clara, $clara, 'follow_up', 'Send pre-demo agenda to Atlas MedSupply', $now->copy()->subDays(3), 'completed', $now->copy()->subDays(3)],
            // Completed callbacks for Ben
            [$showcaseLeads['aurora'], $ben, $ben, 'call', 'Confirm executive attendees for Aurora Cloud demo', $now->copy()->subHours(5), 'completed', $now->copy()->subHours(4)],
            [$showcaseLeads['cobalt'], $ben, $ben, 'follow_up', 'Send Sales CRM overview deck to Priya Nair', $now->copy()->subDays(1), 'completed', $now->copy()->subDays(1)],
        ];

        $completedFollowUps = [];
        foreach ($followUpsData as [$lead, $assignee, $creator, $type, $title, $due, $status, $completedAt]) {
            $fu = FollowUp::firstOrCreate(
                ['lead_id' => $lead->id, 'assigned_to' => $assignee->id, 'title' => $title],
                [
                    'created_by' => $creator->id,
                    'task_type' => $type,
                    'description' => "Scheduled CRM workflow task for {$lead->business_name}.",
                    'due_date' => $due,
                    'status' => $status,
                    'completed_at' => $completedAt,
                    'outcome_notes' => $status === 'completed' ? 'Completed on schedule and logged in CRM.' : null,
                ]
            );
            if ($status === 'completed') {
                $completedFollowUps[] = [$fu, $assignee, $completedAt];
            }
        }

        // ------------------------------------------------------------------
        // 6. MULTI-DAY WORKING STREAK + ACTIVITY CALENDAR + DAILY/WEEKLY MISSIONS
        // ------------------------------------------------------------------
        /** @var GamificationService $gam */
        $gam = app(GamificationService::class);

        $benLeadsPool = [
            $showcaseLeads['aurora'],
            $showcaseLeads['summit'],
            $showcaseLeads['veridian'],
            $showcaseLeads['cobalt'],
            $showcaseLeads['harbor'],
            $showcaseLeads['redwood'],
            $showcaseLeads['ironbridge'],
            $showcaseLeads['vanguard'],
        ];

        // Seed 6 consecutive working days of realistic calling & response activity for Ben Taylor!
        // Today ($workingDays[0]): 7 calls -> Daily Call Momentum = 7/10 (70%!)
        $benDayCallCounts = [7, 5, 6, 4, 5, 3];
        foreach ($benDayCallCounts as $dayIdx => $callCount) {
            if (!isset($workingDays[$dayIdx])) {
                continue;
            }
            $dayBase = $workingDays[$dayIdx]->copy()->setTime(14, 0);
            for ($c = 1; $c <= $callCount; $c++) {
                $lead = $benLeadsPool[($dayIdx + $c) % count($benLeadsPool)];
                $at = $dayBase->copy()->addMinutes($c * 22);
                $note = "Demo Call #{$dayIdx}-{$c}: Discussed Q1 outbound pipeline bottlenecks with {$lead->client_name}.";

                $act = ContactActivity::firstOrCreate(
                    ['lead_id' => $lead->id, 'user_id' => $ben->id, 'notes' => $note],
                    [
                        'activity_type' => 'call',
                        'outcome' => $c % 2 === 0 ? 'Interested' : 'Connected',
                        'contact_date' => $at,
                    ]
                );
                if ($act->wasRecentlyCreated) {
                    $act->timestamps = false;
                    $act->created_at = $at;
                    $act->updated_at = $at;
                    $act->saveQuietly();
                    $act->timestamps = true;
                }

                $gam->recordEvent(
                    $ben,
                    'logged_call',
                    "demo_v2_call_ben_{$dayIdx}_{$c}",
                    "Logged discovery call with {$lead->business_name}",
                    ['subject_type' => ContactActivity::class, 'subject_id' => $act->id, 'lead_id' => $lead->id],
                    $at,
                    false
                );
            }

            // Capture an interested client response on the most recent 4 working days
            if ($dayIdx < 4) {
                $respLead = $benLeadsPool[$dayIdx % count($benLeadsPool)];
                $respAt = $dayBase->copy()->addHours(3);
                $gam->recordEvent(
                    $ben,
                    'client_response',
                    "demo_v2_resp_ben_{$dayIdx}",
                    "Captured interested prospect response from {$respLead->business_name}",
                    ['lead_id' => $respLead->id],
                    $respAt,
                    false
                );
            }
        }

        // Record Ben's qualified bookings & imports in GamificationEvents (for Activity Calendar & Weekly/Monthly Missions!)
        foreach ([$showcaseLeads['aurora'], $showcaseLeads['meridian'], $showcaseLeads['helix']] as $idx => $bLead) {
            $bAt = $workingDays[min($idx, count($workingDays) - 1)]->copy()->setTime(16, 30);
            $gam->recordEvent(
                $ben,
                'meeting_booked',
                "demo_v2_booked_ben_{$idx}",
                "Booked discovery meeting for {$bLead->business_name}",
                ['lead_id' => $bLead->id],
                $bAt,
                false
            );
            $gam->recordEvent(
                $ben,
                'meeting_qualified',
                "demo_v2_qual_ben_{$idx}",
                "Booking confirmed Qualified: {$bLead->business_name}",
                ['lead_id' => $bLead->id],
                $bAt->copy()->addMinutes(25),
                false
            );
        }

        // Seed 5 consecutive working days of Closer activity for Clara Davis!
        $claraLeadsPool = [$showcaseLeads['meridian'], $showcaseLeads['helix'], $showcaseLeads['strata'], $showcaseLeads['atlas_med']];
        foreach ([0, 1, 2, 3, 4] as $dayIdx) {
            if (!isset($workingDays[$dayIdx])) {
                continue;
            }
            $at = $workingDays[$dayIdx]->copy()->setTime(17, 15);
            $lead = $claraLeadsPool[$dayIdx % count($claraLeadsPool)];

            $cNote = "Demo Closer Call #{$dayIdx}: Reviewed commercial terms and implementation timeline with {$lead->client_name}.";
            $cAct = ContactActivity::firstOrCreate(
                ['lead_id' => $lead->id, 'user_id' => $clara->id, 'notes' => $cNote],
                [
                    'activity_type' => 'call',
                    'outcome' => 'Progressing',
                    'contact_date' => $at,
                ]
            );
            if ($cAct->wasRecentlyCreated) {
                $cAct->timestamps = false;
                $cAct->created_at = $at;
                $cAct->updated_at = $at;
                $cAct->saveQuietly();
                $cAct->timestamps = true;
            }

            $gam->recordEvent(
                $clara,
                'logged_call',
                "demo_v2_call_clara_{$dayIdx}",
                "Closer consultation call with {$lead->business_name}",
                ['subject_type' => ContactActivity::class, 'subject_id' => $cAct->id, 'lead_id' => $lead->id],
                $at,
                false
            );
        }

        // Record Clara's completed follow-ups, meetings held, follow-up meetings & approved deal wins!
        foreach ($completedFollowUps as $idx => [$fu, $assignee, $completedAt]) {
            $gam->recordEvent(
                $assignee,
                'followup_completed',
                "demo_v2_fu_{$assignee->id}_{$idx}",
                "Completed task: {$fu->title}",
                ['subject_type' => FollowUp::class, 'subject_id' => $fu->id, 'lead_id' => $fu->lead_id],
                $completedAt,
                false
            );
        }

        foreach ([$mStrataFu, $mAtlasDemo] as $idx => $fm) {
            $gam->recordEvent(
                $clara,
                'followup_meeting_booked',
                "demo_v2_fumeeting_clara_{$idx}",
                "Scheduled follow-up meeting: {$fm->title}",
                ['subject_type' => Meeting::class, 'subject_id' => $fm->id, 'lead_id' => $fm->lead_id],
                $fm->created_at ?? $now->copy()->subDay(),
                false
            );
        }

        foreach ($createdCompletedMeetings as $idx => $cm) {
            if ($cm->attendance?->overall_status === 'meeting_held' && $cm->closer) {
                $gam->recordEvent(
                    $cm->closer,
                    'meeting_held',
                    "demo_v2_held_{$cm->id}",
                    "Held consultation: {$cm->title}",
                    ['subject_type' => Meeting::class, 'subject_id' => $cm->id, 'lead_id' => $cm->lead_id],
                    $cm->scheduled_end_utc ?? $now->copy()->subDays(2),
                    false
                );
            }
        }

        foreach ($approvedDeals as $deal) {
            if ($deal->closer) {
                $gam->recordEvent(
                    $deal->closer,
                    'deal_won',
                    "demo_v2_deal_won_{$deal->id}",
                    "Admin-approved deal won: {$deal->deal_title} ($" . number_format((float) $deal->deal_amount, 0) . ")",
                    ['subject_type' => DealClosureRequest::class, 'subject_id' => $deal->id, 'lead_id' => $deal->lead_id],
                    $deal->admin_reviewed_at ?? $now->copy()->subDays(2),
                    false
                );
            }
        }

        // Seed quick realistic events for other Bookers (Usman, Ayesha, Liam, Maya) so Leaderboard & Team Performance table look active!
        foreach ([
            [$reps['usman'], $showcaseLeads['strata'], 4],
            [$reps['ayesha'], $showcaseLeads['atlas_med'], 5],
            [$reps['liam'], $showcaseLeads['albion'], 3],
            [$reps['maya'], $showcaseLeads['marcus_cur'], 3],
        ] as [$rep, $lead, $calls]) {
            for ($i = 1; $i <= $calls; $i++) {
                $at = $workingDays[min($i - 1, count($workingDays) - 1)]->copy()->setTime(13, 15 + ($i * 10));
                $note = "Demo Team Outreach #{$rep->id}-{$i}: Qualified decision-maker at {$lead->business_name}.";
                $act = ContactActivity::firstOrCreate(
                    ['lead_id' => $lead->id, 'user_id' => $rep->id, 'notes' => $note],
                    ['activity_type' => 'call', 'outcome' => 'Connected', 'contact_date' => $at]
                );
                if ($act->wasRecentlyCreated) {
                    $act->timestamps = false;
                    $act->created_at = $at;
                    $act->updated_at = $at;
                    $act->saveQuietly();
                    $act->timestamps = true;
                }
                $gam->recordEvent(
                    $rep,
                    'logged_call',
                    "demo_v2_team_call_{$rep->id}_{$i}",
                    "Logged outreach call with {$lead->business_name}",
                    ['subject_type' => ContactActivity::class, 'subject_id' => $act->id, 'lead_id' => $lead->id],
                    $at,
                    false
                );
            }
            $gam->recordEvent(
                $rep,
                'meeting_qualified',
                "demo_v2_team_qual_{$rep->id}",
                "Qualified meeting booked for {$lead->business_name}",
                ['lead_id' => $lead->id],
                $workingDays[0]->copy()->setTime(15, 0),
                false
            );
        }

        // ------------------------------------------------------------------
        // 7. CURRENT-MONTH ACTIVE TARGETS (Archive expired demo targets cleanly)
        // ------------------------------------------------------------------
        $mStart = $now->copy()->startOfMonth()->toDateString();
        $mEnd = $now->copy()->endOfMonth()->toDateString();

        // Transition any previous-month active targets to 'completed' so Active Sales Targets show this month cleanly
        Target::where('status', 'active')
            ->whereDate('period_end', '<', $mStart)
            ->update(['status' => 'completed']);

        $currentMonthTargets = [
            ['Monthly Qualified Bookings (Ben)', 'individual', $ben->id, null, 'meetings_booked', 10, 'count'],
            ['Monthly Follow-Up Completions (Ben)', 'individual', $ben->id, null, 'followup_completion', 8, 'count'],
            ['Monthly Approved Revenue (Clara)', 'individual', $clara->id, null, 'approved_deal_value', 45000, 'currency'],
            ['Monthly Deals Won (Clara)', 'individual', $clara->id, null, 'deals_won', 3, 'count'],
            ['Monthly Follow-Up Meetings (Clara)', 'individual', $clara->id, null, 'followup_meetings', 5, 'count'],
            ['Monthly Discovery Bookings (Usman)', 'individual', $reps['usman']->id, null, 'meetings_booked', 8, 'count'],
            ['Monthly Approved Revenue (Zainab)', 'individual', $reps['zainab']->id, null, 'approved_deal_value', 30000, 'currency'],
            ['Company Monthly Bookings Goal', 'team', null, null, 'meetings_booked', 16, 'count'],
            ['Company Monthly Approved Revenue', 'team', null, null, 'approved_deal_value', 120000, 'currency'],
        ];

        foreach ($currentMonthTargets as [$title, $scope, $uid, $roleName, $metric, $val, $unit]) {
            Target::firstOrCreate(
                ['title' => $title, 'period_start' => $mStart],
                [
                    'scope_type' => $scope,
                    'user_id' => $uid,
                    'role_name' => $roleName,
                    'metric' => $metric,
                    'period_type' => 'monthly',
                    'period_end' => $mEnd,
                    'target_value' => $val,
                    'unit' => $unit,
                    'status' => 'active',
                    'created_by' => $admin->id,
                    'notes' => 'Active monthly performance quota tracked automatically from verified CRM activity.',
                ]
            );
        }

        // ------------------------------------------------------------------
        // 8. LIVE AUDIT LOG TRAIL FOR ADMIN / BOOKERS / CLOSERS
        // ------------------------------------------------------------------
        $auditEntries = [
            [$ben, 'meeting_booked', Meeting::class, $mAurora->id, ['business_name' => 'Aurora Cloud Logistics', 'closer' => $clara->name], $now->copy()->subMinutes(28)],
            [$clara, 'deal_closure_submitted', DealClosureRequest::class, null, ['business_name' => 'Helix Cyber Defense', 'amount' => 18500], $now->copy()->subMinutes(55)],
            [$clara, 'meeting_disqualification_requested', Meeting::class, null, ['business_name' => 'Kestrel Retail Ventures', 'booked_by' => $ben->name], $now->copy()->subHours(2)],
            [$admin, 'deal_closure_approved', DealClosureRequest::class, $approvedDeals[0]->id, ['business_name' => 'Meridian Health Analytics', 'amount' => 32000], $now->copy()->subHours(4)],
            [$reps['usman'], 'calling_board_moved', Lead::class, $showcaseLeads['strata']->id, ['previous_calling_status' => 'Interested', 'new_calling_status' => 'Book Meeting'], $now->copy()->subHours(5)],
            [$reps['zainab'], 'meeting_outcome_recorded', Meeting::class, null, ['business_name' => 'Emirates Smart Mobility', 'status' => 'deal_won'], $now->copy()->subHours(7)],
        ];

        foreach ($auditEntries as [$actor, $action, $entityType, $entityId, $newVals, $at]) {
            $exists = AuditLog::where('user_id', $actor->id)
                ->where('action', $action)
                ->where('created_at', '>=', $now->copy()->subDays(2))
                ->exists();
            if (!$exists) {
                $log = AuditLog::create([
                    'user_id' => $actor->id,
                    'action' => $action,
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                    'new_values' => $newVals,
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'Sales CRM Seeder',
                ]);
                $log->timestamps = false;
                $log->created_at = $at;
                $log->updated_at = $at;
                $log->saveQuietly();
                $log->timestamps = true;
            }
        }

        // ------------------------------------------------------------------
        // 9. EVALUATE LEVELS, MISSIONS, ACHIEVEMENTS & LEADERBOARD SNAPSHOTS
        // ------------------------------------------------------------------
        foreach ($reps as $rep) {
            $gam->evaluateUserProgress($rep, $now);
        }

        app(AchievementService::class)->evaluateAllUsers();
        app(LeaderboardService::class)->captureSnapshots('weekly', $now);
        app(LeaderboardService::class)->captureSnapshots('monthly', $now);

        // Mark seeded historical unlocks as already celebrated so users aren't greeted with stacked modal popups
        UserLevelUnlock::where('celebration_seen', false)->update(['celebration_seen' => true]);
        UserMissionCompletion::where('celebration_seen', false)->update(['celebration_seen' => true]);
        UserAchievement::where('celebration_seen', false)->update(['celebration_seen' => true]);

        $this->command?->info('RealisticVisualDemoSeeder completed: enriched leads, streaks, activity heatmap, qualification queue, meetings, deals, targets, and leaderboard.');
    }
}
