<?php

namespace Tests\Feature;

use App\Models\CallingBoardColumn;
use App\Models\ContactActivity;
use App\Models\CrmNotification;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadImportBatch;
use App\Models\LeadPhone;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\MeetingOutcome;
use App\Models\PerformanceReport;
use App\Models\ReschedulingRequest;
use App\Models\SystemSetting;
use App\Models\UserCalendarConnection;
use App\Models\UserScheduleOverride;
use App\Models\UserWorkingSchedule;
use App\Services\GoogleCalendarService;
use App\Services\NormalizationService;
use App\Services\PerformanceReportService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class WorkspaceAndReportingUpgradeTest extends TestCase
{
    public function test_direct_one_click_import_with_minimal_fields_optional_fields_within_file_and_secondary_phone_duplicates(): void
    {
        $bookerA = $this->createBooker(['name' => 'Booker Alpha']);
        $bookerB = $this->createBooker(['name' => 'Booker Beta']);

        // 1. Direct 1-click import page shows file picker, Source selectors, and single Import Leads button
        $this->actingAs($bookerA)->get(route('leads.import'))
            ->assertStatus(200)
            ->assertSee('Import Leads')
            ->assertSee('Source of Lead')
            ->assertSee('Source of Person')
            ->assertSee(route('leads.import.direct'), false);

        // 2. Booker A imports minimal CSV (ONLY Business Name & Phone Number) in 1 click — no mapping or confirmation screen
        $minimalCsv = "Business Name,Phone Number\n"
            . "Minimal Bakery,+44 7700 900111\n"
            . "Minimal Bakery DupInFile,447700900111\n"
            . "Invalid No Phone,\n"
            . "Too Short Phone,123\n";

        $file1 = UploadedFile::fake()->createWithContent('minimal.csv', $minimalCsv);
        $res1 = $this->actingAs($bookerA)->post(route('leads.import.direct'), [
            'import_file' => $file1,
            'source_of_lead' => 'Google',
            'source_of_person' => 'Myself',
        ]);
        $res1->assertRedirect();

        $batch1 = LeadImportBatch::latest()->first();
        $this->assertEquals(4, $batch1->total_rows);
        $this->assertEquals(1, $batch1->imported_rows);
        $this->assertEquals(1, $batch1->duplicate_rows); // Within-file normalized duplicate
        $this->assertEquals(2, $batch1->error_rows);     // Missing phone + too short phone

        $leadA = Lead::where('business_name', 'Minimal Bakery')->firstOrFail();
        $this->assertEquals('Google', $leadA->source_of_lead);
        $this->assertEquals('Myself', $leadA->source_of_person);
        $this->assertEquals($bookerA->id, $leadA->assigned_booker_id);

        // Batch result page shows Imported, Duplicates, and Invalid counts clearly
        $this->actingAs($bookerA)->get(route('leads.import.batch', $batch1->id))
            ->assertStatus(200)
            ->assertSee('Imported')
            ->assertSee('Duplicates')
            ->assertSee('Invalid');

        // 3. Booker A moves lead to Interested and saves Client Name + an additional secondary phone number
        $interestedCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_INTERESTED);
        $this->actingAs($bookerA)->postJson(route('calling_board.lead.move', $leadA->id), [
            'column_id' => $interestedCol->id,
        ])->assertStatus(200);

        $intRes = $this->actingAs($bookerA)->postJson(route('calling_board.lead.interested', $leadA->id), [
            'client_name' => 'Sarah Connor',
            'additional_phones' => ['+44 7911 555666', '03009998877'],
            'customer_response' => 'Interested in enterprise plan, shared personal mobile too.',
        ]);
        $intRes->assertStatus(200)
            ->assertJsonPath('lead.client_name', 'Sarah Connor')
            ->assertJsonCount(2, 'lead.additional_phones');

        $this->assertDatabaseHas('lead_phones', [
            'lead_id' => $leadA->id,
            'phone_normalized' => NormalizationService::normalizePhone('+44 7911 555666'),
        ]);

        // 4. Booker B uploads an XLSX file containing optional fields + Booker A's SECONDARY number formatted differently
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['Business Name', 'Phone Number', 'City', 'Area', 'Campaign/Category', 'Country', 'Email Address', 'Website Link', 'Client Name'],
            ['Steal Secondary Number Co', '447911555666', 'London', 'Soho', 'Driving School', 'UK', 'steal@test.com', 'https://steal.test', 'Evil Contact'],
            ['Fresh Optional Lead Co', '+1 (312) 555-7788', 'Chicago', 'Loop', 'Electronics', 'USA', 'fresh@optional.test', 'https://optional.test', 'Jane Smith'],
        ], null, 'A1');

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'direct_xlsx_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpXlsx);
        $uploadedXlsx = new UploadedFile($tmpXlsx, 'optional_and_dup.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $res2 = $this->actingAs($bookerB)->post(route('leads.import.direct'), [
            'import_file' => $uploadedXlsx,
            'source_of_lead' => 'Facebook',
            'source_of_person' => 'Sales Head',
        ]);
        $res2->assertRedirect();
        @unlink($tmpXlsx);

        $batch2 = LeadImportBatch::orderByDesc('id')->first();
        $this->assertEquals(2, $batch2->total_rows);
        $this->assertEquals(1, $batch2->imported_rows);
        $this->assertEquals(1, $batch2->duplicate_rows); // Caught Booker A's secondary phone!
        $this->assertEquals(0, $batch2->error_rows);

        $dupRow = $batch2->rows()->where('status', 'duplicate')->first();
        $this->assertStringContainsString('secondary phone', strtolower($dupRow->failure_reason));
        $this->assertStringContainsString('Booker Alpha', $dupRow->failure_reason);

        $freshLead = Lead::where('business_name', 'Fresh Optional Lead Co')->firstOrFail();
        $this->assertEquals('Chicago', $freshLead->city);
        $this->assertEquals('Loop', $freshLead->location);
        $this->assertEquals('Electronics', $freshLead->industry);
        $this->assertEquals('Facebook', $freshLead->source_of_lead);
        $this->assertEquals('Sales Head', $freshLead->source_of_person);
        $this->assertEquals('Jane Smith', $freshLead->client_name);

        // 5. Server-side check also blocks Booker B from adding Booker A's primary OR secondary phone as an additional number
        $this->actingAs($bookerB)->postJson(route('calling_board.lead.interested', $freshLead->id), [
            'client_name' => 'Jane Smith',
            'additional_phones' => ['+44 (7911) 555-666'], // Matches Booker A's secondary number!
            'customer_response' => 'Trying to attach duplicate number.',
        ])->assertStatus(422);

        $this->actingAs($bookerB)->postJson(route('calling_board.lead.interested', $freshLead->id), [
            'client_name' => 'Jane Smith',
            'additional_phones' => ['+44 7700 900111'], // Matches Booker A's primary number!
            'customer_response' => 'Trying to attach duplicate primary number.',
        ])->assertStatus(422);
    }

    public function test_calling_board_list_view_full_preview_and_book_meeting_status_lock(): void
    {
        $booker = $this->createBooker(['name' => 'Ben Caller']);

        $newCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_NEW_LEADS);
        $interestedCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_INTERESTED);
        $bookMeetingCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_BOOK_MEETING);

        $lead = Lead::create([
            'business_name' => 'Apex Logistics Ltd',
            'phone' => '+44 7700 900321',
            'phone_normalized' => '447700900321',
            'assigned_booker_id' => $booker->id,
            'calling_column_id' => $newCol->id,
            'status' => 'new',
        ]);

        // 1. Both Board View & List View render identical lead, copyable phone, status controls, and Full Preview controls
        $boardHtml = $this->actingAs($booker)->get(route('calling_board.index', ['view' => 'board']));
        $boardHtml->assertStatus(200)
            ->assertSee('View Board')
            ->assertSee('View List')
            ->assertSee('Full Preview')
            ->assertSee('Exit Full Preview')
            ->assertSee('Apex Logistics Ltd')
            ->assertSee('+44 7700 900321');

        $listHtml = $this->actingAs($booker)->get(route('calling_board.index', ['view' => 'list']));
        $listHtml->assertStatus(200)
            ->assertSee('calling-list-view', false)
            ->assertSee('list-status-select', false)
            ->assertSee('Apex Logistics Ltd')
            ->assertSee('data-copy-phone="+44 7700 900321"', false);

        // 2. Status change saves immediately through move endpoint, records actor & timestamp, and reflects in both views
        $this->actingAs($booker)->postJson(route('calling_board.lead.move', $lead->id), [
            'column_id' => $interestedCol->id,
        ])->assertStatus(200)
            ->assertJsonPath('lead.calling_column_id', $interestedCol->id)
            ->assertJsonPath('lead.is_locked_book_meeting', false);

        $activity = ContactActivity::where('lead_id', $lead->id)->where('activity_type', 'status_change')->latest()->first();
        $this->assertNotNull($activity);
        $this->assertEquals($booker->id, $activity->user_id);
        $this->assertNotNull($activity->contact_date);
        $this->assertStringContainsString('Ben Caller', $activity->notes);

        // 3. Moving into Book Meeting locks the lead in Kanban, List View, Drawer, and Backend!
        $this->actingAs($booker)->postJson(route('calling_board.lead.move', $lead->id), [
            'column_id' => $bookMeetingCol->id,
        ])->assertStatus(200)
            ->assertJsonPath('lead.is_locked_book_meeting', true);

        // Backend refuses moving out of Book Meeting
        $this->actingAs($booker)->postJson(route('calling_board.lead.move', $lead->id), [
            'column_id' => $interestedCol->id,
        ])->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertEquals($bookMeetingCol->id, $lead->fresh()->calling_column_id);

        // UI renders locked attributes in Kanban (draggable="false") and List View (disabled select)
        $lockedHtml = $this->actingAs($booker)->get(route('calling_board.index'));
        $lockedHtml->assertStatus(200)
            ->assertSee('draggable="false"', false)
            ->assertSee('data-locked="true"', false);

        // Drawer payload confirms lock state
        $this->actingAs($booker)->getJson(route('calling_board.lead.show', $lead->id))
            ->assertStatus(200)
            ->assertJsonPath('is_locked_book_meeting', true);
    }

    public function test_booking_available_closer_sales_head_fallback_both_unavailable_reschedule_and_cancel(): void
    {
        $salesHead = $this->createAdmin(['name' => 'Victoria Sales Head', 'email' => 'head@crm.test', 'timezone' => 'UTC']);
        $booker = $this->createBooker(['name' => 'Ben Booker', 'timezone' => 'America/New_York']);
        $closer = $this->createCloser(['name' => 'Sam Closer', 'email' => 'closer@crm.test', 'timezone' => 'UTC']);

        // Closer works Mon-Fri 09:00-12:00 UTC ONLY (so 10:00 UTC has Closer available, 15:00 UTC has ZERO Closers available!)
        foreach ([1, 2, 3, 4, 5] as $day) {
            UserWorkingSchedule::create([
                'user_id' => $closer->id,
                'day_of_week' => $day,
                'is_working_day' => true,
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
            ]);
        }

        $weekday = $this->nextWeekdayDate();
        $bookMeetingCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_BOOK_MEETING);

        $lead1 = Lead::create([
            'business_name' => 'Closer Slot Corp',
            'phone' => '+15551001111',
            'phone_normalized' => '15551001111',
            'email' => 'c1@client.test',
            'assigned_booker_id' => $booker->id,
            'calling_column_id' => $bookMeetingCol->id,
            'status' => 'interested',
        ]);

        $lead2 = Lead::create([
            'business_name' => 'Sales Head Fallback Corp',
            'phone' => '+15551002222',
            'phone_normalized' => '15551002222',
            'email' => 'c2@client.test',
            'assigned_booker_id' => $booker->id,
            'calling_column_id' => $bookMeetingCol->id,
            'status' => 'interested',
        ]);

        $lead3 = Lead::create([
            'business_name' => 'Both Busy Conflict Corp',
            'phone' => '+15551003333',
            'phone_normalized' => '15551003333',
            'assigned_booker_id' => $booker->id,
            'calling_column_id' => $bookMeetingCol->id,
            'status' => 'interested',
        ]);

        // === SCENARIO A: Available Closer (10:00 UTC) ===
        $availCloser = $this->actingAs($booker)->postJson(route('meetings.check_availability'), [
            'meeting_date' => $weekday,
            'meeting_time' => '10:00',
            'client_timezone' => 'UTC',
        ]);
        $availCloser->assertStatus(200)
            ->assertJsonPath('available_count', 1)
            ->assertJsonPath('fallback_to_sales_head', false);

        $bookA = $this->actingAs($booker)->postJson(route('meetings.store'), [
            'lead_id' => $lead1->id,
            'closer_id' => $closer->id,
            'meeting_date' => $weekday,
            'meeting_time' => '10:00',
            'client_timezone' => 'UTC',
            'agenda' => 'Closer Call',
        ]);
        $bookA->assertStatus(201)
            ->assertJsonPath('meeting.assigned_to_sales_head', false)
            ->assertJsonPath('meeting.closer_name', 'Sam Closer');

        // === SCENARIO B: Zero Available Closers + Available Sales Head (15:00 UTC) ===
        $availFallback = $this->actingAs($booker)->postJson(route('meetings.check_availability'), [
            'meeting_date' => $weekday,
            'meeting_time' => '15:00',
            'client_timezone' => 'UTC',
        ]);
        $availFallback->assertStatus(200)
            ->assertJsonPath('available_count', 0)
            ->assertJsonPath('fallback_to_sales_head', true)
            ->assertJsonPath('sales_head_available', true)
            ->assertJsonPath('fallback_message', 'No Closer is available at this time. This meeting will be assigned to the Sales Head.');

        // Connect Google Calendar on Sales Head to verify Sales Head is included ONCE as sole internal attendee
        UserCalendarConnection::create([
            'user_id' => $salesHead->id,
            'provider' => 'google',
            'google_email' => $salesHead->email,
            'calendar_id' => 'primary',
            'access_token' => 'sh-token-123',
            'refresh_token' => 'sh-refresh-123',
            'token_expires_at' => now()->addHour(),
        ]);

        $gcalPayloads = [];
        Http::fake(function ($request) use (&$gcalPayloads) {
            if (str_contains($request->url(), 'googleapis.com/calendar')) {
                $gcalPayloads[] = $request->data();
                return Http::response(['id' => 'gcal_evt_' . count($gcalPayloads)], 200);
            }
            return Http::response([], 200);
        });

        $bookB = $this->actingAs($booker)->postJson(route('meetings.store'), [
            'lead_id' => $lead2->id,
            'closer_id' => null,
            'assign_sales_head' => 1,
            'meeting_date' => $weekday,
            'meeting_time' => '15:00',
            'client_timezone' => 'UTC',
            'agenda' => 'Fallback Discovery',
        ]);
        $bookB->assertStatus(201)
            ->assertJsonPath('meeting.assigned_to_sales_head', true)
            ->assertJsonPath('meeting.booked_by_name', 'Ben Booker')
            ->assertJsonPath('meeting.can_join', false)
            ->assertJsonMissingPath('meeting.join_url');

        $fallbackMeeting = Meeting::where('lead_id', $lead2->id)->firstOrFail();
        $this->assertNull($fallbackMeeting->closer_id);
        $this->assertEquals($salesHead->id, $fallbackMeeting->sales_head_id);
        $this->assertTrue($fallbackMeeting->assigned_to_sales_head);
        $this->assertEquals($booker->id, $fallbackMeeting->booked_by_id);

        // Sales Head notified ONCE for this fallback meeting; Booker notified ONCE without join URL
        $shNotifs = CrmNotification::where('user_id', $salesHead->id)
            ->where('type', 'meeting_booked')
            ->where('data->meeting_id', $fallbackMeeting->id)
            ->get();
        $this->assertCount(1, $shNotifs);

        $bookerNotifs = CrmNotification::where('user_id', $booker->id)
            ->where('type', 'meeting_booked')
            ->where('data->meeting_id', $fallbackMeeting->id)
            ->get();
        $this->assertCount(1, $bookerNotifs);
        $this->assertStringContainsString('Sales Head', $bookerNotifs->first()->message);

        // Google Calendar payload contains Sales Head ONCE as sole internal attendee
        $this->assertCount(1, $gcalPayloads);
        $shAttendeeCount = collect($gcalPayloads[0]['attendees'] ?? [])->where('email', 'head@crm.test')->count();
        $this->assertEquals(1, $shAttendeeCount);

        // Join access belongs strictly to Sales Head alone when fallback applies!
        $fallbackMeeting->update(['zoom_join_url' => 'https://zoom.us/j/555444333']);
        $this->actingAs($salesHead)->get(route('meetings.join', $fallbackMeeting->id))->assertRedirect('https://zoom.us/j/555444333');
        $this->actingAs($closer)->get(route('meetings.join', $fallbackMeeting->id))->assertStatus(403);
        $this->actingAs($booker)->get(route('meetings.join', $fallbackMeeting->id))->assertStatus(403);

        // Sidebar panel shows Sales Head assignment, Reschedule & Cancel actions
        $this->actingAs($booker)->getJson(route('calling_board.lead.show', $lead2->id))
            ->assertStatus(200)
            ->assertJsonPath('meetings.0.assigned_to_sales_head', true)
            ->assertJsonPath('meetings.0.can_reschedule', true)
            ->assertJsonPath('meetings.0.can_cancel', true)
            ->assertJsonMissingPath('meetings.0.join_url');

        // === SCENARIO C: Zero Available Closers AND Sales Head ALSO Unavailable (same 15:00 UTC slot!) ===
        $countBeforeConflict = Meeting::count();

        $availBothBusy = $this->actingAs($booker)->postJson(route('meetings.check_availability'), [
            'meeting_date' => $weekday,
            'meeting_time' => '15:00',
            'client_timezone' => 'UTC',
        ]);
        $availBothBusy->assertStatus(200)
            ->assertJsonPath('available_count', 0)
            ->assertJsonPath('fallback_to_sales_head', true)
            ->assertJsonPath('sales_head_available', false);

        $bookC = $this->actingAs($booker)->postJson(route('meetings.store'), [
            'lead_id' => $lead3->id,
            'closer_id' => null,
            'assign_sales_head' => 1,
            'meeting_date' => $weekday,
            'meeting_time' => '15:00',
            'client_timezone' => 'UTC',
        ]);
        $bookC->assertStatus(422)
            ->assertJsonPath('success', false);
        // Zero meeting created or counted on conflict!
        $this->assertEquals($countBeforeConflict, Meeting::count());

        // === SCENARIO D: Reschedule & Cancel update meeting status while lead STAYS locked in Book Meeting ===
        $newTimeDate = Carbon::parse($weekday)->addDay();
        if ($newTimeDate->isWeekend()) {
            $newTimeDate = $newTimeDate->next(Carbon::MONDAY);
        }

        // Submit reschedule request for fallbackMeeting (existing approval flow)
        $this->actingAs($booker)->post(route('rescheduling.store', $fallbackMeeting->id), [
            'new_date' => $newTimeDate->format('Y-m-d'),
            'new_time' => '16:00',
            'client_timezone' => 'UTC',
            'reason' => 'Client requested one hour later next day',
        ])->assertRedirect();

        $reschedReq = ReschedulingRequest::where('meeting_id', $fallbackMeeting->id)->firstOrFail();
        $this->actingAs($salesHead)->post(route('rescheduling.review', $reschedReq->id), [
            'action' => 'approve',
        ])->assertRedirect();

        $this->assertEquals('admin_approved', $reschedReq->fresh()->status);
        $this->assertEquals($bookMeetingCol->id, $lead2->fresh()->calling_column_id);

        // Cancel meeting -> meeting status becomes 'cancelled', lead STAYS locked in Book Meeting!
        $cancelRes = $this->actingAs($booker)->postJson(route('meetings.cancel', $fallbackMeeting->id), [
            'cancellation_reason' => 'Client postponed project to next quarter',
        ]);
        $cancelRes->assertStatus(200)
            ->assertJsonPath('meeting.status', 'cancelled');

        $this->assertEquals('cancelled', $fallbackMeeting->fresh()->status);
        $this->assertEquals($booker->id, $fallbackMeeting->fresh()->cancelled_by);
        $this->assertEquals($bookMeetingCol->id, $lead2->fresh()->calling_column_id);
        $this->assertDatabaseHas('crm_notifications', [
            'user_id' => $salesHead->id,
            'type' => 'meeting_cancelled',
        ]);
    }

    public function test_booker_uses_in_app_calendar_without_google_connect_while_closer_and_admin_keep_google_calendar(): void
    {
        $admin = $this->createAdmin(['timezone' => 'UTC']);
        $booker = $this->createBooker(['timezone' => 'America/Chicago']);
        $closer = $this->createCloser(['timezone' => 'Europe/London']);

        $lead = Lead::create([
            'business_name' => 'InApp Calendar Co',
            'phone' => '+15557778888',
            'phone_normalized' => '15557778888',
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_scheduled',
        ]);

        $meeting = Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'title' => 'First Consultation with InApp Calendar Co',
            'scheduled_start_utc' => now()->addDays(2),
            'scheduled_end_utc' => now()->addDays(2)->addHour(),
            'duration_minutes' => 60,
            'client_timezone' => 'UTC',
            'closer_timezone' => 'Europe/London',
            'status' => 'confirmed',
            'is_first_meeting' => true,
            'zoom_join_url' => 'https://zoom.us/j/secretcal999',
        ]);

        CrmNotification::create([
            'user_id' => $booker->id,
            'title' => 'First Consultation Confirmed: InApp Calendar Co',
            'message' => 'Meeting confirmed with Closer in your timezone.',
            'type' => 'meeting_booked',
            'severity' => 'success',
            'category' => 'meetings',
            'action_url' => route('meetings.show', $meeting->id),
        ]);

        // 1. Booker's in-app calendar displays booked meeting, status, timezone, and notifications — NO Google Calendar Connect or Zoom URL
        $calRes = $this->actingAs($booker)->get(route('calendar.index'));
        $calRes->assertStatus(200)
            ->assertSee('In-App CRM Calendar')
            ->assertSee('InApp Calendar Co')
            ->assertSee('First Consultation Confirmed: InApp Calendar Co')
            ->assertSee('America/Chicago')
            ->assertDontSee('Connect Google Cal')
            ->assertDontSee('https://zoom.us/j/secretcal999');

        // 2. Booker cannot access Google Calendar Connect/Callback/Disconnect endpoints (403)
        $this->actingAs($booker)->get(route('integrations.google.connect'))->assertStatus(403);
        $this->actingAs($booker)->get(route('integrations.google.callback', ['code' => 'abc', 'state' => 'xyz']))->assertStatus(403);
        $this->actingAs($booker)->post(route('integrations.google.disconnect'))->assertStatus(403);

        // 3. Booker's Integrations page shows In-App CRM Calendar, NO Connect Google Calendar button
        $this->actingAs($booker)->get(route('integrations.index'))
            ->assertStatus(200)
            ->assertSee('In-App CRM Calendar')
            ->assertDontSee('Connect Google Calendar');

        // 4. Closer & Admin retain Google Calendar integration UI and routes
        $this->actingAs($closer)->get(route('integrations.index'))
            ->assertStatus(200)
            ->assertSee('Google Calendar Personal Sync')
            ->assertSee('Connect Google Calendar');

        $this->actingAs($closer)->get(route('calendar.index'))
            ->assertStatus(200)
            ->assertSee('Connect Google Cal');

        $this->actingAs($admin)->get(route('integrations.index'))
            ->assertStatus(200)
            ->assertSee('Google Calendar Personal Sync');
    }

    public function test_daily_weekly_monthly_individual_reports_accuracy_idempotency_notifications_and_rbac(): void
    {
        SystemSetting::set('company_timezone', 'Asia/Karachi', 'general');

        $salesHead = $this->createAdmin(['name' => 'Chief Sales Head', 'timezone' => 'Asia/Karachi']);
        $booker1 = $this->createBooker(['name' => 'Booker One', 'timezone' => 'Asia/Karachi']);
        $booker2 = $this->createBooker(['name' => 'Booker Two', 'timezone' => 'Asia/Karachi']);
        $closer1 = $this->createCloser(['name' => 'Closer One', 'timezone' => 'Asia/Karachi']);

        // Pick yesterday in reporting timezone so it lies inside completed daily window (and use explicit --date too)
        $targetDayLocal = now('Asia/Karachi')->subDay()->setTime(14, 0, 0);
        $targetUtc = $targetDayLocal->copy()->setTimezone('UTC');
        $targetDateStr = $targetDayLocal->format('Y-m-d');

        // Create leads assigned to Booker 1 during target window
        $lead1 = Lead::create([
            'business_name' => 'Report Lead Alpha',
            'phone' => '+923001112233',
            'phone_normalized' => '923001112233',
            'assigned_booker_id' => $booker1->id,
            'assigned_closer_id' => $closer1->id,
            'status' => 'meeting_scheduled',
        ]);
        $lead1->forceFill(['created_at' => $targetUtc, 'updated_at' => $targetUtc])->save();

        $lead2 = Lead::create([
            'business_name' => 'Report Lead Beta',
            'phone' => '+923001112244',
            'phone_normalized' => '923001112244',
            'assigned_booker_id' => $booker1->id,
            'status' => 'interested',
        ]);
        $lead2->forceFill(['created_at' => $targetUtc, 'updated_at' => $targetUtc])->save();

        // Booker 1 activities: 2 logged calls, 3 status-only changes (must NOT inflate logged_calls!), 1 client response
        foreach (range(1, 2) as $i) {
            $act = ContactActivity::create([
                'lead_id' => $lead1->id,
                'user_id' => $booker1->id,
                'activity_type' => 'call',
                'outcome' => 'Connected',
                'notes' => "Outbound call #{$i}",
                'contact_date' => $targetUtc,
            ]);
            $act->forceFill(['created_at' => $targetUtc, 'updated_at' => $targetUtc])->save();
        }

        foreach (['New Leads -> Interested', 'Interested -> Book Meeting', 'New Leads -> VM'] as $stOut) {
            $st = ContactActivity::create([
                'lead_id' => $lead2->id,
                'user_id' => $booker1->id,
                'activity_type' => 'status_change',
                'outcome' => $stOut,
                'notes' => "Status changed: {$stOut}",
                'contact_date' => $targetUtc,
            ]);
            $st->forceFill(['created_at' => $targetUtc, 'updated_at' => $targetUtc])->save();
        }

        $respAct = ContactActivity::create([
            'lead_id' => $lead2->id,
            'user_id' => $booker1->id,
            'activity_type' => 'note',
            'outcome' => 'client_response',
            'notes' => 'Customer Response: Wants quote next week.',
            'contact_date' => $targetUtc,
        ]);
        $respAct->forceFill(['created_at' => $targetUtc, 'updated_at' => $targetUtc])->save();

        // Booker 1 books 2 meetings, requests 1 reschedule, cancels 1 meeting (tracked separately!)
        $meeting1 = Meeting::create([
            'lead_id' => $lead1->id,
            'booked_by_id' => $booker1->id,
            'closer_id' => $closer1->id,
            'sales_head_id' => $salesHead->id,
            'title' => 'Meeting 1',
            'scheduled_start_utc' => $targetUtc->copy()->addHours(2),
            'scheduled_end_utc' => $targetUtc->copy()->addHours(3),
            'duration_minutes' => 60,
            'status' => 'completed',
            'is_first_meeting' => true,
        ]);
        $meeting1->forceFill(['created_at' => $targetUtc, 'updated_at' => $targetUtc])->save();

        $meeting2 = Meeting::create([
            'lead_id' => $lead2->id,
            'booked_by_id' => $booker1->id,
            'closer_id' => $closer1->id,
            'sales_head_id' => $salesHead->id,
            'title' => 'Meeting 2 Cancelled',
            'scheduled_start_utc' => $targetUtc->copy()->addHours(4),
            'scheduled_end_utc' => $targetUtc->copy()->addHours(5),
            'duration_minutes' => 60,
            'status' => 'cancelled',
            'cancelled_by' => $booker1->id,
            'cancellation_reason' => 'Client unavailable',
            'is_first_meeting' => true,
        ]);
        $meeting2->forceFill(['created_at' => $targetUtc, 'updated_at' => $targetUtc])->save();

        $resched = ReschedulingRequest::create([
            'meeting_id' => $meeting1->id,
            'requested_by' => $booker1->id,
            'requested_start_utc' => $targetUtc->copy()->addDays(2),
            'requested_end_utc' => $targetUtc->copy()->addDays(2)->addHour(),
            'client_timezone' => 'Asia/Karachi',
            'reason' => 'Client moved time',
            'status' => 'admin_approved',
        ]);
        $resched->forceFill(['created_at' => $targetUtc, 'updated_at' => $targetUtc])->save();

        // Closer 1 activity: 1 logged call, 1 follow-up, 1 meeting held + outcome with client feedback
        $closerCall = ContactActivity::create([
            'lead_id' => $lead1->id,
            'user_id' => $closer1->id,
            'activity_type' => 'call',
            'outcome' => 'Discovery Follow-up',
            'notes' => 'Spoke with CFO',
            'contact_date' => $targetUtc,
        ]);
        $closerCall->forceFill(['created_at' => $targetUtc, 'updated_at' => $targetUtc])->save();

        $fu = FollowUp::create([
            'lead_id' => $lead1->id,
            'assigned_to' => $closer1->id,
            'created_by' => $closer1->id,
            'task_type' => 'proposal',
            'title' => 'Send Enterprise Proposal',
            'due_date' => $targetUtc->copy()->addDay(),
            'status' => 'completed',
            'completed_at' => $targetUtc,
        ]);
        $fu->forceFill(['created_at' => $targetUtc, 'updated_at' => $targetUtc])->save();

        MeetingAttendance::create([
            'meeting_id' => $meeting1->id,
            'overall_status' => 'meeting_held',
            'closer_attended' => true,
            'sales_head_attended' => true,
            'client_attended' => true,
            'recorded_by' => $closer1->id,
        ]);

        MeetingOutcome::create([
            'meeting_id' => $meeting1->id,
            'lead_id' => $lead1->id,
            'closer_id' => $closer1->id,
            'outcome' => 'proposal_requested',
            'outcome_notes' => 'Very warm buyer',
            'client_feedback' => 'Liked pricing structure',
            'recorded_at' => $targetUtc,
        ]);

        // Run command for target date across daily, weekly, and monthly periods
        Artisan::call('crm:generate-reports', ['--period' => 'all', '--date' => $targetDateStr]);

        // 3 active staff (booker1, booker2, closer1) x 3 periods (daily, weekly, monthly) = 9 reports
        $this->assertEquals(9, PerformanceReport::count());

        // Verify Sales Head received exactly 9 notifications (1 per person per period)
        $this->assertEquals(9, CrmNotification::where('user_id', $salesHead->id)->where('type', 'performance_report')->count());

        // Retry / Re-run command multiple times -> MUST stay strictly 9 reports and 9 notifications (strict idempotency!)
        Artisan::call('crm:generate-reports', ['--period' => 'all', '--date' => $targetDateStr]);
        Artisan::call('crm:generate-reports', ['--period' => 'daily', '--date' => $targetDateStr]);
        $this->assertEquals(9, PerformanceReport::count());
        $this->assertEquals(9, CrmNotification::where('user_id', $salesHead->id)->where('type', 'performance_report')->count());

        // Inspect Booker 1 daily report metrics
        $booker1Daily = PerformanceReport::where('user_id', $booker1->id)
            ->where('period_type', PerformanceReport::PERIOD_DAILY)
            ->where('period_key', $targetDateStr)
            ->firstOrFail();

        $this->assertEquals('Asia/Karachi', $booker1Daily->reporting_timezone);
        $this->assertEquals(2, $booker1Daily->metrics['leads_imported_or_assigned']);
        $this->assertEquals(2, $booker1Daily->metrics['leads_worked']);
        $this->assertEquals(2, $booker1Daily->metrics['logged_calls']);       // Strictly calls, NOT the 3 status changes!
        $this->assertEquals(3, $booker1Daily->metrics['status_changes']);
        $this->assertEquals(1, $booker1Daily->metrics['client_responses']);
        $this->assertEquals(2, $booker1Daily->metrics['meetings_booked']);    // New bookings only
        $this->assertEquals(1, $booker1Daily->metrics['meetings_rescheduled']);
        $this->assertEquals(1, $booker1Daily->metrics['meetings_cancelled']);

        // Booker 2 had zero activity -> completely isolated from Booker 1's counts!
        $booker2Daily = PerformanceReport::where('user_id', $booker2->id)
            ->where('period_type', PerformanceReport::PERIOD_DAILY)
            ->where('period_key', $targetDateStr)
            ->firstOrFail();
        $this->assertEquals(0, $booker2Daily->metrics['logged_calls']);
        $this->assertEquals(0, $booker2Daily->metrics['meetings_booked']);

        // Inspect Closer 1 daily report metrics
        $closer1Daily = PerformanceReport::where('user_id', $closer1->id)
            ->where('period_type', PerformanceReport::PERIOD_DAILY)
            ->where('period_key', $targetDateStr)
            ->firstOrFail();
        $this->assertEquals(1, $closer1Daily->metrics['assigned_leads']);
        $this->assertEquals(2, $closer1Daily->metrics['assigned_meetings']);
        $this->assertEquals(1, $closer1Daily->metrics['logged_calls']);
        $this->assertEquals(1, $closer1Daily->metrics['follow_ups_completed']);
        $this->assertEquals(1, $closer1Daily->metrics['client_responses']);
        $this->assertEquals(1, $closer1Daily->metrics['meetings_held']);
        $this->assertEquals(1, $closer1Daily->metrics['meetings_rescheduled']);

        // RBAC: Bookers & Closers can view ONLY their own reports (403 on others)
        $this->actingAs($booker1)->get(route('reports.periodic'))->assertStatus(200)->assertSee('Booker One')->assertDontSee('Closer One');
        $this->actingAs($booker1)->get(route('reports.periodic.show', $booker1Daily->id))->assertStatus(200);
        $this->actingAs($booker1)->get(route('reports.periodic.show', $booker2Daily->id))->assertStatus(403);
        $this->actingAs($booker1)->get(route('reports.periodic.show', $closer1Daily->id))->assertStatus(403);

        $this->actingAs($closer1)->get(route('reports.periodic.show', $closer1Daily->id))->assertStatus(200);
        $this->actingAs($closer1)->get(route('reports.periodic.show', $booker1Daily->id))->assertStatus(403);

        // Sales Head views all team reports filtered by person & period
        $this->actingAs($salesHead)->get(route('reports.periodic', [
            'user_id' => $closer1->id,
            'period_type' => 'daily',
        ]))->assertStatus(200)
            ->assertSee(route('reports.periodic.show', $closer1Daily->id), false)
            ->assertDontSee(route('reports.periodic.show', $booker1Daily->id), false);
        $this->actingAs($salesHead)->get(route('reports.periodic.show', $booker1Daily->id))->assertStatus(200);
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
