<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClientProject extends Model
{
    use HasFactory;

    public const DELIVERY_PROJECT = 'project_milestone';
    public const DELIVERY_RETAINER = 'recurring_retainer';

    protected $fillable = [
        'already_client_id',
        'deal_closure_request_id',
        'service_id',
        'owner_sales_person_id',
        'project_title',
        'client_type',
        'delivery_type',
        'retainer_cadence',
        'assigned_team_member',
        'assigned_team_role',
        'status',
        'progress_percent',
        'start_date',
        'expected_end_date',
        'last_client_update_at',
        'notes',
    ];

    protected $casts = [
        'progress_percent' => 'integer',
        'start_date' => 'date',
        'expected_end_date' => 'date',
        'last_client_update_at' => 'datetime',
    ];

    public function alreadyClient(): BelongsTo
    {
        return $this->belongsTo(AlreadyClient::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(DealClosureRequest::class, 'deal_closure_request_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_sales_person_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class)->orderBy('sort_order')->orderBy('id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ProjectUpdate::class)->orderByDesc('created_at');
    }

    public function isMilestoneBased(): bool
    {
        return $this->delivery_type === self::DELIVERY_PROJECT;
    }

    public function isRetainer(): bool
    {
        return $this->delivery_type === self::DELIVERY_RETAINER;
    }

    public function recalculateMilestoneProgress(): int
    {
        if (!$this->isMilestoneBased()) {
            return (int) $this->progress_percent;
        }

        $total = $this->milestones()->count();
        if ($total === 0) {
            return (int) $this->progress_percent;
        }

        $completed = $this->milestones()->where('status', 'completed')->count();
        $pct = (int) round(($completed / $total) * 100);
        $this->update(['progress_percent' => $pct]);

        return $pct;
    }
}
