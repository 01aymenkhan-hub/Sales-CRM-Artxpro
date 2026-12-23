@extends('layouts.app')

@section('title', 'Meeting Calendar')
@section('header_title', 'Interactive Meeting Calendar')
@section('header_subtitle', auth()->user()->isBooker() ? 'Your in-app CRM calendar: booked meetings, scheduled dates & times, latest statuses, and booking notifications' : 'Multi-timezone schedule view with Zoom quick links & Google Calendar sync status')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Calendar Header Controls -->
    <div class="crm-filter-panel p-3.5 sm:p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3.5 sm:gap-4">
        <div class="flex flex-wrap items-center justify-between sm:justify-start gap-2 sm:gap-3">
            @php
                $prevMonth = $currentMonth->copy()->subMonth()->format('Y-m');
                $nextMonth = $currentMonth->copy()->addMonth()->format('Y-m');
            @endphp
            <div class="flex items-center gap-2">
                <a href="{{ route('calendar.index', ['month' => $prevMonth, 'closer_id' => request('closer_id'), 'status' => request('status')]) }}"
                   class="p-2 rounded-xl border crm-border hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                    <i data-lucide="chevron-left" class="w-4 h-4"></i>
                </a>
                <h2 class="font-display font-extrabold text-base sm:text-lg min-w-[130px] sm:min-w-[165px] text-center">{{ $currentMonth->format('F Y') }}</h2>
                <a href="{{ route('calendar.index', ['month' => $nextMonth, 'closer_id' => request('closer_id'), 'status' => request('status')]) }}"
                   class="p-2 rounded-xl border crm-border hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                    <i data-lucide="chevron-right" class="w-4 h-4"></i>
                </a>
            </div>
            <a href="{{ route('calendar.index') }}" class="btn-secondary text-xs py-1.5 px-3">Today</a>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <form method="GET" action="{{ route('calendar.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="month" value="{{ $currentMonth->format('Y-m') }}">
                @if(auth()->user()->isAdmin() && $closers->isNotEmpty())
                    <select name="closer_id" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5">
                        <option value="">All Closers</option>
                        @foreach($closers as $c)
                            <option value="{{ $c->id }}" {{ request('closer_id') == $c->id ? 'selected' : '' }}>{{ $c->clean_name }}</option>
                        @endforeach
                    </select>
                @endif
                <select name="status" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-1.5">
                    <option value="">All Statuses</option>
                    <option value="confirmed" {{ request('status') === 'confirmed' ? 'selected' : '' }}>Confirmed</option>
                    <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Completed</option>
                    <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>
            </form>

            @if(auth()->user()->isBooker())
                <span class="crm-badge badge-blue py-1.5 px-3">
                    <i data-lucide="calendar-days" class="w-3.5 h-3.5"></i> In-App CRM Calendar
                </span>
            @else
                <a href="{{ route('integrations.index') }}" class="crm-badge {{ $googleConnected ? 'badge-emerald' : 'badge-amber' }} py-1.5 px-3">
                    <i data-lucide="calendar-check" class="w-3.5 h-3.5"></i>
                    {{ $googleConnected ? 'Google Cal Synced' : 'Connect Google Cal' }}
                </a>
            @endif

            @if(!auth()->user()->isCloser())
                <a href="{{ route('meetings.create') }}" class="btn-primary text-xs py-2">
                    <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i> Book First Meeting
                </a>
            @endif
        </div>
    </div>

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs px-1" style="color: var(--text-muted);">
        <span>Displaying schedule in your local timezone: <strong style="color: var(--text-primary);">{{ \App\Support\TimezoneHelper::friendlyName($userTz) }}</strong></span>
        <div class="flex flex-wrap items-center gap-3">
            <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-[#365CF5]"></span> Confirmed</span>
            <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-[#13B8A6]"></span> Completed</span>
            <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span> Cancelled</span>
        </div>
    </div>

    <!-- Responsive Month Calendar Grid -->
    <div class="crm-card overflow-hidden">
        <div class="px-3 py-2 border-b crm-border text-[11px] flex items-center gap-1.5 sm:hidden" style="color: var(--text-muted);">
            <i data-lucide="move-horizontal" class="w-3.5 h-3.5 text-[#365CF5]"></i>
            <span>Swipe horizontally to view full week</span>
        </div>
        <div class="overflow-x-auto">
            <div class="min-w-[780px]">
                <div class="grid grid-cols-7 border-b crm-border crm-subtle">
                    @foreach(['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dayName)
                        <div class="py-2.5 px-3 text-[11px] font-bold uppercase tracking-wider text-center" style="color: var(--text-muted);">{{ $dayName }}</div>
                    @endforeach
                </div>

                <div class="grid grid-cols-7">
                    @foreach($days as $cell)
                        <div class="min-h-[120px] p-2 border-b border-r crm-border {{ !$cell['is_current_month'] ? 'opacity-45 crm-subtle' : '' }} {{ $cell['is_today'] ? 'bg-[#365CF5]/[0.05] dark:bg-[#365CF5]/10' : '' }}">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="text-xs font-bold inline-flex items-center justify-center {{ $cell['is_today'] ? 'w-6 h-6 rounded-full bg-[#365CF5] text-white' : '' }}" style="{{ !$cell['is_today'] ? 'color: var(--text-secondary);' : '' }}">
                                    {{ $cell['date']->day }}
                                </span>
                                @if($cell['meetings']->count() > 0)
                                    <span class="text-[10px] font-bold text-[#365CF5]">{{ $cell['meetings']->count() }}</span>
                                @endif
                            </div>

                            <div class="space-y-1">
                                @foreach($cell['meetings']->take(3) as $m)
                                    @php
                                        $localTime = $m->scheduled_start_utc->copy()->setTimezone($userTz)->format('g:i A');
                                        $pillColor = match($m->status) {
                                            'completed' => 'bg-teal-500/15 text-teal-700 dark:text-teal-300 border-teal-500/30',
                                            'cancelled' => 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/30 line-through',
                                            default => 'bg-[#365CF5]/15 text-[#365CF5] dark:text-blue-300 border-[#365CF5]/30',
                                        };
                                    @endphp
                                    <a href="{{ route('meetings.show', $m->id) }}"
                                       class="block px-2 py-1 rounded-lg border text-[11px] leading-tight truncate hover:brightness-95 transition {{ $pillColor }}"
                                       title="{{ $m->lead?->business_name }} ({{ $localTime }}) — {{ $m->assignee_display_name }} ({{ ucfirst($m->status) }})">
                                        <span class="font-bold">{{ $localTime }}</span> {{ $m->lead?->business_name }}
                                    </a>
                                @endforeach
                                @if($cell['meetings']->count() > 3)
                                    <a href="{{ route('meetings.index') }}" class="block text-[10px] font-semibold text-center text-[#365CF5] hover:underline">
                                        +{{ $cell['meetings']->count() - 3 }} more
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <!-- Upcoming Meetings Multi-Timezone Detail Strip -->
    <div class="crm-card p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <h3 class="font-display font-bold text-base">Upcoming Meetings — Multi-Timezone Breakdown</h3>
            <a href="{{ route('meetings.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Full List View &rarr;</a>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($upcomingList as $m)
                @php
                    $clientTz = $m->client_timezone ?: 'UTC';
                    $closerTz = $m->closer_timezone ?: ($m->closer?->timezone ?: 'UTC');
                    $headTz = $m->salesHead?->timezone ?: 'UTC';
                @endphp
                <div class="p-3.5 sm:p-4 rounded-xl crm-subtle border crm-border flex flex-col justify-between gap-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <a href="{{ route('meetings.show', $m->id) }}" class="font-display font-bold text-sm hover:text-[#365CF5]">{{ $m->lead?->business_name }}</a>
                            <div class="text-xs mt-0.5 flex flex-wrap items-center gap-1" style="color: var(--text-muted);">
                                Assigned: <strong><x-user-name :name="$m->assignee_display_name" :role="$m->assignee_role" size="xs" /></strong> · Booked By: <x-user-name :user="$m->bookedBy" role="booker" size="xs" /> · Status: <strong>{{ ucfirst($m->status) }}</strong>
                            </div>
                        </div>
                        <span class="crm-badge {{ $m->is_first_meeting ? 'badge-blue' : 'badge-purple' }} flex-shrink-0">{{ $m->is_first_meeting ? 'First Call' : 'Follow-up' }}</span>
                    </div>

                    <div class="px-3 py-2 rounded-lg bg-[#365CF5]/10 border border-[#365CF5]/25 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-2">
                        <span class="font-semibold text-[#365CF5] dark:text-blue-300">
                            Your Time ({{ \App\Support\TimezoneHelper::friendlyName($userTz) }}):
                        </span>
                        <span class="font-bold">
                            {{ \App\Support\TimezoneHelper::formatRange($m->scheduled_start_utc, $m->scheduled_end_utc, $userTz) }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 sm:gap-2 text-[11px] p-2.5 rounded-lg bg-white/70 dark:bg-slate-900/50 border crm-border">
                        <div>
                            <span class="block text-[10px] uppercase font-bold" style="color: var(--text-muted);">Client TZ</span>
                            <span class="font-semibold">{{ $m->scheduled_start_utc->copy()->setTimezone($clientTz)->format('M d, g:i A T') }}</span>
                            <span class="block text-[10px] truncate" style="color: var(--text-muted);">{{ $clientTz }}</span>
                        </div>
                        <div class="border-y sm:border-y-0 sm:border-x crm-border py-2 sm:py-0 sm:px-2">
                            <span class="block text-[10px] uppercase font-bold" style="color: var(--text-muted);">Closer TZ</span>
                            <span class="font-semibold">{{ $m->scheduled_start_utc->copy()->setTimezone($closerTz)->format('M d, g:i A T') }}</span>
                            <span class="block text-[10px] truncate" style="color: var(--text-muted);">{{ $closerTz }}</span>
                        </div>
                        <div class="sm:pl-1">
                            <span class="block text-[10px] uppercase font-bold" style="color: var(--text-muted);">Sales Head</span>
                            <span class="font-semibold">{{ $m->scheduled_start_utc->copy()->setTimezone($headTz)->format('M d, g:i A T') }}</span>
                            <span class="block text-[10px] truncate" style="color: var(--text-muted);">{{ $headTz }}</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-1">
                        @if(auth()->user()->canJoinMeeting($m))
                            @if($m->zoom_join_url)
                                <a href="{{ route('meetings.join', $m->id) }}" target="_blank" rel="noopener" class="text-xs font-semibold text-[#365CF5] inline-flex items-center gap-1 hover:underline">
                                    <i data-lucide="video" class="w-3.5 h-3.5"></i> Join Zoom
                                </a>
                            @else
                                <span class="text-[11px]" style="color: var(--text-muted);">Zoom link pending credentials</span>
                            @endif
                        @else
                            <span class="text-[11px]" style="color: var(--text-muted);">Schedule view · Closer &amp; Sales Head join</span>
                        @endif
                        <a href="{{ route('meetings.show', $m->id) }}" class="text-xs font-semibold hover:text-[#365CF5]">Manage &rarr;</a>
                    </div>
                </div>
            @empty
                <p class="text-xs col-span-full text-center py-6" style="color: var(--text-muted);">No upcoming confirmed meetings in this month.</p>
            @endforelse
        </div>
    </div>

    @if(auth()->user()->isBooker() && isset($bookerNotifications))
        <!-- Booker Related Booking & Schedule Notifications -->
        <div class="crm-card p-5">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h3 class="font-display font-bold text-base">Recent Booking &amp; Schedule Notifications</h3>
                    <p class="text-xs mt-0.5" style="color: var(--text-muted);">Live updates on meetings you booked, reschedules, and cancellations ({{ \App\Support\TimezoneHelper::friendlyName($userTz) }})</p>
                </div>
                <a href="{{ route('notifications.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">All Notifications &rarr;</a>
            </div>
            <div class="space-y-2.5">
                @forelse($bookerNotifications as $notif)
                    <div class="p-3.5 rounded-xl crm-subtle border crm-border flex items-start justify-between gap-3 text-xs">
                        <div class="min-w-0">
                            <div class="font-semibold" style="color: var(--text-primary);">{{ $notif->title }}</div>
                            <p class="mt-0.5" style="color: var(--text-secondary);">{{ $notif->message }}</p>
                            <span class="text-[10px] mt-1 inline-block" style="color: var(--text-muted);">
                                {{ $notif->created_at->copy()->setTimezone($userTz)->format('M d, Y · g:i A T') }}
                            </span>
                        </div>
                        @if($notif->action_url)
                            <a href="{{ $notif->action_url }}" class="btn-secondary text-[11px] py-1 px-2.5 flex-shrink-0">View</a>
                        @endif
                    </div>
                @empty
                    <p class="text-xs text-center py-4" style="color: var(--text-muted);">No booking or schedule notifications yet.</p>
                @endforelse
            </div>
        </div>
    @endif
</div>
@endsection
