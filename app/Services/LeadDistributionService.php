<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LeadDistributionService
{
    public function __construct(
        protected LeadOwnershipService $ownershipService,
        protected NotificationService $notificationService
    ) {}

    /**
     * Pool summary grouped by source_of_lead for Sales Head Lead Distribution dashboard.
     */
    public function getPoolSummaryBySource(): Collection
    {
        $unassigned = Lead::where('lead_pool_status', 'unassigned')
            ->whereNull('assigned_sales_person_id')
            ->whereNotIn('status', ['dnc', 'deal_won'])
            ->selectRaw("COALESCE(NULLIF(source_of_lead, ''), 'Manual / Other') as source, COUNT(*) as unassigned_count")
            ->groupBy('source')
            ->pluck('unassigned_count', 'source');

        $totalToday = Lead::whereDate('created_at', now('Asia/Karachi')->toDateString())
            ->selectRaw("COALESCE(NULLIF(source_of_lead, ''), 'Manual / Other') as source, COUNT(*) as today_count")
            ->groupBy('source')
            ->pluck('today_count', 'source');

        $totalAll = Lead::selectRaw("COALESCE(NULLIF(source_of_lead, ''), 'Manual / Other') as source, COUNT(*) as total_count")
            ->groupBy('source')
            ->pluck('total_count', 'source');

        $sources = collect(Lead::LEAD_SOURCES)
            ->merge($unassigned->keys())
            ->merge($totalAll->keys())
            ->unique()
            ->values();

        return $sources->map(function (string $source) use ($unassigned, $totalToday, $totalAll) {
            return [
                'source' => $source,
                'unassigned_count' => (int) ($unassigned[$source] ?? 0),
                'today_count' => (int) ($totalToday[$source] ?? 0),
                'total_count' => (int) ($totalAll[$source] ?? 0),
            ];
        })->sortByDesc('unassigned_count')->values();
    }

    /**
     * Equally divide a set of leads across selected active Sales Persons using load-balanced round-robin.
     *
     * @param  array<int>  $leadIds
     * @param  array<int>  $salesPersonIds
     * @return array<int, int> Map of sales_person_id => assigned count
     */
    public function distributeEqually(array $leadIds, array $salesPersonIds, User $actor): array
    {
        $salesPersons = User::whereIn('id', $salesPersonIds)
            ->whereHas('role', fn($q) => $q->where('name', 'sales_person'))
            ->where('status', 'active')
            ->get()
            ->keyBy('id');

        if ($salesPersons->isEmpty()) {
            throw new InvalidArgumentException('Select at least one active Sales Person for equal distribution.');
        }

        // Balance starting order by fewest currently active leads so distribution stays genuinely fair
        $activeCounts = Lead::whereIn('assigned_sales_person_id', $salesPersons->keys())
            ->whereNotIn('status', ['deal_won', 'dnc', 'deal_lost', 'not_interested'])
            ->selectRaw('assigned_sales_person_id, COUNT(*) as cnt')
            ->groupBy('assigned_sales_person_id')
            ->pluck('cnt', 'assigned_sales_person_id');

        $orderedReps = $salesPersons->values()
            ->sortBy(fn(User $u) => [(int) ($activeCounts[$u->id] ?? 0), $u->id])
            ->values();

        $leads = Lead::whereIn('id', $leadIds)
            ->whereNotIn('status', ['dnc', 'deal_won'])
            ->orderBy('id')
            ->get();

        $distributionMap = [];
        $repCount = $orderedReps->count();

        DB::transaction(function () use ($leads, $orderedReps, $repCount, $actor, &$distributionMap) {
            foreach ($leads as $index => $lead) {
                /** @var User $rep */
                $rep = $orderedReps[$index % $repCount];
                $this->ownershipService->assignOwnership($lead, $rep, 'sales_head_equal_distribution', $actor);
                $this->notificationService->notifyLeadAssigned($lead, $rep, $actor, 'Sales Person');
                $distributionMap[$rep->id] = ($distributionMap[$rep->id] ?? 0) + 1;
            }
        });

        return $distributionMap;
    }

    /**
     * Specifically assign one or more leads to a chosen Sales Person.
     *
     * @param  array<int>  $leadIds
     */
    public function assignSpecifically(array $leadIds, User $salesPerson, User $actor): int
    {
        if (!$salesPerson->isSalesPerson() && !$salesPerson->isAdmin()) {
            throw new InvalidArgumentException('Selected recipient must be an active Sales Person.');
        }

        $leads = Lead::whereIn('id', $leadIds)
            ->whereNotIn('status', ['dnc', 'deal_won'])
            ->orderBy('id')
            ->get();

        $assigned = 0;

        DB::transaction(function () use ($leads, $salesPerson, $actor, &$assigned) {
            foreach ($leads as $lead) {
                $this->ownershipService->assignOwnership($lead, $salesPerson, 'sales_head_specific_assignment', $actor);
                $this->notificationService->notifyLeadAssigned($lead, $salesPerson, $actor, 'Sales Person');
                $assigned++;
            }
        });

        return $assigned;
    }

    /**
     * Pick the single next Sales Person for automatic round-robin ad ingestion.
     */
    public function pickNextAutoRoundRobinRep(): ?User
    {
        $reps = User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))
            ->where('status', 'active')
            ->get();

        if ($reps->isEmpty()) {
            return null;
        }

        $activeCounts = Lead::whereIn('assigned_sales_person_id', $reps->pluck('id'))
            ->whereNotIn('status', ['deal_won', 'dnc', 'deal_lost', 'not_interested'])
            ->selectRaw('assigned_sales_person_id, COUNT(*) as cnt')
            ->groupBy('assigned_sales_person_id')
            ->pluck('cnt', 'assigned_sales_person_id');

        return $reps->sortBy(fn(User $u) => [(int) ($activeCounts[$u->id] ?? 0), $u->id])->first();
    }
}
