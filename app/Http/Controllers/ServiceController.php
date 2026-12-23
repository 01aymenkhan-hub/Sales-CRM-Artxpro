<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Dynamic Services Catalog — manageable by BOTH Sales Head AND Sales Person!
 */
class ServiceController extends Controller
{
    public function index(): View
    {
        $services = Service::with('creator')
            ->withCount(['leads', 'deals', 'projects'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('services.index', compact('services'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:services,name'],
            'default_delivery_type' => ['required', 'in:project_milestone,recurring_retainer'],
            'default_cadence' => ['nullable', 'in:weekly,monthly'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $service = Service::create([
            'name' => trim($validated['name']),
            'default_delivery_type' => $validated['default_delivery_type'],
            'default_cadence' => $validated['default_delivery_type'] === Service::DELIVERY_RETAINER
                ? ($validated['default_cadence'] ?: 'monthly')
                : null,
            'description' => !empty($validated['description']) ? trim($validated['description']) : null,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        AuditService::log('service_created', $service, null, [
            'name' => $service->name,
            'delivery_type' => $service->default_delivery_type,
        ], $user);

        return back()->with('success', "Service '{$service->name}' added to the catalog.");
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:services,name,' . $service->id],
            'default_delivery_type' => ['required', 'in:project_milestone,recurring_retainer'],
            'default_cadence' => ['nullable', 'in:weekly,monthly'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $old = $service->only(['name', 'default_delivery_type', 'default_cadence', 'is_active']);

        $service->update([
            'name' => trim($validated['name']),
            'slug' => Service::uniqueSlug($validated['name'], $service->id),
            'default_delivery_type' => $validated['default_delivery_type'],
            'default_cadence' => $validated['default_delivery_type'] === Service::DELIVERY_RETAINER
                ? ($validated['default_cadence'] ?: 'monthly')
                : null,
            'description' => !empty($validated['description']) ? trim($validated['description']) : null,
            'is_active' => $request->boolean('is_active'),
        ]);

        AuditService::log('service_updated', $service, $old, $service->only(array_keys($old)), $user);

        return back()->with('success', "Service '{$service->name}' updated.");
    }
}
