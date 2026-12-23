<?php

namespace App\Http\Controllers;

use App\Models\DealClosureRequest;
use App\Models\DealClosureVersion;
use App\Models\Document;
use App\Models\Lead;
use App\Models\User;
use App\Services\AchievementService;
use App\Services\AlreadyClientService;
use App\Services\AuditService;
use App\Services\ClickUpService;
use App\Services\NotificationService;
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
        protected ClickUpService $clickUpService,
        protected AchievementService $achievementService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();

        $query = DealClosureRequest::with(['lead', 'closer', 'adminReviewedByUser']);

        if ($user->isCloser()) {
            $query->where('closer_id', $user->id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $deals = $query->orderBy('created_at', 'desc')->paginate(15)->withQueryString();

        return view('deals.index', compact('deals'));
    }

    public function create(Request $request): View
    {
        $user = Auth::user();
        if (!$user->isCloser() && !$user->isAdmin()) {
            abort(403, 'Only Closers or Admin can create Deal Closure Requests.');
        }

        $lead = null;
        if ($request->filled('lead_id')) {
            $lead = Lead::findOrFail($request->input('lead_id'));
            if (!$user->canAccessLead($lead)) {
                abort(403);
            }
        }

        $leads = $user->isCloser()
            ? Lead::where('assigned_closer_id', $user->id)->whereNotIn('status', ['deal_won', 'dnc', 'not_interested'])->get()
            : Lead::whereNotIn('status', ['deal_won', 'dnc', 'not_interested'])->get();

        return view('deals.create', compact('lead', 'leads'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isCloser() && !$user->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'lead_id' => ['required', 'exists:leads,id'],
            'deal_title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'services_sold' => ['required', 'string'],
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
            'documents.*' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,png,jpg,jpeg,zip', 'max:20480'],
        ]);

        $lead = Lead::findOrFail($validated['lead_id']);
        if (!$user->canAccessLead($lead)) {
            abort(403);
        }

        if ($lead->isDnc() || $lead->status === 'dnc') {
            return back()->withInput()->withErrors(['lead_id' => 'Cannot submit deal closure: Client is in the Global DNC Registry.']);
        }
        if ($lead->isAlreadyClient() || $lead->status === 'deal_won') {
            return back()->withInput()->withErrors(['lead_id' => 'Cannot submit deal closure: This lead already has an approved Deal Won record.']);
        }
        if ($lead->isUnderNotInterestedRestriction()) {
            return back()->withInput()->withErrors(['lead_id' => 'Cannot submit deal closure: Client is currently under a Not Interested restriction.']);
        }
        if (DealClosureRequest::where('lead_id', $lead->id)->whereIn('status', ['pending_admin', 'resubmitted', 'admin_approved'])->exists()) {
            return back()->withInput()->withErrors(['lead_id' => 'A pending or approved Deal Closure Request already exists for this lead.']);
        }

        $pricingBreakdown = [];
        if (!empty($validated['items'])) {
            foreach ($validated['items'] as $item) {
                if (!empty($item['name']) && !empty($item['price'])) {
                    $qty = (float)($item['qty'] ?? 1);
                    $price = (float)$item['price'];
                    $pricingBreakdown[] = [
                        'item' => $item['name'],
                        'quantity' => $qty,
                        'unit_price' => $price,
                        'total' => $qty * $price,
                    ];
                }
            }
        }

        $deal = DB::transaction(function () use ($validated, $lead, $user, $pricingBreakdown, $request) {
            $deal = DealClosureRequest::create([
                'lead_id' => $lead->id,
                'closer_id' => $user->isCloser() ? $user->id : ($lead->assigned_closer_id ?? $user->id),
                'deal_title' => $validated['deal_title'],
                'description' => $validated['description'] ?? null,
                'services_sold' => $validated['services_sold'],
                'deal_amount' => $validated['deal_amount'],
                'currency' => strtoupper($validated['currency']),
                'pricing_breakdown' => $pricingBreakdown,
                'payment_terms' => $validated['payment_terms'],
                'expected_start_date' => $validated['expected_start_date'] ?? null,
                'project_timeline' => $validated['project_timeline'] ?? null,
                'additional_notes' => $validated['additional_notes'] ?? null,
                'status' => 'pending_admin',
                'current_version' => 1,
            ]);

            // Create initial Version 1 snapshot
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
                'status_at_version' => 'pending_admin',
            ]);

            // Update lead status to closure_pending to protect from other Bookers claiming
            $lead->update(['status' => 'closure_pending']);

            // Upload supporting documents securely outside MySQL
            if ($request->hasFile('documents')) {
                foreach ($request->file('documents') as $file) {
                    $originalName = $file->getClientOriginalName();
                    $ext = $file->getClientOriginalExtension();
                    $mime = $file->getMimeType();
                    $size = $file->getSize();
                    $storedPath = $file->store('deal_documents/' . $deal->id);

                    Document::create([
                        'lead_id' => $lead->id,
                        'deal_closure_request_id' => $deal->id,
                        'uploaded_by' => $user->id,
                        'file_name' => basename($storedPath),
                        'original_name' => $originalName,
                        'file_path' => $storedPath,
                        'file_size_bytes' => $size,
                        'mime_type' => $mime,
                        'file_extension' => strtolower($ext),
                        'category' => 'contract',
                    ]);
                }
            }

            AuditService::log('deal_closure_submitted', $deal, null, [
                'deal_title' => $deal->deal_title,
                'amount' => $deal->deal_amount,
                'closer' => $user->name,
            ], $user);

            return $deal;
        });

        // Notify Admins & Queue ClickUp Review Task
        $this->notificationService->notifyDealStatus($deal, 'submitted');
        $this->clickUpService->dispatchEvent('deal_closure_submitted', $deal);

        return redirect()->route('deals.show', $deal->id)->with('success', 'Deal closure request submitted to Admin for review.');
    }

    public function show(DealClosureRequest $deal): View
    {
        $user = Auth::user();
        if ($user->isCloser() && $deal->closer_id !== $user->id) {
            abort(403);
        }

        $deal->load(['lead', 'closer', 'adminReviewedByUser', 'versions.submittedByUser', 'documents.uploadedByUser', 'alreadyClient']);

        return view('deals.show', compact('deal'));
    }

    /**
     * Admin Review: Approve or Return with Questions
     */
    public function review(Request $request, DealClosureRequest $deal): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            abort(403, 'Only Admin / Sales Head can review and approve deal closure requests.');
        }

        $validated = $request->validate([
            'action' => ['required', 'in:approve,return'],
            'admin_notes' => ['required', 'string', 'min:5'],
        ]);

        if (!in_array($deal->status, ['pending_admin', 'resubmitted'], true)) {
            return redirect()->route('deals.show', $deal->id)
                ->withErrors(['action' => 'This deal closure request has already been finalized or returned and cannot be reviewed again in its current state.']);
        }

        if ($validated['action'] === 'approve') {
            $processed = DB::transaction(function () use ($deal, $user, $validated) {
                $lockedDeal = DealClosureRequest::whereKey($deal->id)->lockForUpdate()->firstOrFail();
                if (!in_array($lockedDeal->status, ['pending_admin', 'resubmitted'], true)) {
                    return false;
                }

                $lockedDeal->update([
                    'status' => 'admin_approved',
                    'admin_reviewed_by' => $user->id,
                    'admin_review_notes' => $validated['admin_notes'],
                    'admin_reviewed_at' => now(),
                ]);

                // Register client idempotently in Global Already Clients Registry!
                $this->alreadyClientService->registerFromApprovedDeal($lockedDeal, $user);

                AuditService::log('deal_approved', $lockedDeal, null, [
                    'approved_by' => $user->name,
                    'amount' => $lockedDeal->deal_amount,
                ], $user);

                return true;
            });

            if (!$processed) {
                return redirect()->route('deals.show', $deal->id)
                    ->withErrors(['action' => 'This deal closure request has already been processed.']);
            }

            $deal->refresh();

            // Notify Closer & Queue ClickUp Onboarding Task
            $this->notificationService->notifyDealStatus($deal, 'approved');
            $this->clickUpService->dispatchEvent('deal_approved', $deal);

            // Automatically evaluate Closer's verified achievements & Gamification progress
            if ($deal->closer) {
                app(\App\Services\GamificationService::class)->recordEvent(
                    $deal->closer,
                    'deal_won',
                    "deal_won:{$deal->id}",
                    "Admin-approved deal won: {$deal->deal_title} ({$deal->currency} " . number_format((float) $deal->deal_amount, 0) . ")",
                    [
                        'subject_type' => DealClosureRequest::class,
                        'subject_id' => $deal->id,
                        'lead_id' => $deal->lead_id,
                        'metadata' => ['amount' => (float) $deal->deal_amount, 'currency' => $deal->currency],
                    ]
                );
                $this->achievementService->evaluateUser($deal->closer);
            }

            return redirect()->route('deals.show', $deal->id)->with('success', 'Deal closure approved! The client has entered the Global Already Clients Registry.');
        } else {
            // Return to Closer with questions
            $processed = DB::transaction(function () use ($deal, $user, $validated) {
                $lockedDeal = DealClosureRequest::whereKey($deal->id)->lockForUpdate()->firstOrFail();
                if (!in_array($lockedDeal->status, ['pending_admin', 'resubmitted'], true)) {
                    return false;
                }

                $lockedDeal->update([
                    'status' => 'admin_returned',
                    'admin_reviewed_by' => $user->id,
                    'admin_review_notes' => $validated['admin_notes'],
                    'admin_reviewed_at' => now(),
                ]);

                // Record Admin's question in current version snapshot
                $latestVersion = $lockedDeal->versions()->first();
                if ($latestVersion) {
                    $latestVersion->update([
                        'admin_question' => $validated['admin_notes'],
                        'status_at_version' => 'admin_returned',
                    ]);
                }

                AuditService::log('deal_returned', $lockedDeal, null, [
                    'returned_by' => $user->name,
                    'notes' => $validated['admin_notes'],
                ], $user);

                return true;
            });

            if (!$processed) {
                return redirect()->route('deals.show', $deal->id)
                    ->withErrors(['action' => 'This deal closure request has already been processed.']);
            }

            $deal->refresh();
            $this->notificationService->notifyDealStatus($deal, 'returned', $validated['admin_notes']);

            return redirect()->route('deals.show', $deal->id)->with('info', 'Deal request returned to Closer with questions.');
        }
    }

    /**
     * Closer responds to Admin questions and resubmits Deal Closure Request (ONLY when status === 'admin_returned')
     */
    public function resubmit(Request $request, DealClosureRequest $deal): RedirectResponse
    {
        $user = Auth::user();
        if ((int) $deal->closer_id !== (int) $user->id && !$user->isAdmin()) {
            abort(403);
        }

        if ($deal->status !== 'admin_returned') {
            return redirect()->route('deals.show', $deal->id)
                ->withErrors(['closer_response' => 'Only deals returned by Admin with questions can be edited and resubmitted.']);
        }

        $validated = $request->validate([
            'closer_response' => ['required', 'string', 'min:5'],
            'deal_amount' => ['required', 'numeric', 'min:1'],
            'services_sold' => ['required', 'string'],
            'payment_terms' => ['required', 'string'],
            'additional_notes' => ['nullable', 'string'],
        ]);

        $resubmitted = DB::transaction(function () use ($deal, $validated, $user) {
            $lockedDeal = DealClosureRequest::whereKey($deal->id)->lockForUpdate()->firstOrFail();
            if ($lockedDeal->status !== 'admin_returned') {
                return false;
            }

            $newVersionNumber = $lockedDeal->current_version + 1;

            $lockedDeal->update([
                'deal_amount' => $validated['deal_amount'],
                'services_sold' => $validated['services_sold'],
                'payment_terms' => $validated['payment_terms'],
                'additional_notes' => $validated['additional_notes'] ?? $lockedDeal->additional_notes,
                'status' => 'resubmitted',
                'current_version' => $newVersionNumber,
            ]);

            DealClosureVersion::create([
                'deal_closure_request_id' => $lockedDeal->id,
                'version_number' => $newVersionNumber,
                'submitted_by' => $user->id,
                'deal_amount' => $lockedDeal->deal_amount,
                'currency' => $lockedDeal->currency,
                'pricing_breakdown' => $lockedDeal->pricing_breakdown,
                'services_sold' => $lockedDeal->services_sold,
                'payment_terms' => $lockedDeal->payment_terms,
                'notes' => $lockedDeal->additional_notes,
                'closer_response' => $validated['closer_response'],
                'status_at_version' => 'resubmitted',
            ]);

            AuditService::log('deal_resubmitted', $lockedDeal, null, [
                'version' => $newVersionNumber,
                'closer' => $user->name,
                'response' => $validated['closer_response'],
            ], $user);

            return true;
        });

        if (!$resubmitted) {
            return redirect()->route('deals.show', $deal->id)
                ->withErrors(['closer_response' => 'This deal can no longer be resubmitted.']);
        }

        $deal->refresh();
        $this->notificationService->notifyDealStatus($deal, 'submitted');

        return redirect()->route('deals.show', $deal->id)->with('success', 'Deal closure request resubmitted to Admin.');
    }
}
