@extends('layouts.app')

@section('title', 'Book First Meeting')
@section('header_title', 'Book First Client Consultation')
@section('header_subtitle', 'Real-time Closer availability across timezones, working hours, breaks, holidays & existing conflicts')

@section('content')
@php
    $viewerTz = auth()->user()->timezone ?: 'UTC';
    $viewerTzLabel = \App\Support\TimezoneHelper::friendlyName($viewerTz);
@endphp
<div class="max-w-4xl mx-auto space-y-6 animate-fade-up">
    <div class="crm-card p-6 sm:p-8">
        <div class="flex items-center justify-between pb-5 border-b crm-border mb-6">
            <div>
                <h2 class="font-display font-bold text-lg">Schedule Discovery Call</h2>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">Closer &amp; Sales Head attend together; Booker retains original attribution under Booked By.</p>
            </div>
            <a href="{{ route('meetings.index') }}" class="btn-secondary text-xs">Back to Meetings</a>
        </div>

        <form action="{{ route('meetings.store') }}" method="POST" id="bookingForm" class="space-y-6">
            @csrf

            <!-- Prospect Picker -->
            <div>
                <label for="lead_id" class="crm-label">Select Prospect / Lead <span class="text-rose-500">*</span></label>
                @if($lead)
                    <input type="hidden" name="lead_id" value="{{ $lead->id }}">
                    <div class="p-4 rounded-xl border crm-border crm-subtle flex items-center justify-between gap-3">
                        <div>
                            <span class="font-display font-bold text-sm block">{{ $lead->business_name }}</span>
                            <span class="text-xs" style="color: var(--text-muted);">{{ $lead->phone }} · {{ $lead->email ?: 'No email recorded' }}</span>
                        </div>
                        <span class="crm-badge badge-emerald">Eligible Lead</span>
                    </div>
                @else
                    <select id="lead_id" name="lead_id" required class="crm-select">
                        <option value="">Select an eligible lead from your pool...</option>
                        @foreach($leads as $l)
                            <option value="{{ $l->id }}" {{ old('lead_id') == $l->id ? 'selected' : '' }}>
                                {{ $l->business_name }} ({{ $l->phone }})
                            </option>
                        @endforeach
                    </select>
                @endif
            </div>

            <!-- Date, Time & Client Timezone (Includes Pakistan Asia/Karachi & Global IANA Timezones) -->
            <div class="p-4 rounded-2xl crm-subtle border crm-border space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label for="meeting_date" class="crm-label">Meeting Date <span class="text-rose-500">*</span></label>
                        <input type="date" id="meeting_date" name="meeting_date" value="{{ old('meeting_date', now()->addDay()->format('Y-m-d')) }}" min="{{ now()->format('Y-m-d') }}" required class="crm-input" onchange="checkAvailability()">
                    </div>
                    <div>
                        <label for="meeting_time" class="crm-label">Start Time (Client Local) <span class="text-rose-500">*</span></label>
                        <input type="time" id="meeting_time" name="meeting_time" value="{{ old('meeting_time', '10:00') }}" required class="crm-input" onchange="checkAvailability()">
                        <span class="text-[11px] block mt-1" style="color: var(--text-muted);">Standard duration: {{ $defaultDuration }} mins</span>
                    </div>
                    <div>
                        <label for="client_timezone" class="crm-label">Client IANA Timezone <span class="text-rose-500">*</span></label>
                        <select id="client_timezone" name="client_timezone" required class="crm-select" onchange="checkAvailability()">
                            @include('partials.timezone-options', ['selected' => old('client_timezone', $lead?->client_timezone ?? 'America/New_York')])
                        </select>
                    </div>
                </div>

                <!-- Live Viewer Timezone Preview Strip -->
                <div id="viewerTzPreview" class="hidden flex-wrap items-center justify-between gap-2 pt-3 border-t crm-border text-xs">
                    <div class="flex items-center gap-2">
                        <span class="w-6 h-6 rounded-lg bg-[#365CF5]/12 text-[#365CF5] inline-flex items-center justify-center flex-shrink-0">
                            <i data-lucide="clock" class="w-3.5 h-3.5"></i>
                        </span>
                        <span style="color: var(--text-secondary);">
                            Your Local Time (<strong>{{ $viewerTzLabel }}</strong>):
                            <strong id="viewerTzPreviewTime" class="text-[#365CF5] dark:text-blue-400"></strong>
                        </span>
                    </div>
                    <span id="availabilitySummaryBadge" class="crm-badge badge-slate"></span>
                </div>
            </div>

            <!-- Attractive Choose Closer Dropdown (Shows All Closers: Available & Selectable vs Not Available & Disabled + Next Available Time) -->
            <div class="space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <label class="crm-label !mb-0">Choose Closer <span class="text-rose-500">*</span></label>
                        <p class="text-xs" style="color: var(--text-muted);">View all Closers with live availability tags, working hours &amp; next available slot.</p>
                    </div>
                    <button type="button" onclick="checkAvailability()" class="btn-secondary text-xs py-1.5 px-3">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Refresh Availability
                    </button>
                </div>

                <input type="hidden" name="closer_id" id="selected_closer_id" value="{{ old('closer_id') }}">
                <input type="hidden" name="assign_sales_head" id="assign_sales_head" value="{{ old('assign_sales_head', '0') }}">

                <div id="availabilityLoading" class="hidden py-4 px-4 rounded-xl crm-subtle border crm-border text-center text-xs font-semibold text-[#365CF5] animate-pulse">
                    Evaluating Closer working schedules, DST timezones &amp; calendar slots...
                </div>

                <div id="availabilityMessage" class="hidden text-xs p-3.5 rounded-xl"></div>

                <!-- Custom Premium Dropdown Wrapper -->
                <div id="closerDropdownWrapper" class="relative">
                    <button type="button"
                            id="closerDropdownTrigger"
                            aria-haspopup="listbox"
                            aria-expanded="false"
                            onclick="toggleCloserDropdown()"
                            class="w-full p-3.5 rounded-xl border crm-border text-left flex items-center justify-between gap-3 transition-all hover:border-[#365CF5] focus:outline-none focus:ring-2 focus:ring-[#365CF5]/30"
                            style="background-color: var(--bg-card);">
                        <div id="closerTriggerContent" class="flex items-center gap-3 min-w-0 flex-1">
                            <div class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 flex items-center justify-center flex-shrink-0" style="color: var(--text-muted);">
                                <i data-lucide="user-check" class="w-4 h-4"></i>
                            </div>
                            <div class="min-w-0">
                                <span class="font-semibold text-sm block" style="color: var(--text-secondary);">Checking Closers...</span>
                                <span class="text-[11px] block" style="color: var(--text-muted);">Select date, time &amp; client timezone above</span>
                            </div>
                        </div>
                        <i data-lucide="chevron-down" id="closerDropdownChevron" class="w-4 h-4 flex-shrink-0 transition-transform duration-200" style="color: var(--text-muted);"></i>
                    </button>

                    <!-- Dropdown Options Panel -->
                    <div id="closerDropdownMenu"
                         role="listbox"
                         class="hidden absolute left-0 right-0 mt-2 z-40 rounded-2xl border crm-border shadow-2xl overflow-hidden"
                         style="background-color: var(--bg-card);">
                        <div class="px-4 py-2.5 border-b crm-border crm-subtle flex items-center justify-between gap-2 text-[11px]">
                            <span class="font-bold uppercase tracking-wider" style="color: var(--text-muted);">All Closers &amp; Live Availability</span>
                            <div class="flex items-center gap-2">
                                <span class="inline-flex items-center gap-1 font-semibold text-emerald-600 dark:text-emerald-400">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span> Selectable
                                </span>
                                <span class="inline-flex items-center gap-1 font-semibold text-rose-500">
                                    <span class="w-2 h-2 rounded-full bg-rose-500"></span> Unavailable
                                </span>
                            </div>
                        </div>
                        <div id="closerDropdownOptions" class="max-h-96 overflow-y-auto divide-y crm-border"></div>
                    </div>
                </div>
            </div>

            <!-- Agenda & Notes -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="agenda" class="crm-label">Meeting Agenda</label>
                    <input type="text" id="agenda" name="agenda" value="{{ old('agenda', 'Introductory Discovery & Needs Assessment') }}" class="crm-input">
                </div>
                <div>
                    <label for="notes" class="crm-label">Briefing Notes for Closer &amp; Sales Head</label>
                    <input type="text" id="notes" name="notes" value="{{ old('notes') }}" placeholder="Pain points, team size, target budget..." class="crm-input">
                </div>
            </div>

            <div class="p-4 rounded-xl bg-blue-50/80 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800/60 text-xs text-blue-900 dark:text-blue-200 flex items-start gap-2.5">
                <i data-lucide="info" class="w-4 h-4 text-[#365CF5] flex-shrink-0 mt-0.5"></i>
                <div>
                    <strong>Attribution &amp; Calendar Sync:</strong> You are recorded under <strong>Booked By</strong>. Meetings appear in your in-app CRM Calendar. When a Closer is available, the Closer and Sales Head attend via Zoom; if no Closer is available, the Sales Head is assigned automatically.
                </div>
            </div>

            <div class="pt-4 border-t crm-border flex items-center justify-end gap-3">
                <a href="{{ route('meetings.index') }}" class="btn-secondary">Cancel</a>
                <button type="submit" id="submitBtn" disabled class="btn-primary disabled:opacity-50 disabled:cursor-not-allowed">
                    <i data-lucide="calendar-check" class="w-4 h-4"></i> Confirm &amp; Book Meeting
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
let closerCache = [];
let selectedCloserId = "{{ old('closer_id') }}" ? parseInt("{{ old('closer_id') }}", 10) : null;
let salesHeadFallbackActive = false;
let salesHeadInfo = null;

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function getInitials(name) {
    return String(name || 'CL')
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map(p => p[0].toUpperCase())
        .join('') || 'CL';
}

