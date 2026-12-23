@extends('layouts.app')

@section('title', 'Rescheduling Requests')
@section('header_title', 'Meeting Rescheduling Queue')
@section('header_subtitle', 'Controlled rescheduling requests reviewed by Admin — original meetings stay confirmed until approved')

@section('content')
<div class="space-y-6 animate-fade-up">
    <div class="crm-card overflow-hidden">
        <div class="p-4 border-b crm-border flex items-center justify-between">
            <h2 class="font-display font-bold text-sm">All Rescheduling Requests</h2>
            <a href="{{ route('meetings.index') }}" class="btn-secondary text-xs py-1.5 px-3">View Meetings</a>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Client & Meeting</th>
                        <th>Requested By</th>
                        <th>Original Slot (UTC)</th>
                        <th>Requested Slot (UTC)</th>
                        <th>Status</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody data-mobile-load-more="4">
                    @php $viewerTz = auth()->user()->timezone ?: 'UTC'; @endphp
                    @forelse($requests as $req)
                        @php
                            $badge = match($req->status) {
                                'admin_approved', 'booker_accepted' => 'badge-emerald',
                                'pending_admin' => 'badge-amber',
                                'admin_suggested_alternative' => 'badge-blue',
                                default => 'badge-rose',
                            };
                            $reqClientTz = $req->client_timezone ?: ($req->meeting?->client_timezone ?: 'UTC');
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('rescheduling.show', $req->id) }}" class="font-display font-bold text-sm hover:text-[#365CF5] block">{{ $req->meeting?->lead?->business_name }}</a>
                                <span class="text-xs" style="color: var(--text-muted);"><x-user-name prefix="Closer: " :user="$req->meeting?->closer" role="closer" size="xs" /></span>
                            </td>
                            <td class="text-xs font-medium"><x-user-name :user="$req->requestedBy" role="booker" size="xs" /></td>
                            <td class="text-xs">
                                @if($req->meeting?->scheduled_start_utc)
                                    <div class="font-semibold text-[#365CF5] dark:text-blue-400">
                                        Your Time: {{ $req->meeting->scheduled_start_utc->copy()->setTimezone($viewerTz)->format('M d, Y · g:i A T') }}
                                    </div>
                                    <div class="text-[10px]" style="color: var(--text-muted);">
                                        Client ({{ $reqClientTz }}): {{ $req->meeting->scheduled_start_utc->copy()->setTimezone($reqClientTz)->format('M d, g:i A T') }}
                                    </div>
                                @endif
                            </td>
                            <td class="text-xs">
                                @if($req->requested_start_utc)
                                    <div class="font-semibold text-amber-600 dark:text-amber-400">
                                        Your Time: {{ $req->requested_start_utc->copy()->setTimezone($viewerTz)->format('M d, Y · g:i A T') }}
                                    </div>
                                    <div class="text-[10px]" style="color: var(--text-muted);">
                                        Client ({{ $reqClientTz }}): {{ $req->requested_start_utc->copy()->setTimezone($reqClientTz)->format('M d, g:i A T') }}
                                    </div>
                                @endif
                            </td>
                            <td><span class="crm-badge {{ $badge }}">{{ ucwords(str_replace('_', ' ', $req->status)) }}</span></td>
                            <td class="text-right">
                                <a href="{{ route('rescheduling.show', $req->id) }}" class="btn-secondary text-xs py-1 px-2.5">Review</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-12 text-sm" style="color: var(--text-muted);">No rescheduling requests submitted.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($requests->hasPages())
            <div class="p-4 border-t crm-border">{{ $requests->links() }}</div>
        @endif
    </div>
</div>
@endsection
