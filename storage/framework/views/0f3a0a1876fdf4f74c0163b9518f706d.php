<?php $__env->startSection('title', 'Sales Targets'); ?>
<?php $__env->startSection('header_title', 'Target Management'); ?>
<?php $__env->startSection('header_subtitle', 'Weekly, monthly, and custom sales quotas with immutable period history'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6 animate-fade-up">
    <!-- Top Action & Filter Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <?php if(auth()->user()->isAdmin()): ?>
            <form method="GET" action="<?php echo e(route('targets.index')); ?>" class="flex flex-wrap items-center gap-2">
                <select name="scope" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-2">
                    <option value="">All Scopes</option>
                    <option value="individual" <?php echo e(request('scope') === 'individual' ? 'selected' : ''); ?>>Individual</option>
                    <option value="role" <?php echo e(request('scope') === 'role' ? 'selected' : ''); ?>>Role-Wide</option>
                    <option value="team" <?php echo e(request('scope') === 'team' ? 'selected' : ''); ?>>Entire Team</option>
                </select>
                <select name="period" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-2">
                    <option value="">All Periods</option>
                    <option value="weekly" <?php echo e(request('period') === 'weekly' ? 'selected' : ''); ?>>Weekly</option>
                    <option value="monthly" <?php echo e(request('period') === 'monthly' ? 'selected' : ''); ?>>Monthly</option>
                    <option value="custom" <?php echo e(request('period') === 'custom' ? 'selected' : ''); ?>>Custom</option>
                </select>
            </form>
            <button type="button" onclick="window.crmModal.open('create-target-modal')" class="btn-primary text-xs">
                <i data-lucide="plus" class="w-4 h-4"></i> Create New Target
            </button>
        <?php else: ?>
            <div>
                <h2 class="font-display font-bold text-base">Your Active Sales Targets</h2>
                <p class="text-xs" style="color: var(--text-muted);">Live progress evaluated automatically from verified CRM activity.</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Active Targets Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
        <?php $__empty_1 = true; $__currentLoopData = $targets; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $target): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <?php
                $p = $target->progress;
                $fmt = fn($v) => $target->unit === 'currency' ? 'PKR ' . number_format($v, 0) : ($target->unit === 'percent' ? number_format($v, 1) . '%' : number_format($v, 0));
            ?>
            <div class="crm-card crm-card-hover p-5 flex flex-col justify-between <?php echo e($p['is_achieved'] ? 'gam-progress-surface border-emerald-400/50' : ''); ?>">
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="crm-badge <?php echo e($target->scope_type === 'team' ? 'badge-purple' : ($target->scope_type === 'role' ? 'badge-teal' : 'badge-blue')); ?>">
                                    <?php echo e($target->scope_type === 'individual' ? ($target->user?->clean_name ?? 'Individual') : ($target->scope_type === 'role' ? 'All Sales Persons' : 'Entire Team')); ?>

                                </span>
                                <span class="crm-badge badge-slate"><?php echo e(ucfirst($target->period_type)); ?></span>
                            </div>
                            <h3 class="font-display font-bold text-base mt-2 truncate" style="color: var(--text-primary);"><?php echo e($target->title); ?></h3>
                            <p class="text-xs mt-0.5" style="color: var(--text-muted);"><?php echo e($target->metricLabel()); ?></p>
                        </div>
                        <span class="font-display font-extrabold text-xl <?php echo e($p['is_achieved'] ? 'text-emerald-500' : ($p['is_missed'] ? 'text-rose-500' : 'gam-accent-text')); ?>">
                            <?php echo e($p['percentage']); ?>%
                        </span>
                    </div>

                    <!-- Animated Progress Bar -->
                    <div class="mt-4">
                        <div class="gam-bar-track !h-2.5">
                            <div class="gam-bar-fill <?php echo e($p['is_missed'] ? '!bg-rose-500' : ''); ?>"
                                 data-progress-width="<?php echo e($p['capped_percentage']); ?>%"></div>
                        </div>
                        <div class="grid grid-cols-1 min-[420px]:grid-cols-3 gap-2 mt-3 text-center p-2.5 rounded-xl crm-subtle border crm-border">
                            <div>
                                <div class="text-[10px] uppercase font-bold" style="color: var(--text-muted);">Current</div>
                                <div class="font-display font-bold text-sm mt-0.5"><?php echo e($fmt($p['current'])); ?></div>
                            </div>
                            <div class="border-y min-[420px]:border-y-0 min-[420px]:border-x crm-border py-2 min-[420px]:py-0">
                                <div class="text-[10px] uppercase font-bold" style="color: var(--text-muted);">Target</div>
                                <div class="font-display font-bold text-sm mt-0.5"><?php echo e($fmt($p['target'])); ?></div>
                            </div>
                            <div>
                                <div class="text-[10px] uppercase font-bold" style="color: var(--text-muted);">Remaining</div>
                                <div class="font-display font-bold text-sm mt-0.5 <?php echo e($p['remaining'] == 0 ? 'text-emerald-500' : ''); ?>"><?php echo e($fmt($p['remaining'])); ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-4 pt-3.5 border-t crm-border flex items-center justify-between text-xs">
                    <span style="color: var(--text-muted);">
                        <i data-lucide="calendar" class="w-3.5 h-3.5 inline mr-1"></i>
                        <?php echo e($target->period_start->format('M d')); ?> – <?php echo e($target->period_end->format('M d, Y')); ?>

                    </span>

                    <?php if(auth()->user()->isAdmin()): ?>
                        <div class="flex items-center gap-1.5">
                            <button type="button"
                                    onclick="openEditTargetModal(<?php echo e($target->id); ?>, <?php echo \Illuminate\Support\Js::from($target->title)->toHtml() ?>, <?php echo e($target->target_value); ?>, '<?php echo e($target->period_end->toDateString()); ?>', '<?php echo e($target->status); ?>')"
                                    class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-[#365CF5]" title="Edit Target (Snapshots History)">
                                <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                            </button>
                            <form method="POST" action="<?php echo e(route('targets.archive', $target->id)); ?>" onsubmit="return confirm('Close this target and record final achievement snapshot?')">
                                <?php echo csrf_field(); ?>
                                <button type="submit" class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-amber-500" title="Close & Archive Period">
                                    <i data-lucide="archive" class="w-3.5 h-3.5"></i>
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="crm-card p-12 text-center md:col-span-2 xl:col-span-3">
                <i data-lucide="target" class="w-12 h-12 mx-auto text-slate-300 dark:text-slate-600 mb-3"></i>
                <h3 class="font-display font-bold text-base">No Active Targets Yet</h3>
                <p class="text-sm mt-1" style="color: var(--text-muted);">Targets measure verified leads, bookings, demos, proposals, deals won, and approved revenue.</p>
                <?php if(auth()->user()->isAdmin()): ?>
                    <button type="button" onclick="window.crmModal.open('create-target-modal')" class="btn-primary text-xs mt-4">Create First Target</button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Completed & Archived Target History -->
    <?php if($archivedTargets->isNotEmpty()): ?>
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h2 class="font-display font-bold text-sm">Target History & Closed Periods</h2>
                <span class="text-xs" style="color: var(--text-muted);">Historical snapshots are preserved immutably</span>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Target</th>
                            <th>Scope</th>
                            <th>Metric</th>
                            <th>Period</th>
                            <th>Snapshot Achievement</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__currentLoopData = $archivedTargets; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $arch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <?php
                                $latestSnap = $arch->histories->first();
                                $pct = $latestSnap ? $latestSnap->completion_percentage : $arch->progress['percentage'];
                                $achVal = $latestSnap ? $latestSnap->achieved_value_snapshot : $arch->progress['current'];
                                $tgtVal = $latestSnap ? $latestSnap->target_value_snapshot : $arch->progress['target'];
                            ?>
                            <tr>
                                <td class="font-semibold"><?php echo e($arch->title); ?></td>
                                <td><?php if($arch->scope_type === 'individual'): ?><?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['user' => $arch->user,'size' => 'xs','fallback' => 'Individual']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($arch->user),'size' => 'xs','fallback' => 'Individual']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $attributes = $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $component = $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?><?php else: ?> <?php echo e(ucfirst($arch->scope_type)); ?> <?php endif; ?></td>
                                <td><?php echo e($arch->metricLabel()); ?></td>
                                <td class="text-xs" style="color: var(--text-muted);"><?php echo e($arch->period_start->format('M d, Y')); ?> – <?php echo e($arch->period_end->format('M d, Y')); ?></td>
                                <td class="font-semibold"><?php echo e($achVal); ?> / <?php echo e($tgtVal); ?> (<?php echo e($pct); ?>%)</td>
                                <td><span class="crm-badge <?php echo e($arch->status === 'completed' ? 'badge-emerald' : 'badge-slate'); ?>"><?php echo e(ucfirst($arch->status)); ?></span></td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if(auth()->user()->isAdmin()): ?>
