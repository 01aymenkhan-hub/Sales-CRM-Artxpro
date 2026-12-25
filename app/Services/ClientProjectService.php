<?php

namespace App\Services;

use App\Models\AlreadyClient;
use App\Models\ClientProject;
use App\Models\DealClosureRequest;
use App\Models\Document;
use App\Models\ProjectMilestone;
use App\Models\ProjectServiceCycle;
use App\Models\ProjectTemplate;
use App\Models\User;
use App\Models\ProjectUpdate;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Post-close Client Project & Delivery Workspace service:
 * Supports Milestone-based projects (equal or weighted progress), Recurring Service Cycles,
 * Service-Based Editable Templates with immutable snapshots, separated Progress vs Client Communication,
 * Categorized File Vault, and Smart Non-Spam Reminders.
 */
class ClientProjectService
{
    public const FILE_CATEGORIES = [
        'payment_receipt' => 'Payment Receipts',
        'project_document' => 'Project Documents',
        'client_approval' => 'Client Approvals',
        'progress_report' => 'Progress Reports',
        'screenshot' => 'Screenshots',
        'monthly_report' => 'Monthly Reports',
        'delivery_document' => 'Delivery Documents',
        'other' => 'Other Attachments',
    ];

    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * Create a new Client Project from a closed deal or existing Already Client,
     * applying an optional template snapshot, custom milestones, and initial recurring cycle.
     */
    public function createProject(array $data, User $actor): ClientProject
    {
        return DB::transaction(function () use ($data, $actor) {
            $deal = !empty($data['deal_closure_request_id'])
                ? DealClosureRequest::with(['lead', 'service', 'alreadyClient'])->find($data['deal_closure_request_id'])
                : null;

            $alreadyClient = !empty($data['already_client_id'])
                ? AlreadyClient::findOrFail($data['already_client_id'])
                : ($deal?->alreadyClient ?? null);

            if (!$alreadyClient) {
                throw new \InvalidArgumentException('A valid client record is required to create a project.');
            }

            $template = !empty($data['project_template_id'])
                ? ProjectTemplate::find($data['project_template_id'])
                : null;

            $deliveryType = $data['delivery_type']
                ?: ($template?->delivery_type ?: ClientProject::DELIVERY_PROJECT);

            $retainerCadence = $deliveryType === ClientProject::DELIVERY_RETAINER
                ? ($data['retainer_cadence'] ?: ($template?->retainer_cadence ?: 'monthly'))
                : null;

            $ownerId = $actor->isAdmin() && !empty($data['owner_sales_person_id'])
                ? (int) $data['owner_sales_person_id']
                : (int) ($alreadyClient->owner_sales_person_id ?: $actor->id);

            $startDate = !empty($data['start_date'])
                ? Carbon::parse($data['start_date'])
                : now('Asia/Karachi');

            $project = ClientProject::create([
                'already_client_id' => $alreadyClient->id,
                'deal_closure_request_id' => $deal?->id,
                'service_id' => !empty($data['service_id']) ? (int) $data['service_id'] : ($deal?->service_id ?? $template?->service_id),
                'project_template_id' => $template?->id,
                'template_snapshot' => $template?->toSnapshot(),
                'owner_sales_person_id' => $ownerId,
                'project_title' => trim((string) $data['project_title']),
                'client_type' => $data['client_type'] ?? ($deal?->client_type ?: 'existing_client'),
                'delivery_type' => $deliveryType,
                'retainer_cadence' => $retainerCadence,
                'assigned_team_member' => !empty($data['assigned_team_member']) ? trim((string) $data['assigned_team_member']) : null,
                'assigned_team_role' => !empty($data['assigned_team_role']) ? trim((string) $data['assigned_team_role']) : null,
                'status' => ClientProject::STATUS_ACTIVE,
                'progress_percent' => 0,
                'use_weighted_progress' => !empty($data['use_weighted_progress']),
                'start_date' => $startDate->toDateString(),
                'expected_end_date' => !empty($data['expected_end_date']) ? $data['expected_end_date'] : null,
                'next_reporting_date' => !empty($data['next_reporting_date'])
                    ? $data['next_reporting_date']
                    : ($deliveryType === ClientProject::DELIVERY_RETAINER
                        ? ($retainerCadence === 'weekly' ? $startDate->copy()->addDays(7)->toDateString() : $startDate->copy()->endOfMonth()->toDateString())
                        : null),
                'renewal_date' => !empty($data['renewal_date'])
                    ? $data['renewal_date']
                    : ($deliveryType === ClientProject::DELIVERY_RETAINER ? $startDate->copy()->addMonth()->toDateString() : null),
                'notes' => !empty($data['notes']) ? trim((string) $data['notes']) : ($deal?->notes ?? null),
            ]);

            // Create initial active cycle if recurring retainer
            $activeCycle = null;
            if ($project->isRetainer()) {
                $activeCycle = $this->createCycleRecord($project, $startDate, 1);
            }

            // Seed milestones from submitted builder rows OR template defaults
            $milestoneInputs = $data['milestones'] ?? [];
            if (empty($milestoneInputs) && $template) {
                $milestoneInputs = collect($template->normalizedMilestones())->map(function ($m) use ($startDate) {
                    return [
                        'title' => $m['title'],
                        'description' => $m['description'] ?? '',
                        'assigned_to_name' => $m['default_role'] ?? '',
                        'due_date' => $startDate->copy()->addDays((int) ($m['relative_days'] ?? 7))->toDateString(),
                        'weight' => (int) ($m['weight'] ?? 1),
                    ];
                })->all();
            }

            $order = 1;
            foreach ($milestoneInputs as $ms) {
                $title = trim((string) ($ms['title'] ?? ''));
                if ($title === '') {
                    continue;
                }
                ProjectMilestone::create([
                    'client_project_id' => $project->id,
                    'project_service_cycle_id' => $activeCycle?->id,
                    'title' => $title,
                    'description' => !empty($ms['description']) ? trim((string) $ms['description']) : null,
                    'assigned_to_name' => !empty($ms['assigned_to_name']) ? trim((string) $ms['assigned_to_name']) : $project->assigned_team_member,
                    'due_date' => !empty($ms['due_date']) ? $ms['due_date'] : null,
                    'status' => 'pending',
                    'sort_order' => $order++,
                    'weight' => max(1, min(100, (int) ($ms['weight'] ?? 1))),
                ]);
            }

            $project->recalculateMilestoneProgress();

            AuditService::log('client_project_created', $project, null, [
                'already_client_id' => $alreadyClient->id,
                'template_id' => $template?->id,
                'delivery_type' => $project->delivery_type,
                'milestones_count' => $order - 1,
            ], $actor);

            return $project->fresh();
        });
    }

