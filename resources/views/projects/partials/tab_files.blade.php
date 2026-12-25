<div class="space-y-4">
    <!-- Toolbar: Search, Category Filters & Upload -->
    <div class="crm-card p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="relative flex-1 min-w-[200px] max-w-sm">
                <i data-lucide="search" class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2" style="color: var(--text-muted);"></i>
                <input type="text" id="project-files-search" oninput="filterProjectFiles()" placeholder="Search files by name..." class="crm-input text-xs pl-8 py-2">
            </div>
            <button type="button" onclick="openProjectModal('upload-file-modal')" class="btn-primary text-xs py-2 px-4 cursor-pointer">
                <i data-lucide="upload" class="w-3.5 h-3.5"></i> Upload File
            </button>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" data-file-cat="all" onclick="setFileCategoryFilter('all', this)" class="file-cat-pill px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-[#365CF5] text-white cursor-pointer">
                All ({{ $projectFiles->count() }})
            </button>
            @foreach($fileCategories as $catKey => $catLabel)
                @php $catCount = $projectFiles->where('category', $catKey)->count(); @endphp
                @if($catCount > 0)
                    <button type="button" data-file-cat="{{ $catKey }}" onclick="setFileCategoryFilter('{{ $catKey }}', this)"
                            class="file-cat-pill px-2.5 py-1 rounded-lg text-[11px] font-semibold border crm-border cursor-pointer"
                            style="color: var(--text-secondary);">
                        {{ $catLabel }} ({{ $catCount }})
                    </button>
                @endif
            @endforeach
        </div>
    </div>

    <!-- Files List -->
    @if($projectFiles->isEmpty())
        <div class="crm-card p-10 text-center space-y-2">
            <i data-lucide="folder-open" class="w-10 h-10 mx-auto opacity-30" style="color: var(--text-muted);"></i>
            <h4 class="font-display font-bold text-sm" style="color: var(--text-primary);">No Files Uploaded Yet</h4>
            <p class="text-xs" style="color: var(--text-muted);">Upload payment receipts, project documents, client approvals, monthly reports, or delivery files.</p>
        </div>
    @else
        <div class="crm-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>File Name</th>
                            <th>Category</th>
                            <th>Uploaded By</th>
                            <th>Date</th>
                            <th>Size</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="project-files-tbody">
                        @foreach($projectFiles as $file)
                            @php
                                $ext = strtolower((string) $file->file_extension);
                                $canPreview = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif'], true);
                                $catLabel = $fileCategories[$file->category] ?? ucwords(str_replace('_', ' ', (string) $file->category));
                            @endphp
                            <tr class="project-file-row" data-name="{{ mb_strtolower($file->original_name) }}" data-cat="{{ $file->category }}">
                                <td>
                                    <div class="flex items-center gap-2.5">
                                        <span class="w-8 h-8 rounded-lg bg-[#365CF5]/10 text-[#365CF5] inline-flex items-center justify-center flex-shrink-0 text-[10px] font-extrabold uppercase">
                                            {{ $ext ?: 'FILE' }}
                                        </span>
                                        <span class="font-semibold text-xs truncate max-w-[260px]" style="color: var(--text-primary);" title="{{ $file->original_name }}">
                                            {{ $file->original_name }}
                                        </span>
                                    </div>
                                </td>
                                <td><span class="crm-badge badge-slate text-[10px]">{{ $catLabel }}</span></td>
                                <td class="text-xs" style="color: var(--text-secondary);">{{ $file->uploadedByUser?->clean_name ?? 'System' }}</td>
                                <td class="text-xs" style="color: var(--text-muted);">{{ $file->created_at?->copy()->timezone('Asia/Karachi')->format('M d, Y') }}</td>
                                <td class="text-xs" style="color: var(--text-muted);">{{ $file->formatted_size }}</td>
                                <td class="text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        @if($canPreview)
                                            <a href="{{ route('documents.preview', $file->id) }}" target="_blank" rel="noopener" class="btn-secondary text-xs py-1 px-2.5">
                                                Preview
                                            </a>
                                        @endif
                                        <a href="{{ route('documents.download', $file->id) }}" class="btn-primary text-xs py-1 px-2.5">
                                            Download
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

<!-- Upload Project File Modal -->
<div id="upload-file-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card max-w-md w-full p-6 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Upload Project File</h3>
            <button type="button" onclick="closeProjectModal('upload-file-modal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('projects.files.store', $project->id) }}" enctype="multipart/form-data" class="space-y-3.5">
            @csrf
            <div>
                <label class="crm-label">File Category *</label>
                <select name="category" required class="crm-select text-xs">
                    @foreach($fileCategories as $catKey => $catLabel)
                        <option value="{{ $catKey }}">{{ $catLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="crm-label">Select File * (Max 20 MB)</label>
                <input type="file" name="document" required class="crm-input text-xs py-1.5">
                <p class="text-[11px] mt-1" style="color: var(--text-muted);">Allowed: PDF, Word, Excel, PowerPoint, JPG, PNG, WebP, ZIP.</p>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t crm-border">
                <button type="button" onclick="closeProjectModal('upload-file-modal')" class="btn-secondary text-xs py-2 px-4 cursor-pointer">Cancel</button>
                <button type="submit" class="btn-primary text-xs py-2 px-5 cursor-pointer">Upload File</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
let activeFileCat = 'all';
function setFileCategoryFilter(cat, btn) {
    activeFileCat = cat;
    document.querySelectorAll('.file-cat-pill').forEach((p) => {
        const isCurrent = p.dataset.fileCat === cat;
        p.className = isCurrent
            ? 'file-cat-pill px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-[#365CF5] text-white cursor-pointer'
            : 'file-cat-pill px-2.5 py-1 rounded-lg text-[11px] font-semibold border crm-border cursor-pointer';
        p.style.color = isCurrent ? '' : 'var(--text-secondary)';
    });
    filterProjectFiles();
}
function filterProjectFiles() {
    const q = (document.getElementById('project-files-search')?.value || '').trim().toLowerCase();
    document.querySelectorAll('.project-file-row').forEach((row) => {
        const matchesCat = activeFileCat === 'all' || row.dataset.cat === activeFileCat;
        const matchesQuery = q === '' || (row.dataset.name || '').includes(q);
        row.classList.toggle('hidden', !(matchesCat && matchesQuery));
    });
}
</script>
@endpush
