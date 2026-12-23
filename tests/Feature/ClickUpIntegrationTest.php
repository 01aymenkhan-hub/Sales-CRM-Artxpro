<?php

namespace Tests\Feature;

use App\Jobs\SyncClickUpTaskJob;
use App\Models\ClickUpConnection;
use App\Models\ClickUpTaskSync;
use App\Models\ClickUpUserMapping;
use App\Models\DealClosureRequest;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\ReschedulingRequest;
use App\Models\User;
use App\Models\UserWorkingSchedule;
use App\Services\ClickUpService;
use App\Services\NormalizationService;
use Carbon\Carbon;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ClickUpIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.clickup.client_id' => 'test_cu_client_id',
            'services.clickup.client_secret' => 'test_cu_super_secret_xyz',
            'services.clickup.redirect_uri' => 'http://localhost/integrations/clickup/callback',
            'services.clickup.api_base_url' => 'https://api.clickup.com/api/v2',
            'services.clickup.oauth_authorize_url' => 'https://app.clickup.com/api',
        ]);
    }

    protected function createConnectedClickUp(User $admin, array $overrides = []): ClickUpConnection
    {
        $defaultEvents = [];
        foreach (ClickUpConnection::SUPPORTED_EVENTS as $key => $meta) {
            $defaultEvents[$key] = [
                'enabled' => true,
                'priority' => $meta['default_priority'],
            ];
        }

        return ClickUpConnection::create(array_merge([
            'connected_by' => $admin->id,
            'clickup_user_id' => '9001',
            'clickup_username' => 'Sales Head CU',
            'clickup_email' => 'head@clickup.test',
            'access_token' => 'pk_live_oauth_token_secret_12345',
            'workspace_id' => 'ws_100',
            'workspace_name' => 'Revenue Ops Workspace',
            'space_id' => 'sp_200',
            'space_name' => 'Sales Pipeline Space',
            'folder_id' => 'fl_300',
            'folder_name' => 'Active Deals Folder',
            'list_id' => 'ls_400',
            'list_name' => 'CRM Tasks List',
            'webhook_id' => 'wh_500',
            'webhook_secret' => 'wh_hmac_secret_987654321',
            'webhook_endpoint' => 'http://localhost/webhooks/clickup',
            'status' => 'connected',
            'include_contact_name' => false,
            'event_settings' => $defaultEvents,
            'status_mappings' => ClickUpConnection::DEFAULT_STATUS_MAPPINGS,
        ], $overrides));
    }

    protected function enableFullWeekSchedule(User $closer): void
    {
        for ($d = 0; $d <= 6; $d++) {
            UserWorkingSchedule::create([
                'user_id' => $closer->id,
                'day_of_week' => $d,
                'is_working_day' => true,
                'start_time' => '08:00:00',
                'end_time' => '20:00:00',
            ]);
        }
    }

    public function test_slack_ui_is_completely_removed_and_clickup_ui_preserves_google_and_zoom(): void
    {
        $admin = $this->createAdmin();

        $intRes = $this->actingAs($admin)->get(route('integrations.index'));
        $intRes->assertStatus(200)
            ->assertSee('Google Calendar Personal Sync')
            ->assertSee('Zoom Meeting API')
            ->assertSee('ClickUp Integration (OAuth 2.0)')
            ->assertSee('Connect ClickUp')
            ->assertDontSee('Slack Dual-Channel Routing')
            ->assertDontSee('slack_admin_channel_id')
            ->assertDontSee('slack_sales_channel_id')
            ->assertDontSee('test_cu_super_secret_xyz');

        $setRes = $this->actingAs($admin)->get(route('settings.index'));
        $setRes->assertStatus(200)
            ->assertSee('ClickUp Task Automation')
            ->assertDontSee('Slack Admin Channel ID')
            ->assertDontSee('Slack Performance & Deal Announcements');
    }

    public function test_non_admin_roles_cannot_manage_clickup_integration(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser();

        $this->createConnectedClickUp($admin);
        $sync = ClickUpTaskSync::create([
            'idempotency_key' => 'rbac-test-key',
            'event_type' => 'first_meeting_booked',
            'entity_type' => 'Meeting',
            'entity_id' => 1,
            'clickup_list_id' => 'ls_400',
            'task_name' => 'Test Task',
            'sync_status' => 'failed',
        ]);

        // Closer can open Integrations for personal Google Calendar; Booker uses built-in CRM Calendar; neither sees ClickUp admin controls
        $this->actingAs($closer)->get(route('integrations.index'))
            ->assertStatus(200)
            ->assertSee('Google Calendar Personal Sync')
            ->assertDontSee('ClickUp Integration (OAuth 2.0)');

        $this->actingAs($booker)->get(route('integrations.index'))
            ->assertStatus(200)
            ->assertSee('In-App CRM Calendar')
            ->assertDontSee('Connect Google Calendar')
            ->assertDontSee('ClickUp Integration (OAuth 2.0)');

        foreach ([$booker, $closer] as $user) {
            // All Admin ClickUp endpoints strictly return 403
            $this->actingAs($user)->get(route('integrations.clickup.connect'))->assertStatus(403);
            $this->actingAs($user)->get(route('integrations.clickup.callback', ['code' => 'abc', 'state' => 'xyz']))->assertStatus(403);
            $this->actingAs($user)->post(route('integrations.clickup.disconnect'))->assertStatus(403);
            $this->actingAs($user)->post(route('integrations.clickup.test'))->assertStatus(403);
            $this->actingAs($user)->get(route('integrations.clickup.hierarchy', ['type' => 'workspaces']))->assertStatus(403);
            $this->actingAs($user)->post(route('integrations.clickup.config'))->assertStatus(403);
            $this->actingAs($user)->post(route('integrations.clickup.user_mappings'))->assertStatus(403);
            $this->actingAs($user)->post(route('integrations.clickup.retry', $sync->id))->assertStatus(403);
        }
    }

    public function test_oauth_connect_callback_csrf_state_validation_and_encrypted_token_storage(): void
    {
        $admin = $this->createAdmin();

        // 1. Connect generates CSRF state and redirects to ClickUp OAuth authorize URL
        $connectRes = $this->actingAs($admin)->get(route('integrations.clickup.connect'));
        $connectRes->assertRedirect();
        $location = (string) $connectRes->headers->get('Location');
        $this->assertStringStartsWith('https://app.clickup.com/api?', $location);
        $this->assertStringContainsString('client_id=test_cu_client_id', $location);
        $this->assertStringNotContainsString('test_cu_super_secret_xyz', $location);

        $state = session('clickup_oauth_state');
        $this->assertNotEmpty($state);

        // 2. Tampered state fails CSRF verification
        $badCallback = $this->actingAs($admin)
            ->withSession(['clickup_oauth_state' => $state])
            ->get(route('integrations.clickup.callback', ['code' => 'auth_code_1', 'state' => 'tampered_state']));
        $badCallback->assertRedirect(route('integrations.index'))
            ->assertSessionHasErrors(['clickup']);
        $this->assertDatabaseCount('clickup_connections', 0);

        // 3. Valid callback exchanges code, stores encrypted token, fetches user & preselects single workspace
        Http::fake([
            'https://api.clickup.com/api/v2/oauth/token' => Http::response([
                'access_token' => 'cu_plain_secret_token_999',
                'token_type' => 'Bearer',
            ], 200),
            'https://api.clickup.com/api/v2/user' => Http::response([
                'user' => [
                    'id' => 778899,
                    'username' => 'Alex SalesHead',
                    'email' => 'alex@company.test',
                ],
            ], 200),
            'https://api.clickup.com/api/v2/team' => Http::response([
                'teams' => [
                    ['id' => '901234', 'name' => 'Global Sales Workspace', 'members' => []],
                ],
            ], 200),
        ]);

        $goodCallback = $this->actingAs($admin)
            ->withSession(['clickup_oauth_state' => $state])
            ->get(route('integrations.clickup.callback', ['code' => 'valid_code_123', 'state' => $state]));

        $goodCallback->assertRedirect(route('integrations.index'))
            ->assertSessionHas('success');

        $connection = ClickUpConnection::current();
        $this->assertNotNull($connection);
        $this->assertEquals('connected', $connection->status);
        $this->assertEquals('Alex SalesHead', $connection->clickup_username);
        $this->assertEquals('901234', $connection->workspace_id);
        $this->assertEquals('Global Sales Workspace', $connection->workspace_name);
        $this->assertEquals('cu_plain_secret_token_999', $connection->access_token);

        // Confirm token is genuinely encrypted in the raw database column
        $rawRow = DB::table('clickup_connections')->where('id', $connection->id)->first();
        $this->assertNotEquals('cu_plain_secret_token_999', $rawRow->access_token);
        $this->assertStringNotContainsString('cu_plain_secret_token_999', (string) $rawRow->access_token);

        // Confirm Integrations page NEVER renders access token or client secret in HTML
        $pageRes = $this->actingAs($admin)->get(route('integrations.index'));
        $pageRes->assertStatus(200)
            ->assertSee('Global Sales Workspace')
            ->assertDontSee('cu_plain_secret_token_999')
            ->assertDontSee('test_cu_super_secret_xyz');
    }

    public function test_admin_can_browse_hierarchy_save_configuration_register_webhook_and_map_users(): void
    {
        $admin = $this->createAdmin();
        $closer = $this->createCloser(['name' => 'Sam Closer']);
        $connection = $this->createConnectedClickUp($admin, [
            'webhook_id' => null,
            'webhook_secret' => null,
        ]);

        Http::fake([
            'https://api.clickup.com/api/v2/team' => Http::response([
                'teams' => [
                    [
                        'id' => 'ws_100',
                        'name' => 'Revenue Ops Workspace',
                        'members' => [
                            ['user' => ['id' => 55501, 'username' => 'Sam CU', 'email' => 'sam@cu.test']],
                            ['user' => ['id' => 55502, 'username' => 'Admin CU', 'email' => 'admin@cu.test']],
                        ],
                    ],
                ],
            ], 200),
            'https://api.clickup.com/api/v2/team/ws_100/space*' => Http::response([
                'spaces' => [['id' => 'sp_200', 'name' => 'Sales Space']],
            ], 200),
            'https://api.clickup.com/api/v2/space/sp_200/folder*' => Http::response([
                'folders' => [['id' => 'fl_300', 'name' => 'Q4 Deals']],
            ], 200),
            'https://api.clickup.com/api/v2/space/sp_200/list*' => Http::response([
                'lists' => [['id' => 'ls_401', 'name' => 'Folderless List']],
            ], 200),
            'https://api.clickup.com/api/v2/folder/fl_300/list*' => Http::response([
                'lists' => [['id' => 'ls_400', 'name' => 'CRM Automation List']],
            ], 200),
            'https://api.clickup.com/api/v2/team/ws_100/webhook' => Http::response([
                'id' => 'wh_live_999',
                'webhook' => [
                    'id' => 'wh_live_999',
                    'secret' => 'wh_generated_hmac_secret',
                ],
            ], 200),
            'https://api.clickup.com/api/v2/user' => Http::response([
                'user' => ['id' => 9001, 'username' => 'Sales Head CU', 'email' => 'head@clickup.test'],
            ], 200),
        ]);

        // Hierarchy AJAX endpoints
        $this->actingAs($admin)->getJson(route('integrations.clickup.hierarchy', ['type' => 'workspaces']))
            ->assertOk()->assertJsonPath('items.0.id', 'ws_100');

        $this->actingAs($admin)->getJson(route('integrations.clickup.hierarchy', ['type' => 'spaces', 'parent_id' => 'ws_100']))
            ->assertOk()
            ->assertJsonPath('items.0.id', 'sp_200')
            ->assertJsonPath('members.0.id', '55501');

        $this->actingAs($admin)->getJson(route('integrations.clickup.hierarchy', ['type' => 'folders', 'parent_id' => 'sp_200']))
            ->assertOk()
            ->assertJsonPath('folders.0.id', 'fl_300')
            ->assertJsonPath('folderless_lists.0.id', 'ls_401');

        $this->actingAs($admin)->getJson(route('integrations.clickup.hierarchy', ['type' => 'lists', 'parent_id' => 'fl_300']))
            ->assertOk()->assertJsonPath('items.0.id', 'ls_400');

        // Test connection endpoint
        $this->actingAs($admin)->postJson(route('integrations.clickup.test'))
            ->assertOk()->assertJsonPath('success', true);

        // Save configuration including event toggles, status mapping (attempting unsafe deal_won must be stripped!), and webhook registration
        $cfgRes = $this->actingAs($admin)->post(route('integrations.clickup.config'), [
            'workspace_id' => 'ws_100',
            'workspace_name' => 'Revenue Ops Workspace',
            'space_id' => 'sp_200',
            'space_name' => 'Sales Space',
            'folder_id' => 'fl_300',
            'folder_name' => 'Q4 Deals',
            'list_id' => 'ls_400',
            'list_name' => 'CRM Automation List',
            'include_contact_name' => '1',
            'events' => [
                'first_meeting_booked' => ['enabled' => '1', 'priority' => 1],
                'demo_requested' => ['enabled' => '0', 'priority' => 3],
            ],
            'status_map_cu' => ['in progress', 'closed won'],
            'status_map_crm' => ['negotiation', 'deal_won'], // deal_won MUST be stripped!
            'register_webhook' => '1',
        ]);

        $cfgRes->assertRedirect(route('integrations.index'))->assertSessionHas('success');
        $connection->refresh();

        $this->assertTrue($connection->include_contact_name);
        $this->assertTrue($connection->isEventEnabled('first_meeting_booked'));
        $this->assertEquals(1, $connection->priorityForEvent('first_meeting_booked'));
        $this->assertFalse($connection->isEventEnabled('demo_requested'));
        $this->assertEquals(['in progress' => 'negotiation'], $connection->status_mappings);
        $this->assertArrayNotHasKey('closed won', $connection->status_mappings);
        $this->assertEquals('wh_live_999', $connection->webhook_id);
        $this->assertEquals('wh_generated_hmac_secret', $connection->webhook_secret);

        // Save CRM User -> ClickUp User mappings
        $mapRes = $this->actingAs($admin)->post(route('integrations.clickup.user_mappings'), [
            'mappings' => [
                $closer->id => [
                    'clickup_user_id' => '55501',
                    'clickup_username' => 'Sam CU',
                    'clickup_email' => 'sam@cu.test',
                ],
                $admin->id => [
                    'clickup_user_id' => '55502',
                    'clickup_username' => 'Admin CU',
                    'clickup_email' => 'admin@cu.test',
                ],
            ],
        ]);
        $mapRes->assertRedirect(route('integrations.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('clickup_user_mappings', [
            'user_id' => $closer->id,
            'clickup_user_id' => '55501',
            'clickup_username' => 'Sam CU',
        ]);
    }

    public function test_automatic_task_creation_assignment_due_date_priority_and_privacy_across_crm_workflows(): void
    {
        $admin = $this->createAdmin(['name' => 'Elena SalesHead']);
        $booker = $this->createBooker(['name' => 'Jordan Booker']);
        $closer = $this->createCloser(['name' => 'Morgan Closer', 'timezone' => 'America/New_York']);
        $this->enableFullWeekSchedule($closer);

        // include_contact_name = false initially to prove privacy filtering
        $connection = $this->createConnectedClickUp($admin, ['include_contact_name' => false]);

        ClickUpUserMapping::create([
            'user_id' => $closer->id,
            'clickup_user_id' => '44101',
            'clickup_username' => 'Morgan CU',
        ]);
        ClickUpUserMapping::create([
            'user_id' => $admin->id,
            'clickup_user_id' => '44102',
            'clickup_username' => 'Elena CU',
        ]);

        $counter = 0;
        Http::fake([
            'https://api.clickup.com/api/v2/list/ls_400/task' => function () use (&$counter) {
                $counter++;
                return Http::response([
                    'id' => 'cu_task_' . $counter,
                    'url' => 'https://app.clickup.com/t/cu_task_' . $counter,
                    'status' => ['status' => 'to do'],
                ], 200);
            },
            'https://api.clickup.com/api/v2/task/*' => Http::response([
                'id' => 'cu_task_1',
                'url' => 'https://app.clickup.com/t/cu_task_1',
                'status' => ['status' => 'to do'],
            ], 200),
        ]);

        $lead = Lead::create([
            'business_name' => 'Quantum Robotics Inc',
            'client_name' => 'Confidential CEO Name',
            'phone' => '+15559876543',
            'phone_normalized' => NormalizationService::normalizePhone('+15559876543'),
            'email' => 'ceo-private@quantumrobotics.test',
            'assigned_booker_id' => $booker->id,
            'status' => 'contacted',
        ]);

        // 1. First Meeting Booked
        $futureDate = Carbon::now('America/New_York')->addDays(3)->format('Y-m-d');
        $this->actingAs($booker)->post(route('meetings.store'), [
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'meeting_date' => $futureDate,
            'meeting_time' => '10:00',
            'client_timezone' => 'America/New_York',
            'agenda' => 'Enterprise Discovery Call',
        ])->assertRedirect();

        $meeting = Meeting::where('lead_id', $lead->id)->firstOrFail();

        // Verify POST /list/ls_400/task payload
        Http::assertSent(function (HttpRequest $req) use ($lead) {
            if ($req->method() !== 'POST' || !str_contains($req->url(), '/list/ls_400/task')) {
                return false;
            }
            $body = $req->data();
            $desc = (string) ($body['description'] ?? '');

            return str_contains($body['name'] ?? '', '[First Meeting Booked] Quantum Robotics Inc')
                && ($body['priority'] ?? null) === 2
                && !empty($body['due_date'])
                && in_array(44101, $body['assignees'] ?? [], true)
                && in_array(44102, $body['assignees'] ?? [], true)
                && str_contains($desc, 'CRM Lead ID: #' . $lead->id)
                && str_contains($desc, 'Assigned Booker: Jordan Booker')
                && str_contains($desc, 'Assigned Closer: Morgan Closer')
                && str_contains($desc, 'Sales Head: Elena SalesHead')
                && str_contains($desc, 'CRM Record Link:')
                // Strict privacy assertions: NEVER leak phone, email, or contact name when toggle is off!
                && !str_contains($desc, '+15559876543')
                && !str_contains($desc, 'ceo-private@quantumrobotics.test')
                && !str_contains($desc, 'Confidential CEO Name');
        });

        $this->assertDatabaseHas('clickup_task_syncs', [
            'event_type' => 'first_meeting_booked',
            'entity_type' => 'Meeting',
            'entity_id' => $meeting->id,
            'clickup_task_id' => 'cu_task_1',
            'sync_status' => 'synced',
        ]);

        // 2. Meeting Rescheduled updates EXISTING ClickUp task via PUT /task/cu_task_1 (zero duplicate task!)
        $rescheduleReq = ReschedulingRequest::create([
            'meeting_id' => $meeting->id,
            'requested_by' => $booker->id,
            'requested_start_utc' => now()->addDays(5),
            'requested_end_utc' => now()->addDays(5)->addHour(),
            'client_timezone' => 'America/New_York',
            'reason' => 'Moved to Friday',
            'status' => 'pending_admin',
        ]);

        $this->actingAs($admin)->post(route('rescheduling.review', $rescheduleReq), [
            'action' => 'approve',
        ])->assertRedirect();

        Http::assertSent(fn(HttpRequest $req) => $req->method() === 'PUT' && str_contains($req->url(), '/task/cu_task_1'));
        $this->assertEquals(1, ClickUpTaskSync::where('entity_type', 'Meeting')->where('entity_id', $meeting->id)->count());

        // 3. Meeting Outcome: Demo Requested (now enable include_contact_name!)
        $connection->update(['include_contact_name' => true]);

        $this->actingAs($closer)->post(route('meetings.outcome', $meeting->id), [
            'attendance_status' => 'meeting_held',
            'client_attended' => '1',
            'closer_attended' => '1',
            'sales_head_attended' => '1',
            'outcome' => 'demo_requested',
            'outcome_notes' => 'Client requested architecture deep dive.',
            'next_action' => 'Prepare custom technical sandbox',
            'next_follow_up_at' => now()->addDays(2)->format('Y-m-d H:i'),
        ])->assertRedirect();

        $this->assertDatabaseHas('clickup_task_syncs', [
            'event_type' => 'demo_requested',
            'sync_status' => 'synced',
        ]);

        // Verify contact name IS now included when opted-in, while phone & email remain strictly hidden!
        Http::assertSent(function (HttpRequest $req) {
            if ($req->method() !== 'POST') {
                return false;
            }
            $body = $req->data();
            $desc = (string) ($body['description'] ?? '');
            return str_contains($body['name'] ?? '', '[Demo Requested] Quantum Robotics Inc')
                && str_contains($desc, 'Client Contact Name: Confidential CEO Name')
                && !str_contains($desc, '+15559876543')
                && !str_contains($desc, 'ceo-private@quantumrobotics.test');
        });

        // 4. Follow-up Meeting Scheduled
        $this->actingAs($closer)->post(route('meetings.followup.store', $lead->id), [
            'meeting_date' => Carbon::now('America/New_York')->addDays(6)->format('Y-m-d'),
            'meeting_time' => '15:00',
            'client_timezone' => 'America/New_York',
            'meeting_type' => 'demo',
            'agenda' => 'Live technical demo',
        ])->assertRedirect();

        $followUpMeeting = Meeting::where('lead_id', $lead->id)->where('is_first_meeting', false)->firstOrFail();
        $this->assertDatabaseHas('clickup_task_syncs', [
            'event_type' => 'followup_meeting_scheduled',
            'entity_type' => 'Meeting',
            'entity_id' => $followUpMeeting->id,
            'sync_status' => 'synced',
        ]);

        // 4b. Important Sales Follow-up Created (via follow-up meeting outcome)
        $this->actingAs($closer)->post(route('meetings.outcome', $followUpMeeting->id), [
            'attendance_status' => 'meeting_held',
            'client_attended' => '1',
            'closer_attended' => '1',
            'sales_head_attended' => '1',
            'outcome' => 'follow_up_required',
            'outcome_notes' => 'Client needs CFO sign-off on security questionnaire.',
            'next_action' => 'Send SOC-2 security pack to CFO',
            'next_follow_up_at' => now()->addDays(3)->format('Y-m-d H:i'),
        ])->assertRedirect();

        $this->assertDatabaseHas('clickup_task_syncs', [
            'event_type' => 'sales_followup_created',
            'entity_type' => 'FollowUp',
            'sync_status' => 'synced',
        ]);

        // 5. Proposal Requested via Pipeline Stage Update
        $this->actingAs($closer)->postJson(route('pipeline.update_stage', $lead->id), [
            'status' => 'proposal_requested',
        ])->assertOk();

        $this->assertDatabaseHas('clickup_task_syncs', [
            'event_type' => 'proposal_requested',
            'sync_status' => 'synced',
        ]);

        // 6. Deal Closure Submitted (Priority 1 = Urgent) & 7. Deal Approved
        $this->actingAs($closer)->post(route('deals.store'), [
            'lead_id' => $lead->id,
            'deal_title' => 'Quantum Annual Enterprise License',
            'services_sold' => 'Enterprise Platform + Dedicated Support',
            'deal_amount' => 36000.00,
            'currency' => 'USD',
            'payment_terms' => 'Annual upfront',
        ])->assertRedirect();

        $deal = DealClosureRequest::where('lead_id', $lead->id)->firstOrFail();
        $this->assertDatabaseHas('clickup_task_syncs', [
            'event_type' => 'deal_closure_submitted',
            'entity_type' => 'DealClosureRequest',
            'entity_id' => $deal->id,
            'priority' => 1,
            'sync_status' => 'synced',
        ]);

        $this->actingAs($admin)->post(route('deals.review', $deal->id), [
            'action' => 'approve',
            'admin_notes' => 'Signed MSA verified.',
        ])->assertRedirect();

        $this->assertDatabaseHas('clickup_task_syncs', [
            'event_type' => 'deal_approved',
            'entity_type' => 'DealClosureRequest',
            'entity_id' => $deal->id,
            'sync_status' => 'synced',
        ]);
    }

    public function test_idempotency_prevents_duplicate_clickup_tasks_and_disabled_events_are_skipped(): void
    {
        $admin = $this->createAdmin();
        $closer = $this->createCloser();
        $connection = $this->createConnectedClickUp($admin, [
            'event_settings' => [
                'proposal_requested' => ['enabled' => true, 'priority' => 2],
                'demo_requested' => ['enabled' => false, 'priority' => 2],
            ],
        ]);

        $postCount = 0;
        Http::fake([
            'https://api.clickup.com/api/v2/list/ls_400/task' => function () use (&$postCount) {
                $postCount++;
                return Http::response([
                    'id' => 'cu_idem_' . $postCount,
                    'url' => 'https://app.clickup.com/t/cu_idem_' . $postCount,
                    'status' => ['status' => 'to do'],
                ], 200);
            },
        ]);

        $lead = Lead::create([
            'business_name' => 'Idempotent Corp',
            'phone' => '+15551112233',
            'phone_normalized' => NormalizationService::normalizePhone('+15551112233'),
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_completed',
        ]);

        $service = app(ClickUpService::class);

        // Disabled event -> skipped cleanly
        $skipped = $service->dispatchEvent('demo_requested', $lead);
        $this->assertNull($skipped);
        $this->assertEquals(0, $postCount);

        // Enabled event dispatched twice with same idempotency key -> only ONE ClickUp task created!
        $first = $service->dispatchEvent('proposal_requested', $lead, ['idempotency_key' => 'prop-fixed-key']);
        $second = $service->dispatchEvent('proposal_requested', $lead, ['idempotency_key' => 'prop-fixed-key']);

        $this->assertNotNull($first);
        $this->assertEquals($first->id, $second->id);
        $this->assertEquals(1, $postCount);
        $this->assertEquals(1, ClickUpTaskSync::where('idempotency_key', 'prop-fixed-key')->count());
    }

    public function test_webhook_hmac_signature_verification_status_sync_and_crm_source_of_truth_governance(): void
    {
        $admin = $this->createAdmin();
        $closer = $this->createCloser();
        $secret = 'wh_hmac_secret_987654321';

        $connection = $this->createConnectedClickUp($admin, [
            'webhook_secret' => $secret,
            'status_mappings' => [
                'in progress' => 'negotiation',
                'proposal sent' => 'proposal_sent',
                'won in clickup' => 'deal_won', // Simulate tampered mapping -> MUST be blocked!
            ],
        ]);

        $lead = Lead::create([
            'business_name' => 'Webhook Sync Systems',
            'phone' => '+15553334455',
            'phone_normalized' => NormalizationService::normalizePhone('+15553334455'),
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_completed',
        ]);

        $followUp = FollowUp::create([
            'lead_id' => $lead->id,
            'assigned_to' => $closer->id,
            'created_by' => $closer->id,
            'title' => 'Send pricing deck',
            'due_date' => now()->addDay(),
            'status' => 'pending',
        ]);

        $leadSync = ClickUpTaskSync::create([
            'idempotency_key' => 'wh-lead-task',
            'event_type' => 'proposal_requested',
            'entity_type' => 'Lead',
            'entity_id' => $lead->id,
            'lead_id' => $lead->id,
            'clickup_list_id' => 'ls_400',
            'clickup_task_id' => 'cu_wh_task_1',
            'task_name' => '[Proposal Requested] Webhook Sync Systems',
            'sync_status' => 'synced',
        ]);

        $followUpSync = ClickUpTaskSync::create([
            'idempotency_key' => 'wh-followup-task',
            'event_type' => 'sales_followup_created',
            'entity_type' => 'FollowUp',
            'entity_id' => $followUp->id,
            'lead_id' => $lead->id,
            'clickup_list_id' => 'ls_400',
            'clickup_task_id' => 'cu_wh_task_2',
            'task_name' => '[Important Sales Follow-up Created] Webhook Sync Systems',
            'sync_status' => 'synced',
        ]);

        $payload = [
            'event' => 'taskStatusUpdated',
            'task_id' => 'cu_wh_task_1',
            'history_items' => [
                [
                    'field' => 'status',
                    'before' => ['status' => 'to do', 'type' => 'open'],
                    'after' => ['status' => 'In Progress', 'type' => 'custom'],
                ],
            ],
        ];
        $jsonBody = json_encode($payload);

        // 1. Missing or invalid signature MUST be rejected with 401
        $this->call('POST', route('webhooks.clickup'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => 'invalid_signature_value',
        ], $jsonBody)->assertStatus(401);

        $lead->refresh();
        $this->assertEquals('meeting_completed', $lead->status);

        // 2. Valid HMAC-SHA256 signature updates allowed Lead status safely
        $validSig = hash_hmac('sha256', $jsonBody, $secret);
        $this->call('POST', route('webhooks.clickup'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $validSig,
        ], $jsonBody)
            ->assertOk()
            ->assertJson(['success' => true, 'handled' => true, 'updated_crm' => true, 'mapped_crm_status' => 'negotiation']);

        $lead->refresh();
        $this->assertEquals('negotiation', $lead->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'clickup_webhook_status_synced']);

        // 3. Governance protection: ClickUp status mapped to 'deal_won' MUST NEVER mark a CRM lead won!
        $unsafePayload = [
            'event' => 'taskStatusUpdated',
            'task_id' => 'cu_wh_task_1',
            'history_items' => [
                [
                    'field' => 'status',
                    'after' => ['status' => 'Won In ClickUp', 'type' => 'closed'],
                ],
            ],
        ];
        $unsafeJson = json_encode($unsafePayload);
        $unsafeSig = hash_hmac('sha256', $unsafeJson, $secret);

        $this->call('POST', route('webhooks.clickup'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $unsafeSig,
        ], $unsafeJson)
            ->assertOk()
            ->assertJson(['success' => true, 'handled' => true, 'updated_crm' => false]);

        $lead->refresh();
        $this->assertEquals('negotiation', $lead->status);
        $this->assertDatabaseHas('integration_logs', [
            'service' => 'clickup',
            'event_name' => 'webhook_governance_blocked',
        ]);

        // 4. FollowUp task closed in ClickUp marks CRM FollowUp as completed
        $fuPayload = [
            'event' => 'taskStatusUpdated',
            'task_id' => 'cu_wh_task_2',
            'history_items' => [
                [
                    'field' => 'status',
                    'after' => ['status' => 'complete', 'type' => 'closed'],
                ],
            ],
        ];
        $fuJson = json_encode($fuPayload);
        $fuSig = hash_hmac('sha256', $fuJson, $secret);

        $this->call('POST', route('webhooks.clickup'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $fuSig,
        ], $fuJson)->assertOk()->assertJson(['updated_crm' => true]);

        $followUp->refresh();
        $this->assertEquals('completed', $followUp->status);
        $this->assertNotNull($followUp->completed_at);

        // 5. Lead locked in 'deal_won' cannot be downgraded by ClickUp webhook
        $lead->update(['status' => 'deal_won']);
        $downgradeJson = json_encode([
            'event' => 'taskStatusUpdated',
            'task_id' => 'cu_wh_task_1',
            'history_items' => [
                ['field' => 'status', 'after' => ['status' => 'in progress', 'type' => 'custom']],
            ],
        ]);
        $this->call('POST', route('webhooks.clickup'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $downgradeJson, $secret),
        ], $downgradeJson)->assertOk()->assertJson(['updated_crm' => false]);

        $lead->refresh();
        $this->assertEquals('deal_won', $lead->status);
    }

    public function test_clickup_api_outage_is_non_blocking_logs_errors_and_supports_admin_retry_and_revoked_token(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser(['timezone' => 'America/New_York']);
        $this->enableFullWeekSchedule($closer);
        $connection = $this->createConnectedClickUp($admin);

        // Simulate: 1st POST -> HTTP 500 outage, 2nd POST (Admin Retry) -> HTTP 200 recovered, GET /user -> HTTP 401 revoked
        Http::fake([
            'https://api.clickup.com/api/v2/list/ls_400/task' => Http::sequence()
                ->push(['err' => 'Internal Server Error'], 500)
                ->push([
                    'id' => 'cu_recovered_777',
                    'url' => 'https://app.clickup.com/t/cu_recovered_777',
                    'status' => ['status' => 'to do'],
                ], 200),
            'https://api.clickup.com/api/v2/user' => Http::response([
                'err' => 'Oauth token not found',
                'ECODE' => 'OAUTH_025',
            ], 401),
        ]);

        $lead = Lead::create([
            'business_name' => 'Resilient Enterprises',
            'phone' => '+15556660011',
            'phone_normalized' => NormalizationService::normalizePhone('+15556660011'),
            'assigned_booker_id' => $booker->id,
            'status' => 'contacted',
        ]);

        $futureDate = Carbon::now('America/New_York')->addDays(4)->format('Y-m-d');
        $res = $this->actingAs($booker)->post(route('meetings.store'), [
            'lead_id' => $lead->id,
            'closer_id' => $closer->id,
            'meeting_date' => $futureDate,
            'meeting_time' => '11:00',
            'client_timezone' => 'America/New_York',
            'agenda' => 'Resilience test meeting',
        ]);

        // CRM meeting booking MUST succeed 100% despite ClickUp outage!
        $res->assertRedirect();
        $meeting = Meeting::where('lead_id', $lead->id)->first();
        $this->assertNotNull($meeting);

        // Sync record MUST NOT report 'synced'; error must be logged
        $sync = ClickUpTaskSync::where('entity_type', 'Meeting')->where('entity_id', $meeting->id)->first();
        $this->assertNotNull($sync);
        $this->assertNotEquals('synced', $sync->sync_status);
        $this->assertNull($sync->clickup_task_id);
        $this->assertNotEmpty($sync->last_error);
        $this->assertDatabaseHas('integration_logs', [
            'service' => 'clickup',
            'event_name' => 'first_meeting_booked',
        ]);

        // ClickUp recovers -> Admin triggers manual Retry -> succeeds with confirmed ClickUp task ID!
        $this->actingAs($admin)->post(route('integrations.clickup.retry', $sync->id))
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHas('success');

        $sync->refresh();
        $this->assertEquals('synced', $sync->sync_status);
        $this->assertEquals('cu_recovered_777', $sync->clickup_task_id);
        $this->assertEquals('https://app.clickup.com/t/cu_recovered_777', $sync->clickup_task_url);

        // Simulate Revoked Token (HTTP 401) during Test Connection
        $this->actingAs($admin)->postJson(route('integrations.clickup.test'))
            ->assertStatus(422)
            ->assertJsonPath('status', 'revoked');

        $connection->refresh();
        $this->assertEquals('revoked', $connection->status);
    }

    public function test_disconnect_deletes_remote_webhook_preserves_sync_history_and_allows_clean_reconnection(): void
    {
        $admin = $this->createAdmin();
        $connection = $this->createConnectedClickUp($admin);

        // Historical sync record that MUST be preserved after disconnect
        ClickUpTaskSync::create([
            'idempotency_key' => 'historical-sync-1',
            'event_type' => 'deal_approved',
            'entity_type' => 'DealClosureRequest',
            'entity_id' => 99,
            'clickup_list_id' => 'ls_400',
            'clickup_task_id' => 'cu_old_99',
            'task_name' => '[Deal Approved] Historical Client',
            'sync_status' => 'synced',
        ]);

        Http::fake([
            'https://api.clickup.com/api/v2/webhook/wh_500' => Http::response([], 200),
            'https://api.clickup.com/api/v2/oauth/token' => Http::response(['access_token' => 'new_account_token_456'], 200),
            'https://api.clickup.com/api/v2/user' => Http::response(['user' => ['id' => 2222, 'username' => 'New CU Admin', 'email' => 'new@cu.test']], 200),
            'https://api.clickup.com/api/v2/team' => Http::response(['teams' => [['id' => 'ws_new_999', 'name' => 'Brand New Workspace']]], 200),
        ]);

        // Disconnect
        $this->actingAs($admin)->post(route('integrations.clickup.disconnect'))
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHas('success');

        Http::assertSent(fn(HttpRequest $req) => $req->method() === 'DELETE' && str_contains($req->url(), '/webhook/wh_500'));

        $connection->refresh();
        $this->assertEquals('disconnected', $connection->status);
        $this->assertNull($connection->access_token);
        $this->assertNull($connection->webhook_id);
        $this->assertNull($connection->webhook_secret);

        // Historical sync history preserved
        $this->assertDatabaseHas('clickup_task_syncs', ['idempotency_key' => 'historical-sync-1']);

        // Reconnect to a different ClickUp account -> stale workspace/list IDs replaced cleanly
        $this->actingAs($admin)
            ->withSession(['clickup_oauth_state' => 'reconnect_state_token'])
            ->get(route('integrations.clickup.callback', ['code' => 'reauth_code', 'state' => 'reconnect_state_token']))
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHas('success');

        $connection->refresh();
        $this->assertEquals('connected', $connection->status);
        $this->assertEquals('New CU Admin', $connection->clickup_username);
        $this->assertEquals('ws_new_999', $connection->workspace_id);
        $this->assertEquals('Brand New Workspace', $connection->workspace_name);
        $this->assertNull($connection->space_id);
        $this->assertNull($connection->list_id);
    }

    public function test_queued_job_dispatches_asynchronously_when_queue_faked(): void
    {
        Queue::fake();

        $admin = $this->createAdmin();
        $closer = $this->createCloser();
        $this->createConnectedClickUp($admin);

        $lead = Lead::create([
            'business_name' => 'Async Queue Corp',
            'phone' => '+15557771234',
            'phone_normalized' => NormalizationService::normalizePhone('+15557771234'),
            'assigned_closer_id' => $closer->id,
            'status' => 'meeting_completed',
        ]);

        $sync = app(ClickUpService::class)->dispatchEvent('proposal_requested', $lead);
        $this->assertNotNull($sync);
        $this->assertEquals('pending', $sync->sync_status);

        Queue::assertPushed(SyncClickUpTaskJob::class, fn(SyncClickUpTaskJob $job) => $job->taskSyncId === $sync->id);
    }

    public function test_clickup_oauth_is_compatible_with_ngrok_https_proxy_and_handles_denied_error(): void
    {
        $admin = $this->createAdmin();

        // Simulate local .env still having localhost default while accessing CRM via ngrok HTTPS reverse proxy
        config(['services.clickup.redirect_uri' => 'http://localhost:8000/integrations/clickup/callback']);

        $ngrokHeaders = [
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'sales-crm-demo.ngrok-free.app',
        ];

        // 1. Integrations page displays the exact HTTPS ngrok Redirect URI
        $this->actingAs($admin)
            ->withHeaders($ngrokHeaders)
            ->get(route('integrations.index'))
            ->assertOk()
            ->assertSee('https://sales-crm-demo.ngrok-free.app/integrations/clickup/callback')
            ->assertSee('HTTPS Ready');

        // 2. Connect redirects to ClickUp with exact ngrok HTTPS redirect_uri and stores state in both Session & Cache
        $connectRes = $this->actingAs($admin)
            ->withHeaders($ngrokHeaders)
            ->get(route('integrations.clickup.connect'));

        $connectRes->assertRedirect();
        $location = (string) $connectRes->headers->get('Location');
        $this->assertStringContainsString(
            'redirect_uri=' . urlencode('https://sales-crm-demo.ngrok-free.app/integrations/clickup/callback'),
            $location
        );

        $state = session('clickup_oauth_state');
        $this->assertNotEmpty($state);

        // 3. Explicit OAuth error parameter from ClickUp is handled cleanly
        $this->actingAs($admin)
            ->withHeaders($ngrokHeaders)
            ->get(route('integrations.clickup.callback', [
                'error' => 'access_denied',
                'error_description' => 'User cancelled workspace authorization',
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors(['clickup']);

        // 4. Callback succeeds even if session cookie missed the state (e.g. initiated on localhost, returned on ngrok) via user-bound one-time Cache state
        Http::fake([
            'https://api.clickup.com/api/v2/oauth/token' => Http::response(['access_token' => 'ngrok_token_xyz'], 200),
            'https://api.clickup.com/api/v2/user' => Http::response(['user' => ['id' => 3030, 'username' => 'Ngrok Admin', 'email' => 'ngrok@cu.test']], 200),
            'https://api.clickup.com/api/v2/team' => Http::response(['teams' => [['id' => 'ws_ngrok', 'name' => 'Ngrok Workspace']]], 200),
        ]);

        // Clear session state so Cache-backed validation is exercised
        session()->forget('clickup_oauth_state');

        $this->actingAs($admin)
            ->withHeaders($ngrokHeaders)
            ->get(route('integrations.clickup.callback', [
                'code' => 'ngrok_code_987',
                'state' => $state,
            ]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $conn = ClickUpConnection::current();
        $this->assertNotNull($conn);
        $this->assertEquals('connected', $conn->status);
        $this->assertEquals('Ngrok Admin', $conn->clickup_username);
        $this->assertEquals('ngrok_token_xyz', $conn->access_token);
    }

    public function test_automatic_webhook_registration_on_oauth_connect_stores_encrypted_secret_and_verifies_hmac(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();

        config([
            'services.clickup.redirect_uri' => 'https://shallot-rented-slogan.ngrok-free.dev/integrations/clickup/callback',
        ]);

        // Booker cannot invoke webhook registration endpoint
        $this->actingAs($booker)->post(route('integrations.clickup.webhook.register'))->assertStatus(403);

        Http::fake([
            'https://api.clickup.com/api/v2/oauth/token' => Http::response(['access_token' => 'auto_wh_token_123'], 200),
            'https://api.clickup.com/api/v2/user' => Http::response(['user' => ['id' => 7001, 'username' => 'AutoWH Admin']], 200),
            'https://api.clickup.com/api/v2/team' => Http::response([
                'teams' => [['id' => 'ws_auto_1', 'name' => 'Auto Webhook Workspace']],
            ], 200),
            'https://api.clickup.com/api/v2/team/ws_auto_1/webhook' => Http::sequence()
                ->push(['webhooks' => []], 200) // GET existing webhooks
                ->push([
                    'id' => 'wh_auto_999',
                    'webhook' => [
                        'id' => 'wh_auto_999',
                        'secret' => 'cu_returned_hmac_secret_abc123',
                        'endpoint' => 'https://shallot-rented-slogan.ngrok-free.dev/webhooks/clickup',
                    ],
                ], 200) // POST create webhook
                ->push(['webhooks' => []], 200) // GET before failure test
                ->push(['id' => 'wh_missing_secret', 'webhook' => ['id' => 'wh_missing_secret']], 200), // Missing secret MUST NOT register!
            'https://api.clickup.com/api/v2/webhook/*' => Http::response([], 200),
            'https://api.clickup.com/api/v2/team/ws_auto_1/space*' => Http::response(['spaces' => []], 200),
        ]);

        // 1. OAuth callback automatically registers webhook with https://shallot-rented-slogan.ngrok-free.dev/webhooks/clickup
        $this->actingAs($admin)
            ->withSession(['clickup_oauth_state' => 'auto_wh_state'])
            ->get(route('integrations.clickup.callback', ['code' => 'auto_code', 'state' => 'auto_wh_state']))
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHas('success');

        $conn = ClickUpConnection::current();
        $this->assertTrue($conn->hasRegisteredWebhook());
        $this->assertEquals('wh_auto_999', $conn->webhook_id);
        $this->assertEquals('https://shallot-rented-slogan.ngrok-free.dev/webhooks/clickup', $conn->webhook_endpoint);
        $this->assertEquals('cu_returned_hmac_secret_abc123', $conn->webhook_secret);

        // Verify secret is stored ENCRYPTED in raw database column
        $rawRow = DB::table('clickup_connections')->where('id', $conn->id)->first();
        $this->assertNotEquals('cu_returned_hmac_secret_abc123', $rawRow->webhook_secret);

        // Verify UI shows "Registered (#wh_auto_999)" and NEVER exposes the raw secret
        $this->actingAs($admin)->get(route('integrations.index'))
            ->assertOk()
            ->assertSee('Registered (#wh_auto_999)')
            ->assertDontSee('cu_returned_hmac_secret_abc123');

        // Verify incoming webhook HMAC-SHA256 check validates using the stored secret returned by ClickUp
        $rawPayload = json_encode(['event' => 'taskStatusUpdated', 'task_id' => 'unmatched_task']);
        $goodSig = hash_hmac('sha256', $rawPayload, 'cu_returned_hmac_secret_abc123');
        $this->call('POST', route('webhooks.clickup'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $goodSig,
        ], $rawPayload)->assertOk();

        // 2. If ClickUp response omits secret, status MUST stay Not Registered (never false positive!)
        $this->actingAs($admin)->post(route('integrations.clickup.webhook.register'))
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHasErrors(['clickup']);

        $conn->refresh();
        $this->assertFalse($conn->hasRegisteredWebhook());
        $this->assertNull($conn->webhook_id);
    }
}
