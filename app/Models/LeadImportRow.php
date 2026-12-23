<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadImportRow extends Model
{
    use HasFactory;

    protected $fillable = [
        'batch_id',
        'row_index',
        'raw_data',
        'business_name',
        'phone',
        'status',
        'failure_reason',
        'lead_id',
    ];

    protected $casts = [
        'raw_data' => 'array',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LeadImportBatch::class, 'batch_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
