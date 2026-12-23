<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Achievement;
use App\Models\GamificationEvent;
use App\Models\GamificationLevel;
use App\Models\GamificationMission;
use App\Models\GamificationPointRule;
use App\Models\GamificationRuleRevision;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserLevelUnlock;
use App\Models\UserMissionCompletion;
use App\Services\AuditService;
use App\Services\GamificationService;
use Database\Seeders\GamificationSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class GamificationController extends ApiController
{
    public function __construct(
        protected GamificationService $gamificationService
    ) {}

    /**
     * Points, badges, missions, level progression, and activity calendar hub.
     */
    public function history(Request $request): JsonResponse
    {
        $authUser = $this->currentUser();
        $targetUser = $this->resolveTargetUser($authUser, $request->input('user_id'), true);

        if ($targetUser->isBooker() || $targetUser->isCloser()) {
            $this->gamificationService->evaluateUserProgress($targetUser);
        }

        $calendarMonth = is_string($request->input('month')) ? $request->input('month') : null;
        $summary = $this->gamificationService->getUserGamificationSummary($targetUser, $calendarMonth);

        $eventFilter = $request->input('event_key');
        $eventsQuery = GamificationEvent::where('user_id', $targetUser->id)->orderByDesc('occurred_at');
        if (is_string($eventFilter) && $eventFilter !== '') {
            $eventsQuery->where('event_key', $eventFilter);
        }
        $perPage = min(100, max(5, (int) $request->integer('per_page', 20)));
        $events = $eventsQuery->paginate($perPage);

        $levelUnlocks = UserLevelUnlock::where('user_id', $targetUser->id)->orderByDesc('unlocked_at')->get();
        $missionCompletions = UserMissionCompletion::where('user_id', $targetUser->id)->orderByDesc('completed_at')->get();
        $achievementUnlocks = UserAchievement::with('achievement')
            ->where('user_id', $targetUser->id)
            ->orderByDesc('unlocked_at')
            ->get();

        $celebrations = (int) $targetUser->id === (int) $authUser->id
            ? $this->gamificationService->popAllUnseenCelebrations($authUser)
            : collect();

        $teamUsers = $authUser->isAdmin()
            ? User::with('role')
                ->where('status', 'active')
                ->whereHas('role', fn($q) => $q->whereIn('name', ['booker', 'closer']))
                ->orderBy('name')
                ->get()
                ->map(fn(User $u) => $this->serializeUser($u))
                ->values()
            : [];

        return $this->ok([
            'target_user' => $this->serializeUser($targetUser),
            'summary' => $summary,
            'events' => [
                'items' => $events->items(),
                'pagination' => [
                    'current_page' => $events->currentPage(),
                    'per_page' => $events->perPage(),
                    'total' => $events->total(),
                    'last_page' => $events->lastPage(),
                ],
            ],
            'level_unlocks' => $levelUnlocks,
            'mission_completions' => $missionCompletions,
            'achievement_unlocks' => $achievementUnlocks,
            'celebrations' => $celebrations->values(),
            'team_users' => $teamUsers,
            'event_filter' => $eventFilter,
        ]);
    }

    /**
     * Mission detail payload including live progress and contributing events.
     */
    public function missionDetail(Request $request, GamificationMission $mission): JsonResponse
    {
        $authUser = $this->currentUser();
        $targetUser = $this->resolveTargetUser($authUser, $request->input('user_id'), false);

        if (!$authUser->isAdmin() && $mission->role_name !== $authUser->role?->name) {
            return $this->fail('This mission belongs to another role.', 403);
        }

        $window = $this->gamificationService->resolveCurrentPeriodWindow($mission->period_type);
        $completion = UserMissionCompletion::where('user_id', $targetUser->id)
            ->where('mission_id', $mission->id)
            ->where('period_key', $window['period_key'])
            ->first();

        $prog = $this->gamificationService->computeMissionProgress($targetUser, $mission, $window['start_utc'], $window['end_utc']);
        $target = max(1.0, (float) $mission->target_value);
        $current = $completion ? max($prog['current'], (float) $completion->achieved_value) : $prog['current'];
        $remaining = max(0.0, (float) $mission->target_value - $current);
        $pct = $completion ? 100.0 : min(100.0, round(($current / $target) * 100, 1));

        return $this->ok([
            'mission' => [
                'id' => $mission->id,
                'title' => $mission->title,
                'description' => $mission->description,
                'role_name' => $mission->role_name,
                'period_type' => $mission->period_type,
                'period_label' => ucfirst($mission->period_type),
                'period_key' => $window['period_key'],
                'event_label' => $mission->event_label,
                'event_unit' => $mission->event_unit,
                'target_value' => (float) $mission->target_value,
                'current_value' => $current,
                'remaining' => $remaining,
                'progress_pct' => $pct,
                'is_completed' => (bool) $completion,
                'completed_at' => $completion?->completed_at?->toIso8601String(),
                'completed_at_label' => $completion?->completed_at?->copy()->setTimezone($authUser->timezone ?: 'UTC')->format('M d, Y g:i A T'),
                'reward_points' => (int) $mission->reward_points,
                'badge_name' => $mission->badge_name,
                'profile_title' => $mission->profile_title,
                'reward_label' => $mission->reward_label,
                'icon' => $mission->icon ?: 'target',
                'color' => $mission->color ?: 'blue',
                'contributing_events' => $completion && !empty($completion->contributing_summary)
                    ? $completion->contributing_summary
                    : $prog['contributing_events'],
            ],
        ]);
    }

    /**
     * Monthly activity calendar data for a user.
     */
    public function calendarData(Request $request): JsonResponse
    {
        $authUser = $this->currentUser();
        $targetUser = $this->resolveTargetUser($authUser, $request->input('user_id'), false);

        $month = $request->input('month');
        $calendar = $this->gamificationService->getActivityCalendar($targetUser, is_string($month) ? $month : null);

        return $this->ok([
            'calendar' => $calendar,
        ]);
    }

    /**
     * Admin: Fetch configurable gamification rules, catalogs, and recent revisions.
     */
    public function settings(Request $request): JsonResponse
    {
        $admin = $this->currentUser();
        if (!$admin->isAdmin()) {
            return $this->fail('Only Admin / Sales Head can manage Gamification Settings.', 403);
        }

        $roleTab = in_array($request->input('role'), ['booker', 'closer'], true)
            ? $request->input('role')
            : 'booker';

        return $this->ok([
            'role' => $roleTab,
            'levels' => GamificationLevel::where('role_name', $roleTab)
                ->orderBy('display_order')
                ->orderBy('threshold_value')
                ->get(),
            'point_rules' => GamificationPointRule::whereIn('role_name', [$roleTab, 'all'])
                ->orderBy('event_key')
                ->get(),
            'missions' => GamificationMission::where('role_name', $roleTab)
                ->orderByRaw("CASE WHEN period_type = 'daily' THEN 1 WHEN period_type = 'weekly' THEN 2 ELSE 3 END ASC")
                ->orderBy('target_value')
                ->get(),
            'achievements' => Achievement::whereIn('category', [$roleTab, 'all'])
                ->orderBy('display_order')
                ->orderBy('points')
                ->get(),
            'revisions' => GamificationRuleRevision::with('changedByUser:id,name,email')
                ->orderByDesc('effective_at')
                ->limit(25)
                ->get(),
            'has_any_rules' => GamificationLevel::exists() || GamificationPointRule::exists() || GamificationMission::exists(),
            'catalogs' => [
                'level_metrics' => collect(GamificationLevel::METRICS)->filter(fn($m) => in_array($roleTab, $m['roles'], true))->all(),
                'point_events' => collect(GamificationPointRule::EVENT_CATALOG)->filter(fn($m) => in_array($roleTab, $m['roles'], true))->all(),
                'mission_events' => collect(GamificationMission::QUALIFYING_EVENTS)->filter(fn($m) => in_array($roleTab, $m['roles'], true))->all(),
                'icon_options' => ['trophy', 'medal', 'award', 'crown', 'gem', 'shield', 'star', 'flame', 'zap', 'target', 'phone-call', 'calendar-check', 'video', 'check-circle-2', 'trending-up', 'sparkles'],
                'color_options' => ['blue', 'purple', 'teal', 'emerald', 'amber', 'rose', 'slate', 'indigo'],
            ],
        ]);
    }

    /**
     * Admin: Load starter gamification rules for Bookers and Closers.
     */
    public function seedDefaults(): JsonResponse
    {
        $admin = $this->currentUser();
        if (!$admin->isAdmin()) {
            return $this->fail('Only Admin / Sales Head can seed Gamification defaults.', 403);
        }

        (new GamificationSeeder())->run();

        AuditService::log('gamification_starter_rules_loaded', null, null, ['loaded_by' => $admin->name], $admin);

        return $this->ok(null, 'Starter Gamification rules loaded for Bookers and Closers.');
    }

    public function storeLevel(Request $request): JsonResponse
    {
        $admin = $this->currentUser();
        if (!$admin->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $validated = $request->validate([
            'role_name' => ['required', 'in:booker,closer'],
            'name' => ['required', 'string', 'max:100'],
            'display_order' => ['required', 'integer', 'min:1', 'max:999'],
            'metric_key' => ['required', 'in:' . implode(',', array_keys(GamificationLevel::METRICS))],
            'threshold_value' => ['required', 'numeric', 'min:1'],
            'retention_metric_key' => ['nullable', 'in:' . implode(',', array_keys(GamificationLevel::METRICS))],
            'retention_threshold' => ['nullable', 'numeric', 'min:0'],
            'badge_name' => ['nullable', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:30'],
            'profile_title' => ['nullable', 'string', 'max:120'],
            'reward_label' => ['nullable', 'string', 'max:255'],
            'bonus_points' => ['nullable', 'integer', 'min:0', 'max:50000'],
        ]);

        $slug = Str::slug($validated['role_name'] . '-' . $validated['name']) . '-' . substr(uniqid(), -4);
        $retThreshold = ($validated['retention_threshold'] ?? null) !== null && (float) $validated['retention_threshold'] > 0
            ? $validated['retention_threshold']
            : null;
        $retMetric = $retThreshold !== null
            ? (($validated['retention_metric_key'] ?? null) ?: $validated['metric_key'])
            : ($validated['retention_metric_key'] ?? null);

        $level = GamificationLevel::create([
            'role_name' => $validated['role_name'],
            'name' => trim($validated['name']),
            'slug' => $slug,
            'display_order' => (int) $validated['display_order'],
            'metric_key' => $validated['metric_key'],
            'threshold_value' => $validated['threshold_value'],
            'retention_metric_key' => $retMetric,
            'retention_threshold' => $retThreshold,
            'badge_name' => trim((string) ($validated['badge_name'] ?? '')) ?: null,
            'icon' => ($validated['icon'] ?? null) ?: 'award',
            'color' => ($validated['color'] ?? null) ?: 'amber',
            'profile_title' => trim((string) ($validated['profile_title'] ?? '')) ?: null,
            'reward_label' => trim((string) ($validated['reward_label'] ?? '')) ?: null,
            'bonus_points' => (int) ($validated['bonus_points'] ?? 0),
            'is_active' => true,
            'rule_version' => 1,
            'updated_by' => $admin->id,
        ]);

        $this->gamificationService->logRuleRevision('level', $level->id, 'created', $admin, null, $level->toArray());
        AuditService::log('gamification_level_created', $level, null, $level->only(['role_name', 'name', 'metric_key', 'threshold_value']), $admin);

        return $this->created($level, "Level '{$level->name}' created for " . ucfirst($level->role_name) . 's.');
    }

    public function updateLevel(Request $request, GamificationLevel $level): JsonResponse
    {
        $admin = $this->currentUser();
        if (!$admin->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'display_order' => ['required', 'integer', 'min:1', 'max:999'],
            'metric_key' => ['required', 'in:' . implode(',', array_keys(GamificationLevel::METRICS))],
            'threshold_value' => ['required', 'numeric', 'min:1'],
            'retention_metric_key' => ['nullable', 'in:' . implode(',', array_keys(GamificationLevel::METRICS))],
            'retention_threshold' => ['nullable', 'numeric', 'min:0'],
            'badge_name' => ['nullable', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:30'],
            'profile_title' => ['nullable', 'string', 'max:120'],
            'reward_label' => ['nullable', 'string', 'max:255'],
            'bonus_points' => ['nullable', 'integer', 'min:0', 'max:50000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $old = $level->only(['name', 'display_order', 'metric_key', 'threshold_value', 'retention_metric_key', 'retention_threshold', 'badge_name', 'icon', 'color', 'profile_title', 'reward_label', 'bonus_points', 'is_active']);

        $retThreshold = ($validated['retention_threshold'] ?? null) !== null && (float) $validated['retention_threshold'] > 0
            ? $validated['retention_threshold']
            : null;
        $retMetric = $retThreshold !== null
            ? (($validated['retention_metric_key'] ?? null) ?: $validated['metric_key'])
            : ($validated['retention_metric_key'] ?? null);

        $level->update([
            'name' => trim($validated['name']),
            'display_order' => (int) $validated['display_order'],
            'metric_key' => $validated['metric_key'],
            'threshold_value' => $validated['threshold_value'],
            'retention_metric_key' => $retMetric,
            'retention_threshold' => $retThreshold,
            'badge_name' => trim((string) ($validated['badge_name'] ?? '')) ?: null,
            'icon' => ($validated['icon'] ?? null) ?: $level->icon,
            'color' => ($validated['color'] ?? null) ?: $level->color,
            'profile_title' => trim((string) ($validated['profile_title'] ?? '')) ?: null,
            'reward_label' => trim((string) ($validated['reward_label'] ?? '')) ?: null,
            'bonus_points' => (int) ($validated['bonus_points'] ?? 0),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $level->is_active,
            'rule_version' => ((int) $level->rule_version) + 1,
            'updated_by' => $admin->id,
        ]);

        $new = $level->only(array_keys($old));
        $this->gamificationService->logRuleRevision('level', $level->id, 'updated', $admin, $old, $new);
        AuditService::log('gamification_level_updated', $level, $old, $new, $admin);

        return $this->ok($level->fresh(), "Level '{$level->name}' updated.");
    }

    public function destroyLevel(GamificationLevel $level): JsonResponse
    {
        $admin = $this->currentUser();
        if (!$admin->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $old = $level->toArray();
        $name = $level->name;
        $id = $level->id;
        $level->delete();

        $this->gamificationService->logRuleRevision('level', $id, 'deleted', $admin, $old, null);
        AuditService::log('gamification_level_deleted', null, $old, null, $admin);

        return $this->ok(null, "Level '{$name}' removed. Historical earned badges remain preserved on staff profiles.");
    }

    public function storePointRule(Request $request): JsonResponse
    {
        $admin = $this->currentUser();
        if (!$admin->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $validated = $request->validate([
            'role_name' => ['required', 'in:booker,closer,all'],
            'event_key' => ['required', 'in:' . implode(',', array_keys(GamificationPointRule::EVENT_CATALOG))],
            'label' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'points' => ['required', 'integer', 'min:0', 'max:10000'],
            'counts_for_streak' => ['nullable', 'boolean'],
        ]);

        $existing = GamificationPointRule::where('role_name', $validated['role_name'])
            ->where('event_key', $validated['event_key'])
            ->first();

        $old = $existing ? $existing->only(['label', 'points', 'counts_for_streak', 'is_active']) : null;

        $rule = GamificationPointRule::updateOrCreate(
            ['role_name' => $validated['role_name'], 'event_key' => $validated['event_key']],
            [
                'label' => trim($validated['label']),
                'description' => trim((string) ($validated['description'] ?? '')) ?: null,
                'points' => (int) $validated['points'],
                'counts_for_streak' => $request->boolean('counts_for_streak'),
                'is_active' => true,
                'rule_version' => $existing ? ((int) $existing->rule_version) + 1 : 1,
                'updated_by' => $admin->id,
            ]
        );

        $this->gamificationService->logRuleRevision('point_rule', $rule->id, $existing ? 'updated' : 'created', $admin, $old, $rule->only(['label', 'points', 'counts_for_streak', 'is_active']));
        AuditService::log('gamification_point_rule_saved', $rule, $old, $rule->only(['role_name', 'event_key', 'points']), $admin);

        return $this->ok($rule, "Point rule '{$rule->label}' saved ({$rule->points} pts).", $existing ? 200 : 201);
    }

    public function updatePointRule(Request $request, GamificationPointRule $rule): JsonResponse
    {
        $admin = $this->currentUser();
        if (!$admin->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'points' => ['required', 'integer', 'min:0', 'max:10000'],
            'counts_for_streak' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $old = $rule->only(['label', 'points', 'counts_for_streak', 'is_active']);

        $rule->update([
            'label' => trim($validated['label']),
            'points' => (int) $validated['points'],
            'counts_for_streak' => $request->boolean('counts_for_streak'),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $rule->is_active,
            'rule_version' => ((int) $rule->rule_version) + 1,
            'updated_by' => $admin->id,
        ]);

        $new = $rule->only(array_keys($old));
        $this->gamificationService->logRuleRevision('point_rule', $rule->id, 'updated', $admin, $old, $new);
        AuditService::log('gamification_point_rule_updated', $rule, $old, $new, $admin);

        return $this->ok($rule->fresh(), "Point rule '{$rule->label}' updated.");
    }

    public function storeMission(Request $request): JsonResponse
    {
        $admin = $this->currentUser();
        if (!$admin->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $validated = $request->validate([
            'role_name' => ['required', 'in:booker,closer'],
            'period_type' => ['required', 'in:daily,weekly,monthly'],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'event_key' => ['required', 'in:' . implode(',', array_keys(GamificationMission::QUALIFYING_EVENTS))],
            'target_value' => ['required', 'numeric', 'min:1'],
            'reward_points' => ['required', 'integer', 'min:0', 'max:50000'],
            'badge_name' => ['nullable', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:30'],
            'profile_title' => ['nullable', 'string', 'max:120'],
            'reward_label' => ['nullable', 'string', 'max:255'],
        ]);

        $mission = GamificationMission::create([
            'role_name' => $validated['role_name'],
            'period_type' => $validated['period_type'],
            'title' => trim($validated['title']),
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'event_key' => $validated['event_key'],
            'target_value' => $validated['target_value'],
            'reward_points' => (int) $validated['reward_points'],
            'badge_name' => trim((string) ($validated['badge_name'] ?? '')) ?: null,
            'icon' => ($validated['icon'] ?? null) ?: 'target',
            'color' => ($validated['color'] ?? null) ?: 'blue',
            'profile_title' => trim((string) ($validated['profile_title'] ?? '')) ?: null,
            'reward_label' => trim((string) ($validated['reward_label'] ?? '')) ?: null,
            'is_active' => true,
            'rule_version' => 1,
            'updated_by' => $admin->id,
        ]);

        $this->gamificationService->logRuleRevision('mission', $mission->id, 'created', $admin, null, $mission->toArray());
        AuditService::log('gamification_mission_created', $mission, null, $mission->only(['role_name', 'period_type', 'title', 'event_key', 'target_value']), $admin);

        return $this->created($mission, ucfirst($mission->period_type) . " mission '{$mission->title}' created.");
    }

    public function updateMission(Request $request, GamificationMission $mission): JsonResponse
    {
        $admin = $this->currentUser();
        if (!$admin->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $validated = $request->validate([
            'period_type' => ['required', 'in:daily,weekly,monthly'],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'event_key' => ['required', 'in:' . implode(',', array_keys(GamificationMission::QUALIFYING_EVENTS))],
            'target_value' => ['required', 'numeric', 'min:1'],
            'reward_points' => ['required', 'integer', 'min:0', 'max:50000'],
            'badge_name' => ['nullable', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:30'],
            'profile_title' => ['nullable', 'string', 'max:120'],
            'reward_label' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $old = $mission->only(['period_type', 'title', 'event_key', 'target_value', 'reward_points', 'badge_name', 'profile_title', 'reward_label', 'is_active']);

        $mission->update([
            'period_type' => $validated['period_type'],
            'title' => trim($validated['title']),
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'event_key' => $validated['event_key'],
            'target_value' => $validated['target_value'],
            'reward_points' => (int) $validated['reward_points'],
            'badge_name' => trim((string) ($validated['badge_name'] ?? '')) ?: null,
            'icon' => ($validated['icon'] ?? null) ?: $mission->icon,
            'color' => ($validated['color'] ?? null) ?: $mission->color,
            'profile_title' => trim((string) ($validated['profile_title'] ?? '')) ?: null,
            'reward_label' => trim((string) ($validated['reward_label'] ?? '')) ?: null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $mission->is_active,
            'rule_version' => ((int) $mission->rule_version) + 1,
            'updated_by' => $admin->id,
        ]);

        $new = $mission->only(array_keys($old));
        $this->gamificationService->logRuleRevision('mission', $mission->id, 'updated', $admin, $old, $new);
        AuditService::log('gamification_mission_updated', $mission, $old, $new, $admin);

        return $this->ok($mission->fresh(), "Mission '{$mission->title}' updated.");
    }

    public function destroyMission(GamificationMission $mission): JsonResponse
    {
        $admin = $this->currentUser();
        if (!$admin->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $title = $mission->title;
        $id = $mission->id;
        $old = $mission->toArray();
        $mission->delete();

        $this->gamificationService->logRuleRevision('mission', $id, 'deleted', $admin, $old, null);
        AuditService::log('gamification_mission_deleted', null, $old, null, $admin);

        return $this->ok(null, "Mission '{$title}' removed. Previously earned completions remain intact.");
    }

    public function storeAchievement(Request $request): JsonResponse
    {
        $admin = $this->currentUser();
        if (!$admin->isAdmin()) {
            return $this->fail('Forbidden.', 403);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:500'],
            'category' => ['required', 'in:booker,closer,all'],
            'metric_key' => ['required', 'in:total_meetings_booked,booker_conversion_master,total_deals_won,total_approved_revenue,followups_completed,targets_completed,leaderboard_top_booker,leaderboard_top_closer'],
            'threshold_value' => ['required', 'numeric', 'min:1'],
            'points' => ['required', 'integer', 'min:0', 'max:50000'],
            'icon' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:30'],
            'profile_title' => ['nullable', 'string', 'max:120'],
            'reward_label' => ['nullable', 'string', 'max:255'],
        ]);

        $slug = Str::slug($validated['title']) . '-' . substr(uniqid(), -4);

        $ach = Achievement::create([
            'slug' => $slug,
            'title' => trim($validated['title']),
            'description' => trim($validated['description']),
            'category' => $validated['category'],
            'metric_key' => $validated['metric_key'],
            'threshold_value' => $validated['threshold_value'],
            'points' => (int) $validated['points'],
            'icon' => ($validated['icon'] ?? null) ?: 'trophy',
            'color' => ($validated['color'] ?? null) ?: 'amber',
            'profile_title' => trim((string) ($validated['profile_title'] ?? '')) ?: null,
            'reward_label' => trim((string) ($validated['reward_label'] ?? '')) ?: null,
            'is_active' => true,
            'rule_version' => 1,
            'updated_by' => $admin->id,
        ]);

        $this->gamificationService->logRuleRevision('achievement', $ach->id, 'created', $admin, null, $ach->toArray());
        AuditService::log('achievement_rule_created', $ach, null, $ach->only(['title', 'category', 'metric_key', 'threshold_value', 'points']), $admin);

        return $this->created($ach, "Achievement '{$ach->title}' created.");
    }

    private function resolveTargetUser(User $authUser, mixed $requestedUserId, bool $defaultFirstStaffForAdmin): User
    {
        if ($authUser->isAdmin() && !empty($requestedUserId)) {
            $candidate = User::with('role')->find($requestedUserId);
            if ($candidate) {
                return $candidate;
            }
        } elseif ($authUser->isAdmin() && $defaultFirstStaffForAdmin) {
            $firstStaff = User::with('role')
                ->where('status', 'active')
                ->whereHas('role', fn($q) => $q->whereIn('name', ['booker', 'closer']))
                ->orderBy('id')
                ->first();
            if ($firstStaff) {
                return $firstStaff;
            }
        }

        return $authUser;
    }
}
