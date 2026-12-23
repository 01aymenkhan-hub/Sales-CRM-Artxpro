<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Services\NormalizationService;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    public function test_booker_cannot_view_or_edit_another_bookers_lead(): void
    {
        $booker1 = $this->createBooker(['name' => 'Booker One']);
        $booker2 = $this->createBooker(['name' => 'Booker Two']);

        $lead = Lead::create([
            'business_name' => 'Confidential Corp',
            'phone' => '+15550010001',
            'phone_normalized' => NormalizationService::normalizePhone('+15550010001'),
            'assigned_booker_id' => $booker1->id,
            'status' => 'new',
        ]);

        // Booker 2 tries to view Booker 1's lead -> 403 Forbidden
        $responseShow = $this->actingAs($booker2)->get(route('leads.show', $lead));
        $responseShow->assertStatus(403);

        // Booker 2 tries to edit Booker 1's lead -> 403 Forbidden
        $responseEdit = $this->actingAs($booker2)->get(route('leads.edit', $lead));
        $responseEdit->assertStatus(403);

        // Booker 2 tries to update Booker 1's lead -> 403 Forbidden
        $responseUpdate = $this->actingAs($booker2)->put(route('leads.update', $lead), [
            'business_name' => 'Hijacked Corp',
            'phone' => '+15550010001',
        ]);
        $responseUpdate->assertStatus(403);
    }

    public function test_booker_cannot_access_closer_pipeline(): void
    {
        $booker = $this->createBooker();

        $response = $this->actingAs($booker)->get(route('pipeline.index'));
        $response->assertStatus(403);
    }

    public function test_closer_cannot_create_leads_directly(): void
    {
        $closer = $this->createCloser();

        $responseCreate = $this->actingAs($closer)->get(route('leads.create'));
        $responseCreate->assertStatus(403);

        $responseStore = $this->actingAs($closer)->post(route('leads.store'), [
            'business_name' => 'Unauthorized Lead',
            'phone' => '+15551239999',
        ]);
        $responseStore->assertStatus(403);
    }

    public function test_non_admin_cannot_access_user_management_or_audit_logs(): void
    {
        $booker = $this->createBooker();
        $closer = $this->createCloser();

        // Booker blocked
        $this->actingAs($booker)->get(route('users.index'))->assertStatus(403);
        $this->actingAs($booker)->get(route('audit_logs.index'))->assertStatus(403);

        // Closer blocked
        $this->actingAs($closer)->get(route('users.index'))->assertStatus(403);
        $this->actingAs($closer)->get(route('audit_logs.index'))->assertStatus(403);
    }

    public function test_admin_has_full_unrestricted_access(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();

        $lead = Lead::create([
            'business_name' => 'Omni Global',
            'phone' => '+15559871111',
            'phone_normalized' => NormalizationService::normalizePhone('+15559871111'),
            'assigned_booker_id' => $booker->id,
            'status' => 'new',
        ]);

        // Admin can view any lead
        $this->actingAs($admin)->get(route('leads.show', $lead))->assertStatus(200);

        // Admin can view user management
        $this->actingAs($admin)->get(route('users.index'))->assertStatus(200);

        // Admin can view pipeline
        $this->actingAs($admin)->get(route('pipeline.index'))->assertStatus(200);

        // Admin can view audit logs
        $this->actingAs($admin)->get(route('audit_logs.index'))->assertStatus(200);

        // Admin can view reports
        $this->actingAs($admin)->get(route('reports.index'))->assertStatus(200);
    }
}
