@extends('layouts.app')

@php
    $viewer = auth()->user();
    $viewerTz = $viewer->timezone ?: 'UTC';
    $pageTitle = $viewer->isAdmin()
        ? 'Qualification & Urgent Approvals'
        : ($viewer->isCloser() ? 'Meeting Qualification Reviews' : 'My Booking Qualification Status');
    $pageSubtitle = $viewer->isAdmin()
        ? 'Approve or reject urgent Closer disqualification requests and monitor team booking quality'
        : ($viewer->isCloser()
            ? 'Review client details, Booker notes & recordings to qualify bookings or request urgent Admin disqualification'
            : 'Track every booking you created — see which are Qualified (counted in targets), Pending Review, Pending Admin Approval, or Disqualified');
@endphp

@section('title', $pageTitle)
@section('header_title', $pageTitle)
@section('header_subtitle', $pageSubtitle)

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Urgent Admin Banner if any disqualification requests are pending -->
    @if($viewer->isAdmin() && ($counts['pending_admin'] ?? 0) > 0)
        <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/35 border-2 border-rose-400 dark:border-rose-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-rose-600 text-white flex items-center justify-center flex-shrink-0 shadow-md animate-pulse">
                    <i data-lucide="shield-alert" class="w-5 h-5"></i>
                </div>
                <div>
                    <div class="font-display font-bold text-sm text-rose-800 dark:text-rose-200">
                        URGENT: {{ $counts['pending_admin'] }} Disqualification {{ \Illuminate\Support\Str::plural('Request', $counts['pending_admin']) }} Awaiting Your Approval
                    </div>
                    <p class="text-xs text-rose-700/90 dark:text-rose-300/90 mt-0.5">
                        Closers have flagged {{ $counts['pending_admin'] === 1 ? 'a meeting' : 'meetings' }} as unqualified. Leads remain active until you Approve or Reject each request.
                    </p>
                </div>
            </div>
            @if($activeFilter !== \App\Models\Meeting::QUALIFICATION_DISQUALIFICATION_PENDING)
                <a href="{{ route('meetings.qualifications.index', ['qualification_status' => \App\Models\Meeting::QUALIFICATION_DISQUALIFICATION_PENDING]) }}" class="btn-danger text-xs py-2 flex-shrink-0">
                    Review Urgent Queue
                </a>
            @endif
        </div>
    @endif

    <!-- 5-Card Status Filter Strip -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3.5">
        @php
            $statusCards = [
                [
                    'key' => 'all',
                    'label' => 'All Bookings',
                    'count' => $counts['total'] ?? 0,
                    'sub' => 'Complete history',
                    'icon' => 'layers',
                    'accent' => 'text-[#365CF5]',
                    'ring' => 'border-[#365CF5] ring-2 ring-[#365CF5]/25',
                ],
                [
                    'key' => \App\Models\Meeting::QUALIFICATION_PENDING_REVIEW,
                    'label' => 'Pending Closer Review',
                    'count' => $counts['pending_review'] ?? 0,
                    'sub' => 'Awaiting Closer check',
                    'icon' => 'hourglass',
                    'accent' => 'text-amber-600 dark:text-amber-400',
                    'ring' => 'border-amber-500 ring-2 ring-amber-500/25',
                ],
                [
                    'key' => \App\Models\Meeting::QUALIFICATION_QUALIFIED,
                    'label' => 'Qualified (Counted)',
                    'count' => $counts['qualified'] ?? 0,
                    'sub' => 'Counts in Booker targets',
                    'icon' => 'shield-check',
                    'accent' => 'text-emerald-600 dark:text-emerald-400',
                    'ring' => 'border-emerald-500 ring-2 ring-emerald-500/25',
                ],
                [
                    'key' => \App\Models\Meeting::QUALIFICATION_DISQUALIFICATION_PENDING,
                    'label' => 'Pending Admin (URGENT)',
                    'count' => $counts['pending_admin'] ?? 0,
                    'sub' => 'Awaiting Admin decision',
                    'icon' => 'shield-alert',
                    'accent' => 'text-rose-600 dark:text-rose-400',
                    'ring' => 'border-rose-500 ring-2 ring-rose-500/30',
                ],
                [
                    'key' => \App\Models\Meeting::QUALIFICATION_DISQUALIFIED,
                    'label' => 'Disqualified',
                    'count' => $counts['disqualified'] ?? 0,
                    'sub' => 'Not counted in targets',
                    'icon' => 'x-octagon',
                    'accent' => 'text-slate-600 dark:text-slate-300',
                    'ring' => 'border-slate-500 ring-2 ring-slate-500/25',
                ],
            ];
        @endphp

        @foreach($statusCards as $card)
            <a href="{{ route('meetings.qualifications.index', ['qualification_status' => $card['key']]) }}"
               class="crm-card p-4 transition hover:-translate-y-0.5 {{ $activeFilter === $card['key'] ? $card['ring'] : '' }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold uppercase tracking-wider truncate" style="color: var(--text-muted);">{{ $card['label'] }}</span>
                    <i data-lucide="{{ $card['icon'] }}" class="w-4 h-4 {{ $card['accent'] }} flex-shrink-0"></i>
                </div>
                <div class="font-display font-extrabold text-2xl mt-1.5 {{ $card['accent'] }}">{{ $card['count'] }}</div>
                <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">{{ $card['sub'] }}</div>
            </a>
        @endforeach
    </div>

    <!-- Toolbar -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="text-xs font-medium" style="color: var(--text-secondary);">
            Showing:
            <strong style="color: var(--text-primary);">
                {{ match($activeFilter) {
                    \App\Models\Meeting::QUALIFICATION_PENDING_REVIEW => 'Pending Closer Review',
                    \App\Models\Meeting::QUALIFICATION_QUALIFIED => 'Qualified Bookings (Counted)',
                    \App\Models\Meeting::QUALIFICATION_DISQUALIFICATION_PENDING => 'URGENT: Disqualification Pending Admin Approval',
                    \App\Models\Meeting::QUALIFICATION_DISQUALIFIED => 'Disqualified (Not Counted)',
                    default => 'All Booked Meetings',
                } }}
            </strong>
            ({{ $meetings->total() }} {{ \Illuminate\Support\Str::plural('booking', $meetings->total()) }})
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('meetings.index') }}" class="btn-secondary text-xs py-1.5">
                <i data-lucide="video" class="w-3.5 h-3.5"></i> All Meetings
            </a>
            @if(!$viewer->isCloser())
                <a href="{{ route('meetings.create') }}" class="btn-primary text-xs py-1.5">
                    <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i> Book Meeting
                </a>
            @endif
        </div>
    </div>

    <!-- Qualification Queue Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Meeting &amp; Client</th>
                        <th>Scheduled Time</th>
                        <th>Booker &amp; Closer</th>
                        <th>Qualification &amp; Target Impact</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($meetings as $m)
                        <tr class="{{ $m->isDisqualificationPendingAdmin() ? 'bg-rose-50/50 dark:bg-rose-950/20' : '' }}">
                            <td>
                                <a href="{{ route('meetings.show', $m->id) }}" class="font-display font-bold text-sm hover:text-[#365CF5] block">
                                    {{ $m->lead?->business_name ?? 'Lead #' . $m->lead_id }}
                                </a>
                                <div class="text-xs" style="color: var(--text-muted);">
                                    {{ $m->lead?->client_name ? $m->lead->client_name . ' · ' : '' }}<span class="font-mono">{{ $m->lead?->phone }}</span>
                                </div>
                                <span class="crm-badge {{ $m->status === 'confirmed' ? 'badge-blue' : ($m->status === 'completed' ? 'badge-emerald' : 'badge-rose') }} !text-[10px] mt-1">
                                    Meeting: {{ ucfirst($m->status) }}
                                </span>
                            </td>
                            <td>
                                <div class="font-semibold text-xs text-[#365CF5] dark:text-blue-400">
                                    {{ \App\Support\TimezoneHelper::formatRange($m->scheduled_start_utc, $m->scheduled_end_utc, $viewerTz) }}
                                </div>
                                <div class="text-[11px]" style="color: var(--text-muted);">
                                    {{ \App\Support\TimezoneHelper::friendlyName($viewerTz) }} · {{ $m->duration_minutes }}m
                                </div>
                            </td>
                            <td class="text-xs space-y-1">
                                <div class="flex items-center gap-1 flex-wrap">
                                    <span class="text-[10px] uppercase font-bold" style="color: var(--text-muted);">Booker:</span>
                                    <x-user-name :user="$m->bookedBy" role="booker" size="xs" fallback="System" class="font-semibold" />
                                </div>
                                <div class="flex items-center gap-1 flex-wrap">
                                    <span class="text-[10px] uppercase font-bold" style="color: var(--text-muted);">Host:</span>
                                    <x-user-name :name="$m->assignee_display_name" :role="$m->assignee_role" size="xs" class="font-semibold" />
                                </div>
                            </td>
                            <td class="max-w-sm">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="crm-badge {{ $m->qualification_badge_class }}">
                                        @if($m->isDisqualificationPendingAdmin())
                                            <i data-lucide="alert-triangle" class="w-3 h-3"></i> URGENT:
                                        @endif
                                        {{ $m->qualification_label }}
                                    </span>
                                    @if($m->isQualified() && $m->status !== 'cancelled')
                                        <span class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">· Counts in Booker Targets</span>
                                    @elseif($m->isDisqualified())
                                        <span class="text-[10px] font-bold text-rose-600 dark:text-rose-400">· Not Counted</span>
                                    @else
                                        <span class="text-[10px] font-medium" style="color: var(--text-muted);">· Pending Target Credit</span>
                                    @endif
                                </div>

                                @if($m->disqualification_reason)
                                    <div class="mt-1.5 p-2 rounded-lg bg-rose-50/80 dark:bg-rose-950/35 border border-rose-200 dark:border-rose-800/60 text-[11px] text-rose-800 dark:text-rose-200">
                                        <strong>Closer Reason:</strong> {{ \Illuminate\Support\Str::limit($m->disqualification_reason, 160) }}
                                    </div>
                                @endif

                                @if($m->qualification_admin_notes)
                                    <div class="mt-1 text-[11px]" style="color: var(--text-secondary);">
                                        <strong>Admin Notes:</strong> {{ \Illuminate\Support\Str::limit($m->qualification_admin_notes, 140) }}
                                    </div>
                                @endif
                            </td>
                            <td class="text-right">
                                <div class="inline-flex flex-col items-end gap-1.5">
                                    <div class="inline-flex items-center gap-1.5 flex-wrap justify-end">
                                        @if($viewer->isAdmin() && $m->isDisqualificationPendingAdmin())
                                            <form method="POST" action="{{ route('meetings.disqualification_review', $m->id) }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="decision" value="approve">
                                                <button type="submit" class="btn-danger !py-1 !px-2.5 text-[11px]" title="Approve Disqualification (Cancel & Disqualify Lead)">
                                                    <i data-lucide="x-octagon" class="w-3 h-3"></i> Approve Disq.
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('meetings.disqualification_review', $m->id) }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="decision" value="reject">
                                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer transition" title="Reject Disqualification & Keep Qualified">
                                                    <i data-lucide="check" class="w-3 h-3"></i> Keep Qualified
                                                </button>
                                            </form>
                                        @elseif(($viewer->isCloser() && (int) $m->closer_id === (int) $viewer->id) && $m->status === 'confirmed' && $m->isPendingQualificationReview())
                                            <form method="POST" action="{{ route('meetings.qualify', $m->id) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer transition">
                                                    <i data-lucide="check-circle-2" class="w-3 h-3"></i> Qualify
                                                </button>
                                            </form>
                                        @endif

                                        <a href="{{ route('meetings.show', $m->id) }}" class="btn-secondary !py-1 !px-2.5 text-[11px]">
                                            {{ $viewer->isAdmin() && $m->isDisqualificationPendingAdmin() ? 'Full Review' : ($viewer->isCloser() && $m->isPendingQualificationReview() ? 'Review & Decide' : 'Details') }}
                                        </a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center py-12">
                                <i data-lucide="shield-check" class="w-10 h-10 mx-auto text-slate-300 dark:text-slate-600 mb-2"></i>
                                <p class="text-sm font-semibold">No bookings in this qualification view</p>
                                <p class="text-xs mt-1" style="color: var(--text-muted);">Switch filter cards above to inspect other qualification statuses.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($meetings->hasPages())
            <div class="p-4 border-t crm-border">{{ $meetings->links() }}</div>
        @endif
    </div>
</div>
@endsection
