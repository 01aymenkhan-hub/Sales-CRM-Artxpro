<?php

namespace App\Services;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadOwnershipHistory;
use App\Models\Meeting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LeadOwnershipService
{
    /**
     * Check if lead has active sales activity preventing 2-month ownership expiry
     */
    public function hasActiveSalesActivity(Lead $lead): bool
    {
        // 1. Any active/pending follow-up or task
        $hasActiveFollowUp = FollowUp::where('lead_id', $lead->id)
            ->whereIn('status', ['pending', 'in_progress'])
            ->exists();

        if ($hasActiveFollowUp) {
            return true;
        }

        // 2. Any scheduled or confirmed future meeting
        $hasScheduledMeeting = Meeting::where('lead_id', $lead->id)
            ->where('status', 'confirmed')
            ->where('scheduled_start_utc', '>=', now())
            ->exists();

        if ($hasScheduledMeeting) {
            return true;
        }

        // 3. Any active or terminal/compliance status that must NEVER be reset to 'new'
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

        if (in_array($lead->status, $protectedStatuses, true)) {
            return true;
        }

        return false;
    }

    /**
     * Assign ownership of a lead to a Booker with race-safe transaction & history tracking
     */
    public function assignOwnership(Lead $lead, User $booker, string $reason = 'initial_import'): void
    {
        if (!$booker->isBooker() && !$booker->isAdmin()) {
            throw new InvalidArgumentException('Only a Booker or Admin can own a lead.');
        }

        DB::transaction(function () use ($lead, $booker, $reason) {
            // Lock lead row
            $lockedLead = Lead::where('id', $lead->id)->lockForUpdate()->first();

            // End any current active ownership history
            if ($lockedLead->assigned_booker_id && $lockedLead->assigned_booker_id !== $booker->id) {
                LeadOwnershipHistory::where('lead_id', $lockedLead->id)
                    ->where('user_id', $lockedLead->assigned_booker_id)
                    ->whereNull('ended_at')
                    ->update([
                        'ended_at' => now(),
                        'reason' => 'transferred_to_new_owner',
                        'released_by' => auth()->id() ?? $booker->id,
                    ]);
            }

            $now = now();
            $expiresAt = $now->copy()->addMonths(2);

            $lockedLead->update([
                'assigned_booker_id' => $booker->id,
                'ownership_started_at' => $now,
                'ownership_expires_at' => $expiresAt,
            ]);

            LeadOwnershipHistory::create([
                'lead_id' => $lockedLead->id,
                'user_id' => $booker->id,
                'started_at' => $now,
                'reason' => $reason,
            ]);

            AuditService::log('ownership_assigned', $lockedLead, null, [
                'assigned_booker' => $booker->name,
                'started_at' => $now->toDateTimeString(),
                'expires_at' => $expiresAt->toDateTimeString(),
                'reason' => $reason,
            ], $booker);
        });
    }

    /**
     * Find if a lead already exists with active ownership by another Booker (checks primary and secondary phone numbers)
     */
    public function findExistingActiveOwner(?string $phone, ?string $email = null): ?User
    {
        $phoneVariants = NormalizationService::phoneMatchVariants($phone);

        if (empty($phoneVariants) && empty($email)) {
            return null;
        }

        $lead = Lead::with('assignedBooker')
            ->whereNotNull('assigned_booker_id')
            ->where(function ($q) use ($phoneVariants, $email) {
                if (!empty($phoneVariants)) {
                    $q->orWhereIn('phone_normalized', $phoneVariants)
                      ->orWhereHas('additionalPhones', fn($pq) => $pq->whereIn('phone_normalized', $phoneVariants));
                }
                if (!empty($email)) {
                    $q->orWhere('email', strtolower(trim($email)));
                }
            })->first();

        return $lead ? $lead->assignedBooker : null;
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

        return Lead::with(['assignedBooker', 'additionalPhones'])
            ->when($excludeLeadId !== null, fn($q) => $q->where('id', '!=', $excludeLeadId))
            ->whereAnyPhoneMatches($phoneVariants)
            ->first();
    }

    /**
     * Scheduled job to evaluate expired ownerships (Two-Month Rule)
     * Ownership is ONLY released if NO active sales activity exists!
     */
    public function evaluateExpiredOwnerships(): int
    {
        // Never touch terminal or compliance-locked leads (deal_won, dnc, not_interested, deal_lost)
        $expiredLeads = Lead::whereNotNull('assigned_booker_id')
            ->whereNotNull('ownership_expires_at')
            ->where('ownership_expires_at', '<=', now())
            ->whereNotIn('status', ['deal_won', 'dnc', 'not_interested', 'deal_lost'])
            ->get();

        $releasedCount = 0;

        foreach ($expiredLeads as $lead) {
            // Check if active sales activity exists
            if ($this->hasActiveSalesActivity($lead)) {
                // RETAIN ownership: extend ownership_expires_at by 30 days while activity is ongoing
                $lead->update([
                    'ownership_expires_at' => now()->addDays(30),
                ]);

                AuditService::log('ownership_retained_due_to_active_activity', $lead, null, [
                    'reason' => 'Active follow-up or pending activity exists. Ownership retained.',
                    'new_expiry' => $lead->ownership_expires_at->toDateTimeString(),
                ]);
                continue;
            }

            // Otherwise, release ownership
            DB::transaction(function () use ($lead, &$releasedCount) {
                $previousOwnerId = $lead->assigned_booker_id;

                LeadOwnershipHistory::where('lead_id', $lead->id)
                    ->where('user_id', $previousOwnerId)
                    ->whereNull('ended_at')
                    ->update([
                        'ended_at' => now(),
                        'reason' => 'two_month_expiry_released',
                    ]);

                $lead->update([
                    'assigned_booker_id' => null,
                    'ownership_started_at' => null,
                    'ownership_expires_at' => null,
                    'status' => 'new',
                ]);

                AuditService::log('ownership_released_two_month_expiry', $lead, [
                    'previous_owner_id' => $previousOwnerId,
                ], [
                    'reason' => 'Two-month ownership expired without active sales activity. Lead released to pool.'
                ]);

                $releasedCount++;
            });
        }

        return $releasedCount;
    }
}
