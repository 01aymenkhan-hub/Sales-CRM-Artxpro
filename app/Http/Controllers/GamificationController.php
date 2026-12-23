<?php

namespace App\Http\Controllers;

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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

class GamificationController extends Controller
{
    public function __construct(
        protected GamificationService $gamificationService
    ) {}

    /**
     * Points & Achievements History, Activity Calendar, Missions & Level Progression Hub.
     * Staff see strictly their own history; Admin can inspect any Booker or Closer via ?user_id=.
     */
    public function history(Request $request): View
    {
        $authUser = Auth::user();
        $targetUser = $authUser;

        if ($authUser->isAdmin() && $request->filled('user_id')) {
            $candidate = User::with('role')->find($request->input('user_id'));
            if ($candidate) {
                $targetUser = $candidate;
            }
        } elseif ($authUser->isAdmin() && !$request->filled('user_id')) {
            // Default Admin drill-down to first active Booker/Closer if available, or self
            $firstStaff = User::with('role')
                ->where('status', 'active')
                ->whereHas('role', fn($q) => $q->whereIn('name', ['booker', 'closer']))
                ->orderBy('id')
                ->first();
            if ($firstStaff) {
                $targetUser = $firstStaff;
            }
        }

        if ($targetUser->isBooker() || $targetUser->isCloser()) {
            $this->gamificationService->evaluateUserProgress($targetUser);
        }

        $calendarMonth = $request->input('month');
        $summary = $this->gamificationService->getUserGamificationSummary($targetUser, $calendarMonth);

        $eventFilter = $request->input('event_key');
        $eventsQuery = GamificationEvent::where('user_id', $targetUser->id)->orderByDesc('occurred_at');
        if ($eventFilter && is_string($eventFilter)) {
            $eventsQuery->where('event_key', $eventFilter);
        }
        $events = $eventsQuery->paginate(20)->withQueryString();

        $levelUnlocks = UserLevelUnlock::where('user_id', $targetUser->id)->orderByDesc('unlocked_at')->get();
        $missionCompletions = UserMissionCompletion::where('user_id', $targetUser->id)->orderByDesc('completed_at')->get();
        $achievementUnlocks = UserAchievement::with('achievement')->where('user_id', $targetUser->id)->orderByDesc('unlocked_at')->get();

        $celebrations = (int) $targetUser->id === (int) $authUser->id
            ? $this->gamificationService->popAllUnseenCelebrations($authUser)
            : collect();

        $teamUsers = $authUser->isAdmin()
            ? User::with('role')->where('status', 'active')->whereHas('role', fn($q) => $q->whereIn('name', ['booker', 'closer']))->orderBy('name')->get()
            : collect();

        return view('gamification.history', compact(
            'targetUser',
            'summary',
            'events',
            'levelUnlocks',
            'missionCompletions',
            'achievementUnlocks',
            'celebrations',
            'teamUsers',
            'eventFilter'
        ));
    }

