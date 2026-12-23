<?php

namespace App\Services;

use App\Models\DealClosureRequest;
use App\Models\Lead;
use App\Models\LeaderboardSnapshot;
use App\Models\Meeting;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class LeaderboardService
{
    public function __construct(
        protected TargetService $targetService
    ) {}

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
     * Unified Day-Shift Sales Person Leaderboard (Zero gamification points; pure verified sales KPIs).
     */
    public function getSalesPersonLeaderboard(Carbon $start, Carbon $end, string $periodType = 'monthly'): Collection
    {
        $salesPersons = User::with('role')
            ->whereHas('role', fn($q) => $q->where('name', 'sales_person'))
            ->where('status', 'active')
            ->get();

        $currency = SystemSetting::get('default_currency', 'PKR');
        $prevRanks = $this->getPreviousRanks('sales_person', $periodType, $start);

        $rows = $salesPersons->map(function (User $person) use ($start, $end, $currency) {
            $qualifiedLeads = Lead::where(fn($q) => $q->where('assigned_sales_person_id', $person->id)->orWhere('assigned_booker_id', $person->id))
                ->whereNotIn('status', ['dnc', 'not_interested'])
                ->whereBetween('created_at', [$start, $end])
                ->count();

            $meetingsBooked = Meeting::where(fn($q) => $q->where('sales_person_id', $person->id)->orWhere('booked_by_id', $person->id))
                ->where('status', '!=', 'cancelled')
                ->whereBetween('created_at', [$start, $end])
                ->count();

            $meetingsHeld = Meeting::where(fn($q) => $q->where('sales_person_id', $person->id)->orWhere('closer_id', $person->id))
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_start_utc', [$start, $end])
                ->whereHas('attendance', fn($q) => $q->where('overall_status', 'meeting_held')->orWhere('closer_attended', true))
                ->count();

            $dealsWonQuery = DealClosureRequest::where(fn($q) => $q->where('sales_person_id', $person->id)->orWhere('closer_id', $person->id))
                ->won()
                ->whereBetween('won_at', [$start, $end]);

            $dealsWon = (clone $dealsWonQuery)->count();
            $totalRevenue = (float) (clone $dealsWonQuery)->sum('deal_amount');
            $newClientRevenue = (float) (clone $dealsWonQuery)->where('client_type', 'new_client')->sum('deal_amount');
            $existingClientRevenue = (float) (clone $dealsWonQuery)->where('client_type', 'existing_client')->sum('deal_amount');

            $conversionRate = $qualifiedLeads > 0 ? round(($meetingsBooked / $qualifiedLeads) * 100, 1) : 0.0;
            $winRate = $meetingsHeld > 0 ? round(($dealsWon / $meetingsHeld) * 100, 1) : 0.0;
            $targetPct = $this->targetService->getAverageTargetCompletionForUser($person, $start, $end);

            // Normalized business performance index (weighted toward closed deals, revenue, meetings held/booked)
            $rawActivity = ($dealsWon * 40) + (($totalRevenue / 50000) * 10) + ($meetingsHeld * 12) + ($meetingsBooked * 8) + ($qualifiedLeads * 1.5);

            return [
                'user' => $person,
                'user_id' => $person->id,
                'name' => $person->name,
                'role' => 'Sales Person',
                'role_key' => 'sales_person',
                'metrics' => [
                    'qualified_leads' => $qualifiedLeads,
                    'meetings_booked' => $meetingsBooked,
                    'meetings_held' => $meetingsHeld,
                    'meetings_attended' => $meetingsHeld,
                    'conversion_rate' => $conversionRate,
                    'deals_won' => $dealsWon,
                    'approved_deal_value' => round($totalRevenue, 2),
                    'new_client_revenue' => round($newClientRevenue, 2),
                    'existing_client_revenue' => round($existingClientRevenue, 2),
                    'win_rate' => $winRate,
                ],
                'primary_metric_label' => 'Revenue Won',
                'primary_metric_value' => $currency . ' ' . number_format($totalRevenue, 0),
                'secondary_metric_label' => 'Deals / Meetings',
                'secondary_metric_value' => "{$dealsWon} won · {$meetingsBooked} booked · {$meetingsHeld} held",
                'target_completion_pct' => $targetPct,
                'raw_activity' => round($rawActivity, 2),
            ];
        });

        return $this->normalizeAndRank($rows, $prevRanks);
    }

    public function getOverallLeaderboard(Carbon $start, Carbon $end, string $periodType = 'monthly'): Collection
    {
        return $this->getSalesPersonLeaderboard($start, $end, $periodType);
    }

    /**
     * Backward compatible aliases for any callers still calling old board methods.
     */
    public function getBookerLeaderboard(Carbon $start, Carbon $end, string $periodType = 'monthly'): Collection
    {
        return $this->getSalesPersonLeaderboard($start, $end, $periodType);
    }

    public function getCloserLeaderboard(Carbon $start, Carbon $end, string $periodType = 'monthly'): Collection
    {
        return $this->getSalesPersonLeaderboard($start, $end, $periodType);
    }

    protected function normalizeAndRank(Collection $rows, array $prevRanks): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $maxRaw = (float) $rows->max('raw_activity');

        $scored = $rows->map(function ($row) use ($maxRaw) {
            $activityIndex = $maxRaw > 0 ? (($row['raw_activity'] / $maxRaw) * 70) : 0.0;
            $targetIndex = min(45, ($row['target_completion_pct'] / 100) * 30);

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

    public function getUserStanding(User $user, Carbon $start, Carbon $end, string $periodType = 'monthly'): array
    {
        $board = $this->getSalesPersonLeaderboard($start, $end, $periodType);
        $entry = $board->firstWhere('user_id', $user->id);

        return [
            'role_board' => 'sales_person',
            'role_rank' => $entry['rank'] ?? null,
            'role_total' => $board->count(),
            'overall_rank' => $entry['rank'] ?? null,
            'overall_total' => $board->count(),
            'performance_score' => $entry['performance_score'] ?? 0,
            'rank_change' => $entry['rank_change'] ?? 0,
        ];
    }

    public function captureSnapshots(string $periodType = 'monthly', ?Carbon $referenceDate = null): int
    {
        $ref = $referenceDate ?? now();
        $start = $periodType === 'weekly' ? $ref->copy()->startOfWeek() : $ref->copy()->startOfMonth();
        $end = $periodType === 'weekly' ? $ref->copy()->endOfWeek() : $ref->copy()->endOfMonth();

        $entries = $this->getSalesPersonLeaderboard($start, $end, $periodType);
        $saved = 0;

        foreach (['sales_person', 'overall'] as $type) {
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
