@extends('layouts.app')

@section('title', 'Map Spreadsheet Columns')
@section('header_title', 'Map Spreadsheet Columns — ' . $originalName)
@section('header_subtitle', strtoupper($format) . ' · ' . $totalRows . ' data rows detected')

@section('content')
<div class="space-y-6">
    @if(count($sheets) > 1)
    <div class="crm-card p-4 flex flex-wrap items-center gap-3">
        <form method="POST" action="{{ route('leads.import.sheet') }}" class="flex items-center gap-2.5">
            @csrf
            <label class="text-xs font-bold" style="color: var(--text-primary);">Worksheet:</label>
            <select name="sheet_name" onchange="this.form.submit()" class="crm-select text-xs w-auto">
                @foreach($sheets as $sh)
                    <option value="{{ $sh }}" {{ $selectedSheet === $sh ? 'selected' : '' }}>{{ $sh }}</option>
                @endforeach
            </select>
        </form>
    </div>
    @endif

    <div class="crm-card p-6">
        <form method="POST" action="{{ route('leads.import.process') }}" class="space-y-6">
            @csrf
            <input type="hidden" name="selected_sheet" value="{{ $selectedSheet }}">

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="crm-label">Company Name <span class="text-rose-500">* Compulsory</span></label>
                    <select name="col_business_name" required class="crm-select text-xs">
                        <option value="">-- Select Column --</option>
                        @foreach($headers as $h)
                            <option value="{{ $h }}" {{ ($suggestedMapping['col_business_name'] ?? '') === $h ? 'selected' : '' }}>{{ $h }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Contact Number <span class="text-rose-500">* Compulsory</span></label>
                    <select name="col_phone" required class="crm-select text-xs">
                        <option value="">-- Select Column --</option>
                        @foreach($headers as $h)
                            <option value="{{ $h }}" {{ ($suggestedMapping['col_phone'] ?? '') === $h ? 'selected' : '' }}>{{ $h }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Lead Name <span class="text-rose-500">* Compulsory</span></label>
                    <select name="col_client_name" required class="crm-select text-xs">
                        <option value="">-- Select Column --</option>
                        @foreach($headers as $h)
                            <option value="{{ $h }}" {{ ($suggestedMapping['col_client_name'] ?? '') === $h ? 'selected' : '' }}>{{ $h }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 pt-4 border-t crm-border">
                @php
                    $optFields = [
                        'col_designation' => 'Designation (Optional)',
                        'col_birthday' => 'Birthday (Optional)',
                        'col_email' => 'Email Address (Optional)',
                        'col_source_of_lead' => 'Lead Source Column',
                        'col_service' => 'Service Column',
                        'col_city' => 'City',
                        'col_location' => 'Area / Location',
                        'col_website' => 'Website',
                        'col_industry' => 'Industry',
                        'col_country' => 'Country',
                        'col_notes' => 'Notes',
                    ];
                @endphp
                @foreach($optFields as $fieldKey => $fieldLabel)
                    <div>
                        <label class="crm-label">{{ $fieldLabel }}</label>
                        <select name="{{ $fieldKey }}" class="crm-select text-xs">
                            <option value="">— Skip —</option>
                            @foreach($headers as $h)
                                <option value="{{ $h }}" {{ ($suggestedMapping[$fieldKey] ?? '') === $h ? 'selected' : '' }}>{{ $h }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach

                <div>
                    <label class="crm-label">Fallback Lead Source *</label>
                    <select name="source_of_lead" required class="crm-select text-xs">
                        @foreach($leadSources as $src)
                            <option value="{{ $src }}" {{ $sourceOfLead === $src ? 'selected' : '' }}>{{ $src }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if(auth()->user()->isAdmin())
                <div class="pt-4 border-t crm-border grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="crm-label">Assignment Mode</label>
                        <select name="assignment_mode" class="crm-select text-xs">
                            <option value="pool">Keep in Unassigned Distribution Pool</option>
                            <option value="equal_split">Equal Round-Robin Split Across All Active Sales Persons</option>
                            <option value="specific">Assign All to Specific Sales Person Below</option>
                        </select>
                    </div>
                    <div>
                        <label class="crm-label">Specific Sales Person (if selected)</label>
                        <select name="specific_user_id" class="crm-select text-xs">
                            <option value="">-- Choose Sales Person --</option>
                            @foreach($salesPersons as $sp)
                                <option value="{{ $sp->id }}">{{ $sp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif

            <div class="flex justify-end gap-3 pt-4 border-t crm-border">
                <a href="{{ route('leads.import') }}" class="btn-secondary text-xs py-2.5 px-4">Cancel</a>
                <button type="submit" class="btn-primary text-xs py-2.5 px-6 cursor-pointer">Run Import Now</button>
            </div>
        </form>
    </div>

    <!-- Sample Preview Table -->
    <div class="crm-card overflow-hidden">
        <div class="p-4 border-b crm-border">
            <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Preview (First {{ count($sampleRows) }} Rows)</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table text-xs">
                <thead>
                    <tr>
                        @foreach($headers as $h)
                            <th>{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($sampleRows as $r)
                        <tr>
                            @foreach($headers as $h)
                                <td>{{ $r[$h] ?? '' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