    /**
     * Apply a template snapshot to an existing project (appends template milestones without deleting existing ones).
     */
    public function applyTemplateToProject(ClientProject $project, ProjectTemplate $template, User $actor): int
    {
        return DB::transaction(function () use ($project, $template, $actor) {
            $startDate = $project->start_date ? $project->start_date->copy() : now('Asia/Karachi');
            $nextOrder = ((int) $project->milestones()->max('sort_order')) + 1;
            $activeCycle = $project->isRetainer() ? $this->ensureActiveCycle($project) : null;

            $added = 0;
            foreach ($template->normalizedMilestones() as $m) {
                ProjectMilestone::create([
                    'client_project_id' => $project->id,
                    'project_service_cycle_id' => $activeCycle?->id,
                    'title' => $m['title'],
                    'description' => $m['description'] ?: null,
                    'assigned_to_name' => $m['default_role'] ?: $project->assigned_team_member,
                    'due_date' => $startDate->copy()->addDays((int) ($m['relative_days'] ?? 7))->toDateString(),
                    'status' => 'pending',
                    'sort_order' => $nextOrder++,
                    'weight' => max(1, min(100, (int) ($m['weight'] ?? 1))),
                ]);
                $added++;
            }

            $project->update([
                'project_template_id' => $template->id,
                'template_snapshot' => $template->toSnapshot(),
            ]);

            $project->recalculateMilestoneProgress();

            AuditService::log('project_template_applied', $project, null, [
                'template_id' => $template->id,
                'template_name' => $template->name,
                'milestones_added' => $added,
            ], $actor);

            return $added;
        });
    }

