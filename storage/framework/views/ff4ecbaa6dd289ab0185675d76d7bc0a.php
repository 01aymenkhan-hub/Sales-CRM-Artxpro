<?php $__env->startSection('title', 'Global DNC Registry'); ?>
<?php $__env->startSection('header_title', 'Global Do Not Contact (DNC) Registry'); ?>
<?php $__env->startSection('header_subtitle', 'Company-wide contact suppression — overrides all prospecting & imports; Admin-only removal with mandatory reason'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6 animate-fade-up">
    <!-- Search & Add DNC Bar -->
    <div class="crm-card p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <form method="GET" action="<?php echo e(route('dnc.index')); ?>" class="flex flex-wrap items-center gap-2 flex-1">
            <div class="relative w-full sm:w-auto sm:flex-1 sm:min-w-[220px]">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                    <i data-lucide="search" class="w-4 h-4"></i>
                </span>
                <input type="text" name="search" value="<?php echo e(request('search')); ?>" placeholder="Search business name, phone, or email..." class="crm-input !pl-9 text-xs py-2">
            </div>
            <button type="submit" class="btn-primary text-xs py-2">Search</button>
            <?php if(request()->filled('search')): ?>
                <a href="<?php echo e(route('dnc.index')); ?>" class="btn-secondary text-xs py-2">Reset</a>
            <?php endif; ?>
        </form>

        <button type="button" onclick="window.crmModal.open('add-dnc-modal')" class="btn-danger text-xs py-2">
            <i data-lucide="shield-ban" class="w-4 h-4"></i> Add Record to Global DNC
        </button>
    </div>

    <!-- Active DNC Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Business & Contact</th>
                        <th>Phone & Email</th>
                        <th>Suppression Reason</th>
                        <th>Added By & Timestamp</th>
                        <?php if(auth()->user()->isAdmin()): ?><th class="text-right">Admin Control</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rec): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td>
                                <span class="font-display font-bold text-sm block"><?php echo e($rec->business_name ?: 'Unnamed Business'); ?></span>
                                <?php if($rec->website): ?><span class="text-xs" style="color: var(--text-muted);"><?php echo e($rec->website); ?></span><?php endif; ?>
                            </td>
                            <td>
                                <span class="font-mono text-xs font-semibold text-rose-600 dark:text-rose-400 block"><?php echo e($rec->phone); ?></span>
                                <?php if($rec->email): ?><span class="text-xs" style="color: var(--text-muted);"><?php echo e($rec->email); ?></span><?php endif; ?>
                            </td>
                            <td class="text-xs max-w-md" style="color: var(--text-secondary);"><?php echo e($rec->reason); ?></td>
                            <td class="text-xs">
                                <div class="font-semibold"><?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['user' => $rec->addedByUser,'size' => 'xs','fallback' => 'System']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($rec->addedByUser),'size' => 'xs','fallback' => 'System']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $attributes = $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $component = $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?></div>
                                <div class="text-[11px]" style="color: var(--text-muted);"><?php echo e($rec->added_at?->format('M d, Y · g:i A')); ?></div>
                            </td>
                            <?php if(auth()->user()->isAdmin()): ?>
                                <td class="text-right">
                                    <button type="button"
                                            onclick="openRemoveDncModal(<?php echo e($rec->id); ?>, <?php echo \Illuminate\Support\Js::from($rec->business_name ?: $rec->phone)->toHtml() ?>)"
                                            class="btn-secondary text-xs py-1 px-2.5 text-amber-600 dark:text-amber-400">
                                        Remove DNC
                                    </button>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="<?php echo e(auth()->user()->isAdmin() ? 5 : 4); ?>" class="text-center py-12 text-sm" style="color: var(--text-muted);">No active records in the Global DNC Registry.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if($records->hasPages()): ?>
            <div class="p-4 border-t crm-border"><?php echo e($records->links()); ?></div>
        <?php endif; ?>
    </div>
</div>

<!-- Add to DNC Modal -->
<div id="add-dnc-modal" data-crm-modal class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card w-full max-w-lg p-6 animate-fade-up">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base text-rose-600 dark:text-rose-400">Add Number / Business to Global DNC</h3>
            <button type="button" onclick="window.crmModal.close('add-dnc-modal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <form action="<?php echo e(route('dnc.store')); ?>" method="POST" class="space-y-4 mt-4">
            <?php echo csrf_field(); ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="crm-label">Business Name</label>
                    <input type="text" name="business_name" placeholder="Company LLC" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Phone Number <span class="text-rose-500">*</span></label>
                    <input type="text" name="phone" required placeholder="+1 555-000-1111" class="crm-input text-xs font-mono">
                </div>
                <div>
                    <label class="crm-label">Email (Optional)</label>
                    <input type="email" name="email" placeholder="contact@domain.com" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Website (Optional)</label>
                    <input type="text" name="website" placeholder="https://domain.com" class="crm-input text-xs">
                </div>
            </div>
            <div>
                <label class="crm-label">Mandatory Reason <span class="text-rose-500">*</span></label>
                <textarea name="reason" rows="3" required placeholder="State clearly why this contact must never be approached..." class="crm-input text-xs"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="window.crmModal.close('add-dnc-modal')" class="btn-secondary text-xs">Cancel</button>
                <button type="submit" class="btn-danger text-xs">Add to Global DNC</button>
            </div>
        </form>
    </div>
</div>

<?php if(auth()->user()->isAdmin()): ?>
<!-- Admin Remove DNC Modal (Mandatory Reason) -->
<div id="remove-dnc-modal" data-crm-modal class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card w-full max-w-md p-6 animate-fade-up">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base">Admin: Remove DNC Suppression</h3>
            <button type="button" onclick="window.crmModal.close('remove-dnc-modal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <p class="text-xs mt-3" style="color: var(--text-secondary);">Removing <strong id="remove-dnc-label"></strong> from DNC is permanently logged in the Audit Trail.</p>
        <form id="remove-dnc-form" method="POST" class="space-y-4 mt-4">
            <?php echo csrf_field(); ?>
            <div>
                <label class="crm-label">Mandatory Audit Reason <span class="text-rose-500">*</span></label>
                <textarea name="removal_reason" rows="3" required placeholder="Provide verified justification for lifting DNC..." class="crm-input text-xs"></textarea>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="window.crmModal.close('remove-dnc-modal')" class="btn-secondary text-xs">Cancel</button>
                <button type="submit" class="btn-primary text-xs">Confirm Removal</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
function openRemoveDncModal(id, label) {
    document.getElementById('remove-dnc-form').action = `/dnc/${id}/remove`;
    document.getElementById('remove-dnc-label').textContent = label;
    window.crmModal.open('remove-dnc-modal');
}
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/dnc/index.blade.php ENDPATH**/ ?>