<!-- Create Target Modal -->
<div id="create-target-modal" data-crm-modal class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card w-full max-w-xl p-6 max-h-[90vh] overflow-y-auto animate-fade-up">
        <div class="flex items-center justify-between pb-4 border-b crm-border">
            <h3 class="font-display font-bold text-lg">Create Sales Target</h3>
            <button type="button" onclick="window.crmModal.close('create-target-modal')" class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <form method="POST" action="<?php echo e(route('targets.store')); ?>" class="space-y-4 mt-4">
            <?php echo csrf_field(); ?>
            <div>
                <label class="crm-label">Target Title</label>
                <input type="text" name="title" required placeholder="e.g., November Monthly Revenue Quota" class="crm-input">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="crm-label">Target Scope</label>
                    <select name="scope_type" id="target-scope-select" onchange="toggleTargetScopeFields()" class="crm-select" required>
                        <option value="individual">Individual Sales Person</option>
                        <option value="role">All Sales Persons</option>
                        <option value="team">Entire Sales Team</option>
                    </select>
                </div>

                <div id="scope-user-field">
                    <label class="crm-label">Select Team Member</label>
                    <select name="user_id" class="crm-select">
                        <option value="">Choose User...</option>
                        <?php $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $u): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($u->id); ?>"><?php echo e($u->clean_name); ?> · <?php echo e($u->short_role_label); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div id="scope-role-field" class="hidden">
                    <label class="crm-label">Select Role</label>
                    <select name="role_name" class="crm-select">
                        <option value="sales_person">Sales Persons</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="crm-label">Performance Metric</label>
                    <select name="metric" class="crm-select" required>
                        <?php $__currentLoopData = $metrics; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $mKey => $mInfo): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($mKey); ?>"><?php echo e($mInfo['label']); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Target Value</label>
                    <input type="number" step="0.01" min="0.01" name="target_value" required placeholder="e.g., 25 or 50000" class="crm-input">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="crm-label">Period Type</label>
                    <select name="period_type" id="period-type-select" onchange="prefillPeriodDates()" class="crm-select" required>
                        <option value="daily">Daily</option>
                        <option value="weekly">Weekly</option>
                        <option value="monthly" selected>Monthly</option>
                        <option value="custom">Custom</option>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Start Date</label>
                    <input type="date" name="period_start" id="target-start-date" value="<?php echo e(now()->startOfMonth()->toDateString()); ?>" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">End Date</label>
                    <input type="date" name="period_end" id="target-end-date" value="<?php echo e(now()->endOfMonth()->toDateString()); ?>" required class="crm-input">
                </div>
            </div>

            <div>
                <label class="crm-label">Notes (Optional)</label>
                <textarea name="notes" rows="2" class="crm-input" placeholder="Bonus details or coaching focus..."></textarea>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t crm-border">
                <button type="button" onclick="window.crmModal.close('create-target-modal')" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary">Create Target</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Target Modal -->
