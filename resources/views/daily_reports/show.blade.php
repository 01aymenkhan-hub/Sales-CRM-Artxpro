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

            <form id="daily-report-form" method="POST" action="{{ route('daily_reports.update', $dailyReport->id) }}" class="space-y-5">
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
                                   data-metric-key="{{ $key }}"
                                   data-metric-label="{{ $meta['label'] }}"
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
                                    <button type="button" onclick="removeCustomEntryRow(this)" class="p-2 rounded-lg text-rose-500 hover:bg-rose-500/10 sm:col-span-1 cursor-pointer">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                @endif
                            </div>
                        @empty
                            @if($canEdit)
                                <div class="custom-entry-row grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                                    <input type="text" name="custom_entries[0][label]" placeholder="Activity (e.g. Internal Discussion / Training)" class="crm-input text-xs sm:col-span-5">
                                    <input type="text" name="custom_entries[0][value]" placeholder="Details / Duration" class="crm-input text-xs sm:col-span-6">
                                    <button type="button" onclick="removeCustomEntryRow(this)" class="p-2 rounded-lg text-rose-500 hover:bg-rose-500/10 sm:col-span-1 cursor-pointer">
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

    <!-- Right: Live Visual Image Report Card + 1-Click Copy Image for WhatsApp Group -->
    <div class="lg:col-span-5 space-y-5">
        <div class="crm-card p-5 sticky top-4">
            <div class="flex items-center justify-between gap-2 mb-3">
                <h3 class="font-display font-bold text-sm flex items-center gap-2" style="color: var(--text-primary);">
                    <i data-lucide="image" class="w-4 h-4 text-emerald-500"></i> WhatsApp Group Report Card
                </h3>
                @if($dailyReport->whatsapp_shared_at)
                    <span class="crm-badge badge-emerald text-[10px]">✓ Shared {{ $dailyReport->whatsapp_shared_at->copy()->timezone('Asia/Karachi')->format('h:i A') }}</span>
                @endif
            </div>

            <!-- Live Rendered Report Card Image Preview -->
            <div class="rounded-xl overflow-hidden border crm-border bg-slate-100 dark:bg-slate-900/60 shadow-sm">
                <img id="report-card-preview-img"
                     alt="Daily Sales Report Card Preview"
                     class="w-full h-auto block select-none">
            </div>

            <!-- 1-Click Sharing Actions -->
            <div class="mt-4 space-y-2.5">
                <a id="wa-share-link"
                   href="{{ $waShareUrl }}" target="_blank" rel="noopener"
                   onclick="markReportSharedSilent()"
                   class="btn-success w-full py-2.5 text-xs justify-center">
                    <i data-lucide="message-circle" class="w-4 h-4"></i>
                    Open &amp; Share to WhatsApp Group
                </a>

                <div class="grid grid-cols-2 gap-2.5">
                    <button type="button" id="btn-copy-text" onclick="copyReportText()" class="btn-secondary text-xs py-2.5 justify-center cursor-pointer">
                        <i data-lucide="file-text" class="w-3.5 h-3.5"></i> <span>Copy Text</span>
                    </button>
                    <button type="button" id="btn-copy-image" onclick="copyReportImage()" class="btn-primary text-xs py-2.5 justify-center cursor-pointer">
                        <i data-lucide="copy" class="w-3.5 h-3.5"></i> <span>Copy Image</span>
                    </button>
                </div>

                <div id="report-copy-feedback" class="hidden text-center text-xs font-semibold px-3 py-2 rounded-lg"></div>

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
const REPORT_META = {
    brand: @json(\App\Models\SystemSetting::get('company_name', 'SalesCRM ArtxPro')),
    repName: @json($dailyReport->user?->clean_name ?? $dailyReport->user?->name ?? 'Sales Person'),
    repRole: @json($dailyReport->user?->role?->display_name ?? 'Sales Person'),
    dateLabel: @json($dailyReport->report_date->format('D, M d, Y')),
    dateShort: @json($dailyReport->report_date->format('D, d M Y')),
    isSubmitted: @json($dailyReport->isSubmitted()),
    markSharedUrl: @json(route('daily_reports.shared', $dailyReport->id)),
};

