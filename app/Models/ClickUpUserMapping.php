<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClickUpUserMapping extends Model
{
    use HasFactory;

    protected $table = 'clickup_user_mappings';

    protected $fillable = [
        'user_id',
        'clickup_user_id',
        'clickup_username',
        'clickup_email',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
