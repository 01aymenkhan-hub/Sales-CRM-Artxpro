<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppQuickReply extends Model
{
    use HasFactory;

    protected $table = 'whatsapp_quick_replies';

    protected $fillable = [
        'user_id',
        'shortcut',
        'title',
        'body',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
