<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\User;
use Carbon\Carbon;

class NotInterestedService
{
    /**
     * Mark a lead as Not Interested, activating the exact 2-month contact restriction
     */
    public function markNotInterested(Lead $lead, User $actor, ?string $notes = null): void
    {
        $now = now();
        $expiresAt = $now->copy()->addMonths(2);

        $lead->update([
            'status' => 'not_interested',
            'not_interested_at' => $now,
            'not_interested_expires_at' => $expiresAt,
            'not_interested_by' => $actor->id,
        ]);

        if (!empty($notes)) {
            $lead->contactActivities()->create([
                'user_id' => $actor->id,
                'activity_type' => 'status_change',
                'outcome' => 'not_interested',
                'notes' => 'Marked Not Interested: ' . $notes . ' (Restriction active until ' . $expiresAt->toFormattedDateString() . ')',
                'contact_date' => $now,
            ]);
        }

        AuditService::log('lead_marked_not_interested', $lead, null, [
            'marked_by' => $actor->name,
            'marked_at' => $now->toDateTimeString(),
            'restriction_expires_at' => $expiresAt->toDateTimeString(),
        ], $actor);
    }

    /**
     * Check if a phone or email is actively restricted by Not Interested
     */
    public function findActiveRestriction(?string $phone, ?string $email = null): ?Lead
    {
        $phoneVariants = NormalizationService::phoneMatchVariants($phone);

        if (empty($phoneVariants) && empty($email)) {
            return null;
        }

        return Lead::where('status', 'not_interested')
            ->where('not_interested_expires_at', '>', now())
            ->where(function ($q) use ($phoneVariants, $email) {
                if (!empty($phoneVariants)) {
                    $q->orWhereIn('phone_normalized', $phoneVariants)
                      ->orWhereHas('additionalPhones', fn($pq) => $pq->whereIn('phone_normalized', $phoneVariants));
                }
                if (!empty($email)) {
                    $q->orWhere('email', strtolower(trim($email)));
                }
            })->first();
    }

    /**
     * Scheduled job to evaluate expired Not Interested restrictions
     */
    public function releaseExpiredRestrictions(): int
    {
        $expiredLeads = Lead::where('status', 'not_interested')
            ->where('not_interested_expires_at', '<=', now())
            ->get();

        $count = 0;
        foreach ($expiredLeads as $lead) {
            $lead->update([
                'status' => 'new',
                'not_interested_at' => null,
                'not_interested_expires_at' => null,
                'not_interested_by' => null,
            ]);

            AuditService::log('not_interested_restriction_expired', $lead, [
                'previous_status' => 'not_interested'
            ], [
                'new_status' => 'new',
                'reason' => '2-month restriction expired automatically'
            ]);

            $count++;
        }

        return $count;
    }
}
