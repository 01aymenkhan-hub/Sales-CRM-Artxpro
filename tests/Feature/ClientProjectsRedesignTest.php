<?php

namespace Tests\Feature;

use App\Models\AlreadyClient;
use App\Models\ClientProject;
use App\Models\Lead;
use App\Models\ProjectMilestone;
use App\Models\ProjectTemplate;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\PipelineStageSeeder;
use Database\Seeders\ProjectTemplateSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ServiceSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientProjectsRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected User $head;
    protected User $repA;
    protected User $repB;
    protected AlreadyClient $clientA;
    protected Service $webService;
    protected Service $seoService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RoleSeeder::class,
            PipelineStageSeeder::class,
            SystemSettingSeeder::class,
            ServiceSeeder::class,
            ProjectTemplateSeeder::class,
        ]);

        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $spRole = Role::where('name', 'sales_person')->firstOrFail();

        $this->head = User::create([
            'name' => 'Mehmood Head',
            'email' => 'head@projects.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $adminRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->repA = User::create([
            'name' => 'Hamza Rep',
            'email' => 'hamza@projects.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $spRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->repB = User::create([
            'name' => 'Ayesha Rep',
            'email' => 'ayesha@projects.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $spRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->webService = Service::where('slug', 'website-development')->firstOrFail();
        $this->seoService = Service::where('slug', 'seo')->firstOrFail();

        $leadA = Lead::create([
            'business_name' => 'Al-Noor Fabrics',
            'client_name' => 'Tariq Mahmood',
            'phone' => '+923001112233',
            'phone_normalized' => '+923001112233',
            'email' => 'tariq@alnoor.test',
            'assigned_sales_person_id' => $this->repA->id,
            'status' => 'deal_won',
        ]);

        $this->clientA = AlreadyClient::create([
            'lead_id' => $leadA->id,
            'owner_sales_person_id' => $this->repA->id,
            'business_name' => 'Al-Noor Fabrics',
            'client_name' => 'Tariq Mahmood',
            'phone' => '+923001112233',
            'phone_normalized' => '+923001112233',
            'email' => 'tariq@alnoor.test',
            'approved_deal_amount' => 250000,
            'currency' => 'PKR',
            'approved_by' => $this->head->id,
            'approved_at' => now(),
        ]);
    }

    public function test_sales_person_can_create_project_from_template_manage_weighted_milestones_and_enforces_rbac(): void
    {
        $template = ProjectTemplate::where('name', 'Website & Software Development')->firstOrFail();

        // Rep A creates project using Shared Template without needing Sales Head approval
        $this->actingAs($this->repA)
            ->post('/projects', [
                'already_client_id' => $this->clientA->id,
                'service_id' => $this->webService->id,
                'project_template_id' => $template->id,
                'project_title' => 'Al-Noor Export Portal',
                'delivery_type' => ClientProject::DELIVERY_PROJECT,
                'assigned_team_member' => 'Umar Farooq',
                'assigned_team_role' => 'Senior Laravel Developer',
                'use_weighted_progress' => 1,
                'start_date' => now('Asia/Karachi')->toDateString(),
            ])
            ->assertRedirect();

        $project = ClientProject::where('project_title', 'Al-Noor Export Portal')->firstOrFail();
        $this->assertEquals(5, $project->milestones()->count());
        $this->assertNotNull($project->template_snapshot);
        $this->assertTrue($project->use_weighted_progress);

        // Editing the template later must NOT mutate the existing project's snapshot or milestones
        $this->actingAs($this->head)
            ->put("/project-templates/{$template->id}", [
                'name' => 'Website & Software Development v2',
                'service_id' => $this->webService->id,
                'scope' => 'shared',
                'delivery_type' => ClientProject::DELIVERY_PROJECT,
                'milestones' => [
                    ['title' => 'Only One Step', 'relative_days' => 5, 'weight' => 100],
                ],
            ])
            ->assertRedirect();

        $project->refresh();
        $this->assertEquals(5, $project->milestones()->count());
        $this->assertEquals('Website & Software Development', $project->template_snapshot['name']);

        // Complete first milestone (weight 15 out of 100 -> progress should be 15%)
        $firstMs = $project->milestones()->orderBy('sort_order')->firstOrFail();
        $this->actingAs($this->repA)
            ->put("/projects/{$project->id}/milestones/{$firstMs->id}", [
                'status' => 'completed',
                'developer_notes' => 'Scope signed off by client.',
                'mark_client_notified' => 1,
            ])
            ->assertRedirect();

        $project->refresh();
        $this->assertEquals(15, $project->progress_percent);
        $this->assertNotNull($project->last_client_update_at);

        // Switching to equal-weight progress: 1/5 completed -> 20%
        $this->actingAs($this->repA)
            ->post("/projects/{$project->id}/weighted-progress", ['use_weighted_progress' => 0])
            ->assertRedirect();

        $this->assertEquals(20, $project->fresh()->progress_percent);

        // All 6 workspace tabs render cleanly for Rep A & Sales Head
        foreach (['overview', 'milestones', 'updates', 'communication', 'files', 'settings'] as $tab) {
            $this->actingAs($this->repA)->get("/projects/{$project->id}?tab={$tab}")->assertOk();
            $this->actingAs($this->head)->get("/projects/{$project->id}?tab={$tab}")->assertOk();
        }

        // Strict RBAC: Rep B must get 403 on Rep A's project
        $this->actingAs($this->repB)->get("/projects/{$project->id}")->assertStatus(403);
        $this->actingAs($this->repB)->post("/projects/{$project->id}/updates", [
            'update_type' => 'developer_followup',
            'summary' => 'Unauthorized update attempt',
        ])->assertStatus(403);
    }

    public function test_recurring_service_cycles_preserve_history_and_project_stays_active(): void
    {
        $seoTpl = ProjectTemplate::where('name', 'SEO Services (Monthly)')->firstOrFail();

        $this->actingAs($this->repA)
            ->post('/projects', [
                'already_client_id' => $this->clientA->id,
                'service_id' => $this->seoService->id,
                'project_template_id' => $seoTpl->id,
                'project_title' => 'Al-Noor Monthly SEO',
                'delivery_type' => ClientProject::DELIVERY_RETAINER,
                'retainer_cadence' => 'monthly',
            ])
            ->assertRedirect();

        $project = ClientProject::where('project_title', 'Al-Noor Monthly SEO')->firstOrFail();
        $this->assertEquals(1, $project->cycles()->count());
        $cycle1 = $project->activeCycle();
        $this->assertEquals(4, $cycle1->milestones()->count());

        // Start Cycle 2 -> Cycle 1 marked completed, Cycle 2 active with cloned milestones, Project stays ACTIVE!
        $this->actingAs($this->repA)
            ->post("/projects/{$project->id}/cycles/next", [
                'label' => 'Cycle 2 · Next Month',
                'clone_milestones' => 1,
            ])
            ->assertRedirect();

        $project->refresh();
        $this->assertEquals(ClientProject::STATUS_ACTIVE, $project->status);
        $this->assertEquals(2, $project->cycles()->count());
        $this->assertEquals('completed', $cycle1->fresh()->status);
        $this->assertEquals('Cycle 2 · Next Month', $project->activeCycle()->label);
        $this->assertEquals(4, $project->activeCycle()->milestones()->count());
    }

    public function test_project_files_upload_health_calculation_templates_and_permission_aware_global_search(): void
    {
        Storage::fake('local');

        $project = ClientProject::create([
            'already_client_id' => $this->clientA->id,
            'service_id' => $this->webService->id,
            'owner_sales_person_id' => $this->repA->id,
            'project_title' => 'Al-Noor B2B Store',
            'delivery_type' => ClientProject::DELIVERY_PROJECT,
            'status' => ClientProject::STATUS_ACTIVE,
            'progress_percent' => 0,
        ]);

        // Overdue milestone -> project health automatically becomes Delayed
        ProjectMilestone::create([
            'client_project_id' => $project->id,
            'title' => 'Design Delivery',
            'due_date' => now('Asia/Karachi')->subDays(3)->toDateString(),
            'status' => 'in_progress',
            'sort_order' => 1,
        ]);
        $this->assertEquals(ClientProject::HEALTH_DELAYED, $project->fresh()->health['key']);

        // Upload categorized file to Files & Reports vault
        $this->actingAs($this->repA)
            ->post("/projects/{$project->id}/files", [
                'category' => 'client_approval',
                'document' => UploadedFile::fake()->createWithContent('design-signoff.pdf', "%PDF-1.4\n%Test PDF\n%%EOF"),
            ])
            ->assertRedirect();

        $this->assertEquals(1, $project->documents()->count());

        // Simulate Render ephemeral container redeploy wiping local disk -> file must auto-restore from DB backup!
        $uploadedDoc = $project->documents()->firstOrFail();
        Storage::delete($uploadedDoc->file_path);
        $this->assertFalse(Storage::exists($uploadedDoc->file_path));

        $this->actingAs($this->repA)->get("/documents/{$uploadedDoc->id}/download")->assertOk();
        $this->actingAs($this->repA)->get("/documents/{$uploadedDoc->id}/preview")->assertOk();
        $this->actingAs($this->repB)->get("/documents/{$uploadedDoc->id}/download")->assertStatus(403);

        // Sales Person can duplicate a shared template into My Templates without Sales Head approval
        $shared = ProjectTemplate::where('scope', 'shared')->firstOrFail();
        $this->actingAs($this->repA)
            ->post("/project-templates/{$shared->id}/duplicate")
            ->assertRedirect();

        $this->assertTrue(ProjectTemplate::where('created_by', $this->repA->id)->where('scope', 'personal')->exists());

        // Permission-aware Global Search: Rep A finds Al-Noor, Rep B does NOT!
        $resA = $this->actingAs($this->repA)->getJson('/search/global?q=Al-Noor')->assertOk();
        $this->assertNotEmpty($resA->json('groups'));

        $resB = $this->actingAs($this->repB)->getJson('/search/global?q=Al-Noor')->assertOk();
        $this->assertEmpty($resB->json('groups'));

        // Sales Head sees Al-Noor in Global Search
        $resHead = $this->actingAs($this->head)->getJson('/search/global?q=Al-Noor')->assertOk();
        $this->assertNotEmpty($resHead->json('groups'));
    }
}
