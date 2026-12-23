<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAchievement extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'achievement_id',
        'unlocked_at',
        'progress_value',
        'title_snapshot',
        'profile_title_snapshot',
        'reward_snapshot',
        'points_snapshot',
        'threshold_snapshot',
        'qualifying_activity_summary',
        'notified_at',
        'celebration_seen',
        'context_data',
    ];

    protected $casts = [
        'unlocked_at' => 'datetime',
        'notified_at' => 'datetime',
        'progress_value' => 'decimal:2',
        'points_snapshot' => 'integer',
        'threshold_snapshot' => 'decimal:2',
        'celebration_seen' => 'boolean',
        'context_data' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function achievement(): BelongsTo
    {
        return $this->belongsTo(Achievement::class);
    }
}
