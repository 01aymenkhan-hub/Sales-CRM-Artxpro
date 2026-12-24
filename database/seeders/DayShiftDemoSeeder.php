<?php

namespace Database\Seeders;

use App\Models\AdLeadSource;
use App\Models\AlreadyClient;
use App\Models\AuditLog;
use App\Models\CallingBoardColumn;
use App\Models\ClientProject;
use App\Models\ContactActivity;
use App\Models\CrmNotification;
use App\Models\DailySalesReport;
use App\Models\DealClosureRequest;
use App\Models\DealClosureVersion;
use App\Models\DncRecord;
use App\Models\Document;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\MeetingInvitee;
use App\Models\MeetingOutcome;
use App\Models\ProjectMilestone;
use App\Models\ProjectUpdate;
use App\Models\ReschedulingRequest;
use App\Models\Service;
use App\Models\Target;
use App\Models\TeamAnnouncement;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppLabel;
use App\Models\WhatsAppMessage;
use App\Services\AchievementService;
use App\Services\LeaderboardService;
use App\Services\NormalizationService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Standalone, easily removable Day-Shift Demo Showcase Seeder for SalesCRM ArtxPro.
 *
 * Load demo data:   php artisan db:seed --class=DayShiftDemoSeeder
 * Remove demo data: php artisan migrate:fresh --seed
 */
