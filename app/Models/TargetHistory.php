<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TargetHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'target_id',
        'user_id',
        'period_start',
        'period_end',
        'target_value_snapshot',
        'achieved_value_snapshot',
        'completion_percentage',
        'event_type',
        'recorded_by',
        'metadata',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'target_value_snapshot' => 'decimal:2',
        'achieved_value_snapshot' => 'decimal:2',
        'completion_percentage' => 'decimal:2',
        'metadata' => 'array',
    ];

    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recordedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
