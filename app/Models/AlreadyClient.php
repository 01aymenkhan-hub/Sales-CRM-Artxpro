<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlreadyClient extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'deal_closure_request_id',
        'business_name',
        'client_name',
        'phone',
        'phone_normalized',
        'email',
        'website',
        'website_domain',
        'approved_deal_amount',
        'currency',
        'approved_by',
        'approved_at',
        'notes',
    ];

    protected $casts = [
        'approved_deal_amount' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function dealClosureRequest(): BelongsTo
    {
        return $this->belongsTo(DealClosureRequest::class, 'deal_closure_request_id');
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
