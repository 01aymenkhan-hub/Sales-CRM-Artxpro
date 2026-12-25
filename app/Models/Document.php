<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Document extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'deal_closure_request_id',
        'client_project_id',
        'meeting_id',
        'uploaded_by',
        'file_name',
        'original_name',
        'file_path',
        'file_size_bytes',
        'mime_type',
        'file_extension',
        'category',
        'file_contents',
    ];

    protected $hidden = [
        'file_contents',
    ];

    protected $casts = [
        'file_size_bytes' => 'integer',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function dealClosureRequest(): BelongsTo
    {
        return $this->belongsTo(DealClosureRequest::class);
    }

    public function clientProject(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function uploadedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getFormattedSizeAttribute(): string
    {
        $bytes = $this->file_size_bytes;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        }
        return $bytes . ' bytes';
    }

    /**
     * Guarantee file exists on local storage even after ephemeral container redeploys (e.g., Render):
     * 1. Fast path: file already exists on disk.
     * 2. Database backup: restore bytes from base64 `file_contents` column.
     * 3. Legacy demo seeded PDF fallback: regenerate valid PDF receipt/report if ephemeral disk was wiped.
     */
    public function ensureAvailableOnStorage(): bool
    {
        if (!empty($this->file_path) && Storage::exists($this->file_path)) {
            return true;
        }

        if ($this->file_contents !== null) {
            $decoded = base64_decode((string) $this->file_contents, true);
            if ($decoded !== false) {
                Storage::put($this->file_path, $decoded);
                return Storage::exists($this->file_path);
            }
        }

        // Regenerate valid PDF for demo-seeded receipts or reports if container disk reset before backup existed
        $path = (string) $this->file_path;
        if (
            str_starts_with($path, 'deal_receipts/demo_')
            || str_starts_with($path, 'project_updates/demo_')
        ) {
            $this->loadMissing(['dealClosureRequest.lead', 'lead']);
            $deal = $this->dealClosureRequest;
            $clientName = $deal?->lead?->business_name ?? $this->lead?->business_name ?? 'Client';
            $title = $deal?->deal_title ?? $this->original_name ?? 'Document';
            $amount = $deal ? ($deal->currency . ' ' . number_format((float) $deal->deal_amount, 0)) : '';
            $ref = $deal?->payment_reference ?: 'VERIFIED';

            $lines = array_values(array_filter([
                'SalesCRM ArtxPro - Payment & Document Record',
                'Document: ' . $this->original_name,
                'Client: ' . $clientName,
                'Deal / Project: ' . $title,
                $amount !== '' ? ('Amount: ' . $amount) : null,
                $this->category === 'payment_receipt' ? ('Payment Reference: ' . $ref) : null,
                'Date: ' . ($this->created_at?->format('Y-m-d H:i') ?? now()->format('Y-m-d H:i')) . ' PKT',
            ]));

            $pdfBytes = self::buildSimplePdf($lines);
            Storage::put($path, $pdfBytes);
            $this->update([
                'file_contents' => base64_encode($pdfBytes),
                'file_size_bytes' => strlen($pdfBytes),
            ]);

            return Storage::exists($path);
        }

        return false;
    }

    /**
     * Build a valid minimal single-page PDF document with clean readable lines.
     */
    public static function buildSimplePdf(array $lines): string
    {
        $escape = static fn(string $s): string => str_replace(
            ['\\', '(', ')'],
            ['\\\\', '\\(', '\\)'],
            preg_replace('/[^\x20-\x7E]/', ' ', $s) ?? ''
        );

        $stream = "BT\n/F1 13 Tf\n50 760 Td\n18 TL\n";
        foreach ($lines as $i => $line) {
            $stream .= ($i === 0 ? '' : 'T* ') . '(' . $escape($line) . ") Tj\n";
        }
        $stream .= "ET\n";

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n{$stream}endstream\nendobj\n",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";

        return $pdf;
    }
}
