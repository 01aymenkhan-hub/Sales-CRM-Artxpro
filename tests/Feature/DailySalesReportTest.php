<?php

namespace Tests\Feature;

use App\Models\CrmNotification;
use App\Models\DailySalesReport;
use App\Models\Lead;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PipelineStageSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class DailySalesReportTest extends TestCase
{
    use RefreshDatabase;

    protected User $head;
    protected User $activeRep;
    protected User $inactiveRep;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, PipelineStageSeeder::class, SystemSettingSeeder::class]);

        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $spRole = Role::where('name', 'sales_person')->firstOrFail();

        $this->head = User::create([
            'name' => 'Sales Head',
            'email' => 'head@artxpro.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $adminRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->activeRep = User::create([
            'name' => 'Hamza Active',
            'email' => 'hamza@artxpro.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $spRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->inactiveRep = User::create([
            'name' => 'Day Off Rep',
            'email' => 'off@artxpro.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $spRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);
    }

    public function test_eod_command_auto_drafts_only_for_active_reps_shows_reminder_and_submits_with_addons(): void
    {
        $lead = Lead::create([
            'business_name' => 'Karachi Logistics',
            'client_name' => 'Salman',
            'phone' => '+923002223344',
            'phone_normalized' => '+923002223344',
            'assigned_sales_person_id' => $this->activeRep->id,
            'assigned_booker_id' => $this->activeRep->id,
            'status' => 'contacted',
        ]);

        $lead->contactActivities()->create([
            'user_id' => $this->activeRep->id,
            'activity_type' => 'call',
            'outcome' => 'Connected',
            'notes' => 'Discussed SEO package',
            'contact_date' => now(),
        ]);
        $lead->contactActivities()->create([
            'user_id' => $this->activeRep->id,
            'activity_type' => 'email',
            'outcome' => 'Sent Profile',
            'notes' => 'Sent company deck',
            'contact_date' => now(),
        ]);

        Artisan::call('crm:generate-daily-eod-reports');

        $this->assertEquals(1, DailySalesReport::count());
        $report = DailySalesReport::where('user_id', $this->activeRep->id)->firstOrFail();
        $this->assertEquals(DailySalesReport::STATUS_DRAFT, $report->status);
        $this->assertEquals(1, $report->metrics['calls']);
        $this->assertEquals(1, $report->metrics['emails']);

        $this->actingAs($this->activeRep)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Pending Daily EOD Report Draft');

        $metrics = $report->metrics;
        $metrics['linkedin_followups'] = 5;
        $metrics['linkedin_connections'] = 12;
        $metrics['whatsapp_story_update'] = 2;

        $this->actingAs($this->activeRep)
            ->put("/daily-reports/{$report->id}", [
                'metrics' => $metrics,
                'custom_entries' => [
                    ['label' => 'Internal Developer Sync', 'value' => '45 mins — Website milestone review'],
                ],
                'notes' => 'Strong pipeline for tomorrow.',
                'action' => 'submit',
            ])
            ->assertRedirect();

        $report->refresh();
        $this->assertEquals(DailySalesReport::STATUS_SUBMITTED, $report->status);
        $this->assertNotNull($report->submitted_at);
        $this->assertEquals(12, $report->metrics['linkedin_connections']);
        $this->assertCount(1, $report->custom_entries);

        $waText = $report->formatForWhatsApp();
        $this->assertStringContainsString('*LinkedIn Connections:* 12', $waText);
        $this->assertStringContainsString('Internal Developer Sync', $waText);

        $this->assertTrue(CrmNotification::where('user_id', $this->head->id)->exists());

        $this->actingAs($this->activeRep)
            ->get("/daily-reports/{$report->id}")
            ->assertOk()
            ->assertSee('report-card-preview-img', false)
            ->assertSee('Copy Image')
            ->assertDontSee('Download PNG Card');
    }
}
