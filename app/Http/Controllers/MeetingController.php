<?php

namespace App\Http\Controllers;

use App\Jobs\SendMeetingInvitationEmailsJob;
use App\Models\CallingBoardColumn;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\MeetingInvitee;
use App\Models\MeetingOutcome;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AchievementService;
use App\Services\AuditService;
use App\Services\CloserAvailabilityService;
use App\Services\DncService;
use App\Services\GoogleCalendarService;
use App\Services\GoogleMeetService;
use App\Services\NotificationService;
use App\Services\NotInterestedService;
use App\Services\SlackService;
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
        protected GoogleCalendarService $googleCalendarService,
        protected GoogleMeetService $googleMeetService,
        protected NotificationService $notificationService,
        protected NotInterestedService $notInterestedService,
        protected AchievementService $achievementService,
        protected DncService $dncService,
        protected SlackService $slackService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();

        $query = Meeting::with(['lead', 'salesPerson', 'closer', 'bookedBy', 'salesHead', 'attendance', 'outcome', 'invitees']);

        if ($user->isSalesPerson()) {
            $query->where(function ($q) use ($user) {
                $q->where('sales_person_id', $user->id)
                  ->orWhere('booked_by_id', $user->id)
                  ->orWhere('closer_id', $user->id);
            });
        }

        $modeSummary = [
            'total' => (clone $query)->count(),
            'online' => (clone $query)->where('meeting_mode', 'online')->count(),
            'physical' => (clone $query)->where('meeting_mode', 'physical')->count(),
            'upcoming' => (clone $query)->where('status', 'confirmed')->where('scheduled_start_utc', '>=', now())->count(),
        ];

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('meeting_mode') && in_array($request->input('meeting_mode'), ['online', 'physical'], true)) {
            $query->where('meeting_mode', $request->input('meeting_mode'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('title', 'LIKE', "%{$search}%")
                  ->orWhere('location_address', 'LIKE', "%{$search}%")
                  ->orWhereHas('lead', function ($lq) use ($search) {
                      $lq->where('business_name', 'LIKE', "%{$search}%")
                         ->orWhere('client_name', 'LIKE', "%{$search}%")
                         ->orWhere('phone', 'LIKE', "%{$search}%");
                  });
            });
        }

        $meetings = $query->orderBy('scheduled_start_utc', 'desc')->paginate(15)->withQueryString();

        return view('meetings.index', compact('meetings', 'modeSummary'));
    }

    public function create(Request $request): View
    {
        $user = Auth::user();

        $lead = null;
        if ($request->filled('lead_id')) {
            $lead = Lead::findOrFail($request->input('lead_id'));
            if (!$user->canAccessLead($lead)) {
                abort(403);
            }
        }

        $leads = $user->isSalesPerson()
            ? Lead::where(fn($q) => $q->where('assigned_sales_person_id', $user->id)->orWhere('assigned_booker_id', $user->id))
                ->whereNotIn('status', ['not_interested', 'dnc', 'deal_won'])
                ->orderBy('business_name')
                ->get()
            : Lead::whereNotIn('status', ['not_interested', 'dnc', 'deal_won'])->orderBy('business_name')->get();

        $salesPersons = User::with('calendarConnection')
            ->whereHas('role', fn($q) => $q->where('name', 'sales_person'))
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        $salesHeads = $this->availabilityService->getAllActiveSalesHeads();
        $salesHeads->load('calendarConnection');
        $defaultDuration = (int) SystemSetting::get('default_meeting_duration', '60');
        $timezones = \DateTimeZone::listIdentifiers();
        $googleMapsApiKey = trim((string) (SystemSetting::get('google_maps_api_key') ?: config('services.google_maps.api_key', '')));
        $googleConfigured = $this->googleCalendarService->isConfigured();
        $myGoogleConnection = $user->calendarConnection;

        return view('meetings.create', compact(
            'lead',
            'leads',
            'salesPersons',
            'salesHeads',
            'defaultDuration',
            'timezones',
            'googleMapsApiKey',
            'googleConfigured',
            'myGoogleConnection'
        ));
    }

    /**
     * AJAX endpoint to verify availability of BOTH Sales Head (mandatory) and Sales Persons.
     */
    public function checkAvailability(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'meeting_date' => ['required', 'date_format:Y-m-d'],
            'meeting_time' => ['required', 'date_format:H:i'],
            'client_timezone' => ['required', 'string', 'timezone:all'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:240'],
            'sales_head_id' => ['nullable', 'integer', 'exists:users,id'],
            'sales_person_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $clientTz = $validated['client_timezone'];
        $duration = $validated['duration_minutes'] ?? (int) SystemSetting::get('default_meeting_duration', '60');

        try {
            $clientTime = Carbon::parse($validated['meeting_date'] . ' ' . $validated['meeting_time'], $clientTz);
            $startUtc = $clientTime->copy()->setTimezone('UTC');
            $endUtc = $startUtc->copy()->addMinutes($duration);
            $viewerTz = Auth::user()?->timezone ?: 'Asia/Karachi';

            if ($startUtc->isPast()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Meeting date and time cannot be in the past.',
                    'sales_head_available' => false,
                    'members' => [],
                ]);
            }

            $salesHead = !empty($validated['sales_head_id'])
                ? User::find($validated['sales_head_id'])
                : $this->availabilityService->getActiveSalesHead();

            $salesHeadEval = $salesHead
                ? $this->availabilityService->evaluateSalesHead($salesHead, $startUtc, $endUtc)
                : ['available' => false, 'reason_code' => 'missing', 'reason_label' => 'No active Sales Head configured'];

            $allMembers = $this->availabilityService->getAllClosersWithAvailability($startUtc, $duration, $clientTz, $viewerTz);

            return response()->json([
                'success' => true,
                'start_utc' => $startUtc->toIso8601String(),
                'end_utc' => $endUtc->toIso8601String(),
                'duration_minutes' => $duration,
                'viewer_timezone' => $viewerTz,
                'viewer_timezone_label' => TimezoneHelper::friendlyName($viewerTz),
                'viewer_slot_label' => TimezoneHelper::formatRange($startUtc, $endUtc, $viewerTz, true),
                'client_slot_label' => TimezoneHelper::formatRange($startUtc, $endUtc, $clientTz, true),
                'sales_head_available' => (bool) $salesHeadEval['available'],
                'sales_head' => $salesHead ? [
                    'id' => $salesHead->id,
                    'name' => $salesHead->name,
                    'available' => (bool) $salesHeadEval['available'],
                    'reason' => $salesHeadEval['reason_label'],
                ] : null,
                'members' => $allMembers,
                'all_closers' => $allMembers,
                'closers' => $allMembers->filter(fn($m) => $m['available'])->values(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to verify availability for the selected date and timezone.',
            ], 422);
        }
    }

    /**
     * Book an Online (Zoom) or Physical (Google Maps + Floor/Dept) meeting with mandatory Sales Head + external Invitees.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $user = Auth::user();

        // Normalize & trim invitee rows before validation so blank rows or trailing spaces never break or drop invitees
        $cleanedInvitees = [];
        foreach ((array) $request->input('invitees', []) as $inv) {
            if (!is_array($inv)) {
                continue;
            }
            $email = trim((string) ($inv['email'] ?? ''));
            $name = trim((string) ($inv['name'] ?? ''));
            $role = trim((string) ($inv['role_label'] ?? ''));
            if ($email === '' && $name === '' && $role === '') {
                continue;
            }
            $cleanedInvitees[] = [
                'email' => $email,
                'name' => $name !== '' ? $name : null,
                'role_label' => $role !== '' ? $role : null,
            ];
        }
        $request->merge(['invitees' => $cleanedInvitees]);

        $validated = $request->validate([
            'lead_id' => ['required', 'exists:leads,id'],
            'meeting_mode' => ['required', 'in:online,physical'],
            'sales_person_id' => ['nullable', 'exists:users,id'],
            'sales_head_id' => ['nullable', 'exists:users,id'],
            'meeting_date' => ['required', 'date_format:Y-m-d'],
            'meeting_time' => ['required', 'date_format:H:i'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:240'],
            'client_timezone' => ['required', 'string', 'timezone:all'],
            'title' => ['nullable', 'string', 'max:255'],
            'agenda' => ['required', 'string', 'max:3000'],
            'notes' => ['nullable', 'string', 'max:3000'],

            // Physical meeting location fields
            'location_address' => ['required_if:meeting_mode,physical', 'nullable', 'string', 'max:500'],
            'location_details' => ['nullable', 'string', 'max:255'],
            'location_place_id' => ['nullable', 'string', 'max:255'],
            'location_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'location_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'location_maps_url' => ['nullable', 'url', 'max:1000'],

            // Dynamic Invited Members (Developer, Marketing, etc.)
            'invitees' => ['nullable', 'array', 'max:15'],
            'invitees.*.email' => ['required_with:invitees.*.name,invitees.*.role_label', 'nullable', 'email', 'max:255'],
            'invitees.*.name' => ['nullable', 'string', 'max:150'],
            'invitees.*.role_label' => ['nullable', 'string', 'max:80'],
        ], [
            'location_address.required_if' => 'Meeting Location is required for Physical meetings.',
            'agenda.required' => 'Please enter a meeting agenda so all participants & invited members know what to prepare.',
            'invitees.*.email.email' => 'Please enter a valid email address for each invited member.',
            'invitees.*.email.required_with' => 'Email address is required when adding an invited member.',
        ]);

        $lead = Lead::findOrFail($validated['lead_id']);
        if (!$user->canAccessLead($lead)) {
            abort(403);
        }

        if ($lead->isDnc() || $this->dncService->findDncMatch($lead->phone_normalized ?: $lead->phone, $lead->email, $lead->website)) {
            return $this->bookingErrorResponse($request, 'lead_id', 'Cannot book meeting: Contact is in the Global DNC Registry.');
        }
        if ($lead->isUnderNotInterestedRestriction()) {
            return $this->bookingErrorResponse($request, 'lead_id', 'Cannot book meeting: Contact is currently under a 2-month Not Interested restriction.');
        }

        $duration = (int) ($validated['duration_minutes'] ?? SystemSetting::get('default_meeting_duration', '60'));
        $clientTime = Carbon::parse($validated['meeting_date'] . ' ' . $validated['meeting_time'], $validated['client_timezone']);
        $startUtc = $clientTime->copy()->setTimezone('UTC');
        $endUtc = $startUtc->copy()->addMinutes($duration);

        if ($startUtc->isPast()) {
            return $this->bookingErrorResponse($request, 'meeting_time', 'Meeting date and time cannot be in the past.');
        }

        // Resolve MANDATORY Sales Head
        $salesHead = !empty($validated['sales_head_id'])
            ? User::with('role')->find($validated['sales_head_id'])
            : $this->availabilityService->getActiveSalesHead();

        if (!$salesHead || !$salesHead->isAdmin() || $salesHead->status !== 'active') {
            return $this->bookingErrorResponse($request, 'sales_head_id', 'An active Sales Head is mandatory for every Online and Physical meeting.');
        }

        // Resolve Sales Person (if Sales Person is booking, default to self; if Sales Head books, use selected or lead owner)
        $salesPerson = null;
        if (!empty($validated['sales_person_id'])) {
            $salesPerson = User::with('role')->find($validated['sales_person_id']);
        } elseif ($user->isSalesPerson()) {
            $salesPerson = $user;
        } elseif ($lead->assigned_sales_person_id) {
            $salesPerson = User::with('role')->find($lead->assigned_sales_person_id);
        }

        // Validate Google Account connection for online Google Meet meetings when Google OAuth is configured
        $organizerUser = $salesPerson ?? $salesHead;
        if ($validated['meeting_mode'] === 'online' && $this->googleCalendarService->isConfigured()) {
            $orgCheck = $this->googleCalendarService->validateOrganizerForOnlineBooking($salesPerson, $salesHead);
            if (!$orgCheck['ok']) {
                return $this->bookingErrorResponse($request, 'meeting_mode', (string) $orgCheck['message']);
            }
            $organizerUser = $orgCheck['organizer'] ?? $organizerUser;
        }

        // Auto-build Google Maps URL for Physical Meetings
        $mapsUrl = null;
        if ($validated['meeting_mode'] === 'physical') {
            $mapsUrl = !empty($validated['location_maps_url'])
                ? trim($validated['location_maps_url'])
                : Meeting::buildGoogleMapsUrl(
                    $validated['location_address'] ?? null,
                    $validated['location_place_id'] ?? null,
                    isset($validated['location_lat']) ? (float) $validated['location_lat'] : null,
                    isset($validated['location_lng']) ? (float) $validated['location_lng'] : null
                );
        }

        $bookMeetingColumn = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_BOOK_MEETING);
        $bookingError = null;

        $meeting = DB::transaction(function () use (
            $lead, $user, $salesPerson, $salesHead, $organizerUser, $startUtc, $endUtc, $duration, $validated, $mapsUrl, $bookMeetingColumn, &$bookingError
        ) {
            $lockedLead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();

            // Prevent duplicate confirmed meeting for the same lead in an overlapping time window
            $duplicateForLead = Meeting::where('lead_id', $lockedLead->id)
                ->where('status', 'confirmed')
                ->where('scheduled_start_utc', '<', $endUtc)
                ->where('scheduled_end_utc', '>', $startUtc)
                ->exists();
            if ($duplicateForLead) {
                $bookingError = 'A confirmed meeting for this lead is already scheduled during this time slot (duplicate prevented).';
                return null;
            }

            // Lock Sales Head & Sales Person rows to prevent concurrent double-booking
            User::whereKey($salesHead->id)->lockForUpdate()->first();
            if ($salesPerson && $salesPerson->id !== $salesHead->id) {
                User::whereKey($salesPerson->id)->lockForUpdate()->first();
            }

            // Enforce hard conflict checks for BOTH Sales Head (mandatory) and Sales Person
            $headConflict = $this->availabilityService->hasHardSchedulingConflict($salesHead, $startUtc, $endUtc);
            if ($headConflict !== null) {
                $bookingError = $headConflict;
                return null;
            }
            if ($salesPerson && $salesPerson->id !== $salesHead->id) {
                $spConflict = $this->availabilityService->hasHardSchedulingConflict($salesPerson, $startUtc, $endUtc);
                if ($spConflict !== null) {
                    $bookingError = $spConflict;
                    return null;
                }
            }

            $modeLabel = $validated['meeting_mode'] === 'physical' ? 'Physical Meeting' : 'Online Consultation';
            $title = !empty($validated['title']) ? trim($validated['title']) : "{$modeLabel} — {$lockedLead->business_name}";
            $isPhysical = $validated['meeting_mode'] === 'physical';

            $meeting = Meeting::create([
                'lead_id' => $lockedLead->id,
                'booked_by_id' => $user->id,
                'sales_person_id' => $salesPerson?->id,
                'closer_id' => $salesPerson?->id ?? $salesHead->id,
                'sales_head_id' => $salesHead->id,
                'organizer_user_id' => $organizerUser?->id,
                'assigned_to_sales_head' => $salesPerson === null,
                'meeting_mode' => $validated['meeting_mode'],
                'meeting_provider' => $isPhysical ? Meeting::PROVIDER_PHYSICAL : Meeting::PROVIDER_GOOGLE_MEET,
                'google_meet_status' => $isPhysical ? 'not_applicable' : 'pending',
                'location_address' => $isPhysical ? trim((string) $validated['location_address']) : null,
                'location_details' => $isPhysical && !empty($validated['location_details']) ? trim((string) $validated['location_details']) : null,
                'location_place_id' => $isPhysical ? ($validated['location_place_id'] ?? null) : null,
                'location_lat' => $isPhysical ? ($validated['location_lat'] ?? null) : null,
                'location_lng' => $isPhysical ? ($validated['location_lng'] ?? null) : null,
                'location_maps_url' => $mapsUrl,
                'title' => $title,
                'agenda' => trim($validated['agenda']),
                'notes' => $validated['notes'] ?? null,
                'scheduled_start_utc' => $startUtc,
                'scheduled_end_utc' => $endUtc,
                'duration_minutes' => $duration,
                'client_timezone' => $validated['client_timezone'],
                'closer_timezone' => ($salesPerson?->timezone ?: $salesHead->timezone) ?: 'Asia/Karachi',
                'status' => 'confirmed',
                'is_first_meeting' => $lockedLead->meetings()->count() === 0,
            ]);

            // Save External Invited Members (Developer, Marketing, etc.)
            $seenInvitees = [];
            foreach (($validated['invitees'] ?? []) as $inv) {
                $email = strtolower(trim((string) ($inv['email'] ?? '')));
                if ($email === '' || isset($seenInvitees[$email])) {
                    continue;
                }
                $seenInvitees[$email] = true;
                MeetingInvitee::create([
                    'meeting_id' => $meeting->id,
                    'email' => $email,
                    'name' => !empty($inv['name']) ? trim((string) $inv['name']) : null,
                    'role_label' => !empty($inv['role_label']) ? trim((string) $inv['role_label']) : 'Team Member',
                ]);
            }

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
                'meeting_mode' => $meeting->meeting_mode,
                'location' => $meeting->location_address,
                'sales_person' => $salesPerson?->name,
                'sales_head' => $salesHead->name,
                'invitees_count' => count($seenInvitees),
                'start_utc' => $startUtc->toIso8601String(),
            ], $user);

            return $meeting;
        });

        if (!$meeting) {
            return $this->bookingErrorResponse($request, 'meeting_time', $bookingError ?: 'Selected slot is unavailable.');
        }

        // Synchronize Google Calendar + auto-generate Google Meet conference link FIRST so all notifications & emails contain the Meet URL!
        $meeting->load('invitees');
        $this->googleCalendarService->syncMeeting($meeting);
        $meeting->refresh();

        $this->notificationService->notifyMeetingScheduled($meeting);
        $this->slackService->notifyMeetingScheduled($meeting);
        SendMeetingInvitationEmailsJob::dispatch($meeting->id);
        $this->achievementService->evaluateUser($salesPerson ?? $user);

        $modeDesc = $meeting->isPhysical() ? 'Physical Meeting' : 'Online Google Meet';

        if ($request->wantsJson()) {
            $viewerTz = $user->timezone ?: 'Asia/Karachi';
            return response()->json([
                'success' => true,
                'message' => "{$modeDesc} booked! Calendar event & invitations queued for all attendees.",
                'meeting' => [
                    'id' => $meeting->id,
                    'title' => $meeting->title,
                    'meeting_mode' => $meeting->meeting_mode,
                    'meeting_provider' => $meeting->meeting_provider,
                    'location_address' => $meeting->location_address,
                    'location_maps_url' => $meeting->effective_maps_url,
                    'google_meet_url' => $meeting->google_meet_url,
                    'google_meet_status' => $meeting->google_meet_status,
                    'status' => $meeting->status,
                    'sales_person_name' => $salesPerson?->name,
                    'sales_head_name' => $salesHead->name,
                    'viewer_slot_label' => TimezoneHelper::formatRange($meeting->scheduled_start_utc, $meeting->scheduled_end_utc, $viewerTz, true),
                    'show_url' => route('meetings.show', $meeting->id),
                    'join_url' => $meeting->isOnline() && $meeting->effective_join_url ? route('meetings.join', $meeting->id) : null,
                ],
                'calling_column_id' => $bookMeetingColumn?->id,
                'is_locked_book_meeting' => true,
            ], 201);
        }

        return redirect()->route('meetings.show', $meeting->id)
            ->with('success', "{$modeDesc} booked with Sales Head ({$salesHead->name})! Calendar & email invitations dispatched.");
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
        if (!$user->canAccessMeeting($meeting)) {
            abort(403);
        }

        $meeting->load([
            'lead.additionalPhones',
            'lead.contactActivities.user',
            'lead.documents',
            'salesPerson',
            'closer',
            'bookedBy',
            'salesHead',
            'organizer.calendarConnection',
            'invitees',
            'participants',
            'artifacts',
            'attendance',
            'outcome',
            'reschedulingRequests.requestedBy',
        ]);

        $canJoinMeeting = $user->canJoinMeeting($meeting);
        $hasJoinLink = !empty($meeting->effective_join_url);
        $artifactsVm = $this->googleMeetService->getArtifactsViewModel($meeting);
        $organizerResolved = $this->googleCalendarService->resolveOrganizerConnection($meeting);
        $organizerConnection = $organizerResolved['connection'];

        return view('meetings.show', compact(
            'meeting',
            'canJoinMeeting',
            'hasJoinLink',
            'artifactsVm',
            'organizerConnection'
        ));
    }

    public function join(Meeting $meeting): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canJoinMeeting($meeting)) {
            abort(403, 'Unauthorized to join this meeting.');
        }

        $joinUrl = trim((string) $meeting->effective_join_url);
        if ($joinUrl === '' || (!str_starts_with($joinUrl, 'https://') && !str_starts_with($joinUrl, 'http://'))) {
            return redirect()->route('meetings.show', $meeting->id)
                ->with('info', 'Google Meet link has not been provisioned yet. Ensure the organizer Google Account is connected and click Retry Google Meet Sync.');
        }

        AuditService::log('meeting_join_accessed', $meeting, null, [
            'user_id' => $user->id,
            'role' => $user->role?->name,
            'provider' => $meeting->meeting_provider,
        ], $user);

        return redirect()->away($joinUrl);
    }

    /**
     * Retry Google Calendar + Google Meet provisioning (if pending/failed) and/or pull verified Meet session & participant data.
     */
    public function syncGoogleMeet(Meeting $meeting): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canAccessMeeting($meeting)) {
            abort(403, 'Unauthorized to sync Google Meet data for this meeting.');
        }

        if ($meeting->isPhysical()) {
            $ok = $this->googleCalendarService->syncMeeting($meeting);
            return back()->with($ok ? 'success' : 'info', $ok ? 'Physical meeting synced with Google Calendar.' : ($meeting->fresh()->google_sync_error ?: 'Unable to sync with Google Calendar.'));
        }

        if ($meeting->isLegacyZoom()) {
            return back()->with('info', 'This is a preserved historical Zoom meeting record. Google Meet sync applies to Google Meet meetings.');
        }

        if (empty($meeting->google_meet_url) || in_array($meeting->google_meet_status, ['pending', 'creating', 'failed'], true)) {
            $synced = $this->googleCalendarService->syncMeeting($meeting);
            $meeting->refresh();
            if (!$synced || empty($meeting->google_meet_url)) {
                return back()->withErrors(['google_meet' => $meeting->google_meet_error ?: $meeting->google_sync_error ?: 'Unable to provision Google Meet link yet.']);
            }
            return back()->with('success', 'Google Calendar event & Google Meet link provisioned successfully!');
        }

        $result = $this->googleMeetService->syncMeetingSessionData($meeting, $user);

        return $result['ok']
            ? back()->with('success', $result['message'])
            : back()->withErrors(['google_meet' => $result['message']]);
    }

    /**
     * Participant privacy & recording consent toggle (future-ready for Google Workspace recording).
     */
    public function updateRecordingConsent(Request $request, Meeting $meeting): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canAccessMeeting($meeting)) {
            abort(403);
        }

        $consentRequired = $request->boolean('recording_consent_required');
        $meeting->update(['recording_consent_required' => $consentRequired]);

        AuditService::log('meeting_recording_consent_updated', $meeting, null, [
            'recording_consent_required' => $consentRequired,
        ], $user);

        return back()->with('success', 'Participant recording consent preference updated.');
    }

    /**
     * Add an invited member (Developer, Marketing, Designer, etc.) to an existing meeting,
     * sync them to Google Calendar (`sendUpdates=all`), and send invitation email.
     */
    public function addInvitee(Request $request, Meeting $meeting): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canAccessMeeting($meeting)) {
            abort(403, 'Unauthorized to invite members to this meeting.');
        }

        if ($meeting->status === 'cancelled') {
            return back()->withErrors(['invitee_email' => 'Cannot invite members to a cancelled meeting.']);
        }

        $request->merge(['invitee_email' => trim((string) $request->input('invitee_email', ''))]);
        $validated = $request->validate([
            'invitee_email' => ['required', 'email', 'max:255'],
            'invitee_name' => ['nullable', 'string', 'max:150'],
            'invitee_role' => ['nullable', 'string', 'max:80'],
        ], [
            'invitee_email.required' => 'Please enter the member\'s email address.',
            'invitee_email.email' => 'Please enter a valid email address.',
        ]);

        $email = strtolower($validated['invitee_email']);

        $invitee = MeetingInvitee::updateOrCreate(
            ['meeting_id' => $meeting->id, 'email' => $email],
            [
                'name' => !empty($validated['invitee_name']) ? trim((string) $validated['invitee_name']) : null,
                'role_label' => !empty($validated['invitee_role']) ? trim((string) $validated['invitee_role']) : 'Team Member',
            ]
        );

        // Immediately sync Google Calendar event with `sendUpdates=all` so Google sends a real calendar invite email!
        $meeting->load('invitees');
        $calSynced = $this->googleCalendarService->syncMeeting($meeting);

        // Dispatch CRM branded invitation email (sends via SMTP when configured)
        SendMeetingInvitationEmailsJob::dispatch($meeting->id, $invitee->id);

        AuditService::log('meeting_invitee_added', $meeting, null, [
            'email' => $email,
            'name' => $invitee->name,
            'role_label' => $invitee->role_label,
            'calendar_synced' => $calSynced,
        ], $user);

        $msg = $calSynced
            ? "Invited {$email} — added to meeting and Google Calendar invitation sent!"
            : "Added {$email} to invited members.";

        return back()->with('success', $msg);
    }

    public function removeInvitee(Meeting $meeting, MeetingInvitee $invitee): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canAccessMeeting($meeting) || (int) $invitee->meeting_id !== (int) $meeting->id) {
            abort(403);
        }

        $removedEmail = $invitee->email;
        $invitee->delete();

        $meeting->load('invitees');
        $this->googleCalendarService->syncMeeting($meeting);

        AuditService::log('meeting_invitee_removed', $meeting, null, ['email' => $removedEmail], $user);

        return back()->with('success', "Removed {$removedEmail} from invited members.");
    }

    public function cancel(Request $request, Meeting $meeting): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        if (!$user->canAccessMeeting($meeting)) {
            abort(403, 'Unauthorized to cancel this meeting.');
        }

        if ($meeting->status !== 'confirmed') {
            $msg = 'Only confirmed meetings can be cancelled.';
            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->withErrors(['cancellation_reason' => $msg]);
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
        $this->googleCalendarService->cancelMeetingEvent($meeting);
        $this->notificationService->notifyMeetingCancelled($meeting, $user, $reason);
        $this->slackService->notifyMeetingCancelled($meeting, $reason);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Meeting cancelled successfully.',
                'meeting' => ['id' => $meeting->id, 'status' => $meeting->status],
            ]);
        }

        return back()->with('success', 'Meeting cancelled successfully.');
    }

    /**
     * Record meeting attendance and outcome (accessible to Sales Person AND Sales Head).
     */
    public function recordOutcome(Request $request, Meeting $meeting): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canAccessMeeting($meeting)) {
            abort(403, 'Unauthorized to record outcomes for this meeting.');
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

        DB::transaction(function () use ($meeting, $validated, $user, $request) {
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

            $ownerId = $meeting->sales_person_id ?: ($meeting->closer_id ?: $user->id);
            MeetingOutcome::updateOrCreate(
                ['meeting_id' => $meeting->id],
                [
                    'lead_id' => $meeting->lead_id,
                    'closer_id' => $ownerId,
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
            if ($newMeetingStatus === 'cancelled') {
                // no progression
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

                $meeting->lead->update([
                    'status' => $leadStatusMap[$outcome] ?? 'meeting_completed',
                    'next_follow_up_date' => !empty($validated['next_follow_up_at']) ? Carbon::parse($validated['next_follow_up_at']) : null,
                ]);

                if (in_array($outcome, ['follow_up_required', 'demo_requested', 'proposal_requested', 'negotiation'], true)) {
                    FollowUp::updateOrCreate(
                        ['lead_id' => $meeting->lead_id, 'meeting_id' => $meeting->id],
                        [
                            'assigned_to' => $ownerId,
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

        $this->achievementService->evaluateUser($meeting->salesPerson ?? $user);

        return back()->with('success', 'Meeting attendance & outcome recorded successfully.');
    }
}
