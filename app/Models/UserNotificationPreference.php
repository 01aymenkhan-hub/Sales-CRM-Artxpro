<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserNotificationPreference extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'in_app_enabled',
        'sound_enabled',
        'sound_volume',
        'browser_push_enabled',
        'mobile_push_enabled',
        'categories',
        'quiet_hours_enabled',
        'quiet_hours_start',
        'quiet_hours_end',
    ];

    protected $casts = [
        'in_app_enabled' => 'boolean',
        'sound_enabled' => 'boolean',
        'sound_volume' => 'integer',
        'browser_push_enabled' => 'boolean',
        'mobile_push_enabled' => 'boolean',
        'categories' => 'array',
        'quiet_hours_enabled' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function defaultCategories(): array
    {
        $defaults = [];
        foreach (array_keys(CrmNotification::CATEGORIES) as $key) {
            $defaults[$key] = true;
        }
        return $defaults;
    }

    /**
     * Get or initialize an isolated preference profile for a specific user
     */
    public static function forUser(User $user): self
    {
        return self::firstOrCreate(
            ['user_id' => $user->id],
            [
                'in_app_enabled' => true,
                'sound_enabled' => true,
                'sound_volume' => 70,
                'browser_push_enabled' => false,
                'mobile_push_enabled' => false,
                'categories' => self::defaultCategories(),
                'quiet_hours_enabled' => false,
                'quiet_hours_start' => '22:00',
                'quiet_hours_end' => '08:00',
            ]
        );
    }

    public function effectiveCategories(): array
    {
        $saved = is_array($this->categories) ? $this->categories : [];
        $result = [];
        foreach (array_keys(CrmNotification::CATEGORIES) as $key) {
            $result[$key] = array_key_exists($key, $saved) ? (bool) $saved[$key] : true;
        }
        return $result;
    }

    public function isCategoryEnabled(string $category): bool
    {
        if ($category === 'general' || !array_key_exists($category, CrmNotification::CATEGORIES)) {
            return true;
        }

        $cats = $this->effectiveCategories();
        return (bool) ($cats[$category] ?? true);
    }

    /**
     * Evaluate whether the current time falls within this user's personal Quiet Hours (in their IANA timezone)
     */
    public function isInQuietHours(?string $userTimezone = null, ?Carbon $now = null): bool
    {
        if (!$this->quiet_hours_enabled || empty($this->quiet_hours_start) || empty($this->quiet_hours_end)) {
            return false;
        }

        $tz = $userTimezone ?: ($this->user?->timezone ?: 'UTC');
        $localNow = ($now ? $now->copy() : now())->setTimezone($tz);
        $currentMinutes = ($localNow->hour * 60) + $localNow->minute;

        [$sH, $sM] = array_map('intval', explode(':', $this->quiet_hours_start));
        [$eH, $eM] = array_map('intval', explode(':', $this->quiet_hours_end));
        $startMinutes = ($sH * 60) + $sM;
        $endMinutes = ($eH * 60) + $eM;

        if ($startMinutes === $endMinutes) {
            return false;
        }

        // Handles overnight quiet hours (e.g., 22:00 -> 08:00) AND daytime ranges (e.g., 13:00 -> 15:00)
        if ($startMinutes < $endMinutes) {
            return $currentMinutes >= $startMinutes && $currentMinutes < $endMinutes;
        }

        return $currentMinutes >= $startMinutes || $currentMinutes < $endMinutes;
    }

    public function toFrontendArray(?string $userTimezone = null): array
    {
        return [
            'in_app_enabled' => (bool) $this->in_app_enabled,
            'sound_enabled' => (bool) $this->sound_enabled,
            'sound_volume' => max(0, min(100, (int) $this->sound_volume)),
            'browser_push_enabled' => (bool) $this->browser_push_enabled,
            'mobile_push_enabled' => (bool) $this->mobile_push_enabled,
            'categories' => $this->effectiveCategories(),
            'quiet_hours_enabled' => (bool) $this->quiet_hours_enabled,
            'quiet_hours_start' => $this->quiet_hours_start ?: '22:00',
            'quiet_hours_end' => $this->quiet_hours_end ?: '08:00',
            'currently_quiet' => $this->isInQuietHours($userTimezone),
        ];
    }
}
