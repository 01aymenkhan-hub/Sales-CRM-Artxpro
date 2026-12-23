<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingReminder extends Model
{
    use HasFactory;

    protected $fillable = [
        'meeting_id',
        'reminder_type',
        'scheduled_at_utc',
        'status',
        'sent_at',
    ];

    protected $casts = [
        'scheduled_at_utc' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }
}
