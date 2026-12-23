<?php $__env->startSection('title', 'Daily EOD Sales Reports'); ?>
<?php $__env->startSection('header_title', 'Daily EOD Sales Reports (6:30 PM PKT)'); ?>
<?php $__env->startSection('header_subtitle', 'Auto-compiled daily drafts from CRM & WhatsApp logs — review, add off-system work, submit & share to WhatsApp Group'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6">
    <!-- Action Hero Banner -->
    <div class="crm-card p-5 flex flex-wrap items-center justify-between gap-4 border-l-4 border-l-amber-500">
        <div>
            <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Today's Day-Shift EOD Report (<?php echo e(\Carbon\Carbon::parse($todayPkt)->format('D, M d, Y')); ?>)</h2>
            <p class="text-xs mt-1" style="color: var(--text-muted);">
                Auto-drafted daily at <strong>6:30 PM PKT</strong> on active workdays (never auto-submitted). Leaving early or on half-day? Generate immediately below.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <?php if($todayReport): ?>
                <a href="<?php echo e(route('daily_reports.show', $todayReport->id)); ?>" class="btn-primary text-xs py-2.5 px-4">
                    <i data-lucide="edit-3" class="w-4 h-4"></i>
                    <?php echo e($todayReport->isSubmitted() ? "View / Share Today's Report" : "Review & Submit Today's Draft"); ?>

                </a>
            <?php endif; ?>
            <form method="POST" action="<?php echo e(route('daily_reports.generate')); ?>" class="inline-flex items-center gap-2">
                <?php echo csrf_field(); ?>
                <input type="date" name="report_date" value="<?php echo e($todayPkt); ?>" class="crm-input text-xs py-2 w-auto">
                <button type="submit" class="btn-secondary text-xs py-2.5 px-3.5 cursor-pointer">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-amber-500"></i>
                    <?php echo e($todayReport ? 'Refresh From Logs' : 'Generate Report Now'); ?>

                </button>
            </form>
        </div>
    </div>

    <!-- Sales Head Filters -->
    <?php if(auth()->user()->isAdmin()): ?>
    <div class="crm-card p-4">
        <form method="GET" action="<?php echo e(route('daily_reports.index')); ?>" class="flex flex-wrap items-center gap-3">
            <select name="user_id" class="crm-select text-xs w-auto min-w-[180px]">
                <option value="">All Sales Persons</option>
                <?php $__currentLoopData = $salesPersons; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($sp->id); ?>" <?php echo e((int) request('user_id') === (int) $sp->id ? 'selected' : ''); ?>><?php echo e($sp->name); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
            <select name="status" class="crm-select text-xs w-auto min-w-[140px]">
                <option value="">All Statuses</option>
                <option value="submitted" <?php echo e(request('status') === 'submitted' ? 'selected' : ''); ?>>Submitted</option>
                <option value="draft" <?php echo e(request('status') === 'draft' ? 'selected' : ''); ?>>Pending Draft</option>
            </select>
            <input type="date" name="date" value="<?php echo e(request('date')); ?>" class="crm-input text-xs w-auto">
            <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Filter</button>
            <a href="<?php echo e(route('daily_reports.index')); ?>" class="btn-secondary text-xs py-2 px-3">Reset</a>
        </form>
    </div>
    <?php endif; ?>

    <!-- Reports History Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Date (PKT)</th>
                        <?php if(auth()->user()->isAdmin()): ?>
                            <th>Sales Person</th>
                        <?php endif; ?>
                        <th>Status</th>
                        <th class="text-right">Calls</th>
                        <th class="text-right">WA Followups</th>
                        <th class="text-right">Meetings (Sch / Done)</th>
                        <th class="text-right">Proposals</th>
                        <th class="text-right">LinkedIn</th>
                        <th>WhatsApp Group</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $reports; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $r): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php $m = $r->metrics ?? []; ?>
                        <tr>
                            <td class="font-bold text-sm" style="color: var(--text-primary);">
                                <?php echo e($r->report_date->format('D, M d, Y')); ?>

                                <div class="text-[10px] font-normal" style="color: var(--text-muted);">
                                    <?php echo e($r->generation_trigger === 'scheduled_eod' ? 'Auto 6:30 PM' : 'Manual Trigger'); ?>

                                </div>
                            </td>
                            <?php if(auth()->user()->isAdmin()): ?>
                                <td class="font-semibold text-sm"><?php echo e($r->user?->name); ?></td>
                            <?php endif; ?>
                            <td>
                                <span class="crm-badge <?php echo e($r->isSubmitted() ? 'badge-emerald' : 'badge-amber'); ?>">
                                    <?php echo e($r->isSubmitted() ? 'Submitted' : 'Draft Pending'); ?>

                                </span>
                            </td>
                            <td class="text-right font-semibold"><?php echo e($m['calls'] ?? 0); ?></td>
                            <td class="text-right font-semibold"><?php echo e($m['whatsapp_followups'] ?? 0); ?></td>
                            <td class="text-right font-semibold"><?php echo e($m['meetings_scheduled'] ?? 0); ?> / <?php echo e($m['meetings_attended'] ?? 0); ?></td>
                            <td class="text-right font-semibold"><?php echo e($m['proposals'] ?? 0); ?></td>
                            <td class="text-right font-semibold"><?php echo e(($m['linkedin_followups'] ?? 0) + ($m['linkedin_connections'] ?? 0)); ?></td>
                            <td>
                                <?php if($r->whatsapp_shared_at): ?>
                                    <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">✓ Shared</span>
                                <?php else: ?>
                                    <span class="text-xs" style="color: var(--text-muted);">Not Shared</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <a href="<?php echo e(route('daily_reports.show', $r->id)); ?>" class="btn-primary text-xs py-1.5 px-3">
                                    <?php echo e($r->isSubmitted() ? 'View / Share' : 'Edit & Submit'); ?>

                                </a>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="<?php echo e(auth()->user()->isAdmin() ? 10 : 9); ?>" class="text-center py-10 text-sm" style="color: var(--text-muted);">
                                No daily reports recorded yet. Click <strong>"Generate Report Now"</strong> to compile today's report from your CRM logs!
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if($reports->hasPages()): ?>
            <div class="p-4 border-t crm-border"><?php echo e($reports->links()); ?></div>
        <?php endif; ?>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/daily_reports/index.blade.php ENDPATH**/ ?>