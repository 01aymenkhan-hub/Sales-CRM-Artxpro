<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Meeting;
use App\Services\NormalizationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UiAndEnhancedWorkflowsTest extends TestCase
{
    public function test_all_three_role_dashboards_render_200_with_real_data(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser();

        $this->actingAs($admin)->get(route('dashboard'))->assertStatus(200)->assertSee('Executive Overview');
        $this->actingAs($booker)->get(route('dashboard'))->assertStatus(200)->assertSee('Meeting Booker Command Center');
        $this->actingAs($closer)->get(route('dashboard'))->assertStatus(200)->assertSee('Closer Revenue Desk');
    }

    public function test_meeting_outcome_recording_persists_attendance_and_outcome_cleanly(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser();

        $lead = Lead::create([
            'business_name' => 'Outcome Verification Co',
            'phone' => '+15557001234',
            'phone_normalized' => NormalizationService::normalizePhone('+15557001234'),
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_scheduled',
        ]);

        $meeting = Meeting::create([
            'lead_id' => $lead->id,
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'title' => 'Discovery Session',
            'scheduled_start_utc' => now()->subHour(),
            'scheduled_end_utc' => now(),
            'status' => 'confirmed',
        ]);

        $res = $this->actingAs($closer)->post(route('meetings.outcome', $meeting->id), [
            'attendance_status' => 'meeting_held',
            'client_attended' => '1',
            'closer_attended' => '1',
            'sales_head_attended' => '1',
            'outcome' => 'demo_requested',
            'outcome_notes' => 'Client loved the architecture and requested a live demo next week.',
            'next_action' => 'Schedule technical demo',
        ]);

        $res->assertRedirect();
        $this->assertDatabaseHas('meeting_attendances', [
            'meeting_id' => $meeting->id,
            'overall_status' => 'meeting_held',
            'client_attended' => true,
            'closer_attended' => true,
            'sales_head_attended' => true,
        ]);
        $this->assertDatabaseHas('meeting_outcomes', [
            'meeting_id' => $meeting->id,
            'outcome' => 'demo_requested',
        ]);
        $lead->refresh();
        $this->assertEquals('demo_requested', $lead->status);
    }

    public function test_calendar_settings_reports_and_csv_exports_enforce_rbac_and_audit_logs(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();

        // Calendar accessible to all authenticated roles
        $this->actingAs($booker)->get(route('calendar.index'))->assertStatus(200)->assertSee('Interactive Meeting Calendar');
        $this->actingAs($admin)->get(route('calendar.index'))->assertStatus(200);

        // Admin Settings restricted strictly to Admin
        $this->actingAs($booker)->get(route('settings.index'))->assertStatus(403);
        $this->actingAs($admin)->get(route('settings.index'))->assertStatus(200)->assertSee('Centralized System Settings');
        $this->actingAs($admin)->post(route('settings.update'), [
            'company_name' => 'Apex Revenue CRM',
            'company_email' => 'revops@apex.test',
            'company_timezone' => 'America/New_York',
            'default_currency' => 'USD',
            'default_meeting_duration' => 45,
            'default_work_start' => '09:00',
            'default_work_end' => '17:30',
            'lead_ownership_days' => 60,
            'not_interested_days' => 60,
            'import_max_file_mb' => 15,
        ])->assertRedirect();

        // Sensitive DNC report export forbidden for Booker, allowed + audit-logged for Admin
        $this->actingAs($booker)->get(route('reports.export', ['type' => 'dnc']))->assertStatus(403);
        $csvRes = $this->actingAs($admin)->get(route('reports.export', ['type' => 'closers']));
        $csvRes->assertStatus(200);
        $this->assertStringContainsString('Closer Name', $csvRes->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'report_exported']);

        // Printable PDF report view renders cleanly
        $this->actingAs($admin)->get(route('reports.print'))->assertStatus(200)->assertSee('Executive Performance Report');
    }

    public function test_theme_toggle_persists_in_database_and_session(): void
    {
        $booker = $this->createBooker(['theme_preference' => 'light']);

        $res = $this->actingAs($booker)->postJson(route('theme.toggle'));
        $res->assertStatus(200)->assertJson(['success' => true, 'theme' => 'dark']);

        $booker->refresh();
        $this->assertEquals('dark', $booker->theme_preference);
    }

    public function test_pptx_attachment_upload_and_authorized_download(): void
    {
        Storage::fake('local');
        $booker = $this->createBooker();
        $otherBooker = $this->createBooker();

        $lead = Lead::create([
            'business_name' => 'Deck Upload Co',
            'phone' => '+15558009900',
            'phone_normalized' => NormalizationService::normalizePhone('+15558009900'),
            'assigned_booker_id' => $booker->id,
            'status' => 'interested',
        ]);

        $file = UploadedFile::fake()->create('sales_deck.pptx', 500, 'application/vnd.openxmlformats-officedocument.presentationml.presentation');

        $this->actingAs($booker)->post(route('leads.documents.store', $lead->id), [
            'category' => 'proposal',
            'document' => $file,
        ])->assertRedirect();

        $doc = $lead->documents()->first();
        $this->assertNotNull($doc);
        $this->assertEquals('pptx', $doc->file_extension);

        // Authorized owner can download; other Booker gets 403
        $this->actingAs($booker)->get(route('documents.download', $doc->id))->assertStatus(200);
        $this->actingAs($otherBooker)->get(route('documents.download', $doc->id))->assertStatus(403);
    }

    public function test_scheduled_crm_command_executes_cleanly_including_snapshots_and_achievements(): void
    {
        $this->createBooker();
        $this->createCloser();

        $exitCode = Artisan::call('crm:process-schedules');
        $this->assertEquals(0, $exitCode);
        $output = Artisan::output();
        $this->assertStringContainsString('Updated leaderboard snapshots', $output);
        $this->assertStringContainsString('Evaluated achievements across team', $output);
    }

    public function test_every_redesigned_screen_renders_200_for_authorized_admin_without_errors(): void
    {
        $admin = $this->createAdmin();

        $routes = [
            'dashboard',
            'performance.index',
            'leaderboard.index',
            'targets.index',
            'achievements.index',
            'team_hub.index',
            'calendar.index',
            'leads.index',
            'leads.create',
            'leads.import',
            'meetings.index',
            'meetings.create',
            'rescheduling.index',
            'pipeline.index',
            'deals.index',
            'deals.create',
            'dnc.index',
            'already_clients.index',
            'reports.index',
            'reports.print',
            'integrations.index',
            'notifications.index',
            'profile',
            'users.index',
            'users.create',
            'settings.index',
            'audit_logs.index',
        ];

        foreach ($routes as $routeName) {
            $res = $this->actingAs($admin)->get(route($routeName));
            $res->assertStatus(200);
        }
    }
}
