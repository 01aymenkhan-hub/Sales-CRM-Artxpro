<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmNotification extends Model
{
    use HasFactory;

    public const SEVERITIES = ['success', 'info', 'warning', 'urgent'];

    public const CATEGORIES = [
        'leads' => [
            'label' => 'Leads & Status Updates',
            'description' => 'New lead assignments, reassignments, and pipeline stage changes',
        ],
        'meetings' => [
            'label' => 'Meetings & Follow-ups',
            'description' => 'New first consultations, follow-up sessions, and meeting updates',
        ],
        'rescheduling' => [
            'label' => 'Rescheduling Requests',
            'description' => 'Reschedule requests, approvals, declines, and alternative time proposals',
        ],
        'deals' => [
            'label' => 'Deal Closures & Reviews',
            'description' => 'Deal closure submissions, admin questions/returns, and approvals',
        ],
        'reminders' => [
            'label' => 'Meeting & Follow-up Reminders',
            'description' => '24-hour and 30-minute pre-call alerts and due follow-up reminders',
        ],
        'announcements' => [
            'label' => 'Admin Announcements',
            'description' => 'Team Hub announcements, recognition posts, and target reminders',
        ],
        'team' => [
            'label' => 'Team & Account Updates',
            'description' => 'New employee/operator accounts and role/schedule notices',
        ],
        'achievements' => [
            'label' => 'Achievements & Milestones',
            'description' => 'Unlocked performance badges and leaderboard milestones',
        ],
    ];

    protected $fillable = [
        'user_id',
        'title',
        'message',
        'type',
        'severity',
        'category',
        'actor_id',
        'actor_name',
        'action_url',
        'dedupe_key',
        'read_at',
        'data',
    ];

    protected $casts = [
        'read_at' => 'datetime',
        'data' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function markAsRead(): void
    {
        if (!$this->read_at) {
            $this->update(['read_at' => now()]);
        }
    }

    public function isSelfAction(): bool
    {
        return $this->actor_id !== null && (int) $this->actor_id === (int) $this->user_id;
    }

    /**
     * Resolve Lucide icon name based on notification type & severity
     */
    public function resolvedIcon(): string
    {
        return match ($this->type) {
            'achievement' => 'trophy',
            'deal_approved' => 'badge-dollar-sign',
            'deal_submitted' => 'file-check-2',
            'deal_returned' => 'alert-triangle',
            'meeting_booked' => 'calendar-check',
            'meeting_rescheduled', 'reschedule_requested' => 'calendar-clock',
            'lead_assigned' => 'user-plus',
            'lead_status_changed' => 'git-branch',
            'announcement' => 'megaphone',
            'team_member' => 'users',
            'reminder' => 'bell-ring',
            'dnc_alert' => 'shield-alert',
            default => match ($this->severity) {
                'success' => 'check-circle-2',
                'warning' => 'alert-triangle',
                'urgent' => 'siren',
                default => 'bell',
            },
        };
    }

    /**
     * Normalized JSON payload for bottom-right toast UI, header bell sync, and Web Push
     */
    /**
     * Build a brief, lock-screen-safe preview containing zero sensitive client details
     * (no lead names, phone numbers, deal values, or confidential reasons).
     *
     * @return array{title:string, body:string}
     */
    public function safeMobilePreview(): array
    {
        $data = is_array($this->data) ? $this->data : [];
        if (!empty($data['force_test'])) {
            return [
                'title' => 'Sales CRM Test Alert',
                'body' => 'Push notifications are active and connected on this device.',
            ];
        }

        $type = (string) ($this->type ?: 'general');
        $category = (string) ($this->category ?: 'general');

        return match ($type) {
            'lead_assigned', 'lead_created' => [
                'title' => 'New Lead Assigned',
                'body' => 'A lead assignment is ready for review in Sales CRM.',
            ],
            'lead_reassigned' => [
                'title' => 'Lead Assignment Updated',
                'body' => 'A lead assignment changed in your CRM queue.',
            ],
            'lead_disqualified', 'disqualification_requested' => [
                'title' => 'Qualification Review',
                'body' => 'A lead qualification update requires your review.',
            ],
            'meeting_booked', 'meeting_assigned' => [
                'title' => 'New Meeting Assigned',
                'body' => 'A scheduled meeting update is ready in Sales CRM.',
            ],
            'meeting_qualified' => [
                'title' => 'Meeting Qualified',
                'body' => 'A meeting status update was recorded in Sales CRM.',
            ],
            'meeting_cancelled' => [
                'title' => 'Meeting Updated',
                'body' => 'A scheduled meeting was updated in Sales CRM.',
            ],
            'reschedule_requested' => [
                'title' => 'Approval Required',
                'body' => 'A reschedule request requires Sales Head review.',
            ],
            'reschedule_approved', 'meeting_rescheduled' => [
                'title' => 'Reschedule Approved',
                'body' => 'A meeting schedule update has been approved.',
            ],
            'reschedule_rejected', 'reschedule_declined', 'reschedule_alternative' => [
                'title' => 'Reschedule Update',
                'body' => 'There is an update on a meeting reschedule request.',
            ],
            'deal_closed', 'deal_submitted', 'deal_approved', 'deal_rejected', 'deal_returned' => [
                'title' => 'Deal Pipeline Update',
                'body' => 'A deal approval or closure update is ready in Sales CRM.',
            ],
            'follow_up_due', 'meeting_reminder' => [
                'title' => 'Schedule Reminder',
                'body' => 'You have an upcoming call or follow-up reminder.',
            ],
            'team_announcement', 'announcement' => [
                'title' => 'Team Hub Update',
                'body' => 'A new Sales CRM team announcement was posted.',
            ],
            'achievement_unlocked', 'badge_unlocked' => [
                'title' => 'New Achievement',
                'body' => 'You unlocked a new milestone in Sales CRM.',
            ],
            'account_created', 'account_updated' => [
                'title' => 'Account Update',
                'body' => 'Your Sales CRM account details were updated.',
            ],
            default => match ($category) {
                'leads' => [
                    'title' => 'Lead Update',
                    'body' => 'You have a new lead update in Sales CRM.',
                ],
                'meetings' => [
                    'title' => 'Meeting Update',
                    'body' => 'You have a meeting update in Sales CRM.',
                ],
                'rescheduling' => [
                    'title' => 'Reschedule Update',
                    'body' => 'A reschedule approval update is ready to review.',
                ],
                'deals' => [
                    'title' => 'Deal Update',
                    'body' => 'You have a deal closure update in Sales CRM.',
                ],
                'reminders' => [
                    'title' => 'CRM Reminder',
                    'body' => 'You have an upcoming reminder in Sales CRM.',
                ],
                'announcements' => [
                    'title' => 'Team Hub',
                    'body' => 'A new announcement is waiting in Sales CRM.',
                ],
                'achievements' => [
                    'title' => 'Milestone Reached',
                    'body' => 'A new achievement update is ready in Sales CRM.',
                ],
                'team' => [
                    'title' => 'Team Update',
                    'body' => 'You have a team activity update in Sales CRM.',
                ],
                default => [
                    'title' => 'Sales CRM Alert',
                    'body' => 'You have a new notification. Open the app to view details.',
                ],
            },
        };
    }

    /**
     * Resolve structured native mobile navigation target from action URL and notification metadata.
     *
     * @return array{screen:string, params:array<string, int|string>}
     */
    public function mobileDeepLinkTarget(): array
    {
        $path = (string) (parse_url((string) ($this->action_url ?: ''), PHP_URL_PATH) ?? '');
        $data = is_array($this->data) ? $this->data : [];

        if (preg_match('#^/rescheduling(?:/(\d+))?#', $path, $matches)) {
            return [
                'screen' => 'Rescheduling',
                'params' => isset($matches[1]) ? ['requestId' => (int) $matches[1]] : [],
            ];
        }

        if (preg_match('#^/meetings/(\d+)/reschedule#', $path, $matches)) {
            return [
                'screen' => 'Rescheduling',
                'params' => ['meetingId' => (int) $matches[1]],
            ];
        }

        if (preg_match('#^/meeting-qualifications#', $path)) {
            return ['screen' => 'Qualifications', 'params' => []];
        }

        if (preg_match('#^/meetings/(\d+)#', $path, $matches)) {
            return [
                'screen' => 'MeetingDetail',
                'params' => ['meetingId' => (int) $matches[1]],
            ];
        }

        if (preg_match('#^/leads/(\d+)#', $path, $matches)) {
            return [
                'screen' => 'LeadDetail',
                'params' => ['leadId' => (int) $matches[1]],
            ];
        }

        if (preg_match('#^/deals/(\d+)#', $path, $matches)) {
            return [
                'screen' => 'DealDetail',
                'params' => ['dealId' => (int) $matches[1]],
            ];
        }

        if (preg_match('#^/team-hub#', $path)) {
            return ['screen' => 'TeamHub', 'params' => []];
        }

        if (preg_match('#^/achievements#', $path)) {
            return ['screen' => 'Achievements', 'params' => []];
        }

        if (preg_match('#^/users(?:/(\d+))?#', $path, $matches)) {
            return [
                'screen' => 'Users',
                'params' => isset($matches[1]) ? ['userId' => (int) $matches[1]] : [],
            ];
        }

        if (preg_match('#^/profile#', $path)) {
            return ['screen' => 'Profile', 'params' => []];
        }

        if (preg_match('#^/notifications#', $path)) {
            return ['screen' => 'Notifications', 'params' => []];
        }

        if (preg_match('#^/dashboard#', $path)) {
            return ['screen' => 'Dashboard', 'params' => []];
        }

        if (!empty($data['rescheduling_request_id'])) {
            return [
                'screen' => 'Rescheduling',
                'params' => ['requestId' => (int) $data['rescheduling_request_id']],
            ];
        }

        if (!empty($data['meeting_id'])) {
            return [
                'screen' => 'MeetingDetail',
                'params' => ['meetingId' => (int) $data['meeting_id']],
            ];
        }

        if (!empty($data['lead_id'])) {
            return [
                'screen' => 'LeadDetail',
                'params' => ['leadId' => (int) $data['lead_id']],
            ];
        }

        if (!empty($data['deal_id'])) {
            return [
                'screen' => 'DealDetail',
                'params' => ['dealId' => (int) $data['deal_id']],
            ];
        }

        return match ($this->category) {
            'rescheduling' => ['screen' => 'Rescheduling', 'params' => []],
            'announcements' => ['screen' => 'TeamHub', 'params' => []],
            'achievements' => ['screen' => 'Achievements', 'params' => []],
            default => ['screen' => 'Notifications', 'params' => []],
        };
    }

    public function toFrontendPayload(?string $viewerTimezone = null): array
    {
        $tz = $viewerTimezone ?: ($this->user?->timezone ?: 'UTC');
        $localTime = $this->created_at?->copy()->setTimezone($tz);
        $target = $this->mobileDeepLinkTarget();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'message' => $this->message,
            'type' => $this->type ?: 'general',
            'severity' => in_array($this->severity, self::SEVERITIES, true) ? $this->severity : 'info',
            'category' => $this->category ?: 'general',
            'icon' => $this->resolvedIcon(),
            'actor_id' => $this->actor_id,
            'actor_name' => $this->actor_name ?: $this->actor?->name,
            'is_self_action' => $this->isSelfAction(),
            'action_url' => $this->action_url ?: route('notifications.index'),
            'target_screen' => $target['screen'],
            'target_params' => $target['params'],
            'read' => !is_null($this->read_at),
            'created_at_iso' => $this->created_at?->toIso8601String(),
            'time_label' => $localTime ? $localTime->format('g:i A') : 'Just now',
            'time_ago' => $this->created_at ? $this->created_at->diffForHumans() : 'Just now',
        ];
    }
}
