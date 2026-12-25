@php
    $currentMs = $project->current_milestone;
    $nextMs = $project->next_milestone;
    $deadline = $project->upcoming_deadline;
    $latestDevUpdate = $internalUpdates->first();
    $latestClientComm = $clientUpdates->first();
@endphp

<div class="space-y-5">
    <!-- 5-Second Executive Summary Strip -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="crm-card p-4">
            <div class="flex items-center justify-between text-xs mb-1.5">
                <span class="font-semibold" style="color: var(--text-muted);">
                    {{ $project->isRetainer() && $activeCycle ? 'Current Cycle Progress' : 'Overall Progress' }}
                </span>
                <span class="font-display font-extrabold text-base text-[#365CF5]">{{ $project->progress_percent }}%</span>
            </div>
            <div class="h-2 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                <div class="h-full rounded-full transition-all duration-300 {{ $health['key'] === 'delayed' ? 'bg-rose-500' : ($project->progress_percent >= 100 ? 'bg-emerald-500' : 'bg-[#365CF5]') }}"
                     style="width: {{ $project->progress_percent }}%"></div>
            </div>
            <div class="text-[11px] mt-2" style="color: var(--text-muted);">
                @if($totalMsCount > 0)
                    <strong>{{ $completedMsCount }}</strong> of <strong>{{ $totalMsCount }}</strong> milestones completed
                    @if($project->use_weighted_progress) · Weighted @endif
                @else
                    No milestones configured yet
                @endif
            </div>
        </div>

        <div class="crm-card p-4">
            <div class="text-xs font-semibold" style="color: var(--text-muted);">Current Milestone</div>
            <div class="font-display font-bold text-sm mt-1 truncate" style="color: var(--text-primary);">
                {{ $currentMs?->title ?? ($project->status === 'completed' ? 'All Milestones Complete' : 'None Active') }}
            </div>
            <div class="text-[11px] mt-1.5 truncate" style="color: var(--text-muted);">
                Next: <strong style="color: var(--text-secondary);">{{ $nextMs?->title ?? 'Final stage' }}</strong>
            </div>
        </div>

        <div class="crm-card p-4">
            <div class="text-xs font-semibold" style="color: var(--text-muted);">
                {{ $project->isRetainer() ? 'Reporting / Renewal' : 'Upcoming Deadline' }}
            </div>
            <div class="font-display font-bold text-sm mt-1" style="color: var(--text-primary);">
                {{ $deadline ? $deadline->format('M d, Y') : 'Not Set' }}
            </div>
            <div class="text-[11px] mt-1.5" style="color: var(--text-muted);">
                Health: <strong class="{{ $health['key'] === 'delayed' ? 'text-rose-600 dark:text-rose-400' : ($health['key'] === 'at_risk' ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400') }}">{{ $health['label'] }}</strong>
            </div>
        </div>

        <div class="crm-card p-4 border-l-4 {{ $health['key'] === 'delayed' ? 'border-l-rose-500' : ($health['key'] === 'at_risk' ? 'border-l-amber-500' : 'border-l-[#365CF5]') }}">
            <div class="text-xs font-semibold" style="color: var(--text-muted);">Next Required Action</div>
            <div class="font-semibold text-xs mt-1.5 leading-snug" style="color: var(--text-primary);">
                {{ $project->next_required_action }}
            </div>
            <div class="text-[11px] mt-1" style="color: var(--text-muted);">{{ $health['reason'] }}</div>
        </div>
    </div>

    <!-- Recurring Service Active Cycle Banner (Only for Recurring Retainers) -->
    @if($project->isRetainer() && $activeCycle)
        <div class="crm-card p-4 flex flex-wrap items-center justify-between gap-3 border-l-4 border-l-amber-500">
            <div>
                <div class="flex items-center gap-2">
                    <span class="crm-badge badge-amber text-[10px]">Active {{ ucfirst($activeCycle->cadence) }} Cycle</span>
                    <span class="font-display font-bold text-sm" style="color: var(--text-primary);">{{ $activeCycle->label }}</span>
                </div>
                <p class="text-xs mt-1" style="color: var(--text-muted);">
                    Period: {{ $activeCycle->start_date->format('M d, Y') }} – {{ $activeCycle->end_date->format('M d, Y') }}
                    @if($activeCycle->reporting_date) · Report Due: <strong>{{ $activeCycle->reporting_date->format('M d, Y') }}</strong> @endif
                    @if($project->renewal_date) · Renewal: <strong>{{ $project->renewal_date->format('M d, Y') }}</strong> @endif
                </p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" onclick="openProjectModal('next-cycle-modal')" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Start Next Cycle
                </button>
            </div>
        </div>
    @endif

    <!-- Visual Milestone Roadmap -->
    <div class="crm-card p-5">
        <div class="flex items-center justify-between gap-2 mb-4">
            <div>
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Project Roadmap</h3>
                <p class="text-xs" style="color: var(--text-muted);">Visual progress across delivery stages</p>
            </div>
            <a href="{{ route('projects.show', ['project' => $project->id, 'tab' => 'milestones']) }}" class="text-xs font-semibold text-[#365CF5] hover:underline">
                Manage Milestones →
            </a>
        </div>

        @if($activeMilestones->isEmpty())
            <div class="p-6 text-center rounded-xl border border-dashed crm-border text-xs" style="color: var(--text-muted);">
                No milestones added yet.
                <a href="{{ route('projects.show', ['project' => $project->id, 'tab' => 'milestones']) }}" class="text-[#365CF5] font-semibold hover:underline ml-1">Add milestones or apply a template →</a>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-{{ min(5, max(2, $activeMilestones->count())) }} gap-3">
                @foreach($activeMilestones as $idx => $ms)
                    @php
                        $isDone = $ms->status === 'completed';
                        $isOverdue = $ms->is_overdue;
                        $isCurrent = $currentMs && $currentMs->id === $ms->id;
                        $isHold = $ms->status === 'on_hold';
                        $borderClass = $isDone
                            ? 'border-emerald-300 dark:border-emerald-800 bg-emerald-50/50 dark:bg-emerald-950/20'
                            : ($isOverdue
                                ? 'border-rose-300 dark:border-rose-800 bg-rose-50/50 dark:bg-rose-950/20'
                                : ($isCurrent
                                    ? 'border-[#365CF5] bg-[#365CF5]/5'
                                    : 'crm-border'));
                    @endphp
                    <a href="{{ route('projects.show', ['project' => $project->id, 'tab' => 'milestones']) }}"
                       class="p-3.5 rounded-xl border transition-all hover:shadow-sm block {{ $borderClass }}">
                        <div class="flex items-center justify-between gap-1.5 mb-2">
                            <span class="w-6 h-6 rounded-full text-[11px] font-bold inline-flex items-center justify-center
                                {{ $isDone ? 'bg-emerald-500 text-white' : ($isOverdue ? 'bg-rose-500 text-white' : ($isCurrent ? 'bg-[#365CF5] text-white' : 'bg-slate-200 dark:bg-slate-800 text-slate-600 dark:text-slate-300')) }}">
                                @if($isDone) ✓ @else {{ $idx + 1 }} @endif
                            </span>
                            <span class="crm-badge {{ $isOverdue ? 'badge-rose' : $ms->status_badge_class }} text-[10px]">
                                {{ $isOverdue ? 'Overdue' : ($isHold ? 'On Hold' : $ms->status_label) }}
                            </span>
                        </div>
                        <div class="font-bold text-xs leading-snug" style="color: var(--text-primary);">{{ $ms->title }}</div>
                        <div class="text-[11px] mt-1.5 flex items-center justify-between gap-1" style="color: var(--text-muted);">
                            <span class="truncate">{{ $ms->assigned_to_name ?: ($project->assigned_team_member ?: 'Unassigned') }}</span>
                            @if($ms->due_date)
                                <span class="flex-shrink-0 font-semibold {{ $isOverdue ? 'text-rose-600 dark:text-rose-400' : '' }}">{{ $ms->due_date->format('M d') }}</span>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Bottom 2-Column Overview: Project Team + Latest Updates -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Project Team -->
        <div class="lg:col-span-4 crm-card p-5 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Project Team</h3>
                <a href="{{ route('projects.show', ['project' => $project->id, 'tab' => 'settings']) }}" class="text-xs font-semibold text-[#365CF5] hover:underline">Edit</a>
            </div>

            <div class="space-y-3 text-xs">
                <div class="p-3 rounded-xl border crm-border flex items-center justify-between gap-2" style="background-color: var(--bg-card-subtle);">
                    <div>
                        <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Sales Owner</div>
                        <div class="font-bold mt-0.5" style="color: var(--text-primary);">{{ $project->owner?->clean_name ?? 'Unassigned' }}</div>
                        @if($project->owner?->email)
                            <div class="text-[11px]" style="color: var(--text-muted);">{{ $project->owner->email }}</div>
                        @endif
                    </div>
                    <span class="crm-badge badge-blue text-[10px]">Sales</span>
                </div>

                <div class="p-3 rounded-xl border crm-border flex items-center justify-between gap-2" style="background-color: var(--bg-card-subtle);">
                    <div>
                        <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Assigned Developer / Team</div>
                        <div class="font-bold mt-0.5" style="color: var(--text-primary);">{{ $project->assigned_team_member ?: 'Not Assigned Yet' }}</div>
                        @if($project->assigned_team_role)
                            <div class="text-[11px]" style="color: var(--text-muted);">{{ $project->assigned_team_role }}</div>
                        @endif
                    </div>
                    <span class="crm-badge badge-slate text-[10px]">Delivery</span>
                </div>

                <div class="p-3 rounded-xl border crm-border" style="background-color: var(--bg-card-subtle);">
                    <div class="text-[10px] font-bold uppercase" style="color: var(--text-muted);">Client Contact</div>
                    <div class="font-bold mt-0.5" style="color: var(--text-primary);">{{ $project->alreadyClient?->client_name ?: $project->alreadyClient?->business_name }}</div>
                    <div class="text-[11px] mt-0.5 space-x-2" style="color: var(--text-muted);">
                        @if($project->alreadyClient?->phone)
                            <span>{{ $project->alreadyClient->phone }}</span>
                        @endif
                        @if($project->alreadyClient?->email)
                            <span>· {{ $project->alreadyClient->email }}</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <!-- Latest Updates & Client Status -->
        <div class="lg:col-span-8 crm-card p-5 space-y-4">
            <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">Latest Updates &amp; Communication</h3>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="p-4 rounded-xl border crm-border space-y-2" style="background-color: var(--bg-card-subtle);">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">Latest Progress Update</span>
                        <a href="{{ route('projects.show', ['project' => $project->id, 'tab' => 'updates']) }}" class="text-[11px] font-semibold text-[#365CF5] hover:underline">View all</a>
                    </div>
                    @if($latestDevUpdate)
                        <div class="text-xs font-semibold" style="color: var(--text-primary);">{{ $latestDevUpdate->type_label }}</div>
                        <p class="text-xs leading-relaxed line-clamp-3" style="color: var(--text-secondary);">{{ $latestDevUpdate->summary }}</p>
                        <div class="text-[11px]" style="color: var(--text-muted);">
                            {{ $latestDevUpdate->user?->clean_name }} · {{ $latestDevUpdate->created_at->diffForHumans() }}
                        </div>
                    @else
                        <p class="text-xs py-2" style="color: var(--text-muted);">No developer or progress updates logged yet.</p>
                    @endif
                </div>

                <div class="p-4 rounded-xl border crm-border space-y-2" style="background-color: var(--bg-card-subtle);">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">Last Client Communication</span>
                        <a href="{{ route('projects.show', ['project' => $project->id, 'tab' => 'communication']) }}" class="text-[11px] font-semibold text-[#365CF5] hover:underline">View all</a>
                    </div>
                    @if($latestClientComm)
                        <div class="text-xs font-semibold text-emerald-700 dark:text-emerald-400">{{ $latestClientComm->type_label }}</div>
                        <p class="text-xs leading-relaxed line-clamp-3" style="color: var(--text-secondary);">{{ $latestClientComm->summary }}</p>
                        <div class="text-[11px]" style="color: var(--text-muted);">
                            {{ $latestClientComm->user?->clean_name }} · {{ $latestClientComm->created_at->diffForHumans() }}
                        </div>
                    @else
                        <p class="text-xs py-2" style="color: var(--text-muted);">No client communication logged yet.</p>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3 pt-2 border-t crm-border text-xs">
                <div class="inline-flex items-center gap-1.5" style="color: var(--text-secondary);">
                    <i data-lucide="calendar-clock" class="w-3.5 h-3.5 text-[#365CF5]"></i>
                    Next Follow-up:
                    <strong style="color: var(--text-primary);">{{ $project->next_followup_at ? $project->next_followup_at->copy()->timezone('Asia/Karachi')->format('M d, Y · h:i A') : 'Not scheduled' }}</strong>
                </div>
                @if($project->pending_client_approval)
                    <span class="crm-badge badge-amber text-[10px]">Pending Client Approval</span>
                @endif
            </div>
        </div>
    </div>

    <!-- Previous Cycles History (For Recurring Retainers with >1 Cycle) -->
    @if($project->isRetainer() && $project->cycles->count() > 1)
        <div class="crm-card p-5">
            <h3 class="font-display font-bold text-sm mb-3" style="color: var(--text-primary);">Service Cycle History ({{ $project->cycles->count() }})</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                @foreach($project->cycles as $cyc)
                    <div class="p-3 rounded-xl border crm-border text-xs" style="background-color: var(--bg-card-subtle);">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold" style="color: var(--text-primary);">{{ $cyc->label }}</span>
                            <span class="crm-badge {{ $cyc->status === 'active' ? 'badge-blue' : 'badge-emerald' }} text-[10px]">{{ ucfirst($cyc->status) }}</span>
                        </div>
                        <div class="text-[11px] mt-1" style="color: var(--text-muted);">{{ $cyc->start_date->format('M d') }} – {{ $cyc->end_date->format('M d, Y') }}</div>
                        <div class="mt-2 flex items-center justify-between text-[11px]">
                            <span style="color: var(--text-muted);">Cycle Progress</span>
                            <span class="font-bold">{{ $cyc->progress_percent }}%</span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
