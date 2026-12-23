<?php

namespace App\Http\Controllers;

use App\Models\LeaderboardSnapshot;
use App\Models\Target;
use App\Models\TeamAnnouncement;
use App\Models\User;
use App\Models\UserAchievement;
use App\Services\AuditService;
use App\Services\LeaderboardService;
use App\Services\NotificationService;
use App\Services\TargetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TeamHubController extends Controller
{
    public function __construct(
        protected LeaderboardService $leaderboardService,
        protected TargetService $targetService,
        protected NotificationService $notificationService
    ) {}

    public function index(): View
    {
        $user = Auth::user();

        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();
        $weekStart = now()->startOfWeek();
        $weekEnd = now()->endOfWeek();

        $topOverall = $this->leaderboardService->getSalesPersonLeaderboard($monthStart, $monthEnd, 'monthly')->take(5);
        $topWeeklySalesPerson = $this->leaderboardService->getSalesPersonLeaderboard($weekStart, $weekEnd, 'weekly')->first();

        $monthlyChampion = LeaderboardSnapshot::with('user.role')
            ->whereIn('board_type', ['sales_person', 'overall'])
            ->where('period_type', 'monthly')
            ->where('rank_position', 1)
            ->orderBy('period_start', 'desc')
            ->first();

        $recentAchievements = UserAchievement::with(['user.role', 'achievement'])
            ->orderBy('unlocked_at', 'desc')
            ->limit(8)
            ->get();

        $newMembers = User::with('role')
            ->where('status', 'active')
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        $announcements = TeamAnnouncement::with(['author.role', 'recognizedUser.role'])
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->limit(20)
            ->get();

        $upcomingTargetReminders = $user->isAdmin()
            ? Target::where('status', 'active')->whereDate('period_end', '>=', now()->toDateString())->orderBy('period_end')->limit(5)->get()->map(function ($t) {
                $t->setAttribute('progress', $this->targetService->evaluateTarget($t));
                return $t;
            })
            : $this->targetService->getTargetsForUser($user, true)->take(4);

        $teamMembers = $user->isAdmin()
            ? User::with('role')->where('status', 'active')->orderBy('name')->get()
            : collect();

        return view('team_hub.index', compact(
            'topOverall',
            'topWeeklySalesPerson',
            'monthlyChampion',
            'recentAchievements',
            'newMembers',
            'announcements',
            'upcomingTargetReminders',
            'teamMembers'
        ));
    }

    public function storeAnnouncement(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403, 'Only Sales Head can publish Team Hub announcements.');
        }

        $validated = $request->validate([
            'type' => ['required', 'in:announcement,recognition,update,target_reminder,monthly_winner'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:3000'],
            'recognized_user_id' => ['nullable', 'exists:users,id'],
            'is_pinned' => ['nullable', 'boolean'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $post = TeamAnnouncement::create([
            'author_id' => $user->id,
            'type' => $validated['type'],
            'title' => $validated['title'],
            'body' => $validated['body'],
            'recognized_user_id' => $validated['recognized_user_id'] ?? null,
            'is_pinned' => $request->boolean('is_pinned'),
            'published_at' => now(),
            'expires_at' => !empty($validated['expires_at']) ? $validated['expires_at'] : null,
        ]);

        AuditService::log('team_announcement_created', $post, null, [
            'type' => $post->type,
            'title' => $post->title,
        ], $user);

        $this->notificationService->notifyAnnouncement($post, $user);

        return back()->with('success', 'Team Hub post published.');
    }

    public function destroyAnnouncement(TeamAnnouncement $announcement): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        AuditService::log('team_announcement_deleted', $announcement, ['title' => $announcement->title], null, $user);
        $announcement->delete();

        return back()->with('success', 'Team Hub post removed.');
    }
}
