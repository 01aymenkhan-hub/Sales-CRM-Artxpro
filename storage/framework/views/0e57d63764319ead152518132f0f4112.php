<?php $__env->startSection('title', 'Leads & Prospects'); ?>
<?php $__env->startSection('header_title', 'Leads & Prospects'); ?>
<?php $__env->startSection('header_subtitle', 'Track Day-Shift leads by source, client type, status & jump straight into WhatsApp or Booking'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-5">
    <!-- Top Actions & Filters -->
    <div class="crm-card p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="text-xs font-bold" style="color: var(--text-muted);">
                Showing <?php echo e($leads->total()); ?> lead(s)
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?php if(auth()->user()->isAdmin()): ?>
                    <a href="<?php echo e(route('leads.distribution')); ?>" class="btn-secondary text-xs py-2 px-3">
                        <i data-lucide="split" class="w-3.5 h-3.5 text-sky-500"></i> Lead Distribution Pool
                    </a>
                <?php endif; ?>
                <a href="<?php echo e(route('leads.import')); ?>" class="btn-secondary text-xs py-2 px-3">
                    <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-emerald-500"></i> Import CSV / Excel
                </a>
                <a href="<?php echo e(route('leads.create')); ?>" class="btn-primary text-xs py-2 px-3.5">
                    <i data-lucide="user-plus" class="w-3.5 h-3.5"></i> Add New Lead
                </a>
            </div>
        </div>

        <form method="GET" action="<?php echo e(route('leads.index')); ?>" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
            <input type="text" name="search" value="<?php echo e(request('search')); ?>" placeholder="Search company, lead name, phone, email..." class="crm-input text-xs lg:col-span-2">

            <select name="source" class="crm-select text-xs">
                <option value="">All Sources</option>
                <?php $__currentLoopData = $sources; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $src): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($src); ?>" <?php echo e(request('source') === $src ? 'selected' : ''); ?>><?php echo e($src); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>

            <select name="status" class="crm-select text-xs">
                <option value="">All Statuses</option>
                <?php $__currentLoopData = ['new','contacted','meeting_scheduled','meeting_completed','interested','follow_up_required','proposal_sent','negotiation','closure_pending','deal_won','deal_lost','not_interested','dnc']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $st): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($st); ?>" <?php echo e(request('status') === $st ? 'selected' : ''); ?>><?php echo e(ucwords(str_replace('_', ' ', $st))); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>

            <select name="client_type" class="crm-select text-xs">
                <option value="">New &amp; Existing Clients</option>
                <option value="new_client" <?php echo e(request('client_type') === 'new_client' ? 'selected' : ''); ?>>New Client</option>
                <option value="existing_client" <?php echo e(request('client_type') === 'existing_client' ? 'selected' : ''); ?>>Existing Client Upsell</option>
            </select>

            <?php if(auth()->user()->isAdmin()): ?>
                <select name="sales_person_id" class="crm-select text-xs">
                    <option value="">All Sales Persons</option>
                    <?php $__currentLoopData = $salesPersons; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($sp->id); ?>" <?php echo e((int) request('sales_person_id') === (int) $sp->id ? 'selected' : ''); ?>><?php echo e($sp->name); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            <?php endif; ?>

            <div class="flex items-center gap-2 <?php echo e(auth()->user()->isAdmin() ? 'lg:col-span-6 justify-end' : ''); ?>">
                <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Filter</button>
                <a href="<?php echo e(route('leads.index')); ?>" class="btn-secondary text-xs py-2 px-3">Reset</a>
            </div>
        </form>
    </div>

    <!-- Leads Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Company &amp; Lead Name</th>
                        <th>Contact</th>
                        <th>Source &amp; Type</th>
                        <th>Service</th>
                        <th>Owner</th>
                        <th>Status</th>
                        <th class="text-right">Quick Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $leads; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $lead): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td>
                                <a href="<?php echo e(route('leads.show', $lead->id)); ?>" class="font-bold text-sm hover:text-[#365CF5]" style="color: var(--text-primary);">
                                    <?php echo e($lead->business_name); ?>

                                </a>
                                <div class="text-xs" style="color: var(--text-muted);">
                                    <?php echo e($lead->client_name); ?>

                                    <?php if($lead->designation): ?> · <?php echo e($lead->designation); ?> <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="text-xs font-semibold" style="color: var(--text-primary);"><?php echo e($lead->phone); ?></div>
                                <?php if($lead->email): ?>
                                    <div class="text-[11px]" style="color: var(--text-muted);"><?php echo e($lead->email); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="crm-badge badge-blue text-[10px]"><?php echo e($lead->source_of_lead ?: 'Manual'); ?></span>
                                <?php if($lead->client_type === 'existing_client'): ?>
                                    <span class="crm-badge badge-emerald text-[10px] ml-1">Existing Client</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-xs" style="color: var(--text-secondary);"><?php echo e($lead->service?->name ?? '—'); ?></td>
                            <td class="text-xs font-semibold" style="color: var(--text-primary);">
                                <?php echo e($lead->assignedSalesPerson?->name ?? ($lead->lead_pool_status === 'unassigned' ? 'Unassigned Pool' : '—')); ?>

                            </td>
                            <td>
                                <span class="crm-badge <?php echo e($lead->status === 'deal_won' ? 'badge-emerald' : ($lead->status === 'dnc' || $lead->status === 'deal_lost' ? 'badge-rose' : 'badge-slate')); ?> text-[10px]">
                                    <?php echo e(ucwords(str_replace('_', ' ', $lead->status))); ?>

                                </span>
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="<?php echo e(route('whatsapp.open_lead', $lead->id)); ?>"
                                       class="p-1.5 rounded-lg bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 hover:bg-emerald-500/25"
                                       title="WhatsApp Chat">
                                        <i data-lucide="message-circle" class="w-4 h-4"></i>
                                    </a>
                                    <a href="<?php echo e(route('meetings.create', ['lead_id' => $lead->id])); ?>"
                                       class="p-1.5 rounded-lg bg-[#365CF5]/15 text-[#365CF5] hover:bg-[#365CF5]/25"
                                       title="Book Online / Physical Meeting">
                                        <i data-lucide="calendar-plus" class="w-4 h-4"></i>
                                    </a>
                                    <a href="<?php echo e(route('leads.show', $lead->id)); ?>" class="btn-secondary text-xs py-1 px-2.5">View</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="7" class="text-center py-10 text-sm" style="color: var(--text-muted);">No leads match your filters yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if($leads->hasPages()): ?>
            <div class="p-4 border-t crm-border"><?php echo e($leads->links()); ?></div>
        <?php endif; ?>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/leads/index.blade.php ENDPATH**/ ?>