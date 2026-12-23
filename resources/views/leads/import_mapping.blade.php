@extends('layouts.app')

@section('title', 'Map Spreadsheet Columns')
@section('header_title', 'Map Columns & Preview Import')
@section('header_subtitle', 'Step 2 of 3 — Select worksheet, verify column mapping & review sanitized data before confirming')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- File Info & Worksheet Selector -->
    <div class="crm-card p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-2xl bg-[#365CF5]/12 text-[#365CF5] flex items-center justify-center">
                <i data-lucide="file-spreadsheet" class="w-6 h-6"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="font-display font-bold text-base">{{ $originalName ?? 'Uploaded File' }}</h2>
                    <span class="crm-badge badge-purple">{{ strtoupper($format ?? 'CSV') }}</span>
                    <span class="crm-badge badge-blue">{{ number_format($totalRows ?? count($sampleRows)) }} Data Rows Detected</span>
                </div>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">Formulas neutralized · Leading/trailing whitespace cleaned · Ready for field mapping</p>
            </div>
        </div>

        <!-- Multi-Worksheet Selector (Shown when Excel workbook has > 1 sheet) -->
        @if(!empty($sheets) && count($sheets) > 1)
            <form method="POST" action="{{ route('leads.import.sheet') }}" class="flex items-center gap-2">
                @csrf
                <label class="text-xs font-bold whitespace-nowrap" style="color: var(--text-secondary);">Worksheet:</label>
                <select name="sheet_name" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-2">
                    @foreach($sheets as $sheet)
                        <option value="{{ $sheet }}" {{ ($selectedSheet ?? '') === $sheet ? 'selected' : '' }}>{{ $sheet }}</option>
                    @endforeach
                </select>
            </form>
        @elseif(!empty($selectedSheet))
            <span class="crm-badge badge-slate">Sheet: {{ $selectedSheet }}</span>
        @endif
    </div>

    <!-- Quick Sample Pre-Check Strip -->
    @if(!empty($previewStats))
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="crm-card p-4 flex items-center justify-between">
                <span class="text-xs font-semibold" style="color: var(--text-muted);">Sample Rows Ready</span>
                <span class="crm-badge badge-emerald">{{ $previewStats['ready'] }} / {{ count($sampleRows) }}</span>
            </div>
            <div class="crm-card p-4 flex items-center justify-between">
                <span class="text-xs font-semibold" style="color: var(--text-muted);">Sample Duplicates / Blocked</span>
                <span class="crm-badge badge-amber">{{ $previewStats['blocked'] }}</span>
            </div>
            <div class="crm-card p-4 flex items-center justify-between">
                <span class="text-xs font-semibold" style="color: var(--text-muted);">Sample Missing Required</span>
                <span class="crm-badge badge-rose">{{ $previewStats['missing'] }}</span>
            </div>
        </div>
    @endif

    <!-- Column Mapping Form -->
    <form action="{{ route('leads.import.process') }}" method="POST" class="space-y-6">
        @csrf
        <input type="hidden" name="selected_sheet" value="{{ $selectedSheet ?? '' }}">

        <div class="crm-card p-6">
            <h3 class="font-display font-bold text-base mb-1">Map Spreadsheet Columns to CRM Fields</h3>
            <p class="text-xs mb-5" style="color: var(--text-muted);">We auto-suggested likely columns below. Confirm all 5 required fields and file attribution sources before importing.</p>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @php
                    $fields = [
                        'col_business_name' => ['Business Name', true],
                        'col_phone' => ['Phone No.', true],
                        'col_city' => ['City', true],
                        'col_location' => ['Area', true],
                        'col_industry' => ['Campaign/Category', true],
                        'col_country' => ['Country (Optional)', false],
                        'col_email' => ['Email Address (Optional)', false],
                        'col_website' => ['Website Link (Optional)', false],
                        'col_client_name' => ['Client / Contact Name (Optional)', false],
                        'col_notes' => ['Notes (Optional)', false],
                    ];
                @endphp
                @foreach($fields as $inputName => [$label, $required])
                    @php $suggested = $suggestedMapping[$inputName] ?? ''; @endphp
                    <div class="p-3.5 rounded-xl crm-subtle border {{ $required ? 'border-[#365CF5]/35' : 'crm-border' }}">
                        <label for="{{ $inputName }}" class="crm-label flex items-center justify-between">
                            <span>{{ $label }} @if($required)<span class="text-rose-500">*</span>@endif</span>
                            @if($suggested)
                                <span class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">Auto-matched</span>
                            @endif
                        </label>
                        <select name="{{ $inputName }}" id="{{ $inputName }}" {{ $required ? 'required' : '' }} class="crm-select text-xs">
                            <option value="">{{ $required ? '-- Select Required Column --' : '-- Skip / Not Mapped --' }}</option>
                            @foreach($headers as $header)
                                <option value="{{ $header }}" {{ old($inputName, $suggested) === $header ? 'selected' : '' }}>{{ $header }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>

            <!-- File-level Source of Lead & Source of Person Confirmation (Required before Confirm Import) -->
            <div class="mt-5 pt-5 border-t crm-border grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="p-3.5 rounded-xl crm-subtle border border-[#365CF5]/35">
                    <label for="confirm_source_of_lead" class="crm-label">Source of Lead <span class="text-rose-500">*</span></label>
                    <select name="source_of_lead" id="confirm_source_of_lead" required class="crm-select text-xs">
                        <option value="">-- Select Source of Lead --</option>
                        @foreach(\App\Models\Lead::SOURCE_OF_LEAD_OPTIONS as $opt)
                            <option value="{{ $opt }}" {{ old('source_of_lead', $sourceOfLead ?? '') === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="p-3.5 rounded-xl crm-subtle border border-[#365CF5]/35">
                    <label for="confirm_source_of_person" class="crm-label">Source of Person <span class="text-rose-500">*</span></label>
                    <select name="source_of_person" id="confirm_source_of_person" required class="crm-select text-xs">
                        <option value="">-- Select Source of Person --</option>
                        @foreach(\App\Models\Lead::SOURCE_OF_PERSON_OPTIONS as $opt)
                            <option value="{{ $opt }}" {{ old('source_of_person', $sourceOfPerson ?? '') === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <!-- Sample Data Preview Table -->
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h3 class="font-display font-bold text-sm">Sanitized Data Preview (First {{ count($sampleRows) }} Rows)</h3>
                <span class="text-xs" style="color: var(--text-muted);">Values shown after formula-injection sanitization</span>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Row #</th>
                            @foreach($headers as $h)
                                <th>{{ $h }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($sampleRows as $idx => $row)
                            <tr>
                                <td class="font-mono text-xs" style="color: var(--text-muted);">{{ $row['__row_number'] ?? ($idx + 2) }}</td>
                                @foreach($headers as $h)
                                    <td class="text-xs max-w-[200px] truncate">{{ $row[$h] ?? '' }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($headers) + 1 }}" class="text-center py-6 text-xs" style="color: var(--text-muted);">No sample rows found in this worksheet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Final Confirmation Footer -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 crm-card p-5">
            <div class="text-xs" style="color: var(--text-secondary);">
                <i data-lucide="info" class="w-4 h-4 inline text-[#365CF5] mr-1"></i>
                Eligible leads will be atomically assigned to <strong>{{ auth()->user()->clean_name }}</strong>. Duplicates, DNC, Already Clients & invalid rows are safely skipped and logged.
            </div>
            <div class="flex items-center gap-2.5 flex-shrink-0">
                <a href="{{ route('leads.import') }}" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-primary">
                    <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                    <span>Confirm & Import {{ number_format($totalRows ?? count($sampleRows)) }} Rows</span>
                </button>
            </div>
        </div>
    </form>
</div>
@endsection
