<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DncRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'business_name',
        'phone',
        'phone_normalized',
        'email',
        'website',
        'reason',
        'added_by',
        'added_at',
        'is_active',
        'removed_by',
        'removal_reason',
        'removed_at',
    ];

    protected $casts = [
        'added_at' => 'datetime',
        'removed_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function addedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function removedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removed_by');
    }
}
