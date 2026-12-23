<?php $__env->startSection('title', 'Already Clients'); ?>
<?php $__env->startSection('header_title', 'Already Clients Portfolio'); ?>
<?php $__env->startSection('header_subtitle', 'Strict Owner-Only Protection — Only the owning Sales Person can approach their client for another service'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6">
    <div class="crm-card p-5 flex flex-wrap items-center justify-between gap-4 border-l-4 border-l-emerald-500">
        <div>
            <div class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">
                <?php echo e(auth()->user()->isAdmin() ? 'Total Portfolio Revenue (All Clients)' : 'My Clients Lifetime Revenue'); ?>

            </div>
            <div class="font-display font-extrabold text-2xl mt-1 text-emerald-600 dark:text-emerald-400">
                <?php echo e($currency); ?> <?php echo e(number_format($totalApprovedRevenue, 0)); ?>

            </div>
        </div>

        <form method="GET" action="<?php echo e(route('already_clients.index')); ?>" class="flex items-center gap-2">
            <input type="text" name="search" value="<?php echo e(request('search')); ?>" placeholder="Search company, client, phone..." class="crm-input text-xs w-60">
            <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Search</button>
        </form>
    </div>

    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Company &amp; Contact</th>
                        <th>Exclusive Owner</th>
                        <th>Active Services / Projects</th>
                        <th class="text-right">Lifetime Value</th>
                        <th>Client Since</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $clients; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $client): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td>
                                <a href="<?php echo e(route('already_clients.show', $client->id)); ?>" class="font-bold text-sm hover:text-[#365CF5]" style="color: var(--text-primary);">
                                    <?php echo e($client->business_name); ?>

                                </a>
                                <div class="text-xs" style="color: var(--text-muted);"><?php echo e($client->client_name); ?> · <?php echo e($client->phone); ?></div>
                            </td>
                            <td>
                                <span class="crm-badge badge-blue"><?php echo e($client->owner?->name ?? 'Unassigned'); ?></span>
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-1">
                                    <?php $__empty_2 = true; $__currentLoopData = $client->projects; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $proj): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_2 = false; ?>
                                        <a href="<?php echo e(route('projects.show', $proj->id)); ?>" class="crm-badge badge-emerald text-[10px]">
                                            <?php echo e($proj->service?->name ?? $proj->project_title); ?>

                                        </a>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_2): ?>
                                        <span class="text-xs" style="color: var(--text-muted);">—</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="text-right font-bold text-emerald-600 dark:text-emerald-400">
                                <?php echo e($currency); ?> <?php echo e(number_format((float) $client->approved_deal_amount, 0)); ?>

                            </td>
                            <td class="text-xs" style="color: var(--text-muted);">
                                <?php echo e($client->approved_at?->format('M d, Y') ?? '—'); ?>

                            </td>
                            <td class="text-right">
                                <a href="<?php echo e(route('already_clients.show', $client->id)); ?>" class="btn-primary text-xs py-1.5 px-3">
                                    Open &amp; Cross-Sell
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="6" class="text-center py-10 text-sm" style="color: var(--text-muted);">
                                No Already Clients yet. Closed deals with verified Client Payment Receipts automatically register here!
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if($clients->hasPages()): ?>
            <div class="p-4 border-t crm-border"><?php echo e($clients->links()); ?></div>
        <?php endif; ?>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/already_clients/index.blade.php ENDPATH**/ ?>