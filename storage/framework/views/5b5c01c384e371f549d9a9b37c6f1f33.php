<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames(([
    'user' => null,
    'name' => null,
    'role' => null,
    'showRole' => true,
    'onDark' => false,
    'size' => 'sm',
    'fallback' => 'Team Member',
    'prefix' => '',
    'nameClass' => '',
]));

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

foreach (array_filter(([
    'user' => null,
    'name' => null,
    'role' => null,
    'showRole' => true,
    'onDark' => false,
    'size' => 'sm',
    'fallback' => 'Team Member',
    'prefix' => '',
    'nameClass' => '',
]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<?php
    $rawName = $name ?? $user?->name ?? $fallback;
    $cleanName = \App\Models\User::stripRoleSuffix((string) $rawName);
    if ($cleanName === '') {
        $cleanName = (string) ($fallback ?: $rawName);
    }

    $resolvedRole = $role ?? $user?->role?->name;
    $meta = \App\Models\User::roleBadgeMeta($resolvedRole, (string) $rawName);
    $hasValidRole = $resolvedRole || \App\Models\User::inferRoleFromName((string) $rawName);

    $pillSize = $size === 'xs' ? 'text-[9.5px] px-1.5 py-[1px]' : 'text-[10px] px-2 py-[2px]';
    $pillClass = $onDark ? $meta['dark_pill_class'] : $meta['pill_class'];
?>

<span <?php echo e($attributes->merge(['class' => 'inline-flex items-center flex-wrap gap-1.5 min-w-0 max-w-full align-middle'])); ?>>
    <?php if($prefix): ?>
        <span class="opacity-80"><?php echo e($prefix); ?></span>
    <?php endif; ?>
    <span class="<?php echo e(trim($nameClass . ' truncate')); ?>"><?php echo e($cleanName); ?></span>
    <?php if($showRole && $hasValidRole): ?>
        <span class="crm-role-pill <?php echo e($size === 'xs' ? 'crm-role-pill--xs' : ''); ?> <?php echo e($pillClass); ?>">
            <?php echo e($meta['label']); ?>

        </span>
    <?php endif; ?>
</span>
<?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/components/user-name.blade.php ENDPATH**/ ?>