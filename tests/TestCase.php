<?php

namespace Tests;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\AchievementSeeder;
use Database\Seeders\PipelineStageSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Hash;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->seed(RoleSeeder::class);
        $this->seed(PipelineStageSeeder::class);
        $this->seed(SystemSettingSeeder::class);
        $this->seed(AchievementSeeder::class);
    }

    protected function createAdmin(array $overrides = []): User
    {
        $adminRole = Role::where('name', 'admin')->first();
        return User::create(array_merge([
            'name' => 'Admin User',
            'email' => 'admin_' . uniqid() . '@crm.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $adminRole->id,
            'status' => 'active',
            'country' => 'United States',
            'timezone' => 'America/New_York',
        ], $overrides));
    }

    protected function createBooker(array $overrides = []): User
    {
        $bookerRole = Role::where('name', 'booker')->first();
        return User::create(array_merge([
            'name' => 'Booker User',
            'email' => 'booker_' . uniqid() . '@crm.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $bookerRole->id,
            'status' => 'active',
            'country' => 'United States',
            'timezone' => 'America/New_York',
        ], $overrides));
    }

    protected function createCloser(array $overrides = []): User
    {
        $closerRole = Role::where('name', 'closer')->first();
        return User::create(array_merge([
            'name' => 'Closer User',
            'email' => 'closer_' . uniqid() . '@crm.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $closerRole->id,
            'status' => 'active',
            'country' => 'United States',
            'timezone' => 'America/New_York',
        ], $overrides));
    }
}
