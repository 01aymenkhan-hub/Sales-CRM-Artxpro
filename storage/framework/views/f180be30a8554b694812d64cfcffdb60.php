<?php $__env->startSection('title', 'Add New Lead'); ?>
<?php $__env->startSection('header_title', 'Add New Lead'); ?>
<?php $__env->startSection('header_subtitle', 'Day-Shift Format — Compulsory: Company Name, Contact Number & Lead Name'); ?>

<?php $__env->startSection('content'); ?>
<div class="max-w-4xl mx-auto">
    <div class="crm-card p-6">
        <form method="POST" action="<?php echo e(route('leads.store')); ?>" class="space-y-6">
            <?php echo csrf_field(); ?>

            <!-- Compulsory 3 Fields -->
            <div>
                <h2 class="font-display font-bold text-sm uppercase tracking-wider text-[#365CF5] mb-3">Compulsory Lead Details</h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="crm-label">Company Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="business_name" value="<?php echo e(old('business_name')); ?>" required placeholder="e.g. Crescent Tech Solutions" class="crm-input">
                    </div>
                    <div>
                        <label class="crm-label">Contact Number <span class="text-rose-500">*</span></label>
                        <input type="text" name="phone" value="<?php echo e(old('phone')); ?>" required placeholder="+92 300 1234567" class="crm-input">
                    </div>
                    <div>
                        <label class="crm-label">Lead Name (Spoken With) <span class="text-rose-500">*</span></label>
                        <input type="text" name="client_name" value="<?php echo e(old('client_name')); ?>" required placeholder="e.g. Bilal Ahmed" class="crm-input">
                    </div>
                </div>
            </div>

            <!-- Primary Optional Day-Shift Fields -->
            <div class="pt-4 border-t crm-border">
                <h2 class="font-display font-bold text-sm uppercase tracking-wider mb-3" style="color: var(--text-muted);">Contact Profile &amp; Lead Source (Optional)</h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="crm-label">Designation</label>
                        <input type="text" name="designation" value="<?php echo e(old('designation')); ?>" placeholder="CEO / Marketing Manager" class="crm-input">
                    </div>
                    <div>
                        <label class="crm-label">Birthday</label>
                        <input type="date" name="birthday" value="<?php echo e(old('birthday')); ?>" class="crm-input">
                    </div>
                    <div>
                        <label class="crm-label">Email Address</label>
                        <input type="email" name="email" value="<?php echo e(old('email')); ?>" placeholder="name@company.pk" class="crm-input">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
                    <div>
                        <label class="crm-label">Source of Lead</label>
                        <select name="source_of_lead" class="crm-select">
                            <?php $__currentLoopData = $leadSources; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $src): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($src); ?>" <?php echo e(old('source_of_lead', 'Cold Outreach') === $src ? 'selected' : ''); ?>><?php echo e($src); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div>
                        <label class="crm-label">Interested Service</label>
                        <select name="service_id" class="crm-select">
                            <option value="">-- Select Service --</option>
                            <?php $__currentLoopData = $services; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $svc): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($svc->id); ?>" <?php echo e((int) old('service_id') === (int) $svc->id ? 'selected' : ''); ?>><?php echo e($svc->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <?php if(auth()->user()->isAdmin()): ?>
                        <div>
                            <label class="crm-label">Assign to Sales Person</label>
                            <select name="assigned_sales_person_id" class="crm-select">
                                <option value="">Keep in Unassigned Pool</option>
                                <?php $__currentLoopData = $salesPersons; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($sp->id); ?>" <?php echo e((int) old('assigned_sales_person_id') === (int) $sp->id ? 'selected' : ''); ?>><?php echo e($sp->name); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                    <?php else: ?>
                        <div>
                            <label class="crm-label">Industry / Category</label>
                            <input type="text" name="industry" value="<?php echo e(old('industry')); ?>" placeholder="Real Estate, Clinic, Textile..." class="crm-input">
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Location & Notes -->
            <div class="pt-4 border-t crm-border grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="crm-label">Website</label>
                    <input type="text" name="website" value="<?php echo e(old('website')); ?>" placeholder="https://company.pk" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">City</label>
                    <input type="text" name="city" value="<?php echo e(old('city')); ?>" placeholder="Karachi / Lahore" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Area / Location</label>
                    <input type="text" name="location" value="<?php echo e(old('location')); ?>" placeholder="DHA / Gulberg" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Country</label>
                    <input type="text" name="country" value="<?php echo e(old('country', 'Pakistan')); ?>" class="crm-input">
                </div>
                <?php if(auth()->user()->isAdmin()): ?>
                    <div class="md:col-span-2">
                        <label class="crm-label">Industry / Category</label>
                        <input type="text" name="industry" value="<?php echo e(old('industry')); ?>" placeholder="IT, E-Commerce, Clinic..." class="crm-input">
                    </div>
                <?php endif; ?>
                <div class="md:col-span-4">
                    <label class="crm-label">Initial Notes</label>
                    <textarea name="notes" rows="3" class="crm-input" placeholder="Call discussion, requirements, or budget notes..."><?php echo e(old('notes')); ?></textarea>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t crm-border">
                <a href="<?php echo e(route('leads.index')); ?>" class="btn-secondary text-xs py-2.5 px-4">Cancel</a>
                <button type="submit" class="btn-primary text-xs py-2.5 px-6 cursor-pointer">
                    <i data-lucide="user-plus" class="w-4 h-4"></i> Save Lead
                </button>
            </div>
        </form>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/leads/create.blade.php ENDPATH**/ ?>