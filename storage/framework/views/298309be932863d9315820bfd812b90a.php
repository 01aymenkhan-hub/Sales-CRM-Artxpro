<?php $__env->startSection('title', 'Deals & Closures'); ?>
<?php $__env->startSection('header_title', 'Deals & Payment-Receipt Closures'); ?>
<?php $__env->startSection('header_subtitle', 'New Client vs Existing Client Revenue Split · Upload Client Payment Receipt to Close Deal as Won'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6">
    <!-- Revenue Split & Status Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="crm-card p-4 border-l-4 border-l-amber-500">
            <div class="text-xs font-bold uppercase" style="color: var(--text-muted);">Awaiting Payment Receipt</div>
            <div class="font-display font-extrabold text-2xl mt-1 text-amber-600 dark:text-amber-400"><?php echo e($stats['awaiting_receipt']); ?></div>
        </div>
        <div class="crm-card p-4 border-l-4 border-l-emerald-500">
            <div class="text-xs font-bold uppercase" style="color: var(--text-muted);">Total Deals Won</div>
            <div class="font-display font-extrabold text-2xl mt-1 text-emerald-600 dark:text-emerald-400"><?php echo e($stats['won_count']); ?></div>
        </div>
        <div class="crm-card p-4 border-l-4 border-l-[#365CF5]">
            <div class="text-xs font-bold uppercase" style="color: var(--text-muted);">New Client Revenue</div>
            <div class="font-display font-extrabold text-2xl mt-1 text-[#365CF5]"><?php echo e($currency); ?> <?php echo e(number_format($stats['new_client_revenue'], 0)); ?></div>
        </div>
        <div class="crm-card p-4 border-l-4 border-l-teal-500">
            <div class="text-xs font-bold uppercase" style="color: var(--text-muted);">Existing Client Upsell Rev</div>
            <div class="font-display font-extrabold text-2xl mt-1 text-teal-600 dark:text-teal-400"><?php echo e($currency); ?> <?php echo e(number_format($stats['existing_client_revenue'], 0)); ?></div>
        </div>
    </div>

    <!-- Filters & Action -->
    <div class="crm-card p-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="<?php echo e(route('deals.index')); ?>" class="flex flex-wrap items-center gap-2.5">
            <select name="status" class="crm-select text-xs w-auto">
                <option value="">All Statuses</option>
                <option value="awaiting_payment_receipt" <?php echo e(request('status') === 'awaiting_payment_receipt' ? 'selected' : ''); ?>>Awaiting Payment Receipt</option>
                <option value="won" <?php echo e(request('status') === 'won' ? 'selected' : ''); ?>>Deal Won</option>
                <option value="admin_returned" <?php echo e(request('status') === 'admin_returned' ? 'selected' : ''); ?>>Returned for Revision</option>
            </select>
            <select name="client_type" class="crm-select text-xs w-auto">
                <option value="">New &amp; Existing Clients</option>
                <option value="new_client" <?php echo e(request('client_type') === 'new_client' ? 'selected' : ''); ?>>New Client</option>
                <option value="existing_client" <?php echo e(request('client_type') === 'existing_client' ? 'selected' : ''); ?>>Existing Client</option>
            </select>
            <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Filter</button>
            <a href="<?php echo e(route('deals.index')); ?>" class="btn-secondary text-xs py-2 px-3">Reset</a>
        </form>

        <a href="<?php echo e(route('deals.create')); ?>" class="btn-success text-xs py-2 px-4">
            <i data-lucide="plus" class="w-4 h-4"></i> Submit Deal
        </a>
    </div>

    <!-- Deals Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Deal &amp; Client</th>
                        <th>Service &amp; Model</th>
                        <th>Client Type</th>
                        <th>Sales Person</th>
                        <th class="text-right">Amount</th>
                        <th>Status</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $deals; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $deal): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td>
                                <a href="<?php echo e(route('deals.show', $deal->id)); ?>" class="font-bold text-sm hover:text-[#365CF5]" style="color: var(--text-primary);">
                                    <?php echo e($deal->deal_title); ?>

                                </a>
                                <div class="text-xs" style="color: var(--text-muted);"><?php echo e($deal->lead?->business_name); ?></div>
                            </td>
                            <td class="text-xs">
                                <div class="font-semibold"><?php echo e($deal->service?->name ?? $deal->services_sold); ?></div>
                                <div style="color: var(--text-muted);"><?php echo e($deal->delivery_type === 'recurring_retainer' ? 'Retainer' : 'Milestone Project'); ?></div>
                            </td>
                            <td>
                                <span class="crm-badge <?php echo e($deal->client_type === 'existing_client' ? 'badge-emerald' : 'badge-blue'); ?> text-[10px]">
                                    <?php echo e($deal->client_type === 'existing_client' ? 'Existing Client' : 'New Client'); ?>

                                </span>
                            </td>
                            <td class="text-xs font-semibold"><?php echo e($deal->salesPerson?->name ?? $deal->closer?->name); ?></td>
                            <td class="text-right font-bold"><?php echo e($deal->currency); ?> <?php echo e(number_format($deal->deal_amount, 0)); ?></td>
                            <td>
                                <?php if($deal->isWon()): ?>
                                    <span class="crm-badge badge-emerald text-[10px]">✓ Deal Won</span>
                                <?php elseif($deal->status === 'admin_returned'): ?>
                                    <span class="crm-badge badge-rose text-[10px]">Returned</span>
                                <?php else: ?>
                                    <span class="crm-badge badge-amber text-[10px]">Awaiting Receipt</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <a href="<?php echo e(route('deals.show', $deal->id)); ?>" class="btn-primary text-xs py-1.5 px-3">
                                    <?php echo e($deal->isWon() ? 'View Deal' : 'Attach Receipt'); ?>

                                </a>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="7" class="text-center py-10 text-sm" style="color: var(--text-muted);">No deals submitted yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if($deals->hasPages()): ?>
            <div class="p-4 border-t crm-border"><?php echo e($deals->links()); ?></div>
        <?php endif; ?>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/deals/index.blade.php ENDPATH**/ ?>