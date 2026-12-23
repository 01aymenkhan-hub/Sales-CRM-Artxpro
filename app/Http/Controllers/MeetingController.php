<?php

namespace App\Http\Controllers;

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
use App\Services\GoogleCalendarService;
use App\Services\NotificationService;
use App\Services\NotInterestedService;
use App\Services\ZoomService;
use App\Support\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MeetingController extends Controller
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

    public function index(Request $request): View
    {
        $user = Auth::user();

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
            $search = trim($request->input('search'));
            $query->whereHas('lead', function ($q) use ($search) {
                $q->where('business_name', 'LIKE', "%{$search}%")
                  ->orWhere('client_name', 'LIKE', "%{$search}%")
                  ->orWhere('phone', 'LIKE', "%{$search}%");
            });
        }

        $meetings = $query->orderBy('scheduled_start_utc', 'desc')->paginate(15)->withQueryString();

        // Defense-in-depth: keep join URLs out of Booker-facing screens & serialized models
        $meetings->getCollection()->each(function (Meeting $m) use ($user) {
            $m->setAttribute('has_zoom_link', !empty($m->zoom_join_url));
            if (!$user->canJoinMeeting($m)) {
                $m->setAttribute('zoom_join_url', null);
                $m->setAttribute('zoom_start_url', null);
            }
        });

        return view('meetings.index', compact('meetings', 'qualificationSummary'));
    }

    public function create(Request $request): View
    {
        $user = Auth::user();
        if ($user->isCloser()) {
            abort(403, 'First meetings must be booked by a Meeting Booker or Admin.');
        }

        $lead = null;
        if ($request->filled('lead_id')) {
            $lead = Lead::findOrFail($request->input('lead_id'));
            if (!$user->canAccessLead($lead)) {
                abort(403);
            }
        }

        $leads = $user->isBooker()
            ? Lead::where('assigned_booker_id', $user->id)->whereNotIn('status', ['not_interested', 'dnc', 'deal_won'])->get()
            : Lead::whereNotIn('status', ['not_interested', 'dnc', 'deal_won'])->get();

        $defaultDuration = (int)SystemSetting::get('default_meeting_duration', '60');
        $timezones = \DateTimeZone::listIdentifiers();

        return view('meetings.create', compact('lead', 'leads', 'defaultDuration', 'timezones'));
    }

    /**
     * AJAX endpoint to query genuinely available Closers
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
        $duration = $validated['duration_minutes'] ?? (int)SystemSetting::get('default_meeting_duration', '60');

        try {
            // Parse local client time and convert to UTC
            $clientTime = Carbon::parse($validated['meeting_date'] . ' ' . $validated['meeting_time'], $clientTz);
            $startUtc = $clientTime->copy()->setTimezone('UTC');
            $endUtc = $startUtc->copy()->addMinutes($duration);
            $viewerTz = Auth::user()?->timezone ?: 'UTC';

            if ($startUtc->isPast()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Meeting date and time cannot be in the past.',
                    'closers' => [],
                    'all_closers' => [],
                    'available_count' => 0,
                    'unavailable_count' => 0,
                    'viewer_timezone' => $viewerTz,
                    'viewer_timezone_label' => TimezoneHelper::friendlyName($viewerTz),
                    'viewer_slot_label' => TimezoneHelper::formatRange($startUtc, $endUtc, $viewerTz, true),
                ]);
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

            return response()->json([
                'success' => true,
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
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to verify closer availability for the selected date and timezone.',
                'closers' => [],
                'all_closers' => [],
            ], 422);
        }
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        if ($user->isCloser()) {
            abort(403);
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
            abort(403);
        }

        // Verify lead restrictions (both direct relation AND global phone/email/domain registries)
        if ($lead->isDnc() || $this->dncService->findDncMatch($lead->phone_normalized ?: $lead->phone, $lead->email, $lead->website)) {
            return $this->bookingErrorResponse($request, 'lead_id', 'Cannot book meeting: Client is in Global DNC Registry.');
        }
        if ($lead->isAlreadyClient() || $this->alreadyClientService->findAlreadyClientMatch($lead->phone_normalized ?: $lead->phone, $lead->email, $lead->website)) {
            return $this->bookingErrorResponse($request, 'lead_id', 'Cannot book meeting: Client has already purchased a deal.');
        }
        if ($lead->isUnderNotInterestedRestriction()) {
            return $this->bookingErrorResponse($request, 'lead_id', 'Cannot book meeting: Client is currently restricted under Not Interested.');
        }

        $duration = (int)SystemSetting::get('default_meeting_duration', '60');
        $clientTime = Carbon::parse($validated['meeting_date'] . ' ' . $validated['meeting_time'], $validated['client_timezone']);
        $startUtc = $clientTime->copy()->setTimezone('UTC');
        $endUtc = $startUtc->copy()->addMinutes($duration);

        if ($startUtc->isPast()) {
            return $this->bookingErrorResponse($request, 'meeting_time', 'Meeting date and time cannot be in the past.');
        }

        // Resolve active Sales Head
        $salesHead = $this->availabilityService->getActiveSalesHead();
        $bookMeetingColumn = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_BOOK_MEETING);

        $closer = null;
        if (!empty($validated['closer_id'])) {
            $closer = User::with('role')->findOrFail($validated['closer_id']);
            if (!$closer->isCloser() || $closer->status !== 'active') {
                return $this->bookingErrorResponse($request, 'closer_id', 'Selected user must be an active Closer.');
            }
        }

        $bookingError = null;
        $bookingErrorField = 'closer_id';

        $meeting = DB::transaction(function () use (
            $lead, $user, &$closer, $salesHead, $startUtc, $endUtc, $duration, $validated, $bookMeetingColumn, &$bookingError, &$bookingErrorField
        ) {
            $lockedLead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();

            // Flow A: Specific eligible Closer selected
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

            // Flow B: Sales Head Fallback — ONLY allowed when zero eligible Closers are available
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

            // Lock Sales Head row and recheck availability using existing conflict rules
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

            // Keep lead locked in Book Meeting; do not assign a nonexistent Closer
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
            return $this->bookingErrorResponse(
                $request,
                $bookingErrorField,
                $bookingError ?: 'Selected time slot is unavailable. Please choose another time slot.'
            );
        }

        // Integrations Execution (Fail-Safe, Non-Blocking) — executed strictly AFTER meeting record is created
        $this->zoomService->createMeeting($meeting);
        $this->googleCalendarService->syncMeeting($meeting);
        $this->clickUpService->dispatchEvent('first_meeting_booked', $meeting);
        $this->notificationService->notifyMeetingScheduled($meeting);
        $this->achievementService->evaluateUser($user);
        app(\App\Services\GamificationService::class)->recordEvent(
            $user,
            'meeting_booked',
            "meeting_booked:{$meeting->id}",
            "Booked first meeting with " . ($meeting->lead?->business_name ?? 'Prospect'),
            [
                'subject_type' => Meeting::class,
                'subject_id' => $meeting->id,
                'lead_id' => $meeting->lead_id,
                'metadata' => ['assigned_to_sales_head' => (bool) $meeting->assigned_to_sales_head],
            ]
        );

        $assigneeLabel = $meeting->assigned_to_sales_head
            ? ('Sales Head (' . ($salesHead?->name ?? 'Sales Head') . ')')
            : ('Closer ' . ($closer?->name ?? 'Assigned Closer'));

        if ($request->wantsJson()) {
            $viewerTz = $user->timezone ?: 'UTC';
            $payload = [
                'success' => true,
                'message' => 'Meeting successfully booked and assigned to ' . $assigneeLabel . '.',
                'meeting' => [
                    'id' => $meeting->id,
                    'title' => $meeting->title,
                    'status' => $meeting->status,
                    'qualification_status' => $meeting->qualification_status,
                    'qualification_label' => $meeting->qualification_label,
                    'assigned_to_sales_head' => (bool) $meeting->assigned_to_sales_head,
                    'assignee_name' => $meeting->assignee_display_name,
                    'closer_name' => $closer?->name,
                    'sales_head_name' => $salesHead?->name,
                    'booked_by_name' => $user->name,
                    'viewer_slot_label' => TimezoneHelper::formatRange($meeting->scheduled_start_utc, $meeting->scheduled_end_utc, $viewerTz, true),
                    'client_slot_label' => TimezoneHelper::formatRange($meeting->scheduled_start_utc, $meeting->scheduled_end_utc, $meeting->client_timezone ?: 'UTC', true),
                    'show_url' => route('meetings.show', $meeting->id),
                    'reschedule_url' => route('rescheduling.create', $meeting->id),
                    'can_reschedule' => ($user->isAdmin() || ($user->isBooker() && (int) $meeting->booked_by_id === (int) $user->id)) && $meeting->status === 'confirmed',
                    'can_cancel' => $meeting->status === 'confirmed' && ($user->isAdmin() || (int) $meeting->booked_by_id === (int) $user->id),
                    'cancel_url' => route('meetings.cancel', $meeting->id),
                    'can_join' => $user->canJoinMeeting($meeting),
                ],
                'calling_column_id' => $bookMeetingColumn?->id,
                'is_locked_book_meeting' => true,
            ];

            // Only include join link when authorized (assigned Closer or Sales Head/Admin — never Booker)
            if ($user->canJoinMeeting($meeting) && $meeting->zoom_join_url) {
                $payload['meeting']['join_url'] = route('meetings.join', $meeting->id);
            }

            return response()->json($payload, 201);
        }

        return redirect()->route('meetings.show', $meeting->id)->with('success', 'Meeting successfully booked and assigned to ' . $assigneeLabel . '.');
    }

    protected function bookingErrorResponse(Request $request, string $field, string $message): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => [$field => [$message]],
            ], 422);
        }

        return back()->withInput()->withErrors([$field => $message]);
    }

    public function show(Meeting $meeting): View
    {
        $user = Auth::user();
        if ($user->isBooker() && $meeting->booked_by_id !== $user->id) {
            abort(403);
        }
        if ($user->isCloser() && $meeting->closer_id !== $user->id) {
            abort(403);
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

        $canJoinMeeting = $user->canJoinMeeting($meeting);
        $hasZoomLink = !empty($meeting->zoom_join_url);

        // Defense-in-depth: never pass Zoom join/start URLs into Booker-facing views or objects
        if (!$canJoinMeeting) {
            $meeting->setAttribute('zoom_join_url', null);
            $meeting->setAttribute('zoom_start_url', null);
        }

        return view('meetings.show', compact('meeting', 'canJoinMeeting', 'hasZoomLink'));
    }

    /**
     * Server-side guarded meeting join redirect:
     * Strictly accessible only to the assigned Closer and authorized Sales Head (Admin).
     */
    public function join(Meeting $meeting): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canJoinMeeting($meeting)) {
            abort(403, 'Meeting join access is restricted to the assigned Closer and authorized Sales Head.');
        }

        $joinUrl = trim((string) $meeting->zoom_join_url);
        if ($joinUrl === '' || (!str_starts_with($joinUrl, 'https://') && !str_starts_with($joinUrl, 'http://'))) {
            return redirect()->route('meetings.show', $meeting->id)
                ->with('info', 'Zoom meeting join link has not been provisioned yet.');
        }

        AuditService::log('meeting_join_accessed', $meeting, null, [
            'user_id' => $user->id,
            'role' => $user->role?->name,
        ], $user);

        return redirect()->away($joinUrl);
    }

    /**
     * Cancel a confirmed meeting while keeping the lead locked in Book Meeting.
     * Applies existing role/ownership permissions (Admin, owning Booker, or assigned Closer).
     */
    public function cancel(Request $request, Meeting $meeting): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        $canCancel = $user->isAdmin()
            || ($user->isBooker() && (int) $meeting->booked_by_id === (int) $user->id)
            || ($user->isCloser() && $meeting->closer_id !== null && (int) $meeting->closer_id === (int) $user->id);

        if (!$canCancel) {
            abort(403, 'Unauthorized to cancel this meeting.');
        }

        if ($meeting->status !== 'confirmed') {
            $msg = 'Only confirmed meetings can be cancelled (current status: ' . ucfirst($meeting->status) . ').';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->withErrors(['cancellation_reason' => $msg]);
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

            // Keep lead locked in Book Meeting (never clear calling_column_id)
            if ($meeting->lead) {
                $meeting->lead->contactActivities()->create([
                    'user_id' => $user->id,
                    'activity_type' => 'note',
                    'outcome' => 'meeting_cancelled',
                    'notes' => "Meeting cancelled by {$user->name}. Reason: {$reason}",
                    'contact_date' => now(),
                ]);
            }

            AuditService::log('meeting_cancelled', $meeting, ['status' => 'confirmed'], [
                'status' => 'cancelled',
                'cancelled_by' => $user->name,
                'reason' => $reason,
                'lead_id' => $meeting->lead_id,
            ], $user);
        });

        $meeting->refresh();
        $this->notificationService->notifyMeetingCancelled($meeting, $user, $reason);
        app(\App\Services\GamificationService::class)->recordEvent(
            $user,
            'meeting_cancelled',
            "meeting_cancelled:{$meeting->id}",
            "Cancelled meeting with " . ($meeting->lead?->business_name ?? 'Prospect'),
            [
                'subject_type' => Meeting::class,
                'subject_id' => $meeting->id,
                'lead_id' => $meeting->lead_id,
            ],
            null,
            false
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Meeting cancelled. The lead remains in Book Meeting.',
                'meeting' => [
                    'id' => $meeting->id,
                    'status' => $meeting->status,
                    'cancellation_reason' => $meeting->cancellation_reason,
                ],
            ]);
        }

        return back()->with('success', 'Meeting cancelled successfully. The lead remains locked in Book Meeting.');
    }

    /**
     * Closer records meeting attendance and outcome
     */
    public function recordOutcome(Request $request, Meeting $meeting): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isCloser() && !$user->isAdmin()) {
            abort(403, 'Only the assigned Closer or Admin can record meeting outcomes.');
        }

        if ($user->isCloser() && (int) $meeting->closer_id !== (int) $user->id) {
            abort(403, 'Unauthorized: Only the assigned Closer or Admin can record outcomes for this meeting.');
        }

        if ($meeting->status === 'cancelled' && !$user->isAdmin()) {
            return back()->withErrors(['attendance_status' => 'Cannot record an outcome for a cancelled meeting.']);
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
            // 1. Save Attendance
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

            // 2. Save Outcome (when Sales Head fallback applies, credit sales_head_id / recording admin)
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

            // 3. Update Meeting Status accurately
            $newMeetingStatus = match ($validated['attendance_status']) {
                'cancelled' => 'cancelled',
                'rescheduled' => 'rescheduled',
                default => 'completed',
            };
            $meeting->update(['status' => $newMeetingStatus]);

            // Cancel pending reminders if meeting is no longer upcoming
            if (in_array($newMeetingStatus, ['cancelled', 'completed'], true)) {
                $this->notificationService->cancelMeetingReminders($meeting);
            }

            // 4. Update Lead Status & Trigger Restrictions if Not Interested (skip positive lead status overwrite if cancelled)
            $outcome = $validated['outcome'];
            if ($newMeetingStatus === 'cancelled') {
                // Keep lead protected from false progression on cancelled meetings
            } elseif ($outcome === 'not_interested') {
                $this->notInterestedService->markNotInterested($meeting->lead, $user, $validated['outcome_notes']);
            } elseif (!in_array($meeting->lead->status, ['deal_won', 'dnc'], true)) {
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

                // Create or update follow-up task cleanly without duplicating on repeated outcome edits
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

        // Non-blocking ClickUp Event Triggers based on Meeting Outcome
        if ($validated['outcome'] === 'demo_requested') {
            $this->clickUpService->dispatchEvent('demo_requested', $meeting);
        } elseif ($validated['outcome'] === 'proposal_requested') {
            $this->clickUpService->dispatchEvent('proposal_requested', $meeting);
        } elseif ($createdFollowUp) {
            $this->clickUpService->dispatchEvent('sales_followup_created', $createdFollowUp);
        }

        // Evaluate Verified Achievements & Gamification Progress for Closer & Booker
        $gamActor = ($meeting->closer && $user->isCloser()) ? $meeting->closer : ($meeting->closer ?: $user);
        if ($gamActor && $gamActor->isCloser()) {
            $gamService = app(\App\Services\GamificationService::class);
            $gamService->recordEvent(
                $gamActor,
                'meeting_outcome_recorded',
                "meeting_outcome:{$meeting->id}",
                "Logged outcome (" . ucwords(str_replace('_', ' ', $validated['outcome'])) . ") for " . ($meeting->lead?->business_name ?? 'Prospect'),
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
                    "Conducted consultation with " . ($meeting->lead?->business_name ?? 'Prospect'),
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

        return back()->with('success', 'Meeting attendance and outcome recorded successfully.');
    }
}
