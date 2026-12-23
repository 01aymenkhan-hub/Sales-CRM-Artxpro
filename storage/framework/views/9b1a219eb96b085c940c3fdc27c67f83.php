<?php $__env->startSection('title', 'Sales Head Command Center'); ?>
<?php $__env->startSection('header_title', 'Sales Head Command Center'); ?>
<?php $__env->startSection('header_subtitle', 'Day-Shift Revenue Split, Paid Ads Distribution Pool, Meetings & Team Oversight (PKT)'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6">
    <!-- Filter & Quick Actions Bar -->
    <div class="crm-card p-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="<?php echo e(route('dashboard')); ?>" class="flex flex-wrap items-center gap-2.5">
            <select name="range" onchange="this.form.submit()" class="crm-select text-xs py-2 w-auto min-w-[140px]">
                <option value="today" <?php echo e($range === 'today' ? 'selected' : ''); ?>>Today (PKT)</option>
                <option value="7d" <?php echo e($range === '7d' ? 'selected' : ''); ?>>Last 7 Days</option>
                <option value="30d" <?php echo e($range === '30d' ? 'selected' : ''); ?>>Last 30 Days</option>
                <option value="month" <?php echo e($range === 'month' ? 'selected' : ''); ?>>This Month</option>
                <option value="90d" <?php echo e($range === '90d' ? 'selected' : ''); ?>>Last 90 Days</option>
                <option value="all" <?php echo e($range === 'all' ? 'selected' : ''); ?>>All Time</option>
            </select>

            <select name="user_id" onchange="this.form.submit()" class="crm-select text-xs py-2 w-auto min-w-[180px]">
                <option value="">All Sales Persons (<?php echo e($totalSalesPersons); ?>)</option>
                <?php $__currentLoopData = $teamMembers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $member): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($member->id); ?>" <?php echo e((int) $personFilter === (int) $member->id ? 'selected' : ''); ?>>
                        <?php echo e($member->name); ?>

                    </option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        </form>

        <div class="flex flex-wrap items-center gap-2">
            <a href="<?php echo e(route('leads.distribution')); ?>" class="btn-primary text-xs py-2 px-3">
                <i data-lucide="split" class="w-3.5 h-3.5"></i>
                Lead Pool (<?php echo e($unassignedPoolCount); ?>)
            </a>
            <a href="<?php echo e(route('daily_reports.index')); ?>" class="btn-secondary text-xs py-2 px-3">
                <i data-lucide="clipboard-list" class="w-3.5 h-3.5"></i>
                EOD Reports (<?php echo e($todaySubmittedReports); ?> Submitted)
            </a>
            <a href="<?php echo e(route('whatsapp.index')); ?>" class="btn-secondary text-xs py-2 px-3">
                <i data-lucide="message-circle" class="w-3.5 h-3.5 text-emerald-500"></i>
                Team WhatsApp
            </a>
        </div>
    </div>

    <!-- Primary KPI Row (Revenue Split + Pool + Meetings) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="crm-card p-5 border-l-4 border-l-emerald-500">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Total Won Revenue</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                    <i data-lucide="banknote" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);">
                <?php echo e($currency); ?> <?php echo e(number_format($totalWonRevenue, 0)); ?>

            </div>
            <div class="mt-2.5 flex flex-wrap items-center gap-2 text-[11px] font-semibold">
                <span class="px-2 py-0.5 rounded-md bg-blue-500/10 text-[#365CF5]">
                    New: <?php echo e($currency); ?> <?php echo e(number_format($newClientRevenue, 0)); ?>

                </span>
                <span class="px-2 py-0.5 rounded-md bg-teal-500/10 text-teal-600 dark:text-teal-400">
                    Existing: <?php echo e($currency); ?> <?php echo e(number_format($existingClientRevenue, 0)); ?>

                </span>
            </div>
        </div>

        <a href="<?php echo e(route('leads.distribution')); ?>" class="crm-card crm-card-hover p-5 border-l-4 border-l-sky-500 block">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Unassigned Ad Pool</span>
                <span class="w-9 h-9 rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-400 flex items-center justify-center">
                    <i data-lucide="split" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);">
                <?php echo e(number_format($unassignedPoolCount)); ?>

            </div>
            <div class="mt-2 text-xs" style="color: var(--text-muted);">
                Total Leads: <strong style="color: var(--text-primary);"><?php echo e(number_format($totalLeads)); ?></strong> · Active: <?php echo e(number_format($activeLeads)); ?>

            </div>
        </a>

        <a href="<?php echo e(route('meetings.index')); ?>" class="crm-card crm-card-hover p-5 border-l-4 border-l-[#365CF5] block">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Upcoming Meetings</span>
                <span class="w-9 h-9 rounded-xl bg-[#365CF5]/15 text-[#365CF5] flex items-center justify-center">
                    <i data-lucide="calendar-check" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);">
                <?php echo e(number_format($upcomingMeetings)); ?>

            </div>
            <div class="mt-2 flex items-center gap-2 text-[11px] font-semibold">
                <span class="px-2 py-0.5 rounded-md bg-blue-500/10 text-[#365CF5]">Online: <?php echo e($onlineMeetingsUpcoming); ?></span>
                <span class="px-2 py-0.5 rounded-md bg-amber-500/10 text-amber-600 dark:text-amber-400">Physical: <?php echo e($physicalMeetingsUpcoming); ?></span>
                <span style="color: var(--text-muted);">Today: <?php echo e($meetingsToday); ?></span>
            </div>
        </a>

        <a href="<?php echo e(route('projects.index')); ?>" class="crm-card crm-card-hover p-5 border-l-4 border-l-amber-500 block">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Deals &amp; Active Projects</span>
                <span class="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                    <i data-lucide="briefcase" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2" style="color: var(--text-primary);">
                <?php echo e(number_format($activeProjectsCount)); ?> <span class="text-sm font-semibold" style="color: var(--text-muted);">Active Projects</span>
            </div>
            <div class="mt-2 text-xs" style="color: var(--text-muted);">
                Awaiting Receipt: <strong class="text-amber-600 dark:text-amber-400"><?php echo e($awaitingReceiptDeals); ?></strong> · Won: <strong class="text-emerald-600 dark:text-emerald-400"><?php echo e($wonDealsCount); ?></strong>
            </div>
        </a>
    </div>

    <!-- Secondary Operations Strip -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <div class="crm-card p-3.5">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Sales Team</div>
            <div class="font-display font-bold text-lg mt-0.5" style="color: var(--text-primary);"><?php echo e($totalSalesPersons); ?> <span class="text-xs font-normal" style="color: var(--text-muted);">Reps</span></div>
        </div>
        <div class="crm-card p-3.5">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Today EOD Reports</div>
            <div class="font-display font-bold text-lg mt-0.5 text-emerald-600 dark:text-emerald-400"><?php echo e($todaySubmittedReports); ?> <span class="text-xs font-normal text-amber-600">/ <?php echo e($todayDraftReports); ?> draft</span></div>
        </div>
        <div class="crm-card p-3.5">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Already Clients</div>
            <div class="font-display font-bold text-lg mt-0.5" style="color: var(--text-primary);"><?php echo e($alreadyClientsCount); ?></div>
        </div>
        <div class="crm-card p-3.5">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Follow-ups Due</div>
            <div class="font-display font-bold text-lg mt-0.5 text-amber-600 dark:text-amber-400"><?php echo e($followUpsDue); ?></div>
        </div>
        <div class="crm-card p-3.5">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Targets Achieved</div>
            <div class="font-display font-bold text-lg mt-0.5 text-[#365CF5]"><?php echo e($targetsAchievedCount); ?> / <?php echo e($activeTargets->count()); ?></div>
        </div>
        <div class="crm-card p-3.5">
            <div class="text-[11px] font-semibold" style="color: var(--text-muted);">Active DNC</div>
            <div class="font-display font-bold text-lg mt-0.5 text-rose-600 dark:text-rose-400"><?php echo e($dncRecordsCount); ?></div>
        </div>
    </div>

    <!-- Charts Row: New vs Existing Revenue Trend + Lead Source Breakdown -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-8">
            <div class="flex items-center justify-between gap-2 mb-4">
                <div>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">6-Month Revenue Split: New Client vs Existing Client Upsell</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Payment-receipt-verified deals categorized for incentive calculation</p>
                </div>
                <span class="crm-badge badge-emerald"><?php echo e($currency); ?></span>
            </div>
            <div id="admin-revenue-split-chart" class="h-[290px]"></div>
        </div>

        <div class="crm-card p-5 lg:col-span-4">
            <div class="mb-4">
                <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Leads by Source</h2>
                <p class="text-xs" style="color: var(--text-muted);">Facebook, Instagram, Google Ads, Website &amp; Imports</p>
            </div>
            <?php if(count($charts['lead_sources']['labels'] ?? []) > 0): ?>
                <div id="admin-lead-source-chart" class="h-[290px]"></div>
            <?php else: ?>
                <div class="h-[260px] flex flex-col items-center justify-center text-center" style="color: var(--text-muted);">
                    <i data-lucide="pie-chart" class="w-10 h-10 mb-2 opacity-40"></i>
                    <p class="text-sm font-medium">No leads recorded in this date range yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Unified Sales Team Performance Table -->
    <div class="crm-card overflow-hidden">
        <div class="p-5 border-b crm-border flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Sales Team Performance Breakdown</h2>
                <p class="text-xs" style="color: var(--text-muted);">Unified end-to-end performance (Leads, Calls, Meetings, New vs Existing Revenue)</p>
            </div>
            <a href="<?php echo e(route('reports.index')); ?>" class="btn-secondary text-xs py-1.5 px-3">Full Analytics Report</a>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Sales Person</th>
                        <th class="text-right">Leads</th>
                        <th class="text-right">Meetings Booked</th>
                        <th class="text-right">Meetings Held</th>
                        <th class="text-right">Deals Won</th>
                        <th class="text-right">New Client Rev</th>
                        <th class="text-right">Existing Client Rev</th>
                        <th class="text-right">Total Revenue</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $salesTeamRows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php $m = $row['metrics']; ?>
                        <tr>
                            <td>
                                <div class="flex items-center gap-2.5">
                                    <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $row['user'],'size' => 'sm']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($row['user']),'size' => 'sm']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b)): ?>
