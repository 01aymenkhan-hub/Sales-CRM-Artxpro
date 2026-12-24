<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingParticipant extends Model
{
    use HasFactory;

    protected $fillable = [
        'meeting_id',
        'external_participant_id',
        'display_name',
        'email',
        'participant_type',
        'joined_at',
        'left_at',
        'duration_seconds',
        'source',
        'metadata',
    ];

    protected $casts = [
        'joined_at' => 'datetime',
        'left_at' => 'datetime',
        'duration_seconds' => 'integer',
        'metadata' => 'array',
    ];

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function getFormattedDurationAttribute(): string
    {
        $secs = (int) ($this->duration_seconds ?? 0);
        if ($secs <= 0 && $this->joined_at && $this->left_at) {
            $secs = max(0, (int) $this->joined_at->diffInSeconds($this->left_at));
        }
        if ($secs <= 0) {
            return '—';
        }
        $mins = intdiv($secs, 60);
        $rem = $secs % 60;
        return $mins > 0 ? "{$mins}m {$rem}s" : "{$rem}s";
    }
}
