<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\DncRecord;
use App\Models\Lead;
use App\Services\DncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DncController extends ApiController
{
    public function __construct(protected DncService $dncService) {}

    /**
     * List active Global Do Not Call (DNC) records.
     */
    public function index(Request $request): JsonResponse
    {
        $query = DncRecord::with(['addedByUser:id,name,email', 'removedByUser:id,name,email', 'lead:id,business_name,status'])
            ->where('is_active', true);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('phone', 'LIKE', "%{$search}%")
                    ->orWhere('business_name', 'LIKE', "%{$search}%")
                    ->orWhere('email', 'LIKE', "%{$search}%");
            });
        }

        $perPage = min(100, max(5, (int) $request->integer('per_page', 15)));
        $records = $query->orderBy('added_at', 'desc')->paginate($perPage);

        return $this->paginated($records, null, 'DNC registry retrieved.');
    }

    /**
     * Add a contact/lead to the Global DNC Registry.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $this->currentUser();

        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:50'],
            'reason' => ['required', 'string', 'min:5'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'lead_id' => ['nullable', 'exists:leads,id'],
        ]);

        if (!empty($validated['lead_id'])) {
            $lead = Lead::findOrFail($validated['lead_id']);
            if (!$user->canAccessLead($lead)) {
                return $this->fail('Unauthorized: You cannot add another user\'s lead to the Global DNC Registry.', 403);
            }
            if (!$user->isAdmin() && $lead->status === 'deal_won') {
                return $this->fail('Only Admin / Sales Head can add an approved active client to the Global DNC Registry.', 403);
            }
        }

        try {
            $record = $this->dncService->addToDnc($validated, $user);

            return $this->created([
                'record' => $record,
                'lead_id' => isset($validated['lead_id']) ? (int) $validated['lead_id'] : null,
            ], 'Record added to Global Do Not Call (DNC) Registry.');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return $this->fail($e->getMessage(), 403);
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }

    /**
     * Admin only: remove a record from the Global DNC Registry with an audit reason.
     */
    public function remove(Request $request, DncRecord $record): JsonResponse
    {
        $user = $this->currentUser();

        if (!$user->isAdmin()) {
            return $this->fail('Security restriction: Only an Admin / Sales Head can remove records from DNC.', 403);
        }

        $validated = $request->validate([
            'removal_reason' => ['required', 'string', 'min:5'],
        ]);

        try {
            $this->dncService->removeFromDnc($record, $user, $validated['removal_reason']);

            return $this->ok($record->fresh(), 'Record successfully removed from DNC Registry.');
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }
}
