<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClickUpConnection extends Model
{
    use HasFactory;

    protected $table = 'clickup_connections';

    protected $fillable = [
        'connected_by',
        'clickup_user_id',
        'clickup_username',
        'clickup_email',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'workspace_id',
        'workspace_name',
        'space_id',
        'space_name',
        'folder_id',
        'folder_name',
        'list_id',
        'list_name',
        'webhook_id',
        'webhook_secret',
        'webhook_endpoint',
        'status',
        'last_tested_at',
        'last_synced_at',
        'last_error',
        'event_settings',
        'status_mappings',
        'include_contact_name',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
        'webhook_secret',
    ];

    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'webhook_secret' => 'encrypted',
        'token_expires_at' => 'datetime',
        'last_tested_at' => 'datetime',
        'last_synced_at' => 'datetime',
        'event_settings' => 'array',
        'status_mappings' => 'array',
        'include_contact_name' => 'boolean',
    ];

    /**
     * Supported CRM Events mapped to ClickUp Task creation
     */
    public const SUPPORTED_EVENTS = [
        'first_meeting_booked' => [
            'label' => 'First Meeting Booked',
            'description' => 'Create a ClickUp task when a Booker schedules a first client consultation.',
            'default_enabled' => true,
            'default_priority' => 2, // High
        ],
        'followup_meeting_scheduled' => [
            'label' => 'Follow-up Meeting Scheduled',
            'description' => 'Create a ClickUp task when a Closer schedules a follow-up session.',
            'default_enabled' => true,
            'default_priority' => 3, // Normal
        ],
        'demo_requested' => [
            'label' => 'Demo Requested',
            'description' => 'Create a ClickUp task when a prospect requests a product demonstration.',
            'default_enabled' => true,
            'default_priority' => 2, // High
        ],
        'proposal_requested' => [
            'label' => 'Proposal Requested',
            'description' => 'Create a ClickUp task when a prospect requests a formal pricing proposal.',
            'default_enabled' => true,
            'default_priority' => 2, // High
        ],
        'deal_closure_submitted' => [
            'label' => 'Deal Closure Submitted',
            'description' => 'Create an urgent review task when a Closer submits a deal closure package.',
            'default_enabled' => true,
            'default_priority' => 1, // Urgent
        ],
        'deal_approved' => [
            'label' => 'Deal Approved',
            'description' => 'Create an onboarding/kickoff task after Admin officially approves a deal.',
            'default_enabled' => true,
            'default_priority' => 2, // High
        ],
        'meeting_rescheduled' => [
            'label' => 'Meeting Rescheduled',
            'description' => 'Create or update the ClickUp task when a meeting time is officially rescheduled.',
            'default_enabled' => true,
            'default_priority' => 2, // High
        ],
        'sales_followup_created' => [
            'label' => 'Important Sales Follow-up Created',
            'description' => 'Create a ClickUp task when a follow-up action item is logged for a prospect.',
            'default_enabled' => true,
            'default_priority' => 3, // Normal
        ],
    ];

    /**
     * Safe default ClickUp Status -> CRM Lead Status mapping.
     * NOTE: 'deal_won' and 'dnc' are strictly forbidden from webhook sync; CRM remains source of truth.
     */
    public const DEFAULT_STATUS_MAPPINGS = [
        'to do' => 'follow_up_required',
        'in progress' => 'negotiation',
        'demo scheduled' => 'demo_scheduled',
        'proposal sent' => 'proposal_sent',
        'complete' => 'meeting_completed',
    ];

    /**
     * CRM statuses that ClickUp webhooks are strictly allowed to update on Leads
     */
    public const ALLOWED_WEBHOOK_CRM_STATUSES = [
        'contacted' => 'Contacted',
        'interested' => 'Interested',
        'follow_up_required' => 'Follow-up Required',
        'meeting_completed' => 'Meeting Completed',
        'demo_requested' => 'Demo Requested',
        'demo_scheduled' => 'Demo Scheduled',
        'proposal_requested' => 'Proposal Requested',
        'proposal_sent' => 'Proposal Sent',
        'negotiation' => 'Negotiation',
    ];

    public function connectedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by');
    }

    public static function current(): ?self
    {
        return self::orderByDesc('id')->first();
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected' && !empty($this->access_token);
    }

    public function isReadyForTasks(): bool
    {
        return $this->isConnected() && !empty($this->workspace_id) && !empty($this->list_id);
    }

    public function hasRegisteredWebhook(): bool
    {
        return $this->isConnected() && !empty($this->webhook_id) && !empty($this->webhook_secret);
    }

    public function isEventEnabled(string $eventKey): bool
    {
        $settings = $this->event_settings ?? [];
        if (array_key_exists($eventKey, $settings)) {
            $val = $settings[$eventKey];
            if (is_array($val)) {
                return (bool)($val['enabled'] ?? false);
            }
            return (bool)$val;
        }

        return (bool)(self::SUPPORTED_EVENTS[$eventKey]['default_enabled'] ?? false);
    }

    public function priorityForEvent(string $eventKey): int
    {
        $settings = $this->event_settings ?? [];
        if (isset($settings[$eventKey]['priority'])) {
            $p = (int)$settings[$eventKey]['priority'];
            if ($p >= 1 && $p <= 4) {
                return $p;
            }
        }

        return (int)(self::SUPPORTED_EVENTS[$eventKey]['default_priority'] ?? 3);
    }

    public function getEffectiveStatusMappings(): array
    {
        return !empty($this->status_mappings) ? $this->status_mappings : self::DEFAULT_STATUS_MAPPINGS;
    }
}
