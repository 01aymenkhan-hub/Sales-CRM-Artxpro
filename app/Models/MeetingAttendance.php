<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingAttendance extends Model
{
    use HasFactory;

    protected $fillable = [
        'meeting_id',
        'overall_status',
        'closer_attended',
        'sales_head_attended',
        'client_attended',
        'recorded_by',
        'notes',
    ];

    protected $casts = [
        'closer_attended' => 'boolean',
        'sales_head_attended' => 'boolean',
        'client_attended' => 'boolean',
    ];

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function recordedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
