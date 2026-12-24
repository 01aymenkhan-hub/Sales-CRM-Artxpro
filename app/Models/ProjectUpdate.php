<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectUpdate extends Model
{
    use HasFactory;

    public const TYPES = [
        'developer_followup' => 'Team / Developer Follow-up',
        'milestone_update' => 'Milestone Update',
        'weekly_report' => 'Weekly Progress Report',
        'monthly_report' => 'Monthly Progress Report',
        'client_whatsapp_update' => 'Client WhatsApp Group Update',
    ];

    protected $fillable = [
        'client_project_id',
        'project_milestone_id',
        'user_id',
        'update_type',
        'period_label',
        'summary',
        'shared_in_client_group',
        'shared_at',
        'document_id',
    ];

    protected $casts = [
        'shared_in_client_group' => 'boolean',
        'shared_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ProjectMilestone::class, 'project_milestone_id');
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
}