    public function addMilestone(ClientProject $project, array $data, User $actor): ProjectMilestone
    {
        return DB::transaction(function () use ($project, $data, $actor) {
            $nextOrder = ((int) $project->milestones()->max('sort_order')) + 1;
            $cycleId = !empty($data['project_service_cycle_id'])
                ? (int) $data['project_service_cycle_id']
                : ($project->isRetainer() ? $this->ensureActiveCycle($project)->id : null);

            $milestone = ProjectMilestone::create([
                'client_project_id' => $project->id,
                'project_service_cycle_id' => $cycleId,
                'title' => trim((string) $data['title']),
                'description' => !empty($data['description']) ? trim((string) $data['description']) : null,
                'assigned_to_name' => !empty($data['assigned_to_name']) ? trim((string) $data['assigned_to_name']) : $project->assigned_team_member,
                'due_date' => !empty($data['due_date']) ? $data['due_date'] : null,
                'status' => $data['status'] ?? 'pending',
                'sort_order' => $nextOrder,
                'weight' => max(1, min(100, (int) ($data['weight'] ?? 1))),
                'developer_notes' => !empty($data['developer_notes']) ? trim((string) $data['developer_notes']) : null,
                'completed_at' => ($data['status'] ?? 'pending') === 'completed' ? now() : null,
                'client_approval_required' => !empty($data['client_approval_required']),
            ]);

            $project->recalculateMilestoneProgress();

            AuditService::log('project_milestone_added', $milestone, null, [
                'project_id' => $project->id,
                'title' => $milestone->title,
                'weight' => $milestone->weight,
            ], $actor);

            return $milestone;
        });
    }

    public function updateMilestone(ProjectMilestone $milestone, array $data, User $actor): ProjectMilestone
    {
        return DB::transaction(function () use ($milestone, $data, $actor) {
            $oldStatus = $milestone->status;
            $oldNotes = (string) ($milestone->developer_notes ?? '');
            $newStatus = $data['status'] ?? $oldStatus;
            $newNotes = array_key_exists('developer_notes', $data)
                ? (trim((string) $data['developer_notes']) ?: null)
                : $milestone->developer_notes;

            $updatePayload = [
                'title' => !empty($data['title']) ? trim((string) $data['title']) : $milestone->title,
                'description' => array_key_exists('description', $data) ? (trim((string) $data['description']) ?: null) : $milestone->description,
                'assigned_to_name' => array_key_exists('assigned_to_name', $data) ? (trim((string) $data['assigned_to_name']) ?: null) : $milestone->assigned_to_name,
                'due_date' => array_key_exists('due_date', $data) ? ($data['due_date'] ?: null) : $milestone->due_date,
                'status' => $newStatus,
                'developer_notes' => $newNotes,
                'completed_at' => $newStatus === 'completed' ? ($milestone->completed_at ?? now()) : null,
                'client_notified_at' => !empty($data['mark_client_notified']) ? now() : $milestone->client_notified_at,
            ];

            if (isset($data['weight']) && $data['weight'] !== '') {
                $updatePayload['weight'] = max(1, min(100, (int) $data['weight']));
            }

            if (array_key_exists('client_approval_required', $data)) {
                $updatePayload['client_approval_required'] = !empty($data['client_approval_required']);
            }
            if (!empty($data['mark_client_approved'])) {
                $updatePayload['client_approved_at'] = now();
            }

            $milestone->update($updatePayload);

            $project = $milestone->project;
            $project->recalculateMilestoneProgress();

            if (!empty($data['mark_client_notified'])) {
                $project->update(['last_client_update_at' => now()]);
            }

            // Sync pending_client_approval flag cleanly
            if ($newStatus === 'review') {
                $project->update(['pending_client_approval' => true]);
            } elseif ($oldStatus === 'review' && $newStatus === 'completed') {
                $stillInReview = $project->milestones()->where('status', 'review')->exists();
                if (!$stillInReview) {
                    $project->update(['pending_client_approval' => false]);
                }
            }

            // Automatically post a clean timeline entry when status changed or a new progress note was added (avoids duplicate entry!)
            $progressNote = trim((string) ($data['progress_note'] ?? ''));
            $notesChanged = $newNotes !== null && $newNotes !== $oldNotes;
            $shouldLogTimeline = $progressNote !== '' || $notesChanged || ($oldStatus !== $newStatus && !empty($data['log_to_timeline']));

            if ($shouldLogTimeline) {
                $statusText = ProjectMilestone::STATUSES[$newStatus] ?? ucwords(str_replace('_', ' ', $newStatus));
                $summary = $progressNote !== ''
                    ? $progressNote
                    : ($notesChanged
                        ? $newNotes
                        : "Milestone \"{$milestone->title}\" moved to {$statusText}.");

                ProjectUpdate::create([
                    'client_project_id' => $project->id,
                    'project_milestone_id' => $milestone->id,
                    'project_service_cycle_id' => $milestone->project_service_cycle_id,
                    'user_id' => $actor->id,
                    'update_type' => 'milestone_progress',
                    'channel' => !empty($data['mark_client_notified']) ? ProjectUpdate::CHANNEL_CLIENT : ProjectUpdate::CHANNEL_INTERNAL,
                    'source' => ProjectUpdate::SOURCE_AUTO_MILESTONE,
                    'period_label' => $milestone->title . ($oldStatus !== $newStatus ? " · {$statusText}" : ''),
                    'summary' => $summary,
                    'shared_in_client_group' => !empty($data['mark_client_notified']),
                    'shared_at' => !empty($data['mark_client_notified']) ? now() : null,
                ]);
            }

            AuditService::log('project_milestone_updated', $milestone, ['status' => $oldStatus], [
                'status' => $newStatus,
                'project_progress' => $project->progress_percent,
            ], $actor);

            return $milestone->fresh();
        });
    }

