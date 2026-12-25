<div class="space-y-4">
    <div class="crm-card p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Progress Updates Timeline</h3>
            <p class="text-xs" style="color: var(--text-muted);">Developer follow-ups, milestone progress notes, issues, and periodic reports in chronological order.</p>
        </div>
        <button type="button" onclick="openProjectModal('add-update-modal')" class="btn-primary text-xs py-2 px-4 cursor-pointer">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i> Add Progress Update
        </button>
    </div>

    @if($internalUpdates->isEmpty())
        <div class="crm-card p-10 text-center space-y-2">
            <i data-lucide="activity" class="w-10 h-10 mx-auto opacity-30" style="color: var(--text-muted);"></i>
            <h4 class="font-display font-bold text-sm" style="color: var(--text-primary);">No Progress Updates Yet</h4>
            <p class="text-xs" style="color: var(--text-muted);">Log a developer check-in or add a note on any milestone to build the project timeline.</p>
        </div>
    @else
        <div class="space-y-3">
            @foreach($internalUpdates as $upd)
                @php
                    $badgeTone = match($upd->update_type) {
                        'issue_delay' => 'badge-rose',
                        'project_completion', 'approval_received' => 'badge-emerald',
                        'milestone_progress', 'milestone_update' => 'badge-blue',
                        'weekly_report', 'monthly_report' => 'badge-amber',
                        default => 'badge-slate',
                    };
                @endphp
                <div class="crm-card p-4 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="crm-badge {{ $badgeTone }} text-[10px]">{{ $upd->type_label }}</span>
                            @if($upd->milestone)
                                <span class="text-xs font-semibold px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800" style="color: var(--text-secondary);">
                                    Milestone: {{ $upd->milestone->title }}
                                </span>
                            @elseif($upd->period_label)
                                <span class="text-xs font-bold" style="color: var(--text-primary);">{{ $upd->period_label }}</span>
                            @endif
                            @if($upd->source === 'auto_milestone')
                                <span class="text-[10px] font-medium" style="color: var(--text-muted);">· From Milestone</span>
                            @endif
                        </div>
                        <span class="text-[11px]" style="color: var(--text-muted);">
                            <strong style="color: var(--text-secondary);">{{ $upd->user?->clean_name }}</strong> · {{ $upd->created_at->copy()->timezone('Asia/Karachi')->format('M d, Y · h:i A') }} PKT
                        </span>
                    </div>

                    <p class="text-sm whitespace-pre-line leading-relaxed" style="color: var(--text-primary);">{{ $upd->summary }}</p>

                    @if($upd->document)
                        <div class="pt-1">
                            <a href="{{ route('documents.download', $upd->document->id) }}"
                               class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#365CF5] hover:underline">
                                <i data-lucide="paperclip" class="w-3.5 h-3.5"></i> {{ $upd->document->original_name }}
                            </a>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
