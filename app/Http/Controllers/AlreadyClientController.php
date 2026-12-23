<?php

namespace App\Http\Controllers;

use App\Models\AlreadyClient;
use App\Models\Service;
use App\Models\SystemSetting;
use App\Services\AlreadyClientService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AlreadyClientController extends Controller
{
    public function __construct(
        protected AlreadyClientService $alreadyClientService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();
        $currency = SystemSetting::get('default_currency', 'PKR');

        $query = AlreadyClient::with(['owner', 'projects.service', 'wonDeals.service']);

        // Strict ownership visibility: Sales Head sees all; Sales Person sees ONLY their own clients!
        if ($user->isSalesPerson()) {
            $query->where('owner_sales_person_id', $user->id);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'LIKE', "%{$search}%")
                  ->orWhere('phone', 'LIKE', "%{$search}%")
                  ->orWhere('client_name', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%");
            });
        }

        $clients = $query->orderBy('approved_at', 'desc')->paginate(15)->withQueryString();

        $totalApprovedRevenue = $user->isAdmin()
            ? (float) AlreadyClient::sum('approved_deal_amount')
            : (float) AlreadyClient::where('owner_sales_person_id', $user->id)->sum('approved_deal_amount');

        $services = Service::where('is_active', true)->orderBy('name')->get();

        return view('already_clients.index', compact('clients', 'totalApprovedRevenue', 'services', 'currency'));
    }

    public function show(AlreadyClient $alreadyClient): View
    {
        $user = Auth::user();
        if (!$alreadyClient->isOwnedBy($user)) {
            abort(403, 'Unauthorized: Only the owning Sales Person or Sales Head can access and re-approach this Already Client.');
        }

        $alreadyClient->load([
            'owner',
            'lead.contactActivities.user',
            'wonDeals.service',
            'projects.service',
            'projects.updates',
            'crossSellLeads.service',
        ]);

        $activeServiceIds = $alreadyClient->activeServiceIds();
        $availableCrossSellServices = Service::where('is_active', true)
            ->when(!empty($activeServiceIds), fn($q) => $q->whereNotIn('id', $activeServiceIds))
            ->orderBy('name')
            ->get();

        $currency = SystemSetting::get('default_currency', 'PKR');

        return view('already_clients.show', compact('alreadyClient', 'availableCrossSellServices', 'currency'));
    }

    /**
     * Strict Owner-Only Cross-Sell: Approach this existing client for another service!
     */
    public function approachService(Request $request, AlreadyClient $alreadyClient): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'service_id' => ['required', 'exists:services,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $service = Service::findOrFail($validated['service_id']);

        try {
            $lead = $this->alreadyClientService->createCrossSellOpportunity(
                $alreadyClient,
                $service,
                $user,
                $validated['notes'] ?? null
            );
        } catch (AuthorizationException $e) {
            return back()->withErrors(['service_id' => $e->getMessage()]);
        }

        return redirect()->route('leads.show', $lead->id)
            ->with('success', "Cross-sell opportunity opened for {$alreadyClient->business_name} — {$service->name} (Existing Client)! You can now schedule a meeting or submit a new deal.");
    }
}
