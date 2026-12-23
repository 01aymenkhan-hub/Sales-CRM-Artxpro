<?php

namespace App\Services;

use App\Models\AlreadyClient;
use App\Models\ClientProject;
use App\Models\DealClosureRequest;
use App\Models\Lead;
use App\Models\Service;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AlreadyClientService
{
    /**
     * Check if a prospect matches the Global Already Clients Registry.
     */
    public function findAlreadyClientMatch(?string $phone, ?string $email = null, ?string $website = null): ?AlreadyClient
    {
        $phoneVariants = NormalizationService::phoneMatchVariants($phone);
        $domain = NormalizationService::extractDomain($website);

        if (empty($phoneVariants) && empty($email) && empty($domain)) {
            return null;
        }

        return AlreadyClient::with(['owner', 'projects.service'])
            ->where(function ($q) use ($phoneVariants, $email, $domain) {
                if (!empty($phoneVariants)) {
                    $q->orWhereIn('phone_normalized', $phoneVariants);
                }
                if (!empty($email)) {
                    $q->orWhere('email', strtolower(trim($email)));
                }
                if (!empty($domain)) {
                    $q->orWhere('website_domain', $domain);
                }
            })
            ->first();
    }

    /**
     * Strict owner-only cross-sell rule:
     * Only the owning Sales Person (or Sales Head) may re-approach an Already Client,
     * and only for a DIFFERENT service than one currently active for that client.
     *
     * @return array{allowed: bool, reason: string|null}
     */
    public function evaluateReapproachPermission(AlreadyClient $client, User $actor, ?int $serviceId = null): array
    {
        if (!$client->isOwnedBy($actor)) {
            $ownerName = $client->owner?->name ?? 'the owning Sales Person';
            return [
                'allowed' => false,
                'reason' => "Already Client belongs exclusively to {$ownerName}. Only the owning Sales Person can approach this client for another service.",
            ];
        }

        if ($serviceId !== null && in_array($serviceId, $client->activeServiceIds(), true)) {
            $serviceName = Service::find($serviceId)?->name ?? 'this service';
            return [
                'allowed' => false,
                'reason' => "{$client->business_name} already has an active project/retainer for {$serviceName}. Choose a different service to cross-sell.",
            ];
        }

        return ['allowed' => true, 'reason' => null];
    }

    /**
     * Open a new cross-sell / upsell Lead opportunity on an Already Client (strictly owner-only).
     */
    public function createCrossSellOpportunity(
        AlreadyClient $client,
        Service $service,
        User $actor,
        ?string $notes = null
    ): Lead {
        $check = $this->evaluateReapproachPermission($client, $actor, $service->id);
        if (!$check['allowed']) {
            throw new AuthorizationException($check['reason']);
        }

        $ownerId = $client->owner_sales_person_id ?: $actor->id;

        return DB::transaction(function () use ($client, $service, $actor, $ownerId, $notes) {
            $lead = Lead::create([
                'business_name' => $client->business_name,
                'client_name' => $client->client_name,
                'designation' => $client->designation,
                'birthday' => $client->birthday,
                'phone' => $client->phone,
                'phone_normalized' => $client->phone_normalized,
                'email' => $client->email,
                'website' => $client->website,
                'source_of_lead' => 'Existing Client Cross-Sell',
                'source_of_person' => $actor->name,
                'client_type' => Lead::CLIENT_TYPE_EXISTING,
                'already_client_id' => $client->id,
                'service_id' => $service->id,
                'lead_pool_status' => 'assigned',
                'status' => 'interested',
                'assigned_sales_person_id' => $ownerId,
                'assigned_booker_id' => $ownerId,
                'assigned_closer_id' => $ownerId,
                'ownership_started_at' => now(),
                'ownership_expires_at' => null,
                'notes' => trim("Cross-sell opportunity for {$service->name}" . ($notes ? "\n{$notes}" : '')),
            ]);

            AuditService::log('already_client_cross_sell_opened', $lead, null, [
                'already_client_id' => $client->id,
                'business_name' => $client->business_name,
                'service' => $service->name,
                'owner_sales_person_id' => $ownerId,
            ], $actor);

            return $lead;
        });
    }

    /**
     * Register or update an AlreadyClient AND auto-create a ClientProject when a Deal is won
     * (i.e., when client payment receipt is attached!).
     *
     * @return array{already_client: AlreadyClient, project: ClientProject}
     */
    public function registerOrUpdateFromWonDeal(DealClosureRequest $deal, User $actor): array
    {
        $lead = $deal->lead;
        $service = $deal->service;
        $ownerId = $deal->sales_person_id ?: $deal->closer_id ?: $lead->assigned_sales_person_id ?: $actor->id;
        $domain = NormalizationService::extractDomain($lead->website);

        return DB::transaction(function () use ($deal, $lead, $service, $ownerId, $actor, $domain) {
            // Check if this deal belongs to an existing AlreadyClient (cross-sell) or matches by phone/email
            $alreadyClient = null;
            if ($deal->already_client_id) {
                $alreadyClient = AlreadyClient::find($deal->already_client_id);
            } elseif ($lead->already_client_id) {
                $alreadyClient = AlreadyClient::find($lead->already_client_id);
            } else {
                $alreadyClient = $this->findAlreadyClientMatch($lead->phone, $lead->email, $lead->website);
            }

            if ($alreadyClient) {
                $newTotal = (float) $alreadyClient->wonDeals()->where('id', '!=', $deal->id)->sum('deal_amount')
                    + (float) $deal->deal_amount;

                $alreadyClient->update([
                    'deal_closure_request_id' => $deal->id,
                    'owner_sales_person_id' => $alreadyClient->owner_sales_person_id ?: $ownerId,
                    'business_name' => $lead->business_name ?: $alreadyClient->business_name,
                    'client_name' => $lead->client_name ?: $alreadyClient->client_name,
                    'designation' => $lead->designation ?: $alreadyClient->designation,
                    'birthday' => $lead->birthday ?: $alreadyClient->birthday,
                    'email' => $lead->email ?: $alreadyClient->email,
                    'website' => $lead->website ?: $alreadyClient->website,
                    'website_domain' => $domain ?: $alreadyClient->website_domain,
                    'approved_deal_amount' => $newTotal,
                    'currency' => $deal->currency,
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                ]);
            } else {
                $alreadyClient = AlreadyClient::create([
                    'lead_id' => $lead->id,
                    'deal_closure_request_id' => $deal->id,
                    'owner_sales_person_id' => $ownerId,
                    'business_name' => $lead->business_name,
                    'client_name' => $lead->client_name,
                    'designation' => $lead->designation,
                    'birthday' => $lead->birthday,
                    'phone' => $lead->phone,
                    'phone_normalized' => $lead->phone_normalized,
                    'email' => $lead->email,
                    'website' => $lead->website,
                    'website_domain' => $domain,
                    'approved_deal_amount' => $deal->deal_amount,
                    'currency' => $deal->currency,
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'notes' => 'Closed won (Payment receipt verified by ' . $actor->name . '): ' . $deal->deal_title,
                ]);
            }

            // Link deal and lead to the AlreadyClient record cleanly
            if ((int) $deal->already_client_id !== (int) $alreadyClient->id) {
                $deal->update(['already_client_id' => $alreadyClient->id]);
            }

            $lead->update([
                'status' => 'deal_won',
                'already_client_id' => $alreadyClient->id,
                'ownership_expires_at' => null,
            ]);

            // Auto-create the post-close ClientProject for delivery tracking (idempotent per deal)
            $deliveryType = $deal->delivery_type
                ?: ($service?->default_delivery_type ?: ClientProject::DELIVERY_PROJECT);
            $retainerCadence = $deliveryType === ClientProject::DELIVERY_RETAINER
                ? ($deal->retainer_cadence ?: ($service?->default_cadence ?: 'monthly'))
                : null;

            $project = ClientProject::firstOrCreate(
                ['deal_closure_request_id' => $deal->id],
                [
                    'already_client_id' => $alreadyClient->id,
                    'service_id' => $deal->service_id ?: $lead->service_id,
                    'owner_sales_person_id' => $ownerId,
                    'project_title' => $deal->deal_title ?: ($lead->business_name . ($service ? ' — ' . $service->name : '')),
                    'client_type' => $deal->client_type ?: ($lead->client_type ?: 'new_client'),
                    'delivery_type' => $deliveryType,
                    'retainer_cadence' => $retainerCadence,
                    'status' => 'active',
                    'progress_percent' => 0,
                    'start_date' => now('Asia/Karachi')->toDateString(),
                    'notes' => $deal->notes,
                ]
            );

            AuditService::log('already_client_registered', $alreadyClient, null, [
                'deal_id' => $deal->id,
                'project_id' => $project->id,
                'deal_amount' => $deal->deal_amount,
                'client_type' => $deal->client_type,
                'business_name' => $lead->business_name,
            ], $actor);

            return [
                'already_client' => $alreadyClient,
                'project' => $project,
            ];
        });
    }

    /**
     * Backward compatible alias for legacy callers.
     */
    public function registerFromApprovedDeal(DealClosureRequest $deal, User $actor): AlreadyClient
    {
        return $this->registerOrUpdateFromWonDeal($deal, $actor)['already_client'];
    }
}
