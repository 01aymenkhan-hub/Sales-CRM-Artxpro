<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'role_id',
        'name',
        'email',
        'phone',
        'status',
        'country',
        'timezone',
        'avatar_path',
        'theme_preference',
        'password',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isAdmin(): bool
    {
        return $this->role?->name === 'admin';
    }

    public function isBooker(): bool
    {
        return $this->role?->name === 'booker';
    }

    public function isCloser(): bool
    {
        return $this->role?->name === 'closer';
    }

    public function hasWorkingSchedule(): bool
    {
        return $this->isCloser() || $this->isBooker();
    }

    public function workingSchedules(): HasMany
    {
        return $this->hasMany(UserWorkingSchedule::class);
    }

    public function scheduleOverrides(): HasMany
    {
        return $this->hasMany(UserScheduleOverride::class);
    }

    public function calendarConnection(): HasOne
    {
        return $this->hasOne(UserCalendarConnection::class)->where('provider', 'google');
    }

    public function leadsAsBooker(): HasMany
    {
        return $this->hasMany(Lead::class, 'assigned_booker_id');
    }

    public function leadsAsCloser(): HasMany
    {
        return $this->hasMany(Lead::class, 'assigned_closer_id');
    }

    public function bookedMeetings(): HasMany
    {
        return $this->hasMany(Meeting::class, 'booked_by_id');
    }

    public function closerMeetings(): HasMany
    {
        return $this->hasMany(Meeting::class, 'closer_id');
    }

    public function salesHeadMeetings(): HasMany
    {
        return $this->hasMany(Meeting::class, 'sales_head_id');
    }

    public function dealClosureRequests(): HasMany
    {
        return $this->hasMany(DealClosureRequest::class, 'closer_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(CrmNotification::class)->orderBy('created_at', 'desc');
    }

    public function notificationPreference(): HasOne
    {
        return $this->hasOne(UserNotificationPreference::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class)->orderByDesc('updated_at');
    }

    public function mobilePushTokens(): HasMany
    {
        return $this->hasMany(MobilePushToken::class)->orderByDesc('updated_at');
    }

    public function unreadNotificationsCount(): int
    {
        return $this->notifications()->whereNull('read_at')->count();
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class)->orderByDesc('created_at');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(Target::class);
    }

    public function userAchievements(): HasMany
    {
        return $this->hasMany(UserAchievement::class)->with('achievement')->orderBy('unlocked_at', 'desc');
    }

    public function gamificationEvents(): HasMany
    {
        return $this->hasMany(GamificationEvent::class)->orderByDesc('occurred_at');
    }

    public function levelUnlocks(): HasMany
    {
        return $this->hasMany(UserLevelUnlock::class)->with('level')->orderByDesc('unlocked_at');
    }

    public function levelRetentionLogs(): HasMany
    {
        return $this->hasMany(UserLevelRetentionLog::class)->orderByDesc('evaluated_at');
    }

    public function missionCompletions(): HasMany
    {
        return $this->hasMany(UserMissionCompletion::class)->with('mission')->orderByDesc('completed_at');
    }

    public function effectiveTheme(): string
    {
        $pref = $this->theme_preference ?? 'light';
        return in_array($pref, ['light', 'dark', 'gamification'], true) ? $pref : 'light';
    }

    public function activeProfileTitle(): ?string
    {
        $latestLevelTitle = $this->levelUnlocks()
            ->where('is_currently_active', true)
            ->whereNotNull('profile_title_snapshot')
            ->where('profile_title_snapshot', '!=', '')
            ->orderByDesc('threshold_snapshot')
            ->orderByDesc('unlocked_at')
            ->value('profile_title_snapshot');

        if ($latestLevelTitle) {
            return $latestLevelTitle;
        }

        $latestMissionTitle = $this->missionCompletions()
            ->whereNotNull('profile_title_snapshot')
            ->where('profile_title_snapshot', '!=', '')
            ->orderByDesc('completed_at')
            ->value('profile_title_snapshot');

        if ($latestMissionTitle) {
            return $latestMissionTitle;
        }

        return $this->userAchievements()
            ->whereNotNull('profile_title_snapshot')
            ->where('profile_title_snapshot', '!=', '')
            ->orderByDesc('unlocked_at')
            ->value('profile_title_snapshot');
    }

    public function getAvatarUrlAttribute(): ?string
    {
        if (!$this->avatar_path) {
            return null;
        }
        return route('users.avatar', $this->id) . '?v=' . ($this->updated_at?->timestamp ?? 1);
    }

    public static function stripRoleSuffix(?string $name): string
    {
        $clean = preg_replace('/\s*\((?:booker|meeting\s*booker|closer|sales\s*head|admin(?:\s*\/\s*sales\s*head)?|staff|user)\)\s*/iu', '', trim((string) $name));
        $clean = preg_replace('/\s{2,}/', ' ', (string) $clean);
        return trim((string) $clean);
    }

    public static function inferRoleFromName(?string $name): ?string
    {
        $n = (string) $name;
        if (preg_match('/\(\s*(?:sales\s*head|admin)\s*\)/i', $n)) {
            return 'admin';
        }
        if (preg_match('/\(\s*closer\s*\)/i', $n)) {
            return 'closer';
        }
        if (preg_match('/\(\s*(?:meeting\s*)?booker\s*\)/i', $n)) {
            return 'booker';
        }
        return null;
    }

    public static function roleBadgeMeta(?string $role, ?string $fallbackName = null): array
    {
        $normalized = strtolower(trim((string) ($role ?: self::inferRoleFromName($fallbackName) ?: '')));

        return match (true) {
            in_array($normalized, ['admin', 'sales_head', 'sales head'], true) => [
                'role' => 'admin',
                'label' => 'Sales Head',
                'pill_class' => 'crm-role-pill--admin',
                'dark_pill_class' => 'crm-role-pill--admin crm-role-pill--dark',
            ],
            $normalized === 'closer' => [
                'role' => 'closer',
                'label' => 'Closer',
                'pill_class' => 'crm-role-pill--closer',
                'dark_pill_class' => 'crm-role-pill--closer crm-role-pill--dark',
            ],
            in_array($normalized, ['booker', 'meeting_booker', 'meeting booker'], true) => [
                'role' => 'booker',
                'label' => 'Booker',
                'pill_class' => 'crm-role-pill--booker',
                'dark_pill_class' => 'crm-role-pill--booker crm-role-pill--dark',
            ],
            default => [
                'role' => $normalized ?: 'user',
                'label' => $normalized ? ucfirst($normalized) : 'Team',
                'pill_class' => 'crm-role-pill--neutral',
                'dark_pill_class' => 'crm-role-pill--neutral crm-role-pill--dark',
            ],
        };
    }

    public function getCleanNameAttribute(): string
    {
        $clean = self::stripRoleSuffix($this->name);
        return $clean !== '' ? $clean : (string) $this->name;
    }

    public function getShortRoleLabelAttribute(): string
    {
        return self::roleBadgeMeta($this->role?->name, $this->name)['label'];
    }

    public function getInitialsAttribute(): string
    {
        $parts = preg_split('/\s+/', trim($this->clean_name ?: $this->name));
        $first = mb_substr($parts[0] ?? 'U', 0, 1);
        $second = isset($parts[1]) ? mb_substr($parts[1], 0, 1) : mb_substr($parts[0] ?? '', 1, 1);
        return strtoupper($first . $second);
    }

    public function canAccessLead(Lead $lead): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        if ($this->isBooker()) {
            return $lead->assigned_booker_id === $this->id;
        }

        if ($this->isCloser()) {
            return $lead->assigned_closer_id === $this->id;
        }

        return false;
    }

    /**
     * Among CRM staff, meeting join access belongs strictly to the assigned Closer and authorized Sales Head (Admin).
     * Bookers can schedule and view meeting details, never join or receive join links.
     */
    public function canJoinMeeting(Meeting $meeting): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        if ($this->isCloser()) {
            return $meeting->closer_id !== null && (int) $meeting->closer_id === (int) $this->id;
        }

        return false;
    }
}
