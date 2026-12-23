<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Target extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'scope_type',
        'user_id',
        'role_name',
        'metric',
        'period_type',
        'period_start',
        'period_end',
        'target_value',
        'unit',
        'status',
        'created_by',
        'notes',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'target_value' => 'decimal:2',
    ];

    public const METRICS = [
        // Booker metrics
        'qualified_leads' => ['label' => 'Qualified Leads', 'role' => 'booker', 'unit' => 'count'],
        'meetings_booked' => ['label' => 'Meetings Booked', 'role' => 'booker', 'unit' => 'count'],
        'meeting_conversion' => ['label' => 'Meeting Conversion Rate (%)', 'role' => 'booker', 'unit' => 'percent'],
        'followup_completion' => ['label' => 'Follow-up Completion', 'role' => 'booker', 'unit' => 'count'],
        // Closer metrics
        'meetings_attended' => ['label' => 'Meetings Attended', 'role' => 'closer', 'unit' => 'count'],
        'followup_meetings' => ['label' => 'Follow-up Meetings Scheduled', 'role' => 'closer', 'unit' => 'count'],
        'demos' => ['label' => 'Demos Conducted / Scheduled', 'role' => 'closer', 'unit' => 'count'],
        'proposals' => ['label' => 'Proposals Sent', 'role' => 'closer', 'unit' => 'count'],
        'deals_won' => ['label' => 'Approved Deals Won', 'role' => 'closer', 'unit' => 'count'],
        'approved_deal_value' => ['label' => 'Approved Deal Value ($)', 'role' => 'closer', 'unit' => 'currency'],
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(TargetHistory::class)->orderBy('created_at', 'desc');
    }

    public function metricLabel(): string
    {
        return self::METRICS[$this->metric]['label'] ?? ucfirst(str_replace('_', ' ', $this->metric));
    }
}