let customIdx = {{ max(1, count($customEntries)) }};
let latestCardCanvas = null;
let latestCardBlob = null;
let latestPreviewObjectUrl = null;
let renderTimer = null;
let feedbackTimer = null;

function addCustomEntryRow() {
    const wrap = document.getElementById('custom-entries-container');
    const div = document.createElement('div');
    div.className = 'custom-entry-row grid grid-cols-1 sm:grid-cols-12 gap-2 items-center';
    div.innerHTML = `
        <input type="text" name="custom_entries[${customIdx}][label]" placeholder="Activity (e.g. Internal Meeting)" class="crm-input text-xs sm:col-span-5">
        <input type="text" name="custom_entries[${customIdx}][value]" placeholder="Count or details" class="crm-input text-xs sm:col-span-6">
        <button type="button" onclick="removeCustomEntryRow(this)" class="p-2 rounded-lg text-rose-500 hover:bg-rose-500/10 sm:col-span-1 cursor-pointer">✕</button>
    `;
    wrap.appendChild(div);
    customIdx++;
    scheduleReportCardRender();
}

function removeCustomEntryRow(btn) {
    const row = btn.closest('.custom-entry-row');
    if (row) {
        row.remove();
        scheduleReportCardRender();
    }
}

function collectLiveReportData() {
    const form = document.getElementById('daily-report-form');
    const coreRows = [];

    if (form) {
        form.querySelectorAll('input[data-metric-key]').forEach((input) => {
            const parsed = parseInt(input.value, 10);
            const count = Number.isNaN(parsed) || parsed < 0 ? 0 : parsed;
            coreRows.push({
                key: input.dataset.metricKey,
                label: input.dataset.metricLabel,
                val: count,
            });
        });
    }

    const customRows = [];
    document.querySelectorAll('#custom-entries-container .custom-entry-row').forEach((row) => {
        const labelInput = row.querySelector('input[name$="[label]"]');
        const valueInput = row.querySelector('input[name$="[value]"]');
        const label = (labelInput?.value || '').trim();
        const value = (valueInput?.value || '').trim();
        if (label !== '' || value !== '') {
            customRows.push({
                label: label || 'Activity',
                value,
            });
        }
    });

    const notesEl = form ? form.querySelector('textarea[name="notes"]') : null;
    const notes = (notesEl?.value || '').trim();

    return {
        ...REPORT_META,
        coreRows,
        customRows,
        notes,
    };
}

function buildLiveWhatsAppText(data) {
    const lines = [
        `*DAILY SALES REPORT — ${data.dateShort}*`,
        `*Sales Person:* ${data.repName}`,
        '──────────────────────────',
    ];

    data.coreRows.forEach((row) => {
        lines.push(`• *${row.label}:* ${row.val}`);
    });

    if (data.customRows.length > 0) {
        lines.push('');
        lines.push('*Additional Activities / Notes:*');
        data.customRows.forEach((c) => {
            lines.push(c.value ? `• ${c.label} — ${c.value}` : `• ${c.label}`);
        });
    }

    if (data.notes) {
        lines.push('');
        lines.push(`*Summary:* ${data.notes}`);
    }

    lines.push('──────────────────────────');
    lines.push(`_Generated via ${data.brand}_`);

    return lines.join('\n');
}

function drawRoundedRect(ctx, x, y, w, h, r) {
    const radius = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.arcTo(x + w, y, x + w, y + h, radius);
    ctx.arcTo(x + w, y + h, x, y + h, radius);
    ctx.arcTo(x, y + h, x, y, radius);
    ctx.arcTo(x, y, x + w, y, radius);
    ctx.closePath();
}

function wrapCanvasText(ctx, text, maxWidth) {
    const paragraphs = String(text || '').replace(/\r\n/g, '\n').split('\n');
    const lines = [];

    paragraphs.forEach((para) => {
        const trimmed = para.trim();
        if (trimmed === '') {
            lines.push('');
            return;
        }
        const words = trimmed.split(/\s+/);
        let current = '';

        words.forEach((word) => {
            const test = current ? `${current} ${word}` : word;
            if (ctx.measureText(test).width <= maxWidth) {
                current = test;
            } else {
                if (current) lines.push(current);
                // Handle single very long words / URLs gracefully
                if (ctx.measureText(word).width > maxWidth) {
                    let chunk = '';
                    for (const ch of word) {
                        if (ctx.measureText(chunk + ch).width > maxWidth && chunk) {
                            lines.push(chunk);
                            chunk = ch;
                        } else {
                            chunk += ch;
                        }
                    }
                    current = chunk;
                } else {
                    current = word;
                }
            }
        });
        if (current) lines.push(current);
    });

    return lines;
}

