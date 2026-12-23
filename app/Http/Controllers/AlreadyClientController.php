<?php

namespace App\Http\Controllers;

use App\Models\AlreadyClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AlreadyClientController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $query = AlreadyClient::with(['lead', 'approvedByUser', 'dealClosureRequest']);

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'LIKE', "%{$search}%")
                  ->orWhere('phone', 'LIKE', "%{$search}%")
                  ->orWhere('client_name', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%");
            });
        }

        $clients = $query->orderBy('approved_at', 'desc')->paginate(15)->withQueryString();

        // Scope financial totals strictly by role: Admin sees company-wide, Closer sees own closed deals only, Booker sees none
        if ($user->isAdmin()) {
            $totalApprovedRevenue = (float) AlreadyClient::sum('approved_deal_amount');
        } elseif ($user->isCloser()) {
            $totalApprovedRevenue = (float) AlreadyClient::whereHas('dealClosureRequest', fn($q) => $q->where('closer_id', $user->id))->sum('approved_deal_amount');
        } else {
            $totalApprovedRevenue = null;
        }

        return view('already_clients.index', compact('clients', 'totalApprovedRevenue'));
    }

    public function show(AlreadyClient $alreadyClient): View
    {
        $user = Auth::user();
        $alreadyClient->load(['lead.contactActivities.user', 'lead.meetings.closer', 'dealClosureRequest.versions', 'approvedByUser']);

        $isAssignedCloser = $user->isCloser() && (
            (int) ($alreadyClient->dealClosureRequest?->closer_id ?? 0) === (int) $user->id
            || (int) ($alreadyClient->lead?->assigned_closer_id ?? 0) === (int) $user->id
        );

        if (!$user->isAdmin() && !$isAssignedCloser) {
            abort(403, 'Unauthorized: Full client contract details are restricted to Admin / Sales Head and the assigned Closer.');
        }

        return view('already_clients.show', compact('alreadyClient'));
    }
}
