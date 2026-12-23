<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames(([
    'size' => 86,
    'variant' => 'emerald', // emerald | gold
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
    'size' => 86,
    'variant' => 'emerald', // emerald | gold
]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>
<?php
    $uid = 'emblem_' . substr(md5(uniqid('', true)), 0, 7);
    $isGold = $variant === 'gold';
?>
<div class="relative inline-flex items-center justify-center flex-shrink-0 select-none crm-emblem-responsive" style="width: <?php echo e($size); ?>px; height: <?php echo e($size); ?>px;" aria-hidden="true">
    <svg width="<?php echo e($size); ?>" height="<?php echo e($size); ?>" viewBox="0 0 100 100" fill="none" class="gam-emblem-aura">
        <defs>
            <linearGradient id="<?php echo e($uid); ?>_outer" x1="12" y1="8" x2="88" y2="92" gradientUnits="userSpaceOnUse">
                <?php if($isGold): ?>
                    <stop offset="0%" stop-color="#FCE7A2" />
                    <stop offset="48%" stop-color="#F5C76B" />
                    <stop offset="100%" stop-color="#9A6B16" />
                <?php else: ?>
                    <stop offset="0%" style="stop-color: var(--emblem-start, #6EE7B7)" />
                    <stop offset="45%" style="stop-color: var(--emblem-mid, #10B981)" />
                    <stop offset="100%" style="stop-color: var(--emblem-end, #065F46)" />
                <?php endif; ?>
            </linearGradient>
            <linearGradient id="<?php echo e($uid); ?>_facetA" x1="20" y1="18" x2="80" y2="82" gradientUnits="userSpaceOnUse">
                <?php if($isGold): ?>
                    <stop offset="0%" stop-color="#FEF3C7" stop-opacity="0.95" />
                    <stop offset="100%" stop-color="#F5C76B" stop-opacity="0.85" />
                <?php else: ?>
                    <stop offset="0%" style="stop-color: var(--emblem-start, #A7F3D0)" stop-opacity="0.95" />
                    <stop offset="100%" style="stop-color: var(--emblem-end, #047857)" stop-opacity="0.85" />
                <?php endif; ?>
            </linearGradient>
            <linearGradient id="<?php echo e($uid); ?>_core" x1="50" y1="24" x2="50" y2="76" gradientUnits="userSpaceOnUse">
                <?php if($isGold): ?>
                    <stop offset="0%" stop-color="#FFFBEB" />
                    <stop offset="100%" stop-color="#F5C76B" />
                <?php else: ?>
                    <stop offset="0%" stop-color="#EFF6FF" />
                    <stop offset="100%" style="stop-color: var(--emblem-mid, #10B981)" />
                <?php endif; ?>
            </linearGradient>
            <radialGradient id="<?php echo e($uid); ?>_halo" cx="50%" cy="50%" r="50%">
                <stop offset="0%" <?php if($isGold): ?> stop-color="#F5C76B" <?php else: ?> style="stop-color: var(--emblem-mid, #10B981)" <?php endif; ?> stop-opacity="0.34" />
                <stop offset="100%" <?php if($isGold): ?> stop-color="#F5C76B" <?php else: ?> style="stop-color: var(--emblem-mid, #10B981)" <?php endif; ?> stop-opacity="0" />
            </radialGradient>
        </defs>

        <!-- Localized Soft Halo & Precision Orbital Ring -->
        <circle cx="50" cy="50" r="46" fill="url(#<?php echo e($uid); ?>_halo)" />
        <circle cx="50" cy="50" r="41" stroke="url(#<?php echo e($uid); ?>_outer)" stroke-width="1.4" stroke-dasharray="14 6 4 6" opacity="0.65" />
        <circle cx="50" cy="50" r="35" stroke="url(#<?php echo e($uid); ?>_outer)" stroke-width="1" opacity="0.32" />

        <!-- Original Sales CRM Faceted Hex-Crest Shield -->
        <polygon points="50,12 81,30 81,66 50,86 19,66 19,30" fill="#0B130F" fill-opacity="0.72" stroke="url(#<?php echo e($uid); ?>_outer)" stroke-width="2.2" />
        <!-- Top Specular Facets -->
        <polygon points="50,16 77,32 50,48 23,32" fill="url(#<?php echo e($uid); ?>_facetA)" opacity="0.45" />
        <polygon points="50,48 77,32 77,64 50,81" fill="url(#<?php echo e($uid); ?>_outer)" opacity="0.28" />
        <polygon points="50,48 23,32 23,64 50,81" fill="#042F2E" opacity="0.35" />

        <!-- Inner Ascending Sales Peak / Apex Spark -->
        <path d="M50 25L63 50L50 45L37 50L50 25Z" fill="url(#<?php echo e($uid); ?>_core)" />
        <path d="M50 49L65 55L50 72L35 55L50 49Z" fill="url(#<?php echo e($uid); ?>_facetA)" opacity="0.92" />
        <!-- Crisp Specular Highlight Nodes -->
        <circle cx="50" cy="12" r="2.2" fill="<?php echo e($isGold ? '#FEF3C7' : '#DBEAFE'); ?>" />
        <circle cx="81" cy="30" r="1.6" <?php if($isGold): ?> fill="#F5C76B" <?php else: ?> style="fill: var(--emblem-node, #34D399)" <?php endif; ?> />
        <circle cx="19" cy="66" r="1.6" <?php if($isGold): ?> fill="#F5C76B" <?php else: ?> style="fill: var(--emblem-node, #34D399)" <?php endif; ?> />
    </svg>
</div>
<?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/components/crm-emblem.blade.php ENDPATH**/ ?>