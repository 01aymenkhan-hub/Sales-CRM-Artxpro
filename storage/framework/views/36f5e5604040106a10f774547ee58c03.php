<?php $__env->startSection('title', 'Reports & Exports'); ?>
<?php $__env->startSection('header_title', 'Performance Reports & Exports'); ?>
<?php $__env->startSection('header_subtitle', 'New vs Existing Client Revenue Split, Sales Team Analytics, CSV Exports & Printable PDF'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6 animate-fade-up">
    <!-- Date Filter & Export Toolbar -->
    <div class="crm-filter-panel p-5 flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <form method="GET" action="<?php echo e(route('reports.index')); ?>" class="flex flex-wrap items-center gap-2.5">
            <div class="flex items-center gap-2">
                <label class="text-xs font-semibold" style="color: var(--text-muted);">From</label>
                <input type="date" name="start_date" value="<?php echo e($startDate->toDateString()); ?>" class="crm-input !w-auto text-xs py-1.5">
            </div>
            <div class="flex items-center gap-2">
                <label class="text-xs font-semibold" style="color: var(--text-muted);">To</label>
                <input type="date" name="end_date" value="<?php echo e($endDate->toDateString()); ?>" class="crm-input !w-auto text-xs py-1.5">
            </div>
            <button type="submit" class="btn-primary text-xs py-2 cursor-pointer">Apply Range</button>
        </form>

        <div class="flex flex-wrap items-center gap-2">
            <a href="<?php echo e(route('daily_reports.index')); ?>" class="btn-secondary text-xs py-2">
                <i data-lucide="clipboard-list" class="w-4 h-4 text-amber-500"></i> Daily 6:30 PM EOD Reports
            </a>
            <a href="<?php echo e(route('reports.periodic')); ?>" class="btn-secondary text-xs py-2 border-[#365CF5]/40 text-[#365CF5]">
                <i data-lucide="calendar-range" class="w-4 h-4"></i> Periodic Reports
            </a>
            <a href="<?php echo e(route('reports.print', ['start_date' => $startDate->toDateString(), 'end_date' => $endDate->toDateString()])); ?>" target="_blank" class="btn-secondary text-xs py-2">
                <i data-lucide="printer" class="w-4 h-4 text-[#365CF5]"></i> Print / PDF
            </a>

            <form method="GET" action="<?php echo e(route('reports.export')); ?>" class="flex items-center gap-1.5">
                <input type="hidden" name="start_date" value="<?php echo e($startDate->toDateString()); ?>">
                <input type="hidden" name="end_date" value="<?php echo e($endDate->toDateString()); ?>">
                <select name="type" class="crm-select !w-auto text-xs py-2">
                    <option value="sales_team">Sales Team Performance CSV</option>
                    <option value="leads">Leads Report CSV</option>
                    <option value="meetings">Meetings (Online/Physical) CSV</option>
                    <option value="deals">Deals &amp; Revenue Split CSV</option>
                    <option value="leaderboard">Leaderboard CSV</option>
                    <option value="already_clients">Already Clients CSV</option>
                    <?php if(auth()->user()->isAdmin()): ?>
                        <option value="targets">Targets Achievement CSV</option>
                        <option value="dnc">Global DNC Registry CSV</option>
                    <?php endif; ?>
                </select>
                <button type="submit" class="btn-success text-xs py-2 cursor-pointer">
                    <i data-lucide="download" class="w-4 h-4"></i> Export CSV
                </button>
            </form>
        </div>
    </div>

    <!-- Overall Summary KPIs (With New vs Existing Client Revenue Split) -->
    <div class="grid grid-cols-2 lg:grid-cols-6 gap-4">
        <div class="crm-card p-4">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Leads in Period</span>
            <div class="font-display font-extrabold text-2xl mt-1"><?php echo e($overallStats['total_leads']); ?></div>
        </div>
        <div class="crm-card p-4">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Meetings</span>
            <div class="font-display font-extrabold text-2xl mt-1 text-[#365CF5]"><?php echo e($overallStats['total_meetings']); ?></div>
        </div>
        <div class="crm-card p-4">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Deals Won</span>
            <div class="font-display font-extrabold text-2xl mt-1 text-emerald-600 dark:text-emerald-400"><?php echo e($overallStats['total_deals_won']); ?></div>
        </div>
        <div class="crm-card p-4 border-l-4 border-l-[#365CF5]">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">New Client Rev</span>
            <div class="font-display font-extrabold text-xl mt-1 text-[#365CF5]"><?php echo e($currency); ?> <?php echo e(number_format($overallStats['new_client_revenue'], 0)); ?></div>
        </div>
        <div class="crm-card p-4 border-l-4 border-l-teal-500">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Existing Client Rev</span>
            <div class="font-display font-extrabold text-xl mt-1 text-teal-600 dark:text-teal-400"><?php echo e($currency); ?> <?php echo e(number_format($overallStats['existing_client_revenue'], 0)); ?></div>
        </div>
        <div class="crm-card p-4 border-l-4 border-l-emerald-500">
            <span class="text-xs font-semibold" style="color: var(--text-muted);">Total Revenue</span>
            <div class="font-display font-extrabold text-xl mt-1 text-emerald-600 dark:text-emerald-400"><?php echo e($currency); ?> <?php echo e(number_format($overallStats['total_revenue'], 0)); ?></div>
        </div>
    </div>

    <?php if(auth()->user()->isAdmin() && !empty($charts['sales_team_comparison']['labels'])): ?>
        <div class="crm-card p-5">
            <h3 class="font-display font-bold text-base mb-1">Sales Team Revenue Comparison (New Client vs Existing Client)</h3>
            <p class="text-xs mb-4" style="color: var(--text-muted);">Payment-receipt-verified revenue split per Sales Person</p>
            <div id="report-team-rev-chart" class="min-h-[270px]"></div>
        </div>
    <?php endif; ?>

    <!-- Unified Sales Team Performance Breakdown Table -->
    <div class="crm-card overflow-hidden">
        <div class="p-4 border-b crm-border flex items-center justify-between">
            <h3 class="font-display font-bold text-sm">Sales Team Performance Report</h3>
            <span class="text-xs" style="color: var(--text-muted);"><?php echo e($startDate->format('M d, Y')); ?> – <?php echo e($endDate->format('M d, Y')); ?></span>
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
                        <th class="text-right">Conv. %</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $salesTeamStats; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td class="font-semibold"><?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['user' => $row['user'],'size' => 'xs']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($row['user']),'size' => 'xs']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $attributes = $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $component = $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?></td>
                            <td class="text-right"><?php echo e($row['total_leads']); ?></td>
                            <td class="text-right font-semibold text-[#365CF5]"><?php echo e($row['meetings_booked']); ?></td>
                            <td class="text-right"><?php echo e($row['meetings_held']); ?></td>
                            <td class="text-right font-bold text-emerald-600"><?php echo e($row['deals_won']); ?></td>
                            <td class="text-right text-xs font-semibold text-[#365CF5]"><?php echo e($currency); ?> <?php echo e(number_format($row['new_client_revenue'], 0)); ?></td>
                            <td class="text-right text-xs font-semibold text-teal-600"><?php echo e($currency); ?> <?php echo e(number_format($row['existing_client_revenue'], 0)); ?></td>
                            <td class="text-right font-extrabold text-emerald-600"><?php echo e($currency); ?> <?php echo e(number_format($row['total_revenue'], 0)); ?></td>
                            <td class="text-right"><span class="crm-badge badge-teal"><?php echo e($row['conversion_rate']); ?>%</span></td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr><td colspan="9" class="text-center py-8 text-xs" style="color: var(--text-muted);">No sales records in this date window.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<?php if(auth()->user()->isAdmin() && !empty($charts['sales_team_comparison']['labels'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const teamComp = <?php echo json_encode($charts['sales_team_comparison'], 15, 512) ?>;
    const currency = <?php echo json_encode($currency, 15, 512) ?>;

    window.renderCrmChart('#report-team-rev-chart', (t) => ({
        chart: { type: 'bar', height: 270, stacked: true },
        series: [
            { name: 'New Client Revenue', data: teamComp.new_revenue || [] },
            { name: 'Existing Client Upsell', data: teamComp.existing_revenue || [] }
        ],
        colors: ['#365CF5', '#13B8A6'],
        plotOptions: { bar: { borderRadius: 5, columnWidth: '45%' } },
        xaxis: { categories: teamComp.labels || [], labels: { style: { colors: t.textColor, fontSize: '11px' } } },
        yaxis: { labels: { style: { colors: t.textColor }, formatter: (v) => currency + ' ' + Math.round(v).toLocaleString() } },
        grid: { borderColor: t.gridColor, strokeDashArray: 4 },
        legend: { labels: { colors: t.textColor } },
        tooltip: { theme: t.mode },
        dataLabels: { enabled: false }
    }));
});
</script>
<?php endif; ?>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/reports/index.blade.php ENDPATH**/ ?>