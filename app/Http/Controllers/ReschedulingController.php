<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\ReschedulingRequest;
use App\Models\SystemSetting;
use App\Services\AuditService;
use App\Services\ClickUpService;
use App\Services\CloserAvailabilityService;
use App\Services\GoogleCalendarService;
use App\Services\NotificationService;
use App\Services\ZoomService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReschedulingController extends Controller
{
    public function __construct(
        protected CloserAvailabilityService $availabilityService,
        protected ZoomService $zoomService,
        protected GoogleCalendarService $googleCalendarService,
        protected ClickUpService $clickUpService,
        protected NotificationService $notificationService
    ) {}

    public function index(): View
    {
        $user = Auth::user();

        $query = ReschedulingRequest::with(['meeting.lead', 'meeting.closer', 'requestedBy', 'reviewedByUser']);

        if ($user->isBooker()) {
            $query->where('requested_by', $user->id);
        } elseif ($user->isCloser()) {
            $query->whereHas('meeting', fn($q) => $q->where('closer_id', $user->id));
        }

        $requests = $query->orderBy('created_at', 'desc')->paginate(15);
        return view('rescheduling.index', compact('requests'));
    }

    public function create(Meeting $meeting): View
    {
        $user = Auth::user();
        if ($user->isBooker() && $meeting->booked_by_id !== $user->id) {
            abort(403);
        }

        $timezones = \DateTimeZone::listIdentifiers();
        return view('rescheduling.create', compact('meeting', 'timezones'));
    }

    public function store(Request $request, Meeting $meeting): RedirectResponse
    {
        $user = Auth::user();
        if ($user->isBooker() && $meeting->booked_by_id !== $user->id) {
            abort(403);
        }

        if (in_array($meeting->status, ['cancelled', 'completed'], true)) {
            return back()->withErrors(['reason' => 'Completed or cancelled meetings cannot be rescheduled.']);
        }

        $validated = $request->validate([
            'new_date' => ['required', 'date_format:Y-m-d'],
            'new_time' => ['required', 'date_format:H:i'],
            'client_timezone' => ['required', 'string', 'timezone:all'],
            'reason' => ['required', 'string', 'min:5'],
        ]);

        $duration = $meeting->duration_minutes ?? (int)SystemSetting::get('default_meeting_duration', '60');
        $clientTime = Carbon::parse($validated['new_date'] . ' ' . $validated['new_time'], $validated['client_timezone']);
        $startUtc = $clientTime->copy()->setTimezone('UTC');
        $endUtc = $startUtc->copy()->addMinutes($duration);

        if ($startUtc->isPast()) {
            return back()->withInput()->withErrors(['new_time' => 'Requested new time cannot be in the past.']);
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

        app(\App\Services\GamificationService::class)->recordEvent(
            $user,
            'meeting_rescheduled',
            "meeting_rescheduled:{$rescheduleRequest->id}",
            "Requested reschedule for meeting with " . ($meeting->lead?->business_name ?? 'Prospect'),
            [
                'subject_type' => ReschedulingRequest::class,
                'subject_id' => $rescheduleRequest->id,
                'lead_id' => $meeting->lead_id,
            ],
            null,
            false
        );

        return redirect()->route('meetings.show', $meeting->id)
            ->with('success', 'Rescheduling request submitted to Admin for approval. The current meeting remains active until confirmed.');
    }

    public function show(ReschedulingRequest $reschedulingRequest): View
    {
        $user = Auth::user();
        if ($user->isBooker() && (int) $reschedulingRequest->requested_by !== (int) $user->id) {
            abort(403);
        }
        if ($user->isCloser() && (int) ($reschedulingRequest->meeting?->closer_id ?? 0) !== (int) $user->id) {
            abort(403);
        }

        $reschedulingRequest->load(['meeting.lead', 'meeting.closer', 'requestedBy', 'reviewedByUser']);
        $timezones = \DateTimeZone::listIdentifiers();

        return view('rescheduling.show', compact('reschedulingRequest', 'timezones'));
    }

    /**
     * Admin reviews rescheduling request: Approve, Decline, or Suggest Alternative
     */
    public function review(Request $request, ReschedulingRequest $reschedulingRequest): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403, 'Only Admin / Sales Head can review rescheduling requests.');
        }

        $validated = $request->validate([
            'action' => ['required', 'in:approve,decline,suggest_alternative'],
            'admin_notes' => ['required_if:action,decline,suggest_alternative', 'nullable', 'string'],
            'alt_date' => ['required_if:action,suggest_alternative', 'nullable', 'date_format:Y-m-d'],
            'alt_time' => ['required_if:action,suggest_alternative', 'nullable', 'date_format:H:i'],
            'alt_timezone' => ['required_if:action,suggest_alternative', 'nullable', 'string', 'timezone:all'],
        ]);

        if ($reschedulingRequest->status !== 'pending_admin') {
            return redirect()->route('rescheduling.show', $reschedulingRequest->id)
                ->withErrors(['action' => 'This rescheduling request has already been processed.']);
        }

        $action = $validated['action'];
        $meeting = $reschedulingRequest->meeting;

        if ($action === 'approve') {
            if ($reschedulingRequest->requested_start_utc && $reschedulingRequest->requested_start_utc->isPast()) {
                return back()->withErrors(['action' => 'Cannot approve: the requested new time is now in the past.']);
            }

            $approvalError = DB::transaction(function () use ($reschedulingRequest, $meeting, $user) {
                $lockedReq = ReschedulingRequest::whereKey($reschedulingRequest->id)->lockForUpdate()->firstOrFail();
                if ($lockedReq->status !== 'pending_admin') {
                    return 'This rescheduling request has already been processed.';
                }

                $assignee = $meeting->closer ?: $meeting->salesHead;
                if ($assignee) {
                    \App\Models\User::whereKey($assignee->id)->lockForUpdate()->first();
                    $conflictMsg = $this->availabilityService->hasHardSchedulingConflict($assignee, $lockedReq->requested_start_utc, $lockedReq->requested_end_utc, $meeting->id);
                    if ($conflictMsg !== null) {
                        return 'Cannot approve: ' . $conflictMsg;
                    }
                }

                // Cancel old reminders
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
                return back()->withErrors(['action' => $approvalError]);
            }

            $meeting->refresh();
            $reschedulingRequest->refresh();

            // Resync Zoom, Google Calendar, ClickUp, and schedule new reminders
            $this->zoomService->createMeeting($meeting);
            $this->googleCalendarService->syncMeeting($meeting);
            $this->clickUpService->dispatchEvent('meeting_rescheduled', $meeting, [
                'notes' => 'Rescheduled & approved by Admin. Reason: ' . $reschedulingRequest->reason,
            ]);
            $this->notificationService->scheduleMeetingReminders($meeting);

            // Notify Booker and Closer
            $this->notificationService->notifyRescheduleDecision($reschedulingRequest, 'approved', $user);

            return redirect()->route('rescheduling.show', $reschedulingRequest->id)->with('success', 'Rescheduling request approved. Meeting updated.');
        } elseif ($action === 'decline') {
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
                return back()->withErrors(['action' => 'This rescheduling request has already been processed.']);
            }

            $reschedulingRequest->refresh();
            $this->notificationService->notifyRescheduleDecision($reschedulingRequest, 'declined', $user, $validated['admin_notes']);

            return redirect()->route('rescheduling.show', $reschedulingRequest->id)->with('info', 'Rescheduling request declined.');
        } else {
            // Suggest Alternative
            $duration = $meeting->duration_minutes ?? 60;
            $altClientTime = Carbon::parse($validated['alt_date'] . ' ' . $validated['alt_time'], $validated['alt_timezone']);
            $altStartUtc = $altClientTime->copy()->setTimezone('UTC');
            $altEndUtc = $altStartUtc->copy()->addMinutes($duration);

            if ($altStartUtc->isPast()) {
                return back()->withErrors(['alt_time' => 'Suggested alternative time cannot be in the past.']);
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
                return back()->withErrors(['action' => 'This rescheduling request has already been processed.']);
            }

            $reschedulingRequest->refresh();
            $this->notificationService->notifyRescheduleDecision($reschedulingRequest, 'alternative_suggested', $user, $validated['admin_notes']);

            return redirect()->route('rescheduling.show', $reschedulingRequest->id)->with('info', 'Alternative time suggested to Booker.');
        }
    }

    /**
     * Booker (or Admin) responds to Admin's suggested alternative
     */
    public function respondAlternative(Request $request, ReschedulingRequest $reschedulingRequest): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (int) $reschedulingRequest->requested_by !== (int) $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:accept,decline'],
        ]);

        if ($reschedulingRequest->status !== 'admin_suggested_alternative' || !$reschedulingRequest->admin_suggested_start_utc || !$reschedulingRequest->admin_suggested_end_utc) {
            return back()->withErrors(['decision' => 'No active alternative time suggestion is pending for this request.']);
        }

        $meeting = $reschedulingRequest->meeting;

        if ($validated['decision'] === 'accept') {
            if ($reschedulingRequest->admin_suggested_start_utc->isPast()) {
                return back()->withErrors(['decision' => 'The suggested alternative time is already in the past.']);
            }

            $acceptError = DB::transaction(function () use ($reschedulingRequest, $meeting, $user) {
                $lockedReq = ReschedulingRequest::whereKey($reschedulingRequest->id)->lockForUpdate()->firstOrFail();
                if ($lockedReq->status !== 'admin_suggested_alternative' || !$lockedReq->admin_suggested_start_utc) {
                    return 'This alternative suggestion is no longer pending.';
                }

                $assignee = $meeting->closer ?: $meeting->salesHead;
                if ($assignee) {
                    \App\Models\User::whereKey($assignee->id)->lockForUpdate()->first();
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
                return back()->withErrors(['decision' => $acceptError]);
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

            return redirect()->route('meetings.show', $meeting->id)->with('success', 'Alternative time accepted. Meeting confirmed.');
        } else {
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
                return back()->withErrors(['decision' => 'This alternative suggestion is no longer pending.']);
            }

            $reschedulingRequest->refresh();
            $this->notificationService->notifyRescheduleDecision($reschedulingRequest, 'alternative_declined', $user);
            return redirect()->route('meetings.show', $meeting->id)->with('info', 'Alternative time declined. Original meeting remains active.');
        }
    }
}
