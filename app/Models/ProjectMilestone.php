<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectMilestone extends Model
{
    use HasFactory;

    public const STATUSES = [
        'pending' => 'Pending',
        'in_progress' => 'In Progress',
        'review' => 'In Review',
        'completed' => 'Completed',
        'on_hold' => 'On Hold',
    ];

    protected $fillable = [
        'client_project_id',
        'project_service_cycle_id',
        'title',
        'description',
        'assigned_to_name',
        'due_date',
        'status',
        'sort_order',
        'weight',
        'developer_notes',
        'completed_at',
        'client_notified_at',
        'client_approval_required',
        'client_approved_at',
    ];

    protected $casts = [
        'due_date' => 'date',
        'sort_order' => 'integer',
        'weight' => 'integer',
        'completed_at' => 'datetime',
        'client_notified_at' => 'datetime',
        'client_approval_required' => 'boolean',
        'client_approved_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ProjectServiceCycle::class, 'project_service_cycle_id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ProjectUpdate::class, 'project_milestone_id')->orderByDesc('created_at');
    }

    public function getIsOverdueAttribute(): bool
    {
        if (in_array($this->status, ['completed', 'on_hold'], true) || !$this->due_date) {
            return false;
        }

        return $this->due_date->copy()->startOfDay()->lt(now('Asia/Karachi')->startOfDay());
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucwords(str_replace('_', ' ', (string) $this->status));
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            'completed' => 'badge-emerald',
            'in_progress' => 'badge-blue',
            'review' => 'badge-amber',
            'on_hold' => 'badge-slate',
            default => 'badge-slate',
        };
    }
}
