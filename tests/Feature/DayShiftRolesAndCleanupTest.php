<?php

namespace Tests\Feature;

use App\Models\Achievement;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AchievementSeeder;
use Database\Seeders\PipelineStageSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ServiceSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DayShiftRolesAndCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected User $head;
    protected User $salesPerson;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RoleSeeder::class,
            PipelineStageSeeder::class,
            SystemSettingSeeder::class,
            AchievementSeeder::class,
            ServiceSeeder::class,
        ]);

        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $spRole = Role::where('name', 'sales_person')->firstOrFail();

        $this->head = User::create([
            'name' => 'Sales Head Test',
            'email' => 'head@test.pk',
            'password' => bcrypt('Password123!'),
            'role_id' => $adminRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
            'country' => 'Pakistan',
            'theme_preference' => 'light',
        ]);

        $this->salesPerson = User::create([
            'name' => 'Hamza Sales',
            'email' => 'hamza@test.pk',
            'password' => bcrypt('Password123!'),
            'role_id' => $spRole->id,
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
            'country' => 'Pakistan',
            'theme_preference' => 'light',
        ]);
    }

    public function test_only_two_roles_exist_and_legacy_routes_are_removed(): void
    {
        $this->assertEqualsCanonicalizing(['admin', 'sales_person'], Role::pluck('name')->all());

        $this->actingAs($this->head)->get('/gamification')->assertStatus(404);
        $this->actingAs($this->head)->get('/gamification/history')->assertStatus(404);
        $this->actingAs($this->head)->get('/meeting-qualifications')->assertStatus(404);
        $this->actingAs($this->head)->get('/integrations/clickup/connect')->assertStatus(404);
        $this->actingAs($this->head)->post('/integrations/zoom/connect')->assertStatus(404);
    }

    public function test_theme_switcher_supports_only_light_and_dark_and_rejects_gamification(): void
    {
        $this->actingAs($this->salesPerson)
            ->postJson('/theme/toggle', ['theme' => 'dark'])
            ->assertOk()
            ->assertJson(['theme' => 'dark']);

        $this->assertEquals('dark', $this->salesPerson->fresh()->theme_preference);

        $this->actingAs($this->salesPerson)
            ->postJson('/theme/toggle', ['theme' => 'gamification']);

        $this->assertNotEquals('gamification', $this->salesPerson->fresh()->theme_preference);
        $this->assertContains($this->salesPerson->fresh()->effectiveTheme(), ['light', 'dark']);

        // Per-user Appearance Color Palette (Sales Person can customize independently)
        $this->actingAs($this->salesPerson)
            ->postJson('/theme/palette', ['color_palette' => 'emerald'])
            ->assertOk()
            ->assertJson(['success' => true, 'color_palette' => 'emerald']);

        $this->assertEquals('emerald', $this->salesPerson->fresh()->effectiveColorPalette());
        $this->assertEquals('cobalt', $this->head->fresh()->effectiveColorPalette());

        $this->actingAs($this->salesPerson)
            ->postJson('/theme/palette', ['color_palette' => 'invalid_neon'])
            ->assertStatus(422);
    }

    public function test_core_pages_render_cleanly_for_both_sales_head_and_sales_person(): void
    {
        foreach ([
            '/dashboard', '/leads', '/leads/create', '/lead-import', '/lead-distribution',
            '/services', '/calling-board', '/calendar', '/meetings', '/meetings/create',
            '/pipeline', '/deals', '/deals/create', '/already-clients', '/projects',
            '/daily-reports', '/whatsapp', '/targets', '/achievements', '/leaderboard',
            '/team-hub', '/my-performance', '/reports', '/integrations', '/settings',
            '/users', '/profile', '/dnc', '/audit-logs',
        ] as $url) {
            $this->actingAs($this->head)->get($url)->assertStatus(200);
        }

        foreach ([
            '/dashboard', '/leads', '/leads/create', '/lead-import', '/services',
            '/calling-board', '/calendar', '/meetings', '/meetings/create',
            '/pipeline', '/deals', '/deals/create', '/already-clients', '/projects',
            '/daily-reports', '/whatsapp', '/targets', '/achievements', '/leaderboard',
            '/team-hub', '/my-performance', '/reports', '/integrations', '/profile', '/dnc',
        ] as $url) {
            $this->actingAs($this->salesPerson)->get($url)->assertStatus(200);
        }

        $this->actingAs($this->salesPerson)->get('/lead-distribution')->assertStatus(403);
        $this->actingAs($this->salesPerson)->get('/settings')->assertStatus(403);
        $this->actingAs($this->salesPerson)->get('/users')->assertStatus(403);
    }

    public function test_achievements_are_point_free_and_contain_zero_gamification_points(): void
    {
        $this->assertGreaterThan(0, Achievement::count());
        $this->assertEquals(0, Achievement::where('points', '>', 0)->count());
    }
}
