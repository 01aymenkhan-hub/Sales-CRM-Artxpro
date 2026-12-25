@extends('layouts.app')

@section('title', 'Leads & Prospects')
@section('header_title', 'Leads & Prospects')
@section('header_subtitle', 'Track Day-Shift leads by source, client type, status & jump straight into WhatsApp or Booking')

@section('content')
<div class="space-y-5">
    <!-- Top Actions & Filters -->
    <div class="crm-card p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="text-xs font-bold" style="color: var(--text-muted);">
                Showing {{ $leads->total() }} lead(s)
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if(auth()->user()->isAdmin())
                    <a href="{{ route('leads.distribution') }}" class="btn-secondary text-xs py-2 px-3">
                        <i data-lucide="split" class="w-3.5 h-3.5 text-sky-500"></i> Lead Distribution Pool
                    </a>
                @endif
                <a href="{{ route('leads.import') }}" class="btn-secondary text-xs py-2 px-3">
                    <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-emerald-500"></i> Import CSV / Excel
                </a>
                <a href="{{ route('leads.create') }}" class="btn-primary text-xs py-2 px-3.5">
                    <i data-lucide="user-plus" class="w-3.5 h-3.5"></i> Add New Lead
                </a>
            </div>
        </div>

        <form method="GET" action="{{ route('leads.index') }}" class="flex flex-wrap items-center gap-2.5">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search company, lead name, phone, email..." class="crm-input text-xs flex-1 min-w-[210px] h-9 py-2">

            <select name="source" class="crm-select text-xs !w-auto min-w-[130px] h-9 py-2">
                <option value="">All Sources</option>
                @foreach($sources as $src)
                    <option value="{{ $src }}" {{ request('source') === $src ? 'selected' : '' }}>{{ $src }}</option>
                @endforeach
            </select>

            <select name="status" class="crm-select text-xs !w-auto min-w-[130px] h-9 py-2">
                <option value="">All Statuses</option>
                @foreach(['new','contacted','meeting_scheduled','meeting_completed','interested','follow_up_required','proposal_sent','negotiation','closure_pending','deal_won','deal_lost','not_interested','dnc'] as $st)
                    <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $st)) }}</option>
                @endforeach
            </select>

            <select name="client_type" class="crm-select text-xs !w-auto min-w-[140px] h-9 py-2">
                <option value="">New &amp; Existing</option>
                <option value="new_client" {{ request('client_type') === 'new_client' ? 'selected' : '' }}>New Client</option>
                <option value="existing_client" {{ request('client_type') === 'existing_client' ? 'selected' : '' }}>Existing Client Upsell</option>
            </select>

            @if(auth()->user()->isAdmin())
                <select name="sales_person_id" class="crm-select text-xs !w-auto min-w-[145px] h-9 py-2">
                    <option value="">All Sales Persons</option>
                    @foreach($salesPersons as $sp)
                        <option value="{{ $sp->id }}" {{ (int) request('sales_person_id') === (int) $sp->id ? 'selected' : '' }}>{{ $sp->clean_name }}</option>
                    @endforeach
                </select>
            @endif

            <div class="flex items-center gap-2 flex-shrink-0">
                <button type="submit" class="btn-primary text-xs py-2 px-4 h-9 cursor-pointer">Filter</button>
                <a href="{{ route('leads.index') }}" class="btn-secondary text-xs py-2 px-3 h-9">Reset</a>
            </div>
        </form>
    </div>

    <!-- Leads Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Company &amp; Lead Name</th>
                        <th>Contact</th>
                        <th>Source &amp; Type</th>
                        <th>Service</th>
                        <th>Owner</th>
                        <th>Status</th>
                        <th class="text-right">Quick Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($leads as $lead)
                        <tr>
                            <td>
                                <a href="{{ route('leads.show', $lead->id) }}" class="font-bold text-sm hover:text-[#365CF5]" style="color: var(--text-primary);">
                                    {{ $lead->business_name }}
                                </a>
                                <div class="text-xs" style="color: var(--text-muted);">
                                    {{ $lead->client_name }}
                                    @if($lead->designation) · {{ $lead->designation }} @endif
                                </div>
                            </td>
                            <td>
                                <div class="inline-flex items-center gap-1.5">
                                    <span class="text-xs font-semibold" style="color: var(--text-primary);">{{ $lead->phone }}</span>
                                    @if($lead->phone)
                                        <button type="button"
                                                onclick="navigator.clipboard.writeText(@js($lead->phone)).then(() => { this.textContent = '✓'; setTimeout(() => this.textContent = 'Copy', 1400); })"
                                                class="text-[10px] font-bold px-1.5 py-0.5 rounded border crm-border hover:border-[#365CF5] hover:text-[#365CF5] transition-colors cursor-pointer"
                                                style="color: var(--text-muted);"
                                                title="Copy phone number">Copy</button>
                                    @endif
                                </div>
                                @if($lead->email)
                                    <div class="text-[11px]" style="color: var(--text-muted);">{{ $lead->email }}</div>
                                @endif
                            </td>
                            <td>
                                <span class="crm-badge badge-blue text-[10px]">{{ $lead->source_of_lead ?: 'Manual' }}</span>
                                @if($lead->client_type === 'existing_client')
                                    <span class="crm-badge badge-emerald text-[10px] ml-1">Existing Client</span>
                                @endif
                            </td>
                            <td class="text-xs" style="color: var(--text-secondary);">{{ $lead->service?->name ?? '—' }}</td>
                            <td class="text-xs font-semibold" style="color: var(--text-primary);">
                                {{ $lead->assignedSalesPerson?->name ?? ($lead->lead_pool_status === 'unassigned' ? 'Unassigned Pool' : '—') }}
                            </td>
                            <td>
                                <span class="crm-badge {{ $lead->status === 'deal_won' ? 'badge-emerald' : ($lead->status === 'dnc' || $lead->status === 'deal_lost' ? 'badge-rose' : 'badge-slate') }} text-[10px]">
                                    {{ ucwords(str_replace('_', ' ', $lead->status)) }}
                                </span>
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('whatsapp.open_lead', $lead->id) }}"
                                       class="p-1.5 rounded-lg bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 hover:bg-emerald-500/25"
                                       title="WhatsApp Chat">
                                        <i data-lucide="message-circle" class="w-4 h-4"></i>
                                    </a>
                                    <a href="{{ route('meetings.create', ['lead_id' => $lead->id]) }}"
                                       class="p-1.5 rounded-lg bg-[#365CF5]/15 text-[#365CF5] hover:bg-[#365CF5]/25"
                                       title="Book Online / Physical Meeting">
                                        <i data-lucide="calendar-plus" class="w-4 h-4"></i>
                                    </a>
                                    <a href="{{ route('leads.show', $lead->id) }}" class="btn-secondary text-xs py-1 px-2.5">View</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-10 text-sm" style="color: var(--text-muted);">No leads match your filters yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($leads->hasPages())
            <div class="p-4 border-t crm-border">{{ $leads->links() }}</div>
        @endif
    </div>
</div>
@endsection
