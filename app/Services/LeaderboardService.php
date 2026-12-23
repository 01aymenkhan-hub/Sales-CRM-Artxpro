<?php

namespace App\Services;

use App\Models\DealClosureRequest;
use App\Models\Lead;
use App\Models\LeaderboardSnapshot;
use App\Models\Meeting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class LeaderboardService
{
    public function __construct(
        protected TargetService $targetService
    ) {}

    /**
     * Resolve start and end dates from period preset
     *
     * @return array{start: Carbon, end: Carbon, label: string, period_type: string}
     */
    public function resolvePeriod(string $period = 'monthly', ?string $startDate = null, ?string $endDate = null): array
    {
        return match ($period) {
            'weekly' => [
                'start' => now()->startOfWeek(),
                'end' => now()->endOfWeek(),
                'label' => 'This Week (' . now()->startOfWeek()->format('M d') . ' - ' . now()->endOfWeek()->format('M d') . ')',
                'period_type' => 'weekly',
            ],
            'previous_month' => [
                'start' => now()->subMonthNoOverflow()->startOfMonth(),
                'end' => now()->subMonthNoOverflow()->endOfMonth(),
                'label' => now()->subMonthNoOverflow()->format('F Y'),
                'period_type' => 'monthly',
            ],
            'custom' => [
                'start' => $startDate ? Carbon::parse($startDate)->startOfDay() : now()->startOfMonth(),
                'end' => $endDate ? Carbon::parse($endDate)->endOfDay() : now()->endOfDay(),
                'label' => ($startDate ? Carbon::parse($startDate)->format('M d, Y') : now()->startOfMonth()->format('M d, Y'))
                    . ' - ' . ($endDate ? Carbon::parse($endDate)->format('M d, Y') : now()->format('M d, Y')),
                'period_type' => 'monthly',
            ],
            default => [
                'start' => now()->startOfMonth(),
                'end' => now()->endOfMonth(),
                'label' => now()->format('F Y'),
                'period_type' => 'monthly',
            ],
        };
    }

    /**
     * Generate verified Booker Leaderboard (Strictly excludes cancelled meetings & never exposes private client details)
     */
    public function getBookerLeaderboard(Carbon $start, Carbon $end, string $periodType = 'monthly'): Collection
    {
        $bookers = User::with('role')
            ->whereHas('role', fn($q) => $q->where('name', 'booker'))
            ->where('status', 'active')
            ->get();

        $prevRanks = $this->getPreviousRanks('booker', $periodType, $start);

        $rows = $bookers->map(function (User $booker) use ($start, $end) {
            $qualifiedLeads = Lead::where('assigned_booker_id', $booker->id)
                ->whereNotIn('status', ['dnc', 'not_interested'])
                ->whereBetween('created_at', [$start, $end])
                ->count();

            $meetingsBooked = Meeting::where('booked_by_id', $booker->id)
                ->countsForBookerProgress()
                ->whereBetween('created_at', [$start, $end])
                ->count();

            $meetingsHeld = Meeting::where('booked_by_id', $booker->id)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_start_utc', [$start, $end])
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held'))
                ->count();

            $conversionRate = $qualifiedLeads > 0 ? round(($meetingsBooked / $qualifiedLeads) * 100, 1) : 0.0;
            $targetPct = $this->targetService->getAverageTargetCompletionForUser($booker, $start, $end);

            // Raw weighted Booker activity points
            $rawActivity = ($meetingsHeld * 15) + ($meetingsBooked * 10) + ($qualifiedLeads * 1.5) + ($conversionRate * 0.4);

            return [
                'user' => $booker,
                'user_id' => $booker->id,
                'name' => $booker->name,
                'role' => 'Meeting Booker',
                'role_key' => 'booker',
                'metrics' => [
                    'qualified_leads' => $qualifiedLeads,
                    'meetings_booked' => $meetingsBooked,
                    'meetings_held' => $meetingsHeld,
                    'conversion_rate' => $conversionRate,
                ],
                'primary_metric_label' => 'Meetings Booked',
                'primary_metric_value' => (string)$meetingsBooked,
                'secondary_metric_label' => 'Held / Conv',
                'secondary_metric_value' => "{$meetingsHeld} held · {$conversionRate}%",
                'target_completion_pct' => $targetPct,
                'raw_activity' => round($rawActivity, 2),
            ];
        });

        return $this->normalizeAndRank($rows, $prevRanks);
    }

    /**
     * Generate verified Closer Leaderboard (Deals ONLY count after Admin approval!)
     */
    public function getCloserLeaderboard(Carbon $start, Carbon $end, string $periodType = 'monthly'): Collection
    {
        $closers = User::with('role')
            ->whereHas('role', fn($q) => $q->where('name', 'closer'))
            ->where('status', 'active')
            ->get();

        $prevRanks = $this->getPreviousRanks('closer', $periodType, $start);

        $rows = $closers->map(function (User $closer) use ($start, $end) {
            $meetingsAttended = Meeting::where('closer_id', $closer->id)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_start_utc', [$start, $end])
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held')->orWhere('closer_attended', true))
                ->count();

            $followUpMeetings = Meeting::where('closer_id', $closer->id)
                ->where('is_first_meeting', false)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('created_at', [$start, $end])
                ->count();

            // STRICT RULE: Only Admin-approved deals count as won!
            $dealsWon = DealClosureRequest::where('closer_id', $closer->id)
                ->where('status', 'admin_approved')
                ->whereBetween('admin_reviewed_at', [$start, $end])
                ->count();

            $approvedValue = (float) DealClosureRequest::where('closer_id', $closer->id)
                ->where('status', 'admin_approved')
                ->whereBetween('admin_reviewed_at', [$start, $end])
                ->sum('deal_amount');

            $winRate = $meetingsAttended > 0 ? round(($dealsWon / $meetingsAttended) * 100, 1) : 0.0;
            $targetPct = $this->targetService->getAverageTargetCompletionForUser($closer, $start, $end);

            // Raw weighted Closer activity points (value scaled cleanly so revenue + deals + meetings balance well)
            $rawActivity = ($dealsWon * 35) + (($approvedValue / 1000) * 4) + ($meetingsAttended * 6) + ($followUpMeetings * 4);

            return [
                'user' => $closer,
                'user_id' => $closer->id,
                'name' => $closer->name,
                'role' => 'Closer',
                'role_key' => 'closer',
                'metrics' => [
                    'deals_won' => $dealsWon,
                    'approved_deal_value' => $approvedValue,
                    'meetings_attended' => $meetingsAttended,
                    'follow_up_meetings' => $followUpMeetings,
                    'win_rate' => $winRate,
                ],
                'primary_metric_label' => 'Approved Value',
                'primary_metric_value' => '$' . number_format($approvedValue, 0),
                'secondary_metric_label' => 'Deals / Attended',
                'secondary_metric_value' => "{$dealsWon} won · {$meetingsAttended} held",
                'target_completion_pct' => $targetPct,
                'raw_activity' => round($rawActivity, 2),
            ];
        });

        return $this->normalizeAndRank($rows, $prevRanks);
    }

    /**
     * Generate Overall Team Leaderboard using Normalized Role-Specific Performance Scores (Fair Booker vs Closer Comparison!)
     */
    public function getOverallLeaderboard(Carbon $start, Carbon $end, string $periodType = 'monthly'): Collection
    {
        $bookerBoard = $this->getBookerLeaderboard($start, $end, $periodType);
        $closerBoard = $this->getCloserLeaderboard($start, $end, $periodType);
        $prevRanks = $this->getPreviousRanks('overall', $periodType, $start);

        $combined = $bookerBoard->concat($closerBoard)
            ->sortByDesc(fn($row) => [$row['performance_score'], $row['target_completion_pct'], $row['raw_activity']])
            ->values();

        return $combined->map(function ($row, $idx) use ($prevRanks) {
            $rank = $idx + 1;
            $prev = $prevRanks[$row['user_id']] ?? null;
            $row['rank'] = $rank;
            $row['previous_rank'] = $prev;
            $row['rank_change'] = $prev !== null ? ($prev - $rank) : 0;
            return $row;
        });
    }

    /**
     * Normalize role scores onto a consistent 0–100+ performance index and assign ranks + movement deltas
     */
    protected function normalizeAndRank(Collection $rows, array $prevRanks): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $maxRaw = (float)$rows->max('raw_activity');

        $scored = $rows->map(function ($row) use ($maxRaw) {
            // 70% relative peer activity index (0..70) + 30% target completion index (0..30+)
            $activityIndex = $maxRaw > 0 ? (($row['raw_activity'] / $maxRaw) * 70) : 0.0;
            $targetIndex = min(45, ($row['target_completion_pct'] / 100) * 30);

            // If no targets are configured yet, normalize purely on peer activity (0..100) when activity > 0
            if ($row['target_completion_pct'] == 0 && $maxRaw > 0 && $row['raw_activity'] > 0) {
                $score = round(($row['raw_activity'] / $maxRaw) * 100, 1);
            } else {
                $score = round($activityIndex + $targetIndex, 1);
            }

            $row['performance_score'] = $score;
            return $row;
        })
        ->sortByDesc(fn($r) => [$r['performance_score'], $r['raw_activity'], $r['target_completion_pct']])
        ->values();

        return $scored->map(function ($row, $idx) use ($prevRanks) {
            $rank = $idx + 1;
            $prev = $prevRanks[$row['user_id']] ?? null;
            $row['rank'] = $rank;
            $row['previous_rank'] = $prev;
            $row['rank_change'] = $prev !== null ? ($prev - $rank) : 0;
            return $row;
        });
    }

    /**
     * Lookup previous period snapshot rankings to compute rank movement (+ / -)
     */
    protected function getPreviousRanks(string $boardType, string $periodType, Carbon $currentStart): array
    {
        $prevDate = $periodType === 'weekly'
            ? $currentStart->copy()->subWeek()->toDateString()
            : $currentStart->copy()->subMonthNoOverflow()->startOfMonth()->toDateString();

        return LeaderboardSnapshot::where('board_type', $boardType)
            ->where('period_type', $periodType)
            ->whereDate('period_start', '<=', $prevDate)
            ->orderBy('period_start', 'desc')
            ->get()
            ->unique('user_id')
            ->pluck('rank_position', 'user_id')
            ->toArray();
    }

    /**
     * Get a specific user's current rank on their role board and overall board
     */
    public function getUserStanding(User $user, Carbon $start, Carbon $end, string $periodType = 'monthly'): array
    {
        $roleBoardType = $user->isCloser() ? 'closer' : 'booker';
        $roleBoard = $user->isCloser()
            ? $this->getCloserLeaderboard($start, $end, $periodType)
            : $this->getBookerLeaderboard($start, $end, $periodType);

        $overallBoard = $this->getOverallLeaderboard($start, $end, $periodType);

        $roleEntry = $roleBoard->firstWhere('user_id', $user->id);
        $overallEntry = $overallBoard->firstWhere('user_id', $user->id);

        return [
            'role_board' => $roleBoardType,
            'role_rank' => $roleEntry['rank'] ?? null,
            'role_total' => $roleBoard->count(),
            'overall_rank' => $overallEntry['rank'] ?? null,
            'overall_total' => $overallBoard->count(),
            'performance_score' => $overallEntry['performance_score'] ?? 0,
            'rank_change' => $overallEntry['rank_change'] ?? 0,
        ];
    }

    /**
     * Persist historical snapshots for Weekly or Monthly leaderboards
     */
    public function captureSnapshots(string $periodType = 'monthly', ?Carbon $referenceDate = null): int
    {
        $ref = $referenceDate ?? now();
        $start = $periodType === 'weekly' ? $ref->copy()->startOfWeek() : $ref->copy()->startOfMonth();
        $end = $periodType === 'weekly' ? $ref->copy()->endOfWeek() : $ref->copy()->endOfMonth();

        $boards = [
            'booker' => $this->getBookerLeaderboard($start, $end, $periodType),
            'closer' => $this->getCloserLeaderboard($start, $end, $periodType),
            'overall' => $this->getOverallLeaderboard($start, $end, $periodType),
        ];

        $saved = 0;
        foreach ($boards as $type => $entries) {
            foreach ($entries as $entry) {
                LeaderboardSnapshot::updateOrCreate(
                    [
                        'board_type' => $type,
                        'period_type' => $periodType,
                        'period_start' => $start->toDateString(),
                        'user_id' => $entry['user_id'],
                    ],
                    [
                        'period_end' => $end->toDateString(),
                        'rank_position' => $entry['rank'],
                        'previous_rank' => $entry['previous_rank'],
                        'rank_change' => $entry['rank_change'],
                        'performance_score' => $entry['performance_score'],
                        'target_completion_pct' => $entry['target_completion_pct'],
                        'metrics_json' => $entry['metrics'],
                    ]
                );
                $saved++;
            }
        }

        return $saved;
    }
}
