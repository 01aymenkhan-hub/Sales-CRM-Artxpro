<?php

namespace App\Services;

use App\Jobs\SendSlackNotificationJob;
use App\Models\DailySalesReport;
use App\Models\DealClosureRequest;
use App\Models\IntegrationLog;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Http;

/**
 * Single shared Slack Channel alert service (Sales Head + Sales Persons).
 * Supports Incoming Webhook URL OR Bot Token + Channel ID, with queued non-blocking delivery.
 */
class SlackService
{
    public function getWebhookUrl(): string
    {
        return trim((string) (SystemSetting::get('slack_webhook_url') ?: config('services.slack.webhook_url', '')));
    }

    public function getBotToken(): string
    {
        return trim((string) (SystemSetting::get('slack_bot_token') ?: config('services.slack.bot_token', '')));
    }

    public function getChannelId(): string
    {
        return trim((string) (SystemSetting::get('slack_channel_id') ?: config('services.slack.channel_id', '')));
    }

    public function getChannelName(): string
    {
        return trim((string) (SystemSetting::get('slack_channel_name') ?: config('services.slack.channel_name', '#sales-day-shift')));
    }

    public function isConfigured(): bool
    {
        return $this->getWebhookUrl() !== '' || ($this->getBotToken() !== '' && $this->getChannelId() !== '');
    }

    public function isEnabled(): bool
    {
        return $this->isConfigured() && (string) SystemSetting::get('slack_enabled', '0') === '1';
    }

