<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class ClientProject extends Model
{
    use HasFactory;

    public const DELIVERY_PROJECT = 'project_milestone';
    public const DELIVERY_RETAINER = 'recurring_retainer';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_ON_HOLD = 'on_hold';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const HEALTH_ON_TRACK = 'on_track';
    public const HEALTH_AT_RISK = 'at_risk';
    public const HEALTH_DELAYED = 'delayed';
    public const HEALTH_ON_HOLD = 'on_hold';
    public const HEALTH_COMPLETED = 'completed';

    protected $fillable = [
        'already_client_id',
        'deal_closure_request_id',
        'service_id',
        'project_template_id',
        'template_snapshot',
        'owner_sales_person_id',
        'project_title',
        'client_type',
        'delivery_type',
        'retainer_cadence',
        'assigned_team_member',
        'assigned_team_role',
        'status',
        'progress_percent',
        'use_weighted_progress',
        'start_date',
        'expected_end_date',
        'last_client_update_at',
        'next_followup_at',
        'next_reporting_date',
        'renewal_date',
        'pending_client_approval',
        'completed_at',
        'notes',
    ];

    protected $casts = [
        'template_snapshot' => 'array',
        'progress_percent' => 'integer',
        'use_weighted_progress' => 'boolean',
        'start_date' => 'date',
        'expected_end_date' => 'date',
        'last_client_update_at' => 'datetime',
        'next_followup_at' => 'datetime',
        'next_reporting_date' => 'date',
        'renewal_date' => 'date',
        'pending_client_approval' => 'boolean',
        'completed_at' => 'datetime',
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

    public function template(): BelongsTo
    {
        return $this->belongsTo(ProjectTemplate::class, 'project_template_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_sales_person_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class)->orderBy('sort_order')->orderBy('id');
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(ProjectServiceCycle::class)->orderByDesc('cycle_number')->orderByDesc('id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ProjectUpdate::class)->orderByDesc('created_at');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'client_project_id')->orderByDesc('created_at');
    }

    public function isMilestoneBased(): bool
    {
        return $this->delivery_type === self::DELIVERY_PROJECT;
    }

    public function isRetainer(): bool
    {
        return $this->delivery_type === self::DELIVERY_RETAINER;
    }

    public function activeCycle(): ?ProjectServiceCycle
    {
        if ($this->relationLoaded('cycles')) {
            return $this->cycles->firstWhere('status', ProjectServiceCycle::STATUS_ACTIVE)
                ?? $this->cycles->first();
        }

        return $this->cycles()->where('status', ProjectServiceCycle::STATUS_ACTIVE)->first()
            ?? $this->cycles()->first();
    }

    /**
     * Returns milestones relevant to the current progress calculation:
     * - For milestone projects: all project milestones.
     * - For recurring retainers with an active cycle: milestones in the active cycle (or un-scoped milestones if none).
     */
    public function activeMilestones(): Collection
    {
        $all = $this->relationLoaded('milestones') ? $this->milestones : $this->milestones()->get();

        if ($this->isRetainer()) {
            $cycle = $this->activeCycle();
            if ($cycle) {
                $cycleMilestones = $all->where('project_service_cycle_id', $cycle->id)->values();
                if ($cycleMilestones->isNotEmpty()) {
                    return $cycleMilestones;
                }
            }
        }

        return $all->values();
    }

    /**
     * Recalculate project progress automatically from milestones (supports equal or weighted mode).
     * Never silently overwrites historical manual progress on projects that have 0 milestones.
     */
    public function recalculateMilestoneProgress(): int
    {
        if ($this->isRetainer()) {
            $cycle = $this->activeCycle();
            if ($cycle) {
                $cycleMilestones = $cycle->milestones()->get();
                if ($cycleMilestones->isNotEmpty()) {
                    $pct = $cycle->recalculateProgress((bool) $this->use_weighted_progress);
                    $this->update(['progress_percent' => $pct]);
                    return $pct;
                }
            }
        }

        $milestones = $this->milestones()->get();
        if ($milestones->isEmpty()) {
            return (int) $this->progress_percent;
        }

        if ($this->use_weighted_progress) {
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

    public function getCurrentMilestoneAttribute(): ?ProjectMilestone
    {
        $milestones = $this->activeMilestones();

        return $milestones->first(fn($m) => in_array($m->status, ['in_progress', 'review'], true))
            ?? $milestones->first(fn($m) => $m->status === 'pending');
    }

    public function getNextMilestoneAttribute(): ?ProjectMilestone
    {
        $milestones = $this->activeMilestones();
        $current = $this->current_milestone;

        if (!$current) {
            return null;
        }

        return $milestones->first(fn($m) => $m->id !== $current->id && !in_array($m->status, ['completed'], true));
    }

    public function getUpcomingDeadlineAttribute()
    {
        $milestones = $this->activeMilestones()
            ->filter(fn($m) => $m->status !== 'completed' && $m->due_date !== null)
            ->sortBy('due_date');

        if ($milestones->isNotEmpty()) {
            return $milestones->first()->due_date;
        }

        if ($this->isRetainer()) {
            $cycle = $this->activeCycle();
            if ($cycle?->reporting_date) {
                return $cycle->reporting_date;
            }
            if ($this->next_reporting_date) {
                return $this->next_reporting_date;
            }
        }

        return $this->expected_end_date;
    }

    public function needsClientUpdate(int $staleDays = 7): bool
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return false;
        }

        if (!$this->last_client_update_at) {
            return $this->created_at ? $this->created_at->lt(now()->subDays(2)) : true;
        }

        return $this->last_client_update_at->lt(now()->subDays($staleDays));
    }

    /**
     * Transparent, deterministic Project Health calculation kept strictly separate from lifecycle status.
     *
     * @return array{key: string, label: string, badge_class: string, dot_class: string, reason: string}
     */
    public function computeHealth(): array
    {
        if ($this->status === self::STATUS_COMPLETED) {
            return [
                'key' => self::HEALTH_COMPLETED,
                'label' => 'Completed',
                'badge_class' => 'badge-blue',
                'dot_class' => 'bg-blue-500',
                'reason' => 'All delivery requirements have been completed.',
            ];
        }

        if (in_array($this->status, [self::STATUS_ON_HOLD, self::STATUS_CANCELLED], true)) {
            return [
                'key' => self::HEALTH_ON_HOLD,
                'label' => $this->status === self::STATUS_CANCELLED ? 'Cancelled' : 'On Hold',
                'badge_class' => 'badge-slate',
                'dot_class' => 'bg-slate-400',
                'reason' => $this->status === self::STATUS_CANCELLED ? 'Project was cancelled.' : 'Project is intentionally paused.',
            ];
        }

        $today = now('Asia/Karachi')->startOfDay();
        $milestones = $this->activeMilestones();

        $overdueMilestones = $milestones->filter(fn($m) => $m->is_overdue);
        if ($overdueMilestones->isNotEmpty()) {
            $count = $overdueMilestones->count();
            return [
                'key' => self::HEALTH_DELAYED,
                'label' => 'Delayed',
                'badge_class' => 'badge-rose',
                'dot_class' => 'bg-rose-500',
                'reason' => $count === 1
                    ? "Milestone \"{$overdueMilestones->first()->title}\" is past its due date."
                    : "{$count} milestones are past their due dates.",
            ];
        }

        if ($this->expected_end_date && $this->expected_end_date->copy()->startOfDay()->lt($today)) {
            return [
                'key' => self::HEALTH_DELAYED,
                'label' => 'Delayed',
                'badge_class' => 'badge-rose',
                'dot_class' => 'bg-rose-500',
                'reason' => 'Expected completion date (' . $this->expected_end_date->format('M d, Y') . ') has passed.',
            ];
        }

        $dueSoon = $milestones->filter(function ($m) use ($today) {
            if ($m->status === 'completed' || !$m->due_date) {
                return false;
            }
            $days = $today->diffInDays($m->due_date->copy()->startOfDay(), false);
            return $days >= 0 && $days <= 3;
        });

        $hasPendingApproval = (bool) $this->pending_client_approval
            || $milestones->contains(fn($m) => $m->status === 'review' || ($m->client_approval_required && !$m->client_approved_at));

        $hasRecentIssue = $this->relationLoaded('updates')
            ? $this->updates->take(3)->contains(fn($u) => $u->update_type === 'issue_delay')
            : false;

        if ($hasRecentIssue) {
            return [
                'key' => self::HEALTH_AT_RISK,
                'label' => 'At Risk',
                'badge_class' => 'badge-amber',
                'dot_class' => 'bg-amber-500',
                'reason' => 'A recent delivery issue or delay was logged.',
            ];
        }

        if ($hasPendingApproval) {
            return [
                'key' => self::HEALTH_AT_RISK,
                'label' => 'At Risk',
                'badge_class' => 'badge-amber',
                'dot_class' => 'bg-amber-500',
                'reason' => 'Waiting for client review or approval.',
            ];
        }

        if ($dueSoon->isNotEmpty()) {
            return [
                'key' => self::HEALTH_AT_RISK,
                'label' => 'At Risk',
                'badge_class' => 'badge-amber',
                'dot_class' => 'bg-amber-500',
                'reason' => "Milestone \"{$dueSoon->first()->title}\" is due within 3 days.",
            ];
        }

        if ($this->needsClientUpdate(7)) {
            return [
                'key' => self::HEALTH_AT_RISK,
                'label' => 'At Risk',
                'badge_class' => 'badge-amber',
                'dot_class' => 'bg-amber-500',
                'reason' => 'Client has not been updated in over 7 days.',
            ];
        }

        return [
            'key' => self::HEALTH_ON_TRACK,
            'label' => 'On Track',
            'badge_class' => 'badge-emerald',
            'dot_class' => 'bg-emerald-500',
            'reason' => 'Progressing on schedule within deadlines.',
        ];
    }

    public function getHealthAttribute(): array
    {
        return $this->computeHealth();
    }

    public function getNextRequiredActionAttribute(): string
    {
        if ($this->status === self::STATUS_COMPLETED) {
            return 'Project delivered & handed over';
        }
        if ($this->status === self::STATUS_ON_HOLD) {
            return 'Confirm resume date with client';
        }
        if ($this->status === self::STATUS_CANCELLED) {
            return 'Project cancelled';
        }

        $milestones = $this->activeMilestones();
        $overdue = $milestones->first(fn($m) => $m->is_overdue);
        if ($overdue) {
            return "Follow up on overdue: {$overdue->title}";
        }

        if (empty($this->assigned_team_member)) {
            return 'Assign developer or delivery team';
        }

        $inReview = $milestones->first(fn($m) => $m->status === 'review');
        if ($inReview) {
            return "Get client approval: {$inReview->title}";
        }

        if ($this->needsClientUpdate(7)) {
            return 'Send client progress update';
        }

        $current = $this->current_milestone;
        if ($current) {
            return $current->status === 'in_progress'
                ? "Track developer progress: {$current->title}"
                : "Start milestone: {$current->title}";
        }

        if ($this->isRetainer()) {
            return $this->next_reporting_date
                ? 'Prepare report due ' . $this->next_reporting_date->format('M d')
                : 'Log current cycle progress update';
        }

        return 'Add milestones or log next update';
    }
}
