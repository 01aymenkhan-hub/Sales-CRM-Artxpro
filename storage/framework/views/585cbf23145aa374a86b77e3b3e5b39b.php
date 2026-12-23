<?php $__env->startSection('title', 'Sales Pipeline'); ?>
<?php $__env->startSection('header_title', 'Visual Sales Pipeline'); ?>
<?php $__env->startSection('header_subtitle', 'Track active deals across Kanban & Table views — Deal Won requires Client Payment Receipt'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6 animate-fade-up">
    <!-- Filter & View Switcher Bar -->
    <div class="crm-filter-panel p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="inline-flex p-1 rounded-xl crm-subtle border crm-border self-start">
            <a href="<?php echo e(route('pipeline.index', array_merge(request()->query(), ['view' => 'kanban']))); ?>"
               class="px-3.5 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1.5 transition <?php echo e($viewMode === 'kanban' ? 'gam-tab-active' : 'gam-tab-idle'); ?>"
               style="<?php echo e($viewMode !== 'kanban' ? 'color: var(--text-secondary);' : ''); ?>">
                <i data-lucide="kanban" class="w-3.5 h-3.5"></i> Kanban Board
            </a>
            <a href="<?php echo e(route('pipeline.index', array_merge(request()->query(), ['view' => 'table']))); ?>"
               class="px-3.5 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1.5 transition <?php echo e($viewMode === 'table' ? 'gam-tab-active' : 'gam-tab-idle'); ?>"
               style="<?php echo e($viewMode !== 'table' ? 'color: var(--text-secondary);' : ''); ?>">
                <i data-lucide="table-2" class="w-3.5 h-3.5"></i> Table View
            </a>
        </div>

        <form method="GET" action="<?php echo e(route('pipeline.index')); ?>" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="view" value="<?php echo e($viewMode); ?>">
            <?php if(auth()->user()->isAdmin()): ?>
                <select name="sales_person_id" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5">
                    <option value="">All Sales Persons</option>
                    <?php $__currentLoopData = $salesPersons; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($sp->id); ?>" <?php echo e(request('sales_person_id') == $sp->id ? 'selected' : ''); ?>><?php echo e($sp->clean_name); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            <?php endif; ?>
            <select name="client_type" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5">
                <option value="">New &amp; Existing Clients</option>
                <option value="new_client" <?php echo e(request('client_type') === 'new_client' ? 'selected' : ''); ?>>New Client</option>
                <option value="existing_client" <?php echo e(request('client_type') === 'existing_client' ? 'selected' : ''); ?>>Existing Client Upsell</option>
            </select>
            <a href="<?php echo e(route('deals.create')); ?>" class="btn-purple w-full sm:w-auto justify-center text-xs py-2">
                <i data-lucide="badge-dollar-sign" class="w-4 h-4"></i> Submit Deal Closure
            </a>
        </form>
    </div>

    <?php if($viewMode === 'kanban'): ?>
        <!-- Horizontal Scrollable Kanban Columns -->
        <div class="flex gap-3 sm:gap-4 overflow-x-auto pb-4">
            <?php $__currentLoopData = $leads; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $slug => $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php $stage = $col['stage']; $colLeads = $col['leads']; ?>
                <div class="w-[84vw] max-w-[305px] sm:w-[295px] flex-shrink-0 crm-card flex flex-col max-h-[65dvh] sm:max-h-[70vh]">
                    <div class="p-3.5 border-b crm-border flex items-center justify-between" style="border-top: 3px solid <?php echo e($stage->color_hex ?: '#365CF5'); ?>; border-top-left-radius: 1rem; border-top-right-radius: 1rem;">
                        <h3 class="font-display font-bold text-xs uppercase tracking-wider truncate"><?php echo e($stage->name); ?></h3>
                        <span class="crm-badge badge-slate"><?php echo e($colLeads->count()); ?></span>
                    </div>

                    <div class="p-3 space-y-3 overflow-y-auto flex-1">
                        <?php $__empty_1 = true; $__currentLoopData = $colLeads; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <div class="p-3.5 rounded-xl crm-subtle border crm-border hover:border-[#365CF5]/50 transition space-y-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <a href="<?php echo e(route('leads.show', $item->id)); ?>" class="font-display font-bold text-sm hover:text-[#365CF5] leading-snug"><?php echo e($item->business_name); ?></a>
                                </div>
                                <div class="text-[11px]" style="color: var(--text-muted);">
                                    <?php echo e($item->client_name ?: $item->phone); ?>

                                    <?php if($item->assignedSalesPerson): ?> · <?php echo e($item->assignedSalesPerson->clean_name); ?> <?php endif; ?>
                                </div>

                                <form method="POST" action="<?php echo e(route('pipeline.update_stage', $item->id)); ?>">
                                    <?php echo csrf_field(); ?>
                                    <select name="status" onchange="this.form.submit()" class="crm-select text-[11px] py-1">
                                        <?php $__currentLoopData = $stages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $stOption): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <?php $stVal = str_replace('-', '_', $stOption->slug); ?>
                                            <option value="<?php echo e($stVal); ?>" <?php echo e($item->status === $stVal ? 'selected' : ''); ?>>Move: <?php echo e($stOption->name); ?></option>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </select>
                                </form>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <div class="py-8 text-center text-[11px]" style="color: var(--text-muted);">No prospects in this stage</div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php else: ?>
        <!-- Table View -->
        <div class="crm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Client / Business</th>
                            <th>Sales Person</th>
                            <th>Client Type</th>
                            <th>Current Stage</th>
                            <th>Update Stage</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody data-mobile-load-more="4">
                        <?php $__empty_1 = true; $__currentLoopData = $leads; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr>
                                <td>
                                    <a href="<?php echo e(route('leads.show', $item->id)); ?>" class="font-display font-bold text-sm hover:text-[#365CF5]"><?php echo e($item->business_name); ?></a>
                                    <span class="block text-xs" style="color: var(--text-muted);"><?php echo e($item->phone); ?></span>
                                </td>
                                <td class="text-xs font-medium"><?php echo e($item->assignedSalesPerson?->clean_name ?? 'Unassigned'); ?></td>
                                <td class="text-xs"><span class="crm-badge <?php echo e($item->client_type === 'existing_client' ? 'badge-emerald' : 'badge-slate'); ?> text-[10px]"><?php echo e($item->client_type === 'existing_client' ? 'Existing Client' : 'New Client'); ?></span></td>
                                <td><span class="crm-badge badge-blue"><?php echo e(ucwords(str_replace('_', ' ', $item->status))); ?></span></td>
                                <td>
                                    <form method="POST" action="<?php echo e(route('pipeline.update_stage', $item->id)); ?>">
                                        <?php echo csrf_field(); ?>
                                        <select name="status" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1">
                                            <?php $__currentLoopData = $stages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $stOption): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <?php $stVal = str_replace('-', '_', $stOption->slug); ?>
                                                <option value="<?php echo e($stVal); ?>" <?php echo e($item->status === $stVal ? 'selected' : ''); ?>><?php echo e($stOption->name); ?></option>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </select>
                                    </form>
                                </td>
                                <td class="text-right">
                                    <a href="<?php echo e(route('leads.show', $item->id)); ?>" class="btn-secondary text-xs py-1 px-2.5">Profile</a>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr><td colspan="6" class="text-center py-10 text-sm" style="color: var(--text-muted);">No pipeline records found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if(method_exists($leads, 'hasPages') && $leads->hasPages()): ?>
                <div class="p-4 border-t crm-border"><?php echo e($leads->links()); ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/pipeline/index.blade.php ENDPATH**/ ?>