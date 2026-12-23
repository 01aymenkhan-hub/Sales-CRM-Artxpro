<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReschedulingRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'meeting_id',
        'requested_by',
        'requested_start_utc',
        'requested_end_utc',
        'client_timezone',
        'reason',
        'status',
        'admin_suggested_start_utc',
        'admin_suggested_end_utc',
        'admin_response_notes',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'requested_start_utc' => 'datetime',
        'requested_end_utc' => 'datetime',
        'admin_suggested_start_utc' => 'datetime',
        'admin_suggested_end_utc' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
