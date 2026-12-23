<?php

namespace App\Services;

use App\Events\CrmNotificationCreated;
use App\Jobs\SendMobilePushNotificationJob;
use App\Jobs\SendWebPushNotificationJob;
use App\Models\MobilePushToken;
use App\Models\CrmNotification;
use App\Models\DealClosureRequest;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MeetingReminder;
use App\Models\PushSubscription;
use App\Models\ReschedulingRequest;
use App\Models\TeamAnnouncement;
use App\Models\User;
use App\Models\UserNotificationPreference;
use Illuminate\Support\Facades\Auth;

class NotificationService
{
    /**
     * Send an in-app notification to a user, trigger real-time event, and queue Browser Web Push
     * while preserving 100% backward compatibility with all existing callers.
     */
    public function sendInApp(
        User $user,
        string $title,
        string $message,
        string $type = 'general',
        ?string $actionUrl = null,
        ?array $data = null,
        ?User $actor = null,
        ?string $severity = null,
        ?string $category = null,
        ?string $dedupeKey = null
    ): CrmNotification {
        $resolvedSeverity = $severity ?: $this->inferSeverity($type);
        $resolvedCategory = $category ?: $this->inferCategory($type);

        // Automatically capture acting user unless explicitly marked as system-generated (e.g. scheduled reminders/achievements)
        $isSystemGenerated = !empty($data['system_generated']);
        if (!$actor && !$isSystemGenerated && Auth::check()) {
            $actor = Auth::user();
        }

        // Duplicate prevention: if an identical dedupe_key was already sent recently for this user, return existing record
        if (!empty($dedupeKey)) {
            $existing = CrmNotification::where('user_id', $user->id)
                ->where('dedupe_key', $dedupeKey)
                ->where('created_at', '>=', now()->subHours(6))
                ->orderByDesc('id')
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        $notification = CrmNotification::create([
            'user_id' => $user->id,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'severity' => $resolvedSeverity,
            'category' => $resolvedCategory,
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name,
            'action_url' => $actionUrl,
            'dedupe_key' => $dedupeKey,
            'data' => $data,
        ]);

        // Broadcast Laravel event (fail-safe non-blocking)
        try {
            event(new CrmNotificationCreated($notification));
        } catch (\Throwable $e) {
            // Never disrupt core CRM transaction if broadcast driver is unavailable
        }

        // Dispatch queued Web Push & Mobile Push delivery ONLY when recipient has push enabled, category allowed, and active device registrations
        try {
            $isForceTest = !empty($data['force_test']);
            $isSelfAction = $notification->isSelfAction();

            if ($isForceTest || !$isSelfAction) {
                $hasWebPush = PushSubscription::where('user_id', $user->id)->exists();
                $hasMobilePush = MobilePushToken::where('user_id', $user->id)->where('is_active', true)->exists();

                if ($hasWebPush || $hasMobilePush) {
                    $pref = UserNotificationPreference::forUser($user);
                    $categoryAllowed = $pref->isCategoryEnabled($resolvedCategory);
                    $quietNow = $pref->isInQuietHours($user->timezone);

                    if ($hasWebPush && ($isForceTest || ($pref->browser_push_enabled && $categoryAllowed && !$quietNow))) {
                        SendWebPushNotificationJob::dispatch($notification->id);
                    }

                    if ($hasMobilePush && ($isForceTest || ($pref->mobile_push_enabled && $categoryAllowed && !$quietNow))) {
                        SendMobilePushNotificationJob::dispatch($notification->id);
                    }
                }
            }
        } catch (\Throwable $e) {
            // Strict non-blocking guarantee
        }

        return $notification;
    }

    /**
     * Schedule 24-hour and 30-minute meeting reminders
     */
    public function scheduleMeetingReminders(Meeting $meeting): void
    {
        $startUtc = $meeting->scheduled_start_utc;

        // 1. 24-hour reminder
        $reminder24h = $startUtc->copy()->subHours(24);
        if ($reminder24h->isFuture()) {
            MeetingReminder::updateOrCreate(
                ['meeting_id' => $meeting->id, 'reminder_type' => '24_hours'],
                ['scheduled_at_utc' => $reminder24h, 'status' => 'pending']
            );
        }

        // 2. 30-minute reminder
        $reminder30m = $startUtc->copy()->subMinutes(30);
        if ($reminder30m->isFuture()) {
            MeetingReminder::updateOrCreate(
                ['meeting_id' => $meeting->id, 'reminder_type' => '30_minutes'],
                ['scheduled_at_utc' => $reminder30m, 'status' => 'pending']
            );
        }
    }

    /**
     * Cancel all active reminders when meeting is rescheduled or cancelled
     */
    public function cancelMeetingReminders(Meeting $meeting): void
    {
        MeetingReminder::where('meeting_id', $meeting->id)
            ->where('status', 'pending')
            ->update(['status' => 'cancelled']);
    }

    /**
     * Handle first meeting & follow-up meeting notifications across Closer, Sales Head, and Booker
     */
    public function notifyMeetingScheduled(Meeting $meeting): void
    {
        $closer = $meeting->closer;
        $salesHead = $meeting->salesHead;
        $booker = $meeting->bookedBy;
        $actor = Auth::user() ?? ($meeting->is_first_meeting ? $booker : ($closer ?? $salesHead));
        $clientName = $meeting->lead->business_name;
        $meetingUrl = route('meetings.show', $meeting->id);
        $meetingLabel = $meeting->is_first_meeting ? 'First Consultation' : 'Follow-up Meeting';
        $isSalesHeadFallback = (bool) $meeting->assigned_to_sales_head || $closer === null;

        // In-App Notification to Closer (when a Closer is assigned)
        if ($closer) {
            $closerLocalTime = $meeting->getLocalStart($closer->timezone ?: 'UTC')->format('M d, Y g:i A T');
            $this->sendInApp(
                $closer,
                "New {$meetingLabel}: {$clientName}",
                "{$actor?->name} scheduled a {$meetingLabel} with {$clientName} on {$closerLocalTime}.",
                'meeting_booked',
                $meetingUrl,
                ['meeting_id' => $meeting->id, 'lead_id' => $meeting->lead_id],
                $actor,
                'info',
                'meetings',
                "meeting_booked:{$meeting->id}:closer:{$closer->id}"
            );
        }

        // In-App Notification to Sales Head / Admin (each Admin notified strictly once)
        $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->get();
        foreach ($admins as $admin) {
            $adminLocalTime = $meeting->getLocalStart($admin->timezone ?: 'UTC')->format('M d, Y g:i A T');
            $adminMsg = $isSalesHeadFallback
                ? "Assigned to Sales Head (no Closer available): {$meetingLabel} with {$clientName} on {$adminLocalTime}. Booked by {$booker?->name}."
                : "Meeting with {$clientName} on {$adminLocalTime} with Closer {$closer?->name}.";

            $this->sendInApp(
                $admin,
                ($isSalesHeadFallback ? "[Sales Head Assigned] {$meetingLabel}: {$clientName}" : "{$meetingLabel} Scheduled: {$clientName}"),
                $adminMsg,
                'meeting_booked',
                $meetingUrl,
                [
                    'meeting_id' => $meeting->id,
                    'lead_id' => $meeting->lead_id,
                    'assigned_to_sales_head' => $isSalesHeadFallback,
                ],
                $actor,
                $isSalesHeadFallback ? 'warning' : 'info',
                'meetings',
                "meeting_booked:{$meeting->id}:admin:{$admin->id}"
            );
        }

        // In-App Notification to Booker (if distinct from closer/admin already notified — never includes join link)
        if ($booker && $booker->id !== $closer?->id && !$booker->isAdmin()) {
            $bookerLocalTime = $meeting->getLocalStart($booker->timezone ?: 'UTC')->format('M d, Y g:i A T');
            $assigneeText = $isSalesHeadFallback
                ? ('Sales Head (' . ($salesHead?->name ?? 'Sales Head') . ')')
                : ('Closer ' . $closer?->name);

            $this->sendInApp(
                $booker,
                "{$meetingLabel} Confirmed: {$clientName}",
                "Meeting with {$clientName} is confirmed for {$bookerLocalTime}, assigned to {$assigneeText}.",
                'meeting_booked',
                $meetingUrl,
                [
                    'meeting_id' => $meeting->id,
                    'lead_id' => $meeting->lead_id,
                    'assigned_to_sales_head' => $isSalesHeadFallback,
                ],
                $actor,
                'success',
                'meetings',
                "meeting_booked:{$meeting->id}:booker:{$booker->id}"
            );
        }

        // Schedule automated background reminders (24h & 30m)
        $this->scheduleMeetingReminders($meeting);
    }

    /**
     * Notify Sales Head, assigned Closer (if any), and Booker when a meeting is cancelled
     */
    public function notifyMeetingCancelled(Meeting $meeting, User $actor, string $reason): void
    {
        $clientName = $meeting->lead?->business_name ?? 'Prospect';
        $meetingUrl = route('meetings.show', $meeting->id);

        $recipients = collect();
        if ($meeting->closer) {
            $recipients->push($meeting->closer);
        }
        if ($meeting->bookedBy) {
            $recipients->push($meeting->bookedBy);
        }
        $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->get();
        $recipients = $recipients->merge($admins)->unique('id');

        foreach ($recipients as $recipient) {
            $localTime = $meeting->getLocalStart($recipient->timezone ?: 'UTC')->format('M d, Y g:i A T');
            $this->sendInApp(
                $recipient,
                "Meeting Cancelled: {$clientName}",
                "{$actor->name} cancelled the meeting with {$clientName} ({$localTime}). Reason: {$reason}",
                'meeting_cancelled',
                $meetingUrl,
                ['meeting_id' => $meeting->id, 'lead_id' => $meeting->lead_id],
                $actor,
                'warning',
                'meetings',
                "meeting_cancelled:{$meeting->id}:user:{$recipient->id}"
            );
        }
    }

    /**
     * Notify Booker when assigned Closer (or Admin) approves a booked meeting as Qualified
     */
    public function notifyMeetingQualified(Meeting $meeting, User $reviewer): void
    {
        $booker = $meeting->bookedBy;
        $clientName = $meeting->lead?->business_name ?? 'Prospect';
        $meetingUrl = route('meetings.show', $meeting->id);

        if ($booker && (int) $booker->id !== (int) $reviewer->id) {
            $this->sendInApp(
                $booker,
                "Booking Qualified: {$clientName}",
                "{$reviewer->name} verified your booking for {$clientName} as Qualified. It now counts toward your targets and progress!",
                'meeting_qualified',
                $meetingUrl,
                [
                    'meeting_id' => $meeting->id,
                    'lead_id' => $meeting->lead_id,
                    'qualification_status' => Meeting::QUALIFICATION_QUALIFIED,
                ],
                $reviewer,
                'success',
                'meetings',
                "meeting_qualified:{$meeting->id}:booker:{$booker->id}"
            );
        }
    }

    /**
     * Notify Admin / Sales Head in URGENT mode (and inform Booker) when Closer flags a meeting for Disqualification Approval
     */
    public function notifyDisqualificationRequested(Meeting $meeting, User $closer, string $reason): void
    {
        $clientName = $meeting->lead?->business_name ?? 'Prospect';
        $booker = $meeting->bookedBy;
        $meetingUrl = route('meetings.show', $meeting->id);

        $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))
            ->where('status', 'active')
            ->get();

