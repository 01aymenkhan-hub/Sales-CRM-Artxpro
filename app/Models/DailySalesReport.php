<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailySalesReport extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';

    /**
     * Exact 13 core Day-Shift report fields in required display order.
     */
    public const METRIC_FIELDS = [
        'linkedin_followups' => ['label' => 'LinkedIn Follow-ups', 'auto' => false, 'icon' => 'linkedin'],
        'linkedin_connections' => ['label' => 'LinkedIn Connections', 'auto' => false, 'icon' => 'user-plus'],
        'whatsapp_followups' => ['label' => 'Whatsapp Followups', 'auto' => true, 'icon' => 'message-circle'],
        'calls' => ['label' => 'Calls', 'auto' => true, 'icon' => 'phone-call'],
        'emails' => ['label' => 'Emails', 'auto' => true, 'icon' => 'mail'],
        'meetings_attended' => ['label' => 'Meetings Attended / Done', 'auto' => true, 'icon' => 'video'],
        'meetings_scheduled' => ['label' => 'Meetings Scheduled', 'auto' => true, 'icon' => 'calendar-plus'],
        'proposals' => ['label' => 'Proposals', 'auto' => true, 'icon' => 'file-text'],
        'tender' => ['label' => 'Tender', 'auto' => false, 'icon' => 'briefcase'],
        'contract' => ['label' => 'Contract', 'auto' => true, 'icon' => 'file-check-2'],
        'whatsapp_channel_update' => ['label' => 'Whatsapp Channel Update', 'auto' => false, 'icon' => 'radio'],
        'whatsapp_story_update' => ['label' => 'Whatsapp Story Update', 'auto' => false, 'icon' => 'circle-dot'],
        'sales_letters' => ['label' => 'Sales Letters', 'auto' => false, 'icon' => 'send'],
    ];

    public const CORE_FIELDS = self::METRIC_FIELDS;

    protected $fillable = [
        'user_id',
        'report_date',
        'status',
        'generation_mode',
        'auto_metrics',
        'final_metrics',
        'custom_addons',
        'summary_notes',
        'generated_at',
        'submitted_at',
        'shared_whatsapp_at',
        'sales_head_viewed_at',
        'reminder_sent_at',
    ];

    protected $casts = [
        'report_date' => 'date',
        'auto_metrics' => 'array',
        'final_metrics' => 'array',
        'custom_addons' => 'array',
        'generated_at' => 'datetime',
        'submitted_at' => 'datetime',
        'shared_whatsapp_at' => 'datetime',
        'sales_head_viewed_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isSubmitted(): bool
    {
        return $this->status === self::STATUS_SUBMITTED;
    }

    public function getMetricsAttribute(): array
    {
        return $this->final_metrics ?? $this->auto_metrics ?? [];
    }

    public function getAutoCapturedMetricsAttribute(): array
    {
        return $this->auto_metrics ?? [];
    }

    public function getCustomEntriesAttribute(): array
    {
        return collect($this->custom_addons ?? [])
            ->map(fn($a) => [
                'label' => $a['label'] ?? $a['title'] ?? '',
                'value' => $a['value'] ?? $a['notes'] ?? '',
            ])
            ->filter(fn($a) => trim((string) $a['label']) !== '')
            ->values()
            ->all();
    }

    public function getNotesAttribute(): ?string
    {
        return $this->summary_notes;
    }

    public function getWhatsappSharedAtAttribute()
    {
        return $this->shared_whatsapp_at;
    }

    public function getGenerationTriggerAttribute(): string
    {
        return $this->generation_mode === 'auto' ? 'scheduled_eod' : 'manual';
    }

    public function formatForWhatsApp(): string
    {
        return $this->formatWhatsAppText();
    }

    /**
     * Format clean WhatsApp Group shareable text with all 13 fields + custom off-system add-ons.
     */
    public function formatWhatsAppText(): string
    {
        $this->loadMissing('user');
        $dateLabel = $this->report_date?->format('D, d M Y') ?? now('Asia/Karachi')->format('D, d M Y');
        $name = $this->user?->clean_name ?? 'Sales Person';
        $metrics = $this->final_metrics ?? $this->auto_metrics ?? [];

        $lines = [
            "*DAILY SALES REPORT — {$dateLabel}*",
            "*Sales Person:* {$name}",
            str_repeat('─', 26),
        ];

        foreach (self::METRIC_FIELDS as $key => $meta) {
            $val = (int) ($metrics[$key] ?? 0);
            $lines[] = "• *{$meta['label']}:* {$val}";
        }

        $addons = array_values(array_filter($this->custom_addons ?? [], fn($a) => !empty(trim((string) ($a['title'] ?? $a['label'] ?? '')))));
        if (!empty($addons)) {
            $lines[] = '';
            $lines[] = '*Additional Activities / Notes:*';
            foreach ($addons as $addon) {
                $title = trim((string) ($addon['title'] ?? $addon['label'] ?? ''));
                $notes = trim((string) ($addon['notes'] ?? $addon['value'] ?? ''));
                $lines[] = $notes !== '' ? "• {$title} — {$notes}" : "• {$title}";
            }
        }

        if (!empty(trim((string) $this->summary_notes))) {
            $lines[] = '';
            $lines[] = '*Summary:* ' . trim((string) $this->summary_notes);
        }

        $lines[] = str_repeat('─', 26);
        $lines[] = '_Generated via SalesCRM ArtxPro_';

        return implode("\n", $lines);
    }
}
