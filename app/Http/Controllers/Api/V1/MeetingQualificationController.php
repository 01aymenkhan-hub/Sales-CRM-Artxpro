<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Services\AchievementService;
use App\Services\AuditService;
use App\Services\GamificationService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MeetingQualificationController extends ApiController
{
    public function __construct(
        protected NotificationService $notificationService,
        protected AchievementService $achievementService
    ) {}

    /**
     * Unified role-aware qualification tracker / Admin disqualification queue.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();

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
            'pending_review' => (clone $baseQuery)->where('status', '!=', 'cancelled')->where('qualification_status', Meeting::QUALIFICATION_PENDING_REVIEW)->count(),
            'qualified' => (clone $baseQuery)->where('status', '!=', 'cancelled')->where('qualification_status', Meeting::QUALIFICATION_QUALIFIED)->count(),
            'pending_admin' => (clone $baseQuery)->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFICATION_PENDING)->count(),
            'disqualified' => (clone $baseQuery)->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFIED)->count(),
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

        $perPage = min(100, max(5, (int) $request->integer('per_page', 15)));
        $meetings = $listQuery
            ->orderByRaw("CASE WHEN qualification_status = 'disqualification_pending_admin' THEN 0 WHEN qualification_status = 'pending_review' THEN 1 ELSE 2 END ASC")
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return $this->paginated(
            $meetings,
            fn(Meeting $m) => $this->serializeMeeting($m, $user),
            'Qualification queue retrieved.',
            [
                'counts' => $counts,
                'active_filter' => $activeFilter,
            ]
        );
    }

    /**
     * Closer or Admin marks a confirmed meeting Qualified -> credits Booker targets & achievements.
     */
    public function qualify(Request $request, Meeting $meeting): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin() && (!$user->isCloser() || (int) $meeting->closer_id !== (int) $user->id)) {
            return $this->fail('Only the assigned Closer or Admin / Sales Head can mark this meeting as Qualified.', 403);
        }

        if ($meeting->status !== 'confirmed') {
            return $this->fail('Only confirmed meetings can be marked as Qualified.', 422);
        }

        if ($meeting->qualification_status === Meeting::QUALIFICATION_DISQUALIFIED) {
            return $this->fail('This meeting has already been disqualified by Admin.', 422);
        }

        if ($meeting->qualification_status === Meeting::QUALIFICATION_DISQUALIFICATION_PENDING && !$user->isAdmin()) {
            return $this->fail('This booking is currently awaiting an Admin decision on a disqualification request.', 422);
        }

        if ($meeting->qualification_status === Meeting::QUALIFICATION_QUALIFIED) {
            return $this->ok($this->serializeMeeting($meeting, $user), 'This meeting is already marked as Qualified.');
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
        $this->notificationService->notifyMeetingQualified($meeting, $user);

        if ($meeting->bookedBy) {
            app(GamificationService::class)->recordEvent(
                $meeting->bookedBy,
                'meeting_qualified',
                "meeting_qualified:{$meeting->id}",
                'Booking verified Qualified for ' . ($meeting->lead?->business_name ?? 'Prospect'),
                [
                    'subject_type' => Meeting::class,
                    'subject_id' => $meeting->id,
                    'lead_id' => $meeting->lead_id,
                    'metadata' => ['verified_by' => $user->name],
                ]
            );
            $this->achievementService->evaluateUser($meeting->bookedBy);
        }

        return $this->ok(
            $this->serializeMeeting($meeting, $user),
            "Meeting marked as Qualified! It now counts toward the Booker's targets and progress."
        );
    }

    /**
     * Closer flags a booking for Admin review to disqualify with mandatory reason.
     */
    public function requestDisqualification(Request $request, Meeting $meeting): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin() && (!$user->isCloser() || (int) $meeting->closer_id !== (int) $user->id)) {
            return $this->fail('Only the assigned Closer or Admin / Sales Head can submit a disqualification request for this meeting.', 403);
        }

        if ($meeting->status !== 'confirmed') {
            return $this->fail('Only confirmed meetings can be flagged for disqualification.', 422);
        }

        if ($meeting->qualification_status === Meeting::QUALIFICATION_DISQUALIFIED) {
            return $this->fail('This meeting is already disqualified.', 422);
        }

        if ($meeting->qualification_status === Meeting::QUALIFICATION_DISQUALIFICATION_PENDING) {
            return $this->fail('An urgent disqualification approval request is already pending Admin review for this meeting.', 422);
        }

        $validated = $request->validate([
            'disqualification_reason' => ['required', 'string', 'min:10', 'max:2000'],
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

        return $this->ok(
            $this->serializeMeeting($meeting, $user),
            'Disqualification request submitted in URGENT mode to Admin for approval.'
        );
    }

    /**
     * Admin only: approve or reject an urgent disqualification request.
     */
    public function reviewDisqualification(Request $request, Meeting $meeting): JsonResponse
    {
        $admin = $this->currentUser();
        if (!$admin->isAdmin()) {
            return $this->fail('Only Admin / Sales Head can approve or reject disqualification requests.', 403);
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
            return $this->fail($errorMsg, 422);
        }

        $meeting->refresh()->load(['lead', 'bookedBy', 'closer']);
        $this->notificationService->notifyDisqualificationDecision(
            $meeting,
            $admin,
            $decision === 'approve' ? 'approved' : 'rejected',
            $adminNotes
        );

        if ($decision === 'reject' && $meeting->bookedBy) {
            app(GamificationService::class)->recordEvent(
                $meeting->bookedBy,
                'meeting_qualified',
                "meeting_qualified:{$meeting->id}",
                'Booking confirmed Qualified by Admin for ' . ($meeting->lead?->business_name ?? 'Prospect'),
                [
                    'subject_type' => Meeting::class,
                    'subject_id' => $meeting->id,
                    'lead_id' => $meeting->lead_id,
                    'metadata' => ['verified_by' => $admin->name],
                ]
            );
            $this->achievementService->evaluateUser($meeting->bookedBy);
        }

        $msg = $decision === 'approve'
            ? 'Disqualification approved. The lead & booking are now marked Disqualified.'
            : 'Disqualification rejected. The meeting is confirmed as Qualified.';

        return $this->ok($this->serializeMeeting($meeting, $admin), $msg);
    }
}