<div id="edit-target-modal" data-crm-modal class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card w-full max-w-md p-6 animate-fade-up">
        <div class="flex items-center justify-between pb-4 border-b crm-border">
            <h3 class="font-display font-bold text-base">Edit Target (Preserves History)</h3>
            <button type="button" onclick="window.crmModal.close('edit-target-modal')" class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form id="edit-target-form" method="POST" class="space-y-4 mt-4">
            <?php echo csrf_field(); ?>
            <?php echo method_field('PUT'); ?>
            <div>
                <label class="crm-label">Title</label>
                <input type="text" name="title" id="edit-target-title" required class="crm-input">
            </div>
            <div>
                <label class="crm-label">Target Value</label>
                <input type="number" step="0.01" min="0.01" name="target_value" id="edit-target-value" required class="crm-input">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="crm-label">End Date</label>
                    <input type="date" name="period_end" id="edit-target-end" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Status</label>
                    <select name="status" id="edit-target-status" class="crm-select">
                        <option value="active">Active</option>
                        <option value="completed">Completed</option>
                        <option value="archived">Archived</option>
                    </select>
                </div>
            </div>
            <p class="text-[11px] p-2.5 rounded-lg bg-amber-50 dark:bg-amber-950/30 text-amber-800 dark:text-amber-200">
                A snapshot of the current target value and progress will automatically be saved to Target History before saving changes.
            </p>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="window.crmModal.close('edit-target-modal')" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
function toggleTargetScopeFields() {
    const val = document.getElementById('target-scope-select')?.value;
    document.getElementById('scope-user-field')?.classList.toggle('hidden', val !== 'individual');
    document.getElementById('scope-role-field')?.classList.toggle('hidden', val !== 'role');
}
function prefillPeriodDates() {
    const type = document.getElementById('period-type-select')?.value;
    const startEl = document.getElementById('target-start-date');
    const endEl = document.getElementById('target-end-date');
    if (type === 'weekly') {
        startEl.value = "<?php echo e(now()->startOfWeek()->toDateString()); ?>";
        endEl.value = "<?php echo e(now()->endOfWeek()->toDateString()); ?>";
    } else if (type === 'monthly') {
        startEl.value = "<?php echo e(now()->startOfMonth()->toDateString()); ?>";
        endEl.value = "<?php echo e(now()->endOfMonth()->toDateString()); ?>";
    }
}
function openEditTargetModal(id, title, value, endDate, status) {
    document.getElementById('edit-target-form').action = `/targets/${id}`;
    document.getElementById('edit-target-title').value = title;
    document.getElementById('edit-target-value').value = value;
    document.getElementById('edit-target-end').value = endDate;
    document.getElementById('edit-target-status').value = status;
    window.crmModal.open('edit-target-modal');
}
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/targets/index.blade.php ENDPATH**/ ?>