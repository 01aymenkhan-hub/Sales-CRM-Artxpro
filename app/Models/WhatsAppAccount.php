<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsAppAccount extends Model
{
    use HasFactory;

    protected $table = 'whatsapp_accounts';

    protected $fillable = [
        'user_id',
        'display_name',
        'phone_number',
        'phone_number_id',
        'waba_id',
        'access_token',
        'mode',
        'coexistence_enabled',
        'status',
        'business_profile',
        'away_settings',
        'last_synced_at',
        'last_error',
    ];

    protected $hidden = [
        'access_token',
    ];

    protected $casts = [
        'access_token' => 'encrypted',
        'coexistence_enabled' => 'boolean',
        'business_profile' => 'array',
        'away_settings' => 'array',
        'last_synced_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(WhatsAppConversation::class, 'whatsapp_account_id')->orderByDesc('is_pinned')->orderByDesc('last_message_at');
    }

    public function isOfficial(): bool
    {
        return $this->mode === 'official' && !empty($this->phone_number_id) && !empty($this->access_token);
    }
}
