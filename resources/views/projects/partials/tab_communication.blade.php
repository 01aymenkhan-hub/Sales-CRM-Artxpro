<div class="space-y-4">
    <!-- Summary & Quick Actions Bar -->
    <div class="crm-card p-4 flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-wrap items-center gap-6 text-xs">
            <div>
                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Last Client Update</div>
                <div class="font-bold mt-0.5 {{ $project->needsClientUpdate(7) ? 'text-amber-600 dark:text-amber-400' : '' }}" style="{{ $project->needsClientUpdate(7) ? '' : 'color: var(--text-primary);' }}">
                    {{ $project->last_client_update_at ? $project->last_client_update_at->copy()->timezone('Asia/Karachi')->format('M d, Y · h:i A') . ' PKT' : 'No client update logged yet' }}
                </div>
            </div>
            <div>
                <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Next Scheduled Follow-up</div>
                <div class="font-bold mt-0.5" style="color: var(--text-primary);">
                    {{ $project->next_followup_at ? $project->next_followup_at->copy()->timezone('Asia/Karachi')->format('M d, Y · h:i A') . ' PKT' : 'Not scheduled' }}
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($project->alreadyClient?->lead_id)
                <a href="{{ route('whatsapp.open_lead', $project->alreadyClient->lead_id) }}" class="btn-success text-xs py-2 px-3.5">
                    <i data-lucide="message-circle" class="w-3.5 h-3.5"></i> Open Client WhatsApp
                </a>
            @endif
            <button type="button" onclick="openClientCommModal('client_whatsapp_update')" class="btn-primary text-xs py-2 px-3.5 cursor-pointer">
                <i data-lucide="send" class="w-3.5 h-3.5"></i> Log Client Update
            </button>
            <button type="button" onclick="openClientCommModal('client_feedback')" class="btn-secondary text-xs py-2 px-3 cursor-pointer">
                Record Feedback
            </button>
            <button type="button" onclick="openClientCommModal('approval_received')" class="btn-secondary text-xs py-2 px-3 cursor-pointer">
                Log Approval
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Client Communication History (Manual Confirmed Logs) -->
        <div class="{{ $syncedWhatsAppMessages->isNotEmpty() ? 'lg:col-span-8' : 'lg:col-span-12' }} space-y-3">
            @forelse($clientUpdates as $upd)
                <div class="crm-card p-4 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="crm-badge {{ $upd->update_type === 'approval_received' ? 'badge-emerald' : ($upd->update_type === 'client_feedback' ? 'badge-amber' : 'badge-blue') }} text-[10px]">
                                {{ $upd->type_label }}
                            </span>
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800" style="color: var(--text-muted);">
                                {{ $upd->source === 'whatsapp_sync' ? 'Auto Synced' : 'Manual Log' }}
                            </span>
                            @if($upd->shared_in_client_group)
                                <span class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">✓ Confirmed Shared with Client</span>
                            @endif
                        </div>
                        <span class="text-[11px]" style="color: var(--text-muted);">
                            {{ $upd->user?->clean_name }} · {{ $upd->created_at->copy()->timezone('Asia/Karachi')->format('M d, Y · h:i A') }} PKT
                        </span>
                    </div>

                    <p class="text-sm whitespace-pre-line leading-relaxed" style="color: var(--text-primary);">{{ $upd->summary }}</p>

                    <div class="flex flex-wrap items-center gap-4 text-xs">
                        @if($upd->next_followup_at)
                            <span style="color: var(--text-muted);">
                                Follow-up set: <strong style="color: var(--text-primary);">{{ $upd->next_followup_at->copy()->timezone('Asia/Karachi')->format('M d, Y · h:i A') }}</strong>
                            </span>
                        @endif
                        @if($upd->document)
                            <a href="{{ route('documents.download', $upd->document->id) }}" class="inline-flex items-center gap-1 font-semibold text-[#365CF5] hover:underline">
                                <i data-lucide="paperclip" class="w-3.5 h-3.5"></i> {{ $upd->document->original_name }}
                            </a>
                        @endif
                    </div>
                </div>
            @empty
                <div class="crm-card p-10 text-center space-y-2">
                    <i data-lucide="message-square" class="w-10 h-10 mx-auto opacity-30" style="color: var(--text-muted);"></i>
                    <h4 class="font-display font-bold text-sm" style="color: var(--text-primary);">No Client Updates Logged Yet</h4>
                    <p class="text-xs max-w-md mx-auto" style="color: var(--text-muted);">
                        Confirm updates shared in the client's WhatsApp group, log client feedback, or attach shared monthly reports here.
                    </p>
                </div>
            @endforelse
        </div>

        <!-- Official Synced WhatsApp Messages Sidebar (Shown only when synced messages exist) -->
        @if($syncedWhatsAppMessages->isNotEmpty())
            <div class="lg:col-span-4 crm-card p-4 space-y-3 h-fit">
                <div class="flex items-center justify-between pb-2 border-b crm-border">
                    <h4 class="font-display font-bold text-xs uppercase tracking-wider" style="color: var(--text-muted);">Synced WhatsApp Messages</h4>
                    <span class="crm-badge badge-emerald text-[10px]">Official API</span>
                </div>
                <div class="space-y-2.5">
                    @foreach($syncedWhatsAppMessages as $msg)
                        <div class="p-2.5 rounded-xl border crm-border text-xs" style="background-color: var(--bg-card-subtle);">
                            <div class="flex items-center justify-between text-[10px] mb-1" style="color: var(--text-muted);">
                                <span class="font-bold">{{ $msg->direction === 'outbound' ? 'Team' : 'Client' }}</span>
                                <span>{{ $msg->created_at?->diffForHumans() }}</span>
                            </div>
                            <p class="line-clamp-3" style="color: var(--text-primary);">{{ $msg->body ?: '[' . ucfirst((string) $msg->message_type) . ']' }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>

<!-- Log Client Communication Modal -->
<div id="client-comm-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card max-w-lg w-full max-h-[90vh] overflow-y-auto p-6 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Log Client Communication</h3>
            <button type="button" onclick="closeProjectModal('client-comm-modal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('projects.updates.store', $project->id) }}" enctype="multipart/form-data" class="space-y-3.5">
            @csrf
            <input type="hidden" name="channel" value="client">
            <input type="hidden" name="tab" value="communication">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="crm-label">Communication Type *</label>
                    <select id="client-comm-type" name="update_type" required class="crm-select text-xs">
                        @foreach(\App\Models\ProjectUpdate::CLIENT_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}">{{ $tLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Schedule Next Follow-up (Optional)</label>
                    <input type="datetime-local" name="next_followup_at" class="crm-input text-xs">
                </div>
            </div>

            <div>
                <label class="crm-label">Update / Feedback Summary *</label>
                <textarea name="summary" rows="3" required placeholder="What update was shared with the client, or what feedback/approval did they give?" class="crm-input text-xs"></textarea>
            </div>

            <div>
                <label class="crm-label">Attach Shared Report / Approval Screenshot (Optional)</label>
                <input type="file" name="attachment" class="crm-input text-xs py-1.5">
            </div>

            <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer text-emerald-700 dark:text-emerald-300">
                <input type="checkbox" name="shared_in_client_group" value="1" checked class="rounded border-emerald-400 text-emerald-600">
                Confirm this update was shared with the client
            </label>

            <div class="flex justify-end gap-2 pt-3 border-t crm-border">
                <button type="button" onclick="closeProjectModal('client-comm-modal')" class="btn-secondary text-xs py-2 px-4 cursor-pointer">Cancel</button>
                <button type="submit" class="btn-primary text-xs py-2 px-5 cursor-pointer">Save Record</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function openClientCommModal(type) {
    const sel = document.getElementById('client-comm-type');
    if (sel && type) sel.value = type;
    openProjectModal('client-comm-modal');
}
</script>
@endpush
