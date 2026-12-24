<?php

namespace App\Services;

use App\Events\CrmNotificationCreated;
use App\Jobs\SendMobilePushNotificationJob;
use App\Jobs\SendWebPushNotificationJob;
use App\Models\ClientProject;
use App\Models\CrmNotification;
use App\Models\DailySalesReport;
use App\Models\DealClosureRequest;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MeetingReminder;
use App\Models\MobilePushToken;
use App\Models\PushSubscription;
use App\Models\ReschedulingRequest;
use App\Models\TeamAnnouncement;
use App\Models\User;
use App\Models\UserNotificationPreference;
use App\Models\WhatsAppConversation;
use Illuminate\Support\Facades\Auth;

class NotificationService
{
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

        $isSystemGenerated = !empty($data['system_generated']);
        if (!$actor && !$isSystemGenerated && Auth::check()) {
            $actor = Auth::user();
        }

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

        try {
            event(new CrmNotificationCreated($notification));
        } catch (\Throwable $e) {
            // Non-blocking
        }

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

    public function scheduleMeetingReminders(Meeting $meeting): void
    {
        $startUtc = $meeting->scheduled_start_utc;

        $reminder24h = $startUtc->copy()->subHours(24);
        if ($reminder24h->isFuture()) {
            MeetingReminder::updateOrCreate(
                ['meeting_id' => $meeting->id, 'reminder_type' => '24_hours'],
                ['scheduled_at_utc' => $reminder24h, 'status' => 'pending']
            );
        }

        $reminder30m = $startUtc->copy()->subMinutes(30);
        if ($reminder30m->isFuture()) {
            MeetingReminder::updateOrCreate(
                ['meeting_id' => $meeting->id, 'reminder_type' => '30_minutes'],
                ['scheduled_at_utc' => $reminder30m, 'status' => 'pending']
            );
        }
    }

    public function cancelMeetingReminders(Meeting $meeting): void
    {
        MeetingReminder::where('meeting_id', $meeting->id)
            ->where('status', 'pending')
            ->update(['status' => 'cancelled']);
    }

    /**
     * Notify Sales Person and mandatory Sales Head when an Online or Physical meeting is booked.
     */
    public function notifyMeetingScheduled(Meeting $meeting): void
    {
        $salesPerson = $meeting->salesPerson ?? $meeting->closer;
        $salesHead = $meeting->salesHead;
        $actor = Auth::user() ?? $meeting->bookedBy ?? $salesPerson ?? $salesHead;
        $clientName = $meeting->lead?->business_name ?? 'Client';
        $meetingUrl = route('meetings.show', $meeting->id);
        $modeTag = $meeting->isPhysical() ? 'Physical' : 'Online';
        $meetingLabel = $meeting->is_first_meeting ? "{$modeTag} Meeting" : "{$modeTag} Follow-up";
        $locationSummary = $meeting->isPhysical()
            ? (' at ' . ($meeting->location_address ?: 'Client Location'))
            : ($meeting->isLegacyZoom()
                ? ' (Zoom)'
                : (' (Google Meet' . ($meeting->google_meet_url ? ': ' . $meeting->google_meet_url : '') . ')'));

        if ($salesPerson) {
            $localTime = $meeting->getLocalStart($salesPerson->timezone ?: 'Asia/Karachi')->format('M d, Y g:i A T');
            $this->sendInApp(
                $salesPerson,
                "{$meetingLabel} Scheduled: {$clientName}",
                "{$actor?->name} scheduled a {$meetingLabel} with {$clientName} on {$localTime}{$locationSummary}. Sales Head: " . ($salesHead?->name ?? 'Assigned') . '.',
                'meeting_booked',
                $meetingUrl,
                ['meeting_id' => $meeting->id, 'lead_id' => $meeting->lead_id, 'meeting_mode' => $meeting->meeting_mode],
                $actor,
                'info',
                'meetings',
                "meeting_booked:{$meeting->id}:sp:{$salesPerson->id}"
            );
        }

        $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->get();
        foreach ($admins as $admin) {
            if ($salesPerson && $admin->id === $salesPerson->id) {
                continue;
            }
            $adminLocalTime = $meeting->getLocalStart($admin->timezone ?: 'Asia/Karachi')->format('M d, Y g:i A T');
            $this->sendInApp(
                $admin,
                "{$meetingLabel} Booked: {$clientName}",
                "Mandatory Sales Head attendance — {$meetingLabel} with {$clientName} on {$adminLocalTime}{$locationSummary} (Sales Person: " . ($salesPerson?->name ?? 'N/A') . ').',
                'meeting_booked',
                $meetingUrl,
                ['meeting_id' => $meeting->id, 'lead_id' => $meeting->lead_id, 'meeting_mode' => $meeting->meeting_mode],
                $actor,
                'info',
                'meetings',
                "meeting_booked:{$meeting->id}:admin:{$admin->id}"
            );
        }

        $this->scheduleMeetingReminders($meeting);
    }

