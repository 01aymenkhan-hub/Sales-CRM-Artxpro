@extends('layouts.app')

@section('title', 'Daily Report — ' . $dailyReport->report_date->format('M d, Y'))
@section('header_title', 'Daily EOD Sales Report — ' . $dailyReport->report_date->format('D, M d, Y'))
@section('header_subtitle', ($dailyReport->user?->name ?? 'Sales Person') . ' · Review auto-captured metrics, add off-system tasks & share to WhatsApp Group')

@section('content')
@php
    $metrics = $dailyReport->metrics ?? [];
    $autoCaptured = $dailyReport->auto_captured_metrics ?? [];
    $customEntries = $dailyReport->custom_entries ?? [];
    $waShareUrl = 'https://wa.me/?text=' . rawurlencode($whatsappText);
@endphp

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <!-- Left: Editable 13 Core Fields + Custom Off-System Add-Ons -->
    <div class="lg:col-span-7">
        <div class="crm-card p-5 sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-5 pb-4 border-b crm-border">
                <div>
                    <div class="flex items-center gap-2">
                        <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Daily Activity Sheet</h2>
                        <span class="crm-badge {{ $dailyReport->isSubmitted() ? 'badge-emerald' : 'badge-amber' }}">
                            {{ $dailyReport->isSubmitted() ? 'Submitted to Sales Head' : 'Draft (Not Submitted Yet)' }}
                        </span>
                    </div>
                    <p class="text-xs mt-1" style="color: var(--text-muted);">
                        Fields marked <span class="font-semibold text-[#365CF5]">Auto-captured</span> are prefilled from CRM &amp; WhatsApp logs. You can edit any count before submitting.
                    </p>
                </div>
                <a href="{{ route('daily_reports.index') }}" class="btn-secondary text-xs py-1.5 px-3">Back to List</a>
            </div>

            <form method="POST" action="{{ route('daily_reports.update', $dailyReport->id) }}" class="space-y-5">
                @csrf
                @method('PUT')

                <!-- 13 Exact Core Fields -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    @foreach($coreFields as $key => $meta)
                        <div class="p-3 rounded-xl border crm-border bg-slate-50/50 dark:bg-slate-900/30">
                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                <label for="metric-{{ $key }}" class="text-xs font-bold" style="color: var(--text-primary);">{{ $meta['label'] }}</label>
                                @if($meta['auto'])
                                    <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-[#365CF5]/10 text-[#365CF5]">
                                        Auto: {{ (int) ($autoCaptured[$key] ?? 0) }}
                                    </span>
                                @else
                                    <span class="text-[10px] font-semibold" style="color: var(--text-muted);">Manual</span>
                                @endif
                            </div>
                            <input type="number" min="0" max="99999"
                                   id="metric-{{ $key }}"
                                   name="metrics[{{ $key }}]"
                                   value="{{ old('metrics.' . $key, (int) ($metrics[$key] ?? 0)) }}"
                                   {{ $canEdit ? '' : 'disabled' }}
                                   class="crm-input text-sm font-bold">
                        </div>
                    @endforeach
                </div>

                <!-- Custom Off-System Add-Ons (Internal Meetings, Team Discussions, etc.) -->
                <div class="pt-4 border-t crm-border">
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Additional Off-System Activities</h3>
                            <p class="text-xs" style="color: var(--text-muted);">Add internal meetings, developer discussions, proposal research, etc.</p>
                        </div>
                        @if($canEdit)
                            <button type="button" onclick="addCustomEntryRow()" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">
                                <i data-lucide="plus" class="w-3.5 h-3.5"></i> Add Activity
                            </button>
                        @endif
                    </div>

                    <div id="custom-entries-container" class="space-y-2.5">
                        @forelse($customEntries as $idx => $entry)
                            <div class="custom-entry-row grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                                <input type="text" name="custom_entries[{{ $idx }}][label]" value="{{ $entry['label'] ?? '' }}"
                                       placeholder="Activity (e.g. Internal Meeting with Dev Team)" {{ $canEdit ? '' : 'disabled' }}
                                       class="crm-input text-xs sm:col-span-5">
                                <input type="text" name="custom_entries[{{ $idx }}][value]" value="{{ $entry['value'] ?? '' }}"
                                       placeholder="Count or details (e.g. 1 hr / Discussed scope)" {{ $canEdit ? '' : 'disabled' }}
                                       class="crm-input text-xs sm:col-span-6">
                                @if($canEdit)
                                    <button type="button" onclick="this.closest('.custom-entry-row').remove()" class="p-2 rounded-lg text-rose-500 hover:bg-rose-500/10 sm:col-span-1 cursor-pointer">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                @endif
                            </div>
                        @empty
                            @if($canEdit)
                                <div class="custom-entry-row grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                                    <input type="text" name="custom_entries[0][label]" placeholder="Activity (e.g. Internal Discussion / Training)" class="crm-input text-xs sm:col-span-5">
                                    <input type="text" name="custom_entries[0][value]" placeholder="Details / Duration" class="crm-input text-xs sm:col-span-6">
                                    <button type="button" onclick="this.closest('.custom-entry-row').remove()" class="p-2 rounded-lg text-rose-500 hover:bg-rose-500/10 sm:col-span-1 cursor-pointer">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                </div>
                            @endif
                        @endforelse
                    </div>
                </div>

                <!-- Summary Notes -->
                <div>
                    <label class="crm-label">Day-End Highlights / Blockers (Optional)</label>
                    <textarea name="notes" rows="3" {{ $canEdit ? '' : 'disabled' }}
                              placeholder="Key wins, hot leads to follow up tomorrow, or blockers for Sales Head..."
                              class="crm-input text-xs">{{ old('notes', $dailyReport->notes) }}</textarea>
                </div>

                @if($canEdit)
                <div class="flex flex-wrap items-center justify-end gap-3 pt-3 border-t crm-border">
                    <button type="submit" name="action" value="save_draft" class="btn-secondary text-xs py-2.5 px-4 cursor-pointer">
                        <i data-lucide="save" class="w-4 h-4"></i> Save as Draft
                    </button>
                    <button type="submit" name="action" value="submit" class="btn-primary text-xs py-2.5 px-5 cursor-pointer">
                        <i data-lucide="send" class="w-4 h-4"></i>
                        {{ $dailyReport->isSubmitted() ? 'Update & Re-Submit Report' : 'Submit Daily Report to Sales Head' }}
                    </button>
                </div>
                @endif
            </form>
        </div>
    </div>

    <!-- Right: Preview Card + 1-Click WhatsApp Group Sharing & PNG Image Download -->
    <div class="lg:col-span-5 space-y-5">
        <div class="crm-card p-5 sticky top-4">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-display font-bold text-sm flex items-center gap-2" style="color: var(--text-primary);">
                    <i data-lucide="share-2" class="w-4 h-4 text-emerald-500"></i> WhatsApp Group Report Card
                </h3>
                @if($dailyReport->whatsapp_shared_at)
                    <span class="crm-badge badge-emerald text-[10px]">✓ Shared {{ $dailyReport->whatsapp_shared_at->copy()->timezone('Asia/Karachi')->format('h:i A') }}</span>
                @endif
            </div>

            <!-- Live Formatted Text Preview -->
            <pre id="whatsapp-report-text" class="p-4 rounded-xl bg-slate-900 text-slate-100 text-xs leading-relaxed overflow-x-auto whitespace-pre-wrap font-mono border border-slate-700">{{ $whatsappText }}</pre>

            <!-- 1-Click Sharing Actions -->
            <div class="mt-4 space-y-2.5">
                <a href="{{ $waShareUrl }}" target="_blank" rel="noopener"
                   onclick="markReportSharedSilent()"
                   class="btn-success w-full py-2.5 text-xs justify-center">
                    <i data-lucide="message-circle" class="w-4 h-4"></i>
                    Open &amp; Share to WhatsApp Group
                </a>

                <div class="grid grid-cols-2 gap-2.5">
                    <button type="button" onclick="copyReportText()" class="btn-secondary text-xs py-2.5 justify-center cursor-pointer">
                        <i data-lucide="copy" class="w-3.5 h-3.5"></i> Copy Text
                    </button>
                    <button type="button" onclick="downloadReportPngCard()" class="btn-primary text-xs py-2.5 justify-center cursor-pointer">
                        <i data-lucide="image-down" class="w-3.5 h-3.5"></i> Download PNG Card
                    </button>
                </div>

                <form id="mark-shared-form" method="POST" action="{{ route('daily_reports.shared', $dailyReport->id) }}">
                    @csrf
                    <button type="submit" class="w-full text-[11px] font-semibold py-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer" style="color: var(--text-muted);">
                        Mark as Shared in WhatsApp Group
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
let customIdx = {{ max(1, count($customEntries)) }};
function addCustomEntryRow() {
    const wrap = document.getElementById('custom-entries-container');
    const div = document.createElement('div');
    div.className = 'custom-entry-row grid grid-cols-1 sm:grid-cols-12 gap-2 items-center';
    div.innerHTML = `
        <input type="text" name="custom_entries[${customIdx}][label]" placeholder="Activity (e.g. Internal Meeting)" class="crm-input text-xs sm:col-span-5">
        <input type="text" name="custom_entries[${customIdx}][value]" placeholder="Count or details" class="crm-input text-xs sm:col-span-6">
        <button type="button" onclick="this.closest('.custom-entry-row').remove()" class="p-2 rounded-lg text-rose-500 hover:bg-rose-500/10 sm:col-span-1 cursor-pointer">✕</button>
    `;
    wrap.appendChild(div);
    customIdx++;
}

function copyReportText() {
    const text = document.getElementById('whatsapp-report-text').textContent;
    navigator.clipboard.writeText(text).then(() => {
        alert('Daily Report text copied! Paste directly into your WhatsApp group.');
    });
}

function markReportSharedSilent() {
    fetch(@json(route('daily_reports.shared', $dailyReport->id)), {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
    }).catch(() => {});
}

// Generate crisp PNG Report Card (replaces manual Excel screenshot!)
function downloadReportPngCard() {
    const reportData = {
        brand: @json(\App\Models\SystemSetting::get('company_name', 'SalesCRM ArtxPro')),
        repName: @json($dailyReport->user?->name ?? 'Sales Person'),
        dateLabel: @json($dailyReport->report_date->format('D, M d, Y')),
        coreRows: [
            @foreach($coreFields as $key => $meta)
                { label: @json($meta['label']), val: String(@json((int) ($metrics[$key] ?? 0))) },
            @endforeach
        ],
        customRows: @json($customEntries),
        notes: @json($dailyReport->notes ?? ''),
    };

    const rows = [...reportData.coreRows];
    (reportData.customRows || []).forEach(c => {
        if (c && c.label) rows.push({ label: c.label, val: String(c.value || 'Done') });
    });

    const width = 820;
    const rowHeight = 42;
    const headerH = 130;
    const notesH = reportData.notes ? 90 : 0;
    const footerH = 56;
    const height = headerH + (rows.length * rowHeight) + notesH + footerH + 30;

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');

    // Background
    ctx.fillStyle = '#0F1A38';
    ctx.fillRect(0, 0, width, height);

    // Header gradient bar
    const grad = ctx.createLinearGradient(0, 0, width, headerH);
    grad.addColorStop(0, '#1D4ED8');
    grad.addColorStop(1, '#0F766E');
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, width, headerH);

    ctx.fillStyle = '#FFFFFF';
    ctx.font = 'bold 26px sans-serif';
    ctx.fillText(reportData.brand + ' — Daily Sales Report', 36, 52);

    ctx.fillStyle = '#DBEAFE';
    ctx.font = '600 17px sans-serif';
    ctx.fillText(reportData.repName + '   |   ' + reportData.dateLabel + ' (PKT)', 36, 92);

    // Table body card
    let y = headerH + 20;
    rows.forEach((row, i) => {
        ctx.fillStyle = i % 2 === 0 ? '#16254D' : '#111D3D';
        ctx.fillRect(30, y, width - 60, rowHeight - 4);

        ctx.fillStyle = '#E2E8F0';
        ctx.font = '500 16px sans-serif';
        ctx.fillText(row.label, 52, y + 25);

        ctx.fillStyle = '#34D399';
        ctx.font = 'bold 18px sans-serif';
        ctx.textAlign = 'right';
        ctx.fillText(row.val, width - 52, y + 25);
        ctx.textAlign = 'left';

        y += rowHeight;
    });

    if (reportData.notes) {
        y += 10;
        ctx.fillStyle = '#1E293B';
        ctx.fillRect(30, y, width - 60, 74);
        ctx.fillStyle = '#93C5FD';
        ctx.font = 'bold 13px sans-serif';
        ctx.fillText('NOTES:', 48, y + 24);
        ctx.fillStyle = '#F1F5F9';
        ctx.font = '14px sans-serif';
        ctx.fillText(reportData.notes.slice(0, 95), 48, y + 50);
    }

    ctx.fillStyle = '#94A3B8';
    ctx.font = '12px sans-serif';
    ctx.fillText('Generated automatically by ' + reportData.brand, 36, height - 22);

    const link = document.createElement('a');
    link.download = `Daily_Report_${reportData.repName.replace(/\s+/g, '_')}_${@json($dailyReport->report_date->format('Y-m-d'))}.png`;
    link.href = canvas.toDataURL('image/png');
    link.click();
    markReportSharedSilent();
}
</script>
@endpush
