<?php

namespace App\Services;

use App\Models\ClientProject;
use App\Models\Document;
use App\Models\ProjectMilestone;
use App\Models\ProjectUpdate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Post-close Client Project & Delivery Workspace service:
 * Supports both Milestone-based projects (Website/App/Branding) and Recurring Retainers (SEO/SMM/Ads).
 */
class ClientProjectService
{
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    public function addMilestone(ClientProject $project, array $data, User $actor): ProjectMilestone
    {
        return DB::transaction(function () use ($project, $data, $actor) {
            $nextOrder = ((int) $project->milestones()->max('sort_order')) + 1;

            $milestone = ProjectMilestone::create([
                'client_project_id' => $project->id,
                'title' => trim((string) $data['title']),
                'description' => !empty($data['description']) ? trim((string) $data['description']) : null,
                'due_date' => !empty($data['due_date']) ? $data['due_date'] : null,
                'status' => $data['status'] ?? 'pending',
                'sort_order' => $nextOrder,
                'developer_notes' => !empty($data['developer_notes']) ? trim((string) $data['developer_notes']) : null,
                'completed_at' => ($data['status'] ?? 'pending') === 'completed' ? now() : null,
            ]);

            $project->recalculateMilestoneProgress();

            AuditService::log('project_milestone_added', $milestone, null, [
                'project_id' => $project->id,
                'title' => $milestone->title,
            ], $actor);

            return $milestone;
        });
    }

    public function updateMilestone(ProjectMilestone $milestone, array $data, User $actor): ProjectMilestone
    {
        return DB::transaction(function () use ($milestone, $data, $actor) {
            $oldStatus = $milestone->status;
            $newStatus = $data['status'] ?? $oldStatus;

            $milestone->update([
                'title' => $data['title'] ?? $milestone->title,
                'description' => array_key_exists('description', $data) ? $data['description'] : $milestone->description,
                'due_date' => array_key_exists('due_date', $data) ? $data['due_date'] : $milestone->due_date,
                'status' => $newStatus,
                'developer_notes' => array_key_exists('developer_notes', $data) ? $data['developer_notes'] : $milestone->developer_notes,
                'completed_at' => $newStatus === 'completed' ? ($milestone->completed_at ?? now()) : null,
                'client_notified_at' => !empty($data['mark_client_notified']) ? now() : $milestone->client_notified_at,
            ]);

            $project = $milestone->project;
            $project->recalculateMilestoneProgress();

            if (!empty($data['mark_client_notified'])) {
                $project->update(['last_client_update_at' => now()]);
            }

            AuditService::log('project_milestone_updated', $milestone, ['status' => $oldStatus], [
                'status' => $newStatus,
                'project_progress' => $project->progress_percent,
            ], $actor);

            return $milestone->fresh();
        });
    }

    /**
     * Log a developer follow-up, milestone update, weekly/monthly SEO/SMM report, or client WhatsApp group update.
     */
    public function logUpdate(
        ClientProject $project,
        array $data,
        User $actor,
        ?UploadedFile $attachment = null
    ): ProjectUpdate {
        return DB::transaction(function () use ($project, $data, $actor, $attachment) {
            $documentId = null;
            if ($attachment) {
                $path = $attachment->store('crm_documents/project_reports/' . $project->id);
                $doc = Document::create([
                    'lead_id' => $project->alreadyClient?->lead_id,
                    'deal_closure_request_id' => $project->deal_closure_request_id,
                    'uploaded_by' => $actor->id,
                    'file_name' => basename($path),
                    'original_name' => $attachment->getClientOriginalName(),
                    'file_path' => $path,
                    'file_size_bytes' => (int) $attachment->getSize(),
                    'mime_type' => $attachment->getMimeType() ?: 'application/octet-stream',
                    'file_extension' => strtolower($attachment->getClientOriginalExtension()),
                    'category' => 'project_report',
                ]);
                $documentId = $doc->id;
            }

            $sharedInGroup = !empty($data['shared_in_client_group']);

            $update = ProjectUpdate::create([
                'client_project_id' => $project->id,
                'project_milestone_id' => !empty($data['project_milestone_id']) ? (int) $data['project_milestone_id'] : null,
                'user_id' => $actor->id,
                'update_type' => $data['update_type'] ?? ($project->isRetainer() ? ($project->retainer_cadence === 'weekly' ? 'weekly_report' : 'monthly_report') : 'developer_followup'),
                'period_label' => !empty($data['period_label']) ? trim((string) $data['period_label']) : null,
                'summary' => trim((string) $data['summary']),
                'shared_in_client_group' => $sharedInGroup,
                'shared_at' => $sharedInGroup ? now() : null,
                'document_id' => $documentId,
            ]);

            if ($sharedInGroup) {
                $project->update(['last_client_update_at' => now()]);
            }

            if (isset($data['progress_percent']) && $data['progress_percent'] !== '' && $data['progress_percent'] !== null) {
                $project->update([
                    'progress_percent' => max(0, min(100, (int) $data['progress_percent'])),
                ]);
            }

            $this->notificationService->notifyProjectUpdate($project->fresh(), $update->summary, $actor);

            AuditService::log('project_update_logged', $update, null, [
                'project_id' => $project->id,
                'update_type' => $update->update_type,
                'shared_in_client_group' => $sharedInGroup,
            ], $actor);

            return $update;
        });
    }
}
