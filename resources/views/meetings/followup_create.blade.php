@extends('layouts.app')

@section('title', 'Schedule Follow-up Meeting')
@section('header_title', 'Schedule Follow-up Consultation')
@section('header_subtitle', $lead->business_name . ' — Direct Closer scheduling (Booker attribution preserved)')

@section('content')
<div class="max-w-3xl mx-auto animate-fade-up">
    <div class="crm-card p-6 sm:p-8">
        <div class="flex items-center justify-between pb-5 border-b crm-border mb-6">
            <div>
                <h2 class="font-display font-bold text-lg">Direct Follow-up Session</h2>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">Closers can directly book demos, proposal reviews, and negotiations without Admin approval.</p>
            </div>
            <a href="{{ route('leads.show', $lead->id) }}" class="btn-secondary text-xs">Back to Client</a>
        </div>

        <form action="{{ route('meetings.followup.store', $lead->id) }}" method="POST" class="space-y-5">
            @csrf

            <div class="p-4 rounded-xl crm-subtle border crm-border flex items-center justify-between">
                <div>
                    <div class="font-display font-bold text-sm">{{ $lead->business_name }}</div>
                    <div class="text-xs mt-0.5" style="color: var(--text-muted);">{{ $lead->phone }} · <x-user-name prefix="Original Booker: " :user="$lead->assignedBooker" role="booker" size="xs" fallback="N/A" /></div>
                </div>
                <span class="crm-badge badge-purple">Follow-up</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="meeting_type" class="crm-label">Session Type <span class="text-rose-500">*</span></label>
                    <select id="meeting_type" name="meeting_type" required class="crm-select">
                        <option value="follow_up">General Follow-up</option>
                        <option value="demo">Product Demo</option>
                        <option value="proposal">Proposal Walkthrough</option>
                        <option value="negotiation">Contract Negotiation</option>
                    </select>
                </div>
                <div>
                    <label for="client_timezone" class="crm-label">Client IANA Timezone <span class="text-rose-500">*</span></label>
                    <select id="client_timezone" name="client_timezone" required class="crm-select">
                        @include('partials.timezone-options', ['selected' => old('client_timezone', auth()->user()->timezone ?? 'America/New_York')])
                    </select>
                </div>
                <div>
                    <label for="meeting_date" class="crm-label">Date <span class="text-rose-500">*</span></label>
                    <input type="date" id="meeting_date" name="meeting_date" value="{{ old('meeting_date', now()->addDays(2)->format('Y-m-d')) }}" min="{{ now()->format('Y-m-d') }}" required class="crm-input">
                </div>
                <div>
                    <label for="meeting_time" class="crm-label">Start Time (Client Local) <span class="text-rose-500">*</span></label>
                    <input type="time" id="meeting_time" name="meeting_time" value="{{ old('meeting_time', '11:00') }}" required class="crm-input">
                </div>
            </div>

            <div>
                <label for="agenda" class="crm-label">Agenda <span class="text-rose-500">*</span></label>
                <input type="text" id="agenda" name="agenda" required value="{{ old('agenda', 'Proposal & Implementation Walkthrough') }}" class="crm-input">
            </div>

            <div>
                <label for="notes" class="crm-label">Preparation Notes</label>
                <textarea id="notes" name="notes" rows="3" placeholder="Materials to prepare, pricing options to discuss..." class="crm-input">{{ old('notes') }}</textarea>
            </div>

            <div class="flex justify-end gap-2.5 pt-4 border-t crm-border">
                <a href="{{ route('leads.show', $lead->id) }}" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-purple">
                    <i data-lucide="calendar-check" class="w-4 h-4"></i> Confirm Follow-up Meeting
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
