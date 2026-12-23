<?php

namespace App\Services;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadOwnershipHistory;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LeadOwnershipService
{
    /**
     * Check if lead has active sales activity preventing 2-month ownership expiry.
     */
    public function hasActiveSalesActivity(Lead $lead): bool
    {
        $hasActiveFollowUp = FollowUp::where('lead_id', $lead->id)
            ->whereIn('status', ['pending', 'in_progress'])
            ->exists();

        if ($hasActiveFollowUp) {
            return true;
        }

        $hasScheduledMeeting = Meeting::where('lead_id', $lead->id)
            ->where('status', 'confirmed')
            ->where('scheduled_start_utc', '>=', now())
            ->exists();

        if ($hasScheduledMeeting) {
            return true;
        }

        $protectedStatuses = [
            'meeting_scheduled',
            'interested',
            'follow_up_required',
            'demo_requested',
            'demo_scheduled',
            'proposal_requested',
            'proposal_sent',
            'negotiation',
            'closure_pending',
            'deal_won',
            'dnc',
            'not_interested',
            'deal_lost',
        ];

        return in_array($lead->status, $protectedStatuses, true);
    }

    /**
     * Assign ownership of a lead to a Sales Person (or Sales Head) with race-safe transaction & history tracking.
     */
    public function assignOwnership(Lead $lead, User $owner, string $reason = 'initial_import', ?User $actor = null): void
    {
        if (!$owner->isSalesPerson() && !$owner->isAdmin()) {
            throw new InvalidArgumentException('Only a Sales Person or Sales Head can own a lead.');
        }

        DB::transaction(function () use ($lead, $owner, $reason, $actor) {
            $lockedLead = Lead::where('id', $lead->id)->lockForUpdate()->first();
            $currentOwnerId = $lockedLead->assigned_sales_person_id ?: $lockedLead->assigned_booker_id;

            if ($currentOwnerId && (int) $currentOwnerId !== (int) $owner->id) {
                LeadOwnershipHistory::where('lead_id', $lockedLead->id)
                    ->where('user_id', $currentOwnerId)
                    ->whereNull('ended_at')
                    ->update([
                        'ended_at' => now(),
                        'reason' => 'transferred_to_new_owner',
                        'released_by' => $actor?->id ?? auth()->id() ?? $owner->id,
                    ]);
            }

            $now = now();
            $expiresAt = $lockedLead->client_type === Lead::CLIENT_TYPE_EXISTING
                ? null
                : $now->copy()->addMonths(2);

            $lockedLead->update([
                'assigned_sales_person_id' => $owner->id,
                'assigned_booker_id' => $owner->id,
                'assigned_closer_id' => $owner->id,
                'lead_pool_status' => 'assigned',
                'ownership_started_at' => $now,
                'ownership_expires_at' => $expiresAt,
            ]);

            LeadOwnershipHistory::create([
                'lead_id' => $lockedLead->id,
                'user_id' => $owner->id,
                'started_at' => $now,
                'reason' => $reason,
            ]);

            AuditService::log('ownership_assigned', $lockedLead, null, [
                'assigned_sales_person' => $owner->name,
                'started_at' => $now->toDateTimeString(),
                'expires_at' => $expiresAt?->toDateTimeString(),
                'reason' => $reason,
            ], $actor ?? $owner);
        });
    }

    /**
     * Find if a lead already exists with active ownership by a Sales Person.
     */
    public function findExistingActiveOwner(?string $phone, ?string $email = null): ?User
    {
        $phoneVariants = NormalizationService::phoneMatchVariants($phone);

        if (empty($phoneVariants) && empty($email)) {
            return null;
        }

        $lead = Lead::with(['assignedSalesPerson', 'assignedBooker'])
            ->where(function ($q) {
                $q->whereNotNull('assigned_sales_person_id')
                  ->orWhereNotNull('assigned_booker_id');
            })
            ->where(function ($q) use ($phoneVariants, $email) {
                if (!empty($phoneVariants)) {
                    $q->orWhereIn('phone_normalized', $phoneVariants)
                      ->orWhereHas('additionalPhones', fn($pq) => $pq->whereIn('phone_normalized', $phoneVariants));
                }
                if (!empty($email)) {
                    $q->orWhere('email', strtolower(trim($email)));
                }
            })->first();

        return $lead ? ($lead->assignedSalesPerson ?? $lead->assignedBooker) : null;
    }

    /**
     * Find any existing lead in the CRM matching a normalized phone across BOTH primary and secondary numbers.
     */
    public function findLeadByAnyPhone(?string $phone, ?int $excludeLeadId = null): ?Lead
    {
        $phoneVariants = NormalizationService::phoneMatchVariants($phone);
        if (empty($phoneVariants)) {
            return null;
        }

        return Lead::with(['assignedSalesPerson', 'assignedBooker', 'additionalPhones'])
            ->when($excludeLeadId !== null, fn($q) => $q->where('id', '!=', $excludeLeadId))
            ->whereAnyPhoneMatches($phoneVariants)
            ->first();
    }

    /**
     * Scheduled job to evaluate expired ownerships (Two-Month Rule).
     * Ownership is ONLY released if NO active sales activity exists!
     */
    public function evaluateExpiredOwnerships(): int
    {
        $expiredLeads = Lead::where(function ($q) {
                $q->whereNotNull('assigned_sales_person_id')
                  ->orWhereNotNull('assigned_booker_id');
            })
            ->whereNotNull('ownership_expires_at')
            ->where('ownership_expires_at', '<=', now())
            ->whereNotIn('status', ['deal_won', 'dnc', 'not_interested', 'deal_lost'])
            ->get();

        $releasedCount = 0;

        foreach ($expiredLeads as $lead) {
            if ($this->hasActiveSalesActivity($lead)) {
                $lead->update([
                    'ownership_expires_at' => now()->addDays(30),
                ]);

                AuditService::log('ownership_retained_due_to_active_activity', $lead, null, [
                    'reason' => 'Active follow-up or pending activity exists. Ownership retained.',
                    'new_expiry' => $lead->ownership_expires_at->toDateTimeString(),
                ]);
                continue;
            }

            DB::transaction(function () use ($lead, &$releasedCount) {
                $previousOwnerId = $lead->assigned_sales_person_id ?: $lead->assigned_booker_id;

                if ($previousOwnerId) {
                    LeadOwnershipHistory::where('lead_id', $lead->id)
                        ->where('user_id', $previousOwnerId)
                        ->whereNull('ended_at')
                        ->update([
                            'ended_at' => now(),
                            'reason' => 'two_month_expiry_released',
                        ]);
                }

                $lead->update([
                    'assigned_sales_person_id' => null,
                    'assigned_booker_id' => null,
                    'assigned_closer_id' => null,
                    'lead_pool_status' => 'unassigned',
                    'ownership_started_at' => null,
                    'ownership_expires_at' => null,
                    'status' => 'new',
                ]);

                AuditService::log('ownership_released_two_month_expiry', $lead, [
                    'previous_owner_id' => $previousOwnerId,
                ], [
                    'reason' => 'Two-month ownership expired without active sales activity. Lead released to Lead Distribution Pool.',
                ]);

                $releasedCount++;
            });
        }

        return $releasedCount;
    }
}
