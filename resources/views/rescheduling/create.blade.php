@extends('layouts.app')

@section('title', 'Request Reschedule')
@section('header_title', 'Submit Rescheduling Request')
@section('header_subtitle', $meeting->lead->business_name . ' — Admin approval required to alter a confirmed meeting')

@section('content')
<div class="max-w-2xl mx-auto animate-fade-up">
    <div class="crm-card p-6 sm:p-8">
        <div class="flex items-center justify-between pb-5 border-b crm-border mb-6">
            <div>
                <h2 class="font-display font-bold text-lg">Propose New Meeting Window</h2>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">Current confirmed meeting stays active until Admin approves or proposes an alternative.</p>
            </div>
            <a href="{{ route('meetings.show', $meeting->id) }}" class="btn-secondary text-xs">Back</a>
        </div>

        @php
            $viewerTz = auth()->user()->timezone ?: 'UTC';
            $clientTz = $meeting->client_timezone ?: 'UTC';
        @endphp
        <div class="p-4 rounded-xl crm-subtle border crm-border mb-5 text-xs space-y-1">
            <div class="font-bold text-sm">{{ $meeting->title }}</div>
            <div class="text-[#365CF5] dark:text-blue-400 font-semibold">
                Your Time ({{ \App\Support\TimezoneHelper::friendlyName($viewerTz) }}): {{ \App\Support\TimezoneHelper::formatRange($meeting->scheduled_start_utc, $meeting->scheduled_end_utc, $viewerTz) }}
            </div>
            <div style="color: var(--text-muted);">
                Client TZ ({{ $clientTz }}): <strong>{{ $meeting->getLocalStart($clientTz)->format('M d, Y g:i A T') }}</strong> · <x-user-name prefix="Closer: " :user="$meeting->closer" role="closer" size="xs" />
            </div>
        </div>

        <form action="{{ route('rescheduling.store', $meeting->id) }}" method="POST" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="new_date" class="crm-label">Preferred Date <span class="text-rose-500">*</span></label>
                    <input type="date" id="new_date" name="new_date" value="{{ old('new_date', now()->addDays(2)->format('Y-m-d')) }}" min="{{ now()->format('Y-m-d') }}" required class="crm-input">
                </div>
                <div>
                    <label for="new_time" class="crm-label">Preferred Time <span class="text-rose-500">*</span></label>
                    <input type="time" id="new_time" name="new_time" value="{{ old('new_time', '11:00') }}" required class="crm-input">
                </div>
                <div>
                    <label for="client_timezone" class="crm-label">Client Timezone <span class="text-rose-500">*</span></label>
                    <select id="client_timezone" name="client_timezone" required class="crm-select">
                        @include('partials.timezone-options', ['selected' => old('client_timezone', $meeting->client_timezone)])
                    </select>
                </div>
            </div>

            <div>
                <label for="reason" class="crm-label">Reason for Rescheduling <span class="text-rose-500">*</span></label>
                <textarea id="reason" name="reason" rows="3" required placeholder="Explain the client's scheduling conflict or request..." class="crm-input">{{ old('reason') }}</textarea>
            </div>

            <div class="flex justify-end gap-2.5 pt-4 border-t crm-border">
                <a href="{{ route('meetings.show', $meeting->id) }}" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-primary">
                    <i data-lucide="send" class="w-4 h-4"></i> Submit to Admin
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
