<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserLevelRetentionLog extends Model
{
    use HasFactory;

    public const STATUS_RETAINED = 'retained';
    public const STATUS_DEMOTED = 'demoted';
    public const STATUS_REGAINED = 'regained';

    protected $fillable = [
        'user_id',
        'period_key',
        'previous_level_id',
        'previous_level_name',
        'resulting_level_id',
        'resulting_level_name',
        'status',
        'metric_key',
        'achieved_value',
        'required_value',
        'notes',
        'dedupe_key',
        'evaluated_at',
    ];

    protected $casts = [
        'achieved_value' => 'decimal:2',
        'required_value' => 'decimal:2',
        'evaluated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function previousLevel(): BelongsTo
    {
        return $this->belongsTo(GamificationLevel::class, 'previous_level_id');
    }

    public function resultingLevel(): BelongsTo
    {
        return $this->belongsTo(GamificationLevel::class, 'resulting_level_id');
    }
}
