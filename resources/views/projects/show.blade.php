@extends('layouts.app')

@section('title', $project->project_title)
@section('header_title', $project->project_title)
@section('header_subtitle', ($project->alreadyClient?->business_name ?? 'Client') . ' · ' . ($project->service?->name ?? 'Service Delivery'))

@section('content')
<div class="space-y-6">
    <!-- Top Summary Bar -->
    <div class="crm-card p-5 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2 mb-1.5">
                <span class="crm-badge {{ $project->status === 'active' ? 'badge-emerald' : ($project->status === 'completed' ? 'badge-blue' : 'badge-amber') }}">
                    {{ ucwords(str_replace('_', ' ', $project->status)) }}
                </span>
                <span class="crm-badge {{ $project->delivery_type === 'recurring_retainer' ? 'badge-amber' : 'badge-blue' }}">
                    {{ $project->delivery_type === 'recurring_retainer' ? 'Recurring Retainer (' . ucfirst($project->retainer_cadence ?: 'monthly') . ')' : 'Milestone-Based Project' }}
                </span>
                <span class="crm-badge {{ $project->client_type === 'existing_client' ? 'badge-emerald' : 'badge-slate' }}">
                    {{ $project->client_type === 'existing_client' ? 'Existing Client Upsell' : 'New Client Acquisition' }}
                </span>
            </div>
            <h2 class="font-display font-extrabold text-xl" style="color: var(--text-primary);">{{ $project->project_title }}</h2>
            <p class="text-xs mt-1" style="color: var(--text-muted);">
                Client: <a href="{{ route('already_clients.show', $project->already_client_id) }}" class="font-semibold text-[#365CF5] hover:underline">{{ $project->alreadyClient?->business_name }}</a>
                · Sales Owner: <strong>{{ $project->owner?->name }}</strong>
                @if($project->deal)
                    · Contract Value: <strong class="text-emerald-600 dark:text-emerald-400">{{ $project->deal->currency }} {{ number_format($project->deal->deal_amount, 0) }}</strong>
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($project->deal?->paymentReceiptDocument)
                <a href="{{ route('documents.download', $project->deal->paymentReceiptDocument->id) }}" class="btn-secondary text-xs py-2 px-3">
                    <i data-lucide="receipt" class="w-3.5 h-3.5 text-emerald-500"></i> Payment Receipt
                </a>
            @endif
            @if($project->alreadyClient?->source_lead_id)
                <a href="{{ route('whatsapp.open_lead', $project->alreadyClient->source_lead_id) }}" class="btn-success text-xs py-2 px-3">
                    <i data-lucide="message-circle" class="w-3.5 h-3.5"></i> Open Client WhatsApp
                </a>
            @endif
            <a href="{{ route('projects.index') }}" class="btn-secondary text-xs py-2 px-3">All Projects</a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left: Project Settings & Developer Assignment -->
        <div class="lg:col-span-4 space-y-5">
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-sm mb-3 flex items-center gap-2" style="color: var(--text-primary);">
                    <i data-lucide="user-cog" class="w-4 h-4 text-[#365CF5]"></i> Developer Assignment &amp; Status
                </h3>
                <form method="POST" action="{{ route('projects.update', $project->id) }}" class="space-y-3.5">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="crm-label">Project Title</label>
                        <input type="text" name="project_title" value="{{ $project->project_title }}" required class="crm-input text-xs">
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="crm-label">Assigned Developer / Team</label>
                            <input type="text" name="assigned_team_member" value="{{ $project->assigned_team_member }}" placeholder="e.g. Bilal (Web Dev)" class="crm-input text-xs">
                        </div>
                        <div>
                            <label class="crm-label">Department / Role</label>
                            <input type="text" name="assigned_team_role" value="{{ $project->assigned_team_role }}" placeholder="Developer / SEO / SMM" class="crm-input text-xs">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="crm-label">Delivery Model</label>
                            <select name="delivery_type" class="crm-select text-xs">
                                <option value="project_milestone" {{ $project->delivery_type === 'project_milestone' ? 'selected' : '' }}>Milestone Project</option>
                                <option value="recurring_retainer" {{ $project->delivery_type === 'recurring_retainer' ? 'selected' : '' }}>Recurring Retainer</option>
                            </select>
                        </div>
                        <div>
                            <label class="crm-label">Retainer Cadence</label>
                            <select name="retainer_cadence" class="crm-select text-xs">
                                <option value="">N/A</option>
                                <option value="weekly" {{ $project->retainer_cadence === 'weekly' ? 'selected' : '' }}>Weekly</option>
                                <option value="monthly" {{ $project->retainer_cadence === 'monthly' ? 'selected' : '' }}>Monthly</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="crm-label">Project Status</label>
                            <select name="status" class="crm-select text-xs">
                                <option value="active" {{ $project->status === 'active' ? 'selected' : '' }}>Active</option>
                                <option value="on_hold" {{ $project->status === 'on_hold' ? 'selected' : '' }}>On Hold</option>
                                <option value="completed" {{ $project->status === 'completed' ? 'selected' : '' }}>Completed</option>
                                <option value="cancelled" {{ $project->status === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                            </select>
                        </div>
                        <div>
                            <label class="crm-label">Progress (%)</label>
                            <input type="number" name="progress_percent" min="0" max="100" value="{{ $project->progress_percent }}" class="crm-input text-xs">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="crm-label">Start Date</label>
                            <input type="date" name="start_date" value="{{ $project->start_date?->format('Y-m-d') }}" class="crm-input text-xs">
                        </div>
                        <div>
                            <label class="crm-label">Expected End Date</label>
                            <input type="date" name="expected_end_date" value="{{ $project->expected_end_date?->format('Y-m-d') }}" class="crm-input text-xs">
                        </div>
                    </div>
                    <div>
                        <label class="crm-label">Delivery Scope / Internal Notes</label>
                        <textarea name="notes" rows="3" class="crm-input text-xs">{{ $project->notes }}</textarea>
                    </div>
                    <button type="submit" class="btn-primary w-full text-xs py-2.5 cursor-pointer">Save Project Details</button>
                </form>
            </div>
        </div>

        <!-- Right: Milestones + Weekly/Monthly Developer & Client WhatsApp Updates -->
        <div class="lg:col-span-8 space-y-6">
            <!-- Milestone Tracker (Especially for Website/App/Design Projects) -->
            <div class="crm-card p-5">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div>
                        <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Project Milestones ({{ $project->milestones->count() }})</h3>
                        <p class="text-xs" style="color: var(--text-muted);">Break work into deliverable stages and track developer reports + client notifications</p>
                    </div>
                    <button type="button" onclick="document.getElementById('add-milestone-form').classList.toggle('hidden')" class="btn-primary text-xs py-1.5 px-3 cursor-pointer">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i> Add Milestone
                    </button>
                </div>

                <!-- Add Milestone Form -->
                <form id="add-milestone-form" method="POST" action="{{ route('projects.milestones.store', $project->id) }}"
                      class="hidden mb-4 p-4 rounded-xl border crm-border bg-slate-50/70 dark:bg-slate-900/40 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @csrf
                    <div>
                        <label class="crm-label">Milestone Title *</label>
                        <input type="text" name="title" required placeholder="e.g. UI/UX Design Approved" class="crm-input text-xs">
                    </div>
                    <div>
                        <label class="crm-label">Due Date</label>
                        <input type="date" name="due_date" class="crm-input text-xs">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="crm-label">Deliverable Description / Dev Notes</label>
                        <input type="text" name="description" placeholder="Details to confirm with developer..." class="crm-input text-xs">
                    </div>
                    <div class="sm:col-span-2 flex justify-end gap-2">
                        <button type="button" onclick="document.getElementById('add-milestone-form').classList.add('hidden')" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">Cancel</button>
                        <button type="submit" class="btn-primary text-xs py-1.5 px-4 cursor-pointer">Create Milestone</button>
                    </div>
                </form>

                <div class="space-y-3">
                    @forelse($project->milestones as $ms)
                        <div class="p-4 rounded-xl border crm-border">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="font-bold text-sm" style="color: var(--text-primary);">{{ $ms->title }}</span>
                                        <span class="crm-badge {{ $ms->status === 'completed' ? 'badge-emerald' : ($ms->status === 'in_progress' ? 'badge-blue' : ($ms->status === 'review' ? 'badge-amber' : 'badge-slate')) }} text-[10px]">
                                            {{ ucwords(str_replace('_', ' ', $ms->status)) }}
                                        </span>
                                        @if($ms->client_notified_at)
                                            <span class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">✓ Client Notified</span>
                                        @endif
                                    </div>
                                    @if($ms->description)
                                        <p class="text-xs mt-1" style="color: var(--text-secondary);">{{ $ms->description }}</p>
                                    @endif
                                    @if($ms->developer_notes)
                                        <p class="text-xs mt-1 text-[#365CF5]"><strong>Dev Report:</strong> {{ $ms->developer_notes }}</p>
                                    @endif
                                </div>
                                @if($ms->due_date)
                                    <span class="text-[11px] font-semibold" style="color: var(--text-muted);">Due {{ $ms->due_date->format('M d, Y') }}</span>
                                @endif
                            </div>

                            <form method="POST" action="{{ route('projects.milestones.update', [$project->id, $ms->id]) }}"
                                  class="mt-3 pt-3 border-t crm-border grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                                @csrf
                                @method('PUT')
                                <select name="status" class="crm-select text-xs sm:col-span-3">
                                    <option value="pending" {{ $ms->status === 'pending' ? 'selected' : '' }}>Pending</option>
                                    <option value="in_progress" {{ $ms->status === 'in_progress' ? 'selected' : '' }}>In Progress</option>
                                    <option value="review" {{ $ms->status === 'review' ? 'selected' : '' }}>Client Review</option>
                                    <option value="completed" {{ $ms->status === 'completed' ? 'selected' : '' }}>Completed</option>
                                </select>
                                <input type="text" name="developer_notes" value="{{ $ms->developer_notes }}" placeholder="Update from developer..." class="crm-input text-xs sm:col-span-4">
                                <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold sm:col-span-3 cursor-pointer" style="color: var(--text-secondary);">
                                    <input type="checkbox" name="mark_client_notified" value="1" class="rounded border-slate-300 text-emerald-600">
                                    Client Updated
                                </label>
                                <button type="submit" class="btn-secondary text-xs py-1.5 px-3 sm:col-span-2 cursor-pointer">Update</button>
                            </form>
                        </div>
                    @empty
                        <p class="text-xs py-5 text-center" style="color: var(--text-muted);">
                            {{ $project->delivery_type === 'recurring_retainer' ? 'Recurring retainers (SEO / Social Media) usually use Weekly/Monthly Progress Updates below instead of milestones.' : 'No milestones added yet — click "+ Add Milestone" to break down deliverables.' }}
                        </p>
                    @endforelse
                </div>
            </div>

            <!-- Log Developer Follow-Up / Weekly-Monthly Report / Client WhatsApp Group Update -->
            <div class="crm-card p-5">
                <h3 class="font-display font-bold text-base mb-1" style="color: var(--text-primary);">Log Progress Report &amp; Client WhatsApp Update</h3>
                <p class="text-xs mb-4" style="color: var(--text-muted);">Record developer status updates, attach SEO/Marketing weekly/monthly PDFs, and confirm updates shared in the client's WhatsApp group.</p>

                <form method="POST" action="{{ route('projects.updates.store', $project->id) }}" enctype="multipart/form-data" class="space-y-3.5">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="crm-label">Update Type *</label>
                            <select name="update_type" required class="crm-select text-xs">
                                <option value="developer_followup">Developer / Team Follow-up</option>
                                <option value="client_whatsapp_update">Client WhatsApp Group Update</option>
                                <option value="weekly_report">Weekly Report (SEO / Marketing)</option>
                                <option value="monthly_report">Monthly Report (SEO / Marketing)</option>
                                <option value="milestone_update">Milestone Delivery Update</option>
                            </select>
                        </div>
                        <div>
                            <label class="crm-label">Period Label (Optional)</label>
                            <input type="text" name="period_label" placeholder="e.g. Week 2 · Dec 2026" class="crm-input text-xs">
                        </div>
                        <div>
                            <label class="crm-label">Update Progress (%)</label>
                            <input type="number" name="progress_percent" min="0" max="100" value="{{ $project->progress_percent }}" class="crm-input text-xs">
                        </div>
                    </div>

                    <div>
                        <label class="crm-label">Summary / Report Notes *</label>
                        <textarea name="summary" rows="3" required placeholder="What did the developer complete? What update was sent to the client in their WhatsApp group?" class="crm-input text-xs"></textarea>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center">
                        <div>
                            <label class="crm-label">Attach Report / Screenshot (Optional)</label>
                            <input type="file" name="attachment" class="crm-input text-xs py-1.5">
                        </div>
                        <div class="pt-4">
                            <label class="inline-flex items-center gap-2 text-xs font-bold text-emerald-700 dark:text-emerald-300 cursor-pointer">
                                <input type="checkbox" name="shared_in_client_group" value="1" class="rounded border-emerald-400 text-emerald-600">
                                Shared update in Client's WhatsApp Group
                            </label>
                        </div>
                    </div>

                    <button type="submit" class="btn-primary text-xs py-2.5 px-5 cursor-pointer">
                        <i data-lucide="send" class="w-3.5 h-3.5"></i> Save Progress Update
                    </button>
                </form>

                <!-- Updates Timeline -->
                <div class="mt-6 pt-5 border-t crm-border space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">Delivery &amp; Client Communication Timeline</h4>
                    @forelse($project->updates as $upd)
                        <div class="p-3.5 rounded-xl border crm-border bg-slate-50/50 dark:bg-slate-900/30">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="crm-badge badge-blue text-[10px]">{{ ucwords(str_replace('_', ' ', $upd->update_type)) }}</span>
                                    @if($upd->period_label)
                                        <span class="text-xs font-bold" style="color: var(--text-primary);">{{ $upd->period_label }}</span>
                                    @endif
                                    @if($upd->shared_in_client_group)
                                        <span class="crm-badge badge-emerald text-[10px]">✓ Updated in Client WhatsApp Group</span>
                                    @endif
                                </div>
                                <span class="text-[11px]" style="color: var(--text-muted);">
                                    {{ $upd->user?->name }} · {{ $upd->created_at->copy()->timezone('Asia/Karachi')->format('M d, Y h:i A') }} PKT
                                </span>
                            </div>
                            <p class="text-sm mt-2 whitespace-pre-line" style="color: var(--text-primary);">{{ $upd->summary }}</p>
                            @if($upd->document)
                                <a href="{{ route('documents.download', $upd->document->id) }}"
                                   class="inline-flex items-center gap-1.5 mt-2 text-xs font-semibold text-[#365CF5] hover:underline">
                                    <i data-lucide="paperclip" class="w-3.5 h-3.5"></i> {{ $upd->document->original_name }}
                                </a>
                            @endif
                        </div>
                    @empty
                        <p class="text-xs py-4 text-center" style="color: var(--text-muted);">No progress reports logged yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
