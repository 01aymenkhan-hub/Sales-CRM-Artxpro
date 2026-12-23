@props([
    'user' => null,
    'name' => null,
    'role' => null,
    'showRole' => true,
    'onDark' => false,
    'size' => 'sm',
    'fallback' => 'Team Member',
    'prefix' => '',
    'nameClass' => '',
])

@php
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
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center flex-wrap gap-1.5 min-w-0 max-w-full align-middle']) }}>
    @if($prefix)
        <span class="opacity-80">{{ $prefix }}</span>
    @endif
    <span class="{{ trim($nameClass . ' truncate') }}">{{ $cleanName }}</span>
    @if($showRole && $hasValidRole)
        <span class="crm-role-pill {{ $size === 'xs' ? 'crm-role-pill--xs' : '' }} {{ $pillClass }}">
            {{ $meta['label'] }}
        </span>
    @endif
</span>
