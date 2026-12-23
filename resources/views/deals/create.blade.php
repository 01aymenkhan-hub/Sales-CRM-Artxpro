@extends('layouts.app')

@section('title', 'Submit Deal')
@section('header_title', 'Submit Accepted Deal')
@section('header_subtitle', 'Submit after proposal/invoice is accepted — Deal closes as WON once Client Payment Receipt is attached')

@section('content')
<div class="max-w-4xl mx-auto">
    <div class="mb-4 p-4 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-300 dark:border-amber-700/60 text-amber-950 dark:text-amber-100 text-xs flex items-start gap-2.5">
        <i data-lucide="receipt" class="w-4 h-4 text-amber-600 mt-0.5 flex-shrink-0"></i>
        <div>
            <strong>Payment-Receipt-Gated Closure:</strong> Submitting this form creates the deal as <strong>Awaiting Payment Receipt</strong> (lead stays open). As soon as the client sends payment, attach the Client Payment Receipt on the deal page to officially mark it <strong>Deal Won</strong>, notify Sales Head &amp; Slack, and launch the Client Project workspace!
        </div>
    </div>

    <div class="crm-card p-6">
        <form method="POST" action="{{ route('deals.store') }}" enctype="multipart/form-data" class="space-y-5">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="crm-label">Select Lead / Client Opportunity <span class="text-rose-500">*</span></label>
                    <select name="lead_id" required class="crm-select">
                        <option value="">-- Choose Lead --</option>
                        @foreach($leads as $l)
                            <option value="{{ $l->id }}" {{ (int) old('lead_id', $lead?->id) === (int) $l->id ? 'selected' : '' }}>
                                {{ $l->business_name }} ({{ $l->client_name }}){{ $l->client_type === 'existing_client' ? ' [Existing Client Upsell]' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Primary Service</label>
                    <select name="service_id" id="deal_service_id" class="crm-select" onchange="onDealServiceChange()">
                        <option value="">-- Select Service from Catalog --</option>
                        @foreach($services as $svc)
                            <option value="{{ $svc->id }}"
                                    data-delivery="{{ $svc->default_delivery_type }}"
                                    data-cadence="{{ $svc->default_cadence }}"
                                    data-name="{{ $svc->name }}"
                                    {{ (int) old('service_id', $lead?->service_id) === (int) $svc->id ? 'selected' : '' }}>
                                {{ $svc->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="crm-label">Deal Title <span class="text-rose-500">*</span></label>
                    <input type="text" name="deal_title" value="{{ old('deal_title') }}" required placeholder="e.g. Corporate Website Development" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Services / Package Sold <span class="text-rose-500">*</span></label>
                    <input type="text" name="services_sold" id="deal_services_sold" value="{{ old('services_sold') }}" required placeholder="e.g. Custom WordPress Site + On-Page SEO" class="crm-input">
                </div>
            </div>

            <!-- Delivery Model (Project Milestones vs Recurring Retainer) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 rounded-xl border crm-border bg-slate-50/70 dark:bg-slate-900/40">
                <div>
                    <label class="crm-label">Post-Close Delivery Model <span class="text-rose-500">*</span></label>
                    <select name="delivery_type" id="deal_delivery_type" required class="crm-select" onchange="toggleDealCadence()">
                        <option value="project_milestone" {{ old('delivery_type') === 'project_milestone' ? 'selected' : '' }}>Milestone-Based Project (Website, App, Branding)</option>
                        <option value="recurring_retainer" {{ old('delivery_type') === 'recurring_retainer' ? 'selected' : '' }}>Recurring Retainer (SEO, Social Media, Ads)</option>
                    </select>
                </div>
                <div id="deal_cadence_wrap" class="{{ old('delivery_type') === 'recurring_retainer' ? '' : 'hidden' }}">
                    <label class="crm-label">Reporting Cadence</label>
                    <select name="retainer_cadence" id="deal_retainer_cadence" class="crm-select">
                        <option value="monthly" {{ old('retainer_cadence', 'monthly') === 'monthly' ? 'selected' : '' }}>Monthly Reports</option>
                        <option value="weekly" {{ old('retainer_cadence') === 'weekly' ? 'selected' : '' }}>Weekly Reports</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="crm-label">Deal Amount <span class="text-rose-500">*</span></label>
                    <input type="number" step="0.01" min="1" name="deal_amount" value="{{ old('deal_amount') }}" required placeholder="150000" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Currency <span class="text-rose-500">*</span></label>
                    <select name="currency" required class="crm-select">
                        @foreach(['PKR', 'USD', 'AED', 'GBP', 'EUR', 'SAR'] as $curr)
                            <option value="{{ $curr }}" {{ old('currency', $defaultCurrency) === $curr ? 'selected' : '' }}>{{ $curr }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Expected Start Date</label>
                    <input type="date" name="expected_start_date" value="{{ old('expected_start_date') }}" class="crm-input">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="crm-label">Payment Terms <span class="text-rose-500">*</span></label>
                    <input type="text" name="payment_terms" value="{{ old('payment_terms', '50% Advance, 50% on Delivery') }}" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Project Timeline</label>
                    <input type="text" name="project_timeline" value="{{ old('project_timeline') }}" placeholder="e.g. 4 Weeks / Monthly Retainer" class="crm-input">
                </div>
            </div>

            <div>
                <label class="crm-label">Scope / Proposal Summary</label>
                <textarea name="description" rows="3" class="crm-input" placeholder="Key deliverables agreed with client...">{{ old('description') }}</textarea>
            </div>

            <div>
                <label class="crm-label">Attach Proposal / Quotation / Invoice PDF (Optional)</label>
                <input type="file" name="documents[]" multiple class="crm-input py-2 text-xs">
            </div>

            <div class="flex justify-end gap-3 pt-4 border-t crm-border">
                <a href="{{ route('deals.index') }}" class="btn-secondary text-xs py-2.5 px-4">Cancel</a>
                <button type="submit" class="btn-primary text-xs py-2.5 px-6 cursor-pointer">
                    <i data-lucide="send" class="w-4 h-4"></i> Submit Deal (Awaiting Receipt)
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
function toggleDealCadence() {
    const val = document.getElementById('deal_delivery_type').value;
    document.getElementById('deal_cadence_wrap').classList.toggle('hidden', val !== 'recurring_retainer');
}
function onDealServiceChange() {
    const sel = document.getElementById('deal_service_id');
    const opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) return;
    if (opt.dataset.delivery) {
        document.getElementById('deal_delivery_type').value = opt.dataset.delivery;
        toggleDealCadence();
    }
    if (opt.dataset.cadence) {
        document.getElementById('deal_retainer_cadence').value = opt.dataset.cadence;
    }
    const soldInput = document.getElementById('deal_services_sold');
    if (!soldInput.value.trim() && opt.dataset.name) {
        soldInput.value = opt.dataset.name;
    }
}
</script>
@endpush
