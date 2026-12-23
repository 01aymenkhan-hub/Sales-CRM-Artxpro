<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\CrmNotification;
use App\Models\DealClosureRequest;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeaderboardSnapshot;
use App\Models\Meeting;
use App\Models\User;
use App\Models\UserAchievement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AchievementService
{
    public function __construct(
        protected TargetService $targetService
    ) {}

    /**
     * Evaluate all active achievements for a specific user based purely on verified CRM database activity.
     * Automatically unlocks qualifying achievements and creates notifications.
     *
     * @return Collection<int, UserAchievement> Newly unlocked achievements
     */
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

            $currentValue = (float)($metrics[$achievement->metric_key] ?? 0);
            if ($currentValue >= (float)$achievement->threshold_value) {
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
                            'points_snapshot' => (int) $achievement->points,
                            'threshold_snapshot' => (float) $achievement->threshold_value,
                            'qualifying_activity_summary' => "{$achievement->metric_key}: {$currentValue} / {$achievement->threshold_value}",
                            'notified_at' => now(),
                            'celebration_seen' => false,
                            'context_data' => [
                                'metric_key' => $achievement->metric_key,
                                'achieved_value' => $currentValue,
                                'threshold' => (float)$achievement->threshold_value,
                            ],
                        ]
                    );

                    if ($record->wasRecentlyCreated) {
                        app(NotificationService::class)->sendInApp(
                            $user,
                            'Achievement Unlocked: ' . $achievement->title,
                            $achievement->description . " (+{$achievement->points} pts)",
                            'achievement',
                            route('achievements.index'),
                            [
                                'achievement_id' => $achievement->id,
                                'slug' => $achievement->slug,
                                'icon' => $achievement->icon,
                                'color' => $achievement->color,
                                'points' => $achievement->points,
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

    /**
     * Evaluate all active Bookers & Closers (for Scheduled job)
     */
    public function evaluateAllUsers(): int
    {
        $users = User::with('role')
            ->whereHas('role', fn($q) => $q->whereIn('name', ['booker', 'closer']))
            ->where('status', 'active')
            ->get();

        $totalUnlocked = 0;
        foreach ($users as $user) {
            $totalUnlocked += $this->evaluateUser($user)->count();
        }

        return $totalUnlocked;
    }

    /**
     * Compute verified lifetime metrics used for achievement thresholds (strictly real DB counts)
     */
    public function computeVerifiedLifetimeMetrics(User $user): array
    {
        $meetingsBooked = Meeting::where('booked_by_id', $user->id)
            ->countsForBookerProgress()
            ->count();

        $totalLeads = Lead::where('assigned_booker_id', $user->id)->count();
        $conversionRate = ($totalLeads > 0 && $meetingsBooked >= 5)
            ? round(($meetingsBooked / $totalLeads) * 100, 1)
            : 0.0;

        $dealsWon = DealClosureRequest::where('closer_id', $user->id)
            ->where('status', 'admin_approved')
            ->count();

        $approvedRevenue = (float) DealClosureRequest::where('closer_id', $user->id)
            ->where('status', 'admin_approved')
            ->sum('deal_amount');

        $followUpsCompleted = FollowUp::where('assigned_to', $user->id)
            ->where('status', 'completed')
            ->count();

        // Check completed targets (100%+ on any active or closed target)
        $targetsCompleted = 0;
        $userTargets = $this->targetService->getTargetsForUser($user, false);
        foreach ($userTargets as $t) {
            if (!empty($t->progress['is_achieved'])) {
                $targetsCompleted++;
            }
        }

        $topBookerCount = LeaderboardSnapshot::where('board_type', 'booker')
            ->where('user_id', $user->id)
            ->where('rank_position', 1)
            ->where('performance_score', '>', 0)
            ->count();

        $topCloserCount = LeaderboardSnapshot::where('board_type', 'closer')
            ->where('user_id', $user->id)
            ->where('rank_position', 1)
            ->where('performance_score', '>', 0)
            ->count();

        return [
            'total_meetings_booked' => $meetingsBooked,
            'booker_conversion_master' => $conversionRate,
            'total_deals_won' => $dealsWon,
            'total_approved_revenue' => $approvedRevenue,
            'followups_completed' => $followUpsCompleted,
            'targets_completed' => $targetsCompleted,
            'leaderboard_top_booker' => $topBookerCount,
            'leaderboard_top_closer' => $topCloserCount,
        ];
    }

    /**
     * Get full achievement showcase for a user (unlocked + locked with live progress %)
     */
    public function getUserAchievementShowcase(User $user): array
    {
        $roleName = $user->role?->name ?? 'all';
        $catalog = Achievement::where('is_active', true)
            ->when(!$user->isAdmin(), function ($q) use ($roleName) {
                $q->where(function ($sub) use ($roleName) {
                    $sub->where('category', 'all')->orWhere('category', $roleName);
                });
            })
            ->orderBy('points', 'asc')
            ->get();

        $unlockedMap = UserAchievement::where('user_id', $user->id)
            ->get()
            ->keyBy('achievement_id');

        $metrics = $this->computeVerifiedLifetimeMetrics($user);

        $items = $catalog->map(function (Achievement $ach) use ($unlockedMap, $metrics) {
            $unlockedRecord = $unlockedMap->get($ach->id);
            $current = (float)($metrics[$ach->metric_key] ?? 0);
            $threshold = max(1, (float)$ach->threshold_value);
            $pct = $unlockedRecord ? 100 : min(100, round(($current / $threshold) * 100, 1));

            return [
                'achievement' => $ach,
                'unlocked' => (bool)$unlockedRecord,
                'unlocked_at' => $unlockedRecord?->unlocked_at,
                'current_value' => $current,
                'threshold_value' => (float)$ach->threshold_value,
                'progress_pct' => $pct,
            ];
        });

        $totalPoints = $items->where('unlocked', true)->sum(fn($i) => $i['achievement']->points);

        return [
            'items' => $items,
            'unlocked_count' => $items->where('unlocked', true)->count(),
            'total_count' => $items->count(),
            'total_points' => $totalPoints,
        ];
    }

    /**
     * Fetch unseen newly unlocked achievements for subtle toast/modal celebration
     */
    public function popUnseenCelebrations(User $user): Collection
    {
        $unseen = UserAchievement::with('achievement')
            ->where('user_id', $user->id)
            ->where('celebration_seen', false)
            ->orderBy('unlocked_at', 'desc')
            ->get();

        if ($unseen->isNotEmpty()) {
            UserAchievement::whereIn('id', $unseen->pluck('id'))->update(['celebration_seen' => true]);
        }

        return $unseen;
    }
}
