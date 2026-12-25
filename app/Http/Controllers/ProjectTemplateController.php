<?php

namespace App\Http\Controllers;

use App\Models\ClientProject;
use App\Models\ProjectTemplate;
use App\Models\Service;
use App\Services\AuditService;
use Database\Seeders\ProjectTemplateSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ProjectTemplateController extends Controller
{
    public function index(): View
    {
        $user = Auth::user();

        // Auto-seed starter templates if table is empty (safe, idempotent)
        if (ProjectTemplate::count() === 0) {
            app(ProjectTemplateSeeder::class)->run();
        }

        $sharedTemplates = ProjectTemplate::with(['service', 'creator'])
            ->where('scope', ProjectTemplate::SCOPE_SHARED)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $myTemplates = ProjectTemplate::with(['service', 'creator'])
            ->where('scope', ProjectTemplate::SCOPE_PERSONAL)
            ->where('created_by', $user->id)
            ->where('is_active', true)
            ->orderByDesc('updated_at')
            ->get();

        $services = Service::where('is_active', true)->orderBy('name')->get();

        return view('projects.templates', compact('sharedTemplates', 'myTemplates', 'services'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'scope' => ['required', 'in:shared,personal'],
            'delivery_type' => ['required', 'in:project_milestone,recurring_retainer'],
            'retainer_cadence' => ['nullable', 'in:weekly,monthly'],
            'description' => ['nullable', 'string', 'max:2000'],
            'milestones' => ['nullable', 'array', 'max:30'],
            'milestones.*.title' => ['nullable', 'string', 'max:255'],
            'milestones.*.description' => ['nullable', 'string', 'max:1000'],
            'milestones.*.relative_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'milestones.*.weight' => ['nullable', 'integer', 'min:1', 'max:100'],
            'milestones.*.default_role' => ['nullable', 'string', 'max:100'],
        ]);

        $milestones = collect($validated['milestones'] ?? [])
            ->filter(fn($m) => trim((string) ($m['title'] ?? '')) !== '')
            ->values()
            ->map(fn($m) => [
                'title' => trim((string) $m['title']),
                'description' => trim((string) ($m['description'] ?? '')),
                'relative_days' => max(1, min(365, (int) ($m['relative_days'] ?? 7))),
                'weight' => max(1, min(100, (int) ($m['weight'] ?? 1))),
                'default_role' => trim((string) ($m['default_role'] ?? '')),
            ])
            ->all();

        $template = ProjectTemplate::create([
            'name' => trim($validated['name']),
            'service_id' => $validated['service_id'] ?? null,
            'scope' => $validated['scope'],
            'created_by' => $user->id,
            'delivery_type' => $validated['delivery_type'],
            'retainer_cadence' => $validated['delivery_type'] === ClientProject::DELIVERY_RETAINER
                ? ($validated['retainer_cadence'] ?: 'monthly')
                : null,
            'description' => !empty($validated['description']) ? trim($validated['description']) : null,
            'default_milestones' => $milestones,
            'is_default' => false,
            'is_active' => true,
        ]);

        AuditService::log('project_template_created', $template, null, [
            'name' => $template->name,
            'scope' => $template->scope,
            'milestones_count' => count($milestones),
        ], $user);

        return back()->with('success', "Template \"{$template->name}\" created successfully.");
    }

    public function update(Request $request, ProjectTemplate $template): RedirectResponse
    {
        $user = Auth::user();
        if (!$template->canEdit($user)) {
            abort(403, 'You can only edit templates you created. Duplicate this shared template to customize your own version.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'scope' => ['required', 'in:shared,personal'],
            'delivery_type' => ['required', 'in:project_milestone,recurring_retainer'],
            'retainer_cadence' => ['nullable', 'in:weekly,monthly'],
            'description' => ['nullable', 'string', 'max:2000'],
            'milestones' => ['nullable', 'array', 'max:30'],
            'milestones.*.title' => ['nullable', 'string', 'max:255'],
            'milestones.*.description' => ['nullable', 'string', 'max:1000'],
            'milestones.*.relative_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'milestones.*.weight' => ['nullable', 'integer', 'min:1', 'max:100'],
            'milestones.*.default_role' => ['nullable', 'string', 'max:100'],
        ]);

        $milestones = collect($validated['milestones'] ?? [])
            ->filter(fn($m) => trim((string) ($m['title'] ?? '')) !== '')
            ->values()
            ->map(fn($m) => [
                'title' => trim((string) $m['title']),
                'description' => trim((string) ($m['description'] ?? '')),
                'relative_days' => max(1, min(365, (int) ($m['relative_days'] ?? 7))),
                'weight' => max(1, min(100, (int) ($m['weight'] ?? 1))),
                'default_role' => trim((string) ($m['default_role'] ?? '')),
            ])
            ->all();

        $template->update([
            'name' => trim($validated['name']),
            'service_id' => $validated['service_id'] ?? null,
            'scope' => $validated['scope'],
            'delivery_type' => $validated['delivery_type'],
            'retainer_cadence' => $validated['delivery_type'] === ClientProject::DELIVERY_RETAINER
                ? ($validated['retainer_cadence'] ?: 'monthly')
                : null,
            'description' => !empty($validated['description']) ? trim($validated['description']) : null,
            'default_milestones' => $milestones,
        ]);

        AuditService::log('project_template_updated', $template, null, [
            'name' => $template->name,
            'milestones_count' => count($milestones),
        ], $user);

        return back()->with('success', "Template \"{$template->name}\" updated. Existing projects remain untouched.");
    }

    public function duplicate(ProjectTemplate $template): RedirectResponse
    {
        $user = Auth::user();
        if (!$template->isShared() && (int) $template->created_by !== (int) $user->id && !$user->isAdmin()) {
            abort(403);
        }

        $copy = ProjectTemplate::create([
            'name' => $template->name . ' (Copy)',
            'service_id' => $template->service_id,
            'scope' => ProjectTemplate::SCOPE_PERSONAL,
            'created_by' => $user->id,
            'delivery_type' => $template->delivery_type,
            'retainer_cadence' => $template->retainer_cadence,
            'description' => $template->description,
            'default_milestones' => $template->default_milestones,
            'is_default' => false,
            'is_active' => true,
        ]);

        AuditService::log('project_template_duplicated', $copy, null, [
            'source_template_id' => $template->id,
        ], $user);

        return back()->with('success', "Duplicated \"{$template->name}\" into My Templates — you can now customize it freely.");
    }

    public function destroy(ProjectTemplate $template): RedirectResponse
    {
        $user = Auth::user();
        if (!$template->canEdit($user)) {
            abort(403, 'You do not have permission to delete this template.');
        }

        $name = $template->name;
        $template->update(['is_active' => false]);

        AuditService::log('project_template_archived', $template, null, [
            'name' => $name,
        ], $user);

        return back()->with('success', "Template \"{$name}\" removed. Previously created projects keep their own snapshot.");
    }
}
