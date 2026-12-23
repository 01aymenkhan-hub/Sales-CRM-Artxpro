<?php $__env->startSection('title', 'Meetings (Online & Physical)'); ?>
<?php $__env->startSection('header_title', 'Meetings — Online (Zoom) & Physical'); ?>
<?php $__env->startSection('header_subtitle', 'All meetings include Sales Head · Track locations, Zoom links, invitees & outcomes'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6">
    <!-- Mode Summary Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="crm-card p-4"><div class="text-xs font-bold uppercase" style="color: var(--text-muted);">Total Meetings</div><div class="font-display font-extrabold text-2xl mt-1"><?php echo e($modeSummary['total']); ?></div></div>
        <div class="crm-card p-4 border-l-4 border-l-[#365CF5]"><div class="text-xs font-bold uppercase text-[#365CF5]">Online (Zoom)</div><div class="font-display font-extrabold text-2xl mt-1"><?php echo e($modeSummary['online']); ?></div></div>
        <div class="crm-card p-4 border-l-4 border-l-amber-500"><div class="text-xs font-bold uppercase text-amber-600">Physical (In-Person)</div><div class="font-display font-extrabold text-2xl mt-1"><?php echo e($modeSummary['physical']); ?></div></div>
        <div class="crm-card p-4 border-l-4 border-l-emerald-500"><div class="text-xs font-bold uppercase text-emerald-600">Upcoming Confirmed</div><div class="font-display font-extrabold text-2xl mt-1"><?php echo e($modeSummary['upcoming']); ?></div></div>
    </div>

    <!-- Filter Bar -->
    <div class="crm-card p-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="<?php echo e(route('meetings.index')); ?>" class="flex flex-wrap items-center gap-2.5 flex-1">
            <input type="text" name="search" value="<?php echo e(request('search')); ?>" placeholder="Search company, location, client..." class="crm-input text-xs w-full sm:w-64">
            <select name="meeting_mode" class="crm-select text-xs w-auto">
                <option value="">All Modes</option>
                <option value="online" <?php echo e(request('meeting_mode') === 'online' ? 'selected' : ''); ?>>Online (Zoom)</option>
                <option value="physical" <?php echo e(request('meeting_mode') === 'physical' ? 'selected' : ''); ?>>Physical</option>
            </select>
            <select name="status" class="crm-select text-xs w-auto">
                <option value="">All Statuses</option>
                <option value="confirmed" <?php echo e(request('status') === 'confirmed' ? 'selected' : ''); ?>>Confirmed</option>
                <option value="completed" <?php echo e(request('status') === 'completed' ? 'selected' : ''); ?>>Completed</option>
                <option value="rescheduled" <?php echo e(request('status') === 'rescheduled' ? 'selected' : ''); ?>>Rescheduled</option>
                <option value="cancelled" <?php echo e(request('status') === 'cancelled' ? 'selected' : ''); ?>>Cancelled</option>
            </select>
            <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Filter</button>
            <a href="<?php echo e(route('meetings.index')); ?>" class="btn-secondary text-xs py-2 px-3">Reset</a>
        </form>

        <a href="<?php echo e(route('meetings.create')); ?>" class="btn-primary text-xs py-2 px-4">
            <i data-lucide="calendar-plus" class="w-4 h-4"></i> Book Meeting
        </a>
    </div>

    <!-- Meetings Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Meeting &amp; Client</th>
                        <th>Mode &amp; Location / Link</th>
                        <th>Date &amp; Time (PKT)</th>
                        <th>Participants</th>
                        <th>Status / Outcome</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $meetings; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $meeting): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td>
                                <a href="<?php echo e(route('meetings.show', $meeting->id)); ?>" class="font-bold text-sm hover:text-[#365CF5]" style="color: var(--text-primary);">
                                    <?php echo e($meeting->title); ?>

                                </a>
                                <div class="text-xs" style="color: var(--text-muted);">
                                    <?php echo e($meeting->lead?->business_name); ?> · <?php echo e($meeting->lead?->client_name); ?>

                                </div>
                            </td>
                            <td>
                                <?php if($meeting->meeting_mode === 'physical'): ?>
                                    <span class="crm-badge badge-amber text-[10px]">Physical</span>
                                    <div class="text-xs mt-1 truncate max-w-[220px]" style="color: var(--text-primary);"><?php echo e($meeting->location_address); ?></div>
                                    <?php if($meeting->effective_maps_url): ?>
                                        <a href="<?php echo e($meeting->effective_maps_url); ?>" target="_blank" class="text-[11px] font-semibold text-[#365CF5] hover:underline">Open Google Maps ↗</a>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="crm-badge badge-blue text-[10px]">Online</span>
                                    <?php if($meeting->zoom_join_url && $meeting->status === 'confirmed'): ?>
                                        <div class="mt-1">
                                            <a href="<?php echo e(route('meetings.join', $meeting->id)); ?>" target="_blank" class="text-[11px] font-semibold text-emerald-600 hover:underline">Join Zoom ↗</a>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-xs font-semibold">
                                <?php echo e($meeting->scheduled_start_utc?->copy()->timezone('Asia/Karachi')->format('D, M d, Y')); ?>

                                <div class="text-[11px]" style="color: var(--text-muted);">
                                    <?php echo e($meeting->scheduled_start_utc?->copy()->timezone('Asia/Karachi')->format('h:i A')); ?> PKT (<?php echo e($meeting->duration_minutes); ?>m)
                                </div>
                            </td>
                            <td class="text-xs">
                                <div><strong>Head:</strong> <?php echo e($meeting->salesHead?->name ?? 'N/A'); ?></div>
                                <div style="color: var(--text-muted);"><strong>Sales:</strong> <?php echo e($meeting->salesPerson?->name ?? $meeting->closer?->name ?? '—'); ?></div>
                                <?php if($meeting->invitees->isNotEmpty()): ?>
                                    <div class="text-[10px] text-[#365CF5] font-semibold">+ <?php echo e($meeting->invitees->count()); ?> Invited Member(s)</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="crm-badge <?php echo e($meeting->status === 'confirmed' ? 'badge-blue' : ($meeting->status === 'completed' ? 'badge-emerald' : 'badge-rose')); ?> text-[10px]">
                                    <?php echo e(ucfirst($meeting->status)); ?>

                                </span>
                                <?php if($meeting->outcome): ?>
                                    <div class="text-[11px] mt-1 font-semibold" style="color: var(--text-secondary);">
                                        <?php echo e(ucwords(str_replace('_', ' ', $meeting->outcome->outcome))); ?>

                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <a href="<?php echo e(route('meetings.show', $meeting->id)); ?>" class="btn-secondary text-xs py-1.5 px-3">Manage</a>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="6" class="text-center py-10 text-sm" style="color: var(--text-muted);">No meetings found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if($meetings->hasPages()): ?>
            <div class="p-4 border-t crm-border"><?php echo e($meetings->links()); ?></div>
        <?php endif; ?>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/meetings/index.blade.php ENDPATH**/ ?>