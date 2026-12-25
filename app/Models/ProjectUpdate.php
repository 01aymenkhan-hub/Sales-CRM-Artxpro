<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectUpdate extends Model
{
    use HasFactory;

    public const CHANNEL_INTERNAL = 'internal';
    public const CHANNEL_CLIENT = 'client';

    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_AUTO_MILESTONE = 'auto_milestone';
    public const SOURCE_WHATSAPP_SYNC = 'whatsapp_sync';

    public const TYPES = [
        'developer_followup' => 'Developer Follow-up',
        'team_update' => 'Team Update',
        'milestone_progress' => 'Milestone Progress',
        'milestone_update' => 'Milestone Update',
        'client_feedback' => 'Client Feedback',
        'approval_received' => 'Approval Received',
        'issue_delay' => 'Issue or Delay',
        'project_completion' => 'Project Completion',
        'weekly_report' => 'Weekly Report',
        'monthly_report' => 'Monthly Report',
        'client_whatsapp_update' => 'Client WhatsApp Update',
    ];

    public const INTERNAL_TYPES = [
        'developer_followup' => 'Developer Follow-up',
        'team_update' => 'Team Update',
        'milestone_progress' => 'Milestone Progress',
        'issue_delay' => 'Issue or Delay',
        'weekly_report' => 'Weekly Progress Report',
        'monthly_report' => 'Monthly Progress Report',
        'project_completion' => 'Project Completion',
    ];

    public const CLIENT_TYPES = [
        'client_whatsapp_update' => 'Client Update Shared',
        'client_feedback' => 'Client Feedback',
        'approval_received' => 'Approval Received',
        'monthly_report' => 'Shared Monthly Report',
        'weekly_report' => 'Shared Weekly Report',
    ];

    protected $fillable = [
        'client_project_id',
        'project_milestone_id',
        'project_service_cycle_id',
        'user_id',
        'update_type',
        'channel',
        'source',
        'period_label',
        'summary',
        'shared_in_client_group',
        'shared_at',
        'next_followup_at',
        'document_id',
    ];

    protected $casts = [
        'shared_in_client_group' => 'boolean',
        'shared_at' => 'datetime',
        'next_followup_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ProjectMilestone::class, 'project_milestone_id');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ProjectServiceCycle::class, 'project_service_cycle_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function user(): BelongsTo
    {
        return $this->author();
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function isClientFacing(): bool
    {
        return $this->channel === self::CHANNEL_CLIENT
            || $this->shared_in_client_group
            || in_array($this->update_type, ['client_whatsapp_update', 'client_feedback', 'approval_received'], true);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->update_type] ?? ucwords(str_replace('_', ' ', (string) $this->update_type));
    }
}
