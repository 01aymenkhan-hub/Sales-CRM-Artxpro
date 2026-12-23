<?php

namespace Tests\Feature;

use App\Models\DealClosureRequest;
use App\Models\Lead;
use App\Services\NormalizationService;
use Tests\TestCase;

class DealClosureAndApprovalTest extends TestCase
{
    public function test_closer_can_submit_deal_closure_request(): void
    {
        $booker = $this->createBooker();
        $closer = $this->createCloser();

        $lead = Lead::create([
            'business_name' => 'Apex Logistics Corp',
            'phone' => '+15551234567',
            'phone_normalized' => NormalizationService::normalizePhone('+15551234567'),
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'negotiation',
        ]);

        $response = $this->actingAs($closer)->post(route('deals.store'), [
            'lead_id' => $lead->id,
            'deal_title' => 'Enterprise CRM Migration & Support',
            'services_sold' => 'Full data migration, onboarding, 12 months premium SLA',
            'deal_amount' => 24000.00,
            'currency' => 'USD',
            'payment_terms' => '50% upfront, 50% upon milestone completion',
            'items' => [
                ['name' => 'Data Migration', 'qty' => 1, 'price' => 8000],
                ['name' => 'SLA Support (12 mo)', 'qty' => 12, 'price' => 1333.33],
            ],
        ]);

        $response->assertRedirect();

        $deal = DealClosureRequest::where('lead_id', $lead->id)->first();
        $this->assertNotNull($deal);
        $this->assertEquals('pending_admin', $deal->status);
        $this->assertEquals(1, $deal->current_version);
        $this->assertEquals(24000.00, (float)$deal->deal_amount);

        // Version 1 snapshot verified
        $this->assertDatabaseHas('deal_closure_versions', [
            'deal_closure_request_id' => $deal->id,
            'version_number' => 1,
            'deal_amount' => 24000.00,
        ]);

        // Lead locked to closure_pending
        $lead->refresh();
        $this->assertEquals('closure_pending', $lead->status);
    }

    public function test_admin_can_review_and_return_with_questions(): void
    {
        $closer = $this->createCloser();
        $admin = $this->createAdmin();

        $lead = Lead::create([
            'business_name' => 'Summit Financials',
            'phone' => '+15552345678',
            'phone_normalized' => NormalizationService::normalizePhone('+15552345678'),
            'assigned_closer_id' => $closer->id,
            'status' => 'closure_pending',
        ]);

        $deal = DealClosureRequest::create([
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'deal_title' => 'Summit Financials Deal',
            'services_sold' => 'Custom reporting suite',
            'deal_amount' => 15000.00,
            'currency' => 'USD',
            'payment_terms' => 'Net 30',
            'status' => 'pending_admin',
            'current_version' => 1,
        ]);

        $response = $this->actingAs($admin)->post(route('deals.review', $deal), [
            'action' => 'return',
            'admin_notes' => 'Please confirm if data migration is included in this quoted price.',
        ]);

        $response->assertRedirect();
        $deal->refresh();
        $this->assertEquals('admin_returned', $deal->status);
        $this->assertEquals($admin->id, $deal->admin_reviewed_by);
        $this->assertStringContainsString('Please confirm', $deal->admin_review_notes);
    }

