<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Achievement;
use App\Models\ClickUpConnection;
use App\Models\SystemSetting;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends ApiController
{
    public function index(): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Only Admin / Sales Head can access centralized system settings.', 403);
        }

        $settings = [
            'company_name' => SystemSetting::get('company_name', config('app.name', 'Sales CRM')),
            'company_email' => SystemSetting::get('company_email', 'sales@company.com'),
            'company_timezone' => SystemSetting::get('company_timezone', 'America/New_York'),
            'default_currency' => SystemSetting::get('default_currency', 'USD'),
            'default_meeting_duration' => SystemSetting::get('default_meeting_duration', '60'),
            'default_work_start' => SystemSetting::get('default_work_start', '09:00'),
            'default_work_end' => SystemSetting::get('default_work_end', '17:00'),
            'lead_ownership_days' => SystemSetting::get('lead_ownership_days', '60'),
            'not_interested_days' => SystemSetting::get('not_interested_days', '60'),
            'reminder_24h_enabled' => SystemSetting::get('reminder_24h_enabled', '1'),
            'reminder_30m_enabled' => SystemSetting::get('reminder_30m_enabled', '1'),
            'achievements_enabled' => SystemSetting::get('achievements_enabled', '1'),
            'import_max_file_mb' => SystemSetting::get('import_max_file_mb', '15'),
            'import_allowed_formats' => SystemSetting::get('import_allowed_formats', 'csv,xls,xlsx'),
            'import_formula_protection' => SystemSetting::get('import_formula_protection', '1'),
        ];

        return $this->ok([
            'settings' => $settings,
            'achievements' => Achievement::orderBy('category')->orderBy('points')->get(),
            'clickup_connection' => ClickUpConnection::current(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:120'],
            'company_email' => ['nullable', 'email', 'max:150'],
            'company_timezone' => ['required', 'string', 'in:' . implode(',', \DateTimeZone::listIdentifiers())],
            'default_currency' => ['required', 'string', 'size:3'],
            'default_meeting_duration' => ['required', 'integer', 'min:15', 'max:240'],
            'default_work_start' => ['required', 'date_format:H:i'],
            'default_work_end' => ['required', 'date_format:H:i'],
            'lead_ownership_days' => ['required', 'integer', 'min:7', 'max:365'],
            'not_interested_days' => ['required', 'integer', 'min:7', 'max:365'],
            'import_max_file_mb' => ['required', 'integer', 'min:1', 'max:50'],
            'reminder_24h_enabled' => ['nullable', 'boolean'],
            'reminder_30m_enabled' => ['nullable', 'boolean'],
            'achievements_enabled' => ['nullable', 'boolean'],
            'import_formula_protection' => ['nullable', 'boolean'],
        ]);

        $groupMap = [
            'company_name' => 'company',
            'company_email' => 'company',
            'company_timezone' => 'company',
            'default_currency' => 'company',
            'default_meeting_duration' => 'meetings',
            'default_work_start' => 'schedules',
            'default_work_end' => 'schedules',
            'lead_ownership_days' => 'leads',
            'not_interested_days' => 'leads',
            'import_max_file_mb' => 'import',
        ];

        foreach ($groupMap as $key => $grp) {
            SystemSetting::set($key, (string) $validated[$key], $grp);
        }

        $booleans = [
            'reminder_24h_enabled' => 'notifications',
            'reminder_30m_enabled' => 'notifications',
            'achievements_enabled' => 'gamification',
            'import_formula_protection' => 'import',
        ];
        foreach ($booleans as $key => $grp) {
            SystemSetting::set($key, $request->boolean($key) ? '1' : '0', $grp);
        }

        AuditService::log('system_settings_updated', null, null, [
            'company_name' => $validated['company_name'],
            'meeting_duration' => $validated['default_meeting_duration'],
            'ownership_days' => $validated['lead_ownership_days'],
            'updated_by' => $user->name,
        ], $user);

        return $this->index();
    }
}
