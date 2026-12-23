@props([
    'size' => 86,
    'variant' => 'emerald', // emerald | gold
])
@php
    $uid = 'emblem_' . substr(md5(uniqid('', true)), 0, 7);
    $isGold = $variant === 'gold';
@endphp
<div class="relative inline-flex items-center justify-center flex-shrink-0 select-none crm-emblem-responsive" style="width: {{ $size }}px; height: {{ $size }}px;" aria-hidden="true">
    <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 100 100" fill="none" class="gam-emblem-aura">
        <defs>
            <linearGradient id="{{ $uid }}_outer" x1="12" y1="8" x2="88" y2="92" gradientUnits="userSpaceOnUse">
                @if($isGold)
                    <stop offset="0%" stop-color="#FCE7A2" />
                    <stop offset="48%" stop-color="#F5C76B" />
                    <stop offset="100%" stop-color="#9A6B16" />
                @else
                    <stop offset="0%" style="stop-color: var(--emblem-start, #6EE7B7)" />
                    <stop offset="45%" style="stop-color: var(--emblem-mid, #10B981)" />
                    <stop offset="100%" style="stop-color: var(--emblem-end, #065F46)" />
                @endif
            </linearGradient>
            <linearGradient id="{{ $uid }}_facetA" x1="20" y1="18" x2="80" y2="82" gradientUnits="userSpaceOnUse">
                @if($isGold)
                    <stop offset="0%" stop-color="#FEF3C7" stop-opacity="0.95" />
                    <stop offset="100%" stop-color="#F5C76B" stop-opacity="0.85" />
                @else
                    <stop offset="0%" style="stop-color: var(--emblem-start, #A7F3D0)" stop-opacity="0.95" />
                    <stop offset="100%" style="stop-color: var(--emblem-end, #047857)" stop-opacity="0.85" />
                @endif
            </linearGradient>
            <linearGradient id="{{ $uid }}_core" x1="50" y1="24" x2="50" y2="76" gradientUnits="userSpaceOnUse">
                @if($isGold)
                    <stop offset="0%" stop-color="#FFFBEB" />
                    <stop offset="100%" stop-color="#F5C76B" />
                @else
                    <stop offset="0%" stop-color="#EFF6FF" />
                    <stop offset="100%" style="stop-color: var(--emblem-mid, #10B981)" />
                @endif
            </linearGradient>
            <radialGradient id="{{ $uid }}_halo" cx="50%" cy="50%" r="50%">
                <stop offset="0%" @if($isGold) stop-color="#F5C76B" @else style="stop-color: var(--emblem-mid, #10B981)" @endif stop-opacity="0.34" />
                <stop offset="100%" @if($isGold) stop-color="#F5C76B" @else style="stop-color: var(--emblem-mid, #10B981)" @endif stop-opacity="0" />
            </radialGradient>
        </defs>

        <!-- Localized Soft Halo & Precision Orbital Ring -->
        <circle cx="50" cy="50" r="46" fill="url(#{{ $uid }}_halo)" />
        <circle cx="50" cy="50" r="41" stroke="url(#{{ $uid }}_outer)" stroke-width="1.4" stroke-dasharray="14 6 4 6" opacity="0.65" />
        <circle cx="50" cy="50" r="35" stroke="url(#{{ $uid }}_outer)" stroke-width="1" opacity="0.32" />

        <!-- Original Sales CRM Faceted Hex-Crest Shield -->
        <polygon points="50,12 81,30 81,66 50,86 19,66 19,30" fill="#0B130F" fill-opacity="0.72" stroke="url(#{{ $uid }}_outer)" stroke-width="2.2" />
        <!-- Top Specular Facets -->
        <polygon points="50,16 77,32 50,48 23,32" fill="url(#{{ $uid }}_facetA)" opacity="0.45" />
        <polygon points="50,48 77,32 77,64 50,81" fill="url(#{{ $uid }}_outer)" opacity="0.28" />
        <polygon points="50,48 23,32 23,64 50,81" fill="#042F2E" opacity="0.35" />

        <!-- Inner Ascending Sales Peak / Apex Spark -->
        <path d="M50 25L63 50L50 45L37 50L50 25Z" fill="url(#{{ $uid }}_core)" />
        <path d="M50 49L65 55L50 72L35 55L50 49Z" fill="url(#{{ $uid }}_facetA)" opacity="0.92" />
        <!-- Crisp Specular Highlight Nodes -->
        <circle cx="50" cy="12" r="2.2" fill="{{ $isGold ? '#FEF3C7' : '#DBEAFE' }}" />
        <circle cx="81" cy="30" r="1.6" @if($isGold) fill="#F5C76B" @else style="fill: var(--emblem-node, #34D399)" @endif />
        <circle cx="19" cy="66" r="1.6" @if($isGold) fill="#F5C76B" @else style="fill: var(--emblem-node, #34D399)" @endif />
    </svg>
</div>
