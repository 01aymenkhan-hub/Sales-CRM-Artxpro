<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DealClosureRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'closer_id',
        'deal_title',
        'description',
        'services_sold',
        'deal_amount',
        'currency',
        'pricing_breakdown',
        'payment_terms',
        'expected_start_date',
        'project_timeline',
        'additional_notes',
        'status',
        'current_version',
        'admin_reviewed_by',
        'admin_review_notes',
        'admin_reviewed_at',
    ];

    protected $casts = [
        'deal_amount' => 'decimal:2',
        'pricing_breakdown' => 'array',
        'expected_start_date' => 'date',
        'admin_reviewed_at' => 'datetime',
        'current_version' => 'integer',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closer_id');
    }

    public function adminReviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_reviewed_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DealClosureVersion::class)->orderBy('version_number', 'desc');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function alreadyClient(): HasOne
    {
        return $this->hasOne(AlreadyClient::class);
    }
}
