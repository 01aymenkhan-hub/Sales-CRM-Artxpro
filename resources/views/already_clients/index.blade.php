@extends('layouts.app')

@section('title', 'Already Clients')
@section('header_title', 'Already Clients Portfolio')
@section('header_subtitle', 'Strict Owner-Only Protection — Only the owning Sales Person can approach their client for another service')

@section('content')
<div class="space-y-6">
    <div class="crm-card p-5 flex flex-wrap items-center justify-between gap-4 border-l-4 border-l-emerald-500">
        <div>
            <div class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">
                {{ auth()->user()->isAdmin() ? 'Total Portfolio Revenue (All Clients)' : 'My Clients Lifetime Revenue' }}
            </div>
            <div class="font-display font-extrabold text-2xl mt-1 text-emerald-600 dark:text-emerald-400">
                {{ $currency }} {{ number_format($totalApprovedRevenue, 0) }}
            </div>
        </div>

        <form method="GET" action="{{ route('already_clients.index') }}" class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search company, client, phone..." class="crm-input text-xs flex-1 sm:w-64 h-9 py-2">
            <button type="submit" class="btn-primary text-xs py-2 px-4 h-9 cursor-pointer flex-shrink-0">Search</button>
        </form>
    </div>

    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Company &amp; Contact</th>
                        <th>Exclusive Owner</th>
                        <th>Active Services / Projects</th>
                        <th class="text-right">Lifetime Value</th>
                        <th>Client Since</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($clients as $client)
                        <tr>
                            <td>
                                <a href="{{ route('already_clients.show', $client->id) }}" class="font-bold text-sm hover:text-[#365CF5]" style="color: var(--text-primary);">
                                    {{ $client->business_name }}
                                </a>
                                <div class="text-xs" style="color: var(--text-muted);">{{ $client->client_name }} · {{ $client->phone }}</div>
                            </td>
                            <td>
                                <span class="crm-badge badge-blue">{{ $client->owner?->name ?? 'Unassigned' }}</span>
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-1">
                                    @forelse($client->projects as $proj)
                                        <a href="{{ route('projects.show', $proj->id) }}" class="crm-badge badge-emerald text-[10px]">
                                            {{ $proj->service?->name ?? $proj->project_title }}
                                        </a>
                                    @empty
                                        <span class="text-xs" style="color: var(--text-muted);">—</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="text-right font-bold text-emerald-600 dark:text-emerald-400">
                                {{ $currency }} {{ number_format((float) $client->approved_deal_amount, 0) }}
                            </td>
                            <td class="text-xs" style="color: var(--text-muted);">
                                {{ $client->approved_at?->format('M d, Y') ?? '—' }}
                            </td>
                            <td class="text-right">
                                <a href="{{ route('already_clients.show', $client->id) }}" class="btn-primary text-xs py-1.5 px-3">
                                    Open &amp; Cross-Sell
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-10 text-sm" style="color: var(--text-muted);">
                                No Already Clients yet. Closed deals with verified Client Payment Receipts automatically register here!
                            </td>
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
