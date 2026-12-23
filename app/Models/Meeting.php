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

    public const MODE_ONLINE = 'online';
    public const MODE_PHYSICAL = 'physical';

    protected $fillable = [
        'lead_id',
        'booked_by_id',
        'sales_person_id',
        'closer_id',
        'sales_head_id',
        'assigned_to_sales_head',
        'title',
        'meeting_mode',
        'location_address',
        'location_place_id',
        'location_lat',
        'location_lng',
        'location_maps_url',
        'location_details',
        'agenda',
        'notes',
        'scheduled_start_utc',
        'scheduled_end_utc',
        'duration_minutes',
        'client_timezone',
        'closer_timezone',
        'status',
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
        'client_email_sent_at',
        'cancellation_reason',
        'cancelled_by',
    ];

    protected $hidden = [
        'zoom_start_url',
    ];

    protected $casts = [
        'scheduled_start_utc' => 'datetime',
        'scheduled_end_utc' => 'datetime',
        'client_email_sent_at' => 'datetime',
        'is_first_meeting' => 'boolean',
        'assigned_to_sales_head' => 'boolean',
        'duration_minutes' => 'integer',
        'location_lat' => 'float',
        'location_lng' => 'float',
    ];

    protected static function booted(): void
    {
        static::saving(function (Meeting $meeting) {
            if ($meeting->sales_person_id && !$meeting->closer_id) {
                $meeting->closer_id = $meeting->sales_person_id;
            } elseif ($meeting->closer_id && !$meeting->sales_person_id) {
                $meeting->sales_person_id = $meeting->closer_id;
            }
            if (empty($meeting->meeting_mode)) {
                $meeting->meeting_mode = self::MODE_ONLINE;
            }
        });
    }

    /**
     * Qualification review is removed — every non-cancelled meeting counts directly!
     */
    public function scopeActiveMeetings($query)
    {
        return $query->where('status', '!=', 'cancelled');
    }

    public function isOnline(): bool
    {
        return ($this->meeting_mode ?: self::MODE_ONLINE) === self::MODE_ONLINE;
    }

    public function isPhysical(): bool
    {
        return $this->meeting_mode === self::MODE_PHYSICAL;
    }

    public function getEffectiveMapsUrlAttribute(): ?string
    {
        if (!empty($this->location_maps_url)) {
            return $this->location_maps_url;
        }
        if ($this->location_lat !== null && $this->location_lng !== null) {
            $url = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($this->location_lat . ',' . $this->location_lng);
            if (!empty($this->location_place_id)) {
                $url .= '&query_place_id=' . urlencode($this->location_place_id);
            }
            return $url;
        }
        if (!empty($this->location_address)) {
            return 'https://www.google.com/maps/search/?api=1&query=' . urlencode($this->location_address);
        }
        return null;
    }

    public function getAssigneeDisplayNameAttribute(): string
    {
        if ($this->salesPerson) {
            return $this->salesPerson->clean_name;
        }
        if ($this->salesHead) {
            return $this->salesHead->clean_name;
        }
        return 'Sales Team';
    }

    public function joinUrlFor(?User $user): ?string
    {
        if (!$this->isOnline() || !$user || !$user->canJoinMeeting($this)) {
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

    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    // Compatibility alias
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    public function salesHead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_head_id');
    }

    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function invitees(): HasMany
    {
        return $this->hasMany(MeetingInvitee::class)->orderBy('id');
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

    public static function buildGoogleMapsUrl(?string $address, ?string $placeId = null, ?float $lat = null, ?float $lng = null): ?string
    {
        if ($lat !== null && $lng !== null) {
            $url = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($lat . ',' . $lng);
            if ($placeId) {
                $url .= '&query_place_id=' . rawurlencode($placeId);
            }
            return $url;
        }
        $addr = trim((string) $address);
        if ($addr === '') {
            return null;
        }
        $url = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($addr);
        if ($placeId) {
            $url .= '&query_place_id=' . rawurlencode($placeId);
        }
        return $url;
    }
}
