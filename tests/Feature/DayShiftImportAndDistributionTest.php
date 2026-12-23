<?php

namespace Tests\Feature;

use App\Models\AdLeadSource;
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
use Tests\TestCase;

class DayShiftImportAndDistributionTest extends TestCase
{
    use RefreshDatabase;

    protected User $head;
    protected User $rep1;
    protected User $rep2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RoleSeeder::class,
            PipelineStageSeeder::class,
            SystemSettingSeeder::class,
            ServiceSeeder::class,
        ]);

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
    }

    public function test_day_shift_csv_import_enforces_three_compulsory_fields_and_saves_optional_fields(): void
    {
        $csv = implode("\n", [
            'Company Name,Contact Number,Lead Name,Designation,Birthday,Email Address,Lead Source',
            'Alpha Builders,+923001112233,Bilal Raza,Director,1990-05-12,bilal@alphabuilders.pk,Facebook Ads',
            'Beta Clinic,+923214445566,Dr. Sana,Founder,1987-09-18,sana@betaclinic.pk,Google Ads',
            'Missing Lead Name Co,+923337778899,,Manager,,,Instagram Ads',
        ]);

        $file = UploadedFile::fake()->createWithContent('day_shift_leads.csv', $csv);

        $this->actingAs($this->head)
            ->post('/lead-import/direct', [
                'import_file' => $file,
                'source_of_lead' => 'Facebook Ads',
                'assignment_mode' => 'pool',
            ])
            ->assertRedirect();

        $this->assertEquals(2, Lead::count());
        $alpha = Lead::where('business_name', 'Alpha Builders')->firstOrFail();
        $this->assertEquals('Bilal Raza', $alpha->client_name);
        $this->assertEquals('Director', $alpha->designation);
        $this->assertEquals('1990-05-12', $alpha->birthday->format('Y-m-d'));
        $this->assertEquals('bilal@alphabuilders.pk', $alpha->email);
        $this->assertEquals('Facebook Ads', $alpha->source_of_lead);
        $this->assertEquals('unassigned', $alpha->lead_pool_status);
        $this->assertNull($alpha->assigned_sales_person_id);
    }

    public function test_paid_ad_webhooks_ingest_into_pool_and_sales_head_can_split_equally_and_assign_specifically(): void
    {
        AdLeadSource::create([
            'provider' => 'google_ads',
            'display_name' => 'Google Ads Lead Form',
            'webhook_secret' => 'test-google-key',
            'auto_distribute_mode' => 'manual',
            'is_active' => true,
        ]);

        foreach ([1, 2, 3] as $i) {
            $this->postJson('/webhooks/leads/google', [
                'google_key' => 'test-google-key',
                'lead_id' => 'glead_' . $i,
                'campaign_name' => 'Karachi Website Ads',
                'user_column_data' => [
                    ['column_id' => 'COMPANY_NAME', 'string_value' => "Google Co {$i}"],
                    ['column_id' => 'FULL_NAME', 'string_value' => "Contact {$i}"],
                    ['column_id' => 'PHONE_NUMBER', 'string_value' => "+92300555000{$i}"],
                    ['column_id' => 'EMAIL', 'string_value' => "lead{$i}@googleco.pk"],
                ],
            ])->assertOk()->assertJson(['ok' => true, 'status' => 'ingested']);
        }

        $this->assertEquals(3, Lead::where('lead_pool_status', 'unassigned')->count());

        $lead1 = Lead::where('business_name', 'Google Co 1')->firstOrFail();
        $this->actingAs($this->head)
            ->post('/lead-distribution/specific', [
                'lead_ids' => [$lead1->id],
                'sales_person_id' => $this->rep2->id,
            ])
            ->assertRedirect();

        $this->assertEquals($this->rep2->id, $lead1->fresh()->assigned_sales_person_id);
        $this->assertEquals('assigned', $lead1->fresh()->lead_pool_status);

        $this->actingAs($this->head)
            ->post('/lead-distribution/equal', [
                'sales_person_ids' => [$this->rep1->id, $this->rep2->id],
            ])
            ->assertRedirect();

        $this->assertEquals(0, Lead::where('lead_pool_status', 'unassigned')->count());
        $this->assertEquals(1, Lead::where('assigned_sales_person_id', $this->rep1->id)->count());
        $this->assertEquals(2, Lead::where('assigned_sales_person_id', $this->rep2->id)->count());
    }

    public function test_both_sales_head_and_sales_person_can_manage_services_catalog(): void
    {
        $this->actingAs($this->rep1)
            ->post('/services', [
                'name' => 'Shopify Custom Theme',
                'default_delivery_type' => 'project_milestone',
                'description' => 'Custom Shopify storefront development',
            ])
            ->assertRedirect();

        $svc = Service::where('name', 'Shopify Custom Theme')->firstOrFail();
        $this->assertEquals($this->rep1->id, $svc->created_by);

        $this->actingAs($this->head)
            ->put("/services/{$svc->id}", [
                'name' => 'Shopify Plus Retainer',
                'default_delivery_type' => 'recurring_retainer',
                'default_cadence' => 'monthly',
                'is_active' => 1,
            ])
            ->assertRedirect();

        $this->assertEquals('recurring_retainer', $svc->fresh()->default_delivery_type);
        $this->assertEquals('monthly', $svc->fresh()->default_cadence);
    }
}
