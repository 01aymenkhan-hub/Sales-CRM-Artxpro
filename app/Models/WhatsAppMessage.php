<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppMessage extends Model
{
    use HasFactory;

    protected $table = 'whatsapp_messages';

    protected $fillable = [
        'conversation_id',
        'wa_message_id',
        'direction',
        'origin',
        'message_type',
        'body',
        'media_path',
        'media_original_name',
        'media_mime',
        'media_duration_sec',
        'status',
        'error_message',
        'sent_by_user_id',
        'sent_at',
    ];

    protected $casts = [
        'media_duration_sec' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WhatsAppConversation::class, 'conversation_id');
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }

    public function sender(): BelongsTo
    {
        return $this->sentBy();
    }

    public function isAudio(): bool
    {
        return in_array($this->message_type, ['audio', 'voice_note', 'call_recording'], true);
    }
}
