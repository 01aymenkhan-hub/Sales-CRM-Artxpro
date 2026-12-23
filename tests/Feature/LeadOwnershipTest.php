<?php

namespace Tests\Feature;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Services\LeadOwnershipService;
use App\Services\NormalizationService;
use Carbon\Carbon;
use Tests\TestCase;

class LeadOwnershipTest extends TestCase
{
    protected LeadOwnershipService $ownershipService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ownershipService = app(LeadOwnershipService::class);
    }

    public function test_booker_can_create_lead_and_gets_ownership(): void
    {
        $booker = $this->createBooker();

        $response = $this->actingAs($booker)->post(route('leads.store'), [
            'business_name' => 'Acme Corporation',
            'phone' => '+1 (555) 234-5678',
            'client_name' => 'John Doe',
            'email' => 'john@acme.com',
            'country' => 'United States',
            'city' => 'New York',
            'lead_source' => 'cold_call',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('leads', [
            'business_name' => 'Acme Corporation',
            'assigned_booker_id' => $booker->id,
            'phone_normalized' => NormalizationService::normalizePhone('+1 (555) 234-5678'),
        ]);

        $lead = Lead::where('business_name', 'Acme Corporation')->first();
        $this->assertNotNull($lead->ownership_started_at);
        $this->assertNotNull($lead->ownership_expires_at);
    }

    public function test_duplicate_phone_number_is_blocked_for_different_booker(): void
    {
        $booker1 = $this->createBooker();
        $booker2 = $this->createBooker();

        // Booker 1 creates lead
        $this->actingAs($booker1)->post(route('leads.store'), [
            'business_name' => 'First Tech Ltd',
            'phone' => '+15559876543',
            'email' => 'tech@first.com',
        ]);

        // Booker 2 attempts to create lead with same phone
        $response = $this->actingAs($booker2)->post(route('leads.store'), [
            'business_name' => 'Second Company Ltd',
            'phone' => '+1 (555) 987-6543', // Same phone formatted differently
            'email' => 'other@second.com',
        ]);

        $response->assertSessionHasErrors(['phone']);
    }

    public function test_two_month_ownership_rule_releases_inactive_leads(): void
    {
        $booker = $this->createBooker();

        $lead = Lead::create([
            'business_name' => 'Inactive Corp',
            'phone' => '+15551112222',
            'phone_normalized' => '15551112222',
            'assigned_booker_id' => $booker->id,
            'ownership_started_at' => now()->subDays(65),
            'ownership_expires_at' => now()->subDays(5),
            'status' => 'contacted',
        ]);

        $released = $this->ownershipService->evaluateExpiredOwnerships();

        $this->assertEquals(1, $released);
        $lead->refresh();
        $this->assertNull($lead->assigned_booker_id);
        $this->assertEquals('new', $lead->status);
    }

    public function test_two_month_ownership_is_retained_if_scheduled_meeting_exists(): void
    {
        $booker = $this->createBooker();
        $closer = $this->createCloser();
        $admin = $this->createAdmin();

        $lead = Lead::create([
            'business_name' => 'Active Meeting Corp',
            'phone' => '+15553334444',
            'phone_normalized' => '15553334444',
            'assigned_booker_id' => $booker->id,
            'ownership_started_at' => now()->subDays(65),
            'ownership_expires_at' => now()->subDays(2),
            'status' => 'meeting_scheduled',
        ]);

        Meeting::create([
            'lead_id' => $lead->id,
            'meeting_type' => 'first_meeting',
            'booked_by_id' => $booker->id,
            'closer_id' => $closer->id,
            'sales_head_id' => $admin->id,
            'scheduled_start_utc' => now()->addDays(2),
            'scheduled_end_utc' => now()->addDays(2)->addHour(),
            'status' => 'confirmed',
            'title' => 'First Discovery Meeting',
        ]);

        $released = $this->ownershipService->evaluateExpiredOwnerships();

        $this->assertEquals(0, $released);
        $lead->refresh();
        $this->assertEquals($booker->id, $lead->assigned_booker_id);
        $this->assertTrue($lead->ownership_expires_at->isFuture());
    }

    public function test_two_month_ownership_is_retained_if_pending_followup_exists(): void
    {
        $booker = $this->createBooker();

        $lead = Lead::create([
            'business_name' => 'Pending Followup Corp',
            'phone' => '+15554445555',
            'phone_normalized' => '15554445555',
            'assigned_booker_id' => $booker->id,
            'ownership_started_at' => now()->subDays(65),
            'ownership_expires_at' => now()->subDays(1),
            'status' => 'follow_up_required',
        ]);

        FollowUp::create([
            'lead_id' => $lead->id,
            'assigned_to' => $booker->id,
            'created_by' => $booker->id,
            'task_type' => 'call',
            'title' => 'Follow up on proposal',
            'due_date' => now()->addDay(),
            'status' => 'pending',
            'description' => 'Call back regarding pricing questions',
        ]);

        $released = $this->ownershipService->evaluateExpiredOwnerships();

        $this->assertEquals(0, $released);
        $lead->refresh();
        $this->assertEquals($booker->id, $lead->assigned_booker_id);
        $this->assertTrue($lead->ownership_expires_at->isFuture());
    }
}
