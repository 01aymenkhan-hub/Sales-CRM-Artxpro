<?php $__env->startSection('title', 'Activity & Audit Logs'); ?>
<?php $__env->startSection('header_title', 'Team & Admin Activity Logs'); ?>
<?php $__env->startSection('header_subtitle', 'Complete chronological record of every Sales Head and Sales Person activity across the CRM'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6 animate-fade-up">
    <!-- Role-Segmented Summary KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="<?php echo e(route('audit_logs.index')); ?>"
           class="crm-card p-4 transition hover:border-[#365CF5]/50 <?php echo e($activeRoleTab === 'all' ? 'ring-2 ring-[#365CF5]/30 border-[#365CF5]' : ''); ?>">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">All Activity</span>
                <span class="w-8 h-8 rounded-xl bg-slate-500/12 text-slate-600 dark:text-slate-300 flex items-center justify-center">
                    <i data-lucide="activity" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2"><?php echo e(number_format($stats['total'])); ?></div>
            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);"><?php echo e(number_format($stats['today'])); ?> recorded today</div>
        </a>

        <a href="<?php echo e(route('audit_logs.index', ['role' => 'my_activity'])); ?>"
           class="crm-card p-4 transition hover:border-[#365CF5]/50 <?php echo e($activeRoleTab === 'my_activity' ? 'ring-2 ring-[#365CF5]/30 border-[#365CF5]' : ''); ?>">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">My Activity (Admin)</span>
                <span class="w-8 h-8 rounded-xl bg-[#365CF5]/12 text-[#365CF5] flex items-center justify-center">
                    <i data-lucide="shield-check" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2 text-[#365CF5]"><?php echo e(number_format($stats['my_admin'])); ?></div>
            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);"><?php echo e(number_format($stats['admins'])); ?> total admin events</div>
        </a>

        <a href="<?php echo e(route('audit_logs.index', ['role' => 'sales_person'])); ?>"
           class="crm-card p-4 transition hover:border-emerald-500/50 <?php echo e($activeRoleTab === 'sales_person' ? 'ring-2 ring-emerald-500/30 border-emerald-500' : ''); ?>">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">Sales Person Activities</span>
                <span class="w-8 h-8 rounded-xl bg-emerald-500/12 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                    <i data-lucide="phone-call" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2 text-emerald-600 dark:text-emerald-400"><?php echo e(number_format($stats['sales_persons'])); ?></div>
            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">Leads, WhatsApp, meetings, deals &amp; projects</div>
        </a>

        <a href="<?php echo e(route('audit_logs.index', ['role' => 'system'])); ?>"
           class="crm-card p-4 transition hover:border-purple-500/50 <?php echo e($activeRoleTab === 'system' ? 'ring-2 ring-purple-500/30 border-purple-500' : ''); ?>">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">System / Webhooks</span>
                <span class="w-8 h-8 rounded-xl bg-purple-500/12 text-purple-600 dark:text-purple-400 flex items-center justify-center">
                    <i data-lucide="cpu" class="w-4 h-4"></i>
                </span>
            </div>
            <div class="font-display font-extrabold text-2xl mt-2 text-purple-600 dark:text-purple-400"><?php echo e(number_format($stats['system'])); ?></div>
            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">Automated EOD jobs, Ad &amp; WhatsApp webhooks</div>
        </a>
    </div>

    <!-- Role Quick-Switch Tabs + Detailed Filter Bar -->
    <div class="crm-filter-panel p-4 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b crm-border">
            <div class="flex flex-wrap items-center gap-1.5">
                <?php
                    $tabs = [
                        'all' => ['All Logs', $stats['total']],
                        'my_activity' => ['My Activity (Sales Head)', $stats['my_admin']],
                        'admin' => ['Sales Head', $stats['admins']],
                        'sales_person' => ['Sales Persons', $stats['sales_persons']],
                        'system' => ['System', $stats['system']],
                    ];
                ?>
                <?php $__currentLoopData = $tabs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tabKey => [$tabLabel, $tabCount]): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <a href="<?php echo e(route('audit_logs.index', array_filter(array_merge(request()->except('page'), ['role' => $tabKey === 'all' ? null : $tabKey])))); ?>"
                       class="px-3 py-1.5 rounded-xl text-xs font-bold inline-flex items-center gap-1.5 transition <?php echo e($activeRoleTab === $tabKey ? 'gam-tab-active' : 'crm-subtle border crm-border gam-tab-idle'); ?>"
                       style="<?php echo e($activeRoleTab !== $tabKey ? 'color: var(--text-secondary);' : ''); ?>">
                        <span><?php echo e($tabLabel); ?></span>
                        <span class="text-[10px] px-1.5 py-0.5 rounded-full <?php echo e($activeRoleTab === $tabKey ? 'bg-black/15 text-current' : 'bg-slate-200/80 dark:bg-slate-700/80'); ?>"><?php echo e(number_format($tabCount)); ?></span>
                    </a>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>

            <a href="<?php echo e(route('audit_logs.export', request()->query())); ?>" class="btn-secondary text-xs py-1.5 px-3 self-start sm:self-center">
                <i data-lucide="download" class="w-3.5 h-3.5 text-emerald-500"></i> Export Filtered CSV
            </a>
        </div>

        <form method="GET" action="<?php echo e(route('audit_logs.index')); ?>" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <?php if($activeRoleTab !== 'all'): ?>
                <input type="hidden" name="role" value="<?php echo e($activeRoleTab); ?>">
            <?php endif; ?>

            <div class="lg:col-span-2">
                <label for="search" class="crm-label">Search User, Action, Entity or IP</label>
                <input type="text" name="search" id="search" value="<?php echo e(request('search')); ?>" placeholder="Name, email, action, IP..." class="crm-input text-xs">
            </div>

            <div>
                <label for="user_id" class="crm-label">Team Member</label>
                <select name="user_id" id="user_id" class="crm-select text-xs">
                    <option value="">All Users</option>
                    <?php $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $u): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php
                            $uRole = \App\Models\User::roleBadgeMeta($u->role?->name, $u->name)['label'];
                            $uDisplay = $u->clean_name . ' · ' . $uRole;
                        ?>
                        <option value="<?php echo e($u->id); ?>" <?php echo e((string) request('user_id') === (string) $u->id ? 'selected' : ''); ?>>
                            <?php echo e($uDisplay); ?>

                        </option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>

            <div>
                <label for="action" class="crm-label">Event Action</label>
                <select name="action" id="action" class="crm-select text-xs">
                    <option value="">All Actions</option>
                    <?php $__currentLoopData = $availableActions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $act): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($act); ?>" <?php echo e(request('action') === $act ? 'selected' : ''); ?>><?php echo e(ucwords(str_replace('_', ' ', $act))); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>

            <div>
                <label for="from_date" class="crm-label">From Date</label>
                <input type="date" name="from_date" id="from_date" value="<?php echo e(request('from_date')); ?>" class="crm-input text-xs">
            </div>

            <div>
                <label for="to_date" class="crm-label">To Date</label>
                <input type="date" name="to_date" id="to_date" value="<?php echo e(request('to_date')); ?>" class="crm-input text-xs">
            </div>

            <div class="sm:col-span-2 lg:col-span-6 flex items-center justify-end gap-2 pt-1">
                <?php if(request()->anyFilled(['search', 'user_id', 'action', 'from_date', 'to_date', 'role'])): ?>
                    <a href="<?php echo e(route('audit_logs.index')); ?>" class="btn-secondary text-xs py-2">Reset All</a>
                <?php endif; ?>
                <button type="submit" class="btn-primary text-xs py-2 px-4">Apply Filters</button>
            </div>
        </form>
    </div>

    <!-- Activity & Audit Logs Table -->
    <div class="crm-card overflow-hidden">
        <div class="px-4 py-3 border-b crm-border flex items-center justify-between text-xs" style="color: var(--text-muted);">
            <span>Showing <strong style="color: var(--text-primary);"><?php echo e($logs->count()); ?></strong> of <strong style="color: var(--text-primary);"><?php echo e(number_format($logs->total())); ?></strong> activity records</span>
            <span>Timezone: <strong style="color: var(--text-primary);"><?php echo e(\App\Support\TimezoneHelper::friendlyName($viewerTz)); ?></strong></span>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Actor &amp; Role</th>
                        <th>Activity</th>
                        <th>Summary &amp; Record</th>
                        <th>IP Address</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody data-mobile-load-more="4">
                    <?php $__empty_1 = true; $__currentLoopData = $logs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $log): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php
                            $roleName = $log->user?->role?->name;
                            $roleBadgeClass = match($roleName) {
                                'admin' => 'badge-blue',
                                'sales_person' => 'badge-emerald',
                                default => 'badge-slate',
                            };
                            $isCurrentAdmin = $log->user_id && (int) $log->user_id === (int) auth()->id();
                            $localTime = $log->created_at?->copy()->setTimezone($viewerTz);
                        ?>
                        <tr>
                            <td class="whitespace-nowrap">
                                <div class="text-xs font-semibold" title="<?php echo e($log->created_at?->format('Y-m-d H:i:s')); ?> UTC">
                                    <?php echo e($localTime?->format('M d, Y g:i A')); ?>

                                </div>
                                <div class="text-[10px]" style="color: var(--text-muted);"><?php echo e($log->created_at?->diffForHumans()); ?></div>
                            </td>
                            <td class="whitespace-nowrap">
                                <?php if($log->user): ?>
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-semibold text-xs"><?php if (isset($component)) { $__componentOriginal590152d7e93f2a6ba04de164b0aa0e55 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal590152d7e93f2a6ba04de164b0aa0e55 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.user-name','data' => ['user' => $log->user,'size' => 'xs','showRole' => false]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('user-name'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($log->user),'size' => 'xs','show-role' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(false)]); ?>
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
                                        <?php if($isCurrentAdmin): ?>
                                            <span class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-[#365CF5]/15 text-[#365CF5]">You</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mt-0.5">
                                        <span class="crm-badge <?php echo e($roleBadgeClass); ?> !text-[10px] !py-0 !px-1.5">
                                            <?php echo e($roleName === 'admin' ? 'Sales Head' : ($roleName === 'sales_person' ? 'Sales Person' : ucfirst($roleName ?? 'User'))); ?>

                                        </span>
                                    </div>
                                <?php else: ?>
                                    <div class="font-semibold text-xs italic" style="color: var(--text-muted);">System / Scheduler</div>
                                    <span class="crm-badge badge-slate !text-[10px] !py-0 !px-1.5 mt-0.5">System</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="crm-badge badge-blue !text-[11px]"><?php echo e($log->action_label); ?></span>
                                <div class="text-[10px] font-mono mt-0.5" style="color: var(--text-muted);"><?php echo e($log->action); ?></div>
                            </td>
                            <td class="text-xs max-w-[260px]">
                                <div class="font-medium truncate" title="<?php echo e($log->summary); ?>"><?php echo e($log->summary); ?></div>
                                <?php if($log->entity_type): ?>
                                    <div class="text-[10px] font-mono mt-0.5" style="color: var(--text-muted);">
                                        <?php echo e(class_basename($log->entity_type)); ?><?php if($log->entity_id): ?> #<?php echo e($log->entity_id); ?><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-xs font-mono whitespace-nowrap" style="color: var(--text-muted);"><?php echo e($log->ip_address ?? '127.0.0.1'); ?></td>
                            <td class="text-xs">
                                <details class="cursor-pointer">
                                    <summary class="text-[#365CF5] font-semibold select-none text-xs">Inspect JSON</summary>
                                    <div class="mt-2 p-3 rounded-xl crm-subtle border crm-border text-[11px] font-mono overflow-x-auto max-w-md">
                                        <?php if($log->old_values): ?>
                                            <div class="text-rose-500 font-bold mb-1">Old Values:</div>
                                            <pre class="mb-2 whitespace-pre-wrap"><?php echo e(json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></pre>
                                        <?php endif; ?>
                                        <?php if($log->new_values): ?>
                                            <div class="text-emerald-500 font-bold mb-1">New Values:</div>
                                            <pre class="whitespace-pre-wrap"><?php echo e(json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></pre>
                                        <?php endif; ?>
                                        <?php if(!$log->old_values && !$log->new_values): ?>
                                            <span class="italic" style="color: var(--text-muted);">No payload recorded.</span>
                                        <?php endif; ?>
                                    </div>
                                </details>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr><td colspan="6" class="text-center py-10 text-sm" style="color: var(--text-muted);">No activity log records found matching these filters.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if($logs->hasPages()): ?>
            <div class="p-4 border-t crm-border"><?php echo e($logs->links()); ?></div>
        <?php endif; ?>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/audit_logs/index.blade.php ENDPATH**/ ?>