<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DealClosureRequest extends Model
{
    use HasFactory;

    public const STATUS_AWAITING_RECEIPT = 'awaiting_payment_receipt';
    public const STATUS_DEAL_WON = 'deal_won';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'lead_id',
        'sales_person_id',
        'closer_id',
        'deal_title',
        'service_id',
        'client_type',
        'already_client_id',
        'description',
        'services_sold',
        'deal_amount',
        'currency',
        'pricing_breakdown',
        'payment_terms',
        'expected_start_date',
        'project_timeline',
        'delivery_type',
        'retainer_cadence',
        'payment_receipt_document_id',
        'payment_received_at',
        'payment_reference',
        'won_at',
        'additional_notes',
        'status',
        'current_version',
        'admin_reviewed_by',
        'admin_review_notes',
        'admin_reviewed_at',
    ];

    protected $casts = [
        'deal_amount' => 'decimal:2',
        'pricing_breakdown' => 'array',
        'expected_start_date' => 'date',
        'payment_received_at' => 'datetime',
        'won_at' => 'datetime',
        'admin_reviewed_at' => 'datetime',
        'current_version' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (DealClosureRequest $deal) {
            if ($deal->sales_person_id && !$deal->closer_id) {
                $deal->closer_id = $deal->sales_person_id;
            } elseif ($deal->closer_id && !$deal->sales_person_id) {
                $deal->sales_person_id = $deal->closer_id;
            }
            if (empty($deal->client_type)) {
                $deal->client_type = Lead::CLIENT_TYPE_NEW;
            }
        });
    }

    public function scopeWon($query)
    {
        return $query->whereIn('status', [self::STATUS_DEAL_WON, 'admin_approved']);
    }

    public function isWon(): bool
    {
        return in_array($this->status, [self::STATUS_DEAL_WON, 'admin_approved'], true);
    }

    public function isAwaitingPaymentReceipt(): bool
    {
        return in_array($this->status, [self::STATUS_AWAITING_RECEIPT, 'pending_admin', 'resubmitted'], true);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_AWAITING_RECEIPT, 'pending_admin', 'resubmitted' => 'Awaiting Payment Receipt',
            self::STATUS_DEAL_WON, 'admin_approved' => 'Deal Won',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucwords(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function alreadyClient(): BelongsTo
    {
        return $this->belongsTo(AlreadyClient::class, 'already_client_id');
    }

    public function paymentReceiptDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'payment_receipt_document_id');
    }

    public function adminReviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_reviewed_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DealClosureVersion::class)->orderBy('version_number', 'desc');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function project(): HasOne
    {
        return $this->hasOne(ClientProject::class, 'deal_closure_request_id');
    }

    public function clientProject(): HasOne
    {
        return $this->project();
    }
}
