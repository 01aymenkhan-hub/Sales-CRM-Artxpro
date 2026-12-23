@extends('layouts.app')

@section('title', 'Services Catalog')
@section('header_title', 'Services Catalog')
@section('header_subtitle', 'Manage offered agency services — manageable by both Sales Head & Sales Persons')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <!-- Add New Service Card -->
    <div class="lg:col-span-4">
        <div class="crm-card p-5 sticky top-4">
            <h2 class="font-display font-bold text-base mb-1" style="color: var(--text-primary);">Add New Service</h2>
            <p class="text-xs mb-4" style="color: var(--text-muted);">Used for Leads, Deal Submissions, Client Projects, and Existing Client Cross-Sell.</p>

            <form method="POST" action="{{ route('services.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="crm-label">Service Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="e.g. Shopify Store Setup, Video Production" class="crm-input">
                </div>

                <div>
                    <label class="crm-label">Default Delivery Model <span class="text-rose-500">*</span></label>
                    <select name="default_delivery_type" id="new_delivery_type" class="crm-select" onchange="toggleNewCadence()">
                        <option value="project_milestone">Milestone-Based Project (Website, App, Branding)</option>
                        <option value="recurring_retainer">Recurring Retainer (SEO, Social Media, Ads)</option>
                    </select>
                </div>

                <div id="new_cadence_wrap" class="hidden">
                    <label class="crm-label">Default Reporting Cadence</label>
                    <select name="default_cadence" class="crm-select">
                        <option value="monthly">Monthly Report</option>
                        <option value="weekly">Weekly Report</option>
                    </select>
                </div>

                <div>
                    <label class="crm-label">Description (Optional)</label>
                    <textarea name="description" rows="3" class="crm-input" placeholder="Scope notes or deliverables...">{{ old('description') }}</textarea>
                </div>

                <button type="submit" class="btn-primary w-full py-2.5 text-sm cursor-pointer">
                    <i data-lucide="plus" class="w-4 h-4"></i> Add Service
                </button>
            </form>
        </div>
    </div>

    <!-- Services List -->
    <div class="lg:col-span-8">
        <div class="crm-card overflow-hidden">
            <div class="p-5 border-b crm-border flex items-center justify-between">
                <div>
                    <h2 class="font-display font-bold text-base" style="color: var(--text-primary);">Available Services ({{ $services->count() }})</h2>
                    <p class="text-xs" style="color: var(--text-muted);">Click Edit on any service to adjust its delivery model or active status</p>
                </div>
            </div>

            <div class="divide-y crm-border">
                @forelse($services as $service)
                    <div class="p-4 sm:p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">{{ $service->name }}</h3>
                                    <span class="crm-badge {{ $service->default_delivery_type === 'recurring_retainer' ? 'badge-amber' : 'badge-blue' }}">
                                        {{ $service->default_delivery_type === 'recurring_retainer' ? 'Retainer (' . ucfirst($service->default_cadence ?: 'monthly') . ')' : 'Milestone Project' }}
                                    </span>
                                    @if(!$service->is_active)
                                        <span class="crm-badge badge-slate">Inactive</span>
                                    @endif
                                </div>
                                @if($service->description)
                                    <p class="text-xs mt-1.5" style="color: var(--text-secondary);">{{ $service->description }}</p>
                                @endif
                                <div class="flex flex-wrap items-center gap-3 mt-2 text-[11px]" style="color: var(--text-muted);">
                                    <span>Leads: <strong>{{ $service->leads_count }}</strong></span>
                                    <span>Deals: <strong>{{ $service->deals_count }}</strong></span>
                                    <span>Projects: <strong>{{ $service->projects_count }}</strong></span>
                                    @if($service->creator)
                                        <span>Added by {{ $service->creator->name }}</span>
                                    @endif
                                </div>
                            </div>

                            <button type="button" onclick="document.getElementById('edit-service-{{ $service->id }}').classList.toggle('hidden')"
                                    class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">
                                <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Edit
                            </button>
                        </div>

                        <form id="edit-service-{{ $service->id }}" method="POST" action="{{ route('services.update', $service->id) }}"
                              class="hidden mt-4 pt-4 border-t crm-border grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @csrf
                            @method('PUT')
                            <div>
                                <label class="crm-label">Service Name</label>
                                <input type="text" name="name" value="{{ $service->name }}" required class="crm-input text-xs">
                            </div>
                            <div>
                                <label class="crm-label">Delivery Model</label>
                                <select name="default_delivery_type" class="crm-select text-xs">
                                    <option value="project_milestone" {{ $service->default_delivery_type === 'project_milestone' ? 'selected' : '' }}>Milestone Project</option>
                                    <option value="recurring_retainer" {{ $service->default_delivery_type === 'recurring_retainer' ? 'selected' : '' }}>Recurring Retainer</option>
                                </select>
                            </div>
                            <div>
                                <label class="crm-label">Retainer Cadence</label>
                                <select name="default_cadence" class="crm-select text-xs">
                                    <option value="monthly" {{ $service->default_cadence === 'monthly' ? 'selected' : '' }}>Monthly</option>
                                    <option value="weekly" {{ $service->default_cadence === 'weekly' ? 'selected' : '' }}>Weekly</option>
                                </select>
                            </div>
                            <div class="flex items-end">
                                <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer pb-2">
                                    <input type="checkbox" name="is_active" value="1" {{ $service->is_active ? 'checked' : '' }} class="rounded border-slate-300 text-[#365CF5]">
                                    <span style="color: var(--text-primary);">Service Active</span>
                                </label>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="crm-label">Description</label>
                                <input type="text" name="description" value="{{ $service->description }}" class="crm-input text-xs">
                            </div>
                            <div class="sm:col-span-2 flex justify-end gap-2">
                                <button type="button" onclick="document.getElementById('edit-service-{{ $service->id }}').classList.add('hidden')" class="btn-secondary text-xs py-1.5 px-3 cursor-pointer">Cancel</button>
                                <button type="submit" class="btn-primary text-xs py-1.5 px-4 cursor-pointer">Save Changes</button>
                            </div>
                        </form>
                    </div>
                @empty
                    <div class="p-8 text-center text-sm" style="color: var(--text-muted);">No services added yet.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function toggleNewCadence() {
    const val = document.getElementById('new_delivery_type').value;
    document.getElementById('new_cadence_wrap').classList.toggle('hidden', val !== 'recurring_retainer');
}
</script>
@endpush
