@extends('layouts.app')

@section('title', $lead->business_name)
@section('header_title', $lead->business_name)
@section('header_subtitle', $lead->client_name . ($lead->designation ? ' · ' . $lead->designation : '') . ' · ' . ($lead->source_of_lead ?: 'Lead Profile'))

@section('content')
<div class="space-y-6">
    <!-- Top Profile Header & Primary Actions -->
    <div class="crm-card p-5 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2 mb-1.5">
                <span class="crm-badge {{ $lead->status === 'deal_won' ? 'badge-emerald' : ($lead->status === 'dnc' ? 'badge-rose' : 'badge-blue') }}">
                    {{ ucwords(str_replace('_', ' ', $lead->status)) }}
                </span>
                <span class="crm-badge badge-slate">{{ $lead->source_of_lead ?: 'Manual' }}</span>
                <span class="crm-badge {{ $lead->client_type === 'existing_client' ? 'badge-emerald' : 'badge-slate' }}">
                    {{ $lead->client_type === 'existing_client' ? 'Existing Client Cross-Sell' : 'New Client Lead' }}
                </span>
                @if($lead->service)
                    <span class="crm-badge badge-amber">{{ $lead->service->name }}</span>
                @endif
            </div>
            <h2 class="font-display font-extrabold text-xl" style="color: var(--text-primary);">{{ $lead->business_name }}</h2>
            <p class="text-xs mt-1" style="color: var(--text-muted);">
                Contact: <strong style="color: var(--text-primary);">{{ $lead->client_name }}</strong>
                @if($lead->designation) ({{ $lead->designation }}) @endif
                · Phone: <strong>{{ $lead->phone }}</strong>
                @if($lead->email) · {{ $lead->email }} @endif
                @if($lead->birthday) · 🎂 {{ $lead->birthday->format('M d, Y') }} @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('whatsapp.open_lead', $lead->id) }}" class="btn-success text-xs py-2 px-3.5">
                <i data-lucide="message-circle" class="w-4 h-4"></i> Open WhatsApp Chat
            </a>
            @if(!in_array($lead->status, ['dnc', 'deal_won'], true))
                <a href="{{ route('meetings.create', ['lead_id' => $lead->id]) }}" class="btn-primary text-xs py-2 px-3.5">
                    <i data-lucide="calendar-plus" class="w-4 h-4"></i> Book Meeting
                </a>
                <a href="{{ route('deals.create', ['lead_id' => $lead->id]) }}" class="btn-secondary text-xs py-2 px-3.5">
                    <i data-lucide="badge-dollar-sign" class="w-4 h-4 text-emerald-500"></i> Submit Deal
                </a>
            @endif
            <a href="{{ route('leads.edit', $lead->id) }}" class="btn-secondary text-xs py-2 px-3">Edit</a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left Info + Status Update + Documents -->
        <div class="lg:col-span-4 space-y-5">
            <div class="crm-card p-5 space-y-3 text-xs">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Lead Details</h3>
                <div class="grid grid-cols-2 gap-2.5">
                    <div><span style="color: var(--text-muted);">Assigned Sales Person</span><div class="font-bold mt-0.5">{{ $lead->assignedSalesPerson?->name ?? 'Unassigned Pool' }}</div></div>
                    <div><span style="color: var(--text-muted);">City / Area</span><div class="font-bold mt-0.5">{{ trim(($lead->city ?? '') . ' ' . ($lead->location ?? '')) ?: '—' }}</div></div>
                    <div><span style="color: var(--text-muted);">Website</span><div class="font-bold mt-0.5 truncate">{{ $lead->website ?: '—' }}</div></div>
                    <div><span style="color: var(--text-muted);">Industry</span><div class="font-bold mt-0.5">{{ $lead->industry ?: '—' }}</div></div>
                </div>
                @if($lead->notes)
                    <div class="pt-2.5 border-t crm-border">
                        <span style="color: var(--text-muted);">Notes</span>
                        <p class="mt-1 whitespace-pre-line" style="color: var(--text-primary);">{{ $lead->notes }}</p>
                    </div>
                @endif
            </div>

            <!-- Update Status Form -->
            @if(!in_array($lead->status, ['dnc', 'deal_won'], true) || auth()->user()->isAdmin())
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-3" style="color: var(--text-primary);">Update Pipeline Status</h3>
                <form method="POST" action="{{ route('leads.status', $lead->id) }}" class="space-y-3">
                    @csrf
                    <select name="status" class="crm-select text-xs">
                        @foreach(['new','contacted','meeting_scheduled','meeting_completed','interested','follow_up_required','demo_requested','demo_scheduled','proposal_requested','proposal_sent','negotiation','deal_lost','not_interested'] as $st)
                            <option value="{{ $st }}" {{ $lead->status === $st ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $st)) }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="notes" placeholder="Optional note..." class="crm-input text-xs">
                    <button type="submit" class="btn-primary w-full text-xs py-2 cursor-pointer">Update Status</button>
                </form>
                <p class="text-[11px] mt-2" style="color: var(--text-muted);">Note: A lead becomes <strong>Deal Won</strong> automatically once you submit a Deal and attach the Client Payment Receipt.</p>
            </div>
            @endif

            <!-- Documents -->
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-3" style="color: var(--text-primary);">Proposals &amp; Documents ({{ $lead->documents->count() }})</h3>
                <form method="POST" action="{{ route('leads.documents.store', $lead->id) }}" enctype="multipart/form-data" class="space-y-2 mb-4">
                    @csrf
                    <input type="file" name="document" required class="crm-input text-xs py-1.5">
                    <div class="flex gap-2">
                        <select name="category" class="crm-select text-xs flex-1">
                            <option value="proposal">Proposal</option>
                            <option value="quotation">Quotation / Invoice</option>
                            <option value="contract">Contract</option>
                            <option value="other">Other</option>
                        </select>
                        <button type="submit" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">Upload</button>
                    </div>
                </form>
                <div class="space-y-2">
                    @forelse($lead->documents as $doc)
                        <div class="flex items-center justify-between gap-2 p-2 rounded-lg border crm-border text-xs">
                            <a href="{{ route('documents.download', $doc->id) }}" class="truncate font-semibold text-[#365CF5] hover:underline">{{ $doc->original_name }}</a>
                            <span class="crm-badge badge-slate text-[10px]">{{ ucfirst($doc->category) }}</span>
                        </div>
                    @empty
                        <p class="text-xs" style="color: var(--text-muted);">No documents uploaded yet.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Right: Activity Log + Meetings + Deals -->
        <div class="lg:col-span-8 space-y-5">
            <!-- Log Call / WhatsApp / Email Activity -->
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-3" style="color: var(--text-primary);">Log Call, WhatsApp or Email Activity</h3>
                <form method="POST" action="{{ route('leads.activity', $lead->id) }}" class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <select name="activity_type" required class="crm-select text-xs">
                            <option value="call">Phone Call</option>
                            <option value="whatsapp">WhatsApp Follow-up</option>
                            <option value="email">Email Sent</option>
                            <option value="note">Internal Note</option>
                        </select>
                        <input type="text" name="outcome" placeholder="Outcome (e.g. Interested, Sent Proposal)" class="crm-input text-xs">
                    </div>
                    <textarea name="notes" rows="2" required placeholder="Summary of conversation..." class="crm-input text-xs"></textarea>
                    <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Save Activity Log</button>
                </form>
            </div>

            <!-- Meetings -->
            <div class="crm-card p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Meetings ({{ $lead->meetings->count() }})</h3>
                    @if(!in_array($lead->status, ['dnc', 'deal_won'], true))
                        <a href="{{ route('meetings.followup.create', $lead->id) }}" class="text-xs font-semibold text-[#365CF5] hover:underline">+ Book Follow-up</a>
                    @endif
                </div>
                <div class="space-y-2.5">
                    @forelse($lead->meetings as $m)
                        <a href="{{ route('meetings.show', $m->id) }}" class="block p-3 rounded-xl border crm-border hover:border-[#365CF5]/50">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-sm" style="color: var(--text-primary);">{{ $m->title }}</span>
                                <span class="crm-badge {{ $m->meeting_mode === 'physical' ? 'badge-amber' : 'badge-blue' }} text-[10px]">
                                    {{ ucfirst($m->meeting_mode) }} · {{ ucfirst($m->status) }}
                                </span>
                            </div>
                            <div class="text-xs mt-1" style="color: var(--text-muted);">
                                {{ $m->scheduled_start_utc?->copy()->timezone('Asia/Karachi')->format('D, M d, Y h:i A') }} PKT · Head: {{ $m->salesHead?->name ?? 'N/A' }}
                            </div>
                        </a>
                    @empty
                        <p class="text-xs" style="color: var(--text-muted);">No meetings booked for this lead yet.</p>
                    @endforelse
                </div>
            </div>

            <!-- Deals -->
            <div class="crm-card p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Deals ({{ $lead->dealClosureRequests->count() }})</h3>
                    @if(!in_array($lead->status, ['dnc', 'deal_won'], true))
                        <a href="{{ route('deals.create', ['lead_id' => $lead->id]) }}" class="text-xs font-semibold text-emerald-600 hover:underline">+ Submit Deal</a>
                    @endif
                </div>
                <div class="space-y-2.5">
                    @forelse($lead->dealClosureRequests as $deal)
                        <a href="{{ route('deals.show', $deal->id) }}" class="block p-3 rounded-xl border crm-border hover:border-emerald-500/50">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-sm" style="color: var(--text-primary);">{{ $deal->deal_title }}</span>
                                <span class="crm-badge {{ $deal->isWon() ? 'badge-emerald' : 'badge-amber' }} text-[10px]">
                                    {{ $deal->isWon() ? 'Deal Won' : 'Awaiting Payment Receipt' }}
                                </span>
                            </div>
                            <div class="text-xs mt-1" style="color: var(--text-muted);">
                                {{ $deal->currency }} {{ number_format($deal->deal_amount, 0) }} · {{ $deal->service?->name ?? $deal->services_sold }}
                            </div>
                        </a>
                    @empty
                        <p class="text-xs" style="color: var(--text-muted);">No deals submitted yet.</p>
                    @endforelse
                </div>
            </div>

            <!-- Activity Timeline -->
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-3" style="color: var(--text-primary);">Contact Activity Timeline</h3>
                <div class="space-y-3">
                    @forelse($lead->contactActivities->sortByDesc('contact_date') as $act)
                        <div class="p-3 rounded-xl border crm-border text-xs">
                            <div class="flex items-center justify-between">
                                <span class="font-bold uppercase text-[10px] text-[#365CF5]">{{ ucfirst($act->activity_type) }} {{ $act->outcome ? '· ' . $act->outcome : '' }}</span>
                                <span style="color: var(--text-muted);">{{ $act->user?->name }} · {{ $act->contact_date?->copy()->timezone('Asia/Karachi')->format('M d, h:i A') }}</span>
                            </div>
                            <p class="mt-1.5" style="color: var(--text-primary);">{{ $act->notes }}</p>
                        </div>
                    @empty
                        <p class="text-xs" style="color: var(--text-muted);">No activities logged yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
