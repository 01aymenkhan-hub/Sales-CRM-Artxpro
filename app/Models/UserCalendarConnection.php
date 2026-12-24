<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserCalendarConnection extends Model
{
    use HasFactory;

    public const SCOPE_OPENID = 'openid';
    public const SCOPE_USERINFO_EMAIL = 'https://www.googleapis.com/auth/userinfo.email';
    public const SCOPE_USERINFO_PROFILE = 'https://www.googleapis.com/auth/userinfo.profile';
    public const SCOPE_CALENDAR_EVENTS = 'https://www.googleapis.com/auth/calendar.events';
    public const SCOPE_MEET_SPACE_CREATED = 'https://www.googleapis.com/auth/meetings.space.created';
    public const SCOPE_MEET_SPACE_READONLY = 'https://www.googleapis.com/auth/meetings.space.readonly';

    protected $fillable = [
        'user_id',
        'provider',
        'google_email',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'calendar_id',
        'granted_scopes',
        'calendar_authorized',
        'calendar_test_status',
        'calendar_last_error',
        'meet_authorized',
        'meet_test_status',
        'meet_last_error',
        'reauthorization_required',
        'sync_status',
        'last_error',
        'last_sync_error_code',
        'last_synced_at',
        'last_tested_at',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'token_expires_at' => 'datetime',
        'last_synced_at' => 'datetime',
        'last_tested_at' => 'datetime',
        'calendar_authorized' => 'boolean',
        'meet_authorized' => 'boolean',
        'reauthorization_required' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->token_expires_at !== null
            && $this->token_expires_at->copy()->subSeconds(60)->isPast();
    }

    /**
     * @return array<int, string>
     */
    public function getGrantedScopesListAttribute(): array
    {
        $raw = trim((string) $this->granted_scopes);
        if ($raw === '') {
            return [];
        }

        return array_values(array_unique(array_filter(preg_split('/[\s,]+/', $raw) ?: [])));
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->granted_scopes_list, true);
    }

    public function hasCalendarScope(): bool
    {
        return $this->hasScope(self::SCOPE_CALENDAR_EVENTS)
            || ($this->granted_scopes_list === [] && (bool) $this->calendar_authorized);
    }

    public function hasMeetScopes(): bool
    {
        return ($this->hasScope(self::SCOPE_MEET_SPACE_CREATED) && $this->hasScope(self::SCOPE_MEET_SPACE_READONLY))
            || ($this->granted_scopes_list === [] && (bool) $this->meet_authorized);
    }

    public function hasMeetReadScope(): bool
    {
        return $this->hasScope(self::SCOPE_MEET_SPACE_READONLY)
            || $this->hasScope(self::SCOPE_MEET_SPACE_CREATED)
            || ($this->granted_scopes_list === [] && (bool) $this->meet_authorized);
    }

    public function hasCalendarVerified(): bool
    {
        return $this->calendar_test_status === 'verified' && $this->hasCalendarScope();
    }

    public function hasMeetVerified(): bool
    {
        return $this->meet_test_status === 'verified' && $this->hasMeetScopes();
    }

    /**
     * True ONLY when all required Calendar + Meet scopes are present AND live API checks for both succeeded.
     */
    public function isFullyVerified(): bool
    {
        return $this->sync_status === 'connected'
            && !$this->reauthorization_required
            && !empty($this->refresh_token)
            && $this->hasCalendarVerified()
            && $this->hasMeetVerified();
    }

    /**
     * @return array<int, string>
     */
    public function getMissingRequiredScopesAttribute(): array
    {
        $required = [
            self::SCOPE_CALENDAR_EVENTS,
            self::SCOPE_MEET_SPACE_CREATED,
            self::SCOPE_MEET_SPACE_READONLY,
        ];

        $granted = $this->granted_scopes_list;
        return array_values(array_filter($required, fn(string $s) => !in_array($s, $granted, true)));
    }

    public function isUsableForOnlineMeetings(): bool
    {
        return $this->sync_status === 'connected'
            && $this->hasCalendarScope()
            && !empty($this->access_token);
    }

    public function needsReauthorization(): bool
    {
        return (bool) $this->reauthorization_required
            || !$this->hasCalendarScope()
            || !$this->hasMeetScopes()
            || empty($this->refresh_token);
    }
}
