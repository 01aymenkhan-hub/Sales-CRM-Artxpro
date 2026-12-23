<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames((['user' => null, 'size' => 'md', 'ring' => false]));

foreach ($attributes->all() as $__key => $__value) {
    if (in_array($__key, $__propNames)) {
        $$__key = $$__key ?? $__value;
    } else {
        $__newAttributes[$__key] = $__value;
    }
}

$attributes = new \Illuminate\View\ComponentAttributeBag($__newAttributes);

unset($__propNames);
unset($__newAttributes);

foreach (array_filter((['user' => null, 'size' => 'md', 'ring' => false]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>
<?php
    $sizes = [
        'xs' => 'w-6 h-6 text-[10px]',
        'sm' => 'w-8 h-8 text-xs',
        'md' => 'w-9 h-9 text-xs',
        'lg' => 'w-12 h-12 text-sm',
        'xl' => 'w-16 h-16 text-lg',
    ];
    $sizeClass = $sizes[$size] ?? $sizes['md'];
    $roleName = $user?->role?->name ?? 'user';
    $avatarClass = match($roleName) {
        'admin' => 'crm-avatar-admin from-[#365CF5] to-[#7C5CFC]',
        'booker' => 'crm-avatar-booker from-[#13B8A6] to-[#365CF5]',
        'closer' => 'crm-avatar-closer from-[#7C5CFC] to-[#F43F5E]',
        default => 'from-slate-500 to-slate-700',
    };
    $ringClass = $ring ? 'ring-2 ring-white dark:ring-slate-900 shadow-md' : '';
?>

<?php if($user && $user->avatar_url): ?>
    <img src="<?php echo e($user->avatar_url); ?>" alt="<?php echo e($user->name); ?>"
         class="<?php echo e($sizeClass); ?> <?php echo e($ringClass); ?> rounded-full object-cover flex-shrink-0">
<?php else: ?>
    <div class="<?php echo e($sizeClass); ?> <?php echo e($ringClass); ?> crm-avatar-badge rounded-full bg-gradient-to-br <?php echo e($avatarClass); ?> text-white font-bold flex items-center justify-center flex-shrink-0 select-none">
        <?php echo e($user?->initials ?? 'U'); ?>

    </div>
<?php endif; ?>
<?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/components/avatar.blade.php ENDPATH**/ ?>