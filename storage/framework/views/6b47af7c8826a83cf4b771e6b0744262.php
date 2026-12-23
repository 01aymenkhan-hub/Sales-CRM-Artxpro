<?php $__env->startSection('title', 'Admin System Settings'); ?>
<?php $__env->startSection('header_title', 'Centralized System Settings'); ?>
<?php $__env->startSection('header_subtitle', 'Configure Day-Shift hours, daily EOD report time, scheduling rules, ownership timers & notifications'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6 animate-fade-up">
    <form method="POST" action="<?php echo e(route('settings.update')); ?>" class="space-y-6">
        <?php echo csrf_field(); ?>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Company & Localization -->
            <div class="crm-card p-6 space-y-4">
                <div class="flex items-center gap-2.5 pb-3 border-b crm-border">
                    <div class="w-9 h-9 rounded-xl bg-[#365CF5]/12 text-[#365CF5] flex items-center justify-center">
                        <i data-lucide="building-2" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h2 class="font-display font-bold text-base">Company & Localization</h2>
                        <p class="text-xs" style="color: var(--text-muted);">Global brand identity, default currency & headquarters timezone</p>
                    </div>
                </div>

                <div>
                    <label class="crm-label">Company / Platform Name</label>
                    <input type="text" name="company_name" value="<?php echo e(old('company_name', $settings['company_name'])); ?>" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Primary Sales Contact Email</label>
                    <input type="email" name="company_email" value="<?php echo e(old('company_email', $settings['company_email'])); ?>" class="crm-input">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="crm-label">Company IANA Timezone</label>
                        <select name="company_timezone" class="crm-select">
                            <?php echo $__env->make('partials.timezone-options', ['selected' => $settings['company_timezone']], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        </select>
                    </div>
                    <div>
                        <label class="crm-label">Default Deal Currency (ISO)</label>
                        <input type="text" name="default_currency" maxlength="3" value="<?php echo e(old('default_currency', $settings['default_currency'])); ?>" required class="crm-input uppercase">
                    </div>
                </div>
            </div>

            <!-- Meetings, Working Hours & Ownership Rules -->
            <div class="crm-card p-6 space-y-4">
                <div class="flex items-center gap-2.5 pb-3 border-b crm-border">
                    <div class="w-9 h-9 rounded-xl bg-[#7C5CFC]/12 text-[#7C5CFC] flex items-center justify-center">
                        <i data-lucide="clock" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h2 class="font-display font-bold text-base">Scheduling & Governance Timers</h2>
                        <p class="text-xs" style="color: var(--text-muted);">Meeting duration, default business hours & two-month compliance windows</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="crm-label">Meeting Duration (min)</label>
                        <input type="number" min="15" max="240" name="default_meeting_duration" value="<?php echo e($settings['default_meeting_duration']); ?>" required class="crm-input">
                    </div>
                    <div>
                        <label class="crm-label">Default Work Start</label>
                        <input type="time" name="default_work_start" value="<?php echo e($settings['default_work_start']); ?>" required class="crm-input">
                    </div>
                    <div>
                        <label class="crm-label">Default Work End</label>
                        <input type="time" name="default_work_end" value="<?php echo e($settings['default_work_end']); ?>" required class="crm-input">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="crm-label">Sales Person Ownership Rule (Days)</label>
                        <input type="number" min="7" max="365" name="lead_ownership_days" value="<?php echo e($settings['lead_ownership_days']); ?>" required class="crm-input">
                        <span class="text-[11px] block mt-1" style="color: var(--text-muted);">Default: 60 days (retained while active sales activity exists)</span>
                    </div>
                    <div>
                        <label class="crm-label">Not Interested Cooldown (Days)</label>
                        <input type="number" min="7" max="365" name="not_interested_days" value="<?php echo e($settings['not_interested_days']); ?>" required class="crm-input">
                        <span class="text-[11px] block mt-1" style="color: var(--text-muted);">Default: 60 days global prospecting restriction</span>
                    </div>
                    <div>
                        <label class="crm-label">Daily Auto EOD Report Time (PKT)</label>
                        <input type="time" name="daily_report_time" value="<?php echo e($settings['daily_report_time'] ?? '18:30'); ?>" class="crm-input">
                        <span class="text-[11px] block mt-1" style="color: var(--text-muted);">Default: 18:30 (6:30 PM PKT)</span>
                    </div>
                    <div>
                        <label class="crm-label">Google Maps Places API Key</label>
                        <input type="text" name="google_maps_api_key" value="<?php echo e($settings['google_maps_api_key'] ?? ''); ?>" placeholder="AIzaSy... (Optional)" class="crm-input">
                    </div>
                </div>
            </div>

            <!-- Notifications, Reminders & Gamification -->
            <div class="crm-card p-6 space-y-4">
                <div class="flex items-center gap-2.5 pb-3 border-b crm-border">
                    <div class="w-9 h-9 rounded-xl bg-[#13B8A6]/12 text-[#13B8A6] flex items-center justify-center">
                        <i data-lucide="bell-ring" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h2 class="font-display font-bold text-base">Notifications &amp; Milestones</h2>
                        <p class="text-xs" style="color: var(--text-muted);">Automated reminders, email/in-app alerts &amp; point-free achievement badges</p>
                    </div>
                </div>

                <div class="space-y-3">
                    <label class="flex items-center justify-between p-3 rounded-xl crm-subtle border crm-border cursor-pointer">
                        <div>
                            <div class="text-sm font-semibold">24-Hour Meeting Reminders</div>
                            <div class="text-xs" style="color: var(--text-muted);">Dispatch automated reminders 24 hours prior to confirmed meetings</div>
                        </div>
                        <input type="checkbox" name="reminder_24h_enabled" value="1" <?php echo e($settings['reminder_24h_enabled'] === '1' ? 'checked' : ''); ?> class="w-4 h-4 rounded text-[#365CF5]">
                    </label>
                    <label class="flex items-center justify-between p-3 rounded-xl crm-subtle border crm-border cursor-pointer">
                        <div>
                            <div class="text-sm font-semibold">30-Minute Pre-Call Alerts</div>
                            <div class="text-xs" style="color: var(--text-muted);">Dispatch urgent reminder 30 minutes before Zoom call start</div>
                        </div>
                        <input type="checkbox" name="reminder_30m_enabled" value="1" <?php echo e($settings['reminder_30m_enabled'] === '1' ? 'checked' : ''); ?> class="w-4 h-4 rounded text-[#365CF5]">
                    </label>
                    <label class="flex items-center justify-between p-3 rounded-xl crm-subtle border crm-border cursor-pointer">
                        <div>
                            <div class="text-sm font-semibold">Automated Achievement Evaluation</div>
                            <div class="text-xs" style="color: var(--text-muted);">Automatically unlock badges on verified CRM milestones</div>
                        </div>
                        <input type="checkbox" name="achievements_enabled" value="1" <?php echo e($settings['achievements_enabled'] === '1' ? 'checked' : ''); ?> class="w-4 h-4 rounded text-[#365CF5]">
                    </label>
                </div>
            </div>

            <!-- Spreadsheet Import & Connected Integrations Summary -->
            <div class="crm-card p-6 space-y-4">
                <div class="flex items-center gap-2.5 pb-3 border-b crm-border">
                    <div class="w-9 h-9 rounded-xl bg-[#F59E0B]/12 text-[#F59E0B] flex items-center justify-center">
                        <i data-lucide="file-spreadsheet" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h2 class="font-display font-bold text-base">Import Security &amp; Connected Apps</h2>
                        <p class="text-xs" style="color: var(--text-muted);">CSV / XLS / XLSX limits, formula protection &amp; Slack team alerts</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="crm-label">Max Upload Size (MB)</label>
                        <input type="number" min="1" max="50" name="import_max_file_mb" value="<?php echo e($settings['import_max_file_mb']); ?>" required class="crm-input">
                    </div>
                    <div>
                        <label class="crm-label">Supported Formats</label>
                        <input type="text" value="CSV, XLS, XLSX" disabled class="crm-input opacity-70 cursor-not-allowed">
                    </div>
                </div>

                <label class="flex items-center justify-between p-3 rounded-xl crm-subtle border crm-border cursor-pointer">
                    <div>
                        <div class="text-sm font-semibold">Strict Formula &amp; Macro Injection Protection</div>
                        <div class="text-xs" style="color: var(--text-muted);">Read raw values only without evaluating formulas during import &amp; CSV export</div>
                    </div>
                    <input type="checkbox" name="import_formula_protection" value="1" <?php echo e($settings['import_formula_protection'] === '1' ? 'checked' : ''); ?> class="w-4 h-4 rounded text-[#365CF5]">
                </label>

                <div class="p-3.5 rounded-xl crm-subtle border crm-border flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-semibold">Slack Shared Team Channel</span>
                            <span class="crm-badge <?php echo e(!empty($slackConnected) ? 'badge-emerald' : 'badge-amber'); ?>">
                                <?php echo e(!empty($slackConnected) ? 'Active' : 'Not Configured'); ?>

                            </span>
                        </div>
                        <div class="text-xs mt-1 truncate" style="color: var(--text-muted);">
                            Meeting Scheduled, Reminders, Deals, Paid Ad Leads &amp; Daily EOD Report notifications.
                        </div>
                    </div>
                    <a href="<?php echo e(route('integrations.index')); ?>" class="btn-secondary text-xs flex-shrink-0">
                        Configure &rarr;
                    </a>
                </div>

                <div class="text-xs pt-1" style="color: var(--text-muted);">
                    Manage Google Calendar OAuth, Zoom, Slack, Google Maps Places, Paid Ads &amp; WhatsApp in <a href="<?php echo e(route('integrations.index')); ?>" class="text-[#365CF5] font-semibold hover:underline">Integrations &rarr;</a>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="<?php echo e(route('users.index')); ?>" class="btn-secondary">User Schedules & Holidays</a>
            <button type="submit" class="btn-primary px-6">
                <i data-lucide="save" class="w-4 h-4"></i> Save All System Settings
            </button>
        </div>
    </form>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/settings/index.blade.php ENDPATH**/ ?>