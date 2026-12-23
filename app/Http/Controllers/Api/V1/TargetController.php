<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Target;
use App\Models\User;
use App\Services\AuditService;
use App\Services\TargetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TargetController extends ApiController
{
    public function __construct(
        protected TargetService $targetService
    ) {}

    /**
     * List targets with live calculated progress (Admin sees all + archived; staff see applicable targets).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();

        if ($user->isAdmin()) {
            $query = Target::with(['user', 'creator', 'histories']);

            if ($request->filled('scope')) {
                $query->where('scope_type', $request->input('scope'));
            }
            if ($request->filled('period')) {
                $query->where('period_type', $request->input('period'));
            }
            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            } else {
                $query->where('status', 'active');
            }

            $targets = $query->orderBy('period_end', 'asc')->get()->map(function (Target $target) {
                return $this->formatTarget($target, $this->targetService->evaluateTarget($target));
            })->values()->all();

            $archivedTargets = Target::with(['user', 'histories'])
                ->whereIn('status', ['completed', 'archived'])
                ->orderBy('period_end', 'desc')
                ->limit(15)
                ->get()
                ->map(fn(Target $t) => $this->formatTarget($t, $this->targetService->evaluateTarget($t)))
                ->values()
                ->all();
        } else {
            $all = $this->targetService->getTargetsForUser($user, false);
            $targets = $all->filter(fn($t) => $t->status === 'active')
                ->map(fn(Target $t) => $this->formatTarget($t, $t->progress))
                ->values()
                ->all();
            $archivedTargets = $all->filter(fn($t) => $t->status !== 'active')
                ->map(fn(Target $t) => $this->formatTarget($t, $t->progress))
                ->values()
                ->all();
        }

        $users = $user->isAdmin()
            ? User::with('role')->whereHas('role', fn($q) => $q->whereIn('name', ['booker', 'closer']))->where('status', 'active')->orderBy('name')->get()
                ->map(fn(User $u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role?->name])
                ->values()
                ->all()
            : [];

        return $this->ok([
            'targets' => $targets,
            'archived_targets' => $archivedTargets,
            'metrics' => Target::METRICS,
            'eligible_users' => $users,
        ]);
    }

    /**
     * Admin: Create a new sales target.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $this->currentUser();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'scope_type' => ['required', 'in:individual,role,team'],
            'user_id' => ['required_if:scope_type,individual', 'nullable', 'exists:users,id'],
            'role_name' => ['required_if:scope_type,role', 'nullable', 'in:booker,closer'],
            'metric' => ['required', 'in:' . implode(',', array_keys(Target::METRICS))],
            'period_type' => ['required', 'in:daily,weekly,monthly,custom'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'target_value' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $unit = Target::METRICS[$validated['metric']]['unit'] ?? 'count';

        $target = Target::create([
            'title' => $validated['title'],
            'scope_type' => $validated['scope_type'],
            'user_id' => $validated['scope_type'] === 'individual' ? $validated['user_id'] : null,
            'role_name' => $validated['scope_type'] === 'role' ? $validated['role_name'] : null,
            'metric' => $validated['metric'],
            'period_type' => $validated['period_type'],
            'period_start' => $validated['period_start'],
            'period_end' => $validated['period_end'],
            'target_value' => $validated['target_value'],
            'unit' => $unit,
            'status' => 'active',
            'created_by' => $user->id,
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditService::log('target_created', $target, null, [
            'title' => $target->title,
            'metric' => $target->metric,
            'target_value' => $target->target_value,
            'scope' => $target->scope_type,
        ], $user);

        return $this->created(
            $this->formatTarget($target->load(['user', 'creator', 'histories']), $this->targetService->evaluateTarget($target)),
            'Sales target created successfully.'
        );
    }

    /**
     * Admin: Update a target while preserving an immutable snapshot in target_histories.
     */
    public function update(Request $request, Target $target): JsonResponse
    {
        $user = $this->currentUser();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'target_value' => ['required', 'numeric', 'min:0.01'],
            'period_end' => ['required', 'date', 'after_or_equal:' . $target->period_start->toDateString()],
            'status' => ['required', 'in:active,completed,archived'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($target, $validated, $user) {
            $this->targetService->recordHistorySnapshot($target, 'target_modified', $user, [
                'previous_target_value' => (float) $target->target_value,
                'new_target_value' => (float) $validated['target_value'],
                'previous_status' => $target->status,
            ]);

            $old = $target->only(['title', 'target_value', 'period_end', 'status']);

            $target->update([
                'title' => $validated['title'],
                'target_value' => $validated['target_value'],
                'period_end' => $validated['period_end'],
                'status' => $validated['status'],
                'notes' => $validated['notes'] ?? $target->notes,
            ]);

            AuditService::log('target_updated', $target, $old, $target->only(['title', 'target_value', 'period_end', 'status']), $user);
        });

        $target->refresh()->load(['user', 'creator', 'histories']);

        return $this->ok(
            $this->formatTarget($target, $this->targetService->evaluateTarget($target)),
            'Target updated and snapshot preserved in history.'
        );
    }

    /**
     * Admin: Archive/close a target period and store final historical achievement snapshot.
     */
    public function archive(Target $target): JsonResponse
    {
        $user = $this->currentUser();

        DB::transaction(function () use ($target, $user) {
            $eval = $this->targetService->evaluateTarget($target);
            $finalStatus = $eval['is_achieved'] ? 'completed' : 'archived';

            $this->targetService->recordHistorySnapshot($target, 'period_closed', $user, [
                'final_status' => $finalStatus,
            ]);

            $target->update(['status' => $finalStatus]);

            AuditService::log('target_closed', $target, null, [
                'status' => $finalStatus,
                'achieved' => $eval['current'],
                'percentage' => $eval['percentage'],
            ], $user);
        });

        $target->refresh()->load(['user', 'creator', 'histories']);

        return $this->ok(
            $this->formatTarget($target, $this->targetService->evaluateTarget($target)),
            'Target closed and historical snapshot recorded.'
        );
    }

    protected function formatTarget(Target $target, array $progress): array
    {
        return [
            'id' => $target->id,
            'title' => $target->title,
            'scope_type' => $target->scope_type,
            'user_id' => $target->user_id,
            'user' => $target->user ? ['id' => $target->user->id, 'name' => $target->user->name] : null,
            'role_name' => $target->role_name,
            'metric' => $target->metric,
            'metric_label' => $target->metricLabel(),
            'period_type' => $target->period_type,
            'period_start' => $target->period_start?->toDateString(),
            'period_end' => $target->period_end?->toDateString(),
            'target_value' => (float) $target->target_value,
            'unit' => $target->unit,
            'status' => $target->status,
            'notes' => $target->notes,
            'progress' => $progress,
            'histories' => $target->relationLoaded('histories') ? $target->histories->map(fn($h) => [
                'id' => $h->id,
                'target_value_snapshot' => (float) $h->target_value_snapshot,
                'achieved_value_snapshot' => (float) $h->achieved_value_snapshot,
                'completion_percentage' => (float) $h->completion_percentage,
                'event_type' => $h->event_type,
                'created_at' => $h->created_at?->toIso8601String(),
            ])->values()->all() : [],
            'created_at' => $target->created_at?->toIso8601String(),
        ];
    }
}
