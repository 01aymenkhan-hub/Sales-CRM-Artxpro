<?php

namespace Tests\Feature;

use App\Models\CallingBoardColumn;
use App\Models\CrmNotification;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadImportBatch;
use App\Models\Meeting;
use App\Models\UserCalendarConnection;
use App\Models\UserWorkingSchedule;
use App\Services\GoogleCalendarService;
use App\Services\NormalizationService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BookerWorkflowUpgradeTest extends TestCase
{
    public function test_import_with_only_required_fields_saves_sources_preserves_phone_text_and_reports_row_errors(): void
    {
        $booker = $this->createBooker();

        // CSV where ONLY Business Name and Phone Number are required; City/Area/Category are optional
        // Includes valid international prefix (+), leading-zero local phone, optional blank fields, and rows missing Business Name or Phone
        $csv = "Business Name,Phone No.,City,Area,Campaign/Category\n"
            . "Alpha Driving School,+44 7911 123456,London,Camden,Driving School\n"
            . "Beta Electronics,03001234567,,,\n"
            . ",+1 312 555 0101,Chicago,Downtown,Electronics\n"
            . "Missing Phone Co,,Chicago,Loop,Electronics\n";

        $file = UploadedFile::fake()->createWithContent('required_only.csv', $csv);

        // Confirm direct import fails server-side if required source dropdowns are missing
        $missingSources = $this->actingAs($booker)->post(route('leads.import.direct'), [
            'import_file' => $file,
        ]);
        $missingSources->assertSessionHasErrors(['source_of_lead', 'source_of_person']);

        // Now upload directly in 1 click with required Source of Lead & Source of Person
        $file2 = UploadedFile::fake()->createWithContent('required_only.csv', $csv);
        $directRes = $this->actingAs($booker)->post(route('leads.import.direct'), [
            'import_file' => $file2,
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Owner',
        ]);
        $directRes->assertRedirect();

        $batch = LeadImportBatch::latest()->first();
        $this->assertEquals(4, $batch->total_rows);
        $this->assertEquals(2, $batch->imported_rows);
        $this->assertEquals(2, $batch->error_rows);
        $this->assertEquals('LinkedIn', $batch->source_of_lead);
        $this->assertEquals('Owner', $batch->source_of_person);

        // Both valid rows saved with exact text phone numbers & both sources (blank optional fields accepted)
        $this->assertDatabaseHas('leads', [
            'business_name' => 'Alpha Driving School',
            'phone' => '+44 7911 123456',
            'city' => 'London',
            'location' => 'Camden',
            'industry' => 'Driving School',
            'country' => null,
            'email' => null,
            'website' => null,
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Owner',
            'assigned_booker_id' => $booker->id,
        ]);
        $this->assertDatabaseHas('leads', [
            'business_name' => 'Beta Electronics',
            'phone' => '03001234567',
            'city' => null,
            'location' => null,
            'industry' => null,
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Owner',
        ]);

        // Row-level errors captured cleanly for missing Business Name & Phone Number
        $errorMessages = $batch->rows()->where('status', 'error')->pluck('failure_reason')->implode(' | ');
        $this->assertStringContainsString('Business Name', $errorMessages);
        $this->assertStringContainsString('Phone Number', $errorMessages);
    }

    public function test_booker_lead_list_category_and_date_filters_work_together_with_all_four_sort_options(): void
    {
        $booker = $this->createBooker(['timezone' => 'UTC']);
        $otherBooker = $this->createBooker(['timezone' => 'UTC']);

        $targetDate = Carbon::parse('2026-12-03 10:00:00', 'UTC');
        $olderDate = Carbon::parse('2026-11-20 10:00:00', 'UTC');

        $leadA = Lead::create([
            'business_name' => 'Zebra Driving',
            'phone' => '+441111111111',
            'phone_normalized' => '441111111111',
            'location' => 'Westminster',
            'city' => 'Manchester',
            'country' => 'United Kingdom',
            'industry' => 'Driving School',
            'assigned_booker_id' => $booker->id,
            'status' => 'new',
        ]);
        $leadA->forceFill(['created_at' => $targetDate])->save();

        $leadB = Lead::create([
            'business_name' => 'Alpha Electronics',
            'phone' => '+923001111111',
            'phone_normalized' => '923001111111',
            'location' => 'Clifton',
            'city' => 'Karachi',
            'country' => 'Pakistan',
            'industry' => 'Electronics',
            'assigned_booker_id' => $booker->id,
            'status' => 'new',
        ]);
        $leadB->forceFill(['created_at' => $targetDate->copy()->addMinutes(5)])->save();

        $leadC = Lead::create([
            'business_name' => 'Midtown Driving',
            'phone' => '+13125550199',
            'phone_normalized' => '13125550199',
            'location' => 'Astoria',
            'city' => 'Atlanta',
            'country' => 'Canada',
            'industry' => 'Driving School',
            'assigned_booker_id' => $booker->id,
            'status' => 'new',
        ]);
        $leadC->forceFill(['created_at' => $targetDate->copy()->addMinutes(10)])->save();

        // Older lead (excluded when filtering by 2026-12-03)
        $oldLead = Lead::create([
            'business_name' => 'Old Driving Co',
            'phone' => '+13125550200',
            'phone_normalized' => '13125550200',
            'location' => 'Bronx',
            'city' => 'New York',
            'country' => 'United States',
            'industry' => 'Driving School',
            'assigned_booker_id' => $booker->id,
            'status' => 'new',
        ]);
        $oldLead->forceFill(['created_at' => $olderDate])->save();

        // Another booker's category must NOT leak into Booker's dynamic Category filter
        Lead::create([
            'business_name' => 'Other Booker Jewelry',
            'phone' => '+13125550201',
            'phone_normalized' => '13125550201',
            'location' => 'SoHo',
            'city' => 'New York',
            'country' => 'United States',
            'industry' => 'Luxury Jewelry',
            'assigned_booker_id' => $otherBooker->id,
            'status' => 'new',
        ]);

        // 1. Dynamic categories populated strictly from Booker's own leads, and Sort By options appear in exact order
        $indexRes = $this->actingAs($booker)->get(route('leads.index'));
        $indexRes->assertStatus(200);
        $indexRes->assertSee('Driving School');
        $indexRes->assertSee('Electronics');
        $indexRes->assertDontSee('Luxury Jewelry');
        $indexRes->assertSeeInOrder(['Area', 'City', 'Country', 'Industry']);

        // 2. Category + Date combined filter
        $filtered = $this->actingAs($booker)->get(route('leads.index', [
            'category' => 'Driving School',
            'date' => '2026-12-03',
        ]));
        $filtered->assertStatus(200);
        $filtered->assertSee('Zebra Driving');
        $filtered->assertSee('Midtown Driving');
        $filtered->assertDontSee('Alpha Electronics');
        $filtered->assertDontSee('Old Driving Co');

        // 3. All 4 Sort By options applied to filtered Date results (2026-12-03)
        // Area: Astoria (Midtown Driving) -> Clifton (Alpha Electronics) -> Westminster (Zebra Driving)
        $this->actingAs($booker)->get(route('leads.index', ['date' => '2026-12-03', 'sort_by' => 'area']))
            ->assertSeeInOrder(['Midtown Driving', 'Alpha Electronics', 'Zebra Driving']);

        // City: Atlanta (Midtown Driving) -> Karachi (Alpha Electronics) -> Manchester (Zebra Driving)
        $this->actingAs($booker)->get(route('leads.index', ['date' => '2026-12-03', 'sort_by' => 'city']))
            ->assertSeeInOrder(['Midtown Driving', 'Alpha Electronics', 'Zebra Driving']);

        // Country: Canada (Midtown Driving) -> Pakistan (Alpha Electronics) -> United Kingdom (Zebra Driving)
        $this->actingAs($booker)->get(route('leads.index', ['date' => '2026-12-03', 'sort_by' => 'country']))
            ->assertSeeInOrder(['Midtown Driving', 'Alpha Electronics', 'Zebra Driving']);

        // Industry (Campaign/Category): Driving School -> Electronics
        $this->actingAs($booker)->get(route('leads.index', ['date' => '2026-12-03', 'sort_by' => 'industry']))
            ->assertSeeInOrder(['Midtown Driving', 'Zebra Driving', 'Alpha Electronics']);
    }

    public function test_calling_board_defaults_card_move_activity_history_sync_and_not_interested_rule(): void
    {
        $booker = $this->createBooker(['name' => 'Ben Booker']);
        $otherBooker = $this->createBooker(['name' => 'Sam Other']);

        $lead = Lead::create([
            'business_name' => 'Swift Motors',
            'phone' => '+44 7700 900123',
            'phone_normalized' => NormalizationService::normalizePhone('+44 7700 900123'),
            'city' => 'London',
            'location' => 'Soho',
            'industry' => 'Automotive',
            'assigned_booker_id' => $booker->id,
            'status' => 'new',
        ]);

        // 1. Default 8 columns appear in exact order; lead without calling_column_id appears in New Leads
        $boardRes = $this->actingAs($booker)->get(route('calling_board.index'));
        $boardRes->assertStatus(200);
        $boardRes->assertSeeInOrder([
            'New Leads',
            'Interested',
            'Not Interested',
            'Call Failed',
            'VM',
            'Email',
            'Send Proposal',
            'Book Meeting',
        ]);
        $boardRes->assertSee('Swift Motors');
        $boardRes->assertSee('data-copy-phone="+44 7700 900123"', false);
        $boardRes->assertDontSee('Import Leads');
        $boardRes->assertDontSee('Lead List');
        $boardRes->assertSeeInOrder(['Area', 'City', 'Country', 'Source of Lead', 'Industry']);

        // Calling Board Source of Lead filter & Sort By (Area / City / Country / Source of Lead)
        Lead::create([
            'business_name' => 'Alpha Area Motors',
            'phone' => '+44 7700 900124',
            'phone_normalized' => '447700900124',
            'city' => 'Birmingham',
            'location' => 'Aston',
            'country' => 'Australia',
            'industry' => 'Automotive',
            'source_of_lead' => 'Google',
            'assigned_booker_id' => $booker->id,
            'status' => 'new',
        ]);
        Lead::create([
            'business_name' => 'Zulu Area Motors',
            'phone' => '+44 7700 900125',
            'phone_normalized' => '447700900125',
            'city' => 'York',
            'location' => 'Zetland',
            'country' => 'United Kingdom',
            'industry' => 'Automotive',
            'source_of_lead' => 'Facebook',
            'assigned_booker_id' => $booker->id,
            'status' => 'new',
        ]);

        $this->actingAs($booker)->get(route('calling_board.index', ['source_of_lead' => 'Google']))
            ->assertStatus(200)
            ->assertSee('Alpha Area Motors')
            ->assertDontSee('Zulu Area Motors');

        $this->actingAs($booker)->get(route('calling_board.index', ['sort_by' => 'area']))
            ->assertSeeInOrder(['Alpha Area Motors', 'Swift Motors', 'Zulu Area Motors']);

        $this->actingAs($booker)->get(route('calling_board.index', ['sort_by' => 'country']))
            ->assertSeeInOrder(['Alpha Area Motors', 'Zulu Area Motors']);

        $this->actingAs($booker)->get(route('calling_board.index', ['sort_by' => 'source_of_lead']))
            ->assertSeeInOrder(['Zulu Area Motors', 'Alpha Area Motors']);

        // Closers remain restricted from Booker Calling Board
        $closer = $this->createCloser();
        $this->actingAs($closer)->get(route('calling_board.index'))->assertStatus(403);

        $interestedCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_INTERESTED);
        $notInterestedCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_NOT_INTERESTED);
        $bookMeetingCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_BOOK_MEETING);

        // 2. Unauthorized Booker cannot move another Booker's lead (triggers client revert on 403)
        $this->actingAs($otherBooker)->postJson(route('calling_board.lead.move', $lead->id), [
            'column_id' => $interestedCol->id,
        ])->assertStatus(403);

        // 3. Booker drags lead from New Leads -> Interested: persisted immediately + activity records prev/new/Booker/date/time
        $moveRes = $this->actingAs($booker)->postJson(route('calling_board.lead.move', $lead->id), [
            'column_id' => $interestedCol->id,
        ]);
        $moveRes->assertStatus(200)->assertJsonPath('success', true);

        $lead->refresh();
        $this->assertEquals($interestedCol->id, $lead->calling_column_id);
        $this->assertEquals('interested', $lead->status);

        // Refresh board and confirm card persists in Interested column
        $refreshedBoard = $this->actingAs($booker)->get(route('calling_board.index'));
        $refreshedBoard->assertStatus(200);
        $refreshedBoard->assertSee('data-lead-id="' . $lead->id . '"', false);
        $refreshedBoard->assertSee('data-column-id="' . $interestedCol->id . '"', false);

        $activity = $lead->contactActivities()->latest()->first();
        $this->assertNotNull($activity);
        $this->assertEquals('status_change', $activity->activity_type);
        $this->assertEquals($booker->id, $activity->user_id);
        $this->assertStringContainsString('New Leads', $activity->notes);
        $this->assertStringContainsString('Interested', $activity->notes);
        $this->assertStringContainsString('Ben Booker', $activity->notes);
        $this->assertNotNull($activity->contact_date);

        // 4. Moving to Not Interested enforces existing 2-month restriction and blocks subsequent Book Meeting move
        $this->actingAs($booker)->postJson(route('calling_board.lead.move', $lead->id), [
            'column_id' => $notInterestedCol->id,
        ])->assertStatus(200);

        $lead->refresh();
        $this->assertEquals('not_interested', $lead->status);
        $this->assertTrue($lead->isUnderNotInterestedRestriction());

        $blockedRes = $this->actingAs($booker)->postJson(route('calling_board.lead.move', $lead->id), [
            'column_id' => $bookMeetingCol->id,
        ]);
        $blockedRes->assertStatus(422)->assertJsonPath('success', false);
        $this->assertEquals($notInterestedCol->id, $lead->fresh()->calling_column_id);

        // 5. Add to DNC from Calling Board detail sidebar (reuses Global DNC endpoint & RBAC)
        $boardRes->assertSee('Add to DNC');
        $this->actingAs($otherBooker)->postJson(route('dnc.store'), [
            'lead_id' => $lead->id,
            'phone' => $lead->phone,
            'business_name' => $lead->business_name,
            'reason' => 'Unauthorized attempt by other booker',
        ])->assertStatus(403);

        $dncRes = $this->actingAs($booker)->postJson(route('dnc.store'), [
            'lead_id' => $lead->id,
            'phone' => $lead->phone,
            'business_name' => $lead->business_name,
            'reason' => 'Customer explicitly requested Do Not Call',
        ]);
        $dncRes->assertStatus(201)->assertJsonPath('success', true);
        $this->assertEquals('dnc', $lead->fresh()->status);
        $this->assertDatabaseHas('dnc_records', [
            'lead_id' => $lead->id,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_add_rename_reorder_columns_while_preserving_assignments_and_system_actions(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();

        $interestedCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_INTERESTED);
        $bookMeetingCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_BOOK_MEETING);

        $lead = Lead::create([
            'business_name' => 'Apex Dental',
            'phone' => '+1 312 555 0144',
            'phone_normalized' => '13125550144',
            'assigned_booker_id' => $booker->id,
            'calling_column_id' => $interestedCol->id,
            'status' => 'interested',
        ]);

        // Booker cannot manage columns
        $this->actingAs($booker)->postJson(route('calling_board.columns.store'), ['name' => 'Sneaky'])->assertStatus(403);
        $this->actingAs($booker)->putJson(route('calling_board.columns.update', $interestedCol->id), ['name' => 'Hacked'])->assertStatus(403);

        // Admin adds a custom column
        $addRes = $this->actingAs($admin)->postJson(route('calling_board.columns.store'), [
            'name' => 'WhatsApp Follow-up',
            'color' => 'teal',
        ]);
        $addRes->assertStatus(201)->assertJsonPath('column.name', 'WhatsApp Follow-up');
        $customColId = $addRes->json('column.id');

        // Admin renames Interested -> "Warm & Interested" and Book Meeting -> "Ready to Schedule"
        $this->actingAs($admin)->putJson(route('calling_board.columns.update', $interestedCol->id), [
            'name' => 'Warm & Interested',
        ])->assertStatus(200)->assertJsonPath('column.system_key', 'interested');

        $this->actingAs($admin)->putJson(route('calling_board.columns.update', $bookMeetingCol->id), [
            'name' => 'Ready to Schedule',
        ])->assertStatus(200)->assertJsonPath('column.system_key', 'book_meeting');

        // Existing lead assignment preserved & panel payload still reports system_key === 'interested'
        $lead->refresh();
        $this->assertEquals($interestedCol->id, $lead->calling_column_id);
        $panelRes = $this->actingAs($booker)->getJson(route('calling_board.lead.show', $lead->id));
        $panelRes->assertStatus(200)
            ->assertJsonPath('column.name', 'Warm & Interested')
            ->assertJsonPath('column.system_key', 'interested');

        // Admin reorders columns
        $allIds = CallingBoardColumn::ordered()->pluck('id')->all();
        $reordered = array_merge([$customColId], array_values(array_diff($allIds, [$customColId])));
        $this->actingAs($admin)->postJson(route('calling_board.columns.reorder'), [
            'order' => $reordered,
        ])->assertStatus(200);
        $this->assertEquals($customColId, CallingBoardColumn::ordered()->first()->id);
    }

    public function test_interested_panel_saves_response_callback_document_link_notes_and_book_meeting_panel_books_meeting(): void
    {
        Storage::fake('local');

        $admin = $this->createAdmin(['timezone' => 'UTC']);
        $booker = $this->createBooker(['timezone' => 'UTC']);
        $closer = $this->createCloser(['timezone' => 'UTC']);

        // Seed standard Mon-Fri working schedule for the Closer
        foreach ([1, 2, 3, 4, 5] as $dayOfWeek) {
            UserWorkingSchedule::create([
                'user_id' => $closer->id,
                'day_of_week' => $dayOfWeek,
                'is_working_day' => true,
                'start_time' => '08:00:00',
                'end_time' => '18:00:00',
            ]);
        }

        $interestedCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_INTERESTED);
        $bookMeetingCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_BOOK_MEETING);

        $lead = Lead::create([
            'business_name' => 'Horizon Driving School',
            'phone' => '+44 7911 888999',
            'phone_normalized' => '447911888999',
            'email' => 'owner@horizondriving.co.uk',
            'city' => 'London',
            'location' => 'Camden',
            'industry' => 'Driving School',
            'assigned_booker_id' => $booker->id,
            'calling_column_id' => $interestedCol->id,
            'status' => 'interested',
        ]);

        // 1. Save Interested details from right-side panel (response + callback + document upload + link + notes)
        $callbackTime = now()->addDays(2)->setTime(14, 30)->format('Y-m-d\TH:i');
        $pdf = UploadedFile::fake()->create('company_profile.pdf', 120, 'application/pdf');

        $intRes = $this->actingAs($booker)->post(route('calling_board.lead.interested', $lead->id), [
            'customer_response' => 'Wants custom multi-branch pricing and a callback Thursday afternoon.',
            'callback_at' => $callbackTime,
            'document' => $pdf,
            'document_link' => 'https://docs.example.com/horizon-brief',
            'notes' => 'Decision maker is Sarah.',
        ], ['Accept' => 'application/json']);

        $intRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('lead.customer_response', 'Wants custom multi-branch pricing and a callback Thursday afternoon.')
            ->assertJsonPath('lead.document_link', 'https://docs.example.com/horizon-brief')
            ->assertJsonPath('lead.notes', 'Decision maker is Sarah.');

        $lead->refresh();
        $this->assertNotNull($lead->next_follow_up_date);
        $this->assertDatabaseHas('follow_ups', [
            'lead_id' => $lead->id,
            'task_type' => 'call',
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('documents', [
            'lead_id' => $lead->id,
            'original_name' => 'company_profile.pdf',
            'uploaded_by' => $booker->id,
        ]);

        // 2. Move card to Book Meeting & submit actual Book Meeting form via AJAX from side panel
        $this->actingAs($booker)->postJson(route('calling_board.lead.move', $lead->id), [
            'column_id' => $bookMeetingCol->id,
        ])->assertStatus(200);

        $meetingDate = $this->nextWeekdayDate();
        $bookRes = $this->actingAs($booker)->postJson(route('meetings.store'), [
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'meeting_date' => $meetingDate,
            'meeting_time' => '11:00',
            'client_timezone' => 'UTC',
            'agenda' => 'Driving School Discovery Call',
            'notes' => 'Booked straight from Calling Board side panel',
        ]);

        $bookRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('meeting.can_join', false)
            ->assertJsonMissingPath('meeting.join_url');

        $meeting = Meeting::where('lead_id', $lead->id)->first();
        $this->assertNotNull($meeting);
        $this->assertEquals($closer->id, $meeting->closer_id);
        $this->assertEquals($booker->id, $meeting->booked_by_id);

        // Booking notifications delivered to Closer, Sales Head (Admin), and Booker (without join links)
        $this->assertDatabaseHas('crm_notifications', ['user_id' => $closer->id, 'type' => 'meeting_booked']);
        $this->assertDatabaseHas('crm_notifications', ['user_id' => $admin->id, 'type' => 'meeting_booked']);
        $this->assertDatabaseHas('crm_notifications', ['user_id' => $booker->id, 'type' => 'meeting_booked']);
    }

    public function test_meeting_join_access_restricted_to_assigned_closer_and_sales_head_across_ui_api_google_calendar_and_notifications(): void
    {
        $admin = $this->createAdmin(['timezone' => 'UTC']);
        $booker = $this->createBooker(['timezone' => 'UTC']);
        $assignedCloser = $this->createCloser(['timezone' => 'UTC']);
        $otherCloser = $this->createCloser(['timezone' => 'UTC']);

        $lead = Lead::create([
            'business_name' => 'Secret Zoom Corp',
            'phone' => '+1 555 901 2233',
            'phone_normalized' => '15559012233',
            'email' => 'client@secretzoom.com',
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $assignedCloser->id,
            'status' => 'meeting_scheduled',
        ]);

        $secretJoinUrl = 'https://zoom.us/j/99887766554?pwd=ConfidentialMeetingToken123';
        $meeting = Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $assignedCloser->id,
            'sales_head_id' => $admin->id,
            'title' => 'First Consultation with Secret Zoom Corp',
            'agenda' => 'Discovery',
            'scheduled_start_utc' => now()->addDays(2),
            'scheduled_end_utc' => now()->addDays(2)->addHour(),
            'duration_minutes' => 60,
            'client_timezone' => 'UTC',
            'closer_timezone' => 'UTC',
            'status' => 'confirmed',
            'is_first_meeting' => true,
            'zoom_join_url' => $secretJoinUrl,
            'zoom_start_url' => 'https://zoom.us/s/99887766554?zak=HostSecret',
        ]);

        // 1. Server-side join route: Booker & unassigned Closer receive 403; Assigned Closer & Admin redirect to Zoom!
        $this->actingAs($booker)->get(route('meetings.join', $meeting->id))->assertStatus(403);
        $this->actingAs($otherCloser)->get(route('meetings.join', $meeting->id))->assertStatus(403);
        $this->actingAs($assignedCloser)->get(route('meetings.join', $meeting->id))->assertRedirect($secretJoinUrl);
        $this->actingAs($admin)->get(route('meetings.join', $meeting->id))->assertRedirect($secretJoinUrl);

        // 2. Booker-facing UI & Calling Board API NEVER expose the Zoom join URL or join button
        $bookerShow = $this->actingAs($booker)->get(route('meetings.show', $meeting->id));
        $bookerShow->assertStatus(200)
            ->assertSee('Secret Zoom Corp')
            ->assertSee('Confirmed')
            ->assertDontSee($secretJoinUrl)
            ->assertDontSee('Join Zoom Call');

        $this->actingAs($booker)->get(route('meetings.index'))
            ->assertStatus(200)
            ->assertDontSee($secretJoinUrl)
            ->assertDontSee(route('meetings.join', $meeting->id));

        $this->actingAs($booker)->get(route('calendar.index'))
            ->assertStatus(200)
            ->assertDontSee($secretJoinUrl)
            ->assertDontSee('Join Zoom');

        $this->actingAs($booker)->get(route('leads.show', $lead->id))
            ->assertStatus(200)
            ->assertDontSee($secretJoinUrl)
            ->assertDontSee('Join Zoom Meeting');

        $boardLeadJson = $this->actingAs($booker)->getJson(route('calling_board.lead.show', $lead->id));
        $boardLeadJson->assertStatus(200)
            ->assertJsonPath('meetings.0.can_join', false)
            ->assertJsonMissingPath('meetings.0.join_url');
        $this->assertStringNotContainsString($secretJoinUrl, $boardLeadJson->getContent());

        // 3. Assigned Closer and Sales Head (Admin) DO see Join Zoom Call
        $this->actingAs($assignedCloser)->get(route('meetings.show', $meeting->id))
            ->assertStatus(200)
            ->assertSee('Join Zoom Call');

        $this->actingAs($admin)->get(route('meetings.show', $meeting->id))
            ->assertStatus(200)
            ->assertSee('Join Zoom Call');

        // 4. Google Calendar Sync: Closer & Sales Head sync preserves Zoom URL + Client invite; Bookers use in-app CRM Calendar (not synced to Google)
        foreach ([$assignedCloser, $booker] as $u) {
            UserCalendarConnection::create([
                'user_id' => $u->id,
                'provider' => 'google',
                'google_email' => $u->email,
                'calendar_id' => 'primary',
                'access_token' => 'fake-access-token-' . $u->id,
                'refresh_token' => 'fake-refresh-token-' . $u->id,
                'token_expires_at' => now()->addHour(),
            ]);
        }

        $capturedRequests = [];
        Http::fake(function ($request) use (&$capturedRequests) {
            $capturedRequests[] = [
                'token' => $request->header('Authorization')[0] ?? '',
                'body' => $request->data(),
            ];
            return Http::response(['id' => 'evt_' . count($capturedRequests)], 200);
        });

        app(GoogleCalendarService::class)->syncMeeting($meeting);

        $closerReq = collect($capturedRequests)->first(fn($r) => str_contains($r['token'], 'fake-access-token-' . $assignedCloser->id));
        $bookerReq = collect($capturedRequests)->first(fn($r) => str_contains($r['token'], 'fake-access-token-' . $booker->id));

        $this->assertNotNull($closerReq);
        $this->assertNull($bookerReq); // Bookers use the built-in CRM Calendar, never Google Calendar
        // Attendee event preserves client invitation flow + Zoom URL for Closer/Sales Head/Client
        $this->assertStringContainsString($secretJoinUrl, $closerReq['body']['description']);
        $this->assertTrue(collect($closerReq['body']['attendees'] ?? [])->contains('email', 'client@secretzoom.com'));

        // 5. Booker notification contains schedule confirmation without join URL
        $bookerNotifs = CrmNotification::where('user_id', $booker->id)->get();
        foreach ($bookerNotifs as $n) {
            $this->assertStringNotContainsString($secretJoinUrl, (string) $n->message);
            $this->assertStringNotContainsString($secretJoinUrl, json_encode($n->data));
        }
    }

    protected function nextWeekdayDate(): string
    {
        $d = now()->addDays(2);
        while ($d->isWeekend()) {
            $d->addDay();
        }
        return $d->format('Y-m-d');
    }
}
