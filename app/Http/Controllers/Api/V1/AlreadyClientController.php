<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\AlreadyClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlreadyClientController extends ApiController
{
    /**
     * List Already Clients directory with role-scoped revenue visibility.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $query = AlreadyClient::with([
            'lead:id,business_name,status,assigned_closer_id,assigned_booker_id',
            'approvedByUser:id,name,email',
            'dealClosureRequest:id,lead_id,closer_id,deal_amount,currency,status,payment_terms',
        ]);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'LIKE', "%{$search}%")
                    ->orWhere('phone', 'LIKE', "%{$search}%")
                    ->orWhere('client_name', 'LIKE', "%{$search}%")
                    ->orWhere('email', 'LIKE', "%{$search}%");
            });
        }

        $perPage = min(100, max(5, (int) $request->integer('per_page', 15)));
        $clients = $query->orderBy('approved_at', 'desc')->paginate($perPage);

        if ($user->isAdmin()) {
            $totalApprovedRevenue = (float) AlreadyClient::sum('approved_deal_amount');
        } elseif ($user->isCloser()) {
            $totalApprovedRevenue = (float) AlreadyClient::whereHas('dealClosureRequest', fn($q) => $q->where('closer_id', $user->id))->sum('approved_deal_amount');
        } else {
            $totalApprovedRevenue = null;
        }

        return $this->paginated(
            $clients,
            function (AlreadyClient $client) use ($user) {
                $isAssignedCloser = $user->isCloser() && (
                    (int) ($client->dealClosureRequest?->closer_id ?? 0) === (int) $user->id
                    || (int) ($client->lead?->assigned_closer_id ?? 0) === (int) $user->id
                );

                return [
                    'id' => $client->id,
                    'lead_id' => $client->lead_id,
                    'deal_closure_request_id' => $client->deal_closure_request_id,
                    'business_name' => $client->business_name,
                    'client_name' => $client->client_name,
                    'phone' => $client->phone,
                    'email' => $client->email,
                    'website' => $client->website,
                    'currency' => ($user->isAdmin() || $isAssignedCloser) ? $client->currency : null,
                    'approved_deal_amount' => ($user->isAdmin() || $isAssignedCloser) ? (float) $client->approved_deal_amount : null,
                    'approved_at' => $client->approved_at?->toIso8601String(),
                    'approved_by' => $client->approvedByUser?->name,
                    'can_view_contract_details' => $user->isAdmin() || $isAssignedCloser,
                ];
            },
            'Already Clients retrieved.',
            ['total_approved_revenue' => $totalApprovedRevenue]
        );
    }

    /**
     * Detailed contract profile for Admin or the assigned Closer.
     */
    public function show(AlreadyClient $alreadyClient): JsonResponse
    {
        $user = $this->currentUser();
        $alreadyClient->load([
            'lead.contactActivities.user',
            'lead.meetings.closer',
            'dealClosureRequest.versions',
            'approvedByUser:id,name,email',
        ]);

        $isAssignedCloser = $user->isCloser() && (
            (int) ($alreadyClient->dealClosureRequest?->closer_id ?? 0) === (int) $user->id
            || (int) ($alreadyClient->lead?->assigned_closer_id ?? 0) === (int) $user->id
        );

        if (!$user->isAdmin() && !$isAssignedCloser) {
            return $this->fail('Unauthorized: Full client contract details are restricted to Admin / Sales Head and the assigned Closer.', 403);
        }

        return $this->ok([
            'already_client' => $alreadyClient,
        ]);
    }
}
