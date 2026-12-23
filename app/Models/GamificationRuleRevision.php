<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GamificationRuleRevision extends Model
{
    use HasFactory;

    protected $fillable = [
        'rule_type',
        'rule_id',
        'action',
        'changed_by',
        'old_values',
        'new_values',
        'effective_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'effective_at' => 'datetime',
    ];

    public function changedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
