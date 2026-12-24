<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingArtifact extends Model
{
    use HasFactory;

    public const TYPE_RECORDING = 'recording';
    public const TYPE_TRANSCRIPT = 'transcript';

    public const WORKSPACE_REQUIRED_MESSAGE = 'Recording and transcription require an eligible Google Workspace subscription.';

    protected $fillable = [
        'meeting_id',
        'artifact_type',
        'provider',
        'external_id',
        'drive_file_id',
        'title',
        'playback_url',
        'download_url',
        'mime_type',
        'status',
        'entries_json',
        'started_at',
        'ended_at',
        'metadata',
    ];

    protected $casts = [
        'entries_json' => 'array',
        'metadata' => 'array',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function isRecording(): bool
    {
        return $this->artifact_type === self::TYPE_RECORDING;
    }

    public function isTranscript(): bool
    {
        return $this->artifact_type === self::TYPE_TRANSCRIPT;
    }
}