function toggleCloserDropdown(forceState = null) {
    const menu = document.getElementById('closerDropdownMenu');
    const trigger = document.getElementById('closerDropdownTrigger');
    const chevron = document.getElementById('closerDropdownChevron');
    if (!menu || !trigger) return;

    const shouldOpen = forceState !== null ? forceState : menu.classList.contains('hidden');
    menu.classList.toggle('hidden', !shouldOpen);
    trigger.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
    if (chevron) {
        chevron.style.transform = shouldOpen ? 'rotate(180deg)' : 'rotate(0deg)';
    }
}

function selectCloser(closerId) {
    const closer = closerCache.find(c => Number(c.closer_id) === Number(closerId));
    if (!closer || !closer.available) {
        return; // Strictly prevent selecting unavailable Closers
    }

    salesHeadFallbackActive = false;
    selectedCloserId = Number(closer.closer_id);
    document.getElementById('selected_closer_id').value = selectedCloserId;
    document.getElementById('assign_sales_head').value = '0';
    document.getElementById('submitBtn').disabled = false;

    renderCloserTrigger(closer);
    renderCloserOptions(closerCache);
    toggleCloserDropdown(false);
}

function renderCloserTrigger(closer) {
    const triggerContent = document.getElementById('closerTriggerContent');
    if (!triggerContent) return;

    if (!closer && salesHeadFallbackActive && salesHeadInfo) {
        triggerContent.innerHTML = `
            <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-amber-500 to-orange-500 text-white font-display font-bold text-xs flex items-center justify-center flex-shrink-0 shadow-xs">
                SH
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-display font-bold text-sm truncate">${escapeHtml(String(salesHeadInfo.name || '').replace(/\s*\((?:sales\s*head|admin|booker|closer)\)/gi, '').trim())}</span>
                    <span class="crm-role-pill crm-role-pill--xs crm-role-pill--admin">Sales Head</span>
                    <span class="crm-badge badge-amber !py-0.5 !px-2 !text-[10px]">Auto-Assigned Fallback</span>
                </div>
                <div class="text-[11px] mt-0.5 truncate" style="color: var(--text-muted);">
                    ${escapeHtml(salesHeadInfo.timezone)} · Slot: <strong style="color: var(--text-primary);">${escapeHtml(salesHeadInfo.local_start_time)} – ${escapeHtml(salesHeadInfo.local_end_time)} ${escapeHtml(salesHeadInfo.local_tz_abbr)}</strong>
                </div>
            </div>
        `;
        if (window.refreshIcons) window.refreshIcons();
        return;
    }

    if (!closer) {
        const availCount = closerCache.filter(c => c.available).length;
        const totalCount = closerCache.length;
        triggerContent.innerHTML = `
            <div class="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center flex-shrink-0">
                <i data-lucide="user-x" class="w-4 h-4"></i>
            </div>
            <div class="min-w-0">
                <span class="font-semibold text-sm block">${availCount > 0 ? 'Choose an available Closer...' : 'No Closer available for this slot'}</span>
                <span class="text-[11px] block" style="color: var(--text-muted);">Click to view all ${totalCount} Closer(s) &amp; their next available times</span>
            </div>
        `;
        if (window.refreshIcons) window.refreshIcons();
        return;
    }

    triggerContent.innerHTML = `
        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#365CF5] to-[#7C5CFC] text-white font-display font-bold text-xs flex items-center justify-center flex-shrink-0 shadow-xs">
            ${escapeHtml(getInitials(closer.name))}
        </div>
        <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="font-display font-bold text-sm truncate">${escapeHtml(closer.name)}</span>
                <span class="crm-badge badge-emerald !py-0.5 !px-2 !text-[10px]">Available</span>
            </div>
            <div class="text-[11px] mt-0.5 truncate" style="color: var(--text-muted);">
                ${escapeHtml(closer.country)} · ${escapeHtml(closer.timezone)} · Slot: <strong style="color: var(--text-primary);">${escapeHtml(closer.local_start_time)} – ${escapeHtml(closer.local_end_time)} ${escapeHtml(closer.local_tz_abbr)}</strong>
            </div>
        </div>
    `;
    if (window.refreshIcons) window.refreshIcons();
}

