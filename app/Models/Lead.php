<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Lead extends Model
{
    use HasFactory;

    public const SOURCE_OF_LEAD_OPTIONS = [
        'Facebook',
        'Instagram',
        'Google',
        'LinkedIn',
    ];

    public const SOURCE_OF_PERSON_OPTIONS = [
        'Myself',
        'Sales Head',
        'Owner',
    ];

    protected $fillable = [
        'business_name',
        'phone',
        'phone_normalized',
        'client_name',
        'email',
        'website',
        'website_domain',
        'country',
        'city',
        'location',
        'industry',
        'lead_source',
        'source_of_lead',
        'source_of_person',
        'notes',
        'customer_response',
        'document_link',
        'assigned_booker_id',
        'assigned_closer_id',
        'status',
        'calling_column_id',
        'calling_status_updated_at',
        'not_interested_at',
        'not_interested_expires_at',
        'not_interested_by',
        'ownership_started_at',
        'ownership_expires_at',
        'last_contact_date',
        'next_follow_up_date',
        'is_archived',
    ];

    protected $casts = [
        'calling_status_updated_at' => 'datetime',
        'not_interested_at' => 'datetime',
        'not_interested_expires_at' => 'datetime',
        'ownership_started_at' => 'datetime',
        'ownership_expires_at' => 'datetime',
        'last_contact_date' => 'datetime',
        'next_follow_up_date' => 'datetime',
        'is_archived' => 'boolean',
    ];

    public function callingColumn(): BelongsTo
    {
        return $this->belongsTo(CallingBoardColumn::class, 'calling_column_id');
    }

    public function assignedBooker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_booker_id');
    }

    public function assignedCloser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_closer_id');
    }

    public function notInterestedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'not_interested_by');
    }

    public function ownershipHistories(): HasMany
    {
        return $this->hasMany(LeadOwnershipHistory::class)->orderBy('started_at', 'desc');
    }

    public function contactActivities(): HasMany
    {
        return $this->hasMany(ContactActivity::class)->orderBy('created_at', 'desc');
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class)->orderBy('scheduled_start_utc', 'desc');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class)->orderBy('due_date', 'asc');
    }

    public function dealClosureRequests(): HasMany
    {
        return $this->hasMany(DealClosureRequest::class)->orderBy('created_at', 'desc');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->orderBy('created_at', 'desc');
    }

    public function additionalPhones(): HasMany
    {
        return $this->hasMany(LeadPhone::class)->orderBy('id', 'asc');
    }

    /**
     * Scope: match a lead if EITHER its primary phone_normalized OR any secondary lead_phones.phone_normalized matches.
     */
    public function scopeWhereAnyPhoneMatches($query, array $phoneVariants)
    {
        if (empty($phoneVariants)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) use ($phoneVariants) {
            $q->whereIn('phone_normalized', $phoneVariants)
              ->orWhereHas('additionalPhones', fn($pq) => $pq->whereIn('phone_normalized', $phoneVariants));
        });
    }

    public function isInBookMeetingColumn(): bool
    {
        $this->loadMissing('callingColumn');
        return $this->callingColumn?->isBookMeeting() ?? false;
    }

    public function dncRecord(): HasOne
    {
        return $this->hasOne(DncRecord::class)->where('is_active', true);
    }

    public function alreadyClientRecord(): HasOne
    {
        return $this->hasOne(AlreadyClient::class);
    }

    public function isUnderNotInterestedRestriction(): bool
    {
        return $this->status === 'not_interested'
            && $this->not_interested_expires_at
            && $this->not_interested_expires_at->isFuture();
    }

    public function isDnc(): bool
    {
        return $this->dncRecord()->exists();
    }

    public function isAlreadyClient(): bool
    {
        return $this->alreadyClientRecord()->exists();
    }
}
