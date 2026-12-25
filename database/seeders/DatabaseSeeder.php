<?php

namespace Database\Seeders;

use App\Models\AdLeadSource;
use App\Models\Role;
use App\Models\User;
use App\Models\UserWorkingSchedule;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppLabel;
use App\Models\WhatsAppQuickReply;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PipelineStageSeeder::class,
            SystemSettingSeeder::class,
            AchievementSeeder::class,
            ServiceSeeder::class,
            ProjectTemplateSeeder::class,
        ]);

        $adminRole = Role::where('name', 'admin')->first();
        $salesPersonRole = Role::where('name', 'sales_person')->first();

        // 1. Sales Head (Admin)
        $salesHead = User::firstOrCreate(
            ['email' => 'head@artxpro.com'],
            [
                'role_id' => $adminRole->id,
                'name' => 'Mehmood Khan',
                'phone' => '+92 300 1110001',
                'status' => 'active',
                'country' => 'Pakistan',
                'timezone' => 'Asia/Karachi',
                'theme_preference' => 'light',
                'password' => Hash::make('Password123!'),
            ]
        );

        // 2. Primary Sales Person
        $sales1 = User::firstOrCreate(
            ['email' => 'sales@artxpro.com'],
            [
                'role_id' => $salesPersonRole->id,
                'name' => 'Hamza Ali',
                'phone' => '+92 301 2220002',
                'status' => 'active',
                'country' => 'Pakistan',
                'timezone' => 'Asia/Karachi',
                'theme_preference' => 'light',
                'password' => Hash::make('Password123!'),
            ]
        );

        // 3. Second Sales Person (for Lead Distribution & Owner-Only Cross-Sell)
        $sales2 = User::firstOrCreate(
            ['email' => 'ayesha@artxpro.com'],
            [
                'role_id' => $salesPersonRole->id,
                'name' => 'Ayesha Siddiqui',
                'phone' => '+92 321 3330003',
                'status' => 'active',
                'country' => 'Pakistan',
                'timezone' => 'Asia/Karachi',
                'theme_preference' => 'light',
                'password' => Hash::make('Password123!'),
            ]
        );

        // Configure Day-Shift working schedules (Mon-Fri 09:30 - 18:30 PKT, break 13:30 - 14:30)
        foreach ([$salesHead, $sales1, $sales2] as $member) {
            UserWorkingSchedule::initializeDefaultsForUser($member);
        }

        // Seed default Paid Ads & Webhook Lead Sources
        foreach (AdLeadSource::PROVIDERS as $provider => $displayName) {
            AdLeadSource::firstOrCreate(
                ['provider' => $provider],
                [
                    'display_name' => $displayName,
                    'is_active' => true,
                    'auto_distribute_mode' => 'manual',
                    'verify_token' => 'artxpro_' . $provider . '_' . Str::lower(Str::random(10)),
                    'webhook_secret' => 'whsec_' . Str::random(24),
                ]
            );
        }

        // Seed shared global WhatsApp Labels (user_id = null means available across team)
        $defaultLabels = [
            ['name' => 'Hot Lead', 'color' => '#ef4444', 'sort_order' => 1],
            ['name' => 'Follow Up', 'color' => '#f59e0b', 'sort_order' => 2],
            ['name' => 'Proposal Sent', 'color' => '#6366f1', 'sort_order' => 3],
            ['name' => 'Meeting Booked', 'color' => '#0ea5e9', 'sort_order' => 4],
            ['name' => 'Active Client', 'color' => '#10b981', 'sort_order' => 5],
            ['name' => 'Payment Pending', 'color' => '#8b5cf6', 'sort_order' => 6],
        ];
        foreach ($defaultLabels as $lbl) {
            WhatsAppLabel::firstOrCreate(
                ['user_id' => null, 'name' => $lbl['name']],
                ['color' => $lbl['color'], 'sort_order' => $lbl['sort_order']]
            );
        }

        // Seed Sandbox WhatsApp accounts & quick replies for Day-Shift team
        $defaultQuickReplies = [
            ['shortcut' => '/intro', 'title' => 'Intro Greeting', 'body' => 'Assalam o Alaikum! This is {{agent_name}} from ArtxPro. Thanks for connecting with us — how can we help grow your business?'],
            ['shortcut' => '/profile', 'title' => 'Company Profile', 'body' => 'Sharing our ArtxPro portfolio & services deck with you. Let me know a good time for a quick 15-minute call or office visit.'],
            ['shortcut' => '/followup', 'title' => 'Gentle Follow-up', 'body' => 'Assalam o Alaikum! Following up on our earlier discussion regarding your project proposal. Please let us know if you have any questions.'],
        ];

        foreach ([$salesHead, $sales1, $sales2] as $member) {
            WhatsAppAccount::firstOrCreate(
                ['user_id' => $member->id],
                [
                    'mode' => 'sandbox',
                    'phone_number' => $member->phone,
                    'display_name' => 'ArtxPro — ' . $member->name,
                    'status' => 'connected',
                    'coexistence_enabled' => true,
                    'last_synced_at' => now(),
                ]
            );

            foreach ($defaultQuickReplies as $qr) {
                WhatsAppQuickReply::firstOrCreate(
                    ['user_id' => $member->id, 'shortcut' => $qr['shortcut']],
                    [
                        'title' => $qr['title'],
                        'body' => str_replace('{{agent_name}}', $member->name, $qr['body']),
                    ]
                );
            }
        }
    }
}
