<?php

namespace App\Http\Controllers;

use App\Jobs\SendMeetingInvitationEmailsJob;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\MeetingInvitee;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditService;
use App\Services\CloserAvailabilityService;
use App\Services\DncService;
use App\Services\GoogleCalendarService;
use App\Services\NotificationService;
use App\Services\SlackService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FollowUpMeetingController extends Controller
{
    public function __construct(
        protected CloserAvailabilityService $availabilityService,
        protected GoogleCalendarService $googleCalendarService,
        protected NotificationService $notificationService,
        protected DncService $dncService,
        protected SlackService $slackService
    ) {}

    public function create(Lead $lead): View
    {
        $user = Auth::user();
        if (!$user->canAccessLead($lead)) {
            abort(403, 'You are not assigned to this lead.');
        }

        $defaultDuration = (int) SystemSetting::get('default_meeting_duration', '60');
        $timezones = \DateTimeZone::listIdentifiers();
        $salesHeads = $this->availabilityService->getAllActiveSalesHeads();
        $salesHeads->load('calendarConnection');
        $googleMapsApiKey = trim((string) (SystemSetting::get('google_maps_api_key') ?: config('services.google_maps.api_key', '')));
        $googleConfigured = $this->googleCalendarService->isConfigured();
        $myGoogleConnection = $user->calendarConnection;

        return view('meetings.followup_create', compact('lead', 'defaultDuration', 'timezones', 'salesHeads', 'googleMapsApiKey', 'googleConfigured', 'myGoogleConnection'));
    }

    public function store(Request $request, Lead $lead): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canAccessLead($lead)) {
            abort(403, 'Unauthorized: You are not assigned to this lead.');
        }

        if ($lead->isDnc() || $this->dncService->findDncMatch($lead->phone_normalized ?: $lead->phone, $lead->email, $lead->website)) {
            return back()->withInput()->withErrors(['meeting_time' => 'Cannot book follow-up: Contact is in Global DNC Registry.']);
        }
        if ($lead->isUnderNotInterestedRestriction()) {
            return back()->withInput()->withErrors(['meeting_time' => 'Cannot book follow-up: Contact is under a Not Interested hold.']);
        }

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
            'meeting_mode' => ['required', 'in:online,physical'],
            'meeting_date' => ['required', 'date_format:Y-m-d'],
            'meeting_time' => ['required', 'date_format:H:i'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:240'],
            'client_timezone' => ['required', 'string', 'timezone:all'],
            'sales_head_id' => ['nullable', 'exists:users,id'],
            'meeting_type' => ['required', 'in:demo,proposal,negotiation,follow_up'],
            'agenda' => ['required', 'string'],
            'notes' => ['nullable', 'string'],
            'location_address' => ['required_if:meeting_mode,physical', 'nullable', 'string', 'max:500'],
            'location_details' => ['nullable', 'string', 'max:255'],
            'location_place_id' => ['nullable', 'string', 'max:255'],
            'location_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'location_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'location_maps_url' => ['nullable', 'url', 'max:1000'],
            'invitees' => ['nullable', 'array', 'max:15'],
            'invitees.*.email' => ['required_with:invitees.*.name,invitees.*.role_label', 'nullable', 'email', 'max:255'],
            'invitees.*.name' => ['nullable', 'string', 'max:150'],
            'invitees.*.role_label' => ['nullable', 'string', 'max:80'],
        ]);

        $duration = (int) ($validated['duration_minutes'] ?? SystemSetting::get('default_meeting_duration', '60'));
        $clientTime = Carbon::parse($validated['meeting_date'] . ' ' . $validated['meeting_time'], $validated['client_timezone']);
        $startUtc = $clientTime->copy()->setTimezone('UTC');
        $endUtc = $startUtc->copy()->addMinutes($duration);

        if ($startUtc->isPast()) {
            return back()->withInput()->withErrors(['meeting_time' => 'Meeting date and time cannot be in the past.']);
        }

        $salesHead = !empty($validated['sales_head_id'])
            ? User::with('role')->find($validated['sales_head_id'])
            : $this->availabilityService->getActiveSalesHead();

        if (!$salesHead) {
            return back()->withInput()->withErrors(['sales_head_id' => 'An active Sales Head is mandatory for every meeting.']);
        }

        $salesPerson = $user->isSalesPerson() ? $user : ($lead->assignedSalesPerson ?? $user);
        $organizerUser = $salesPerson ?? $salesHead;

        if ($validated['meeting_mode'] === 'online' && $this->googleCalendarService->isConfigured()) {
            $orgCheck = $this->googleCalendarService->validateOrganizerForOnlineBooking($salesPerson, $salesHead);
            if (!$orgCheck['ok']) {
                return back()->withInput()->withErrors(['meeting_mode' => (string) $orgCheck['message']]);
            }
            $organizerUser = $orgCheck['organizer'] ?? $organizerUser;
        }

        $mapsUrl = $validated['meeting_mode'] === 'physical'
            ? (!empty($validated['location_maps_url']) ? trim($validated['location_maps_url']) : Meeting::buildGoogleMapsUrl(
                $validated['location_address'] ?? null,
                $validated['location_place_id'] ?? null,
                isset($validated['location_lat']) ? (float) $validated['location_lat'] : null,
                isset($validated['location_lng']) ? (float) $validated['location_lng'] : null
            ))
            : null;

        $conflictError = null;
        $meeting = DB::transaction(function () use (
            $lead, $salesPerson, $salesHead, $organizerUser, $startUtc, $endUtc, $duration, $validated, $mapsUrl, $user, &$conflictError
        ) {
            User::whereKey($salesHead->id)->lockForUpdate()->first();
            if ($salesPerson->id !== $salesHead->id) {
                User::whereKey($salesPerson->id)->lockForUpdate()->first();
            }

            $duplicateForLead = Meeting::where('lead_id', $lead->id)
                ->where('status', 'confirmed')
                ->where('scheduled_start_utc', '<', $endUtc)
                ->where('scheduled_end_utc', '>', $startUtc)
                ->exists();
            if ($duplicateForLead) {
                $conflictError = 'A confirmed meeting for this lead is already scheduled during this time slot.';
                return null;
            }

            if ($msg = $this->availabilityService->hasHardSchedulingConflict($salesHead, $startUtc, $endUtc)) {
                $conflictError = $msg;
                return null;
            }
            if ($salesPerson->id !== $salesHead->id && ($msg = $this->availabilityService->hasHardSchedulingConflict($salesPerson, $startUtc, $endUtc))) {
                $conflictError = $msg;
                return null;
            }

            $isPhysical = $validated['meeting_mode'] === 'physical';
            $meeting = Meeting::create([
                'lead_id' => $lead->id,
                'booked_by_id' => $user->id,
                'sales_person_id' => $salesPerson->isSalesPerson() ? $salesPerson->id : null,
                'closer_id' => $salesPerson->id,
                'sales_head_id' => $salesHead->id,
                'organizer_user_id' => $organizerUser?->id,
                'meeting_mode' => $validated['meeting_mode'],
                'meeting_provider' => $isPhysical ? Meeting::PROVIDER_PHYSICAL : Meeting::PROVIDER_GOOGLE_MEET,
                'google_meet_status' => $isPhysical ? 'not_applicable' : 'pending',
                'location_address' => $isPhysical ? trim((string) $validated['location_address']) : null,
                'location_details' => $isPhysical && !empty($validated['location_details']) ? trim((string) $validated['location_details']) : null,
                'location_place_id' => $isPhysical ? ($validated['location_place_id'] ?? null) : null,
                'location_lat' => $isPhysical ? ($validated['location_lat'] ?? null) : null,
                'location_lng' => $isPhysical ? ($validated['location_lng'] ?? null) : null,
                'location_maps_url' => $mapsUrl,
                'title' => ucfirst($validated['meeting_type']) . ' Meeting: ' . $lead->business_name,
                'agenda' => $validated['agenda'],
                'notes' => $validated['notes'] ?? null,
                'scheduled_start_utc' => $startUtc,
                'scheduled_end_utc' => $endUtc,
                'duration_minutes' => $duration,
                'client_timezone' => $validated['client_timezone'],
                'closer_timezone' => $salesPerson->timezone ?: 'Asia/Karachi',
                'status' => 'confirmed',
                'is_first_meeting' => false,
            ]);

            foreach (($validated['invitees'] ?? []) as $inv) {
                $email = strtolower(trim((string) ($inv['email'] ?? '')));
                if ($email === '') {
                    continue;
                }
                MeetingInvitee::firstOrCreate(
                    ['meeting_id' => $meeting->id, 'email' => $email],
                    [
                        'name' => !empty($inv['name']) ? trim((string) $inv['name']) : null,
                        'role_label' => !empty($inv['role_label']) ? trim((string) $inv['role_label']) : 'Team Member',
                    ]
                );
            }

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
                'mode' => $meeting->meeting_mode,
                'type' => $validated['meeting_type'],
                'start_utc' => $startUtc->toIso8601String(),
            ], $user);

            return $meeting;
        });

        if (!$meeting) {
            return back()->withInput()->withErrors(['meeting_time' => $conflictError ?: 'Selected time slot has a scheduling conflict.']);
        }

        $this->googleCalendarService->syncMeeting($meeting);
        $meeting->refresh();

        $this->notificationService->notifyMeetingScheduled($meeting);
        $this->slackService->notifyMeetingScheduled($meeting);
        SendMeetingInvitationEmailsJob::dispatch($meeting->id);

        return redirect()->route('meetings.show', $meeting->id)->with('success', 'Follow-up meeting booked, Google Calendar synced, and invitations sent!');
    }
}
