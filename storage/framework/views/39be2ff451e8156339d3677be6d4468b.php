<?php
    $selectedTz = $selected ?? 'America/New_York';
    $featuredTzs = \App\Support\TimezoneHelper::featured();
    $otherTzs = \App\Support\TimezoneHelper::remainingIdentifiers();
?>
<optgroup label="Popular &amp; Regional Timezones">
    <?php $__currentLoopData = $featuredTzs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tzId => $tzLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <option value="<?php echo e($tzId); ?>" <?php echo e($selectedTz === $tzId ? 'selected' : ''); ?>><?php echo e($tzLabel); ?></option>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</optgroup>
<optgroup label="All IANA Timezones">
    <?php $__currentLoopData = $otherTzs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tzId): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <option value="<?php echo e($tzId); ?>" <?php echo e($selectedTz === $tzId ? 'selected' : ''); ?>><?php echo e($tzId); ?></option>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</optgroup>
<?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/partials/timezone-options.blade.php ENDPATH**/ ?>