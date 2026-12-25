<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectTemplate extends Model
{
    use HasFactory;

    public const SCOPE_SHARED = 'shared';
    public const SCOPE_PERSONAL = 'personal';

    protected $fillable = [
        'name',
        'service_id',
        'scope',
        'created_by',
        'delivery_type',
        'retainer_cadence',
        'description',
        'default_milestones',
        'is_default',
        'is_active',
    ];

    protected $casts = [
        'default_milestones' => 'array',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(ClientProject::class, 'project_template_id');
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        return $query->where('is_active', true)->where(function (Builder $q) use ($user) {
            $q->where('scope', self::SCOPE_SHARED)
              ->orWhere('created_by', $user->id);
        });
    }

    public function isShared(): bool
    {
        return $this->scope === self::SCOPE_SHARED;
    }

    public function canEdit(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return (int) $this->created_by === (int) $user->id;
    }

    public function normalizedMilestones(): array
    {
        $items = is_array($this->default_milestones) ? $this->default_milestones : [];

        return collect($items)
            ->filter(fn($m) => is_array($m) && trim((string) ($m['title'] ?? '')) !== '')
            ->values()
            ->map(fn($m) => [
                'title' => trim((string) $m['title']),
                'description' => trim((string) ($m['description'] ?? '')),
                'relative_days' => max(1, min(365, (int) ($m['relative_days'] ?? 7))),
                'weight' => max(1, min(100, (int) ($m['weight'] ?? 1))),
                'default_role' => trim((string) ($m['default_role'] ?? '')),
            ])
            ->all();
    }

    public function toSnapshot(): array
    {
        return [
            'template_id' => $this->id,
            'name' => $this->name,
            'scope' => $this->scope,
            'delivery_type' => $this->delivery_type,
            'retainer_cadence' => $this->retainer_cadence,
            'captured_at' => now()->toIso8601String(),
            'milestones' => $this->normalizedMilestones(),
        ];
    }
}
