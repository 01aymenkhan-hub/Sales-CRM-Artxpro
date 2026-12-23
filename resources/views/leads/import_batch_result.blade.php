@extends('layouts.app')

@section('title', 'Import Result — Batch #' . $batch->id)
@section('header_title', 'Import Summary — ' . $batch->filename)
@section('header_subtitle', 'Source: ' . $batch->source_of_lead . ' · Assignment: ' . ucwords(str_replace('_', ' ', $batch->assignment_mode ?? 'self')))

@section('content')
<div class="space-y-6">
    <div class="grid grid-cols-2 md:grid-cols-6 gap-3">
        <div class="crm-card p-4"><div class="text-[11px] font-bold" style="color: var(--text-muted);">Total Rows</div><div class="font-display font-extrabold text-2xl">{{ $batch->total_rows }}</div></div>
        <div class="crm-card p-4 border-l-4 border-l-emerald-500"><div class="text-[11px] font-bold text-emerald-600">Imported</div><div class="font-display font-extrabold text-2xl text-emerald-600">{{ $batch->imported_rows }}</div></div>
        <div class="crm-card p-4"><div class="text-[11px] font-bold text-amber-600">Duplicates</div><div class="font-display font-extrabold text-2xl">{{ $batch->duplicate_rows }}</div></div>
        <div class="crm-card p-4"><div class="text-[11px] font-bold text-rose-600">DNC Blocked</div><div class="font-display font-extrabold text-2xl">{{ $batch->dnc_blocked_rows }}</div></div>
        <div class="crm-card p-4"><div class="text-[11px] font-bold text-sky-600">Already Client</div><div class="font-display font-extrabold text-2xl">{{ $batch->already_client_blocked_rows }}</div></div>
        <div class="crm-card p-4"><div class="text-[11px] font-bold text-rose-600">Invalid Rows</div><div class="font-display font-extrabold text-2xl">{{ $batch->error_rows }}</div></div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex gap-2">
            <a href="{{ route('leads.index') }}" class="btn-primary text-xs py-2 px-4">View Imported Leads</a>
            @if(auth()->user()->isAdmin() && $batch->assignment_mode === 'pool')
                <a href="{{ route('leads.distribution') }}" class="btn-success text-xs py-2 px-4">Distribute Pool Leads</a>
            @endif
        </div>
        @if($batch->total_rows > $batch->imported_rows)
            <a href="{{ route('leads.import.errors', $batch->id) }}" class="btn-secondary text-xs py-2 px-4">
                <i data-lucide="download" class="w-3.5 h-3.5"></i> Download Issues CSV
            </a>
        @endif
    </div>

    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Row #</th>
                        <th>Company Name</th>
                        <th>Contact Number</th>
                        <th>Status</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td class="font-mono text-xs">#{{ $row->row_index }}</td>
                            <td class="font-semibold text-sm">{{ $row->business_name ?: '—' }}</td>
                            <td class="text-xs">{{ $row->phone ?: '—' }}</td>
                            <td>
                                <span class="crm-badge {{ $row->status === 'imported' ? 'badge-emerald' : ($row->status === 'duplicate' ? 'badge-amber' : 'badge-rose') }} text-[10px]">
                                    {{ ucwords(str_replace('_', ' ', $row->status)) }}
                                </span>
                            </td>
                            <td class="text-xs" style="color: var(--text-secondary);">
                                @if($row->status === 'imported' && $row->lead_id)
                                    <a href="{{ route('leads.show', $row->lead_id) }}" class="text-[#365CF5] font-semibold hover:underline">Open Lead →</a>
                                @else
                                    {{ $row->failure_reason }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())
            <div class="p-4 border-t crm-border">{{ $rows->links() }}</div>
        @endif
    </div>
</div>
@endsection