function buildReportCardCanvas(data) {
    const scale = 2;
    const W = 820;
    const padX = 28;
    const contentW = W - padX * 2;
    const fontBody = '"Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
    const fontDisplay = '"Plus Jakarta Sans", "Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';

    // Measure wrapped text heights using a temporary context first
    const measureCanvas = document.createElement('canvas');
    const mCtx = measureCanvas.getContext('2d');

    const headerH = 122;
    const tableHeaderH = 38;
    const rowH = 42;
    const tableH = tableHeaderH + (data.coreRows.length * rowH);

    // Measure custom activities block
    const customLayouts = [];
    let customBlockH = 0;
    if (data.customRows.length > 0) {
        let linesTotalH = 0;
        data.customRows.forEach((item) => {
            mCtx.font = `600 14px ${fontBody}`;
            const labelLines = wrapCanvasText(mCtx, item.label, contentW - 56);
            let valueLines = [];
            if (item.value) {
                mCtx.font = `400 13.5px ${fontBody}`;
                valueLines = wrapCanvasText(mCtx, item.value, contentW - 56);
            }
            const itemLinesH = (labelLines.length * 20) + (valueLines.length * 19);
            customLayouts.push({ labelLines, valueLines });
            linesTotalH += itemLinesH;
        });
        customBlockH = 26 + linesTotalH + (Math.max(0, data.customRows.length - 1) * 16) + 4;
    }

    // Measure notes block
    let notesLines = [];
    let notesBoxH = 0;
    if (data.notes) {
        mCtx.font = `400 14px ${fontBody}`;
        notesLines = wrapCanvasText(mCtx, data.notes, contentW - 44);
        notesBoxH = 45 + (notesLines.length * 21);
    }

    const footerH = 48;
    let totalH = headerH + 22 + tableH;
    if (data.customRows.length > 0) {
        totalH += 20 + 22 + customBlockH;
    }
    if (data.notes) {
        totalH += 20 + notesBoxH;
    }
    totalH += 22 + footerH;

    const canvas = document.createElement('canvas');
    canvas.width = W * scale;
    canvas.height = totalH * scale;
    const ctx = canvas.getContext('2d');
    ctx.scale(scale, scale);

    // Crisp White Card Surface
    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect(0, 0, W, totalH);

    // Top Accent Strip
    const accentGrad = ctx.createLinearGradient(0, 0, W, 0);
    accentGrad.addColorStop(0, '#365CF5');
    accentGrad.addColorStop(1, '#13B8A6');
    ctx.fillStyle = accentGrad;
    ctx.fillRect(0, 0, W, 5);

    // Deep Navy Header Band
    const headerGrad = ctx.createLinearGradient(0, 5, W, headerH);
    headerGrad.addColorStop(0, '#0F1A38');
    headerGrad.addColorStop(1, '#1B346E');
    ctx.fillStyle = headerGrad;
    ctx.fillRect(0, 5, W, headerH - 5);

    // Header Left: Eyebrow, Title, Rep Info
    ctx.textBaseline = 'alphabetic';
    ctx.textAlign = 'left';
    ctx.fillStyle = '#93C5FD';
    ctx.font = `700 11.5px ${fontDisplay}`;
    ctx.fillText(String(data.brand || 'SALESCRM ARTXPRO').toUpperCase(), padX, 34);

    ctx.fillStyle = '#FFFFFF';
    ctx.font = `800 25px ${fontDisplay}`;
    ctx.fillText('Daily Sales Report', padX, 68);

    ctx.fillStyle = '#CBD5E1';
    ctx.font = `600 14.5px ${fontBody}`;
    ctx.fillText(`${data.repName}  ·  ${data.repRole}`, padX, 98);

    // Header Right: Date Pill + Status Badge
    ctx.font = `700 13.5px ${fontBody}`;
    const dateTextW = ctx.measureText(data.dateLabel).width;
    const datePillW = dateTextW + 28;
    const datePillX = W - padX - datePillW;
    drawRoundedRect(ctx, datePillX, 30, datePillW, 32, 16);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.14)';
    ctx.fill();
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.22)';
    ctx.lineWidth = 1;
    ctx.stroke();

    ctx.fillStyle = '#FFFFFF';
    ctx.textAlign = 'center';
    ctx.fillText(data.dateLabel, datePillX + datePillW / 2, 51);

    const statusText = data.isSubmitted ? 'SUBMITTED' : 'DRAFT';
    ctx.font = `700 10.5px ${fontDisplay}`;
    const statusTextW = ctx.measureText(statusText).width;
    const statusPillW = statusTextW + 20;
    const statusPillX = W - padX - statusPillW;
    drawRoundedRect(ctx, statusPillX, 72, statusPillW, 24, 12);
    ctx.fillStyle = data.isSubmitted ? 'rgba(16, 185, 129, 0.22)' : 'rgba(245, 158, 11, 0.24)';
    ctx.fill();
    ctx.fillStyle = data.isSubmitted ? '#6EE7B7' : '#FCD34D';
    ctx.fillText(statusText, statusPillX + statusPillW / 2, 88);
    ctx.textAlign = 'left';

    // Core 13 Metrics Table
    let y = headerH + 22;
    ctx.save();
    drawRoundedRect(ctx, padX, y, contentW, tableH, 12);
    ctx.clip();

    // Table Header Bar
    ctx.fillStyle = '#F1F5F9';
    ctx.fillRect(padX, y, contentW, tableHeaderH);

    ctx.fillStyle = '#475569';
    ctx.font = `700 11.5px ${fontDisplay}`;
    ctx.fillText('DAILY ACTIVITY', padX + 20, y + 24);
    ctx.textAlign = 'right';
    ctx.fillText('COUNT', padX + contentW - 20, y + 24);
    ctx.textAlign = 'left';

    let rowY = y + tableHeaderH;
    data.coreRows.forEach((row, idx) => {
        ctx.fillStyle = idx % 2 === 0 ? '#FFFFFF' : '#F8FAFC';
        ctx.fillRect(padX, rowY, contentW, rowH);

        // Top subtle divider
        ctx.fillStyle = '#E2E8F0';
        ctx.fillRect(padX, rowY, contentW, 1);

        // Activity Label
        ctx.fillStyle = '#0F172A';
        ctx.font = `600 15px ${fontBody}`;
        ctx.fillText(row.label, padX + 20, rowY + 26);

        // Count Badge / Value
        const valStr = String(row.val);
        if (row.val > 0) {
            ctx.font = `700 15px ${fontDisplay}`;
            const valW = ctx.measureText(valStr).width;
            const badgeW = Math.max(46, valW + 24);
            const badgeX = padX + contentW - 20 - badgeW;
            const badgeY = rowY + 8;
            drawRoundedRect(ctx, badgeX, badgeY, badgeW, 26, 8);
            ctx.fillStyle = '#EFF6FF';
            ctx.fill();
            ctx.strokeStyle = '#BFDBFE';
            ctx.lineWidth = 1;
            ctx.stroke();

            ctx.fillStyle = '#1D4ED8';
            ctx.textAlign = 'center';
            ctx.fillText(valStr, badgeX + badgeW / 2, rowY + 26);
            ctx.textAlign = 'left';
        } else {
            ctx.fillStyle = '#94A3B8';
            ctx.font = `600 15px ${fontDisplay}`;
            ctx.textAlign = 'right';
            ctx.fillText('0', padX + contentW - 36, rowY + 26);
            ctx.textAlign = 'left';
        }

        rowY += rowH;
    });
    ctx.restore();

    // Crisp outer border around table
    drawRoundedRect(ctx, padX, y, contentW, tableH, 12);
    ctx.strokeStyle = '#E2E8F0';
    ctx.lineWidth = 1.25;
    ctx.stroke();

    y += tableH;

    // Additional Off-System Activities Block (only when present)
    if (customLayouts.length > 0) {
        y += 20;
        ctx.fillStyle = '#475569';
        ctx.font = `700 11.5px ${fontDisplay}`;
        ctx.fillText('ADDITIONAL ACTIVITIES', padX + 4, y + 12);
        y += 22;

        drawRoundedRect(ctx, padX, y, contentW, customBlockH, 12);
        ctx.fillStyle = '#F8FAFC';
        ctx.fill();
        ctx.strokeStyle = '#E2E8F0';
        ctx.lineWidth = 1.25;
        ctx.stroke();

        let cy = y + 26;
        customLayouts.forEach((item, idx) => {
            // Accent dot
            ctx.beginPath();
            ctx.arc(padX + 22, cy - 4, 4, 0, Math.PI * 2);
            ctx.fillStyle = '#365CF5';
            ctx.fill();

            ctx.fillStyle = '#0F172A';
            ctx.font = `600 14px ${fontBody}`;
            item.labelLines.forEach((line) => {
                ctx.fillText(line, padX + 36, cy);
                cy += 20;
            });

            if (item.valueLines.length > 0) {
                ctx.fillStyle = '#475569';
                ctx.font = `400 13.5px ${fontBody}`;
                item.valueLines.forEach((line) => {
                    ctx.fillText(line, padX + 36, cy);
                    cy += 19;
                });
            }

            if (idx < customLayouts.length - 1) {
                ctx.fillStyle = '#E2E8F0';
                ctx.fillRect(padX + 20, cy - 6, contentW - 40, 1);
                cy += 16;
            }
        });

        y += customBlockH;
    }

    // Highlights / Summary Notes Block (only when present)
    if (data.notes && notesLines.length > 0) {
        y += 20;
        ctx.save();
        drawRoundedRect(ctx, padX, y, contentW, notesBoxH, 12);
        ctx.clip();
        ctx.fillStyle = '#F8FAFC';
        ctx.fillRect(padX, y, contentW, notesBoxH);
        ctx.fillStyle = '#365CF5';
        ctx.fillRect(padX, y, 5, notesBoxH);
        ctx.restore();

        drawRoundedRect(ctx, padX, y, contentW, notesBoxH, 12);
        ctx.strokeStyle = '#E2E8F0';
        ctx.lineWidth = 1.25;
        ctx.stroke();

        ctx.fillStyle = '#365CF5';
        ctx.font = `700 11.5px ${fontDisplay}`;
        ctx.fillText('HIGHLIGHTS / NOTES', padX + 20, y + 24);

        ctx.fillStyle = '#1E293B';
        ctx.font = `400 14px ${fontBody}`;
        notesLines.forEach((line, li) => {
            ctx.fillText(line, padX + 20, y + 48 + (li * 21));
        });

        y += notesBoxH;
    }

    // Footer
    const footerY = totalH - footerH;
    ctx.fillStyle = '#E2E8F0';
    ctx.fillRect(padX, footerY, contentW, 1);

    ctx.fillStyle = '#64748B';
    ctx.font = `600 12px ${fontBody}`;
    ctx.fillText(`${data.brand} · Daily EOD Report`, padX, footerY + 29);

    ctx.fillStyle = '#94A3B8';
    ctx.font = `500 12px ${fontBody}`;
    ctx.textAlign = 'right';
    ctx.fillText('PKT (Asia/Karachi)', W - padX, footerY + 29);
    ctx.textAlign = 'left';

    return canvas;
}

