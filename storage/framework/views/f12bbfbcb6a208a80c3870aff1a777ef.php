<?php $__env->startSection('title', 'Integrations'); ?>
<?php $__env->startSection('header_title', 'Integrations & Connected Channels'); ?>
<?php $__env->startSection('header_subtitle', 'Google Calendar (All Team), Zoom, Slack Shared Channel, Google Maps Places, Paid Ads & WhatsApp Cloud API'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6">
    <!-- Row 1: Google Calendar (Unlocked for BOTH Sales Head & Sales Person!) + WhatsApp Control Center -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="crm-card p-5 flex flex-col justify-between gap-4">
            <div>
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="w-10 h-10 rounded-xl bg-blue-500/15 text-[#365CF5] flex items-center justify-center">
                            <i data-lucide="calendar-days" class="w-5 h-5"></i>
                        </span>
                        <div>
                            <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Google Calendar Sync</h2>
                            <p class="text-xs" style="color: var(--text-muted);">Available for both Sales Head &amp; Sales Persons</p>
                        </div>
                    </div>
                    <span class="crm-badge <?php echo e($googleConnection ? 'badge-emerald' : 'badge-slate'); ?>">
                        <?php echo e($googleConnection ? 'Connected' : 'Not Connected'); ?>

                    </span>
                </div>
                <p class="text-xs mt-3" style="color: var(--text-secondary);">
                    Automatically creates Google Calendar events for both Online (Zoom) and Physical (Google Maps address) meetings, including invited developers/marketing members.
                </p>
                <?php if($googleConnection): ?>
                    <div class="mt-3 p-3 rounded-xl bg-emerald-500/10 text-xs text-emerald-700 dark:text-emerald-300">
                        Connected Calendar: <strong><?php echo e($googleConnection->calendar_id ?: 'Primary'); ?></strong>
                    </div>
                <?php endif; ?>
            </div>
            <div class="flex flex-wrap items-center gap-2 pt-3 border-t crm-border">
                <?php if($googleConnection): ?>
                    <form method="POST" action="<?php echo e(route('integrations.google.disconnect')); ?>">
                        <?php echo csrf_field(); ?>
                        <button type="submit" class="btn-danger text-xs py-2 px-4 cursor-pointer">Disconnect Calendar</button>
                    </form>
                <?php else: ?>
                    <a href="<?php echo e(route('integrations.google.connect')); ?>" class="btn-primary text-xs py-2 px-4">
                        <i data-lucide="link" class="w-3.5 h-3.5"></i> Connect My Google Calendar
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="crm-card p-5 flex flex-col justify-between gap-4">
            <div>
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="w-10 h-10 rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                            <i data-lucide="message-circle" class="w-5 h-5"></i>
                        </span>
                        <div>
                            <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Official Meta WhatsApp Cloud API</h2>
                            <p class="text-xs" style="color: var(--text-muted);">Per-Sales-Person Inbox · Sandbox Ready Now</p>
                        </div>
                    </div>
                    <span class="crm-badge <?php echo e(($whatsAppAccount?->mode ?? 'sandbox') === 'official' ? 'badge-emerald' : 'badge-amber'); ?>">
                        <?php echo e(($whatsAppAccount?->mode ?? 'sandbox') === 'official' ? 'Official Live' : 'Sandbox Mode'); ?>

                    </span>
                </div>
                <p class="text-xs mt-3" style="color: var(--text-secondary);">
                    Supports full 2-way CRM messaging, voice notes, call recordings, labels, quick replies, and Meta Coexistence phone echo sync. Plug in your Meta Business credentials anytime when ready.
                </p>
                <div class="mt-3 p-2.5 rounded-xl bg-slate-100 dark:bg-slate-900 text-[11px] font-mono break-all" style="color: var(--text-secondary);">
                    Webhook URL: <?php echo e(url('/webhooks/whatsapp')); ?>

                </div>
            </div>
            <div class="pt-3 border-t crm-border">
                <a href="<?php echo e(route('whatsapp.index')); ?>" class="btn-success text-xs py-2 px-4">
                    <i data-lucide="external-link" class="w-3.5 h-3.5"></i> Open WhatsApp Control Center
                </a>
            </div>
        </div>
    </div>

    <?php if(auth()->user()->isAdmin()): ?>
    <!-- Row 2: Slack Single Shared Team Channel + Zoom Server-to-Server OAuth -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <!-- Slack Single Shared Channel -->
        <div class="crm-card p-5 space-y-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-10 h-10 rounded-xl bg-purple-500/15 text-purple-600 dark:text-purple-400 flex items-center justify-center">
                        <i data-lucide="hash" class="w-5 h-5"></i>
                    </span>
                    <div>
                        <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Slack Team Channel Alerts</h2>
                        <p class="text-xs" style="color: var(--text-muted);">Single shared channel for Sales Head &amp; Sales Persons</p>
                    </div>
                </div>
                <span class="crm-badge <?php echo e(($slackConfig['enabled'] ?? false) && ($slackConfig['configured'] ?? false) ? 'badge-emerald' : 'badge-slate'); ?>">
                    <?php echo e(($slackConfig['enabled'] ?? false) && ($slackConfig['configured'] ?? false) ? 'Active' : 'Inactive'); ?>

                </span>
            </div>

            <form method="POST" action="<?php echo e(route('integrations.slack.update')); ?>" class="space-y-3">
                <?php echo csrf_field(); ?>
                <label class="inline-flex items-center gap-2 text-xs font-bold cursor-pointer">
                    <input type="checkbox" name="slack_enabled" value="1" <?php echo e(($slackConfig['enabled'] ?? false) ? 'checked' : ''); ?> class="rounded text-[#365CF5]">
                    Enable Slack Team Notifications
                </label>

                <div>
                    <label class="crm-label">Incoming Webhook URL <?php echo e(($slackConfig['has_webhook'] ?? false) ? '(Saved — leave blank to keep)' : ''); ?></label>
                    <input type="url" name="slack_webhook_url" placeholder="https://hooks.slack.com/services/..." class="crm-input text-xs">
                </div>

                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="crm-label">Or Bot Token (xoxb-...)</label>
                        <input type="password" name="slack_bot_token" placeholder="<?php echo e(($slackConfig['has_bot_token'] ?? false) ? '•••••••• (Saved)' : 'xoxb-...'); ?>" class="crm-input text-xs">
                    </div>
                    <div>
                        <label class="crm-label">Channel ID / Name</label>
                        <input type="text" name="slack_channel_name" value="<?php echo e($slackConfig['channel_name'] ?? '#sales-day-shift'); ?>" class="crm-input text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2 pt-1 text-xs">
                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="slack_event_meeting_scheduled" value="1" <?php echo e(($slackConfig['event_meeting_scheduled'] ?? true) ? 'checked' : ''); ?>> Meeting Scheduled</label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="slack_event_meeting_reminder" value="1" <?php echo e(($slackConfig['event_meeting_reminder'] ?? true) ? 'checked' : ''); ?>> Meeting Reminders</label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="slack_event_deal_updates" value="1" <?php echo e(($slackConfig['event_deal_updates'] ?? true) ? 'checked' : ''); ?>> Deal Submitted / Won</label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="slack_event_ad_leads" value="1" <?php echo e(($slackConfig['event_ad_leads'] ?? true) ? 'checked' : ''); ?>> Paid Ad Leads</label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer col-span-2"><input type="checkbox" name="slack_event_daily_reports" value="1" <?php echo e(($slackConfig['event_daily_reports'] ?? true) ? 'checked' : ''); ?>> Daily 6:30 PM EOD Reports Submitted</label>
                </div>

                <div class="flex flex-wrap items-center gap-2 pt-2">
                    <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Save Slack Settings</button>
                    <button type="submit" formaction="<?php echo e(route('integrations.slack.test')); ?>" class="btn-secondary text-xs py-2 px-3 cursor-pointer">Send Test Alert</button>
                </div>
            </form>
        </div>

        <!-- Zoom S2S OAuth -->
        <div class="crm-card p-5 space-y-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-10 h-10 rounded-xl bg-sky-500/15 text-sky-600 flex items-center justify-center">
                        <i data-lucide="video" class="w-5 h-5"></i>
                    </span>
                    <div>
                        <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Zoom Online Meetings</h2>
                        <p class="text-xs" style="color: var(--text-muted);">Server-to-Server OAuth auto-provisions Zoom links</p>
                    </div>
                </div>
                <span class="crm-badge <?php echo e(($zoomSummary['connected'] ?? false) ? 'badge-emerald' : 'badge-slate'); ?>">
                    <?php echo e(($zoomSummary['connected'] ?? false) ? 'Connected' : 'Not Connected'); ?>

                </span>
            </div>

            <form method="POST" action="<?php echo e(route('integrations.settings.update')); ?>" class="space-y-3">
                <?php echo csrf_field(); ?>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div>
                        <label class="crm-label">Zoom Account ID</label>
                        <input type="text" name="zoom_account_id" value="<?php echo e($settings['zoom_account_id'] ?? ''); ?>" class="crm-input text-xs">
                    </div>
                    <div>
                        <label class="crm-label">Zoom Client ID</label>
                        <input type="text" name="zoom_client_id" value="<?php echo e($settings['zoom_client_id'] ?? ''); ?>" class="crm-input text-xs">
                    </div>
                </div>
                <div>
                    <label class="crm-label">Zoom Client Secret (Leave blank to keep)</label>
                    <input type="password" name="zoom_client_secret" placeholder="••••••••" class="crm-input text-xs">
                </div>
                <div class="flex flex-wrap gap-3 text-xs">
                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="zoom_waiting_room" value="1" <?php echo e(($settings['zoom_waiting_room'] ?? '1') === '1' ? 'checked' : ''); ?>> Waiting Room</label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="zoom_mute_upon_entry" value="1" <?php echo e(($settings['zoom_mute_upon_entry'] ?? '1') === '1' ? 'checked' : ''); ?>> Mute Upon Entry</label>
                </div>
                <div class="flex flex-wrap gap-2 pt-2">
                    <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Save Zoom Config</button>
                    <button type="submit" formaction="<?php echo e(route('integrations.zoom.test')); ?>" class="btn-secondary text-xs py-2 px-3 cursor-pointer">Test Zoom</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Row 3: Google Maps Places Autocomplete API Key -->
    <div class="crm-card p-5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <div>
                <h2 class="font-display font-bold text-base flex items-center gap-2" style="color: var(--text-primary);">
                    <i data-lucide="map-pin" class="w-4 h-4 text-amber-500"></i> Google Maps Places Autocomplete (Physical Meetings)
                </h2>
                <p class="text-xs" style="color: var(--text-muted);">Optional API key to enable live Places dropdown when booking Physical Meetings (smart Maps URLs work automatically even without a key).</p>
            </div>
        </div>
        <form method="POST" action="<?php echo e(route('integrations.maps.update')); ?>" class="flex flex-wrap items-center gap-3">
            <?php echo csrf_field(); ?>
            <input type="text" name="google_maps_api_key" value="<?php echo e($googleMapsApiKey); ?>" placeholder="AIzaSy..." class="crm-input text-xs flex-1 min-w-[260px]">
            <button type="submit" class="btn-primary text-xs py-2 px-5 cursor-pointer">Save Maps API Key</button>
        </form>
    </div>

    <!-- Row 4: Paid Ads Lead Ingestion Sources (Meta FB/IG, Google Ads, Generic Webhook) -->
    <div class="crm-card p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Paid Ads Lead Ingestion Webhooks</h2>
                <p class="text-xs" style="color: var(--text-muted);">Leads from Facebook, Instagram, Google Ads &amp; Website flow straight into the Sales Head Distribution Pool (or auto-split equally).</p>
            </div>
            <a href="<?php echo e(route('leads.distribution')); ?>" class="btn-secondary text-xs py-1.5 px-3">Open Distribution Pool</a>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <?php $__currentLoopData = $adSources; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $src): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php
                    $hookUrl = match($src->provider) {
                        'meta_ads' => url('/webhooks/leads/meta'),
                        'google_ads' => url('/webhooks/leads/google'),
                        default => url('/webhooks/leads/generic'),
                    };
                ?>
                <form method="POST" action="<?php echo e(route('integrations.ad_sources.update', $src->id)); ?>" class="p-4 rounded-xl border crm-border space-y-3">
                    <?php echo csrf_field(); ?>
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-sm" style="color: var(--text-primary);"><?php echo e($src->display_name); ?></span>
                        <label class="inline-flex items-center gap-1.5 text-xs font-semibold cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" <?php echo e($src->is_active ? 'checked' : ''); ?>> Active
                        </label>
                    </div>
                    <code class="block text-[10px] p-2 rounded-lg bg-slate-100 dark:bg-slate-900 break-all"><?php echo e($hookUrl); ?></code>
                    <div>
                        <label class="crm-label">Distribution Mode</label>
                        <select name="auto_distribute_mode" class="crm-select text-xs">
                            <option value="manual" <?php echo e($src->auto_distribute_mode === 'manual' ? 'selected' : ''); ?>>Sales Head Pool (Manual / Equal Split)</option>
                            <option value="equal_round_robin" <?php echo e($src->auto_distribute_mode === 'equal_round_robin' ? 'selected' : ''); ?>>Auto Round-Robin Split Immediately</option>
                        </select>
                    </div>
                    <div>
                        <label class="crm-label"><?php echo e($src->provider === 'meta_ads' ? 'Verify Token' : 'Webhook Secret / Key'); ?></label>
                        <input type="text" name="<?php echo e($src->provider === 'meta_ads' ? 'verify_token' : 'webhook_secret'); ?>"
                               value="<?php echo e($src->provider === 'meta_ads' ? $src->verify_token : ''); ?>"
                               placeholder="Leave blank to keep existing" class="crm-input text-xs">
                    </div>
                    <button type="submit" class="btn-secondary w-full text-xs py-1.5 cursor-pointer">Save Source Config</button>
                </form>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/integrations/index.blade.php ENDPATH**/ ?>