<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Models\UserWorkingSchedule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PipelineStageSeeder::class,
            SystemSettingSeeder::class,
            AchievementSeeder::class,
            GamificationSeeder::class,
        ]);

        $adminRole = Role::where('name', 'admin')->first();
        $bookerRole = Role::where('name', 'booker')->first();
        $closerRole = Role::where('name', 'closer')->first();

        // 1. Admin / Sales Head
        $admin = User::firstOrCreate(
            ['email' => 'admin@crm.test'],
            [
                'role_id' => $adminRole->id,
                'name' => 'Alex Mercer (Sales Head)',
                'phone' => '+1-555-0100',
                'status' => 'active',
                'country' => 'United States',
                'timezone' => 'America/New_York',
                'theme_preference' => 'light',
                'password' => Hash::make('Password123!'),
            ]
        );

        // 2. Meeting Booker / Sales Person
        $booker = User::firstOrCreate(
            ['email' => 'booker@crm.test'],
            [
                'role_id' => $bookerRole->id,
                'name' => 'Ben Taylor (Booker)',
                'phone' => '+1-555-0200',
                'status' => 'active',
                'country' => 'United States',
                'timezone' => 'America/Chicago',
                'theme_preference' => 'light',
                'password' => Hash::make('Password123!'),
            ]
        );

        // 3. Closer
        $closer = User::firstOrCreate(
            ['email' => 'closer@crm.test'],
            [
                'role_id' => $closerRole->id,
                'name' => 'Clara Davis (Closer)',
                'phone' => '+1-555-0300',
                'status' => 'active',
                'country' => 'United States',
                'timezone' => 'America/Los_Angeles',
                'theme_preference' => 'light',
                'password' => Hash::make('Password123!'),
            ]
        );

        // Configure Closer Working Schedule (Monday through Friday 09:00 - 17:00, lunch 13:00 - 14:00)
        for ($day = 0; $day <= 6; $day++) {
            $isWeekday = ($day >= 1 && $day <= 5);
            UserWorkingSchedule::updateOrCreate(
                ['user_id' => $closer->id, 'day_of_week' => $day],
                [
                    'is_working_day' => $isWeekday,
                    'start_time' => '09:00:00',
                    'end_time' => '17:00:00',
                    'break_start_time' => $isWeekday ? '13:00:00' : null,
                    'break_end_time' => $isWeekday ? '14:00:00' : null,
                ]
            );
        }

        // Seed realistic, idempotent visual demo data outside automated tests
        if (!app()->environment('testing')) {
            $this->call(RealisticVisualDemoSeeder::class);
        }
    }
}
