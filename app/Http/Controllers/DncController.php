<?php

namespace App\Http\Controllers;

use App\Models\DncRecord;
use App\Models\Lead;
use App\Services\DncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DncController extends Controller
{
    public function __construct(protected DncService $dncService) {}

    public function index(Request $request): View
    {
        $query = DncRecord::with(['addedByUser', 'removedByUser', 'lead'])
            ->where('is_active', true);

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('phone', 'LIKE', "%{$search}%")
                  ->orWhere('business_name', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%");
            });
        }

        $records = $query->orderBy('added_at', 'desc')->paginate(15)->withQueryString();

        return view('dnc.index', compact('records'));
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $user = Auth::user();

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
                abort(403, 'Unauthorized: You cannot add another user\'s lead to the Global DNC Registry.');
            }
            if (!$user->isAdmin() && $lead->status === 'deal_won') {
                abort(403, 'Only Admin / Sales Head can add an approved active client to the Global DNC Registry.');
            }
        }

        try {
            $this->dncService->addToDnc($validated, $user);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Record added to Global Do Not Call (DNC) Registry.',
                    'lead_id' => isset($validated['lead_id']) ? (int) $validated['lead_id'] : null,
                ], 201);
            }

            return back()->with('success', 'Record added to Global Do Not Call (DNC) Registry.');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (\Exception $e) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->withErrors(['dnc' => $e->getMessage()]);
        }
    }

    public function remove(Request $request, DncRecord $record): RedirectResponse
    {
        $user = Auth::user();

        if (!$user->isAdmin()) {
            abort(403, 'Security restriction: Only an Admin / Sales Head can remove records from DNC.');
        }

        $validated = $request->validate([
            'removal_reason' => ['required', 'string', 'min:5'],
        ]);

        try {
            $this->dncService->removeFromDnc($record, $user, $validated['removal_reason']);
            return back()->with('success', 'Record successfully removed from DNC Registry.');
        } catch (\Exception $e) {
            return back()->withErrors(['dnc' => $e->getMessage()]);
        }
    }
}