    public function reorderMilestones(ClientProject $project, array $orderedIds, User $actor): void
    {
        DB::transaction(function () use ($project, $orderedIds, $actor) {
            $order = 1;
            foreach ($orderedIds as $id) {
                ProjectMilestone::where('client_project_id', $project->id)
                    ->where('id', (int) $id)
                    ->update(['sort_order' => $order++]);
            }

            AuditService::log('project_milestones_reordered', $project, null, [
                'ordered_ids' => array_map('intval', $orderedIds),
            ], $actor);
        });
    }

    public function deleteMilestone(ProjectMilestone $milestone, User $actor): void
    {
        DB::transaction(function () use ($milestone, $actor) {
            $project = $milestone->project;
            $title = $milestone->title;

            $milestone->delete();
            $project->recalculateMilestoneProgress();

            AuditService::log('project_milestone_deleted', $project, null, [
                'deleted_milestone' => $title,
                'project_progress' => $project->progress_percent,
            ], $actor);
        });
    }

    /**
     * Recurring Service Cycle Management: ensures an active cycle exists, or starts the next weekly/monthly cycle
     * while preserving all previous cycle history & never marking the entire retainer project completed.
     */
    public function ensureActiveCycle(ClientProject $project): ProjectServiceCycle
    {
        $existing = $project->cycles()->where('status', ProjectServiceCycle::STATUS_ACTIVE)->first();
        if ($existing) {
            return $existing;
        }

        $nextNumber = ((int) $project->cycles()->max('cycle_number')) + 1;
        $start = $project->start_date ? $project->start_date->copy() : now('Asia/Karachi');

        return $this->createCycleRecord($project, $start, $nextNumber);
    }

