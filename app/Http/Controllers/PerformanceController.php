<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\PerformanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PerformanceController extends Controller
{
    public function __construct(
        protected PerformanceService $performanceService
    ) {}

    public function index(Request $request): View
    {
        $authUser = Auth::user();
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

        $celebrations = collect();
        $currency = SystemSetting::get('default_currency', 'PKR');

        $teamUsers = $authUser->isAdmin()
            ? User::with('role')->whereHas('role', fn($q) => $q->where('name', 'sales_person'))->where('status', 'active')->orderBy('name')->get()
            : collect();

        return view('performance.index', compact('targetUser', 'report', 'celebrations', 'teamUsers', 'currency'));
    }
}
