<?php

namespace App\Http\Controllers;

use App\Models\Achievement;
use App\Models\UserAchievement;
use App\Services\AchievementService;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AchievementController extends Controller
{
    public function __construct(
        protected AchievementService $achievementService
    ) {}

    public function index(): View
    {
        $user = Auth::user();

        // Automatically evaluate verified activity on view (never self-awarded manually)
        if (!$user->isAdmin()) {
            $this->achievementService->evaluateUser($user);
        }

        $showcase = $this->achievementService->getUserAchievementShowcase($user);
        $celebrations = $this->achievementService->popUnseenCelebrations($user);

        // Recent team-wide verified achievements (non-confidential)
        $recentTeamUnlocks = UserAchievement::with(['user.role', 'achievement'])
            ->orderBy('unlocked_at', 'desc')
            ->limit(12)
            ->get();

        $allRules = $user->isAdmin() ? Achievement::orderBy('category')->orderBy('points')->get() : collect();

        return view('achievements.index', compact('showcase', 'celebrations', 'recentTeamUnlocks', 'allRules'));
    }

    /**
     * Admin can update achievement threshold or toggle active state
     */
    public function updateRule(Request $request, Achievement $achievement): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403, 'Only Admin / Sales Head can manage achievement rules.');
        }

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
        app(\App\Services\GamificationService::class)->logRuleRevision('achievement', $achievement->id, 'updated', $user, $old, $new);
        AuditService::log('achievement_rule_updated', $achievement, $old, $new, $user);

        return back()->with('success', "Achievement rule '{$achievement->title}' updated (historical unlocks preserved).");
    }
}
