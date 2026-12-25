<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectServiceCycle extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_UPCOMING = 'upcoming';

    protected $fillable = [
        'client_project_id',
        'cycle_number',
        'label',
        'cadence',
        'start_date',
        'end_date',
        'reporting_date',
        'status',
        'progress_percent',
        'completed_at',
        'notes',
    ];

    protected $casts = [
        'cycle_number' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'reporting_date' => 'date',
        'progress_percent' => 'integer',
        'completed_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class, 'project_service_cycle_id')->orderBy('sort_order')->orderBy('id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ProjectUpdate::class, 'project_service_cycle_id')->orderByDesc('created_at');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function recalculateProgress(bool $weighted = false): int
    {
        $milestones = $this->milestones()->get();
        if ($milestones->isEmpty()) {
            return (int) $this->progress_percent;
        }

        if ($weighted) {
            $totalWeight = (int) $milestones->sum(fn($m) => max(1, (int) $m->weight));
            $completedWeight = (int) $milestones->where('status', 'completed')->sum(fn($m) => max(1, (int) $m->weight));
            $pct = $totalWeight > 0 ? (int) round(($completedWeight / $totalWeight) * 100) : 0;
        } else {
            $total = $milestones->count();
            $completed = $milestones->where('status', 'completed')->count();
            $pct = (int) round(($completed / $total) * 100);
        }

        $this->update(['progress_percent' => $pct]);

        return $pct;
    }
}
