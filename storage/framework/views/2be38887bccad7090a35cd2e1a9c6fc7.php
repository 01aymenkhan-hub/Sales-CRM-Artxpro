<?php
    $colLeads = $leadsByColumn[$col->id] ?? collect();
    $accentHex = $colorAccentMap[$col->color] ?? '#365CF5';
    $pinned = !empty($isPinned);
    $isBookMeetingCol = $col->isBookMeeting();
?>
<section class="calling-board-column <?php echo e($pinned ? 'w-full md:w-[285px]' : 'w-[84vw] max-w-[305px] sm:w-[285px]'); ?> flex-shrink-0 crm-card flex flex-col max-h-[58vh] md:max-h-[calc(100vh-270px)] transition-all <?php echo e($pinned ? 'shadow-md' : ''); ?>"
         data-column-wrapper="<?php echo e($col->id); ?>"
         data-column-id="<?php echo e($col->id); ?>"
         data-system-key="<?php echo e($col->system_key ?? ''); ?>"
         data-column-name="<?php echo e($col->name); ?>"
         data-column-color="<?php echo e($col->color); ?>"
         data-pinned="<?php echo e($pinned ? 'true' : 'false'); ?>">
    <!-- Column Header -->
    <div class="p-3.5 border-b crm-border flex items-center justify-between gap-2 flex-shrink-0"
         style="border-top: 3px solid <?php echo e($accentHex); ?>; border-top-left-radius: 1rem; border-top-right-radius: 1rem;">
        <div class="flex items-center gap-2 min-w-0 flex-1">
            <?php if($pinned): ?>
                <i data-lucide="pin" class="w-3.5 h-3.5 text-[#365CF5] flex-shrink-0" title="Pinned on left while scrolling other columns"></i>
            <?php elseif($isBookMeetingCol): ?>
                <i data-lucide="lock" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 flex-shrink-0" title="Leads in Book Meeting are locked in this status"></i>
            <?php endif; ?>
            <h2 class="font-display font-bold text-xs uppercase tracking-wider truncate" data-col-title="<?php echo e($col->id); ?>" title="<?php echo e($col->name); ?>">
                <?php echo e($col->name); ?>

            </h2>
            <span class="crm-badge badge-slate !text-[10px] !py-0.5 !px-2 flex-shrink-0" data-col-count="<?php echo e($col->id); ?>">
                <?php echo e($colLeads->count()); ?>

            </span>
        </div>

        <?php if($isAdmin): ?>
            <div class="flex items-center gap-0.5 flex-shrink-0">
                <?php if(!$pinned): ?>
                    <button type="button"
                            class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 transition"
                            style="color: var(--text-muted);"
                            title="Move column left"
                            onclick="reorderColumn(<?php echo e($col->id); ?>, -1)">
                        <i data-lucide="chevron-left" class="w-3.5 h-3.5"></i>
                    </button>
                    <button type="button"
                            class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 transition"
                            style="color: var(--text-muted);"
                            title="Move column right"
                            onclick="reorderColumn(<?php echo e($col->id); ?>, 1)">
                        <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                    </button>
                <?php endif; ?>
                <button type="button"
                        class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 transition"
                        style="color: var(--text-muted);"
                        title="Rename column"
                        onclick="openRenameColumnModal(<?php echo e($col->id); ?>)">
                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                </button>
            </div>
        <?php endif; ?>
    </div>

    <!-- Cards Dropzone -->
    <div class="calling-dropzone p-2.5 space-y-2.5 overflow-y-auto flex-1 min-h-[120px] transition-colors rounded-b-2xl"
         data-column-dropzone="<?php echo e($col->id); ?>"
         data-column-id="<?php echo e($col->id); ?>"
         data-system-key="<?php echo e($col->system_key ?? ''); ?>">
        <?php $__currentLoopData = $colLeads; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $lead): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <article class="calling-lead-card p-3 rounded-xl border crm-border <?php echo e($isBookMeetingCol ? 'cursor-default border-emerald-500/35' : 'cursor-grab active:cursor-grabbing'); ?> transition-all hover:border-[#365CF5]/60 hover:shadow-sm select-none"
                     style="background-color: var(--bg-card);"
                     draggable="<?php echo e($isBookMeetingCol ? 'false' : 'true'); ?>"
                     data-locked="<?php echo e($isBookMeetingCol ? 'true' : 'false'); ?>"
                     data-lead-id="<?php echo e($lead->id); ?>"
                     data-column-id="<?php echo e($col->id); ?>">
                <div class="flex items-start justify-between gap-1.5">
                    <button type="button"
                            data-open-panel
                            onclick="openLeadPanel(<?php echo e($lead->id); ?>)"
                            class="block flex-1 text-left font-display font-bold text-[13px] leading-snug hover:text-[#365CF5] transition-colors truncate cursor-pointer"
                            style="color: var(--text-primary);"
                            title="Open details for <?php echo e($lead->business_name); ?>">
                        <?php echo e($lead->business_name); ?>

                    </button>
                    <span data-card-lock-badge class="<?php echo e($isBookMeetingCol ? 'inline-flex' : 'hidden'); ?> items-center text-emerald-600 dark:text-emerald-400 flex-shrink-0 pt-0.5" title="Locked in Book Meeting">
                        <i data-lucide="lock" class="w-3 h-3"></i>
                    </span>
                </div>
                <div class="mt-1.5 flex items-center justify-between gap-2">
                    <button type="button"
                            data-copy-phone="<?php echo e($lead->phone); ?>"
                            onclick="copyPhoneNumber(event, this)"
                            class="group/copy flex items-center justify-between gap-2 w-full py-1 px-1.5 -mx-1.5 rounded-lg font-mono text-xs transition-colors hover:bg-[#365CF5]/[0.07] hover:text-[#365CF5] cursor-pointer min-w-0"
                            style="color: var(--text-secondary);"
                            title="Click to copy phone number">
                        <span class="truncate"><?php echo e($lead->phone); ?></span>
                        <span class="inline-flex items-center gap-1 flex-shrink-0">
                            <span data-copied-pill class="hidden text-[10px] font-sans font-bold px-1.5 py-0.5 rounded-md bg-emerald-500/15 text-emerald-600 dark:text-emerald-400">
                                Copied
                            </span>
                            <span data-copy-icon class="p-1 rounded-md text-slate-400 group-hover/copy:text-[#365CF5] transition-colors">
                                <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                            </span>
                        </span>
                    </button>
                </div>
            </article>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

        <div class="empty-col-placeholder py-8 text-center text-[11px] <?php echo e($colLeads->isNotEmpty() ? 'hidden' : ''); ?>" style="color: var(--text-muted);">
            Drop a lead card here
        </div>
    </div>
</section>
<?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/calling_board/partials/column.blade.php ENDPATH**/ ?>