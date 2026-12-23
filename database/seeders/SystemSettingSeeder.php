<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['key' => 'company_name', 'value' => 'SalesCRM ArtxPro', 'group' => 'company', 'description' => 'Platform display name'],
            ['key' => 'company_email', 'value' => 'sales@artxpro.com', 'group' => 'company', 'description' => 'Primary company sales email'],
            ['key' => 'company_timezone', 'value' => 'Asia/Karachi', 'group' => 'company', 'description' => 'Default reporting & day-shift timezone (PKT)'],
            ['key' => 'default_currency', 'value' => 'PKR', 'group' => 'company', 'description' => 'Default deal currency'],
            ['key' => 'default_meeting_duration', 'value' => '60', 'group' => 'meetings', 'description' => 'Default meeting duration in minutes'],
            ['key' => 'default_work_start', 'value' => '09:30', 'group' => 'schedules', 'description' => 'Default day-shift start time'],
            ['key' => 'default_work_end', 'value' => '18:30', 'group' => 'schedules', 'description' => 'Default day-shift end time'],
            ['key' => 'daily_report_time', 'value' => '18:30', 'group' => 'reports', 'description' => 'Automated daily EOD sales report time (PKT)'],
            ['key' => 'daily_report_timezone', 'value' => 'Asia/Karachi', 'group' => 'reports', 'description' => 'Timezone for daily EOD sales reports'],
            ['key' => 'lead_ownership_days', 'value' => '60', 'group' => 'leads', 'description' => 'Lead ownership retention duration in days'],
            ['key' => 'not_interested_days', 'value' => '60', 'group' => 'leads', 'description' => 'Not Interested contact cooldown duration in days'],
            ['key' => 'reminder_24h_enabled', 'value' => '1', 'group' => 'notifications', 'description' => 'Enable 24-hour meeting reminders'],
            ['key' => 'reminder_30m_enabled', 'value' => '1', 'group' => 'notifications', 'description' => 'Enable 30-minute pre-meeting alerts'],
            ['key' => 'import_max_file_mb', 'value' => '15', 'group' => 'import', 'description' => 'Max CSV/Excel upload size in MB'],
            ['key' => 'import_formula_protection', 'value' => '1', 'group' => 'import', 'description' => 'Sanitize formulas on spreadsheet import/export'],
            ['key' => 'zoom_account_id', 'value' => '', 'group' => 'integrations', 'description' => 'Zoom Account ID for Server-to-Server OAuth'],
            ['key' => 'zoom_client_id', 'value' => '', 'group' => 'integrations', 'description' => 'Zoom Client ID'],
            ['key' => 'zoom_client_secret', 'value' => '', 'group' => 'integrations', 'description' => 'Zoom Client Secret'],
            ['key' => 'slack_enabled', 'value' => '0', 'group' => 'integrations', 'description' => 'Enable Slack single-channel team notifications'],
            ['key' => 'slack_channel_name', 'value' => '#sales-team', 'group' => 'integrations', 'description' => 'Shared Slack channel display name'],
            ['key' => 'google_maps_api_key', 'value' => '', 'group' => 'integrations', 'description' => 'Google Maps Places Autocomplete API key for physical meetings'],
            ['key' => 'whatsapp_mode', 'value' => 'sandbox', 'group' => 'integrations', 'description' => 'WhatsApp driver mode (sandbox or official)'],
        ];

        foreach ($settings as $setting) {
            SystemSetting::firstOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
