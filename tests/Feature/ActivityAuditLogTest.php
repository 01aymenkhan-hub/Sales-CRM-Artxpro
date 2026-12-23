<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CallingBoardColumn;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\ReschedulingRequest;
use App\Services\NormalizationService;
use Tests\TestCase;

class ActivityAuditLogTest extends TestCase
{
    public function test_booker_closer_and_admin_activities_are_all_logged_and_filterable_in_admin_panel(): void
    {
        $admin = $this->createAdmin(['name' => 'Alex Admin', 'timezone' => 'UTC']);
        $booker = $this->createBooker(['name' => 'Ben Booker', 'timezone' => 'UTC']);
        $closer = $this->createCloser(['name' => 'Clara Closer', 'timezone' => 'UTC']);

        // 1. Booker activities: create lead, log contact activity, update status, move on Calling Board, update notification preferences
        $this->actingAs($booker)->post(route('leads.store'), [
            'business_name' => 'Orbit Logistics',
            'phone' => '+1 312 555 0198',
            'city' => 'Chicago',
            'location' => 'Loop',
            'industry' => 'Logistics',
        ])->assertRedirect();

        $lead = Lead::where('business_name', 'Orbit Logistics')->firstOrFail();

        $this->actingAs($booker)->post(route('leads.activity', $lead->id), [
            'activity_type' => 'call',
            'outcome' => 'Spoke with manager',
            'notes' => 'Interested in Q1 onboarding.',
        ])->assertRedirect();

        $this->actingAs($booker)->post(route('leads.status', $lead->id), [
            'status' => 'contacted',
            'notes' => 'Initial outreach completed',
        ])->assertRedirect();

        $interestedCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_INTERESTED);
        $this->actingAs($booker)->postJson(route('calling_board.lead.move', $lead->id), [
            'column_id' => $interestedCol->id,
        ])->assertStatus(200);

        $this->actingAs($booker)->put(route('notifications.preferences.update'), [
            'in_app_enabled' => 1,
            'sound_enabled' => 1,
            'sound_volume' => 70,
            'browser_push_enabled' => 0,
        ])->assertRedirect();

        // 2. Closer activities: update pipeline stage & record meeting outcome
        $lead->update(['assigned_closer_id' => $closer->id, 'status' => 'meeting_scheduled']);

        $this->actingAs($closer)->post(route('pipeline.update_stage', $lead->id), [
            'status' => 'proposal_sent',
        ])->assertRedirect();

