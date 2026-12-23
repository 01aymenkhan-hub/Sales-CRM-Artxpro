<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Services\AchievementService;
use App\Services\AuditService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MeetingQualificationController extends Controller
{
    public function __construct(
        protected NotificationService $notificationService,
        protected AchievementService $achievementService
    ) {}

    /**
     * Unified role-aware Qualification Review & Booker Status Tracker:
     * - Admin / Sales Head: Urgent Disqualification Approvals queue + team-wide qualification overview
     * - Closer: Assigned bookings awaiting Closer qualification review + reviewed history
     * - Booker: Personal Booking Qualification Status tracker (Pending Review, Qualified, Pending Admin, Disqualified)
     */
    public function index(Request $request): View
    {
        $user = Auth::user();

        $baseQuery = Meeting::with([
            'lead',
            'bookedBy',
            'closer',
            'salesHead',
            'qualificationReviewedByUser',
            'disqualificationRequestedByUser',
            'qualificationAdminByUser',
        ]);

        if ($user->isBooker()) {
            $baseQuery->where('booked_by_id', $user->id);
        } elseif ($user->isCloser()) {
            $baseQuery->where('closer_id', $user->id);
        }

        $counts = [
            'total' => (clone $baseQuery)->count(),
            'pending_review' => (clone $baseQuery)
                ->where('status', '!=', 'cancelled')
                ->where('qualification_status', Meeting::QUALIFICATION_PENDING_REVIEW)
                ->count(),
            'qualified' => (clone $baseQuery)
                ->where('status', '!=', 'cancelled')
                ->where('qualification_status', Meeting::QUALIFICATION_QUALIFIED)
                ->count(),
            'pending_admin' => (clone $baseQuery)
                ->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFICATION_PENDING)
                ->count(),
            'disqualified' => (clone $baseQuery)
                ->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFIED)
                ->count(),
        ];

        $defaultFilter = $user->isAdmin()
            ? Meeting::QUALIFICATION_DISQUALIFICATION_PENDING
            : ($user->isCloser() ? Meeting::QUALIFICATION_PENDING_REVIEW : 'all');

        $activeFilter = $request->input('qualification_status', $defaultFilter);
        if (!in_array($activeFilter, [
            'all',
            Meeting::QUALIFICATION_PENDING_REVIEW,
            Meeting::QUALIFICATION_QUALIFIED,
            Meeting::QUALIFICATION_DISQUALIFICATION_PENDING,
            Meeting::QUALIFICATION_DISQUALIFIED,
        ], true)) {
            $activeFilter = 'all';
        }

        $listQuery = clone $baseQuery;
        if ($activeFilter !== 'all') {
            $listQuery->where('qualification_status', $activeFilter);
            if ($activeFilter === Meeting::QUALIFICATION_PENDING_REVIEW) {
                $listQuery->where('status', '!=', 'cancelled');
            }
        }

        // Urgent pending-admin requests float to the top cleanly
        $meetings = $listQuery
            ->orderByRaw("CASE WHEN qualification_status = 'disqualification_pending_admin' THEN 0 WHEN qualification_status = 'pending_review' THEN 1 ELSE 2 END ASC")
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        // Defense-in-depth: never leak Zoom join URLs to Bookers or unassigned Closers
        $meetings->getCollection()->each(function (Meeting $m) use ($user) {
            if (!$user->canJoinMeeting($m)) {
                $m->setAttribute('zoom_join_url', null);
                $m->setAttribute('zoom_start_url', null);
            }
        });

        return view('meetings.qualifications', compact('meetings', 'counts', 'activeFilter'));
    }

    /**
     * Closer (or Admin) directly marks a booked meeting as Qualified ->
     * Immediately credits Booker's targets, progress, leaderboard & evaluates Booker achievements.
     */
    public function qualify(Request $request, Meeting $meeting): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (!$user->isCloser() || (int) $meeting->closer_id !== (int) $user->id)) {
            abort(403, 'Only the assigned Closer or Admin / Sales Head can mark this meeting as Qualified.');
        }

        if ($meeting->status !== 'confirmed') {
            return back()->withErrors(['qualification' => 'Only confirmed meetings can be marked as Qualified.']);
        }

        if ($meeting->qualification_status === Meeting::QUALIFICATION_DISQUALIFIED) {
            return back()->withErrors(['qualification' => 'This meeting has already been disqualified by Admin.']);
        }

        if ($meeting->qualification_status === Meeting::QUALIFICATION_DISQUALIFICATION_PENDING && !$user->isAdmin()) {
            return back()->withErrors(['qualification' => 'This booking is currently awaiting an Admin decision on a disqualification request.']);
        }

        if ($meeting->qualification_status === Meeting::QUALIFICATION_QUALIFIED) {
            return back()->with('info', 'This meeting is already marked as Qualified.');
        }

        $notes = trim((string) $request->input('qualification_notes', ''));

        DB::transaction(function () use ($meeting, $user, $notes) {
            $locked = Meeting::whereKey($meeting->id)->lockForUpdate()->firstOrFail();

            $locked->update([
                'qualification_status' => Meeting::QUALIFICATION_QUALIFIED,
                'qualification_reviewed_by' => $user->id,
                'qualification_reviewed_at' => now(),
            ]);

            if ($locked->lead) {
                $locked->lead->contactActivities()->create([
                    'user_id' => $user->id,
                    'activity_type' => 'note',
                    'outcome' => 'meeting_qualified',
                    'notes' => "Meeting verified as Qualified by {$user->name}." . ($notes !== '' ? " Notes: {$notes}" : ''),
                    'contact_date' => now(),
                ]);
            }

            AuditService::log('meeting_qualified', $locked, [
                'qualification_status' => $meeting->qualification_status,
            ], [
                'qualification_status' => Meeting::QUALIFICATION_QUALIFIED,
                'reviewed_by' => $user->name,
                'lead_id' => $locked->lead_id,
                'booked_by_id' => $locked->booked_by_id,
                'notes' => $notes ?: null,
            ], $user);
        });

        $meeting->refresh()->load(['lead', 'bookedBy', 'closer']);

        // Notify Booker & evaluate Booker achievements + gamification progress (now that this qualified booking counts!)
        $this->notificationService->notifyMeetingQualified($meeting, $user);
        if ($meeting->bookedBy) {
            app(\App\Services\GamificationService::class)->recordEvent(
                $meeting->bookedBy,
                'meeting_qualified',
                "meeting_qualified:{$meeting->id}",
                "Booking verified Qualified for " . ($meeting->lead?->business_name ?? 'Prospect'),
                [
                    'subject_type' => Meeting::class,
                    'subject_id' => $meeting->id,
                    'lead_id' => $meeting->lead_id,
                    'metadata' => ['verified_by' => $user->name],
                ]
            );
            $this->achievementService->evaluateUser($meeting->bookedBy);
        }

        return back()->with('success', 'Meeting marked as Qualified! It now counts toward the Booker\'s targets and progress.');
    }

    /**
     * Assigned Closer flags a meeting as Disqualified with a MANDATORY reason ->
     * Enters URGENT Admin Approval mode. Lead & booking are NOT disqualified until Admin approves.
     */
    public function requestDisqualification(Request $request, Meeting $meeting): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (!$user->isCloser() || (int) $meeting->closer_id !== (int) $user->id)) {
            abort(403, 'Only the assigned Closer or Admin / Sales Head can submit a disqualification request for this meeting.');
        }

        if ($meeting->status !== 'confirmed') {
            return back()->withErrors(['disqualification_reason' => 'Only confirmed meetings can be flagged for disqualification.']);
        }

        if ($meeting->qualification_status === Meeting::QUALIFICATION_DISQUALIFIED) {
            return back()->withErrors(['disqualification_reason' => 'This meeting is already disqualified.']);
        }

        if ($meeting->qualification_status === Meeting::QUALIFICATION_DISQUALIFICATION_PENDING) {
            return back()->withErrors(['disqualification_reason' => 'An urgent disqualification approval request is already pending Admin review for this meeting.']);
        }

        $validated = $request->validate([
            'disqualification_reason' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'disqualification_reason.required' => 'Please provide a clear reason why this meeting/lead is not qualified.',
            'disqualification_reason.min' => 'Disqualification reason must be at least 10 characters so Admin can make an informed decision.',
        ]);

        $reason = trim($validated['disqualification_reason']);

        DB::transaction(function () use ($meeting, $user, $reason) {
            $locked = Meeting::whereKey($meeting->id)->lockForUpdate()->firstOrFail();

            $locked->update([
                'qualification_status' => Meeting::QUALIFICATION_DISQUALIFICATION_PENDING,
                'disqualification_reason' => $reason,
                'disqualification_requested_by' => $user->id,
                'disqualification_requested_at' => now(),
                'qualification_reviewed_by' => $user->id,
                'qualification_reviewed_at' => now(),
                'qualification_admin_decision' => null,
                'qualification_admin_notes' => null,
                'qualification_admin_by' => null,
                'qualification_admin_at' => null,
            ]);

            if ($locked->lead) {
                $locked->lead->contactActivities()->create([
                    'user_id' => $user->id,
                    'activity_type' => 'note',
                    'outcome' => 'disqualification_requested',
                    'notes' => "URGENT: Closer {$user->name} requested meeting disqualification (Pending Admin Approval). Reason: {$reason}",
                    'contact_date' => now(),
                ]);
            }

            AuditService::log('meeting_disqualification_requested', $locked, [
                'qualification_status' => $meeting->qualification_status,
            ], [
                'qualification_status' => Meeting::QUALIFICATION_DISQUALIFICATION_PENDING,
                'requested_by' => $user->name,
                'reason' => $reason,
                'lead_id' => $locked->lead_id,
                'urgent' => true,
            ], $user);
        });

        $meeting->refresh()->load(['lead', 'bookedBy', 'closer']);
        $this->notificationService->notifyDisqualificationRequested($meeting, $user, $reason);

        return back()->with('info', 'Disqualification request submitted in URGENT mode to Admin for approval. The lead will only be disqualified once Admin approves.');
    }

    /**
     * Admin / Sales Head reviews an URGENT Disqualification Request:
     * - Approve -> Meeting & Lead become Disqualified (excluded from Booker targets/progress; meeting cancelled)
     * - Reject  -> Disqualification rejected; Meeting becomes Qualified (counts toward Booker targets/progress)
     */
    public function reviewDisqualification(Request $request, Meeting $meeting): RedirectResponse
    {
        $admin = Auth::user();
        if (!$admin->isAdmin()) {
            abort(403, 'Only Admin / Sales Head can approve or reject disqualification requests.');
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $decision = $validated['decision'];
        $adminNotes = trim((string) ($validated['admin_notes'] ?? '')) ?: null;

        $errorMsg = DB::transaction(function () use ($meeting, $admin, $decision, $adminNotes) {
            $locked = Meeting::with('lead')->whereKey($meeting->id)->lockForUpdate()->firstOrFail();

            if ($locked->qualification_status !== Meeting::QUALIFICATION_DISQUALIFICATION_PENDING) {
                return 'This meeting does not have a pending disqualification approval request.';
            }

            if ($decision === 'approve') {
                $locked->update([
                    'qualification_status' => Meeting::QUALIFICATION_DISQUALIFIED,
                    'status' => 'cancelled',
                    'cancellation_reason' => 'Disqualified (Admin Approved): ' . $locked->disqualification_reason,
                    'cancelled_by' => $admin->id,
                    'qualification_admin_decision' => 'approved',
                    'qualification_admin_notes' => $adminNotes,
                    'qualification_admin_by' => $admin->id,
                    'qualification_admin_at' => now(),
                ]);

                MeetingAttendance::updateOrCreate(
                    ['meeting_id' => $locked->id],
                    [
                        'overall_status' => 'cancelled',
                        'recorded_by' => $admin->id,
                        'notes' => 'Disqualified by Admin approval. Reason: ' . $locked->disqualification_reason,
                    ]
                );

                $this->notificationService->cancelMeetingReminders($locked);

                if ($locked->lead && !in_array($locked->lead->status, ['deal_won', 'dnc'], true)) {
                    $locked->lead->update(['status' => 'disqualified']);
                    $locked->lead->contactActivities()->create([
                        'user_id' => $admin->id,
                        'activity_type' => 'status_change',
                        'outcome' => 'disqualified',
                        'notes' => "Admin {$admin->name} APPROVED disqualification. Closer Reason: {$locked->disqualification_reason}"
                            . ($adminNotes ? " | Admin Notes: {$adminNotes}" : ''),
                        'contact_date' => now(),
                    ]);
                }

                AuditService::log('meeting_disqualification_approved', $locked, [
                    'qualification_status' => Meeting::QUALIFICATION_DISQUALIFICATION_PENDING,
                ], [
                    'qualification_status' => Meeting::QUALIFICATION_DISQUALIFIED,
                    'admin_decision' => 'approved',
                    'admin_notes' => $adminNotes,
                    'approved_by' => $admin->name,
                    'lead_id' => $locked->lead_id,
                ], $admin);
            } else {
                $locked->update([
                    'qualification_status' => Meeting::QUALIFICATION_QUALIFIED,
                    'qualification_admin_decision' => 'rejected',
                    'qualification_admin_notes' => $adminNotes,
                    'qualification_admin_by' => $admin->id,
                    'qualification_admin_at' => now(),
                ]);

                if ($locked->lead) {
                    $locked->lead->contactActivities()->create([
                        'user_id' => $admin->id,
                        'activity_type' => 'note',
                        'outcome' => 'disqualification_rejected',
                        'notes' => "Admin {$admin->name} REJECTED disqualification request — booking remains Qualified."
                            . ($adminNotes ? " Admin Notes: {$adminNotes}" : ''),
                        'contact_date' => now(),
                    ]);
                }

                AuditService::log('meeting_disqualification_rejected', $locked, [
                    'qualification_status' => Meeting::QUALIFICATION_DISQUALIFICATION_PENDING,
                ], [
                    'qualification_status' => Meeting::QUALIFICATION_QUALIFIED,
                    'admin_decision' => 'rejected',
                    'admin_notes' => $adminNotes,
                    'rejected_by' => $admin->name,
                    'lead_id' => $locked->lead_id,
                ], $admin);
            }

            return null;
        });

        if ($errorMsg !== null) {
            return back()->withErrors(['decision' => $errorMsg]);
        }

        $meeting->refresh()->load(['lead', 'bookedBy', 'closer']);
        $this->notificationService->notifyDisqualificationDecision(
            $meeting,
            $admin,
            $decision === 'approve' ? 'approved' : 'rejected',
            $adminNotes
        );

        if ($decision === 'reject' && $meeting->bookedBy) {
            app(\App\Services\GamificationService::class)->recordEvent(
                $meeting->bookedBy,
                'meeting_qualified',
                "meeting_qualified:{$meeting->id}",
                "Booking confirmed Qualified by Admin for " . ($meeting->lead?->business_name ?? 'Prospect'),
                [
                    'subject_type' => Meeting::class,
                    'subject_id' => $meeting->id,
                    'lead_id' => $meeting->lead_id,
                    'metadata' => ['verified_by' => $admin->name],
                ]
            );
            $this->achievementService->evaluateUser($meeting->bookedBy);
        }

        $flash = $decision === 'approve'
            ? 'Disqualification approved. The lead & booking are now marked Disqualified and excluded from Booker targets/progress.'
            : 'Disqualification rejected. The meeting is confirmed as Qualified and now counts toward Booker targets/progress.';

        return back()->with('success', $flash);
    }
}
