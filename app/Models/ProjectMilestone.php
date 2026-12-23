<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMilestone extends Model
{
    use HasFactory;

    public const STATUSES = ['pending', 'in_progress', 'review', 'completed'];

    protected $fillable = [
        'client_project_id',
        'title',
        'description',
        'due_date',
        'status',
        'sort_order',
        'developer_notes',
        'completed_at',
        'client_notified_at',
    ];

    protected $casts = [
        'due_date' => 'date',
        'sort_order' => 'integer',
        'completed_at' => 'datetime',
        'client_notified_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }
}
