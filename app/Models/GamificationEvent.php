<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GamificationEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'role_name',
        'event_key',
        'points',
        'counts_for_streak',
        'occurred_at',
        'occurred_date_local',
        'subject_type',
        'subject_id',
        'lead_id',
        'summary',
        'metadata',
        'dedupe_key',
    ];

    protected $casts = [
        'points' => 'integer',
        'counts_for_streak' => 'boolean',
        'occurred_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function getEventLabelAttribute(): string
    {
        return GamificationPointRule::EVENT_CATALOG[$this->event_key]['label']
            ?? match ($this->event_key) {
                'mission_completed' => 'Mission Completed Bonus',
                'level_unlocked' => 'Level Unlocked Bonus',
                'level_retained' => 'Monthly Level Retained',
                'level_demoted' => 'Level Stepped Down (Retention Missed)',
                'level_regained' => 'Level Restored (Consistency Met)',
                'achievement_unlocked' => 'Achievement Unlocked Bonus',
                default => ucwords(str_replace('_', ' ', $this->event_key)),
            };
    }
}
