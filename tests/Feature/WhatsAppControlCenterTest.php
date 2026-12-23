<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppLabel;
use App\Models\WhatsAppMessage;
use Database\Seeders\PipelineStageSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WhatsAppControlCenterTest extends TestCase
{
    use RefreshDatabase;

    protected User $head;
    protected User $rep1;
    protected User $rep2;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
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

        $this->rep1 = User::create([
            'name' => 'Hamza Sales',
            'email' => 'hamza@artxpro.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $spRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);

        $this->rep2 = User::create([
            'name' => 'Ayesha Sales',
            'email' => 'ayesha@artxpro.test',
            'password' => bcrypt('Password123!'),
            'role_id' => $spRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
        ]);
    }

    public function test_whatsapp_sandbox_messaging_voice_notes_labels_phone_echo_and_rep_isolation(): void
    {
        $lead = Lead::create([
            'business_name' => 'Zaytoon Clinic',
            'client_name' => 'Dr. Usman',
            'phone' => '+923334455667',
            'phone_normalized' => '+923334455667',
            'assigned_sales_person_id' => $this->rep1->id,
            'assigned_booker_id' => $this->rep1->id,
            'status' => 'new',
        ]);

        $this->actingAs($this->rep1)
            ->get("/whatsapp/lead/{$lead->id}")
            ->assertRedirect();

        $conv = WhatsAppConversation::firstOrFail();
        $this->assertEquals($lead->id, $conv->lead_id);

        $this->actingAs($this->rep1)
            ->post("/whatsapp/conversations/{$conv->id}/send", [
                'body' => 'Assalam o Alaikum Dr. Usman, sharing our digital marketing package.',
            ])
            ->assertRedirect();

        $voice = UploadedFile::fake()->create('voice_note.webm', 64, 'audio/webm');
        $this->actingAs($this->rep1)
            ->post("/whatsapp/conversations/{$conv->id}/send", [
                'message_type' => 'voice_note',
                'media_file' => $voice,
                'media_duration_sec' => 18,
            ])
            ->assertRedirect();

        $callRec = UploadedFile::fake()->create('client_call.mp3', 128, 'audio/mpeg');
        $this->actingAs($this->rep1)
            ->post("/whatsapp/conversations/{$conv->id}/send", [
                'message_type' => 'call_recording',
                'media_file' => $callRec,
                'media_duration_sec' => 145,
            ])
            ->assertRedirect();

        $this->assertEquals(3, WhatsAppMessage::where('conversation_id', $conv->id)->count());
        $this->assertTrue(WhatsAppMessage::where('message_type', 'voice_note')->exists());
        $this->assertTrue(WhatsAppMessage::where('message_type', 'call_recording')->exists());

        $this->actingAs($this->rep1)
            ->post("/whatsapp/conversations/{$conv->id}/simulate", [
                'direction' => 'outbound_phone_echo',
                'body' => 'Sent from my phone WhatsApp Business App!',
            ])
            ->assertRedirect();

        $this->assertTrue(WhatsAppMessage::where('origin', 'phone_echo')->exists());

        $label = WhatsAppLabel::create([
            'user_id' => null,
            'name' => 'Hot Lead',
            'color' => '#EF4444',
        ]);

        $this->actingAs($this->rep1)
            ->post("/whatsapp/conversations/{$conv->id}/labels", ['label_id' => $label->id])
            ->assertRedirect();

        $this->assertTrue($conv->fresh()->labels->contains('id', $label->id));

        $this->actingAs($this->rep2)
            ->post("/whatsapp/conversations/{$conv->id}/send", ['body' => 'Unauthorized'])
            ->assertStatus(403);

        $this->actingAs($this->head)
            ->get('/whatsapp?account_user_id=' . $this->rep1->id)
            ->assertOk()
            ->assertSee('Dr. Usman');
    }

    public function test_official_meta_whatsapp_webhook_verification_and_coexistence_echo_ingestion(): void
    {
        config(['services.whatsapp.verify_token' => 'artxpro_verify_secret', 'services.whatsapp.app_secret' => '']);

        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=artxpro_verify_secret&hub_challenge=CHALLENGE_OK')
            ->assertOk()
            ->assertSee('CHALLENGE_OK');

        WhatsAppAccount::create([
            'user_id' => $this->rep1->id,
            'display_name' => 'Hamza Business',
            'phone_number' => '+923001001001',
            'phone_number_id' => '998877665544',
            'mode' => 'official',
            'coexistence_enabled' => true,
            'status' => 'connected',
        ]);

        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'field' => 'smb_message_echoes',
                    'value' => [
                        'metadata' => ['phone_number_id' => '998877665544'],
                        'message_echoes' => [[
                            'id' => 'wamid.ECHO_TEST_1',
                            'to' => '923001234567',
                            'type' => 'text',
                            'text' => ['body' => 'Synced directly from mobile phone!'],
                        ]],
                    ],
                ]],
            ]],
        ];

        $this->postJson('/webhooks/whatsapp', $payload)
            ->assertOk()
            ->assertJson(['ok' => true, 'processed' => 1]);

        $msg = WhatsAppMessage::where('wa_message_id', 'wamid.ECHO_TEST_1')->firstOrFail();
        $this->assertEquals('phone_echo', $msg->origin);
        $this->assertEquals('outbound', $msg->direction);
        $this->assertEquals('Synced directly from mobile phone!', $msg->body);
    }
}