<?php $attributes = $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b; ?>
<?php unset($__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b)): ?>
<?php $component = $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b; ?>
<?php unset($__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b); ?>
<?php endif; ?>
                                    <div>
                                        <div class="font-semibold text-sm" style="color: var(--text-primary);"><?php echo e($row['user']->name); ?></div>
                                        <div class="text-[11px]" style="color: var(--text-muted);"><?php echo e($row['user']->email); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-right font-semibold"><?php echo e($m['leads_assigned'] ?? $m['leads_added'] ?? 0); ?></td>
                            <td class="text-right font-semibold"><?php echo e($m['meetings_booked'] ?? 0); ?></td>
                            <td class="text-right font-semibold"><?php echo e($m['meetings_attended'] ?? 0); ?></td>
                            <td class="text-right">
                                <span class="crm-badge badge-emerald"><?php echo e($m['deals_won'] ?? 0); ?></span>
                            </td>
                            <td class="text-right text-xs font-semibold text-[#365CF5]">
                                <?php echo e($currency); ?> <?php echo e(number_format($m['new_client_revenue'] ?? 0, 0)); ?>

                            </td>
                            <td class="text-right text-xs font-semibold text-teal-600 dark:text-teal-400">
                                <?php echo e($currency); ?> <?php echo e(number_format($m['existing_client_revenue'] ?? 0, 0)); ?>

                            </td>
                            <td class="text-right font-bold" style="color: var(--text-primary);">
                                <?php echo e($currency); ?> <?php echo e(number_format($m['approved_revenue'] ?? 0, 0)); ?>

                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="8" class="text-center py-8 text-sm" style="color: var(--text-muted);">No Sales Persons active yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Bottom 3-Column Operational Feed -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Deals Awaiting Payment Receipt -->
        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Deals Awaiting Payment Receipt</h3>
                <a href="<?php echo e(route('deals.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">View all</a>
            </div>
            <div class="space-y-3">
                <?php $__empty_1 = true; $__currentLoopData = $pendingReceiptList; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $deal): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <a href="<?php echo e(route('deals.show', $deal->id)); ?>" class="block p-3 rounded-xl border crm-border hover:border-[#365CF5]/50 transition-colors">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate" style="color: var(--text-primary);"><?php echo e($deal->lead?->business_name ?? 'Deal #' . $deal->id); ?></span>
                            <span class="crm-badge badge-amber text-[10px]">Receipt Pending</span>
                        </div>
                        <div class="mt-1 flex items-center justify-between text-xs" style="color: var(--text-muted);">
                            <span><?php echo e($deal->salesPerson?->name ?? $deal->closer?->name); ?> · <?php echo e($deal->service?->name ?? 'Service'); ?></span>
                            <strong class="text-emerald-600 dark:text-emerald-400"><?php echo e($deal->currency); ?> <?php echo e(number_format($deal->deal_amount, 0)); ?></strong>
                        </div>
                    </a>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <p class="text-xs py-6 text-center" style="color: var(--text-muted);">No deals awaiting payment receipt.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Meetings (Online & Physical) -->
        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Recent Online &amp; Physical Meetings</h3>
                <a href="<?php echo e(route('meetings.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">View all</a>
            </div>
            <div class="space-y-3">
                <?php $__empty_1 = true; $__currentLoopData = $recentMeetings; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $meeting): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <a href="<?php echo e(route('meetings.show', $meeting->id)); ?>" class="block p-3 rounded-xl border crm-border hover:border-[#365CF5]/50 transition-colors">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate" style="color: var(--text-primary);"><?php echo e($meeting->lead?->business_name ?? 'Meeting'); ?></span>
                            <span class="crm-badge <?php echo e($meeting->meeting_mode === 'physical' ? 'badge-amber' : 'badge-blue'); ?> text-[10px]">
                                <?php echo e($meeting->meeting_mode === 'physical' ? 'Physical' : 'Online'); ?>

                            </span>
                        </div>
                        <div class="mt-1 text-xs" style="color: var(--text-muted);">
                            <?php echo e($meeting->scheduled_start_utc?->copy()->timezone('Asia/Karachi')->format('M d, h:i A')); ?> PKT · <?php echo e($meeting->salesPerson?->name ?? $meeting->closer?->name); ?>

                        </div>
                    </a>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <p class="text-xs py-6 text-center" style="color: var(--text-muted);">No meetings booked yet.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Daily EOD Reports -->
        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Latest Daily EOD Reports</h3>
                <a href="<?php echo e(route('daily_reports.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">View all</a>
            </div>
            <div class="space-y-3">
                <?php $__empty_1 = true; $__currentLoopData = $recentDailyReports; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $report): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <a href="<?php echo e(route('daily_reports.show', $report->id)); ?>" class="block p-3 rounded-xl border crm-border hover:border-[#365CF5]/50 transition-colors">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-sm truncate" style="color: var(--text-primary);"><?php echo e($report->user?->name); ?></span>
                            <span class="crm-badge <?php echo e($report->isSubmitted() ? 'badge-emerald' : 'badge-amber'); ?> text-[10px]">
                                <?php echo e(ucfirst($report->status)); ?>

                            </span>
                        </div>
                        <div class="mt-1 flex items-center justify-between text-xs" style="color: var(--text-muted);">
                            <span><?php echo e($report->report_date->format('D, M d, Y')); ?></span>
                            <span>Calls: <?php echo e($report->metrics['calls'] ?? 0); ?> · WA: <?php echo e($report->metrics['whatsapp_followups'] ?? 0); ?></span>
                        </div>
                    </a>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <p class="text-xs py-6 text-center" style="color: var(--text-muted);">No daily EOD reports generated yet.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const revTrend = <?php echo json_encode($charts['revenue_trend'], 15, 512) ?>;
    const leadSources = <?php echo json_encode($charts['lead_sources'], 15, 512) ?>;
    const currency = <?php echo json_encode($currency, 15, 512) ?>;

    window.renderCrmChart('#admin-revenue-split-chart', (theme) => ({
        chart: { type: 'bar', height: 290, stacked: true },
        series: [
            { name: 'New Client Revenue', data: revTrend.new_client_revenue || [] },
            { name: 'Existing Client Upsell', data: revTrend.existing_client_revenue || [] },
        ],
        colors: ['#365CF5', '#13B8A6'],
        plotOptions: { bar: { borderRadius: 6, columnWidth: '46%' } },
        dataLabels: { enabled: false },
        xaxis: {
            categories: revTrend.labels || [],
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

    if ((leadSources.labels || []).length > 0) {
        window.renderCrmChart('#admin-lead-source-chart', (theme) => ({
            chart: { type: 'donut', height: 290 },
            series: leadSources.counts || [],
            labels: leadSources.labels || [],
            colors: theme.palette,
            legend: { position: 'bottom', labels: { colors: theme.textColor } },
            dataLabels: { enabled: true, dropShadow: { enabled: false } },
            stroke: { width: 0 },
            tooltip: { theme: theme.mode },
        }));
    }
});
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/dashboards/admin.blade.php ENDPATH**/ ?>