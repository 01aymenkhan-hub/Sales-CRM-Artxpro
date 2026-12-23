@extends('layouts.app')

@section('title', 'Edit Lead — ' . $lead->business_name)
@section('header_title', 'Edit Lead — ' . $lead->business_name)
@section('header_subtitle', 'Update Day-Shift lead details, designation, birthday, source & service')

@section('content')
<div class="max-w-4xl mx-auto">
    <div class="crm-card p-6">
        <form method="POST" action="{{ route('leads.update', $lead->id) }}" class="space-y-6">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="crm-label">Company Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="business_name" value="{{ old('business_name', $lead->business_name) }}" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Contact Number <span class="text-rose-500">*</span></label>
                    <input type="text" name="phone" value="{{ old('phone', $lead->phone) }}" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Lead Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="client_name" value="{{ old('client_name', $lead->client_name) }}" required class="crm-input">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="crm-label">Designation</label>
                    <input type="text" name="designation" value="{{ old('designation', $lead->designation) }}" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Birthday</label>
                    <input type="date" name="birthday" value="{{ old('birthday', $lead->birthday?->format('Y-m-d')) }}" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Email Address</label>
                    <input type="email" name="email" value="{{ old('email', $lead->email) }}" class="crm-input">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="crm-label">Source of Lead</label>
                    <select name="source_of_lead" class="crm-select">
                        @foreach($leadSources as $src)
                            <option value="{{ $src }}" {{ old('source_of_lead', $lead->source_of_lead) === $src ? 'selected' : '' }}>{{ $src }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="crm-label">Interested Service</label>
                    <select name="service_id" class="crm-select">
                        <option value="">-- Select Service --</option>
                        @foreach($services as $svc)
                            <option value="{{ $svc->id }}" {{ (int) old('service_id', $lead->service_id) === (int) $svc->id ? 'selected' : '' }}>{{ $svc->name }}</option>
                        @endforeach
                    </select>
                </div>
                @if(auth()->user()->isAdmin())
                    <div>
                        <label class="crm-label">Assigned Sales Person</label>
                        <select name="assigned_sales_person_id" class="crm-select">
                            <option value="">-- Keep Current --</option>
                            @foreach($salesPersons as $sp)
                                <option value="{{ $sp->id }}" {{ (int) old('assigned_sales_person_id', $lead->assigned_sales_person_id ?: $lead->assigned_booker_id) === (int) $sp->id ? 'selected' : '' }}>{{ $sp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="crm-label">Website</label>
                    <input type="text" name="website" value="{{ old('website', $lead->website) }}" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">City</label>
                    <input type="text" name="city" value="{{ old('city', $lead->city) }}" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Area / Location</label>
                    <input type="text" name="location" value="{{ old('location', $lead->location) }}" class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Country</label>
                    <input type="text" name="country" value="{{ old('country', $lead->country) }}" class="crm-input">
                </div>
                <div class="md:col-span-2">
                    <label class="crm-label">Industry / Category</label>
                    <input type="text" name="industry" value="{{ old('industry', $lead->industry) }}" class="crm-input">
                </div>
                <div class="md:col-span-4">
                    <label class="crm-label">Notes</label>
                    <textarea name="notes" rows="3" class="crm-input">{{ old('notes', $lead->notes) }}</textarea>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t crm-border">
                <a href="{{ route('leads.show', $lead->id) }}" class="btn-secondary text-xs py-2.5 px-4">Cancel</a>
                <button type="submit" class="btn-primary text-xs py-2.5 px-6 cursor-pointer">Save Changes</button>
            </div>
        </form>
    </div>
</div>
@endsection
