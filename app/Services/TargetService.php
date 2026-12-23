<?php

namespace App\Services;

use App\Models\DealClosureRequest;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Target;
use App\Models\TargetHistory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class TargetService
{
    /**
     * Evaluate live verified achievement for a single Target (optionally scoped to a specific user).
     */
    public function evaluateTarget(Target $target, ?User $specificUser = null): array
    {
        $start = Carbon::parse($target->period_start)->startOfDay();
        $end = Carbon::parse($target->period_end)->endOfDay();

        $userIds = $this->resolveTargetUserIds($target, $specificUser);
        $current = $this->calculateMetricValue($target->metric, $userIds, $start, $end);
        $targetVal = (float) $target->target_value;
        $remaining = max(0, $targetVal - $current);
        $percentage = $targetVal > 0 ? round(($current / $targetVal) * 100, 1) : 0.0;
        $isAchieved = $targetVal > 0 && $current >= $targetVal;
        $isMissed = !$isAchieved && $end->isPast();

        return [
            'current' => round($current, 2),
            'target' => round($targetVal, 2),
            'remaining' => round($remaining, 2),
            'percentage' => $percentage,
            'capped_percentage' => min(100, $percentage),
            'is_achieved' => $isAchieved,
            'is_missed' => $isMissed,
        ];
    }

    public function resolveTargetUserIds(Target $target, ?User $specificUser = null): array
    {
        if ($specificUser) {
            return [$specificUser->id];
        }

        if ($target->scope_type === 'individual' && $target->user_id) {
            return [$target->user_id];
        }

        if ($target->scope_type === 'role' && $target->role_name) {
            return User::whereHas('role', fn($q) => $q->where('name', $target->role_name))
                ->where('status', 'active')
                ->pluck('id')
                ->toArray();
        }

        // Team-wide: all active Sales Persons
        return User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))
            ->where('status', 'active')
            ->pluck('id')
            ->toArray();
    }

    public function calculateMetricValue(string $metric, array $userIds, Carbon $start, Carbon $end): float
    {
        if (empty($userIds)) {
            return 0.0;
        }

        return match ($metric) {
            'qualified_leads' => (float) Lead::where(function ($q) use ($userIds) {
                    $q->whereIn('assigned_sales_person_id', $userIds)
                      ->orWhereIn('assigned_booker_id', $userIds);
                })
                ->whereNotIn('status', ['dnc', 'not_interested'])
                ->whereBetween('created_at', [$start, $end])
                ->count(),

            'meetings_booked' => (float) Meeting::where(function ($q) use ($userIds) {
                    $q->whereIn('sales_person_id', $userIds)
                      ->orWhereIn('booked_by_id', $userIds);
                })
                ->where('status', '!=', 'cancelled')
                ->whereBetween('created_at', [$start, $end])
                ->count(),

            'meeting_conversion' => $this->calculateConversion($userIds, $start, $end),

            'followup_completion' => (float) FollowUp::whereIn('assigned_to', $userIds)
                ->where('status', 'completed')
                ->whereBetween('completed_at', [$start, $end])
                ->count(),

            'meetings_attended' => (float) Meeting::where(function ($q) use ($userIds) {
                    $q->whereIn('sales_person_id', $userIds)
                      ->orWhereIn('closer_id', $userIds);
                })
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_start_utc', [$start, $end])
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held')->orWhere('closer_attended', true))
                ->count(),

            'followup_meetings' => (float) Meeting::where(function ($q) use ($userIds) {
                    $q->whereIn('sales_person_id', $userIds)
                      ->orWhereIn('closer_id', $userIds);
                })
                ->where('is_first_meeting', false)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('created_at', [$start, $end])
                ->count(),

            'demos' => (float) (
                FollowUp::whereIn('assigned_to', $userIds)
                    ->where('task_type', 'demo')
                    ->whereBetween('created_at', [$start, $end])
                    ->count()
                + Lead::where(fn($q) => $q->whereIn('assigned_sales_person_id', $userIds)->orWhereIn('assigned_closer_id', $userIds))
                    ->whereIn('status', ['demo_requested', 'demo_scheduled'])
                    ->whereBetween('updated_at', [$start, $end])
                    ->count()
            ),

            'proposals' => (float) (
                FollowUp::whereIn('assigned_to', $userIds)
                    ->where('task_type', 'proposal')
                    ->whereBetween('created_at', [$start, $end])
                    ->count()
                + Lead::where(fn($q) => $q->whereIn('assigned_sales_person_id', $userIds)->orWhereIn('assigned_closer_id', $userIds))
                    ->whereIn('status', ['proposal_requested', 'proposal_sent'])
                    ->whereBetween('updated_at', [$start, $end])
                    ->count()
            ),

            'deals_won' => (float) DealClosureRequest::where(fn($q) => $q->whereIn('sales_person_id', $userIds)->orWhereIn('closer_id', $userIds))
                ->won()
                ->whereBetween('won_at', [$start, $end])
                ->count(),

            'approved_deal_value' => (float) DealClosureRequest::where(fn($q) => $q->whereIn('sales_person_id', $userIds)->orWhereIn('closer_id', $userIds))
                ->won()
                ->whereBetween('won_at', [$start, $end])
                ->sum('deal_amount'),

            'new_client_revenue' => (float) DealClosureRequest::where(fn($q) => $q->whereIn('sales_person_id', $userIds)->orWhereIn('closer_id', $userIds))
                ->won()
                ->where('client_type', 'new_client')
                ->whereBetween('won_at', [$start, $end])
                ->sum('deal_amount'),

            'existing_client_revenue' => (float) DealClosureRequest::where(fn($q) => $q->whereIn('sales_person_id', $userIds)->orWhereIn('closer_id', $userIds))
                ->won()
                ->where('client_type', 'existing_client')
                ->whereBetween('won_at', [$start, $end])
                ->sum('deal_amount'),

            default => 0.0,
        };
    }

    protected function calculateConversion(array $userIds, Carbon $start, Carbon $end): float
    {
        $totalLeads = Lead::where(fn($q) => $q->whereIn('assigned_sales_person_id', $userIds)->orWhereIn('assigned_booker_id', $userIds))
            ->whereBetween('created_at', [$start, $end])
            ->count();

        if ($totalLeads === 0) {
            return 0.0;
        }

        $meetingsBooked = Meeting::where(fn($q) => $q->whereIn('sales_person_id', $userIds)->orWhereIn('booked_by_id', $userIds))
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$start, $end])
            ->count();

        return round(($meetingsBooked / $totalLeads) * 100, 1);
    }

    public function getTargetsForUser(User $user, bool $activeOnly = true): Collection
    {
        $roleName = $user->role?->name;

        $query = Target::with(['user', 'creator'])
            ->where(function ($q) use ($user, $roleName) {
                $q->where(function ($sub) use ($user) {
                    $sub->where('scope_type', 'individual')->where('user_id', $user->id);
                })
                ->orWhere(function ($sub) use ($roleName) {
                    $sub->where('scope_type', 'role')->where('role_name', $roleName);
                })
                ->orWhere('scope_type', 'team');
            });

        if ($activeOnly) {
            $query->where('status', 'active')
                ->whereDate('period_end', '>=', now()->toDateString());
        }

        return $query->orderBy('period_end', 'asc')->get()->map(function (Target $target) use ($user) {
            $evalUser = $target->scope_type === 'team' ? null : $user;
            $progress = $this->evaluateTarget($target, $evalUser);
            $target->setAttribute('progress', $progress);
            return $target;
        });
    }

    public function getAverageTargetCompletionForUser(User $user, Carbon $start, Carbon $end): float
    {
        $roleName = $user->role?->name;

        $targets = Target::where(function ($q) use ($user, $roleName) {
            $q->where(function ($sub) use ($user) {
                $sub->where('scope_type', 'individual')->where('user_id', $user->id);
            })->orWhere(function ($sub) use ($roleName) {
                $sub->where('scope_type', 'role')->where('role_name', $roleName);
            });
        })
        ->whereDate('period_start', '<=', $end->toDateString())
        ->whereDate('period_end', '>=', $start->toDateString())
        ->get();

        if ($targets->isEmpty()) {
            return 0.0;
        }

        $totalPct = 0.0;
        foreach ($targets as $target) {
            $eval = $this->evaluateTarget($target, $user);
            $totalPct += min(150, $eval['percentage']);
        }

        return round($totalPct / $targets->count(), 1);
    }

    public function recordHistorySnapshot(Target $target, string $eventType, ?User $actor = null, array $metadata = []): TargetHistory
    {
        $eval = $this->evaluateTarget($target);

        return TargetHistory::create([
            'target_id' => $target->id,
            'user_id' => $target->user_id,
            'period_start' => $target->period_start,
            'period_end' => $target->period_end,
            'target_value_snapshot' => $target->target_value,
            'achieved_value_snapshot' => $eval['current'],
            'completion_percentage' => $eval['percentage'],
            'event_type' => $eventType,
            'recorded_by' => $actor?->id,
            'metadata' => $metadata,
        ]);
    }
}
