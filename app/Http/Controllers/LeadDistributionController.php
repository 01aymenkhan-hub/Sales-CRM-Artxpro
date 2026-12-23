<?php

namespace App\Http\Controllers;

use App\Models\AdLeadSource;
use App\Models\Lead;
use App\Models\User;
use App\Services\AdLeadIngestionService;
use App\Services\AuditService;
use App\Services\LeadDistributionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Sales Head Paid-Ad & Unassigned Lead Distribution Queue + Ad Platform Webhook Endpoints.
 */
class LeadDistributionController extends Controller
{
    public function __construct(
        protected LeadDistributionService $distributionService,
        protected AdLeadIngestionService $adIngestionService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403, 'Only Sales Head can manage Lead Distribution.');
        }

        $sourceSummary = $this->distributionService->getPoolSummaryBySource();
        $activeSource = $request->input('source');

        $poolQuery = Lead::with('service')
            ->where('lead_pool_status', 'unassigned')
            ->whereNull('assigned_sales_person_id')
            ->whereNotIn('status', ['dnc', 'deal_won'])
            ->orderByDesc('created_at');

        if ($activeSource) {
            $poolQuery->where('source_of_lead', $activeSource);
        }

        $unassignedLeads = $poolQuery->paginate(25)->withQueryString();

        $salesPersons = User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(function (User $rep) {
                $rep->setAttribute('active_leads_count', Lead::where('assigned_sales_person_id', $rep->id)
                    ->whereNotIn('status', ['deal_won', 'dnc', 'deal_lost', 'not_interested'])
                    ->count());
                return $rep;
            });

        $adSources = AdLeadSource::orderBy('id')->get();

        return view('leads.distribution', compact('sourceSummary', 'activeSource', 'unassignedLeads', 'salesPersons', 'adSources'));
    }

    /**
     * 1-click Equal / Round-Robin Split across selected Sales Persons.
     */
    public function distributeEqual(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'lead_ids' => ['nullable', 'array'],
            'lead_ids.*' => ['integer', 'exists:leads,id'],
            'source_filter' => ['nullable', 'string'],
            'sales_person_ids' => ['required', 'array', 'min:1'],
            'sales_person_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $leadIds = $validated['lead_ids'] ?? [];
        if (empty($leadIds)) {
            $q = Lead::where('lead_pool_status', 'unassigned')
                ->whereNull('assigned_sales_person_id')
                ->whereNotIn('status', ['dnc', 'deal_won']);
            if (!empty($validated['source_filter'])) {
                $q->where('source_of_lead', $validated['source_filter']);
            }
            $leadIds = $q->pluck('id')->all();
        }

        if (empty($leadIds)) {
            return back()->withErrors(['distribution' => 'No unassigned leads found to distribute.']);
        }

        $resultMap = $this->distributionService->distributeEqually($leadIds, $validated['sales_person_ids'], $user);
        $totalAssigned = array_sum($resultMap);

        AuditService::log('leads_equally_distributed', null, null, [
            'total_assigned' => $totalAssigned,
            'breakdown' => $resultMap,
        ], $user);

        return back()->with('success', "Equally distributed {$totalAssigned} lead(s) across " . count($resultMap) . ' Sales Person(s)!');
    }

    /**
     * Specifically assign selected lead(s) (e.g., high-value Google Ads lead) to a chosen Sales Person.
     */
    public function assignSpecific(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1'],
            'lead_ids.*' => ['integer', 'exists:leads,id'],
            'sales_person_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $targetRep = User::with('role')->findOrFail($validated['sales_person_id']);
        $count = $this->distributionService->assignSpecifically($validated['lead_ids'], $targetRep, $user);

        return back()->with('success', "Assigned {$count} lead(s) directly to {$targetRep->name}.");
    }

    /**
     * Sales Head: Simulate an incoming Paid Ad Lead (Facebook / Instagram / Google Ads) locally for testing.
     */
    public function simulateAdLead(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'provider' => ['required', 'in:meta_ads,google_ads,generic_webhook'],
            'source_of_lead' => ['required', 'string', 'max:80'],
            'business_name' => ['required', 'string', 'max:255'],
            'client_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'campaign_name' => ['nullable', 'string', 'max:150'],
        ]);

        $adSource = AdLeadSource::firstOrCreate(
            ['provider' => $validated['provider']],
            ['display_name' => AdLeadSource::PROVIDERS[$validated['provider']] ?? $validated['provider'], 'is_active' => true]
        );

        $res = $this->adIngestionService->ingestNormalizedLead($adSource, $validated);

        if ($res['status'] !== 'ingested') {
            return back()->withErrors(['simulate' => 'Lead not ingested (' . $res['status'] . '): ' . $res['reason']]);
        }

        return back()->with('success', "Simulated {$validated['source_of_lead']} lead '{$validated['business_name']}' ingested!");
    }

    /**
     * Public Webhook: Meta Lead Ads (Facebook & Instagram) Verification (GET) & Ingestion (POST).
     */
    public function metaWebhookVerify(Request $request)
    {
        $adSource = AdLeadSource::where('provider', 'meta_ads')->first();
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));

        if ($mode === 'subscribe' && $adSource && hash_equals((string) $adSource->verify_token, (string) $token)) {
            return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function metaWebhookReceive(Request $request): JsonResponse
    {
        $adSource = AdLeadSource::where('provider', 'meta_ads')->first();
        if (!$adSource || !$adSource->is_active) {
            return response()->json(['ok' => false, 'message' => 'Meta Lead Ads source inactive.'], 403);
        }

        $parsed = $this->adIngestionService->parseMetaAdsPayload($request->all());
        $res = $this->adIngestionService->ingestNormalizedLead($adSource, $parsed);

        return response()->json([
            'ok' => $res['status'] === 'ingested',
            'status' => $res['status'],
            'lead_id' => $res['lead']?->id,
            'reason' => $res['reason'],
        ], $res['status'] === 'invalid' ? 422 : 200);
    }

    /**
     * Public Webhook: Google Ads Lead Form Extension receiver.
     */
    public function googleWebhookReceive(Request $request): JsonResponse
    {
        $adSource = AdLeadSource::where('provider', 'google_ads')->first();
        if (!$adSource || !$adSource->is_active) {
            return response()->json(['ok' => false, 'message' => 'Google Ads lead source inactive.'], 403);
        }

        $incomingKey = (string) ($request->input('google_key') ?: $request->header('X-Webhook-Secret', ''));
        if (!empty($adSource->webhook_secret) && !hash_equals((string) $adSource->webhook_secret, $incomingKey)) {
            return response()->json(['ok' => false, 'message' => 'Invalid Google Ads webhook key.'], 403);
        }

        $parsed = $this->adIngestionService->parseGoogleAdsPayload($request->all());
        $res = $this->adIngestionService->ingestNormalizedLead($adSource, $parsed);

        return response()->json([
            'ok' => $res['status'] === 'ingested',
            'status' => $res['status'],
            'lead_id' => $res['lead']?->id,
            'reason' => $res['reason'],
        ], $res['status'] === 'invalid' ? 422 : 200);
    }

    /**
     * Public Webhook: Generic Website / Landing Page / Zapier / Make lead ingestion.
     */
    public function genericWebhookReceive(Request $request): JsonResponse
    {
        $adSource = AdLeadSource::where('provider', 'generic_webhook')->first();
        if (!$adSource || !$adSource->is_active) {
            return response()->json(['ok' => false, 'message' => 'Generic webhook source inactive.'], 403);
        }

        $incomingKey = (string) ($request->header('X-Webhook-Secret') ?: $request->input('webhook_secret', ''));
        if (!empty($adSource->webhook_secret) && !hash_equals((string) $adSource->webhook_secret, $incomingKey)) {
            return response()->json(['ok' => false, 'message' => 'Invalid webhook secret.'], 403);
        }

        $res = $this->adIngestionService->ingestNormalizedLead($adSource, $request->all());

        return response()->json([
            'ok' => $res['status'] === 'ingested',
            'status' => $res['status'],
            'lead_id' => $res['lead']?->id,
            'reason' => $res['reason'],
        ], $res['status'] === 'invalid' ? 422 : 200);
    }
}
