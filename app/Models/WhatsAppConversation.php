<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsAppConversation extends Model
{
    use HasFactory;

    protected $table = 'whatsapp_conversations';

    protected $fillable = [
        'whatsapp_account_id',
        'lead_id',
        'already_client_id',
        'wa_id',
        'contact_name',
        'contact_phone',
        'unread_count',
        'last_message_preview',
        'last_message_at',
        'is_pinned',
        'is_archived',
        'is_muted',
        'window_24h_expires_at',
    ];

    protected $casts = [
        'unread_count' => 'integer',
        'last_message_at' => 'datetime',
        'is_pinned' => 'boolean',
        'is_archived' => 'boolean',
        'is_muted' => 'boolean',
        'window_24h_expires_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class, 'whatsapp_account_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function alreadyClient(): BelongsTo
    {
        return $this->belongsTo(AlreadyClient::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsAppMessage::class, 'conversation_id')->orderBy('sent_at', 'asc')->orderBy('id', 'asc');
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(WhatsAppLabel::class, 'whatsapp_conversation_labels', 'conversation_id', 'label_id')->withTimestamps();
    }

    public function isWithin24hWindow(): bool
    {
        return $this->window_24h_expires_at !== null && $this->window_24h_expires_at->isFuture();
    }
}
