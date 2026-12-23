<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Achievement;
use App\Models\UserAchievement;
use App\Services\AchievementService;
use App\Services\AuditService;
use App\Services\GamificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AchievementController extends ApiController
{
    public function __construct(
        protected AchievementService $achievementService
    ) {}

    /**
     * Evaluate and return achievements showcase, unseen celebrations, and recent team unlocks.
     */
    public function index(): JsonResponse
    {
        $user = $this->currentUser();

        if (!$user->isAdmin()) {
            $this->achievementService->evaluateUser($user);
        }

        $showcase = $this->achievementService->getUserAchievementShowcase($user);
        $celebrations = $this->achievementService->popUnseenCelebrations($user);

        $recentTeamUnlocks = UserAchievement::with(['user.role', 'achievement'])
            ->orderBy('unlocked_at', 'desc')
            ->limit(12)
            ->get()
            ->map(fn(UserAchievement $ua) => [
                'id' => $ua->id,
                'user' => $ua->user ? ['id' => $ua->user->id, 'name' => $ua->user->name, 'role' => $ua->user->role?->name] : null,
                'achievement_title' => $ua->title_snapshot ?: $ua->achievement?->title,
                'points' => (int) ($ua->points_snapshot ?? $ua->achievement?->points ?? 0),
                'icon' => $ua->achievement?->icon ?? 'trophy',
                'color' => $ua->achievement?->color ?? 'amber',
                'unlocked_at' => $ua->unlocked_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $allRules = $user->isAdmin()
            ? Achievement::orderBy('category')->orderBy('points')->get()
            : [];

        return $this->ok([
            'showcase' => [
                'unlocked_count' => $showcase['unlocked_count'],
                'total_count' => $showcase['total_count'],
                'total_points' => $showcase['total_points'],
                'items' => $showcase['items']->values()->all(),
            ],
            'celebrations' => $celebrations->values()->all(),
            'recent_team_unlocks' => $recentTeamUnlocks,
            'all_rules' => $allRules,
        ]);
    }

    /**
     * Admin: Update an achievement rule threshold, points, rewards, or active state.
     */
    public function updateRule(Request $request, Achievement $achievement, GamificationService $gamificationService): JsonResponse
    {
        $user = $this->currentUser();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:500'],
            'threshold_value' => ['required', 'numeric', 'min:1'],
            'points' => ['required', 'integer', 'min:0', 'max:50000'],
            'icon' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:30'],
            'profile_title' => ['nullable', 'string', 'max:120'],
            'reward_label' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $old = $achievement->only(['title', 'threshold_value', 'points', 'icon', 'color', 'profile_title', 'reward_label', 'is_active']);

        $achievement->update([
            'title' => trim($validated['title']),
            'description' => trim($validated['description']),
            'threshold_value' => $validated['threshold_value'],
            'points' => (int) $validated['points'],
            'icon' => !empty($validated['icon']) ? $validated['icon'] : $achievement->icon,
            'color' => !empty($validated['color']) ? $validated['color'] : $achievement->color,
            'profile_title' => array_key_exists('profile_title', $validated) ? (trim((string) $validated['profile_title']) ?: null) : $achievement->profile_title,
            'reward_label' => array_key_exists('reward_label', $validated) ? (trim((string) $validated['reward_label']) ?: null) : $achievement->reward_label,
            'is_active' => $request->boolean('is_active'),
            'rule_version' => ((int) $achievement->rule_version) + 1,
            'updated_by' => $user->id,
        ]);

        $new = $achievement->only(array_keys($old));
        $gamificationService->logRuleRevision('achievement', $achievement->id, 'updated', $user, $old, $new);
        AuditService::log('achievement_rule_updated', $achievement, $old, $new, $user);

        return $this->ok($achievement->fresh(), "Achievement rule '{$achievement->title}' updated.");
    }
}
