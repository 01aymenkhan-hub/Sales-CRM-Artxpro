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
        $startPkt = $meeting->getLocalStart('Asia/Karachi')->format('D, M d, Y · g:i A');
        $endPkt = $meeting->getLocalEnd('Asia/Karachi')->format('g:i A');
        $timeRange = "{$startPkt} – {$endPkt} PKT ({$meeting->duration_minutes}m)";

        $business = $meeting->lead?->business_name ?? 'Client';
        $contact = trim(($meeting->lead?->client_name ?? '') . ($meeting->lead?->phone ? ' · ' . $meeting->lead->phone : ''));
        $cleanTitle = trim((string) $meeting->title);
        $headline = ($cleanTitle !== '' && stripos($cleanTitle, $business) === false)
            ? "{$cleanTitle} — {$business}"
            : ($cleanTitle ?: $business);

        $isPhysical = $meeting->isPhysical();
        $providerLabel = $isPhysical ? 'Physical Meeting' : ($meeting->isLegacyZoom() ? 'Zoom (Historical)' : 'Google Meet');
        $headerEmoji = $isPhysical ? '📍' : '🎥';
        $joinUrl = $meeting->effective_join_url;

        $whereText = $isPhysical
            ? trim($meeting->location_address . ($meeting->location_details ? ' (' . $meeting->location_details . ')' : ''))
            : ($joinUrl ? "<{$joinUrl}|Join {$providerLabel}>" : 'Google Meet link pending');

        $teamLines = [];
        if ($meeting->salesHead) {
            $teamLines[] = 'Sales Head: ' . $meeting->salesHead->name;
        }
        if ($salesPerson && (!$meeting->salesHead || $salesPerson->id !== $meeting->salesHead->id)) {
            $teamLines[] = 'Sales Person: ' . $salesPerson->name;
        }
        if ($organizer && (!$salesPerson || $organizer->id !== $salesPerson->id) && (!$meeting->salesHead || $organizer->id !== $meeting->salesHead->id)) {
            $teamLines[] = 'Organizer: ' . $organizer->name;
        }

        $statusLabel = ucfirst((string) $meeting->status);
        $inviteeList = $meeting->invitees->pluck('email')->implode(', ');
        $text = "{$providerLabel} Scheduled: {$headline} ({$timeRange})";

        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => "{$headerEmoji} {$providerLabel} Scheduled", 'emoji' => true]],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "*{$headline}*" . ($contact !== '' ? "\n{$contact}" : '')]],
            ['type' => 'divider'],
            [
                'type' => 'section',
                'fields' => [
                    ['type' => 'mrkdwn', 'text' => "*When*\n{$timeRange}"],
                    ['type' => 'mrkdwn', 'text' => "*Format & Status*\n{$providerLabel} · {$statusLabel} ({$tz})"],
                    ['type' => 'mrkdwn', 'text' => "*Team*\n" . implode("\n", $teamLines ?: ['Assigned'])],
                    ['type' => 'mrkdwn', 'text' => ($isPhysical ? "*Location*\n" : "*Meeting Link*\n") . $whereText],
                ],
            ],
            ['type' => 'divider'],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "*Agenda*\n> " . str_replace("\n", "\n> ", trim((string) ($meeting->agenda ?: 'Sales Consultation')))]],
        ];

        $actionButtons = [];
        if ($isPhysical && $meeting->effective_maps_url) {
            $actionButtons[] = [
                'type' => 'button',
                'text' => ['type' => 'plain_text', 'text' => 'Open Google Maps', 'emoji' => true],
                'url' => $meeting->effective_maps_url,
                'style' => 'primary',
            ];
        } elseif (!$isPhysical && $joinUrl) {
            $actionButtons[] = [
                'type' => 'button',
                'text' => ['type' => 'plain_text', 'text' => $meeting->isLegacyZoom() ? 'Join Zoom Meeting' : 'Join Google Meet', 'emoji' => true],
                'url' => $joinUrl,
                'style' => 'primary',
            ];
        }
        $actionButtons[] = [
            'type' => 'button',
            'text' => ['type' => 'plain_text', 'text' => 'View in CRM'],
            'url' => route('meetings.show', $meeting->id),
        ];

        $blocks[] = ['type' => 'actions', 'elements' => $actionButtons];

        $footerText = 'SalesCRM ArtxPro'
            . ($organizer ? ' · Organizer: ' . $organizer->name : '')
            . ($inviteeList !== '' ? ' · Invited: ' . $inviteeList : '');
        $blocks[] = ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => $footerText]]];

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
        $startPkt = $meeting->getLocalStart('Asia/Karachi')->format('D, M d, Y · g:i A');
        $endPkt = $meeting->getLocalEnd('Asia/Karachi')->format('g:i A');
        $timeRange = "{$startPkt} – {$endPkt} PKT";
        $business = $meeting->lead?->business_name ?? 'Client';
        $joinUrl = $meeting->effective_join_url;
        $isPhysical = $meeting->isPhysical();

        $whereText = $isPhysical
            ? trim($meeting->location_address . ($meeting->location_details ? ' (' . $meeting->location_details . ')' : ''))
            : ($joinUrl ? "<{$joinUrl}|Join Google Meet>" : 'Google Meet link pending');

        $text = "Meeting Rescheduled: {$business} moved to {$timeRange} ({$tz})";
        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => '🔄 Meeting Rescheduled', 'emoji' => true]],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "*{$meeting->title}* — {$business}"]],
            ['type' => 'divider'],
            [
                'type' => 'section',
                'fields' => [
                    ['type' => 'mrkdwn', 'text' => "*New Date & Time*\n{$timeRange}"],
                    ['type' => 'mrkdwn', 'text' => "*Status & Timezone*\nConfirmed · {$tz}"],
                    ['type' => 'mrkdwn', 'text' => "*Organizer*\n" . ($organizer?->name ?? 'N/A')],
                    ['type' => 'mrkdwn', 'text' => ($isPhysical ? "*Location*\n" : "*Meeting Link*\n") . $whereText],
                ],
            ],
        ];

        $buttons = [];
        if ($isPhysical && $meeting->effective_maps_url) {
            $buttons[] = ['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => 'Open Google Maps'], 'url' => $meeting->effective_maps_url, 'style' => 'primary'];
        } elseif (!$isPhysical && $joinUrl) {
            $buttons[] = ['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => $meeting->isLegacyZoom() ? 'Join Zoom Meeting' : 'Join Google Meet'], 'url' => $joinUrl, 'style' => 'primary'];
        }
        $buttons[] = ['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => 'View in CRM'], 'url' => route('meetings.show', $meeting->id)];
        $blocks[] = ['type' => 'actions', 'elements' => $buttons];
        $blocks[] = ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => 'SalesCRM ArtxPro · Rescheduled & Calendar Updated']]];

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
        $business = $meeting->lead?->business_name ?? 'Client';

        $text = "Meeting Cancelled: {$business} ({$timePkt}) — Reason: {$reason}";
        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => '❌ Meeting Cancelled', 'emoji' => true]],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "*{$meeting->title}* — {$business}"]],
            ['type' => 'divider'],
            [
                'type' => 'section',
                'fields' => [
                    ['type' => 'mrkdwn', 'text' => "*Original Slot*\n{$timePkt} ({$tz})"],
                    ['type' => 'mrkdwn', 'text' => "*Organizer*\n" . ($organizer?->name ?? 'N/A')],
                ],
            ],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "*Reason*\n> {$reason}"]],
            ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => 'SalesCRM ArtxPro · Status: Cancelled']]],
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
        $isPhysical = $meeting->isPhysical();
        $mode = $isPhysical ? 'Physical' : ($meeting->isLegacyZoom() ? 'Zoom (Historical)' : 'Google Meet');
        $joinUrl = $meeting->effective_join_url;
        $business = $meeting->lead?->business_name ?? 'Client';
        $whereText = $isPhysical
            ? trim($meeting->location_address . ($meeting->location_details ? ' (' . $meeting->location_details . ')' : ''))
            : ($joinUrl ? "<{$joinUrl}|Join {$mode}>" : 'Google Meet link pending');

        $text = "Meeting Reminder ({$timeNotice}): {$business} at {$timePkt} ({$tz})";
        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => "⏰ Starts in {$timeNotice} — {$mode}", 'emoji' => true]],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "*{$meeting->title}* — {$business}"]],
            ['type' => 'divider'],
            [
                'type' => 'section',
                'fields' => [
                    ['type' => 'mrkdwn', 'text' => "*Time*\n{$timePkt} ({$tz})"],
                    ['type' => 'mrkdwn', 'text' => "*Attendees*\n" . ($salesPerson?->name ?? 'N/A') . ' · ' . ($meeting->salesHead?->name ?? 'Sales Head')],
                    ['type' => 'mrkdwn', 'text' => "*Organizer*\n" . ($organizer?->name ?? 'N/A')],
                    ['type' => 'mrkdwn', 'text' => ($isPhysical ? "*Location*\n" : "*Meeting Link*\n") . $whereText],
                ],
            ],
        ];

        $buttons = [];
        if ($isPhysical && $meeting->effective_maps_url) {
            $buttons[] = ['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => 'Open Google Maps'], 'url' => $meeting->effective_maps_url, 'style' => 'primary'];
        } elseif (!$isPhysical && $joinUrl) {
            $buttons[] = ['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => $meeting->isLegacyZoom() ? 'Join Zoom Meeting' : 'Join Google Meet'], 'url' => $joinUrl, 'style' => 'primary'];
        }
        $buttons[] = ['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => 'View in CRM'], 'url' => route('meetings.show', $meeting->id)];
        $blocks[] = ['type' => 'actions', 'elements' => $buttons];
        $blocks[] = ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => 'SalesCRM ArtxPro · Automated Reminder']]];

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
