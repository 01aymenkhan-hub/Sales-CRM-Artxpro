<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['key' => 'default_meeting_duration', 'value' => '60', 'group' => 'meetings', 'description' => 'Default meeting duration in minutes'],
            ['key' => 'two_month_ownership_days', 'value' => '60', 'group' => 'leads', 'description' => 'Booker lead ownership retention duration in days'],
            ['key' => 'not_interested_restriction_days', 'value' => '60', 'group' => 'leads', 'description' => 'Not Interested contact restriction duration in days'],
            ['key' => 'zoom_account_id', 'value' => '', 'group' => 'integrations', 'description' => 'Zoom Account ID for Server-to-Server OAuth'],
            ['key' => 'zoom_client_id', 'value' => '', 'group' => 'integrations', 'description' => 'Zoom Client ID'],
            ['key' => 'zoom_client_secret', 'value' => '', 'group' => 'integrations', 'description' => 'Zoom Client Secret'],
        ];

        foreach ($settings as $setting) {
            SystemSetting::firstOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
