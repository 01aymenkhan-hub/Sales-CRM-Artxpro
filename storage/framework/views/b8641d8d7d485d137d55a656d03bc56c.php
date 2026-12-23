<?php $__env->startSection('title', 'User Management'); ?>
<?php $__env->startSection('header_title', 'Team & User Management'); ?>
<?php $__env->startSection('header_subtitle', 'Manage Meeting Bookers, Closers, timezones, active status & working schedules'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6 animate-fade-up">
    <!-- Filter & Add User Bar -->
    <div class="crm-card p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <form method="GET" action="<?php echo e(route('users.index')); ?>" class="flex flex-wrap items-center gap-2.5 flex-1">
            <div class="relative w-full sm:w-auto sm:flex-1 sm:min-w-[200px]">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"><i data-lucide="search" class="w-4 h-4"></i></span>
                <input type="text" name="search" value="<?php echo e(request('search')); ?>" placeholder="Search name, email, or phone..." class="crm-input !pl-9 text-xs py-2">
            </div>
            <select name="role" class="crm-select !w-auto text-xs py-2">
                <option value="">All Roles</option>
                <?php $__currentLoopData = $roles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $r): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($r->name); ?>" <?php echo e(request('role') === $r->name ? 'selected' : ''); ?>><?php echo e($r->display_name); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
            <select name="status" class="crm-select !w-auto text-xs py-2">
                <option value="">All Status</option>
                <option value="active" <?php echo e(request('status') === 'active' ? 'selected' : ''); ?>>Active</option>
                <option value="inactive" <?php echo e(request('status') === 'inactive' ? 'selected' : ''); ?>>Inactive</option>
            </select>
            <button type="submit" class="btn-primary text-xs py-2">Filter</button>
            <?php if(request()->anyFilled(['search', 'role', 'status'])): ?>
                <a href="<?php echo e(route('users.index')); ?>" class="btn-secondary text-xs py-2">Reset</a>
            <?php endif; ?>
        </form>

        <a href="<?php echo e(route('users.create')); ?>" class="btn-primary text-xs py-2">
            <i data-lucide="user-plus" class="w-4 h-4"></i> Create Team Account
        </a>
    </div>

    <!-- Users Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Team Member</th>
                        <th>Role</th>
                        <th>Location & Timezone</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody data-mobile-load-more="4">
                    <?php $__empty_1 = true; $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $u): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php
                            $rMeta = \App\Models\User::roleBadgeMeta($u->role?->name, $u->name);
                        ?>
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $u,'size' => 'sm']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($u),'size' => 'sm']); ?>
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
                                        <div class="font-display font-bold text-sm"><?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['user' => $u,'size' => 'xs','showRole' => false]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($u),'size' => 'xs','show-role' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(false)]); ?>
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
                                        <div class="text-xs" style="color: var(--text-muted);"><?php echo e($u->email); ?> <?php echo e($u->phone ? '· ' . $u->phone : ''); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><span class="crm-role-pill <?php echo e($rMeta['pill_class']); ?>"><?php echo e($rMeta['label']); ?></span></td>
                            <td class="text-xs">
                                <div class="font-medium"><?php echo e($u->country ?? 'Global'); ?></div>
                                <div class="text-[11px]" style="color: var(--text-muted);"><?php echo e($u->timezone ?? 'UTC'); ?></div>
                            </td>
                            <td>
                                <span class="crm-badge <?php echo e($u->status === 'active' ? 'badge-emerald' : 'badge-rose'); ?>"><?php echo e(ucfirst($u->status)); ?></span>
                            </td>
                            <td class="text-xs" style="color: var(--text-muted);"><?php echo e($u->last_login_at ? $u->last_login_at->diffForHumans() : 'Never'); ?></td>
                            <td class="text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="<?php echo e(route('performance.index', ['user_id' => $u->id])); ?>" class="btn-secondary text-xs py-1 px-2.5" title="View Performance">
                                        <i data-lucide="activity" class="w-3.5 h-3.5 text-[#365CF5]"></i>
                                    </a>
                                    <a href="<?php echo e(route('users.edit', $u->id)); ?>" class="btn-secondary text-xs py-1 px-3">
                                        <?php echo e($u->hasWorkingSchedule() ? 'Edit & Schedule' : 'Edit'); ?>

                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr><td colspan="6" class="text-center py-10 text-sm" style="color: var(--text-muted);">No users found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if($users->hasPages()): ?>
            <div class="p-4 border-t crm-border"><?php echo e($users->links()); ?></div>
        <?php endif; ?>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/users/index.blade.php ENDPATH**/ ?>