@extends('layouts.app')

@section('title', 'Book Follow-up Meeting — ' . $lead->business_name)
@section('header_title', 'Book Follow-up Meeting — ' . $lead->business_name)
@section('header_subtitle', 'Online Google Meet or Physical Google Maps meeting · Sales Head mandatory')

@section('content')
<div class="max-w-3xl mx-auto">
    <div class="crm-card p-6">
        <form method="POST" action="{{ route('meetings.followup.store', $lead->id) }}" class="space-y-5">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="p-3.5 rounded-xl border crm-border cursor-pointer flex items-center gap-2.5 text-sm font-bold">
                    <input type="radio" name="meeting_mode" value="online" checked onchange="toggleFuMode()" class="text-[#365CF5]">
                    Online Meeting (Google Meet)
                </label>
                <label class="p-3.5 rounded-xl border crm-border cursor-pointer flex items-center gap-2.5 text-sm font-bold">
                    <input type="radio" name="meeting_mode" value="physical" onchange="toggleFuMode()" class="text-amber-500">
                    Physical Meeting (Google Maps)
                </label>
            </div>

            <div id="fu-physical-box" class="hidden p-4 rounded-xl border border-amber-300 dark:border-amber-700/60 bg-amber-50/40 dark:bg-amber-950/20 space-y-3">
                <div>
                    <label class="crm-label">Meeting Location <span class="text-rose-500">*</span></label>
                    <input type="text" name="location_address" id="fu_location_address" placeholder="Enter office/plaza address..." class="crm-input">
                    <input type="hidden" name="location_place_id" id="fu_place_id">
                    <input type="hidden" name="location_lat" id="fu_lat">
                    <input type="hidden" name="location_lng" id="fu_lng">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="crm-label">Floor / Department (Optional)</label>
                        <input type="text" name="location_details" placeholder="3rd Floor, Room 305" class="crm-input">
                    </div>
                    <div>
                        <label class="crm-label">Google Maps URL (Optional)</label>
                        <input type="url" name="location_maps_url" id="fu_maps_url" placeholder="Auto-generated if left blank" class="crm-input">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="crm-label">Follow-up Type *</label>
                    <select name="meeting_type" required class="crm-select">
                        <option value="follow_up">Follow-up Discussion</option>
                        <option value="demo">Product / Portfolio Demo</option>
                        <option value="proposal">Proposal Walkthrough</option>
                        <option value="negotiation">Contract Negotiation</option>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Sales Head (Mandatory) *</label>
                    <select name="sales_head_id" required class="crm-select">
                        @foreach($salesHeads as $head)
                            <option value="{{ $head->id }}">{{ $head->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <div>
                    <label class="crm-label">Date *</label>
                    <input type="date" name="meeting_date" value="{{ old('meeting_date', now('Asia/Karachi')->addDay()->format('Y-m-d')) }}" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Time *</label>
                    <input type="time" name="meeting_time" value="{{ old('meeting_time', '14:30') }}" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Duration</label>
                    <select name="duration_minutes" class="crm-select">
                        @foreach([30, 45, 60, 90] as $mins)
                            <option value="{{ $mins }}" {{ $mins === $defaultDuration ? 'selected' : '' }}>{{ $mins }} min</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Timezone *</label>
                    <select name="client_timezone" required class="crm-select">
                        <option value="Asia/Karachi" selected>Asia/Karachi (PKT)</option>
                        @foreach($timezones as $tz)
                            @if($tz !== 'Asia/Karachi')
                                <option value="{{ $tz }}">{{ $tz }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <label class="crm-label !mb-0">Invite Other Members (Optional — Developer / Marketing)</label>
                    <button type="button" onclick="addFuInviteeRow()" class="btn-secondary text-[11px] py-1 px-2.5 cursor-pointer">+ Invite Member</button>
                </div>
                @php
                    $fuOldInvitees = old('invitees');
                    if (!is_array($fuOldInvitees) || empty($fuOldInvitees)) {
                        $fuOldInvitees = [['email' => '', 'name' => '', 'role_label' => '']];
                    } else {
                        $fuOldInvitees = array_values($fuOldInvitees);
                    }
                @endphp
                <div id="fu-invitees-container" class="space-y-2">
                    @foreach($fuOldInvitees as $fIdx => $fInv)
                        <div class="fu-invitee-row grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                            <input type="email" name="invitees[{{ $fIdx }}][email]" value="{{ $fInv['email'] ?? '' }}" placeholder="developer@artxpro.com" class="crm-input text-xs sm:col-span-5">
                            <input type="text" name="invitees[{{ $fIdx }}][name]" value="{{ $fInv['name'] ?? '' }}" placeholder="Member Name" class="crm-input text-xs sm:col-span-3">
                            <input type="text" name="invitees[{{ $fIdx }}][role_label]" value="{{ $fInv['role_label'] ?? '' }}" placeholder="Role (e.g. Developer)" class="crm-input text-xs sm:col-span-3">
                            <button type="button" onclick="this.closest('.fu-invitee-row').remove()" class="p-2 rounded-lg text-rose-500 hover:bg-rose-500/10 sm:col-span-1 cursor-pointer">✕</button>
                        </div>
                    @endforeach
                </div>
            </div>

            <div>
                <label class="crm-label">Meeting Agenda *</label>
                <textarea name="agenda" rows="3" required placeholder="Agenda shared with client & invited team..." class="crm-input">{{ old('agenda') }}</textarea>
            </div>

            <div class="flex justify-end gap-3 pt-3 border-t crm-border">
                <a href="{{ route('leads.show', $lead->id) }}" class="btn-secondary text-xs py-2.5 px-4">Cancel</a>
                <button type="submit" class="btn-primary text-xs py-2.5 px-6 cursor-pointer">Book Follow-up &amp; Send Invites</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
let fuInvIdx = {{ count($fuOldInvitees) }};
function addFuInviteeRow() {
    const wrap = document.getElementById('fu-invitees-container');
    const div = document.createElement('div');
    div.className = 'fu-invitee-row grid grid-cols-1 sm:grid-cols-12 gap-2 items-center';
    div.innerHTML = `
        <input type="email" name="invitees[${fuInvIdx}][email]" placeholder="developer@artxpro.com" class="crm-input text-xs sm:col-span-5">
        <input type="text" name="invitees[${fuInvIdx}][name]" placeholder="Member Name" class="crm-input text-xs sm:col-span-3">
        <input type="text" name="invitees[${fuInvIdx}][role_label]" placeholder="Role (e.g. Developer)" class="crm-input text-xs sm:col-span-3">
        <button type="button" onclick="this.closest('.fu-invitee-row').remove()" class="p-2 rounded-lg text-rose-500 hover:bg-rose-500/10 sm:col-span-1 cursor-pointer">✕</button>
    `;
    wrap.appendChild(div);
    fuInvIdx++;
}
function toggleFuMode() {
    const isPhys = document.querySelector('input[name="meeting_mode"]:checked')?.value === 'physical';
    document.getElementById('fu-physical-box').classList.toggle('hidden', !isPhys);
    document.getElementById('fu_location_address').required = isPhys;
}
</script>
@endpush