    public function test_closer_can_resubmit_deal_incrementing_version(): void
    {
        $closer = $this->createCloser();
        $admin = $this->createAdmin();

        $lead = Lead::create([
            'business_name' => 'Delta Media',
            'phone' => '+15553456789',
            'phone_normalized' => NormalizationService::normalizePhone('+15553456789'),
            'assigned_closer_id' => $closer->id,
            'status' => 'closure_pending',
        ]);

        $deal = DealClosureRequest::create([
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'deal_title' => 'Delta Media Package',
            'services_sold' => 'SEO & Outbound',
            'deal_amount' => 10000.00,
            'currency' => 'USD',
            'payment_terms' => 'Monthly retainer',
            'status' => 'admin_returned',
            'current_version' => 1,
            'admin_reviewed_by' => $admin->id,
            'admin_review_notes' => 'Can we adjust to 12000 to include training?',
        ]);

        $response = $this->actingAs($closer)->post(route('deals.resubmit', $deal), [
            'closer_response' => 'Client agreed to 12000 including 2 days staff training.',
            'deal_amount' => 12000.00,
            'services_sold' => 'SEO & Outbound + 2 days staff training',
            'payment_terms' => 'Monthly retainer ($1,000/mo)',
        ]);

        $response->assertRedirect();
        $deal->refresh();
        $this->assertEquals('resubmitted', $deal->status);
        $this->assertEquals(2, $deal->current_version);
        $this->assertEquals(12000.00, (float)$deal->deal_amount);

        $this->assertDatabaseHas('deal_closure_versions', [
            'deal_closure_request_id' => $deal->id,
            'version_number' => 2,
            'deal_amount' => 12000.00,
        ]);
    }

    public function test_admin_approval_creates_already_client_registry_entry_and_marks_deal_won(): void
    {
        $closer = $this->createCloser();
        $admin = $this->createAdmin();

        $lead = Lead::create([
            'business_name' => 'Omega Hardware Ltd',
            'client_name' => 'Bob Smith',
            'phone' => '+15559991111',
            'phone_normalized' => NormalizationService::normalizePhone('+15559991111'),
            'email' => 'bob@omega.com',
            'website' => 'https://omega.com',
            'assigned_closer_id' => $closer->id,
            'status' => 'closure_pending',
        ]);

        $deal = DealClosureRequest::create([
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'deal_title' => 'Omega Enterprise Deal',
            'services_sold' => 'POS Integration',
            'deal_amount' => 45000.00,
            'currency' => 'USD',
            'payment_terms' => 'Quarterly advance',
            'status' => 'pending_admin',
            'current_version' => 1,
        ]);

        $response = $this->actingAs($admin)->post(route('deals.review', $deal), [
            'action' => 'approve',
            'admin_notes' => 'Contract verified, initial deposit wired.',
        ]);

        $response->assertRedirect();
        $deal->refresh();
        $this->assertEquals('admin_approved', $deal->status);

        // Lead marked as deal_won
        $lead->refresh();
        $this->assertEquals('deal_won', $lead->status);

        // Globally registered in Already Clients Registry
        $this->assertDatabaseHas('already_clients', [
            'lead_id' => $lead->id,
            'deal_closure_request_id' => $deal->id,
            'business_name' => 'Omega Hardware Ltd',
            'phone_normalized' => NormalizationService::normalizePhone('+15559991111'),
            'approved_deal_amount' => 45000.00,
            'approved_by' => $admin->id,
        ]);
    }

    public function test_closer_cannot_approve_own_deal_closure_request(): void
    {
        $closer = $this->createCloser();

        $lead = Lead::create([
            'business_name' => 'Epsilon LLC',
            'phone' => '+15550001122',
            'phone_normalized' => NormalizationService::normalizePhone('+15550001122'),
            'assigned_closer_id' => $closer->id,
            'status' => 'closure_pending',
        ]);

        $deal = DealClosureRequest::create([
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'deal_title' => 'Epsilon Deal',
            'services_sold' => 'Consulting',
            'deal_amount' => 8000.00,
            'currency' => 'USD',
            'payment_terms' => 'Due on receipt',
            'status' => 'pending_admin',
            'current_version' => 1,
        ]);

        // Closer attempts to approve own deal -> forbidden (403)
        $response = $this->actingAs($closer)->post(route('deals.review', $deal), [
            'action' => 'approve',
            'admin_notes' => 'Self-approving my own deal',
        ]);

        $response->assertStatus(403);
        $deal->refresh();
        $this->assertEquals('pending_admin', $deal->status);
    }
}
