<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\CallingBoardColumn;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\AlreadyClientService;
use App\Services\AuditService;
use App\Services\ClickUpService;
use App\Services\DncService;
use App\Services\GamificationService;
use App\Services\LeadOwnershipService;
use App\Services\NormalizationService;
use App\Services\NotificationService;
use App\Services\NotInterestedService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LeadController extends ApiController
{
    public function __construct(
        protected DncService $dncService,
        protected AlreadyClientService $alreadyClientService,
        protected NotInterestedService $notInterestedService,
        protected LeadOwnershipService $ownershipService,
        protected ClickUpService $clickUpService,
        protected NotificationService $notificationService
    ) {}

    /**
     * List leads with role scoping, search, filters, and sorting.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $viewerTz = $user->timezone ?: config('app.timezone', 'UTC');

        $baseQuery = Lead::query();

        if ($user->isBooker()) {
            $baseQuery->where('assigned_booker_id', $user->id);
        } elseif ($user->isCloser()) {
            $baseQuery->where('assigned_closer_id', $user->id);
        }

        $categories = (clone $baseQuery)
            ->whereNotNull('industry')
            ->whereRaw("TRIM(industry) != ''")
            ->distinct()
            ->orderBy('industry')
            ->pluck('industry');

        $query = (clone $baseQuery)->with(['assignedBooker', 'assignedCloser', 'callingColumn', 'additionalPhones']);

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

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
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
                // Ignore invalid date filter gracefully
            }
        }

        if ($user->isAdmin() && $request->filled('booker_id')) {
            $query->where('assigned_booker_id', $request->input('booker_id'));
        }

        if ($user->isAdmin() && $request->filled('closer_id')) {
            $query->where('assigned_closer_id', $request->input('closer_id'));
        }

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

        $perPage = min(100, max(5, (int) $request->integer('per_page', 15)));
        $leads = $query->paginate($perPage);

        return $this->paginated(
            $leads,
            fn(Lead $lead) => $this->serializeLead($lead, $user),
            'Leads retrieved.',
            [
                'categories' => $categories->values(),
                'stages' => PipelineStage::orderBy('sort_order')->get(['id', 'name', 'slug', 'sort_order', 'color_hex', 'color_hex as color']),
                'bookers' => $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'booker'))->get(['id', 'name', 'email']) : [],
                'closers' => $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'closer'))->get(['id', 'name', 'email']) : [],
            ]
        );
    }

    /**
     * Create a new lead with DNC, Already Client, Not Interested, and duplicate ownership protections.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if ($user->isCloser()) {
            return $this->fail('Closers cannot create leads directly.', 403);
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

        if ($dncMatch = $this->dncService->findDncMatch($phoneNorm, $validated['email'] ?? null, $domain)) {
            return $this->fail('Blocked: This record is in the Global Do Not Call (DNC) Registry. Reason: ' . $dncMatch->reason, 422, [
                'phone' => ['In Global DNC Registry.'],
            ]);
        }

        if ($alreadyMatch = $this->alreadyClientService->findAlreadyClientMatch($phoneNorm, $validated['email'] ?? null, $domain)) {
            return $this->fail('Blocked: This company is already an active client in the CRM (Approved Deal: ' . $alreadyMatch->currency . ' ' . number_format($alreadyMatch->approved_deal_amount, 2) . ').', 422, [
                'phone' => ['Already an active CRM client.'],
            ]);
        }

        if ($niMatch = $this->notInterestedService->findActiveRestriction($phoneNorm, $validated['email'] ?? null)) {
            $daysLeft = now()->diffInDays($niMatch->not_interested_expires_at, false);
            return $this->fail("Blocked: Client marked 'Not Interested'. Contact is prohibited until {$niMatch->not_interested_expires_at->toFormattedDateString()} ({$daysLeft} days remaining).", 422, [
                'phone' => ['Under active 2-month Not Interested restriction.'],
            ]);
        }

        if ($existingOwner = $this->ownershipService->findExistingActiveOwner($phoneNorm, $validated['email'] ?? null)) {
            return $this->fail("Duplicate: This phone/email is already actively owned by Booker {$existingOwner->name}.", 422, [
                'phone' => ['Already owned by another booker.'],
            ]);
        }

        if ($existingPhoneLead = $this->ownershipService->findLeadByAnyPhone($phoneNorm)) {
            return $this->fail("Duplicate: This phone number is already saved on lead '{$existingPhoneLead->business_name}' in the CRM.", 422, [
                'phone' => ['Phone already exists in CRM.'],
            ]);
        }

        $booker = $user->isBooker()
            ? $user
            : (!empty($validated['assigned_booker_id']) ? User::with('role')->find($validated['assigned_booker_id']) : null);

        if ($booker && !$booker->isBooker() && !$booker->isAdmin()) {
            return $this->fail('Assigned lead owner must be a Meeting Booker or Admin.', 422, [
                'assigned_booker_id' => ['Invalid role for lead ownership.'],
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

        $lead->load(['assignedBooker', 'assignedCloser', 'callingColumn']);

        return $this->created($this->serializeLead($lead, $user), 'Lead created and secured in CRM.');
    }

    /**
     * Full lead detail view with meetings, documents, follow-ups, ownership history, and deals.
     */
    public function show(Lead $lead): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->canAccessLead($lead)) {
            return $this->fail('Unauthorized access to this lead record.', 403);
        }

        $lead->load([
            'assignedBooker',
            'assignedCloser',
            'callingColumn',
            'additionalPhones',
            'contactActivities.user',
            'meetings.closer',
            'meetings.bookedBy',
            'meetings.salesHead',
            'meetings.attendance',
            'meetings.outcome',
            'followUps.assignedUser',
            'dealClosureRequests.closer',
            'documents.uploadedByUser',
            'ownershipHistories.user',
            'ownershipHistories.releasedByUser',
        ]);

        if ($user->isBooker()) {
            $dealClosureRequests = [];
        } elseif ($user->isCloser()) {
            $dealClosureRequests = $lead->dealClosureRequests
                ->where('closer_id', $user->id)
                ->map(fn($d) => $this->serializeDeal($d))
                ->values();
        } else {
            $dealClosureRequests = $lead->dealClosureRequests
                ->map(fn($d) => $this->serializeDeal($d))
                ->values();
        }

        if ($user->isAdmin()) {
            $visibleDocuments = $lead->documents;
        } elseif ($user->isCloser()) {
            $visibleDocuments = $lead->documents->filter(fn($d) => !$d->deal_closure_request_id || (int) ($d->dealClosureRequest?->closer_id ?? 0) === (int) $user->id)->values();
        } else {
            $visibleDocuments = $lead->documents->filter(fn($d) => empty($d->deal_closure_request_id))->values();
        }

        return $this->ok([
            'lead' => $this->serializeLead($lead, $user),
            'meetings' => $lead->meetings->map(fn($m) => $this->serializeMeeting($m, $user))->values(),
            'activities' => $lead->contactActivities->map(fn($a) => [
                'id' => $a->id,
                'activity_type' => $a->activity_type,
                'outcome' => $a->outcome,
                'notes' => $a->notes,
                'contact_date' => $a->contact_date?->toIso8601String(),
                'user_name' => $a->user?->name ?? 'System',
            ])->values(),
            'follow_ups' => $lead->followUps->map(fn($f) => [
                'id' => $f->id,
                'title' => $f->title,
                'description' => $f->description,
                'task_type' => $f->task_type,
                'status' => $f->status,
                'due_date' => $f->due_date?->toIso8601String(),
                'completed_at' => $f->completed_at?->toIso8601String(),
                'assigned_to' => $f->assigned_to,
                'assigned_to_name' => $f->assignedUser?->name,
            ])->values(),
            'documents' => $visibleDocuments->map(fn($d) => [
                'id' => $d->id,
                'original_name' => $d->original_name,
                'category' => $d->category,
                'formatted_size' => $d->formatted_size,
                'uploaded_by' => $d->uploadedByUser?->name,
                'deal_closure_request_id' => $d->deal_closure_request_id,
                'download_url' => url("/api/v1/documents/{$d->id}/download"),
                'created_at' => $d->created_at?->toIso8601String(),
            ])->values(),
            'deal_closure_requests' => $dealClosureRequests,
            'ownership_history' => $lead->ownershipHistories->map(fn($h) => [
                'id' => $h->id,
                'user' => $h->user?->name,
                'reason' => $h->reason,
                'released_by' => $h->releasedByUser?->name,
                'started_at' => $h->started_at?->toIso8601String(),
                'ended_at' => $h->ended_at?->toIso8601String(),
            ])->values(),
            'closers' => $user->isBooker() || $user->isAdmin()
                ? User::whereHas('role', fn($q) => $q->where('name', 'closer'))->where('status', 'active')->get(['id', 'name', 'email'])
                : [],
        ]);
    }

    public function update(Request $request, Lead $lead): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->canAccessLead($lead)) {
            return $this->fail('Unauthorized.', 403);
        }

        if (!$user->isAdmin() && in_array($lead->status, ['dnc', 'deal_won'], true)) {
            return $this->fail('This lead is locked in a terminal compliance/client status and cannot be modified.', 403);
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

        $oldValues = $lead->only(['business_name', 'phone', 'client_name', 'email', 'website', 'country', 'city', 'location', 'industry', 'lead_source', 'notes', 'assigned_booker_id', 'assigned_closer_id']);

        $newPhoneNorm = NormalizationService::normalizePhone($validated['phone']);
        $newEmail = !empty($validated['email']) ? strtolower(trim($validated['email'])) : null;
        $newDomain = NormalizationService::extractDomain($validated['website'] ?? null);

        $contactChanged = ($newPhoneNorm !== $lead->phone_normalized)
            || ($newEmail !== $lead->email)
            || ($newDomain !== $lead->website_domain);

        if ($contactChanged) {
            $dncMatch = $this->dncService->findDncMatch($newPhoneNorm, $newEmail, $validated['website'] ?? null);
            if ($dncMatch && (int) ($dncMatch->lead_id ?? 0) !== (int) $lead->id) {
                return $this->fail('Blocked: This contact matches the Global Do Not Call (DNC) Registry. Reason: ' . $dncMatch->reason, 422);
            }

            $alreadyMatch = $this->alreadyClientService->findAlreadyClientMatch($newPhoneNorm, $newEmail, $validated['website'] ?? null);
            if ($alreadyMatch && (int) ($alreadyMatch->lead_id ?? 0) !== (int) $lead->id) {
                return $this->fail('Blocked: This contact already belongs to an active CRM Client.', 422);
            }

            $niMatch = $this->notInterestedService->findActiveRestriction($newPhoneNorm, $newEmail);
            if ($niMatch && (int) $niMatch->id !== (int) $lead->id) {
                return $this->fail("Blocked: This contact is under a 2-month 'Not Interested' restriction until {$niMatch->not_interested_expires_at->toFormattedDateString()}.", 422);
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
                $ownerText = $duplicate->assignedBooker ? 'Booker ' . $duplicate->assignedBooker->name : "lead '{$duplicate->business_name}'";
                return $this->fail("Duplicate: This phone/email is already saved under {$ownerText}.", 422);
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
                    return $this->fail('Assigned lead owner must be a Meeting Booker or Admin.', 422);
                }
            }
            if ($request->filled('assigned_closer_id') && (int) $lead->assigned_closer_id !== (int) $request->input('assigned_closer_id')) {
                $newCloser = User::with('role')->find($request->input('assigned_closer_id'));
                if (!$newCloser || (!$newCloser->isCloser() && !$newCloser->isAdmin())) {
                    return $this->fail('Assigned Closer must have the Closer role.', 422);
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

        $lead->load(['assignedBooker', 'assignedCloser', 'callingColumn']);

        return $this->ok($this->serializeLead($lead, $user), 'Lead updated successfully.');
    }

    public function logActivity(Request $request, Lead $lead): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->canAccessLead($lead)) {
            return $this->fail('Unauthorized.', 403);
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
            app(GamificationService::class)->recordEvent(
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
            app(GamificationService::class)->recordEvent(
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

        return $this->created($activity, 'Activity recorded successfully.');
    }

    public function completeFollowUp(FollowUp $followUp): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin() && (int) $followUp->assigned_to !== (int) $user->id) {
            return $this->fail('You can only complete follow-up tasks assigned to you.', 403);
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

            app(GamificationService::class)->recordEvent(
                $user,
                'followup_completed',
                "followup_completed:{$followUp->id}",
                'Completed follow-up: ' . ($followUp->title ?: ($followUp->lead?->business_name ?? 'Task #' . $followUp->id)),
                [
                    'subject_type' => FollowUp::class,
                    'subject_id' => $followUp->id,
                    'lead_id' => $followUp->lead_id,
                ]
            );
        }

        return $this->ok($followUp->fresh(), 'Follow-up marked completed.');
    }

    public function updateStatus(Request $request, Lead $lead): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->canAccessLead($lead)) {
            return $this->fail('Unauthorized.', 403);
        }

        if (!$user->isAdmin() && in_array($lead->status, ['dnc', 'deal_won'], true)) {
            return $this->fail('This lead is locked in a terminal compliance/client status and cannot be modified directly.', 403);
        }

        if ($user->isBooker() && $lead->isInBookMeetingColumn()) {
            return $this->fail('This lead is locked in Book Meeting and cannot be moved to another calling status.', 422);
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

            return $this->ok($this->serializeLead($lead->fresh(['assignedBooker', 'assignedCloser', 'callingColumn']), $user), 'Lead marked Not Interested. 2-month contact restriction is now active.');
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

        return $this->ok(
            $this->serializeLead($lead->fresh(['assignedBooker', 'assignedCloser', 'callingColumn']), $user),
            'Status updated successfully.'
        );
    }
}
