@extends('layouts.app')

@section('title', 'Meetings & Consultations')
@section('header_title', 'Meetings & Consultations')
@section('header_subtitle', 'Joint Closer + Sales Head consultations with Zoom automation & attendance logs')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Qualification Summary Pills Strip -->
    @if(!empty($qualificationSummary))
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <a href="{{ route('meetings.index', ['qualification_status' => \App\Models\Meeting::QUALIFICATION_QUALIFIED]) }}"
               class="crm-card p-3.5 hover:border-emerald-400 transition flex items-center justify-between gap-2 {{ request('qualification_status') === \App\Models\Meeting::QUALIFICATION_QUALIFIED ? 'border-emerald-500 ring-1 ring-emerald-500/30' : '' }}">
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Qualified (Counted)</span>
                    <span class="font-display font-extrabold text-xl text-emerald-600 dark:text-emerald-400">{{ $qualificationSummary['qualified'] ?? 0 }}</span>
                </div>
                <i data-lucide="shield-check" class="w-5 h-5 text-emerald-500"></i>
            </a>
            <a href="{{ route('meetings.index', ['qualification_status' => \App\Models\Meeting::QUALIFICATION_PENDING_REVIEW]) }}"
               class="crm-card p-3.5 hover:border-amber-400 transition flex items-center justify-between gap-2 {{ request('qualification_status') === \App\Models\Meeting::QUALIFICATION_PENDING_REVIEW ? 'border-amber-500 ring-1 ring-amber-500/30' : '' }}">
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Pending Closer Review</span>
                    <span class="font-display font-extrabold text-xl text-amber-600 dark:text-amber-400">{{ $qualificationSummary['pending_review'] ?? 0 }}</span>
                </div>
                <i data-lucide="hourglass" class="w-5 h-5 text-amber-500"></i>
            </a>
            <a href="{{ route('meetings.index', ['qualification_status' => \App\Models\Meeting::QUALIFICATION_DISQUALIFICATION_PENDING]) }}"
               class="crm-card p-3.5 hover:border-rose-400 transition flex items-center justify-between gap-2 {{ request('qualification_status') === \App\Models\Meeting::QUALIFICATION_DISQUALIFICATION_PENDING ? 'border-rose-500 ring-1 ring-rose-500/30' : '' }}">
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Pending Admin (URGENT)</span>
                    <span class="font-display font-extrabold text-xl text-rose-600 dark:text-rose-400">{{ $qualificationSummary['pending_admin'] ?? 0 }}</span>
                </div>
                <i data-lucide="shield-alert" class="w-5 h-5 text-rose-500"></i>
            </a>
            <a href="{{ route('meetings.index', ['qualification_status' => \App\Models\Meeting::QUALIFICATION_DISQUALIFIED]) }}"
               class="crm-card p-3.5 hover:border-slate-400 transition flex items-center justify-between gap-2 {{ request('qualification_status') === \App\Models\Meeting::QUALIFICATION_DISQUALIFIED ? 'border-slate-500 ring-1 ring-slate-500/30' : '' }}">
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Disqualified</span>
                    <span class="font-display font-extrabold text-xl" style="color: var(--text-secondary);">{{ $qualificationSummary['disqualified'] ?? 0 }}</span>
                </div>
                <i data-lucide="x-octagon" class="w-5 h-5 text-slate-400"></i>
            </a>
        </div>
    @endif

    <!-- Filter & Action Bar -->
    <div class="crm-filter-panel p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <form method="GET" action="{{ route('meetings.index') }}" class="flex flex-wrap items-center gap-2.5 flex-1">
            <select name="status" class="crm-select !w-auto text-xs py-2">
                <option value="">All Statuses</option>
                <option value="confirmed" {{ request('status') === 'confirmed' ? 'selected' : '' }}>Confirmed</option>
                <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Completed</option>
                <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
            </select>
            <select name="qualification_status" class="crm-select !w-auto text-xs py-2">
                <option value="">All Qualification Statuses</option>
                <option value="{{ \App\Models\Meeting::QUALIFICATION_PENDING_REVIEW }}" {{ request('qualification_status') === \App\Models\Meeting::QUALIFICATION_PENDING_REVIEW ? 'selected' : '' }}>Pending Closer Review</option>
                <option value="{{ \App\Models\Meeting::QUALIFICATION_QUALIFIED }}" {{ request('qualification_status') === \App\Models\Meeting::QUALIFICATION_QUALIFIED ? 'selected' : '' }}>Qualified</option>
                <option value="{{ \App\Models\Meeting::QUALIFICATION_DISQUALIFICATION_PENDING }}" {{ request('qualification_status') === \App\Models\Meeting::QUALIFICATION_DISQUALIFICATION_PENDING ? 'selected' : '' }}>Disqualification Pending Admin</option>
                <option value="{{ \App\Models\Meeting::QUALIFICATION_DISQUALIFIED }}" {{ request('qualification_status') === \App\Models\Meeting::QUALIFICATION_DISQUALIFIED ? 'selected' : '' }}>Disqualified</option>
            </select>
            <input type="date" name="date" value="{{ request('date') }}" class="crm-input !w-auto text-xs py-1.5">
            <button type="submit" class="btn-primary text-xs py-2">Filter</button>
            @if(request()->anyFilled(['status', 'qualification_status', 'date', 'closer_id']))
                <a href="{{ route('meetings.index') }}" class="btn-secondary text-xs py-2">Reset</a>
            @endif
        </form>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('meetings.qualifications.index') }}" class="btn-secondary text-xs py-2">
                <i data-lucide="shield-check" class="w-4 h-4 text-emerald-500"></i>
                {{ auth()->user()->isBooker() ? 'Booking Status' : 'Qualification Queue' }}
            </a>
            <a href="{{ route('calendar.index') }}" class="btn-secondary text-xs py-2">
                <i data-lucide="calendar-days" class="w-4 h-4 text-[#365CF5]"></i> Calendar View
            </a>
            @if(!auth()->user()->isCloser())
                <a href="{{ route('meetings.create') }}" class="btn-primary text-xs py-2">
                    <i data-lucide="calendar-plus" class="w-4 h-4"></i> Book First Meeting
                </a>
            @endif
        </div>
    </div>

    <!-- Meetings Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Meeting & Client</th>
                        <th>Type</th>
                        <th>Scheduled Time</th>
                        <th>Booked By</th>
                        <th>Attendees (Closer & Head)</th>
                        <th>Status & Outcome</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody data-mobile-load-more="4">
                    @forelse($meetings as $m)
                        @php
                            $viewerTz = auth()->user()->timezone ?: 'UTC';
                            $clientTz = $m->client_timezone ?: 'UTC';
                            $closerTz = $m->closer_timezone ?: ($m->closer?->timezone ?: 'UTC');
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('meetings.show', $m->id) }}" class="font-display font-bold text-sm hover:text-[#365CF5] block">{{ $m->lead?->business_name }}</a>
                                <span class="text-xs" style="color: var(--text-muted);">{{ $m->title }}</span>
                            </td>
                            <td>
                                <span class="crm-badge {{ $m->is_first_meeting ? 'badge-blue' : 'badge-purple' }}">
                                    {{ $m->is_first_meeting ? 'First Meeting' : 'Follow-up' }}
                                </span>
                            </td>
                            <td>
                                <div class="font-semibold text-xs text-[#365CF5] dark:text-blue-400">
                                    Your Time: {{ \App\Support\TimezoneHelper::formatRange($m->scheduled_start_utc, $m->scheduled_end_utc, $viewerTz) }}
                                </div>
                                <div class="text-[11px]" style="color: var(--text-muted);">
                                    {{ \App\Support\TimezoneHelper::friendlyName($viewerTz) }} · {{ $m->duration_minutes }}m
                                </div>
                                <div class="text-[11px] mt-1 space-y-0.5" style="color: var(--text-secondary);">
                                    <div>Client ({{ $clientTz }}): <strong>{{ $m->getLocalStart($clientTz)->format('M d, g:i A T') }}</strong></div>
                                    @if($closerTz !== $clientTz)
                                        <div>Closer ({{ $closerTz }}): <strong>{{ $m->getLocalStart($closerTz)->format('M d, g:i A T') }}</strong></div>
                                    @endif
                                </div>
                            </td>
                            <td class="text-xs font-medium"><x-user-name :user="$m->bookedBy" role="booker" size="xs" fallback="System" /></td>
                            <td class="text-xs">
                                @if($m->assigned_to_sales_head || !$m->closer)
                                    <div class="font-semibold"><x-user-name :user="$m->salesHead" role="admin" size="xs" fallback="Sales Head" /></div>
                                    <div class="text-[11px]" style="color: var(--text-muted);">Fallback sole internal attendee</div>
                                @else
                                    <div class="font-semibold"><x-user-name :user="$m->closer" role="closer" size="xs" /></div>
                                    <div class="text-[11px]" style="color: var(--text-muted);">+ {{ $m->salesHead?->clean_name ?? 'Sales Head' }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="flex flex-col items-start gap-1">
                                    <span class="crm-badge {{ $m->status === 'confirmed' ? 'badge-blue' : ($m->status === 'completed' ? 'badge-emerald' : 'badge-rose') }}">{{ ucfirst($m->status) }}</span>
                                    <span class="crm-badge {{ $m->qualification_badge_class }} !text-[10px]">
                                        @if($m->isDisqualificationPendingAdmin())
                                            URGENT:
                                        @endif
                                        {{ $m->qualification_label }}
                                    </span>
                                </div>
                                @if($m->outcome)
                                    <span class="block text-[11px] font-semibold mt-1 text-purple-600 dark:text-purple-400">{{ ucwords(str_replace('_', ' ', $m->outcome->outcome)) }}</span>
                                @endif
                            </td>
                            <td class="text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    @if(auth()->user()->canJoinMeeting($m) && $m->zoom_join_url)
                                        <a href="{{ route('meetings.join', $m->id) }}" target="_blank" rel="noopener" class="p-1.5 rounded-lg bg-[#365CF5]/10 text-[#365CF5] hover:bg-[#365CF5] hover:text-white transition" title="Join Zoom">
                                            <i data-lucide="video" class="w-3.5 h-3.5"></i>
                                        </a>
                                    @endif
                                    <a href="{{ route('meetings.show', $m->id) }}" class="btn-secondary text-xs py-1 px-2.5">Details</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-12">
                                <i data-lucide="calendar-x" class="w-10 h-10 mx-auto text-slate-300 dark:text-slate-600 mb-2"></i>
                                <p class="text-sm font-semibold">No meetings found</p>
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