function renderReportCardNow() {
    const data = collectLiveReportData();
    const canvas = buildReportCardCanvas(data);
    latestCardCanvas = canvas;

    // Keep WhatsApp share link synced with live edits too
    const waLink = document.getElementById('wa-share-link');
    if (waLink) {
        waLink.href = 'https://wa.me/?text=' + encodeURIComponent(buildLiveWhatsAppText(data));
    }

    const previewImg = document.getElementById('report-card-preview-img');
    if (previewImg) {
        canvas.toBlob((blob) => {
            if (!blob) return;
            latestCardBlob = blob;
            const nextUrl = URL.createObjectURL(blob);
            previewImg.src = nextUrl;
            if (latestPreviewObjectUrl) {
                URL.revokeObjectURL(latestPreviewObjectUrl);
            }
            latestPreviewObjectUrl = nextUrl;
        }, 'image/png');
    }
}

function scheduleReportCardRender() {
    if (renderTimer) clearTimeout(renderTimer);
    renderTimer = setTimeout(renderReportCardNow, 60);
}

function showCopyFeedback(message, isError = false) {
    const el = document.getElementById('report-copy-feedback');
    if (!el) return;
    el.textContent = message;
    el.className = isError
        ? 'text-center text-xs font-semibold px-3 py-2 rounded-lg bg-amber-500/10 text-amber-700 dark:text-amber-300 border border-amber-500/20'
        : 'text-center text-xs font-semibold px-3 py-2 rounded-lg bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border border-emerald-500/20';
    if (feedbackTimer) clearTimeout(feedbackTimer);
    feedbackTimer = setTimeout(() => {
        el.classList.add('hidden');
    }, 4500);
}

