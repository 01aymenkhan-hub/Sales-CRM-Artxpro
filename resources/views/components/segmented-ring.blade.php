@props([
    'percentage' => 0,
    'size' => 156,
    'segments' => 36,
    'topLabel' => 'Next Unlock',
    'centerValue' => null,
    'accent' => 'emerald', // emerald | gold
])
@php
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
@endphp
<div class="relative inline-flex items-center justify-center flex-shrink-0 select-none" style="width: {{ $size }}px; height: {{ $size }}px;">
    <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 {{ $size }} {{ $size }}"
         data-segmented-ring
         data-seg-color-class="{{ $colorClass }}"
         role="img"
         aria-label="{{ $topLabel }}: {{ round($pct) }}%">
        @for($i = 0; $i < $segments; $i++)
            @php
                $deg = $startAngleDeg + ($i * $stepDeg);
                $rad = deg2rad($deg);
                $x1 = round($cx + $innerR * cos($rad), 2);
                $y1 = round($cy + $innerR * sin($rad), 2);
                $x2 = round($cx + $outerR * cos($rad), 2);
                $y2 = round($cy + $outerR * sin($rad), 2);
                $isActive = $i < $filledCount;
            @endphp
            <line x1="{{ $x1 }}" y1="{{ $y1 }}" x2="{{ $x2 }}" y2="{{ $y2 }}"
                  stroke-width="3.2"
                  stroke-linecap="round"
                  data-seg-active="{{ $isActive ? 'true' : 'false' }}"
                  class="seg-tick-inactive" />
        @endfor
    </svg>
    <div class="absolute inset-0 flex flex-col items-center justify-center text-center px-4 pointer-events-none">
        @if($topLabel)
            <span class="text-[11px] font-semibold truncate max-w-[100px]" style="color: var(--text-muted);">{{ $topLabel }}</span>
        @endif
        <span class="font-display font-extrabold text-3xl leading-none mt-1" style="color: var(--text-primary);">
            {{ $centerValue ?? (round($pct) . '%') }}
        </span>
    </div>
</div>
