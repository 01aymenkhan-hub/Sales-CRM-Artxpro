<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\User;
use App\Services\AchievementService;
use App\Services\PerformanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PerformanceController extends ApiController
{
    public function __construct(
        protected PerformanceService $performanceService,
        protected AchievementService $achievementService
    ) {}

    /**
     * Get personal performance analytics with period-over-period comparisons (Admin may pass ?user_id=).
     */
    public function index(Request $request): JsonResponse
    {
        $authUser = $this->currentUser();
        $targetUser = $authUser;

        if ($authUser->isAdmin() && $request->filled('user_id')) {
            $candidate = User::with('role')->find($request->input('user_id'));
            if ($candidate) {
                $targetUser = $candidate;
            }
        }

        $period = $request->input('period', 'current_month');
        if (!in_array($period, ['current_week', 'previous_week', 'current_month', 'previous_month', 'custom'], true)) {
            $period = 'current_month';
        }

        $report = $this->performanceService->getUserPerformanceReport(
            $targetUser,
            $period,
            $request->input('start_date'),
            $request->input('end_date')
        );

        $celebrations = $targetUser->id === $authUser->id
            ? $this->achievementService->popUnseenCelebrations($authUser)
            : collect();

        $teamUsers = $authUser->isAdmin()
            ? User::with('role')->whereHas('role', fn($q) => $q->whereIn('name', ['booker', 'closer']))->where('status', 'active')->orderBy('name')->get()
                ->map(fn(User $u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role?->name])
                ->values()
                ->all()
            : [];

        return $this->ok([
            'target_user' => $this->serializeUser($targetUser),
            'report' => [
                'period' => $report['period'],
                'period_label' => $report['period_label'],
                'start' => $report['start']->toIso8601String(),
                'end' => $report['end']->toIso8601String(),
                'current' => $report['current'],
                'previous' => $report['previous'],
                'growth' => $report['growth'],
                'trend' => $report['trend'],
                'active_targets' => $report['active_targets']->values()->all(),
                'missed_targets' => $report['missed_targets']->values()->all(),
                'recent_activities' => $report['recent_activities']->map(fn($a) => [
                    'id' => $a->id,
                    'lead_id' => $a->lead_id,
                    'business_name' => $a->lead?->business_name,
                    'activity_type' => $a->activity_type,
                    'outcome' => $a->outcome,
                    'notes' => $a->notes,
                    'contact_date' => $a->contact_date?->toIso8601String(),
                ])->values()->all(),
                'standing' => $report['standing'],
                'achievements' => $report['achievements'],
            ],
            'celebrations' => $celebrations->values()->all(),
            'team_users' => $teamUsers,
        ]);
    }
}
