@extends('layouts.app')

@section('title', $lead->business_name)
@section('header_title', 'Client & Prospect Profile')
@section('header_subtitle', $lead->business_name . ($lead->client_name ? ' · ' . $lead->client_name : ''))

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Hero Client Header Card -->
    <div class="crm-card p-4 sm:p-6">
        <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-5">
            <div class="space-y-2.5">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h2 class="font-display font-extrabold text-xl sm:text-2xl tracking-tight" style="color: var(--text-primary);">{{ $lead->business_name }}</h2>
                    @if($lead->isDnc())
                        <span class="crm-badge badge-rose"><i data-lucide="shield-ban" class="w-3.5 h-3.5"></i> Global DNC</span>
                    @elseif($lead->isAlreadyClient())
                        <span class="crm-badge badge-emerald"><i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> Official Already Client</span>
                    @elseif($lead->isUnderNotInterestedRestriction())
                        <span class="crm-badge badge-amber"><i data-lucide="clock" class="w-3.5 h-3.5"></i> Not Interested Until {{ $lead->not_interested_expires_at->format('M d, Y') }}</span>
                    @else
                        <span class="crm-badge badge-blue">{{ ucwords(str_replace('_', ' ', $lead->status)) }}</span>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs" style="color: var(--text-secondary);">
                    <span class="inline-flex items-center gap-1.5 font-mono font-semibold"><i data-lucide="phone" class="w-3.5 h-3.5 text-[#365CF5]"></i> {{ $lead->phone }}</span>
                    @foreach($lead->additionalPhones as $extraPhone)
                        <span class="inline-flex items-center gap-1 font-mono text-[11px] px-2 py-0.5 rounded-lg crm-subtle border crm-border">
                            <i data-lucide="phone-forwarded" class="w-3 h-3 text-teal-500"></i> {{ $extraPhone->phone }}
                        </span>
                    @endforeach
                    @if($lead->client_name)
                        <span class="inline-flex items-center gap-1.5"><i data-lucide="user" class="w-3.5 h-3.5 text-slate-400"></i> {{ $lead->client_name }}</span>
                    @endif
                    @if($lead->email)
                        <span class="inline-flex items-center gap-1.5"><i data-lucide="mail" class="w-3.5 h-3.5 text-slate-400"></i> {{ $lead->email }}</span>
                    @endif
                    @if($lead->website)
                        <a href="{{ str_starts_with($lead->website, 'http') ? $lead->website : 'https://' . $lead->website }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-[#365CF5] hover:underline">
                            <i data-lucide="globe" class="w-3.5 h-3.5"></i> {{ $lead->website_domain ?: $lead->website }}
                        </a>
                    @endif
                    @if($lead->city || $lead->country)
                        <span class="inline-flex items-center gap-1.5"><i data-lucide="map-pin" class="w-3.5 h-3.5 text-slate-400"></i> {{ implode(', ', array_filter([$lead->location, $lead->city, $lead->country])) }}</span>
                    @endif
                    @if($lead->industry)
                        <span class="inline-flex items-center gap-1.5"><i data-lucide="briefcase" class="w-3.5 h-3.5 text-slate-400"></i> {{ $lead->industry }}</span>
                    @endif
                    @if($lead->source_of_lead || $lead->source_of_person)
                        <span class="inline-flex items-center gap-1.5">
                            <i data-lucide="tag" class="w-3.5 h-3.5 text-slate-400"></i>
                            {{ implode(' · ', array_filter([$lead->source_of_lead, $lead->source_of_person])) }}
                        </span>
                    @endif
                    @if($lead->callingColumn)
                        <span class="crm-badge badge-slate !text-[10px] !py-0.5 !px-2">Calling: {{ $lead->callingColumn->name }}</span>
                    @endif
                </div>
            </div>

            <!-- Role Action Controls -->
            <div class="flex flex-wrap items-center gap-2">
                @if(!auth()->user()->isCloser() && !$lead->isDnc() && !$lead->isAlreadyClient())
                    <a href="{{ route('meetings.create', ['lead_id' => $lead->id]) }}" class="btn-primary text-xs py-2">
                        <i data-lucide="calendar-plus" class="w-4 h-4"></i> Book First Meeting
                    </a>
                @endif
                @if((auth()->user()->isCloser() || auth()->user()->isAdmin()) && !$lead->isDnc())
                    <a href="{{ route('meetings.followup.create', $lead->id) }}" class="btn-purple text-xs py-2">
                        <i data-lucide="calendar-clock" class="w-4 h-4"></i> Schedule Follow-up
                    </a>
                    <a href="{{ route('deals.create', ['lead_id' => $lead->id]) }}" class="btn-success text-xs py-2">
                        <i data-lucide="badge-dollar-sign" class="w-4 h-4"></i> Submit Deal Closure
                    </a>
                @endif
                <a href="{{ route('leads.edit', $lead->id) }}" class="btn-secondary text-xs py-2">
                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Edit
                </a>
                @if(!$lead->isDnc())
                    <button type="button" onclick="window.crmModal.open('dncModal')" class="btn-secondary text-xs py-2 text-rose-600 dark:text-rose-400 border-rose-200 dark:border-rose-900">
                        <i data-lucide="shield-ban" class="w-3.5 h-3.5"></i> Add to DNC
                    </button>
                @endif
            </div>
        </div>

        <!-- Ownership & Attribution Metadata -->
        <div class="grid grid-cols-1 min-[400px]:grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4 mt-6 pt-5 border-t crm-border text-xs">
            <div class="p-3 rounded-xl crm-subtle border crm-border">
                <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Assigned Booker</span>
                <span class="font-display font-bold text-sm mt-1 block"><x-user-name :user="$lead->assignedBooker" role="booker" size="xs" fallback="Unassigned" /></span>
            </div>
            <div class="p-3 rounded-xl crm-subtle border crm-border">
                <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Assigned Closer</span>
                <span class="font-display font-bold text-sm mt-1 block"><x-user-name :user="$lead->assignedCloser" role="closer" size="xs" fallback="None Yet" /></span>
            </div>
            <div class="p-3 rounded-xl crm-subtle border crm-border">
                <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">2-Month Ownership Expiry</span>
                <span class="font-display font-bold text-sm mt-1 block {{ $lead->ownership_expires_at && $lead->ownership_expires_at->isPast() ? 'text-rose-500' : '' }}">
                    {{ $lead->ownership_expires_at ? $lead->ownership_expires_at->format('M d, Y') : 'N/A' }}
                </span>
            </div>
            <div class="p-3 rounded-xl crm-subtle border crm-border">
                <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Last Contacted</span>
                <span class="font-display font-bold text-sm mt-1 block">{{ $lead->last_contact_date ? $lead->last_contact_date->diffForHumans() : 'Never' }}</span>
            </div>
        </div>

        @if($lead->customer_response || $lead->document_link)
            <div class="mt-4 p-3.5 rounded-xl bg-teal-50/70 dark:bg-teal-950/25 border border-teal-200/80 dark:border-teal-800/50 text-xs space-y-2">
                @if($lead->customer_response)
                    <div>
                        <span class="font-bold uppercase text-[10px] tracking-wider block mb-0.5 text-teal-700 dark:text-teal-300">Customer's Response</span>
                        <p class="whitespace-pre-line" style="color: var(--text-secondary);">{{ $lead->customer_response }}</p>
                    </div>
                @endif
                @if($lead->document_link)
                    <div>
                        <span class="font-bold uppercase text-[10px] tracking-wider block mb-0.5 text-teal-700 dark:text-teal-300">Shared Document Link</span>
                        <a href="{{ $lead->document_link }}" target="_blank" rel="noopener" class="text-[#365CF5] font-semibold hover:underline break-all">{{ $lead->document_link }}</a>
                    </div>
                @endif
            </div>
        @endif

        @if($lead->notes)
            <div class="mt-4 p-3.5 rounded-xl crm-subtle border crm-border text-xs">
                <span class="font-bold uppercase text-[10px] tracking-wider block mb-1" style="color: var(--text-muted);">Profile Notes</span>
                <p class="whitespace-pre-line" style="color: var(--text-secondary);">{{ $lead->notes }}</p>
            </div>
        @endif
    </div>

    <!-- Main 2-Column Client Intelligence Workspace -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left 8 Cols: Log Activity, Communication Timeline, Meetings, Follow-ups, Deal Closures -->
        <div class="lg:col-span-8 space-y-6">
            <!-- Log Contact Activity -->
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-3 flex items-center gap-2">
                    <i data-lucide="message-square-plus" class="w-4 h-4 text-[#365CF5]"></i> Log Contact Activity
                </h3>
                <form action="{{ route('leads.activity', $lead->id) }}" method="POST" class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <select name="activity_type" class="crm-select text-xs" required>
                            <option value="call">Phone Call</option>
                            <option value="email">Email</option>
                            <option value="whatsapp">WhatsApp / SMS</option>
                            <option value="note">Internal Note</option>
                            <option value="other">Other</option>
                        </select>
                        <input type="text" name="outcome" placeholder="Outcome (e.g., Connected, Decision Maker, Voicemail)" class="crm-input text-xs">
                    </div>
                    <textarea name="notes" rows="2" required placeholder="Summarize conversation, objections, or agreed next steps..." class="crm-input text-xs"></textarea>
                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary text-xs py-2">Save Activity</button>
                    </div>
                </form>
            </div>

            <!-- Communication Timeline -->
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-4">Communication & Activity History ({{ $lead->contactActivities->count() }})</h3>
                <div class="space-y-3">
                    @forelse($lead->contactActivities as $activity)
                        <div class="flex items-start gap-3 p-3.5 rounded-xl crm-subtle border crm-border text-xs">
                            <span class="crm-badge badge-blue uppercase text-[10px]">{{ str_replace('_', ' ', $activity->activity_type) }}</span>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold"><x-user-name :user="$activity->user" size="xs" /></span>
                                    <span class="text-[11px]" style="color: var(--text-muted);">{{ $activity->contact_date?->diffForHumans() }}</span>
                                </div>
                                @if($activity->outcome)
                                    <div class="text-[11px] font-semibold text-[#365CF5] mt-0.5">Outcome: {{ $activity->outcome }}</div>
                                @endif
                                <p class="mt-1 whitespace-pre-line" style="color: var(--text-secondary);">{{ $activity->notes }}</p>
                            </div>
                        </div>
                    @empty
                        <p class="text-center py-6 text-xs" style="color: var(--text-muted);">No contact activities logged yet.</p>
                    @endforelse
                </div>
            </div>

            <!-- Meetings History -->
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-4">Consultation & Meeting History ({{ $lead->meetings->count() }})</h3>
                <div class="space-y-3">
                    @forelse($lead->meetings as $meeting)
                        <div class="p-4 rounded-xl border crm-border crm-subtle text-xs space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <a href="{{ route('meetings.show', $meeting->id) }}" class="font-display font-bold text-sm text-[#365CF5] hover:underline">{{ $meeting->title }}</a>
                                <span class="crm-badge {{ $meeting->status === 'confirmed' ? 'badge-blue' : ($meeting->status === 'completed' ? 'badge-emerald' : 'badge-rose') }}">{{ ucfirst($meeting->status) }}</span>
                            </div>
                            @php
                                $viewerTz = auth()->user()->timezone ?: 'UTC';
                                $mClientTz = $meeting->client_timezone ?: 'UTC';
                                $mCloserTz = $meeting->closer_timezone ?: ($meeting->closer?->timezone ?: 'UTC');
                            @endphp
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2" style="color: var(--text-muted);">
                                <div>Booked By: <strong style="color: var(--text-primary);"><x-user-name :user="$meeting->bookedBy" role="booker" size="xs" /></strong></div>
                                <div>Assigned: <strong style="color: var(--text-primary);"><x-user-name :name="$meeting->assignee_display_name" :role="$meeting->assignee_role" size="xs" /></strong></div>
                                <div>Your Time ({{ \App\Support\TimezoneHelper::friendlyName($viewerTz) }}): <strong class="text-[#365CF5] dark:text-blue-400">{{ \App\Support\TimezoneHelper::formatRange($meeting->scheduled_start_utc, $meeting->scheduled_end_utc, $viewerTz) }}</strong></div>
                            </div>
                            <div class="text-[11px] flex flex-wrap gap-x-4 gap-y-1" style="color: var(--text-muted);">
                                <span>Client ({{ $mClientTz }}): <strong style="color: var(--text-secondary);">{{ $meeting->getLocalStart($mClientTz)->format('M d, Y g:i A T') }}</strong></span>
                                @if($mCloserTz !== $mClientTz)
                                    <span>Closer ({{ $mCloserTz }}): <strong style="color: var(--text-secondary);">{{ $meeting->getLocalStart($mCloserTz)->format('M d, Y g:i A T') }}</strong></span>
                                @endif
                            </div>
                            @if(auth()->user()->canJoinMeeting($meeting) && $meeting->zoom_join_url)
                                <a href="{{ route('meetings.join', $meeting->id) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-[#365CF5] font-semibold hover:underline">
                                    <i data-lucide="video" class="w-3.5 h-3.5"></i> Join Zoom Meeting
                                </a>
                            @endif
                            @if($meeting->outcome)
                                <div class="mt-2 p-3 rounded-lg bg-white dark:bg-slate-900/60 border crm-border">
                                    <span class="crm-badge badge-purple mb-1">Outcome: {{ ucwords(str_replace('_', ' ', $meeting->outcome->outcome)) }}</span>
                                    <p class="mt-1" style="color: var(--text-secondary);">{{ $meeting->outcome->outcome_notes }}</p>
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="text-center py-6 text-xs" style="color: var(--text-muted);">No meetings scheduled for this prospect yet.</p>
                    @endforelse
                </div>
            </div>

            <!-- Follow-ups & Deal Closure History -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div class="crm-card p-5">
                    <h3 class="font-display font-bold text-sm mb-3">Follow-up Tasks ({{ $lead->followUps->count() }})</h3>
                    <div class="space-y-2.5">
                        @forelse($lead->followUps as $fu)
                            <div class="p-3 rounded-xl crm-subtle border crm-border text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold">{{ $fu->title }}</span>
                                    <span class="crm-badge {{ $fu->status === 'completed' ? 'badge-emerald' : 'badge-amber' }}">{{ ucfirst($fu->status) }}</span>
                                </div>
                                <div class="text-[11px] mt-1" style="color: var(--text-muted);">
                                    {{ ucfirst($fu->task_type) }} · Due {{ $fu->due_date?->format('M d, Y') }} · {{ $fu->assignedUser?->clean_name }}
                                </div>
                            </div>
                        @empty
                            <p class="text-xs text-center py-4" style="color: var(--text-muted);">No follow-up tasks created.</p>
                        @endforelse
                    </div>
                </div>

                @if(auth()->user()->isAdmin() || auth()->user()->isCloser())
                <div class="crm-card p-5">
                    <h3 class="font-display font-bold text-sm mb-3">Deal Closure History ({{ $lead->dealClosureRequests->count() }})</h3>
                    <div class="space-y-2.5">
                        @forelse($lead->dealClosureRequests as $dc)
                            <a href="{{ route('deals.show', $dc->id) }}" class="block p-3 rounded-xl crm-subtle border crm-border hover:border-[#365CF5]/40 transition text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold truncate">{{ $dc->deal_title }}</span>
                                    <span class="font-bold text-emerald-600 dark:text-emerald-400">{{ $dc->currency }} {{ number_format($dc->deal_amount, 0) }}</span>
                                </div>
                                <div class="flex items-center justify-between mt-1">
                                    <span style="color: var(--text-muted);">{{ $dc->closer?->clean_name }} · v{{ $dc->current_version }}</span>
                                    <span class="crm-badge {{ $dc->status === 'admin_approved' ? 'badge-emerald' : 'badge-amber' }}">{{ ucwords(str_replace('_', ' ', $dc->status)) }}</span>
                                </div>
                            </a>
                        @empty
                            <p class="text-xs text-center py-4" style="color: var(--text-muted);">No deal closure requests submitted.</p>
                        @endforelse
                    </div>
                </div>
                @endif
            </div>
        </div>

        <!-- Right 4 Cols: Status Switcher, Ownership History, Secure Documents -->
        <div class="lg:col-span-4 space-y-6">
            <!-- Quick Status Update -->
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-3">Update Lead Status</h3>
                @if(!auth()->user()->isAdmin() && in_array($lead->status, ['dnc', 'deal_won'], true))
                    <p class="text-xs leading-relaxed" style="color: var(--text-muted);">
                        This lead is locked in <strong>{{ ucwords(str_replace('_', ' ', $lead->status)) }}</strong> status and can only be adjusted by Admin / Sales Head.
                    </p>
                @else
                @php
                    $statusOptions = auth()->user()->isBooker()
                        ? ['new','contacted','interested','follow_up_required','not_interested']
                        : ['new','contacted','interested','follow_up_required','demo_requested','demo_scheduled','proposal_requested','proposal_sent','negotiation','deal_lost','not_interested'];
                @endphp
                <form action="{{ route('leads.status', $lead->id) }}" method="POST" class="space-y-3">
                    @csrf
                    <select name="status" class="crm-select text-xs">
                        @foreach($statusOptions as $st)
                            <option value="{{ $st }}" {{ $lead->status === $st ? 'selected' : '' }}>
                                {{ ucwords(str_replace('_', ' ', $st)) }}{{ $st === 'not_interested' ? ' (2-Month Hold)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <textarea name="notes" rows="2" placeholder="Reason or notes for status change..." class="crm-input text-xs"></textarea>
                    <button type="submit" class="btn-primary w-full text-xs py-2">Update Status</button>
                </form>
                @endif
            </div>

            <!-- Ownership History -->
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-3">Booker Ownership Audit Trail</h3>
                <div class="space-y-2.5">
                    @forelse($lead->ownershipHistories as $oh)
                        <div class="p-3 rounded-xl crm-subtle border crm-border text-xs">
                            <div class="flex items-center justify-between font-semibold">
                                <span>{{ $oh->user?->name }}</span>
                                <span class="text-[10px]" style="color: var(--text-muted);">{{ $oh->started_at?->format('M d, Y') }}</span>
                            </div>
                            <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">Reason: {{ ucwords(str_replace('_', ' ', $oh->reason)) }}</div>
                            @if($oh->ended_at)
                                <div class="text-[10px] mt-1" style="color: var(--text-muted);">Ended: {{ $oh->ended_at->format('M d, Y') }}</div>
                            @else
                                <span class="crm-badge badge-emerald mt-1.5 text-[10px]">Current Owner</span>
                            @endif
                        </div>
                    @empty
                        <p class="text-xs text-center py-4" style="color: var(--text-muted);">No ownership records.</p>
                    @endforelse
                </div>
            </div>

            <!-- Secure Document Vault -->
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-3 flex items-center gap-2">
                    <i data-lucide="paperclip" class="w-4 h-4 text-[#365CF5]"></i> Secure Documents & Proposals
                </h3>
                <form action="{{ route('leads.documents.store', $lead->id) }}" method="POST" enctype="multipart/form-data" class="space-y-2.5 mb-4 pb-4 border-b crm-border">
                    @csrf
                    <select name="category" class="crm-select text-xs" required>
                        <option value="proposal">Proposal</option>
                        <option value="contract">Signed Contract</option>
                        <option value="pricing">Pricing Sheet</option>
                        <option value="demo_notes">Demo Presentation</option>
                        <option value="general">General Attachment</option>
                    </select>
                    <input type="file" name="document" required class="crm-input text-xs py-1.5">
                    <span class="block text-[10px]" style="color: var(--text-muted);">Allowed: PDF, DOC/X, XLS/X, PPT/X, JPG, PNG, ZIP (Max 20MB · Private disk)</span>
                    <button type="submit" class="btn-secondary w-full text-xs py-2">
                        <i data-lucide="upload" class="w-3.5 h-3.5"></i> Upload Attachment
                    </button>
                </form>

                <div class="space-y-2">
                    @forelse($lead->documents as $doc)
                        <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl crm-subtle border crm-border text-xs">
                            <div class="min-w-0">
                                <span class="font-semibold block truncate">{{ $doc->original_name }}</span>
                                <span class="text-[10px]" style="color: var(--text-muted);">{{ $doc->formatted_size }} · {{ ucfirst($doc->category) }}</span>
                            </div>
                            <a href="{{ route('documents.download', $doc->id) }}" class="p-1.5 rounded-lg bg-[#365CF5]/10 text-[#365CF5] hover:bg-[#365CF5] hover:text-white transition" title="Authorized Download">
                                <i data-lucide="download" class="w-3.5 h-3.5"></i>
                            </a>
                        </div>
                    @empty
                        <p class="text-xs text-center py-4" style="color: var(--text-muted);">No documents uploaded yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Accessible Add to DNC Modal -->
<div id="dncModal" data-crm-modal class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs z-50 hidden items-center justify-center p-4">
    <div class="crm-card max-w-md w-full p-6 animate-fade-up">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base text-rose-600 dark:text-rose-400 flex items-center gap-2">
                <i data-lucide="shield-ban" class="w-5 h-5"></i> Add to Global DNC Registry
            </h3>
            <button type="button" onclick="window.crmModal.close('dncModal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <p class="text-xs mt-3 mb-4" style="color: var(--text-secondary);">Adding this prospect to DNC immediately blocks all prospecting and imports CRM-wide. Only an Admin can remove it with a mandatory audit reason.</p>

        <form action="{{ route('dnc.store') }}" method="POST" class="space-y-3">
            @csrf
            <input type="hidden" name="lead_id" value="{{ $lead->id }}">
            <input type="hidden" name="phone" value="{{ $lead->phone }}">
            <input type="hidden" name="business_name" value="{{ $lead->business_name }}">
            <input type="hidden" name="email" value="{{ $lead->email }}">
            <input type="hidden" name="website" value="{{ $lead->website }}">

            <div>
                <label class="crm-label">Mandatory Reason <span class="text-rose-500">*</span></label>
                <textarea name="reason" rows="3" required placeholder="Explain why this contact requested Do Not Contact..." class="crm-input text-xs"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="window.crmModal.close('dncModal')" class="btn-secondary text-xs">Cancel</button>
                <button type="submit" class="btn-danger text-xs">Confirm Global DNC</button>
            </div>
        </form>
    </div>
</div>
@endsection
