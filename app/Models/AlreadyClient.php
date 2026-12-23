<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AlreadyClient extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'deal_closure_request_id',
        'owner_sales_person_id',
        'business_name',
        'client_name',
        'designation',
        'birthday',
        'phone',
        'phone_normalized',
        'email',
        'website',
        'website_domain',
        'approved_deal_amount',
        'currency',
        'approved_by',
        'approved_at',
        'notes',
    ];

    protected $casts = [
        'birthday' => 'date',
        'approved_deal_amount' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function dealClosureRequest(): BelongsTo
    {
        return $this->belongsTo(DealClosureRequest::class, 'deal_closure_request_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_sales_person_id');
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function deals(): HasMany
    {
        return $this->hasMany(DealClosureRequest::class, 'already_client_id')->latest('won_at');
    }

    public function wonDeals(): HasMany
    {
        return $this->hasMany(DealClosureRequest::class, 'already_client_id')
            ->whereIn('status', ['deal_won', 'admin_approved'])
            ->latest('won_at');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(ClientProject::class, 'already_client_id')->latest();
    }

    public function crossSellLeads(): HasMany
    {
        return $this->hasMany(Lead::class, 'already_client_id')->latest();
    }

    /**
     * IDs of services that currently have an active project for this client.
     *
     * @return array<int>
     */
    public function activeServiceIds(): array
    {
        return $this->projects()
            ->whereIn('status', ['active', 'on_hold'])
            ->whereNotNull('service_id')
            ->pluck('service_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Total lifetime value across all won deals for this client.
     */
    public function totalLifetimeValue(): float
    {
        $wonSum = (float) $this->wonDeals()->sum('deal_amount');
        return $wonSum > 0 ? $wonSum : (float) ($this->approved_deal_amount ?? 0);
    }

    /**
     * Strict ownership rule: Only the owning Sales Person (or Sales Head) may re-approach.
     */
    public function isOwnedBy(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $this->owner_sales_person_id !== null
            && (int) $this->owner_sales_person_id === (int) $user->id;
    }
}
