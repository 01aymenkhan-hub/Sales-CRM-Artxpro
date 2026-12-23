<?php

namespace App\Services;

use App\Models\AdLeadSource;
use App\Models\IntegrationLog;
use App\Models\Lead;
use App\Models\Service;
use Illuminate\Support\Facades\DB;

/**
 * Ingests paid-ad and external webhook leads (Facebook Ads, Instagram Ads, Google Ads, Website forms)
 * cleanly into either the Sales Head Distribution Pool or automatic equal round-robin assignment.
 */
class AdLeadIngestionService
{
    public function __construct(
        protected DncService $dncService,
        protected AlreadyClientService $alreadyClientService,
        protected LeadOwnershipService $ownershipService,
        protected LeadDistributionService $distributionService,
        protected NotificationService $notificationService,
        protected SlackService $slackService
    ) {}

    /**
     * Ingest a normalized lead payload from any ad provider.
     *
     * @return array{status: string, lead: Lead|null, reason: string|null}
     */
    public function ingestNormalizedLead(AdLeadSource $adSource, array $data): array
    {
        $phone = trim((string) ($data['phone'] ?? ''));
        $email = !empty($data['email']) ? strtolower(trim((string) $data['email'])) : null;
        $businessName = trim((string) ($data['business_name'] ?? $data['company_name'] ?? ''));
        $clientName = trim((string) ($data['client_name'] ?? $data['lead_name'] ?? $data['full_name'] ?? ''));

        if ($businessName === '' && $clientName !== '') {
            $businessName = $clientName;
        }
        if ($clientName === '' && $businessName !== '') {
            $clientName = $businessName;
        }

        if ($phone === '' || $businessName === '') {
            return ['status' => 'invalid', 'lead' => null, 'reason' => 'Missing required contact number or company/lead name.'];
        }

        $phoneNorm = NormalizationService::normalizePhone($phone);

        // 1. DNC Check
        if ($this->dncService->findDncMatch($phoneNorm, $email, $data['website'] ?? null)) {
            $this->logIngestion($adSource->provider, 'blocked_dnc', $data, 'Blocked by Global DNC Registry');
            return ['status' => 'dnc_blocked', 'lead' => null, 'reason' => 'Matched active DNC record.'];
        }

        // 2. Duplicate by external_lead_id or existing active lead phone
        if (!empty($data['external_lead_id'])) {
            $existingExt = Lead::where('external_lead_id', $data['external_lead_id'])->first();
            if ($existingExt) {
                return ['status' => 'duplicate', 'lead' => $existingExt, 'reason' => 'External lead ID already ingested.'];
            }
        }

        $existingByPhone = $this->ownershipService->findLeadByAnyPhone($phoneNorm);
        if ($existingByPhone) {
            return ['status' => 'duplicate', 'lead' => $existingByPhone, 'reason' => 'Phone number already exists in CRM.'];
        }

        // 3. Already Client check: route directly to owning Sales Person if matched
        $alreadyClient = $this->alreadyClientService->findAlreadyClientMatch($phoneNorm, $email, $data['website'] ?? null);

        // Optional service resolution by name
        $serviceId = null;
        if (!empty($data['service_name'])) {
            $serviceId = Service::where('is_active', true)
                ->whereRaw('LOWER(name) = ?', [strtolower(trim((string) $data['service_name']))])
                ->value('id');
        }

        $sourceLabel = trim((string) ($data['source_of_lead'] ?? ''));
        if ($sourceLabel === '') {
            $sourceLabel = match ($adSource->provider) {
                'meta_ads' => 'Facebook Ads',
                'google_ads' => 'Google Ads',
                default => 'Website',
            };
        }

        $lead = DB::transaction(function () use ($adSource, $data, $businessName, $clientName, $phone, $phoneNorm, $email, $sourceLabel, $alreadyClient, $serviceId) {
            $autoOwner = null;
            if ($alreadyClient && $alreadyClient->owner_sales_person_id) {
                $autoOwner = $alreadyClient->owner;
            } elseif ($adSource->auto_distribute_mode === 'equal_round_robin') {
                $autoOwner = $this->distributionService->pickNextAutoRoundRobinRep();
            }

            $lead = Lead::create([
                'business_name' => $businessName,
                'client_name' => $clientName,
                'designation' => !empty($data['designation']) ? trim((string) $data['designation']) : null,
                'birthday' => !empty($data['birthday']) ? $data['birthday'] : null,
                'phone' => $phone,
                'phone_normalized' => $phoneNorm,
                'email' => $email,
                'website' => !empty($data['website']) ? trim((string) $data['website']) : null,
                'city' => !empty($data['city']) ? trim((string) $data['city']) : null,
                'country' => !empty($data['country']) ? trim((string) $data['country']) : 'Pakistan',
                'industry' => !empty($data['industry']) ? trim((string) $data['industry']) : null,
                'source_of_lead' => $sourceLabel,
                'source_of_person' => $adSource->display_name,
                'campaign_name' => !empty($data['campaign_name']) ? trim((string) $data['campaign_name']) : null,
                'ad_name' => !empty($data['ad_name']) ? trim((string) $data['ad_name']) : null,
                'external_lead_id' => !empty($data['external_lead_id']) ? trim((string) $data['external_lead_id']) : null,
                'service_id' => $serviceId,
                'client_type' => $alreadyClient ? Lead::CLIENT_TYPE_EXISTING : Lead::CLIENT_TYPE_NEW,
                'already_client_id' => $alreadyClient?->id,
                'lead_pool_status' => $autoOwner ? 'assigned' : 'unassigned',
                'status' => 'new',
                'notes' => !empty($data['notes']) ? trim((string) $data['notes']) : null,
            ]);

            if ($autoOwner) {
                $this->ownershipService->assignOwnership($lead, $autoOwner, 'ad_lead_auto_assigned');
                $this->notificationService->notifyLeadAssigned($lead, $autoOwner, null, 'Sales Person');
            }

            $adSource->increment('leads_received_count');
            $adSource->update(['last_received_at' => now()]);

            return $lead->fresh(['assignedSalesPerson']);
        });

        $this->logIngestion($adSource->provider, 'success', ['lead_id' => $lead->id, 'source' => $sourceLabel], null);
        $this->notificationService->notifyAdLeadArrived($lead);
        $this->slackService->notifyAdLeadArrived($lead);

        return ['status' => 'ingested', 'lead' => $lead, 'reason' => null];
    }

