<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PerformanceReport extends Model
{
    use HasFactory;

    public const PERIOD_DAILY = 'daily';
    public const PERIOD_WEEKLY = 'weekly';
    public const PERIOD_MONTHLY = 'monthly';

    public const PERIOD_TYPES = [
        self::PERIOD_DAILY,
        self::PERIOD_WEEKLY,
        self::PERIOD_MONTHLY,
    ];

    protected $fillable = [
        'user_id',
        'role_name',
        'period_type',
        'period_key',
        'period_start_utc',
        'period_end_utc',
        'reporting_timezone',
        'metrics',
        'delivered_at',
    ];

    protected $casts = [
        'period_start_utc' => 'datetime',
        'period_end_utc' => 'datetime',
        'delivered_at' => 'datetime',
        'metrics' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getPeriodLabelAttribute(): string
    {
        $tz = $this->reporting_timezone ?: 'UTC';
        $start = $this->period_start_utc?->copy()->setTimezone($tz);
        $end = $this->period_end_utc?->copy()->setTimezone($tz);

        if (!$start || !$end) {
            return $this->period_key;
        }

        return match ($this->period_type) {
            self::PERIOD_DAILY => $start->format('M d, Y'),
            self::PERIOD_WEEKLY => $start->format('M d') . ' – ' . $end->format('M d, Y') . ' (' . $this->period_key . ')',
            self::PERIOD_MONTHLY => $start->format('F Y'),
            default => $this->period_key,
        };
    }
}