    public function startNextCycle(ClientProject $project, User $actor, ?string $customLabel = null, bool $cloneMilestones = true): ProjectServiceCycle
    {
        return DB::transaction(function () use ($project, $actor, $customLabel, $cloneMilestones) {
            $currentCycle = $project->cycles()->where('status', ProjectServiceCycle::STATUS_ACTIVE)->first();
            $cadence = $project->retainer_cadence ?: 'monthly';

            if ($currentCycle) {
                $currentCycle->update([
                    'status' => ProjectServiceCycle::STATUS_COMPLETED,
                    'completed_at' => now(),
                ]);
                $nextStart = $currentCycle->end_date->copy()->addDay();
                $nextNumber = $currentCycle->cycle_number + 1;
            } else {
                $nextStart = now('Asia/Karachi');
                $nextNumber = ((int) $project->cycles()->max('cycle_number')) + 1;
            }

            $newCycle = $this->createCycleRecord($project, $nextStart, $nextNumber, $customLabel);

            if ($cloneMilestones) {
                $sourceMilestones = $currentCycle
                    ? $currentCycle->milestones()->get()
                    : collect();

                if ($sourceMilestones->isNotEmpty()) {
                    $order = 1;
                    $cycleDays = max(1, $currentCycle->start_date->diffInDays($currentCycle->end_date));
                    foreach ($sourceMilestones as $src) {
                        $offsetDays = $src->due_date
                            ? max(1, min($cycleDays, $currentCycle->start_date->diffInDays($src->due_date, false)))
                            : ($cadence === 'weekly' ? 5 : 15);
                        ProjectMilestone::create([
                            'client_project_id' => $project->id,
                            'project_service_cycle_id' => $newCycle->id,
                            'title' => $src->title,
                            'description' => $src->description,
                            'assigned_to_name' => $src->assigned_to_name ?: $project->assigned_team_member,
                            'due_date' => $newCycle->start_date->copy()->addDays($offsetDays)->toDateString(),
                            'status' => 'pending',
                            'sort_order' => $order++,
                            'weight' => $src->weight ?: 1,
                        ]);
                    }
                } elseif (!empty($project->template_snapshot['milestones'])) {
                    $order = 1;
                    foreach ($project->template_snapshot['milestones'] as $m) {
                        ProjectMilestone::create([
                            'client_project_id' => $project->id,
                            'project_service_cycle_id' => $newCycle->id,
                            'title' => $m['title'],
                            'description' => $m['description'] ?? null,
                            'assigned_to_name' => $m['default_role'] ?: $project->assigned_team_member,
                            'due_date' => $newCycle->start_date->copy()->addDays((int) ($m['relative_days'] ?? 7))->toDateString(),
                            'status' => 'pending',
                            'sort_order' => $order++,
                            'weight' => max(1, min(100, (int) ($m['weight'] ?? 1))),
                        ]);
                    }
                }
            }

            $project->update([
                'next_reporting_date' => $newCycle->reporting_date?->toDateString(),
                'renewal_date' => $newCycle->end_date->copy()->addDay()->toDateString(),
                'progress_percent' => 0,
            ]);

            AuditService::log('project_service_cycle_started', $project, null, [
                'cycle_number' => $newCycle->cycle_number,
                'label' => $newCycle->label,
                'cadence' => $cadence,
            ], $actor);

            return $newCycle;
        });
    }

    protected function createCycleRecord(
        ClientProject $project,
        Carbon $startDate,
        int $cycleNumber,
        ?string $customLabel = null
    ): ProjectServiceCycle {
        $cadence = $project->retainer_cadence ?: 'monthly';
        $endDate = $cadence === 'weekly'
            ? $startDate->copy()->addDays(6)
            : $startDate->copy()->addMonth()->subDay();

        $label = trim((string) $customLabel);
        if ($label === '') {
            $label = $cadence === 'weekly'
                ? "Week {$cycleNumber} · " . $startDate->format('M d') . ' – ' . $endDate->format('M d, Y')
                : "Cycle {$cycleNumber} · " . $startDate->format('F Y');
        }

        return ProjectServiceCycle::create([
            'client_project_id' => $project->id,
            'cycle_number' => $cycleNumber,
            'label' => $label,
            'cadence' => $cadence,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'reporting_date' => $endDate->toDateString(),
            'status' => ProjectServiceCycle::STATUS_ACTIVE,
            'progress_percent' => 0,
        ]);
    }

