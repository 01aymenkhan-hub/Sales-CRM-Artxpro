@props([
    'percentage' => 0,
    'size' => 84,
    'stroke' => 7,
    'color' => '#365CF5',
    'label' => null,
    'sublabel' => null,
])
@php
    $pct = max(0, min(100, (float) $percentage));
    $radius = ($size - $stroke) / 2;
    $circumference = round(2 * pi() * $radius, 2);
    $gradId = 'ring_grad_' . substr(md5($size . '_' . $color . '_' . uniqid('', true)), 0, 8);
@endphp
<div class="relative inline-flex items-center justify-center flex-shrink-0 gam-ring-glow" style="width: {{ $size }}px; height: {{ $size }}px;">
    <svg width="{{ $size }}" height="{{ $size }}" class="-rotate-90" aria-hidden="true">
        <defs>
            <linearGradient id="{{ $gradId }}" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="{{ $color }}" />
                <stop offset="100%" stop-color="#13B8A6" />
            </linearGradient>
        </defs>
        <circle cx="{{ $size / 2 }}" cy="{{ $size / 2 }}" r="{{ $radius }}"
                fill="none" stroke="currentColor" stroke-width="{{ $stroke }}"
                class="opacity-15" />
        <circle cx="{{ $size / 2 }}" cy="{{ $size / 2 }}" r="{{ $radius }}"
                fill="none" stroke="url(#{{ $gradId }})" stroke-width="{{ $stroke }}"
                stroke-linecap="round"
                stroke-dasharray="{{ $circumference }}"
                stroke-dashoffset="{{ $circumference }}"
                data-ring-progress="{{ $pct }}"
                data-ring-circumference="{{ $circumference }}"
                style="transition: stroke-dashoffset 0.9s cubic-bezier(0.22, 1, 0.36, 1);" />
    </svg>
    <div class="absolute inset-0 flex flex-col items-center justify-center text-center leading-tight">
        <span class="font-display font-extrabold text-sm">{{ $label ?? (round($pct) . '%') }}</span>
        @if($sublabel)
            <span class="text-[9px] font-semibold opacity-75 mt-0.5">{{ $sublabel }}</span>
        @endif
    </div>
</div>
