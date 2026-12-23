<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames(([
    'tier' => 'gold', // gold | silver | platinum | emerald | bronze
    'label' => 'GOLD',
    'icon' => 'crown',
    'size' => 58,
    'locked' => false,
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
    'tier' => 'gold', // gold | silver | platinum | emerald | bronze
    'label' => 'GOLD',
    'icon' => 'crown',
    'size' => 58,
    'locked' => false,
]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>
<?php
    $uid = 'mb_' . substr(md5($tier . $label . uniqid('', true)), 0, 7);
    $normalizedTier = strtolower((string) $tier);
    $palette = match (true) {
        $locked => ['#475569', '#334155', '#1E293B', '#94A3B8', '#CBD5E1'],
        str_contains($normalizedTier, 'gold') || str_contains($normalizedTier, 'amber') => ['#FCE7A2', '#F5C76B', '#9A6B16', '#FFFBEB', '#F5C76B'],
        str_contains($normalizedTier, 'plat') || str_contains($normalizedTier, 'pro') || str_contains($normalizedTier, 'purple') => ['#DBEAFE', '#60A5FA', '#1D4ED8', '#EFF6FF', '#93C5FD'],
        str_contains($normalizedTier, 'emerald') || str_contains($normalizedTier, 'expert') || str_contains($normalizedTier, 'teal') => ['#A7F3D0', '#10B981', '#065F46', '#ECFDF5', '#34D399'],
        str_contains($normalizedTier, 'bronze') => ['#FED7AA', '#EA580C', '#7C2D12', '#FFF7ED', '#FB923C'],
        default => ['#F1F5F9', '#94A3B8', '#334155', '#FFFFFF', '#CBD5E1'], // Silver metallic
    };
?>
<div class="relative inline-flex flex-col items-center justify-center flex-shrink-0 select-none <?php echo e($locked ? 'opacity-65 grayscale' : ''); ?>" style="width: <?php echo e($size); ?>px; height: <?php echo e($size); ?>px;">
    <svg width="<?php echo e($size); ?>" height="<?php echo e($size); ?>" viewBox="0 0 64 64" fill="none" aria-hidden="true" class="<?php echo e($locked ? '' : 'gam-badge-art'); ?> rounded-2xl">
        <defs>
            <linearGradient id="<?php echo e($uid); ?>_rim" x1="8" y1="4" x2="56" y2="60" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="<?php echo e($palette[0]); ?>" />
                <stop offset="50%" stop-color="<?php echo e($palette[1]); ?>" />
                <stop offset="100%" stop-color="<?php echo e($palette[2]); ?>" />
            </linearGradient>
            <linearGradient id="<?php echo e($uid); ?>_face" x1="12" y1="8" x2="52" y2="56" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="#1E293B" />
                <stop offset="55%" stop-color="#111B2E" />
                <stop offset="100%" stop-color="#0B1220" />
            </linearGradient>
            <linearGradient id="<?php echo e($uid); ?>_sheen" x1="12" y1="8" x2="48" y2="34" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="<?php echo e($palette[0]); ?>" stop-opacity="0.34" />
                <stop offset="100%" stop-color="<?php echo e($palette[1]); ?>" stop-opacity="0" />
            </linearGradient>
        </defs>
        <!-- Metallic Shield Crest -->
        <path d="M32 4L54 12.5V31.5C54 45.2 44.6 55.4 32 60C19.4 55.4 10 45.2 10 31.5V12.5L32 4Z"
              fill="url(#<?php echo e($uid); ?>_face)" stroke="url(#<?php echo e($uid); ?>_rim)" stroke-width="2.6" />
        <path d="M32 7.5L50.5 14.8V31.2C50.5 42.8 42.6 51.6 32 55.8C21.4 51.6 13.5 42.8 13.5 31.2V14.8L32 7.5Z"
              fill="url(#<?php echo e($uid); ?>_sheen)" />
    </svg>
    <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
        <i data-lucide="<?php echo e($icon ?: 'crown'); ?>" class="w-4 h-4" style="color: <?php echo e($palette[3]); ?>;"></i>
        <?php if($label): ?>
            <span class="text-[7px] font-extrabold uppercase tracking-wider mt-0.5 max-w-[44px] truncate" style="color: <?php echo e($palette[4]); ?>;">
                <?php echo e(\Illuminate\Support\Str::limit($label, 9, '')); ?>

            </span>
        <?php endif; ?>
    </div>
</div>
<?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/components/metal-badge.blade.php ENDPATH**/ ?>