    /**
     * Log an internal progress update OR a client communication update.
     */
    public function logUpdate(
        ClientProject $project,
        array $data,
        User $actor,
        ?UploadedFile $attachment = null
    ): ProjectUpdate {
        return DB::transaction(function () use ($project, $data, $actor, $attachment) {
            $updateType = $data['update_type'] ?? ($project->isRetainer()
                ? ($project->retainer_cadence === 'weekly' ? 'weekly_report' : 'monthly_report')
                : 'developer_followup');

            $channel = $data['channel'] ?? (
                in_array($updateType, ['client_whatsapp_update', 'client_feedback', 'approval_received'], true)
                || !empty($data['shared_in_client_group'])
                    ? ProjectUpdate::CHANNEL_CLIENT
                    : ProjectUpdate::CHANNEL_INTERNAL
            );

            $documentId = null;
            if ($attachment) {
                $docCategory = match ($updateType) {
                    'monthly_report' => 'monthly_report',
                    'approval_received' => 'client_approval',
                    'project_completion' => 'delivery_document',
                    default => ($data['file_category'] ?? 'progress_report'),
                };
                $doc = $this->storeProjectFile($project, $attachment, $docCategory, $actor);
                $documentId = $doc->id;
            }

            $sharedInGroup = !empty($data['shared_in_client_group']) || $updateType === 'client_whatsapp_update';
            $activeCycle = $project->isRetainer() ? $project->activeCycle() : null;

            $nextFollowup = !empty($data['next_followup_at']) ? Carbon::parse($data['next_followup_at']) : null;

            $update = ProjectUpdate::create([
                'client_project_id' => $project->id,
                'project_milestone_id' => !empty($data['project_milestone_id']) ? (int) $data['project_milestone_id'] : null,
                'project_service_cycle_id' => !empty($data['project_service_cycle_id']) ? (int) $data['project_service_cycle_id'] : $activeCycle?->id,
                'user_id' => $actor->id,
                'update_type' => $updateType,
                'channel' => $channel,
                'source' => $data['source'] ?? ProjectUpdate::SOURCE_MANUAL,
                'period_label' => !empty($data['period_label']) ? trim((string) $data['period_label']) : null,
                'summary' => trim((string) $data['summary']),
                'shared_in_client_group' => $sharedInGroup,
                'shared_at' => $sharedInGroup ? now() : null,
                'next_followup_at' => $nextFollowup,
                'document_id' => $documentId,
            ]);

            $projectUpdates = [];
            if ($sharedInGroup || $channel === ProjectUpdate::CHANNEL_CLIENT) {
                $projectUpdates['last_client_update_at'] = now();
            }
            if ($nextFollowup) {
                $projectUpdates['next_followup_at'] = $nextFollowup;
            }
            if ($updateType === 'approval_received') {
                $projectUpdates['pending_client_approval'] = false;
            }
            if ($updateType === 'project_completion') {
                $projectUpdates['status'] = ClientProject::STATUS_COMPLETED;
                $projectUpdates['progress_percent'] = 100;
                $projectUpdates['completed_at'] = now();
            } elseif (isset($data['progress_percent']) && $data['progress_percent'] !== '' && $data['progress_percent'] !== null) {
                // Only allow manual progress override when project has no milestones or is explicitly provided
                if ($project->activeMilestones()->isEmpty() || $project->isRetainer()) {
                    $projectUpdates['progress_percent'] = max(0, min(100, (int) $data['progress_percent']));
                }
            }

            if (!empty($projectUpdates)) {
                $project->update($projectUpdates);
            }

            $this->notificationService->notifyProjectUpdate($project->fresh(), $update->summary, $actor);

            AuditService::log('project_update_logged', $update, null, [
                'project_id' => $project->id,
                'update_type' => $update->update_type,
                'channel' => $channel,
                'shared_in_client_group' => $sharedInGroup,
            ], $actor);

            return $update;
        });
    }