class DayShiftDemoSeeder extends Seeder
{
    public function run(): void
    {
        $head = User::where('email', 'head@artxpro.com')->first();
        $hamza = User::where('email', 'sales@artxpro.com')->first();
        $ayesha = User::where('email', 'ayesha@artxpro.com')->first();

        if (!$head || !$hamza || !$ayesha) {
            $this->call(DatabaseSeeder::class);
            $head = User::where('email', 'head@artxpro.com')->firstOrFail();
            $hamza = User::where('email', 'sales@artxpro.com')->firstOrFail();
            $ayesha = User::where('email', 'ayesha@artxpro.com')->firstOrFail();
        }

        // Prevent duplicate seeding if already loaded
        if (Lead::where('business_name', 'Crescent Apparel Pvt Ltd')->exists()) {
            $this->command?->info('Demo data is already present. Run `php artisan migrate:fresh --seed` first to reset cleanly.');
            return;
        }

        $services = Service::all()->keyBy('name');
        $svcWeb = $services->get('Website Development') ?? Service::first();
        $svcEcom = $services->get('E-Commerce Store') ?? $svcWeb;
        $svcSeo = $services->get('SEO (Search Engine Optimization)') ?? $svcWeb;
        $svcSmm = $services->get('Social Media Marketing') ?? $svcWeb;
        $svcAds = $services->get('Performance Ads (Meta / Google)') ?? $svcWeb;
        $svcBrand = $services->get('UI/UX & Branding') ?? $svcWeb;

        $colNew = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_NEW_LEADS);
        $colInt = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_INTERESTED);
        $colProp = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_SEND_PROPOSAL);
        $colBook = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_BOOK_MEETING);
        $colNotInt = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_NOT_INTERESTED);

        // =========================================================================
        // 1. UNASSIGNED PAID ADS LEAD DISTRIBUTION POOL (5 Leads across 4 sources)
        // =========================================================================
        $poolLeadsData = [
            ['Skyline Solar Energy', '+92 300 4128901', 'Kamran Siddiqui', 'Managing Director', '1986-03-14', 'kamran@skylinesolar.pk', 'Facebook Ads', 'Karachi', 'DHA Phase 6', 'Solar & Renewable', 'Q4 Corporate Web Ads', $svcWeb],
            ['Aura Skin & Aesthetics', '+92 321 8845120', 'Dr. Mahnoor Tariq', 'Clinic Founder', '1991-08-22', 'mahnoor@auraclinic.pk', 'Instagram Ads', 'Lahore', 'Gulberg III', 'Healthcare / Clinic', 'IG Aesthetics Lead Form', $svcSmm],
            ['PakSteel Logistics', '+92 333 5519082', 'Tariq Mahmood', 'Operations Head', '1983-11-05', 'tariq@paksteellogistics.pk', 'Google Ads', 'Karachi', 'SITE Industrial Area', 'Logistics & Freight', 'Google Search ERP & SEO', $svcSeo],
            ['Royal Saffron Catering', '+92 345 7721349', 'Zeeshan Qureshi', 'Owner', '1989-06-19', 'zeeshan@royalsaffron.pk', 'Facebook Ads', 'Islamabad', 'F-7 Markaz', 'Food & Hospitality', 'FB Social Media Package', $svcSmm],
            ['NovaTech Electronics', '+92 312 6604421', 'Farhan Sheikh', 'Head of E-Commerce', '1993-01-30', 'farhan@novatech.pk', 'Website', 'Lahore', 'Johar Town', 'Consumer Electronics', 'Website Quote Form', $svcEcom],
        ];

        foreach ($poolLeadsData as $idx => [$biz, $phone, $name, $desig, $dob, $email, $source, $city, $area, $ind, $camp, $svc]) {
            Lead::create([
                'business_name' => $biz,
                'phone' => $phone,
                'phone_normalized' => NormalizationService::normalizePhone($phone),
                'client_name' => $name,
                'designation' => $desig,
                'birthday' => $dob,
                'email' => $email,
                'country' => 'Pakistan',
                'city' => $city,
                'location' => $area,
                'industry' => $ind,
                'lead_source' => $source,
                'source_of_lead' => $source,
                'source_of_person' => 'Marketing / Ads',
                'service_id' => $svc?->id,
                'campaign_name' => $camp,
                'client_type' => Lead::CLIENT_TYPE_NEW,
                'lead_pool_status' => 'unassigned',
                'status' => 'new',
                'notes' => "Incoming {$source} inquiry via '{$camp}'. Ready for Sales Head equal split or specific assignment.",
                'created_at' => now()->subHours(2 + $idx),
            ]);
        }

        // Update AdLeadSource ingested counters
        AdLeadSource::where('provider', 'meta_ads')->update(['leads_received_count' => 3, 'last_received_at' => now()->subHours(2)]);
        AdLeadSource::where('provider', 'google_ads')->update(['leads_received_count' => 1, 'last_received_at' => now()->subHours(3)]);
        AdLeadSource::where('provider', 'generic_webhook')->update(['leads_received_count' => 1, 'last_received_at' => now()->subHours(5)]);

        // =========================================================================
        // 2. ACTIVE ASSIGNED LEADS (Hamza & Ayesha) — Calling Board, Pipeline & Meetings
        // =========================================================================
        $leadCrescent = $this->createAssignedLead($hamza, [
            'business_name' => 'Crescent Apparel Pvt Ltd',
            'phone' => '+92 300 2219480',
            'client_name' => 'Bilal Raza',
            'designation' => 'Director E-Commerce',
            'birthday' => '1988-05-11',
            'email' => 'bilal@crescentapparel.pk',
            'website' => 'https://crescentapparel.pk',
            'city' => 'Karachi',
            'location' => 'Shahrah-e-Faisal, PECHS',
            'industry' => 'Apparel & Retail',
            'source_of_lead' => 'Google Ads',
            'service_id' => $svcEcom?->id,
            'status' => 'meeting_scheduled',
            'calling_column_id' => $colBook?->id,
            'customer_response' => 'Wants full Shopify store revamp + Meta Ads management. Requested in-person office meeting with tech team.',
            'notes' => 'High-value enterprise retail brand. Budget PKR 450,000+.',
        ]);

        $leadIndus = $this->createAssignedLead($hamza, [
            'business_name' => 'Indus Pharma Diagnostics',
            'phone' => '+92 321 4458920',
            'client_name' => 'Dr. Salman Javed',
            'designation' => 'Chief Operating Officer',
            'birthday' => '1980-10-08',
            'email' => 'salman@indusdiagnostics.pk',
            'website' => 'https://indusdiagnostics.pk',
            'city' => 'Karachi',
            'location' => 'Clifton Block 5',
            'industry' => 'Healthcare & Labs',
            'source_of_lead' => 'Facebook Ads',
            'service_id' => $svcWeb?->id,
            'status' => 'closure_pending',
            'calling_column_id' => $colProp?->id,
            'customer_response' => 'Approved proposal for PKR 320,000 corporate portal + online lab test booking. Bank transfer expected today!',
            'notes' => 'Invoice sent — awaiting payment receipt screenshot from accounts.',
        ]);

        $leadZaytoon = $this->createAssignedLead($hamza, [
            'business_name' => 'Zaytoon Fine Dining',
            'phone' => '+92 333 9012345',
            'client_name' => 'Hina Farooq',
            'designation' => 'Brand Manager',
            'birthday' => '1994-07-24',
            'email' => 'hina@zaytoondining.pk',
            'city' => 'Karachi',
            'location' => 'Zamzama Commercial',
            'industry' => 'Restaurant & Hospitality',
            'source_of_lead' => 'Instagram Ads',
            'service_id' => $svcSmm?->id,
            'status' => 'interested',
            'calling_column_id' => $colInt?->id,
            'customer_response' => 'Interested in monthly Reels + Instagram Ads retainer. Call back tomorrow at 11 AM.',
            'next_follow_up_date' => now()->addDay(),
        ]);

        $leadMetro = $this->createAssignedLead($hamza, [
            'business_name' => 'Metro Auto Parts',
            'phone' => '+92 345 2109876',
            'client_name' => 'Usman Ghani',
            'designation' => 'Owner',
            'birthday' => '1985-02-17',
            'email' => 'usman@metroautoparts.pk',
            'city' => 'Karachi',
            'location' => 'Plaza Square',
            'industry' => 'Automotive',
            'source_of_lead' => 'CSV / Excel Import',
            'service_id' => $svcSeo?->id,
            'status' => 'new',
            'calling_column_id' => $colNew?->id,
            'notes' => 'Imported from Karachi Business Directory spreadsheet.',
        ]);

        $leadApex = $this->createAssignedLead($ayesha, [
            'business_name' => 'Apex Dental & Implant Center',
            'phone' => '+92 300 7781234',
            'client_name' => 'Dr. Amna Khalid',
            'designation' => 'Senior Dentist & Director',
            'birthday' => '1990-09-12',
            'email' => 'amna@apexdental.pk',
            'website' => 'https://apexdental.pk',
            'city' => 'Lahore',
            'location' => 'DHA Phase 5',
            'industry' => 'Dental Clinic',
            'source_of_lead' => 'Facebook Ads',
            'service_id' => $svcAds?->id,
            'status' => 'meeting_scheduled',
            'calling_column_id' => $colBook?->id,
            'customer_response' => 'Looking for Google + Meta lead generation campaign + landing page.',
        ]);

        $leadBeacon = $this->createAssignedLead($ayesha, [
            'business_name' => 'Beacon Real Estate Group',
            'phone' => '+92 322 6678123',
            'client_name' => 'Sarmad Iqbal',
            'designation' => 'VP Sales',
            'birthday' => '1984-12-03',
            'email' => 'sarmad@beaconrealty.pk',
            'city' => 'Islamabad',
            'location' => 'Blue Area',
            'industry' => 'Real Estate',
            'source_of_lead' => 'Google Ads',
            'service_id' => $svcBrand?->id,
            'status' => 'closure_pending',
            'calling_column_id' => $colProp?->id,
            'customer_response' => 'Proposal for PKR 185,000 branding & landing page accepted — awaiting advance payment slip.',
        ]);

        $leadSilver = $this->createAssignedLead($ayesha, [
            'business_name' => 'Silverline Furniture Studio',
            'phone' => '+92 315 8890123',
            'client_name' => 'Raza Abbas',
            'designation' => 'Founder',
            'email' => 'raza@silverlinefurniture.pk',
            'city' => 'Lahore',
            'location' => 'MM Alam Road',
            'industry' => 'Interior & Furniture',
            'source_of_lead' => 'Referral',
            'service_id' => $svcWeb?->id,
            'status' => 'proposal_sent',
            'calling_column_id' => $colProp?->id,
            'customer_response' => 'Sent catalog website quotation via WhatsApp & Email.',
        ]);

        // Contact Activities & Follow-ups (gives realistic logs for today & Calling Board!)
        foreach ([
            [$leadCrescent, $hamza, 'call', 'Meeting Confirmed', 'Spoke with Bilal Raza — confirmed physical office meeting at PECHS with Mehmood Khan (Sales Head) and Lead Developer.'],
            [$leadIndus, $hamza, 'call', 'Proposal Accepted', 'Dr. Salman confirmed approval of PKR 320,000 web portal proposal; accounts team processing IBFT transfer.'],
            [$leadIndus, $hamza, 'email', 'Invoice Sent', 'Emailed final quotation & bank details PDF to salman@indusdiagnostics.pk.'],
            [$leadZaytoon, $hamza, 'whatsapp', 'Sent Reels Portfolio', 'Shared restaurant social media case studies on WhatsApp; Hina wants callback tomorrow morning.'],
            [$leadApex, $ayesha, 'call', 'Zoom Scheduled', 'Booked online Zoom discovery call with Dr. Amna and Sales Head.'],
            [$leadBeacon, $ayesha, 'email', 'Quotation Sent', 'Sent final Branding + Landing Page quotation for PKR 185,000.'],
        ] as [$l, $u, $type, $outcome, $note]) {
            ContactActivity::create([
                'lead_id' => $l->id,
                'user_id' => $u->id,
                'activity_type' => $type,
                'outcome' => $outcome,
                'notes' => $note,
                'contact_date' => now()->subHours(rand(1, 5)),
            ]);
        }

        FollowUp::create([
            'lead_id' => $leadZaytoon->id,
            'assigned_to' => $hamza->id,
            'created_by' => $hamza->id,
            'task_type' => 'call',
            'title' => 'Follow-up call with Hina (Zaytoon Fine Dining)',
            'description' => 'Finalize monthly Instagram Reels + Meta Ads retainer pricing.',
            'due_date' => now()->addHours(4),
            'status' => 'pending',
        ]);

        FollowUp::create([
            'lead_id' => $leadIndus->id,
            'assigned_to' => $hamza->id,
            'created_by' => $hamza->id,
            'task_type' => 'proposal',
            'title' => 'Collect IBFT Payment Receipt from Indus Pharma',
            'description' => 'Upload payment receipt on Deal page to officially close Deal Won & trigger project creation.',
            'due_date' => now()->addHours(2),
            'status' => 'pending',
        ]);

        FollowUp::create([
            'lead_id' => $leadSilver->id,
            'assigned_to' => $ayesha->id,
            'created_by' => $ayesha->id,
            'task_type' => 'follow_up',
            'title' => 'Review proposal feedback with Silverline Furniture',
            'description' => 'Confirm timeline and advance deposit terms.',
            'due_date' => now()->addDay(),
            'status' => 'pending',
        ]);

        // Global DNC Registry Demo Entries
        DncRecord::create([
            'business_name' => 'Old Guard Trading Co',
            'phone' => '+92 300 9990011',
            'phone_normalized' => NormalizationService::normalizePhone('+92 300 9990011'),
            'email' => 'info@oldguard.pk',
            'reason' => 'Client requested permanent removal from all sales outreach lists.',
            'added_by' => $head->id,
            'added_at' => now()->subDays(12),
            'is_active' => true,
        ]);

        DncRecord::create([
            'business_name' => 'QuickSpam Agency',
            'phone' => '+92 321 9990022',
            'phone_normalized' => NormalizationService::normalizePhone('+92 321 9990022'),
            'reason' => 'Competitor agency — Do Not Contact.',
            'added_by' => $hamza->id,
            'added_at' => now()->subDays(5),
            'is_active' => true,
        ]);

        // =========================================================================
        // 3. ONLINE & PHYSICAL MEETINGS (Mandatory Sales Head + External Invitees)
        // =========================================================================
        $physStart = now('Asia/Karachi')->addDay()->setTime(11, 30)->setTimezone('UTC');
        $physMeeting = Meeting::create([
            'lead_id' => $leadCrescent->id,
            'booked_by_id' => $hamza->id,
            'sales_person_id' => $hamza->id,
            'closer_id' => $hamza->id,
            'sales_head_id' => $head->id,
            'meeting_mode' => 'physical',
            'location_address' => 'Progressive Center, Shahrah-e-Faisal, Block 6 PECHS, Karachi',
            'location_details' => '6th Floor, Suite 602 — Boardroom B',
            'location_lat' => 24.8615,
            'location_lng' => 67.0695,
            'location_maps_url' => Meeting::buildGoogleMapsUrl('Progressive Center, Shahrah-e-Faisal, Block 6 PECHS, Karachi', null, 24.8615, 67.0695),
            'title' => 'Physical Discovery Meeting — Crescent Apparel Pvt Ltd',
            'agenda' => "1. Review existing Shopify store bottlenecks\n2. Present custom UX redesign & checkout speed roadmap\n3. Align on Q1 Meta Ads + Retargeting growth plan & budget",
            'notes' => 'Carry tablet with ArtxPro retail portfolio & case studies.',
            'scheduled_start_utc' => $physStart,
            'scheduled_end_utc' => $physStart->copy()->addMinutes(60),
            'duration_minutes' => 60,
            'client_timezone' => 'Asia/Karachi',
            'closer_timezone' => 'Asia/Karachi',
            'status' => 'confirmed',
            'is_first_meeting' => true,
        ]);

        MeetingAttendance::create([
            'meeting_id' => $physMeeting->id,
            'overall_status' => 'pending',
            'recorded_by' => $hamza->id,
        ]);

        MeetingInvitee::create([
            'meeting_id' => $physMeeting->id,
            'email' => 'zain.dev@artxpro.com',
            'name' => 'Zain Ahmed',
            'role_label' => 'Lead Shopify Developer',
            'notified_at' => now()->subHours(2),
        ]);
        MeetingInvitee::create([
            'meeting_id' => $physMeeting->id,
            'email' => 'sadia.marketing@artxpro.com',
            'name' => 'Sadia Noor',
            'role_label' => 'Performance Marketing Lead',
            'notified_at' => now()->subHours(2),
        ]);

        // Upcoming Online Google Meet Call (Ayesha + Sales Head + Paid Ads Specialist)
        $onlineStart = now('Asia/Karachi')->addDays(2)->setTime(15, 0)->setTimezone('UTC');
        $onlineMeeting = Meeting::create([
            'lead_id' => $leadApex->id,
            'booked_by_id' => $ayesha->id,
            'sales_person_id' => $ayesha->id,
            'closer_id' => $ayesha->id,
            'sales_head_id' => $head->id,
            'organizer_user_id' => $ayesha->id,
            'meeting_mode' => 'online',
            'meeting_provider' => Meeting::PROVIDER_GOOGLE_MEET,
            'title' => 'Online Strategy Call — Apex Dental & Implant Center',
            'agenda' => 'Audit current dental clinic patient acquisition funnel and pitch Google Ads + Meta Leads package.',
            'notes' => 'Client prefers concise 45-min presentation.',
            'scheduled_start_utc' => $onlineStart,
            'scheduled_end_utc' => $onlineStart->copy()->addMinutes(45),
            'duration_minutes' => 45,
            'client_timezone' => 'Asia/Karachi',
            'closer_timezone' => 'Asia/Karachi',
            'google_meet_status' => 'pending',
            'recording_status' => 'unsupported_account',
            'transcript_status' => 'unsupported_account',
            'status' => 'confirmed',
            'is_first_meeting' => true,
        ]);

        MeetingAttendance::create([
            'meeting_id' => $onlineMeeting->id,
            'overall_status' => 'pending',
            'recorded_by' => $ayesha->id,
        ]);

        MeetingInvitee::create([
            'meeting_id' => $onlineMeeting->id,
            'email' => 'omar.ads@artxpro.com',
            'name' => 'Omar Farooq',
            'role_label' => 'Paid Ads Specialist',
            'notified_at' => now()->subHour(),
        ]);

        // Pending Rescheduling Request on the online meeting so Rescheduling page shows real data
        ReschedulingRequest::create([
            'meeting_id' => $onlineMeeting->id,
            'requested_by' => $ayesha->id,
            'requested_start_utc' => $onlineStart->copy()->addHours(1),
            'requested_end_utc' => $onlineStart->copy()->addMinutes(105),
            'client_timezone' => 'Asia/Karachi',
            'reason' => 'Dr. Amna has a patient surgery until 3:30 PM PKT — requested moving to 4:00 PM PKT.',
            'status' => 'pending_admin',
        ]);

        // Completed Past Meeting (for analytics)
        $pastStart = now('Asia/Karachi')->subDays(2)->setTime(12, 0)->setTimezone('UTC');
        $pastMeeting = Meeting::create([
            'lead_id' => $leadIndus->id,
            'booked_by_id' => $hamza->id,
            'sales_person_id' => $hamza->id,
            'closer_id' => $hamza->id,
            'sales_head_id' => $head->id,
            'meeting_mode' => 'physical',
            'location_address' => 'Clifton Block 5, Karachi',
            'location_details' => '2nd Floor, Admin Wing',
            'location_maps_url' => Meeting::buildGoogleMapsUrl('Clifton Block 5, Karachi'),
            'title' => 'Proposal Walkthrough — Indus Pharma Diagnostics',
            'agenda' => 'Walkthrough of Patient Portal & Online Booking technical proposal.',
            'scheduled_start_utc' => $pastStart,
            'scheduled_end_utc' => $pastStart->copy()->addMinutes(60),
            'duration_minutes' => 60,
            'client_timezone' => 'Asia/Karachi',
            'closer_timezone' => 'Asia/Karachi',
            'status' => 'completed',
            'is_first_meeting' => true,
        ]);

        MeetingAttendance::create([
            'meeting_id' => $pastMeeting->id,
            'overall_status' => 'meeting_held',
            'closer_attended' => true,
            'sales_head_attended' => true,
            'client_attended' => true,
            'recorded_by' => $hamza->id,
        ]);

        MeetingOutcome::create([
            'meeting_id' => $pastMeeting->id,
            'lead_id' => $leadIndus->id,
            'closer_id' => $hamza->id,
            'outcome' => 'deal_won',
            'outcome_notes' => 'Client loved the architecture and approved PKR 320,000 proposal. Deal submitted awaiting bank transfer receipt.',
            'next_action' => 'Collect IBFT receipt and start UI/UX phase.',
            'recorded_at' => now()->subDays(2),
        ]);

        // =========================================================================
        // 4. DEALS AWAITING PAYMENT RECEIPT (Ready for live "Attach Receipt -> Congrats Popup!" test)
        // =========================================================================
        $awaitingDeal1 = DealClosureRequest::create([
            'lead_id' => $leadIndus->id,
            'sales_person_id' => $hamza->id,
            'closer_id' => $hamza->id,
            'service_id' => $svcWeb?->id,
            'client_type' => 'new_client',
            'deal_title' => 'Indus Pharma Corporate Website & Lab Booking Portal',
            'description' => 'Custom responsive corporate website + online lab test booking portal with SMS alerts.',
            'services_sold' => 'Website Development',
            'delivery_type' => 'project_milestone',
            'deal_amount' => 320000,
            'currency' => 'PKR',
            'payment_terms' => '50% Advance, 50% on UAT Sign-off',
            'expected_start_date' => now()->addDays(2),
            'project_timeline' => '5 Weeks',
            'status' => 'awaiting_payment_receipt',
            'current_version' => 1,
        ]);

        DealClosureVersion::create([
            'deal_closure_request_id' => $awaitingDeal1->id,
            'version_number' => 1,
            'submitted_by' => $hamza->id,
            'deal_amount' => 320000,
            'currency' => 'PKR',
            'services_sold' => 'Website Development',
            'payment_terms' => '50% Advance, 50% on UAT Sign-off',
            'status_at_version' => 'awaiting_payment_receipt',
        ]);

        $awaitingDeal2 = DealClosureRequest::create([
            'lead_id' => $leadBeacon->id,
            'sales_person_id' => $ayesha->id,
            'closer_id' => $ayesha->id,
            'service_id' => $svcBrand?->id,
            'client_type' => 'new_client',
            'deal_title' => 'Beacon Real Estate Brand Identity & Lead Landing Page',
            'description' => 'Complete visual brand guide + high-converting project launch landing page.',
            'services_sold' => 'UI/UX & Branding',
            'delivery_type' => 'project_milestone',
            'deal_amount' => 185000,
            'currency' => 'PKR',
            'payment_terms' => '60% Advance, 40% Delivery',
            'expected_start_date' => now()->addDays(3),
            'project_timeline' => '3 Weeks',
            'status' => 'awaiting_payment_receipt',
            'current_version' => 1,
        ]);

        DealClosureVersion::create([
            'deal_closure_request_id' => $awaitingDeal2->id,
            'version_number' => 1,
            'submitted_by' => $ayesha->id,
            'deal_amount' => 185000,
            'currency' => 'PKR',
            'services_sold' => 'UI/UX & Branding',
            'payment_terms' => '60% Advance, 40% Delivery',
            'status_at_version' => 'awaiting_payment_receipt',
        ]);

        // =========================================================================
        // 5. WON DEALS (NEW vs EXISTING CLIENT SPLIT) + ALREADY CLIENTS + CLIENT PROJECTS
        // =========================================================================
        $samplePdfContent = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 300 144] >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF";

        // --- Client A (Owned by Hamza): Al-Noor Fabrics — Won Website (New Client) + Upsold SEO (Existing Client!) ---
        $leadAlNoor = $this->createAssignedLead($hamza, [
            'business_name' => 'Al-Noor Fabrics Pvt Ltd',
            'phone' => '+92 300 8234510',
            'client_name' => 'Imran Chawla',
            'designation' => 'CEO',
            'birthday' => '1979-04-02',
            'email' => 'imran@alnoorfabrics.pk',
            'website' => 'https://alnoorfabrics.pk',
            'city' => 'Karachi',
            'location' => 'Korangi Industrial Area',
            'industry' => 'Textiles & Export',
            'source_of_lead' => 'Google Ads',
            'service_id' => $svcWeb?->id,
            'status' => 'deal_won',
            'calling_column_id' => $colBook?->id,
            'created_at' => now()->subMonths(2)->subDays(5),
        ]);

        $alNoorClient = AlreadyClient::create([
            'lead_id' => $leadAlNoor->id,
            'owner_sales_person_id' => $hamza->id,
            'business_name' => 'Al-Noor Fabrics Pvt Ltd',
            'client_name' => 'Imran Chawla',
            'designation' => 'CEO',
            'birthday' => '1979-04-02',
            'phone' => '+92 300 8234510',
            'phone_normalized' => NormalizationService::normalizePhone('+92 300 8234510'),
            'email' => 'imran@alnoorfabrics.pk',
            'website' => 'https://alnoorfabrics.pk',
            'website_domain' => 'alnoorfabrics.pk',
            'approved_deal_amount' => 540000,
            'currency' => 'PKR',
            'approved_by' => $hamza->id,
            'approved_at' => now()->subDays(14),
            'notes' => 'Closed Website first (PKR 380k), then cross-sold Monthly SEO Retainer (PKR 160k).',
        ]);
        $leadAlNoor->update(['already_client_id' => $alNoorClient->id]);

        // Won Deal 1 (New Client, 2 months ago)
        $dealAlNoorWeb = $this->createWonDealWithReceipt(
            $leadAlNoor,
            $alNoorClient,
            $hamza,
            $svcWeb,
            'Al-Noor Fabrics B2B Export Website',
            'new_client',
            'project_milestone',
            null,
            380000,
            'IBFT-ALN-88210',
            now()->subMonths(2),
            $samplePdfContent
        );

        // Cross-sell Lead + Won Deal 2 (Existing Client Upsell, this month!)
        $leadAlNoorSeo = $this->createAssignedLead($hamza, [
            'business_name' => 'Al-Noor Fabrics Pvt Ltd',
            'phone' => '+92 300 8234510',
            'client_name' => 'Imran Chawla',
            'designation' => 'CEO',
            'email' => 'imran@alnoorfabrics.pk',
            'source_of_lead' => 'Existing Client Cross-Sell',
            'client_type' => Lead::CLIENT_TYPE_EXISTING,
            'already_client_id' => $alNoorClient->id,
            'service_id' => $svcSeo?->id,
            'status' => 'deal_won',
            'created_at' => now()->subDays(18),
        ]);

        $dealAlNoorSeo = $this->createWonDealWithReceipt(
            $leadAlNoorSeo,
            $alNoorClient,
            $hamza,
            $svcSeo,
            'Al-Noor International SEO Retainer (Q4)',
            'existing_client',
            'recurring_retainer',
            'monthly',
            160000,
            'IBFT-ALN-99412',
            now()->subDays(10),
            $samplePdfContent
        );
        $alNoorClient->update(['deal_closure_request_id' => $dealAlNoorSeo->id]);

        // Project 1: Milestone-Based Website Project (Al-Noor)
        $projAlNoorWeb = ClientProject::create([
            'already_client_id' => $alNoorClient->id,
            'deal_closure_request_id' => $dealAlNoorWeb->id,
            'service_id' => $svcWeb?->id,
            'owner_sales_person_id' => $hamza->id,
            'project_title' => 'Al-Noor Fabrics B2B Export Website',
            'client_type' => 'new_client',
            'delivery_type' => 'project_milestone',
            'assigned_team_member' => 'Umar Farooq',
            'assigned_team_role' => 'Senior Laravel / React Developer',
            'status' => 'active',
            'progress_percent' => 67,
            'start_date' => now()->subDays(45)->toDateString(),
            'expected_end_date' => now()->addDays(12)->toDateString(),
            'last_client_update_at' => now()->subHours(6),
            'notes' => 'B2B fabric catalog + international buyer inquiry portal.',
        ]);

        $ms1 = ProjectMilestone::create([
            'client_project_id' => $projAlNoorWeb->id,
            'title' => 'UI/UX Wireframes & Figma Approval',
            'description' => 'Homepage, B2B Fabric Catalog, Export Inquiry pages.',
            'due_date' => now()->subDays(30)->toDateString(),
            'status' => 'completed',
            'sort_order' => 1,
            'developer_notes' => 'Approved by Imran Chawla with zero revisions.',
            'completed_at' => now()->subDays(28),
            'client_notified_at' => now()->subDays(28),
        ]);
        ProjectMilestone::create([
            'client_project_id' => $projAlNoorWeb->id,
            'title' => 'Frontend & CMS Backend Integration',
            'description' => 'Dynamic fabric catalog management + multi-currency RFQ forms.',
            'due_date' => now()->subDays(8)->toDateString(),
            'status' => 'completed',
            'sort_order' => 2,
            'developer_notes' => 'Deployed to staging server for client walkthrough.',
            'completed_at' => now()->subDays(6),
            'client_notified_at' => now()->subDays(6),
        ]);
        ProjectMilestone::create([
            'client_project_id' => $projAlNoorWeb->id,
            'title' => 'Speed Optimization, QA & Production Launch',
            'description' => 'Core Web Vitals tuning, SSL & DNS switchover.',
            'due_date' => now()->addDays(10)->toDateString(),
            'status' => 'in_progress',
            'sort_order' => 3,
            'developer_notes' => '94/100 mobile Lighthouse achieved; final image compression in progress.',
        ]);

        ProjectUpdate::create([
            'client_project_id' => $projAlNoorWeb->id,
            'project_milestone_id' => $ms1->id,
            'user_id' => $hamza->id,
            'update_type' => 'client_whatsapp_update',
            'period_label' => 'Week 6 Delivery Check-in',
            'summary' => 'Spoke with Umar (Developer) — staging link is 100% live. Shared preview video & staging credentials in Al-Noor Client WhatsApp Group.',
            'shared_in_client_group' => true,
            'shared_at' => now()->subHours(6),
        ]);

        // Project 2: Recurring Retainer SEO Project (Al-Noor Existing Client Upsell!)
        $projAlNoorSeo = ClientProject::create([
            'already_client_id' => $alNoorClient->id,
            'deal_closure_request_id' => $dealAlNoorSeo->id,
            'service_id' => $svcSeo?->id,
            'owner_sales_person_id' => $hamza->id,
            'project_title' => 'Al-Noor International SEO Monthly Retainer',
            'client_type' => 'existing_client',
            'delivery_type' => 'recurring_retainer',
            'retainer_cadence' => 'monthly',
            'assigned_team_member' => 'Kashif Raza',
            'assigned_team_role' => 'SEO Lead',
            'status' => 'active',
            'progress_percent' => 80,
            'start_date' => now()->subDays(10)->toDateString(),
            'last_client_update_at' => now()->subDay(),
            'notes' => 'Monthly keyword ranking report + 8 export-focused blogs/month.',
        ]);

        $seoReportPath = 'project_updates/demo_alnoor_seo_report.pdf';
        Storage::put($seoReportPath, $samplePdfContent);
        $seoDoc = Document::create([
            'lead_id' => $leadAlNoorSeo->id,
            'deal_closure_request_id' => $dealAlNoorSeo->id,
            'uploaded_by' => $hamza->id,
            'file_name' => 'demo_alnoor_seo_report.pdf',
            'original_name' => 'AlNoor_SEO_Audit_&_Keyword_Plan_Dec2026.pdf',
            'file_path' => $seoReportPath,
            'file_size_bytes' => strlen($samplePdfContent),
            'mime_type' => 'application/pdf',
            'file_extension' => 'pdf',
            'category' => 'report',
        ]);

        ProjectUpdate::create([
            'client_project_id' => $projAlNoorSeo->id,
            'user_id' => $hamza->id,
            'update_type' => 'monthly_report',
            'period_label' => 'December 2026 — Month 1 Audit',
            'summary' => 'Received technical SEO audit & 45 export keywords sheet from Kashif (SEO Lead). Uploaded PDF & briefed client in WhatsApp group.',
            'shared_in_client_group' => true,
            'shared_at' => now()->subDay(),
            'document_id' => $seoDoc->id,
        ]);

        // --- Client B (Owned by Hamza): Safa Real Estate Developers ---
        $leadSafa = $this->createAssignedLead($hamza, [
            'business_name' => 'Safa Builders & Developers',
            'phone' => '+92 331 5544332',
            'client_name' => 'Waqar Ahmed',
            'designation' => 'Marketing Head',
            'email' => 'waqar@safabuilders.pk',
            'city' => 'Karachi',
            'location' => 'Bahria Town Karachi',
            'industry' => 'Real Estate',
            'source_of_lead' => 'Facebook Ads',
            'service_id' => $svcAds?->id,
            'status' => 'deal_won',
            'created_at' => now()->subMonth(),
        ]);

        $safaClient = AlreadyClient::create([
            'lead_id' => $leadSafa->id,
            'owner_sales_person_id' => $hamza->id,
            'business_name' => 'Safa Builders & Developers',
            'client_name' => 'Waqar Ahmed',
            'designation' => 'Marketing Head',
            'phone' => '+92 331 5544332',
            'phone_normalized' => NormalizationService::normalizePhone('+92 331 5544332'),
            'email' => 'waqar@safabuilders.pk',
            'approved_deal_amount' => 240000,
            'currency' => 'PKR',
            'approved_by' => $hamza->id,
            'approved_at' => now()->subDays(22),
            'notes' => 'Monthly Meta & Google Performance Ads retainer.',
        ]);
        $leadSafa->update(['already_client_id' => $safaClient->id]);

        $dealSafa = $this->createWonDealWithReceipt(
            $leadSafa,
            $safaClient,
            $hamza,
            $svcAds,
            'Safa Towers Meta & Google Lead Ads Retainer',
            'new_client',
            'recurring_retainer',
            'weekly',
            240000,
            'IBFT-SAFA-7741',
            now()->subDays(22),
            $samplePdfContent
        );
        $safaClient->update(['deal_closure_request_id' => $dealSafa->id]);

        ClientProject::create([
            'already_client_id' => $safaClient->id,
            'deal_closure_request_id' => $dealSafa->id,
            'service_id' => $svcAds?->id,
            'owner_sales_person_id' => $hamza->id,
            'project_title' => 'Safa Towers Weekly Performance Ads',
            'client_type' => 'new_client',
            'delivery_type' => 'recurring_retainer',
            'retainer_cadence' => 'weekly',
            'assigned_team_member' => 'Sadia Noor',
            'assigned_team_role' => 'Performance Ads Manager',
            'status' => 'active',
            'progress_percent' => 65,
            'start_date' => now()->subDays(20)->toDateString(),
            'last_client_update_at' => now()->subDays(2),
            'notes' => 'Weekly CPL & ROAS reporting every Friday.',
        ]);

        // --- Client C (Owned by Ayesha): Zaynab Couture Lahore (New + Existing Upsell!) ---
        $leadZaynab = $this->createAssignedLead($ayesha, [
            'business_name' => 'Zaynab Couture Studio',
            'phone' => '+92 321 9087654',
            'client_name' => 'Zaynab Mansoor',
            'designation' => 'Creative Director',
            'birthday' => '1992-03-27',
            'email' => 'zaynab@zaynabcouture.pk',
            'website' => 'https://zaynabcouture.pk',
            'city' => 'Lahore',
            'location' => 'Gulberg II',
            'industry' => 'Fashion & Apparel',
            'source_of_lead' => 'Instagram Ads',
            'service_id' => $svcEcom?->id,
            'status' => 'deal_won',
            'created_at' => now()->subMonth()->subDays(10),
        ]);

        $zaynabClient = AlreadyClient::create([
            'lead_id' => $leadZaynab->id,
            'owner_sales_person_id' => $ayesha->id,
            'business_name' => 'Zaynab Couture Studio',
            'client_name' => 'Zaynab Mansoor',
            'designation' => 'Creative Director',
            'birthday' => '1992-03-27',
            'phone' => '+92 321 9087654',
            'phone_normalized' => NormalizationService::normalizePhone('+92 321 9087654'),
            'email' => 'zaynab@zaynabcouture.pk',
            'website' => 'https://zaynabcouture.pk',
            'website_domain' => 'zaynabcouture.pk',
            'approved_deal_amount' => 420000,
            'currency' => 'PKR',
            'approved_by' => $ayesha->id,
            'approved_at' => now()->subDays(5),
            'notes' => 'Owned exclusively by Ayesha Siddiqui — great example to verify Hamza gets 403 if trying to cross-sell!',
        ]);
        $leadZaynab->update(['already_client_id' => $zaynabClient->id]);

        $dealZaynabEcom = $this->createWonDealWithReceipt(
            $leadZaynab,
            $zaynabClient,
            $ayesha,
            $svcEcom,
            'Zaynab Couture Shopify Store',
            'new_client',
            'project_milestone',
            null,
            290000,
            'IBFT-ZYN-1029',
            now()->subMonth(),
            $samplePdfContent
        );

        $leadZaynabSmm = $this->createAssignedLead($ayesha, [
            'business_name' => 'Zaynab Couture Studio',
            'phone' => '+92 321 9087654',
            'client_name' => 'Zaynab Mansoor',
            'email' => 'zaynab@zaynabcouture.pk',
            'source_of_lead' => 'Existing Client Cross-Sell',
            'client_type' => Lead::CLIENT_TYPE_EXISTING,
            'already_client_id' => $zaynabClient->id,
            'service_id' => $svcSmm?->id,
            'status' => 'deal_won',
            'created_at' => now()->subDays(8),
        ]);

        $dealZaynabSmm = $this->createWonDealWithReceipt(
            $leadZaynabSmm,
            $zaynabClient,
            $ayesha,
            $svcSmm,
            'Zaynab Winter Collection Social Media Retainer',
            'existing_client',
            'recurring_retainer',
            'monthly',
            130000,
            'IBFT-ZYN-2044',
            now()->subDays(5),
            $samplePdfContent
        );
        $zaynabClient->update(['deal_closure_request_id' => $dealZaynabSmm->id]);

        ClientProject::create([
            'already_client_id' => $zaynabClient->id,
            'deal_closure_request_id' => $dealZaynabEcom->id,
            'service_id' => $svcEcom?->id,
            'owner_sales_person_id' => $ayesha->id,
            'project_title' => 'Zaynab Couture Shopify Store Build',
            'client_type' => 'new_client',
            'delivery_type' => 'project_milestone',
            'assigned_team_member' => 'Zain Ahmed',
            'assigned_team_role' => 'Lead Shopify Developer',
            'status' => 'completed',
            'progress_percent' => 100,
            'start_date' => now()->subMonth()->toDateString(),
            'expected_end_date' => now()->subDays(4)->toDateString(),
            'last_client_update_at' => now()->subDays(4),
        ]);

        // =========================================================================
        // 6. DAILY EOD SALES REPORTS (Yesterday Submitted + Today's Pending Draft!)
        // =========================================================================
        $yesterdayPkt = now('Asia/Karachi')->subDay()->toDateString();
        $todayPkt = now('Asia/Karachi')->toDateString();

        DailySalesReport::create([
            'user_id' => $hamza->id,
            'report_date' => $yesterdayPkt,
            'status' => DailySalesReport::STATUS_SUBMITTED,
            'generation_mode' => 'auto',
            'auto_metrics' => [
                'linkedin_followups' => 0, 'linkedin_connections' => 0, 'whatsapp_followups' => 14,
                'calls' => 22, 'emails' => 6, 'meetings_attended' => 2, 'meetings_scheduled' => 3,
                'proposals' => 2, 'tender' => 0, 'contract' => 1, 'whatsapp_channel_update' => 0,
                'whatsapp_story_update' => 0, 'sales_letters' => 0,
            ],
            'final_metrics' => [
                'linkedin_followups' => 8, 'linkedin_connections' => 15, 'whatsapp_followups' => 14,
                'calls' => 22, 'emails' => 6, 'meetings_attended' => 2, 'meetings_scheduled' => 3,
                'proposals' => 2, 'tender' => 1, 'contract' => 1, 'whatsapp_channel_update' => 1,
                'whatsapp_story_update' => 3, 'sales_letters' => 2,
            ],
            'custom_addons' => [
                ['title' => 'Internal Developer Sync (Al-Noor Staging)', 'notes' => '35 mins with Umar Farooq', 'label' => 'Internal Developer Sync (Al-Noor Staging)', 'value' => '35 mins with Umar Farooq'],
                ['title' => 'Client WhatsApp Group Update', 'notes' => 'Shared SEO Month-1 PDF in Al-Noor Group', 'label' => 'Client WhatsApp Group Update', 'value' => 'Shared SEO Month-1 PDF in Al-Noor Group'],
            ],
            'summary_notes' => 'Indus Pharma proposal accepted (PKR 320k) — awaiting bank receipt tomorrow. Crescent Apparel physical meeting confirmed.',
            'generated_at' => now()->subDay()->setTime(13, 30),
            'submitted_at' => now()->subDay()->setTime(13, 48),
            'shared_whatsapp_at' => now()->subDay()->setTime(13, 50),
        ]);

        DailySalesReport::create([
            'user_id' => $ayesha->id,
            'report_date' => $yesterdayPkt,
            'status' => DailySalesReport::STATUS_SUBMITTED,
            'generation_mode' => 'auto',
            'auto_metrics' => [
                'linkedin_followups' => 0, 'linkedin_connections' => 0, 'whatsapp_followups' => 11,
                'calls' => 18, 'emails' => 5, 'meetings_attended' => 1, 'meetings_scheduled' => 2,
                'proposals' => 2, 'tender' => 0, 'contract' => 0, 'whatsapp_channel_update' => 0,
                'whatsapp_story_update' => 0, 'sales_letters' => 0,
            ],
            'final_metrics' => [
                'linkedin_followups' => 6, 'linkedin_connections' => 10, 'whatsapp_followups' => 11,
                'calls' => 18, 'emails' => 5, 'meetings_attended' => 1, 'meetings_scheduled' => 2,
                'proposals' => 2, 'tender' => 0, 'contract' => 0, 'whatsapp_channel_update' => 1,
                'whatsapp_story_update' => 2, 'sales_letters' => 1,
            ],
            'custom_addons' => [
                ['title' => 'Creative Brief Review with UI Designer', 'notes' => 'Beacon Real Estate branding scope', 'label' => 'Creative Brief Review with UI Designer', 'value' => 'Beacon Real Estate branding scope'],
            ],
            'summary_notes' => 'Beacon Real Estate deal submitted for PKR 185k. Apex Dental Zoom scheduled with Sales Head.',
            'generated_at' => now()->subDay()->setTime(13, 30),
            'submitted_at' => now()->subDay()->setTime(13, 55),
            'shared_whatsapp_at' => now()->subDay()->setTime(13, 56),
        ]);

        // Today's DRAFT report for Hamza (triggers the live Pending Draft Reminder Banner so user can preview, edit, submit & download PNG card!)
        DailySalesReport::create([
            'user_id' => $hamza->id,
            'report_date' => $todayPkt,
            'status' => DailySalesReport::STATUS_DRAFT,
            'generation_mode' => 'auto',
            'auto_metrics' => [
                'linkedin_followups' => 0, 'linkedin_connections' => 0, 'whatsapp_followups' => 4,
                'calls' => 2, 'emails' => 1, 'meetings_attended' => 1, 'meetings_scheduled' => 1,
                'proposals' => 1, 'tender' => 0, 'contract' => 0, 'whatsapp_channel_update' => 0,
                'whatsapp_story_update' => 0, 'sales_letters' => 0,
            ],
            'final_metrics' => [
                'linkedin_followups' => 0, 'linkedin_connections' => 0, 'whatsapp_followups' => 4,
                'calls' => 2, 'emails' => 1, 'meetings_attended' => 1, 'meetings_scheduled' => 1,
                'proposals' => 1, 'tender' => 0, 'contract' => 0, 'whatsapp_channel_update' => 0,
                'whatsapp_story_update' => 0, 'sales_letters' => 0,
            ],
            'custom_addons' => [],
            'generated_at' => now()->subMinutes(15),
        ]);

        // =========================================================================
        // 7. WHATSAPP CONTROL CENTER (Chats, Labels, Voice Note, Call Recording & Phone Coexistence Echo!)
        // =========================================================================
        $waHamza = WhatsAppAccount::where('user_id', $hamza->id)->firstOrFail();
        $waAyesha = WhatsAppAccount::where('user_id', $ayesha->id)->firstOrFail();
        $waLabels = WhatsAppLabel::whereNull('user_id')->get()->keyBy('name');

        // Synthesize valid playable 1.2-second WAV chime files for Voice Note & Call Recording
        $wavVoicePath = 'whatsapp_media/demo_voice_note.wav';
        $wavCallPath = 'whatsapp_media/demo_call_recording.wav';
        Storage::put($wavVoicePath, $this->generateSimpleWavBytes(520, 1.2));
        Storage::put($wavCallPath, $this->generateSimpleWavBytes(440, 1.8));

        // Conv 1 (Hamza <-> Crescent Apparel — Hot Lead + Meeting Booked + Voice Note + Phone Echo!)
        $conv1 = WhatsAppConversation::create([
            'whatsapp_account_id' => $waHamza->id,
            'lead_id' => $leadCrescent->id,
            'wa_id' => ltrim(NormalizationService::normalizePhone($leadCrescent->phone), '+'),
            'contact_name' => 'Bilal Raza (Crescent Apparel)',
            'contact_phone' => $leadCrescent->phone,
            'unread_count' => 1,
            'is_pinned' => true,
            'last_message_preview' => 'Perfect, see you and Mehmood bhai at 11:30 AM tomorrow in PECHS!',
            'last_message_at' => now()->subMinutes(18),
            'window_24h_expires_at' => now()->addHours(23),
        ]);
        $conv1->labels()->sync(array_filter([$waLabels->get('Hot Lead')?->id, $waLabels->get('Meeting Booked')?->id]));

        WhatsAppMessage::create([
            'conversation_id' => $conv1->id, 'direction' => 'outbound', 'origin' => 'crm', 'message_type' => 'text',
            'body' => 'Assalam o Alaikum Bilal bhai! Hamza from ArtxPro. Thanks for submitting our Google Ads form for your Shopify store revamp.',
            'status' => 'read', 'sent_by_user_id' => $hamza->id, 'sent_at' => now()->subHours(4),
        ]);
        WhatsAppMessage::create([
            'conversation_id' => $conv1->id, 'direction' => 'inbound', 'origin' => 'customer', 'message_type' => 'text',
            'body' => 'Walaikum Assalam Hamza! Yes, we want to upgrade our website before Ramadan campaign. Can your team visit our PECHS office?',
            'status' => 'delivered', 'sent_at' => now()->subHours(3)->subMinutes(40),
        ]);
        WhatsAppMessage::create([
            'conversation_id' => $conv1->id, 'direction' => 'outbound', 'origin' => 'crm', 'message_type' => 'voice_note',
            'body' => 'Explained our Shopify Plus architecture & confirmed Mehmood Khan (Sales Head) + Zain (Lead Dev) will join in person.',
            'media_path' => $wavVoicePath, 'media_original_name' => 'shopify_walkthrough_voice_note.wav', 'media_mime' => 'audio/wav', 'media_duration_sec' => 42,
            'status' => 'read', 'sent_by_user_id' => $hamza->id, 'sent_at' => now()->subHours(3),
        ]);
        WhatsAppMessage::create([
            'conversation_id' => $conv1->id, 'direction' => 'outbound', 'origin' => 'phone_echo', 'message_type' => 'text',
            'body' => 'Just sent you the official Google Maps & Calendar invite email from our CRM as well 👍',
            'status' => 'delivered', 'sent_by_user_id' => $hamza->id, 'sent_at' => now()->subHour(),
        ]);
        WhatsAppMessage::create([
            'conversation_id' => $conv1->id, 'direction' => 'inbound', 'origin' => 'customer', 'message_type' => 'text',
            'body' => 'Perfect, see you and Mehmood bhai at 11:30 AM tomorrow in PECHS!',
            'status' => 'delivered', 'sent_at' => now()->subMinutes(18),
        ]);

        // Conv 2 (Hamza <-> Indus Pharma — Proposal Sent + Payment Pending + Call Recording!)
        $conv2 = WhatsAppConversation::create([
            'whatsapp_account_id' => $waHamza->id,
            'lead_id' => $leadIndus->id,
            'wa_id' => ltrim(NormalizationService::normalizePhone($leadIndus->phone), '+'),
            'contact_name' => 'Dr. Salman Javed (Indus Pharma)',
            'contact_phone' => $leadIndus->phone,
            'unread_count' => 2,
            'is_pinned' => true,
            'last_message_preview' => 'Accounts team is initiating 50% advance now, will share slip in 30 mins.',
            'last_message_at' => now()->subMinutes(35),
            'window_24h_expires_at' => now()->addHours(22),
        ]);
        $conv2->labels()->sync(array_filter([$waLabels->get('Proposal Sent')?->id, $waLabels->get('Payment Pending')?->id]));

        WhatsAppMessage::create([
            'conversation_id' => $conv2->id, 'direction' => 'outbound', 'origin' => 'crm', 'message_type' => 'call_recording',
            'body' => 'Call recording — Final scope & PKR 320,000 commercial terms confirmation with Dr. Salman.',
            'media_path' => $wavCallPath, 'media_original_name' => 'indus_pharma_call_recording.wav', 'media_mime' => 'audio/wav', 'media_duration_sec' => 185,
            'status' => 'read', 'sent_by_user_id' => $hamza->id, 'sent_at' => now()->subHours(2),
        ]);
        WhatsAppMessage::create([
            'conversation_id' => $conv2->id, 'direction' => 'inbound', 'origin' => 'customer', 'message_type' => 'text',
            'body' => 'Accounts team is initiating 50% advance now, will share slip in 30 mins.',
            'status' => 'delivered', 'sent_at' => now()->subMinutes(35),
        ]);

        // Conv 3 (Hamza <-> Al-Noor Fabrics — Active Client)
        $conv3 = WhatsAppConversation::create([
            'whatsapp_account_id' => $waHamza->id,
            'lead_id' => $leadAlNoor->id,
            'already_client_id' => $alNoorClient->id,
            'wa_id' => ltrim(NormalizationService::normalizePhone($alNoorClient->phone), '+'),
            'contact_name' => 'Imran Chawla (Al-Noor Fabrics)',
            'contact_phone' => $alNoorClient->phone,
            'unread_count' => 0,
            'last_message_preview' => 'Staging website looks super clean! Approved for launch prep.',
            'last_message_at' => now()->subHours(5),
            'window_24h_expires_at' => now()->addHours(19),
        ]);
        $conv3->labels()->sync(array_filter([$waLabels->get('Active Client')?->id]));

        WhatsAppMessage::create([
            'conversation_id' => $conv3->id, 'direction' => 'outbound', 'origin' => 'crm', 'message_type' => 'text',
            'body' => 'Assalam o Alaikum Imran sahab! Shared the staging link & SEO Month-1 report in our project group.',
            'status' => 'read', 'sent_by_user_id' => $hamza->id, 'sent_at' => now()->subHours(6),
        ]);
        WhatsAppMessage::create([
            'conversation_id' => $conv3->id, 'direction' => 'inbound', 'origin' => 'customer', 'message_type' => 'text',
            'body' => 'Staging website looks super clean! Approved for launch prep.',
            'status' => 'delivered', 'sent_at' => now()->subHours(5),
        ]);

        // Conv 4 (Ayesha <-> Apex Dental — for Sales Head inbox switcher testing!)
        $conv4 = WhatsAppConversation::create([
            'whatsapp_account_id' => $waAyesha->id,
            'lead_id' => $leadApex->id,
            'wa_id' => ltrim(NormalizationService::normalizePhone($leadApex->phone), '+'),
            'contact_name' => 'Dr. Amna Khalid (Apex Dental)',
            'contact_phone' => $leadApex->phone,
            'unread_count' => 1,
            'is_pinned' => true,
            'last_message_preview' => 'Can we shift the Zoom meeting by 1 hour to 4 PM PKT?',
            'last_message_at' => now()->subMinutes(45),
            'window_24h_expires_at' => now()->addHours(23),
        ]);
        $conv4->labels()->sync(array_filter([$waLabels->get('Meeting Booked')?->id, $waLabels->get('Follow Up')?->id]));

        WhatsAppMessage::create([
            'conversation_id' => $conv4->id, 'direction' => 'inbound', 'origin' => 'customer', 'message_type' => 'text',
            'body' => 'Can we shift the Zoom meeting by 1 hour to 4 PM PKT?',
            'status' => 'delivered', 'sent_at' => now()->subMinutes(45),
        ]);

        // =========================================================================
        // 8. TARGETS, TEAM HUB ANNOUNCEMENTS, ACHIEVEMENTS & NOTIFICATIONS
        // =========================================================================
        Target::create([
            'title' => 'Hamza — Monthly Revenue Target',
            'scope_type' => 'individual',
            'user_id' => $hamza->id,
            'metric' => 'approved_deal_value',
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_value' => 600000,
            'unit' => 'currency',
            'status' => 'active',
            'created_by' => $head->id,
            'notes' => 'Includes both New Client & Existing Client Upsell deals.',
        ]);

        Target::create([
            'title' => 'Ayesha — Monthly Revenue Target',
            'scope_type' => 'individual',
            'user_id' => $ayesha->id,
            'metric' => 'approved_deal_value',
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_value' => 500000,
            'unit' => 'currency',
            'status' => 'active',
            'created_by' => $head->id,
        ]);

        Target::create([
            'title' => 'Day-Shift Team — Monthly Deals Won Quota',
            'scope_type' => 'team',
            'metric' => 'deals_won',
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_value' => 8,
            'unit' => 'count',
            'status' => 'active',
            'created_by' => $head->id,
        ]);

        TeamAnnouncement::create([
            'author_id' => $head->id,
            'type' => 'announcement',
            'title' => 'Welcome to SalesCRM ArtxPro (Day-Shift Workspace)',
            'body' => "Team, please ensure:\n1. All physical meetings include exact Floor/Department details & invite relevant Developers/Marketing team.\n2. Attach Client Payment Receipts on submitted deals to officially mark them Won.\n3. Review & submit your auto-generated 6:30 PM PKT Daily EOD Report before signing off.",
            'is_pinned' => true,
            'published_at' => now()->subDays(2),
        ]);

        TeamAnnouncement::create([
            'author_id' => $head->id,
            'type' => 'recognition',
            'title' => 'Great Cross-Sell Win on Al-Noor Fabrics!',
            'body' => 'Shoutout to Hamza Ali for successfully cross-selling the Monthly SEO Retainer (PKR 160,000) to existing website client Al-Noor Fabrics!',
            'recognized_user_id' => $hamza->id,
            'is_pinned' => false,
            'published_at' => now()->subDay(),
        ]);

        // Evaluate point-free Achievement badges & capture Leaderboard snapshot
        app(AchievementService::class)->evaluateAllUsers();
        app(LeaderboardService::class)->captureSnapshots('monthly');

        // Unread Notifications for Sales Head & Sales Persons
        CrmNotification::create([
            'user_id' => $head->id,
            'type' => 'ad_lead_received',
            'category' => 'leads',
            'severity' => 'warning',
            'title' => '5 New Paid Ad Leads in Distribution Pool',
            'message' => 'Facebook, Instagram, Google Ads & Website leads are waiting for equal split or specific assignment.',
            'action_url' => route('leads.distribution'),
            'read_at' => null,
        ]);

        CrmNotification::create([
            'user_id' => $head->id,
            'type' => 'reschedule_requested',
            'category' => 'rescheduling',
            'severity' => 'info',
            'title' => 'Reschedule Requested: Apex Dental & Implant Center',
            'message' => 'Ayesha Siddiqui requested moving the Google Meet call by 1 hour to 4:00 PM PKT.',
            'action_url' => route('rescheduling.index'),
            'read_at' => null,
        ]);

        CrmNotification::create([
            'user_id' => $hamza->id,
            'type' => 'daily_report_draft',
            'category' => 'reports',
            'severity' => 'warning',
            'title' => 'Today\'s Daily EOD Report Draft Ready',
            'message' => 'Your auto-compiled Day-Shift report draft is ready for review, off-system add-ons, and WhatsApp group sharing.',
            'action_url' => route('daily_reports.index'),
            'read_at' => null,
        ]);

        AuditLog::create([
            'user_id' => $head->id,
            'action' => 'demo_data_seeded',
            'entity_type' => null,
            'entity_id' => null,
            'new_values' => ['note' => 'Day-Shift demo showcase data loaded via DayShiftDemoSeeder'],
            'ip_address' => '127.0.0.1',
        ]);

        $this->command?->info('✅ DayShiftDemoSeeder loaded successfully across all modules!');
    }

    protected function createAssignedLead(User $owner, array $attrs): Lead
    {
        $phoneNorm = NormalizationService::normalizePhone($attrs['phone']);
        $domain = !empty($attrs['website']) ? NormalizationService::extractDomain($attrs['website']) : null;

        return Lead::create(array_merge([
            'phone_normalized' => $phoneNorm,
            'website_domain' => $domain,
            'country' => 'Pakistan',
            'lead_source' => $attrs['source_of_lead'] ?? 'Cold Outreach',
            'source_of_person' => 'Sales Head',
            'client_type' => Lead::CLIENT_TYPE_NEW,
            'lead_pool_status' => 'assigned',
            'assigned_sales_person_id' => $owner->id,
            'assigned_booker_id' => $owner->id,
            'assigned_closer_id' => $owner->id,
            'ownership_started_at' => now()->subDays(5),
            'ownership_expires_at' => now()->addDays(55),
            'last_contact_date' => now()->subHours(3),
        ], $attrs));
    }

    protected function createWonDealWithReceipt(
        Lead $lead,
        AlreadyClient $client,
        User $owner,
        ?Service $service,
        string $title,
        string $clientType,
        string $deliveryType,
        ?string $cadence,
        float $amount,
        string $paymentRef,
        Carbon $wonAt,
        string $pdfBytes
    ): DealClosureRequest {
        $deal = DealClosureRequest::create([
            'lead_id' => $lead->id,
            'sales_person_id' => $owner->id,
            'closer_id' => $owner->id,
            'service_id' => $service?->id,
            'client_type' => $clientType,
            'already_client_id' => $client->id,
            'deal_title' => $title,
            'services_sold' => $service?->name ?? 'Digital Services',
            'delivery_type' => $deliveryType,
            'retainer_cadence' => $cadence,
            'deal_amount' => $amount,
            'currency' => 'PKR',
            'payment_terms' => '50% Advance Received',
            'payment_reference' => $paymentRef,
            'payment_received_at' => $wonAt,
            'won_at' => $wonAt,
            'status' => 'deal_won',
            'current_version' => 1,
            'created_at' => $wonAt->copy()->subDays(2),
            'updated_at' => $wonAt,
        ]);

        $path = "deal_receipts/demo_{$deal->id}_{$paymentRef}.pdf";
        Storage::put($path, $pdfBytes);

        $doc = Document::create([
            'lead_id' => $lead->id,
            'deal_closure_request_id' => $deal->id,
            'uploaded_by' => $owner->id,
            'file_name' => basename($path),
            'original_name' => "Payment_Receipt_{$paymentRef}.pdf",
            'file_path' => $path,
            'file_size_bytes' => strlen($pdfBytes),
            'mime_type' => 'application/pdf',
            'file_extension' => 'pdf',
            'category' => 'payment_receipt',
        ]);

        $deal->update(['payment_receipt_document_id' => $doc->id]);

        return $deal;
    }

    /**
     * Generate a tiny valid 8kHz mono PCM WAV sine tone so demo Voice Notes & Call Recordings play cleanly in browser.
     */
    protected function generateSimpleWavBytes(float $freqHz = 440.0, float $durationSec = 1.0): string
    {
        $sampleRate = 8000;
        $numSamples = (int) ($sampleRate * $durationSec);
        $data = '';
        for ($i = 0; $i < $numSamples; $i++) {
            $env = min(1.0, $i / 400.0) * min(1.0, ($numSamples - $i) / 400.0);
            $val = (int) (128 + 45 * $env * sin(2 * M_PI * $freqHz * $i / $sampleRate));
            $data .= chr(max(0, min(255, $val)));
        }
        $dataSize = strlen($data);
        $header = 'RIFF'
            . pack('V', 36 + $dataSize)
            . 'WAVEfmt '
            . pack('VvvVVvv', 16, 1, 1, $sampleRate, $sampleRate, 1, 8)
            . 'data'
            . pack('V', $dataSize);

        return $header . $data;
    }
}
