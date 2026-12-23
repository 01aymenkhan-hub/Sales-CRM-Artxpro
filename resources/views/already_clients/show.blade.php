@extends('layouts.app')

@section('title', 'Client Record: ' . $alreadyClient->business_name)
@section('header_title', 'Official Client Account')
@section('header_subtitle', $alreadyClient->business_name)

@section('content')
<div class="max-w-4xl mx-auto space-y-6 animate-fade-up">
    <div class="crm-card p-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b crm-border">
            <div>
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h2 class="font-display font-extrabold text-2xl">{{ $alreadyClient->business_name }}</h2>
                    <span class="crm-badge badge-emerald"><i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> Verified Official Client</span>
                </div>
                <p class="text-xs mt-1.5" style="color: var(--text-secondary);">
                    {{ $alreadyClient->client_name ?: 'Account Contact' }} · <span class="font-mono">{{ $alreadyClient->phone }}</span> {{ $alreadyClient->email ? '· ' . $alreadyClient->email : '' }}
                </p>
            </div>
            <div class="text-left sm:text-right">
                <span class="text-[11px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Approved Contract</span>
                <span class="font-display font-extrabold text-3xl text-emerald-600 dark:text-emerald-400">{{ $alreadyClient->currency }} {{ number_format($alreadyClient->approved_deal_amount, 2) }}</span>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mt-5 text-xs">
            <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Approved By</span>
                <span class="font-bold mt-1 block"><x-user-name :user="$alreadyClient->approvedByUser" role="admin" size="xs" fallback="Admin" /></span>
            </div>
            <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Approval Timestamp</span>
                <span class="font-bold mt-1 block">{{ $alreadyClient->approved_at?->format('M d, Y · g:i A') }}</span>
            </div>
            <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Website Domain</span>
                <span class="font-bold mt-1 block">{{ $alreadyClient->website_domain ?: ($alreadyClient->website ?: 'N/A') }}</span>
            </div>
        </div>

        @if($alreadyClient->notes)
            <div class="mt-4 p-4 rounded-xl crm-subtle border crm-border text-xs">
                <strong class="block mb-1">Approval Record Notes:</strong>
                <p style="color: var(--text-secondary);">{{ $alreadyClient->notes }}</p>
            </div>
        @endif

        <div class="mt-5 pt-4 border-t crm-border flex items-center justify-between">
            <a href="{{ route('already_clients.index') }}" class="btn-secondary text-xs">Back to Registry</a>
            <div class="flex items-center gap-2">
                @if($alreadyClient->deal_closure_request_id)
                    <a href="{{ route('deals.show', $alreadyClient->deal_closure_request_id) }}" class="btn-secondary text-xs">View Deal Package</a>
                @endif
                @if($alreadyClient->lead_id)
                    <a href="{{ route('leads.show', $alreadyClient->lead_id) }}" class="btn-primary text-xs">Open Full Client Profile</a>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
