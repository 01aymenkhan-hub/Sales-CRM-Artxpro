<?php

namespace App\Http\Controllers;

use App\Models\CallingBoardColumn;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\AlreadyClientService;
use App\Services\AuditService;
use App\Services\ClickUpService;
use App\Services\DncService;
use App\Services\LeadOwnershipService;
use App\Services\NormalizationService;
use App\Services\NotificationService;
use App\Services\NotInterestedService;
use Carbon\Carbon;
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
        protected ClickUpService $clickUpService,
        protected NotificationService $notificationService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();
        $viewerTz = $user->timezone ?: config('app.timezone', 'UTC');

        $baseQuery = Lead::query();

        // Role-based visibility
        if ($user->isBooker()) {
            $baseQuery->where('assigned_booker_id', $user->id);
        } elseif ($user->isCloser()) {
            $baseQuery->where('assigned_closer_id', $user->id);
        }

        // Dynamic Category filter values from actual Campaign/Category values in the scoped Lead List
        $categories = (clone $baseQuery)
            ->whereNotNull('industry')
            ->whereRaw("TRIM(industry) != ''")
            ->distinct()
            ->orderBy('industry')
            ->pluck('industry');

        $query = (clone $baseQuery)->with(['assignedBooker', 'assignedCloser', 'callingColumn']);

        // Search
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'LIKE', "%{$search}%")
                  ->orWhere('phone', 'LIKE', "%{$search}%")
                  ->orWhere('client_name', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%")
                  ->orWhere('city', 'LIKE', "%{$search}%")
                  ->orWhere('location', 'LIKE', "%{$search}%")
                  ->orWhere('industry', 'LIKE', "%{$search}%");
            });
        }

        // Filter by Status
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // Filter by Campaign/Category (industry)
        if ($request->filled('category')) {
            $query->where('industry', trim((string) $request->input('category')));
        }

        // Filter by Date Added (including import date) in viewer's timezone
        if ($request->filled('date')) {
            try {
                $dateInput = trim((string) $request->input('date'));
                $dayStartUtc = Carbon::createFromFormat('Y-m-d', $dateInput, $viewerTz)
                    ->startOfDay()
                    ->setTimezone(config('app.timezone', 'UTC'));
                $dayEndUtc = Carbon::createFromFormat('Y-m-d', $dateInput, $viewerTz)
                    ->endOfDay()
                    ->setTimezone(config('app.timezone', 'UTC'));
                $query->whereBetween('created_at', [$dayStartUtc, $dayEndUtc]);
            } catch (\Throwable $e) {
                // Ignore malformed date input gracefully
            }
        }

        // Filter by Booker (Admin only)
        if ($user->isAdmin() && $request->filled('booker_id')) {
            $query->where('assigned_booker_id', $request->input('booker_id'));
        }

        // Filter by Closer (Admin only)
        if ($user->isAdmin() && $request->filled('closer_id')) {
            $query->where('assigned_closer_id', $request->input('closer_id'));
        }

        // Sort By (Area -> location, City -> city, Country -> country, Industry -> industry)
        $sortBy = $request->input('sort_by');
        $sortColumnMap = [
            'area' => 'location',
            'city' => 'city',
            'country' => 'country',
            'industry' => 'industry',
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

        $bookers = $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'booker'))->get() : collect();
        $closers = $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'closer'))->get() : collect();
        $stages = PipelineStage::orderBy('sort_order')->get();

        return view('leads.index', compact('leads', 'bookers', 'closers', 'stages', 'categories'));
    }

    public function create(): View
    {
        $user = Auth::user();
        if ($user->isCloser()) {
            abort(403, 'Closers cannot create leads directly.');
        }

        $bookers = $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'booker'))->get() : collect();
        return view('leads.create', compact('bookers'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ($user->isCloser()) {
            abort(403, 'Closers cannot create leads directly.');
        }

        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'client_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'industry' => ['nullable', 'string', 'max:100'],
            'lead_source' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
            'assigned_booker_id' => ['nullable', 'exists:users,id'],
        ]);

        $phoneNorm = NormalizationService::normalizePhone($validated['phone']);
        $domain = NormalizationService::extractDomain($validated['website'] ?? null);

        // 1. Check DNC Registry (Global Priority)
        $dncMatch = $this->dncService->findDncMatch($phoneNorm, $validated['email'] ?? null, $domain);
        if ($dncMatch) {
            return back()->withInput()->withErrors([
                'phone' => 'Blocked: This record is in the Global Do Not Call (DNC) Registry. Reason: ' . $dncMatch->reason,
            ]);
        }

        // 2. Check Already Clients Registry
        $alreadyMatch = $this->alreadyClientService->findAlreadyClientMatch($phoneNorm, $validated['email'] ?? null, $domain);
        if ($alreadyMatch) {
            return back()->withInput()->withErrors([
                'phone' => 'Blocked: This company is already an active client in the CRM (Approved Deal: ' . $alreadyMatch->currency . ' ' . number_format($alreadyMatch->approved_deal_amount, 2) . ').',
            ]);
        }

        // 3. Check Not Interested restriction
        $niMatch = $this->notInterestedService->findActiveRestriction($phoneNorm, $validated['email'] ?? null);
        if ($niMatch) {
            $daysLeft = now()->diffInDays($niMatch->not_interested_expires_at, false);
            return back()->withInput()->withErrors([
                'phone' => "Blocked: Client marked 'Not Interested'. Contact is prohibited until {$niMatch->not_interested_expires_at->toFormattedDateString()} ({$daysLeft} days remaining).",
            ]);
        }

        // 4. Duplicate & Active Ownership Check (across primary AND secondary phone numbers)
        $existingOwner = $this->ownershipService->findExistingActiveOwner($phoneNorm, $validated['email'] ?? null);
        if ($existingOwner) {
            return back()->withInput()->withErrors([
                'phone' => "Duplicate: This phone/email is already actively owned by Booker {$existingOwner->name}.",
            ]);
        }

        $existingPhoneLead = $this->ownershipService->findLeadByAnyPhone($phoneNorm);
        if ($existingPhoneLead) {
            return back()->withInput()->withErrors([
                'phone' => "Duplicate: This phone number is already saved on lead '{$existingPhoneLead->business_name}' in the CRM.",
            ]);
        }

        // Determine Booker assignment (ensure assigned user is actually a Booker or Admin)
        $booker = $user->isBooker() ? $user : (!empty($validated['assigned_booker_id']) ? User::with('role')->find($validated['assigned_booker_id']) : null);
        if ($booker && !$booker->isBooker() && !$booker->isAdmin()) {
            return back()->withInput()->withErrors([
                'assigned_booker_id' => 'Assigned lead owner must be a Meeting Booker or Admin.',
            ]);
        }

        $lead = DB::transaction(function () use ($validated, $phoneNorm, $domain, $booker, $user) {
            $lead = Lead::create([
                'business_name' => $validated['business_name'],
                'phone' => $validated['phone'],
                'phone_normalized' => $phoneNorm,
                'client_name' => $validated['client_name'] ?? null,
                'email' => !empty($validated['email']) ? strtolower(trim($validated['email'])) : null,
                'website' => $validated['website'] ?? null,
                'website_domain' => $domain,
                'country' => $validated['country'] ?? null,
                'city' => $validated['city'] ?? null,
                'location' => $validated['location'] ?? null,
                'industry' => $validated['industry'] ?? null,
                'lead_source' => $validated['lead_source'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'status' => 'new',
            ]);

            if ($booker) {
                $this->ownershipService->assignOwnership($lead, $booker, 'manual_create');
            }

            AuditService::log('lead_created', $lead, null, [
                'business_name' => $lead->business_name,
                'phone' => $lead->phone,
                'assigned_booker' => $booker?->name,
            ], $user);

            return $lead;
        });

        app(\App\Services\GamificationService::class)->recordEvent(
            $user,
            'lead_created',
            "lead_created:{$lead->id}",
            "Added new lead: {$lead->business_name}",
            [
                'subject_type' => Lead::class,
                'subject_id' => $lead->id,
                'lead_id' => $lead->id,
            ]
        );

        if ($booker && $booker->id !== $user->id) {
            $this->notificationService->notifyLeadAssigned($lead, $booker, $user, 'Booker');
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
            'assignedBooker',
            'assignedCloser',
            'callingColumn',
            'additionalPhones',
            'ownershipHistories.user',
            'contactActivities.user',
            'meetings.closer',
            'meetings.salesHead',
            'meetings.bookedBy',
            'followUps.assignedUser',
            'dealClosureRequests.closer',
            'documents.uploadedByUser',
            'dncRecord',
            'alreadyClientRecord'
        ]);

        // Defense-in-depth: keep join URLs out of Booker-facing views & serialized objects
        $lead->meetings->each(function ($meeting) use ($user) {
            if (!$user->canJoinMeeting($meeting)) {
                $meeting->setAttribute('zoom_join_url', null);
                $meeting->setAttribute('zoom_start_url', null);
            }
        });

        $closers = User::whereHas('role', fn($q) => $q->where('name', 'closer'))
            ->where('status', 'active')
            ->get();

        return view('leads.show', compact('lead', 'closers'));
    }

    public function edit(Lead $lead): View
    {
        $user = Auth::user();
        if (!$user->canAccessLead($lead)) {
            abort(403, 'Unauthorized access to edit this lead.');
        }

        $bookers = $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'booker'))->get() : collect();
        $closers = $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'closer'))->get() : collect();

        return view('leads.edit', compact('lead', 'bookers', 'closers'));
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
            'client_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'industry' => ['nullable', 'string', 'max:100'],
            'lead_source' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
            'assigned_booker_id' => ['nullable', 'exists:users,id'],
            'assigned_closer_id' => ['nullable', 'exists:users,id'],
        ]);

        $oldValues = $lead->only(['business_name', 'phone', 'email', 'assigned_booker_id', 'assigned_closer_id']);

        $newPhoneNorm = NormalizationService::normalizePhone($validated['phone']);
        $newEmail = !empty($validated['email']) ? strtolower(trim($validated['email'])) : null;
        $newDomain = NormalizationService::extractDomain($validated['website'] ?? null);

        $contactChanged = ($newPhoneNorm !== $lead->phone_normalized)
            || ($newEmail !== $lead->email)
            || ($newDomain !== $lead->website_domain);

        if ($contactChanged) {
            // Re-enforce Global DNC, Already Clients, Not Interested, and Active Ownership protections on contact edit
            $dncMatch = $this->dncService->findDncMatch($newPhoneNorm, $newEmail, $validated['website'] ?? null);
            if ($dncMatch && (int) ($dncMatch->lead_id ?? 0) !== (int) $lead->id) {
                return back()->withInput()->withErrors([
                    'phone' => 'Blocked: This contact matches the Global Do Not Call (DNC) Registry. Reason: ' . $dncMatch->reason,
                ]);
            }

            $alreadyMatch = $this->alreadyClientService->findAlreadyClientMatch($newPhoneNorm, $newEmail, $validated['website'] ?? null);
            if ($alreadyMatch && (int) ($alreadyMatch->lead_id ?? 0) !== (int) $lead->id) {
                return back()->withInput()->withErrors([
                    'phone' => 'Blocked: This contact already belongs to an active CRM Client.',
                ]);
            }

            $niMatch = $this->notInterestedService->findActiveRestriction($newPhoneNorm, $newEmail);
            if ($niMatch && (int) $niMatch->id !== (int) $lead->id) {
                return back()->withInput()->withErrors([
                    'phone' => "Blocked: This contact is under a 2-month 'Not Interested' restriction until {$niMatch->not_interested_expires_at->toFormattedDateString()}.",
                ]);
            }

            $phoneVariants = NormalizationService::phoneMatchVariants($newPhoneNorm);
            $duplicate = Lead::with('assignedBooker')
                ->where('id', '!=', $lead->id)
                ->where(function ($q) use ($phoneVariants, $newEmail) {
                    if (!empty($phoneVariants)) {
                        $q->orWhereIn('phone_normalized', $phoneVariants)
                          ->orWhereHas('additionalPhones', fn($pq) => $pq->whereIn('phone_normalized', $phoneVariants));
                    }
                    if (!empty($newEmail)) {
                        $q->orWhere(function ($eq) use ($newEmail) {
                            $eq->where('email', $newEmail)->whereNotNull('assigned_booker_id');
                        });
                    }
                })
                ->first();

            if ($duplicate) {
                $ownerText = $duplicate->assignedBooker
                    ? 'Booker ' . $duplicate->assignedBooker->name
                    : "lead '{$duplicate->business_name}'";
                return back()->withInput()->withErrors([
                    'phone' => "Duplicate: This phone/email is already saved under {$ownerText}.",
                ]);
            }
        }

        $lead->business_name = $validated['business_name'];
        $lead->phone = $validated['phone'];
        $lead->phone_normalized = $newPhoneNorm;
        $lead->client_name = $validated['client_name'] ?? null;
        $lead->email = $newEmail;
        $lead->website = $validated['website'] ?? null;
        $lead->website_domain = $newDomain;
        $lead->country = $validated['country'] ?? null;
        $lead->city = $validated['city'] ?? null;
        $lead->location = $validated['location'] ?? null;
        $lead->industry = $validated['industry'] ?? null;
        $lead->lead_source = $validated['lead_source'] ?? null;
        $lead->notes = $validated['notes'] ?? null;

        $newlyAssignedBooker = null;
        $newlyAssignedCloser = null;

        if ($user->isAdmin()) {
            if ($request->filled('assigned_booker_id') && (int) $lead->assigned_booker_id !== (int) $request->input('assigned_booker_id')) {
                $newBooker = User::with('role')->find($request->input('assigned_booker_id'));
                if ($newBooker && ($newBooker->isBooker() || $newBooker->isAdmin())) {
                    $this->ownershipService->assignOwnership($lead, $newBooker, 'reassigned_by_admin');
                    $lead->refresh();
                    $newlyAssignedBooker = $newBooker;
                } else {
                    return back()->withInput()->withErrors(['assigned_booker_id' => 'Assigned lead owner must be a Meeting Booker or Admin.']);
                }
            }
            if ($request->filled('assigned_closer_id') && (int) $lead->assigned_closer_id !== (int) $request->input('assigned_closer_id')) {
                $newCloser = User::with('role')->find($request->input('assigned_closer_id'));
                if (!$newCloser || (!$newCloser->isCloser() && !$newCloser->isAdmin())) {
                    return back()->withInput()->withErrors(['assigned_closer_id' => 'Assigned Closer must have the Closer role.']);
                }
                $lead->assigned_closer_id = $newCloser->id;
                $newlyAssignedCloser = $newCloser;
            }
        }

        $lead->save();

        if ($newlyAssignedBooker) {
            $this->notificationService->notifyLeadAssigned($lead, $newlyAssignedBooker, $user, 'Booker');
        }
        if ($newlyAssignedCloser) {
            $this->notificationService->notifyLeadAssigned($lead, $newlyAssignedCloser, $user, 'Closer');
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

        $activity = $lead->contactActivities()->create([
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

        if ($validated['activity_type'] === 'call') {
            app(\App\Services\GamificationService::class)->recordEvent(
                $user,
                'logged_call',
                "logged_call:{$activity->id}",
                "Logged call with {$lead->business_name}",
                [
                    'subject_type' => Lead::class,
                    'subject_id' => $lead->id,
                    'lead_id' => $lead->id,
                    'metadata' => ['outcome' => $validated['outcome'] ?? null],
                ]
            );
        } elseif (($validated['outcome'] ?? null) === 'client_response') {
            app(\App\Services\GamificationService::class)->recordEvent(
                $user,
                'client_response',
                "client_response:{$activity->id}",
                "Recorded client response for {$lead->business_name}",
                [
                    'subject_type' => Lead::class,
                    'subject_id' => $lead->id,
                    'lead_id' => $lead->id,
                ]
            );
        }

        return back()->with('success', 'Activity recorded successfully.');
    }

    /**
     * Mark an assigned Follow-Up task as Completed and award qualifying Gamification credit.
     */
    public function completeFollowUp(Request $request, \App\Models\FollowUp $followUp): RedirectResponse|\Illuminate\Http\JsonResponse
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

            $followUp->loadMissing('lead');

            AuditService::log('followup_completed', $followUp, ['status' => 'pending'], [
                'status' => 'completed',
                'completed_by' => $user->name,
                'lead_id' => $followUp->lead_id,
            ], $user);

            app(\App\Services\GamificationService::class)->recordEvent(
                $user,
                'followup_completed',
                "followup_completed:{$followUp->id}",
                "Completed follow-up: " . ($followUp->title ?: ($followUp->lead?->business_name ?? 'Task #' . $followUp->id)),
                [
                    'subject_type' => \App\Models\FollowUp::class,
                    'subject_id' => $followUp->id,
                    'lead_id' => $followUp->lead_id,
                ]
            );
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

        // Terminal & compliance-locked statuses cannot be overwritten directly by non-Admin users
        if (!$user->isAdmin() && in_array($lead->status, ['dnc', 'deal_won'], true)) {
            abort(403, 'This lead is locked in a terminal compliance/client status and cannot be modified directly.');
        }

        // Enforce Book Meeting lock for Bookers: once in Book Meeting, calling status stays locked
        if ($user->isBooker() && $lead->isInBookMeetingColumn()) {
            return back()->withErrors([
                'status' => 'This lead is locked in Book Meeting and cannot be moved to another calling status.',
            ]);
        }

        $allowedStatuses = $user->isBooker()
            ? ['new', 'contacted', 'interested', 'follow_up_required', 'not_interested']
            : ['new', 'contacted', 'meeting_scheduled', 'meeting_completed', 'interested', 'follow_up_required', 'demo_requested', 'demo_scheduled', 'proposal_requested', 'proposal_sent', 'negotiation', 'deal_lost', 'not_interested'];

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', $allowedStatuses)],
            'notes' => ['nullable', 'string'],
        ], [
            'status.in' => 'Invalid or unauthorized status transition. Deals can only be marked Won through Admin Deal Closure approval, and DNC must be added through the DNC Registry.',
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

            AuditService::log('lead_status_updated', $lead, [
                'status' => $oldStatus,
            ], [
                'business_name' => $lead->business_name,
                'status' => $newStatus,
                'notes' => $validated['notes'] ?? null,
            ], $user);
        });

        $this->notificationService->notifyLeadStatusChanged($lead, $oldStatus, $newStatus, $user);

        if (in_array($newStatus, ['demo_requested', 'proposal_requested'], true)) {
            $this->clickUpService->dispatchEvent($newStatus, $lead, [
                'notes' => $validated['notes'] ?? null,
            ]);
        }

        return back()->with('success', 'Status updated successfully.');
    }
}
