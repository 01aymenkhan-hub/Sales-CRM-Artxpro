@extends('layouts.app')

@section('title', $alreadyClient->business_name . ' — Already Client')
@section('header_title', $alreadyClient->business_name)
@section('header_subtitle', 'Owned exclusively by ' . ($alreadyClient->owner?->name ?? 'Sales Team') . ' · Lifetime Value: ' . $currency . ' ' . number_format((float) $alreadyClient->approved_deal_amount, 0))

@section('content')
<div class="space-y-6">
    <!-- Top Client Banner + Cross-Sell CTA -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-7 crm-card p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="crm-badge badge-emerald">Active Already Client</span>
                <span class="text-xs font-semibold" style="color: var(--text-muted);">
                    Exclusive Owner: <strong style="color: var(--text-primary);">{{ $alreadyClient->owner?->name }}</strong>
                </span>
            </div>
            <h2 class="font-display font-extrabold text-xl" style="color: var(--text-primary);">{{ $alreadyClient->business_name }}</h2>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-xs pt-2 border-t crm-border">
                <div><span style="color: var(--text-muted);">Contact Person</span><div class="font-bold mt-0.5">{{ $alreadyClient->client_name }}</div></div>
                <div><span style="color: var(--text-muted);">Phone</span><div class="font-bold mt-0.5">{{ $alreadyClient->phone }}</div></div>
                <div><span style="color: var(--text-muted);">Email</span><div class="font-bold mt-0.5 truncate">{{ $alreadyClient->email ?: '—' }}</div></div>
            </div>
        </div>

        <!-- Owner-Only Cross-Sell Box -->
        <div class="lg:col-span-5 crm-card p-5 border-2 border-[#365CF5]/30 bg-blue-50/40 dark:bg-blue-950/20">
            <h3 class="font-display font-bold text-sm flex items-center gap-1.5 text-[#365CF5]">
                <i data-lucide="sparkles" class="w-4 h-4"></i> + Approach for Another Service (Cross-Sell)
            </h3>
            <p class="text-xs mt-1 mb-3" style="color: var(--text-secondary);">
                Pitch a new service (e.g., Social Media Marketing or SEO to a Website client). Tracked separately as <strong>Existing Client Revenue</strong>!
            </p>

            @if($availableCrossSellServices->isNotEmpty())
                <form method="POST" action="{{ route('already_clients.approach', $alreadyClient->id) }}" class="space-y-2.5">
                    @csrf
                    <select name="service_id" required class="crm-select text-xs">
                        <option value="">-- Select Additional Service to Pitch --</option>
                        @foreach($availableCrossSellServices as $svc)
                            <option value="{{ $svc->id }}">{{ $svc->name }} ({{ $svc->default_delivery_type === 'recurring_retainer' ? 'Retainer' : 'Project' }})</option>
                        @endforeach
                    </select>
                    <input type="text" name="notes" placeholder="Pitch notes (optional)..." class="crm-input text-xs">
                    <button type="submit" class="btn-primary w-full text-xs py-2 cursor-pointer">
                        Open Cross-Sell Opportunity
                    </button>
                </form>
            @else
                <p class="text-xs font-semibold text-emerald-600">This client already has active projects for all listed services! Add a new service in the Services Catalog if needed.</p>
            @endif
        </div>
    </div>

    <!-- Active Projects & Delivery Workspace -->
    <div class="crm-card p-5">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Client Projects &amp; Retainers ({{ $alreadyClient->projects->count() }})</h3>
            <a href="{{ route('projects.index') }}" class="text-xs font-semibold text-[#365CF5] hover:underline">All Projects</a>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($alreadyClient->projects as $proj)
                <a href="{{ route('projects.show', $proj->id) }}" class="block p-4 rounded-xl border crm-border hover:border-[#365CF5]/60 transition-colors">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-sm" style="color: var(--text-primary);">{{ $proj->project_title }}</span>
                        <span class="crm-badge {{ $proj->status === 'active' ? 'badge-emerald' : 'badge-slate' }} text-[10px]">{{ ucfirst($proj->status) }} · {{ $proj->progress_percent }}%</span>
                    </div>
                    <div class="text-xs mt-1" style="color: var(--text-muted);">
                        {{ $proj->service?->name }} · Assigned: {{ $proj->assigned_team_member ?: 'Not Assigned' }}
                    </div>
                </a>
            @empty
                <p class="text-xs" style="color: var(--text-muted);">No delivery projects recorded yet.</p>
            @endforelse
        </div>
    </div>

    <!-- Won Deals History -->
    <div class="crm-card overflow-hidden">
        <div class="p-5 border-b crm-border">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Closed Deals History ({{ $alreadyClient->wonDeals->count() }})</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Deal Title</th>
                        <th>Service</th>
                        <th>Type</th>
                        <th class="text-right">Amount</th>
                        <th>Won Date</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($alreadyClient->wonDeals as $deal)
                        <tr>
                            <td><a href="{{ route('deals.show', $deal->id) }}" class="font-bold text-sm text-[#365CF5] hover:underline">{{ $deal->deal_title }}</a></td>
                            <td class="text-xs">{{ $deal->service?->name ?? $deal->services_sold }}</td>
                            <td>
                                <span class="crm-badge {{ $deal->client_type === 'existing_client' ? 'badge-emerald' : 'badge-blue' }} text-[10px]">
                                    {{ $deal->client_type === 'existing_client' ? 'Existing Client Upsell' : 'Initial New Client Deal' }}
                                </span>
                            </td>
                            <td class="text-right font-bold">{{ $deal->currency }} {{ number_format($deal->deal_amount, 0) }}</td>
                            <td class="text-xs" style="color: var(--text-muted);">{{ $deal->won_at?->format('M d, Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
