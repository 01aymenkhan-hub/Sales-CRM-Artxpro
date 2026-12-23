<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'action',
        'entity_type',
        'entity_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getActionLabelAttribute(): string
    {
        return ucwords(str_replace('_', ' ', (string) $this->action));
    }

    public function getSummaryAttribute(): string
    {
        $new = is_array($this->new_values) ? $this->new_values : [];
        $old = is_array($this->old_values) ? $this->old_values : [];

        if (!empty($old['previous_calling_status']) && !empty($new['new_calling_status'])) {
            return $old['previous_calling_status'] . ' → ' . $new['new_calling_status'];
        }

        if (isset($old['status'], $new['status']) && $old['status'] !== $new['status']) {
            $prefix = !empty($new['business_name']) ? $new['business_name'] . ': ' : '';
            return $prefix . ucwords(str_replace('_', ' ', (string) $old['status']))
                . ' → ' . ucwords(str_replace('_', ' ', (string) $new['status']));
        }

        $parts = [];
        foreach (['business_name', 'name', 'title', 'closer', 'booked_by', 'file', 'original_name', 'task_name', 'email'] as $key) {
            if (!empty($new[$key]) && is_scalar($new[$key])) {
                $parts[] = ucwords(str_replace('_', ' ', $key)) . ': ' . $new[$key];
                if (count($parts) >= 2) {
                    break;
                }
            }
        }

        if (!empty($new['amount']) && is_numeric($new['amount'])) {
            $parts[] = 'Amount: ' . number_format((float) $new['amount'], 0);
        } elseif (!empty($new['imported']) && is_numeric($new['imported'])) {
            $parts[] = 'Imported: ' . $new['imported'] . (isset($new['total_rows']) ? '/' . $new['total_rows'] : '');
        } elseif (!empty($new['activity_type'])) {
            $parts[] = 'Type: ' . ucfirst((string) $new['activity_type']);
        }

        if (!empty($parts)) {
            return implode(' · ', $parts);
        }

        if ($this->entity_type) {
            return class_basename($this->entity_type) . ($this->entity_id ? ' #' . $this->entity_id : '');
        }

        return 'Recorded';
    }
}
