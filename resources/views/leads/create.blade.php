@extends('layouts.app')

@section('title', 'Add New Lead')
@section('header_title', 'Add New Lead')
@section('header_subtitle', 'Day-Shift Format — Compulsory: Company Name, Contact Number & Lead Name')

@section('content')
<div class="max-w-4xl mx-auto">
    <div class="crm-card p-6">
        <form method="POST" action="{{ route('leads.store') }}" class="space-y-6">
            @csrf

            <!-- Compulsory 3 Fields -->
            <div>
                <h2 class="font-display font-bold text-sm uppercase tracking-wider text-[#365CF5] mb-3">Compulsory Lead Details</h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="crm-label">Company Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="business_name" value="{{ old('business_name') }}" required placeholder="e.g. Crescent Tech Solutions" class="crm-input">
                    </div>
                    <div>
                        <label class="crm-label">Contact Number <span class="text-rose-500">*</span></label>
                        <input type="text" name="phone" value="{{ old('phone') }}" required placeholder="+92 300 1234567" class="crm-input">
                    </div>
                    <div>
                        <label class="crm-label">Lead Name (Spoken With) <span class="text-rose-500">*</span></label>
                        <input type="text" name="client_name" value="{{ old('client_name') }}" required placeholder="e.g. Bilal Ahmed" class="crm-input">
                    </div>
                </div>
            </div>

            <!-- Primary Optional Day-Shift Fields -->
            <div class="pt-4 border-t crm-border">
                <h2 class="font-display font-bold text-sm uppercase tracking-wider mb-3" style="color: var(--text-muted);">Contact Profile &amp; Lead Source (Optional)</h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="crm-label">Designation</label>
                        <input type="text" name="designation" value="{{ old('designation') }}" placeholder="CEO / Marketing Manager" class="crm-input">
                    </div>
                    <div>
                        <label class="crm-label">Birthday</label>
                        <input type="date" name="birthday" value="{{ old('birthday') }}" class="crm-input">
                    </div>
                    <div>
                        <label class="crm-label">Email Address</label>
                        <input type="email" name="email" value="{{ old('email') }}" placeholder="name@company.pk" class="crm-input">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
                    <div>
                        <label class="crm-label">Source of Lead</label>
                        <select name="source_of_lead" class="crm-select">
                            @foreach($leadSources as $src)
                                <option value="{{ $src }}" {{ old('source_of_lead', 'Cold Outreach') === $src ? 'selected' : '' }}>{{ $src }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="crm-label">Interested Service</label>
                        <select name="service_id" class="crm-select">
                            <option value="">-- Select Service --</option>
                            @foreach($services as $svc)
                                <option value="{{ $svc->id }}" {{ (int) old('service_id') === (int) $svc->id ? 'selected' : '' }}>{{ $svc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if(auth()->user()->isAdmin())
                        <div>
                            <label class="crm-label">Assign to Sales Person</label>
                            <select name="assigned_sales_person_id" class="crm-select">
                                <option value="">Keep in Unassigned Pool</option>
                                @foreach($salesPersons as $sp)
                                    <option value="{{ $sp->id }}" {{ (int) old('assigned_sales_person_id') === (int) $sp->id ? 'selected' : '' }}>{{ $sp->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <div>
                            <label class="crm-label">Industry / Category</label>
                            <input type="text" name="industry" value="{{ old('industry') }}" placeholder="Real Estate, Clinic, Textile..." class="crm-input">
                        </div>
                    @endif
                </div>
            </div>

            <!-- Location & Notes -->
            <div class="pt-4 border-t crm-border grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="crm-label">Website</label>
                    <input type="text" name="website" value="{{ old('website') }}" placeholder="https://company.pk" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">City</label>
                    <input type="text" name="city" value="{{ old('city') }}" placeholder="Karachi / Lahore" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Area / Location</label>
                    <input type="text" name="location" value="{{ old('location') }}" placeholder="DHA / Gulberg" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Country</label>
                    <input type="text" name="country" value="{{ old('country', 'Pakistan') }}" class="crm-input">
                </div>
                @if(auth()->user()->isAdmin())
                    <div class="md:col-span-2">
                        <label class="crm-label">Industry / Category</label>
                        <input type="text" name="industry" value="{{ old('industry') }}" placeholder="IT, E-Commerce, Clinic..." class="crm-input">
                    </div>
                @endif
                <div class="md:col-span-4">
                    <label class="crm-label">Initial Notes</label>
                    <textarea name="notes" rows="3" class="crm-input" placeholder="Call discussion, requirements, or budget notes...">{{ old('notes') }}</textarea>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t crm-border">
                <a href="{{ route('leads.index') }}" class="btn-secondary text-xs py-2.5 px-4">Cancel</a>
                <button type="submit" class="btn-primary text-xs py-2.5 px-6 cursor-pointer">
                    <i data-lucide="user-plus" class="w-4 h-4"></i> Save Lead
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
