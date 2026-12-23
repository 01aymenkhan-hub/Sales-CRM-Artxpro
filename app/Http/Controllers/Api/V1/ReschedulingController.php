<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Meeting;
use App\Models\ReschedulingRequest;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditService;
use App\Services\ClickUpService;
use App\Services\CloserAvailabilityService;
use App\Services\GamificationService;
use App\Services\GoogleCalendarService;
use App\Services\NotificationService;
use App\Services\ZoomService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReschedulingController extends ApiController
{
    public function __construct(
        protected CloserAvailabilityService $availabilityService,
        protected ZoomService $zoomService,
        protected GoogleCalendarService $googleCalendarService,
        protected ClickUpService $clickUpService,
        protected NotificationService $notificationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $query = ReschedulingRequest::with(['meeting.lead', 'meeting.closer', 'requestedBy:id,name,email', 'reviewedByUser:id,name,email']);

        if ($user->isBooker()) {
            $query->where('requested_by', $user->id);
        } elseif ($user->isCloser()) {
            $query->whereHas('meeting', fn($q) => $q->where('closer_id', $user->id));
        }

        $perPage = min(100, max(5, (int) $request->integer('per_page', 15)));
        $requests = $query->orderByDesc('created_at')->paginate($perPage);

        return $this->paginated($requests, null, 'Rescheduling requests retrieved.');
    }

    public function store(Request $request, Meeting $meeting): JsonResponse
    {
        $user = $this->currentUser();
        if ($user->isBooker() && (int) $meeting->booked_by_id !== (int) $user->id) {
            return $this->fail('Forbidden.', 403);
        }

        if (in_array($meeting->status, ['cancelled', 'completed'], true)) {
            return $this->fail('Completed or cancelled meetings cannot be rescheduled.', 422);
        }

        $validated = $request->validate([
            'new_date' => ['required', 'date_format:Y-m-d'],
            'new_time' => ['required', 'date_format:H:i'],
            'client_timezone' => ['required', 'string', 'timezone:all'],
            'reason' => ['required', 'string', 'min:5'],
        ]);

        $duration = $meeting->duration_minutes ?? (int) SystemSetting::get('default_meeting_duration', '60');
        $clientTime = Carbon::parse($validated['new_date'] . ' ' . $validated['new_time'], $validated['client_timezone']);
        $startUtc = $clientTime->copy()->setTimezone('UTC');
        $endUtc = $startUtc->copy()->addMinutes($duration);

        if ($startUtc->isPast()) {
            return $this->fail('Requested new time cannot be in the past.', 422);
        }

        $rescheduleRequest = ReschedulingRequest::create([
            'meeting_id' => $meeting->id,
            'requested_by' => $user->id,
            'requested_start_utc' => $startUtc,
            'requested_end_utc' => $endUtc,
            'client_timezone' => $validated['client_timezone'],
            'reason' => $validated['reason'],
            'status' => 'pending_admin',
        ]);

        $this->notificationService->notifyRescheduleRequested($rescheduleRequest);

        AuditService::log('reschedule_requested', $rescheduleRequest, null, [
            'meeting_id' => $meeting->id,
            'requested_by' => $user->name,
            'reason' => $validated['reason'],
        ], $user);

        app(GamificationService::class)->recordEvent(
            $user,
            'meeting_rescheduled',
            "meeting_rescheduled:{$rescheduleRequest->id}",
            'Requested reschedule for meeting with ' . ($meeting->lead?->business_name ?? 'Prospect'),
            [
                'subject_type' => ReschedulingRequest::class,
                'subject_id' => $rescheduleRequest->id,
                'lead_id' => $meeting->lead_id,
            ],
            null,
            false
        );

        return $this->created($rescheduleRequest->load(['meeting.lead', 'requestedBy:id,name,email']), 'Rescheduling request submitted to Admin for approval.');
    }

    public function show(ReschedulingRequest $reschedulingRequest): JsonResponse
    {
        $user = $this->currentUser();
        if ($user->isBooker() && (int) $reschedulingRequest->requested_by !== (int) $user->id) {
            return $this->fail('Forbidden.', 403);
        }
        if ($user->isCloser() && (int) ($reschedulingRequest->meeting?->closer_id ?? 0) !== (int) $user->id) {
            return $this->fail('Forbidden.', 403);
        }

        $reschedulingRequest->load(['meeting.lead', 'meeting.closer', 'requestedBy:id,name,email', 'reviewedByUser:id,name,email']);

        return $this->ok([
            'rescheduling_request' => $reschedulingRequest,
        ]);
    }

    public function review(Request $request, ReschedulingRequest $reschedulingRequest): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Only Admin / Sales Head can review rescheduling requests.', 403);
        }

        $validated = $request->validate([
            'action' => ['required', 'in:approve,decline,suggest_alternative'],
            'admin_notes' => ['required_if:action,decline,suggest_alternative', 'nullable', 'string'],
            'alt_date' => ['required_if:action,suggest_alternative', 'nullable', 'date_format:Y-m-d'],
            'alt_time' => ['required_if:action,suggest_alternative', 'nullable', 'date_format:H:i'],
            'alt_timezone' => ['required_if:action,suggest_alternative', 'nullable', 'string', 'timezone:all'],
        ]);

        if ($reschedulingRequest->status !== 'pending_admin') {
            return $this->fail('This rescheduling request has already been processed.', 422);
        }

        $action = $validated['action'];
        $meeting = $reschedulingRequest->meeting;

        if ($action === 'approve') {
            if ($reschedulingRequest->requested_start_utc && $reschedulingRequest->requested_start_utc->isPast()) {
                return $this->fail('Cannot approve: the requested new time is now in the past.', 422);
            }

            $approvalError = DB::transaction(function () use ($reschedulingRequest, $meeting, $user) {
                $lockedReq = ReschedulingRequest::whereKey($reschedulingRequest->id)->lockForUpdate()->firstOrFail();
                if ($lockedReq->status !== 'pending_admin') {
                    return 'This rescheduling request has already been processed.';
                }

                $assignee = $meeting->closer ?: $meeting->salesHead;
                if ($assignee) {
                    User::whereKey($assignee->id)->lockForUpdate()->first();
                    $conflictMsg = $this->availabilityService->hasHardSchedulingConflict($assignee, $lockedReq->requested_start_utc, $lockedReq->requested_end_utc, $meeting->id);
                    if ($conflictMsg !== null) {
                        return 'Cannot approve: ' . $conflictMsg;
                    }
                }

                $this->notificationService->cancelMeetingReminders($meeting);

                $meeting->update([
                    'scheduled_start_utc' => $lockedReq->requested_start_utc,
                    'scheduled_end_utc' => $lockedReq->requested_end_utc,
                    'client_timezone' => $lockedReq->client_timezone,
                    'status' => 'confirmed',
                ]);

                $lockedReq->update([
                    'status' => 'admin_approved',
                    'reviewed_by' => $user->id,
                    'reviewed_at' => now(),
                    'admin_response_notes' => 'Approved by Admin.',
                ]);

                AuditService::log('reschedule_approved', $lockedReq, null, [
                    'meeting_id' => $meeting->id,
                    'approved_by' => $user->name,
                ], $user);

                return null;
            });

            if ($approvalError) {
                return $this->fail($approvalError, 422);
            }

            $meeting->refresh();
            $reschedulingRequest->refresh();

            $this->zoomService->createMeeting($meeting);
            $this->googleCalendarService->syncMeeting($meeting);
            $this->clickUpService->dispatchEvent('meeting_rescheduled', $meeting, [
                'notes' => 'Rescheduled & approved by Admin. Reason: ' . $reschedulingRequest->reason,
            ]);
            $this->notificationService->scheduleMeetingReminders($meeting);
            $this->notificationService->notifyRescheduleDecision($reschedulingRequest, 'approved', $user);

            return $this->ok($reschedulingRequest->load('meeting'), 'Rescheduling request approved. Meeting updated.');
        }

        if ($action === 'decline') {
            $declined = DB::transaction(function () use ($reschedulingRequest, $user, $validated) {
                $lockedReq = ReschedulingRequest::whereKey($reschedulingRequest->id)->lockForUpdate()->firstOrFail();
                if ($lockedReq->status !== 'pending_admin') {
                    return false;
                }
                $lockedReq->update([
                    'status' => 'admin_declined',
                    'admin_response_notes' => $validated['admin_notes'],
                    'reviewed_by' => $user->id,
                    'reviewed_at' => now(),
                ]);

                AuditService::log('reschedule_declined', $lockedReq, null, [
                    'meeting_id' => $lockedReq->meeting_id,
                    'declined_by' => $user->name,
                    'notes' => $validated['admin_notes'],
                ], $user);

                return true;
            });

            if (!$declined) {
                return $this->fail('This rescheduling request has already been processed.', 422);
            }

            $reschedulingRequest->refresh();
            $this->notificationService->notifyRescheduleDecision($reschedulingRequest, 'declined', $user, $validated['admin_notes']);

            return $this->ok($reschedulingRequest, 'Rescheduling request declined.');
        }

        $duration = $meeting->duration_minutes ?? 60;
        $altClientTime = Carbon::parse($validated['alt_date'] . ' ' . $validated['alt_time'], $validated['alt_timezone']);
        $altStartUtc = $altClientTime->copy()->setTimezone('UTC');
        $altEndUtc = $altStartUtc->copy()->addMinutes($duration);

        if ($altStartUtc->isPast()) {
            return $this->fail('Suggested alternative time cannot be in the past.', 422);
        }

        $suggested = DB::transaction(function () use ($reschedulingRequest, $altStartUtc, $altEndUtc, $validated, $user) {
            $lockedReq = ReschedulingRequest::whereKey($reschedulingRequest->id)->lockForUpdate()->firstOrFail();
            if ($lockedReq->status !== 'pending_admin') {
                return false;
            }
            $lockedReq->update([
                'status' => 'admin_suggested_alternative',
                'admin_suggested_start_utc' => $altStartUtc,
                'admin_suggested_end_utc' => $altEndUtc,
                'admin_response_notes' => $validated['admin_notes'],
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);

            AuditService::log('reschedule_alternative_suggested', $lockedReq, null, [
                'meeting_id' => $lockedReq->meeting_id,
                'suggested_by' => $user->name,
                'suggested_start_utc' => $altStartUtc->toIso8601String(),
                'notes' => $validated['admin_notes'],
            ], $user);

            return true;
        });

        if (!$suggested) {
            return $this->fail('This rescheduling request has already been processed.', 422);
        }

        $reschedulingRequest->refresh();
        $this->notificationService->notifyRescheduleDecision($reschedulingRequest, 'alternative_suggested', $user, $validated['admin_notes']);

        return $this->ok($reschedulingRequest, 'Alternative time suggested to Booker.');
    }

    public function respondAlternative(Request $request, ReschedulingRequest $reschedulingRequest): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin() && (int) $reschedulingRequest->requested_by !== (int) $user->id) {
            return $this->fail('Forbidden.', 403);
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:accept,decline'],
        ]);

        if ($reschedulingRequest->status !== 'admin_suggested_alternative' || !$reschedulingRequest->admin_suggested_start_utc || !$reschedulingRequest->admin_suggested_end_utc) {
            return $this->fail('No active alternative time suggestion is pending for this request.', 422);
        }

        $meeting = $reschedulingRequest->meeting;

        if ($validated['decision'] === 'accept') {
            if ($reschedulingRequest->admin_suggested_start_utc->isPast()) {
                return $this->fail('The suggested alternative time is already in the past.', 422);
            }

            $acceptError = DB::transaction(function () use ($reschedulingRequest, $meeting, $user) {
                $lockedReq = ReschedulingRequest::whereKey($reschedulingRequest->id)->lockForUpdate()->firstOrFail();
                if ($lockedReq->status !== 'admin_suggested_alternative' || !$lockedReq->admin_suggested_start_utc) {
                    return 'This alternative suggestion is no longer pending.';
                }

                $assignee = $meeting->closer ?: $meeting->salesHead;
                if ($assignee) {
                    User::whereKey($assignee->id)->lockForUpdate()->first();
                    $conflictMsg = $this->availabilityService->hasHardSchedulingConflict($assignee, $lockedReq->admin_suggested_start_utc, $lockedReq->admin_suggested_end_utc, $meeting->id);
                    if ($conflictMsg !== null) {
                        return 'Cannot accept: ' . $conflictMsg;
                    }
                }

                $this->notificationService->cancelMeetingReminders($meeting);

                $meeting->update([
                    'scheduled_start_utc' => $lockedReq->admin_suggested_start_utc,
                    'scheduled_end_utc' => $lockedReq->admin_suggested_end_utc,
                    'status' => 'confirmed',
                ]);

                $lockedReq->update(['status' => 'booker_accepted_alternative']);

                AuditService::log('reschedule_alternative_accepted', $lockedReq, null, null, $user);

                return null;
            });

            if ($acceptError) {
                return $this->fail($acceptError, 422);
            }

            $meeting->refresh();
            $reschedulingRequest->refresh();

            $this->zoomService->createMeeting($meeting);
            $this->googleCalendarService->syncMeeting($meeting);
            $this->clickUpService->dispatchEvent('meeting_rescheduled', $meeting, [
                'notes' => 'Alternative time accepted by Booker.',
            ]);
            $this->notificationService->scheduleMeetingReminders($meeting);
            $this->notificationService->notifyRescheduleDecision($reschedulingRequest, 'alternative_accepted', $user);

            return $this->ok($reschedulingRequest->load('meeting'), 'Alternative time accepted. Meeting confirmed.');
        }

        $declined = DB::transaction(function () use ($reschedulingRequest, $user) {
            $lockedReq = ReschedulingRequest::whereKey($reschedulingRequest->id)->lockForUpdate()->firstOrFail();
            if ($lockedReq->status !== 'admin_suggested_alternative') {
                return false;
            }
            $lockedReq->update(['status' => 'booker_declined_alternative']);

            AuditService::log('reschedule_alternative_declined', $lockedReq, null, [
                'meeting_id' => $lockedReq->meeting_id,
                'declined_by' => $user->name,
            ], $user);

            return true;
        });

        if (!$declined) {
            return $this->fail('This alternative suggestion is no longer pending.', 422);
        }

        $reschedulingRequest->refresh();
        $this->notificationService->notifyRescheduleDecision($reschedulingRequest, 'alternative_declined', $user);

        return $this->ok($reschedulingRequest, 'Alternative time declined. Original meeting remains active.');
    }
}
