<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class WhatsAppLabel extends Model
{
    use HasFactory;

    protected $table = 'whatsapp_labels';

    public const COLORS = ['blue', 'emerald', 'amber', 'rose', 'purple', 'teal', 'indigo', 'slate'];

    protected $fillable = [
        'user_id',
        'name',
        'color',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(WhatsAppConversation::class, 'whatsapp_conversation_labels', 'label_id', 'conversation_id')->withTimestamps();
    }
}
