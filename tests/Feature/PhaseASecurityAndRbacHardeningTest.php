<?php

namespace Tests\Feature;

use App\Models\AlreadyClient;
use App\Models\DealClosureRequest;
use App\Models\Document;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\ReschedulingRequest;
use App\Models\UserWorkingSchedule;
use App\Services\LeadOwnershipService;
use App\Services\NormalizationService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhaseASecurityAndRbacHardeningTest extends TestCase
{
    protected function enableFullWeekSchedule($closer): void
    {
        for ($d = 0; $d <= 6; $d++) {
            UserWorkingSchedule::updateOrCreate(
                ['user_id' => $closer->id, 'day_of_week' => $d],
                [
                    'is_working_day' => true,
                    'start_time' => '00:00:00',
                    'end_time' => '23:59:00',
                    'break_start_time' => null,
                    'break_end_time' => null,
                ]
            );
        }
    }

    public function test_login_hides_demo_credentials_outside_local_debug_and_adds_security_headers_and_per_account_throttle(): void
    {
        // In testing environment (not local), demo credentials must NEVER be leaked in login HTML
        $res = $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Password123!')
            ->assertDontSee('admin@crm.test');

        // HTTP security headers present on web responses
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertTrue($res->headers->has('Content-Security-Policy'));

        // Per-account login brute-force protection locks after 5 failed attempts even if IP varies
        $user = $this->createBooker(['email' => 'locked.booker@crm.test']);
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0." . ($i + 1)])
                ->post(route('login.post'), [
                    'email' => $user->email,
                    'password' => 'WrongPass999!',
                ])
                ->assertSessionHasErrors('email');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->post(route('login.post'), [
                'email' => $user->email,
                'password' => 'Password123!', // even valid password blocked during lockout window
            ])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_deactivated_user_is_immediately_blocked_from_all_authenticated_routes_and_admin_cannot_self_deactivate(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker(['status' => 'active']);

        // Admin cannot deactivate their own account
        $this->actingAs($admin)->put(route('users.update', $admin->id), [
            'name' => $admin->name,
            'email' => $admin->email,
            'country' => $admin->country ?: 'United States',
            'timezone' => $admin->timezone ?: 'UTC',
            'status' => 'inactive',
        ])->assertSessionHasErrors('status');
        $this->assertEquals('active', $admin->fresh()->status);

        // Deactivate Booker -> immediately blocked on auth-only routes like /dashboard, /leads, /reports, /notifications
        $booker->update(['status' => 'inactive']);
        foreach (['dashboard', 'leads.index', 'reports.index', 'notifications.index', 'dnc.index'] as $routeName) {
            $this->actingAs($booker->fresh())
                ->get(route($routeName))
                ->assertRedirect(route('login'));
            $this->assertGuest();
        }
    }

    public function test_horizontal_idor_blocked_on_meeting_outcome_followup_booking_and_rescheduling(): void
    {
        $admin = $this->createAdmin();
        $bookerA = $this->createBooker();
        $closerA = $this->createCloser();
        $closerB = $this->createCloser();
        $this->enableFullWeekSchedule($closerA);
        $this->enableFullWeekSchedule($closerB);

        $leadA = Lead::create([
            'business_name' => 'Alpha Protected Corp',
            'phone' => '+15551112233',
            'phone_normalized' => NormalizationService::normalizePhone('+15551112233'),
            'assigned_booker_id' => $bookerA->id,
            'assigned_closer_id' => $closerA->id,
            'status' => 'meeting_scheduled',
        ]);

        $meetingA = Meeting::create([
            'lead_id' => $leadA->id,
            'booked_by_id' => $bookerA->id,
            'closer_id' => $closerA->id,
            'sales_head_id' => $admin->id,
            'title' => 'Alpha Discovery',
            'scheduled_start_utc' => now()->addDays(2),
            'scheduled_end_utc' => now()->addDays(2)->addHour(),
            'duration_minutes' => 60,
            'client_timezone' => 'UTC',
            'closer_timezone' => 'UTC',
            'status' => 'confirmed',
            'is_first_meeting' => true,
        ]);

        // 1. Closer B CANNOT record outcome on Closer A's meeting (403)
        $this->actingAs($closerB)->post(route('meetings.outcome', $meetingA->id), [
            'attendance_status' => 'meeting_held',
            'outcome' => 'deal_lost',
            'outcome_notes' => 'Unauthorized overwrite attempt',
        ])->assertStatus(403);
        $this->assertEquals('meeting_scheduled', $leadA->fresh()->status);

        // 2. Closer B CANNOT book follow-up meeting on Closer A's lead (403)
        $this->actingAs($closerB)->post(route('meetings.followup.store', $leadA->id), [
            'meeting_date' => now()->addDays(4)->format('Y-m-d'),
            'meeting_time' => '14:00',
            'client_timezone' => 'UTC',
            'meeting_type' => 'demo',
            'agenda' => 'Unauthorized follow-up',
        ])->assertStatus(403);
        $this->assertEquals(1, Meeting::where('lead_id', $leadA->id)->count());

        // 3. Closer B CANNOT view Closer A's rescheduling request (403) and does not see it on index
        $resched = ReschedulingRequest::create([
            'meeting_id' => $meetingA->id,
            'requested_by' => $bookerA->id,
            'requested_start_utc' => now()->addDays(5),
            'requested_end_utc' => now()->addDays(5)->addHour(),
            'client_timezone' => 'UTC',
            'reason' => 'Executive travel conflict',
            'status' => 'pending_admin',
        ]);
        $this->actingAs($closerB)->get(route('rescheduling.show', $resched->id))->assertStatus(403);
        $this->actingAs($closerB)->get(route('rescheduling.index'))
            ->assertOk()
            ->assertDontSee('Alpha Protected Corp');

        // Closer A CAN view their own rescheduling request
        $this->actingAs($closerA)->get(route('rescheduling.show', $resched->id))->assertOk();
    }

    public function test_reports_exports_print_and_already_clients_enforce_strict_role_isolation(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closerA = $this->createCloser();
        $closerB = $this->createCloser();

        $lead = Lead::create([
            'business_name' => 'Secret Client LLC',
            'client_name' => 'VIP Founder',
            'phone' => '+15559990011',
            'phone_normalized' => NormalizationService::normalizePhone('+15559990011'),
            'email' => 'vip@secretclient.test',
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closerA->id,
            'status' => 'deal_won',
        ]);

        $deal = DealClosureRequest::create([
            'lead_id' => $lead->id,
            'closer_id' => $closerA->id,
            'deal_title' => 'Enterprise Suite',
            'services_sold' => 'Annual Plan',
            'deal_amount' => 45000,
            'currency' => 'USD',
            'payment_terms' => 'Net 15',
            'status' => 'admin_approved',
            'current_version' => 1,
            'admin_reviewed_by' => $admin->id,
            'admin_reviewed_at' => now(),
        ]);

        $ac = AlreadyClient::create([
            'lead_id' => $lead->id,
            'deal_closure_request_id' => $deal->id,
            'business_name' => $lead->business_name,
            'client_name' => $lead->client_name,
            'phone' => $lead->phone,
            'phone_normalized' => $lead->phone_normalized,
            'email' => $lead->email,
            'approved_deal_amount' => 45000,
            'currency' => 'USD',
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);

        // Cross-role CSV exports blocked with 403
        $this->actingAs($booker)->get(route('reports.export', ['type' => 'closers']))->assertStatus(403);
        $this->actingAs($booker)->get(route('reports.export', ['type' => 'deals']))->assertStatus(403);
        $this->actingAs($closerA)->get(route('reports.export', ['type' => 'bookers']))->assertStatus(403);

        // Invalid date query on /reports handled cleanly (200, never 500)
        $this->actingAs($admin)->get(route('reports.index', ['start_date' => 'not-a-date']))->assertOk();

        // Print report scoped for Booker (no company-wide $45,000 revenue leak)
        $this->actingAs($booker)->get(route('reports.print'))
            ->assertOk()
            ->assertDontSee('45,000');

        // Already Clients: Booker sees suppression entry WITHOUT revenue or email, and gets 403 on show()
        $this->actingAs($booker)->get(route('already_clients.index'))
            ->assertOk()
            ->assertSee('Secret Client LLC')
            ->assertDontSee('45,000.00')
            ->assertDontSee('vip@secretclient.test');
        $this->actingAs($booker)->get(route('already_clients.show', $ac->id))->assertStatus(403);

        // Unassigned Closer B also gets 403 on show(); assigned Closer A & Admin get 200
        $this->actingAs($closerB)->get(route('already_clients.show', $ac->id))->assertStatus(403);
        $this->actingAs($closerA)->get(route('already_clients.show', $ac->id))->assertOk();
        $this->actingAs($admin)->get(route('already_clients.show', $ac->id))->assertOk();
    }

    public function test_lead_status_governance_deal_state_machine_dnc_protection_and_ownership_expiry_safety(): void
    {
        $admin = $this->createAdmin();
        $bookerA = $this->createBooker();
        $bookerB = $this->createBooker();
        $closer = $this->createCloser();
        $this->enableFullWeekSchedule($closer);

        $lead = Lead::create([
            'business_name' => 'Governance Target Co',
            'phone' => '+15553332211',
            'phone_normalized' => NormalizationService::normalizePhone('+15553332211'),
            'assigned_booker_id' => $bookerA->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'contacted',
        ]);

        // 1. Booker CANNOT bypass Deal Approval via leads.status
        $this->actingAs($bookerA)->post(route('leads.status', $lead->id), ['status' => 'deal_won'])
            ->assertSessionHasErrors('status');
        $this->assertEquals('contacted', $lead->fresh()->status);

        // 2. Booker B CANNOT add Booker A's lead to Global DNC (403)
        $this->actingAs($bookerB)->post(route('dnc.store'), [
            'lead_id' => $lead->id,
            'phone' => $lead->phone,
            'reason' => 'Unauthorized DNC sabotage',
        ])->assertStatus(403);
        $this->assertEquals('contacted', $lead->fresh()->status);

        // 3. Newly booked future meeting seeds attendance as 'pending' (NOT 'meeting_held')
        $this->actingAs($bookerA)->post(route('meetings.store'), [
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'meeting_date' => Carbon::now('UTC')->addDays(3)->format('Y-m-d'),
            'meeting_time' => '15:00',
            'client_timezone' => 'UTC',
        ])->assertRedirect();

        $meeting = Meeting::where('lead_id', $lead->id)->firstOrFail();
        $this->assertEquals('pending', $meeting->attendance?->overall_status);

        // 4. Double Admin Approval is idempotent (only 1 AlreadyClient row) & Closer CANNOT resubmit an approved deal
        $deal = DealClosureRequest::create([
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'deal_title' => 'Locked Deal',
            'services_sold' => 'Core License',
            'deal_amount' => 15000,
            'currency' => 'USD',
            'payment_terms' => 'Upfront',
            'status' => 'pending_admin',
            'current_version' => 1,
        ]);

        $this->actingAs($admin)->post(route('deals.review', $deal->id), [
            'action' => 'approve',
            'admin_notes' => 'Verified contract and payment terms.',
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('deals.review', $deal->id), [
            'action' => 'approve',
            'admin_notes' => 'Duplicate click attempt.',
        ])->assertSessionHasErrors('action');

        $this->assertEquals(1, AlreadyClient::where('deal_closure_request_id', $deal->id)->count());

        $this->actingAs($closer)->post(route('deals.resubmit', $deal->id), [
            'closer_response' => 'Attempting to alter approved deal',
            'deal_amount' => 99999,
            'services_sold' => 'Altered',
            'payment_terms' => 'None',
        ])->assertSessionHasErrors('closer_response');

        $deal->refresh();
        $this->assertEquals('admin_approved', $deal->status);
        $this->assertEquals(15000.0, (float) $deal->deal_amount);

        // 5. Two-Month Ownership Expiry NEVER resets deal_won leads back to 'new'
        $lead->update([
            'status' => 'deal_won',
            'ownership_started_at' => now()->subMonths(4),
            'ownership_expires_at' => now()->subDays(5),
        ]);
        app(LeadOwnershipService::class)->evaluateExpiredOwnerships();
        $lead->refresh();
        $this->assertEquals('deal_won', $lead->status);
        $this->assertEquals($bookerA->id, $lead->assigned_booker_id);
    }

    public function test_web_push_ssrf_blocked_lead_edit_dnc_blocked_and_document_contract_isolation(): void
    {
        Storage::fake('local');
        config([
            'services.webpush.subject' => 'mailto:audit@crm.test',
            'services.webpush.public_key' => 'BTestPublicKey',
            'services.webpush.private_key' => 'TestPrivateKey',
        ]);

        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser();

        // 1. SSRF endpoints strictly rejected (422)
        foreach ([
            'http://127.0.0.1:8080/ssrf',
            'https://169.254.169.254/latest/meta-data/',
            'https://localhost/internal',
            'http://fcm.googleapis.com/insecure',
        ] as $badEndpoint) {
            $this->actingAs($booker)->postJson(route('notifications.push.subscribe'), [
                'endpoint' => $badEndpoint,
                'public_key' => 'BKey',
                'auth_token' => 'Auth',
            ])->assertStatus(422);
        }

        // 2. Lead edit CANNOT change phone to a DNC number
        $this->actingAs($admin)->post(route('dnc.store'), [
            'phone' => '+15556667788',
            'reason' => 'Legal opt-out request',
        ])->assertRedirect();

        $lead = Lead::create([
            'business_name' => 'Editable Prospect',
            'phone' => '+15550009999',
            'phone_normalized' => NormalizationService::normalizePhone('+15550009999'),
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'contacted',
        ]);

        $this->actingAs($booker)->put(route('leads.update', $lead->id), [
            'business_name' => 'Editable Prospect',
            'phone' => '+15556667788',
        ])->assertSessionHasErrors('phone');
        $this->assertEquals('+15550009999', $lead->fresh()->phone_normalized);

        // 3. Deal contract documents cannot be downloaded by Bookers or deleted after Admin approval
        $deal = DealClosureRequest::create([
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'deal_title' => 'Approved Contract Deal',
            'services_sold' => 'Enterprise',
            'deal_amount' => 20000,
            'currency' => 'USD',
            'payment_terms' => 'Net 30',
            'status' => 'admin_approved',
            'current_version' => 1,
        ]);

        $storedPath = UploadedFile::fake()->create('signed_contract.pdf', 100, 'application/pdf')->store('deal_documents/' . $deal->id);
        $contractDoc = Document::create([
            'lead_id' => $lead->id,
            'deal_closure_request_id' => $deal->id,
            'uploaded_by' => $closer->id,
            'file_name' => basename($storedPath),
            'original_name' => 'signed_contract.pdf',
            'file_path' => $storedPath,
            'file_size_bytes' => 1024,
            'mime_type' => 'application/pdf',
            'file_extension' => 'pdf',
            'category' => 'contract',
        ]);

        $this->actingAs($booker)->get(route('documents.download', $contractDoc->id))->assertStatus(403);
        $this->actingAs($closer)->get(route('documents.download', $contractDoc->id))->assertOk();
        $this->actingAs($closer)->delete(route('documents.destroy', $contractDoc->id))->assertStatus(403);
    }
}
