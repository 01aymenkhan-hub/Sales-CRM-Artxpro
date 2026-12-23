<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\CallingBoardColumn;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\MeetingOutcome;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AchievementService;
use App\Services\AlreadyClientService;
use App\Services\AuditService;
use App\Services\ClickUpService;
use App\Services\CloserAvailabilityService;
use App\Services\DncService;
use App\Services\GamificationService;
use App\Services\GoogleCalendarService;
use App\Services\NotificationService;
use App\Services\NotInterestedService;
use App\Services\ZoomService;
use App\Support\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MeetingController extends ApiController
{
    public function __construct(
        protected CloserAvailabilityService $availabilityService,
        protected ZoomService $zoomService,
        protected GoogleCalendarService $googleCalendarService,
        protected ClickUpService $clickUpService,
        protected NotificationService $notificationService,
        protected NotInterestedService $notInterestedService,
        protected AchievementService $achievementService,
        protected DncService $dncService,
        protected AlreadyClientService $alreadyClientService
    ) {}

    /**
     * List role-scoped meetings with qualification summary and Zoom RBAC protection.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();

        $query = Meeting::with(['lead', 'closer', 'bookedBy', 'salesHead', 'attendance', 'outcome']);

        if ($user->isBooker()) {
            $query->where('booked_by_id', $user->id);
        } elseif ($user->isCloser()) {
            $query->where('closer_id', $user->id);
        }

        $qualificationSummary = [
            'total' => (clone $query)->count(),
            'pending_review' => (clone $query)->where('status', '!=', 'cancelled')->where('qualification_status', Meeting::QUALIFICATION_PENDING_REVIEW)->count(),
            'qualified' => (clone $query)->where('status', '!=', 'cancelled')->where('qualification_status', Meeting::QUALIFICATION_QUALIFIED)->count(),
            'pending_admin' => (clone $query)->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFICATION_PENDING)->count(),
            'disqualified' => (clone $query)->where('qualification_status', Meeting::QUALIFICATION_DISQUALIFIED)->count(),
        ];

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('qualification_status')) {
            $query->where('qualification_status', $request->input('qualification_status'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->whereHas('lead', function ($q) use ($search) {
                $q->where('business_name', 'LIKE', "%{$search}%")
                    ->orWhere('client_name', 'LIKE', "%{$search}%")
                    ->orWhere('phone', 'LIKE', "%{$search}%");
            });
        }

        $perPage = min(100, max(5, (int) $request->integer('per_page', 15)));
        $meetings = $query->orderBy('scheduled_start_utc', 'desc')->paginate($perPage);

        return $this->paginated(
            $meetings,
            fn(Meeting $m) => $this->serializeMeeting($m, $user),
            'Meetings retrieved.',
            ['qualification_summary' => $qualificationSummary]
        );
    }

    /**
     * Check live Closer + Sales Head fallback availability for a date/time/timezone slot.
     */
    public function checkAvailability(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'meeting_date' => ['required', 'date_format:Y-m-d'],
            'meeting_time' => ['required', 'date_format:H:i'],
            'client_timezone' => ['required', 'string', 'timezone:all'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:240'],
        ]);

        $clientTz = $validated['client_timezone'];
        $duration = $validated['duration_minutes'] ?? (int) SystemSetting::get('default_meeting_duration', '60');
        $viewerTz = $this->currentUser()->timezone ?: 'UTC';

        try {
            $clientTime = Carbon::parse($validated['meeting_date'] . ' ' . $validated['meeting_time'], $clientTz);
            $startUtc = $clientTime->copy()->setTimezone('UTC');
            $endUtc = $startUtc->copy()->addMinutes($duration);

            if ($startUtc->isPast()) {
                return $this->ok([
                    'is_past' => true,
                    'closers' => [],
                    'all_closers' => [],
                    'available_count' => 0,
                    'unavailable_count' => 0,
                    'fallback_to_sales_head' => false,
                    'sales_head_available' => false,
                    'sales_head' => null,
                    'viewer_timezone' => $viewerTz,
                    'viewer_timezone_label' => TimezoneHelper::friendlyName($viewerTz),
                    'viewer_slot_label' => TimezoneHelper::formatRange($startUtc, $endUtc, $viewerTz, true),
                ], 'Meeting date and time cannot be in the past.');
            }

            $allClosers = $this->availabilityService->getAllClosersWithAvailability($startUtc, $duration, $clientTz, $viewerTz);
            $availableClosers = $allClosers->filter(fn($c) => $c['available'])->values();
            $unavailableCount = $allClosers->count() - $availableClosers->count();

            $fallbackToSalesHead = $availableClosers->count() === 0;
            $salesHeadAvailable = false;
            $salesHeadPayload = null;
            $fallbackMessage = null;

            if ($fallbackToSalesHead) {
                $salesHead = $this->availabilityService->getActiveSalesHead();
                if ($salesHead) {
                    $shEval = $this->availabilityService->evaluateSalesHead($salesHead, $startUtc, $endUtc);
                    $shTz = $salesHead->timezone ?: 'UTC';
                    $shLocalStart = $startUtc->copy()->setTimezone($shTz);
                    $shLocalEnd = $endUtc->copy()->setTimezone($shTz);
                    $salesHeadAvailable = (bool) $shEval['available'];
                    $salesHeadPayload = [
                        'id' => $salesHead->id,
                        'name' => $salesHead->name,
                        'timezone' => $shTz,
                        'local_start_time' => $shLocalStart->format('g:i A'),
                        'local_end_time' => $shLocalEnd->format('g:i A'),
                        'local_tz_abbr' => $shLocalStart->format('T'),
                        'reason_code' => $shEval['reason_code'],
                        'reason' => $shEval['reason_label'],
                    ];
                    $fallbackMessage = $salesHeadAvailable
                        ? 'No Closer is available at this time. This meeting will be assigned to the Sales Head.'
                        : 'No Closer is available and the Sales Head is also unavailable for this slot (' . $shEval['reason_label'] . '). Please select another time slot.';
                } else {
                    $fallbackMessage = 'No Closer is available and no active Sales Head is configured for fallback assignment. Please select another time slot.';
                }
            }

            return $this->ok([
                'is_past' => false,
                'start_utc' => $startUtc->toIso8601String(),
                'end_utc' => $endUtc->toIso8601String(),
                'duration_minutes' => $duration,
                'viewer_timezone' => $viewerTz,
                'viewer_timezone_label' => TimezoneHelper::friendlyName($viewerTz),
                'viewer_slot_label' => TimezoneHelper::formatRange($startUtc, $endUtc, $viewerTz, true),
                'client_slot_label' => TimezoneHelper::formatRange($startUtc, $endUtc, $clientTz, true),
                'available_count' => $availableClosers->count(),
                'unavailable_count' => $unavailableCount,
                'closers' => $availableClosers,
                'all_closers' => $allClosers,
                'fallback_to_sales_head' => $fallbackToSalesHead,
                'sales_head_available' => $salesHeadAvailable,
                'sales_head' => $salesHeadPayload,
                'fallback_message' => $fallbackMessage,
            ]);
        } catch (\Throwable $e) {
            return $this->fail('Unable to verify closer availability for the selected date and timezone.', 422);
        }
    }

    /**
     * Book a first consultation meeting (Booker or Admin).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if ($user->isCloser()) {
            return $this->fail('First meetings must be booked by a Meeting Booker or Admin.', 403);
        }

        $validated = $request->validate([
            'lead_id' => ['required', 'exists:leads,id'],
            'closer_id' => ['nullable', 'exists:users,id'],
            'assign_sales_head' => ['nullable', 'boolean'],
            'meeting_date' => ['required', 'date_format:Y-m-d'],
            'meeting_time' => ['required', 'date_format:H:i'],
            'client_timezone' => ['required', 'string', 'timezone:all'],
            'agenda' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $lead = Lead::findOrFail($validated['lead_id']);
        if (!$user->canAccessLead($lead)) {
            return $this->fail('Unauthorized access to this lead.', 403);
        }

        if ($lead->isDnc() || $this->dncService->findDncMatch($lead->phone_normalized ?: $lead->phone, $lead->email, $lead->website)) {
            return $this->fail('Cannot book meeting: Client is in Global DNC Registry.', 422, ['lead_id' => ['In DNC registry.']]);
        }
        if ($lead->isAlreadyClient() || $this->alreadyClientService->findAlreadyClientMatch($lead->phone_normalized ?: $lead->phone, $lead->email, $lead->website)) {
            return $this->fail('Cannot book meeting: Client has already purchased a deal.', 422, ['lead_id' => ['Already an active client.']]);
        }
        if ($lead->isUnderNotInterestedRestriction()) {
            return $this->fail('Cannot book meeting: Client is currently restricted under Not Interested.', 422, ['lead_id' => ['Under Not Interested restriction.']]);
        }

        $duration = (int) SystemSetting::get('default_meeting_duration', '60');
        $clientTime = Carbon::parse($validated['meeting_date'] . ' ' . $validated['meeting_time'], $validated['client_timezone']);
        $startUtc = $clientTime->copy()->setTimezone('UTC');
        $endUtc = $startUtc->copy()->addMinutes($duration);

        if ($startUtc->isPast()) {
            return $this->fail('Meeting date and time cannot be in the past.', 422, ['meeting_time' => ['Must be in the future.']]);
        }

        $salesHead = $this->availabilityService->getActiveSalesHead();
        $bookMeetingColumn = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_BOOK_MEETING);

        $closer = null;
        if (!empty($validated['closer_id'])) {
            $closer = User::with('role')->findOrFail($validated['closer_id']);
            if (!$closer->isCloser() || $closer->status !== 'active') {
                return $this->fail('Selected user must be an active Closer.', 422, ['closer_id' => ['Invalid closer.']]);
            }
        }

        $bookingError = null;
        $bookingErrorField = 'closer_id';

        $meeting = DB::transaction(function () use (
            $lead, $user, &$closer, $salesHead, $startUtc, $endUtc, $duration, $validated, $bookMeetingColumn, &$bookingError, &$bookingErrorField
        ) {
            $lockedLead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();

            if ($closer !== null) {
                User::whereKey($closer->id)->lockForUpdate()->first();

                if (!$this->availabilityService->isCloserAvailable($closer, $startUtc, $endUtc)) {
                    $bookingErrorField = 'closer_id';
                    $bookingError = 'Selected Closer is not available during this time slot. Please select another time or Closer.';
                    return null;
                }

                $initialQualification = $user->isBooker()
                    ? Meeting::QUALIFICATION_PENDING_REVIEW
                    : Meeting::QUALIFICATION_QUALIFIED;

                $meeting = Meeting::create([
                    'lead_id' => $lockedLead->id,
                    'booked_by_id' => $user->id,
                    'closer_id' => $closer->id,
                    'sales_head_id' => $salesHead?->id,
                    'assigned_to_sales_head' => false,
                    'title' => 'First Consultation with ' . $lockedLead->business_name,
                    'agenda' => $validated['agenda'] ?? 'First discovery and sales consultation',
                    'notes' => $validated['notes'] ?? null,
                    'scheduled_start_utc' => $startUtc,
                    'scheduled_end_utc' => $endUtc,
                    'duration_minutes' => $duration,
                    'client_timezone' => $validated['client_timezone'],
                    'closer_timezone' => $closer->timezone ?: 'UTC',
                    'status' => 'confirmed',
                    'qualification_status' => $initialQualification,
                    'is_first_meeting' => true,
                ]);

                $leadUpdates = [
                    'assigned_closer_id' => $closer->id,
                    'status' => 'meeting_scheduled',
                    'next_follow_up_date' => $startUtc,
                    'last_contact_date' => now(),
                ];
                if ($bookMeetingColumn) {
                    $leadUpdates['calling_column_id'] = $bookMeetingColumn->id;
                    $leadUpdates['calling_status_updated_at'] = now();
                }
                $lockedLead->update($leadUpdates);

                MeetingAttendance::create([
                    'meeting_id' => $meeting->id,
                    'overall_status' => 'pending',
                    'closer_attended' => false,
                    'sales_head_attended' => false,
                    'client_attended' => false,
                    'recorded_by' => $user->id,
                ]);

                AuditService::log('meeting_booked', $meeting, null, [
                    'business_name' => $lockedLead->business_name,
                    'booked_by' => $user->name,
                    'closer' => $closer->name,
                    'assigned_to_sales_head' => false,
                    'start_utc' => $startUtc->toIso8601String(),
                ], $user);

                return $meeting;
            }

            $availableClosers = $this->availabilityService->getAvailableClosers($startUtc, $duration, $validated['client_timezone']);
            if ($availableClosers->count() > 0) {
                $bookingErrorField = 'closer_id';
                $bookingError = 'An eligible Closer is available for this slot. Please select an available Closer.';
                return null;
            }

            if (!$salesHead) {
                $bookingErrorField = 'meeting_time';
                $bookingError = 'No Closer is available and no active Sales Head is configured. Please select another slot.';
                return null;
            }

            User::whereKey($salesHead->id)->lockForUpdate()->first();
            $shEval = $this->availabilityService->evaluateSalesHead($salesHead, $startUtc, $endUtc);
            if (!$shEval['available']) {
                $bookingErrorField = 'meeting_time';
                $bookingError = 'Conflict: No Closer is available and the Sales Head is also unavailable for this slot (' . $shEval['reason_label'] . '). Please select another time slot.';
                return null;
            }

            $initialQualification = $user->isBooker()
                ? Meeting::QUALIFICATION_PENDING_REVIEW
                : Meeting::QUALIFICATION_QUALIFIED;

            $meeting = Meeting::create([
                'lead_id' => $lockedLead->id,
                'booked_by_id' => $user->id,
                'closer_id' => null,
                'sales_head_id' => $salesHead->id,
                'assigned_to_sales_head' => true,
                'title' => 'First Consultation with ' . $lockedLead->business_name,
                'agenda' => $validated['agenda'] ?? 'First discovery and sales consultation',
                'notes' => $validated['notes'] ?? null,
                'scheduled_start_utc' => $startUtc,
                'scheduled_end_utc' => $endUtc,
                'duration_minutes' => $duration,
                'client_timezone' => $validated['client_timezone'],
                'closer_timezone' => $salesHead->timezone ?: 'UTC',
                'status' => 'confirmed',
                'qualification_status' => $initialQualification,
                'is_first_meeting' => true,
            ]);

            $leadUpdates = [
                'status' => 'meeting_scheduled',
                'next_follow_up_date' => $startUtc,
                'last_contact_date' => now(),
            ];
            if ($bookMeetingColumn) {
                $leadUpdates['calling_column_id'] = $bookMeetingColumn->id;
                $leadUpdates['calling_status_updated_at'] = now();
            }
            $lockedLead->update($leadUpdates);

            MeetingAttendance::create([
                'meeting_id' => $meeting->id,
                'overall_status' => 'pending',
                'closer_attended' => false,
                'sales_head_attended' => false,
                'client_attended' => false,
                'recorded_by' => $user->id,
            ]);

            AuditService::log('meeting_booked', $meeting, null, [
                'business_name' => $lockedLead->business_name,
                'booked_by' => $user->name,
                'closer' => null,
                'sales_head' => $salesHead->name,
                'assigned_to_sales_head' => true,
                'start_utc' => $startUtc->toIso8601String(),
            ], $user);

            return $meeting;
        });

        if (!$meeting) {
            return $this->fail($bookingError ?: 'Selected time slot is unavailable.', 422, [
                $bookingErrorField => [$bookingError ?: 'Time slot unavailable.'],
            ]);
        }

        $this->zoomService->createMeeting($meeting);
        $this->googleCalendarService->syncMeeting($meeting);
        $this->clickUpService->dispatchEvent('first_meeting_booked', $meeting);
        $this->notificationService->notifyMeetingScheduled($meeting);
        $this->achievementService->evaluateUser($user);
        app(GamificationService::class)->recordEvent(
            $user,
            'meeting_booked',
            "meeting_booked:{$meeting->id}",
            'Booked first meeting with ' . ($meeting->lead?->business_name ?? 'Prospect'),
            [
                'subject_type' => Meeting::class,
                'subject_id' => $meeting->id,
                'lead_id' => $meeting->lead_id,
                'metadata' => ['assigned_to_sales_head' => (bool) $meeting->assigned_to_sales_head],
            ]
        );

        $meeting->refresh()->load(['lead', 'closer', 'bookedBy', 'salesHead', 'attendance', 'outcome']);
        $assigneeLabel = $meeting->assigned_to_sales_head
            ? ('Sales Head (' . ($salesHead?->name ?? 'Sales Head') . ')')
            : ('Closer ' . ($closer?->name ?? 'Assigned Closer'));

        return $this->created([
            'meeting' => $this->serializeMeeting($meeting, $user),
            'calling_column_id' => $bookMeetingColumn?->id,
            'is_locked_book_meeting' => true,
        ], 'Meeting successfully booked and assigned to ' . $assigneeLabel . '.');
    }

    /**
     * Full meeting detail endpoint (strictly omits Zoom join link from unauthorized Bookers/Closers).
     */
    public function show(Meeting $meeting): JsonResponse
    {
        $user = $this->currentUser();
        if ($user->isBooker() && (int) $meeting->booked_by_id !== (int) $user->id) {
            return $this->fail('Unauthorized.', 403);
        }
        if ($user->isCloser() && (int) $meeting->closer_id !== (int) $user->id) {
            return $this->fail('Unauthorized.', 403);
        }

        $meeting->load([
            'lead.additionalPhones',
            'lead.contactActivities.user',
            'lead.documents',
            'closer',
            'bookedBy',
            'salesHead',
            'attendance',
            'outcome',
            'reschedulingRequests.requestedBy',
            'qualificationReviewedByUser',
            'disqualificationRequestedByUser',
            'qualificationAdminByUser',
        ]);

        return $this->ok([
            'meeting' => $this->serializeMeeting($meeting, $user),
            'rescheduling_requests' => $meeting->reschedulingRequests,
            'qualification_history' => [
                'qualification_status' => $meeting->qualification_status,
                'qualification_label' => $meeting->qualification_label,
                'reviewed_by' => $meeting->qualificationReviewedByUser?->name,
                'reviewed_at' => $meeting->qualification_reviewed_at?->toIso8601String(),
                'disqualification_reason' => $meeting->disqualification_reason,
                'disqualification_requested_by' => $meeting->disqualificationRequestedByUser?->name,
                'disqualification_requested_at' => $meeting->disqualification_requested_at?->toIso8601String(),
                'admin_decision' => $meeting->qualification_admin_decision,
                'admin_notes' => $meeting->qualification_admin_notes,
                'admin_by' => $meeting->qualificationAdminByUser?->name,
                'admin_at' => $meeting->qualification_admin_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Return Zoom join URL strictly to assigned Closer or Sales Head/Admin (never Booker).
     */
    public function joinInfo(Meeting $meeting): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->canJoinMeeting($meeting)) {
            return $this->fail('Meeting join access is restricted to the assigned Closer and authorized Sales Head.', 403);
        }

        $joinUrl = trim((string) $meeting->zoom_join_url);
        if ($joinUrl === '' || (!str_starts_with($joinUrl, 'https://') && !str_starts_with($joinUrl, 'http://'))) {
            return $this->fail('Zoom meeting join link has not been provisioned yet.', 404);
        }

        AuditService::log('meeting_join_accessed', $meeting, null, [
            'user_id' => $user->id,
            'role' => $user->role?->name,
        ], $user);

        return $this->ok([
            'meeting_id' => $meeting->id,
            'zoom_join_url' => $joinUrl,
            'zoom_meeting_id' => $meeting->zoom_meeting_id,
        ]);
    }

    /**
     * Cancel a confirmed meeting while keeping the lead in Book Meeting.
     */
    public function cancel(Request $request, Meeting $meeting): JsonResponse
    {
        $user = $this->currentUser();
        $canCancel = $user->isAdmin()
            || ($user->isBooker() && (int) $meeting->booked_by_id === (int) $user->id)
            || ($user->isCloser() && $meeting->closer_id !== null && (int) $meeting->closer_id === (int) $user->id);

        if (!$canCancel) {
            return $this->fail('Unauthorized to cancel this meeting.', 403);
        }

        if ($meeting->status !== 'confirmed') {
            return $this->fail('Only confirmed meetings can be cancelled (current status: ' . ucfirst($meeting->status) . ').', 422);
        }

        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $reason = trim($validated['cancellation_reason']);

        DB::transaction(function () use ($meeting, $user, $reason) {
            $meeting->update([
                'status' => 'cancelled',
                'cancellation_reason' => $reason,
                'cancelled_by' => $user->id,
            ]);

            MeetingAttendance::updateOrCreate(
                ['meeting_id' => $meeting->id],
                [
                    'overall_status' => 'cancelled',
                    'recorded_by' => $user->id,
                    'notes' => 'Cancelled: ' . $reason,
                ]
            );

            $this->notificationService->cancelMeetingReminders($meeting);

            if ($meeting->lead) {
                $meeting->lead->contactActivities()->create([
                    'user_id' => $user->id,
                    'activity_type' => 'status_change',
                    'outcome' => 'meeting_cancelled',
                    'notes' => "Meeting \"{$meeting->title}\" cancelled by {$user->name}. Reason: {$reason}",
                    'contact_date' => now(),
                ]);
            }

            AuditService::log('meeting_cancelled', $meeting, null, [
                'reason' => $reason,
                'cancelled_by' => $user->name,
                'lead_id' => $meeting->lead_id,
            ], $user);
        });

        $meeting->refresh()->load(['lead', 'closer', 'bookedBy', 'salesHead']);
        $this->notificationService->notifyMeetingCancelled($meeting, $user, $reason);

        app(GamificationService::class)->recordEvent(
            $user,
            'meeting_cancelled',
            "meeting_cancelled:{$meeting->id}",
            'Cancelled meeting with ' . ($meeting->lead?->business_name ?? 'Prospect'),
            [
                'subject_type' => Meeting::class,
                'subject_id' => $meeting->id,
                'lead_id' => $meeting->lead_id,
            ],
            null,
            false
        );

        return $this->ok($this->serializeMeeting($meeting, $user), 'Meeting cancelled. The lead remains in Book Meeting.');
    }

    /**
     * Assigned Closer or Admin records meeting attendance & sales outcome.
     */
    public function recordOutcome(Request $request, Meeting $meeting): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isCloser() && !$user->isAdmin()) {
            return $this->fail('Only the assigned Closer or Admin can record meeting outcomes.', 403);
        }

        if ($user->isCloser() && (int) $meeting->closer_id !== (int) $user->id) {
            return $this->fail('Unauthorized: Only the assigned Closer or Admin can record outcomes for this meeting.', 403);
        }

        if ($meeting->status === 'cancelled' && !$user->isAdmin()) {
            return $this->fail('Cannot record an outcome for a cancelled meeting.', 422);
        }

        $validated = $request->validate([
            'attendance_status' => ['required', 'in:meeting_held,client_no_show,closer_did_not_join,sales_head_did_not_join,rescheduled,cancelled'],
            'closer_attended' => ['nullable', 'boolean'],
            'sales_head_attended' => ['nullable', 'boolean'],
            'client_attended' => ['nullable', 'boolean'],
            'attendance_notes' => ['nullable', 'string'],

            'outcome' => ['required', 'in:interested,not_interested,follow_up_required,demo_requested,proposal_requested,negotiation,deal_won,deal_lost,client_no_show,client_requested_reschedule'],
            'outcome_notes' => ['required', 'string'],
            'client_feedback' => ['nullable', 'string'],
            'next_action' => ['nullable', 'string', 'max:255'],
            'next_follow_up_at' => ['nullable', 'date'],
        ]);

        $createdFollowUp = null;
        DB::transaction(function () use ($meeting, $validated, $user, $request, &$createdFollowUp) {
            MeetingAttendance::updateOrCreate(
                ['meeting_id' => $meeting->id],
                [
                    'overall_status' => $validated['attendance_status'],
                    'closer_attended' => $request->boolean('closer_attended'),
                    'sales_head_attended' => $request->boolean('sales_head_attended'),
                    'client_attended' => $request->boolean('client_attended'),
                    'recorded_by' => $user->id,
                    'notes' => $validated['attendance_notes'] ?? null,
                ]
            );

            $effectiveCloserId = $meeting->closer_id ?: ($meeting->sales_head_id ?: $user->id);
            MeetingOutcome::updateOrCreate(
                ['meeting_id' => $meeting->id],
                [
                    'lead_id' => $meeting->lead_id,
                    'closer_id' => $effectiveCloserId,
                    'outcome' => $validated['outcome'],
                    'outcome_notes' => $validated['outcome_notes'],
                    'client_feedback' => $validated['client_feedback'] ?? null,
                    'next_action' => $validated['next_action'] ?? null,
                    'next_follow_up_at' => !empty($validated['next_follow_up_at']) ? Carbon::parse($validated['next_follow_up_at']) : null,
                    'recorded_at' => now(),
                ]
            );

            $newMeetingStatus = match ($validated['attendance_status']) {
                'cancelled' => 'cancelled',
                'rescheduled' => 'rescheduled',
                default => 'completed',
            };
            $meeting->update(['status' => $newMeetingStatus]);

            if (in_array($newMeetingStatus, ['cancelled', 'completed'], true)) {
                $this->notificationService->cancelMeetingReminders($meeting);
            }

            $outcome = $validated['outcome'];
            if ($newMeetingStatus !== 'cancelled' && $outcome === 'not_interested') {
                $this->notInterestedService->markNotInterested($meeting->lead, $user, $validated['outcome_notes']);
            } elseif ($newMeetingStatus !== 'cancelled' && !in_array($meeting->lead->status, ['deal_won', 'dnc'], true)) {
                $leadStatusMap = [
                    'interested' => 'interested',
                    'follow_up_required' => 'follow_up_required',
                    'demo_requested' => 'demo_requested',
                    'proposal_requested' => 'proposal_requested',
                    'negotiation' => 'negotiation',
                    'deal_won' => 'closure_pending',
                    'deal_lost' => 'deal_lost',
                    'client_no_show' => 'meeting_completed',
                    'client_requested_reschedule' => 'meeting_completed',
                ];

                $newLeadStatus = $leadStatusMap[$outcome] ?? 'meeting_completed';
                $meeting->lead->update([
                    'status' => $newLeadStatus,
                    'next_follow_up_date' => !empty($validated['next_follow_up_at']) ? Carbon::parse($validated['next_follow_up_at']) : null,
                ]);

                if (in_array($outcome, ['follow_up_required', 'demo_requested', 'proposal_requested', 'negotiation'])) {
                    $createdFollowUp = FollowUp::updateOrCreate(
                        [
                            'lead_id' => $meeting->lead_id,
                            'meeting_id' => $meeting->id,
                        ],
                        [
                            'assigned_to' => $effectiveCloserId,
                            'created_by' => $user->id,
                            'task_type' => $outcome === 'demo_requested' ? 'demo' : ($outcome === 'proposal_requested' ? 'proposal' : 'follow_up'),
                            'title' => ucfirst(str_replace('_', ' ', $outcome)) . ' for ' . $meeting->lead->business_name,
                            'description' => $validated['outcome_notes'] . (!empty($validated['next_action']) ? ' (Action: ' . $validated['next_action'] . ')' : ''),
                            'due_date' => !empty($validated['next_follow_up_at']) ? Carbon::parse($validated['next_follow_up_at']) : now()->addDays(2),
                            'status' => 'pending',
                        ]
                    );
                }
            }

            AuditService::log('meeting_outcome_recorded', $meeting, null, [
                'outcome' => $outcome,
                'attendance' => $validated['attendance_status'],
                'recorded_by' => $user->name,
            ], $user);
        });

        if ($validated['outcome'] === 'demo_requested') {
            $this->clickUpService->dispatchEvent('demo_requested', $meeting);
        } elseif ($validated['outcome'] === 'proposal_requested') {
            $this->clickUpService->dispatchEvent('proposal_requested', $meeting);
        } elseif ($createdFollowUp) {
            $this->clickUpService->dispatchEvent('sales_followup_created', $createdFollowUp);
        }

        $gamActor = ($meeting->closer && $user->isCloser()) ? $meeting->closer : ($meeting->closer ?: $user);
        if ($gamActor && $gamActor->isCloser()) {
            $gamService = app(GamificationService::class);
            $gamService->recordEvent(
                $gamActor,
                'meeting_outcome_recorded',
                "meeting_outcome:{$meeting->id}",
                'Logged outcome (' . ucwords(str_replace('_', ' ', $validated['outcome'])) . ') for ' . ($meeting->lead?->business_name ?? 'Prospect'),
                [
                    'subject_type' => Meeting::class,
                    'subject_id' => $meeting->id,
                    'lead_id' => $meeting->lead_id,
                    'metadata' => ['outcome' => $validated['outcome'], 'attendance' => $validated['attendance_status']],
                ]
            );
            if ($validated['attendance_status'] === 'meeting_held') {
                $gamService->recordEvent(
                    $gamActor,
                    'meeting_held',
                    "meeting_held:{$meeting->id}",
                    'Conducted consultation with ' . ($meeting->lead?->business_name ?? 'Prospect'),
                    [
                        'subject_type' => Meeting::class,
                        'subject_id' => $meeting->id,
                        'lead_id' => $meeting->lead_id,
                    ]
                );
            }
        }
        if ($meeting->closer) {
            $this->achievementService->evaluateUser($meeting->closer);
        }
        if ($meeting->bookedBy) {
            $this->achievementService->evaluateUser($meeting->bookedBy);
        }

        $meeting->refresh()->load(['lead', 'closer', 'bookedBy', 'salesHead', 'attendance', 'outcome']);

        return $this->ok($this->serializeMeeting($meeting, $user), 'Meeting attendance and outcome recorded successfully.');
    }

    /**
     * Closer or Admin books a follow-up meeting for an assigned lead.
     */
    public function storeFollowUp(Request $request, Lead $lead): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isCloser() && !$user->isAdmin()) {
            return $this->fail('Only Closers or Admin can schedule follow-up meetings.', 403);
        }

        if ($user->isCloser() && (int) $lead->assigned_closer_id !== (int) $user->id) {
            return $this->fail('Unauthorized: You are not assigned to this client.', 403);
        }

        if ($lead->isDnc() || $this->dncService->findDncMatch($lead->phone_normalized ?: $lead->phone, $lead->email, $lead->website)) {
            return $this->fail('Cannot book follow-up: Client is in Global DNC Registry.', 422);
        }
        if ($lead->isAlreadyClient() || $this->alreadyClientService->findAlreadyClientMatch($lead->phone_normalized ?: $lead->phone, $lead->email, $lead->website)) {
            return $this->fail('Cannot book follow-up: Client has already purchased a deal.', 422);
        }
        if ($lead->isUnderNotInterestedRestriction()) {
            return $this->fail('Cannot book follow-up: Client is currently restricted under Not Interested.', 422);
        }

        $validated = $request->validate([
            'meeting_date' => ['required', 'date_format:Y-m-d'],
            'meeting_time' => ['required', 'date_format:H:i'],
            'client_timezone' => ['required', 'string', 'timezone:all'],
            'meeting_type' => ['required', 'in:demo,proposal,negotiation,follow_up'],
            'agenda' => ['required', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $duration = (int) SystemSetting::get('default_meeting_duration', '60');
        $clientTime = Carbon::parse($validated['meeting_date'] . ' ' . $validated['meeting_time'], $validated['client_timezone']);
        $startUtc = $clientTime->copy()->setTimezone('UTC');
        $endUtc = $startUtc->copy()->addMinutes($duration);

        if ($startUtc->isPast()) {
            return $this->fail('Meeting date and time cannot be in the past.', 422);
        }

        $closer = $user->isCloser() ? $user : ($lead->assignedCloser ?? $user);
        $salesHead = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->first();

        $meeting = DB::transaction(function () use ($lead, $closer, $salesHead, $startUtc, $endUtc, $duration, $validated, $user) {
            User::whereKey($closer->id)->lockForUpdate()->first();

            if (!$this->availabilityService->isCloserAvailable($closer, $startUtc, $endUtc)) {
                return null;
            }

            $meeting = Meeting::create([
                'lead_id' => $lead->id,
                'booked_by_id' => $lead->assigned_booker_id ?? $user->id,
                'closer_id' => $closer->id,
                'sales_head_id' => $salesHead?->id,
                'title' => ucfirst($validated['meeting_type']) . ' Meeting: ' . $lead->business_name,
                'agenda' => $validated['agenda'],
                'notes' => $validated['notes'] ?? null,
                'scheduled_start_utc' => $startUtc,
                'scheduled_end_utc' => $endUtc,
                'duration_minutes' => $duration,
                'client_timezone' => $validated['client_timezone'],
                'closer_timezone' => $closer->timezone ?: 'UTC',
                'status' => 'confirmed',
                'is_first_meeting' => false,
            ]);

            $statusMap = [
                'demo' => 'demo_scheduled',
                'proposal' => 'proposal_sent',
                'negotiation' => 'negotiation',
                'follow_up' => 'follow_up_required',
            ];
            $lead->update([
                'status' => $statusMap[$validated['meeting_type']] ?? 'follow_up_required',
                'next_follow_up_date' => $startUtc,
            ]);

            MeetingAttendance::create([
                'meeting_id' => $meeting->id,
                'overall_status' => 'pending',
                'closer_attended' => false,
                'sales_head_attended' => false,
                'client_attended' => false,
                'recorded_by' => $user->id,
            ]);

            AuditService::log('followup_meeting_booked', $meeting, null, [
                'lead' => $lead->business_name,
                'closer' => $closer->name,
                'type' => $validated['meeting_type'],
                'start_utc' => $startUtc->toIso8601String(),
            ], $user);

            return $meeting;
        });

        if (!$meeting) {
            return $this->fail('Closer is not available during this time slot (outside working hours, break time, or existing conflicting meeting).', 422);
        }

        $this->zoomService->createMeeting($meeting);
        $this->googleCalendarService->syncMeeting($meeting);
        $this->clickUpService->dispatchEvent('followup_meeting_scheduled', $meeting);
        $this->notificationService->notifyMeetingScheduled($meeting);

        app(GamificationService::class)->recordEvent(
            $user->isCloser() ? $user : $closer,
            'followup_meeting_booked',
            "followup_meeting_booked:{$meeting->id}",
            'Scheduled ' . ucfirst($validated['meeting_type']) . " follow-up meeting for {$lead->business_name}",
            [
                'subject_type' => Meeting::class,
                'subject_id' => $meeting->id,
                'lead_id' => $lead->id,
                'metadata' => ['meeting_type' => $validated['meeting_type']],
            ]
        );

        $meeting->refresh()->load(['lead', 'closer', 'bookedBy', 'salesHead', 'attendance', 'outcome']);

        return $this->created($this->serializeMeeting($meeting, $user), 'Follow-up meeting booked successfully.');
    }
}
