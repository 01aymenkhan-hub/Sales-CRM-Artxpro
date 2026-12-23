<?php $__env->startSection('title', 'My Performance'); ?>
<?php $__env->startSection('header_title', 'My Performance Analytics'); ?>
<?php $__env->startSection('header_subtitle', 'Period-over-period growth comparison, New vs Existing revenue split, target progress & milestones'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6 animate-fade-up">
    <!-- Period & User Selector Bar -->
    <div class="crm-filter-panel p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex flex-wrap items-center gap-2">
            <?php $__currentLoopData = ['current_week' => 'This Week', 'previous_week' => 'Last Week', 'current_month' => 'This Month', 'previous_month' => 'Last Month']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pKey => $pLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <a href="<?php echo e(route('performance.index', ['period' => $pKey, 'user_id' => request('user_id')])); ?>"
                   class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition border <?php echo e($report['period'] === $pKey ? 'bg-[#365CF5] text-white border-[#365CF5]' : 'crm-border'); ?>"
                   style="<?php echo e($report['period'] !== $pKey ? 'background-color: var(--bg-card); color: var(--text-secondary);' : ''); ?>">
                    <?php echo e($pLabel); ?>

                </a>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>

        <form method="GET" action="<?php echo e(route('performance.index')); ?>" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="period" value="custom">
            <?php if(auth()->user()->isAdmin() && $teamUsers->isNotEmpty()): ?>
                <select name="user_id" onchange="this.form.period.value='<?php echo e($report['period']); ?>'; this.form.submit();" class="crm-select !w-auto text-xs py-1.5">
                    <option value="">Inspecting: <?php echo e($targetUser->clean_name); ?></option>
                    <?php $__currentLoopData = $teamUsers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $u): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($u->id); ?>" <?php echo e($targetUser->id === $u->id ? 'selected' : ''); ?>><?php echo e($u->clean_name); ?> · <?php echo e($u->short_role_label); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            <?php endif; ?>
            <input type="date" name="start_date" value="<?php echo e($report['start']->toDateString()); ?>" class="crm-input !w-auto text-xs py-1.5">
            <span class="text-xs" style="color: var(--text-muted);">to</span>
            <input type="date" name="end_date" value="<?php echo e($report['end']->toDateString()); ?>" class="crm-input !w-auto text-xs py-1.5">
            <button type="submit" class="btn-primary text-xs py-1.5 px-3 cursor-pointer">Filter</button>
        </form>
    </div>

    <!-- Personal KPI Cards with New vs Existing Revenue Split -->
    <?php
        $curr = $report['current'];
        $growth = $report['growth'];
        $standing = $report['standing'];
        $currency = \App\Models\SystemSetting::get('default_currency', 'PKR');
        $cards = [
            ['Total Won Revenue', $currency . ' ' . number_format($curr['approved_deal_value'] ?? 0, 0), $growth['approved_deal_value'] ?? 0, 'banknote', 'text-emerald-500'],
            ['New Client Revenue', $currency . ' ' . number_format($curr['new_client_revenue'] ?? 0, 0), $growth['new_client_revenue'] ?? 0, 'user-plus', 'text-[#365CF5]'],
            ['Existing Client Upsell', $currency . ' ' . number_format($curr['existing_client_revenue'] ?? 0, 0), $growth['existing_client_revenue'] ?? 0, 'repeat', 'text-teal-500'],
            ['Deals Won', $curr['deals_won'] ?? 0, $growth['deals_won'] ?? 0, 'trophy', 'text-amber-500'],
            ['Meetings Booked / Held', ($curr['meetings_booked'] ?? 0) . ' / ' . ($curr['meetings_attended'] ?? 0), $growth['meetings_booked'] ?? 0, 'calendar-check', 'text-sky-500'],
        ];
    ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <?php $__currentLoopData = $cards; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as [$label, $val, $delta, $icon, $iconColor]): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <div class="crm-card crm-card-hover p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold" style="color: var(--text-muted);"><?php echo e($label); ?></span>
                    <i data-lucide="<?php echo e($icon); ?>" class="w-4 h-4 <?php echo e($iconColor); ?>"></i>
                </div>
                <div class="font-display font-extrabold text-xl mt-2" style="color: var(--text-primary);"><?php echo e($val); ?></div>
                <div class="mt-2 flex items-center gap-1.5 text-[11px]">
                    <span class="crm-badge <?php echo e($delta >= 0 ? 'badge-emerald' : 'badge-rose'); ?>">
                        <?php echo e($delta >= 0 ? '+' : ''); ?><?php echo e($delta); ?>%
                    </span>
                    <span style="color: var(--text-muted);">vs prior period</span>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>

    <!-- Trend Chart + Leaderboard Standing & Milestones -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-8">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base">Performance Trend — <?php echo e($report['period_label']); ?></h2>
                    <p class="text-xs" style="color: var(--text-muted);">Verified revenue &amp; meetings over selected window</p>
                </div>
            </div>
            <div id="my-performance-chart" class="min-h-[280px]"></div>
        </div>

        <div class="space-y-5 lg:col-span-4">
            <div class="crm-card p-5 bg-gradient-to-br from-[#0F1A38] to-[#1E3168] text-white border-0">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-amber-300">Leaderboard Standing</span>
                    <a href="<?php echo e(route('leaderboard.index')); ?>" class="text-xs text-blue-200 hover:text-white underline">View Board</a>
                </div>
                <div class="grid grid-cols-2 gap-4 mt-4">
                    <div class="p-3 rounded-xl bg-white/10">
                        <div class="text-[11px] text-blue-200">Sales Team Rank</div>
                        <div class="font-display font-extrabold text-2xl mt-0.5"><?php echo e(($standing['role_rank'] ?? null) ? '#' . $standing['role_rank'] : '—'); ?></div>
                        <div class="text-[10px] text-blue-200/80">of <?php echo e($standing['role_total'] ?? 0); ?> reps</div>
                    </div>
                    <div class="p-3 rounded-xl bg-white/10">
                        <div class="text-[11px] text-blue-200">Performance Index</div>
                        <div class="font-display font-extrabold text-2xl mt-0.5"><?php echo e($standing['performance_score'] ?? 0); ?></div>
                        <div class="text-[10px] text-amber-300">Verified metrics</div>
                    </div>
                </div>
            </div>

            <div class="crm-card p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-display font-bold text-sm">Unlocked Milestones</h3>
                    <a href="<?php echo e(route('achievements.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">All (<?php echo e($report['achievements']['unlocked_count']); ?>/<?php echo e($report['achievements']['total_count']); ?>)</a>
                </div>
                <div class="flex flex-wrap gap-2">
                    <?php $__empty_1 = true; $__currentLoopData = $report['achievements']['items']->where('unlocked', true); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $badge): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <span class="crm-badge badge-blue">
                            <i data-lucide="<?php echo e($badge['achievement']->icon); ?>" class="w-3.5 h-3.5"></i>
                            <?php echo e($badge['achievement']->title); ?>

                        </span>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <p class="text-xs" style="color: var(--text-muted);">Milestones unlock automatically as you book meetings and close deals.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Active Targets & Recent Activity -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="crm-card p-5 lg:col-span-6 space-y-4">
            <h3 class="font-display font-bold text-base">Active Target Progress</h3>
            <div class="space-y-3">
                <?php $__empty_1 = true; $__currentLoopData = $report['active_targets']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $t): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <?php $p = $t->progress; ?>
                    <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                        <div class="flex justify-between text-xs font-semibold mb-1.5">
                            <span><?php echo e($t->title); ?></span>
                            <span class="<?php echo e($p['is_achieved'] ? 'text-emerald-500' : 'text-[#365CF5]'); ?>"><?php echo e($p['percentage']); ?>%</span>
                        </div>
                        <div class="h-2 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                            <div class="h-full rounded-full <?php echo e($p['is_achieved'] ? 'bg-emerald-500' : 'bg-[#365CF5]'); ?>" style="width: <?php echo e(min(100, (int) $p['capped_percentage'])); ?>%"></div>
                        </div>
                        <div class="flex justify-between text-[11px] mt-1" style="color: var(--text-muted);">
                            <span><?php echo e($p['current']); ?> / <?php echo e($p['target']); ?></span>
                            <span>Ends <?php echo e($t->period_end->format('M d, Y')); ?></span>
                        </div>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <p class="text-xs" style="color: var(--text-muted);">No active targets in progress.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="crm-card overflow-hidden lg:col-span-6">
            <div class="p-4 border-b crm-border">
                <h3 class="font-display font-bold text-base">Recent Activity History</h3>
            </div>
            <div class="divide-y crm-border max-h-[380px] overflow-y-auto">
                <?php $__empty_1 = true; $__currentLoopData = $report['recent_activities']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $act): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <div class="p-4 flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="crm-badge badge-blue"><?php echo e(ucfirst(str_replace('_', ' ', $act->activity_type))); ?></span>
                                <span class="font-semibold text-sm truncate"><?php echo e($act->lead?->business_name ?? 'Lead'); ?></span>
                            </div>
                            <p class="text-xs mt-1" style="color: var(--text-secondary);"><?php echo e($act->notes); ?></p>
                        </div>
                        <span class="text-[11px] flex-shrink-0" style="color: var(--text-muted);"><?php echo e($act->contact_date?->copy()->timezone('Asia/Karachi')->format('M d, g:i A')); ?></span>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <div class="p-8 text-center text-xs" style="color: var(--text-muted);">No contact activities logged in this period.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const trend = <?php echo json_encode($report['trend'], 15, 512) ?>;
    const currency = <?php echo json_encode($currency, 15, 512) ?>;

    window.renderCrmChart('#my-performance-chart', (t) => ({
        chart: { type: 'area', height: 280 },
        series: [
            { name: 'Won Revenue (' + currency + ')', data: trend.primary || [] },
            { name: 'Meetings Booked', type: 'line', data: trend.secondary || [] }
        ],
        colors: ['#365CF5', '#13B8A6'],
        stroke: { curve: 'smooth', width: [2.5, 2.5] },
        fill: { type: ['gradient', 'solid'], gradient: { opacityFrom: 0.3, opacityTo: 0.03 } },
        xaxis: { categories: trend.labels || [], labels: { style: { colors: t.textColor, fontSize: '11px' } } },
        yaxis: { labels: { style: { colors: t.textColor }, formatter: (v) => Math.round(v).toLocaleString() } },
        grid: { borderColor: t.gridColor, strokeDashArray: 4 },
        legend: { labels: { colors: t.textColor } },
        tooltip: { theme: t.mode },
        dataLabels: { enabled: false }
    }));
});
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/performance/index.blade.php ENDPATH**/ ?>