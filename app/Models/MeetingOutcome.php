<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingOutcome extends Model
{
    use HasFactory;

    protected $fillable = [
        'meeting_id',
        'lead_id',
        'closer_id',
        'outcome',
        'outcome_notes',
        'client_feedback',
        'next_action',
        'next_follow_up_at',
        'recorded_at',
    ];

    protected $casts = [
        'next_follow_up_at' => 'datetime',
        'recorded_at' => 'datetime',
    ];

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closer_id');
    }
}
