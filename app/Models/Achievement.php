<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Achievement extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'title',
        'description',
        'category',
        'icon',
        'color',
        'profile_title',
        'reward_label',
        'metric_key',
        'threshold_value',
        'points',
        'display_order',
        'is_active',
        'rule_version',
        'updated_by',
    ];

    protected $casts = [
        'threshold_value' => 'decimal:2',
        'is_active' => 'boolean',
        'display_order' => 'integer',
        'rule_version' => 'integer',
    ];

    public function userAchievements(): HasMany
    {
        return $this->hasMany(UserAchievement::class);
    }
}
