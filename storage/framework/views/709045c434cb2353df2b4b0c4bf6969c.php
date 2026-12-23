<?php $__env->startSection('title', 'My Profile'); ?>
<?php $__env->startSection('header_title', 'My Account & Preferences'); ?>
<?php $__env->startSection('header_subtitle', 'Update your profile photo, timezone, password & saved Light / Dark theme'); ?>

<?php $__env->startSection('content'); ?>
<div class="max-w-3xl mx-auto space-y-6 animate-fade-up">
    <div class="crm-card p-6 sm:p-8">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-5 pb-6 border-b crm-border mb-6">
            <div class="flex items-center gap-5">
                <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $user,'size' => 'xl','ring' => true]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($user),'size' => 'xl','ring' => true]); ?>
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
                    <h2 class="font-display font-extrabold text-xl"><?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['user' => $user,'size' => 'sm']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($user),'size' => 'sm']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $attributes = $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $component = $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?></h2>
                    <div class="flex flex-wrap items-center gap-2 mt-1">
                        <span class="crm-badge badge-blue"><?php echo e($user->role?->display_name); ?></span>
                        <span class="crm-badge badge-emerald"><?php echo e(ucfirst($user->status)); ?></span>
                        <span class="text-xs" style="color: var(--text-muted);">Member since <?php echo e($user->created_at->format('M Y')); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <form action="<?php echo e(route('profile.update')); ?>" method="POST" enctype="multipart/form-data" class="space-y-5">
            <?php echo csrf_field(); ?>
            <?php echo method_field('PUT'); ?>

            <div class="p-4 rounded-xl crm-subtle border crm-border">
                <label for="avatar" class="crm-label">Profile Photo (Displayed on Leaderboards, Team Hub & Profile)</label>
                <input type="file" name="avatar" id="avatar" accept="image/png,image/jpeg,image/webp" class="crm-input text-xs py-1.5">
                <span class="text-[11px] block mt-1" style="color: var(--text-muted);">JPG, PNG, or WebP up to 3 MB.</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="name" class="crm-label">Full Name <span class="text-rose-500">*</span></label>
                    <input type="text" id="name" name="name" value="<?php echo e(old('name', $user->name)); ?>" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Work Email (Read-only)</label>
                    <input type="email" value="<?php echo e($user->email); ?>" disabled class="crm-input opacity-70 cursor-not-allowed">
                </div>
                <div>
                    <label for="phone" class="crm-label">Phone Number</label>
                    <input type="text" id="phone" name="phone" value="<?php echo e(old('phone', $user->phone)); ?>" class="crm-input">
                </div>
                <div>
                    <label for="country" class="crm-label">Country <span class="text-rose-500">*</span></label>
                    <input type="text" id="country" name="country" value="<?php echo e(old('country', $user->country)); ?>" required class="crm-input">
                </div>
                <div>
                    <label for="timezone" class="crm-label">IANA Timezone <span class="text-rose-500">*</span></label>
                    <select id="timezone" name="timezone" required class="crm-select">
                        <?php echo $__env->make('partials.timezone-options', ['selected' => old('timezone', $user->timezone)], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    </select>
                </div>
                <div>
                    <label for="theme_preference" class="crm-label">Saved Theme Preference</label>
                    <select id="theme_preference" name="theme_preference" class="crm-select">
                        <option value="light" <?php echo e(old('theme_preference', $user->theme_preference) === 'light' ? 'selected' : ''); ?>>Light Theme (Default)</option>
                        <option value="dark" <?php echo e(old('theme_preference', $user->theme_preference) === 'dark' ? 'selected' : ''); ?>>Dark Theme</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-4 border-t crm-border">
                <div>
                    <label for="password" class="crm-label">New Password (Optional)</label>
                    <div class="relative">
                        <input type="password" id="password" name="password" autocomplete="new-password" placeholder="Min 8 characters" class="crm-input !pr-10">
                        <button type="button" data-password-toggle="password" aria-label="Show password" aria-pressed="false" title="Show password"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors">
                            <i data-lucide="eye" data-eye-show class="w-4 h-4"></i>
                            <i data-lucide="eye-off" data-eye-hide class="w-4 h-4 hidden"></i>
                        </button>
                    </div>
                </div>
                <div>
                    <label for="password_confirmation" class="crm-label">Confirm New Password</label>
                    <div class="relative">
                        <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" placeholder="••••••••" class="crm-input !pr-10">
                        <button type="button" data-password-toggle="password_confirmation" aria-label="Show password" aria-pressed="false" title="Show password"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors">
                            <i data-lucide="eye" data-eye-show class="w-4 h-4"></i>
                            <i data-lucide="eye-off" data-eye-hide class="w-4 h-4 hidden"></i>
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex justify-end pt-3 border-t crm-border">
                <button type="submit" class="btn-primary">
                    <i data-lucide="save" class="w-4 h-4"></i> Save Profile Changes
                </button>
            </div>
        </form>
    </div>

    <!-- Assigned Working Schedule & Holidays (Meeting Bookers & Closers) -->
    <?php if($user->hasWorkingSchedule() && isset($schedules) && $schedules->isNotEmpty()): ?>
        <div class="crm-card p-6 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b crm-border">
                <div>
                    <h3 class="font-display font-bold text-sm flex items-center gap-2">
                        <i data-lucide="calendar-clock" class="w-4 h-4 text-[#365CF5]"></i>
                        My Working Schedule (<?php echo e($user->timezone); ?>)
                    </h3>
                    <p class="text-xs mt-0.5" style="color: var(--text-muted);">
                        Configured by Admin / Sales Head in Team &amp; User Management.
                    </p>
                </div>
                <span class="crm-badge <?php echo e($user->isAdmin() ? 'badge-blue' : 'badge-emerald'); ?> self-start sm:self-auto">
                    <?php echo e($user->isAdmin() ? 'Sales Head Day Shift' : 'Sales Person Day Shift'); ?>

                </span>
            </div>

            <?php $dayNames = \App\Models\UserWorkingSchedule::DAY_NAMES; ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <?php $__currentLoopData = $schedules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sched): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <div class="flex items-center justify-between px-3.5 py-2.5 rounded-xl crm-subtle border crm-border text-xs">
                        <span class="font-display font-bold"><?php echo e($dayNames[$sched->day_of_week] ?? 'Day ' . $sched->day_of_week); ?></span>
                        <?php if($sched->is_working_day): ?>
                            <div class="text-right">
                                <span class="font-semibold text-[#365CF5]">
                                    <?php echo e(substr((string) $sched->start_time, 0, 5)); ?> – <?php echo e(substr((string) $sched->end_time, 0, 5)); ?>

                                </span>
                                <?php if($sched->break_start_time && $sched->break_end_time): ?>
                                    <div class="text-[10.5px]" style="color: var(--text-muted);">
                                        Break <?php echo e(substr((string) $sched->break_start_time, 0, 5)); ?>–<?php echo e(substr((string) $sched->break_end_time, 0, 5)); ?>

                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <span class="crm-badge badge-rose">Day Off</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>

            <?php if(isset($overrides) && $overrides->isNotEmpty()): ?>
                <div class="pt-3 border-t crm-border space-y-2">
                    <div class="text-xs font-display font-bold">Scheduled Holidays &amp; Overrides</div>
                    <?php $__currentLoopData = $overrides->take(5); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ov): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="flex items-center justify-between px-3 py-2 rounded-xl crm-subtle border crm-border text-xs">
                            <span class="font-mono font-bold"><?php echo e(\Carbon\Carbon::parse($ov->date)->format('M d, Y')); ?></span>
                            <div class="flex items-center gap-2">
                                <span class="crm-badge <?php echo e($ov->is_available ? 'badge-emerald' : 'badge-rose'); ?>">
                                    <?php echo e($ov->is_available ? 'Custom Hours' : 'Holiday / Off'); ?>

                                </span>
                                <?php if($ov->reason): ?>
                                    <span style="color: var(--text-muted);"><?php echo e($ov->reason); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Quick Link to Personal Notification Preferences, Sound & Browser Push -->
    <div class="crm-card p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-[#365CF5]/12 text-[#365CF5] flex items-center justify-center flex-shrink-0">
                <i data-lucide="bell-ring" class="w-5 h-5"></i>
            </div>
            <div>
                <h3 class="font-display font-bold text-sm">Notification Preferences, Sound &amp; Browser Push</h3>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">
                    Manage your personal in-app toast alerts, Slack-like chime volume, desktop push subscriptions, categories &amp; quiet hours.
                </p>
            </div>
        </div>
        <a href="<?php echo e(route('notifications.settings')); ?>" class="btn-secondary text-xs flex-shrink-0">
            Notification Settings &rarr;
        </a>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/profile/index.blade.php ENDPATH**/ ?>