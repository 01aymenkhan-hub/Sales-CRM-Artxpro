<?php

namespace Tests\Feature;

use App\Models\AlreadyClient;
use App\Models\CallingBoardColumn;
use App\Models\DncRecord;
use App\Models\FollowUp;
use App\Models\GamificationLevel;
use App\Models\GamificationMission;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Role;
use App\Models\Target;
use App\Models\TeamAnnouncement;
use App\Models\User;
use App\Models\UserWorkingSchedule;
use App\Services\NormalizationService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ComprehensiveApiEndpointsTest extends TestCase
{
    protected function apiLogin(User $user, string $deviceName = 'Test Device'): string
    {
        $res = $this->flushHeaders()->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'Password123!',
            'device_name' => $deviceName,
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => ['token', 'token_type', 'user', 'permissions'],
            ]);

        return $res->json('data.token');
    }

    protected function futureSlot(): array
    {
        // Pick a safe weekday (next Monday 11:00 America/New_York, so standard Closer Mon-Fri 09:00-17:00 is always available)
        $target = Carbon::now('America/New_York')->next(Carbon::MONDAY)->setTime(11, 0, 0);
        return [
            'meeting_date' => $target->format('Y-m-d'),
            'meeting_time' => '11:00',
            'client_timezone' => 'America/New_York',
        ];
    }

    protected function seedCloserSchedule(User $closer): void
    {
        for ($day = 0; $day <= 6; $day++) {
            $isWeekday = ($day >= 1 && $day <= 5);
            UserWorkingSchedule::create([
                'user_id' => $closer->id,
                'day_of_week' => $day,
                'is_working_day' => $isWeekday,
                'start_time' => '09:00:00',
                'end_time' => '17:00:00',
                'break_start_time' => $isWeekday ? '13:00:00' : null,
                'break_end_time' => $isWeekday ? '14:00:00' : null,
            ]);
        }
    }

    public function test_health_auth_tokens_profile_theme_meta_and_web_login_unaffected(): void
    {
        $booker = $this->createBooker(['name' => 'API Booker']);
        $inactiveUser = $this->createBooker(['name' => 'Inactive Booker', 'status' => 'inactive']);

        // 1. Public health
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.version', 'v1');

        // 2. Unauthenticated protected route -> 401 JSON
        $this->getJson('/api/v1/auth/me')->assertStatus(401)->assertJsonPath('success', false);

        // 3. Inactive user cannot log in
        $this->postJson('/api/v1/auth/login', [
            'email' => $inactiveUser->email,
            'password' => 'Password123!',
        ])->assertStatus(403);

        // 4. Invalid credentials -> 401 JSON
        $this->postJson('/api/v1/auth/login', [
            'email' => $booker->email,
            'password' => 'WrongPassword!',
        ])->assertStatus(401);

        // 5. Valid login & dual device tokens
        $token1 = $this->apiLogin($booker, 'Phone App');
        $token2 = $this->apiLogin($booker, 'Tablet App');

        $this->withToken($token1)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', $booker->email)
            ->assertJsonPath('data.permissions.can_create_leads', true);

        $tokensRes = $this->withToken($token1)->getJson('/api/v1/auth/tokens')->assertOk();
        $this->assertCount(2, $tokensRes->json('data'));

        // Revoke token 2 via ID
        $secondTokenId = collect($tokensRes->json('data'))->firstWhere('name', 'Tablet App')['id'];
        $this->withToken($token1)
            ->deleteJson("/api/v1/auth/tokens/{$secondTokenId}")
            ->assertOk();

        // Revoked token 2 is rejected
        $this->withToken($token2)->getJson('/api/v1/auth/me')->assertStatus(401);

        // Profile, Theme & Meta
        Storage::fake();
        $avatar = UploadedFile::fake()->image('avatar.png', 100, 100);
        $this->withToken($token1)
            ->post('/api/v1/profile', [
                'name' => 'Updated Booker',
                'phone' => '+15551112233',
                'country' => 'Canada',
                'timezone' => 'America/Toronto',
                'theme_preference' => 'dark',
                'avatar' => $avatar,
            ])
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Updated Booker')
            ->assertJsonPath('data.user.theme_preference', 'dark');

        $this->withToken($token1)->patchJson('/api/v1/theme', ['theme' => 'gamification'])
            ->assertOk()
            ->assertJsonPath('data.theme', 'gamification');

        $this->withToken($token1)->getJson('/api/v1/meta')
            ->assertOk()
            ->assertJsonStructure(['data' => ['roles', 'source_of_lead_options', 'timezones']]);

        // Download avatar using ?token= query fallback
        $this->get('/api/v1/users/' . $booker->id . '/avatar?token=' . urlencode($token1))
            ->assertOk();

        // Logout current token
        $this->withToken($token1)->postJson('/api/v1/auth/logout')->assertOk();
        $this->withToken($token1)->getJson('/api/v1/auth/me')->assertStatus(401);

        // Existing Web route still works untouched
        $this->get('/login')->assertStatus(200);
        $this->actingAs($booker)->get('/dashboard')->assertStatus(200);
    }

    public function test_calling_board_leads_documents_followups_and_lead_import_endpoints(): void
    {
        Storage::fake();
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $otherBooker = $this->createBooker();

        $adminToken = $this->apiLogin($admin);
        $bookerToken = $this->apiLogin($booker);

        // 1. Booker creates a lead via API
        $createRes = $this->withToken($bookerToken)->postJson('/api/v1/leads', [
            'business_name' => 'Apex Solar LLC',
            'phone' => '+1 (555) 201-8899',
            'client_name' => 'John Apex',
            'email' => 'john@apexsolar.test',
            'city' => 'Austin',
            'industry' => 'Solar',
        ]);
        $createRes->assertStatus(201)->assertJsonPath('data.business_name', 'Apex Solar LLC');
        $leadId = $createRes->json('data.id');

        // 2. Booker lists and views own lead, updates details, logs activity & status
        $this->withToken($bookerToken)->getJson('/api/v1/leads?search=Apex')
            ->assertOk()
            ->assertJsonPath('data.0.id', $leadId);

        $this->withToken($bookerToken)->getJson("/api/v1/leads/{$leadId}")->assertOk();

        $this->withToken($bookerToken)->putJson("/api/v1/leads/{$leadId}", [
            'business_name' => 'Apex Solar Solutions LLC',
            'phone' => '+1 (555) 201-8899',
            'client_name' => 'John Apex Jr.',
            'email' => 'john@apexsolar.test',
            'city' => 'Austin',
        ])->assertOk()->assertJsonPath('data.business_name', 'Apex Solar Solutions LLC');

        $this->withToken($bookerToken)->postJson("/api/v1/leads/{$leadId}/activity", [
            'activity_type' => 'call',
            'outcome' => 'Reached Owner',
            'notes' => 'Owner asked for pricing overview.',
        ])->assertStatus(201);

        $this->withToken($bookerToken)->postJson("/api/v1/leads/{$leadId}/status", [
            'status' => 'interested',
            'notes' => 'Marked interested after intro call',
        ])->assertOk()->assertJsonPath('data.status', 'interested');

        // 3. Calling Board endpoints + Admin column CRUD
        $this->withToken($bookerToken)->getJson('/api/v1/calling-board')
            ->assertOk()
            ->assertJsonPath('data.total_leads', 1);

        $this->withToken($bookerToken)->getJson("/api/v1/calling-board/leads/{$leadId}")
            ->assertOk()
            ->assertJsonPath('data.lead.id', $leadId);

        $interestedCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_INTERESTED);
        $this->withToken($bookerToken)->postJson("/api/v1/calling-board/leads/{$leadId}/move", [
            'column_id' => $interestedCol->id,
        ])->assertOk();

        // Save interested panel + secondary phone + document + callback follow-up
        $pdf = UploadedFile::fake()->create('proposal.pdf', 50, 'application/pdf');
        $this->withToken($bookerToken)->post("/api/v1/calling-board/leads/{$leadId}/interested", [
            'client_name' => 'John Apex Jr.',
            'additional_phones' => ['+1 555 201 9900'],
            'customer_response' => 'Wants callback tomorrow morning.',
            'callback_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'document' => $pdf,
        ])->assertOk();

        // Secondary phone duplicate blocked for another lead
        $this->withToken($bookerToken)->postJson('/api/v1/leads', [
            'business_name' => 'Dup Secondary Phone Test',
            'phone' => '+15552019900',
        ])->assertStatus(422);

        $this->withToken($bookerToken)->postJson("/api/v1/calling-board/leads/{$leadId}/call", [
            'outcome' => 'Answered',
            'notes' => 'Confirmed callback availability.',
        ])->assertStatus(201);

        $this->withToken($bookerToken)->postJson("/api/v1/calling-board/leads/{$leadId}/copy-phone", [
            'phone' => '+1 (555) 201-8899',
        ])->assertOk();

        // Complete generated Follow-Up task
        $followUp = FollowUp::where('lead_id', $leadId)->firstOrFail();
        $this->withToken($bookerToken)->postJson("/api/v1/follow-ups/{$followUp->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        // Other booker gets 403 on lead
        $otherBookerToken = $this->apiLogin($otherBooker);
        $this->withToken($otherBookerToken)->getJson("/api/v1/leads/{$leadId}")->assertStatus(403);

        // Booker cannot create Calling Board column; Admin can create, rename & reorder
        $this->withToken($bookerToken)->postJson('/api/v1/calling-board/columns', ['name' => 'VIP'])->assertStatus(403);

        $colRes = $this->withToken($adminToken)->postJson('/api/v1/calling-board/columns', [
            'name' => 'VIP Priority',
            'color' => 'purple',
        ])->assertStatus(201);
        $customColId = $colRes->json('data.column.id');

        $this->withToken($adminToken)->putJson("/api/v1/calling-board/columns/{$customColId}", [
            'name' => 'VIP Enterprise',
            'color' => 'indigo',
        ])->assertOk();

        $allColIds = CallingBoardColumn::ordered()->pluck('id')->all();
        $this->withToken($adminToken)->postJson('/api/v1/calling-board/columns/reorder', [
            'order' => array_reverse($allColIds),
        ])->assertOk();

        // 4. Document vault upload, download (query token) & delete
        $docRes = $this->withToken($bookerToken)->post("/api/v1/leads/{$leadId}/documents", [
            'document' => UploadedFile::fake()->create('brief.pdf', 32, 'application/pdf'),
            'category' => 'general',
        ])->assertStatus(201);
        $docId = $docRes->json('data.document.id');

        $this->get("/api/v1/documents/{$docId}/download?token=" . urlencode($bookerToken))->assertOk();
        $this->withToken($bookerToken)->deleteJson("/api/v1/documents/{$docId}")->assertOk();

        // 5. Direct CSV import & stateless preview->sheet->process import
        $csvContent = "Business Name,Phone Number,City\nBeta Dental,+1 555 881 0001,Dallas\n,+1 555 881 0002,Houston\n";
        $csvFile = UploadedFile::fake()->createWithContent('leads.csv', $csvContent);

        $directImportRes = $this->withToken($bookerToken)->post('/api/v1/lead-import/direct', [
            'import_file' => $csvFile,
            'source_of_lead' => 'Google',
            'source_of_person' => 'Myself',
        ]);
        $directImportRes->assertStatus(201)
            ->assertJsonPath('data.batch.imported_rows', 1)
            ->assertJsonPath('data.batch.error_rows', 1);
        $batchId = $directImportRes->json('data.batch.id');

        $this->withToken($bookerToken)->getJson('/api/v1/lead-import/batches')->assertOk();
        $this->withToken($bookerToken)->getJson("/api/v1/lead-import/batches/{$batchId}")->assertOk();
        $this->withToken($bookerToken)->get("/api/v1/lead-import/batches/{$batchId}/errors?token=" . urlencode($bookerToken))->assertOk();

        // Stateless multi-step preview -> selectSheet -> process
        $csv2 = "Company,Telephone,Town\nGamma Bakery,+1 555 882 1001,Boston\n";
        $previewRes = $this->withToken($bookerToken)->post('/api/v1/lead-import/preview', [
            'import_file' => UploadedFile::fake()->createWithContent('stepped.csv', $csv2),
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Sales Head',
        ])->assertOk();
        $importToken = $previewRes->json('data.import_token');

        $this->withToken($bookerToken)->postJson('/api/v1/lead-import/sheet', [
            'import_token' => $importToken,
            'sheet_name' => $previewRes->json('data.sheets.0'),
        ])->assertOk();

        $this->withToken($bookerToken)->postJson('/api/v1/lead-import/process', [
            'import_token' => $importToken,
            'col_business_name' => 'Company',
            'col_phone' => 'Telephone',
            'col_city' => 'Town',
        ])->assertStatus(201)->assertJsonPath('data.batch.imported_rows', 1);
    }

    public function test_dnc_already_clients_meetings_qualification_rescheduling_pipeline_and_deals(): void
    {
        Http::fake();
        Storage::fake();

        $admin = $this->createAdmin(['name' => 'Sales Head']);
        $booker = $this->createBooker(['name' => 'Alice Booker']);
        $closer = $this->createCloser(['name' => 'Bob Closer']);
        $this->seedCloserSchedule($closer);

        $adminToken = $this->apiLogin($admin);
        $bookerToken = $this->apiLogin($booker);
        $closerToken = $this->apiLogin($closer);

        // 1. DNC add & Admin remove
        $dncLead = Lead::create([
            'business_name' => 'DNC OptOut Inc',
            'phone' => '+15559900001',
            'phone_normalized' => NormalizationService::normalizePhone('+15559900001'),
            'assigned_booker_id' => $booker->id,
            'status' => 'new',
        ]);

        $dncRes = $this->withToken($bookerToken)->postJson('/api/v1/dnc', [
            'lead_id' => $dncLead->id,
            'phone' => '+15559900001',
            'reason' => 'Requested permanent opt-out.',
        ])->assertStatus(201);
        $dncRecordId = $dncRes->json('data.record.id');

        $this->withToken($bookerToken)->getJson('/api/v1/dnc?search=OptOut')->assertOk();
        $this->withToken($bookerToken)->postJson("/api/v1/dnc/{$dncRecordId}/remove", [
            'removal_reason' => 'Booker cannot remove',
        ])->assertStatus(403);

        $this->withToken($adminToken)->postJson("/api/v1/dnc/{$dncRecordId}/remove", [
            'removal_reason' => 'Client called back requesting reactivation.',
        ])->assertOk();

        // 2. Book Meeting, Verify Zoom Link RBAC isolation, Qualify, Disqualify, Reschedule & Record Outcome
        $lead = Lead::create([
            'business_name' => 'Vertex Logistics',
            'phone' => '+15557701234',
            'phone_normalized' => NormalizationService::normalizePhone('+15557701234'),
            'client_name' => 'Sarah Vertex',
            'assigned_booker_id' => $booker->id,
            'status' => 'interested',
        ]);

        $slot = $this->futureSlot();
        $this->withToken($bookerToken)->postJson('/api/v1/meetings/check-availability', $slot)
            ->assertOk()
            ->assertJsonPath('data.available_count', 1);

        $bookRes = $this->withToken($bookerToken)->postJson('/api/v1/meetings', array_merge($slot, [
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'agenda' => 'Enterprise fleet onboarding walkthrough',
        ]));
        $bookRes->assertStatus(201)
            ->assertJsonPath('data.meeting.closer_id', $closer->id)
            ->assertJsonPath('data.meeting.qualification_status', Meeting::QUALIFICATION_PENDING_REVIEW);

        $meetingId = $bookRes->json('data.meeting.id');
        // Set synthetic Zoom URL to verify Booker vs Closer RBAC isolation on /show and /join
        Meeting::whereKey($meetingId)->update(['zoom_join_url' => 'https://zoom.us/j/9988776655']);

        $this->withToken($bookerToken)->getJson("/api/v1/meetings/{$meetingId}")
            ->assertOk()
            ->assertJsonPath('data.meeting.zoom_join_url', null);
        $this->withToken($bookerToken)->getJson("/api/v1/meetings/{$meetingId}/join")->assertStatus(403);

        $this->withToken($closerToken)->getJson("/api/v1/meetings/{$meetingId}")
            ->assertOk()
            ->assertJsonPath('data.meeting.zoom_join_url', 'https://zoom.us/j/9988776655');
        $this->withToken($closerToken)->getJson("/api/v1/meetings/{$meetingId}/join")
            ->assertOk()
            ->assertJsonPath('data.zoom_join_url', 'https://zoom.us/j/9988776655');

        // Meeting Qualification flow (Qualify)
        $this->withToken($closerToken)->getJson('/api/v1/meeting-qualifications')->assertOk();
        $this->withToken($closerToken)->postJson("/api/v1/meetings/{$meetingId}/qualify", [
            'qualification_notes' => 'Strong ICP fit with budget.',
        ])->assertOk()->assertJsonPath('data.qualification_status', Meeting::QUALIFICATION_QUALIFIED);

        // Rescheduling Request -> Admin Suggest Alternative -> Booker Accept
        $nextWeek = Carbon::now('America/New_York')->next(Carbon::TUESDAY)->setTime(10, 0, 0);
        $reschedRes = $this->withToken($bookerToken)->postJson("/api/v1/meetings/{$meetingId}/reschedule", [
            'new_date' => $nextWeek->format('Y-m-d'),
            'new_time' => '10:00',
            'client_timezone' => 'America/New_York',
            'reason' => 'Client CFO asked to shift day.',
        ])->assertStatus(201);
        $reschedId = $reschedRes->json('data.id');

        $altDay = Carbon::now('America/New_York')->next(Carbon::WEDNESDAY)->setTime(11, 0, 0);
        $this->withToken($adminToken)->postJson("/api/v1/rescheduling/{$reschedId}/review", [
            'action' => 'suggest_alternative',
            'admin_notes' => 'Closer free Wednesday 11am.',
            'alt_date' => $altDay->format('Y-m-d'),
            'alt_time' => '11:00',
            'alt_timezone' => 'America/New_York',
        ])->assertOk()->assertJsonPath('data.status', 'admin_suggested_alternative');

        $this->withToken($bookerToken)->postJson("/api/v1/rescheduling/{$reschedId}/respond", [
            'decision' => 'accept',
        ])->assertOk()->assertJsonPath('data.status', 'booker_accepted_alternative');

        // Closer records outcome & schedules a follow-up demo meeting
        $this->withToken($closerToken)->postJson("/api/v1/meetings/{$meetingId}/outcome", [
            'attendance_status' => 'meeting_held',
            'closer_attended' => true,
            'client_attended' => true,
            'outcome' => 'demo_requested',
            'outcome_notes' => 'Great discovery, wants live demo.',
            'next_action' => 'Run technical demo',
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $followUpDay = Carbon::now('America/New_York')->next(Carbon::THURSDAY)->setTime(15, 0, 0);
        $followMeetingRes = $this->withToken($closerToken)->postJson("/api/v1/leads/{$lead->id}/follow-up-meeting", [
            'meeting_date' => $followUpDay->format('Y-m-d'),
            'meeting_time' => '15:00',
            'client_timezone' => 'America/New_York',
            'meeting_type' => 'demo',
            'agenda' => 'Technical product demo',
        ])->assertStatus(201);
        $followMeetingId = $followMeetingRes->json('data.id');

        // Booker cannot cancel another Closer's follow-up meeting they didn't own? Actually cancel allowed for Booker who booked it -> let's test Closer cancelling
        $this->withToken($closerToken)->postJson("/api/v1/meetings/{$followMeetingId}/cancel", [
            'cancellation_reason' => 'Client confirmed purchase without demo.',
        ])->assertOk()->assertJsonPath('data.status', 'cancelled');

        // Urgent Disqualification request + Admin review flow on a second meeting
        $lead2 = Lead::create([
            'business_name' => 'Micro Shop',
            'phone' => '+15557709988',
            'phone_normalized' => NormalizationService::normalizePhone('+15557709988'),
            'assigned_booker_id' => $booker->id,
            'status' => 'interested',
        ]);
        $friday = Carbon::now('America/New_York')->next(Carbon::FRIDAY)->setTime(10, 0, 0);
        $m2 = $this->withToken($bookerToken)->postJson('/api/v1/meetings', [
            'lead_id' => $lead2->id,
            'closer_id' => $closer->id,
            'meeting_date' => $friday->format('Y-m-d'),
            'meeting_time' => '10:00',
            'client_timezone' => 'America/New_York',
        ])->assertStatus(201)->json('data.meeting.id');

        $this->withToken($closerToken)->postJson("/api/v1/meetings/{$m2}/disqualify-request", [
            'disqualification_reason' => 'Lead has zero budget and wrong industry vertical.',
        ])->assertOk()->assertJsonPath('data.qualification_status', Meeting::QUALIFICATION_DISQUALIFICATION_PENDING);

        $this->withToken($adminToken)->postJson("/api/v1/meetings/{$m2}/disqualify-review", [
            'decision' => 'approve',
            'admin_notes' => 'Approved disqualification.',
        ])->assertOk()->assertJsonPath('data.qualification_status', Meeting::QUALIFICATION_DISQUALIFIED);

        // 3. Pipeline & Deal Closures (Submit -> Return -> Resubmit -> Admin Approve -> Already Clients)
        $this->withToken($closerToken)->getJson('/api/v1/pipeline')->assertOk();
        $this->withToken($bookerToken)->getJson('/api/v1/pipeline')->assertStatus(403);

        // Cannot jump directly to deal_won
        $this->withToken($closerToken)->postJson("/api/v1/pipeline/{$lead->id}/stage", [
            'status' => 'deal_won',
        ])->assertStatus(422);

        $this->withToken($closerToken)->postJson("/api/v1/pipeline/{$lead->id}/stage", [
            'status' => 'negotiation',
        ])->assertOk()->assertJsonPath('data.new_status', 'negotiation');

        $dealRes = $this->withToken($closerToken)->post('/api/v1/deals', [
            'lead_id' => $lead->id,
            'deal_title' => 'Vertex Enterprise Annual Contract',
            'services_sold' => 'Enterprise CRM + Onboarding',
            'deal_amount' => 12000,
            'currency' => 'USD',
            'payment_terms' => 'Annual Upfront',
            'documents' => [UploadedFile::fake()->create('contract.pdf', 100, 'application/pdf')],
        ]);
        $dealRes->assertStatus(201)->assertJsonPath('data.status', 'pending_admin');
        $dealId = $dealRes->json('data.id');

        $this->withToken($adminToken)->postJson("/api/v1/deals/{$dealId}/review", [
            'action' => 'return',
            'admin_notes' => 'Please clarify SLA onboarding timeline.',
        ])->assertOk()->assertJsonPath('data.status', 'admin_returned');

        $this->withToken($closerToken)->postJson("/api/v1/deals/{$dealId}/resubmit", [
            'closer_response' => 'Confirmed 14-day onboarding SLA.',
            'deal_amount' => 12500,
            'services_sold' => 'Enterprise CRM + Priority Onboarding',
            'payment_terms' => 'Annual Upfront',
        ])->assertOk()->assertJsonPath('data.status', 'resubmitted');

        $this->withToken($adminToken)->postJson("/api/v1/deals/{$dealId}/review", [
            'action' => 'approve',
            'admin_notes' => 'Approved for onboarding!',
        ])->assertOk()->assertJsonPath('data.status', 'admin_approved');

        // Verify Already Clients listing + Booker denied full contract details
        $alreadyClient = AlreadyClient::where('lead_id', $lead->id)->firstOrFail();
        $this->withToken($bookerToken)->getJson('/api/v1/already-clients')
            ->assertOk()
            ->assertJsonPath('meta.total_approved_revenue', null);
        $this->withToken($bookerToken)->getJson("/api/v1/already-clients/{$alreadyClient->id}")->assertStatus(403);
        $this->withToken($closerToken)->getJson("/api/v1/already-clients/{$alreadyClient->id}")->assertOk();
    }

    public function test_dashboard_performance_leaderboard_targets_achievements_gamification_teamhub_calendar_notifications_reports_users_settings_and_audit(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser();
        $this->seedCloserSchedule($closer);

        $adminToken = $this->apiLogin($admin);
        $bookerToken = $this->apiLogin($booker);

        // Dashboard, Performance & Calendar
        $this->withToken($adminToken)->getJson('/api/v1/dashboard')->assertOk();
        $this->withToken($bookerToken)->getJson('/api/v1/dashboard')->assertOk();
        $this->withToken($adminToken)->getJson('/api/v1/performance')->assertOk();
        $this->withToken($bookerToken)->getJson('/api/v1/performance')->assertOk();
        $this->withToken($bookerToken)->getJson('/api/v1/calendar')->assertOk();

        // Leaderboard & Snapshot
        $this->withToken($bookerToken)->getJson('/api/v1/leaderboard?board=overall&period=monthly')->assertOk();
        $this->withToken($bookerToken)->postJson('/api/v1/leaderboard/snapshot')->assertStatus(403);
        $this->withToken($adminToken)->postJson('/api/v1/leaderboard/snapshot', ['period_type' => 'monthly'])->assertOk();

        // Targets
        $targetRes = $this->withToken($adminToken)->postJson('/api/v1/targets', [
            'title' => 'Monthly Team Bookings',
            'scope_type' => 'role',
            'role_name' => 'booker',
            'metric' => 'meetings_booked',
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_value' => 25,
        ])->assertStatus(201);
        $targetId = $targetRes->json('data.id');

        $this->withToken($bookerToken)->getJson('/api/v1/targets')->assertOk();
        $this->withToken($adminToken)->putJson("/api/v1/targets/{$targetId}", [
            'title' => 'Monthly Team Bookings Updated',
            'target_value' => 30,
            'period_end' => now()->endOfMonth()->toDateString(),
            'status' => 'active',
        ])->assertOk();
        $this->withToken($adminToken)->postJson("/api/v1/targets/{$targetId}/archive")->assertOk();

        // Achievements & Gamification
        $achRes = $this->withToken($adminToken)->getJson('/api/v1/achievements')->assertOk();
        $firstRuleId = $achRes->json('data.all_rules.0.id');
        if ($firstRuleId) {
            $this->withToken($adminToken)->putJson("/api/v1/achievements/rules/{$firstRuleId}", [
                'title' => 'Updated Rule Title',
                'description' => 'Updated milestone rule.',
                'threshold_value' => 10,
                'points' => 150,
                'is_active' => true,
            ])->assertOk();
        }

        $this->withToken($adminToken)->postJson('/api/v1/gamification/seed-defaults')->assertOk();
        $this->withToken($adminToken)->getJson('/api/v1/gamification/settings?role=booker')->assertOk();
        $this->withToken($bookerToken)->getJson('/api/v1/gamification/history')->assertOk();
        $this->withToken($bookerToken)->getJson('/api/v1/gamification/calendar')->assertOk();

        $levelRes = $this->withToken($adminToken)->postJson('/api/v1/gamification/levels', [
            'role_name' => 'booker',
            'name' => 'API Level One',
            'display_order' => 99,
            'metric_key' => 'points_total',
            'threshold_value' => 500,
        ])->assertStatus(201);
        $levelId = $levelRes->json('data.id');

        $this->withToken($adminToken)->putJson("/api/v1/gamification/levels/{$levelId}", [
            'name' => 'API Level Updated',
            'display_order' => 99,
            'metric_key' => 'points_total',
            'threshold_value' => 600,
            'is_active' => true,
        ])->assertOk();
        $this->withToken($adminToken)->deleteJson("/api/v1/gamification/levels/{$levelId}")->assertOk();

        $this->withToken($adminToken)->postJson('/api/v1/gamification/point-rules', [
            'role_name' => 'booker',
            'event_key' => 'logged_call',
            'label' => 'Logged Call Reward',
            'points' => 5,
            'counts_for_streak' => true,
        ])->assertStatus(200);

        $missionRes = $this->withToken($adminToken)->postJson('/api/v1/gamification/missions', [
            'role_name' => 'booker',
            'period_type' => 'daily',
            'title' => 'Dial 10 Today',
            'event_key' => 'logged_call',
            'target_value' => 10,
            'reward_points' => 50,
        ])->assertStatus(201);
        $missionId = $missionRes->json('data.id');

        $this->withToken($bookerToken)->getJson("/api/v1/gamification/missions/{$missionId}")->assertOk();
        $this->withToken($adminToken)->deleteJson("/api/v1/gamification/missions/{$missionId}")->assertOk();

        // Team Hub Announcements
        $annRes = $this->withToken($adminToken)->postJson('/api/v1/team-hub/announcements', [
            'type' => 'announcement',
            'title' => 'Q4 Sprint Kickoff',
            'body' => 'Let us smash the targets this month!',
            'is_pinned' => true,
        ])->assertStatus(201);
        $annId = $annRes->json('data.id');

        $this->withToken($bookerToken)->getJson('/api/v1/team-hub')->assertOk();
        $this->withToken($adminToken)->deleteJson("/api/v1/team-hub/announcements/{$annId}")->assertOk();

        // Notifications
        $testNotifRes = $this->withToken($bookerToken)->postJson('/api/v1/notifications/test', [
            'severity' => 'info',
        ])->assertOk();
        $notifId = $testNotifRes->json('data.notification.id');

        $this->withToken($bookerToken)->getJson('/api/v1/notifications')->assertOk();
        $this->withToken($bookerToken)->getJson('/api/v1/notifications/feed?after_id=0')->assertOk();
        $this->withToken($bookerToken)->getJson('/api/v1/notifications/unread-count')->assertOk();
        $this->withToken($bookerToken)->postJson("/api/v1/notifications/{$notifId}/read")->assertOk();
        $this->withToken($bookerToken)->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->withToken($bookerToken)->getJson('/api/v1/notifications/settings')->assertOk();
        $this->withToken($bookerToken)->postJson('/api/v1/notifications/preferences', [
            'in_app_enabled' => true,
            'sound_enabled' => false,
            'sound_volume' => 40,
            'browser_push_enabled' => false,
        ])->assertOk();

        // Reports & Periodic Reports
        $this->withToken($adminToken)->getJson('/api/v1/reports')->assertOk();
        $this->withToken($bookerToken)->getJson('/api/v1/reports/export?type=deals')->assertStatus(403);
        $this->get('/api/v1/reports/export?type=bookers&token=' . urlencode($bookerToken))->assertOk();
        $this->withToken($adminToken)->postJson('/api/v1/reports/periodic/generate', ['period' => 'daily'])->assertOk();
        $this->withToken($bookerToken)->getJson('/api/v1/reports/periodic')->assertOk();

        // Integrations Hub & Guards
        $this->withToken($adminToken)->getJson('/api/v1/integrations')->assertOk();
        $this->withToken($bookerToken)->postJson('/api/v1/integrations/google/connect')->assertStatus(403);

        // User Management, Schedules, Overrides & Deactivation Token Wipe
        $bookerRoleId = Role::where('name', 'booker')->firstOrFail()->id;
        $newUserRes = $this->withToken($adminToken)->postJson('/api/v1/users', [
            'name' => 'Created API Staff',
            'email' => 'created_staff_' . uniqid() . '@crm.test',
            'role_id' => $bookerRoleId,
            'country' => 'United States',
            'timezone' => 'America/New_York',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertStatus(201);
        $createdUser = User::findOrFail($newUserRes->json('data.id'));
        $createdUserToken = $this->apiLogin($createdUser);

        $this->withToken($adminToken)->getJson('/api/v1/users')->assertOk();
        $this->withToken($adminToken)->getJson("/api/v1/users/{$closer->id}")->assertOk();

        $this->withToken($adminToken)->postJson("/api/v1/users/{$closer->id}/schedules", [
            'schedules' => [
                ['day_of_week' => 1, 'is_working_day' => true, 'start_time' => '09:00', 'end_time' => '18:00'],
            ],
        ])->assertOk();

        $ovrRes = $this->withToken($adminToken)->postJson("/api/v1/users/{$closer->id}/overrides", [
            'date' => now()->addDays(10)->format('Y-m-d'),
            'is_available' => false,
            'reason' => 'Annual leave',
        ])->assertStatus(201);
        $ovrId = $ovrRes->json('data.id');
        $this->withToken($adminToken)->deleteJson("/api/v1/users/{$closer->id}/overrides/{$ovrId}")->assertOk();

        // Deactivate newly created user -> API token immediately revoked
        $this->withToken($adminToken)->putJson("/api/v1/users/{$createdUser->id}", [
            'name' => $createdUser->name,
            'email' => $createdUser->email,
            'country' => $createdUser->country,
            'timezone' => $createdUser->timezone,
            'status' => 'inactive',
        ])->assertOk();
        $this->withToken($createdUserToken)->getJson('/api/v1/auth/me')->assertStatus(401);

        // Settings & Audit Logs
        $this->withToken($adminToken)->getJson('/api/v1/settings')->assertOk();
        $this->withToken($adminToken)->putJson('/api/v1/settings', [
            'company_name' => 'Vertex CRM HQ',
            'company_email' => 'ops@vertex.test',
            'company_timezone' => 'America/New_York',
            'default_currency' => 'USD',
            'default_meeting_duration' => 60,
            'default_work_start' => '09:00',
            'default_work_end' => '17:00',
            'lead_ownership_days' => 60,
            'not_interested_days' => 60,
            'import_max_file_mb' => 15,
            'reminder_24h_enabled' => true,
            'reminder_30m_enabled' => true,
            'achievements_enabled' => true,
            'import_formula_protection' => true,
        ])->assertOk();

        $this->withToken($adminToken)->getJson('/api/v1/audit-logs')->assertOk();
        $this->get('/api/v1/audit-logs/export?token=' . urlencode($adminToken))->assertOk();
        $this->withToken($bookerToken)->getJson('/api/v1/audit-logs')->assertStatus(403);
    }

    public function test_meeting_booker_profile_edit_and_working_schedule_work_across_web_and_api(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker(['timezone' => 'Asia/Karachi']);
        $closer = $this->createCloser(['timezone' => 'America/New_York']);

        $adminToken = $this->apiLogin($admin);
        $bookerToken = $this->apiLogin($booker);
        $bookerRoleId = Role::where('name', 'booker')->firstOrFail()->id;

        // 1. Creating a new Booker via API automatically initializes 7-day default working schedules
        $createRes = $this->withToken($adminToken)->postJson('/api/v1/users', [
            'name' => 'Schedule Test Booker',
            'email' => 'schedule_booker_' . uniqid() . '@crm.test',
            'role_id' => $bookerRoleId,
            'country' => 'Pakistan',
            'timezone' => 'Asia/Karachi',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertStatus(201);
        $newBookerId = (int) $createRes->json('data.id');

        $detailRes = $this->withToken($adminToken)->getJson("/api/v1/users/{$newBookerId}")->assertOk();
        $this->assertCount(7, $detailRes->json('data.schedules'));

        // 2. Existing Booker without persisted rows receives 7-day resolved defaults and accepts schedule + override updates
        $existingBookerShow = $this->withToken($adminToken)->getJson("/api/v1/users/{$booker->id}")->assertOk();
        $this->assertCount(7, $existingBookerShow->json('data.schedules'));

        $this->withToken($adminToken)->postJson("/api/v1/users/{$booker->id}/schedules", [
            'schedules' => [
                [
                    'day_of_week' => 1,
                    'is_working_day' => true,
                    'start_time' => '10:00',
                    'end_time' => '19:00',
                    'break_start_time' => '14:00',
                    'break_end_time' => '15:00',
                ],
                [
                    'day_of_week' => 6,
                    'is_working_day' => true,
                    'start_time' => '11:00',
                    'end_time' => '15:00',
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.schedules.1.start_time', '10:00:00');

        $ovrDate = now()->addDays(5)->format('Y-m-d');
        $ovrRes = $this->withToken($adminToken)->postJson("/api/v1/users/{$booker->id}/overrides", [
            'date' => $ovrDate,
            'is_available' => false,
            'reason' => 'Booker annual leave',
        ])->assertStatus(201);
        $ovrId = $ovrRes->json('data.id');

        // 3. Booker's own /api/v1/profile returns schedules & overrides alongside profile info
        $this->withToken($bookerToken)->getJson('/api/v1/profile')
            ->assertOk()
            ->assertJsonCount(7, 'data.schedules')
            ->assertJsonCount(1, 'data.overrides');

        // 4. Web Team & User Management shows "Edit & Schedule" for Bookers and supports saving schedules/overrides
        $this->actingAs($admin)->get(route('users.index'))
            ->assertOk()
            ->assertSee('Edit &amp; Schedule', false);

        $this->actingAs($admin)->get(route('users.edit', $booker->id))
            ->assertOk()
            ->assertSee('Meeting Booker Weekly Working Schedule');

        $this->actingAs($admin)->post(route('users.schedules', $booker->id), [
            'schedules' => [
                1 => [
                    'day_of_week' => 1,
                    'is_working_day' => 1,
                    'start_time' => '09:30',
                    'end_time' => '18:30',
                ],
            ],
        ])->assertRedirect();

        $this->actingAs($booker)->get(route('profile'))
            ->assertOk()
            ->assertSee('My Working Schedule');

        $this->withToken($adminToken)->deleteJson("/api/v1/users/{$booker->id}/overrides/{$ovrId}")->assertOk();

        // 5. Closer availability remains restricted exclusively to Closers (never leaks Bookers with schedules)
        $availability = app(\App\Services\CloserAvailabilityService::class)
            ->getAllClosersWithAvailability(now('UTC')->addDay()->setTime(15, 0), 60, 'UTC', 'UTC');
        $this->assertFalse($availability->contains(fn($row) => (int) $row['closer_id'] === (int) $booker->id));
        $this->assertTrue($availability->contains(fn($row) => (int) $row['closer_id'] === (int) $closer->id));
    }
}
