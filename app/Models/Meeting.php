<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Meeting extends Model
{
    use HasFactory;

    public const QUALIFICATION_PENDING_REVIEW = 'pending_review';
    public const QUALIFICATION_QUALIFIED = 'qualified';
    public const QUALIFICATION_DISQUALIFICATION_PENDING = 'disqualification_pending_admin';
    public const QUALIFICATION_DISQUALIFIED = 'disqualified';

    protected $fillable = [
        'lead_id',
        'booked_by_id',
        'closer_id',
        'sales_head_id',
        'assigned_to_sales_head',
        'title',
        'agenda',
        'notes',
        'scheduled_start_utc',
        'scheduled_end_utc',
        'duration_minutes',
        'client_timezone',
        'closer_timezone',
        'status',
        'qualification_status',
        'qualification_reviewed_by',
        'qualification_reviewed_at',
        'disqualification_reason',
        'disqualification_requested_by',
        'disqualification_requested_at',
        'qualification_admin_decision',
        'qualification_admin_notes',
        'qualification_admin_by',
        'qualification_admin_at',
        'call_recording_url',
        'call_transcript',
        'is_first_meeting',
        'zoom_meeting_id',
        'zoom_join_url',
        'zoom_start_url',
        'zoom_status',
        'zoom_error',
        'google_event_id_closer',
        'google_event_id_saleshead',
        'google_event_id_booker',
        'google_sync_status',
        'google_sync_error',
        'cancellation_reason',
        'cancelled_by',
    ];

    protected $hidden = [
        'zoom_start_url',
    ];

    protected $casts = [
        'scheduled_start_utc' => 'datetime',
        'scheduled_end_utc' => 'datetime',
        'qualification_reviewed_at' => 'datetime',
        'disqualification_requested_at' => 'datetime',
        'qualification_admin_at' => 'datetime',
        'is_first_meeting' => 'boolean',
        'assigned_to_sales_head' => 'boolean',
        'duration_minutes' => 'integer',
    ];

    /**
     * Scope: only bookings that are NOT cancelled AND confirmed Qualified count toward Booker targets, progress, leaderboard & achievements.
     */
    public function scopeCountsForBookerProgress($query)
    {
        return $query->where('status', '!=', 'cancelled')
            ->where('qualification_status', self::QUALIFICATION_QUALIFIED);
    }

    public function isPendingQualificationReview(): bool
    {
        return $this->qualification_status === self::QUALIFICATION_PENDING_REVIEW;
    }

    public function isQualified(): bool
    {
        return $this->qualification_status === self::QUALIFICATION_QUALIFIED;
    }

    public function isDisqualificationPendingAdmin(): bool
    {
        return $this->qualification_status === self::QUALIFICATION_DISQUALIFICATION_PENDING;
    }

    public function isDisqualified(): bool
    {
        return $this->qualification_status === self::QUALIFICATION_DISQUALIFIED;
    }

    public function getQualificationLabelAttribute(): string
    {
        return match ($this->qualification_status) {
            self::QUALIFICATION_PENDING_REVIEW => 'Pending Closer Review',
            self::QUALIFICATION_QUALIFIED => 'Qualified',
            self::QUALIFICATION_DISQUALIFICATION_PENDING => 'Disqualification Pending Admin',
            self::QUALIFICATION_DISQUALIFIED => 'Disqualified',
            default => ucwords(str_replace('_', ' ', (string) $this->qualification_status)),
        };
    }

    public function getQualificationBadgeClassAttribute(): string
    {
        return match ($this->qualification_status) {
            self::QUALIFICATION_PENDING_REVIEW => 'badge-amber',
            self::QUALIFICATION_QUALIFIED => 'badge-emerald',
            self::QUALIFICATION_DISQUALIFICATION_PENDING => 'badge-rose',
            self::QUALIFICATION_DISQUALIFIED => 'badge-rose',
            default => 'badge-slate',
        };
    }

    public function getAssigneeDisplayNameAttribute(): string
    {
        if ($this->assigned_to_sales_head || !$this->closer_id) {
            return User::stripRoleSuffix($this->salesHead?->name ?? 'Sales Head') ?: 'Sales Head';
        }

        return User::stripRoleSuffix($this->closer?->name ?? 'Unassigned') ?: 'Unassigned';
    }

    public function getAssigneeRoleAttribute(): string
    {
        if ($this->assigned_to_sales_head || !$this->closer_id) {
            return 'admin';
        }

        return 'closer';
    }

    /**
     * Return join URL ONLY for CRM staff permitted to join (assigned Closer or Admin / Sales Head).
     * Never exposes join links to Bookers or unassigned Closers.
     */
    public function joinUrlFor(?User $user): ?string
    {
        if (!$user || !$user->canJoinMeeting($this)) {
            return null;
        }

        return $this->zoom_join_url ?: null;
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function bookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closer_id');
    }

    public function salesHead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_head_id');
    }

    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function qualificationReviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'qualification_reviewed_by');
    }

    public function disqualificationRequestedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disqualification_requested_by');
    }

    public function qualificationAdminByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'qualification_admin_by');
    }

    public function attendance(): HasOne
    {
        return $this->hasOne(MeetingAttendance::class);
    }

    public function outcome(): HasOne
    {
        return $this->hasOne(MeetingOutcome::class);
    }

    public function reschedulingRequests(): HasMany
    {
        return $this->hasMany(ReschedulingRequest::class)->orderBy('created_at', 'desc');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(MeetingReminder::class);
    }

    public function getLocalStart(string $timezone): Carbon
    {
        return $this->scheduled_start_utc->copy()->setTimezone($timezone);
    }

    public function getLocalEnd(string $timezone): Carbon
    {
        return $this->scheduled_end_utc->copy()->setTimezone($timezone);
    }
}
