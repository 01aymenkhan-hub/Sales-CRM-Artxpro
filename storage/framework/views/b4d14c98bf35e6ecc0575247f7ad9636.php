<?php $__env->startSection('title', 'Company Leaderboard'); ?>
<?php $__env->startSection('header_title', 'Performance Leaderboard'); ?>
<?php $__env->startSection('header_subtitle', 'Unified Sales Team Rankings based on verified revenue, won deals & meetings'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6 animate-fade-up">
    <!-- Board Switcher & Period Filter Bar -->
    <div class="crm-filter-panel p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl crm-subtle border crm-border self-start text-xs font-bold" style="color: var(--text-primary);">
            <i data-lucide="trophy" class="w-4 h-4 text-amber-500"></i>
            <span>Day-Shift Sales Team Leaderboard</span>
        </div>

        <!-- Period Filters + Admin Snapshot -->
        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="<?php echo e(route('leaderboard.index')); ?>" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="board" value="<?php echo e($board); ?>">
                <select name="period" onchange="if(this.value !== 'custom') this.form.submit(); else document.getElementById('custom-dates-lb').classList.remove('hidden');" class="crm-select !w-auto text-xs py-2">
                    <option value="weekly" <?php echo e($period === 'weekly' ? 'selected' : ''); ?>>This Week</option>
                    <option value="monthly" <?php echo e($period === 'monthly' ? 'selected' : ''); ?>>This Month</option>
                    <option value="previous_month" <?php echo e($period === 'previous_month' ? 'selected' : ''); ?>>Previous Month</option>
                    <option value="custom" <?php echo e($period === 'custom' ? 'selected' : ''); ?>>Custom Range</option>
                </select>
                <div id="custom-dates-lb" class="flex items-center gap-1.5 <?php echo e($period === 'custom' ? '' : 'hidden'); ?>">
                    <input type="date" name="start_date" value="<?php echo e(request('start_date', $start->toDateString())); ?>" class="crm-input !w-auto text-xs py-1.5">
                    <span class="text-xs" style="color: var(--text-muted);">to</span>
                    <input type="date" name="end_date" value="<?php echo e(request('end_date', $end->toDateString())); ?>" class="crm-input !w-auto text-xs py-1.5">
                    <button type="submit" class="btn-primary text-xs py-1.5 px-3">Apply</button>
                </div>
            </form>

            <?php if(auth()->user()->isAdmin()): ?>
                <form method="POST" action="<?php echo e(route('leaderboard.snapshot')); ?>" class="inline">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="period_type" value="<?php echo e($period === 'weekly' ? 'weekly' : 'monthly'); ?>">
                    <button type="submit" class="btn-secondary text-xs py-2" title="Record official period snapshot">
                        <i data-lucide="camera" class="w-3.5 h-3.5 text-amber-500"></i> Capture Snapshot
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Period Banner + Current User Standing -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-1">
        <div class="flex items-center gap-2 text-xs font-semibold" style="color: var(--text-secondary);">
            <i data-lucide="calendar" class="w-4 h-4 text-[#365CF5]"></i>
            <span>Ranking Window: <strong style="color: var(--text-primary);"><?php echo e($periodLabel); ?></strong></span>
            <?php if($board === 'overall'): ?>
                <span class="crm-badge badge-purple ml-1">Normalized Role Performance Score</span>
            <?php endif; ?>
        </div>
        <?php if($myEntry): ?>
            <div class="inline-flex items-center gap-2.5 px-3.5 py-1.5 rounded-full text-xs font-semibold gam-standing-pill">
                <i data-lucide="user-check" class="w-3.5 h-3.5"></i>
                <span>Your Standing: <strong>#<?php echo e($myEntry['rank']); ?></strong> · <?php echo e($myEntry['primary_metric_value']); ?></span>
            </div>
        <?php endif; ?>
    </div>

    <!-- Top-3 Podium Showcase -->
    <?php if($podium->isNotEmpty()): ?>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-3 sm:gap-5 items-end pt-2">
            <?php
                // Visual order: #2 (left md:order-1), #1 (top mobile / center md:order-2), #3 (right md:order-3)
                $podiumOrder = collect([
                    $podium->get(1),
                    $podium->get(0),
                    $podium->get(2),
                ])->filter();
            ?>
            <?php $__currentLoopData = $podiumOrder; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $entry): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php
                    $isFirst = $entry['rank'] === 1;
                    $tierName = match($entry['rank']) {
                        1 => 'gold',
                        2 => 'silver',
                        default => 'bronze',
                    };
                    $orderClass = $entry['rank'] === 1
                        ? 'col-span-2 order-first md:col-span-1 md:order-2'
                        : ($entry['rank'] === 2 ? 'col-span-1 order-2 md:order-1' : 'col-span-1 order-3 md:order-3');
                    $roleMeta = \App\Models\User::roleBadgeMeta($entry['role_key'] ?? null, $entry['name']);
                    $cleanPodiumName = \App\Models\User::stripRoleSuffix($entry['name']) ?: $entry['name'];
                ?>
                <div class="<?php echo e($orderClass); ?> crm-card crm-card-hover p-4 sm:p-6 text-center relative overflow-hidden <?php echo e($isFirst ? 'gam-score-hero md:-translate-y-3 border-amber-400/50 ring-1 ring-amber-400/30' : 'gam-progress-surface'); ?> <?php echo e($entry['user_id'] === auth()->id() ? 'ring-2 ring-emerald-500' : ''); ?>">
                    <?php if($isFirst): ?>
                        <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-amber-400 via-yellow-300 to-amber-500"></div>
                    <?php endif; ?>
                    <div class="flex justify-center mb-2">
                        <?php if (isset($component)) { $__componentOriginalc4da25995bc2345c3d0545a43e6f1aa3 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalc4da25995bc2345c3d0545a43e6f1aa3 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.metal-badge','data' => ['tier' => $tierName,'label' => $isFirst ? 'RANK #1' : ('RANK #' . $entry['rank']),'icon' => $isFirst ? 'crown' : 'medal','size' => $isFirst ? 52 : 44]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('metal-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['tier' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($tierName),'label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($isFirst ? 'RANK #1' : ('RANK #' . $entry['rank'])),'icon' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($isFirst ? 'crown' : 'medal'),'size' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($isFirst ? 52 : 44)]); ?>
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
                    </div>
                    <div class="flex justify-center mb-2.5">
                        <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $entry['user'],'size' => $isFirst ? 'xl' : 'lg','ring' => true]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($entry['user']),'size' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($isFirst ? 'xl' : 'lg'),'ring' => true]); ?>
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
                    </div>
                    <h3 class="font-display font-bold text-sm sm:text-base truncate" style="color: var(--text-primary);"><?php echo e($cleanPodiumName); ?></h3>
                    <div class="mt-1 flex justify-center">
                        <span class="crm-role-pill crm-role-pill--xs <?php echo e($roleMeta['pill_class']); ?>"><?php echo e($roleMeta['label']); ?></span>
                    </div>

                    <div class="mt-4 pt-4 border-t crm-border grid grid-cols-2 gap-2 text-center">
                        <div>
                            <div class="text-[11px]" style="color: var(--text-muted);">Index</div>
                            <div class="font-display font-extrabold text-xl gam-accent-text" data-countup="<?php echo e($entry['performance_score']); ?>"><?php echo e($entry['performance_score']); ?></div>
                        </div>
                        <div>
                            <div class="text-[11px]" style="color: var(--text-muted);"><?php echo e($entry['primary_metric_label']); ?></div>
                            <div class="font-display font-extrabold text-lg" style="color: var(--text-primary);"><?php echo e($entry['primary_metric_value']); ?></div>
                        </div>
                    </div>
                    <div class="text-[11px] mt-2" style="color: var(--text-muted);"><?php echo e($entry['secondary_metric_value']); ?> · <?php echo e($entry['target_completion_pct']); ?>% target</div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php endif; ?>

    <!-- Full Verified Rankings (Mobile Card View + Desktop Table) -->
    <div class="crm-card overflow-hidden">
        <div class="p-4 border-b crm-border flex flex-col sm:flex-row sm:items-center justify-between gap-1.5">
            <h2 class="font-display font-bold text-sm" style="color: var(--text-primary);">Complete Rankings (<?php echo e($entries->count()); ?> Active Members)</h2>
            <span class="text-[11px]" style="color: var(--text-muted);">Only verified meetings &amp; Admin-approved deals count</span>
        </div>

        <!-- Mobile Card List (< md): Zero overlap between role pill and score -->
        <div class="md:hidden divide-y crm-border" data-mobile-load-more="4">
            <?php $__empty_1 = true; $__currentLoopData = $entries; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <?php
                    $isMe = $row['user_id'] === auth()->id();
                    $rMeta = \App\Models\User::roleBadgeMeta($row['role_key'] ?? null, $row['name']);
                    $cleanRowName = \App\Models\User::stripRoleSuffix($row['name']) ?: $row['name'];
                ?>
                <div class="p-3.5 flex items-center gap-3 <?php echo e($isMe ? 'gam-me-row' : ''); ?>">
                    <span class="w-8 h-8 rounded-xl flex-shrink-0 inline-flex items-center justify-center font-display font-extrabold text-xs
                        <?php echo e($row['rank'] === 1 ? 'bg-amber-400/20 text-amber-600 dark:text-amber-300' : ($row['rank'] === 2 ? 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200' : ($row['rank'] === 3 ? 'bg-orange-400/20 text-orange-600 dark:text-orange-300' : 'crm-subtle'))); ?>">
                        #<?php echo e($row['rank']); ?>

                    </span>
                    <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $row['user'],'size' => 'sm']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($row['user']),'size' => 'sm']); ?>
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
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="font-display font-bold text-sm truncate" style="color: var(--text-primary);"><?php echo e($cleanRowName); ?></span>
                            <span class="crm-role-pill crm-role-pill--xs <?php echo e($rMeta['pill_class']); ?>"><?php echo e($rMeta['label']); ?></span>
                            <?php if($isMe): ?><span class="crm-badge badge-blue !text-[9px] !py-0 !px-1.5">You</span><?php endif; ?>
                        </div>
                        <div class="text-[11px] mt-0.5 truncate" style="color: var(--text-muted);">
                            <?php echo e($row['primary_metric_label']); ?>: <?php echo e($row['primary_metric_value']); ?> · Target <?php echo e($row['target_completion_pct']); ?>%
                        </div>
                    </div>
                    <div class="text-right flex-shrink-0 pl-1">
                        <div class="font-display font-extrabold text-sm gam-accent-text whitespace-nowrap"><?php echo e($row['performance_score']); ?></div>
                        <div class="text-[10px]" style="color: var(--text-muted);">index</div>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <div data-load-more-empty class="p-8 text-center text-xs" style="color: var(--text-muted);">No active Sales Persons to rank for this period.</div>
            <?php endif; ?>
        </div>

        <div class="hidden md:block overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th class="w-20">Rank</th>
                        <th>Team Member</th>
                        <th>Role</th>
                        <th>Verified Performance</th>
                        <th>Target Achievement</th>
                        <th class="text-right">Score</th>
                        <th class="text-right">Movement</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $entries; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php
                            $isMe = $row['user_id'] === auth()->id();
                            $rMeta = \App\Models\User::roleBadgeMeta($row['role_key'] ?? null, $row['name']);
                            $cleanRowName = \App\Models\User::stripRoleSuffix($row['name']) ?: $row['name'];
                        ?>
                        <tr class="<?php echo e($isMe ? 'gam-me-row' : ''); ?>">
                            <td>
                                <span class="w-8 h-8 rounded-xl inline-flex items-center justify-center font-display font-extrabold text-xs
                                    <?php echo e($row['rank'] === 1 ? 'bg-amber-400/20 text-amber-600 dark:text-amber-300' : ($row['rank'] === 2 ? 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200' : ($row['rank'] === 3 ? 'bg-orange-400/20 text-orange-600 dark:text-orange-300' : 'crm-subtle'))); ?>">
                                    #<?php echo e($row['rank']); ?>

                                </span>
                            </td>
                            <td>
                                <div class="flex items-center gap-3">
                                    <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $row['user'],'size' => 'sm']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($row['user']),'size' => 'sm']); ?>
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
                                        <div class="font-semibold text-sm flex items-center gap-2" style="color: var(--text-primary);">
                                            <span><?php echo e($cleanRowName); ?></span>
                                            <?php if($isMe): ?><span class="crm-badge badge-blue text-[10px]">You</span><?php endif; ?>
                                        </div>
                                        <div class="text-[11px]" style="color: var(--text-muted);"><?php echo e($row['user']->country ?? 'Global'); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="crm-role-pill <?php echo e($rMeta['pill_class']); ?>"><?php echo e($rMeta['label']); ?></span>
                            </td>
                            <td>
                                <div class="font-semibold text-sm" style="color: var(--text-primary);"><?php echo e($row['primary_metric_label']); ?>: <?php echo e($row['primary_metric_value']); ?></div>
                                <div class="text-xs" style="color: var(--text-muted);"><?php echo e($row['secondary_metric_value']); ?></div>
                            </td>
                            <td class="min-w-[160px]">
                                <div class="flex items-center justify-between text-xs mb-1">
                                    <span class="font-semibold"><?php echo e($row['target_completion_pct']); ?>%</span>
                                </div>
                                <div class="gam-bar-track !h-2">
                                    <div class="gam-bar-fill <?php echo e($row['target_completion_pct'] >= 100 ? 'bg-emerald-500' : ''); ?>"
                                         data-progress-width="<?php echo e(min(100, $row['target_completion_pct'])); ?>%"></div>
                                </div>
                            </td>
                            <td class="text-right">
                                <span class="font-display font-extrabold text-base gam-accent-text"><?php echo e($row['performance_score']); ?></span>
                            </td>
                            <td class="text-right">
                                <?php if($row['rank_change'] > 0): ?>
                                    <span class="crm-badge badge-emerald"><i data-lucide="arrow-up-right" class="w-3 h-3"></i> +<?php echo e($row['rank_change']); ?></span>
                                <?php elseif($row['rank_change'] < 0): ?>
                                    <span class="crm-badge badge-rose"><i data-lucide="arrow-down-right" class="w-3 h-3"></i> <?php echo e($row['rank_change']); ?></span>
                                <?php else: ?>
                                    <span class="crm-badge badge-slate"><i data-lucide="minus" class="w-3 h-3"></i> 0</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="7" class="text-center py-10 text-sm" style="color: var(--text-muted);">No active Sales Persons to rank for this period.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Historical Snapshots Archive -->
    <?php if($historicalSnapshots->isNotEmpty()): ?>
        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Historical Leaderboard Snapshots</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Recorded top-3 podium finishers from past periods</p>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4" data-mobile-load-more="3">
                <?php $__currentLoopData = $historicalSnapshots; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $groupKey => $snaps): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php $first = $snaps->first(); ?>
                    <div class="p-4 rounded-xl crm-subtle border crm-border">
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-xs font-bold uppercase tracking-wider text-[#365CF5]"><?php echo e(ucfirst($first->period_type)); ?> Snapshot</span>
                            <span class="text-xs" style="color: var(--text-muted);"><?php echo e($first->period_start->format('M d')); ?> – <?php echo e($first->period_end->format('M d, Y')); ?></span>
                        </div>
                        <div class="space-y-2">
                            <?php $__currentLoopData = $snaps; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $snap): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <div class="flex items-center gap-2 min-w-0 flex-1">
                                        <span class="font-bold w-5 flex-shrink-0">#<?php echo e($snap->rank_position); ?></span>
                                        <?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['user' => $snap->user,'size' => 'xs','fallback' => 'User']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($snap->user),'size' => 'xs','fallback' => 'User']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $attributes = $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $component = $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?>
                                    </div>
                                    <span class="font-bold text-[#365CF5] flex-shrink-0"><?php echo e($snap->performance_score); ?></span>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/leaderboard/index.blade.php ENDPATH**/ ?>