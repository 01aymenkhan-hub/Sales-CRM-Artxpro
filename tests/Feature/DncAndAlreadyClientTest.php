<?php

namespace Tests\Feature;

use App\Models\AlreadyClient;
use App\Models\DncRecord;
use App\Models\Lead;
use App\Services\DncService;
use App\Services\NormalizationService;
use App\Services\NotInterestedService;
use Tests\TestCase;

class DncAndAlreadyClientTest extends TestCase
{
    protected DncService $dncService;
    protected NotInterestedService $notInterestedService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dncService = app(DncService::class);
        $this->notInterestedService = app(NotInterestedService::class);
    }

    public function test_lead_creation_blocked_if_phone_in_global_dnc(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();

        // Add phone to Global DNC
        $this->dncService->addToDnc([
            'phone' => '+1 (555) 000-9999',
            'business_name' => 'Restricted Inc',
            'reason' => 'Client explicitly demanded never to be contacted.',
        ], $admin);

        // Booker attempts to create lead with matching phone
        $response = $this->actingAs($booker)->post(route('leads.store'), [
            'business_name' => 'Restricted Corp',
            'phone' => '+15550009999',
            'email' => 'info@restricted.com',
        ]);

        $response->assertSessionHasErrors(['phone']);
        $this->assertDatabaseMissing('leads', ['business_name' => 'Restricted Corp']);
    }

    public function test_user_can_add_lead_to_dnc_which_marks_lead_status_as_dnc(): void
    {
        $booker = $this->createBooker();

        $lead = Lead::create([
            'business_name' => 'Angry Prospect LLC',
            'phone' => '+15558887777',
            'phone_normalized' => NormalizationService::normalizePhone('+15558887777'),
            'assigned_booker_id' => $booker->id,
            'status' => 'contacted',
        ]);

        $this->actingAs($booker)->post(route('dnc.store'), [
            'lead_id' => $lead->id,
            'phone' => $lead->phone,
            'business_name' => $lead->business_name,
            'reason' => 'Threatened legal action if contacted again.',
        ]);

        $lead->refresh();
        $this->assertEquals('dnc', $lead->status);
        $this->assertDatabaseHas('dnc_records', [
            'phone_normalized' => NormalizationService::normalizePhone('+15558887777'),
            'is_active' => true,
        ]);
    }

    public function test_only_admin_can_remove_from_dnc_with_mandatory_reason_non_admin_forbidden(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();

        $dnc = $this->dncService->addToDnc([
            'phone' => '+15557776666',
            'business_name' => 'Mistaken DNC LLC',
            'reason' => 'Wrongly added',
        ], $admin);

        // Booker attempts to remove -> must be forbidden (403)
        $bookerResponse = $this->actingAs($booker)->post(route('dnc.remove', $dnc), [
            'removal_reason' => 'I want to call them again',
        ]);
        $bookerResponse->assertStatus(403);
        $dnc->refresh();
        $this->assertTrue((bool)$dnc->is_active);

        // Admin attempts removal without reason -> validation error
        $adminFailResponse = $this->actingAs($admin)->post(route('dnc.remove', $dnc), [
            'removal_reason' => '',
        ]);
        $adminFailResponse->assertSessionHasErrors(['removal_reason']);

        // Admin removes with valid reason -> success
        $adminSuccessResponse = $this->actingAs($admin)->post(route('dnc.remove', $dnc), [
            'removal_reason' => 'Client verified by Sales Head as new ownership of company.',
        ]);
        $adminSuccessResponse->assertRedirect();
        $dnc->refresh();
        $this->assertFalse((bool)$dnc->is_active);
        $this->assertEquals($admin->id, $dnc->removed_by);
    }

    public function test_already_client_registry_blocks_new_lead_creation(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();

        $existingLead = Lead::create([
            'business_name' => 'Enterprise Lead Orig',
            'phone' => '+15554321098',
            'phone_normalized' => NormalizationService::normalizePhone('+15554321098'),
            'status' => 'deal_won',
        ]);

        AlreadyClient::create([
            'lead_id' => $existingLead->id,
            'business_name' => 'Enterprise Client Group',
            'phone' => '+15554321098',
            'phone_normalized' => NormalizationService::normalizePhone('+15554321098'),
            'email' => 'contact@enterprise.com',
            'approved_deal_amount' => 50000.00,
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);

        $response = $this->actingAs($booker)->post(route('leads.store'), [
            'business_name' => 'Enterprise Lead Attempt',
            'phone' => '+1 (555) 432-1098',
            'email' => 'contact@enterprise.com',
        ]);

        $response->assertSessionHasErrors(['phone']);
    }

    public function test_not_interested_contact_restriction_releases_after_two_months(): void
    {
        $booker = $this->createBooker();

        $lead = Lead::create([
            'business_name' => 'Timing Not Right Corp',
            'phone' => '+15552223333',
            'phone_normalized' => NormalizationService::normalizePhone('+15552223333'),
            'assigned_booker_id' => $booker->id,
            'status' => 'not_interested',
            'not_interested_at' => now()->subDays(65),
            'not_interested_expires_at' => now()->subDays(5),
            'not_interested_by' => $booker->id,
        ]);

        $releasedCount = $this->notInterestedService->releaseExpiredRestrictions();

        $this->assertEquals(1, $releasedCount);
        $lead->refresh();
        $this->assertEquals('new', $lead->status);
        $this->assertNull($lead->not_interested_at);
        $this->assertNull($lead->not_interested_expires_at);
    }
}
