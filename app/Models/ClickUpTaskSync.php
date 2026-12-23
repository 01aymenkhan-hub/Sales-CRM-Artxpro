<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClickUpTaskSync extends Model
{
    use HasFactory;

    protected $table = 'clickup_task_syncs';

    protected $fillable = [
        'idempotency_key',
        'event_type',
        'entity_type',
        'entity_id',
        'lead_id',
        'clickup_task_id',
        'clickup_task_url',
        'clickup_list_id',
        'task_name',
        'clickup_status',
        'priority',
        'due_date_utc',
        'assigned_clickup_user_ids',
        'payload_snapshot',
        'sync_status',
        'attempts',
        'last_error',
        'last_synced_at',
        'last_webhook_at',
    ];

    protected $casts = [
        'due_date_utc' => 'datetime',
        'last_synced_at' => 'datetime',
        'last_webhook_at' => 'datetime',
        'assigned_clickup_user_ids' => 'array',
        'payload_snapshot' => 'array',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
