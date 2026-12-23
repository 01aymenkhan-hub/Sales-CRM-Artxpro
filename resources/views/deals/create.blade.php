@extends('layouts.app')

@section('title', 'Submit Deal Closure Request')
@section('header_title', 'Submit Deal Closure Package')
@section('header_subtitle', 'Provide services sold, pricing breakdown, payment terms & supporting documents for Admin approval')

@section('content')
<div class="max-w-4xl mx-auto animate-fade-up">
    <div class="crm-card p-4 sm:p-8">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-5 border-b crm-border mb-6">
            <div>
                <h2 class="font-display font-bold text-lg">Deal Closure Submission (Version 1)</h2>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">Submitting protects the client under Closure Pending. Deal counts as Won only after Admin approval.</p>
            </div>
            <a href="{{ route('deals.index') }}" class="btn-secondary text-xs self-start sm:self-auto">Back to Deals</a>
        </div>

        <form action="{{ route('deals.store') }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf

            <div>
                <label for="lead_id" class="crm-label">Client / Prospect <span class="text-rose-500">*</span></label>
                @if($lead)
                    <input type="hidden" name="lead_id" value="{{ $lead->id }}">
                    <div class="p-3.5 rounded-xl crm-subtle border crm-border flex items-center justify-between">
                        <div>
                            <div class="font-display font-bold text-sm">{{ $lead->business_name }}</div>
                            <div class="text-xs" style="color: var(--text-muted);">{{ $lead->phone }} · {{ $lead->client_name }}</div>
                        </div>
                        <span class="crm-badge badge-purple">Selected Client</span>
                    </div>
                @else
                    <select id="lead_id" name="lead_id" required class="crm-select">
                        <option value="">Choose an assigned client...</option>
                        @foreach($leads as $l)
                            <option value="{{ $l->id }}" {{ old('lead_id') == $l->id ? 'selected' : '' }}>{{ $l->business_name }} ({{ $l->phone }})</option>
                        @endforeach
                    </select>
                @endif
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label for="deal_title" class="crm-label">Deal Title <span class="text-rose-500">*</span></label>
                    <input type="text" id="deal_title" name="deal_title" value="{{ old('deal_title') }}" required placeholder="e.g., Annual Enterprise Growth Retainer" class="crm-input">
                </div>
                <div class="grid grid-cols-1 min-[380px]:grid-cols-2 gap-2">
                    <div>
                        <label for="deal_amount" class="crm-label">Total Amount <span class="text-rose-500">*</span></label>
                        <input type="number" step="0.01" min="1" id="deal_amount" name="deal_amount" value="{{ old('deal_amount') }}" required placeholder="25000" class="crm-input">
                    </div>
                    <div>
                        <label for="currency" class="crm-label">Currency <span class="text-rose-500">*</span></label>
                        <input type="text" maxlength="3" id="currency" name="currency" value="{{ old('currency', \App\Models\SystemSetting::get('default_currency', 'USD')) }}" required class="crm-input uppercase">
                    </div>
                </div>
            </div>

            <div>
                <label for="services_sold" class="crm-label">Services / Products Sold <span class="text-rose-500">*</span></label>
                <textarea id="services_sold" name="services_sold" rows="2" required placeholder="List scope of deliverables, SLA, licenses, or retainer items..." class="crm-input">{{ old('services_sold') }}</textarea>
            </div>

            <!-- Itemized Pricing Breakdown Builder -->
            <div class="p-3.5 sm:p-4 rounded-2xl crm-subtle border crm-border space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="crm-label !mb-0">Itemized Pricing Breakdown</label>
                    <button type="button" onclick="addPricingItem()" class="btn-secondary text-xs py-1 px-2.5">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i> Add Line Item
                    </button>
                </div>
                <div id="pricing-items" class="space-y-2.5">
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                        <input type="text" name="items[0][name]" placeholder="Service / Deliverable Name" class="crm-input sm:col-span-6 text-xs">
                        <input type="number" step="0.01" name="items[0][qty]" value="1" placeholder="Qty" class="crm-input sm:col-span-2 text-xs">
                        <input type="number" step="0.01" name="items[0][price]" placeholder="Unit Price" class="crm-input sm:col-span-4 text-xs">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="payment_terms" class="crm-label">Payment Terms <span class="text-rose-500">*</span></label>
                    <input type="text" id="payment_terms" name="payment_terms" value="{{ old('payment_terms', '50% Upfront, 50% on Delivery') }}" required class="crm-input">
                </div>
                <div>
                    <label for="expected_start_date" class="crm-label">Expected Start Date</label>
                    <input type="date" id="expected_start_date" name="expected_start_date" value="{{ old('expected_start_date') }}" class="crm-input">
                </div>
                <div>
                    <label for="project_timeline" class="crm-label">Project Timeline</label>
                    <input type="text" id="project_timeline" name="project_timeline" value="{{ old('project_timeline') }}" placeholder="e.g., 12 Weeks" class="crm-input">
                </div>
            </div>

            <div>
                <label for="description" class="crm-label">Executive Deal Summary & Notes</label>
                <textarea id="description" name="description" rows="2" placeholder="Additional deal context or special terms..." class="crm-input">{{ old('description') }}</textarea>
            </div>

            <div>
                <label for="documents" class="crm-label">Supporting Documents (Signed Proposal, Contract, Invoice, Decks)</label>
                <input type="file" id="documents" name="documents[]" multiple class="crm-input text-xs py-2">
                <span class="text-[11px] block mt-1" style="color: var(--text-muted);">Supports PDF, DOC/X, XLS/X, PPT/X, JPG, PNG, ZIP up to 20MB per file (stored securely on private disk).</span>
            </div>

            <div class="flex justify-end gap-2.5 pt-4 border-t crm-border">
                <a href="{{ route('deals.index') }}" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-success">
                    <i data-lucide="send" class="w-4 h-4"></i> Submit for Admin Approval
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
let itemIndex = 1;
function addPricingItem() {
    const container = document.getElementById('pricing-items');
    const row = document.createElement('div');
    row.className = 'grid grid-cols-1 sm:grid-cols-12 gap-2 items-center';
    row.innerHTML = `
        <input type="text" name="items[${itemIndex}][name]" placeholder="Service / Deliverable Name" class="crm-input sm:col-span-6 text-xs">
        <input type="number" step="0.01" name="items[${itemIndex}][qty]" value="1" placeholder="Qty" class="crm-input sm:col-span-2 text-xs">
        <input type="number" step="0.01" name="items[${itemIndex}][price]" placeholder="Unit Price" class="crm-input sm:col-span-4 text-xs">
    `;
    container.appendChild(row);
    itemIndex++;
}
</script>
@endpush
