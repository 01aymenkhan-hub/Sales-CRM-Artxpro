<?php $__env->startSection('title', 'My Sales Workspace'); ?>
<?php $__env->startSection('header_title', 'My Day-Shift Sales Workspace'); ?>
<?php $__env->startSection('header_subtitle', 'Leads, WhatsApp Chats, Meetings, Payment-Verified Deals & Active Client Projects'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6">
    <!-- Top Quick Action Bar -->
    <div class="crm-card p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <a href="<?php echo e(route('whatsapp.index')); ?>" class="btn-primary text-xs py-2 px-3.5">
                <i data-lucide="message-circle" class="w-4 h-4"></i>
                WhatsApp Inbox
                <?php if($unreadWhatsAppCount > 0): ?>
                    <span class="px-1.5 py-0.5 rounded-full bg-white/20 text-[10px] font-bold"><?php echo e($unreadWhatsAppCount); ?></span>
                <?php endif; ?>
            </a>
            <a href="<?php echo e(route('calling_board.index')); ?>" class="btn-secondary text-xs py-2 px-3">
                <i data-lucide="phone-call" class="w-3.5 h-3.5 text-emerald-500"></i> Calling Board
            </a>
            <a href="<?php echo e(route('meetings.create')); ?>" class="btn-secondary text-xs py-2 px-3">
                <i data-lucide="calendar-plus" class="w-3.5 h-3.5 text-[#365CF5]"></i> Book Meeting
            </a>
            <a href="<?php echo e(route('deals.create')); ?>" class="btn-secondary text-xs py-2 px-3">
                <i data-lucide="badge-dollar-sign" class="w-3.5 h-3.5 text-emerald-600"></i> Submit Deal
            </a>
        </div>

        <div class="flex items-center gap-2">
            <?php if($todayDailyReport): ?>
                <a href="<?php echo e(route('daily_reports.show', $todayDailyReport->id)); ?>"
                   class="text-xs font-bold px-3.5 py-2 rounded-xl inline-flex items-center gap-1.5 <?php echo e($todayDailyReport->isSubmitted() ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-amber-500/15 text-amber-800 dark:text-amber-200 border border-amber-400/50'); ?>">
                    <i data-lucide="clipboard-check" class="w-3.5 h-3.5"></i>
                    Today's EOD Report: <?php echo e(ucfirst($todayDailyReport->status)); ?>

                </a>
            <?php else: ?>
                <form method="POST" action="<?php echo e(route('daily_reports.generate')); ?>">
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="btn-secondary text-xs py-2 px-3.5 cursor-pointer">
                        <i data-lucide="sparkles" class="w-3.5 h-3.5 text-amber-500"></i>
                        Generate Today's EOD Report
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Primary KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="crm-card p-5 border-l-4 border-l-emerald-500">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">My Won Revenue</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                    <i data-lucide="banknote" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);">
                <?php echo e($currency); ?> <?php echo e(number_format($totalWonRevenue, 0)); ?>

            </div>
            <div class="mt-2.5 flex flex-wrap gap-1.5 text-[11px] font-semibold">
                <span class="px-2 py-0.5 rounded-md bg-blue-500/10 text-[#365CF5]">New: <?php echo e(number_format($newClientRevenue, 0)); ?></span>
                <span class="px-2 py-0.5 rounded-md bg-teal-500/10 text-teal-600 dark:text-teal-400">Existing: <?php echo e(number_format($existingClientRevenue, 0)); ?></span>
            </div>
        </div>

        <a href="<?php echo e(route('leads.index')); ?>" class="crm-card crm-card-hover p-5 border-l-4 border-l-[#365CF5] block">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">My Assigned Leads</span>
                <span class="w-9 h-9 rounded-xl bg-[#365CF5]/15 text-[#365CF5] flex items-center justify-center">
                    <i data-lucide="users" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);"><?php echo e(number_format($totalLeads)); ?></div>
            <div class="mt-2 text-xs" style="color: var(--text-muted);">
                New: <strong style="color: var(--text-primary);"><?php echo e($newLeads); ?></strong> · Active: <?php echo e($activeLeads); ?> · Follow-ups Due: <?php echo e($followUpsDue); ?>

            </div>
        </a>

        <a href="<?php echo e(route('meetings.index')); ?>" class="crm-card crm-card-hover p-5 border-l-4 border-l-sky-500 block">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Meetings</span>
                <span class="w-9 h-9 rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-400 flex items-center justify-center">
                    <i data-lucide="video" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);"><?php echo e($upcomingMeetings); ?> <span class="text-sm font-semibold" style="color: var(--text-muted);">Upcoming</span></div>
            <div class="mt-2 text-xs" style="color: var(--text-muted);">
                Today: <strong style="color: var(--text-primary);"><?php echo e($todaysMeetings); ?></strong> · Total Booked: <?php echo e($meetingsBooked); ?>

            </div>
        </a>

        <a href="<?php echo e(route('projects.index')); ?>" class="crm-card crm-card-hover p-5 border-l-4 border-l-amber-500 block">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Clients &amp; Projects</span>
                <span class="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                    <i data-lucide="briefcase" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);"><?php echo e($activeProjectsCount); ?> <span class="text-sm font-semibold" style="color: var(--text-muted);">Active</span></div>
            <div class="mt-2 text-xs" style="color: var(--text-muted);">
                My Clients: <strong><?php echo e($myClientsCount); ?></strong> · Awaiting Receipt: <strong class="text-amber-600"><?php echo e($dealsAwaitingReceipt); ?></strong>
            </div>
        </a>
    </div>

    <!-- Chart + Active Targets & Leaderboard Standing -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-8">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">My 6-Month Revenue Split (New vs Existing Clients)</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Track your new acquisitions &amp; repeat client upsells</p>
                </div>
                <span class="crm-badge badge-emerald"><?php echo e($dealsWon); ?> Deals Won</span>
            </div>
            <div id="sp-revenue-chart" class="h-[270px]"></div>
        </div>

        <div class="crm-card p-5 lg:col-span-4 flex flex-col justify-between gap-4">
            <div>
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Active Targets</h3>
                    <a href="<?php echo e(route('targets.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">All Targets</a>
                </div>
                <div class="space-y-3">
                    <?php $__empty_1 = true; $__currentLoopData = $activeTargets->take(3); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $target): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php $p = $target->progress; ?>
                        <div>
                            <div class="flex items-center justify-between text-xs mb-1">
                                <span class="font-semibold truncate" style="color: var(--text-primary);"><?php echo e($target->metric_label); ?></span>
                                <span class="font-bold text-[#365CF5]"><?php echo e($p['percentage'] ?? 0); ?>%</span>
                            </div>
                            <div class="h-2 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                                <div class="h-full rounded-full bg-gradient-to-r from-[#365CF5] to-emerald-500" style="width: <?php echo e(min(100, (int) ($p['percentage'] ?? 0))); ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <p class="text-xs py-4 text-center" style="color: var(--text-muted);">No active targets assigned this period.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="pt-4 border-t crm-border flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">Monthly Rank</div>
                    <div class="font-display font-extrabold text-xl" style="color: var(--text-primary);">
                        <?php $myRank = $standing['role_rank'] ?? $standing['overall_rank'] ?? null; ?>
                        <?php echo e($myRank ? '#' . $myRank : 'Unranked'); ?>

                    </div>
                </div>
                <div class="text-right">
                    <div class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">Milestones</div>
                    <a href="<?php echo e(route('achievements.index')); ?>" class="font-display font-bold text-sm text-[#365CF5] hover:underline">
                        <?php echo e($achievements['unlocked_count'] ?? 0); ?> / <?php echo e($achievements['total_count'] ?? 0); ?> Unlocked
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Schedule, Active Client Projects & Pending Follow-ups -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Upcoming Meetings</h3>
                <a href="<?php echo e(route('meetings.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">View all</a>
            </div>
            <div class="space-y-2.5">
                <?php $__empty_1 = true; $__currentLoopData = $schedule; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $m): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <a href="<?php echo e(route('meetings.show', $m->id)); ?>" class="block p-3 rounded-xl border crm-border hover:border-[#365CF5]/50 transition-colors">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate" style="color: var(--text-primary);"><?php echo e($m->lead?->business_name); ?></span>
                            <span class="crm-badge <?php echo e($m->meeting_mode === 'physical' ? 'badge-amber' : 'badge-blue'); ?> text-[10px]">
                                <?php echo e($m->meeting_mode === 'physical' ? 'Physical' : 'Online'); ?>

                            </span>
                        </div>
                        <div class="text-xs mt-1" style="color: var(--text-muted);">
                            <?php echo e($m->scheduled_start_utc?->copy()->timezone('Asia/Karachi')->format('D, M d · h:i A')); ?> PKT
                        </div>
                        <?php if($m->meeting_mode === 'physical' && $m->location_address): ?>
                            <div class="text-[11px] mt-1 truncate text-amber-600 dark:text-amber-400">
                                <?php echo e($m->location_address); ?>

                            </div>
                        <?php endif; ?>
                    </a>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <p class="text-xs py-6 text-center" style="color: var(--text-muted);">No upcoming meetings scheduled.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">My Active Client Projects</h3>
                <a href="<?php echo e(route('projects.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">Workspace</a>
            </div>
            <div class="space-y-3">
                <?php $__empty_1 = true; $__currentLoopData = $myActiveProjects; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $proj): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <a href="<?php echo e(route('projects.show', $proj->id)); ?>" class="block p-3 rounded-xl border crm-border hover:border-[#365CF5]/50 transition-colors">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate" style="color: var(--text-primary);"><?php echo e($proj->project_title); ?></span>
                            <span class="text-xs font-bold text-[#365CF5]"><?php echo e($proj->progress_percent); ?>%</span>
                        </div>
                        <div class="text-xs mt-0.5" style="color: var(--text-muted);">
                            <?php echo e($proj->alreadyClient?->business_name); ?> · <?php echo e($proj->assigned_team_member ?: 'Assign Developer/Team'); ?>

                        </div>
                        <div class="h-1.5 rounded-full bg-slate-200 dark:bg-slate-800 mt-2 overflow-hidden">
                            <div class="h-full bg-[#365CF5] rounded-full" style="width: <?php echo e($proj->progress_percent); ?>%"></div>
                        </div>
                    </a>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <p class="text-xs py-6 text-center" style="color: var(--text-muted);">Won deals automatically appear here for delivery tracking.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Recent Leads &amp; Follow-ups</h3>
                <a href="<?php echo e(route('leads.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">All Leads</a>
            </div>
            <div class="space-y-2.5">
                <?php $__empty_1 = true; $__currentLoopData = $myLeads; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $lead): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <div class="p-3 rounded-xl border crm-border flex items-center justify-between gap-2">
                        <a href="<?php echo e(route('leads.show', $lead->id)); ?>" class="min-w-0 flex-1">
                            <div class="font-semibold text-sm truncate" style="color: var(--text-primary);"><?php echo e($lead->business_name); ?></div>
                            <div class="text-xs truncate" style="color: var(--text-muted);"><?php echo e($lead->client_name); ?> · <?php echo e($lead->phone); ?></div>
                        </a>
                        <a href="<?php echo e(route('whatsapp.open_lead', $lead->id)); ?>"
                           class="p-2 rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 hover:bg-emerald-500/20 flex-shrink-0"
                           title="Chat on WhatsApp">
                            <i data-lucide="message-circle" class="w-4 h-4"></i>
                        </a>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <p class="text-xs py-6 text-center" style="color: var(--text-muted);">No leads assigned yet.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const trend = <?php echo json_encode($charts['monthly_trend'], 15, 512) ?>;
    const currency = <?php echo json_encode($currency, 15, 512) ?>;

    window.renderCrmChart('#sp-revenue-chart', (theme) => ({
        chart: { type: 'bar', height: 270, stacked: true },
        series: [
            { name: 'New Client Revenue', data: trend.new_client_revenue || [] },
            { name: 'Existing Client Upsell', data: trend.existing_client_revenue || [] },
        ],
        colors: ['#365CF5', '#13B8A6'],
        plotOptions: { bar: { borderRadius: 6, columnWidth: '48%' } },
        dataLabels: { enabled: false },
        xaxis: {
            categories: trend.labels || [],
            labels: { style: { colors: theme.textColor, fontSize: '11px' } },
        },
        yaxis: {
            labels: {
                style: { colors: theme.textColor, fontSize: '11px' },
                formatter: (v) => currency + ' ' + Math.round(v).toLocaleString(),
            },
        },
        grid: { borderColor: theme.gridColor, strokeDashArray: 4 },
        legend: { position: 'top', labels: { colors: theme.textColor } },
        tooltip: {
            theme: theme.mode,
            y: { formatter: (v) => currency + ' ' + Number(v).toLocaleString() },
        },
    }));
});
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/dashboards/sales_person.blade.php ENDPATH**/ ?>