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
                'display_name' => 'Sales Head',
                'description' => 'Complete governance of SalesCRM ArtxPro: lead pool & ad distribution, mandatory meeting attendance, team targets, client project oversight, integrations (Zoom, Google Calendar, Slack, WhatsApp), settings, and audit logs.',
            ],
            [
                'name' => 'sales_person',
                'display_name' => 'Sales Person',
                'description' => 'End-to-end sales & client management: lead entry, CSV/Excel imports, Calling Board, WhatsApp inbox, online & physical meetings, pipeline, deal closures with payment receipts, owned client projects, and automated daily EOD reports.',
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(['name' => $role['name']], $role);
        }

        // Remove legacy booker/closer roles if no users reference them
        Role::whereIn('name', ['booker', 'closer'])->whereDoesntHave('users')->delete();
    }
}
