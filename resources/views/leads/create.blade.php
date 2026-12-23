@extends('layouts.app')

@section('title', 'Add New Lead')
@section('header_title', 'Add New Prospect')
@section('header_subtitle', 'Automatic duplicate, Global DNC, Already Client & Not Interested protection enabled')

@section('content')
<div class="max-w-4xl mx-auto animate-fade-up">
    <div class="crm-card p-6 sm:p-8">
        <div class="flex items-center justify-between pb-5 border-b crm-border mb-6">
            <div>
                <h2 class="font-display font-bold text-lg">Prospect Details</h2>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">Phone numbers are automatically normalized for global duplicate & compliance screening.</p>
            </div>
            <a href="{{ route('leads.index') }}" class="btn-secondary text-xs">Back to Leads</a>
        </div>

        <form action="{{ route('leads.store') }}" method="POST" class="space-y-5">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label for="business_name" class="crm-label">Business Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="business_name" id="business_name" value="{{ old('business_name') }}" required placeholder="e.g., Horizon Digital Solutions" class="crm-input">
                </div>
                <div>
                    <label for="phone" class="crm-label">Phone Number <span class="text-rose-500">*</span></label>
                    <input type="text" name="phone" id="phone" value="{{ old('phone') }}" required placeholder="+1 (555) 234-5678" class="crm-input font-mono">
                </div>
                <div>
                    <label for="client_name" class="crm-label">Contact Person Name</label>
                    <input type="text" name="client_name" id="client_name" value="{{ old('client_name') }}" placeholder="e.g., Sarah Jenkins" class="crm-input">
                </div>
                <div>
                    <label for="email" class="crm-label">Email Address</label>
                    <input type="email" name="email" id="email" value="{{ old('email') }}" placeholder="sarah@horizon.com" class="crm-input">
                </div>
                <div>
                    <label for="website" class="crm-label">Website</label>
                    <input type="text" name="website" id="website" value="{{ old('website') }}" placeholder="https://horizon.com" class="crm-input">
                </div>
                <div>
                    <label for="industry" class="crm-label">Industry</label>
                    <input type="text" name="industry" id="industry" value="{{ old('industry') }}" placeholder="SaaS, Healthcare, Logistics..." class="crm-input">
                </div>
                <div>
                    <label for="country" class="crm-label">Country</label>
                    <input type="text" name="country" id="country" value="{{ old('country') }}" placeholder="United States" class="crm-input">
                </div>
                <div>
                    <label for="city" class="crm-label">City</label>
                    <input type="text" name="city" id="city" value="{{ old('city') }}" placeholder="Austin" class="crm-input">
                </div>
                <div>
                    <label for="location" class="crm-label">Location / Street Address</label>
                    <input type="text" name="location" id="location" value="{{ old('location') }}" placeholder="Suite 400, Main Blvd" class="crm-input">
                </div>
                <div>
                    <label for="lead_source" class="crm-label">Lead Source</label>
                    <input type="text" name="lead_source" id="lead_source" value="{{ old('lead_source', 'Manual Outreach') }}" class="crm-input">
                </div>
            </div>

            @if(auth()->user()->isAdmin() && isset($bookers) && $bookers->isNotEmpty())
                <div>
                    <label for="assigned_booker_id" class="crm-label">Assign to Meeting Booker (Optional)</label>
                    <select name="assigned_booker_id" id="assigned_booker_id" class="crm-select">
                        <option value="">Leave Unassigned (Open Pool)</option>
                        @foreach($bookers as $b)
                            <option value="{{ $b->id }}" {{ old('assigned_booker_id') == $b->id ? 'selected' : '' }}>{{ $b->clean_name }} · {{ $b->email }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <label for="notes" class="crm-label">Initial Qualification Notes</label>
                <textarea name="notes" id="notes" rows="3" placeholder="Key context, pain points, or decision-maker details..." class="crm-input">{{ old('notes') }}</textarea>
            </div>

            <div class="flex justify-end gap-2.5 pt-4 border-t crm-border">
                <a href="{{ route('leads.index') }}" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-primary">
                    <i data-lucide="user-plus" class="w-4 h-4"></i> Create Lead Record
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
