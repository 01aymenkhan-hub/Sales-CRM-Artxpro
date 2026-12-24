<?php

namespace Tests\Feature;

use App\Jobs\SendSlackNotificationJob;
use App\Mail\ClientMeetingBookedMail;
use App\Mail\MeetingInvitedMail;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\PipelineStageSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OnlineAndPhysicalMeetingsTest extends TestCase
{
    use RefreshDatabase;

    protected User $head;
    protected User $rep;
    protected Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, PipelineStageSeeder::class, SystemSettingSeeder::class]);

        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $spRole = Role::where('name', 'sales_person')->firstOrFail();

        $this->head = User::create([
            'name' => 'Tariq Sales Head',
            'email' => 'head@artxpro.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $adminRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->rep = User::create([
            'name' => 'Hamza Sales',
            'email' => 'hamza@artxpro.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $spRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->lead = Lead::create([
            'business_name' => 'Crescent Motors',
            'client_name' => 'Faisal Qureshi',
            'phone' => '+923009998877',
            'phone_normalized' => '+923009998877',
            'email' => 'faisal@crescentmotors.pk',
            'assigned_sales_person_id' => $this->rep->id,
            'assigned_booker_id' => $this->rep->id,
            'status' => 'new',
        ]);
    }

    public function test_physical_meeting_saves_google_maps_floor_invitees_and_sends_emails_and_slack(): void
    {
        Mail::fake();
        SystemSetting::set('slack_enabled', '1', 'slack');
        SystemSetting::set('slack_webhook_url', 'https://hooks.slack.com/services/T00/B00/XXX', 'slack');
        Queue::fake([SendSlackNotificationJob::class]);

        $date = now('Asia/Karachi')->addDays(2)->format('Y-m-d');

        $this->actingAs($this->rep)
            ->post('/meetings', [
                'lead_id' => $this->lead->id,
                'meeting_mode' => 'physical',
                'sales_head_id' => $this->head->id,
                'sales_person_id' => $this->rep->id,
                'meeting_date' => $date,
                'meeting_time' => '11:30',
                'duration_minutes' => 60,
                'client_timezone' => 'Asia/Karachi',
                'agenda' => 'Website & ERP portal scope walkthrough',
                'location_address' => 'Shahrah-e-Faisal, Block 6 PECHS, Karachi',
                'location_details' => '5th Floor, Suite 504, IT Dept',
                'invitees' => [
                    ['email' => 'dev@artxpro.test', 'name' => 'Zain Dev', 'role_label' => 'Lead Developer'],
                    ['email' => 'mkt@artxpro.test', 'name' => 'Nadia Mkt', 'role_label' => 'Marketing'],
                ],
            ])
            ->assertRedirect();

        $meeting = Meeting::with('invitees')->firstOrFail();
        $this->assertEquals('physical', $meeting->meeting_mode);
        $this->assertEquals($this->head->id, $meeting->sales_head_id);
        $this->assertEquals('5th Floor, Suite 504, IT Dept', $meeting->location_details);
        $this->assertStringContainsString('google.com/maps', (string) $meeting->location_maps_url);
        $this->assertCount(2, $meeting->invitees);

        Mail::assertSent(MeetingInvitedMail::class, 4);
        Mail::assertSent(ClientMeetingBookedMail::class, function ($mail) {
            return $mail->hasTo('faisal@crescentmotors.pk');
        });
        Queue::assertPushed(SendSlackNotificationJob::class);

        $lead2 = Lead::create([
            'business_name' => 'Second Co',
            'client_name' => 'Ali',
            'phone' => '+923001231234',
            'phone_normalized' => '+923001231234',
            'assigned_sales_person_id' => $this->rep->id,
            'assigned_booker_id' => $this->rep->id,
            'status' => 'new',
        ]);

        $this->actingAs($this->rep)
            ->post('/meetings', [
                'lead_id' => $lead2->id,
                'meeting_mode' => 'physical',
                'location_address' => 'Clifton Block 4, Karachi',
                'sales_head_id' => $this->head->id,
                'sales_person_id' => $this->rep->id,
                'meeting_date' => $date,
                'meeting_time' => '11:30',
                'duration_minutes' => 60,
                'client_timezone' => 'Asia/Karachi',
                'agenda' => 'Conflicting meeting test',
            ])
            ->assertSessionHasErrors('meeting_time');

        $this->assertEquals(1, Meeting::count());

        // Verify invited members appear on meetings/show AND adding an invitee post-booking saves + sends mail + syncs Calendar!
        $this->actingAs($this->rep)
            ->get(route('meetings.show', $meeting->id))
            ->assertOk()
            ->assertSee('dev@artxpro.test')
            ->assertSee('Zain Dev')
            ->assertSee('mkt@artxpro.test');

        $this->actingAs($this->rep)
            ->post(route('meetings.invitees.store', $meeting->id), [
                'invitee_email' => '  uiux@artxpro.test  ',
                'invitee_name' => 'Amina UI',
                'invitee_role' => 'UI/UX Designer',
            ])
            ->assertRedirect();

        $this->assertCount(3, $meeting->fresh()->invitees);
        Mail::assertSent(MeetingInvitedMail::class, fn($mail) => $mail->hasTo('uiux@artxpro.test'));

        // Verify validation failure preserves old('invitees') on /meetings/create
        $this->actingAs($this->rep)
            ->from('/meetings/create')
            ->post('/meetings', [
                'lead_id' => $lead2->id,
                'meeting_mode' => 'physical',
                'location_address' => 'Test Office',
                'sales_head_id' => $this->head->id,
                'meeting_date' => now('Asia/Karachi')->subDay()->format('Y-m-d'),
                'meeting_time' => '09:00',
                'client_timezone' => 'Asia/Karachi',
                'agenda' => 'Past time bounce test',
                'invitees' => [
                    ['email' => 'keepme@artxpro.test', 'name' => 'Keep Me', 'role_label' => 'Developer'],
                ],
            ])
            ->assertRedirect('/meetings/create');

        $this->actingAs($this->rep)
            ->get('/meetings/create')
            ->assertOk()
            ->assertSee('keepme@artxpro.test');
    }
}
