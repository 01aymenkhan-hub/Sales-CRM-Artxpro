<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MobilePushToken extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'expo_push_token',
        'token_hash',
        'platform',
        'device_id',
        'device_name',
        'app_version',
        'is_active',
        'last_used_at',
        'last_error',
        'failed_attempts',
    ];

    protected $hidden = [
        'expo_push_token',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
        'failed_attempts' => 'integer',
    ];

    public static function hashFor(string $token): string
    {
        return hash('sha256', trim($token));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(MobilePushDelivery::class);
    }
}
