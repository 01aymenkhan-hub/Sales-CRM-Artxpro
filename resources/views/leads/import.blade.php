@extends('layouts.app')

@section('title', 'Direct Lead Import (CSV & Excel)')
@section('header_title', 'Direct Lead Import')
@section('header_subtitle', 'Upload .csv, .xls, or .xlsx files and import leads in one click with automatic header detection & duplicate protection')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Direct 1-Click Upload Card -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="crm-card p-6 lg:col-span-7">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display font-bold text-lg">Import Prospect Spreadsheet</h2>
                    <p class="text-xs mt-0.5" style="color: var(--text-muted);">Headers are recognized automatically — select your file, choose sources, and click Import Leads</p>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="crm-badge badge-emerald">.CSV</span>
                    <span class="crm-badge badge-blue">.XLS</span>
                    <span class="crm-badge badge-purple">.XLSX</span>
                </div>
            </div>

            <form action="{{ route('leads.import.direct') }}" method="POST" enctype="multipart/form-data" class="space-y-4" id="lead-import-upload-form">
                @csrf
                <label for="import_file" id="dropzone-label"
                       class="flex flex-col items-center justify-center w-full h-44 border-2 border-dashed rounded-2xl cursor-pointer transition-all hover:border-[#365CF5] hover:bg-[#365CF5]/[0.03] crm-border crm-subtle p-6 text-center">
                    <div class="w-13 h-13 rounded-2xl bg-gradient-to-br from-[#365CF5]/15 to-[#13B8A6]/15 text-[#365CF5] flex items-center justify-center mb-3 p-3">
                        <i data-lucide="file-spreadsheet" class="w-7 h-7"></i>
                    </div>
                    <p class="font-display font-bold text-sm" id="selected-file-name">Click to browse or drop a CSV, XLS, or XLSX file</p>
                    <p class="text-xs mt-1" style="color: var(--text-muted);">Required columns: <strong>Business Name</strong> &amp; <strong>Phone Number</strong> · Up to 15 MB</p>
                    <input id="import_file" name="import_file" type="file" accept=".csv,.xls,.xlsx" required class="hidden">
                </label>

                <!-- Always-visible Source of Lead & Source of Person Selectors -->
                <div id="import-source-selectors" class="p-4 rounded-2xl border border-[#365CF5]/30 bg-[#365CF5]/[0.04] dark:bg-[#365CF5]/10 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-display font-bold text-xs flex items-center gap-1.5" style="color: var(--text-primary);">
                            <i data-lucide="tag" class="w-3.5 h-3.5 text-[#365CF5]"></i> Lead Attribution (Saved on Every Imported Lead)
                        </span>
                        <span class="crm-badge badge-blue !text-[10px]">Required</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="source_of_lead" class="crm-label">Source of Lead <span class="text-rose-500">*</span></label>
                            <select name="source_of_lead" id="source_of_lead" required class="crm-select text-xs">
                                <option value="">-- Select Source of Lead --</option>
                                @foreach(\App\Models\Lead::SOURCE_OF_LEAD_OPTIONS as $opt)
                                    <option value="{{ $opt }}" {{ old('source_of_lead') === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="source_of_person" class="crm-label">Source of Person <span class="text-rose-500">*</span></label>
                            <select name="source_of_person" id="source_of_person" required class="crm-select text-xs">
                                <option value="">-- Select Source of Person --</option>
                                @foreach(\App\Models\Lead::SOURCE_OF_PERSON_OPTIONS as $opt)
                                    <option value="{{ $opt }}" {{ old('source_of_person') === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <div class="flex items-center gap-2 text-xs" style="color: var(--text-muted);">
                        <i data-lucide="shield-check" class="w-4 h-4 text-teal-500"></i>
                        <span>Phone numbers preserved verbatim (leading zeros &amp; + prefixes intact)</span>
                    </div>
                    <button type="submit" id="direct-import-submit-btn" class="btn-primary">
                        <i data-lucide="upload-cloud" class="w-4 h-4"></i>
                        <span>Import Leads</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Built-in Safeguards Panel -->
        <div class="crm-card p-6 lg:col-span-5 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <h3 class="font-display font-bold text-base flex items-center gap-2">
                    <i data-lucide="shield-alert" class="w-5 h-5 text-[#365CF5]"></i> Import Rules &amp; Safeguards
                </h3>
                <a href="{{ route('leads.import.sample') }}" class="btn-success text-xs py-1.5 px-3">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i> Demo Excel (.xlsx)
                </a>
            </div>
            <div class="space-y-3 text-xs">
                <div class="p-3 rounded-xl crm-subtle border crm-border flex items-start gap-2.5">
                    <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-500 flex-shrink-0 mt-0.5"></i>
                    <div>
                        <strong class="block" style="color: var(--text-primary);">Only 2 Required Fields — One-Click Import</strong>
                        <span style="color: var(--text-muted);">Only <strong>Business Name</strong> and <strong>Phone Number</strong> are required. Supported headers are detected automatically without a mapping step.</span>
                    </div>
                </div>
                <div class="p-3 rounded-xl crm-subtle border crm-border flex items-start gap-2.5">
                    <i data-lucide="sliders-horizontal" class="w-4 h-4 text-[#365CF5] flex-shrink-0 mt-0.5"></i>
                    <div>
                        <strong class="block" style="color: var(--text-primary);">Optional Supported Columns</strong>
                        <span style="color: var(--text-muted);"><strong>City</strong>, <strong>Area</strong>, <strong>Campaign/Category</strong>, <strong>Country</strong>, <strong>Email Address</strong>, <strong>Website Link</strong>, <strong>Client Name</strong>, and <strong>Notes</strong> are imported when present and safely skipped when blank.</span>
                    </div>
                </div>
                <div class="p-3 rounded-xl crm-subtle border crm-border flex items-start gap-2.5">
                    <i data-lucide="copy-x" class="w-4 h-4 text-amber-500 flex-shrink-0 mt-0.5"></i>
                    <div>
                        <strong class="block" style="color: var(--text-primary);">Within-File &amp; Cross-CRM Duplicate Protection</strong>
                        <span style="color: var(--text-muted);">Checks normalized phone numbers against duplicates in the same file and against both primary and secondary phone numbers across all Bookers.</span>
                    </div>
                </div>
                <div class="p-3 rounded-xl crm-subtle border crm-border flex items-start gap-2.5">
                    <i data-lucide="shield-ban" class="w-4 h-4 text-rose-500 flex-shrink-0 mt-0.5"></i>
                    <div>
                        <strong class="block" style="color: var(--text-primary);">DNC, Already Clients &amp; Not Interested Holds</strong>
                        <span style="color: var(--text-muted);">Every row is automatically screened against Global DNC, Official Clients, and active 2-month Not Interested holds.</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Previous Import Batches History -->
    <div class="crm-card overflow-hidden">
        <div class="p-4 border-b crm-border flex items-center justify-between">
            <h3 class="font-display font-bold text-sm">Import Batch History</h3>
            <span class="text-xs" style="color: var(--text-muted);">All historical runs with row-level audit trails</span>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Batch / File</th>
                        <th>Format &amp; Sheet</th>
                        @if(auth()->user()->isAdmin())<th>Imported By</th>@endif
                        <th>Total</th>
                        <th>Imported</th>
                        <th>Duplicate</th>
                        <th>Blocked (DNC / Client / NI)</th>
                        <th>Invalid</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($batches as $batch)
                        <tr>
                            <td>
                                <div class="font-semibold text-sm">{{ $batch->filename }}</div>
                                <div class="text-[11px]" style="color: var(--text-muted);">{{ $batch->created_at->format('M d, Y g:i A') }}</div>
                            </td>
                            <td>
                                <span class="crm-badge badge-blue">{{ $batch->file_format ?: 'CSV' }}</span>
                                @if($batch->selected_sheet)
                                    <span class="block text-[11px] mt-0.5" style="color: var(--text-muted);">{{ $batch->selected_sheet }}</span>
                                @endif
                            </td>
                            @if(auth()->user()->isAdmin())
                                <td class="text-xs"><x-user-name :user="$batch->user" size="xs" fallback="User" /></td>
                            @endif
                            <td class="font-semibold">{{ $batch->total_rows }}</td>
                            <td><span class="crm-badge badge-emerald">{{ $batch->imported_rows }}</span></td>
                            <td><span class="crm-badge badge-amber">{{ $batch->duplicate_rows }}</span></td>
                            <td class="text-xs">
                                {{ $batch->dnc_blocked_rows }} DNC · {{ $batch->already_client_blocked_rows }} Client · {{ $batch->not_interested_blocked_rows }} NI
                            </td>
                            <td><span class="crm-badge {{ $batch->error_rows > 0 ? 'badge-rose' : 'badge-slate' }}">{{ $batch->error_rows }}</span></td>
                            <td class="text-right">
                                <div class="inline-flex items-center gap-2">
                                    <a href="{{ route('leads.import.batch', $batch->id) }}" class="btn-secondary text-xs py-1 px-2.5">Details</a>
                                    @if(($batch->total_rows - $batch->imported_rows) > 0)
                                        <a href="{{ route('leads.import.errors', $batch->id) }}" class="btn-secondary text-xs py-1 px-2.5 text-rose-500" title="Download Error Report CSV">
                                            <i data-lucide="download" class="w-3.5 h-3.5"></i>
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()->isAdmin() ? 9 : 8 }}" class="text-center py-10 text-sm" style="color: var(--text-muted);">No spreadsheets imported yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($batches->hasPages())
            <div class="p-4 border-t crm-border">{{ $batches->links() }}</div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('lead-import-upload-form');
    const fileInput = document.getElementById('import_file');
    const dropzone = document.getElementById('dropzone-label');
    const fileNameEl = document.getElementById('selected-file-name');
    const submitBtn = document.getElementById('direct-import-submit-btn');

    function updateSelectedFileLabel(file) {
        if (!file || !fileNameEl) return;
        const sizeKb = (file.size / 1024).toFixed(1);
        fileNameEl.textContent = `${file.name} (${sizeKb} KB) — Ready to import`;
        fileNameEl.classList.add('text-[#365CF5]');
    }

    if (fileInput) {
        fileInput.addEventListener('change', () => {
            if (fileInput.files && fileInput.files.length > 0) {
                updateSelectedFileLabel(fileInput.files[0]);
            }
        });
    }

    if (dropzone && fileInput) {
        ['dragenter', 'dragover'].forEach((evtName) => {
            dropzone.addEventListener(evtName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.add('border-[#365CF5]', 'bg-[#365CF5]/[0.06]');
            });
        });

        ['dragleave', 'drop'].forEach((evtName) => {
            dropzone.addEventListener(evtName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.remove('border-[#365CF5]', 'bg-[#365CF5]/[0.06]');
            });
        });

        dropzone.addEventListener('drop', (e) => {
            const dt = e.dataTransfer;
            if (dt && dt.files && dt.files.length > 0) {
                fileInput.files = dt.files;
                updateSelectedFileLabel(dt.files[0]);
            }
        });
    }

    if (form && submitBtn) {
        form.addEventListener('submit', () => {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span>Importing Leads...</span>';
        });
    }
});
</script>
@endpush
