<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserMissionCompletion extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'mission_id',
        'period_type',
        'period_key',
        'mission_title_snapshot',
        'event_key_snapshot',
        'target_value_snapshot',
        'achieved_value',
        'points_awarded',
        'badge_name_snapshot',
        'profile_title_snapshot',
        'reward_snapshot',
        'contributing_summary',
        'completed_at',
        'celebration_seen',
    ];

    protected $casts = [
        'target_value_snapshot' => 'decimal:2',
        'achieved_value' => 'decimal:2',
        'points_awarded' => 'integer',
        'contributing_summary' => 'array',
        'completed_at' => 'datetime',
        'celebration_seen' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(GamificationMission::class, 'mission_id');
    }
}
