@extends('layouts.app')

@section('title', 'Import Summary #' . $batch->id)
@section('header_title', 'Import Batch Summary #' . $batch->id)
@section('header_subtitle', $batch->filename . ($batch->selected_sheet ? ' · Sheet: ' . $batch->selected_sheet : ''))

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Top Summary Actions -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-2 flex-wrap">
            <span class="crm-badge badge-purple">{{ $batch->file_format ?: 'CSV' }}</span>
            @if($batch->selected_sheet)
                <span class="crm-badge badge-slate">Sheet: {{ $batch->selected_sheet }}</span>
            @endif
            @if($batch->source_of_lead)
                <span class="crm-badge badge-blue">Lead Source: {{ $batch->source_of_lead }}</span>
            @endif
            @if($batch->source_of_person)
                <span class="crm-badge badge-teal">Person Source: {{ $batch->source_of_person }}</span>
            @endif
            <span class="text-xs" style="color: var(--text-muted);">Completed {{ $batch->created_at->format('M d, Y g:i A') }}</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if(($batch->total_rows - $batch->imported_rows) > 0)
                <a href="{{ route('leads.import.errors', $batch->id) }}" class="btn-danger text-xs">
                    <i data-lucide="download" class="w-4 h-4"></i> Download Error Report (CSV)
                </a>
            @endif
            <a href="{{ route('leads.import') }}" class="btn-secondary text-xs">
                <i data-lucide="upload" class="w-4 h-4"></i> Import Another File
            </a>
            <a href="{{ route('leads.index') }}" class="btn-primary text-xs">
                <i data-lucide="users" class="w-4 h-4"></i> View My Leads
            </a>
        </div>
    </div>

    <!-- Breakdown Metric Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3.5">
        <div class="crm-card p-4">
            <div class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Total Rows</div>
            <div class="font-display font-extrabold text-2xl mt-1">{{ $batch->total_rows }}</div>
        </div>
        <div class="crm-card p-4 border-emerald-500/30">
            <div class="text-[11px] font-bold uppercase text-emerald-600 dark:text-emerald-400">Imported</div>
            <div class="font-display font-extrabold text-2xl mt-1 text-emerald-600 dark:text-emerald-400">{{ $batch->imported_rows }}</div>
        </div>
        <div class="crm-card p-4 border-amber-500/30">
            <div class="text-[11px] font-bold uppercase text-amber-600 dark:text-amber-400">Duplicates</div>
            <div class="font-display font-extrabold text-2xl mt-1 text-amber-500">{{ $batch->duplicate_rows }}</div>
        </div>
        <div class="crm-card p-4 border-rose-500/30">
            <div class="text-[11px] font-bold uppercase text-rose-600 dark:text-rose-400">Invalid</div>
            <div class="font-display font-extrabold text-2xl mt-1 text-rose-500">{{ $batch->error_rows }}</div>
        </div>
        <div class="crm-card p-4">
            <div class="text-[11px] font-bold uppercase text-rose-600 dark:text-rose-400">DNC Blocked</div>
            <div class="font-display font-extrabold text-2xl mt-1 text-rose-500">{{ $batch->dnc_blocked_rows }}</div>
        </div>
        <div class="crm-card p-4">
            <div class="text-[11px] font-bold uppercase text-teal-600 dark:text-teal-400">Already Clients</div>
            <div class="font-display font-extrabold text-2xl mt-1 text-teal-500">{{ $batch->already_client_blocked_rows }}</div>
        </div>
        <div class="crm-card p-4">
            <div class="text-[11px] font-bold uppercase text-purple-600 dark:text-purple-400">Not Interested</div>
            <div class="font-display font-extrabold text-2xl mt-1 text-purple-500">{{ $batch->not_interested_blocked_rows }}</div>
        </div>
    </div>

    <!-- Row-by-Row Audit Log -->
    <div class="crm-card overflow-hidden">
        <div class="p-4 border-b crm-border flex items-center justify-between">
            <h3 class="font-display font-bold text-sm">Row-Level Processing Results</h3>
            <span class="text-xs" style="color: var(--text-muted);">Showing {{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} of {{ $rows->total() }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th class="w-20">Row #</th>
                        <th>Business Name</th>
                        <th>Phone</th>
                        <th>Result</th>
                        <th>Details / Existing Owner</th>
                        <th class="text-right">Record</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php
                            $statusBadge = match($row->status) {
                                'imported' => 'badge-emerald',
                                'duplicate' => 'badge-amber',
                                'dnc_blocked' => 'badge-rose',
                                'already_client_blocked' => 'badge-teal',
                                'not_interested_blocked' => 'badge-purple',
                                default => 'badge-rose',
                            };
                        @endphp
                        <tr>
                            <td class="font-mono text-xs" style="color: var(--text-muted);">#{{ $row->row_index }}</td>
                            <td class="font-semibold text-sm">{{ $row->business_name ?: '—' }}</td>
                            <td class="font-mono text-xs">{{ $row->phone ?: '—' }}</td>
                            <td><span class="crm-badge {{ $statusBadge }}">{{ ucwords(str_replace('_', ' ', $row->status)) }}</span></td>
                            <td class="text-xs" style="color: var(--text-secondary);">{{ $row->failure_reason ?: 'Successfully imported and assigned.' }}</td>
                            <td class="text-right">
                                @if($row->status === 'imported' && $row->lead_id)
                                    <a href="{{ route('leads.show', $row->lead_id) }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Open Lead &rarr;</a>
                                @else
                                    <span class="text-xs" style="color: var(--text-muted);">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center py-8 text-xs" style="color: var(--text-muted);">No rows recorded for this batch.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())
            <div class="p-4 border-t crm-border">{{ $rows->links() }}</div>
        @endif
    </div>
</div>
@endsection
