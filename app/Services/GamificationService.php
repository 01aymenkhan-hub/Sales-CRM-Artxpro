<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\ContactActivity;
use App\Models\DealClosureRequest;
use App\Models\FollowUp;
use App\Models\GamificationEvent;
use App\Models\GamificationLevel;
use App\Models\GamificationMission;
use App\Models\GamificationPointRule;
use App\Models\GamificationRuleRevision;
use App\Models\Lead;
use App\Models\LeadImportRow;
use App\Models\Meeting;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserLevelRetentionLog;
use App\Models\UserLevelUnlock;
use App\Models\UserMissionCompletion;
use App\Models\UserScheduleOverride;
use App\Models\UserWorkingSchedule;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GamificationService
{
    public function __construct(
        protected AchievementService $achievementService,
        protected NotificationService $notificationService
    ) {}

    public function getReportingTimezone(): string
    {
        $tz = trim((string) SystemSetting::get('company_timezone', config('app.timezone', 'UTC')));
        if ($tz !== '' && in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            return $tz;
        }

        return config('app.timezone', 'UTC') ?: 'UTC';
    }

    /**
     * Resolve effective local period window & key (daily, weekly, monthly) in reporting timezone.
     *
     * @return array{period_type: string, period_key: string, start_utc: Carbon, end_utc: Carbon, tz: string}
     */
    public function resolveCurrentPeriodWindow(string $periodType, ?Carbon $referenceUtc = null): array
    {
        $tz = $this->getReportingTimezone();
        $local = ($referenceUtc ? $referenceUtc->copy() : now('UTC'))->setTimezone($tz);

        return match ($periodType) {
            GamificationMission::PERIOD_DAILY => [
                'period_type' => GamificationMission::PERIOD_DAILY,
                'period_key' => $local->format('Y-m-d'),
                'start_utc' => $local->copy()->startOfDay()->setTimezone('UTC'),
                'end_utc' => $local->copy()->endOfDay()->setTimezone('UTC'),
                'tz' => $tz,
            ],
            GamificationMission::PERIOD_WEEKLY => [
                'period_type' => GamificationMission::PERIOD_WEEKLY,
                'period_key' => $local->copy()->startOfWeek(Carbon::MONDAY)->format('o-\WW'),
                'start_utc' => $local->copy()->startOfWeek(Carbon::MONDAY)->startOfDay()->setTimezone('UTC'),
                'end_utc' => $local->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay()->setTimezone('UTC'),
                'tz' => $tz,
            ],
            default => [
                'period_type' => GamificationMission::PERIOD_MONTHLY,
                'period_key' => $local->format('Y-m'),
                'start_utc' => $local->copy()->startOfMonth()->startOfDay()->setTimezone('UTC'),
                'end_utc' => $local->copy()->endOfMonth()->endOfDay()->setTimezone('UTC'),
                'tz' => $tz,
            ],
        };
    }

    /**
     * Record a real CRM event server-side, crediting the acting user idempotently (zero duplicates under refreshes/retries),
     * then evaluate active missions, levels & achievements.
     */
    public function recordEvent(
        User $actor,
        string $eventKey,
        string $dedupeKey,
        string $summary,
        array $context = [],
        ?Carbon $occurredAt = null,
        bool $evaluateProgress = true
    ): ?GamificationEvent {
        $roleName = $actor->role?->name ?? 'all';
        if (!in_array($roleName, ['booker', 'closer', 'admin'], true)) {
            return null;
        }

        $occurredUtc = ($occurredAt ? $occurredAt->copy() : now('UTC'))->setTimezone('UTC');
        $tz = $actor->timezone ?: $this->getReportingTimezone();
        $localDate = $occurredUtc->copy()->setTimezone($tz)->toDateString();

        // Determine points & streak eligibility from Admin-configured point rules
        $points = array_key_exists('override_points', $context)
            ? (int) $context['override_points']
            : null;
        $countsForStreak = array_key_exists('override_streak', $context)
            ? (bool) $context['override_streak']
            : null;

        if ($points === null || $countsForStreak === null) {
            $rule = GamificationPointRule::where('is_active', true)
                ->where('event_key', $eventKey)
                ->whereIn('role_name', [$roleName, 'all'])
                ->orderByRaw("CASE WHEN role_name = ? THEN 0 ELSE 1 END ASC", [$roleName])
                ->first();

            if ($points === null) {
                $points = $rule ? (int) $rule->points : 0;
            }
            if ($countsForStreak === null) {
                $countsForStreak = $rule ? (bool) $rule->counts_for_streak : false;
            }
        }

        try {
            $event = GamificationEvent::firstOrCreate(
                ['dedupe_key' => $dedupeKey],
                [
                    'user_id' => $actor->id,
                    'role_name' => $roleName,
                    'event_key' => $eventKey,
                    'points' => $points,
                    'counts_for_streak' => $countsForStreak,
                    'occurred_at' => $occurredUtc,
                    'occurred_date_local' => $localDate,
                    'subject_type' => $context['subject_type'] ?? null,
                    'subject_id' => $context['subject_id'] ?? null,
                    'lead_id' => $context['lead_id'] ?? null,
                    'summary' => mb_substr($summary, 0, 250),
                    'metadata' => $context['metadata'] ?? null,
                ]
            );
        } catch (QueryException $e) {
            // Concurrent request hit unique(dedupe_key) -> return existing without double-awarding
            $event = GamificationEvent::where('dedupe_key', $dedupeKey)->first();
            return $event;
        }

        if ($event->wasRecentlyCreated && $evaluateProgress && in_array($roleName, ['booker', 'closer'], true)) {
            $this->evaluateUserProgress($actor, $occurredUtc);
        }

        return $event;
    }

    /**
     * Evaluate active missions, role levels, and achievements for a Booker or Closer.
     * Strictly server-side, idempotent, preserves historical snapshots when Admin later edits rules.
     */
    public function evaluateUserProgress(User $user, ?Carbon $referenceUtc = null): array
    {
        $roleName = $user->role?->name;
        if (!in_array($roleName, ['booker', 'closer'], true)) {
            return ['missions' => collect(), 'levels' => collect(), 'achievements' => collect(), 'regained_levels' => collect()];
        }

        // 1. Evaluate previous closed month retention consistency (strictly idempotent once per closed month)
        $this->evaluateClosedMonthRetentionForUser($user, $referenceUtc);

        // 2. Reactivate any stepped-down levels if current month consistency target has now been met
        $regainedLevels = $this->reactivateDemotedLevelsIfConsistent($user, $referenceUtc);

        // 3. Evaluate missions, new level unlocks, and achievements
        $unlockedMissions = $this->evaluateMissionsForUser($user, $referenceUtc);
        $unlockedLevels = $this->evaluateLevelsForUser($user, $referenceUtc);
        $unlockedAchievements = $this->achievementService->evaluateUser($user);

        // Log points into gamification_events for any newly unlocked achievements (idempotent)
        foreach ($unlockedAchievements as $ua) {
            $ach = $ua->achievement;
            if ($ach && $ach->points > 0) {
                $this->recordEvent(
                    $user,
                    'achievement_unlocked',
                    "achievement_pts:{$user->id}:{$ach->id}",
                    "Unlocked achievement: {$ach->title}",
                    [
                        'override_points' => (int) $ach->points,
                        'override_streak' => false,
                        'subject_type' => UserAchievement::class,
                        'subject_id' => $ua->id,
                        'metadata' => [
                            'achievement_id' => $ach->id,
                            'badge_name' => $ach->title,
                            'profile_title' => $ach->profile_title,
                            'reward_label' => $ach->reward_label,
                        ],
                    ],
                    $ua->unlocked_at,
                    false
                );
            }
        }

        // Re-check levels once more in case mission/achievement bonus points pushed user past a points_total level!
        if ($unlockedMissions->isNotEmpty() || $unlockedAchievements->isNotEmpty()) {
            $moreLevels = $this->evaluateLevelsForUser($user, $referenceUtc);
            $unlockedLevels = $unlockedLevels->merge($moreLevels);
        }

        // 4. Send proactive end-of-month retention reminder if at risk of stepping down (once per month per level)
        $this->checkCurrentMonthRetentionWarning($user, $referenceUtc);

        return [
            'missions' => $unlockedMissions,
            'levels' => $unlockedLevels,
            'regained_levels' => $regainedLevels,
            'achievements' => $unlockedAchievements,
        ];
    }

    /**
     * Evaluate all active Bookers & Closers (for scheduled maintenance command).
     */
    public function evaluateAllUsers(): int
    {
        $users = User::with('role')
            ->whereHas('role', fn($q) => $q->whereIn('name', ['booker', 'closer']))
            ->where('status', 'active')
            ->get();

        $total = 0;
        foreach ($users as $user) {
            $res = $this->evaluateUserProgress($user);
            $total += $res['missions']->count() + $res['levels']->count() + $res['achievements']->count();
        }

        return $total;
    }

    protected function evaluateMissionsForUser(User $user, ?Carbon $referenceUtc = null): Collection
    {
        $roleName = $user->role?->name;
        $missions = GamificationMission::where('is_active', true)
            ->where('role_name', $roleName)
            ->orderBy('period_type')
            ->orderBy('id')
            ->get();

        if ($missions->isEmpty()) {
            return collect();
        }

        $windows = [
            GamificationMission::PERIOD_DAILY => $this->resolveCurrentPeriodWindow(GamificationMission::PERIOD_DAILY, $referenceUtc),
            GamificationMission::PERIOD_WEEKLY => $this->resolveCurrentPeriodWindow(GamificationMission::PERIOD_WEEKLY, $referenceUtc),
            GamificationMission::PERIOD_MONTHLY => $this->resolveCurrentPeriodWindow(GamificationMission::PERIOD_MONTHLY, $referenceUtc),
        ];

        $newlyCompleted = collect();

        foreach ($missions as $mission) {
            $window = $windows[$mission->period_type] ?? $windows[GamificationMission::PERIOD_MONTHLY];
            $periodKey = $window['period_key'];

            $alreadyDone = UserMissionCompletion::where('user_id', $user->id)
                ->where('mission_id', $mission->id)
                ->where('period_key', $periodKey)
                ->exists();

            if ($alreadyDone) {
                continue;
            }

            $progress = $this->computeMissionProgress($user, $mission, $window['start_utc'], $window['end_utc']);
            if ($progress['current'] >= (float) $mission->target_value) {
                $completion = null;
                try {
                    $completion = DB::transaction(function () use ($user, $mission, $periodKey, $progress) {
                        $rec = UserMissionCompletion::firstOrCreate(
                            [
                                'user_id' => $user->id,
                                'mission_id' => $mission->id,
                                'period_key' => $periodKey,
                            ],
                            [
                                'period_type' => $mission->period_type,
                                'mission_title_snapshot' => $mission->title,
                                'event_key_snapshot' => $mission->event_key,
                                'target_value_snapshot' => $mission->target_value,
                                'achieved_value' => $progress['current'],
                                'points_awarded' => (int) $mission->reward_points,
                                'badge_name_snapshot' => $mission->badge_name,
                                'profile_title_snapshot' => $mission->profile_title,
                                'reward_snapshot' => $mission->reward_label,
                                'contributing_summary' => array_slice($progress['contributing_events'], 0, 12),
                                'completed_at' => now(),
                                'celebration_seen' => false,
                            ]
                        );

                        if ($rec->wasRecentlyCreated) {
                            AuditService::log('gamification_mission_completed', $rec, null, [
                                'user' => $user->name,
                                'mission' => $mission->title,
                                'period_type' => $mission->period_type,
                                'period_key' => $periodKey,
                                'achieved' => $progress['current'],
                                'target' => (float) $mission->target_value,
                                'points' => (int) $mission->reward_points,
                            ], $user);
                        }

                        return $rec;
                    });
                } catch (QueryException $e) {
                    continue;
                }

                if ($completion && $completion->wasRecentlyCreated) {
                    if ($mission->reward_points > 0) {
                        $this->recordEvent(
                            $user,
                            'mission_completed',
                            "mission_completed:{$user->id}:{$mission->id}:{$periodKey}",
                            "Completed " . ucfirst($mission->period_type) . " mission: {$mission->title}",
                            [
                                'override_points' => (int) $mission->reward_points,
                                'override_streak' => false,
                                'subject_type' => UserMissionCompletion::class,
                                'subject_id' => $completion->id,
                                'metadata' => [
                                    'mission_id' => $mission->id,
                                    'period_type' => $mission->period_type,
                                    'period_key' => $periodKey,
                                    'badge_name' => $mission->badge_name,
                                    'profile_title' => $mission->profile_title,
                                    'reward_label' => $mission->reward_label,
                                ],
                            ],
                            $completion->completed_at,
                            false
                        );
                    }

                    $rewardParts = array_filter([
                        $mission->reward_points > 0 ? "+{$mission->reward_points} pts" : null,
                        $mission->badge_name ? "Badge: {$mission->badge_name}" : null,
                        $mission->profile_title ? "Title: {$mission->profile_title}" : null,
                        $mission->reward_label ? "Reward: {$mission->reward_label}" : null,
                    ]);

                    $this->notificationService->sendInApp(
                        $user,
                        'Mission Completed: ' . $mission->title,
                        ucfirst($mission->period_type) . " mission achieved ({$progress['current']}/" . (int) $mission->target_value . ' ' . $mission->event_unit . ').' . (!empty($rewardParts) ? ' ' . implode(' · ', $rewardParts) : ''),
                        'achievement',
                        route('gamification.history'),
                        [
                            'kind' => 'mission',
                            'mission_id' => $mission->id,
                            'period_key' => $periodKey,
                            'points' => (int) $mission->reward_points,
                            'badge_name' => $mission->badge_name,
                            'profile_title' => $mission->profile_title,
                            'reward_label' => $mission->reward_label,
                            'system_generated' => true,
                        ],
                        null,
                        'success',
                        'achievements',
                        "mission_completed:{$user->id}:{$mission->id}:{$periodKey}"
                    );

                    $newlyCompleted->push($completion);
                }
            }
        }

        return $newlyCompleted;
    }

    protected function evaluateLevelsForUser(User $user, ?Carbon $referenceUtc = null): Collection
    {
        $roleName = $user->role?->name;
        $levels = GamificationLevel::where('is_active', true)
            ->where('role_name', $roleName)
            ->orderBy('display_order')
            ->orderBy('threshold_value')
            ->get();

        if ($levels->isEmpty()) {
            return collect();
        }

        $unlockedIds = UserLevelUnlock::where('user_id', $user->id)
            ->whereNotNull('level_id')
            ->pluck('level_id')
            ->all();

        $metrics = $this->computeLifetimeLevelMetrics($user);
        $currentWin = $this->resolveCurrentPeriodWindow(GamificationMission::PERIOD_MONTHLY, $referenceUtc);
        $unlockTime = $referenceUtc ? $referenceUtc->copy() : now();
        $newlyUnlocked = collect();

        foreach ($levels as $level) {
            if (in_array($level->id, $unlockedIds, true)) {
                continue;
            }

            $currentVal = (float) ($metrics[$level->metric_key] ?? 0);
            if ($currentVal >= (float) $level->threshold_value) {
                $unlock = null;
                try {
                    $unlock = DB::transaction(function () use ($user, $level, $roleName, $currentVal, $currentWin, $unlockTime) {
                        $rec = UserLevelUnlock::firstOrCreate(
                            [
                                'user_id' => $user->id,
                                'level_id' => $level->id,
                            ],
                            [
                                'role_name' => $roleName,
                                'level_name_snapshot' => $level->name,
                                'badge_name_snapshot' => $level->badge_name,
                                'profile_title_snapshot' => $level->profile_title,
                                'reward_snapshot' => $level->reward_label,
                                'icon_snapshot' => $level->icon ?: 'award',
                                'color_snapshot' => $level->color ?: 'amber',
                                'metric_key_snapshot' => $level->metric_key,
                                'threshold_snapshot' => $level->threshold_value,
                                'achieved_value' => $currentVal,
                                'points_awarded' => (int) $level->bonus_points,
                                'unlocked_at' => $unlockTime,
                                'celebration_seen' => false,
                                'is_currently_active' => true,
                                'last_retained_period' => $currentWin['period_key'],
                            ]
                        );

                        if ($rec->wasRecentlyCreated) {
                            AuditService::log('gamification_level_unlocked', $rec, null, [
                                'user' => $user->name,
                                'level' => $level->name,
                                'metric' => $level->metric_key,
                                'threshold' => (float) $level->threshold_value,
                                'achieved' => $currentVal,
                                'badge' => $level->badge_name,
                                'profile_title' => $level->profile_title,
                            ], $user);
                        }

                        return $rec;
                    });
                } catch (QueryException $e) {
                    continue;
                }

                if ($unlock && $unlock->wasRecentlyCreated) {
                    if ($level->bonus_points > 0) {
                        $this->recordEvent(
                            $user,
                            'level_unlocked',
                            "level_unlocked:{$user->id}:{$level->id}",
                            "Reached {$level->name} level" . ($level->badge_name ? " ({$level->badge_name})" : ''),
                            [
                                'override_points' => (int) $level->bonus_points,
                                'override_streak' => false,
                                'subject_type' => UserLevelUnlock::class,
                                'subject_id' => $unlock->id,
                                'metadata' => [
                                    'level_id' => $level->id,
                                    'level_name' => $level->name,
                                    'badge_name' => $level->badge_name,
                                    'profile_title' => $level->profile_title,
                                    'reward_label' => $level->reward_label,
                                ],
                            ],
                            $unlock->unlocked_at,
                            false
                        );
                        // Refresh points_total for subsequent levels in the same pass
                        $metrics['points_total'] = $this->computeTotalScore($user);
                    }

                    $extras = array_filter([
                        $level->badge_name ? "Badge: {$level->badge_name}" : null,
                        $level->profile_title ? "Profile Title: {$level->profile_title}" : null,
                        $level->bonus_points > 0 ? "+{$level->bonus_points} pts" : null,
                        $level->reward_label ? "Reward: {$level->reward_label}" : null,
                    ]);

                    $retentionNotice = $level->requiresRetention()
                        ? ' Retain ' . $this->formatNumber((float) $level->retention_threshold) . ' ' . $level->retention_metric_unit . '/month going forward to keep this level.'
                        : '';

                    $this->notificationService->sendInApp(
                        $user,
                        "Level Unlocked: {$level->name}",
                        "Congratulations! You reached {$level->name} ({$level->metric_label})." . (!empty($extras) ? ' ' . implode(' · ', $extras) : '') . $retentionNotice,
                        'achievement',
                        route('gamification.history'),
                        [
                            'kind' => 'level',
                            'level_id' => $level->id,
                            'level_name' => $level->name,
                            'badge_name' => $level->badge_name,
                            'profile_title' => $level->profile_title,
                            'reward_label' => $level->reward_label,
                            'points' => (int) $level->bonus_points,
                            'system_generated' => true,
                        ],
                        null,
                        'success',
                        'achievements',
                        "level_unlocked:{$user->id}:{$level->id}"
                    );

                    $newlyUnlocked->push($unlock);
                }
            }
        }

        return $newlyUnlocked;
    }

    /**
     * Compute mission progress & contributing CRM activities strictly attributed to $user within [startUtc, endUtc].
     */
    public function computeMissionProgress(User $user, GamificationMission $mission, Carbon $startUtc, Carbon $endUtc): array
    {
        $events = GamificationEvent::where('user_id', $user->id)
            ->where('event_key', $mission->event_key)
            ->whereBetween('occurred_at', [$startUtc, $endUtc])
            ->orderByDesc('occurred_at')
            ->get();

        $eventCount = $events->count();
        $contributing = $events->map(fn(GamificationEvent $ev) => [
            'id' => $ev->id,
            'summary' => $ev->summary,
            'points' => (int) $ev->points,
            'occurred_at' => $ev->occurred_at?->toIso8601String(),
            'occurred_label' => $ev->occurred_at?->copy()->setTimezone($user->timezone ?: $this->getReportingTimezone())->format('M d, g:i A'),
            'lead_id' => $ev->lead_id,
        ])->values()->all();

        // Fallback/reconcile with core CRM tables for pre-existing records created before gamification ledger existed
        $dbFallbackCount = $this->countCoreCrmEventsInPeriod($user, $mission->event_key, $startUtc, $endUtc);
        $current = (float) max($eventCount, $dbFallbackCount);

        return [
            'current' => $current,
            'contributing_events' => $contributing,
        ];
    }

    protected function countCoreCrmEventsInPeriod(User $user, string $eventKey, Carbon $startUtc, Carbon $endUtc): int
    {
        return match ($eventKey) {
            'logged_call' => ContactActivity::where('user_id', $user->id)
                ->where('activity_type', 'call')
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->count(),
            'client_response' => ContactActivity::where('user_id', $user->id)
                ->whereIn('outcome', ['client_response', 'Interested Details Saved'])
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->count(),
            'board_status_move' => ContactActivity::where('user_id', $user->id)
                ->where('activity_type', 'status_change')
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->count(),
            'lead_imported' => LeadImportRow::where('status', 'imported')
                ->whereNotNull('lead_id')
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->whereHas('batch', fn($q) => $q->where('user_id', $user->id))
                ->count(),
            'meeting_booked' => Meeting::where('booked_by_id', $user->id)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->count(),
            'meeting_qualified' => Meeting::where('booked_by_id', $user->id)
                ->countsForBookerProgress()
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->count(),
            'meeting_held' => Meeting::where('closer_id', $user->id)
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held'))
                ->whereBetween('updated_at', [$startUtc, $endUtc])
                ->count(),
            'followup_completed' => FollowUp::where('assigned_to', $user->id)
                ->where('status', 'completed')
                ->whereBetween('completed_at', [$startUtc, $endUtc])
                ->count(),
            'followup_meeting_booked' => Meeting::where('closer_id', $user->id)
                ->where('is_first_meeting', false)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->count(),
            'deal_won' => DealClosureRequest::where('closer_id', $user->id)
                ->where('status', 'admin_approved')
                ->whereBetween('admin_reviewed_at', [$startUtc, $endUtc])
                ->count(),
            default => 0,
        };
    }

    /**
     * Compute lifetime verified metrics attributed to the acting user (survives lead reassignment).
     */
    public function computeLifetimeLevelMetrics(User $user): array
    {
        $totalPoints = $this->computeTotalScore($user);

        $meetingsBooked = Meeting::where('booked_by_id', $user->id)
            ->countsForBookerProgress()
            ->count();

        $loggedCalls = max(
            ContactActivity::where('user_id', $user->id)->where('activity_type', 'call')->count(),
            GamificationEvent::where('user_id', $user->id)->where('event_key', 'logged_call')->count()
        );

        $clientResponses = max(
            ContactActivity::where('user_id', $user->id)->whereIn('outcome', ['client_response', 'Interested Details Saved'])->count(),
            GamificationEvent::where('user_id', $user->id)->where('event_key', 'client_response')->count()
        );

        $leadsImported = max(
            LeadImportRow::where('status', 'imported')->whereHas('batch', fn($q) => $q->where('user_id', $user->id))->count(),
            GamificationEvent::where('user_id', $user->id)->whereIn('event_key', ['lead_imported', 'lead_created'])->count()
        );

        $meetingsHeld = Meeting::where('closer_id', $user->id)
            ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held'))
            ->count();

        $followupsCompleted = FollowUp::where('assigned_to', $user->id)
            ->where('status', 'completed')
            ->count();

        $followupMeetingsBooked = Meeting::where('closer_id', $user->id)
            ->where('is_first_meeting', false)
            ->where('status', '!=', 'cancelled')
            ->count();

        $dealsWon = DealClosureRequest::where('closer_id', $user->id)
            ->where('status', 'admin_approved')
            ->count();

        $approvedRevenue = (float) DealClosureRequest::where('closer_id', $user->id)
            ->where('status', 'admin_approved')
            ->sum('deal_amount');

        return [
            'points_total' => $totalPoints,
            'meetings_booked' => $meetingsBooked,
            'logged_calls' => $loggedCalls,
            'client_responses' => $clientResponses,
            'leads_imported' => $leadsImported,
            'meetings_held' => $meetingsHeld,
            'followups_completed' => $followupsCompleted,
            'followup_meetings_booked' => $followupMeetingsBooked,
            'deals_won' => $dealsWon,
            'approved_revenue' => $approvedRevenue,
        ];
    }

    /**
     * Compute verified CRM & Gamification metrics within a bounded period [startUtc, endUtc] for monthly consistency retention checks.
     */
    public function computeLevelMetricsForPeriod(User $user, Carbon $startUtc, Carbon $endUtc): array
    {
        $periodPoints = (int) GamificationEvent::where('user_id', $user->id)
            ->whereBetween('occurred_at', [$startUtc, $endUtc])
            ->sum('points');

        $meetingsBooked = Meeting::where('booked_by_id', $user->id)
            ->countsForBookerProgress()
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        $loggedCalls = max(
            ContactActivity::where('user_id', $user->id)->where('activity_type', 'call')->whereBetween('created_at', [$startUtc, $endUtc])->count(),
            GamificationEvent::where('user_id', $user->id)->where('event_key', 'logged_call')->whereBetween('occurred_at', [$startUtc, $endUtc])->count()
        );

        $clientResponses = max(
            ContactActivity::where('user_id', $user->id)->whereIn('outcome', ['client_response', 'Interested Details Saved'])->whereBetween('created_at', [$startUtc, $endUtc])->count(),
            GamificationEvent::where('user_id', $user->id)->where('event_key', 'client_response')->whereBetween('occurred_at', [$startUtc, $endUtc])->count()
        );

        $leadsImported = max(
            LeadImportRow::where('status', 'imported')->whereBetween('created_at', [$startUtc, $endUtc])->whereHas('batch', fn($q) => $q->where('user_id', $user->id))->count(),
            GamificationEvent::where('user_id', $user->id)->whereIn('event_key', ['lead_imported', 'lead_created'])->whereBetween('occurred_at', [$startUtc, $endUtc])->count()
        );

        $meetingsHeld = Meeting::where('closer_id', $user->id)
            ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held'))
            ->whereBetween('updated_at', [$startUtc, $endUtc])
            ->count();

        $followupsCompleted = FollowUp::where('assigned_to', $user->id)
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$startUtc, $endUtc])
            ->count();

        $followupMeetingsBooked = Meeting::where('closer_id', $user->id)
            ->where('is_first_meeting', false)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->count();

        $dealsWon = DealClosureRequest::where('closer_id', $user->id)
            ->where('status', 'admin_approved')
            ->whereBetween('admin_reviewed_at', [$startUtc, $endUtc])
            ->count();

        $approvedRevenue = (float) DealClosureRequest::where('closer_id', $user->id)
            ->where('status', 'admin_approved')
            ->whereBetween('admin_reviewed_at', [$startUtc, $endUtc])
            ->sum('deal_amount');

        return [
            'points_total' => $periodPoints,
            'meetings_booked' => $meetingsBooked,
            'logged_calls' => $loggedCalls,
            'client_responses' => $clientResponses,
            'leads_imported' => $leadsImported,
            'meetings_held' => $meetingsHeld,
            'followups_completed' => $followupsCompleted,
            'followup_meetings_booked' => $followupMeetingsBooked,
            'deals_won' => $dealsWon,
            'approved_revenue' => $approvedRevenue,
        ];
    }

    /**
     * Evaluate prior closed month consistency for levels held before that month began.
     * If a user failed the required monthly consistency for their active tier, step them down to the lower qualifying tier,
     * log immutable audit/ledger events, and send a notification while preserving historical points & award records.
     */
    public function evaluateClosedMonthRetentionForUser(User $user, ?Carbon $referenceUtc = null): ?UserLevelRetentionLog
    {
        $tz = $this->getReportingTimezone();
        $nowLocal = ($referenceUtc ? $referenceUtc->copy() : now('UTC'))->setTimezone($tz);
        $closedLocal = $nowLocal->copy()->startOfMonth()->subMonthNoOverflow();
        $closedMonthKey = $closedLocal->format('Y-m');
        $closedMonthLabel = $closedLocal->format('M Y');

        $evalDedupe = "retention_eval:{$user->id}:{$closedMonthKey}";
        if (UserLevelRetentionLog::where('dedupe_key', $evalDedupe)->exists()) {
            return null;
        }

        $activeUnlocks = UserLevelUnlock::with('level')
            ->where('user_id', $user->id)
            ->where('is_currently_active', true)
            ->get()
            ->sortByDesc(fn(UserLevelUnlock $u) => sprintf('%06d_%012d', (int) ($u->level?->display_order ?? 0), (int) ($u->threshold_snapshot * 100)))
            ->values();

        if ($activeUnlocks->isEmpty()) {
            return null;
        }

        // Only evaluate tiers already unlocked BEFORE $closedMonthKey started (grace during the initial unlock month)
        $eligible = $activeUnlocks->filter(function (UserLevelUnlock $u) use ($tz, $closedMonthKey) {
            if (!$u->unlocked_at) {
                return false;
            }
            $unlockMonthKey = $u->unlocked_at->copy()->setTimezone($tz)->format('Y-m');
            return $unlockMonthKey < $closedMonthKey;
        });

        if ($eligible->isEmpty()) {
            return null;
        }

        $requiresAnyRetention = $eligible->contains(fn(UserLevelUnlock $u) => $u->level && $u->level->is_active && $u->level->requiresRetention());
        if (!$requiresAnyRetention) {
            return null;
        }

        $closedStartUtc = $closedLocal->copy()->startOfMonth()->setTimezone('UTC');
        $closedEndUtc = $closedLocal->copy()->endOfMonth()->setTimezone('UTC');
        $closedMetrics = $this->computeLevelMetricsForPeriod($user, $closedStartUtc, $closedEndUtc);

        $previousHighest = $activeUnlocks->first();
        $demotedItems = collect();
        $topCheckedMetric = $previousHighest->level?->effectiveRetentionMetricKey() ?: $previousHighest->metric_key_snapshot;
        $topAchieved = (float) ($closedMetrics[$topCheckedMetric] ?? 0);
        $topRequired = (float) ($previousHighest->level?->retention_threshold ?? 0);

        DB::transaction(function () use ($eligible, $closedMetrics, $closedMonthKey, $closedMonthLabel, &$demotedItems) {
            foreach ($eligible as $unlock) {
                $lvl = $unlock->level;
                if (!$lvl || !$lvl->is_active || !$lvl->requiresRetention()) {
                    $unlock->update(['last_retained_period' => $closedMonthKey]);
                    continue;
                }

                $metricKey = $lvl->effectiveRetentionMetricKey();
                $achieved = (float) ($closedMetrics[$metricKey] ?? 0);
                $required = (float) $lvl->retention_threshold;

                if ($achieved >= $required) {
                    $unlock->update([
                        'last_retained_period' => $closedMonthKey,
                        'demoted_at' => null,
                        'demoted_reason' => null,
                    ]);
                } else {
                    $reason = 'Missed ' . $closedMonthLabel . ' consistency (' . $this->formatNumber($achieved) . '/' . $this->formatNumber($required) . ' ' . $lvl->retention_metric_unit . ')';
                    $unlock->update([
                        'is_currently_active' => false,
                        'demoted_at' => now(),
                        'demoted_reason' => $reason,
                    ]);
                    $demotedItems->push([
                        'unlock' => $unlock,
                        'level' => $lvl,
                        'achieved' => $achieved,
                        'required' => $required,
                    ]);
                }
            }
        });

        $resultingHighest = UserLevelUnlock::with('level')
            ->where('user_id', $user->id)
            ->where('is_currently_active', true)
            ->get()
            ->sortByDesc(fn(UserLevelUnlock $u) => sprintf('%06d_%012d', (int) ($u->level?->display_order ?? 0), (int) ($u->threshold_snapshot * 100)))
            ->first();

        $didStepDown = $demotedItems->isNotEmpty()
            && (!$resultingHighest || (int) $resultingHighest->id !== (int) $previousHighest->id);

        if ($didStepDown) {
            $newLevelName = $resultingHighest?->level?->name ?? $resultingHighest?->level_name_snapshot ?? 'Starter';
            $prevLevelName = $previousHighest->level?->name ?? $previousHighest->level_name_snapshot;
            $topDemoted = $demotedItems->first();
            $dLvl = $topDemoted['level'];
            $dAch = $topDemoted['achieved'];
            $dReq = $topDemoted['required'];

            $note = "Stepped down from {$prevLevelName} to {$newLevelName} ({$closedMonthLabel}: "
                . $this->formatNumber($dAch) . '/' . $this->formatNumber($dReq) . " {$dLvl->retention_metric_unit})";

            $log = UserLevelRetentionLog::firstOrCreate(
                ['dedupe_key' => $evalDedupe],
                [
                    'user_id' => $user->id,
                    'period_key' => $closedMonthKey,
                    'previous_level_id' => $previousHighest->level_id,
                    'previous_level_name' => $prevLevelName,
                    'resulting_level_id' => $resultingHighest?->level_id,
                    'resulting_level_name' => $newLevelName,
                    'status' => UserLevelRetentionLog::STATUS_DEMOTED,
                    'metric_key' => $dLvl->effectiveRetentionMetricKey(),
                    'achieved_value' => $dAch,
                    'required_value' => $dReq,
                    'notes' => $note,
                    'evaluated_at' => now(),
                ]
            );

            if ($log->wasRecentlyCreated) {
                $this->recordEvent(
                    $user,
                    'level_demoted',
                    "level_demoted:{$user->id}:{$closedMonthKey}",
                    $note,
                    [
                        'override_points' => 0,
                        'override_streak' => false,
                        'subject_type' => UserLevelRetentionLog::class,
                        'subject_id' => $log->id,
                        'metadata' => [
                            'previous_level_name' => $prevLevelName,
                            'level_name' => $newLevelName,
                            'period_key' => $closedMonthKey,
                            'achieved' => $dAch,
                            'required' => $dReq,
                        ],
                    ],
                    now('UTC'),
                    false
                );

                AuditService::log('gamification_level_demoted', $log, null, [
                    'user' => $user->name,
                    'previous_level' => $prevLevelName,
                    'resulting_level' => $newLevelName,
                    'period_key' => $closedMonthKey,
                    'achieved' => $dAch,
                    'required' => $dReq,
                ], $user);

                $this->notificationService->sendInApp(
                    $user,
                    "Level Stepped Down: {$prevLevelName} → {$newLevelName}",
                    "You recorded " . $this->formatNumber($dAch) . " of " . $this->formatNumber($dReq) . " {$dLvl->retention_metric_unit} in {$closedMonthLabel}, stepping down to {$newLevelName}. Hit " . $this->formatNumber($dReq) . " {$dLvl->retention_metric_unit} this month to reclaim {$prevLevelName}!",
                    'gamification_retention',
                    route('gamification.history'),
                    [
                        'kind' => 'level_demoted',
                        'previous_level' => $prevLevelName,
                        'resulting_level' => $newLevelName,
                        'period_key' => $closedMonthKey,
                        'system_generated' => true,
                    ],
                    null,
                    'warning',
                    'achievements',
                    "level_demoted_notif:{$user->id}:{$closedMonthKey}"
                );

                User::whereHas('role', fn($q) => $q->where('name', 'admin'))
                    ->where('status', 'active')
                    ->get()
                    ->each(function (User $admin) use ($user, $prevLevelName, $newLevelName, $dAch, $dReq, $dLvl, $closedMonthLabel, $closedMonthKey) {
                        $this->notificationService->sendInApp(
                            $admin,
                            "Team Retention Update: {$user->name} stepped down to {$newLevelName}",
                            "{$user->name} recorded " . $this->formatNumber($dAch) . "/" . $this->formatNumber($dReq) . " {$dLvl->retention_metric_unit} in {$closedMonthLabel} and moved from {$prevLevelName} to {$newLevelName}.",
                            'gamification_retention',
                            route('gamification.history', ['user_id' => $user->id]),
                            ['kind' => 'level_demoted_admin', 'user_id' => $user->id, 'system_generated' => true],
                            null,
                            'warning',
                            'achievements',
                            "level_demoted_admin:{$admin->id}:{$user->id}:{$closedMonthKey}"
                        );
                    });
            }

            return $log;
        }

        // Highest active level passed monthly consistency!
        $prevName = $previousHighest->level?->name ?? $previousHighest->level_name_snapshot;
        $retainedNote = "Retained {$prevName} consistency for {$closedMonthLabel}" . ($topRequired > 0 ? ' (' . $this->formatNumber($topAchieved) . '/' . $this->formatNumber($topRequired) . ')' : '');

        $retainedLog = UserLevelRetentionLog::firstOrCreate(
            ['dedupe_key' => $evalDedupe],
            [
                'user_id' => $user->id,
                'period_key' => $closedMonthKey,
                'previous_level_id' => $previousHighest->level_id,
                'previous_level_name' => $prevName,
                'resulting_level_id' => $previousHighest->level_id,
                'resulting_level_name' => $prevName,
                'status' => UserLevelRetentionLog::STATUS_RETAINED,
                'metric_key' => $topCheckedMetric,
                'achieved_value' => $topAchieved,
                'required_value' => $topRequired,
                'notes' => $retainedNote,
                'evaluated_at' => now(),
            ]
        );

        if ($retainedLog->wasRecentlyCreated) {
            $this->recordEvent(
                $user,
                'level_retained',
                "level_retained:{$user->id}:{$closedMonthKey}",
                $retainedNote,
                [
                    'override_points' => 0,
                    'override_streak' => false,
                    'subject_type' => UserLevelRetentionLog::class,
                    'subject_id' => $retainedLog->id,
                    'metadata' => [
                        'level_name' => $prevName,
                        'period_key' => $closedMonthKey,
                        'achieved' => $topAchieved,
                        'required' => $topRequired,
                    ],
                ],
                now('UTC'),
                false
            );
        }

        return $retainedLog;
    }

    /**
     * Restore stepped-down levels automatically once the user hits the level's monthly consistency target in the active month.
     */
    public function reactivateDemotedLevelsIfConsistent(User $user, ?Carbon $referenceUtc = null): Collection
    {
        $demoted = UserLevelUnlock::with('level')
            ->where('user_id', $user->id)
            ->where('is_currently_active', false)
            ->get()
            ->sortBy(fn(UserLevelUnlock $u) => (int) ($u->level?->display_order ?? 0));

        if ($demoted->isEmpty()) {
            return collect();
        }

        $currentWin = $this->resolveCurrentPeriodWindow(GamificationMission::PERIOD_MONTHLY, $referenceUtc);
        $currentMonthKey = $currentWin['period_key'];
        $monthMetrics = $this->computeLevelMetricsForPeriod($user, $currentWin['start_utc'], $currentWin['end_utc']);
        $regained = collect();

        foreach ($demoted as $unlock) {
            $lvl = $unlock->level;
            if (!$lvl || !$lvl->is_active || !$lvl->requiresRetention()) {
                continue;
            }

            $metricKey = $lvl->effectiveRetentionMetricKey();
            $achieved = (float) ($monthMetrics[$metricKey] ?? 0);
            $required = (float) $lvl->retention_threshold;

            if ($achieved >= $required) {
                $unlock->update([
                    'is_currently_active' => true,
                    'last_retained_period' => $currentMonthKey,
                    'demoted_at' => null,
                    'demoted_reason' => null,
                ]);

                $dedupe = "retention_regained:{$user->id}:{$currentMonthKey}:{$lvl->id}";
                $log = UserLevelRetentionLog::firstOrCreate(
                    ['dedupe_key' => $dedupe],
                    [
                        'user_id' => $user->id,
                        'period_key' => $currentMonthKey,
                        'previous_level_id' => null,
                        'previous_level_name' => null,
                        'resulting_level_id' => $lvl->id,
                        'resulting_level_name' => $lvl->name,
                        'status' => UserLevelRetentionLog::STATUS_REGAINED,
                        'metric_key' => $metricKey,
                        'achieved_value' => $achieved,
                        'required_value' => $required,
                        'notes' => "Restored {$lvl->name} after hitting {$currentMonthKey} consistency (" . $this->formatNumber($achieved) . '/' . $this->formatNumber($required) . " {$lvl->retention_metric_unit})",
                        'evaluated_at' => now(),
                    ]
                );

                if ($log->wasRecentlyCreated) {
                    $this->recordEvent(
                        $user,
                        'level_regained',
                        "level_regained:{$user->id}:{$currentMonthKey}:{$lvl->id}",
                        "Restored {$lvl->name} level ({$this->formatNumber($achieved)}/{$this->formatNumber($required)} {$lvl->retention_metric_unit})",
                        [
                            'override_points' => 0,
                            'override_streak' => false,
                            'subject_type' => UserLevelRetentionLog::class,
                            'subject_id' => $log->id,
                            'metadata' => [
                                'level_id' => $lvl->id,
                                'level_name' => $lvl->name,
                                'badge_name' => $lvl->badge_name,
                                'profile_title' => $lvl->profile_title,
                            ],
                        ],
                        now('UTC'),
                        false
                    );

                    $this->notificationService->sendInApp(
                        $user,
                        "Level Restored: {$lvl->name}",
                        "Great consistency! You reached " . $this->formatNumber($achieved) . " of " . $this->formatNumber($required) . " {$lvl->retention_metric_unit} this month and reclaimed {$lvl->name} status.",
                        'achievement',
                        route('gamification.history'),
                        [
                            'kind' => 'level_regained',
                            'level_id' => $lvl->id,
                            'level_name' => $lvl->name,
                            'system_generated' => true,
                        ],
                        null,
                        'success',
                        'achievements',
                        "level_regained_notif:{$user->id}:{$currentMonthKey}:{$lvl->id}"
                    );
                }

                $regained->push($unlock);
            }
        }

        return $regained;
    }

    /**
     * Send proactive warning notification once in the final 7 days of a month if user hasn't yet met retention for their active tier.
     */
    protected function checkCurrentMonthRetentionWarning(User $user, ?Carbon $referenceUtc = null): void
    {
        $tz = $this->getReportingTimezone();
        $nowLocal = ($referenceUtc ? $referenceUtc->copy() : now('UTC'))->setTimezone($tz);
        $daysLeft = (int) $nowLocal->copy()->startOfDay()->diffInDays($nowLocal->copy()->endOfMonth()->startOfDay(), false);

        if ($daysLeft > 7) {
            return;
        }

        $currentWin = $this->resolveCurrentPeriodWindow(GamificationMission::PERIOD_MONTHLY, $referenceUtc);
        $currentMonthKey = $currentWin['period_key'];

        $highestActive = UserLevelUnlock::with('level')
            ->where('user_id', $user->id)
            ->where('is_currently_active', true)
            ->get()
            ->sortByDesc(fn(UserLevelUnlock $u) => sprintf('%06d_%012d', (int) ($u->level?->display_order ?? 0), (int) ($u->threshold_snapshot * 100)))
            ->first();

        $lvl = $highestActive?->level;
        if (!$highestActive || !$lvl || !$lvl->is_active || !$lvl->requiresRetention()) {
            return;
        }

        $unlockMonthKey = $highestActive->unlocked_at ? $highestActive->unlocked_at->copy()->setTimezone($tz)->format('Y-m') : null;
        if ($unlockMonthKey === $currentMonthKey) {
            return; // Grace during initial unlock month
        }

        $monthMetrics = $this->computeLevelMetricsForPeriod($user, $currentWin['start_utc'], $currentWin['end_utc']);
        $achieved = (float) ($monthMetrics[$lvl->effectiveRetentionMetricKey()] ?? 0);
        $required = (float) $lvl->retention_threshold;

        if ($achieved >= $required) {
            return;
        }

        $remaining = max(0.0, $required - $achieved);
        $this->notificationService->sendInApp(
            $user,
            "Consistency Reminder: Keep {$lvl->name}",
            "You have " . $this->formatNumber($achieved) . " of " . $this->formatNumber($required) . " {$lvl->retention_metric_unit} in {$nowLocal->format('M Y')}. Complete " . $this->formatNumber($remaining) . " more before month-end to retain {$lvl->name}!",
            'gamification_retention',
            route('gamification.history'),
            [
                'kind' => 'retention_warning',
                'level_id' => $lvl->id,
                'level_name' => $lvl->name,
                'month_key' => $currentMonthKey,
                'system_generated' => true,
            ],
            null,
            'warning',
            'achievements',
            "retention_warning:{$user->id}:{$currentMonthKey}:{$lvl->id}"
        );
    }

    protected function buildUserRetentionSummary(User $user, ?array $currentLevel, Collection $allUnlocks, Collection $levels, array $monthlyWin): array
    {
        $tz = $this->getReportingTimezone();
        $nowLocal = now('UTC')->setTimezone($tz);
        $monthKey = $monthlyWin['period_key'];
        $monthLabel = $nowLocal->format('F Y');
        $daysLeft = (int) $nowLocal->copy()->startOfDay()->diffInDays($nowLocal->copy()->endOfMonth()->startOfDay(), false);

        $monthMetrics = $this->computeLevelMetricsForPeriod($user, $monthlyWin['start_utc'], $monthlyWin['end_utc']);

        $heldUnlock = $allUnlocks
            ->where('is_currently_active', true)
            ->sortByDesc(fn(UserLevelUnlock $u) => sprintf('%06d_%012d', (int) ($u->level?->display_order ?? 0), (int) ($u->threshold_snapshot * 100)))
            ->first();

        $demotedHighest = $allUnlocks
            ->where('is_currently_active', false)
            ->sortByDesc(fn(UserLevelUnlock $u) => sprintf('%06d_%012d', (int) ($u->level?->display_order ?? 0), (int) ($u->threshold_snapshot * 100)))
            ->first();

        $reclaimInfo = null;
        if ($demotedHighest && $demotedHighest->level && $demotedHighest->level->is_active && $demotedHighest->level->requiresRetention()) {
            $dLvl = $demotedHighest->level;
            $dCur = (float) ($monthMetrics[$dLvl->effectiveRetentionMetricKey()] ?? 0);
            $dReq = max(1.0, (float) $dLvl->retention_threshold);
            $reclaimInfo = [
                'level_id' => $dLvl->id,
                'level_name' => $dLvl->name,
                'current_value' => $dCur,
                'required_value' => (float) $dLvl->retention_threshold,
                'remaining' => max(0.0, (float) $dLvl->retention_threshold - $dCur),
                'progress_pct' => min(100.0, round(($dCur / $dReq) * 100, 1)),
                'unit' => $dLvl->retention_metric_unit,
                'demoted_reason' => $demotedHighest->demoted_reason,
                'demoted_at' => $demotedHighest->demoted_at,
            ];
        }

        $recentLogs = UserLevelRetentionLog::where('user_id', $user->id)
            ->orderByDesc('evaluated_at')
            ->limit(6)
            ->get();

        $heldLvl = $heldUnlock?->level;
        if (!$heldUnlock || !$heldLvl) {
            return [
                'has_rule' => (bool) $reclaimInfo,
                'status' => $reclaimInfo ? 'demoted' : 'none',
                'held_level_name' => $reclaimInfo ? 'Starter' : null,
                'metric_unit' => $reclaimInfo['unit'] ?? null,
                'current_value' => $reclaimInfo['current_value'] ?? 0,
                'required_value' => $reclaimInfo['required_value'] ?? 0,
                'remaining' => $reclaimInfo['remaining'] ?? 0,
                'progress_pct' => $reclaimInfo['progress_pct'] ?? 0,
                'month_key' => $monthKey,
                'month_label' => $monthLabel,
                'days_left' => $daysLeft,
                'is_grace_month' => false,
                'reclaim_level' => $reclaimInfo,
                'recent_logs' => $recentLogs,
                'status_text' => $reclaimInfo
                    ? "Stepped down from {$reclaimInfo['level_name']} · Hit " . $this->formatNumber($reclaimInfo['required_value']) . " {$reclaimInfo['unit']} this month to reclaim"
                    : 'Unlock a level with monthly retention rules to track consistency',
            ];
        }

        if (!$heldLvl->requiresRetention()) {
            return [
                'has_rule' => (bool) $reclaimInfo,
                'status' => $reclaimInfo ? 'demoted' : 'permanent',
                'held_level_name' => $heldLvl->name,
                'metric_unit' => $reclaimInfo['unit'] ?? $heldLvl->metric_unit,
                'current_value' => $reclaimInfo['current_value'] ?? 0,
                'required_value' => $reclaimInfo['required_value'] ?? 0,
                'remaining' => $reclaimInfo['remaining'] ?? 0,
                'progress_pct' => $reclaimInfo['progress_pct'] ?? 100.0,
                'month_key' => $monthKey,
                'month_label' => $monthLabel,
                'days_left' => $daysLeft,
                'is_grace_month' => false,
                'reclaim_level' => $reclaimInfo,
                'recent_logs' => $recentLogs,
                'status_text' => $reclaimInfo
                    ? "Currently {$heldLvl->name} · Reclaim {$reclaimInfo['level_name']} (" . $this->formatNumber($reclaimInfo['current_value']) . '/' . $this->formatNumber($reclaimInfo['required_value']) . " {$reclaimInfo['unit']})"
                    : "{$heldLvl->name} has permanent tier retention (no monthly decay)",
            ];
        }

        $metricKey = $heldLvl->effectiveRetentionMetricKey();
        $cur = (float) ($monthMetrics[$metricKey] ?? 0);
        $req = (float) $heldLvl->retention_threshold;
        $rem = max(0.0, $req - $cur);
        $pct = min(100.0, round(($cur / max(1.0, $req)) * 100, 1));
        $unlockMonthKey = $heldUnlock->unlocked_at ? $heldUnlock->unlocked_at->copy()->setTimezone($tz)->format('Y-m') : null;
        $isGrace = ($unlockMonthKey === $monthKey);

        $status = match (true) {
            $cur >= $req => 'retained',
            $reclaimInfo !== null => 'demoted',
            !$isGrace && $daysLeft <= 7 => 'at_risk',
            default => 'in_progress',
        };

        $statusText = match ($status) {
            'retained' => "{$heldLvl->name} retained for {$nowLocal->format('M Y')} (" . $this->formatNumber($cur) . '/' . $this->formatNumber($req) . " {$heldLvl->retention_metric_unit})",
            'at_risk' => "At Risk: " . $this->formatNumber($cur) . " of " . $this->formatNumber($req) . " {$heldLvl->retention_metric_unit} · " . $this->formatNumber($rem) . " more in {$daysLeft}d to keep {$heldLvl->name}",
            'demoted' => "Holding {$heldLvl->name} · " . $this->formatNumber($cur) . '/' . $this->formatNumber($req) . " {$heldLvl->retention_metric_unit} (Reclaim {$reclaimInfo['level_name']} at " . $this->formatNumber($reclaimInfo['required_value']) . ")",
            default => $isGrace
                ? "Unlocked in {$nowLocal->format('M Y')} · Next month keep " . $this->formatNumber($req) . " {$heldLvl->retention_metric_unit} to retain {$heldLvl->name}"
                : "Retaining {$heldLvl->name}: " . $this->formatNumber($cur) . " of " . $this->formatNumber($req) . " {$heldLvl->retention_metric_unit} · " . $this->formatNumber($rem) . " needed this month",
        };

        return [
            'has_rule' => true,
            'status' => $status,
            'held_level_name' => $heldLvl->name,
            'held_level_badge' => $heldLvl->badge_name,
            'metric_key' => $metricKey,
            'metric_label' => $heldLvl->retention_metric_label,
            'metric_unit' => $heldLvl->retention_metric_unit,
            'current_value' => $cur,
            'required_value' => $req,
            'remaining' => $rem,
            'progress_pct' => $pct,
            'month_key' => $monthKey,
            'month_label' => $monthLabel,
            'days_left' => $daysLeft,
            'is_grace_month' => $isGrace,
            'reclaim_level' => $reclaimInfo,
            'recent_logs' => $recentLogs,
            'status_text' => $statusText,
        ];
    }

    protected function formatNumber(float $value): string
    {
        return fmod($value, 1.0) === 0.0 ? number_format($value, 0) : number_format($value, 1);
    }

    /**
     * Total verified score from immutable ledger (plus any legacy unlocked achievements created before ledger existed).
     */
    public function computeTotalScore(User $user): int
    {
        $ledgerSum = (int) GamificationEvent::where('user_id', $user->id)->sum('points');

        // Include any legacy UserAchievement points not already recorded in gamification_events
        $recordedAchIds = GamificationEvent::where('user_id', $user->id)
            ->where('event_key', 'achievement_unlocked')
            ->get(['metadata'])
            ->map(fn($e) => (int) ($e->metadata['achievement_id'] ?? 0))
            ->filter()
            ->all();

        $legacyAchPoints = UserAchievement::with('achievement')
            ->where('user_id', $user->id)
            ->when(!empty($recordedAchIds), fn($q) => $q->whereNotIn('achievement_id', $recordedAchIds))
            ->get()
            ->sum(fn(UserAchievement $ua) => (int) ($ua->points_snapshot ?? $ua->achievement?->points ?? 0));

        return max(0, $ledgerSum + $legacyAchPoints);
    }

    /**
     * Compute work streak strictly from qualifying activity on configured working days (respecting overrides/holidays).
     */
    public function computeWorkStreak(User $user): array
    {
        $tz = $user->timezone ?: $this->getReportingTimezone();
        $todayLocal = now('UTC')->setTimezone($tz)->startOfDay();

        // Determine configured working weekdays (default Mon–Fri if user has no explicit schedule rows)
        $schedules = UserWorkingSchedule::where('user_id', $user->id)->get()->keyBy('day_of_week');
        if ($schedules->isEmpty()) {
            $workingDays = [1, 2, 3, 4, 5]; // Mon-Fri default
            $workingDaysLabel = 'Mon–Fri (Default)';
        } else {
            $workingDays = $schedules->filter(fn($s) => (bool) $s->is_working_day)->keys()->map(fn($d) => (int) $d)->values()->all();
            if (empty($workingDays)) {
                $workingDays = [1, 2, 3, 4, 5];
            }
            $dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
            $workingDaysLabel = collect($workingDays)->sort()->map(fn($d) => $dayNames[$d] ?? '')->implode(', ');
        }

        // Load overrides for the last 120 days
        $startCheck = $todayLocal->copy()->subDays(120);
        $overrides = UserScheduleOverride::where('user_id', $user->id)
            ->whereDate('date', '>=', $startCheck->toDateString())
            ->whereDate('date', '<=', $todayLocal->toDateString())
            ->get()
            ->keyBy(fn($o) => $o->date instanceof Carbon ? $o->date->toDateString() : substr((string) $o->date, 0, 10));

        $qualifyingDates = GamificationEvent::where('user_id', $user->id)
            ->where('counts_for_streak', true)
            ->whereDate('occurred_date_local', '>=', $startCheck->toDateString())
            ->whereDate('occurred_date_local', '<=', $todayLocal->toDateString())
            ->distinct()
            ->pluck('occurred_date_local')
            ->map(fn($d) => $d instanceof Carbon ? $d->toDateString() : substr((string) $d, 0, 10))
            ->flip()
            ->all();

        $isWorkingDay = function (Carbon $day) use ($workingDays, $overrides): bool {
            $dateStr = $day->toDateString();
            if ($overrides->has($dateStr)) {
                return (bool) $overrides->get($dateStr)->is_available;
            }
            return in_array($day->dayOfWeek, $workingDays, true);
        };

        $activeToday = isset($qualifyingDates[$todayLocal->toDateString()]);

        // Calculate current streak walking backwards over working days
        $currentStreak = 0;
        $cursor = $todayLocal->copy();

        // If today is a working day and user hasn't logged activity yet today, allow streak to carry through yesterday's working day
        if (!$activeToday && $isWorkingDay($cursor)) {
            $cursor->subDay();
        }

        for ($i = 0; $i < 120; $i++) {
            $dateStr = $cursor->toDateString();
            if (isset($qualifyingDates[$dateStr])) {
                $currentStreak++;
            } elseif ($isWorkingDay($cursor)) {
                break;
            }
            $cursor->subDay();
        }

        // Calculate longest streak across the 120-day lookback window
        $longestStreak = $currentStreak;
        $running = 0;
        $scan = $startCheck->copy();
        while ($scan->lte($todayLocal)) {
            $dateStr = $scan->toDateString();
            if (isset($qualifyingDates[$dateStr])) {
                $running++;
                if ($running > $longestStreak) {
                    $longestStreak = $running;
                }
            } elseif ($isWorkingDay($scan)) {
                $running = 0;
            }
            $scan->addDay();
        }

        return [
            'current_days' => $currentStreak,
            'longest_days' => $longestStreak,
            'active_today' => $activeToday,
            'working_days_label' => $workingDaysLabel,
        ];
    }

    /**
     * Build an interactive monthly Activity Calendar showing each day's CRM events, points earned & working-day status.
     */
    public function getActivityCalendar(User $user, ?string $month = null): array
    {
        $tz = $user->timezone ?: $this->getReportingTimezone();
        try {
            $monthStart = $month && preg_match('/^\d{4}-\d{2}$/', $month)
                ? Carbon::createFromFormat('Y-m-d', $month . '-01', $tz)->startOfMonth()
                : now('UTC')->setTimezone($tz)->startOfMonth();
        } catch (\Throwable $e) {
            $monthStart = now('UTC')->setTimezone($tz)->startOfMonth();
        }

        $monthEnd = $monthStart->copy()->endOfMonth();
        $todayStr = now('UTC')->setTimezone($tz)->toDateString();

        $schedules = UserWorkingSchedule::where('user_id', $user->id)->get()->keyBy('day_of_week');
        $workingDays = $schedules->isEmpty()
            ? [1, 2, 3, 4, 5]
            : $schedules->filter(fn($s) => (bool) $s->is_working_day)->keys()->map(fn($d) => (int) $d)->values()->all();

        $events = GamificationEvent::where('user_id', $user->id)
            ->whereDate('occurred_date_local', '>=', $monthStart->toDateString())
            ->whereDate('occurred_date_local', '<=', $monthEnd->toDateString())
            ->orderByDesc('occurred_at')
            ->get();

        $eventsByDate = $events->groupBy(fn($e) => $e->occurred_date_local instanceof Carbon
            ? $e->occurred_date_local->toDateString()
            : substr((string) $e->occurred_date_local, 0, 10));

        $days = [];
        $cursor = $monthStart->copy();
        while ($cursor->lte($monthEnd)) {
            $dateStr = $cursor->toDateString();
            $dayEvents = $eventsByDate->get($dateStr, collect());
            $pts = (int) $dayEvents->sum('points');
            $cnt = $dayEvents->count();
            $hasStreak = $dayEvents->contains(fn($e) => (bool) $e->counts_for_streak);

            $intensity = 0;
            if ($cnt > 0 || $pts > 0) {
                $intensity = match (true) {
                    $pts >= 150 || $cnt >= 10 => 4,
                    $pts >= 75 || $cnt >= 5 => 3,
                    $pts >= 25 || $cnt >= 2 => 2,
                    default => 1,
                };
            }

            $days[] = [
                'date' => $dateStr,
                'day' => (int) $cursor->day,
                'weekday' => $cursor->format('D'),
                'day_of_week' => (int) $cursor->dayOfWeek,
                'is_today' => $dateStr === $todayStr,
                'is_working_day' => in_array($cursor->dayOfWeek, $workingDays, true),
                'event_count' => $cnt,
                'points_earned' => $pts,
                'has_streak' => $hasStreak,
                'intensity' => $intensity,
                'events' => $dayEvents->take(20)->map(fn(GamificationEvent $ev) => [
                    'id' => $ev->id,
                    'event_key' => $ev->event_key,
                    'event_label' => $ev->event_label,
                    'summary' => $ev->summary,
                    'points' => (int) $ev->points,
                    'time' => $ev->occurred_at?->copy()->setTimezone($tz)->format('g:i A'),
                ])->values()->all(),
            ];
            $cursor->addDay();
        }

        // Leading blank offset (Monday = 0 .. Sunday = 6)
        $leadingBlanks = ((int) $monthStart->dayOfWeekIso) - 1;

        return [
            'month_key' => $monthStart->format('Y-m'),
            'month_label' => $monthStart->format('F Y'),
            'prev_month' => $monthStart->copy()->subMonthNoOverflow()->format('Y-m'),
            'next_month' => $monthStart->copy()->addMonthNoOverflow()->format('Y-m'),
            'leading_blanks' => $leadingBlanks,
            'total_month_points' => (int) $events->sum('points'),
            'active_days_count' => $eventsByDate->count(),
            'days' => $days,
        ];
    }

    /**
     * Full role-aware Gamification Summary for Dashboards, Profile, Missions & History screens.
     */
    public function getUserGamificationSummary(User $user, ?string $calendarMonth = null): array
    {
        $roleName = $user->role?->name ?? 'booker';
        $metrics = $this->computeLifetimeLevelMetrics($user);
        $totalScore = (int) $metrics['points_total'];

        $dailyWin = $this->resolveCurrentPeriodWindow(GamificationMission::PERIOD_DAILY);
        $weeklyWin = $this->resolveCurrentPeriodWindow(GamificationMission::PERIOD_WEEKLY);
        $monthlyWin = $this->resolveCurrentPeriodWindow(GamificationMission::PERIOD_MONTHLY);

        $todayScore = (int) GamificationEvent::where('user_id', $user->id)
            ->whereBetween('occurred_at', [$dailyWin['start_utc'], $dailyWin['end_utc']])
            ->sum('points');
        $weekScore = (int) GamificationEvent::where('user_id', $user->id)
            ->whereBetween('occurred_at', [$weeklyWin['start_utc'], $weeklyWin['end_utc']])
            ->sum('points');
        $monthScore = (int) GamificationEvent::where('user_id', $user->id)
            ->whereBetween('occurred_at', [$monthlyWin['start_utc'], $monthlyWin['end_utc']])
            ->sum('points');

        // Active configured levels for user's role
        $levels = GamificationLevel::where('is_active', true)
            ->where('role_name', $roleName)
            ->orderBy('display_order')
            ->orderBy('threshold_value')
            ->get();

        $allUnlocks = UserLevelUnlock::with('level')
            ->where('user_id', $user->id)
            ->get();

        $unlocksByLevelId = $allUnlocks->keyBy('level_id');

        $stagedLevels = $levels->map(function (GamificationLevel $lvl) use ($unlocksByLevelId, $metrics) {
            $unlock = $unlocksByLevelId->get($lvl->id);
            $isActiveUnlock = (bool) ($unlock && $unlock->is_currently_active);
            $isDemotedUnlock = (bool) ($unlock && !$unlock->is_currently_active);
            $current = (float) ($metrics[$lvl->metric_key] ?? 0);
            $threshold = max(1.0, (float) $lvl->threshold_value);
            $remaining = max(0.0, (float) $lvl->threshold_value - $current);
            $pct = $isActiveUnlock ? 100.0 : min(100.0, round(($current / $threshold) * 100, 1));

            return [
                'level' => $lvl,
                'unlocked' => $isActiveUnlock,
                'ever_unlocked' => (bool) $unlock,
                'is_demoted' => $isDemotedUnlock,
                'demoted_reason' => $unlock?->demoted_reason,
                'unlocked_at' => $unlock?->unlocked_at,
                'current_count' => $current,
                'threshold' => (float) $lvl->threshold_value,
                'remaining' => $remaining,
                'progress_pct' => $pct,
                'exact_requirement_text' => $isDemotedUnlock
                    ? ('Stepped down · Hit ' . $this->formatNumber((float) $lvl->retention_threshold) . ' ' . $lvl->retention_metric_unit . '/mo to reclaim')
                    : $this->formatRequirementText($current, (float) $lvl->threshold_value, $lvl->metric_unit, $isActiveUnlock),
            ];
        });

        $currentLevel = $stagedLevels->where('unlocked', true)->last();
        if (!$currentLevel) {
            // Fallback to highest currently active historical unlocked level even if Admin edited/deactivated level catalog
            $historicalUnlock = $allUnlocks
                ->where('is_currently_active', true)
                ->sortByDesc('unlocked_at')
                ->sortByDesc('threshold_snapshot')
                ->first();
            if ($historicalUnlock) {
                $currentLevel = [
                    'level' => null,
                    'snapshot_name' => $historicalUnlock->level_name_snapshot,
                    'badge_name' => $historicalUnlock->badge_name_snapshot,
                    'profile_title' => $historicalUnlock->profile_title_snapshot,
                    'icon' => $historicalUnlock->icon_snapshot,
                    'color' => $historicalUnlock->color_snapshot,
                    'unlocked' => true,
                    'unlocked_at' => $historicalUnlock->unlocked_at,
                ];
            }
        }

        $nextLevel = $stagedLevels->firstWhere('ever_unlocked', false) ?? $stagedLevels->firstWhere('is_demoted', true);
        $retentionSummary = $this->buildUserRetentionSummary($user, $currentLevel, $allUnlocks, $levels, $monthlyWin);

        // Next achievement from AchievementService
        $achShowcase = $this->achievementService->getUserAchievementShowcase($user);
        $nextAchRaw = $achShowcase['items']->where('unlocked', false)->sortByDesc('progress_pct')->first();
        $nextAchievement = null;
        if ($nextAchRaw) {
            $achObj = $nextAchRaw['achievement'];
            $cur = (float) $nextAchRaw['current_value'];
            $thr = (float) $nextAchRaw['threshold_value'];
            $rem = max(0.0, $thr - $cur);
            $unit = match ($achObj->metric_key) {
                'total_meetings_booked' => 'qualifying meetings',
                'total_deals_won' => 'approved deals',
                'total_approved_revenue' => 'USD revenue',
                'followups_completed' => 'completed follow-ups',
                'targets_completed' => 'completed targets',
                'booker_conversion_master' => '% booking conversion',
                default => str_replace('_', ' ', $achObj->metric_key),
            };
            $nextAchievement = [
                'achievement' => $achObj,
                'current_count' => $cur,
                'threshold' => $thr,
                'remaining' => $rem,
                'progress_pct' => (float) $nextAchRaw['progress_pct'],
                'exact_requirement_text' => $this->formatRequirementText($cur, $thr, $unit, false),
            ];
        }

        // Active & Completed Missions grouped by Daily, Weekly, Monthly
        $missionsByPeriod = [
            GamificationMission::PERIOD_DAILY => [],
            GamificationMission::PERIOD_WEEKLY => [],
            GamificationMission::PERIOD_MONTHLY => [],
        ];

        $windowsMap = [
            GamificationMission::PERIOD_DAILY => $dailyWin,
            GamificationMission::PERIOD_WEEKLY => $weeklyWin,
            GamificationMission::PERIOD_MONTHLY => $monthlyWin,
        ];

        $activeMissions = GamificationMission::where('is_active', true)
            ->where('role_name', $roleName)
            ->orderBy('period_type')
            ->orderBy('target_value')
            ->get();

        foreach ($activeMissions as $mission) {
            $win = $windowsMap[$mission->period_type] ?? $monthlyWin;
            $completion = UserMissionCompletion::where('user_id', $user->id)
                ->where('mission_id', $mission->id)
                ->where('period_key', $win['period_key'])
                ->first();

            $prog = $this->computeMissionProgress($user, $mission, $win['start_utc'], $win['end_utc']);
            $target = max(1.0, (float) $mission->target_value);
            $current = $completion ? max($prog['current'], (float) $completion->achieved_value) : $prog['current'];
            $remaining = max(0.0, (float) $mission->target_value - $current);
            $pct = $completion ? 100.0 : min(100.0, round(($current / $target) * 100, 1));

            $missionsByPeriod[$mission->period_type][] = [
                'id' => $mission->id,
                'title' => $mission->title,
                'description' => $mission->description,
                'period_type' => $mission->period_type,
                'period_label' => ucfirst($mission->period_type),
                'period_key' => $win['period_key'],
                'event_key' => $mission->event_key,
                'event_label' => $mission->event_label,
                'event_unit' => $mission->event_unit,
                'target_value' => (float) $mission->target_value,
                'current_value' => $current,
                'remaining' => $remaining,
                'progress_pct' => $pct,
                'is_completed' => (bool) $completion,
                'completed_at' => $completion?->completed_at,
                'reward_points' => (int) $mission->reward_points,
                'badge_name' => $mission->badge_name,
                'profile_title' => $mission->profile_title,
                'reward_label' => $mission->reward_label,
                'icon' => $mission->icon ?: 'target',
                'color' => $mission->color ?: 'blue',
                'exact_requirement_text' => $this->formatRequirementText($current, (float) $mission->target_value, $mission->event_unit, (bool) $completion),
                'contributing_events' => $completion && !empty($completion->contributing_summary)
                    ? $completion->contributing_summary
                    : $prog['contributing_events'],
            ];
        }

        // Earned Badges, Titles & Rewards (merged across Level Unlocks, Mission Completions & Achievements)
        $earnedBadges = $this->collectEarnedBadgesAndTitles($user);
        $streak = $this->computeWorkStreak($user);
        $activityCalendar = $this->getActivityCalendar($user, $calendarMonth);

        $hasConfiguredRules = $levels->isNotEmpty()
            || $activeMissions->isNotEmpty()
            || GamificationPointRule::where('is_active', true)->whereIn('role_name', [$roleName, 'all'])->exists();

        $recentEvents = GamificationEvent::where('user_id', $user->id)
            ->orderByDesc('occurred_at')
            ->limit(8)
            ->get();

        return [
            'role_name' => $roleName,
            'has_configured_rules' => $hasConfiguredRules,
            'total_score' => $totalScore,
            'today_score' => $todayScore,
            'week_score' => $weekScore,
            'month_score' => $monthScore,
            'current_level' => $currentLevel,
            'next_level' => $nextLevel,
            'staged_levels' => $stagedLevels,
            'retention' => $retentionSummary,
            'next_achievement' => $nextAchievement,
            'achievement_showcase' => $achShowcase,
            'missions' => $missionsByPeriod,
            'missions_completed_count' => collect($missionsByPeriod)->flatten(1)->where('is_completed', true)->count(),
            'missions_total_count' => collect($missionsByPeriod)->flatten(1)->count(),
            'streak' => $streak,
            'activity_calendar' => $activityCalendar,
            'earned_badges' => $earnedBadges['badges'],
            'earned_titles' => $earnedBadges['titles'],
            'earned_rewards' => $earnedBadges['rewards'],
            'active_profile_title' => $user->activeProfileTitle(),
            'recent_events' => $recentEvents,
            'lifetime_metrics' => $metrics,
        ];
    }

    /**
     * Collect immutable earned Badges, Profile Titles & Internal Rewards attached to a user's profile.
     */
    public function collectEarnedBadgesAndTitles(User $user): array
    {
        $badges = collect();
        $titles = collect();
        $rewards = collect();

        foreach ($user->levelUnlocks()->get() as $u) {
            if ($u->badge_name_snapshot) {
                $badges->push([
                    'name' => $u->badge_name_snapshot,
                    'source' => 'Level: ' . $u->level_name_snapshot,
                    'icon' => $u->icon_snapshot ?: 'award',
                    'color' => $u->color_snapshot ?: 'amber',
                    'earned_at' => $u->unlocked_at,
                ]);
            }
            if ($u->profile_title_snapshot) {
                $titles->push([
                    'title' => $u->profile_title_snapshot,
                    'source' => 'Level: ' . $u->level_name_snapshot,
                    'earned_at' => $u->unlocked_at,
                ]);
            }
            if ($u->reward_snapshot) {
                $rewards->push([
                    'reward' => $u->reward_snapshot,
                    'source' => 'Level: ' . $u->level_name_snapshot,
                    'earned_at' => $u->unlocked_at,
                ]);
            }
        }

        foreach ($user->missionCompletions()->get() as $mc) {
            if ($mc->badge_name_snapshot) {
                $badges->push([
                    'name' => $mc->badge_name_snapshot,
                    'source' => ucfirst($mc->period_type) . ' Mission: ' . $mc->mission_title_snapshot,
                    'icon' => $mc->mission?->icon ?: 'target',
                    'color' => $mc->mission?->color ?: 'teal',
                    'earned_at' => $mc->completed_at,
                ]);
            }
            if ($mc->profile_title_snapshot) {
                $titles->push([
                    'title' => $mc->profile_title_snapshot,
                    'source' => 'Mission: ' . $mc->mission_title_snapshot,
                    'earned_at' => $mc->completed_at,
                ]);
            }
            if ($mc->reward_snapshot) {
                $rewards->push([
                    'reward' => $mc->reward_snapshot,
                    'source' => 'Mission: ' . $mc->mission_title_snapshot,
                    'earned_at' => $mc->completed_at,
                ]);
            }
        }

        foreach ($user->userAchievements()->with('achievement')->get() as $ua) {
            $titleName = $ua->title_snapshot ?: $ua->achievement?->title;
            if ($titleName) {
                $badges->push([
                    'name' => $titleName,
                    'source' => 'Achievement',
                    'icon' => $ua->achievement?->icon ?: 'trophy',
                    'color' => $ua->achievement?->color ?: 'purple',
                    'earned_at' => $ua->unlocked_at,
                ]);
            }
            $profTitle = $ua->profile_title_snapshot ?: $ua->achievement?->profile_title;
            if ($profTitle) {
                $titles->push([
                    'title' => $profTitle,
                    'source' => 'Achievement: ' . $titleName,
                    'earned_at' => $ua->unlocked_at,
                ]);
            }
            $rew = $ua->reward_snapshot ?: $ua->achievement?->reward_label;
            if ($rew) {
                $rewards->push([
                    'reward' => $rew,
                    'source' => 'Achievement: ' . $titleName,
                    'earned_at' => $ua->unlocked_at,
                ]);
            }
        }

        return [
            'badges' => $badges->sortByDesc('earned_at')->unique('name')->values(),
            'titles' => $titles->sortByDesc('earned_at')->unique('title')->values(),
            'rewards' => $rewards->sortByDesc('earned_at')->values(),
        ];
    }

    /**
     * Pop ALL unseen celebrations (Levels + Missions + Achievements) strictly ONCE per award across all themes!
     */
    public function popAllUnseenCelebrations(User $user): Collection
    {
        $items = collect();

        $unseenLevels = UserLevelUnlock::where('user_id', $user->id)
            ->where('celebration_seen', false)
            ->orderByDesc('unlocked_at')
            ->get();
        if ($unseenLevels->isNotEmpty()) {
            UserLevelUnlock::whereIn('id', $unseenLevels->pluck('id'))->update(['celebration_seen' => true]);
            foreach ($unseenLevels as $ul) {
                $items->push([
                    'kind' => 'level',
                    'kicker' => 'Level Up Unlocked!',
                    'title' => $ul->level_name_snapshot . ($ul->badge_name_snapshot ? ' · ' . $ul->badge_name_snapshot : ''),
                    'description' => $ul->profile_title_snapshot
                        ? "New profile title earned: {$ul->profile_title_snapshot}"
                        : 'You reached a new performance tier!',
                    'reward_label' => $ul->reward_snapshot,
                    'points' => (int) $ul->points_awarded,
                    'icon' => $ul->icon_snapshot ?: 'crown',
                    'color' => $ul->color_snapshot ?: 'amber',
                    'unlocked_at' => $ul->unlocked_at,
                ]);
            }
        }

        $unseenMissions = UserMissionCompletion::with('mission')
            ->where('user_id', $user->id)
            ->where('celebration_seen', false)
            ->orderByDesc('completed_at')
            ->get();
        if ($unseenMissions->isNotEmpty()) {
            UserMissionCompletion::whereIn('id', $unseenMissions->pluck('id'))->update(['celebration_seen' => true]);
            foreach ($unseenMissions as $mc) {
                $items->push([
                    'kind' => 'mission',
                    'kicker' => ucfirst($mc->period_type) . ' Mission Complete!',
                    'title' => $mc->mission_title_snapshot,
                    'description' => ($mc->badge_name_snapshot ? "Badge earned: {$mc->badge_name_snapshot}. " : '')
                        . "Achieved " . (int) $mc->achieved_value . " / " . (int) $mc->target_value_snapshot . ".",
                    'reward_label' => $mc->reward_snapshot,
                    'points' => (int) $mc->points_awarded,
                    'icon' => $mc->mission?->icon ?: 'target',
                    'color' => $mc->mission?->color ?: 'teal',
                    'unlocked_at' => $mc->completed_at,
                ]);
            }
        }

        $unseenAchievements = $this->achievementService->popUnseenCelebrations($user);
        foreach ($unseenAchievements as $ua) {
            $ach = $ua->achievement;
            if (!$ach) {
                continue;
            }
            $items->push([
                'kind' => 'achievement',
                'kicker' => 'Achievement Unlocked!',
                'title' => $ua->title_snapshot ?: $ach->title,
                'description' => $ach->description,
                'reward_label' => $ua->reward_snapshot ?: $ach->reward_label,
                'points' => (int) ($ua->points_snapshot ?? $ach->points),
                'icon' => $ach->icon ?: 'trophy',
                'color' => $ach->color ?: 'amber',
                'unlocked_at' => $ua->unlocked_at,
            ]);
        }

        return $items;
    }

    /**
     * Period gamification snapshot used inside Daily, Weekly, and Monthly Periodic Reports so dashboards & reports reconcile!
     */
    public function getPeriodGamificationSnapshot(User $user, Carbon $startUtc, Carbon $endUtc): array
    {
        $events = GamificationEvent::where('user_id', $user->id)
            ->whereBetween('occurred_at', [$startUtc, $endUtc])
            ->get(['event_key', 'points']);

        $pointsEarned = (int) $events->sum('points');
        $phoneCopies = $events->where('event_key', 'phone_copied')->count();

        $missionsCompleted = UserMissionCompletion::where('user_id', $user->id)
            ->whereBetween('completed_at', [$startUtc, $endUtc])
            ->count();

        $levelsUnlocked = UserLevelUnlock::where('user_id', $user->id)
            ->whereBetween('unlocked_at', [$startUtc, $endUtc])
            ->pluck('level_name_snapshot')
            ->all();

        $achievementsUnlocked = UserAchievement::with('achievement')
            ->where('user_id', $user->id)
            ->whereBetween('unlocked_at', [$startUtc, $endUtc])
            ->get()
            ->map(fn($ua) => $ua->title_snapshot ?: $ua->achievement?->title)
            ->filter()
            ->values()
            ->all();

        $latestLevel = UserLevelUnlock::where('user_id', $user->id)
            ->where('is_currently_active', true)
            ->orderByDesc('threshold_snapshot')
            ->orderByDesc('unlocked_at')
            ->value('level_name_snapshot');

        $streak = $this->computeWorkStreak($user);

        return [
            'points_earned' => $pointsEarned,
            'total_score' => $this->computeTotalScore($user),
            'current_level' => $latestLevel ?: 'Starter',
            'missions_completed' => $missionsCompleted,
            'levels_unlocked' => $levelsUnlocked,
            'achievements_unlocked' => $achievementsUnlocked,
            'streak_days' => (int) $streak['current_days'],
            'phone_copies' => $phoneCopies,
        ];
    }

    /**
     * Log an immutable revision record whenever Admin creates/updates/toggles/deletes a gamification rule.
     */
    public function logRuleRevision(
        string $ruleType,
        int $ruleId,
        string $action,
        User $admin,
        ?array $oldValues,
        ?array $newValues
    ): GamificationRuleRevision {
        return GamificationRuleRevision::create([
            'rule_type' => $ruleType,
            'rule_id' => $ruleId,
            'action' => $action,
            'changed_by' => $admin->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'effective_at' => now(),
        ]);
    }

    protected function formatRequirementText(float $current, float $threshold, string $unit, bool $unlocked): string
    {
        $fmtCur = fmod($current, 1.0) === 0.0 ? number_format($current, 0) : number_format($current, 1);
        $fmtThr = fmod($threshold, 1.0) === 0.0 ? number_format($threshold, 0) : number_format($threshold, 1);
        $rem = max(0.0, $threshold - $current);
        $fmtRem = fmod($rem, 1.0) === 0.0 ? number_format($rem, 0) : number_format($rem, 1);

        if ($unlocked || $rem <= 0) {
            return "{$fmtCur} of {$fmtThr} {$unit} · Unlocked";
        }

        return "{$fmtCur} of {$fmtThr} {$unit} · {$fmtRem} to unlock";
    }
}
