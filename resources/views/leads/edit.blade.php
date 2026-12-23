@extends('layouts.app')

@section('title', 'Edit Lead: ' . $lead->business_name)
@section('header_title', 'Edit Prospect Profile')
@section('header_subtitle', $lead->business_name)

@section('content')
<div class="max-w-4xl mx-auto animate-fade-up">
    <div class="crm-card p-6 sm:p-8">
        <div class="flex items-center justify-between pb-5 border-b crm-border mb-6">
            <div>
                <h2 class="font-display font-bold text-lg">Update Business & Contact Information</h2>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">All changes are recorded in the Audit Log.</p>
            </div>
            <a href="{{ route('leads.show', $lead->id) }}" class="btn-secondary text-xs">Back to Profile</a>
        </div>

        <form action="{{ route('leads.update', $lead->id) }}" method="POST" class="space-y-5">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label for="business_name" class="crm-label">Business Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="business_name" id="business_name" value="{{ old('business_name', $lead->business_name) }}" required class="crm-input">
                </div>
                <div>
                    <label for="phone" class="crm-label">Phone Number <span class="text-rose-500">*</span></label>
                    <input type="text" name="phone" id="phone" value="{{ old('phone', $lead->phone) }}" required class="crm-input font-mono">
                </div>
                <div>
                    <label for="client_name" class="crm-label">Contact Person Name</label>
                    <input type="text" name="client_name" id="client_name" value="{{ old('client_name', $lead->client_name) }}" class="crm-input">
                </div>
                <div>
                    <label for="email" class="crm-label">Email Address</label>
                    <input type="email" name="email" id="email" value="{{ old('email', $lead->email) }}" class="crm-input">
                </div>
                <div>
                    <label for="website" class="crm-label">Website</label>
                    <input type="text" name="website" id="website" value="{{ old('website', $lead->website) }}" class="crm-input">
                </div>
                <div>
                    <label for="industry" class="crm-label">Industry</label>
                    <input type="text" name="industry" id="industry" value="{{ old('industry', $lead->industry) }}" class="crm-input">
                </div>
                <div>
                    <label for="country" class="crm-label">Country</label>
                    <input type="text" name="country" id="country" value="{{ old('country', $lead->country) }}" class="crm-input">
                </div>
                <div>
                    <label for="city" class="crm-label">City</label>
                    <input type="text" name="city" id="city" value="{{ old('city', $lead->city) }}" class="crm-input">
                </div>
                <div>
                    <label for="location" class="crm-label">Location / Address</label>
                    <input type="text" name="location" id="location" value="{{ old('location', $lead->location) }}" class="crm-input">
                </div>
                <div>
                    <label for="lead_source" class="crm-label">Lead Source</label>
                    <input type="text" name="lead_source" id="lead_source" value="{{ old('lead_source', $lead->lead_source) }}" class="crm-input">
                </div>
            </div>

            @if(auth()->user()->isAdmin())
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 pt-3 border-t crm-border">
                    <div>
                        <label for="assigned_booker_id" class="crm-label">Assigned Meeting Booker (Admin Reassignment)</label>
                        <select name="assigned_booker_id" id="assigned_booker_id" class="crm-select">
                            <option value="">Keep Current / Unassigned</option>
                            @foreach($bookers as $b)
                                <option value="{{ $b->id }}" {{ old('assigned_booker_id', $lead->assigned_booker_id) == $b->id ? 'selected' : '' }}>{{ $b->clean_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="assigned_closer_id" class="crm-label">Assigned Closer (Admin Reassignment)</label>
                        <select name="assigned_closer_id" id="assigned_closer_id" class="crm-select">
                            <option value="">None / Unassigned</option>
                            @foreach($closers as $c)
                                <option value="{{ $c->id }}" {{ old('assigned_closer_id', $lead->assigned_closer_id) == $c->id ? 'selected' : '' }}>{{ $c->clean_name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif

            <div>
                <label for="notes" class="crm-label">Notes</label>
                <textarea name="notes" id="notes" rows="3" class="crm-input">{{ old('notes', $lead->notes) }}</textarea>
            </div>

            <div class="flex justify-end gap-2.5 pt-4 border-t crm-border">
                <a href="{{ route('leads.show', $lead->id) }}" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-primary">
                    <i data-lucide="save" class="w-4 h-4"></i> Save Lead Changes
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