    /**
     * Parse Google Ads Lead Form Webhook payload into normalized fields.
     */
    public function parseGoogleAdsPayload(array $payload): array
    {
        $fields = [];
        foreach (($payload['user_column_data'] ?? []) as $col) {
            $id = strtoupper((string) ($col['column_id'] ?? ''));
            $val = trim((string) ($col['string_value'] ?? ''));
            if ($id !== '' && $val !== '') {
                $fields[$id] = $val;
            }
        }

        return [
            'external_lead_id' => $payload['lead_id'] ?? null,
            'campaign_name' => !empty($payload['campaign_id']) ? ('Google Campaign #' . $payload['campaign_id']) : ($payload['campaign_name'] ?? null),
            'ad_name' => !empty($payload['adgroup_id']) ? ('AdGroup #' . $payload['adgroup_id']) : ($payload['ad_name'] ?? null),
            'source_of_lead' => 'Google Ads',
            'business_name' => $fields['COMPANY_NAME'] ?? ($payload['company_name'] ?? ($fields['FULL_NAME'] ?? '')),
            'client_name' => $fields['FULL_NAME'] ?? trim(($fields['FIRST_NAME'] ?? '') . ' ' . ($fields['LAST_NAME'] ?? '')),
            'phone' => $fields['PHONE_NUMBER'] ?? ($payload['phone'] ?? ''),
            'email' => $fields['EMAIL'] ?? ($payload['email'] ?? null),
            'designation' => $fields['JOB_TITLE'] ?? ($payload['designation'] ?? null),
            'city' => $fields['CITY'] ?? ($payload['city'] ?? null),
            'notes' => $payload['notes'] ?? null,
        ];
    }

    /**
     * Parse Meta Lead Ads (Facebook / Instagram) webhook or direct test payload.
     */
    public function parseMetaAdsPayload(array $payload): array
    {
        $platform = strtolower((string) ($payload['platform'] ?? 'facebook'));
        $sourceLabel = str_contains($platform, 'insta') || $platform === 'ig' ? 'Instagram Ads' : 'Facebook Ads';

        // Support direct normalized JSON (e.g., from Make/Zapier or local simulator) AND Meta Graph field_data
        $fields = [];
        foreach (($payload['field_data'] ?? []) as $f) {
            $name = strtolower((string) ($f['name'] ?? ''));
            $val = is_array($f['values'] ?? null) ? trim((string) ($f['values'][0] ?? '')) : trim((string) ($f['value'] ?? ''));
            if ($name !== '' && $val !== '') {
                $fields[$name] = $val;
            }
        }

        return [
            'external_lead_id' => $payload['leadgen_id'] ?? $payload['id'] ?? null,
            'campaign_name' => $payload['campaign_name'] ?? null,
            'ad_name' => $payload['ad_name'] ?? null,
            'source_of_lead' => $payload['source_of_lead'] ?? $sourceLabel,
            'business_name' => $fields['company_name'] ?? $payload['company_name'] ?? $payload['business_name'] ?? ($fields['full_name'] ?? $payload['full_name'] ?? ''),
            'client_name' => $fields['full_name'] ?? $payload['full_name'] ?? $payload['client_name'] ?? $payload['lead_name'] ?? '',
            'phone' => $fields['phone_number'] ?? $payload['phone_number'] ?? $payload['phone'] ?? '',
            'email' => $fields['email'] ?? $payload['email'] ?? null,
            'designation' => $fields['job_title'] ?? $payload['designation'] ?? null,
            'city' => $fields['city'] ?? $payload['city'] ?? null,
            'notes' => $payload['notes'] ?? null,
        ];
    }

    protected function logIngestion(string $provider, string $status, array $payload, ?string $error): void
    {
        IntegrationLog::create([
            'service' => $provider,
            'event_name' => 'lead_webhook_received',
            'status' => $status === 'success' ? 'success' : 'failure',
            'payload' => $payload,
            'error_message' => $error,
        ]);
    }
}
