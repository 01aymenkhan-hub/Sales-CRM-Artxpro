<?php

namespace App\Jobs;

use App\Models\MeetingReminder;
use App\Services\NotificationService;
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

    public function handle(NotificationService $notificationService): void
    {
        $reminder = $this->reminder;

        // Idempotency check: if already sent or cancelled, skip
        if ($reminder->status !== 'pending') {
            return;
        }

        $meeting = $reminder->meeting;
        if (!$meeting || in_array($meeting->status, ['cancelled', 'completed'])) {
            $reminder->update(['status' => 'cancelled']);
            return;
        }

        $timeNotice = $reminder->reminder_type === '24_hours' ? '24 Hours' : '30 Minutes';
        $severity = $reminder->reminder_type === '30_minutes' ? 'urgent' : 'warning';
        $clientName = $meeting->lead->business_name;
        $url = route('meetings.show', $meeting->id);

        // Notify Closer
        if ($meeting->closer) {
            $localTime = $meeting->getLocalStart($meeting->closer->timezone ?: 'UTC')->format('g:i A T');
            $notificationService->sendInApp(
                $meeting->closer,
                "Reminder: Meeting with {$clientName} in {$timeNotice}",
                "Upcoming meeting at {$localTime}. Zoom link: " . ($meeting->zoom_join_url ?: 'Pending'),
                'reminder',
                $url,
                ['meeting_id' => $meeting->id, 'reminder_type' => $reminder->reminder_type, 'system_generated' => true],
                null,
                $severity,
                'reminders',
                "meeting_reminder:{$reminder->id}:closer:{$meeting->closer->id}"
            );
        }

        // Notify Sales Head / Admin (once)
        if ($meeting->salesHead) {
            $localTime = $meeting->getLocalStart($meeting->salesHead->timezone ?: 'UTC')->format('g:i A T');
            $headMessage = ($meeting->assigned_to_sales_head || !$meeting->closer)
                ? "Upcoming client consultation at {$localTime} (assigned to Sales Head)."
                : "Upcoming client consultation at {$localTime} with Closer {$meeting->closer->name}.";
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

        $reminder->update([
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }
}
