<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaderboardSnapshot extends Model
{
    use HasFactory;

    protected $fillable = [
        'board_type',
        'period_type',
        'period_start',
        'period_end',
        'user_id',
        'rank_position',
        'previous_rank',
        'rank_change',
        'performance_score',
        'target_completion_pct',
        'metrics_json',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'performance_score' => 'decimal:2',
        'target_completion_pct' => 'decimal:2',
        'metrics_json' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
