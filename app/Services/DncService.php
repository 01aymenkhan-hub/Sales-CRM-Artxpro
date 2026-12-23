<?php

namespace App\Services;

use App\Models\AlreadyClient;
use App\Models\DncRecord;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DncService
{
    /**
     * Check if a phone, email, or domain is in the active Global DNC Registry
     */
    public function findDncMatch(?string $phone, ?string $email = null, ?string $website = null): ?DncRecord
    {
        $phoneVariants = NormalizationService::phoneMatchVariants($phone);
        $domain = NormalizationService::extractDomain($website);

        if (empty($phoneVariants) && empty($email) && empty($domain)) {
            return null;
        }

        $query = DncRecord::where('is_active', true);

        $match = $query->where(function ($q) use ($phoneVariants, $email) {
            if (!empty($phoneVariants)) {
                $q->orWhereIn('phone_normalized', $phoneVariants);
            }
            if (!empty($email)) {
                $q->orWhere('email', strtolower(trim($email)));
            }
        })->first();

        if ($match || empty($domain)) {
            return $match;
        }

        // Compare extracted host domains strictly to prevent substring false positives (e.g. app.com matching myapp.com)
        $candidates = DncRecord::where('is_active', true)
            ->whereNotNull('website')
            ->where('website', '!=', '')
            ->get(['id', 'website', 'reason', 'phone', 'phone_normalized', 'email', 'business_name', 'lead_id', 'is_active']);

        foreach ($candidates as $candidate) {
            if (NormalizationService::extractDomain($candidate->website) === $domain) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Add a record to Global DNC (Admin, Booker, Closer can add for accessible prospects; only Admin may DNC won clients or others' leads)
     */
    public function addToDnc(array $data, User $actor): DncRecord
    {
        $phoneNorm = NormalizationService::normalizePhone($data['phone'] ?? null);
        if (empty($phoneNorm)) {
            throw new InvalidArgumentException('Phone number is required to add to DNC.');
        }

        if (empty($data['reason'])) {
            throw new InvalidArgumentException('Reason is mandatory for adding to DNC.');
        }

        $phoneVariants = NormalizationService::phoneMatchVariants($phoneNorm);
        $emailNorm = !empty($data['email']) ? strtolower(trim($data['email'])) : null;

        if (!$actor->isAdmin()) {
            // Prevent non-Admin from blacklisting an active Already Client
            $existingClient = AlreadyClient::where(function ($q) use ($phoneVariants, $emailNorm) {
                $q->whereIn('phone_normalized', $phoneVariants);
                if ($emailNorm) {
                    $q->orWhere('email', $emailNorm);
                }
            })->first();

            if ($existingClient) {
                throw new AuthorizationException('Only Admin / Sales Head can add an active approved client to the Global DNC Registry.');
            }

            // Prevent non-Admin from sabotaging leads owned by other users
            $matchingLeads = Lead::where(function ($q) use ($phoneVariants, $emailNorm) {
                $q->whereIn('phone_normalized', $phoneVariants)
                  ->orWhereHas('additionalPhones', fn($pq) => $pq->whereIn('phone_normalized', $phoneVariants));
                if ($emailNorm) {
                    $q->orWhere('email', $emailNorm);
                }
            })->get();

            foreach ($matchingLeads as $matchedLead) {
                if (!$actor->canAccessLead($matchedLead) && ($matchedLead->assigned_booker_id || $matchedLead->assigned_closer_id)) {
                    throw new AuthorizationException('Unauthorized: This phone/email belongs to a lead assigned to another team member. Escalate to Admin / Sales Head.');
                }
                if ($matchedLead->status === 'deal_won') {
                    throw new AuthorizationException('Only Admin / Sales Head can add a Deal Won account to the Global DNC Registry.');
                }
            }
        }

        return DB::transaction(function () use ($data, $actor, $phoneNorm, $phoneVariants, $emailNorm) {
            $existing = DncRecord::whereIn('phone_normalized', $phoneVariants)->lockForUpdate()->first();

            if ($existing) {
                $existing->update([
                    'is_active' => true,
                    'reason' => $data['reason'],
                    'added_by' => $actor->id,
                    'added_at' => now(),
                    'removed_by' => null,
                    'removal_reason' => null,
                    'removed_at' => null,
                ]);
                $dnc = $existing;
            } else {
                $dnc = DncRecord::create([
                    'lead_id' => $data['lead_id'] ?? null,
                    'business_name' => $data['business_name'] ?? null,
                    'phone' => $data['phone'],
                    'phone_normalized' => $phoneNorm,
                    'email' => $emailNorm,
                    'website' => $data['website'] ?? null,
                    'reason' => $data['reason'],
                    'added_by' => $actor->id,
                    'added_at' => now(),
                    'is_active' => true,
                ]);
            }

            // Update associated leads to status 'dnc' using normalized variants (protecting deal_won unless Admin)
            $leadUpdateQuery = Lead::where(function ($q) use ($phoneVariants, $emailNorm) {
                $q->whereIn('phone_normalized', $phoneVariants)
                  ->orWhereHas('additionalPhones', fn($pq) => $pq->whereIn('phone_normalized', $phoneVariants));
                if ($emailNorm) {
                    $q->orWhere('email', $emailNorm);
                }
            });
            if (!$actor->isAdmin()) {
                $leadUpdateQuery->where('status', '!=', 'deal_won');
            }

            $affectedLeadIds = (clone $leadUpdateQuery)->pluck('id');
            $leadUpdateQuery->update([
                'status' => 'dnc',
                'ownership_expires_at' => null,
            ]);

            // Cancel any upcoming confirmed meetings on DNC'd leads
            if ($affectedLeadIds->isNotEmpty()) {
                Meeting::whereIn('lead_id', $affectedLeadIds)
                    ->where('status', 'confirmed')
                    ->where('scheduled_start_utc', '>', now())
                    ->update(['status' => 'cancelled']);
            }

            AuditService::log('dnc_added', $dnc, null, [
                'phone' => $phoneNorm,
                'reason' => $data['reason'],
                'added_by' => $actor->name,
            ], $actor);

            return $dnc;
        });
    }

    /**
     * Only Admin can remove a record from DNC, requiring a reason
     */
    public function removeFromDnc(DncRecord $record, User $admin, string $reason): void
    {
        if (!$admin->isAdmin()) {
            throw new InvalidArgumentException('Only an Admin / Sales Head can remove a record from DNC.');
        }

        if (empty(trim($reason))) {
            throw new InvalidArgumentException('A reason is mandatory for DNC removal.');
        }

        DB::transaction(function () use ($record, $admin, $reason) {
            $record->update([
                'is_active' => false,
                'removed_by' => $admin->id,
                'removal_reason' => $reason,
                'removed_at' => now(),
            ]);

            $phoneVariants = NormalizationService::phoneMatchVariants($record->phone_normalized);

            // Reactivate associated leads that were blocked by DNC (phone variants + email match)
            Lead::where('status', 'dnc')
                ->where(function ($q) use ($phoneVariants, $record) {
                    if (!empty($phoneVariants)) {
                        $q->whereIn('phone_normalized', $phoneVariants);
                    }
                    if (!empty($record->email)) {
                        $q->orWhere('email', strtolower(trim($record->email)));
                    }
                })
                ->update(['status' => 'new']);

            AuditService::log('dnc_removed', $record, [
                'previous_reason' => $record->reason
            ], [
                'removed_by' => $admin->name,
                'removal_reason' => $reason
            ], $admin);
        });
    }
}
