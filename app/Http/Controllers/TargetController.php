<?php

namespace App\Http\Controllers;

use App\Models\Target;
use App\Models\User;
use App\Services\AuditService;
use App\Services\TargetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TargetController extends Controller
{
    public function __construct(
        protected TargetService $targetService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();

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
                $target->setAttribute('progress', $this->targetService->evaluateTarget($target));
                return $target;
            });

            $archivedTargets = Target::with(['user', 'histories'])
                ->whereIn('status', ['completed', 'archived'])
                ->orderBy('period_end', 'desc')
                ->limit(15)
                ->get()
                ->map(function (Target $target) {
                    $target->setAttribute('progress', $this->targetService->evaluateTarget($target));
                    return $target;
                });
        } else {
            $all = $this->targetService->getTargetsForUser($user, false);
            $targets = $all->filter(fn($t) => $t->status === 'active')->values();
            $archivedTargets = $all->filter(fn($t) => $t->status !== 'active')->values();
        }

        $users = $user->isAdmin()
            ? User::with('role')->whereHas('role', fn($q) => $q->whereIn('name', ['booker', 'closer']))->where('status', 'active')->orderBy('name')->get()
            : collect();

        $metrics = Target::METRICS;

        return view('targets.index', compact('targets', 'archivedTargets', 'users', 'metrics'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403, 'Only Admin / Sales Head can create sales targets.');
        }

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

        return redirect()->route('targets.index')->with('success', 'Sales target created successfully.');
    }

    public function update(Request $request, Target $target): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403, 'Only Admin / Sales Head can modify targets.');
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'target_value' => ['required', 'numeric', 'min:0.01'],
            'period_end' => ['required', 'date', 'after_or_equal:' . $target->period_start->toDateString()],
            'status' => ['required', 'in:active,completed,archived'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($target, $validated, $user) {
            // Preserve immutable historical snapshot before any modification
            $this->targetService->recordHistorySnapshot($target, 'target_modified', $user, [
                'previous_target_value' => (float)$target->target_value,
                'new_target_value' => (float)$validated['target_value'],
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

        return back()->with('success', 'Target updated. Previous target snapshot preserved in target history.');
    }

    public function archive(Target $target): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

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

        return back()->with('success', 'Target closed and final historical achievement snapshot recorded.');
    }
}
