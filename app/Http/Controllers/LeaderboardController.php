<?php

namespace App\Http\Controllers;

use App\Models\LeaderboardSnapshot;
use App\Services\AchievementService;
use App\Services\AuditService;
use App\Services\LeaderboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LeaderboardController extends Controller
{
    public function __construct(
        protected LeaderboardService $leaderboardService,
        protected AchievementService $achievementService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();
        $board = $request->input('board', 'overall'); // overall, booker, closer
        if (!in_array($board, ['overall', 'booker', 'closer'], true)) {
            $board = 'overall';
        }

        $period = $request->input('period', 'monthly'); // weekly, monthly, previous_month, custom
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $resolved = $this->leaderboardService->resolvePeriod($period, $startDate, $endDate);
        $start = $resolved['start'];
        $end = $resolved['end'];
        $periodLabel = $resolved['label'];
        $periodType = $resolved['period_type'];

        $entries = match ($board) {
            'booker' => $this->leaderboardService->getBookerLeaderboard($start, $end, $periodType),
            'closer' => $this->leaderboardService->getCloserLeaderboard($start, $end, $periodType),
            default => $this->leaderboardService->getOverallLeaderboard($start, $end, $periodType),
        };

        $podium = $entries->take(3);
        $myEntry = $entries->firstWhere('user_id', $user->id);

        // Historical leaderboard snapshots (grouped by period)
        $historicalSnapshots = LeaderboardSnapshot::with('user.role')
            ->where('board_type', $board)
            ->where('rank_position', '<=', 3)
            ->orderBy('period_start', 'desc')
            ->orderBy('rank_position', 'asc')
            ->limit(18)
            ->get()
            ->groupBy(fn($s) => $s->period_type . '|' . $s->period_start->format('Y-m-d'));

        return view('leaderboard.index', compact(
            'board',
            'period',
            'periodLabel',
            'start',
            'end',
            'entries',
            'podium',
            'myEntry',
            'historicalSnapshots'
        ));
    }

    /**
     * Admin can capture an official historical snapshot and evaluate Top Booker / Top Closer badges
     */
    public function captureSnapshot(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403, 'Only Admin / Sales Head can record official leaderboard snapshots.');
        }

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
        ], $user);

        return back()->with('success', "Captured {$periodType} leaderboard snapshot ({$saved} rankings saved, {$unlocked} new achievements awarded).");
    }
}
