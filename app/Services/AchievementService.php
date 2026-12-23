<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\DealClosureRequest;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeaderboardSnapshot;
use App\Models\Meeting;
use App\Models\User;
use App\Models\UserAchievement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Clean point-free milestone Achievements (zero gamification points, zero celebration popups).
 */
class AchievementService
{
    public function __construct(
        protected TargetService $targetService
    ) {}

    public function evaluateUser(User $user): Collection
    {
        $roleName = $user->role?->name ?? 'all';

        $eligibleCatalog = Achievement::where('is_active', true)
            ->where(function ($q) use ($roleName) {
                $q->where('category', 'all')->orWhere('category', $roleName);
            })
            ->get();

        $alreadyUnlockedIds = UserAchievement::where('user_id', $user->id)
            ->pluck('achievement_id')
            ->toArray();

        $metrics = $this->computeVerifiedLifetimeMetrics($user);
        $newlyUnlocked = collect();

        foreach ($eligibleCatalog as $achievement) {
            if (in_array($achievement->id, $alreadyUnlockedIds, true)) {
                continue;
            }

            $currentValue = (float) ($metrics[$achievement->metric_key] ?? 0);
            if ($currentValue >= (float) $achievement->threshold_value) {
                $unlocked = DB::transaction(function () use ($user, $achievement, $currentValue) {
                    $record = UserAchievement::firstOrCreate(
                        [
                            'user_id' => $user->id,
                            'achievement_id' => $achievement->id,
                        ],
                        [
                            'unlocked_at' => now(),
                            'progress_value' => $currentValue,
                            'title_snapshot' => $achievement->title,
                            'profile_title_snapshot' => $achievement->profile_title,
                            'reward_snapshot' => $achievement->reward_label,
                            'points_snapshot' => 0,
                            'threshold_snapshot' => (float) $achievement->threshold_value,
                            'qualifying_activity_summary' => "{$achievement->metric_key}: {$currentValue} / {$achievement->threshold_value}",
                            'notified_at' => now(),
                            'celebration_seen' => true, // Celebration popups permanently disabled
                            'context_data' => [
                                'metric_key' => $achievement->metric_key,
                                'achieved_value' => $currentValue,
                                'threshold' => (float) $achievement->threshold_value,
                            ],
                        ]
                    );

                    if ($record->wasRecentlyCreated) {
                        app(NotificationService::class)->sendInApp(
                            $user,
                            'Milestone Unlocked: ' . $achievement->title,
                            $achievement->description,
                            'achievement',
                            route('achievements.index'),
                            [
                                'achievement_id' => $achievement->id,
                                'slug' => $achievement->slug,
                                'icon' => $achievement->icon,
                                'color' => $achievement->color,
                                'system_generated' => true,
                            ],
                            null,
                            'success',
                            'achievements',
                            "achievement:{$user->id}:{$achievement->id}"
                        );

                        AuditService::log('achievement_unlocked', $record, null, [
                            'user' => $user->name,
                            'achievement' => $achievement->title,
                            'metric' => $achievement->metric_key,
                            'value' => $currentValue,
                        ], $user);
                    }

                    return $record;
                });

                if ($unlocked->wasRecentlyCreated) {
                    $newlyUnlocked->push($unlocked->load('achievement'));
                }
            }
        }

        return $newlyUnlocked;
    }

    public function evaluateAllUsers(): int
    {
        $users = User::with('role')
            ->whereHas('role', fn($q) => $q->where('name', 'sales_person'))
            ->where('status', 'active')
            ->get();

        $totalUnlocked = 0;
        foreach ($users as $user) {
            $totalUnlocked += $this->evaluateUser($user)->count();
        }

        return $totalUnlocked;
    }

    public function computeVerifiedLifetimeMetrics(User $user): array
    {
        $meetingsBooked = Meeting::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('booked_by_id', $user->id))
            ->where('status', '!=', 'cancelled')
            ->count();

        $totalLeads = Lead::where(fn($q) => $q->where('assigned_sales_person_id', $user->id)->orWhere('assigned_booker_id', $user->id))
            ->count();

        $conversionRate = ($totalLeads > 0 && $meetingsBooked >= 5)
            ? round(($meetingsBooked / $totalLeads) * 100, 1)
            : 0.0;

        $dealsWon = DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id))
            ->won()
            ->count();

        $approvedRevenue = (float) DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id))
            ->won()
            ->sum('deal_amount');

        $followUpsCompleted = FollowUp::where('assigned_to', $user->id)
            ->where('status', 'completed')
            ->count();

        $targetsCompleted = 0;
        foreach ($this->targetService->getTargetsForUser($user, false) as $t) {
            if (!empty($t->progress['is_achieved'])) {
                $targetsCompleted++;
            }
        }

        $topSalesCount = LeaderboardSnapshot::whereIn('board_type', ['sales_person', 'overall'])
            ->where('user_id', $user->id)
            ->where('rank_position', 1)
            ->where('performance_score', '>', 0)
            ->count();

        return [
            'total_meetings_booked' => $meetingsBooked,
            'booker_conversion_master' => $conversionRate,
            'sales_conversion_master' => $conversionRate,
            'total_deals_won' => $dealsWon,
            'total_approved_revenue' => $approvedRevenue,
            'followups_completed' => $followUpsCompleted,
            'targets_completed' => $targetsCompleted,
            'leaderboard_top_sales_person' => $topSalesCount,
        ];
    }

    public function getUserAchievementShowcase(User $user): array
    {
        $roleName = $user->role?->name ?? 'all';
        $catalog = Achievement::where('is_active', true)
            ->when(!$user->isAdmin(), function ($q) use ($roleName) {
                $q->where(function ($sub) use ($roleName) {
                    $sub->where('category', 'all')->orWhere('category', $roleName);
                });
            })
            ->orderBy('display_order', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $unlockedMap = UserAchievement::where('user_id', $user->id)
            ->get()
            ->keyBy('achievement_id');

        $metrics = $this->computeVerifiedLifetimeMetrics($user);

        $items = $catalog->map(function (Achievement $ach) use ($unlockedMap, $metrics) {
            $unlockedRecord = $unlockedMap->get($ach->id);
            $current = (float) ($metrics[$ach->metric_key] ?? 0);
            $threshold = max(1, (float) $ach->threshold_value);
            $pct = $unlockedRecord ? 100 : min(100, round(($current / $threshold) * 100, 1));

            return [
                'achievement' => $ach,
                'unlocked' => (bool) $unlockedRecord,
                'unlocked_at' => $unlockedRecord?->unlocked_at,
                'current_value' => $current,
                'threshold_value' => (float) $ach->threshold_value,
                'progress_pct' => $pct,
            ];
        });

        return [
            'items' => $items,
            'unlocked_count' => $items->where('unlocked', true)->count(),
            'total_count' => $items->count(),
            'total_points' => 0,
        ];
    }

    /**
     * Celebration popups are disabled by user specification — always returns empty collection.
     */
    public function popUnseenCelebrations(User $user): Collection
    {
        return collect();
    }
}
