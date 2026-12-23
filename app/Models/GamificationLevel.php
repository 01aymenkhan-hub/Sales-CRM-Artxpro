<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GamificationLevel extends Model
{
    use HasFactory;

    public const METRICS = [
        'points_total' => ['label' => 'Total Gamification Points', 'unit' => 'points', 'roles' => ['booker', 'closer']],
        'meetings_booked' => ['label' => 'Qualifying Meetings Booked', 'unit' => 'qualifying meetings', 'roles' => ['booker']],
        'logged_calls' => ['label' => 'Logged Calls', 'unit' => 'logged calls', 'roles' => ['booker', 'closer']],
        'client_responses' => ['label' => 'Client Responses Captured', 'unit' => 'client responses', 'roles' => ['booker', 'closer']],
        'leads_imported' => ['label' => 'Leads Imported / Created', 'unit' => 'leads', 'roles' => ['booker']],
        'meetings_held' => ['label' => 'Meetings Attended (Held)', 'unit' => 'meetings attended', 'roles' => ['closer']],
        'followups_completed' => ['label' => 'Completed Follow-Ups', 'unit' => 'completed follow-ups', 'roles' => ['booker', 'closer']],
        'followup_meetings_booked' => ['label' => 'Follow-Up Meetings Booked', 'unit' => 'follow-up meetings', 'roles' => ['closer']],
        'deals_won' => ['label' => 'Admin-Approved Deals Won', 'unit' => 'approved deals', 'roles' => ['closer']],
        'approved_revenue' => ['label' => 'Admin-Approved Deal Revenue ($)', 'unit' => 'USD revenue', 'roles' => ['closer']],
    ];

    protected $fillable = [
        'role_name',
        'name',
        'slug',
        'display_order',
        'metric_key',
        'threshold_value',
        'retention_metric_key',
        'retention_threshold',
        'badge_name',
        'icon',
        'color',
        'profile_title',
        'reward_label',
        'bonus_points',
        'is_active',
        'rule_version',
        'updated_by',
    ];

    protected $casts = [
        'display_order' => 'integer',
        'threshold_value' => 'decimal:2',
        'retention_threshold' => 'decimal:2',
        'bonus_points' => 'integer',
        'is_active' => 'boolean',
        'rule_version' => 'integer',
    ];

    public function requiresRetention(): bool
    {
        return $this->retention_threshold !== null && (float) $this->retention_threshold > 0;
    }

    public function effectiveRetentionMetricKey(): string
    {
        return $this->retention_metric_key ?: $this->metric_key;
    }

    public function getRetentionMetricLabelAttribute(): string
    {
        $key = $this->effectiveRetentionMetricKey();
        return self::METRICS[$key]['label'] ?? ucwords(str_replace('_', ' ', $key));
    }

    public function getRetentionMetricUnitAttribute(): string
    {
        $key = $this->effectiveRetentionMetricKey();
        return self::METRICS[$key]['unit'] ?? str_replace('_', ' ', $key);
    }

    public function unlocks(): HasMany
    {
        return $this->hasMany(UserLevelUnlock::class, 'level_id');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getMetricLabelAttribute(): string
    {
        return self::METRICS[$this->metric_key]['label'] ?? ucwords(str_replace('_', ' ', $this->metric_key));
    }

    public function getMetricUnitAttribute(): string
    {
        return self::METRICS[$this->metric_key]['unit'] ?? str_replace('_', ' ', $this->metric_key);
    }
}
