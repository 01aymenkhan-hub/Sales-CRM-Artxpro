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
        'qualified_leads' => ['label' => 'Qualified Leads', 'role' => 'sales_person', 'unit' => 'count'],
        'meetings_booked' => ['label' => 'Meetings Booked', 'role' => 'sales_person', 'unit' => 'count'],
        'meetings_attended' => ['label' => 'Meetings Attended', 'role' => 'sales_person', 'unit' => 'count'],
        'meeting_conversion' => ['label' => 'Meeting Conversion Rate (%)', 'role' => 'sales_person', 'unit' => 'percent'],
        'followup_completion' => ['label' => 'Follow-up Completion', 'role' => 'sales_person', 'unit' => 'count'],
        'followup_meetings' => ['label' => 'Follow-up Meetings Scheduled', 'role' => 'sales_person', 'unit' => 'count'],
        'demos' => ['label' => 'Demos Conducted / Scheduled', 'role' => 'sales_person', 'unit' => 'count'],
        'proposals' => ['label' => 'Proposals Sent', 'role' => 'sales_person', 'unit' => 'count'],
        'deals_won' => ['label' => 'Deals Won (Receipt Confirmed)', 'role' => 'sales_person', 'unit' => 'count'],
        'approved_deal_value' => ['label' => 'Total Revenue Won', 'role' => 'sales_person', 'unit' => 'currency'],
        'new_client_revenue' => ['label' => 'New Client Revenue', 'role' => 'sales_person', 'unit' => 'currency'],
        'existing_client_revenue' => ['label' => 'Existing Client (Upsell) Revenue', 'role' => 'sales_person', 'unit' => 'currency'],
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
