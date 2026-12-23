<?php $__env->startSection('title', 'Meeting Calendar'); ?>
<?php $__env->startSection('header_title', 'Interactive Meeting Calendar'); ?>
<?php $__env->startSection('header_subtitle', 'Online (Zoom) & Physical (Google Maps) schedule with Google Calendar sync for Sales Head & Sales Persons'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6 animate-fade-up">
    <!-- Calendar Header Controls -->
    <div class="crm-filter-panel p-3.5 sm:p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3.5 sm:gap-4">
        <div class="flex flex-wrap items-center justify-between sm:justify-start gap-2 sm:gap-3">
            <?php
                $prevMonth = $currentMonth->copy()->subMonth()->format('Y-m');
                $nextMonth = $currentMonth->copy()->addMonth()->format('Y-m');
            ?>
            <div class="flex items-center gap-2">
                <a href="<?php echo e(route('calendar.index', ['month' => $prevMonth, 'sales_person_id' => request('sales_person_id'), 'status' => request('status')])); ?>"
                   class="p-2 rounded-xl border crm-border hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                    <i data-lucide="chevron-left" class="w-4 h-4"></i>
                </a>
                <h2 class="font-display font-extrabold text-base sm:text-lg min-w-[130px] sm:min-w-[165px] text-center"><?php echo e($currentMonth->format('F Y')); ?></h2>
                <a href="<?php echo e(route('calendar.index', ['month' => $nextMonth, 'sales_person_id' => request('sales_person_id'), 'status' => request('status')])); ?>"
                   class="p-2 rounded-xl border crm-border hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                    <i data-lucide="chevron-right" class="w-4 h-4"></i>
                </a>
            </div>
            <a href="<?php echo e(route('calendar.index')); ?>" class="btn-secondary text-xs py-1.5 px-3">Today</a>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <form method="GET" action="<?php echo e(route('calendar.index')); ?>" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="month" value="<?php echo e($currentMonth->format('Y-m')); ?>">
                <?php if(auth()->user()->isAdmin() && $salesPersons->isNotEmpty()): ?>
                    <select name="sales_person_id" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5">
                        <option value="">All Sales Persons</option>
                        <?php $__currentLoopData = $salesPersons; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($sp->id); ?>" <?php echo e(request('sales_person_id') == $sp->id ? 'selected' : ''); ?>><?php echo e($sp->clean_name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                <?php endif; ?>
                <select name="meeting_mode" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5">
                    <option value="">Online &amp; Physical</option>
                    <option value="online" <?php echo e(request('meeting_mode') === 'online' ? 'selected' : ''); ?>>Online (Zoom)</option>
                    <option value="physical" <?php echo e(request('meeting_mode') === 'physical' ? 'selected' : ''); ?>>Physical</option>
                </select>
                <select name="status" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5">
                    <option value="">All Statuses</option>
                    <option value="confirmed" <?php echo e(request('status') === 'confirmed' ? 'selected' : ''); ?>>Confirmed</option>
                    <option value="completed" <?php echo e(request('status') === 'completed' ? 'selected' : ''); ?>>Completed</option>
                    <option value="cancelled" <?php echo e(request('status') === 'cancelled' ? 'selected' : ''); ?>>Cancelled</option>
                </select>
            </form>

            <a href="<?php echo e(route('integrations.index')); ?>" class="crm-badge <?php echo e($googleConnected ? 'badge-emerald' : 'badge-amber'); ?> py-1.5 px-3">
                <i data-lucide="calendar-check" class="w-3.5 h-3.5"></i>
                <?php echo e($googleConnected ? 'Google Cal Synced' : 'Connect Google Cal'); ?>

            </a>

            <a href="<?php echo e(route('meetings.create')); ?>" class="btn-primary text-xs py-2">
                <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i> Book Meeting
            </a>
        </div>
    </div>

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs px-1" style="color: var(--text-muted);">
        <span>Displaying schedule in your local timezone: <strong style="color: var(--text-primary);"><?php echo e(\App\Support\TimezoneHelper::friendlyName($userTz)); ?></strong></span>
        <div class="flex flex-wrap items-center gap-3">
            <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-[#365CF5]"></span> Confirmed</span>
            <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-[#13B8A6]"></span> Completed</span>
            <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span> Cancelled</span>
        </div>
    </div>

    <!-- Responsive Month Calendar Grid -->
    <div class="crm-card overflow-hidden">
        <div class="px-3 py-2 border-b crm-border text-[11px] flex items-center gap-1.5 sm:hidden" style="color: var(--text-muted);">
            <i data-lucide="move-horizontal" class="w-3.5 h-3.5 text-[#365CF5]"></i>
            <span>Swipe horizontally to view full week</span>
        </div>
        <div class="overflow-x-auto">
            <div class="min-w-[780px]">
                <div class="grid grid-cols-7 border-b crm-border crm-subtle">
                    <?php $__currentLoopData = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dayName): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="py-2.5 px-3 text-[11px] font-bold uppercase tracking-wider text-center" style="color: var(--text-muted);"><?php echo e($dayName); ?></div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>

                <div class="grid grid-cols-7">
                    <?php $__currentLoopData = $days; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cell): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="min-h-[120px] p-2 border-b border-r crm-border <?php echo e(!$cell['is_current_month'] ? 'opacity-45 crm-subtle' : ''); ?> <?php echo e($cell['is_today'] ? 'bg-[#365CF5]/[0.05] dark:bg-[#365CF5]/10' : ''); ?>">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="text-xs font-bold inline-flex items-center justify-center <?php echo e($cell['is_today'] ? 'w-6 h-6 rounded-full bg-[#365CF5] text-white' : ''); ?>" style="<?php echo e(!$cell['is_today'] ? 'color: var(--text-secondary);' : ''); ?>">
                                    <?php echo e($cell['date']->day); ?>

                                </span>
                                <?php if($cell['meetings']->count() > 0): ?>
                                    <span class="text-[10px] font-bold text-[#365CF5]"><?php echo e($cell['meetings']->count()); ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="space-y-1">
                                <?php $__currentLoopData = $cell['meetings']->take(3); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $m): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <?php
                                        $localTime = $m->scheduled_start_utc->copy()->setTimezone($userTz)->format('g:i A');
                                        $pillColor = match($m->status) {
                                            'completed' => 'bg-teal-500/15 text-teal-700 dark:text-teal-300 border-teal-500/30',
                                            'cancelled' => 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/30 line-through',
                                            default => 'bg-[#365CF5]/15 text-[#365CF5] dark:text-blue-300 border-[#365CF5]/30',
                                        };
                                    ?>
                                    <a href="<?php echo e(route('meetings.show', $m->id)); ?>"
                                       class="block px-2 py-1 rounded-lg border text-[11px] leading-tight truncate hover:brightness-95 transition <?php echo e($pillColor); ?>"
                                       title="<?php echo e($m->lead?->business_name); ?> (<?php echo e($localTime); ?>) — <?php echo e($m->assignee_display_name); ?> (<?php echo e(ucfirst($m->status)); ?>)">
                                        <span class="font-bold"><?php echo e($localTime); ?></span> <?php echo e($m->lead?->business_name); ?>

                                    </a>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                <?php if($cell['meetings']->count() > 3): ?>
                                    <a href="<?php echo e(route('meetings.index')); ?>" class="block text-[10px] font-semibold text-center text-[#365CF5] hover:underline">
                                        +<?php echo e($cell['meetings']->count() - 3); ?> more
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Upcoming Meetings Multi-Timezone Detail Strip -->
    <div class="crm-card p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <h3 class="font-display font-bold text-base">Upcoming Meetings — Multi-Timezone Breakdown</h3>
            <a href="<?php echo e(route('meetings.index')); ?>" class="text-xs font-semibold text-[#365CF5] hover:underline">Full List View &rarr;</a>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <?php $__empty_1 = true; $__currentLoopData = $upcomingList; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $m): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <?php
                    $clientTz = $m->client_timezone ?: 'UTC';
                    $closerTz = $m->closer_timezone ?: ($m->closer?->timezone ?: 'UTC');
                    $headTz = $m->salesHead?->timezone ?: 'UTC';
                ?>
                <div class="p-3.5 sm:p-4 rounded-xl crm-subtle border crm-border flex flex-col justify-between gap-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <a href="<?php echo e(route('meetings.show', $m->id)); ?>" class="font-display font-bold text-sm hover:text-[#365CF5]"><?php echo e($m->lead?->business_name); ?></a>
                            <div class="text-xs mt-0.5 flex flex-wrap items-center gap-1" style="color: var(--text-muted);">
                                Assigned: <strong><?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['name' => $m->assignee_display_name,'role' => $m->assignee_role,'size' => 'xs']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($m->assignee_display_name),'role' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($m->assignee_role),'size' => 'xs']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $attributes = $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $component = $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?></strong> · Booked By: <?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['user' => $m->bookedBy,'role' => 'booker','size' => 'xs']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($m->bookedBy),'role' => 'booker','size' => 'xs']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $attributes = $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55)): ?>
