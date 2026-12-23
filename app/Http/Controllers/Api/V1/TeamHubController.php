<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\LeaderboardSnapshot;
use App\Models\Target;
use App\Models\TeamAnnouncement;
use App\Models\User;
use App\Models\UserAchievement;
use App\Services\AuditService;
use App\Services\LeaderboardService;
use App\Services\NotificationService;
use App\Services\TargetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeamHubController extends ApiController
{
    public function __construct(
        protected LeaderboardService $leaderboardService,
        protected TargetService $targetService,
        protected NotificationService $notificationService
    ) {}

    /**
     * Get Team Hub overview: top performers, monthly winners, announcements, achievements, and target reminders.
     */
    public function index(): JsonResponse
    {
        $user = $this->currentUser();

        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();
        $weekStart = now()->startOfWeek();
        $weekEnd = now()->endOfWeek();

        $topOverall = $this->leaderboardService->getOverallLeaderboard($monthStart, $monthEnd, 'monthly')
            ->take(5)
            ->map(fn($r) => collect($r)->except(['user'])->all())
            ->values()
            ->all();
        $topBooker = $this->leaderboardService->getBookerLeaderboard($weekStart, $weekEnd, 'weekly')->first();
        $topCloser = $this->leaderboardService->getCloserLeaderboard($weekStart, $weekEnd, 'weekly')->first();

        $monthlyBookerWinner = LeaderboardSnapshot::with('user.role')
            ->where('board_type', 'booker')
            ->where('period_type', 'monthly')
            ->where('rank_position', 1)
            ->orderBy('period_start', 'desc')
            ->first();

        $monthlyCloserWinner = LeaderboardSnapshot::with('user.role')
            ->where('board_type', 'closer')
            ->where('period_type', 'monthly')
            ->where('rank_position', 1)
            ->orderBy('period_start', 'desc')
            ->first();

        $recentAchievements = UserAchievement::with(['user.role', 'achievement'])
            ->orderBy('unlocked_at', 'desc')
            ->limit(8)
            ->get()
            ->map(fn(UserAchievement $ua) => [
                'id' => $ua->id,
                'user' => $ua->user ? ['id' => $ua->user->id, 'name' => $ua->user->name, 'role' => $ua->user->role?->name] : null,
                'title' => $ua->title_snapshot ?: $ua->achievement?->title,
                'points' => (int) ($ua->points_snapshot ?? $ua->achievement?->points ?? 0),
                'unlocked_at' => $ua->unlocked_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $newMembers = User::with('role')
            ->where('status', 'active')
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(fn(User $u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role?->display_name, 'joined_at' => $u->created_at?->toIso8601String()])
            ->values()
            ->all();

        $announcements = TeamAnnouncement::with(['author.role', 'recognizedUser.role'])
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->limit(20)
            ->get()
            ->map(fn(TeamAnnouncement $a) => [
                'id' => $a->id,
                'type' => $a->type,
                'title' => $a->title,
                'body' => $a->body,
                'is_pinned' => (bool) $a->is_pinned,
                'author' => $a->author ? ['id' => $a->author->id, 'name' => $a->author->name] : null,
                'recognized_user' => $a->recognizedUser ? ['id' => $a->recognizedUser->id, 'name' => $a->recognizedUser->name] : null,
                'published_at' => $a->published_at?->toIso8601String(),
                'expires_at' => $a->expires_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $upcomingTargetReminders = $user->isAdmin()
            ? Target::where('status', 'active')->whereDate('period_end', '>=', now()->toDateString())->orderBy('period_end')->limit(5)->get()->map(function ($t) {
                $t->setAttribute('progress', $this->targetService->evaluateTarget($t));
                return $t;
            })->values()->all()
            : $this->targetService->getTargetsForUser($user, true)->take(4)->values()->all();

        return $this->ok([
            'top_overall' => $topOverall,
            'top_booker' => $topBooker ? collect($topBooker)->except(['user'])->all() : null,
            'top_closer' => $topCloser ? collect($topCloser)->except(['user'])->all() : null,
            'monthly_booker_winner' => $monthlyBookerWinner ? [
                'user_id' => $monthlyBookerWinner->user_id,
                'name' => $monthlyBookerWinner->user?->name,
                'period_start' => $monthlyBookerWinner->period_start?->toDateString(),
                'performance_score' => (float) $monthlyBookerWinner->performance_score,
            ] : null,
            'monthly_closer_winner' => $monthlyCloserWinner ? [
                'user_id' => $monthlyCloserWinner->user_id,
                'name' => $monthlyCloserWinner->user?->name,
                'period_start' => $monthlyCloserWinner->period_start?->toDateString(),
                'performance_score' => (float) $monthlyCloserWinner->performance_score,
            ] : null,
            'recent_achievements' => $recentAchievements,
            'new_members' => $newMembers,
            'announcements' => $announcements,
            'upcoming_target_reminders' => $upcomingTargetReminders,
        ]);
    }

    /**
     * Admin: Publish an announcement or team recognition post.
     */
    public function storeAnnouncement(Request $request): JsonResponse
    {
        $user = $this->currentUser();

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

        return $this->created($post->load(['author:id,name', 'recognizedUser:id,name']), 'Team Hub post published.');
    }

    /**
     * Admin: Delete a Team Hub announcement.
     */
    public function destroyAnnouncement(TeamAnnouncement $announcement): JsonResponse
    {
        $user = $this->currentUser();

        AuditService::log('team_announcement_deleted', $announcement, ['title' => $announcement->title], null, $user);
        $announcement->delete();

        return $this->ok(null, 'Team Hub post removed.');
    }
}
