<?php $__env->startSection('title', 'Team Hub'); ?>
<?php $__env->startSection('header_title', 'Sales Team Hub'); ?>
<?php $__env->startSection('header_subtitle', 'Company highlights, top performers, monthly winners, achievements & official updates'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6 animate-fade-up">
    <!-- Weekly & Monthly Spotlights Banner -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <!-- Weekly Top Sales Person -->
        <div class="crm-card p-5 bg-gradient-to-br from-[#0F1A38] to-[#134E4A] text-white border-0">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold uppercase tracking-widest text-teal-300">Weekly Top Sales Person</span>
                <i data-lucide="trophy" class="w-5 h-5 text-amber-300"></i>
            </div>
            <?php if($topWeeklySalesPerson): ?>
                <div class="flex items-center gap-3 mt-4">
                    <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $topWeeklySalesPerson['user'],'size' => 'lg','ring' => true]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($topWeeklySalesPerson['user']),'size' => 'lg','ring' => true]); ?>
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
                    <div class="min-w-0">
                        <div class="font-display font-bold text-lg truncate"><?php echo e($topWeeklySalesPerson['name']); ?></div>
                        <div class="text-xs text-teal-100/90"><?php echo e($topWeeklySalesPerson['primary_metric_label']); ?>: <strong><?php echo e($topWeeklySalesPerson['primary_metric_value']); ?></strong></div>
                    </div>
                </div>
            <?php else: ?>
                <p class="text-xs text-teal-100/80 mt-4">Standings update automatically as deals &amp; meetings close.</p>
            <?php endif; ?>
        </div>

        <!-- Monthly Champion -->
        <div class="crm-card p-5 bg-gradient-to-br from-[#172554] to-[#2748D6] text-white border-0">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold uppercase tracking-widest text-amber-300">Monthly Champion</span>
                <i data-lucide="crown" class="w-5 h-5 text-amber-300"></i>
            </div>
            <div class="mt-4 flex items-center justify-between p-3 rounded-xl bg-white/10 text-xs">
                <span class="text-blue-100">Latest Official Champion</span>
                <strong class="truncate ml-2 text-sm"><?php echo e($monthlyChampion?->user?->clean_name ?? 'In Progress'); ?></strong>
            </div>
        </div>
    </div>

    <!-- Main Two-Column Hub Layout -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left 7 cols: Announcements, Recognition Posts & Updates -->
        <div class="lg:col-span-7 space-y-5">
            <?php if(auth()->user()->isAdmin()): ?>
                <div class="crm-card p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="font-display font-bold text-base flex items-center gap-2">
                            <i data-lucide="megaphone" class="w-4 h-4 text-[#365CF5]"></i> Post to Team Hub
                        </h2>
                        <span class="text-[11px]" style="color: var(--text-muted);">Admin Announcement & Recognition</span>
                    </div>
                    <form method="POST" action="<?php echo e(route('team_hub.announcements.store')); ?>" class="space-y-3">
                        <?php echo csrf_field(); ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="crm-label">Post Type</label>
                                <select name="type" class="crm-select text-xs">
                                    <option value="announcement">Official Announcement</option>
                                    <option value="recognition">Team Recognition Shoutout</option>
                                    <option value="update">Team Update</option>
                                    <option value="target_reminder">Target Reminder</option>
                                    <option value="monthly_winner">Monthly Winner Spotlight</option>
                                </select>
                            </div>
                            <div>
                                <label class="crm-label">Recognize Member (Optional)</label>
                                <select name="recognized_user_id" class="crm-select text-xs">
                                    <option value="">None</option>
                                    <?php $__currentLoopData = $teamMembers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tm): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <option value="<?php echo e($tm->id); ?>"><?php echo e($tm->clean_name); ?> · <?php echo e($tm->short_role_label); ?></option>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="crm-label">Headline</label>
                            <input type="text" name="title" required placeholder="e.g., Q4 Target Sprint Kickoff or Shoutout to Clara!" class="crm-input text-sm">
                        </div>
                        <div>
                            <label class="crm-label">Message (Do not include confidential client contacts)</label>
                            <textarea name="body" rows="3" required placeholder="Share team updates, milestones, or recognition..." class="crm-input text-sm"></textarea>
                        </div>
                        <div class="flex items-center justify-between pt-1">
                            <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--text-secondary);">
                                <input type="checkbox" name="is_pinned" value="1" class="rounded text-[#365CF5]">
                                Pin to top of Team Hub
                            </label>
                            <button type="submit" class="btn-primary text-xs">
                                <i data-lucide="send" class="w-3.5 h-3.5"></i> Publish Post
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>

            <!-- Feed -->
            <div class="space-y-4">
                <?php $__empty_1 = true; $__currentLoopData = $announcements; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $post): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <?php
                        $badgeMap = [
                            'announcement' => ['badge-blue', 'megaphone', 'Announcement'],
                            'recognition' => ['badge-purple', 'sparkles', 'Recognition'],
                            'update' => ['badge-teal', 'bell-ring', 'Team Update'],
                            'target_reminder' => ['badge-amber', 'target', 'Target Reminder'],
                            'monthly_winner' => ['badge-emerald', 'crown', 'Monthly Winner'],
                        ];
                        [$bClass, $bIcon, $bLabel] = $badgeMap[$post->type] ?? ['badge-slate', 'info', 'Post'];
                    ?>
                    <div class="crm-card p-5 <?php echo e($post->is_pinned ? 'border-[#365CF5]/40' : ''); ?>">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $post->author,'size' => 'md']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($post->author),'size' => 'md']); ?>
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
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-semibold text-sm"><?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['user' => $post->author,'size' => 'xs']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($post->author),'size' => 'xs']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $attributes = $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $component = $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?></span>
                                        <span class="crm-badge <?php echo e($bClass); ?>">
                                            <i data-lucide="<?php echo e($bIcon); ?>" class="w-3 h-3"></i> <?php echo e($bLabel); ?>

                                        </span>
                                        <?php if($post->is_pinned): ?>
                                            <span class="crm-badge badge-amber"><i data-lucide="pin" class="w-3 h-3"></i> Pinned</span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="text-[11px]" style="color: var(--text-muted);"><?php echo e($post->published_at?->diffForHumans()); ?></span>
                                </div>
                            </div>
                            <?php if(auth()->user()->isAdmin()): ?>
                                <form method="POST" action="<?php echo e(route('team_hub.announcements.destroy', $post->id)); ?>" onsubmit="return confirm('Delete this Team Hub post?')">
                                    <?php echo csrf_field(); ?>
                                    <?php echo method_field('DELETE'); ?>
                                    <button type="submit" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <h3 class="font-display font-bold text-base mt-3.5" style="color: var(--text-primary);"><?php echo e($post->title); ?></h3>
                        <p class="text-sm mt-1.5 whitespace-pre-line leading-relaxed" style="color: var(--text-secondary);"><?php echo e($post->body); ?></p>

                        <?php if($post->recognizedUser): ?>
                            <div class="mt-3.5 p-3 rounded-xl bg-purple-50 dark:bg-purple-950/30 border border-purple-200/70 dark:border-purple-800/50 flex items-center gap-2.5">
                                <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $post->recognizedUser,'size' => 'sm']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($post->recognizedUser),'size' => 'sm']); ?>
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
                                <div class="text-xs">
                                    <span class="font-bold text-purple-700 dark:text-purple-300">Spotlight on <?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['user' => $post->recognizedUser,'size' => 'xs']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($post->recognizedUser),'size' => 'xs']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $attributes = $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $component = $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?></span>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <div class="crm-card p-10 text-center">
                        <i data-lucide="sparkles" class="w-10 h-10 mx-auto text-slate-300 dark:text-slate-600 mb-2"></i>
                        <h3 class="font-display font-bold text-sm">No Announcements Yet</h3>
                        <p class="text-xs mt-1" style="color: var(--text-muted);">Official updates, recognition shoutouts, and target reminders will appear here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right 5 cols: Leaderboard Snapshot, Recent Achievements, Target Reminders, New Members -->
        <div class="lg:col-span-5 space-y-5">
            <!-- Overall Top 5 Snapshot -->
            <div class="crm-card p-5">
                <div class="flex items-center justify-between mb-3.5">
                    <h3 class="font-display font-bold text-sm flex items-center gap-2">
                        <i data-lucide="trophy" class="w-4 h-4 text-amber-500"></i> Monthly Leaderboard Snapshot
                    </h3>
                    <a href="<?php echo e(route('leaderboard.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">Full Board &rarr;</a>
                </div>
                <div class="space-y-2.5">
                    <?php $__empty_1 = true; $__currentLoopData = $topOverall; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $entry): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <div class="flex items-center justify-between p-2.5 rounded-xl crm-subtle border crm-border">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="font-display font-extrabold text-xs w-6 text-center text-[#365CF5]">#<?php echo e($entry['rank']); ?></span>
                                <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $entry['user'],'size' => 'sm']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($entry['user']),'size' => 'sm']); ?>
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
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold truncate"><?php echo e($entry['name']); ?></div>
                                    <div class="text-[10px]" style="color: var(--text-muted);"><?php echo e($entry['role']); ?></div>
                                </div>
                            </div>
                            <span class="font-display font-bold text-xs text-[#365CF5]"><?php echo e($entry['primary_metric_value']); ?></span>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <p class="text-xs text-center py-4" style="color: var(--text-muted);">No leaderboard activity yet.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Team Achievements -->
            <div class="crm-card p-5">
                <div class="flex items-center justify-between mb-3.5">
                    <h3 class="font-display font-bold text-sm flex items-center gap-2">
                        <i data-lucide="award" class="w-4 h-4 text-purple-500"></i> Recent Achievements
                    </h3>
                    <a href="<?php echo e(route('achievements.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">Badges &rarr;</a>
                </div>
                <div class="space-y-2.5">
                    <?php $__empty_1 = true; $__currentLoopData = $recentAchievements; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ua): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <div class="flex items-center gap-3 p-2.5 rounded-xl crm-subtle border crm-border">
                            <div class="w-8 h-8 rounded-lg bg-purple-500/15 text-purple-500 flex items-center justify-center flex-shrink-0">
                                <i data-lucide="<?php echo e($ua->achievement?->icon ?? 'award'); ?>" class="w-4 h-4"></i>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="text-xs font-semibold truncate"><?php echo e($ua->user?->clean_name); ?> unlocked <span class="text-purple-600 dark:text-purple-400"><?php echo e($ua->achievement?->title); ?></span></div>
                                <div class="text-[10px]" style="color: var(--text-muted);"><?php echo e($ua->unlocked_at->diffForHumans()); ?></div>
                            </div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <p class="text-xs text-center py-4" style="color: var(--text-muted);">Achievements appear automatically as the team reaches milestones.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Target Reminders -->
            <?php if($upcomingTargetReminders->isNotEmpty()): ?>
                <div class="crm-card p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="font-display font-bold text-sm flex items-center gap-2">
                            <i data-lucide="target" class="w-4 h-4 text-teal-500"></i> Active Target Reminders
                        </h3>
                        <a href="<?php echo e(route('targets.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">Targets</a>
                    </div>
                    <div class="space-y-3">
                        <?php $__currentLoopData = $upcomingTargetReminders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $t): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <?php $p = $t->progress; ?>
                            <div>
                                <div class="flex justify-between text-xs font-medium mb-1">
                                    <span class="truncate"><?php echo e($t->title); ?></span>
                                    <span class="font-bold text-[#365CF5]"><?php echo e($p['percentage']); ?>%</span>
                                </div>
                                <div class="crm-progress-track">
                                    <div class="crm-progress-fill bg-teal-500" data-progress-width="<?php echo e($p['capped_percentage']); ?>%"></div>
                                </div>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- New Team Members -->
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-3 flex items-center gap-2">
                    <i data-lucide="users" class="w-4 h-4 text-sky-500"></i> Team Roster Highlights
                </h3>
                <div class="space-y-2.5" data-mobile-load-more="4">
                    <?php $__currentLoopData = $newMembers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $member): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="flex items-center justify-between gap-2 text-xs">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $member,'size' => 'sm']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($member),'size' => 'sm']); ?>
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
                                <div class="min-w-0">
                                    <div class="font-semibold"><?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['user' => $member,'size' => 'xs']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($member),'size' => 'xs']); ?>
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
                                    <div class="text-[10px]" style="color: var(--text-muted);"><?php echo e($member->country ?? 'Global'); ?></div>
                                </div>
                            </div>
                            <span class="text-[10px] flex-shrink-0" style="color: var(--text-muted);">Joined <?php echo e($member->created_at->format('M Y')); ?></span>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/team_hub/index.blade.php ENDPATH**/ ?>