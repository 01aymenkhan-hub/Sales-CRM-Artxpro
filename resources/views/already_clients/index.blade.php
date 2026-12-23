@extends('layouts.app')

@section('title', 'Already Clients Registry')
@section('header_title', 'Official Already Clients Registry')
@section('header_subtitle', 'Admin-approved closed accounts permanently shielded from duplicate outreach or re-import')

@section('content')
@php
    $viewer = auth()->user();
    $canSeeCompanyFinancials = $viewer->isAdmin();
    $isCloserViewer = $viewer->isCloser();
@endphp
<div class="space-y-6 animate-fade-up">
    <!-- Top Revenue Banner & Search -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-center">
        <div class="crm-card p-5 lg:col-span-4 bg-gradient-to-br from-[#0F1A38] to-[#0F766E] text-white border-0">
            @if($totalApprovedRevenue !== null)
                <span class="text-[11px] font-bold uppercase tracking-widest text-teal-200">{{ $canSeeCompanyFinancials ? 'Total Approved Client Value' : 'Your Approved Client Value' }}</span>
                <div class="font-display font-extrabold text-3xl mt-1" data-countup="{{ $totalApprovedRevenue }}" data-prefix="$" data-decimals="2">${{ number_format($totalApprovedRevenue, 2) }}</div>
            @else
                <span class="text-[11px] font-bold uppercase tracking-widest text-teal-200">Active Client Suppression</span>
                <div class="font-display font-extrabold text-3xl mt-1">{{ $clients->total() }} Protected</div>
            @endif
            <span class="text-xs text-teal-100/85 mt-1 block">{{ $clients->total() }} Official Active Clients</span>
        </div>

        <div class="crm-card p-5 lg:col-span-8">
            <form method="GET" action="{{ route('already_clients.index') }}" class="flex flex-wrap items-center gap-3">
                <div class="relative w-full sm:w-auto sm:flex-1 sm:min-w-[220px]">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"><i data-lucide="search" class="w-4 h-4"></i></span>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Search client business or phone..." class="crm-input !pl-9 text-xs py-2.5">
                </div>
                <button type="submit" class="btn-primary text-xs py-2.5">Search Registry</button>
                @if(request()->filled('search'))
                    <a href="{{ route('already_clients.index') }}" class="btn-secondary text-xs py-2.5">Reset</a>
                @endif
            </form>
        </div>
    </div>

    <!-- Clients Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Official Client</th>
                        <th>Status / Contact</th>
                        @if($canSeeCompanyFinancials || $isCloserViewer)
                            <th>Approved Deal Value</th>
                        @endif
                        <th>Approved By</th>
                        <th>Approval Date</th>
                        @if($canSeeCompanyFinancials || $isCloserViewer)
                            <th class="text-right">Details</th>
                        @endif
                    </tr>
                </thead>
                <tbody data-mobile-load-more="4">
                    @forelse($clients as $client)
                        @php
                            $canOpenRecord = $canSeeCompanyFinancials || ($isCloserViewer && (
                                (int) ($client->dealClosureRequest?->closer_id ?? 0) === (int) $viewer->id
                                || (int) ($client->lead?->assigned_closer_id ?? 0) === (int) $viewer->id
                            ));
                        @endphp
                        <tr>
                            <td>
                                @if($canOpenRecord)
                                    <a href="{{ route('already_clients.show', $client->id) }}" class="font-display font-bold text-sm hover:text-[#365CF5] block">{{ $client->business_name }}</a>
                                    <span class="text-xs" style="color: var(--text-muted);">{{ $client->client_name ?: 'Primary Account' }}</span>
                                @else
                                    <span class="font-display font-bold text-sm block">{{ $client->business_name }}</span>
                                    <span class="text-xs" style="color: var(--text-muted);">Protected Active Client</span>
                                @endif
                            </td>
                            <td>
                                @if($canOpenRecord)
                                    <div class="font-mono text-xs font-medium">{{ $client->phone }}</div>
                                    @if($client->email)<div class="text-xs" style="color: var(--text-muted);">{{ $client->email }}</div>@endif
                                @else
                                    <span class="crm-badge badge-emerald">Active Client — Do Not Re-Pitch</span>
                                @endif
                            </td>
                            @if($canSeeCompanyFinancials || $isCloserViewer)
                                <td class="font-display font-extrabold text-sm text-emerald-600 dark:text-emerald-400">
                                    @if($canOpenRecord)
                                        {{ $client->currency }} {{ number_format($client->approved_deal_amount, 2) }}
                                    @else
                                        <span class="text-xs font-normal" style="color: var(--text-muted);">Restricted</span>
                                    @endif
                                </td>
                            @endif
                            <td class="text-xs font-medium"><x-user-name :user="$client->approvedByUser" role="admin" size="xs" fallback="Admin" /></td>
                            <td class="text-xs" style="color: var(--text-muted);">{{ $client->approved_at?->format('M d, Y') }}</td>
                            @if($canSeeCompanyFinancials || $isCloserViewer)
                                <td class="text-right">
                                    @if($canOpenRecord)
                                        <a href="{{ route('already_clients.show', $client->id) }}" class="btn-secondary text-xs py-1 px-3">View Record</a>
                                    @else
                                        <span class="text-xs" style="color: var(--text-muted);">—</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ ($canSeeCompanyFinancials || $isCloserViewer) ? 6 : 4 }}" class="text-center py-12 text-sm" style="color: var(--text-muted);">No approved clients in the registry yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($clients->hasPages())
            <div class="p-4 border-t crm-border">{{ $clients->links() }}</div>
        @endif
    </div>
</div>
@endsection