function renderCloserOptions(closers) {
    const optionsEl = document.getElementById('closerDropdownOptions');
    if (!optionsEl) return;

    if (!closers.length) {
        optionsEl.innerHTML = `
            <div class="p-6 text-center text-xs" style="color: var(--text-muted);">
                No active Closers found in the system.
            </div>
        `;
        return;
    }

    optionsEl.innerHTML = '';

    closers.forEach((c) => {
        const isSelected = c.available && Number(selectedCloserId) === Number(c.closer_id);
        const item = document.createElement('div');
        item.setAttribute('role', 'option');
        item.setAttribute('aria-disabled', c.available ? 'false' : 'true');
        item.setAttribute('aria-selected', isSelected ? 'true' : 'false');

        if (c.available) {
            item.className = `p-3.5 sm:p-4 transition-colors cursor-pointer ${
                isSelected
                    ? 'bg-[#365CF5]/[0.08] dark:bg-[#365CF5]/15'
                    : 'hover:bg-slate-50 dark:hover:bg-slate-800/50'
            }`;
            item.onclick = () => selectCloser(c.closer_id);
        } else {
            item.className = 'p-3.5 sm:p-4 opacity-75 cursor-not-allowed select-none crm-subtle';
            item.onclick = (e) => {
                e.preventDefault();
                e.stopPropagation();
            };
        }

        const nextAvailBlock = !c.available
            ? `<div class="mt-2 p-2.5 rounded-xl bg-amber-50/90 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-800/60 text-[11px] space-y-0.5">
                    <div class="font-bold text-amber-800 dark:text-amber-300 flex items-center gap-1.5">
                        <i data-lucide="clock" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span>${c.next_available_client ? 'Next Available Time:' : 'No upcoming open slot in next 14 days'}</span>
                    </div>
                    ${c.next_available_client ? `
                        <div class="pl-5 space-y-0.5" style="color: var(--text-secondary);">
                            <div>Client TZ: <strong style="color: var(--text-primary);">${escapeHtml(c.next_available_client)}</strong></div>
                            <div>Closer TZ (${escapeHtml(c.timezone)}): <strong style="color: var(--text-primary);">${escapeHtml(c.next_available_closer)}</strong></div>
                            ${c.next_available_viewer && c.next_available_viewer !== c.next_available_client && c.next_available_viewer !== c.next_available_closer ? `
                                <div>Your TZ (${escapeHtml(c.viewer_timezone)}): <strong class="text-[#365CF5] dark:text-blue-400">${escapeHtml(c.next_available_viewer)}</strong></div>
                            ` : ''}
                        </div>
                    ` : ''}
               </div>`
            : `<div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px]" style="color: var(--text-muted);">
                    <span class="inline-flex items-center gap-1 text-emerald-600 dark:text-emerald-400 font-semibold">
                        <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>
                        Closer Slot: ${escapeHtml(c.local_start_time)} – ${escapeHtml(c.local_end_time)} ${escapeHtml(c.local_tz_abbr)}
                    </span>
                    <span>Schedule: <strong style="color: var(--text-secondary);">${escapeHtml(c.working_hours_label)}</strong></span>
               </div>`;

        item.innerHTML = `
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-start gap-3 min-w-0 flex-1">
                    <div class="w-9 h-9 rounded-xl flex items-center justify-center font-display font-bold text-xs flex-shrink-0 ${
                        c.available
                            ? 'bg-gradient-to-br from-[#365CF5] to-[#7C5CFC] text-white shadow-xs'
                            : 'bg-slate-200 dark:bg-slate-700 text-slate-500 dark:text-slate-300'
                    }">
                        ${escapeHtml(getInitials(c.name))}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-display font-bold text-sm ${c.available ? '' : 'line-through decoration-rose-400/60'}">${escapeHtml(c.name)}</span>
                            ${c.available
                                ? '<span class="crm-badge badge-emerald !py-0.5 !px-2 !text-[10px]">Available</span>'
                                : '<span class="crm-badge badge-rose !py-0.5 !px-2 !text-[10px]">Not Available</span>'
                            }
                            ${!c.available && c.reason
                                ? `<span class="text-[11px] font-medium text-rose-600 dark:text-rose-400">· ${escapeHtml(c.reason)}</span>`
                                : ''
                            }
                        </div>
                        <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">
                            ${escapeHtml(c.country)} · ${escapeHtml(c.timezone)}
                            ${!c.available ? ` · Today's Schedule: ${escapeHtml(c.working_hours_label)}` : ''}
                        </div>
                        ${nextAvailBlock}
                    </div>
                </div>
                <div class="flex-shrink-0 pt-1">
                    ${isSelected
                        ? '<span class="w-6 h-6 rounded-full bg-[#365CF5] text-white inline-flex items-center justify-center"><i data-lucide="check" class="w-3.5 h-3.5"></i></span>'
                        : (c.available
                            ? '<span class="text-[11px] font-semibold text-[#365CF5]">Select</span>'
                            : '<span class="text-[11px] font-semibold text-slate-400">Locked</span>'
                        )
                    }
                </div>
            </div>
        `;

        optionsEl.appendChild(item);
    });

    if (window.refreshIcons) window.refreshIcons();
}

function checkAvailability() {
    const date = document.getElementById('meeting_date').value;
    const time = document.getElementById('meeting_time').value;
    const timezone = document.getElementById('client_timezone').value;
    if (!date || !time || !timezone) return;

    const loading = document.getElementById('availabilityLoading');
    const msg = document.getElementById('availabilityMessage');
    const submitBtn = document.getElementById('submitBtn');
    const hiddenInput = document.getElementById('selected_closer_id');
    const previewBox = document.getElementById('viewerTzPreview');
    const previewTime = document.getElementById('viewerTzPreviewTime');
    const summaryBadge = document.getElementById('availabilitySummaryBadge');

    loading.classList.remove('hidden');
    msg.classList.add('hidden');
    submitBtn.disabled = true;

    fetch("{{ route('meetings.check_availability') }}", {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        },
        body: JSON.stringify({
            meeting_date: date,
            meeting_time: time,
            client_timezone: timezone,
            duration_minutes: {{ $defaultDuration }}
        })
    })
    .then(res => res.json())
    .then(data => {
        loading.classList.add('hidden');

        if (data.viewer_slot_label && previewBox && previewTime) {
            previewTime.textContent = data.viewer_slot_label;
            previewBox.classList.remove('hidden');
            previewBox.classList.add('flex');
        }

        if (!data.success) {
            closerCache = [];
            selectedCloserId = null;
            hiddenInput.value = '';
            if (summaryBadge) {
                summaryBadge.className = 'crm-badge badge-rose';
                summaryBadge.textContent = 'Invalid Slot';
            }
            msg.className = 'text-xs p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/35 text-amber-800 dark:text-amber-200 border border-amber-200 dark:border-amber-800 block';
            msg.textContent = data.message || 'Please choose a valid future date and time.';
            renderCloserTrigger(null);
            renderCloserOptions([]);
            return;
        }

        const assignShInput = document.getElementById('assign_sales_head');
        closerCache = data.all_closers || data.closers || [];
        const availableClosers = closerCache.filter(c => c.available);
        const unavailableCount = closerCache.length - availableClosers.length;
        salesHeadFallbackActive = false;
        salesHeadInfo = data.sales_head || null;

        if (summaryBadge) {
            if (availableClosers.length > 0) {
                summaryBadge.className = 'crm-badge badge-emerald';
                summaryBadge.textContent = `${availableClosers.length} Available · ${unavailableCount} Not Available`;
            } else if (data.fallback_to_sales_head && data.sales_head_available) {
                summaryBadge.className = 'crm-badge badge-amber';
                summaryBadge.textContent = 'Sales Head Fallback Ready';
            } else {
                summaryBadge.className = 'crm-badge badge-rose';
                summaryBadge.textContent = 'Slot Unavailable';
            }
        }

        // Keep previously selected closer ONLY if still available; otherwise auto-pick first available closer
        const stillValid = availableClosers.find(c => Number(c.closer_id) === Number(selectedCloserId));
        if (stillValid) {
            selectedCloserId = Number(stillValid.closer_id);
        } else if (availableClosers.length > 0) {
            selectedCloserId = Number(availableClosers[0].closer_id);
        } else {
            selectedCloserId = null;
        }

        if (availableClosers.length === 0 && data.fallback_to_sales_head && data.sales_head_available) {
            salesHeadFallbackActive = true;
            hiddenInput.value = '';
            if (assignShInput) assignShInput.value = '1';
            submitBtn.disabled = false;

            renderCloserTrigger(null);
            renderCloserOptions(closerCache);

            msg.className = 'text-xs p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 text-amber-900 dark:text-amber-200 border border-amber-300 dark:border-amber-700 block font-semibold';
            msg.textContent = data.fallback_message || 'No Closer is available at this time. This meeting will be assigned to the Sales Head.';
            toggleCloserDropdown(false);
        } else if (availableClosers.length === 0) {
            salesHeadFallbackActive = false;
            hiddenInput.value = '';
            if (assignShInput) assignShInput.value = '0';
            submitBtn.disabled = true;

            renderCloserTrigger(null);
            renderCloserOptions(closerCache);

            msg.className = 'text-xs p-3.5 rounded-xl bg-rose-50 dark:bg-rose-950/35 text-rose-800 dark:text-rose-200 border border-rose-200 dark:border-rose-800 block font-medium';
            msg.textContent = data.fallback_message || 'No Closer is available and the Sales Head is also unavailable for this slot. Please select another time slot.';
            toggleCloserDropdown(true);
        } else {
            hiddenInput.value = selectedCloserId || '';
            if (assignShInput) assignShInput.value = '0';
            submitBtn.disabled = !selectedCloserId;

            const activeCloser = availableClosers.find(c => Number(c.closer_id) === Number(selectedCloserId)) || null;
            renderCloserTrigger(activeCloser);
            renderCloserOptions(closerCache);

            msg.className = 'text-xs p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/35 text-emerald-800 dark:text-emerald-200 border border-emerald-200 dark:border-emerald-800 block font-medium';
            msg.textContent = `${availableClosers.length} Closer(s) available${unavailableCount > 0 ? ` (${unavailableCount} unavailable shown with next available time)` : ''}. Click the dropdown to switch Closers.`;
        }
    })
    .catch(() => {
        loading.classList.add('hidden');
        msg.className = 'text-xs p-3.5 rounded-xl bg-rose-50 dark:bg-rose-950/35 text-rose-800 dark:text-rose-200 block';
        msg.textContent = 'Error checking closer availability. Please retry.';
    });
}

// Close dropdown on outside click or Escape
document.addEventListener('click', (e) => {
    const wrapper = document.getElementById('closerDropdownWrapper');
    if (wrapper && !wrapper.contains(e.target)) {
        toggleCloserDropdown(false);
    }
});

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        toggleCloserDropdown(false);
    }
});

document.addEventListener('DOMContentLoaded', checkAvailability);
</script>
@endpush
