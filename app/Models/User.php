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

    public const COLOR_PALETTES = [
        'cobalt' => [
            'label' => 'Royal Cobalt',
            'tagline' => 'Classic crisp navy & cobalt blue',
            'sidebar' => '#0F1A38',
            'primary' => '#365CF5',
            'surface' => '#F4F7FC',
        ],
        'emerald' => [
            'label' => 'Emerald Executive',
            'tagline' => 'Calm forest slate & emerald',
            'sidebar' => '#08231D',
            'primary' => '#059669',
            'surface' => '#F2FAF7',
        ],
        'violet' => [
            'label' => 'Midnight Amethyst',
            'tagline' => 'Modern obsidian plum & violet',
            'sidebar' => '#181030',
            'primary' => '#6D28D9',
            'surface' => '#F6F4FC',
        ],
        'ocean' => [
            'label' => 'Ocean Teal',
            'tagline' => 'Deep abyssal ocean & sky teal',
            'sidebar' => '#082032',
            'primary' => '#0284C7',
            'surface' => '#F1F8FC',
        ],
        'rose' => [
            'label' => 'Velvet Crimson',
            'tagline' => 'Refined burgundy charcoal & rose',
            'sidebar' => '#240E18',
            'primary' => '#BE123C',
            'surface' => '#FCF4F6',
        ],
        'amber' => [
            'label' => 'Espresso Amber',
            'tagline' => 'Warm espresso dark & bronze amber',
            'sidebar' => '#1F1712',
            'primary' => '#B45309',
            'surface' => '#FAF7F2',
        ],
        'slate' => [
            'label' => 'Graphite Mono',
            'tagline' => 'Minimal carbon graphite & slate',
            'sidebar' => '#111318',
            'primary' => '#334155',
            'surface' => '#F5F6F8',
        ],
    ];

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
        'color_palette',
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

    /**
     * Sales Head / Admin (full team oversight & controls).
     */
    public function isAdmin(): bool
    {
        return $this->role?->name === 'admin';
    }

    public function isSalesHead(): bool
    {
        return $this->isAdmin();
    }

    /**
     * Unified Day-Shift Sales Person role (handles full sales lifecycle).
     */
    public function isSalesPerson(): bool
    {
        return in_array($this->role?->name, ['sales_person', 'booker', 'closer'], true);
    }

    /**
     * Both Sales Head and Sales Person support working schedules for meeting availability.
     */
    public function hasWorkingSchedule(): bool
    {
        return $this->isAdmin() || $this->isSalesPerson();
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

    public function whatsappAccount(): HasOne
    {
        return $this->hasOne(WhatsAppAccount::class);
    }

    public function assignedLeads(): HasMany
    {
        return $this->hasMany(Lead::class, 'assigned_sales_person_id');
    }

    public function bookedMeetings(): HasMany
    {
        return $this->hasMany(Meeting::class, 'booked_by_id');
    }

    public function salesPersonMeetings(): HasMany
    {
        return $this->hasMany(Meeting::class, 'sales_person_id');
    }

    public function salesHeadMeetings(): HasMany
    {
        return $this->hasMany(Meeting::class, 'sales_head_id');
    }

    public function dealClosureRequests(): HasMany
    {
        return $this->hasMany(DealClosureRequest::class, 'sales_person_id');
    }

    public function ownedClients(): HasMany
    {
        return $this->hasMany(AlreadyClient::class, 'owner_sales_person_id');
    }

    public function clientProjects(): HasMany
    {
        return $this->hasMany(ClientProject::class, 'owner_sales_person_id');
    }

    public function dailySalesReports(): HasMany
    {
        return $this->hasMany(DailySalesReport::class)->orderByDesc('report_date');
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

    /**
     * Strictly 2 clean themes: Light and Dark (Gamification mode removed).
     */
    public function effectiveTheme(): string
    {
        return $this->theme_preference === 'dark' ? 'dark' : 'light';
    }

    public function effectiveColorPalette(): string
    {
        return array_key_exists((string) $this->color_palette, self::COLOR_PALETTES)
            ? (string) $this->color_palette
            : 'cobalt';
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
        $clean = preg_replace('/\s*\((?:booker|meeting\s*booker|closer|sales\s*person|sales\s*head|admin(?:\s*\/\s*sales\s*head)?|staff|user)\)\s*/iu', '', trim((string) $name));
        $clean = preg_replace('/\s{2,}/', ' ', (string) $clean);
        return trim((string) $clean);
    }

    public static function inferRoleFromName(?string $name): ?string
    {
        $raw = (string) $name;
        if (preg_match('/\(\s*(?:admin(?:\s*\/\s*sales\s*head)?|sales\s*head)\s*\)/iu', $raw)) {
            return 'admin';
        }
        if (preg_match('/\(\s*(?:sales\s*person|booker|meeting\s*booker|closer)\s*\)/iu', $raw)) {
            return 'sales_person';
        }
        return null;
    }

    public static function roleBadgeMeta(?string $role, ?string $fallbackName = null): array
    {
        $normalized = strtolower(trim((string) $role));

        return match (true) {
            in_array($normalized, ['admin', 'sales_head', 'sales head'], true) => [
                'role' => 'admin',
                'label' => 'Sales Head',
                'pill_class' => 'crm-role-pill--admin',
                'dark_pill_class' => 'crm-role-pill--admin crm-role-pill--dark',
            ],
            in_array($normalized, ['sales_person', 'sales person', 'booker', 'closer'], true) => [
                'role' => 'sales_person',
                'label' => 'Sales Person',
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

        $ownerId = $lead->assigned_sales_person_id ?: ($lead->assigned_booker_id ?: $lead->assigned_closer_id);
        return $ownerId !== null && (int) $ownerId === (int) $this->id;
    }

    /**
     * Both Sales Head and the assigned/booking Sales Person can join online meetings.
     */
    public function canJoinMeeting(Meeting $meeting): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return (int) ($meeting->sales_person_id ?? 0) === (int) $this->id
            || (int) ($meeting->booked_by_id ?? 0) === (int) $this->id
            || (int) ($meeting->closer_id ?? 0) === (int) $this->id
            || (int) ($meeting->sales_head_id ?? 0) === (int) $this->id;
    }

    public function canAccessMeeting(Meeting $meeting): bool
    {
        return $this->canJoinMeeting($meeting);
    }
}
