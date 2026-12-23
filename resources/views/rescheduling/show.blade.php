@extends('layouts.app')

@section('title', 'Review Rescheduling Request')
@section('header_title', 'Rescheduling Request Review')
@section('header_subtitle', $reschedulingRequest->meeting->lead->business_name)

@section('content')
<div class="max-w-3xl mx-auto space-y-6 animate-fade-up">
    <div class="crm-card p-6 space-y-5">
        <div class="flex items-center justify-between pb-4 border-b crm-border">
            <div>
                <span class="text-[11px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Requested By</span>
                <span class="font-display font-bold text-base"><x-user-name :user="$reschedulingRequest->requestedBy" role="booker" size="xs" /></span>
            </div>
            <div class="flex items-center gap-2">
                <span class="crm-badge {{ $reschedulingRequest->status === 'pending_admin' ? 'badge-amber' : ($reschedulingRequest->status === 'admin_approved' ? 'badge-emerald' : ($reschedulingRequest->status === 'admin_suggested_alternative' ? 'badge-blue' : 'badge-rose')) }}">
                    {{ ucwords(str_replace('_', ' ', $reschedulingRequest->status)) }}
                </span>
                <a href="{{ route('rescheduling.index') }}" class="btn-secondary text-xs py-1.5 px-3">All Requests</a>
            </div>
        </div>

        @php
            $viewerTz = auth()->user()->timezone ?: 'UTC';
            $viewerTzLabel = \App\Support\TimezoneHelper::friendlyName($viewerTz);
            $reqClientTz = $reschedulingRequest->client_timezone ?: ($reschedulingRequest->meeting->client_timezone ?: 'UTC');
        @endphp
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
            <div class="p-4 rounded-xl crm-subtle border crm-border space-y-1">
                <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Current Meeting Time</span>
                <div class="font-display font-bold text-sm text-[#365CF5] dark:text-blue-400">
                    Your Time ({{ $viewerTzLabel }}): {{ $reschedulingRequest->meeting->scheduled_start_utc->copy()->setTimezone($viewerTz)->format('M d, Y · g:i A T') }}
                </div>
                <div class="text-[11px]" style="color: var(--text-secondary);">
                    Client ({{ $reqClientTz }}): <strong>{{ $reschedulingRequest->meeting->scheduled_start_utc->copy()->setTimezone($reqClientTz)->format('M d, Y · g:i A T') }}</strong>
                </div>
                <div class="text-[10px]" style="color: var(--text-muted);">{{ $reschedulingRequest->meeting->scheduled_start_utc->format('M d, Y · g:i A') }} UTC</div>
            </div>
            <div class="p-4 rounded-xl bg-amber-50/60 dark:bg-amber-950/25 border border-amber-300 dark:border-amber-800 space-y-1">
                <span class="text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-300 block">Requested New Time</span>
                <div class="font-display font-bold text-sm text-amber-700 dark:text-amber-300">
                    Your Time ({{ $viewerTzLabel }}): {{ $reschedulingRequest->requested_start_utc->copy()->setTimezone($viewerTz)->format('M d, Y · g:i A T') }}
                </div>
                <div class="text-[11px]" style="color: var(--text-secondary);">
                    Client ({{ $reqClientTz }}): <strong>{{ $reschedulingRequest->requested_start_utc->copy()->setTimezone($reqClientTz)->format('M d, Y · g:i A T') }}</strong>
                </div>
                <div class="text-[10px]" style="color: var(--text-muted);">{{ $reschedulingRequest->requested_start_utc->format('M d, Y · g:i A') }} UTC</div>
            </div>
        </div>

        <div class="p-4 rounded-xl crm-subtle border crm-border text-xs">
            <strong class="block mb-1">Client / Booker Reason:</strong>
            <p style="color: var(--text-secondary);">{{ $reschedulingRequest->reason }}</p>
        </div>

        @if($reschedulingRequest->admin_response_notes)
            <div class="p-4 rounded-xl bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800 text-xs">
                <strong class="text-[#365CF5] block mb-1">Admin Response:</strong>
                <p style="color: var(--text-secondary);">{{ $reschedulingRequest->admin_response_notes }}</p>
                @if($reschedulingRequest->admin_suggested_start_utc)
                    <div class="mt-2 font-bold text-[#365CF5]">Suggested Alternative: {{ $reschedulingRequest->admin_suggested_start_utc->format('M d, Y · g:i A') }} UTC</div>
                @endif
            </div>
        @endif
    </div>

    @if(auth()->user()->isAdmin() && $reschedulingRequest->status === 'pending_admin')
        <div class="crm-card p-6">
            <h3 class="font-display font-bold text-base mb-4">Admin Decision</h3>
            <form action="{{ route('rescheduling.review', $reschedulingRequest->id) }}" method="POST" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <label class="p-3.5 rounded-xl border crm-border flex items-center gap-2.5 cursor-pointer hover:border-emerald-500">
                        <input type="radio" name="action" value="approve" checked onchange="toggleAltFields(false)">
                        <span class="text-xs font-bold text-emerald-600 dark:text-emerald-400">Approve Requested Time</span>
                    </label>
                    <label class="p-3.5 rounded-xl border crm-border flex items-center gap-2.5 cursor-pointer hover:border-rose-500">
                        <input type="radio" name="action" value="decline" onchange="toggleAltFields(false)">
                        <span class="text-xs font-bold text-rose-600 dark:text-rose-400">Decline Request</span>
                    </label>
                    <label class="p-3.5 rounded-xl border crm-border flex items-center gap-2.5 cursor-pointer hover:border-[#365CF5]">
                        <input type="radio" name="action" value="suggest_alternative" onchange="toggleAltFields(true)">
                        <span class="text-xs font-bold text-[#365CF5]">Suggest Alternative</span>
                    </label>
                </div>

                <div id="altFields" class="hidden grid grid-cols-1 md:grid-cols-3 gap-3 p-4 rounded-xl crm-subtle border crm-border">
                    <div>
                        <label class="crm-label">Alternative Date</label>
                        <input type="date" name="alt_date" value="{{ now()->addDays(3)->format('Y-m-d') }}" class="crm-input text-xs">
                    </div>
                    <div>
                        <label class="crm-label">Alternative Time</label>
                        <input type="time" name="alt_time" value="15:00" class="crm-input text-xs">
                    </div>
                    <div>
                        <label class="crm-label">Timezone</label>
                        <select name="alt_timezone" class="crm-select text-xs">
                            @include('partials.timezone-options', ['selected' => $reschedulingRequest->client_timezone])
                        </select>
                    </div>
                </div>

                <div>
                    <label for="admin_notes" class="crm-label">Notes / Explanation</label>
                    <textarea id="admin_notes" name="admin_notes" rows="2" placeholder="Optional for approval; required for decline or alternative..." class="crm-input text-xs"></textarea>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary">Submit Decision</button>
                </div>
            </form>
        </div>
    @endif

    @if(auth()->user()->isBooker() && $reschedulingRequest->requested_by === auth()->id() && $reschedulingRequest->status === 'admin_suggested_alternative')
        <div class="crm-card p-6 border-[#365CF5]/40">
            <h3 class="font-display font-bold text-base text-[#365CF5] mb-2">Admin Suggested an Alternative Slot</h3>
            <p class="text-xs mb-4" style="color: var(--text-secondary);">
                Proposed Time: <strong>{{ $reschedulingRequest->admin_suggested_start_utc->format('M d, Y · g:i A') }} UTC</strong>. Confirm with the client and respond below.
            </p>
            <form action="{{ route('rescheduling.respond', $reschedulingRequest->id) }}" method="POST" class="flex flex-wrap gap-3">
                @csrf
                <button type="submit" name="decision" value="accept" class="btn-success text-xs">Accept Alternative & Confirm</button>
                <button type="submit" name="decision" value="decline" class="btn-secondary text-xs">Decline (Keep Original Slot)</button>
            </form>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function toggleAltFields(show) {
    document.getElementById('altFields')?.classList.toggle('hidden', !show);
}
</script>
@endpush