<?php $component = $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55; ?>
<?php unset($__componentOriginal590152d7e93f2a6ba04de164b0aa0e55); ?>
<?php endif; ?> · Status: <strong><?php echo e(ucfirst($m->status)); ?></strong>
                            </div>
                        </div>
                        <span class="crm-badge <?php echo e($m->is_first_meeting ? 'badge-blue' : 'badge-purple'); ?> flex-shrink-0"><?php echo e($m->is_first_meeting ? 'First Call' : 'Follow-up'); ?></span>
                    </div>

                    <div class="px-3 py-2 rounded-lg bg-[#365CF5]/10 border border-[#365CF5]/25 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-2">
                        <span class="font-semibold text-[#365CF5] dark:text-blue-300">
                            Your Time (<?php echo e(\App\Support\TimezoneHelper::friendlyName($userTz)); ?>):
                        </span>
                        <span class="font-bold">
                            <?php echo e(\App\Support\TimezoneHelper::formatRange($m->scheduled_start_utc, $m->scheduled_end_utc, $userTz)); ?>

                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 sm:gap-2 text-[11px] p-2.5 rounded-lg bg-white/70 dark:bg-slate-900/50 border crm-border">
                        <div>
                            <span class="block text-[10px] uppercase font-bold" style="color: var(--text-muted);">Client TZ</span>
                            <span class="font-semibold"><?php echo e($m->scheduled_start_utc->copy()->setTimezone($clientTz)->format('M d, g:i A T')); ?></span>
                            <span class="block text-[10px] truncate" style="color: var(--text-muted);"><?php echo e($clientTz); ?></span>
                        </div>
                        <div class="border-y sm:border-y-0 sm:border-x crm-border py-2 sm:py-0 sm:px-2">
                            <span class="block text-[10px] uppercase font-bold" style="color: var(--text-muted);">Closer TZ</span>
                            <span class="font-semibold"><?php echo e($m->scheduled_start_utc->copy()->setTimezone($closerTz)->format('M d, g:i A T')); ?></span>
                            <span class="block text-[10px] truncate" style="color: var(--text-muted);"><?php echo e($closerTz); ?></span>
                        </div>
                        <div class="sm:pl-1">
                            <span class="block text-[10px] uppercase font-bold" style="color: var(--text-muted);">Sales Head</span>
                            <span class="font-semibold"><?php echo e($m->scheduled_start_utc->copy()->setTimezone($headTz)->format('M d, g:i A T')); ?></span>
                            <span class="block text-[10px] truncate" style="color: var(--text-muted);"><?php echo e($headTz); ?></span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-1">
                        <?php if(auth()->user()->canJoinMeeting($m)): ?>
                            <?php if($m->zoom_join_url): ?>
                                <a href="<?php echo e(route('meetings.join', $m->id)); ?>" target="_blank" rel="noopener" class="text-xs font-semibold text-[#365CF5] inline-flex items-center gap-1 hover:underline">
                                    <i data-lucide="video" class="w-3.5 h-3.5"></i> Join Zoom
                                </a>
                            <?php else: ?>
                                <span class="text-[11px]" style="color: var(--text-muted);">Zoom link pending credentials</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-[11px]" style="color: var(--text-muted);">Schedule view · Closer &amp; Sales Head join</span>
                        <?php endif; ?>
                        <a href="<?php echo e(route('meetings.show', $m->id)); ?>" class="text-xs font-semibold hover:text-[#365CF5]">Manage &rarr;</a>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <p class="text-xs col-span-full text-center py-6" style="color: var(--text-muted);">No upcoming confirmed meetings in this month.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/calendar/index.blade.php ENDPATH**/ ?>