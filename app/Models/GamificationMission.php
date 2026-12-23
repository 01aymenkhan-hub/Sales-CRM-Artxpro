<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GamificationMission extends Model
{
    use HasFactory;

    public const PERIOD_DAILY = 'daily';
    public const PERIOD_WEEKLY = 'weekly';
    public const PERIOD_MONTHLY = 'monthly';

    public const PERIODS = [
        self::PERIOD_DAILY => 'Daily',
        self::PERIOD_WEEKLY => 'Weekly',
        self::PERIOD_MONTHLY => 'Monthly',
    ];

    public const QUALIFYING_EVENTS = [
        'logged_call' => ['label' => 'Logged Calls', 'unit' => 'logged calls', 'roles' => ['booker', 'closer']],
        'client_response' => ['label' => 'Client Responses', 'unit' => 'client responses', 'roles' => ['booker', 'closer']],
        'lead_imported' => ['label' => 'Leads Imported / Created', 'unit' => 'leads', 'roles' => ['booker']],
        'board_status_move' => ['label' => 'Calling Board Updates', 'unit' => 'status updates', 'roles' => ['booker']],
        'meeting_booked' => ['label' => 'Meetings Booked', 'unit' => 'meetings booked', 'roles' => ['booker']],
        'meeting_qualified' => ['label' => 'Qualified Meetings', 'unit' => 'qualified meetings', 'roles' => ['booker']],
        'meeting_held' => ['label' => 'Meetings Attended (Held)', 'unit' => 'meetings held', 'roles' => ['closer']],
        'followup_completed' => ['label' => 'Completed Follow-Ups', 'unit' => 'completed follow-ups', 'roles' => ['booker', 'closer']],
        'followup_meeting_booked' => ['label' => 'Follow-Up Meetings Booked', 'unit' => 'follow-up meetings', 'roles' => ['closer']],
        'meeting_outcome_recorded' => ['label' => 'Meeting Outcomes Recorded', 'unit' => 'outcomes recorded', 'roles' => ['closer']],
        'deal_won' => ['label' => 'Admin-Approved Deals Won', 'unit' => 'approved deals', 'roles' => ['closer']],
    ];

    protected $fillable = [
        'role_name',
        'period_type',
        'title',
        'description',
        'event_key',
        'target_value',
        'reward_points',
        'badge_name',
        'icon',
        'color',
        'profile_title',
        'reward_label',
        'is_active',
        'rule_version',
        'updated_by',
    ];

    protected $casts = [
        'target_value' => 'decimal:2',
        'reward_points' => 'integer',
        'is_active' => 'boolean',
        'rule_version' => 'integer',
    ];

    public function completions(): HasMany
    {
        return $this->hasMany(UserMissionCompletion::class, 'mission_id');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getEventLabelAttribute(): string
    {
        return self::QUALIFYING_EVENTS[$this->event_key]['label'] ?? ucwords(str_replace('_', ' ', $this->event_key));
    }

    public function getEventUnitAttribute(): string
    {
        return self::QUALIFYING_EVENTS[$this->event_key]['unit'] ?? str_replace('_', ' ', $this->event_key);
    }
}
