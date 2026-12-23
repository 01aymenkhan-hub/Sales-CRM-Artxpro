<?php $__env->startSection('title', 'Import Leads (CSV / Excel)'); ?>
<?php $__env->startSection('header_title', 'Import Day-Shift Leads (CSV / XLS / XLSX)'); ?>
<?php $__env->startSection('header_subtitle', 'Compulsory: Company Name, Contact Number, Lead Name · Optional: Designation, Birthday, Email Address & Lead Source'); ?>

<?php $__env->startSection('content'); ?>
<div class="space-y-6">
    <!-- Day-Shift Format Specification Card -->
    <div class="crm-card p-5 border-l-4 border-l-[#365CF5] flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Day-Shift Excel / CSV Template Format</h2>
            <p class="text-xs mt-1" style="color: var(--text-secondary);">
                <strong class="text-rose-600 dark:text-rose-400">Compulsory (3):</strong> Company Name, Contact Number, Lead Name
                <span class="mx-2">·</span>
                <strong class="text-[#365CF5]">Optional (3+):</strong> Designation, Birthday, Email Address, Lead Source, City, Service
            </p>
        </div>
        <a href="<?php echo e(route('leads.import.sample')); ?>" class="btn-primary text-xs py-2.5 px-4">
            <i data-lucide="download" class="w-4 h-4"></i> Download Day-Shift Sample Excel (.xlsx)
        </a>
    </div>

    <!-- Upload Form -->
    <div class="crm-card p-6">
        <form method="POST" action="<?php echo e(route('leads.import.direct')); ?>" id="lead-import-form" enctype="multipart/form-data" class="space-y-5">
            <?php echo csrf_field(); ?>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="crm-label">Spreadsheet File (.csv, .xls, .xlsx) <span class="text-rose-500">*</span></label>
                    <input type="file" name="import_file" required accept=".csv,.xls,.xlsx" class="crm-input py-2">
                </div>
                <div>
                    <label class="crm-label">Default Source of Leads <span class="text-rose-500">*</span></label>
                    <select name="source_of_lead" required class="crm-select">
                        <?php $__currentLoopData = $leadSources; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $src): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($src); ?>" <?php echo e(old('source_of_lead', 'CSV / Excel Import') === $src ? 'selected' : ''); ?>><?php echo e($src); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>

            <?php if(auth()->user()->isAdmin()): ?>
                <div class="p-4 rounded-xl border crm-border bg-slate-50/70 dark:bg-slate-900/40 space-y-3">
                    <h3 class="font-display font-bold text-xs uppercase tracking-wider" style="color: var(--text-muted);">Sales Head Lead Assignment Option</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <label class="p-3 rounded-xl border crm-border cursor-pointer flex items-center gap-2 text-xs font-semibold">
                            <input type="radio" name="assignment_mode" value="pool" checked onchange="toggleImportAssignMode()" class="text-[#365CF5]">
                            Keep in Unassigned Pool
                        </label>
                        <label class="p-3 rounded-xl border crm-border cursor-pointer flex items-center gap-2 text-xs font-semibold">
                            <input type="radio" name="assignment_mode" value="equal_split" onchange="toggleImportAssignMode()" class="text-[#365CF5]">
                            Split Equally Across Team
                        </label>
                        <label class="p-3 rounded-xl border crm-border cursor-pointer flex items-center gap-2 text-xs font-semibold">
                            <input type="radio" name="assignment_mode" value="specific" onchange="toggleImportAssignMode()" class="text-[#365CF5]">
                            Assign to Specific Person
                        </label>
                    </div>

                    <div id="import-equal-users" class="hidden pt-2 flex flex-wrap gap-2">
                        <?php $__currentLoopData = $salesPersons; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border crm-border text-xs font-semibold cursor-pointer">
                                <input type="checkbox" name="assigned_user_ids[]" value="<?php echo e($sp->id); ?>" checked class="rounded text-[#365CF5]">
                                <?php echo e($sp->name); ?>

                            </label>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>

                    <div id="import-specific-user" class="hidden pt-2 max-w-sm">
                        <select name="specific_user_id" class="crm-select text-xs">
                            <option value="">-- Choose Sales Person --</option>
                            <?php $__currentLoopData = $salesPersons; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($sp->id); ?>"><?php echo e($sp->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                </div>
            <?php endif; ?>

            <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                <button type="submit" formaction="<?php echo e(route('leads.import.preview')); ?>" class="btn-secondary text-xs py-2.5 px-4 cursor-pointer">
                    <i data-lucide="columns" class="w-4 h-4"></i> Preview &amp; Map Custom Columns
                </button>
                <button type="submit" class="btn-primary text-xs py-2.5 px-6 cursor-pointer">
                    <i data-lucide="upload" class="w-4 h-4"></i> Direct 1-Click Import
                </button>
            </div>
        </form>
    </div>

    <!-- Import History -->
    <div class="crm-card overflow-hidden">
        <div class="p-5 border-b crm-border">
            <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Recent Import Batches</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>File &amp; Format</th>
                        <th>Source</th>
                        <th>Uploaded By</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Imported</th>
                        <th class="text-right">Duplicates / Blocked / Errors</th>
                        <th class="text-right">Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $batches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $b): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td class="font-semibold text-sm"><?php echo e($b->filename); ?> <span class="crm-badge badge-slate text-[10px]"><?php echo e($b->file_format); ?></span></td>
                            <td><span class="crm-badge badge-blue text-[10px]"><?php echo e($b->source_of_lead); ?></span></td>
                            <td class="text-xs"><?php echo e($b->user?->name); ?></td>
                            <td class="text-right font-semibold"><?php echo e($b->total_rows); ?></td>
                            <td class="text-right font-bold text-emerald-600"><?php echo e($b->imported_rows); ?></td>
                            <td class="text-right text-xs" style="color: var(--text-muted);">
                                <?php echo e($b->duplicate_rows); ?> dup · <?php echo e($b->dnc_blocked_rows + $b->already_client_blocked_rows); ?> blocked · <?php echo e($b->error_rows); ?> err
                            </td>
                            <td class="text-right">
                                <a href="<?php echo e(route('leads.import.batch', $b->id)); ?>" class="btn-secondary text-xs py-1 px-2.5">Report</a>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="7" class="text-center py-8 text-xs" style="color: var(--text-muted);">No spreadsheets imported yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if($batches->hasPages()): ?>
            <div class="p-4 border-t crm-border"><?php echo e($batches->links()); ?></div>
        <?php endif; ?>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
function toggleImportAssignMode() {
    const mode = document.querySelector('input[name="assignment_mode"]:checked')?.value;
    document.getElementById('import-equal-users')?.classList.toggle('hidden', mode !== 'equal_split');
    document.getElementById('import-specific-user')?.classList.toggle('hidden', mode !== 'specific');
}
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/leads/import.blade.php ENDPATH**/ ?>