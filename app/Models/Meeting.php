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

    public const PROVIDER_GOOGLE_MEET = 'google_meet';
    public const PROVIDER_ZOOM = 'zoom';
    public const PROVIDER_PHYSICAL = 'physical';

    protected $fillable = [
        'lead_id',
        'booked_by_id',
        'sales_person_id',
        'closer_id',
        'sales_head_id',
        'organizer_user_id',
        'assigned_to_sales_head',
        'title',
        'meeting_mode',
        'meeting_provider',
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
        // Preserved historical Zoom fields (read-only for legacy records; never deleted)
        'zoom_meeting_id',
        'zoom_join_url',
        'zoom_start_url',
        'zoom_status',
        'zoom_error',
        // Google Meet & Calendar Conference fields
        'google_meet_url',
        'google_meet_code',
        'google_meet_space_name',
        'google_meet_conference_id',
        'google_meet_request_id',
        'google_meet_status',
        'google_meet_error',
        'google_event_id_closer',
        'google_event_id_saleshead',
        'google_event_id_booker',
        'google_sync_status',
        'google_sync_error',
        'google_calendar_html_link',
        // Verified session timing & future-ready recording/transcript metadata
        'actual_started_at',
        'actual_ended_at',
        'actual_duration_minutes',
        'recording_consent_required',
        'recording_status',
        'transcript_status',
        'meet_metadata_synced_at',
        'meet_metadata_note',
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
        'actual_started_at' => 'datetime',
        'actual_ended_at' => 'datetime',
        'meet_metadata_synced_at' => 'datetime',
        'is_first_meeting' => 'boolean',
        'assigned_to_sales_head' => 'boolean',
        'recording_consent_required' => 'boolean',
        'duration_minutes' => 'integer',
        'actual_duration_minutes' => 'integer',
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
            if (empty($meeting->meeting_provider)) {
                if ($meeting->meeting_mode === self::MODE_PHYSICAL) {
                    $meeting->meeting_provider = self::PROVIDER_PHYSICAL;
                } elseif (!empty($meeting->zoom_join_url) && empty($meeting->google_meet_url)) {
                    $meeting->meeting_provider = self::PROVIDER_ZOOM;
                } else {
                    $meeting->meeting_provider = self::PROVIDER_GOOGLE_MEET;
                }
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

    public function isLegacyZoom(): bool
    {
        return $this->isOnline()
            && empty($this->google_meet_url)
            && ($this->meeting_provider === self::PROVIDER_ZOOM || !empty($this->zoom_join_url));
    }

    public function isGoogleMeet(): bool
    {
        return $this->isOnline() && !$this->isLegacyZoom();
    }

    public function getEffectiveJoinUrlAttribute(): ?string
    {
        if (!$this->isOnline()) {
            return null;
        }

        if (!empty($this->google_meet_url)) {
            return $this->google_meet_url;
        }

        if (!empty($this->zoom_join_url)) {
            return $this->zoom_join_url;
        }

        return null;
    }

    public function getOnlineProviderLabelAttribute(): string
    {
        if ($this->isPhysical()) {
            return 'Physical (In-Person)';
        }

        return $this->isLegacyZoom() ? 'Zoom (Historical)' : 'Google Meet';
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

        return $this->effective_join_url;
    }

    public static function extractMeetCodeFromUrl(?string $url): ?string
    {
        if (empty($url)) {
            return null;
        }

        if (preg_match('#meet\.google\.com/([a-z]{3}-[a-z]{4}-[a-z]{3})#i', $url, $matches)) {
            return strtolower($matches[1]);
        }

        return null;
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

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_user_id');
    }

    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function invitees(): HasMany
    {
        return $this->hasMany(MeetingInvitee::class)->orderBy('id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class)->orderBy('joined_at');
    }

    public function artifacts(): HasMany
    {
        return $this->hasMany(MeetingArtifact::class)->orderByDesc('created_at');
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
