<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MobilePushDelivery extends Model
{
    use HasFactory;

    protected $fillable = [
        'notification_id',
        'mobile_push_token_id',
        'status',
        'ticket_id',
        'attempts',
        'sent_at',
        'last_error',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function notification(): BelongsTo
    {
        return $this->belongsTo(CrmNotification::class, 'notification_id');
    }

    public function pushToken(): BelongsTo
    {
        return $this->belongsTo(MobilePushToken::class, 'mobile_push_token_id');
    }
}
