@extends('layouts.app')

@section('title', 'Deal Closure Requests')
@section('header_title', 'Deal Closure Governance')
@section('header_subtitle', 'Submitted deal packages, Admin review loop & approved official clients')

@section('content')
<div class="space-y-6 animate-fade-up">
    <div class="crm-card p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <form method="GET" action="{{ route('deals.index') }}" class="flex flex-wrap items-center gap-2">
            <select name="status" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-2">
                <option value="">All Statuses</option>
                <option value="pending_admin" {{ request('status') === 'pending_admin' ? 'selected' : '' }}>Pending Admin Review</option>
                <option value="admin_returned" {{ request('status') === 'admin_returned' ? 'selected' : '' }}>Returned with Questions</option>
                <option value="resubmitted" {{ request('status') === 'resubmitted' ? 'selected' : '' }}>Resubmitted</option>
                <option value="admin_approved" {{ request('status') === 'admin_approved' ? 'selected' : '' }}>Approved (Won)</option>
            </select>
            @if(request()->filled('status'))
                <a href="{{ route('deals.index') }}" class="btn-secondary text-xs py-2">Reset</a>
            @endif
        </form>

        <a href="{{ route('deals.create') }}" class="btn-purple text-xs py-2">
            <i data-lucide="badge-dollar-sign" class="w-4 h-4"></i> Submit Deal Closure Request
        </a>
    </div>

    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Deal & Client</th>
                        <th>Closer</th>
                        <th>Value</th>
                        <th>Version</th>
                        <th>Status</th>
                        <th>Submitted</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody data-mobile-load-more="4">
                    @forelse($deals as $deal)
                        @php
                            $badge = match($deal->status) {
                                'admin_approved' => 'badge-emerald',
                                'pending_admin', 'resubmitted' => 'badge-amber',
                                'admin_returned' => 'badge-rose',
                                default => 'badge-slate',
                            };
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('deals.show', $deal->id) }}" class="font-display font-bold text-sm hover:text-[#365CF5] block">{{ $deal->deal_title }}</a>
                                <span class="text-xs" style="color: var(--text-muted);">{{ $deal->lead?->business_name }}</span>
                            </td>
                            <td class="text-xs font-medium"><x-user-name :user="$deal->closer" role="closer" size="xs" /></td>
                            <td class="font-display font-extrabold text-sm text-emerald-600 dark:text-emerald-400">
                                {{ $deal->currency }} {{ number_format($deal->deal_amount, 2) }}
                            </td>
                            <td><span class="crm-badge badge-slate">v{{ $deal->current_version }}</span></td>
                            <td><span class="crm-badge {{ $badge }}">{{ ucwords(str_replace('_', ' ', $deal->status)) }}</span></td>
                            <td class="text-xs" style="color: var(--text-muted);">{{ $deal->created_at->format('M d, Y') }}</td>
                            <td class="text-right">
                                <a href="{{ route('deals.show', $deal->id) }}" class="btn-secondary text-xs py-1 px-3">Review</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-12">
                                <i data-lucide="file-check-2" class="w-10 h-10 mx-auto text-slate-300 dark:text-slate-600 mb-2"></i>
                                <p class="text-sm font-semibold">No deal closure requests yet</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($deals->hasPages())
            <div class="p-4 border-t crm-border">{{ $deals->links() }}</div>
        @endif
    </div>
</div>
@endsection