        $meeting = Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'title' => 'First Consultation with Orbit Logistics',
            'scheduled_start_utc' => now()->addDay(),
            'scheduled_end_utc' => now()->addDay()->addHour(),
            'duration_minutes' => 60,
            'client_timezone' => 'UTC',
            'closer_timezone' => 'UTC',
            'status' => 'confirmed',
            'is_first_meeting' => true,
        ]);

        $this->actingAs($closer)->post(route('meetings.outcome', $meeting->id), [
            'attendance_status' => 'meeting_held',
            'closer_attended' => 1,
            'client_attended' => 1,
            'outcome' => 'negotiation',
            'outcome_notes' => 'Reviewing enterprise contract terms.',
        ])->assertRedirect();

        // 3. Admin's own activities: add Calling Board column, decline reschedule request, update system settings
        $this->actingAs($admin)->postJson(route('calling_board.columns.store'), [
            'name' => 'Priority Callback',
            'color' => 'indigo',
        ])->assertStatus(201);

        $rescheduleReq = ReschedulingRequest::create([
            'meeting_id' => $meeting->id,
            'requested_by' => $booker->id,
            'requested_start_utc' => now()->addDays(3),
            'requested_end_utc' => now()->addDays(3)->addHour(),
            'client_timezone' => 'UTC',
            'reason' => 'Client traveling',
            'status' => 'pending_admin',
        ]);

        $this->actingAs($admin)->post(route('rescheduling.review', $rescheduleReq->id), [
            'action' => 'decline',
            'admin_notes' => 'Keep current slot confirmed.',
        ])->assertRedirect();

        // Verify database contains logged actions for Booker, Closer, and Admin
        $this->assertDatabaseHas('audit_logs', ['user_id' => $booker->id, 'action' => 'lead_created']);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $booker->id, 'action' => 'lead_contact_activity_logged']);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $booker->id, 'action' => 'lead_status_updated']);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $booker->id, 'action' => 'calling_status_changed']);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $booker->id, 'action' => 'notification_preferences_updated']);

        $this->assertDatabaseHas('audit_logs', ['user_id' => $closer->id, 'action' => 'pipeline_stage_changed']);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $closer->id, 'action' => 'meeting_outcome_recorded']);

        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'calling_board_column_added']);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'reschedule_declined']);

        // 4. Admin panel renders all logs and filters cleanly by role: my_activity (Admin), booker, closer
        $allRes = $this->actingAs($admin)->get(route('audit_logs.index'));
        $allRes->assertStatus(200)
            ->assertSee('Ben Booker')
            ->assertSee('Clara Closer')
            ->assertSee('Alex Admin');

        $myAdminRes = $this->actingAs($admin)->get(route('audit_logs.index', ['role' => 'my_activity']));
        $myAdminRes->assertStatus(200);
        $myAdminActions = $myAdminRes->viewData('logs')->pluck('action')->all();
        $this->assertContains('reschedule_declined', $myAdminActions);
        $this->assertContains('calling_board_column_added', $myAdminActions);
        $this->assertNotContains('pipeline_stage_changed', $myAdminActions);
        $this->assertNotContains('lead_contact_activity_logged', $myAdminActions);

        $bookerTabRes = $this->actingAs($admin)->get(route('audit_logs.index', ['role' => 'booker']));
        $bookerTabRes->assertStatus(200);
        $bookerActions = $bookerTabRes->viewData('logs')->pluck('action')->all();
        $this->assertContains('lead_contact_activity_logged', $bookerActions);
        $this->assertContains('calling_status_changed', $bookerActions);
        $this->assertNotContains('meeting_outcome_recorded', $bookerActions);
        $this->assertNotContains('reschedule_declined', $bookerActions);

        $closerTabRes = $this->actingAs($admin)->get(route('audit_logs.index', ['role' => 'closer']));
        $closerTabRes->assertStatus(200);
        $closerActions = $closerTabRes->viewData('logs')->pluck('action')->all();
        $this->assertContains('pipeline_stage_changed', $closerActions);
        $this->assertContains('meeting_outcome_recorded', $closerActions);
        $this->assertNotContains('calling_board_column_added', $closerActions);
        $this->assertNotContains('lead_contact_activity_logged', $closerActions);

        // 5. Admin Dashboard shows live activity feed across Bookers, Closers & Admin
        $dashRes = $this->actingAs($admin)->get(route('dashboard'));
        $dashRes->assertStatus(200)
            ->assertSee('Live Activity Log')
            ->assertSee('Alex Admin');

        // 6. Admin can export filtered CSV (and export itself is logged under Admin)
        $exportRes = $this->actingAs($admin)->get(route('audit_logs.export', ['role' => 'booker']));
        $exportRes->assertStatus(200);
        $csv = $exportRes->streamedContent();
        $this->assertStringContainsString('Ben Booker', $csv);
        $this->assertStringContainsString('lead_contact_activity_logged', $csv);
        $this->assertStringNotContainsString('Clara Closer', $csv);

        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'audit_logs_exported']);

        // 7. Non-admins strictly forbidden from Admin Activity & Audit Logs and Export
        $this->actingAs($booker)->get(route('audit_logs.index'))->assertStatus(403);
        $this->actingAs($booker)->get(route('audit_logs.export'))->assertStatus(403);
        $this->actingAs($closer)->get(route('audit_logs.index'))->assertStatus(403);
        $this->actingAs($closer)->get(route('audit_logs.export'))->assertStatus(403);
    }
}