    public function notifyMeetingCancelled(Meeting $meeting, User $actor, string $reason): void
    {
        $clientName = $meeting->lead?->business_name ?? 'Prospect';
        $meetingUrl = route('meetings.show', $meeting->id);

        $recipients = collect();
        if ($meeting->salesPerson) {
            $recipients->push($meeting->salesPerson);
        } elseif ($meeting->closer) {
            $recipients->push($meeting->closer);
        }
        if ($meeting->bookedBy) {
            $recipients->push($meeting->bookedBy);
        }
        $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->get();
        $recipients = $recipients->merge($admins)->unique('id');

        foreach ($recipients as $recipient) {
            $localTime = $meeting->getLocalStart($recipient->timezone ?: 'Asia/Karachi')->format('M d, Y g:i A T');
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

    public function notifyRescheduleRequested(ReschedulingRequest $request): void
    {
        $meeting = $request->meeting;
        $requester = $request->requestedBy;
        $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->get();

        foreach ($admins as $admin) {
            $this->sendInApp(
                $admin,
                'Rescheduling Request: ' . $meeting->lead->business_name,
                "{$requester->name} requested to reschedule {$meeting->lead->business_name}. Reason: {$request->reason}",
                'reschedule_requested',
                route('rescheduling.show', $request->id),
                ['rescheduling_request_id' => $request->id, 'meeting_id' => $meeting->id],
                $requester,
                'warning',
                'rescheduling',
                "reschedule_req:{$request->id}:admin:{$admin->id}"
            );
        }
    }

    public function notifyRescheduleDecision(ReschedulingRequest $req, string $decision, User $actor, ?string $notes = null): void
    {
        $meeting = $req->meeting;
        $clientName = $meeting->lead->business_name;
        $meetingUrl = route('meetings.show', $meeting->id);
        $reqUrl = route('rescheduling.show', $req->id);
        $salesPerson = $meeting->salesPerson ?? $meeting->closer;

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
                    "reschedule_approved:{$req->id}:req:{$req->requestedBy->id}"
                );
            }
            if ($salesPerson && $salesPerson->id !== $req->requested_by) {
                $local = $meeting->getLocalStart($salesPerson->timezone ?: 'Asia/Karachi')->format('M d, Y g:i A T');
                $this->sendInApp(
                    $salesPerson,
                    'Meeting Rescheduled: ' . $clientName,
                    "Meeting with {$clientName} has been moved to {$local}.",
                    'meeting_rescheduled',
                    $meetingUrl,
                    ['meeting_id' => $meeting->id],
                    $actor,
                    'warning',
                    'rescheduling',
                    "reschedule_approved:{$req->id}:sp:{$salesPerson->id}"
                );
            }
        } elseif ($decision === 'declined') {
            if ($req->requestedBy) {
                $this->sendInApp(
                    $req->requestedBy,
                    'Rescheduling Declined: ' . $clientName,
                    'Sales Head declined the rescheduling request. Reason: ' . ($notes ?: 'Original slot remains active.'),
                    'meeting_rescheduled',
                    $meetingUrl,
                    ['meeting_id' => $meeting->id],
                    $actor,
                    'urgent',
                    'rescheduling',
                    "reschedule_declined:{$req->id}:req:{$req->requestedBy->id}"
                );
            }
        } elseif ($decision === 'alternative_suggested') {
            if ($req->requestedBy) {
                $this->sendInApp(
                    $req->requestedBy,
                    'Alternative Meeting Time Suggested: ' . $clientName,
                    'Sales Head suggested an alternative time slot. Please review and respond.',
                    'meeting_rescheduled',
                    $reqUrl,
                    ['rescheduling_request_id' => $req->id],
                    $actor,
                    'warning',
                    'rescheduling',
                    "reschedule_alt:{$req->id}:req:{$req->requestedBy->id}"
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
     * Notify Sales Head & Sales Person on Deal Submitted (awaiting receipt), Deal Won (receipt attached), or Return.
     */
    public function notifyDealStatus(DealClosureRequest $deal, string $action, ?string $notes = null): void
    {
        $owner = $deal->salesPerson ?? $deal->closer;
        $actor = Auth::user() ?? $owner;
        $url = route('deals.show', $deal->id);
        $amountFormatted = $deal->currency . ' ' . number_format((float) $deal->deal_amount, 2);
        $businessName = $deal->lead?->business_name ?? 'Client';
        $clientTypeTag = $deal->client_type === 'existing_client' ? 'Existing Client Upsell' : 'New Client';

        if ($action === 'submitted') {
            $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->get();
            foreach ($admins as $admin) {
                $this->sendInApp(
                    $admin,
                    "Deal Submitted (Awaiting Payment Receipt): {$businessName}",
                    "{$owner?->name} submitted a {$clientTypeTag} deal of {$amountFormatted} for {$businessName}. Waiting for payment receipt attachment.",
                    'deal_submitted',
                    $url,
                    ['deal_id' => $deal->id, 'version' => $deal->current_version],
                    $actor,
                    'info',
                    'deals',
                    "deal_submitted:{$deal->id}:v{$deal->current_version}:admin:{$admin->id}"
                );
            }
        } elseif (in_array($action, ['won', 'approved'], true)) {
            // Notify all Sales Heads immediately when payment receipt closes a deal!
            $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->get();
            foreach ($admins as $admin) {
                $this->sendInApp(
                    $admin,
                    "Deal Won (Payment Receipt Verified): {$businessName}",
                    "{$owner?->name} attached the client payment receipt and closed {$businessName} ({$amountFormatted} · {$clientTypeTag})!",
                    'deal_won',
                    $url,
                    ['deal_id' => $deal->id, 'client_type' => $deal->client_type],
                    $actor,
                    'success',
                    'deals',
                    "deal_won:{$deal->id}:admin:{$admin->id}"
                );
            }

            if ($owner && !$owner->isAdmin()) {
                $this->sendInApp(
                    $owner,
                    "Congratulations! Deal Won: {$businessName}",
                    "Payment receipt attached for {$businessName} ({$amountFormatted}). Client & delivery project are now live!",
                    'deal_won',
                    $url,
                    ['deal_id' => $deal->id, 'system_generated' => true],
                    null,
                    'success',
                    'deals',
                    "deal_won:{$deal->id}:owner:{$owner->id}"
                );
            }
        } elseif ($action === 'returned') {
            if ($owner) {
                $this->sendInApp(
                    $owner,
                    'Deal Returned with Notes: ' . $businessName,
                    "Sales Head added review notes for {$businessName}: {$notes}",
                    'deal_returned',
                    $url,
                    ['deal_id' => $deal->id],
                    $actor,
                    'warning',
                    'deals',
                    "deal_returned:{$deal->id}:v{$deal->current_version}:owner:{$owner->id}"
                );
            }
        }
    }

    public function notifyLeadAssigned(Lead $lead, User $recipient, ?User $actor = null, string $roleLabel = 'Sales Person'): void
    {
        if ($actor && $actor->id === $recipient->id) {
            return;
        }

        $sourceInfo = $lead->source_of_lead ? " ({$lead->source_of_lead})" : '';
        $this->sendInApp(
            $recipient,
            'New Lead Assigned: ' . $lead->business_name,
            ($actor ? "{$actor->name} assigned" : 'You have been assigned') . " {$lead->business_name}{$sourceInfo} to you.",
            'lead_assigned',
            route('leads.show', $lead->id),
            ['lead_id' => $lead->id],
            $actor,
            'info',
            'leads',
            "lead_assigned:{$lead->id}:to:{$recipient->id}"
        );
    }

    public function notifyAdLeadArrived(Lead $lead): void
    {
        $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))->where('status', 'active')->get();
        $source = $lead->source_of_lead ?: 'Paid Ads';
        $url = $lead->lead_pool_status === 'unassigned'
            ? route('leads.distribution')
            : route('leads.show', $lead->id);

        foreach ($admins as $admin) {
            $this->sendInApp(
                $admin,
                "New {$source} Lead: {$lead->business_name}",
                "Inbound lead from {$source} ({$lead->client_name} · {$lead->phone})"
                    . ($lead->lead_pool_status === 'unassigned' ? ' is waiting in Lead Distribution Pool.' : ' was auto-assigned.'),
                'ad_lead_received',
                $url,
                ['lead_id' => $lead->id, 'source' => $source, 'system_generated' => true],
                null,
                'info',
                'leads',
                "ad_lead:{$lead->id}:admin:{$admin->id}"
            );
        }
    }

    public function notifyLeadStatusChanged(Lead $lead, string $oldStatus, string $newStatus, User $actor): void
    {
        if ($oldStatus === $newStatus) {
            return;
        }

        $prettyNew = ucwords(str_replace('_', ' ', $newStatus));
        $severity = match ($newStatus) {
            'deal_lost', 'not_interested' => 'warning',
            default => 'info',
        };

        $recipients = collect();
        $owner = $lead->assignedSalesPerson ?? $lead->assignedBooker;
        if ($owner && $owner->id !== $actor->id) {
            $recipients->push($owner);
        }
        if (in_array($newStatus, ['demo_requested', 'proposal_requested', 'proposal_sent', 'negotiation'], true)) {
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

    public function notifyDailyReportDraftReady(DailySalesReport $report): void
    {
        $user = $report->user;
        if (!$user || $user->status !== 'active') {
            return;
        }

        $dateStr = $report->report_date->format('D, M d, Y');
        $this->sendInApp(
            $user,
            "Daily EOD Report Ready ({$dateStr})",
            "Your automated Day-Shift report for {$dateStr} has been drafted from today's CRM logs. Review, add off-system updates, and submit!",
            'daily_report_draft',
            route('daily_reports.show', $report->id),
            ['daily_report_id' => $report->id, 'system_generated' => true],
            null,
            'warning',
            'reports',
            "daily_report_draft:{$report->id}"
        );
    }

    public function notifyDailyReportSubmitted(DailySalesReport $report, User $actor): void
    {
        $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))
            ->where('status', 'active')
            ->where('id', '!=', $actor->id)
            ->get();

        $dateStr = $report->report_date->format('M d, Y');
        $m = $report->final_metrics ?? [];
        $summary = sprintf(
            '%d Calls · %d WA Follow-ups · %d Meetings Scheduled · %d Proposals · %d Contracts',
            (int) ($m['calls'] ?? 0),
            (int) ($m['whatsapp_followups'] ?? 0),
            (int) ($m['meetings_scheduled'] ?? 0),
            (int) ($m['proposals'] ?? 0),
            (int) ($m['contracts'] ?? 0)
        );

        foreach ($admins as $admin) {
            $this->sendInApp(
                $admin,
                "Daily Report Submitted: {$actor->name} ({$dateStr})",
                "{$actor->name} submitted their daily report: {$summary}.",
                'daily_report_submitted',
                route('daily_reports.show', $report->id),
                ['daily_report_id' => $report->id, 'sales_person_id' => $actor->id],
                $actor,
                'success',
                'reports',
                "daily_report_submitted:{$report->id}:admin:{$admin->id}"
            );
        }
    }

    public function notifyProjectUpdate(ClientProject $project, string $summary, User $actor): void
    {
        $admins = User::whereHas('role', fn($q) => $q->where('name', 'admin'))
            ->where('status', 'active')
            ->where('id', '!=', $actor->id)
            ->get();

        $recipients = collect($admins);
        if ($project->owner && $project->owner->id !== $actor->id) {
            $recipients->push($project->owner);
        }

        foreach ($recipients->unique('id') as $recipient) {
            $this->sendInApp(
                $recipient,
                "Project Update: {$project->project_title}",
                "{$actor->name} logged an update ({$project->progress_percent}%): " . mb_substr($summary, 0, 120),
                'project_update',
                route('projects.show', $project->id),
                ['project_id' => $project->id],
                $actor,
                'info',
                'projects',
                "project_update:{$project->id}:" . now()->format('YmdHi') . ":to:{$recipient->id}"
            );
        }
    }

    public function notifyWhatsAppInbound(WhatsAppConversation $conversation, string $preview): void
    {
        $owner = $conversation->account?->user;
        if (!$owner || $owner->status !== 'active') {
            return;
        }

        $sender = $conversation->contact_name ?: $conversation->contact_phone;
        $this->sendInApp(
            $owner,
            "WhatsApp: {$sender}",
            mb_substr($preview, 0, 140),
            'whatsapp_inbound',
            route('whatsapp.index', ['conversation' => $conversation->id]),
            ['conversation_id' => $conversation->id, 'system_generated' => true],
            null,
            'info',
            'whatsapp',
            "wa_in:{$conversation->id}:" . now()->format('YmdHi')
        );
    }

    public function notifyFollowUpReminder(FollowUp $followUp): void
    {
        $assignee = $followUp->assignedUser;
        if (!$assignee || $assignee->status !== 'active') {
            return;
        }

        $businessName = $followUp->lead?->business_name ?? 'Prospect';
        $dueLabel = $followUp->due_date
            ? $followUp->due_date->copy()->setTimezone($assignee->timezone ?: 'Asia/Karachi')->format('M d, g:i A T')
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

    public function notifyNewTeamMember(User $newUser, User $createdBy): void
    {
        $roleLabel = $newUser->role?->display_name ?? ucfirst($newUser->role?->name ?? 'Team Member');

        $this->sendInApp(
            $newUser,
            'Welcome to SalesCRM ArtxPro!',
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
                "{$createdBy->name} added {$newUser->name} ({$roleLabel}) to SalesCRM ArtxPro.",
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
            'deal_won', 'deal_approved', 'achievement', 'daily_report_submitted' => 'success',
            'dnc_alert' => 'urgent',
            'deal_returned', 'reschedule_requested', 'meeting_rescheduled', 'meeting_cancelled', 'reminder', 'daily_report_draft', 'daily_report_reminder' => 'warning',
            default => 'info',
        };
    }

    protected function inferCategory(string $type): string
    {
        return match ($type) {
            'lead_assigned', 'lead_status_changed', 'ad_lead_received', 'dnc_alert' => 'leads',
            'meeting_booked', 'meeting_cancelled' => 'meetings',
            'reschedule_requested', 'meeting_rescheduled' => 'rescheduling',
            'deal_submitted', 'deal_won', 'deal_approved', 'deal_returned' => 'deals',
            'project_created', 'project_update' => 'projects',
            'daily_report_draft', 'daily_report_submitted', 'daily_report_reminder' => 'reports',
            'whatsapp_inbound' => 'whatsapp',
            'reminder' => 'reminders',
            'announcement' => 'announcements',
            'team_member' => 'team',
            'achievement' => 'achievements',
            default => 'general',
        };
    }
}
