<?php

namespace App\Jobs;

use App\Models\MeetingReminder;
use App\Services\NotificationService;
use App\Services\SlackService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendMeetingReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public MeetingReminder $reminder)
    {
    }

    public function handle(NotificationService $notificationService, SlackService $slackService): void
    {
        $reminder = $this->reminder;

        if ($reminder->status !== 'pending') {
            return;
        }

        $meeting = $reminder->meeting?->load(['lead', 'salesPerson', 'closer', 'salesHead']);
        if (!$meeting || in_array($meeting->status, ['cancelled', 'completed'], true)) {
            $reminder->update(['status' => 'cancelled']);
            return;
        }

        $timeNotice = $reminder->reminder_type === '24_hours' ? '24 Hours' : '30 Minutes';
        $severity = $reminder->reminder_type === '30_minutes' ? 'urgent' : 'warning';
        $clientName = $meeting->lead?->business_name ?? 'Client';
        $url = route('meetings.show', $meeting->id);
        $salesPerson = $meeting->salesPerson ?? $meeting->closer;
        $providerLabel = $meeting->isLegacyZoom() ? 'Zoom' : 'Google Meet';
        $joinUrl = $meeting->effective_join_url;
        $locationOrLink = $meeting->isPhysical()
            ? ('Location: ' . ($meeting->location_address ?: 'Office') . ($meeting->location_details ? ' (' . $meeting->location_details . ')' : ''))
            : ($providerLabel . ' link: ' . ($joinUrl ?: 'Pending'));

        if ($salesPerson) {
            $localTime = $meeting->getLocalStart($salesPerson->timezone ?: 'Asia/Karachi')->format('g:i A T');
            $notificationService->sendInApp(
                $salesPerson,
                "Reminder: Meeting with {$clientName} in {$timeNotice}",
                "Upcoming " . ($meeting->isPhysical() ? 'Physical' : 'Online') . " meeting at {$localTime}. {$locationOrLink}",
                'reminder',
                $url,
                ['meeting_id' => $meeting->id, 'reminder_type' => $reminder->reminder_type, 'system_generated' => true],
                null,
                $severity,
                'reminders',
                "meeting_reminder:{$reminder->id}:sp:{$salesPerson->id}"
            );
        }

        if ($meeting->salesHead && (!$salesPerson || $meeting->salesHead->id !== $salesPerson->id)) {
            $localTime = $meeting->getLocalStart($meeting->salesHead->timezone ?: 'Asia/Karachi')->format('g:i A T');
            $headMessage = "Upcoming " . ($meeting->isPhysical() ? 'Physical' : 'Online') . " meeting at {$localTime} with Sales Person " . ($salesPerson?->name ?? 'N/A') . ". {$locationOrLink}";
            $notificationService->sendInApp(
                $meeting->salesHead,
                "Reminder: Meeting with {$clientName} in {$timeNotice}",
                $headMessage,
                'reminder',
                $url,
                ['meeting_id' => $meeting->id, 'reminder_type' => $reminder->reminder_type, 'system_generated' => true],
                null,
                $severity,
                'reminders',
                "meeting_reminder:{$reminder->id}:head:{$meeting->salesHead->id}"
            );
        }

        // Send Slack team channel reminder (non-blocking)
        try {
            $slackService->notifyMeetingReminder($meeting, $timeNotice);
        } catch (\Throwable $e) {
            // Never block reminder delivery
        }

        $reminder->update([
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }
}
