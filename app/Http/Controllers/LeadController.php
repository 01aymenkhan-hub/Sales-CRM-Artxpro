<?php

namespace App\Http\Controllers;

use App\Models\CallingBoardColumn;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\Service;
use App\Models\User;
use App\Services\AlreadyClientService;
use App\Services\AuditService;
use App\Services\DncService;
use App\Services\LeadOwnershipService;
use App\Services\NormalizationService;
use App\Services\NotificationService;
use App\Services\NotInterestedService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LeadController extends Controller
{
    public function __construct(
        protected DncService $dncService,
        protected AlreadyClientService $alreadyClientService,
        protected NotInterestedService $notInterestedService,
        protected LeadOwnershipService $ownershipService,
        protected NotificationService $notificationService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();
        $viewerTz = $user->timezone ?: 'Asia/Karachi';

        $baseQuery = Lead::query();

        if ($user->isSalesPerson()) {
            $baseQuery->where(function ($q) use ($user) {
                $q->where('assigned_sales_person_id', $user->id)
                  ->orWhere('assigned_booker_id', $user->id);
            });
        }

        $categories = (clone $baseQuery)
            ->whereNotNull('industry')
            ->whereRaw("TRIM(industry) != ''")
            ->distinct()
            ->orderBy('industry')
            ->pluck('industry');

        $sources = (clone $baseQuery)
            ->whereNotNull('source_of_lead')
            ->whereRaw("TRIM(source_of_lead) != ''")
            ->distinct()
            ->orderBy('source_of_lead')
            ->pluck('source_of_lead');

        $query = (clone $baseQuery)->with(['assignedSalesPerson', 'service', 'callingColumn']);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'LIKE', "%{$search}%")
                  ->orWhere('phone', 'LIKE', "%{$search}%")
                  ->orWhere('client_name', 'LIKE', "%{$search}%")
                  ->orWhere('designation', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%")
                  ->orWhere('city', 'LIKE', "%{$search}%")
                  ->orWhere('location', 'LIKE', "%{$search}%")
                  ->orWhere('industry', 'LIKE', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('source')) {
            $query->where('source_of_lead', trim((string) $request->input('source')));
        }

        if ($request->filled('client_type') && in_array($request->input('client_type'), ['new_client', 'existing_client'], true)) {
            $query->where('client_type', $request->input('client_type'));
        }

        if ($request->filled('category')) {
            $query->where('industry', trim((string) $request->input('category')));
        }

        if ($request->filled('date')) {
            try {
                $dateInput = trim((string) $request->input('date'));
                $dayStartUtc = Carbon::createFromFormat('Y-m-d', $dateInput, $viewerTz)->startOfDay()->setTimezone('UTC');
                $dayEndUtc = Carbon::createFromFormat('Y-m-d', $dateInput, $viewerTz)->endOfDay()->setTimezone('UTC');
                $query->whereBetween('created_at', [$dayStartUtc, $dayEndUtc]);
            } catch (\Throwable $e) {
            }
        }

        if ($user->isAdmin() && $request->filled('sales_person_id')) {
            $spId = (int) $request->input('sales_person_id');
            $query->where(fn($q) => $q->where('assigned_sales_person_id', $spId)->orWhere('assigned_booker_id', $spId));
        }

        $sortBy = $request->input('sort_by');
        $sortColumnMap = [
            'area' => 'location',
            'city' => 'city',
            'country' => 'country',
            'industry' => 'industry',
            'source' => 'source_of_lead',
        ];

        if (is_string($sortBy) && isset($sortColumnMap[$sortBy])) {
            $col = $sortColumnMap[$sortBy];
            $query->orderByRaw("CASE WHEN {$col} IS NULL OR TRIM({$col}) = '' THEN 1 ELSE 0 END ASC")
                  ->orderByRaw("LOWER({$col}) ASC")
                  ->orderBy('created_at', 'desc');
        } else {
            $query->orderBy('created_at', 'desc');
        }

        $leads = $query->paginate(15)->withQueryString();

        $salesPersons = $user->isAdmin()
            ? User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->orderBy('name')->get()
            : collect();
        $stages = PipelineStage::orderBy('sort_order')->get();

        return view('leads.index', compact('leads', 'salesPersons', 'stages', 'categories', 'sources'));
    }

    public function create(): View
    {
        $user = Auth::user();
        $salesPersons = $user->isAdmin()
            ? User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->where('status', 'active')->orderBy('name')->get()
            : collect();
        $services = Service::where('is_active', true)->orderBy('name')->get();
        $leadSources = Lead::LEAD_SOURCES;

        return view('leads.create', compact('salesPersons', 'services', 'leadSources'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'client_name' => ['required', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:120'],
            'birthday' => ['nullable', 'date'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'industry' => ['nullable', 'string', 'max:100'],
            'source_of_lead' => ['nullable', 'string', 'max:100'],
            'service_id' => ['nullable', 'exists:services,id'],
            'notes' => ['nullable', 'string'],
            'assigned_sales_person_id' => ['nullable', 'exists:users,id'],
        ], [
            'business_name.required' => 'Company Name is compulsory.',
            'phone.required' => 'Contact Number is compulsory.',
            'client_name.required' => 'Lead Name (person spoken with) is compulsory.',
        ]);

        $phoneNorm = NormalizationService::normalizePhone($validated['phone']);
        $domain = NormalizationService::extractDomain($validated['website'] ?? null);

        // 1. DNC Check
        $dncMatch = $this->dncService->findDncMatch($phoneNorm, $validated['email'] ?? null, $domain);
        if ($dncMatch) {
            return back()->withInput()->withErrors([
                'phone' => 'Blocked: This contact is in the Global Do Not Call (DNC) Registry. Reason: ' . $dncMatch->reason,
            ]);
        }

        // 2. Already Client Check (Strict owner-only cross-sell!)
        $alreadyMatch = $this->alreadyClientService->findAlreadyClientMatch($phoneNorm, $validated['email'] ?? null, $domain);
        if ($alreadyMatch) {
            if (!$alreadyMatch->isOwnedBy($user)) {
                $ownerName = $alreadyMatch->owner?->name ?? 'another Sales Person';
                return back()->withInput()->withErrors([
                    'phone' => "Blocked: {$alreadyMatch->business_name} is an Already Client owned exclusively by {$ownerName}. Only the owning Sales Person can approach them for another service.",
                ]);
            }

            return back()->withInput()->withErrors([
                'phone' => "This company is already your active client! Open Already Clients → {$alreadyMatch->business_name} and click '+ Approach for Another Service' to start a cross-sell opportunity.",
            ]);
        }

        // 3. Not Interested 2-month restriction check
        $niMatch = $this->notInterestedService->findActiveRestriction($phoneNorm, $validated['email'] ?? null);
        if ($niMatch) {
            $daysLeft = now()->diffInDays($niMatch->not_interested_expires_at, false);
            return back()->withInput()->withErrors([
                'phone' => "Blocked: Client marked 'Not Interested'. Contact is prohibited until {$niMatch->not_interested_expires_at->toFormattedDateString()} ({$daysLeft} days remaining).",
            ]);
        }

        // 4. Duplicate & Active Ownership Check
        $existingOwner = $this->ownershipService->findExistingActiveOwner($phoneNorm, $validated['email'] ?? null);
        if ($existingOwner) {
            return back()->withInput()->withErrors([
                'phone' => "Duplicate: This phone/email is already actively owned by {$existingOwner->name}.",
            ]);
        }

        $existingPhoneLead = $this->ownershipService->findLeadByAnyPhone($phoneNorm);
        if ($existingPhoneLead) {
            return back()->withInput()->withErrors([
                'phone' => "Duplicate: This contact number is already saved on lead '{$existingPhoneLead->business_name}' in the CRM.",
            ]);
        }

        $owner = $user->isSalesPerson()
            ? $user
            : (!empty($validated['assigned_sales_person_id']) ? User::with('role')->find($validated['assigned_sales_person_id']) : null);

        $sourceOfLead = !empty($validated['source_of_lead']) ? trim($validated['source_of_lead']) : 'Cold Outreach';

        $lead = DB::transaction(function () use ($validated, $phoneNorm, $domain, $owner, $user, $sourceOfLead) {
            $lead = Lead::create([
                'business_name' => trim($validated['business_name']),
                'phone' => trim($validated['phone']),
                'phone_normalized' => $phoneNorm,
                'client_name' => trim($validated['client_name']),
                'designation' => !empty($validated['designation']) ? trim($validated['designation']) : null,
                'birthday' => !empty($validated['birthday']) ? $validated['birthday'] : null,
                'email' => !empty($validated['email']) ? strtolower(trim($validated['email'])) : null,
                'website' => $validated['website'] ?? null,
                'website_domain' => $domain ?: null,
                'country' => $validated['country'] ?? 'Pakistan',
                'city' => $validated['city'] ?? null,
                'location' => $validated['location'] ?? null,
                'industry' => $validated['industry'] ?? null,
                'lead_source' => $sourceOfLead,
                'source_of_lead' => $sourceOfLead,
                'source_of_person' => $user->isAdmin() ? 'Sales Head' : 'Myself',
                'service_id' => $validated['service_id'] ?? null,
                'client_type' => Lead::CLIENT_TYPE_NEW,
                'lead_pool_status' => $owner ? 'assigned' : 'unassigned',
                'notes' => $validated['notes'] ?? null,
                'status' => 'new',
            ]);

            if ($owner) {
                $this->ownershipService->assignOwnership($lead, $owner, 'manual_create', $user);
            }

            AuditService::log('lead_created', $lead, null, [
                'business_name' => $lead->business_name,
                'client_name' => $lead->client_name,
                'phone' => $lead->phone,
                'source' => $sourceOfLead,
                'assigned_sales_person' => $owner?->name ?? 'Unassigned Pool',
            ], $user);

            return $lead;
        });

        if ($owner && $owner->id !== $user->id) {
            $this->notificationService->notifyLeadAssigned($lead, $owner, $user, 'Sales Person');
        }

        return redirect()->route('leads.show', $lead->id)->with('success', 'Lead created successfully.');
    }

    public function show(Lead $lead): View
    {
        $user = Auth::user();
        if (!$user->canAccessLead($lead)) {
            abort(403, 'Unauthorized access to this lead record.');
        }

        $lead->load([
            'assignedSalesPerson',
            'service',
            'callingColumn',
            'additionalPhones',
            'ownershipHistories.user',
            'contactActivities.user',
            'meetings.salesPerson',
            'meetings.closer',
            'meetings.salesHead',
            'meetings.invitees',
            'followUps.assignedUser',
            'dealClosureRequests.salesPerson',
            'dealClosureRequests.service',
            'documents.uploadedByUser',
            'dncRecord',
            'alreadyClientRecord',
            'alreadyClient',
        ]);

        return view('leads.show', compact('lead'));
    }

    public function edit(Lead $lead): View
    {
        $user = Auth::user();
        if (!$user->canAccessLead($lead)) {
            abort(403, 'Unauthorized access to edit this lead.');
        }

        $salesPersons = $user->isAdmin()
            ? User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->where('status', 'active')->orderBy('name')->get()
            : collect();
        $services = Service::where('is_active', true)->orderBy('name')->get();
        $leadSources = Lead::LEAD_SOURCES;

        return view('leads.edit', compact('lead', 'salesPersons', 'services', 'leadSources'));
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canAccessLead($lead)) {
            abort(403, 'Unauthorized access to update this lead.');
        }

        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'client_name' => ['required', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:120'],
            'birthday' => ['nullable', 'date'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'industry' => ['nullable', 'string', 'max:100'],
            'source_of_lead' => ['nullable', 'string', 'max:100'],
            'service_id' => ['nullable', 'exists:services,id'],
            'notes' => ['nullable', 'string'],
            'assigned_sales_person_id' => ['nullable', 'exists:users,id'],
        ]);

        $oldValues = $lead->only(['business_name', 'client_name', 'phone', 'email', 'assigned_sales_person_id']);

        $newPhoneNorm = NormalizationService::normalizePhone($validated['phone']);
        $newEmail = !empty($validated['email']) ? strtolower(trim($validated['email'])) : null;
        $newDomain = NormalizationService::extractDomain($validated['website'] ?? null);

        $contactChanged = ($newPhoneNorm !== $lead->phone_normalized)
            || ($newEmail !== $lead->email)
            || ($newDomain !== $lead->website_domain);

        if ($contactChanged) {
            $dncMatch = $this->dncService->findDncMatch($newPhoneNorm, $newEmail, $validated['website'] ?? null);
            if ($dncMatch && (int) ($dncMatch->lead_id ?? 0) !== (int) $lead->id) {
                return back()->withInput()->withErrors([
                    'phone' => 'Blocked: This contact matches the Global DNC Registry. Reason: ' . $dncMatch->reason,
                ]);
            }

            if (!$lead->isExistingClientOpportunity()) {
                $alreadyMatch = $this->alreadyClientService->findAlreadyClientMatch($newPhoneNorm, $newEmail, $validated['website'] ?? null);
                if ($alreadyMatch && (int) ($alreadyMatch->lead_id ?? 0) !== (int) $lead->id) {
                    return back()->withInput()->withErrors([
                        'phone' => 'Blocked: This contact belongs to an existing Already Client.',
                    ]);
                }
            }

            $niMatch = $this->notInterestedService->findActiveRestriction($newPhoneNorm, $newEmail);
            if ($niMatch && (int) $niMatch->id !== (int) $lead->id) {
                return back()->withInput()->withErrors([
                    'phone' => "Blocked: This contact is under a 2-month 'Not Interested' restriction until {$niMatch->not_interested_expires_at->toFormattedDateString()}.",
                ]);
            }
        }

        $lead->business_name = trim($validated['business_name']);
        $lead->phone = trim($validated['phone']);
        $lead->phone_normalized = $newPhoneNorm;
        $lead->client_name = trim($validated['client_name']);
        $lead->designation = !empty($validated['designation']) ? trim($validated['designation']) : null;
        $lead->birthday = !empty($validated['birthday']) ? $validated['birthday'] : null;
        $lead->email = $newEmail;
        $lead->website = $validated['website'] ?? null;
        $lead->website_domain = $newDomain ?: null;
        $lead->country = $validated['country'] ?? null;
        $lead->city = $validated['city'] ?? null;
        $lead->location = $validated['location'] ?? null;
        $lead->industry = $validated['industry'] ?? null;
        if (!empty($validated['source_of_lead'])) {
            $lead->source_of_lead = trim($validated['source_of_lead']);
            $lead->lead_source = trim($validated['source_of_lead']);
        }
        $lead->service_id = $validated['service_id'] ?? $lead->service_id;
        $lead->notes = $validated['notes'] ?? null;

        $newlyAssigned = null;
        if ($user->isAdmin() && $request->filled('assigned_sales_person_id')) {
            $newSpId = (int) $request->input('assigned_sales_person_id');
            if ((int) ($lead->assigned_sales_person_id ?: $lead->assigned_booker_id) !== $newSpId) {
                $newOwner = User::with('role')->find($newSpId);
                if ($newOwner && ($newOwner->isSalesPerson() || $newOwner->isAdmin())) {
                    $this->ownershipService->assignOwnership($lead, $newOwner, 'reassigned_by_sales_head', $user);
                    $lead->refresh();
                    $newlyAssigned = $newOwner;
                }
            }
        }

        $lead->save();

        if ($newlyAssigned) {
            $this->notificationService->notifyLeadAssigned($lead, $newlyAssigned, $user, 'Sales Person');
        }

        AuditService::log('lead_updated', $lead, $oldValues, $lead->only(array_keys($oldValues)), $user);

        return redirect()->route('leads.show', $lead->id)->with('success', 'Lead updated successfully.');
    }

    public function logActivity(Request $request, Lead $lead): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canAccessLead($lead)) {
            abort(403);
        }

        $validated = $request->validate([
            'activity_type' => ['required', 'in:call,email,note,status_change,whatsapp,other'],
            'outcome' => ['nullable', 'string', 'max:100'],
            'notes' => ['required', 'string'],
        ]);

        $lead->contactActivities()->create([
            'user_id' => $user->id,
            'activity_type' => $validated['activity_type'],
            'outcome' => $validated['outcome'] ?? null,
            'notes' => $validated['notes'],
            'contact_date' => now(),
        ]);

        $lead->update(['last_contact_date' => now()]);

        AuditService::log('lead_contact_activity_logged', $lead, null, [
            'business_name' => $lead->business_name,
            'activity_type' => $validated['activity_type'],
            'outcome' => $validated['outcome'] ?? null,
        ], $user);

        return back()->with('success', 'Activity recorded successfully.');
    }

    public function completeFollowUp(Request $request, FollowUp $followUp): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin() && (int) $followUp->assigned_to !== (int) $user->id) {
            abort(403, 'You can only complete follow-up tasks assigned to you.');
        }

        if ($followUp->status !== 'completed') {
            $followUp->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            AuditService::log('followup_completed', $followUp, ['status' => 'pending'], [
                'status' => 'completed',
                'completed_by' => $user->name,
                'lead_id' => $followUp->lead_id,
            ], $user);
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Follow-up marked completed.']);
        }

        return back()->with('success', 'Follow-up marked as completed.');
    }

    public function updateStatus(Request $request, Lead $lead): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canAccessLead($lead)) {
            abort(403);
        }

        if (!$user->isAdmin() && in_array($lead->status, ['dnc', 'deal_won'], true)) {
            abort(403, 'This lead is locked in a terminal status and cannot be modified directly.');
        }

        $allowedStatuses = [
            'new', 'contacted', 'meeting_scheduled', 'meeting_completed', 'interested',
            'follow_up_required', 'demo_requested', 'demo_scheduled', 'proposal_requested',
            'proposal_sent', 'negotiation', 'deal_lost', 'not_interested',
        ];

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', $allowedStatuses)],
            'notes' => ['nullable', 'string'],
        ], [
            'status.in' => 'Invalid status. Deals are closed as Won ONLY when the Client Payment Receipt is attached on a submitted Deal.',
        ]);

        $newStatus = $validated['status'];

        if ($newStatus === 'not_interested') {
            $this->notInterestedService->markNotInterested($lead, $user, $validated['notes'] ?? 'Status updated to Not Interested');
            $niCol = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_NOT_INTERESTED);
            if ($niCol && !$lead->isInBookMeetingColumn()) {
                $lead->update([
                    'calling_column_id' => $niCol->id,
                    'calling_status_updated_at' => now(),
                ]);
            }
            return back()->with('success', 'Lead marked Not Interested. 2-month contact restriction is now active.');
        }

        $oldStatus = $lead->status;
        $isLockedInBookMeeting = $lead->isInBookMeetingColumn();

        DB::transaction(function () use ($lead, $user, $oldStatus, $newStatus, $validated, $isLockedInBookMeeting) {
            $updates = ['status' => $newStatus];
            $columnKeyMap = [
                'interested' => CallingBoardColumn::SYSTEM_INTERESTED,
                'proposal_sent' => CallingBoardColumn::SYSTEM_SEND_PROPOSAL,
            ];
            if (!$isLockedInBookMeeting && isset($columnKeyMap[$newStatus])) {
                $col = CallingBoardColumn::findBySystemKey($columnKeyMap[$newStatus]);
                if ($col) {
                    $updates['calling_column_id'] = $col->id;
                    $updates['calling_status_updated_at'] = now();
                }
            }
            $lead->update($updates);

            $lead->contactActivities()->create([
                'user_id' => $user->id,
                'activity_type' => 'status_change',
                'outcome' => $newStatus,
                'notes' => $validated['notes'] ?? ('Status updated to ' . ucfirst(str_replace('_', ' ', $newStatus))),
                'contact_date' => now(),
            ]);

            AuditService::log('lead_status_updated', $lead, ['status' => $oldStatus], [
                'business_name' => $lead->business_name,
                'status' => $newStatus,
                'notes' => $validated['notes'] ?? null,
            ], $user);
        });

        $this->notificationService->notifyLeadStatusChanged($lead, $oldStatus, $newStatus, $user);

        return back()->with('success', 'Status updated successfully.');
    }
}
