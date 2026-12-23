<?php

namespace Tests\Feature;

use App\Models\AlreadyClient;
use App\Models\ClientProject;
use App\Models\CrmNotification;
use App\Models\DealClosureRequest;
use App\Models\Lead;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\PipelineStageSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ServiceSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DealPaymentReceiptCrossSellAndProjectsTest extends TestCase
{
    use RefreshDatabase;

    protected User $head;
    protected User $rep1;
    protected User $rep2;
    protected Service $webService;
    protected Service $smmService;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([RoleSeeder::class, PipelineStageSeeder::class, SystemSettingSeeder::class, ServiceSeeder::class]);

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

        $this->rep1 = User::create([
            'name' => 'Hamza Ali',
            'email' => 'hamza@artxpro.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $spRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->rep2 = User::create([
            'name' => 'Ayesha Khan',
            'email' => 'ayesha@artxpro.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $spRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->webService = Service::where('name', 'Website Development')->firstOrFail();
        $this->smmService = Service::where('name', 'Social Media Marketing')->firstOrFail();
    }

    public function test_deal_stays_open_until_payment_receipt_then_wins_creates_project_and_allows_owner_only_cross_sell(): void
    {
        $lead = Lead::create([
            'business_name' => 'Pearl Hospitality',
            'client_name' => 'Kamran Shah',
            'phone' => '+923217778899',
            'phone_normalized' => '+923217778899',
            'email' => 'kamran@pearl.pk',
            'service_id' => $this->webService->id,
            'assigned_sales_person_id' => $this->rep1->id,
            'assigned_booker_id' => $this->rep1->id,
            'status' => 'proposal_sent',
        ]);

        $this->actingAs($this->rep1)
            ->post('/deals', [
                'lead_id' => $lead->id,
                'service_id' => $this->webService->id,
                'deal_title' => 'Pearl Corporate Website',
                'services_sold' => 'Website Development',
                'delivery_type' => 'project_milestone',
                'deal_amount' => 250000,
                'currency' => 'PKR',
                'payment_terms' => '50% Advance',
            ])
            ->assertRedirect();

        $deal = DealClosureRequest::firstOrFail();
        $this->assertEquals('awaiting_payment_receipt', $deal->status);
        $this->assertEquals('new_client', $deal->client_type);
        $this->assertNotEquals('deal_won', $lead->fresh()->status);
        $this->assertEquals(0, AlreadyClient::count());
        $this->assertEquals(0, ClientProject::count());

        $receipt = UploadedFile::fake()->create('bank_transfer_receipt.pdf', 120, 'application/pdf');
        $this->actingAs($this->rep1)
            ->post("/deals/{$deal->id}/payment-receipt", [
                'payment_receipt' => $receipt,
                'payment_reference' => 'IBFT-559922',
            ])
            ->assertRedirect()
            ->assertSessionHas('deal_won_congrats');

        $deal->refresh();
        $this->assertEquals('deal_won', $deal->status);
        $this->assertNotNull($deal->payment_receipt_document_id);
        $this->assertEquals('deal_won', $lead->fresh()->status);

        $alreadyClient = AlreadyClient::firstOrFail();
        $this->assertEquals($this->rep1->id, $alreadyClient->owner_sales_person_id);
        $this->assertEquals(250000.0, (float) $alreadyClient->approved_deal_amount);

        $project = ClientProject::firstOrFail();
        $this->assertEquals('project_milestone', $project->delivery_type);
        $this->assertEquals('new_client', $project->client_type);
        $this->assertTrue(CrmNotification::where('user_id', $this->head->id)->exists());

        $this->actingAs($this->rep1)
            ->put("/projects/{$project->id}", [
                'project_title' => $project->project_title,
                'assigned_team_member' => 'Umar Web Dev',
                'assigned_team_role' => 'Senior Developer',
                'delivery_type' => 'project_milestone',
                'status' => 'active',
                'progress_percent' => 35,
            ])
            ->assertRedirect();

        $this->actingAs($this->rep1)
            ->post("/projects/{$project->id}/milestones", [
                'title' => 'Homepage UI Design',
                'status' => 'completed',
                'developer_notes' => 'Approved on Figma',
            ])
            ->assertRedirect();

        $this->actingAs($this->rep1)
            ->post("/projects/{$project->id}/updates", [
                'update_type' => 'client_whatsapp_update',
                'summary' => 'Shared staging link in client WhatsApp group.',
                'shared_in_client_group' => 1,
                'progress_percent' => 60,
            ])
            ->assertRedirect();

        $this->assertNotNull($project->fresh()->last_client_update_at);

        $this->actingAs($this->rep2)
            ->get("/already-clients/{$alreadyClient->id}")
            ->assertStatus(403);

        $this->actingAs($this->rep2)
            ->post("/already-clients/{$alreadyClient->id}/approach-service", [
                'service_id' => $this->smmService->id,
            ])
            ->assertSessionHasErrors('service_id');

        $this->actingAs($this->rep1)
            ->post("/already-clients/{$alreadyClient->id}/approach-service", [
                'service_id' => $this->smmService->id,
                'notes' => 'Client asked for Instagram & Facebook retainer',
            ])
            ->assertRedirect();

        $crossSellLead = Lead::where('already_client_id', $alreadyClient->id)
            ->where('id', '!=', $lead->id)
            ->firstOrFail();
        $this->assertEquals('existing_client', $crossSellLead->client_type);
        $this->assertEquals($this->smmService->id, $crossSellLead->service_id);
        $this->assertEquals($this->rep1->id, $crossSellLead->assigned_sales_person_id);
    }
}
