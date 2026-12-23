@extends('layouts.app')

@section('title', 'Notifications Center')
@section('header_title', 'Notifications Center')
@section('header_subtitle', 'Real-time meeting alerts, reminders, deal updates, rescheduling requests & unlocked achievements')

@section('content')
@php
    $viewerTz = auth()->user()->timezone ?: 'UTC';
@endphp

<div class="max-w-4xl mx-auto space-y-5 animate-fade-up">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('notifications.index') }}"
               class="btn-secondary text-xs py-1.5 px-3 {{ !request('filter') && !request('category') ? '!border-[#365CF5] !text-[#365CF5]' : '' }}">
                All ({{ $notifications->total() }})
            </a>
            <a href="{{ route('notifications.index', ['filter' => 'unread']) }}"
               class="btn-secondary text-xs py-1.5 px-3 {{ request('filter') === 'unread' ? '!border-[#365CF5] !text-[#365CF5]' : '' }}">
                Unread (<span id="crm-page-unread-count">{{ $unreadCount }}</span>)
            </a>
            <form method="GET" action="{{ route('notifications.index') }}" class="inline-flex items-center">
                @if(request('filter'))
                    <input type="hidden" name="filter" value="{{ request('filter') }}">
                @endif
                <select name="category" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5">
                    <option value="">All Categories</option>
                    @foreach($categories as $catKey => $catMeta)
                        <option value="{{ $catKey }}" {{ request('category') === $catKey ? 'selected' : '' }}>
                            {{ $catMeta['label'] }}
                        </option>
                    @endforeach
                </select>
            </form>
        </div>

        <form method="POST" action="{{ route('notifications.read_all') }}" class="flex-shrink-0">
            @csrf
            <button type="submit" class="btn-secondary text-xs py-1.5 px-3">
                <i data-lucide="check-check" class="w-4 h-4 text-emerald-500"></i> Mark All as Read
            </button>
        </form>
    </div>

    <div class="crm-card overflow-hidden divide-y crm-border">
        @forelse($notifications as $notif)
            @php
                $isUnread = is_null($notif->read_at);
                $sev = $notif->severity ?: 'info';
                $sevStyles = match ($sev) {
                    'success' => ['text-emerald-600 dark:text-emerald-400 bg-emerald-500/15', 'badge-emerald', 'Success'],
                    'warning' => ['text-amber-600 dark:text-amber-400 bg-amber-500/15', 'badge-amber', 'Warning'],
                    'urgent' => ['text-rose-600 dark:text-rose-400 bg-rose-500/15', 'badge-rose', 'Urgent'],
                    default => ['text-[#365CF5] dark:text-blue-400 bg-[#365CF5]/15', 'badge-blue', 'Info'],
                };
                [$iconStyle, $sevBadge, $sevLabel] = $sevStyles;
                $icon = $notif->resolvedIcon();
                $actorLabel = $notif->actor_name ? \App\Models\User::stripRoleSuffix($notif->actor_name) : $notif->actor?->clean_name;
                $localTime = $notif->created_at->copy()->setTimezone($viewerTz)->format('M d, g:i A');
            @endphp
            <div class="p-4 sm:p-5 flex items-start justify-between gap-4 {{ $isUnread ? 'bg-[#365CF5]/[0.04] dark:bg-[#365CF5]/10' : '' }}">
                <div class="flex items-start gap-3.5 min-w-0">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0 {{ $iconStyle }}">
                        <i data-lucide="{{ $icon }}" class="w-5 h-5"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="font-display font-bold text-sm">{{ $notif->title }}</h3>
                            @if($isUnread)<span class="w-2 h-2 rounded-full bg-[#365CF5]"></span>@endif
                            @if(in_array($sev, ['urgent', 'warning', 'success'], true))
                                <span class="crm-badge {{ $sevBadge }} !py-0 !px-2 !text-[10px]">{{ $sevLabel }}</span>
                            @endif
                        </div>
                        <p class="text-xs mt-1 leading-relaxed" style="color: var(--text-secondary);">{{ $notif->message }}</p>
                        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[11px] mt-1.5" style="color: var(--text-muted);">
                            @if($actorLabel)
                                <span class="inline-flex items-center gap-1 font-medium" style="color: var(--text-secondary);">
                                    <i data-lucide="user" class="w-3 h-3"></i> {{ $actorLabel }}
                                </span>
                                <span>&middot;</span>
                            @endif
                            <span>{{ $localTime }} ({{ $notif->created_at->diffForHumans() }})</span>
                            @if($notif->category && isset($categories[$notif->category]))
                                <span>&middot;</span>
                                <span class="font-mono text-[10px] uppercase">{{ $categories[$notif->category]['label'] }}</span>
                            @endif
                        </div>
                    </div>
                </div>

                <form method="POST" action="{{ route('notifications.read', $notif->id) }}" class="flex-shrink-0">
                    @csrf
                    <button type="submit" class="btn-secondary text-xs py-1.5 px-3">
                        {{ $notif->action_url ? 'Open' : ($isUnread ? 'Mark Read' : 'Read') }}
                    </button>
                </form>
            </div>
        @empty
            <div class="p-12 text-center">
                <i data-lucide="bell-off" class="w-10 h-10 mx-auto text-slate-300 dark:text-slate-600 mb-2"></i>
                <p class="text-sm font-semibold">You're all caught up!</p>
                <p class="text-xs mt-1" style="color: var(--text-muted);">Meeting reminders, deal reviews, and achievement notifications appear here.</p>
            </div>
        @endforelse
    </div>

    @if($notifications->hasPages())
        <div>{{ $notifications->links() }}</div>
    @endif
</div>
@endsection