async function copyReportImage() {
    const btn = document.getElementById('btn-copy-image');
    const span = btn ? btn.querySelector('span') : null;
    const originalLabel = span ? span.textContent : 'Copy Image';

    // Ensure latest live edits are drawn right now
    const data = collectLiveReportData();
    const canvas = buildReportCardCanvas(data);
    latestCardCanvas = canvas;

    const previewImg = document.getElementById('report-card-preview-img');
    const createBlob = () => new Promise((resolve, reject) => {
        canvas.toBlob((blob) => {
            if (!blob) return reject(new Error('Could not encode report card PNG.'));
            latestCardBlob = blob;
            if (previewImg) {
                const nextUrl = URL.createObjectURL(blob);
                previewImg.src = nextUrl;
                if (latestPreviewObjectUrl) URL.revokeObjectURL(latestPreviewObjectUrl);
                latestPreviewObjectUrl = nextUrl;
            }
            resolve(blob);
        }, 'image/png');
    });

    if (!navigator.clipboard || typeof window.ClipboardItem === 'undefined') {
        await createBlob().catch(() => {});
        showCopyFeedback('Right-click the report card image above and click "Copy image" to paste into WhatsApp.', true);
        return;
    }

    try {
        // Pass Promise<Blob> inside ClipboardItem to preserve user-gesture on Safari/Chrome/Edge
        try {
            await navigator.clipboard.write([
                new ClipboardItem({ 'image/png': createBlob() })
            ]);
        } catch (promiseErr) {
            // Fallback for older browsers requiring a resolved Blob inside ClipboardItem
            const blob = await createBlob();
            await navigator.clipboard.write([
                new ClipboardItem({ 'image/png': blob })
            ]);
        }

        if (span) span.textContent = '✓ Image Copied';
        showCopyFeedback('Report card image copied! Paste directly in WhatsApp Group (Ctrl+V).');
        markReportSharedSilent();

        setTimeout(() => {
            if (span) span.textContent = originalLabel;
        }, 2500);
    } catch (err) {
        showCopyFeedback('Clipboard permission blocked — right-click the image above and choose "Copy image".', true);
    }
}

async function copyReportText() {
    const btn = document.getElementById('btn-copy-text');
    const span = btn ? btn.querySelector('span') : null;
    const originalLabel = span ? span.textContent : 'Copy Text';
    const text = buildLiveWhatsAppText(collectLiveReportData());

    try {
        await navigator.clipboard.writeText(text);
        if (span) span.textContent = '✓ Text Copied';
        showCopyFeedback('Report text copied! Paste directly into your WhatsApp group.');
        setTimeout(() => {
            if (span) span.textContent = originalLabel;
        }, 2500);
    } catch (err) {
        showCopyFeedback('Could not access clipboard. Please allow clipboard permission in your browser.', true);
    }
}

function markReportSharedSilent() {
    fetch(REPORT_META.markSharedUrl, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
    }).catch(() => {});
}

// Initialize live image preview + bind real-time updates to all inputs on the form
(function initLiveReportCard() {
    renderReportCardNow();

    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(() => renderReportCardNow()).catch(() => {});
    }

    const form = document.getElementById('daily-report-form');
    if (form) {
        form.addEventListener('input', scheduleReportCardRender);
        form.addEventListener('change', scheduleReportCardRender);
    }
})();
</script>
@endpush
