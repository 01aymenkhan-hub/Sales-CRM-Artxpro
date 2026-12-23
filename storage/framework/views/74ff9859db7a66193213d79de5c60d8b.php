<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames(([
    'percentage' => 0,
    'size' => 156,
    'segments' => 36,
    'topLabel' => 'Next Unlock',
    'centerValue' => null,
    'accent' => 'emerald', // emerald | gold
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
    'percentage' => 0,
    'size' => 156,
    'segments' => 36,
    'topLabel' => 'Next Unlock',
    'centerValue' => null,
    'accent' => 'emerald', // emerald | gold
]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>
<?php
    $pct = max(0, min(100, (float) $percentage));
    $filledCount = (int) round(($pct / 100) * $segments);
    $cx = $size / 2;
    $cy = $size / 2;
    $outerR = ($size / 2) - 6;
    $innerR = $outerR - 13;
    // Start at bottom-left (~135deg) and sweep 270deg clockwise for an open gauge arc, or full 360 starting from top (-90deg)
    $startAngleDeg = -90;
    $stepDeg = 360 / $segments;
    $colorClass = $accent === 'gold' ? 'seg-tick-active-gold' : 'seg-tick-active';
?>
<div class="relative inline-flex items-center justify-center flex-shrink-0 select-none" style="width: <?php echo e($size); ?>px; height: <?php echo e($size); ?>px;">
    <svg width="<?php echo e($size); ?>" height="<?php echo e($size); ?>" viewBox="0 0 <?php echo e($size); ?> <?php echo e($size); ?>"
         data-segmented-ring
         data-seg-color-class="<?php echo e($colorClass); ?>"
         role="img"
         aria-label="<?php echo e($topLabel); ?>: <?php echo e(round($pct)); ?>%">
        <?php for($i = 0; $i < $segments; $i++): ?>
            <?php
                $deg = $startAngleDeg + ($i * $stepDeg);
                $rad = deg2rad($deg);
                $x1 = round($cx + $innerR * cos($rad), 2);
                $y1 = round($cy + $innerR * sin($rad), 2);
                $x2 = round($cx + $outerR * cos($rad), 2);
                $y2 = round($cy + $outerR * sin($rad), 2);
                $isActive = $i < $filledCount;
            ?>
            <line x1="<?php echo e($x1); ?>" y1="<?php echo e($y1); ?>" x2="<?php echo e($x2); ?>" y2="<?php echo e($y2); ?>"
                  stroke-width="3.2"
                  stroke-linecap="round"
                  data-seg-active="<?php echo e($isActive ? 'true' : 'false'); ?>"
                  class="seg-tick-inactive" />
        <?php endfor; ?>
    </svg>
    <div class="absolute inset-0 flex flex-col items-center justify-center text-center px-4 pointer-events-none">
        <?php if($topLabel): ?>
            <span class="text-[11px] font-semibold truncate max-w-[100px]" style="color: var(--text-muted);"><?php echo e($topLabel); ?></span>
        <?php endif; ?>
        <span class="font-display font-extrabold text-3xl leading-none mt-1" style="color: var(--text-primary);">
            <?php echo e($centerValue ?? (round($pct) . '%')); ?>

        </span>
    </div>
</div>
<?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/components/segmented-ring.blade.php ENDPATH**/ ?>