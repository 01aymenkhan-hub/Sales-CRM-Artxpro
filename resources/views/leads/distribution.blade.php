@extends('layouts.app')

@section('title', 'Paid Ads & Lead Distribution')
@section('header_title', 'Paid Ads & Unassigned Lead Distribution')
@section('header_subtitle', 'Track Facebook, Instagram, Google Ads & CSV leads — split equally or assign to a specific Sales Person')

@section('content')
<div class="space-y-6">
    <!-- Live Unassigned Pool Breakdown by Source -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <a href="{{ route('leads.distribution') }}"
           class="crm-card p-4 transition-all {{ !$activeSource ? 'ring-2 ring-[#365CF5]' : 'hover:border-[#365CF5]/50' }}">
            <div class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">All Unassigned</div>
            <div class="font-display font-extrabold text-2xl mt-1" style="color: var(--text-primary);">{{ $sourceSummary->sum('unassigned_count') }}</div>
            <div class="text-[10px] mt-1" style="color: var(--text-muted);">Today: {{ $sourceSummary->sum('today_count') }}</div>
        </a>
        @foreach($sourceSummary->filter(fn($s) => ($s['unassigned_count'] ?? 0) > 0 || ($s['total_count'] ?? 0) > 0)->take(5) as $srcItem)
            <a href="{{ route('leads.distribution', ['source' => $srcItem['source']]) }}"
               class="crm-card p-4 transition-all {{ $activeSource === $srcItem['source'] ? 'ring-2 ring-[#365CF5]' : 'hover:border-[#365CF5]/50' }}">
                <div class="text-[11px] font-bold uppercase tracking-wider truncate" style="color: var(--text-muted);">{{ $srcItem['source'] }}</div>
                <div class="font-display font-extrabold text-2xl mt-1 text-[#365CF5]">{{ $srcItem['unassigned_count'] }}</div>
                <div class="text-[10px] mt-1" style="color: var(--text-muted);">Total: {{ $srcItem['total_count'] }} · Today: {{ $srcItem['today_count'] }}</div>
            </a>
        @endforeach
    </div>

    <!-- Main Distribution Actions Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- 1-Click Equal Split -->
        <div class="crm-card p-5 lg:col-span-6">
            <div class="flex items-center gap-2.5 mb-3">
                <span class="w-9 h-9 rounded-xl bg-[#365CF5]/15 text-[#365CF5] flex items-center justify-center">
                    <i data-lucide="split" class="w-4 h-4"></i>
                </span>
                <div>
                    <h2 class="font-display font-bold text-sm" style="color: var(--text-primary);">1-Click Equal / Round-Robin Split</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Distributes selected leads (or all unassigned leads in current filter) evenly</p>
                </div>
            </div>

            <form method="POST" action="{{ route('leads.distribution.equal') }}" id="equal-split-form" class="space-y-3">
                @csrf
                @if($activeSource)
                    <input type="hidden" name="source_filter" value="{{ $activeSource }}">
                @endif
                <div id="equal-selected-inputs"></div>

                <div>
                    <label class="crm-label">Select Sales Persons to Split Across</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach($salesPersons as $rep)
                            <label class="flex items-center justify-between gap-2 p-2.5 rounded-xl border crm-border cursor-pointer hover:border-[#365CF5]/50">
                                <span class="inline-flex items-center gap-2 text-xs font-semibold" style="color: var(--text-primary);">
                                    <input type="checkbox" name="sales_person_ids[]" value="{{ $rep->id }}" checked class="rounded border-slate-300 text-[#365CF5]">
                                    {{ $rep->name }}
                                </span>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800" style="color: var(--text-muted);">
                                    {{ $rep->active_leads_count }} active
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <button type="submit" onclick="syncSelectedLeads('equal-selected-inputs')" class="btn-primary text-xs py-2.5 px-4 cursor-pointer">
                    <i data-lucide="shuffle" class="w-4 h-4"></i>
                    Split Equally (<span class="selected-count-label">All Unassigned</span>)
                </button>
            </form>
        </div>

        <!-- Specific Assignment -->
        <div class="crm-card p-5 lg:col-span-6">
            <div class="flex items-center gap-2.5 mb-3">
                <span class="w-9 h-9 rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                    <i data-lucide="user-check" class="w-4 h-4"></i>
                </span>
                <div>
                    <h2 class="font-display font-bold text-sm" style="color: var(--text-primary);">Assign Specifically to a Sales Person</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Check high-priority Google/FB Ads leads below &amp; handpick who handles them</p>
                </div>
            </div>

            <form method="POST" action="{{ route('leads.distribution.specific') }}" id="specific-assign-form" class="space-y-3">
                @csrf
                <div id="specific-selected-inputs"></div>

                <div>
                    <label class="crm-label">Target Sales Person</label>
                    <select name="sales_person_id" required class="crm-select">
                        <option value="">-- Choose Sales Person --</option>
                        @foreach($salesPersons as $rep)
                            <option value="{{ $rep->id }}">{{ $rep->name }} ({{ $rep->active_leads_count }} active leads)</option>
                        @endforeach
                    </select>
                </div>

                <button type="submit" onclick="return prepareSpecificAssign()" class="btn-success text-xs py-2.5 px-4 cursor-pointer">
                    <i data-lucide="send" class="w-4 h-4"></i>
                    Assign Checked Leads (<span id="specific-count-label">0</span>)
                </button>
            </form>
        </div>
    </div>

    <!-- Unassigned Leads Queue Table -->
    <div class="crm-card overflow-hidden">
        <div class="p-5 border-b crm-border flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">
                    Unassigned Leads Queue
                    @if($activeSource)
                        <span class="crm-badge badge-blue ml-1">{{ $activeSource }}</span>
                    @endif
                </h2>
                <p class="text-xs" style="color: var(--text-muted);">Check rows to assign specifically or split selected subset equally</p>
            </div>
            <button type="button" onclick="document.getElementById('simulate-ad-panel').classList.toggle('hidden')" class="btn-secondary text-xs py-2 px-3 cursor-pointer">
                <i data-lucide="zap" class="w-3.5 h-3.5 text-amber-500"></i> Simulate Incoming Paid Ad Lead
            </button>
        </div>

        <!-- Collapsible Test Simulator -->
        <div id="simulate-ad-panel" class="hidden p-5 border-b crm-border bg-amber-50/60 dark:bg-amber-950/20">
            <form method="POST" action="{{ route('leads.distribution.simulate') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                @csrf
                <div>
                    <label class="crm-label">Ad Platform</label>
                    <select name="provider" class="crm-select text-xs">
                        <option value="meta_ads">Meta Lead Ads (FB / IG)</option>
                        <option value="google_ads">Google Ads Lead Form</option>
                        <option value="generic_webhook">Website / Landing Page</option>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Source Label</label>
                    <select name="source_of_lead" class="crm-select text-xs">
                        <option value="Facebook Ads">Facebook Ads</option>
                        <option value="Instagram Ads">Instagram Ads</option>
                        <option value="Google Ads">Google Ads</option>
                        <option value="Website">Website</option>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Company Name *</label>
                    <input type="text" name="business_name" required placeholder="e.g. Nexus Solar Pvt Ltd" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Lead Name *</label>
                    <input type="text" name="client_name" required placeholder="e.g. Tariq Mahmood" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Contact Number *</label>
                    <input type="text" name="phone" required placeholder="+923009988776" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Email (Optional)</label>
                    <input type="email" name="email" placeholder="tariq@nexussolar.pk" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Campaign Name</label>
                    <input type="text" name="campaign_name" placeholder="Q1 Website Dev Campaign" class="crm-input text-xs">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn-primary w-full text-xs py-2 cursor-pointer">Inject Into Pool</button>
                </div>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th class="w-10"><input type="checkbox" id="check-all-leads" onchange="toggleAllLeads(this)" class="rounded border-slate-300 text-[#365CF5]"></th>
                        <th>Company &amp; Contact</th>
                        <th>Phone &amp; Email</th>
                        <th>Lead Source</th>
                        <th>Campaign</th>
                        <th>Received (PKT)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($unassignedLeads as $lead)
                        <tr>
                            <td>
                                <input type="checkbox" value="{{ $lead->id }}" class="pool-lead-cb rounded border-slate-300 text-[#365CF5]" onchange="updateSelectionCount()">
                            </td>
                            <td>
                                <a href="{{ route('leads.show', $lead->id) }}" class="font-bold text-sm hover:text-[#365CF5]" style="color: var(--text-primary);">
                                    {{ $lead->business_name }}
                                </a>
                                <div class="text-xs" style="color: var(--text-muted);">{{ $lead->client_name }} {{ $lead->designation ? '· ' . $lead->designation : '' }}</div>
                            </td>
                            <td>
                                <div class="text-xs font-semibold" style="color: var(--text-primary);">{{ $lead->phone }}</div>
                                @if($lead->email)
                                    <div class="text-[11px]" style="color: var(--text-muted);">{{ $lead->email }}</div>
                                @endif
                            </td>
                            <td>
                                <span class="crm-badge badge-blue">{{ $lead->source_of_lead ?: 'Manual' }}</span>
                            </td>
                            <td class="text-xs" style="color: var(--text-secondary);">{{ $lead->ad_campaign_name ?: '—' }}</td>
                            <td class="text-xs" style="color: var(--text-muted);">{{ $lead->created_at->copy()->timezone('Asia/Karachi')->format('M d, h:i A') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-10 text-sm" style="color: var(--text-muted);">
                                All caught up! No unassigned leads waiting in this queue.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($unassignedLeads->hasPages())
            <div class="p-4 border-t crm-border">{{ $unassignedLeads->links() }}</div>
        @endif
    </div>

    <!-- Paid Ads Webhook Endpoints Card -->
    <div class="crm-card p-5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <div>
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Live Paid Ads Webhook Endpoints</h3>
                <p class="text-xs" style="color: var(--text-muted);">Configure verify tokens &amp; secrets in <a href="{{ route('integrations.index') }}" class="text-[#365CF5] hover:underline">Integrations</a></p>
            </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            @foreach($adSources as $src)
                @php
                    $endpoint = match($src->provider) {
                        'meta_ads' => url('/webhooks/leads/meta'),
                        'google_ads' => url('/webhooks/leads/google'),
                        default => url('/webhooks/leads/generic'),
                    };
                @endphp
                <div class="p-3.5 rounded-xl border crm-border">
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="font-bold text-xs" style="color: var(--text-primary);">{{ $src->display_name }}</span>
                        <span class="crm-badge {{ $src->is_active ? 'badge-emerald' : 'badge-slate' }} text-[10px]">{{ $src->is_active ? 'Active' : 'Paused' }}</span>
                    </div>
                    <code class="block text-[11px] p-2 rounded-lg bg-slate-100 dark:bg-slate-900 break-all" style="color: var(--text-secondary);">{{ $endpoint }}</code>
                    <div class="text-[11px] mt-1.5" style="color: var(--text-muted);">Total Ingested: <strong>{{ $src->total_leads_ingested }}</strong></div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function getCheckedLeadIds() {
    return Array.from(document.querySelectorAll('.pool-lead-cb:checked')).map(cb => cb.value);
}
function toggleAllLeads(master) {
    document.querySelectorAll('.pool-lead-cb').forEach(cb => cb.checked = master.checked);
    updateSelectionCount();
}
function updateSelectionCount() {
    const count = getCheckedLeadIds().length;
    document.getElementById('specific-count-label').textContent = count;
    document.querySelectorAll('.selected-count-label').forEach(el => {
        el.textContent = count > 0 ? `${count} Selected` : 'All Unassigned';
    });
}
function syncSelectedLeads(containerId) {
    const container = document.getElementById(containerId);
    container.innerHTML = '';
    getCheckedLeadIds().forEach(id => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'lead_ids[]';
        input.value = id;
        container.appendChild(input);
    });
}
function prepareSpecificAssign() {
    const ids = getCheckedLeadIds();
    if (ids.length === 0) {
        alert('Please check at least one lead from the Unassigned Queue first.');
        return false;
    }
    syncSelectedLeads('specific-selected-inputs');
    return true;
}
</script>
@endpush
