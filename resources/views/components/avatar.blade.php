@props(['user' => null, 'size' => 'md', 'ring' => false])
@php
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
@endphp

@if($user && $user->avatar_url)
    <img src="{{ $user->avatar_url }}" alt="{{ $user->name }}"
         class="{{ $sizeClass }} {{ $ringClass }} rounded-full object-cover flex-shrink-0">
@else
    <div class="{{ $sizeClass }} {{ $ringClass }} crm-avatar-badge rounded-full bg-gradient-to-br {{ $avatarClass }} text-white font-bold flex items-center justify-center flex-shrink-0 select-none">
        {{ $user?->initials ?? 'U' }}
    </div>
@endif