        foreach ($admins as $admin) {
            $this->sendInApp(
                $admin,
                "URGENT Disqualification Approval: {$clientName}",
                "Closer {$closer->name} requested disqualification for {$clientName} (Booked by {$booker?->name}). Reason: {$reason}",
                'disqualification_requested',
                $meetingUrl,
                [
                    'meeting_id' => $meeting->id,
                    'lead_id' => $meeting->lead_id,
                    'closer_id' => $closer->id,
                    'reason' => $reason,
                    'urgent' => true,
                ],
                $closer,
                'urgent',
                'meetings',
                "disqual_req:{$meeting->id}:admin:{$admin->id}"
            );
        }

        if ($booker && (int) $booker->id !== (int) $closer->id) {
            $this->sendInApp(
                $booker,
                "Booking Sent to Admin for Qualification Review: {$clientName}",
                "Closer {$closer->name} flagged {$clientName} for disqualification review. Reason: {$reason}. Pending Admin decision.",
                'disqualification_requested',
                $meetingUrl,
                [
                    'meeting_id' => $meeting->id,
                    'lead_id' => $meeting->lead_id,
                    'qualification_status' => Meeting::QUALIFICATION_DISQUALIFICATION_PENDING,
                ],
                $closer,
                'warning',
                'meetings',
                "disqual_req:{$meeting->id}:booker:{$booker->id}"
            );
        }
    }

    /**
     * Notify Booker & Closer once Admin / Sales Head approves or rejects a Disqualification Request
     */
    public function notifyDisqualificationDecision(Meeting $meeting, User $admin, string $decision, ?string $adminNotes = null): void
    {
        $clientName = $meeting->lead?->business_name ?? 'Prospect';
        $booker = $meeting->bookedBy;
        $closer = $meeting->closer;
        $meetingUrl = route('meetings.show', $meeting->id);
        $notesSuffix = $adminNotes ? " Admin Notes: {$adminNotes}" : '';

        if ($decision === 'approved') {
            if ($booker) {
                $this->sendInApp(
                    $booker,
                    "Booking Disqualified by Admin: {$clientName}",
                    "Admin {$admin->name} approved disqualification for {$clientName}. Reason: {$meeting->disqualification_reason}.{$notesSuffix} This booking will not count toward your targets.",
                    'meeting_disqualified',
                    $meetingUrl,
                    [
                        'meeting_id' => $meeting->id,
                        'lead_id' => $meeting->lead_id,
                        'qualification_status' => Meeting::QUALIFICATION_DISQUALIFIED,
                    ],
                    $admin,
                    'urgent',
                    'meetings',
                    "disqual_dec_approved:{$meeting->id}:booker:{$booker->id}"
                );
            }
            if ($closer && (int) $closer->id !== (int) $admin->id) {
                $this->sendInApp(
                    $closer,
                    "Disqualification Approved: {$clientName}",
                    "Admin {$admin->name} approved your disqualification request for {$clientName}.{$notesSuffix}",
                    'meeting_disqualified',
                    $meetingUrl,
                    [
                        'meeting_id' => $meeting->id,
                        'lead_id' => $meeting->lead_id,
                        'qualification_status' => Meeting::QUALIFICATION_DISQUALIFIED,
                    ],
                    $admin,
                    'info',
                    'meetings',
                    "disqual_dec_approved:{$meeting->id}:closer:{$closer->id}"
                );
            }
        } else {
            if ($booker) {
                $this->sendInApp(
                    $booker,
                    "Booking Confirmed Qualified by Admin: {$clientName}",
                    "Admin {$admin->name} rejected the disqualification request for {$clientName}. Your booking is Qualified and counts toward your targets and progress!{$notesSuffix}",
                    'disqualification_rejected',
                    $meetingUrl,
                    [
                        'meeting_id' => $meeting->id,
                        'lead_id' => $meeting->lead_id,
                        'qualification_status' => Meeting::QUALIFICATION_QUALIFIED,
                    ],
                    $admin,
                    'success',
                    'meetings',
                    "disqual_dec_rejected:{$meeting->id}:booker:{$booker->id}"
                );
            }
            if ($closer && (int) $closer->id !== (int) $admin->id) {
                $this->sendInApp(
                    $closer,
                    "Disqualification Overruled — Meeting Qualified: {$clientName}",
                    "Admin {$admin->name} rejected your disqualification request for {$clientName}. The meeting remains Confirmed and Qualified.{$notesSuffix}",
                    'disqualification_rejected',
                    $meetingUrl,
                    [
                        'meeting_id' => $meeting->id,
                        'lead_id' => $meeting->lead_id,
                        'qualification_status' => Meeting::QUALIFICATION_QUALIFIED,
                    ],
                    $admin,
                    'warning',
                    'meetings',
                    "disqual_dec_rejected:{$meeting->id}:closer:{$closer->id}"
                );
            }
        }
    }

    /**
     * Notify Admins (and assigned Closer) on Rescheduling Request
     */
    public function notifyRescheduleRequested(ReschedulingRequest $request): void
    {
        $meeting = $request->meeting;
        $booker = $request->requestedBy;
        $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->get();

        foreach ($admins as $admin) {
            $this->sendInApp(
                $admin,
                'Rescheduling Request: ' . $meeting->lead->business_name,
                "Booker {$booker->name} requested to reschedule {$meeting->lead->business_name}. Reason: {$request->reason}",
                'reschedule_requested',
                route('rescheduling.show', $request->id),
                ['rescheduling_request_id' => $request->id, 'meeting_id' => $meeting->id],
                $booker,
                'warning',
                'rescheduling',
                "reschedule_req:{$request->id}:admin:{$admin->id}"
            );
        }
    }

    /**
     * Notify relevant stakeholders on Rescheduling approval, decline, alternative proposal, or acceptance
     */
    public function notifyRescheduleDecision(ReschedulingRequest $req, string $decision, User $actor, ?string $notes = null): void
    {
        $meeting = $req->meeting;
        $clientName = $meeting->lead->business_name;
        $meetingUrl = route('meetings.show', $meeting->id);
        $reqUrl = route('rescheduling.show', $req->id);

        if ($decision === 'approved') {
            if ($req->requestedBy) {
                $this->sendInApp(
                    $req->requestedBy,
                    'Rescheduling Approved: ' . $clientName,
                    'Your rescheduling request was approved and the meeting slot has been updated.',
                    'meeting_rescheduled',
                    $meetingUrl,
                    ['meeting_id' => $meeting->id],
                    $actor,
                    'success',
                    'rescheduling',
                    "reschedule_approved:{$req->id}:booker:{$req->requestedBy->id}"
                );
            }
            if ($meeting->closer && $meeting->closer->id !== $req->requested_by) {
                $closerLocal = $meeting->getLocalStart($meeting->closer->timezone ?: 'UTC')->format('M d, Y g:i A T');
                $this->sendInApp(
                    $meeting->closer,
                    'Meeting Rescheduled: ' . $clientName,
                    "Meeting with {$clientName} has been moved to {$closerLocal}.",
                    'meeting_rescheduled',
                    $meetingUrl,
                    ['meeting_id' => $meeting->id],
                    $actor,
                    'warning',
                    'rescheduling',
                    "reschedule_approved:{$req->id}:closer:{$meeting->closer->id}"
                );
            }
        } elseif ($decision === 'declined') {
            if ($req->requestedBy) {
                $this->sendInApp(
                    $req->requestedBy,
                    'Rescheduling Declined: ' . $clientName,
                    'Admin declined the rescheduling request. Reason: ' . ($notes ?: 'Original slot remains active.'),
                    'meeting_rescheduled',
                    $meetingUrl,
                    ['meeting_id' => $meeting->id],
                    $actor,
                    'urgent',
                    'rescheduling',
                    "reschedule_declined:{$req->id}:booker:{$req->requestedBy->id}"
                );
            }
        } elseif ($decision === 'alternative_suggested') {
            if ($req->requestedBy) {
                $this->sendInApp(
                    $req->requestedBy,
                    'Alternative Meeting Time Suggested: ' . $clientName,
                    'Admin suggested an alternative time slot. Please review and respond.',
                    'meeting_rescheduled',
                    $reqUrl,
                    ['rescheduling_request_id' => $req->id],
                    $actor,
                    'warning',
                    'rescheduling',
                    "reschedule_alt:{$req->id}:booker:{$req->requestedBy->id}"
                );
            }
        } elseif ($decision === 'alternative_accepted') {
            $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->get();
            foreach ($admins as $admin) {
                $this->sendInApp(
                    $admin,
                    'Alternative Slot Accepted: ' . $clientName,
                    "{$actor->name} accepted the suggested alternative time for {$clientName}.",
                    'meeting_rescheduled',
                    $meetingUrl,
                    ['meeting_id' => $meeting->id],
                    $actor,
                    'success',
                    'rescheduling',
                    "reschedule_alt_acc:{$req->id}:admin:{$admin->id}"
                );
            }
            if ($meeting->closer) {
                $closerLocal = $meeting->getLocalStart($meeting->closer->timezone ?: 'UTC')->format('M d, Y g:i A T');
                $this->sendInApp(
                    $meeting->closer,
                    'Meeting Rescheduled: ' . $clientName,
                    "Meeting with {$clientName} moved to {$closerLocal} (alternative slot accepted).",
                    'meeting_rescheduled',
                    $meetingUrl,
                    ['meeting_id' => $meeting->id],
                    $actor,
                    'warning',
                    'rescheduling',
                    "reschedule_alt_acc:{$req->id}:closer:{$meeting->closer->id}"
                );
            }
        } elseif ($decision === 'alternative_declined') {
            $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->get();
            foreach ($admins as $admin) {
                $this->sendInApp(
                    $admin,
                    'Alternative Slot Declined: ' . $clientName,
                    "{$actor->name} declined the suggested alternative time. Original meeting stays confirmed.",
                    'meeting_rescheduled',
                    $reqUrl,
                    ['rescheduling_request_id' => $req->id],
                    $actor,
                    'warning',
                    'rescheduling',
                    "reschedule_alt_dec:{$req->id}:admin:{$admin->id}"
                );
            }
        }
    }

    /**
     * Notify Closer, Admin & Original Booker on Deal Closure submission/return/approval
     */
    public function notifyDealStatus(DealClosureRequest $deal, string $action, ?string $notes = null): void
    {
        $closer = $deal->closer;
        $actor = Auth::user();
        $url = route('deals.show', $deal->id);
        $amountFormatted = $deal->currency . ' ' . number_format((float) $deal->deal_amount, 2);
        $businessName = $deal->lead->business_name;

        if ($action === 'submitted') {
            $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->get();
            foreach ($admins as $admin) {
                $this->sendInApp(
                    $admin,
                    'Deal Closure Request Submitted',
                    "Closer {$closer->name} submitted a deal closure request of {$amountFormatted} for {$businessName}.",
                    'deal_submitted',
                    $url,
                    ['deal_id' => $deal->id, 'version' => $deal->current_version],
                    $actor ?? $closer,
                    'urgent',
                    'deals',
                    "deal_submitted:{$deal->id}:v{$deal->current_version}:admin:{$admin->id}"
                );
            }
        } elseif ($action === 'approved') {
            if ($closer) {
                $this->sendInApp(
                    $closer,
                    'Deal Approved: ' . $businessName,
                    "Your deal for {$businessName} ({$amountFormatted}) was officially approved by Sales Head!",
                    'deal_approved',
                    $url,
                    ['deal_id' => $deal->id],
                    $actor,
                    'success',
                    'deals',
                    "deal_approved:{$deal->id}:closer:{$closer->id}"
                );
            }
            $booker = $deal->lead?->assignedBooker;
            if ($booker && $booker->id !== $closer?->id && !$booker->isAdmin()) {
                $this->sendInApp(
                    $booker,
                    'Booked Lead Closed & Won: ' . $businessName,
                    "Congratulations! Your lead {$businessName} was closed and approved by Sales Head.",
                    'deal_approved',
                    route('leads.show', $deal->lead_id),
                    ['deal_id' => $deal->id, 'lead_id' => $deal->lead_id],
                    $actor,
                    'success',
                    'deals',
                    "deal_approved:{$deal->id}:booker:{$booker->id}"
                );
            }
        } elseif ($action === 'returned') {
            if ($closer) {
                $this->sendInApp(
                    $closer,
                    'Deal Returned with Questions: ' . $businessName,
                    "Sales Head returned your deal package for {$businessName}. Notes: {$notes}",
                    'deal_returned',
                    $url,
                    ['deal_id' => $deal->id],
                    $actor,
                    'warning',
                    'deals',
                    "deal_returned:{$deal->id}:v{$deal->current_version}:closer:{$closer->id}"
                );
            }
        }
    }

    /**
     * Notify user when assigned a new lead (respecting role visibility)
     */
    public function notifyLeadAssigned(Lead $lead, User $recipient, ?User $actor = null, string $roleLabel = 'Booker'): void
    {
        if ($actor && $actor->id === $recipient->id) {
            return;
        }

        $this->sendInApp(
            $recipient,
            'New Lead Assigned: ' . $lead->business_name,
            ($actor ? "{$actor->name} assigned" : 'You have been assigned') . " {$lead->business_name} to you as {$roleLabel}.",
            'lead_assigned',
            route('leads.show', $lead->id),
            ['lead_id' => $lead->id],
            $actor,
            'info',
            'leads',
            "lead_assigned:{$lead->id}:to:{$recipient->id}"
        );
    }

    /**
     * Notify relevant authorized stakeholders when a lead's status / pipeline stage changes
     */
    public function notifyLeadStatusChanged(Lead $lead, string $oldStatus, string $newStatus, User $actor): void
    {
        if ($oldStatus === $newStatus) {
            return;
        }

        $prettyNew = ucwords(str_replace('_', ' ', $newStatus));
        $severity = match ($newStatus) {
            'demo_requested', 'proposal_requested', 'negotiation' => 'info',
            'deal_lost', 'not_interested' => 'warning',
            default => 'info',
        };

        $recipients = collect();
        if ($lead->assignedBooker && $lead->assignedBooker->id !== $actor->id) {
            $recipients->push($lead->assignedBooker);
        }
        if ($lead->assignedCloser && $lead->assignedCloser->id !== $actor->id) {
            $recipients->push($lead->assignedCloser);
        }
        if (in_array($newStatus, ['demo_requested', 'proposal_requested', 'negotiation'], true)) {
            $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))
                ->where('status', 'active')
                ->where('id', '!=', $actor->id)
                ->get();
            $recipients = $recipients->merge($admins);
        }

        foreach ($recipients->unique('id') as $recipient) {
            $this->sendInApp(
                $recipient,
                "Lead Stage Updated: {$lead->business_name}",
                "{$actor->name} updated {$lead->business_name} status to {$prettyNew}.",
                'lead_status_changed',
                route('leads.show', $lead->id),
                ['lead_id' => $lead->id, 'old_status' => $oldStatus, 'new_status' => $newStatus],
                $actor,
                $severity,
                'leads',
                "lead_status:{$lead->id}:{$newStatus}:to:{$recipient->id}"
            );
        }
    }

    /**
     * Notify assigned user for due follow-up reminders (idempotent via dedupe_key)
     */
    public function notifyFollowUpReminder(FollowUp $followUp): void
    {
        $assignee = $followUp->assignedUser;
        if (!$assignee || $assignee->status !== 'active') {
            return;
        }

        $businessName = $followUp->lead?->business_name ?? 'Prospect';
        $dueLabel = $followUp->due_date
            ? $followUp->due_date->copy()->setTimezone($assignee->timezone ?: 'UTC')->format('M d, g:i A T')
            : 'Due soon';

        $this->sendInApp(
            $assignee,
            'Follow-up Reminder: ' . $businessName,
            "{$followUp->title} — Scheduled for {$dueLabel}.",
            'reminder',
            $followUp->lead_id ? route('leads.show', $followUp->lead_id) : route('dashboard'),
            ['follow_up_id' => $followUp->id, 'lead_id' => $followUp->lead_id, 'system_generated' => true],
            null,
            'warning',
            'reminders',
            "followup_reminder:{$followUp->id}:" . now()->format('Y-m-d')
        );
    }

    /**
     * Notify active team members when Admin publishes a Team Hub announcement or recognition
     */
    public function notifyAnnouncement(TeamAnnouncement $post, User $author): void
    {
        $recipients = User::where('status', 'active')
            ->where('id', '!=', $author->id)
            ->get();

        $severity = match ($post->type) {
            'recognition', 'monthly_winner' => 'success',
            'target_reminder' => 'warning',
            default => 'info',
        };

        $shortBody = mb_strlen($post->body) > 140 ? mb_substr($post->body, 0, 137) . '...' : $post->body;

        foreach ($recipients as $recipient) {
            $this->sendInApp(
                $recipient,
                $post->title,
                $shortBody,
                'announcement',
                route('team_hub.index'),
                ['announcement_id' => $post->id, 'announcement_type' => $post->type],
                $author,
                $severity,
                'announcements',
                "announcement:{$post->id}:user:{$recipient->id}"
            );
        }
    }

    /**
     * Notify newly added employee/operator & other Admins on team account creation
     */
    public function notifyNewTeamMember(User $newUser, User $createdBy): void
    {
        $roleLabel = $newUser->role?->display_name ?? ucfirst($newUser->role?->name ?? 'Team Member');

        $this->sendInApp(
            $newUser,
            'Welcome to Sales CRM!',
            "Your {$roleLabel} account has been activated by {$createdBy->name}. Configure your timezone & notification preferences anytime.",
            'team_member',
            route('profile'),
            ['new_user_id' => $newUser->id],
            $createdBy,
            'success',
            'team',
            "welcome_user:{$newUser->id}"
        );

        $otherAdmins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))
            ->where('status', 'active')
            ->where('id', '!=', $createdBy->id)
            ->get();

        foreach ($otherAdmins as $admin) {
            $this->sendInApp(
                $admin,
                'New Team Member Added: ' . $newUser->name,
                "{$createdBy->name} added {$newUser->name} ({$roleLabel}) to the Sales CRM.",
                'team_member',
                route('users.edit', $newUser->id),
                ['new_user_id' => $newUser->id],
                $createdBy,
                'info',
                'team',
                "new_member:{$newUser->id}:admin:{$admin->id}"
            );
        }
    }

    protected function inferSeverity(string $type): string
    {
        return match ($type) {
            'deal_approved', 'achievement', 'meeting_qualified', 'disqualification_rejected' => 'success',
            'deal_submitted', 'dnc_alert', 'disqualification_requested', 'meeting_disqualified' => 'urgent',
            'deal_returned', 'reschedule_requested', 'meeting_rescheduled', 'meeting_cancelled', 'reminder' => 'warning',
            default => 'info',
        };
    }

    protected function inferCategory(string $type): string
    {
        return match ($type) {
            'lead_assigned', 'lead_status_changed', 'dnc_alert' => 'leads',
            'meeting_booked', 'meeting_cancelled', 'meeting_qualified', 'disqualification_requested', 'meeting_disqualified', 'disqualification_rejected' => 'meetings',
            'reschedule_requested', 'meeting_rescheduled' => 'rescheduling',
            'deal_submitted', 'deal_approved', 'deal_returned' => 'deals',
            'reminder' => 'reminders',
            'announcement' => 'announcements',
            'team_member' => 'team',
            'achievement' => 'achievements',
            default => 'general',
        };
    }
}
