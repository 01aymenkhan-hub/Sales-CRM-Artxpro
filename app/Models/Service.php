<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Service extends Model
{
    use HasFactory;

    public const DELIVERY_PROJECT = 'project_milestone';
    public const DELIVERY_RETAINER = 'recurring_retainer';

    protected $fillable = [
        'name',
        'slug',
        'default_delivery_type',
        'default_cadence',
        'description',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Service $service) {
            if (empty($service->slug)) {
                $service->slug = self::uniqueSlug($service->name);
            }
        });
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'service';
        $slug = $base;
        $i = 2;
        while (self::where('slug', $slug)->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(DealClosureRequest::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(ClientProject::class);
    }

    public function getDeliveryLabelAttribute(): string
    {
        if ($this->default_delivery_type === self::DELIVERY_RETAINER) {
            return 'Recurring (' . ucfirst($this->default_cadence ?: 'Monthly') . ')';
        }
        return 'Project / Milestones';
    }
}