    public function isEventEnabled(string $eventKey): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }
        return (string) SystemSetting::get('slack_event_' . $eventKey, '1') === '1';
    }

    public function dispatchAlert(string $eventName, string $fallbackText, array $blocks): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        SendSlackNotificationJob::dispatch($eventName, $fallbackText, $blocks);
    }

    /**
     * Actually transmit the payload to Slack (called by queued job or synchronous Test Connection button).
     *
     * @return array{ok: bool, message: string}
     */
    public function sendNow(string $eventName, string $fallbackText, array $blocks): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'Slack is not configured yet (provide a Webhook URL or Bot Token + Channel ID).'];
        }

        try {
            $webhook = $this->getWebhookUrl();
            if ($webhook !== '') {
                $response = Http::timeout(12)->post($webhook, [
                    'text' => $fallbackText,
                    'blocks' => $blocks,
                ]);

                $ok = $response->successful();
                $err = $ok ? null : ('HTTP ' . $response->status() . ': ' . mb_substr($response->body(), 0, 200));
            } else {
                $response = Http::timeout(12)
                    ->withToken($this->getBotToken())
                    ->post('https://slack.com/api/chat.postMessage', [
                        'channel' => $this->getChannelId(),
                        'text' => $fallbackText,
                        'blocks' => $blocks,
                    ]);

                $ok = $response->successful() && (bool) $response->json('ok');
                $err = $ok ? null : (string) ($response->json('error') ?? ('HTTP ' . $response->status()));
            }

            IntegrationLog::create([
                'service' => 'slack',
                'event_name' => $eventName,
                'status' => $ok ? 'success' : 'failure',
                'payload' => ['text' => $fallbackText, 'channel' => $this->getChannelName()],
                'error_message' => $err,
            ]);

            return [
                'ok' => $ok,
                'message' => $ok ? 'Slack message delivered to ' . $this->getChannelName() : ('Slack delivery failed: ' . $err),
            ];
        } catch (\Throwable $e) {
            IntegrationLog::create([
                'service' => 'slack',
                'event_name' => $eventName,
                'status' => 'failure',
                'payload' => ['text' => $fallbackText],
                'error_message' => $e->getMessage(),
            ]);

            return ['ok' => false, 'message' => 'Slack error: ' . $e->getMessage()];
        }
    }

    public function notifyMeetingScheduled(Meeting $meeting): void
    {
        if (!$this->isEventEnabled('meeting_scheduled')) {
            return;
        }

        $meeting->loadMissing(['lead', 'salesPerson', 'closer', 'salesHead', 'organizer', 'invitees']);
        $salesPerson = $meeting->salesPerson ?? $meeting->closer;
        $organizer = $meeting->organizer ?? $salesPerson ?? $meeting->salesHead;
        $tz = $meeting->client_timezone ?: 'Asia/Karachi';
        $timePkt = $meeting->getLocalStart('Asia/Karachi')->format('D, M d, Y · g:i A') . ' PKT';
        $mode = $meeting->isPhysical()
            ? 'Physical Meeting'
            : ($meeting->isLegacyZoom() ? 'Online Meeting (Zoom - Historical)' : 'Online Meeting (Google Meet)');

        $joinUrl = $meeting->effective_join_url;
        $where = $meeting->isPhysical()
            ? ($meeting->location_address . ($meeting->location_details ? ' · ' . $meeting->location_details : '') . ($meeting->effective_maps_url ? "\n<" . $meeting->effective_maps_url . '|Open in Google Maps>' : ''))
            : ($joinUrl
                ? '<' . $joinUrl . '|Join ' . ($meeting->isLegacyZoom() ? 'Zoom' : 'Google Meet') . '>'
                : 'Google Meet Link Pending');

        $inviteeList = $meeting->invitees->pluck('email')->implode(', ');
        $statusLabel = ucfirst((string) $meeting->status);
        $text = "New {$mode} scheduled: {$meeting->lead?->business_name} on {$timePkt} ({$tz}) — Status: {$statusLabel}";

        $fields = [
            ['type' => 'mrkdwn', 'text' => "*Client / Business:*\n{$meeting->lead?->business_name} ({$meeting->lead?->client_name})"],
            ['type' => 'mrkdwn', 'text' => "*Organizer:*\n" . ($organizer?->name ?? 'N/A')],
            ['type' => 'mrkdwn', 'text' => "*Date & Time:*\n{$timePkt} ({$meeting->duration_minutes}m)"],
            ['type' => 'mrkdwn', 'text' => "*Timezone:*\n{$tz}"],
            ['type' => 'mrkdwn', 'text' => "*Sales Head (Mandatory):*\n" . ($meeting->salesHead?->name ?? 'Assigned')],
            ['type' => 'mrkdwn', 'text' => "*Status:*\n{$statusLabel}"],
            ['type' => 'mrkdwn', 'text' => "*Mode:*\n{$mode}"],
            ['type' => 'mrkdwn', 'text' => "*Meeting Link / Location:*\n{$where}"],
        ];
        if ($inviteeList !== '') {
            $fields[] = ['type' => 'mrkdwn', 'text' => "*Invited Members:*\n{$inviteeList}"];
        }

        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => "📅 {$mode} Scheduled"]],
            ['type' => 'section', 'fields' => $fields],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "*Agenda:* " . ($meeting->agenda ?: 'Sales Consultation')]],
        ];

        if ($meeting->isOnline() && $joinUrl) {
            $blocks[] = [
                'type' => 'actions',
                'elements' => [
                    [
                        'type' => 'button',
                        'text' => ['type' => 'plain_text', 'text' => $meeting->isLegacyZoom() ? 'Join Zoom Meeting' : 'Join Google Meet'],
                        'url' => $joinUrl,
                        'style' => 'primary',
                    ],
                ],
            ];
        }

        $this->dispatchAlert('meeting_scheduled', $text, $blocks);
    }

    public function notifyMeetingRescheduled(Meeting $meeting): void
    {
        if (!$this->isEventEnabled('meeting_scheduled')) {
            return;
        }

        $meeting->loadMissing(['lead', 'salesPerson', 'closer', 'salesHead', 'organizer']);
        $organizer = $meeting->organizer ?? $meeting->salesPerson ?? $meeting->closer ?? $meeting->salesHead;
        $tz = $meeting->client_timezone ?: 'Asia/Karachi';
        $timePkt = $meeting->getLocalStart('Asia/Karachi')->format('D, M d, Y · g:i A') . ' PKT';
        $joinUrl = $meeting->effective_join_url;
        $where = $meeting->isPhysical()
            ? ($meeting->location_address . ($meeting->effective_maps_url ? ' · <' . $meeting->effective_maps_url . '|Google Maps>' : ''))
            : ($joinUrl ? '<' . $joinUrl . '|Join Google Meet>' : 'Google Meet Link Pending');

        $text = "🔄 Meeting Rescheduled: {$meeting->lead?->business_name} moved to {$timePkt} ({$tz})";
        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => '🔄 Meeting Rescheduled']],
            ['type' => 'section', 'fields' => [
                ['type' => 'mrkdwn', 'text' => "*Client / Business:*\n{$meeting->lead?->business_name}"],
                ['type' => 'mrkdwn', 'text' => "*Organizer:*\n" . ($organizer?->name ?? 'N/A')],
                ['type' => 'mrkdwn', 'text' => "*New Date & Time:*\n{$timePkt}"],
                ['type' => 'mrkdwn', 'text' => "*Timezone:*\n{$tz}"],
                ['type' => 'mrkdwn', 'text' => "*Status:*\nConfirmed (Rescheduled)"],
                ['type' => 'mrkdwn', 'text' => "*Meeting Link / Location:*\n{$where}"],
            ]],
        ];

        if ($meeting->isOnline() && $joinUrl) {
            $blocks[] = [
                'type' => 'actions',
                'elements' => [[
                    'type' => 'button',
                    'text' => ['type' => 'plain_text', 'text' => $meeting->isLegacyZoom() ? 'Join Zoom Meeting' : 'Join Google Meet'],
                    'url' => $joinUrl,
                    'style' => 'primary',
                ]],
            ];
        }

        $this->dispatchAlert('meeting_rescheduled', $text, $blocks);
    }

    public function notifyMeetingCancelled(Meeting $meeting, string $reason): void
    {
        if (!$this->isEventEnabled('meeting_scheduled')) {
            return;
        }

        $meeting->loadMissing(['lead', 'salesPerson', 'closer', 'salesHead', 'organizer']);
        $organizer = $meeting->organizer ?? $meeting->salesPerson ?? $meeting->closer ?? $meeting->salesHead;
        $tz = $meeting->client_timezone ?: 'Asia/Karachi';
        $timePkt = $meeting->getLocalStart('Asia/Karachi')->format('D, M d, Y · g:i A') . ' PKT';

        $text = "❌ Meeting Cancelled: {$meeting->lead?->business_name} ({$timePkt}) — Reason: {$reason}";
        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => '❌ Meeting Cancelled']],
            ['type' => 'section', 'fields' => [
                ['type' => 'mrkdwn', 'text' => "*Client / Business:*\n{$meeting->lead?->business_name}"],
                ['type' => 'mrkdwn', 'text' => "*Organizer:*\n" . ($organizer?->name ?? 'N/A')],
                ['type' => 'mrkdwn', 'text' => "*Scheduled Time:*\n{$timePkt} ({$tz})"],
                ['type' => 'mrkdwn', 'text' => "*Status:*\nCancelled"],
            ]],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "*Cancellation Reason:* {$reason}"]],
        ];

        $this->dispatchAlert('meeting_cancelled', $text, $blocks);
    }

    public function notifyMeetingReminder(Meeting $meeting, string $timeNotice): void
    {
        if (!$this->isEventEnabled('meeting_reminder')) {
            return;
        }

        $meeting->loadMissing(['lead', 'salesPerson', 'closer', 'salesHead', 'organizer']);
        $salesPerson = $meeting->salesPerson ?? $meeting->closer;
        $organizer = $meeting->organizer ?? $salesPerson ?? $meeting->salesHead;
        $tz = $meeting->client_timezone ?: 'Asia/Karachi';
        $timePkt = $meeting->getLocalStart('Asia/Karachi')->format('D, M d · g:i A') . ' PKT';
        $mode = $meeting->isPhysical() ? 'Physical' : ($meeting->isLegacyZoom() ? 'Zoom (Historical)' : 'Google Meet');
        $joinUrl = $meeting->effective_join_url;
        $where = $meeting->isPhysical()
            ? ($meeting->location_address . ($meeting->effective_maps_url ? ' · <' . $meeting->effective_maps_url . '|Google Maps>' : ''))
            : ($joinUrl ? '<' . $joinUrl . '|Join ' . ($meeting->isLegacyZoom() ? 'Zoom' : 'Google Meet') . '>' : 'Google Meet Link Pending');

        $text = "⏰ Meeting Reminder ({$timeNotice}): {$meeting->lead?->business_name} at {$timePkt} ({$tz})";
        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => "⏰ Meeting in {$timeNotice} ({$mode})"]],
            ['type' => 'section', 'fields' => [
                ['type' => 'mrkdwn', 'text' => "*Client / Business:*\n{$meeting->lead?->business_name}"],
                ['type' => 'mrkdwn', 'text' => "*Organizer:*\n" . ($organizer?->name ?? 'N/A')],
                ['type' => 'mrkdwn', 'text' => "*Date & Time:*\n{$timePkt}"],
                ['type' => 'mrkdwn', 'text' => "*Timezone / Status:*\n{$tz} · " . ucfirst((string) $meeting->status)],
                ['type' => 'mrkdwn', 'text' => "*Attendees:*\n" . ($salesPerson?->name ?? 'N/A') . ' + ' . ($meeting->salesHead?->name ?? 'Sales Head')],
                ['type' => 'mrkdwn', 'text' => "*Location / Link:*\n{$where}"],
            ]],
        ];

        if ($meeting->isOnline() && $joinUrl) {
            $blocks[] = [
                'type' => 'actions',
                'elements' => [[
                    'type' => 'button',
                    'text' => ['type' => 'plain_text', 'text' => $meeting->isLegacyZoom() ? 'Join Zoom Meeting' : 'Join Google Meet'],
                    'url' => $joinUrl,
                    'style' => 'primary',
                ]],
            ];
        }

        $this->dispatchAlert('meeting_reminder', $text, $blocks);
    }

    public function notifyDealSubmitted(DealClosureRequest $deal): void
    {
        if (!$this->isEventEnabled('deal_updates')) {
            return;
        }

        $deal->loadMissing(['lead', 'salesPerson', 'closer', 'service']);
        $owner = $deal->salesPerson ?? $deal->closer;
        $amount = $deal->currency . ' ' . number_format((float) $deal->deal_amount, 0);
        $clientTag = $deal->client_type === 'existing_client' ? 'Existing Client Upsell' : 'New Client';
        $text = "📄 Deal Submitted (Awaiting Payment Receipt): {$deal->lead?->business_name} — {$amount}";

        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => '📄 Deal Submitted — Awaiting Payment Receipt']],
            ['type' => 'section', 'fields' => [
                ['type' => 'mrkdwn', 'text' => "*Client:*\n{$deal->lead?->business_name} ({$clientTag})"],
                ['type' => 'mrkdwn', 'text' => "*Value:*\n{$amount}"],
                ['type' => 'mrkdwn', 'text' => "*Service:*\n" . ($deal->service?->name ?? $deal->deal_title)],
                ['type' => 'mrkdwn', 'text' => "*Sales Person:*\n" . ($owner?->name ?? 'N/A')],
            ]],
        ];

        $this->dispatchAlert('deal_submitted', $text, $blocks);
    }

    public function notifyDealWon(DealClosureRequest $deal): void
    {
        if (!$this->isEventEnabled('deal_updates')) {
            return;
        }

        $deal->loadMissing(['lead', 'salesPerson', 'closer', 'service']);
        $owner = $deal->salesPerson ?? $deal->closer;
        $amount = $deal->currency . ' ' . number_format((float) $deal->deal_amount, 0);
        $clientTag = $deal->client_type === 'existing_client' ? 'Existing Client Upsell' : 'New Client';
        $text = "🎉 DEAL WON (Payment Receipt Attached): {$deal->lead?->business_name} — {$amount} by {$owner?->name}";

        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => '🎉 DEAL WON — Payment Receipt Confirmed!']],
            ['type' => 'section', 'fields' => [
                ['type' => 'mrkdwn', 'text' => "*Client:*\n{$deal->lead?->business_name} ({$clientTag})"],
                ['type' => 'mrkdwn', 'text' => "*Revenue:*\n*{$amount}*"],
                ['type' => 'mrkdwn', 'text' => "*Service:*\n" . ($deal->service?->name ?? $deal->deal_title)],
                ['type' => 'mrkdwn', 'text' => "*Closed By:*\n" . ($owner?->name ?? 'N/A')],
            ]],
        ];

        $this->dispatchAlert('deal_won', $text, $blocks);
    }

    public function notifyAdLeadArrived(Lead $lead): void
    {
        if (!$this->isEventEnabled('ad_leads')) {
            return;
        }

        $source = $lead->source_of_lead ?: 'Paid Ads';
        $statusLine = $lead->lead_pool_status === 'unassigned'
            ? 'Waiting in Lead Distribution Pool'
            : ('Assigned to ' . ($lead->assignedSalesPerson?->name ?? 'Sales Person'));

        $text = "📣 New {$source} Lead: {$lead->business_name} ({$lead->client_name}) — {$statusLine}";
        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => "📣 New {$source} Lead Arrived"]],
            ['type' => 'section', 'fields' => [
                ['type' => 'mrkdwn', 'text' => "*Company / Lead:*\n{$lead->business_name} — {$lead->client_name}"],
                ['type' => 'mrkdwn', 'text' => "*Source:*\n{$source}" . ($lead->campaign_name ? " ({$lead->campaign_name})" : '')],
                ['type' => 'mrkdwn', 'text' => "*Phone:*\n{$lead->phone}"],
                ['type' => 'mrkdwn', 'text' => "*Routing:*\n{$statusLine}"],
            ]],
        ];

        $this->dispatchAlert('ad_lead_received', $text, $blocks);
    }

    public function notifyDailyReportSubmitted(DailySalesReport $report): void
    {
        if (!$this->isEventEnabled('daily_reports')) {
            return;
        }

        $report->loadMissing('user');
        $m = $report->final_metrics ?? [];
        $dateStr = $report->report_date->format('D, M d, Y');
        $text = "📊 Daily Report Submitted by {$report->user?->name} ({$dateStr})";

        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => "📊 Daily Report — {$report->user?->name} ({$dateStr})"]],
            ['type' => 'section', 'fields' => [
                ['type' => 'mrkdwn', 'text' => "*Calls:* " . (int) ($m['calls'] ?? 0) . "  |  *Emails:* " . (int) ($m['emails'] ?? 0)],
                ['type' => 'mrkdwn', 'text' => "*WA Follow-ups:* " . (int) ($m['whatsapp_followups'] ?? 0)],
                ['type' => 'mrkdwn', 'text' => "*Meetings:* " . (int) ($m['meetings_scheduled'] ?? 0) . ' sched / ' . (int) ($m['meetings_attended'] ?? 0) . ' done'],
                ['type' => 'mrkdwn', 'text' => "*Proposals:* " . (int) ($m['proposals'] ?? 0) . '  |  *Contracts:* ' . (int) ($m['contracts'] ?? 0)],
            ]],
        ];

        $this->dispatchAlert('daily_report_submitted', $text, $blocks);
    }
}
