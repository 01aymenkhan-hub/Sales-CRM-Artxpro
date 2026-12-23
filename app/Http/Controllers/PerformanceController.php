<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AchievementService;
use App\Services\PerformanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PerformanceController extends Controller
{
    public function __construct(
        protected PerformanceService $performanceService,
        protected AchievementService $achievementService
    ) {}

    public function index(Request $request): View
    {
        $authUser = Auth::user();
        $targetUser = $authUser;

        // Admin may inspect any team member's performance; Bookers & Closers can strictly inspect ONLY themselves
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
            : collect();

        return view('performance.index', compact('targetUser', 'report', 'celebrations', 'teamUsers'));
    }
}
