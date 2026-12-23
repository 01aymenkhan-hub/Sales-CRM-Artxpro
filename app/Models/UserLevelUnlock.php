<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserLevelUnlock extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'level_id',
        'role_name',
        'level_name_snapshot',
        'badge_name_snapshot',
        'profile_title_snapshot',
        'reward_snapshot',
        'icon_snapshot',
        'color_snapshot',
        'metric_key_snapshot',
        'threshold_snapshot',
        'achieved_value',
        'points_awarded',
        'unlocked_at',
        'celebration_seen',
        'is_currently_active',
        'last_retained_period',
        'demoted_at',
        'demoted_reason',
    ];

    protected $casts = [
        'threshold_snapshot' => 'decimal:2',
        'achieved_value' => 'decimal:2',
        'points_awarded' => 'integer',
        'unlocked_at' => 'datetime',
        'celebration_seen' => 'boolean',
        'is_currently_active' => 'boolean',
        'demoted_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(GamificationLevel::class, 'level_id');
    }
}
