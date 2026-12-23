@extends('layouts.app')

@section('title', 'Daily EOD Sales Reports')
@section('header_title', 'Daily EOD Sales Reports (6:30 PM PKT)')
@section('header_subtitle', 'Auto-compiled daily drafts from CRM & WhatsApp logs — review, add off-system work, submit & share to WhatsApp Group')

@section('content')
<div class="space-y-6">
    <!-- Action Hero Banner -->
    <div class="crm-card p-5 flex flex-wrap items-center justify-between gap-4 border-l-4 border-l-amber-500">
        <div>
            <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Today's Day-Shift EOD Report ({{ \Carbon\Carbon::parse($todayPkt)->format('D, M d, Y') }})</h2>
            <p class="text-xs mt-1" style="color: var(--text-muted);">
                Auto-drafted daily at <strong>6:30 PM PKT</strong> on active workdays (never auto-submitted). Leaving early or on half-day? Generate immediately below.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @if($todayReport)
                <a href="{{ route('daily_reports.show', $todayReport->id) }}" class="btn-primary text-xs py-2.5 px-4">
                    <i data-lucide="edit-3" class="w-4 h-4"></i>
                    {{ $todayReport->isSubmitted() ? "View / Share Today's Report" : "Review & Submit Today's Draft" }}
                </a>
            @endif
            <form method="POST" action="{{ route('daily_reports.generate') }}" class="inline-flex items-center gap-2">
                @csrf
                <input type="date" name="report_date" value="{{ $todayPkt }}" class="crm-input text-xs py-2 w-auto">
                <button type="submit" class="btn-secondary text-xs py-2.5 px-3.5 cursor-pointer">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-amber-500"></i>
                    {{ $todayReport ? 'Refresh From Logs' : 'Generate Report Now' }}
                </button>
            </form>
        </div>
    </div>

    <!-- Sales Head Filters -->
    @if(auth()->user()->isAdmin())
    <div class="crm-card p-4">
        <form method="GET" action="{{ route('daily_reports.index') }}" class="flex flex-wrap items-center gap-3">
            <select name="user_id" class="crm-select text-xs w-auto min-w-[180px]">
                <option value="">All Sales Persons</option>
                @foreach($salesPersons as $sp)
                    <option value="{{ $sp->id }}" {{ (int) request('user_id') === (int) $sp->id ? 'selected' : '' }}>{{ $sp->name }}</option>
                @endforeach
            </select>
            <select name="status" class="crm-select text-xs w-auto min-w-[140px]">
                <option value="">All Statuses</option>
                <option value="submitted" {{ request('status') === 'submitted' ? 'selected' : '' }}>Submitted</option>
                <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>Pending Draft</option>
            </select>
            <input type="date" name="date" value="{{ request('date') }}" class="crm-input text-xs w-auto">
            <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Filter</button>
            <a href="{{ route('daily_reports.index') }}" class="btn-secondary text-xs py-2 px-3">Reset</a>
        </form>
    </div>
    @endif

    <!-- Reports History Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Date (PKT)</th>
                        @if(auth()->user()->isAdmin())
                            <th>Sales Person</th>
                        @endif
                        <th>Status</th>
                        <th class="text-right">Calls</th>
                        <th class="text-right">WA Followups</th>
                        <th class="text-right">Meetings (Sch / Done)</th>
                        <th class="text-right">Proposals</th>
                        <th class="text-right">LinkedIn</th>
                        <th>WhatsApp Group</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($reports as $r)
                        @php $m = $r->metrics ?? []; @endphp
                        <tr>
                            <td class="font-bold text-sm" style="color: var(--text-primary);">
                                {{ $r->report_date->format('D, M d, Y') }}
                                <div class="text-[10px] font-normal" style="color: var(--text-muted);">
                                    {{ $r->generation_trigger === 'scheduled_eod' ? 'Auto 6:30 PM' : 'Manual Trigger' }}
                                </div>
                            </td>
                            @if(auth()->user()->isAdmin())
                                <td class="font-semibold text-sm">{{ $r->user?->name }}</td>
                            @endif
                            <td>
                                <span class="crm-badge {{ $r->isSubmitted() ? 'badge-emerald' : 'badge-amber' }}">
                                    {{ $r->isSubmitted() ? 'Submitted' : 'Draft Pending' }}
                                </span>
                            </td>
                            <td class="text-right font-semibold">{{ $m['calls'] ?? 0 }}</td>
                            <td class="text-right font-semibold">{{ $m['whatsapp_followups'] ?? 0 }}</td>
                            <td class="text-right font-semibold">{{ $m['meetings_scheduled'] ?? 0 }} / {{ $m['meetings_attended'] ?? 0 }}</td>
                            <td class="text-right font-semibold">{{ $m['proposals'] ?? 0 }}</td>
                            <td class="text-right font-semibold">{{ ($m['linkedin_followups'] ?? 0) + ($m['linkedin_connections'] ?? 0) }}</td>
                            <td>
                                @if($r->whatsapp_shared_at)
                                    <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">✓ Shared</span>
                                @else
                                    <span class="text-xs" style="color: var(--text-muted);">Not Shared</span>
                                @endif
                            </td>
                            <td class="text-right">
                                <a href="{{ route('daily_reports.show', $r->id) }}" class="btn-primary text-xs py-1.5 px-3">
                                    {{ $r->isSubmitted() ? 'View / Share' : 'Edit & Submit' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()->isAdmin() ? 10 : 9 }}" class="text-center py-10 text-sm" style="color: var(--text-muted);">
                                No daily reports recorded yet. Click <strong>"Generate Report Now"</strong> to compile today's report from your CRM logs!
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($reports->hasPages())
            <div class="p-4 border-t crm-border">{{ $reports->links() }}</div>
        @endif
    </div>
</div>
@endsection
