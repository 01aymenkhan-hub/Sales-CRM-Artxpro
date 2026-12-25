<?php

namespace App\Http\Controllers;

use App\Models\DealClosureRequest;
use App\Models\DealClosureVersion;
use App\Models\Document;
use App\Models\Lead;
use App\Models\Service;
use App\Models\SystemSetting;
use App\Services\AchievementService;
use App\Services\AlreadyClientService;
use App\Services\AuditService;
use App\Services\NotificationService;
use App\Services\SlackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DealClosureController extends Controller
{
    public function __construct(
        protected AlreadyClientService $alreadyClientService,
        protected NotificationService $notificationService,
        protected AchievementService $achievementService,
        protected SlackService $slackService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();
        $currency = SystemSetting::get('default_currency', 'PKR');

        $query = DealClosureRequest::with(['lead', 'salesPerson', 'closer', 'service', 'paymentReceiptDocument', 'clientProject']);

        if ($user->isSalesPerson()) {
            $query->where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id));
        }

        if ($request->filled('status')) {
            if ($request->input('status') === 'won') {
                $query->won();
            } else {
                $query->where('status', $request->input('status'));
            }
        }

        if ($request->filled('client_type') && in_array($request->input('client_type'), ['new_client', 'existing_client'], true)) {
            $query->where('client_type', $request->input('client_type'));
        }

        $deals = $query->orderBy('created_at', 'desc')->paginate(15)->withQueryString();

        // Summary counters (New Client vs Existing Client revenue split!)
        $summaryBase = DealClosureRequest::query();
        if ($user->isSalesPerson()) {
            $summaryBase->where(fn($q) => $q->where('sales_person_id', $user->id)->orWhere('closer_id', $user->id));
        }
        $stats = [
            'awaiting_receipt' => (clone $summaryBase)->whereIn('status', ['awaiting_payment_receipt', 'pending_admin', 'resubmitted'])->count(),
            'won_count' => (clone $summaryBase)->won()->count(),
            'new_client_revenue' => (float) (clone $summaryBase)->won()->where('client_type', 'new_client')->sum('deal_amount'),
            'existing_client_revenue' => (float) (clone $summaryBase)->won()->where('client_type', 'existing_client')->sum('deal_amount'),
        ];

        return view('deals.index', compact('deals', 'stats', 'currency'));
    }

    public function create(Request $request): View
    {
        $user = Auth::user();

        $lead = null;
        if ($request->filled('lead_id')) {
            $lead = Lead::with('service')->findOrFail($request->input('lead_id'));
            if (!$user->canAccessLead($lead)) {
                abort(403);
            }
        }

        $leads = $user->isSalesPerson()
            ? Lead::where(fn($q) => $q->where('assigned_sales_person_id', $user->id)->orWhere('assigned_booker_id', $user->id))
                ->whereNotIn('status', ['deal_won', 'dnc', 'not_interested'])
                ->orderBy('business_name')
                ->get()
            : Lead::whereNotIn('status', ['deal_won', 'dnc', 'not_interested'])->orderBy('business_name')->get();

        $services = Service::where('is_active', true)->orderBy('name')->get();
        $defaultCurrency = SystemSetting::get('default_currency', 'PKR');

        return view('deals.create', compact('lead', 'leads', 'services', 'defaultCurrency'));
    }

    /**
     * Submit a Deal (after proposal/quotation/invoice is sent and accepted by client).
     * Status starts as `awaiting_payment_receipt` — Lead is NOT closed won until Client Payment Receipt is attached!
     */
    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'lead_id' => ['required', 'exists:leads,id'],
            'service_id' => ['nullable', 'exists:services,id'],
            'deal_title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'services_sold' => ['required', 'string'],
            'delivery_type' => ['required', 'in:project_milestone,recurring_retainer'],
            'retainer_cadence' => ['nullable', 'in:weekly,monthly'],
            'deal_amount' => ['required', 'numeric', 'min:1'],
            'currency' => ['required', 'string', 'size:3'],
            'payment_terms' => ['required', 'string'],
            'expected_start_date' => ['nullable', 'date'],
            'project_timeline' => ['nullable', 'string', 'max:255'],
            'additional_notes' => ['nullable', 'string'],
            'items' => ['nullable', 'array'],
            'items.*.name' => ['nullable', 'string'],
            'items.*.qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.price' => ['nullable', 'numeric', 'min:0'],
            'documents.*' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,png,jpg,jpeg,webp,zip', 'max:20480'],
        ]);

        $lead = Lead::findOrFail($validated['lead_id']);
        if (!$user->canAccessLead($lead)) {
            abort(403);
        }

        if ($lead->isDnc() || $lead->status === 'dnc') {
            return back()->withInput()->withErrors(['lead_id' => 'Cannot submit deal: Client is in Global DNC Registry.']);
        }
        if ($lead->status === 'deal_won') {
            return back()->withInput()->withErrors(['lead_id' => 'This lead opportunity is already closed and won. Open a new cross-sell opportunity from Already Clients for another service.']);
        }
        if ($lead->isUnderNotInterestedRestriction()) {
            return back()->withInput()->withErrors(['lead_id' => 'Cannot submit deal: Client is currently under a Not Interested hold.']);
        }

        $pricingBreakdown = [];
        foreach (($validated['items'] ?? []) as $item) {
            if (!empty($item['name']) && !empty($item['price'])) {
                $qty = (float) ($item['qty'] ?? 1);
                $price = (float) $item['price'];
                $pricingBreakdown[] = [
                    'item' => $item['name'],
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'total' => $qty * $price,
                ];
            }
        }

        $ownerId = $user->isSalesPerson() ? $user->id : ($lead->assigned_sales_person_id ?: $lead->assigned_booker_id ?: $user->id);
        $clientType = $lead->already_client_id || $lead->client_type === Lead::CLIENT_TYPE_EXISTING
            ? 'existing_client'
            : 'new_client';

        $deal = DB::transaction(function () use ($validated, $lead, $user, $ownerId, $clientType, $pricingBreakdown, $request) {
            $deal = DealClosureRequest::create([
                'lead_id' => $lead->id,
                'sales_person_id' => $ownerId,
                'closer_id' => $ownerId,
                'service_id' => $validated['service_id'] ?? $lead->service_id,
                'client_type' => $clientType,
                'already_client_id' => $lead->already_client_id,
                'deal_title' => $validated['deal_title'],
                'description' => $validated['description'] ?? null,
                'services_sold' => $validated['services_sold'],
                'delivery_type' => $validated['delivery_type'],
                'retainer_cadence' => $validated['delivery_type'] === 'recurring_retainer' ? ($validated['retainer_cadence'] ?: 'monthly') : null,
                'deal_amount' => $validated['deal_amount'],
                'currency' => strtoupper($validated['currency']),
                'pricing_breakdown' => $pricingBreakdown,
                'payment_terms' => $validated['payment_terms'],
                'expected_start_date' => $validated['expected_start_date'] ?? null,
                'project_timeline' => $validated['project_timeline'] ?? null,
                'additional_notes' => $validated['additional_notes'] ?? null,
                'status' => 'awaiting_payment_receipt',
                'current_version' => 1,
            ]);

            DealClosureVersion::create([
                'deal_closure_request_id' => $deal->id,
                'version_number' => 1,
                'submitted_by' => $user->id,
                'deal_amount' => $deal->deal_amount,
                'currency' => $deal->currency,
                'pricing_breakdown' => $pricingBreakdown,
                'services_sold' => $deal->services_sold,
                'payment_terms' => $deal->payment_terms,
                'notes' => $deal->additional_notes,
                'status_at_version' => 'awaiting_payment_receipt',
            ]);

            // Keep lead open as closure_pending — NOT deal_won until payment receipt is attached!
            $lead->update(['status' => 'closure_pending']);

            if ($request->hasFile('documents')) {
                foreach ($request->file('documents') as $file) {
                    $storedPath = $file->store('deal_documents/' . $deal->id);
                    $rawBytes = \Illuminate\Support\Facades\Storage::get($storedPath);
                    Document::create([
                        'lead_id' => $lead->id,
                        'deal_closure_request_id' => $deal->id,
                        'uploaded_by' => $user->id,
                        'file_name' => basename($storedPath),
                        'original_name' => $file->getClientOriginalName(),
                        'file_path' => $storedPath,
                        'file_size_bytes' => $file->getSize(),
                        'mime_type' => $file->getMimeType(),
                        'file_extension' => strtolower($file->getClientOriginalExtension()),
                        'category' => 'quotation',
                        'file_contents' => $rawBytes !== null ? base64_encode($rawBytes) : null,
                    ]);
                }
            }

            AuditService::log('deal_submitted_awaiting_receipt', $deal, null, [
                'deal_title' => $deal->deal_title,
                'amount' => $deal->deal_amount,
                'client_type' => $clientType,
                'submitted_by' => $user->name,
            ], $user);

            return $deal;
        });

        $this->notificationService->notifyDealStatus($deal, 'submitted');
        $this->slackService->notifyDealSubmitted($deal);

        return redirect()->route('deals.show', $deal->id)
            ->with('success', 'Deal submitted! Attach the Client Payment Receipt below once payment arrives to officially mark this deal Won.');
    }

    public function show(DealClosureRequest $deal): View
    {
        $user = Auth::user();
        $ownerId = $deal->sales_person_id ?: $deal->closer_id;
        if (!$user->isAdmin() && (int) $ownerId !== (int) $user->id) {
            abort(403);
        }

        $deal->load([
            'lead',
            'salesPerson',
            'closer',
            'service',
            'paymentReceiptDocument',
            'versions.submittedByUser',
            'documents.uploadedByUser',
            'alreadyClient',
            'clientProject',
        ]);

        return view('deals.show', compact('deal'));
    }

    /**
     * Attach Client Payment Receipt -> IMMEDIATELY closes deal as Won, registers/updates AlreadyClient,
     * auto-creates ClientProject, notifies Sales Head & Slack, and triggers Sales Person Congratulations Popup!
     */
    public function attachPaymentReceipt(Request $request, DealClosureRequest $deal): RedirectResponse
    {
        $user = Auth::user();
        $ownerId = $deal->sales_person_id ?: $deal->closer_id;
        if (!$user->isAdmin() && (int) $ownerId !== (int) $user->id) {
            abort(403, 'Only the owning Sales Person or Sales Head can upload the payment receipt.');
        }

        if ($deal->isWon()) {
            return redirect()->route('deals.show', $deal->id)->with('info', 'This deal is already closed and won.');
        }

        $validated = $request->validate([
            'payment_receipt' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15360'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'payment_received_at' => ['nullable', 'date'],
        ], [
            'payment_receipt.required' => 'Client Payment Receipt (PDF or Image) is required to close this deal as Won.',
        ]);

        $file = $request->file('payment_receipt');

        $result = DB::transaction(function () use ($deal, $user, $file, $validated) {
            $lockedDeal = DealClosureRequest::whereKey($deal->id)->lockForUpdate()->firstOrFail();
            if ($lockedDeal->isWon()) {
                return null;
            }

            $storedPath = $file->store('deal_receipts/' . $lockedDeal->id);
            $rawBytes = \Illuminate\Support\Facades\Storage::get($storedPath);
            $receiptDoc = Document::create([
                'lead_id' => $lockedDeal->lead_id,
                'deal_closure_request_id' => $lockedDeal->id,
                'uploaded_by' => $user->id,
                'file_name' => basename($storedPath),
                'original_name' => $file->getClientOriginalName(),
                'file_path' => $storedPath,
                'file_size_bytes' => $file->getSize(),
                'mime_type' => $file->getMimeType(),
                'file_extension' => strtolower($file->getClientOriginalExtension()),
                'category' => 'payment_receipt',
                'file_contents' => $rawBytes !== null ? base64_encode($rawBytes) : null,
            ]);

            $lockedDeal->update([
                'status' => 'deal_won',
                'payment_receipt_document_id' => $receiptDoc->id,
                'payment_reference' => !empty($validated['payment_reference']) ? trim($validated['payment_reference']) : null,
                'payment_received_at' => !empty($validated['payment_received_at']) ? $validated['payment_received_at'] : now(),
                'won_at' => now(),
                'admin_reviewed_by' => $user->isAdmin() ? $user->id : $lockedDeal->admin_reviewed_by,
                'admin_reviewed_at' => now(),
            ]);

            $registered = $this->alreadyClientService->registerOrUpdateFromWonDeal($lockedDeal->fresh(['lead', 'service']), $user);

            AuditService::log('deal_won_payment_receipt_attached', $lockedDeal, null, [
                'receipt_file' => $receiptDoc->original_name,
                'payment_reference' => $lockedDeal->payment_reference,
                'amount' => $lockedDeal->deal_amount,
                'client_type' => $lockedDeal->client_type,
                'already_client_id' => $registered['already_client']->id,
                'project_id' => $registered['project']->id,
            ], $user);

            return $registered;
        });

        if (!$result) {
            return redirect()->route('deals.show', $deal->id)->with('info', 'This deal was already marked Won.');
        }

        $deal->refresh()->load(['lead', 'salesPerson', 'closer', 'service', 'clientProject']);
        $this->notificationService->notifyDealStatus($deal, 'won');
        $this->slackService->notifyDealWon($deal);

        $owner = $deal->salesPerson ?? $deal->closer;
        if ($owner) {
            $this->achievementService->evaluateUser($owner);
        }

        return redirect()->route('deals.show', $deal->id)
            ->with('success', 'Payment receipt verified! Deal is officially WON and the Client Project workspace is live.')
            ->with('deal_won_congrats', [
                'business_name' => $deal->lead?->business_name,
                'deal_title' => $deal->deal_title,
                'amount' => $deal->currency . ' ' . number_format((float) $deal->deal_amount, 0),
                'client_type_label' => $deal->client_type === 'existing_client' ? 'Existing Client Upsell' : 'New Client Win',
                'project_url' => route('projects.show', $result['project']->id),
            ]);
    }

    /**
     * Sales Head optional notes / return for revision while awaiting payment receipt.
     */
    public function review(Request $request, DealClosureRequest $deal): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'action' => ['required', 'in:return'],
            'admin_notes' => ['required', 'string', 'min:3'],
        ]);

        if ($deal->isWon()) {
            return back()->withErrors(['action' => 'Won deals cannot be returned.']);
        }

        $deal->update([
            'status' => 'admin_returned',
            'admin_reviewed_by' => $user->id,
            'admin_review_notes' => $validated['admin_notes'],
            'admin_reviewed_at' => now(),
        ]);

        $this->notificationService->notifyDealStatus($deal, 'returned', $validated['admin_notes']);

        return redirect()->route('deals.show', $deal->id)->with('info', 'Revision notes sent to Sales Person.');
    }

    public function resubmit(Request $request, DealClosureRequest $deal): RedirectResponse
    {
        $user = Auth::user();
        $ownerId = $deal->sales_person_id ?: $deal->closer_id;
        if ((int) $ownerId !== (int) $user->id && !$user->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'closer_response' => ['required', 'string', 'min:3'],
            'deal_amount' => ['required', 'numeric', 'min:1'],
            'services_sold' => ['required', 'string'],
            'payment_terms' => ['required', 'string'],
            'additional_notes' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($deal, $validated, $user) {
            $newVersion = $deal->current_version + 1;
            $deal->update([
                'deal_amount' => $validated['deal_amount'],
                'services_sold' => $validated['services_sold'],
                'payment_terms' => $validated['payment_terms'],
                'additional_notes' => $validated['additional_notes'] ?? $deal->additional_notes,
                'status' => 'awaiting_payment_receipt',
                'current_version' => $newVersion,
            ]);

            DealClosureVersion::create([
                'deal_closure_request_id' => $deal->id,
                'version_number' => $newVersion,
                'submitted_by' => $user->id,
                'deal_amount' => $deal->deal_amount,
                'currency' => $deal->currency,
                'pricing_breakdown' => $deal->pricing_breakdown,
                'services_sold' => $deal->services_sold,
                'payment_terms' => $deal->payment_terms,
                'notes' => $deal->additional_notes,
                'closer_response' => $validated['closer_response'],
                'status_at_version' => 'awaiting_payment_receipt',
            ]);
        });

        return redirect()->route('deals.show', $deal->id)->with('success', 'Deal updated. Attach the Client Payment Receipt once payment is confirmed.');
    }
}
