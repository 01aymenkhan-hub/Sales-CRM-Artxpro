<?php

namespace App\Services;

use App\Models\AlreadyClient;
use App\Models\DealClosureRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AlreadyClientService
{
    /**
     * Check if a prospect matches the Global Already Clients Registry
     */
    public function findAlreadyClientMatch(?string $phone, ?string $email = null, ?string $website = null): ?AlreadyClient
    {
        $phoneVariants = NormalizationService::phoneMatchVariants($phone);
        $domain = NormalizationService::extractDomain($website);

        if (empty($phoneVariants) && empty($email) && empty($domain)) {
            return null;
        }

        return AlreadyClient::where(function ($q) use ($phoneVariants, $email, $domain) {
            if (!empty($phoneVariants)) {
                $q->orWhereIn('phone_normalized', $phoneVariants);
            }
            if (!empty($email)) {
                $q->orWhere('email', strtolower(trim($email)));
            }
            if (!empty($domain)) {
                $q->orWhere('website_domain', $domain);
            }
        })->first();
    }

    /**
     * Register a deal as an Already Client (Called ONLY on Admin approval of Deal Closure Request)
     */
    public function registerFromApprovedDeal(DealClosureRequest $deal, User $admin): AlreadyClient
    {
        $lead = $deal->lead;
        $domain = NormalizationService::extractDomain($lead->website);

        return DB::transaction(function () use ($deal, $lead, $admin, $domain) {
            $alreadyClient = AlreadyClient::firstOrCreate(
                ['deal_closure_request_id' => $deal->id],
                [
                    'lead_id' => $lead->id,
                    'business_name' => $lead->business_name,
                    'client_name' => $lead->client_name,
                    'phone' => $lead->phone,
                    'phone_normalized' => $lead->phone_normalized,
                    'email' => $lead->email,
                    'website' => $lead->website,
                    'website_domain' => $domain,
                    'approved_deal_amount' => $deal->deal_amount,
                    'currency' => $deal->currency,
                    'approved_by' => $admin->id,
                    'approved_at' => now(),
                    'notes' => 'Deal approved by ' . $admin->name . ': ' . $deal->deal_title,
                ]
            );

            // Update lead status to deal_won and permanently clear ownership expiry (retains Booker attribution forever!)
            $lead->update([
                'status' => 'deal_won',
                'ownership_expires_at' => null,
            ]);

            if ($alreadyClient->wasRecentlyCreated) {
                AuditService::log('already_client_registered', $alreadyClient, null, [
                    'deal_amount' => $deal->deal_amount,
                    'approved_by' => $admin->name,
                    'business_name' => $lead->business_name,
                ], $admin);
            }

            return $alreadyClient;
        });
    }
}
