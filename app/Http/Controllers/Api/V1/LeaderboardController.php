<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\LeaderboardSnapshot;
use App\Services\AchievementService;
use App\Services\AuditService;
use App\Services\LeaderboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaderboardController extends ApiController
{
    public function __construct(
        protected LeaderboardService $leaderboardService,
        protected AchievementService $achievementService
    ) {}

    /**
     * Get Booker, Closer, or Normalized Overall team leaderboard with Top-3 podium & historical snapshots.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $board = $request->input('board', 'overall');
        if (!in_array($board, ['overall', 'booker', 'closer'], true)) {
            $board = 'overall';
        }

        $period = $request->input('period', 'monthly');
        $resolved = $this->leaderboardService->resolvePeriod(
            $period,
            $request->input('start_date'),
            $request->input('end_date')
        );

        $entries = match ($board) {
            'booker' => $this->leaderboardService->getBookerLeaderboard($resolved['start'], $resolved['end'], $resolved['period_type']),
            'closer' => $this->leaderboardService->getCloserLeaderboard($resolved['start'], $resolved['end'], $resolved['period_type']),
            default => $this->leaderboardService->getOverallLeaderboard($resolved['start'], $resolved['end'], $resolved['period_type']),
        };

        $cleanEntries = $entries->map(fn($row) => collect($row)->except(['user'])->all())->values();
        $myEntry = $cleanEntries->firstWhere('user_id', $user->id);

        $historicalSnapshots = LeaderboardSnapshot::with('user.role')
            ->where('board_type', $board)
            ->where('rank_position', '<=', 3)
            ->orderBy('period_start', 'desc')
            ->orderBy('rank_position', 'asc')
            ->limit(18)
            ->get()
            ->groupBy(fn($s) => $s->period_type . '|' . $s->period_start->format('Y-m-d'))
            ->map(fn($group, $key) => [
                'period_key' => $key,
                'rows' => $group->map(fn(LeaderboardSnapshot $s) => [
                    'rank_position' => $s->rank_position,
                    'previous_rank' => $s->previous_rank,
                    'rank_change' => $s->rank_change,
                    'performance_score' => (float) $s->performance_score,
                    'target_completion_pct' => (float) $s->target_completion_pct,
                    'user' => $s->user ? ['id' => $s->user->id, 'name' => $s->user->name, 'role' => $s->user->role?->name] : null,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        return $this->ok([
            'board' => $board,
            'period' => $period,
            'period_type' => $resolved['period_type'],
            'period_label' => $resolved['label'],
            'start' => $resolved['start']->toIso8601String(),
            'end' => $resolved['end']->toIso8601String(),
            'podium' => $cleanEntries->take(3)->values()->all(),
            'entries' => $cleanEntries->all(),
            'my_entry' => $myEntry,
            'historical_snapshots' => $historicalSnapshots,
        ]);
    }

    /**
     * Admin: Capture an official historical leaderboard snapshot and evaluate badges.
     */
    public function captureSnapshot(Request $request): JsonResponse
    {
        $admin = $this->currentUser();
        $periodType = $request->input('period_type', 'monthly');
        if (!in_array($periodType, ['weekly', 'monthly'], true)) {
            $periodType = 'monthly';
        }

        $saved = $this->leaderboardService->captureSnapshots($periodType);
        $unlocked = $this->achievementService->evaluateAllUsers();

        AuditService::log('leaderboard_snapshot_captured', null, null, [
            'period_type' => $periodType,
            'records_saved' => $saved,
            'achievements_unlocked' => $unlocked,
        ], $admin);

        return $this->ok([
            'period_type' => $periodType,
            'records_saved' => $saved,
            'achievements_unlocked' => $unlocked,
        ], "Captured {$periodType} leaderboard snapshot.");
    }
}
