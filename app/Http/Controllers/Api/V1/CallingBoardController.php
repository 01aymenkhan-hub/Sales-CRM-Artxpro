<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\CallingBoardColumn;
use App\Models\Document;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadPhone;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AlreadyClientService;
use App\Services\AuditService;
use App\Services\DncService;
use App\Services\GamificationService;
use App\Services\LeadOwnershipService;
use App\Services\NormalizationService;
use App\Services\NotInterestedService;
use App\Support\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CallingBoardController extends ApiController
{
    public function __construct(
        protected NotInterestedService $notInterestedService,
        protected DncService $dncService,
        protected AlreadyClientService $alreadyClientService,
        protected LeadOwnershipService $ownershipService
    ) {}

    /**
     * List Calling Board columns and grouped leads.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $viewerTz = $user->timezone ?: config('app.timezone', 'UTC');
        $columns = CallingBoardColumn::ordered();
        $newLeadsColumn = $columns->first(fn(CallingBoardColumn $c) => $c->isNewLeads()) ?? $columns->first();
        $notInterestedColumn = $columns->first(fn(CallingBoardColumn $c) => $c->isNotInterested());

        $baseQuery = Lead::query()->whereNotIn('status', ['dnc', 'deal_won']);

        if ($user->isBooker()) {
            $baseQuery->where('assigned_booker_id', $user->id);
        } elseif ($user->isAdmin() && $request->filled('booker_id')) {
            $baseQuery->where('assigned_booker_id', $request->input('booker_id'));
        }

        $categories = (clone $baseQuery)
            ->whereNotNull('industry')
            ->whereRaw("TRIM(industry) != ''")
            ->distinct()
            ->orderBy('industry')
            ->pluck('industry');

        $query = (clone $baseQuery)
            ->select([
                'id',
                'business_name',
                'client_name',
                'phone',
                'city',
                'location',
                'industry',
                'status',
                'calling_column_id',
                'calling_status_updated_at',
                'created_at',
            ])
            ->with(['callingColumn:id,name,slug,system_key,color']);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'LIKE', "%{$search}%")
                    ->orWhere('phone', 'LIKE', "%{$search}%")
                    ->orWhere('client_name', 'LIKE', "%{$search}%")
                    ->orWhere('city', 'LIKE', "%{$search}%")
                    ->orWhere('location', 'LIKE', "%{$search}%")
                    ->orWhere('industry', 'LIKE', "%{$search}%")
                    ->orWhereHas('additionalPhones', fn($pq) => $pq->where('phone', 'LIKE', "%{$search}%"));
            });
        }

        if ($request->filled('category')) {
            $query->where('industry', trim((string) $request->input('category')));
        }

        if ($request->filled('source_of_lead')) {
            $sourceFilter = trim((string) $request->input('source_of_lead'));
            $query->where(function ($q) use ($sourceFilter) {
                $q->where('source_of_lead', $sourceFilter)->orWhere('lead_source', $sourceFilter);
            });
        }

        if ($request->filled('date')) {
            try {
                $dateInput = trim((string) $request->input('date'));
                $dayStartUtc = Carbon::createFromFormat('Y-m-d', $dateInput, $viewerTz)->startOfDay()->setTimezone('UTC');
                $dayEndUtc = Carbon::createFromFormat('Y-m-d', $dateInput, $viewerTz)->endOfDay()->setTimezone('UTC');
                $query->whereBetween('created_at', [$dayStartUtc, $dayEndUtc]);
            } catch (\Throwable $e) {
                // Ignore malformed date filter gracefully
            }
        }

        $sortBy = $request->input('sort_by');
        $sortColumnMap = [
            'area' => 'location',
            'city' => 'city',
            'country' => 'country',
            'source_of_lead' => 'source_of_lead',
            'industry' => 'industry',
        ];

        if (is_string($sortBy) && isset($sortColumnMap[$sortBy])) {
            $col = $sortColumnMap[$sortBy];
            $query->orderByRaw("CASE WHEN {$col} IS NULL OR TRIM({$col}) = '' THEN 1 ELSE 0 END ASC")
                ->orderByRaw("LOWER({$col}) ASC")
                ->orderByDesc('created_at');
        } else {
            $query->orderByRaw('CASE WHEN calling_status_updated_at IS NULL THEN 1 ELSE 0 END ASC')
                ->orderByDesc('calling_status_updated_at')
                ->orderByDesc('created_at');
        }

        $leads = $query->get();
        $validColumnIds = $columns->pluck('id')->all();
        $grouped = [];
        foreach ($columns as $col) {
            $grouped[$col->id] = [];
        }

        $columnLookup = $columns->keyBy('id');
        foreach ($leads as $lead) {
            $targetColId = $lead->calling_column_id;
            if (!$targetColId || !in_array($targetColId, $validColumnIds, true)) {
                $targetColId = ($lead->status === 'not_interested' && $notInterestedColumn)
                    ? $notInterestedColumn->id
                    : $newLeadsColumn?->id;
            }

            if ($targetColId && isset($grouped[$targetColId])) {
                $colObj = $lead->callingColumn ?? $columnLookup->get($targetColId);
                $grouped[$targetColId][] = [
                    'id' => $lead->id,
                    'business_name' => $lead->business_name,
                    'client_name' => $lead->client_name,
                    'phone' => $lead->phone,
                    'city' => $lead->city,
                    'location' => $lead->location,
                    'area' => $lead->location,
                    'industry' => $lead->industry,
                    'status' => $lead->status,
                    'status_label' => ucwords(str_replace('_', ' ', (string) $lead->status)),
                    'calling_column_id' => $lead->calling_column_id,
                    'effective_column_id' => $targetColId,
                    'calling_column' => $colObj ? [
                        'id' => $colObj->id,
                        'name' => $colObj->name,
                        'slug' => $colObj->slug,
                        'system_key' => $colObj->system_key,
                        'color' => $colObj->color,
                    ] : null,
                    'is_locked_book_meeting' => $colObj?->isBookMeeting() ?? false,
                    'calling_status_updated_at' => $lead->calling_status_updated_at?->toIso8601String(),
                ];
            }
        }

        $boardColumns = $columns->map(function (CallingBoardColumn $col) use ($grouped) {
            return [
                'id' => $col->id,
                'name' => $col->name,
                'slug' => $col->slug,
                'system_key' => $col->system_key,
                'color' => $col->color,
                'sort_order' => $col->sort_order,
                'is_book_meeting' => $col->isBookMeeting(),
                'is_not_interested' => $col->isNotInterested(),
                'lead_count' => count($grouped[$col->id] ?? []),
                'leads' => $grouped[$col->id] ?? [],
            ];
        })->values();

        return $this->ok([
            'columns' => $boardColumns,
            'total_leads' => $leads->count(),
            'categories' => $categories->values(),
            'color_options' => CallingBoardColumn::COLOR_OPTIONS,
            'default_meeting_duration' => (int) SystemSetting::get('default_meeting_duration', '60'),
            'viewer_timezone' => $viewerTz,
            'viewer_timezone_label' => TimezoneHelper::friendlyName($viewerTz),
            'bookers' => $user->isAdmin()
                ? User::whereHas('role', fn($q) => $q->where('name', 'booker'))
                    ->orderBy('name')
                    ->get(['id', 'name', 'email'])
                : [],
        ]);
    }

    /**
     * List Calling Board columns only (for column pickers / admin management).
     */
    public function columns(): JsonResponse
    {
        return $this->ok([
            'columns' => CallingBoardColumn::ordered()->values(),
            'color_options' => CallingBoardColumn::COLOR_OPTIONS,
        ]);
    }

    /**
     * Full lead right-side slide-over payload.
     */
    public function showLead(Lead $lead): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->canAccessLead($lead)) {
            return $this->fail('Unauthorized access to this lead.', 403);
        }

        return $this->ok($this->buildLeadPanelPayload($lead, $user));
    }

    /**
     * Move lead to another Calling Board column.
     */
    public function moveLead(Request $request, Lead $lead): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->canAccessLead($lead)) {
            return $this->fail('Unauthorized: You do not own this lead.', 403);
        }

        if (!$user->isAdmin() && in_array($lead->status, ['dnc', 'deal_won'], true)) {
            return $this->fail('This lead is locked in a terminal status (' . ucwords(str_replace('_', ' ', $lead->status)) . ') and cannot be moved.', 403);
        }

        $validated = $request->validate([
            'column_id' => ['required', 'integer', 'exists:calling_board_columns,id'],
        ]);

        $targetColumn = CallingBoardColumn::findOrFail($validated['column_id']);
        $lead->loadMissing('callingColumn');

        if ($lead->isInBookMeetingColumn() && (int) $lead->calling_column_id !== (int) $targetColumn->id) {
            return $this->fail('This lead is locked in Book Meeting and cannot be moved to another calling status.', 422);
        }

        if (!$user->isAdmin() && $lead->isUnderNotInterestedRestriction() && $targetColumn->isBookMeeting()) {
            return $this->fail(
                'Cannot move to Book Meeting: This lead has an active 2-month Not Interested hold until '
                    . $lead->not_interested_expires_at->toFormattedDateString() . '.',
                422
            );
        }

        $previousColumnName = $lead->callingColumn?->name
            ?? ($lead->status === 'not_interested'
                ? (CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_NOT_INTERESTED)?->name ?? 'Not Interested')
                : (CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_NEW_LEADS)?->name ?? 'New Leads'));

        $previousColumnId = $lead->calling_column_id;
        $movedAt = now();
        $viewerTz = $user->timezone ?: config('app.timezone', 'UTC');
        $timestampLabel = $movedAt->copy()->setTimezone($viewerTz)->format('M d, Y g:i A T');

        if ((int) $previousColumnId === (int) $targetColumn->id) {
            return $this->ok([
                'unchanged' => true,
                'lead' => [
                    'id' => $lead->id,
                    'calling_column_id' => $targetColumn->id,
                    'column_name' => $targetColumn->name,
                    'column_color' => $targetColumn->color,
                    'system_key' => $targetColumn->system_key,
                    'is_locked_book_meeting' => $targetColumn->isBookMeeting(),
                    'status' => $lead->status,
                ],
            ], 'Lead is already in ' . $targetColumn->name . '.');
        }

        $statusActivityId = null;
        DB::transaction(function () use ($lead, $user, $targetColumn, $previousColumnName, $movedAt, $timestampLabel, &$statusActivityId) {
            $activityNotes = sprintf(
                'Calling status changed from "%s" to "%s" by %s on %s.',
                $previousColumnName,
                $targetColumn->name,
                $user->name,
                $timestampLabel
            );

            if ($targetColumn->isNotInterested()) {
                $this->notInterestedService->markNotInterested($lead, $user, null);
                $lead->update([
                    'calling_column_id' => $targetColumn->id,
                    'calling_status_updated_at' => $movedAt,
                    'last_contact_date' => $movedAt,
                ]);
                $activityNotes .= ' (2-month Not Interested hold active until ' . $movedAt->copy()->addMonths(2)->toFormattedDateString() . '.)';
            } else {
                $newLeadStatus = $this->resolveLeadStatusForColumn($lead, $targetColumn);
                $lead->update([
                    'calling_column_id' => $targetColumn->id,
                    'calling_status_updated_at' => $movedAt,
                    'last_contact_date' => $movedAt,
                    'status' => $newLeadStatus,
                ]);
            }

            $activity = $lead->contactActivities()->create([
                'user_id' => $user->id,
                'activity_type' => 'status_change',
                'outcome' => "{$previousColumnName} -> {$targetColumn->name}",
                'notes' => $activityNotes,
                'contact_date' => $movedAt,
            ]);
            $statusActivityId = $activity->id;

            AuditService::log('calling_status_changed', $lead, [
                'previous_calling_status' => $previousColumnName,
            ], [
                'new_calling_status' => $targetColumn->name,
                'system_key' => $targetColumn->system_key,
                'changed_by' => $user->name,
                'changed_at' => $movedAt->toIso8601String(),
            ], $user);
        });

        if ($statusActivityId) {
            app(GamificationService::class)->recordEvent(
                $user,
                'board_status_move',
                "board_move:{$statusActivityId}",
                "Moved {$lead->business_name} from {$previousColumnName} to {$targetColumn->name}",
                [
                    'subject_type' => Lead::class,
                    'subject_id' => $lead->id,
                    'lead_id' => $lead->id,
                    'metadata' => ['from' => $previousColumnName, 'to' => $targetColumn->name],
                ],
                $movedAt
            );
        }

        $lead->refresh()->load('callingColumn');

        return $this->ok([
            'lead' => [
                'id' => $lead->id,
                'business_name' => $lead->business_name,
                'phone' => $lead->phone,
                'calling_column_id' => $targetColumn->id,
                'column_name' => $targetColumn->name,
                'column_color' => $targetColumn->color,
                'system_key' => $targetColumn->system_key,
                'is_locked_book_meeting' => $targetColumn->isBookMeeting(),
                'status' => $lead->status,
            ],
        ], "Moved {$lead->business_name} from {$previousColumnName} to {$targetColumn->name}.");
    }

    /**
     * Save Interested details: client name, cross-checked secondary phones, callback time, response, notes & optional doc.
     */
    public function saveInterested(Request $request, Lead $lead): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->canAccessLead($lead)) {
            return $this->fail('Unauthorized access to this lead.', 403);
        }

        if (!$user->isAdmin() && in_array($lead->status, ['dnc', 'deal_won'], true)) {
            return $this->fail('This lead is locked and cannot be updated.', 403);
        }

        $validated = $request->validate([
            'client_name' => ['nullable', 'string', 'max:255'],
            'additional_phones' => ['nullable', 'array', 'max:10'],
            'additional_phones.*' => ['nullable', 'string', 'max:50'],
            'remove_phone_ids' => ['nullable', 'array'],
            'remove_phone_ids.*' => ['integer'],
            'customer_response' => ['required', 'string', 'max:5000'],
            'callback_at' => ['nullable', 'date'],
            'document_link' => ['nullable', 'url', 'max:1000'],
            'document' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,zip', 'max:20480'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $primaryVariants = NormalizationService::phoneMatchVariants($lead->phone_normalized ?: $lead->phone);
        $removeIds = array_map('intval', $validated['remove_phone_ids'] ?? []);
        $phonesToInsert = [];
        $seenNewVariants = [];

        foreach (($validated['additional_phones'] ?? []) as $rawPhone) {
            $trimmed = trim((string) $rawPhone);
            if ($trimmed === '') {
                continue;
            }

            $phoneNorm = NormalizationService::normalizePhone($trimmed);
            if ($phoneNorm === '' || strlen(ltrim($phoneNorm, '+')) < 5) {
                return $this->fail("Additional phone number \"{$trimmed}\" must contain at least 5 digits.", 422, [
                    'additional_phones' => ["Additional phone number \"{$trimmed}\" is invalid."],
                ]);
            }

            $variants = NormalizationService::phoneMatchVariants($phoneNorm);

            if (!empty(array_intersect($variants, $primaryVariants))) {
                return $this->fail("Phone number \"{$trimmed}\" is already the primary phone number on this lead.", 422, [
                    'additional_phones' => ["Phone number \"{$trimmed}\" matches the primary phone number on this lead."],
                ]);
            }

            $alreadyOnThisLead = LeadPhone::where('lead_id', $lead->id)
                ->whereIn('phone_normalized', $variants)
                ->when(!empty($removeIds), fn($q) => $q->whereNotIn('id', $removeIds))
                ->exists();
            if ($alreadyOnThisLead) {
                continue;
            }

            foreach ($variants as $v) {
                if (isset($seenNewVariants[$v])) {
                    return $this->fail("Duplicate additional phone number \"{$trimmed}\" entered more than once.", 422, [
                        'additional_phones' => ["Duplicate phone number \"{$trimmed}\" in submission."],
                    ]);
                }
            }

            if ($dncMatch = $this->dncService->findDncMatch($phoneNorm)) {
                return $this->fail("Blocked: Phone \"{$trimmed}\" matches the Global DNC Registry ({$dncMatch->reason}).", 422, [
                    'additional_phones' => ["Phone \"{$trimmed}\" is in the Global DNC Registry."],
                ]);
            }

            if ($this->alreadyClientService->findAlreadyClientMatch($phoneNorm)) {
                return $this->fail("Blocked: Phone \"{$trimmed}\" belongs to an existing official CRM Client.", 422, [
                    'additional_phones' => ["Phone \"{$trimmed}\" belongs to an Already Client."],
                ]);
            }

            $niMatch = $this->notInterestedService->findActiveRestriction($phoneNorm);
            if ($niMatch && (int) $niMatch->id !== (int) $lead->id) {
                return $this->fail("Blocked: Phone \"{$trimmed}\" is under a 2-month Not Interested restriction on \"{$niMatch->business_name}\".", 422, [
                    'additional_phones' => ["Phone \"{$trimmed}\" is under a Not Interested hold."],
                ]);
            }

            $crossLeadMatch = $this->ownershipService->findLeadByAnyPhone($phoneNorm, $lead->id);
            if ($crossLeadMatch) {
                $ownerDetail = $crossLeadMatch->assignedBooker ? ' (owned by Booker ' . $crossLeadMatch->assignedBooker->name . ')' : '';
                return $this->fail("Duplicate phone number \"{$trimmed}\": Already saved on lead \"{$crossLeadMatch->business_name}\"{$ownerDetail}.", 422, [
                    'additional_phones' => ["Duplicate phone number \"{$trimmed}\" already exists in the CRM."],
                ]);
            }

            foreach ($variants as $v) {
                $seenNewVariants[$v] = true;
            }

            $phonesToInsert[] = [
                'phone' => $trimmed,
                'phone_normalized' => $phoneNorm,
            ];
        }

        $viewerTz = $user->timezone ?: config('app.timezone', 'UTC');
        $callbackUtc = !empty($validated['callback_at'])
            ? Carbon::parse($validated['callback_at'], $viewerTz)->setTimezone(config('app.timezone', 'UTC'))
            : null;

        $interestedColumn = CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_INTERESTED);

        DB::transaction(function () use ($request, $lead, $user, $validated, $callbackUtc, $interestedColumn, $viewerTz, $phonesToInsert, $removeIds) {
            $updates = [
                'customer_response' => trim($validated['customer_response']),
                'document_link' => !empty($validated['document_link']) ? trim($validated['document_link']) : null,
                'notes' => array_key_exists('notes', $validated) && $validated['notes'] !== null && trim($validated['notes']) !== ''
                    ? trim($validated['notes'])
                    : $lead->notes,
                'last_contact_date' => now(),
            ];

            if ($request->has('client_name')) {
                $trimmedClient = trim((string) ($validated['client_name'] ?? ''));
                $updates['client_name'] = $trimmedClient !== '' ? $trimmedClient : null;
            }

            if ($callbackUtc) {
                $updates['next_follow_up_date'] = $callbackUtc;
            }

            if ($interestedColumn && !$lead->calling_column_id) {
                $updates['calling_column_id'] = $interestedColumn->id;
                $updates['calling_status_updated_at'] = now();
            }

            if (!in_array($lead->status, ['meeting_scheduled', 'meeting_completed', 'demo_requested', 'demo_scheduled', 'proposal_requested', 'proposal_sent', 'negotiation', 'closure_pending', 'deal_won', 'dnc'], true)) {
                $updates['status'] = $callbackUtc ? 'follow_up_required' : 'interested';
            }

            $lead->update($updates);

            if (!empty($removeIds)) {
                LeadPhone::where('lead_id', $lead->id)->whereIn('id', $removeIds)->delete();
            }

            foreach ($phonesToInsert as $pData) {
                LeadPhone::create([
                    'lead_id' => $lead->id,
                    'phone' => $pData['phone'],
                    'phone_normalized' => $pData['phone_normalized'],
                    'added_by' => $user->id,
                ]);
            }

            if ($callbackUtc) {
                FollowUp::updateOrCreate(
                    [
                        'lead_id' => $lead->id,
                        'task_type' => 'call',
                        'status' => 'pending',
                    ],
                    [
                        'assigned_to' => $lead->assigned_booker_id ?: $user->id,
                        'created_by' => $user->id,
                        'title' => 'Callback requested by ' . $lead->business_name,
                        'description' => trim($validated['customer_response']),
                        'due_date' => $callbackUtc,
                    ]
                );
            }

            $uploadedDoc = null;
            if ($request->hasFile('document')) {
                $file = $request->file('document');
                $storedPath = $file->store('crm_documents/' . $lead->id);

                $uploadedDoc = Document::create([
                    'lead_id' => $lead->id,
                    'deal_closure_request_id' => null,
                    'uploaded_by' => $user->id,
                    'file_name' => basename($storedPath),
                    'original_name' => $file->getClientOriginalName(),
                    'file_path' => $storedPath,
                    'file_size_bytes' => $file->getSize(),
                    'mime_type' => $file->getMimeType(),
                    'file_extension' => strtolower($file->getClientOriginalExtension()),
                    'category' => 'general',
                ]);

                AuditService::log('document_uploaded', $uploadedDoc, null, [
                    'original_name' => $uploadedDoc->original_name,
                    'lead' => $lead->business_name,
                    'source' => 'calling_board_interested_api',
                ], $user);
            }

            $summaryParts = ['Customer Response: ' . trim($validated['customer_response'])];
            if (!empty($updates['client_name'])) {
                $summaryParts[] = 'Client Name: ' . $updates['client_name'];
            }
            if (!empty($phonesToInsert)) {
                $summaryParts[] = 'Additional Phone(s) Added: ' . implode(', ', array_column($phonesToInsert, 'phone'));
            }
            if ($callbackUtc) {
                $summaryParts[] = 'Callback Scheduled: ' . $callbackUtc->copy()->setTimezone($viewerTz)->format('M d, Y g:i A T');
            }
            if ($uploadedDoc) {
                $summaryParts[] = 'Document Uploaded: ' . $uploadedDoc->original_name;
            }
            if (!empty($validated['document_link'])) {
                $summaryParts[] = 'Document Link: ' . trim($validated['document_link']);
            }
            if (!empty($validated['notes'])) {
                $summaryParts[] = 'Notes: ' . trim($validated['notes']);
            }

            $responseActivity = $lead->contactActivities()->create([
                'user_id' => $user->id,
                'activity_type' => 'note',
                'outcome' => 'client_response',
                'notes' => implode("\n", $summaryParts),
                'contact_date' => now(),
            ]);

            AuditService::log('lead_interested_details_saved', $lead, null, [
                'client_name' => $updates['client_name'] ?? $lead->client_name,
                'additional_phones_added' => count($phonesToInsert),
                'has_callback' => (bool) $callbackUtc,
                'has_document' => (bool) $uploadedDoc,
                'has_document_link' => !empty($validated['document_link']),
                'saved_by' => $user->name,
            ], $user);

            app(GamificationService::class)->recordEvent(
                $user,
                'client_response',
                "client_response:{$responseActivity->id}",
                "Captured Interested response for {$lead->business_name}",
                [
                    'subject_type' => Lead::class,
                    'subject_id' => $lead->id,
                    'lead_id' => $lead->id,
                ]
            );
        });

        $lead->refresh();

        return $this->ok($this->buildLeadPanelPayload($lead, $user), 'Interested lead details saved successfully.');
    }

    public function logCall(Request $request, Lead $lead): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->canAccessLead($lead)) {
            return $this->fail('Unauthorized access to this lead.', 403);
        }

        $validated = $request->validate([
            'outcome' => ['nullable', 'string', 'max:100'],
            'notes' => ['required', 'string', 'max:3000'],
        ]);

        $now = now();
        $callActivityId = null;
        DB::transaction(function () use ($lead, $user, $validated, $now, &$callActivityId) {
            $act = $lead->contactActivities()->create([
                'user_id' => $user->id,
                'activity_type' => 'call',
                'outcome' => trim((string) ($validated['outcome'] ?? 'Call Logged')) ?: 'Call Logged',
                'notes' => trim($validated['notes']),
                'contact_date' => $now,
            ]);
            $callActivityId = $act->id;

            $lead->update(['last_contact_date' => $now]);

            AuditService::log('lead_contact_activity_logged', $lead, null, [
                'business_name' => $lead->business_name,
                'activity_type' => 'call',
                'outcome' => $validated['outcome'] ?? 'Call Logged',
            ], $user);
        });

        if ($callActivityId) {
            app(GamificationService::class)->recordEvent(
                $user,
                'logged_call',
                "logged_call:{$callActivityId}",
                "Logged call with {$lead->business_name}",
                [
                    'subject_type' => Lead::class,
                    'subject_id' => $lead->id,
                    'lead_id' => $lead->id,
                    'metadata' => ['outcome' => $validated['outcome'] ?? 'Call Logged'],
                ],
                $now
            );
        }

        $lead->refresh();

        return $this->created($this->buildLeadPanelPayload($lead, $user), 'Call logged successfully.');
    }

    public function logPhoneCopy(Request $request, Lead $lead): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->canAccessLead($lead)) {
            return $this->fail('Unauthorized access to this lead.', 403);
        }

        $phone = trim((string) $request->input('phone', $lead->phone));
        $now = now();
        $bucket = (int) floor($now->timestamp / 5);

        $lead->contactActivities()->create([
            'user_id' => $user->id,
            'activity_type' => 'other',
            'outcome' => 'phone_copied',
            'notes' => "Copied phone number ({$phone}) for {$lead->business_name}.",
            'contact_date' => $now,
        ]);

        app(GamificationService::class)->recordEvent(
            $user,
            'phone_copied',
            "phone_copied:{$user->id}:{$lead->id}:{$bucket}",
            "Copied phone number for {$lead->business_name}",
            [
                'subject_type' => Lead::class,
                'subject_id' => $lead->id,
                'lead_id' => $lead->id,
                'metadata' => ['phone' => $phone],
            ],
            $now,
            false
        );

        return $this->ok(null, 'Phone copy recorded.');
    }

    public function storeColumn(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Only Admin / Sales Head can manage Calling Board columns.', 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'in:' . implode(',', CallingBoardColumn::COLOR_OPTIONS)],
        ]);

        $name = trim($validated['name']);
        $maxOrder = (int) CallingBoardColumn::max('sort_order');

        $column = CallingBoardColumn::create([
            'name' => $name,
            'slug' => CallingBoardColumn::uniqueSlug($name),
            'system_key' => null,
            'color' => $validated['color'] ?? 'blue',
            'sort_order' => $maxOrder + 1,
        ]);

        AuditService::log('calling_board_column_added', $column, null, [
            'name' => $column->name,
            'sort_order' => $column->sort_order,
        ], $user);

        return $this->created(['column' => $column], "Column \"{$column->name}\" added to Calling Board.");
    }

    public function updateColumn(Request $request, CallingBoardColumn $column): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Only Admin / Sales Head can rename Calling Board columns.', 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'in:' . implode(',', CallingBoardColumn::COLOR_OPTIONS)],
        ]);

        $oldName = $column->name;
        $newName = trim($validated['name']);

        $column->update([
            'name' => $newName,
            'slug' => CallingBoardColumn::uniqueSlug($newName, $column->id),
            'color' => $validated['color'] ?? $column->color,
        ]);

        AuditService::log('calling_board_column_renamed', $column, [
            'name' => $oldName,
        ], [
            'name' => $newName,
            'system_key' => $column->system_key,
        ], $user);

        return $this->ok(['column' => $column->fresh()], "Column renamed from \"{$oldName}\" to \"{$newName}\".");
    }

    public function reorderColumns(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin()) {
            return $this->fail('Only Admin / Sales Head can reorder Calling Board columns.', 403);
        }

        $validated = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['required', 'integer', 'exists:calling_board_columns,id'],
        ]);

        $orderedIds = array_values(array_unique(array_map('intval', $validated['order'])));

        DB::transaction(function () use ($orderedIds) {
            foreach ($orderedIds as $idx => $colId) {
                CallingBoardColumn::whereKey($colId)->update(['sort_order' => $idx + 1]);
            }
        });

        AuditService::log('calling_board_columns_reordered', null, null, [
            'order' => $orderedIds,
        ], $user);

        return $this->ok(['columns' => CallingBoardColumn::ordered()->values()], 'Calling Board column order saved.');
    }

    protected function resolveLeadStatusForColumn(Lead $lead, CallingBoardColumn $targetColumn): string
    {
        $protectedStatuses = ['meeting_scheduled', 'meeting_completed', 'demo_requested', 'demo_scheduled', 'proposal_requested', 'negotiation', 'closure_pending', 'deal_won', 'dnc'];
        if (in_array($lead->status, $protectedStatuses, true)) {
            return $lead->status;
        }

        return match ($targetColumn->system_key) {
            CallingBoardColumn::SYSTEM_NEW_LEADS => 'new',
            CallingBoardColumn::SYSTEM_INTERESTED => 'interested',
            CallingBoardColumn::SYSTEM_SEND_PROPOSAL => 'follow_up_required',
            CallingBoardColumn::SYSTEM_BOOK_MEETING => 'interested',
            CallingBoardColumn::SYSTEM_CALL_FAILED,
            CallingBoardColumn::SYSTEM_VM,
            CallingBoardColumn::SYSTEM_EMAIL => 'contacted',
            default => $lead->status === 'new' ? 'contacted' : $lead->status,
        };
    }

    protected function buildLeadPanelPayload(Lead $lead, User $user): array
    {
        $viewerTz = $user->timezone ?: config('app.timezone', 'UTC');

        $lead->load([
            'callingColumn',
            'assignedBooker',
            'assignedCloser',
            'additionalPhones',
            'documents.uploadedByUser',
            'contactActivities.user',
            'meetings.closer',
            'meetings.salesHead',
            'meetings.bookedBy',
            'followUps.assignedUser',
        ]);

        $effectiveColumn = $lead->callingColumn;
        if (!$effectiveColumn) {
            $effectiveColumn = $lead->status === 'not_interested'
                ? CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_NOT_INTERESTED)
                : CallingBoardColumn::findBySystemKey(CallingBoardColumn::SYSTEM_NEW_LEADS);
        }

        $bookingRestriction = null;
        if ($lead->isDnc()) {
            $bookingRestriction = 'Cannot book meeting: Client is in the Global DNC Registry.';
        } elseif ($lead->isAlreadyClient()) {
            $bookingRestriction = 'Cannot book meeting: Client is already an active CRM Client.';
        } elseif ($lead->isUnderNotInterestedRestriction()) {
            $bookingRestriction = 'Cannot book meeting: Lead is restricted under Not Interested until '
                . $lead->not_interested_expires_at->toFormattedDateString() . '.';
        }

        $meetings = $lead->meetings->map(fn($m) => $this->serializeMeeting($m, $user))->values();

        return [
            'lead' => array_merge($this->serializeLead($lead, $user), [
                'is_locked_book_meeting' => $effectiveColumn?->isBookMeeting() ?? false,
                'callback_at_local' => $lead->next_follow_up_date
                    ? $lead->next_follow_up_date->copy()->setTimezone($viewerTz)->format('Y-m-d\TH:i')
                    : '',
                'callback_at_label' => $lead->next_follow_up_date
                    ? $lead->next_follow_up_date->copy()->setTimezone($viewerTz)->format('M d, Y g:i A T')
                    : null,
                'not_interested_until' => $lead->isUnderNotInterestedRestriction()
                    ? $lead->not_interested_expires_at->toFormattedDateString()
                    : null,
            ]),
            'column' => $effectiveColumn ? [
                'id' => $effectiveColumn->id,
                'name' => $effectiveColumn->name,
                'system_key' => $effectiveColumn->system_key,
                'color' => $effectiveColumn->color,
            ] : null,
            'is_locked_book_meeting' => $effectiveColumn?->isBookMeeting() ?? false,
            'can_book_meeting' => $bookingRestriction === null,
            'booking_restriction_reason' => $bookingRestriction,
            'documents' => $lead->documents->map(fn($d) => [
                'id' => $d->id,
                'original_name' => $d->original_name,
                'formatted_size' => $d->formatted_size,
                'category' => ucfirst($d->category),
                'download_url' => url("/api/v1/documents/{$d->id}/download"),
                'uploaded_at' => $d->created_at?->toIso8601String(),
                'uploaded_at_label' => $d->created_at?->copy()->setTimezone($viewerTz)->format('M d, Y g:i A'),
            ])->values(),
            'activities' => $lead->contactActivities->take(20)->map(fn($a) => [
                'id' => $a->id,
                'type' => str_replace('_', ' ', $a->activity_type),
                'raw_type' => $a->activity_type,
                'outcome' => $a->outcome,
                'notes' => $a->notes,
                'user_name' => $a->user?->name ?? 'System',
                'contact_date' => $a->contact_date?->toIso8601String(),
                'date_label' => ($a->contact_date ?? $a->created_at)?->copy()->setTimezone($viewerTz)->format('M d, Y g:i A T'),
            ])->values(),
            'meetings' => $meetings,
            'follow_ups' => $lead->followUps->take(10)->map(fn($f) => [
                'id' => $f->id,
                'title' => $f->title,
                'status' => $f->status,
                'task_type' => $f->task_type,
                'due_date' => $f->due_date?->toIso8601String(),
                'due_label' => $f->due_date?->copy()->setTimezone($viewerTz)->format('M d, Y g:i A T'),
            ])->values(),
        ];
    }
}