    /**
     * AJAX JSON: Mission Detail modal payload showing target, status & exact contributing CRM events.
     */
    public function missionDetail(Request $request, GamificationMission $mission): JsonResponse
    {
        $authUser = Auth::user();
        $targetUser = $authUser;
        if ($authUser->isAdmin() && $request->filled('user_id')) {
            $candidate = User::with('role')->find($request->input('user_id'));
            if ($candidate) {
                $targetUser = $candidate;
            }
        }

        if (!$authUser->isAdmin() && $mission->role_name !== $authUser->role?->name) {
            abort(403, 'This mission belongs to another role.');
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

        return response()->json([
            'success' => true,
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
                'completed_at' => $completion?->completed_at?->copy()->setTimezone($authUser->timezone ?: 'UTC')->format('M d, Y g:i A T'),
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
     * AJAX JSON: Monthly Activity Calendar navigation (prev/next month without losing dashboard filter state).
     */
    public function calendarData(Request $request): JsonResponse
    {
        $authUser = Auth::user();
        $targetUser = $authUser;
        if ($authUser->isAdmin() && $request->filled('user_id')) {
            $candidate = User::with('role')->find($request->input('user_id'));
            if ($candidate) {
                $targetUser = $candidate;
            }
        }

        $month = $request->input('month');
        $calendar = $this->gamificationService->getActivityCalendar($targetUser, is_string($month) ? $month : null);

        return response()->json([
            'success' => true,
            'calendar' => $calendar,
        ]);
    }

    // ==================== ADMIN / SALES HEAD GAMIFICATION SETTINGS ====================

    public function settings(Request $request): View
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403, 'Only Admin / Sales Head can manage Gamification Settings.');
        }

        $roleTab = in_array($request->input('role'), ['booker', 'closer'], true)
            ? $request->input('role')
            : 'booker';

        $levels = GamificationLevel::where('role_name', $roleTab)
            ->orderBy('display_order')
            ->orderBy('threshold_value')
            ->get();

        $pointRules = GamificationPointRule::whereIn('role_name', [$roleTab, 'all'])
            ->orderBy('event_key')
            ->get();

        $missions = GamificationMission::where('role_name', $roleTab)
            ->orderByRaw("CASE WHEN period_type = 'daily' THEN 1 WHEN period_type = 'weekly' THEN 2 ELSE 3 END ASC")
            ->orderBy('target_value')
            ->get();

        $achievements = Achievement::whereIn('category', [$roleTab, 'all'])
            ->orderBy('display_order')
            ->orderBy('points')
            ->get();

        $revisions = GamificationRuleRevision::with('changedByUser')
            ->orderByDesc('effective_at')
            ->limit(25)
            ->get();

        $hasAnyRules = GamificationLevel::exists() || GamificationPointRule::exists() || GamificationMission::exists();

        $levelMetrics = collect(GamificationLevel::METRICS)
            ->filter(fn($meta) => in_array($roleTab, $meta['roles'], true))
            ->all();
        $pointEventCatalog = collect(GamificationPointRule::EVENT_CATALOG)
            ->filter(fn($meta) => in_array($roleTab, $meta['roles'], true))
            ->all();
        $missionEventCatalog = collect(GamificationMission::QUALIFYING_EVENTS)
            ->filter(fn($meta) => in_array($roleTab, $meta['roles'], true))
            ->all();

        $iconOptions = ['trophy', 'medal', 'award', 'crown', 'gem', 'shield', 'star', 'flame', 'zap', 'target', 'phone-call', 'calendar-check', 'video', 'check-circle-2', 'trending-up', 'sparkles'];
        $colorOptions = ['blue', 'purple', 'teal', 'emerald', 'amber', 'rose', 'slate', 'indigo'];

        return view('gamification.settings', compact(
            'roleTab',
            'levels',
            'pointRules',
            'missions',
            'achievements',
            'revisions',
            'hasAnyRules',
            'levelMetrics',
            'pointEventCatalog',
            'missionEventCatalog',
            'iconOptions',
            'colorOptions'
        ));
    }

    public function seedDefaults(): RedirectResponse
    {
        $admin = Auth::user();
        if (!$admin->isAdmin()) {
            abort(403);
        }

        (new GamificationSeeder())->run();

        AuditService::log('gamification_starter_rules_loaded', null, null, ['loaded_by' => $admin->name], $admin);

        return back()->with('success', 'Starter Gamification rules loaded for Bookers and Closers. You can customize every label, threshold, score, mission, and reward.');
    }

    // ---- Levels CRUD ----

    public function storeLevel(Request $request): RedirectResponse
    {
        $admin = Auth::user();
        if (!$admin->isAdmin()) {
            abort(403);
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

        return redirect()->route('gamification.settings', ['role' => $level->role_name])
            ->with('success', "Level '{$level->name}' created for " . ucfirst($level->role_name) . 's.');
    }

    public function updateLevel(Request $request, GamificationLevel $level): RedirectResponse
    {
        $admin = Auth::user();
        if (!$admin->isAdmin()) {
            abort(403);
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
            'is_active' => $request->boolean('is_active'),
            'rule_version' => ((int) $level->rule_version) + 1,
            'updated_by' => $admin->id,
        ]);

        $new = $level->only(array_keys($old));
        $this->gamificationService->logRuleRevision('level', $level->id, 'updated', $admin, $old, $new);
        AuditService::log('gamification_level_updated', $level, $old, $new, $admin);

        return redirect()->route('gamification.settings', ['role' => $level->role_name])
            ->with('success', "Level '{$level->name}' updated (previously earned staff badges & history preserved).");
    }

    public function destroyLevel(GamificationLevel $level): RedirectResponse
    {
        $admin = Auth::user();
        if (!$admin->isAdmin()) {
            abort(403);
        }

        $role = $level->role_name;
        $old = $level->toArray();
        $name = $level->name;
        $id = $level->id;
        $level->delete();

        $this->gamificationService->logRuleRevision('level', $id, 'deleted', $admin, $old, null);
        AuditService::log('gamification_level_deleted', null, $old, null, $admin);

        return redirect()->route('gamification.settings', ['role' => $role])
            ->with('success', "Level '{$name}' removed. Historical earned badges remain preserved on staff profiles.");
    }

    // ---- Point Rules CRUD ----

    public function storePointRule(Request $request): RedirectResponse
    {
        $admin = Auth::user();
        if (!$admin->isAdmin()) {
            abort(403);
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

        return redirect()->route('gamification.settings', ['role' => $validated['role_name'] === 'all' ? 'booker' : $validated['role_name']])
            ->with('success', "Point rule '{$rule->label}' saved ({$rule->points} pts).");
    }

    public function updatePointRule(Request $request, GamificationPointRule $rule): RedirectResponse
    {
        $admin = Auth::user();
        if (!$admin->isAdmin()) {
            abort(403);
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
            'is_active' => $request->boolean('is_active'),
            'rule_version' => ((int) $rule->rule_version) + 1,
            'updated_by' => $admin->id,
        ]);

        $new = $rule->only(array_keys($old));
        $this->gamificationService->logRuleRevision('point_rule', $rule->id, 'updated', $admin, $old, $new);
        AuditService::log('gamification_point_rule_updated', $rule, $old, $new, $admin);

        return redirect()->route('gamification.settings', ['role' => $rule->role_name === 'all' ? 'booker' : $rule->role_name])
            ->with('success', "Point rule '{$rule->label}' updated.");
    }

    // ---- Missions CRUD ----

    public function storeMission(Request $request): RedirectResponse
    {
        $admin = Auth::user();
        if (!$admin->isAdmin()) {
            abort(403);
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

        return redirect()->route('gamification.settings', ['role' => $mission->role_name])
            ->with('success', ucfirst($mission->period_type) . " mission '{$mission->title}' created.");
    }

    public function updateMission(Request $request, GamificationMission $mission): RedirectResponse
    {
        $admin = Auth::user();
        if (!$admin->isAdmin()) {
            abort(403);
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
            'is_active' => $request->boolean('is_active'),
            'rule_version' => ((int) $mission->rule_version) + 1,
            'updated_by' => $admin->id,
        ]);

        $new = $mission->only(array_keys($old));
        $this->gamificationService->logRuleRevision('mission', $mission->id, 'updated', $admin, $old, $new);
        AuditService::log('gamification_mission_updated', $mission, $old, $new, $admin);

        return redirect()->route('gamification.settings', ['role' => $mission->role_name])
            ->with('success', "Mission '{$mission->title}' updated.");
    }

    public function destroyMission(GamificationMission $mission): RedirectResponse
    {
        $admin = Auth::user();
        if (!$admin->isAdmin()) {
            abort(403);
        }

        $role = $mission->role_name;
        $title = $mission->title;
        $id = $mission->id;
        $old = $mission->toArray();
        $mission->delete();

        $this->gamificationService->logRuleRevision('mission', $id, 'deleted', $admin, $old, null);
        AuditService::log('gamification_mission_deleted', null, $old, null, $admin);

        return redirect()->route('gamification.settings', ['role' => $role])
            ->with('success', "Mission '{$title}' removed. Previously earned completions remain intact.");
    }

    // ---- Achievements Create/Update with Profile Title & Internal Reward ----

    public function storeAchievement(Request $request): RedirectResponse
    {
        $admin = Auth::user();
        if (!$admin->isAdmin()) {
            abort(403);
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

        return redirect()->route('gamification.settings', ['role' => $validated['category'] === 'closer' ? 'closer' : 'booker'])
            ->with('success', "Achievement '{$ach->title}' created.");
    }
}
