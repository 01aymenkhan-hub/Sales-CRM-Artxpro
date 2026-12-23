<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeadImportBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'filename',
        'file_format',
        'selected_sheet',
        'source_of_lead',
        'source_of_person',
        'assignment_mode',
        'assigned_user_ids',
        'total_rows',
        'imported_rows',
        'duplicate_rows',
        'dnc_blocked_rows',
        'already_client_blocked_rows',
        'not_interested_blocked_rows',
        'error_rows',
        'status',
        'column_mapping',
        'error_log',
    ];

    protected $casts = [
        'assigned_user_ids' => 'array',
        'column_mapping' => 'array',
        'error_log' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rows(): HasMany
    {
        return $this->hasMany(LeadImportRow::class, 'batch_id');
    }
}
