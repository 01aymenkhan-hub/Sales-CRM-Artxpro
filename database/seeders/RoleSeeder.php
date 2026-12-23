<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'name' => 'admin',
                'display_name' => 'Admin / Sales Head',
                'description' => 'Complete CRM control, user management, closer schedules, meeting oversight, deal approval, global DNC control, and system reports.'
            ],
            [
                'name' => 'booker',
                'display_name' => 'Meeting Booker / Sales Person',
                'description' => 'Lead generation, CSV imports, client outreach, first meeting bookings with available closers, and rescheduling requests.'
            ],
            [
                'name' => 'closer',
                'display_name' => 'Closer',
                'description' => 'Meeting attendance, outcome recording, follow-up scheduling, sales pipeline management, and deal closure submissions.'
            ],
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role['name']], $role);
        }
    }
}
