<?php $__env->startSection('title', 'Achievements & Badges'); ?>
<?php $__env->startSection('header_title', 'Achievements & Milestones'); ?>
<?php $__env->startSection('header_subtitle', 'Automatically unlocked badges awarded strictly for verified CRM milestones'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6 animate-fade-up">
    <!-- Summary Progress Banner -->
    <?php
        $achTotal = max(1, (int) ($showcase['total_count'] ?? 1));
        $achPct = round(((int) ($showcase['unlocked_count'] ?? 0) / $achTotal) * 100, 1);
    ?>
    <div class="crm-card gam-score-hero p-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-5">
            <div class="flex items-center gap-4">
                <?php if (isset($component)) { $__componentOriginal9640757c23392f87fb26a161b7c70e5c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9640757c23392f87fb26a161b7c70e5c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.crm-emblem','data' => ['size' => 74,'variant' => 'gold']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('crm-emblem'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['size' => 74,'variant' => 'gold']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9640757c23392f87fb26a161b7c70e5c)): ?>
<?php $attributes = $__attributesOriginal9640757c23392f87fb26a161b7c70e5c; ?>
<?php unset($__attributesOriginal9640757c23392f87fb26a161b7c70e5c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9640757c23392f87fb26a161b7c70e5c)): ?>
<?php $component = $__componentOriginal9640757c23392f87fb26a161b7c70e5c; ?>
<?php unset($__componentOriginal9640757c23392f87fb26a161b7c70e5c); ?>
<?php endif; ?>
                <div>
                    <span class="text-[11px] font-bold uppercase tracking-widest text-amber-500">Milestone Recognition</span>
                    <h2 class="font-display font-extrabold text-2xl mt-0.5" style="color: var(--text-primary);"><?php echo e($showcase['unlocked_count']); ?> of <?php echo e($showcase['total_count']); ?> Milestones Unlocked</h2>
                    <p class="text-xs mt-1" style="color: var(--text-secondary);">Point-free badges unlock automatically from verified meetings, targets, and payment-verified deals.</p>
                </div>
            </div>
            <div class="flex items-center gap-4">
                <?php if (isset($component)) { $__componentOriginal404e27db8aef630c99d205088e5de897 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal404e27db8aef630c99d205088e5de897 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.segmented-ring','data' => ['percentage' => $achPct,'size' => 112,'topLabel' => 'Earned','accent' => 'gold']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('segmented-ring'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['percentage' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($achPct),'size' => 112,'topLabel' => 'Earned','accent' => 'gold']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal404e27db8aef630c99d205088e5de897)): ?>
<?php $attributes = $__attributesOriginal404e27db8aef630c99d205088e5de897; ?>
<?php unset($__attributesOriginal404e27db8aef630c99d205088e5de897); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal404e27db8aef630c99d205088e5de897)): ?>
<?php $component = $__componentOriginal404e27db8aef630c99d205088e5de897; ?>
<?php unset($__componentOriginal404e27db8aef630c99d205088e5de897); ?>
<?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Achievements Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php $__currentLoopData = $showcase['items']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <?php
                $ach = $item['achievement'];
                $unlocked = $item['unlocked'];
                $inProg = !$unlocked && ($item['current_value'] ?? 0) > 0;
            ?>
            <div class="crm-card crm-card-hover p-5 flex flex-col justify-between <?php echo e($unlocked ? 'gam-progress-surface border-amber-400/50' : ''); ?>">
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <?php if (isset($component)) { $__componentOriginalc4da25995bc2345c3d0545a43e6f1aa3 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalc4da25995bc2345c3d0545a43e6f1aa3 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.metal-badge','data' => ['tier' => $unlocked ? ($ach->color ?: 'gold') : 'silver','label' => $unlocked ? 'EARNED' : ($inProg ? 'ACTIVE' : 'LOCKED'),'icon' => $ach->icon ?: 'trophy','size' => 56,'locked' => !$unlocked]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('metal-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['tier' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($unlocked ? ($ach->color ?: 'gold') : 'silver'),'label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($unlocked ? 'EARNED' : ($inProg ? 'ACTIVE' : 'LOCKED')),'icon' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($ach->icon ?: 'trophy'),'size' => 56,'locked' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(!$unlocked)]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalc4da25995bc2345c3d0545a43e6f1aa3)): ?>
<?php $attributes = $__attributesOriginalc4da25995bc2345c3d0545a43e6f1aa3; ?>
<?php unset($__attributesOriginalc4da25995bc2345c3d0545a43e6f1aa3); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalc4da25995bc2345c3d0545a43e6f1aa3)): ?>
<?php $component = $__componentOriginalc4da25995bc2345c3d0545a43e6f1aa3; ?>
<?php unset($__componentOriginalc4da25995bc2345c3d0545a43e6f1aa3); ?>
<?php endif; ?>
                        <div class="flex items-center gap-1.5 flex-wrap justify-end">
                            <span class="crm-badge <?php echo e($unlocked ? 'badge-emerald' : ($inProg ? 'badge-amber' : 'badge-slate')); ?>">
                                <?php if($unlocked): ?>
                                    <i data-lucide="check" class="w-3 h-3"></i> Earned
                                <?php elseif($inProg): ?>
                                    <i data-lucide="loader" class="w-3 h-3"></i> In Progress
                                <?php else: ?>
                                    <i data-lucide="lock" class="w-3 h-3"></i> Locked
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>

                    <h3 class="font-display font-bold text-base mt-3.5" style="color: var(--text-primary);"><?php echo e($ach->title); ?></h3>
                    <p class="text-xs mt-1 leading-relaxed" style="color: var(--text-secondary);"><?php echo e($ach->description); ?></p>
                    <?php if($ach->profile_title || $ach->reward_label): ?>
                        <div class="flex flex-wrap gap-1.5 mt-2.5">
                            <?php if($ach->profile_title): ?>
                                <span class="crm-badge badge-purple !text-[10px]">Title: <?php echo e($ach->profile_title); ?></span>
                            <?php endif; ?>
                            <?php if($ach->reward_label): ?>
                                <span class="crm-badge badge-teal !text-[10px]">Reward: <?php echo e($ach->reward_label); ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="mt-4 pt-3.5 border-t crm-border">
                    <div class="flex items-center justify-between text-xs mb-2">
                        <span style="color: var(--text-muted);">
                            <?php if($unlocked): ?>
                                Earned <?php echo e($item['unlocked_at']->format('M d, Y')); ?>

                            <?php else: ?>
                                <?php echo e(number_format($item['current_value'], 0)); ?> of <?php echo e(number_format($item['threshold_value'], 0)); ?> · <?php echo e(number_format(max(0, $item['threshold_value'] - $item['current_value']), 0)); ?> to unlock
                            <?php endif; ?>
                        </span>
                        <span class="font-bold <?php echo e($unlocked ? 'text-emerald-500' : 'gam-accent-text'); ?>"><?php echo e($item['progress_pct']); ?>%</span>
                    </div>
                    <div class="gam-bar-track">
                        <div class="gam-bar-fill" data-progress-width="<?php echo e($item['progress_pct']); ?>%"></div>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>

    <!-- Recent Team Unlocks -->
    <div class="crm-card p-5">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-display font-bold text-base">Recent Company-Wide Unlocks</h2>
            <a href="<?php echo e(route('team_hub.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">Team Hub &rarr;</a>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
            <?php $__empty_1 = true; $__currentLoopData = $recentTeamUnlocks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ua): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <div class="p-3.5 rounded-xl crm-subtle border crm-border flex items-center gap-3">
                    <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $ua->user,'size' => 'sm']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($ua->user),'size' => 'sm']); ?>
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
                    <div class="min-w-0 flex-1">
                        <div class="text-xs font-bold truncate" style="color: var(--text-primary);"><?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['user' => $ua->user,'size' => 'xs']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($ua->user),'size' => 'xs']); ?>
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
                        <div class="text-[11px] truncate text-[#365CF5] font-semibold"><?php echo e($ua->achievement?->title); ?></div>
                        <div class="text-[10px]" style="color: var(--text-muted);"><?php echo e($ua->unlocked_at->diffForHumans()); ?></div>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <p class="text-xs col-span-full text-center py-6" style="color: var(--text-muted);">No achievements unlocked across the team yet.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Admin Rule Management -->
    <?php if(auth()->user()->isAdmin() && $allRules->isNotEmpty()): ?>
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border">
                <h2 class="font-display font-bold text-sm">Admin: Achievement Rules & Thresholds</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Achievement</th>
                            <th>Category</th>
                            <th>Threshold</th>
                            <th>Active</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__currentLoopData = $allRules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rule): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <tr>
                                <form method="POST" action="<?php echo e(route('achievements.rule.update', $rule->id)); ?>">
                                    <?php echo csrf_field(); ?>
                                    <?php echo method_field('PUT'); ?>
                                    <td>
                                        <input type="text" name="title" value="<?php echo e($rule->title); ?>" class="crm-input text-xs py-1.5 mb-1">
                                        <input type="text" name="description" value="<?php echo e($rule->description); ?>" class="crm-input text-[11px] py-1">
                                    </td>
                                    <td><span class="crm-badge badge-slate"><?php echo e(ucfirst($rule->category)); ?></span></td>
                                    <td><input type="number" step="0.01" min="1" name="threshold_value" value="<?php echo e($rule->threshold_value); ?>" class="crm-input !w-28 text-xs py-1.5"></td>
                                    <td>
                                        <input type="checkbox" name="is_active" value="1" <?php echo e($rule->is_active ? 'checked' : ''); ?> class="rounded text-[#365CF5]">
                                    </td>
                                    <td class="text-right">
                                        <button type="submit" class="btn-secondary text-xs py-1.5 px-3">Save</button>
                                    </td>
                                </form>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/achievements/index.blade.php ENDPATH**/ ?>