    /**
     * Direct upload to the Files & Reports document vault.
     */
    public function storeProjectFile(ClientProject $project, UploadedFile $file, string $category, User $actor): Document
    {
        $allowedCategory = array_key_exists($category, self::FILE_CATEGORIES) ? $category : 'project_document';
        $path = $file->store('crm_documents/project_files/' . $project->id);

        $rawBytes = Storage::get($path);
        $doc = Document::create([
            'lead_id' => $project->alreadyClient?->lead_id,
            'deal_closure_request_id' => $project->deal_closure_request_id,
            'client_project_id' => $project->id,
            'uploaded_by' => $actor->id,
            'file_name' => basename($path),
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'file_size_bytes' => (int) $file->getSize(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'file_extension' => strtolower($file->getClientOriginalExtension()),
            'category' => $allowedCategory,
            'file_contents' => $rawBytes !== null ? base64_encode($rawBytes) : null,
        ]);

        AuditService::log('project_file_uploaded', $doc, null, [
            'project_id' => $project->id,
            'category' => $allowedCategory,
            'original_name' => $doc->original_name,
        ], $actor);

        return $doc;
    }

    /**
     * Collect all files related to this project (direct uploads, update attachments, and linked deal receipts).
     */
    public function getProjectFiles(ClientProject $project)
    {
        $updateDocIds = $project->updates()->whereNotNull('document_id')->pluck('document_id')->all();
        $receiptDocId = $project->deal?->payment_receipt_document_id;

        return Document::with('uploadedByUser')
            ->where(function ($q) use ($project, $updateDocIds, $receiptDocId) {
                $q->where('client_project_id', $project->id);
                if (!empty($updateDocIds)) {
                    $q->orWhereIn('id', $updateDocIds);
                }
                if ($receiptDocId) {
                    $q->orWhere('id', $receiptDocId);
                }
                if ($project->deal_closure_request_id) {
                    $q->orWhere('deal_closure_request_id', $project->deal_closure_request_id);
                }
            })
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Dispatch smart, deduplicated project reminders using existing NotificationService.
     */
    public function dispatchSmartReminders(ClientProject $project): int
    {
        if ($project->status !== ClientProject::STATUS_ACTIVE || !$project->owner) {
            return 0;
        }

        $sent = 0;
        $today = now('Asia/Karachi')->startOfDay();
        $actionUrl = route('projects.show', $project->id);

        foreach ($project->activeMilestones() as $ms) {
            if ($ms->status === 'completed' || !$ms->due_date) {
                continue;
            }
            $daysDiff = $today->diffInDays($ms->due_date->copy()->startOfDay(), false);

            if ($daysDiff < 0) {
                $this->notificationService->sendInApp(
                    $project->owner,
                    'Overdue Project Milestone',
                    "{$project->project_title}: \"{$ms->title}\" was due on {$ms->due_date->format('M d, Y')}.",
                    'project_milestone_overdue',
                    $actionUrl . '?tab=milestones',
                    ['project_id' => $project->id, 'milestone_id' => $ms->id, 'system_generated' => true],
                    null,
                    'warning',
                    'projects',
                    "proj_ms_overdue_{$ms->id}_" . $today->toDateString()
                );
                $sent++;
            } elseif ($daysDiff <= 2) {
                $this->notificationService->sendInApp(
                    $project->owner,
                    'Upcoming Milestone Deadline',
                    "{$project->project_title}: \"{$ms->title}\" is due on {$ms->due_date->format('M d, Y')}.",
                    'project_milestone_due_soon',
                    $actionUrl . '?tab=milestones',
                    ['project_id' => $project->id, 'milestone_id' => $ms->id, 'system_generated' => true],
                    null,
                    'info',
                    'projects',
                    "proj_ms_due_{$ms->id}_" . $today->toDateString()
                );
                $sent++;
            }
        }

        if ($project->needsClientUpdate(7)) {
            $this->notificationService->sendInApp(
                $project->owner,
                'Client Update Needed',
                "{$project->project_title} ({$project->alreadyClient?->business_name}) has not received a client update in over 7 days.",
                'project_client_update_due',
                $actionUrl . '?tab=communication',
                ['project_id' => $project->id, 'system_generated' => true],
                null,
                'warning',
                'projects',
                "proj_client_stale_{$project->id}_" . $today->toDateString()
            );
            $sent++;
        }

        if ($project->isRetainer() && $project->renewal_date) {
            $daysToRenewal = $today->diffInDays($project->renewal_date->copy()->startOfDay(), false);
            if ($daysToRenewal >= 0 && $daysToRenewal <= 5) {
                $this->notificationService->sendInApp(
                    $project->owner,
                    'Recurring Service Renewal Approaching',
                    "{$project->project_title} renews on {$project->renewal_date->format('M d, Y')}. Prepare monthly report & renewal confirmation.",
                    'project_renewal_due',
                    $actionUrl . '?tab=overview',
                    ['project_id' => $project->id, 'system_generated' => true],
                    null,
                    'info',
                    'projects',
                    "proj_renewal_{$project->id}_" . $today->toDateString()
                );
                $sent++;
            }
        }

        return $sent;
    }
}
