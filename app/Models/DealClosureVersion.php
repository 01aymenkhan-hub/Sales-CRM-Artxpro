<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealClosureVersion extends Model
{
    use HasFactory;

    protected $fillable = [
        'deal_closure_request_id',
        'version_number',
        'submitted_by',
        'deal_amount',
        'currency',
        'pricing_breakdown',
        'services_sold',
        'payment_terms',
        'notes',
        'status_at_version',
        'admin_question',
        'closer_response',
    ];

    protected $casts = [
        'deal_amount' => 'decimal:2',
        'pricing_breakdown' => 'array',
        'version_number' => 'integer',
    ];

    public function dealClosureRequest(): BelongsTo
    {
        return $this->belongsTo(DealClosureRequest::class);
    }

    public function submittedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
