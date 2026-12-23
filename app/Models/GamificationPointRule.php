<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GamificationPointRule extends Model
{
    use HasFactory;

    public const EVENT_CATALOG = [
        'lead_imported' => ['label' => 'Lead Imported / Assigned', 'roles' => ['booker']],
        'lead_created' => ['label' => 'Manual Lead Added', 'roles' => ['booker']],
        'logged_call' => ['label' => 'Logged Call', 'roles' => ['booker', 'closer']],
        'client_response' => ['label' => 'Client Response Recorded', 'roles' => ['booker', 'closer']],
        'board_status_move' => ['label' => 'Calling Board Status Update', 'roles' => ['booker']],
        'phone_copied' => ['label' => 'Phone Number Copied (Non-Call)', 'roles' => ['booker']],
        'meeting_booked' => ['label' => 'First Meeting Booked', 'roles' => ['booker']],
        'meeting_qualified' => ['label' => 'Booking Verified Qualified', 'roles' => ['booker']],
        'meeting_rescheduled' => ['label' => 'Meeting Reschedule Requested', 'roles' => ['booker', 'closer']],
        'meeting_cancelled' => ['label' => 'Meeting Cancelled', 'roles' => ['booker', 'closer']],
        'meeting_held' => ['label' => 'Meeting Attended (Held)', 'roles' => ['closer']],
        'meeting_outcome_recorded' => ['label' => 'Meeting Outcome Logged', 'roles' => ['closer']],
        'followup_completed' => ['label' => 'Follow-Up Task Completed', 'roles' => ['booker', 'closer']],
        'followup_meeting_booked' => ['label' => 'Follow-Up Meeting Booked', 'roles' => ['closer']],
        'deal_won' => ['label' => 'Admin-Approved Deal Won', 'roles' => ['closer']],
    ];

    protected $fillable = [
        'role_name',
        'event_key',
        'label',
        'description',
        'points',
        'counts_for_streak',
        'is_active',
        'rule_version',
        'updated_by',
    ];

    protected $casts = [
        'points' => 'integer',
        'counts_for_streak' => 'boolean',
        'is_active' => 'boolean',
        'rule_version' => 'integer',
    ];

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
