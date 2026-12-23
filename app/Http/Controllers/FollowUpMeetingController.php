<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AlreadyClientService;
use App\Services\AuditService;
use App\Services\ClickUpService;
use App\Services\CloserAvailabilityService;
use App\Services\DncService;
use App\Services\GoogleCalendarService;
use App\Services\NotificationService;
use App\Services\ZoomService;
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
        protected ZoomService $zoomService,
        protected GoogleCalendarService $googleCalendarService,
        protected ClickUpService $clickUpService,
        protected NotificationService $notificationService,
        protected DncService $dncService,
        protected AlreadyClientService $alreadyClientService
    ) {}

    public function create(Lead $lead): View
    {
        $user = Auth::user();
        if (!$user->isCloser() && !$user->isAdmin()) {
            abort(403);
        }

        if ($user->isCloser() && $lead->assigned_closer_id !== $user->id) {
            abort(403, 'You are not assigned to this client.');
        }

        $defaultDuration = (int)SystemSetting::get('default_meeting_duration', '60');
        $timezones = \DateTimeZone::listIdentifiers();

        return view('meetings.followup_create', compact('lead', 'defaultDuration', 'timezones'));
    }

    public function store(Request $request, Lead $lead): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isCloser() && !$user->isAdmin()) {
            abort(403);
        }

        if ($user->isCloser() && (int) $lead->assigned_closer_id !== (int) $user->id) {
            abort(403, 'Unauthorized: You are not assigned to this client.');
        }

        if ($lead->isDnc() || $this->dncService->findDncMatch($lead->phone_normalized ?: $lead->phone, $lead->email, $lead->website)) {
            return back()->withInput()->withErrors(['meeting_time' => 'Cannot book follow-up: Client is in Global DNC Registry.']);
        }
        if ($lead->isAlreadyClient() || $this->alreadyClientService->findAlreadyClientMatch($lead->phone_normalized ?: $lead->phone, $lead->email, $lead->website)) {
            return back()->withInput()->withErrors(['meeting_time' => 'Cannot book follow-up: Client has already purchased a deal.']);
        }
        if ($lead->isUnderNotInterestedRestriction()) {
            return back()->withInput()->withErrors(['meeting_time' => 'Cannot book follow-up: Client is currently restricted under Not Interested.']);
        }

        $validated = $request->validate([
            'meeting_date' => ['required', 'date_format:Y-m-d'],
            'meeting_time' => ['required', 'date_format:H:i'],
            'client_timezone' => ['required', 'string', 'timezone:all'],
            'meeting_type' => ['required', 'in:demo,proposal,negotiation,follow_up'],
            'agenda' => ['required', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $duration = (int)SystemSetting::get('default_meeting_duration', '60');
        $clientTime = Carbon::parse($validated['meeting_date'] . ' ' . $validated['meeting_time'], $validated['client_timezone']);
        $startUtc = $clientTime->copy()->setTimezone('UTC');
        $endUtc = $startUtc->copy()->addMinutes($duration);

        if ($startUtc->isPast()) {
            return back()->withInput()->withErrors(['meeting_time' => 'Meeting date and time cannot be in the past.']);
        }

        // Check Closer's own availability
        $closer = $user->isCloser() ? $user : ($lead->assignedCloser ?? $user);
        $salesHead = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->first();

        $meeting = DB::transaction(function () use (
            $lead, $closer, $salesHead, $startUtc, $endUtc, $duration, $validated, $user
        ) {
            // Lock Closer row to prevent concurrent double-booking
            User::whereKey($closer->id)->lockForUpdate()->first();

            if (!$this->availabilityService->isCloserAvailable($closer, $startUtc, $endUtc)) {
                return null;
            }

            $meeting = Meeting::create([
                'lead_id' => $lead->id,
                'booked_by_id' => $lead->assigned_booker_id ?? $user->id, // Preserves original Booker attribution!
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

            // Update lead status to reflect scheduled activity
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

            // Create initial PENDING attendance record (never falsely counted as meeting_held before the meeting occurs)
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
            return back()->withInput()->withErrors(['meeting_time' => 'You are not available during this time slot (outside working hours, break time, or existing conflicting meeting).']);
        }

        // Fail-safe integrations
        $this->zoomService->createMeeting($meeting);
        $this->googleCalendarService->syncMeeting($meeting);
        $this->clickUpService->dispatchEvent('followup_meeting_scheduled', $meeting);
        $this->notificationService->notifyMeetingScheduled($meeting);

        app(\App\Services\GamificationService::class)->recordEvent(
            $user->isCloser() ? $user : $closer,
            'followup_meeting_booked',
            "followup_meeting_booked:{$meeting->id}",
            "Scheduled " . ucfirst($validated['meeting_type']) . " follow-up meeting for {$lead->business_name}",
            [
                'subject_type' => Meeting::class,
                'subject_id' => $meeting->id,
                'lead_id' => $lead->id,
                'metadata' => ['meeting_type' => $validated['meeting_type']],
            ]
        );

        return redirect()->route('meetings.show', $meeting->id)->with('success', 'Follow-up meeting booked successfully.');
    }
}
